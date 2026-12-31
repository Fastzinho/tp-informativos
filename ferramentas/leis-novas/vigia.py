#!/usr/bin/env python3
"""Vigia de leis novas (sem IA). Roda todo dia no GitHub (workflow leis-novas.yml, repositório público: sem custo).

Lê duas listas de normas federais (leis ordinárias, complementares, medidas provisórias e emendas constitucionais):
a resenha diária da Presidência (portaldalegislacao.presidencia.gov.br, sai no dia do DOU; sugestão do Jonatan em
10/12/2026) e os dados abertos do Senado (catalogam depois, mas trazem o id da norma para a fonte oficial). Se uma das
duas falhar, a outra basta. Depois aplica o filtro de relevância e grava as candidatas em <estado>/estado.json, no branch
`vigia-leis-novas` (fora do main: não dispara deploy). Quem lê e escreve as páginas: docs/rotinas/leis-novas.md.

Filtro de relevância (regra em leis-novas/LEIA-ME.md):
  1. ignorar: homenagem, data, cultura, turismo, crédito e orçamento, cargos e varas, doação de bens etc.;
  2. alta: mexe em lei cobrada em prova (código, estatuto, CF, lei penal, lista LEIS_DE_PROVA) ou cria crime/pena;
  3. media: norma geral nova (estatuto, marco legal, política ou sistema nacional);
  4. baixa: o resto (ajuste setorial). Fica registrada, mas não vira página.
Só alta (e media, a critério da rotina) vira página.

Uso: python3 -I vigia.py --estado DIR [--desde AAAA-MM-DD] [--main DIR_DO_CLONE] [--offline ARQ.json ...]
"""
import argparse
import datetime as dt
import json
import os
import re
import sys
import time
import urllib.request

URL = "https://legis.senado.leg.br/dadosabertos/legislacao/lista?ano={ano}&tipo={tipo}"
RESENHA = "https://portaldalegislacao.presidencia.gov.br/pages/resenha/{ano}-{mes:02d}-{nome}.html"
MESES = ("janeiro", "fevereiro", "marco", "abril", "maio", "junho", "julho", "agosto", "setembro", "outubro", "novembro", "dezembro")
TIPOS = ("LEI", "LCP", "MPV", "EMC")
UA = "Mozilla/5.0 (compatible; vigia-leis-novas/1.0)"

IGNORAR = re.compile(
    r"(\bdenomina\b|institui o dia|dia (nacional|mundial|estadual|do |da |de )|semana nacional|m[eê]s (nacional|de )|"
    r"como m[eê]s d|campanha|inscreve o nome|livro dos her|patron[oa]|capital nacional|t[ií]tulo de capital|"
    r"manifesta[cç][aã]o da cultura|cultura (nacional|brasileira)|patrim[oô]nio (hist[oó]ric|cultural|imaterial)|"
    r"calend[aá]rio (tur[ií]stico|oficial)|rota tur[ií]stica|roteiro tur[ií]stico|fruta nacional|"
    r"cr[eé]dito (especial|suplementar|extraordin[aá]rio)|abre ao or[cç]amento|or[cç]amento (fiscal|da seguridade)|"
    r"lei or[cç]ament[aá]ria|estima a receita|diretrizes para a elabora[cç][aã]o|plano plurianual|"
    r"(cria|transforma|reestrutura)[^.;]{0,60}\b(cargos?|fun[cç][oõ]es comissionadas|varas?|turmas? recursa)|"
    r"quadro (de pessoal|permanente)|carreira legislativa|plano de carreira dos servidores do senado|"
    r"t[ií]tulo (de |cidade )|cidade amiga|selo [a-z]|homenag|her[oó]i|"
    r"autoriza[^.;]{0,60}a doar|doa[cç][aã]o de (im[oó]vel|aeronaves|materiais)|transfer[eê]ncia simb[oó]lica|"
    r"cria a universidade|transforma os centros federais|extingue a floresta nacional)",
    re.I,
)

# Leis que caem em prova: número sem ponto/ano. Somar aqui quando o app importar lei nova (lista do acervo).
LEIS_DE_PROVA = {
    "2.848", "3.689", "3.688", "4.657", "5.452", "10.406", "13.105", "5.172", "9.503", "7.210", "8.072", "11.340",
    "11.343", "8.069", "10.741", "13.146", "8.078", "8.112", "8.429", "14.133", "9.784", "8.987", "11.079", "12.846",
    "13.869", "12.850", "9.613", "10.826", "9.605", "9.099", "10.259", "12.153", "8.137", "7.716", "9.455", "2.889",
    "12.037", "13.260", "9.296", "9.807", "12.830", "8.906", "8.935", "6.015", "13.709", "12.527", "4.737", "9.504",
    "9.096", "1.079", "8.625", "6.385", "6.404", "11.101", "8.245", "12.016", "13.964", "14.230", "9.434", "12.288",
    "13.146", "14.344", "7.492", "13.019", "8.080", "8.213", "8.212", "9.394", "6.830", "13.140", "13.300",
}
NOMEADAS = re.compile(
    r"(C[oó]digo (Penal|de Processo|Civil|Tribut[aá]rio|de Tr[aâ]nsito|de Defesa do Consumidor|Eleitoral|Penal Militar)|"
    r"Constitui[cç][aã]o Federal|Consolida[cç][aã]o das Leis do Trabalho|Estatuto d[aoe]|Lei Maria da Penha|"
    r"Crimes Hediondos|Execu[cç][aã]o Penal|Improbidade|Licita[cç][oõ]es e Contratos|Processo Administrativo|"
    r"Abuso de Autoridade|Organiza[cç][aã]o Criminosa|Lavagem|Lei de Drogas|Juizados Especiais|Inelegibilidade|"
    r"Responsabilidade Fiscal|Regime Jur[ií]dico (Único|dos Servidores)|Lei Org[aâ]nica|Diretrizes e Bases|"
    r"Desarmamento|Tortura|Intercepta[cç][aã]o|Prote[cç][aã]o de Dados|Acesso [aà] Informa[cç][aã]o|Mandado de Seguran[cç]a|"
    r"A[cç][aã]o Civil P[uú]blica|Registros P[uú]blicos|Notários|Benef[ií]cios da Previd[eê]ncia|Custeio da Seguridade)",
    re.I,
)
TEMAS = re.compile(
    r"(viol[eê]ncia (contra a mulher|dom[eé]stica|sexual)|crian[cç]as? (e|ou) adolescentes?|pessoas? idosas?|"
    r"pessoas? com defici[eê]ncia|casamento|uni[aã]o est[aá]vel|guarda (compartilhada|dos filhos)|alimentos|heran[cç]a|"
    r"recursos? (especial|extraordin[aá]rio)|processo (civil|penal|administrativo)|servidores? p[uú]blicos? civis|"
    r"concursos? p[uú]blicos?|licita[cç]|improbidade|tribut|prescri[cç]|inelegib|eleitoral|sigilo|dados pessoais|"
    r"seguran[cç]a p[uú]blica|pol[ií]cias?\b|cria o minist[eé]rio|organiza[cç][aã]o b[aá]sica|ag[eê]ncias? regulador)",
    re.I,
)
PENAL = re.compile(r"(tipifica|\bcrimes?\b|\bpena\b|penas\b|penal|infra[cç][aã]o penal|contraven[cç])", re.I)
GERAL = re.compile(
    r"^(Institui|Disp[oõ]e sobre|Estabelece|Regulamenta o regime|Cria o (Sistema|Cadastro))[^.;]{0,40}"
    r"(Estatuto|marco legal|Pol[ií]tica Nacional|Sistema Nacional|C[oó]digo|direitos d[aoe]|regime|prote[cç][aã]o)",
    re.I,
)


def classifica(ementa, tipo):
    """Devolve (prioridade, motivo). prioridade em alta|media|baixa|ignorar."""
    e = " ".join((ementa or "").split())
    if tipo == "EMC":
        return "alta", "emenda constitucional"
    if IGNORAR.search(e):
        return "ignorar", "fora do escopo (homenagem, data, orçamento, cargos, bens)"
    nums = set(re.findall(r"(?:Lei(?: Complementar)?|Decreto-Lei) n[ºo°]s? ?(\d{1,2}\.\d{3}|\d{1,3})\b", e))
    nums |= set(re.findall(r"(?:,| e) (\d{1,2}\.\d{3}), de \d", e))
    if nums & LEIS_DE_PROVA:
        return "alta", "altera lei de prova (" + ", ".join(sorted(nums & LEIS_DE_PROVA)) + ")"
    m = NOMEADAS.search(e)
    if m:
        return "alta", "altera " + m.group(0)
    if PENAL.search(e):
        return "alta", "matéria penal"
    m = TEMAS.search(e)
    if m:
        return "alta", "tema de prova (" + m.group(0).lower() + ")"
    if GERAL.search(e):
        return "media", "norma geral nova"
    return "baixa", "ajuste setorial"


def baixa(ano, tipo, tentativas=3):
    req = urllib.request.Request(URL.format(ano=ano, tipo=tipo), headers={"Accept": "application/json", "User-Agent": UA})
    erro = None
    for i in range(tentativas):
        try:
            with urllib.request.urlopen(req, timeout=60) as r:
                return json.load(r)
        except Exception as ex:  # rede instável: tenta de novo
            erro = ex
            time.sleep(5 * (i + 1))
    raise RuntimeError(f"Senado {tipo}/{ano}: {erro}")


def baixa_texto(url):
    req = urllib.request.Request(url, headers={"User-Agent": UA})
    with urllib.request.urlopen(req, timeout=60) as r:
        return r.read().decode("utf-8", "replace")


ATO = re.compile(
    r"(Lei Complementar|Lei|Medida Provis[oó]ria|Emenda Constitucional)\s+n?[ºo°]?\s*([\d.]+)(?:\s*,?\s*de\s*(\d{1,2})[./](\d{1,2})[./](\d{4}))?",
    re.I,
)


def resenha(ano, mes):
    """Atos do mês na resenha da Presidência: [{_tipo, numero, dataassinatura, ementa, dou, url}]. Tolerante ao HTML."""
    import html as h
    pag = baixa_texto(RESENHA.format(ano=ano, mes=mes, nome=MESES[mes - 1]))
    out = []
    for linha in re.findall(r"<tr[^>]*>(.*?)</tr>", pag, re.S | re.I):
        celulas = re.findall(r"<td[^>]*>(.*?)</td>", linha, re.S | re.I)
        if len(celulas) < 2:
            continue
        dou = " ".join(h.unescape(re.sub(r"<[^>]+>", " ", celulas[0])).split())
        for trecho in re.split(r"<br\s*/?>|</p>|<li", celulas[-1], flags=re.I):
            link = re.search(r'href="([^"]*ccivil_03[^"]*)"', trecho, re.I)
            txt = " ".join(h.unescape(re.sub(r"<[^>]+>", " ", trecho)).split())
            m = ATO.search(txt)
            if not link or not m or re.search(r"mensagem|veto", txt[: m.start() + 20], re.I):
                continue
            nome = m.group(1).lower()
            tipo = "LCP" if "complementar" in nome else "MPV" if "medida" in nome else "EMC" if "emenda" in nome else "LEI"
            data = f"{int(m.group(3)):02d}/{int(m.group(4)):02d}/{m.group(5)}" if m.group(5) else ""
            ementa = re.sub(r"^[\s.\-–—:]+", "", txt[m.end():]).strip()
            url = link.group(1)
            if url.startswith("/"):
                url = "https://www.planalto.gov.br" + url
            out.append({"_tipo": tipo, "numero": m.group(2).replace(".", ""), "dataassinatura": data, "anoassinatura": m.group(5) or str(ano),
                        "ementa": ementa, "dou": dou, "url": url, "normaNome": f"{m.group(1)} nº {m.group(2)}" + (f" de {data}" if data else "")})
    return out


def documentos(dados):
    lista = (dados.get("ListaDocumento") or {}).get("documentos") or {}
    d = lista.get("documento") or []
    return d if isinstance(d, list) else [d]


def data_iso(s):
    try:
        return dt.datetime.strptime(s, "%d/%m/%Y").date().isoformat()
    except (TypeError, ValueError):
        return ""


def slug(doc):
    """lei-15438-2026, lc-224-2026, mp-1332-2025, ec-140-2026 (mesmo nome do arquivo em leis-novas/)."""
    pre = {"LEI": "lei", "LCP": "lc", "MPV": "mp", "EMC": "ec"}[doc["_tipo"]]
    ano = (doc.get("anoassinatura") or data_iso(doc.get("dataassinatura"))[:4])
    return f"{pre}-{doc.get('numero', '').replace('.', '')}-{ano}"


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--estado", required=True)
    ap.add_argument("--desde", default="2026-12-01", help="normas assinadas antes desta data ficam como 'anterior'")
    ap.add_argument("--main", default=".", help="clone do main, para ver quais já têm página em leis-novas/")
    ap.add_argument("--offline", nargs="*", help="arquivos JSON já baixados (teste), no lugar do Senado")
    a = ap.parse_args()

    hoje = dt.date.today()
    anos = [hoje.year] + ([hoje.year - 1] if hoje.month == 1 else [])
    docs, falhas = [], []
    if a.offline:
        for arq in a.offline:
            tipo = next((t for t in TIPOS if t.lower() in os.path.basename(arq).lower()), "LEI")
            for d in documentos(json.load(open(arq, encoding="utf-8"))):
                d["_tipo"] = tipo
                docs.append(d)
    else:
        meses = [(hoje.year, hoje.month)] + ([(hoje.year - 1, 12)] if hoje.month == 1 else [(hoje.year, hoje.month - 1)])
        for ano, mes in meses:
            try:
                docs.extend(resenha(ano, mes))
            except Exception as ex:  # Presidência fora do ar ou bloqueando o GitHub: o Senado cobre
                falhas.append(f"Resenha {mes:02d}/{ano}: {ex}")
        for ano in anos:
            for tipo in TIPOS:
                try:
                    for d in documentos(baixa(ano, tipo)):
                        d["_tipo"] = tipo
                        d["url"] = f"https://legis.senado.leg.br/norma/{d['id']}" if d.get("id") else ""
                        docs.append(d)
                except RuntimeError as ex:
                    falhas.append(str(ex))
    if falhas and not docs:
        print("\n".join(falhas), file=sys.stderr)
        sys.exit(2)  # Senado fora do ar ou bloqueando o GitHub: o workflow fica vermelho e alguém olha

    os.makedirs(a.estado, exist_ok=True)
    arq_estado = os.path.join(a.estado, "estado.json")
    estado = json.load(open(arq_estado, encoding="utf-8")) if os.path.exists(arq_estado) else {"normas": {}}
    normas = estado.setdefault("normas", {})
    paginas = {os.path.splitext(f)[0] for f in os.listdir(os.path.join(a.main, "leis-novas"))} if os.path.isdir(os.path.join(a.main, "leis-novas")) else set()
    # Normas que a rotina leu e decidiu não virar página (ex.: o trecho de prova foi vetado): {slug: motivo}
    arq_fora = os.path.join(a.main, "ferramentas", "leis-novas", "fora.json")
    fora = json.load(open(arq_fora, encoding="utf-8")) if os.path.exists(arq_fora) else {}

    novas = 0
    for d in docs:
        s = slug(d)
        data = data_iso(d.get("dataassinatura"))
        if s in normas:  # a outra lista completa o que faltou (ementa, data, link oficial)
            n = normas[s]
            for campo, valor in (("ementa", " ".join((d.get("ementa") or "").split())), ("data", data), ("dou", d.get("dou", ""))):
                if valor and not n.get(campo):
                    n[campo] = valor
            if d.get("url") and d["url"] not in n.setdefault("fontes", []):
                n["fontes"].append(d["url"])
            if n.get("status") in ("registrada", "pendente") and n.get("ementa"):
                prio, motivo = classifica(n["ementa"], n["tipo"])  # ementa chegou depois: reclassifica
                n["prioridade"], n["motivo"] = prio, motivo
                n["status"] = "pendente" if prio in ("alta", "media") else "registrada"
        if s not in normas:
            prio, motivo = classifica(d.get("ementa"), d["_tipo"])
            normas[s] = {
                "nome": d.get("normaNome") or s,
                "tipo": d["_tipo"],
                "numero": d.get("numero"),
                "data": data,
                "ementa": " ".join((d.get("ementa") or "").split()),
                "dou": d.get("dou", ""),
                "fontes": [d["url"]] if d.get("url") else [],
                "apelido": (d.get("apelido") or "").split(",", 1)[-1].strip() if "," in (d.get("apelido") or "") else "",
                "prioridade": prio,
                "motivo": motivo,
                "visto_em": hoje.isoformat(),
                "status": "anterior" if data and data < a.desde else ("pendente" if prio in ("alta", "media") else "registrada"),
            }
            novas += 1
        if s in paginas:
            normas[s]["status"] = "publicada"

    for s, motivo in fora.items():
        if s in normas and normas[s]["status"] != "publicada":
            normas[s]["status"] = "fora"
            normas[s]["motivo_fora"] = motivo

    pend = sorted((k for k, v in normas.items() if v["status"] == "pendente"), key=lambda k: (normas[k]["prioridade"] != "alta", normas[k]["data"]))
    estado["atualizado"] = dt.datetime.now(dt.timezone.utc).strftime("%Y-%m-%dT%H:%MZ")
    estado["pendentes"] = pend
    estado["falhas"] = falhas
    with open(arq_estado, "w", encoding="utf-8") as f:
        json.dump(estado, f, ensure_ascii=False, indent=1, sort_keys=True)
        f.write("\n")
    print(f"{len(docs)} normas lidas, {novas} novas no estado, {len(pend)} pendentes de página.")
    for k in pend:
        v = normas[k]
        print(f"  [{v['prioridade']}] {v['nome']}: {v['ementa'][:110]}  ({v['motivo']})")
    if falhas:
        print("Falhas parciais:\n  " + "\n  ".join(falhas))


if __name__ == "__main__":
    main()
