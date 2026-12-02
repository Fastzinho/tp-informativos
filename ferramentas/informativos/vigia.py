#!/usr/bin/env python3
"""Vigia de informativos STF/STJ, sem IA (roda no GitHub Actions, workflow vigia-informativos.yml).

Compara a última edição de cada tribunal no site (REST público do WordPress) com a fonte oficial
e grava pendências em estado.json (branch `vigia-informativos`). Quem lê as pendências é a
rotina do Claude descrita em docs/rotinas/vigia-informativos.md.

Uso: python3 ferramentas/informativos/vigia.py --estado <pasta do branch de estado> [--sem-rede-site N]
Saída 0 sempre que conseguiu gravar o estado (falha de acesso a tribunal vira pendência, não erro).
"""
import argparse
import datetime as dt
import html
import json
import os
import re
import subprocess
import sys
import tempfile
import urllib.error
import urllib.request

SITE = "https://tchaupobreza.com.br/wp-json/wp/v2/informativos"
STF_PDF = "https://www.stf.jus.br/arquivo/cms/informativoSTF/anexo/Informativo_PDF/Informativo_stf_{n}.pdf"
STJ_PAGINA = "https://scon.stj.jus.br/jurisprudencia/externo/informativo/?acao=pesquisarumaedicao&livre={n:04d}.cod."
UA = "TchauPobrezaVigia/1.0 (+https://tchaupobreza.com.br; robô de checagem horária, 1 requisição por tribunal)"
FALHAS_PARA_AVISAR = 1  # o despertador dispara o robô 3x/dia; uma falha no dia previsto já vira pendência
FUSO = dt.timezone(dt.timedelta(hours=-3))  # Recife/Brasília, sem horário de verão


def agora():
    return dt.datetime.now(FUSO).replace(microsecond=0)


def baixar(url, timeout=60):
    req = urllib.request.Request(url, headers={"User-Agent": UA, "Accept": "*/*"})
    try:
        with urllib.request.urlopen(req, timeout=timeout) as r:
            return r.status, (r.headers.get("Content-Type") or ""), r.read()
    except urllib.error.HTTPError as e:
        return e.code, (e.headers.get("Content-Type") or "") if e.headers else "", e.read() or b""


def edicoes_do_site():
    """Edições (tp_tipo=periodico) por tribunal: maior número publicado e pré-páginas (previsto)."""
    out = {"STF": {"publicada": 0, "previstas": {}}, "STJ": {"publicada": 0, "previstas": {}}}
    pagina = 1
    while True:
        url = (f"{SITE}?per_page=100&page={pagina}&_fields=id,link,meta.tp_tipo,meta.tp_status,"
               "meta.tp_numero,meta.tp_tribunal,meta.tp_data_prevista")
        status, _, corpo = baixar(url)
        if status == 400 and pagina > 1:
            break
        if status != 200:
            raise RuntimeError(f"REST do site respondeu {status}")
        itens = json.loads(corpo)
        if not itens:
            break
        for it in itens:
            m = it.get("meta") or {}
            if m.get("tp_tipo") != "periodico" or m.get("tp_tribunal") not in out:
                continue
            t, n = m["tp_tribunal"], int(m.get("tp_numero") or 0)
            if m.get("tp_status") == "publicado":
                out[t]["publicada"] = max(out[t]["publicada"], n)
            elif m.get("tp_status") == "previsto":
                out[t]["previstas"][n] = {"data": m.get("tp_data_prevista") or "", "url": it.get("link")}
        if len(itens) < 100:
            break
        pagina += 1
    return out


def checar_stf(n):
    """True/False se a edição saiu; levanta erro se o acesso falhou. Só vale PDF de verdade (%PDF-):
    o STF chegou a responder 200 com página HTML de erro para PDF inexistente."""
    url = STF_PDF.format(n=n)
    status, tipo, corpo = baixar(url)
    if status == 200 and corpo[:5] == b"%PDF-":
        return True, url, corpo
    if status in (404, 200) and corpo[:5] != b"%PDF-" and status != 403:
        return False, url, None
    raise RuntimeError(f"STF {n}: HTTP {status} {tipo[:40]}")


def checar_stj(n):
    url = STJ_PAGINA.format(n=n)
    status, tipo, corpo = baixar(url)
    texto = corpo.decode("latin-1", errors="replace")
    if status != 200 or "Request Rejected" in texto:
        raise RuntimeError(f"STJ {n}: HTTP {status}{' (recusado pelo firewall do STJ)' if 'Request Rejected' in texto else ''}")
    marca = re.compile(rf"Informativo de Jurisprud[eê]ncia n[º.]\s*{n}\b")
    if "Informações do Inteiro Teor" in texto and marca.search(texto):
        return True, url, texto
    return False, url, None


def texto_stj(pagina_html, n):
    t = re.sub(r"(?is)<(script|style)[^>]*>.*?</\1>", " ", pagina_html)
    t = re.sub(r"(?s)<[^>]+>", "\n", t)
    t = html.unescape(t)
    linhas = [l.strip() for l in t.splitlines() if l.strip()]
    ini = next((i for i, l in enumerate(linhas) if re.search(rf"Informativo de Jurisprud[eê]ncia n[º.]\s*{n}\b", l)), 0)
    return "\n".join(linhas[ini:]) + "\n"


def texto_pdf(conteudo):
    with tempfile.NamedTemporaryFile(suffix=".pdf", delete=False) as f:
        f.write(conteudo)
        caminho = f.name
    try:
        return subprocess.run(["pdftotext", "-layout", caminho, "-"], capture_output=True, text=True,
                              check=True, timeout=120).stdout
    except (OSError, subprocess.SubprocessError) as e:
        return f"[texto não extraído: {e}]\n"
    finally:
        os.unlink(caminho)


def carregar(pasta):
    caminho = os.path.join(pasta, "estado.json")
    if os.path.exists(caminho):
        with open(caminho, encoding="utf-8") as f:
            return json.load(f)
    return {"versao": 1, "tribunais": {}, "pendentes": []}


def pendente(estado, pid):
    return next((p for p in estado["pendentes"] if p["id"] == pid), None)


def abrir(estado, item):
    if not pendente(estado, item["id"]):
        item.setdefault("avisado_em", None)
        estado["pendentes"].append(item)
        return True
    return False


def rodar(pasta, forcar=False):
    estado = carregar(pasta)
    antes = json.dumps(estado, sort_keys=True)
    hoje = agora().date().isoformat()
    site = edicoes_do_site()
    log = []

    for trib, checar in (("STF", checar_stf), ("STJ", checar_stj)):
        info = estado["tribunais"].setdefault(trib, {"ultima_detectada": 0, "falhas_seguidas": 0, "ultimo_erro": ""})
        publicada = site[trib]["publicada"]
        info["ultima_detectada"] = max(info["ultima_detectada"], publicada)
        alvo = info["ultima_detectada"] + 1
        prev = site[trib]["previstas"].get(alvo)
        # Só consulta o tribunal a partir da data prevista na pré-página (sem pré-página, consulta sempre).
        if prev and prev["data"] and prev["data"] > hoje and not forcar:
            log.append(f"{trib} {alvo}: previsto para {prev['data']}, não consultado")
            info["falhas_seguidas"], info["ultimo_erro"] = 0, ""  # edição ainda não devida: falha antiga não vale mais
        else:
            try:
                saiu, url, corpo = checar(alvo)
                info["falhas_seguidas"], info["ultimo_erro"] = 0, ""
                if saiu:
                    info["ultima_detectada"] = alvo
                    nome = f"{trib.lower()}-{alvo}"
                    os.makedirs(os.path.join(pasta, "edicoes"), exist_ok=True)
                    texto = texto_pdf(corpo) if trib == "STF" else texto_stj(corpo, alvo)
                    with open(os.path.join(pasta, "edicoes", f"{nome}.txt"), "w", encoding="utf-8") as f:
                        f.write(texto)
                    abrir(estado, {"id": f"edicao-{nome}", "tipo": "edicao_nova", "tribunal": trib, "numero": alvo,
                                   "detectada_em": agora().isoformat(), "fonte": url,
                                   "texto": f"edicoes/{nome}.txt", "pre_pagina": (prev or {}).get("url")})
                    log.append(f"{trib} {alvo}: SAIU ({url})")
                else:
                    log.append(f"{trib} {alvo}: ainda não saiu")
            except Exception as e:  # noqa: BLE001 - falha de rede vira pendência, não derruba a rodada
                info["falhas_seguidas"] += 1
                info["ultimo_erro"] = str(e)[:200]
                log.append(f"{trib} {alvo}: FALHA ({e}); {info['falhas_seguidas']} seguida(s)")
                if info["falhas_seguidas"] >= FALHAS_PARA_AVISAR:
                    abrir(estado, {"id": f"falha-{trib.lower()}-{alvo}", "tipo": "falha_acesso", "tribunal": trib,
                                   "numero": alvo, "detectada_em": agora().isoformat(), "erro": info["ultimo_erro"]})
        if info["falhas_seguidas"] == 0:
            estado["pendentes"] = [p for p in estado["pendentes"]
                                   if not (p["tipo"] == "falha_acesso" and p.get("tribunal") == trib)]

        # Última edição publicada no site sem pré-página da seguinte.
        prox = publicada + 1
        if publicada and prox not in site[trib]["previstas"] and info["ultima_detectada"] <= publicada:
            if abrir(estado, {"id": f"pre-pagina-{trib.lower()}-{prox}", "tipo": "falta_pre_pagina", "tribunal": trib,
                              "numero": prox, "detectada_em": agora().isoformat()}):
                log.append(f"{trib} {prox}: falta pré-página")

        # Baixa automática: edição publicada no site e pré-página criada resolvem a pendência.
        def resolvida(p):
            if p.get("tribunal") != trib:
                return False
            if p["tipo"] == "edicao_nova":
                return p["numero"] <= publicada
            if p["tipo"] == "falta_pre_pagina":
                return p["numero"] in site[trib]["previstas"] or p["numero"] <= publicada
            return False
        fechadas = [p["id"] for p in estado["pendentes"] if resolvida(p)]
        if fechadas:
            log.append(f"{trib}: resolvidas {', '.join(fechadas)}")
        estado["pendentes"] = [p for p in estado["pendentes"] if not resolvida(p)]

    mudou = json.dumps(estado, sort_keys=True) != antes
    if mudou:
        estado["atualizado_em"] = agora().isoformat()
        with open(os.path.join(pasta, "estado.json"), "w", encoding="utf-8") as f:
            json.dump(estado, f, ensure_ascii=False, indent=2)
            f.write("\n")
    for linha in log:
        print(linha)
    print(f"pendentes: {len(estado['pendentes'])} | estado {'ALTERADO' if mudou else 'sem mudança'}")
    return mudou


if __name__ == "__main__":
    ap = argparse.ArgumentParser()
    ap.add_argument("--estado", required=True, help="pasta do branch de estado (contém estado.json)")
    ap.add_argument("--forcar", action="store_true", help="consulta os tribunais mesmo antes da data prevista")
    a = ap.parse_args()
    os.makedirs(a.estado, exist_ok=True)
    rodar(a.estado, a.forcar)
    sys.exit(0)
