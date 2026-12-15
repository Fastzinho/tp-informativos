#!/usr/bin/env python3
"""Vigia de resoluções novas do CNMP, do CNJ e do TSE (sem IA). Roda no mesmo workflow das leis novas (leis-novas.yml).

Por que existe: prova de carreira (MP, magistratura, cartórios, eleitoral) cobra ato infralegal recente que o vigia de leis
não vê (pedido do Jonatan em 15/12/2026, depois do piloto da régua de conteúdo suficiente no MPRJ).

Fontes oficiais:
  - CNMP: lista de atos e normas do portal (www.cnmp.mp.br/portal/atos-e-normas-busca), 1ª página, só resoluções,
    resoluções conjuntas, recomendações e enunciados (portarias ficam de fora).
  - CNJ: API pública do portal de atos (atos.cnj.jus.br/api/atos), as 5 primeiras páginas (as mais novas), só resoluções,
    resoluções conjuntas, provimentos (corregedoria: cartórios) e recomendações.
  - TSE: o site recusa robôs (403 do contêiner em 15/12/2026). O vigia tenta e, se falhar, registra a falha; a rotina
    confere o TSE à mão uma vez por semana (docs/rotinas/leis-novas.md no app).
Grava <estado>/resolucoes.json no branch `vigia-leis-novas`. Prioridade: ignorar, alta, media, baixa (regra abaixo).

Ato tratado pela rotina (pacote feito ou descartado) entra em ferramentas/leis-novas/resolucoes-tratadas.json no main,
{slug: "feita: <PR>" | "fora: <motivo>"}, e sai das pendências na rodada seguinte.

Uso: python3 -I resolucoes.py --estado DIR [--main CLONE] [--desde AAAA-MM-DD] [--offline-cnmp ARQ.html] [--offline-cnj ARQ.json ...]
"""
import argparse
import datetime as dt
import html
import json
import os
import re
import subprocess
import sys
import time

UA = "Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/124 Safari/537.36"
CNMP = "https://www.cnmp.mp.br/portal/atos-e-normas-busca"
CNJ = "https://atos.cnj.jus.br/api/atos?page={p}"
TSE = "https://www.tse.jus.br/legislacao/codigo-eleitoral/resolucoes-do-tse"
TIPOS_CNMP = re.compile(r"^(RESOLU[CÇ][AÃ]O( CONJUNTA)?|RECOMENDA[CÇ][AÃ]O|ENUNCIADO)\b", re.I)
TIPOS_CNJ = {"Resolução", "Resolução Conjunta", "Provimento", "Recomendação"}

IGNORAR = re.compile(
    r"(grupo de trabalho|comiss[aã]o|comit[eê]|f[oó]rum nacional|pr[eê]mio|selo |di[aá]rias|ajuda de custo|or[cç]ament|"
    r"cr[eé]dito|calend[aá]rio|recesso|feriado|expediente|plant[aã]o administrativo|cargos?\b|fun[cç][oõ]es comissionadas|"
    r"quadro de pessoal|estrutura org[aâ]nica|regimento interno|sess[aã]o (ordin[aá]ria|extraordin[aá]ria)|homenag)",
    re.I,
)
ALTA = re.compile(
    r"(minist[eé]rio p[uú]blico|investiga[cç]|inqu[eé]rito|procedimento investigat|acordo de n[aã]o persecu|"
    r"audi[eê]ncia de cust[oó]dia|execu[cç][aã]o penal|pris[aã]o|medidas? protetivas?|viol[eê]ncia|crian[cç]a|adolescente|"
    r"idos[oa]|pessoa com defici|improbidade|tutela coletiva|a[cç][aã]o civil p[uú]blica|termo de ajustamento|"
    r"cart[oó]rio|serventia|registro (civil|de im[oó]veis|p[uú]blico)|assentos? de (nascimento|[oó]bito|casamento)|tabeli|notari|usucapi[aã]o extrajudicial|"
    r"invent[aá]rio|div[oó]rcio|eleitoral|elei[cç][oõ]es|propaganda|intelig[eê]ncia artificial|prote[cç][aã]o de dados|"
    r"controle externo da atividade policial|juiz das garantias|processo (penal|civil|eletr[oô]nico)|precedentes)",
    re.I,
)


def baixa(url, enc="utf-8", tentativas=3):
    """curl, e não urllib: os portais recusam o urllib do Python (403) e aceitam o curl com o mesmo User-Agent."""
    for i in range(tentativas):
        r = subprocess.run(["curl", "-sS", "--compressed", "-A", UA, "-m", "60", "-w", "\n%{http_code}", url], capture_output=True)
        corpo, _, code = r.stdout.rpartition(b"\n")
        if r.returncode == 0 and code == b"200" and len(corpo) > 500:
            return corpo.decode(enc, errors="replace")
        ultimo = f"HTTP {code.decode(errors='replace') or '?'} {r.stderr.decode(errors='replace')[:100]}".strip()
        time.sleep(3 * (i + 1))
    raise RuntimeError(f"{url[:70]}: {ultimo}")


def limpa(x):
    return " ".join(html.unescape(re.sub(r"<[^>]+>", " ", x or "")).replace("\xa0", " ").split())


def data_titulo(t):
    meses = ("janeiro", "fevereiro", "março", "abril", "maio", "junho", "julho", "agosto", "setembro", "outubro", "novembro", "dezembro")
    m = re.search(r"(\d{1,2})º?\s+de\s+([a-zç]+)\s+de\s+(\d{4})", t, re.I)
    if m and m.group(2).lower() in meses:
        return f"{m.group(3)}-{meses.index(m.group(2).lower()) + 1:02d}-{int(m.group(1)):02d}"
    return None


def cnmp(pagina):
    itens = []
    for href, titulo, desc in re.findall(r'<a href="(/portal/atos-e-normas-busca/norma/\d+)">\s*(.*?)\s*</a>.*?(?:result-text">(.*?)</p>|</li>)', pagina, re.S):
        titulo = limpa(titulo)
        if not TIPOS_CNMP.match(titulo):
            continue
        num = re.search(r"n[º°o.]*\s*([\d.]+)", titulo, re.I)
        data = data_titulo(titulo)
        tipo = TIPOS_CNMP.match(titulo).group(0).upper().replace("Ç", "C").replace("Ã", "A")
        numero = num.group(1).replace(".", "") if num else href.rsplit("/", 1)[-1]
        conj = "conjunta-" if "CONJUNTA" in titulo.upper() else ""
        orgao_slug = "cnmp"
        if conj and "CNJ" in titulo.upper():  # conjunta CNJ-CNMP: mesmo slug do CNJ, para não entrar duas vezes
            orgao_slug = "cnj"
        itens.append({"orgao": "CNMP", "tipo": limpa(TIPOS_CNMP.match(titulo).group(0)).capitalize(), "numero": numero, "data": data,
                      "nome": titulo, "ementa": limpa(desc), "url": "https://www.cnmp.mp.br" + href,
                      "slug": f"{orgao_slug}-{tipo.split()[0].lower()}-{conj}{numero}-{(data or '0000')[:4]}"})
    return itens


def cnj(paginas):
    itens = []
    for p in paginas:
        for a in p.get("data", []):
            if a.get("tipo") not in TIPOS_CNJ:
                continue
            tipo = a["tipo"]
            slug_tipo = {"Resolução": "resolucao", "Resolução Conjunta": "resolucao-conjunta", "Provimento": "provimento", "Recomendação": "recomendacao"}[tipo]
            data = (a.get("data_publicacao") or "")[:10] or None
            itens.append({"orgao": "CNJ", "tipo": tipo, "numero": str(a.get("numero")), "data": data,
                          "nome": f"{tipo} CNJ nº {a.get('numero')}/{(data or '')[:4]}", "ementa": limpa(a.get("ementa")),
                          "situacao": a.get("situacao"), "url": f"https://atos.cnj.jus.br/atos/detalhar/{a.get('id')}",
                          "slug": f"cnj-{slug_tipo}-{a.get('numero')}-{(data or '0000')[:4]}"})
    return itens


def classifica(r):
    texto = f"{r['nome']} {r['ementa']}"
    if IGNORAR.search(r["ementa"] or ""):
        return "ignorar", "administrativo interno: " + IGNORAR.search(r["ementa"]).group(0)
    m = ALTA.search(texto)
    if m:
        return "alta", "toca matéria de prova: " + m.group(0)
    if re.search(r"\b(altera|disp[oõ]e|institui|regulamenta|estabelece)\b", r["ementa"] or "", re.I):
        return "media", "norma geral sem tema de prova evidente"
    return "baixa", "sem sinal de relevância"


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--estado", required=True)
    ap.add_argument("--desde", default="2026-10-01", help="atos anteriores a esta data ficam como 'anterior'")
    ap.add_argument("--main", default=".", help="clone do main, para ler resolucoes-tratadas.json")
    ap.add_argument("--offline-cnmp")
    ap.add_argument("--offline-cnj", nargs="*")
    a = ap.parse_args()
    hoje = dt.date.today().isoformat()
    lidos, falhas = [], []
    try:
        lidos += cnmp(open(a.offline_cnmp, encoding="utf-8").read() if a.offline_cnmp else baixa(CNMP))
    except Exception as ex:  # noqa: BLE001
        falhas.append(f"CNMP: {ex}")
    try:
        pags = [json.load(open(f, encoding="utf-8")) for f in a.offline_cnj] if a.offline_cnj else [json.loads(baixa(CNJ.format(p=p))) for p in range(1, 6)]
        lidos += cnj(pags)
    except Exception as ex:  # noqa: BLE001
        falhas.append(f"CNJ: {ex}")
    if not (a.offline_cnmp or a.offline_cnj):
        try:
            baixa(TSE, tentativas=1)
            falhas.append("TSE: página abriu, mas a leitura automática ainda não existe; conferir à mão")
        except Exception as ex:  # noqa: BLE001
            falhas.append(f"TSE: {ex} (o site recusa robôs; conferir à mão uma vez por semana)")
    if not lidos:
        print("\n".join(falhas), file=sys.stderr)
        sys.exit(2)

    os.makedirs(a.estado, exist_ok=True)
    arq = os.path.join(a.estado, "resolucoes.json")
    estado = json.load(open(arq, encoding="utf-8")) if os.path.exists(arq) else {"atos": {}}
    atos = estado.setdefault("atos", {})
    novos = 0
    for r in lidos:
        if r["slug"] in atos:
            continue
        prio, motivo = classifica(r)
        r.update(prioridade=prio, motivo=motivo, visto_em=hoje,
                 status="anterior" if r["data"] and r["data"] < a.desde else ("pendente" if prio in ("alta", "media") else "registrada"))
        atos[r["slug"]] = {k: v for k, v in r.items() if k != "slug"}
        novos += 1
    arq_trat = os.path.join(a.main, "ferramentas", "leis-novas", "resolucoes-tratadas.json")
    tratadas = json.load(open(arq_trat, encoding="utf-8")) if os.path.exists(arq_trat) else {}
    for k, nota in tratadas.items():
        if k in atos:
            atos[k]["status"] = "feita" if str(nota).startswith("feita") else "fora"
            atos[k]["nota"] = nota
    pend = sorted((k for k, v in atos.items() if v["status"] == "pendente"), key=lambda k: (atos[k]["prioridade"] != "alta", atos[k]["data"] or ""))
    estado.update(atualizado=dt.datetime.now(dt.timezone.utc).strftime("%Y-%m-%dT%H:%MZ"), pendentes=pend, falhas=falhas)
    with open(arq, "w", encoding="utf-8") as f:
        json.dump(estado, f, ensure_ascii=False, indent=1, sort_keys=True)
        f.write("\n")
    print(f"{len(lidos)} atos lidos, {novos} novos no estado, {len(pend)} pendentes.")
    for k in pend:
        v = atos[k]
        print(f"  [{v['prioridade']}] {v['nome']}: {v['ementa'][:110]}  ({v['motivo']})")
    if falhas:
        print("Falhas parciais:\n  " + "\n  ".join(falhas))


if __name__ == "__main__":
    main()
