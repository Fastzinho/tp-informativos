#!/usr/bin/env python3
"""Selos da lei seca (pedido do Jonatan em 06-07/12/2026): marcas curtas no card do artigo, com fonte e conferidas.

Dois tipos de selo, num arquivo por lei (lei-seca/selos/<lei>.json):
- À mão ("selos"): hediondo, ação penal fora da regra, prazo (decadência/prescrição). Cada um tem alcance, fonte com
  trecho literal e a revisão do artigo em que foi conferido. Revisão diferente = o site esconde o selo (trava).
- Calculados ("auto", nunca editar): "Alterado" (data da redação mais nova, pelas notas oficiais do texto) e
  "Benefícios em tese" (transação penal, suspensão condicional do processo e ANPP pela pena cominada de cada figura).

Uso:
  python3 ferramentas/lei-seca/selos.py --gera            # recalcula o "auto" de todas as leis (depois do atualiza.py)
  python3 ferramentas/lei-seca/selos.py                   # confere (roda no workflow Lei seca; sem o app)
  python3 ferramentas/lei-seca/selos.py --app ../tchaupobreza/codigo-fonte   # confere também as fontes de outras leis
                                                          # (Lei 8.072, 9.099...) e o rol de hediondos ida e volta
Sai com erro (1) quando há problema; avisos não reprovam.
"""
import argparse
import json
import re
import sys
import unicodedata
from datetime import date
from pathlib import Path

RAIZ = Path(__file__).resolve().parents[2]
TEXTO = RAIZ / "lei-seca" / "texto"
SELOS = RAIZ / "lei-seca" / "selos"
TIPOS = {"hediondo", "acao", "prazo"}
# Leis com crimes: só nelas se calcula "Benefícios em tese".
PENAIS = {"codigo-penal", "estatuto-da-crianca-e-do-adolescente", "codigo-de-defesa-do-consumidor"}
LEI_8072 = "n8072-1990"
ACAO_LEIS = {"codigo-penal"}  # leis em que toda frase de ação penal precisa de selo (1ª leva: só o CP)

# ---------------------------------------------------------------- texto em dispositivos (mesma divisão do site/app)
S = r"[\s ﻿]"
R_CAPUT = re.compile(r"^(Art(?:igo)?\.?" + S + r"*\d[\d.]*" + S + r"*[º°o]?(?:" + S + r"*[-–]" + S + r"*[A-Z]+)?\.?)")
R_PAR = re.compile(r"^(§" + S + r"*\d+[º°o]?(?:" + S + r"*[-–]" + S + r"*[A-Z]+)?\.?|Par[áa]grafo [úu]nico\.?)", re.I)
R_INC = re.compile(r"^([IVXLCDM]+(?:" + S + r"*[-–]" + S + r"*[A-Z]+)?)" + S + r"*[-–—]")
R_ALI = re.compile(r"^([a-z]\))")
R_PENA = re.compile(r"^Pena" + S + r"*[-–—:]")


def norm_rot(r):
    """'§ 2º-A.' -> '§ 2º-A'; 'Parágrafo único.' -> 'Parágrafo único'; '§2º' -> '§ 2º'."""
    r = re.sub(S + "+", " ", r.strip()).rstrip(".").strip()
    r = re.sub(r"^§\s*", "§ ", r)
    r = re.sub(r"(\d)[°o]", r"\1º", r)
    r = re.sub(r"\s*[-–]\s*", "-", r)
    if r.lower().startswith("parágrafo") or r.lower().startswith("paragrafo"):
        return "Parágrafo único"
    return r


def linhas(texto):
    """Lista de (tipo, rótulo, caminho, texto). caminho = 'caput', '§ 2º', '§ 1º, IV' (inciso dentro do parágrafo)."""
    t = re.sub(r"(\d)o(?![\wÀ-ÿ\d])", r"\1º", texto)
    out, par, inc = [], "caput", ""
    for l in t.split("\n\n"):
        l = l.strip()
        if not l:
            continue
        if R_CAPUT.match(l):
            par, inc, k, rot = "caput", "", "caput", "caput"
        elif R_PAR.match(l):
            par, inc, k = norm_rot(R_PAR.match(l).group(1)), "", "par"
            rot = par
        elif R_INC.match(l):
            inc, k = norm_rot(R_INC.match(l).group(1)), "inc"
            rot = inc
        elif R_ALI.match(l):
            k, rot = "ali", R_ALI.match(l).group(1)
        elif R_PENA.match(l):
            k, rot = "pena", "pena"
        else:
            k, rot = "outro", ""
        cam = par + (", " + inc if inc and k in ("inc", "ali") else "")
        out.append((k, rot, cam, l))
    return out


def dispositivos(texto):
    """Caminhos existentes no artigo ('caput', '§ 1º', '§ 1º, IV'...)."""
    return {c for k, r, c, l in linhas(texto) if k in ("caput", "par", "inc")}


# ---------------------------------------------------------------- "Alterado em"
NOTA = re.compile(r"\(([^()]*(?:\([^()]*\)[^()]*)*)\)")
MUDA = re.compile(r"reda[çc][ãa]o|acrescid|inclu[íi]d|revogad|transformad|renumerad|mantido pelo Congresso|nome jur[íi]dico", re.I)
# A CF do app traz só o ano ("Emenda Constitucional nº 141, de 2026"): a data vem de DATA_EC; na falta, 31/12 daquele ano.
# Data real das emendas recentes (quadro de emendas do Planalto, conferido em 07/12/2026). Sem isso o selo
# mostrava 31/12 do ano, data futura (EC 142, de 3/12/2026, aparecia como "alterado em 31/12/2026").
# Emenda nova: somar aqui no mesmo PR que atualiza a CF (roteiro VIGIA.md do app).
DATA_EC = {"128": date(2022, 12, 22), "129": date(2023, 7, 5), "130": date(2023, 10, 3), "131": date(2023, 10, 3),
           "132": date(2023, 12, 20), "133": date(2024, 8, 22), "134": date(2024, 9, 24), "135": date(2024, 12, 20),
           "136": date(2025, 9, 9), "137": date(2025, 12, 9), "138": date(2025, 12, 19), "139": date(2026, 5, 5),
           "140": date(2026, 10, 16), "141": date(2026, 10, 16), "142": date(2026, 12, 3), "143": date(2026, 12, 11)}
JANELA = 3  # anos guardados no "auto" (o site mostra só os últimos 12 meses)


# Data da norma logo depois dela ("de 24/3/2026", "de 1º/7/2026", "de 3/6/ 2026"); nunca a do DOU ou da vigência.
NORMA_D = re.compile(r"(Lei Complementar|Lei|Emenda Constitucional|Medida Provis[óo]ria|Decreto-Lei)\s+n[º°o]\.?\s*([\d.]+),?\s+de\s+"
                     r"(?:(\d{1,2})[º°o]?/(\d{1,2})/\s*(\d{4})|(\d{4})\b)")
VERBO = [("rev", re.compile(r"revogad", re.I)),
         ("red", re.compile(r"reda[çc][ãa]o|transformad|renumerad", re.I)),
         ("inc", re.compile(r"acrescid|inclu[íi]d|mantido pelo Congresso", re.I))]


def _escopo(nota, k, rot, cam, par):
    """Dispositivo a que a nota se refere. A Câmara põe a nota na última linha do que mudou: "Parágrafo acrescido" num
    inciso vale para o parágrafo inteiro; "Pena com redação" vale para a pena daquele parágrafo."""
    n = nota.lstrip("“\"").lower()
    if n.startswith("artigo"):
        return "artigo", "caput"
    if n.startswith("caput"):
        return "caput", "caput"
    if n.startswith("parágrafo") or n.startswith("paragrafo"):
        return par, par
    if n.startswith("pena"):
        return "pena" + ("" if par == "caput" else " do " + par), par
    if n.startswith("inciso") and k == "ali":
        return cam, cam
    if n.startswith("alínea") and k == "ali":
        return cam + ", " + rot, cam
    if k == "pena":
        return "pena" + ("" if par == "caput" else " do " + par), par
    return cam, cam


def alteracoes(texto):
    """[(data ISO, norma, onde, verbo, linha marcada)] de cada mudança citada nas notas oficiais, a mais nova primeiro.
    verbo: inc (incluiu), red (nova redação, renumeração, transformação), rev (revogou). Uma nota pode trazer várias
    ("acrescido pela Lei X e com redação dada pela Lei Y"): cada norma leva o verbo escrito antes dela."""
    out = []
    par = "caput"
    for ordem, (k, rot, cam, l) in enumerate(linhas(texto)):
        par = cam.split(",")[0] if k in ("caput", "par", "inc", "ali", "pena", "outro") else par
        for m in NOTA.finditer(l):
            n = m.group(1)
            if not MUDA.search(n) or re.match(r"\W*(vetad|vide|t[íi]tulo|cap[íi]tulo|se[çc][ãa]o|subse[çc][ãa]o|livro)", n, re.I):
                continue
            onde, marca = _escopo(n, k, rot, cam, par)
            if k == "outro" and len(l) < 160 and not n.lower().startswith(("artigo", "parágrafo", "inciso", "alínea", "pena")):
                onde = cam + " (rubrica)"
            pos = 0
            for nm in NORMA_D.finditer(n):
                trecho = n[pos:nm.start()]
                pos = nm.end()
                verbo = next((v for v, r in VERBO if r.search(trecho)), None)
                if not verbo:
                    continue
                tp, num, dia, mes, ano, so_ano = nm.groups()
                num = num.rstrip(".")
                if so_ano:
                    d_ec = DATA_EC.get(num.replace(".", "")) if tp == "Emenda Constitucional" else None
                    d = d_ec if d_ec and d_ec.year == int(so_ano) else date(int(so_ano), 12, 31)
                else:
                    try:
                        d = date(int(ano), int(mes), int(dia))
                    except ValueError:
                        continue
                if not 1800 < d.year < 2100:
                    continue
                out.append((d.isoformat(), f"{tp} {num}", onde, verbo, marca, ordem))
    out.sort(key=lambda x: (x[0], -x[5]), reverse=True)
    return [x[:5] for x in out]


def _cobre(a, b):
    """a (incluído pela mesma lei) cobre b? '§ 3º' cobre '§ 3º, I', 'pena do § 3º'; 'artigo' cobre tudo."""
    return a == "artigo" or b.startswith(a + ",") or b == "pena do " + a or (a == "caput" and b == "pena")


def resumo_alteracoes(alt, desde):
    """Agrupa as mudanças por norma (mais nova primeiro): {norma, data, inc[], red[], rev[], linhas[]}. Some com
    repetidos e com o que já está coberto por um dispositivo inteiro incluído pela mesma norma."""
    grupos = {}
    for dt, norma, onde, verbo, marca in alt:
        if dt < desde:
            continue
        g = grupos.setdefault((norma, dt), {"norma": norma, "data": dt, "inc": [], "red": [], "rev": [], "linhas": []})
        if onde not in g[verbo]:
            g[verbo].append(onde)
        if marca not in g["linhas"]:
            g["linhas"].append(marca)
    out = []
    for g in sorted(grupos.values(), key=lambda g: g["data"], reverse=True):
        if "caput" in g["inc"]:  # caput incluído = artigo novo
            g["inc"] = ["artigo"]
        inteiros = g["inc"] + g["rev"]
        for v in ("inc", "red", "rev"):
            g[v] = [o for o in g[v] if not any(_cobre(i, o) for i in inteiros if i != o)]
        if g["red"] and g["inc"]:
            g["red"] = [o for o in g["red"] if o not in g["inc"]]
        out.append({k: v for k, v in g.items() if v})
    return out


# ---------------------------------------------------------------- "Benefícios em tese" pela pena
NUM = {"um": 1, "uma": 1, "dois": 2, "duas": 2, "três": 3, "tres": 3, "quatro": 4, "cinco": 5, "seis": 6, "sete": 7,
       "oito": 8, "nove": 9, "dez": 10, "onze": 11, "doze": 12, "treze": 13, "quatorze": 14, "catorze": 14,
       "quinze": 15, "dezesseis": 16, "dezessete": 17, "dezoito": 18, "dezenove": 19, "vinte": 20, "trinta": 30,
       "quarenta": 40, "cinquenta": 50, "cinqüenta": 50}
UN = {"dia": 1 / 360, "dias": 1 / 360, "mês": 1 / 12, "mes": 1 / 12, "meses": 1 / 12, "ano": 1, "anos": 1}
_PAL = "|".join(sorted(NUM, key=len, reverse=True))
R_NUM = r"(\d+|(?:vinte|trinta|quarenta) e (?:" + _PAL + r")|" + _PAL + r")"
R_FAIXA = re.compile(r"(reclus[ãa]o|deten[çc][ãa]o)\s*,?\s*de\s+" + R_NUM + r"(?:\s+(dias?|m[eê]s(?:es)?|anos?))?\s+a\s+"
                     + R_NUM + r"\s+(dias?|m[eê]s(?:es)?|anos?)", re.I)
VIOLENTO = re.compile(r"viol[êe]ncia|grave amea[çc]a|\bamea[çc]a|\bmatar\b|integridade corporal|les[ãa]o corporal|resulta (?:a )?morte|\bmorte\b", re.I)


def valor(n):
    n = n.lower()
    if n.isdigit():
        return int(n)
    return sum(NUM[p] for p in n.split(" e "))


def limpa_pena(s):
    s = re.sub(r"\(([^()]*?(?:Lei|Reda|Pena acrescida|Pena com|Inclu)[^()]*)\)", "", s)  # notas
    s = re.sub(r"(\d+)\s*\(\s*[a-zçãéêíóú ]+?\s*(anos|meses|dias)?\s*\)", lambda m: m.group(1) + (" " + m.group(2) if m.group(2) else ""), s, flags=re.I)
    return re.sub(r"\s+", " ", s)


def faixa(s):
    """(mínimo, máximo) em anos de uma cominação; ('multa', 0, 0) se só multa; None se não entende."""
    s = limpa_pena(s)
    m = R_FAIXA.search(s)
    if m:
        a, ua, b, ub = valor(m.group(2)), (m.group(3) or m.group(5)).lower(), valor(m.group(4)), m.group(5).lower()
        return (a * UN[ua], b * UN[ub], m.group(1).lower())
    if re.match(r"^Pena" + S + r"*[-–—:]" + S + r"*multa(?:\.|,|$)", s.strip(), re.I):
        return (0, 0, "multa")
    return None


def fmt_pena(mn, mx, esp):
    def u(v):
        if v >= 1 and abs(v - round(v)) < 1e-6:
            return f"{round(v)} ano" + ("s" if round(v) > 1 else "")
        if v * 12 >= 1 and abs(v * 12 - round(v * 12)) < 1e-6:
            return f"{round(v * 12)} " + ("mês" if round(v * 12) == 1 else "meses")
        return f"{round(v * 360)} dias"
    if esp == "multa":
        return "só multa"
    a, b = u(mn), u(mx)
    if a.split(" ")[1].rstrip("s") == b.split(" ")[1].rstrip("s") and a.split(" ")[1] in ("anos", "ano", "meses", "mês", "dias"):
        a = a.split(" ")[0]  # "2 a 8 anos"
    return f"{esp}, {a} a {b}"


def figuras(texto):
    """Cada cominação de pena com o dispositivo a que pertence: [(caminho, min, max, espécie, texto da figura)]."""
    out, ult = [], {}
    ls = linhas(texto)
    for k, rot, cam, l in ls:
        base = cam.split(",")[0]
        if k in ("caput", "par"):
            ult[base] = l
        alvo = None
        if k == "pena":
            alvo = l
        elif k == "par" and re.search(r"\bpena (?:é|será) de (?:reclus|deten)", l, re.I):
            alvo = l
        if not alvo:
            continue
        f = faixa(alvo if k == "pena" else "Pena - " + alvo[alvo.lower().find("reclus") if "reclus" in alvo.lower() else alvo.lower().find("deten"):])
        if f:
            out.append((base, f[0], f[1], f[2], ult.get(base, "")))
    return out


def beneficios(texto):
    """Por figura: transação (pena máxima até 2 anos), sursis processual (mínima até 1 ano), ANPP (mínima < 4 anos e
    sem violência/grave ameaça). 's' = cabe em tese pela pena; 'n' = não; 'v' = depende (tipo com violência/ameaça)."""
    figs = figuras(texto)
    caput = next((l for k, r, c, l in linhas(texto) if k == "caput"), "")
    out = []
    for cam, mn, mx, esp, txt in figs:
        viol = bool(VIOLENTO.search(caput)) or bool(VIOLENTO.search(txt))
        out.append({"onde": cam, "pena": fmt_pena(mn, mx, esp),
                    "t": "s" if mx <= 2 + 1e-9 else "n",
                    "s": "s" if mn <= 1 + 1e-9 else "n",
                    "a": ("v" if viol else "s") if mn < 4 - 1e-9 else "n"})
    return out


def crime(slug, rotulo):
    """No ECA só os arts. 228 a 244-B são crimes (do 245 em diante são infrações administrativas, sem estes benefícios)."""
    if slug != "estatuto-da-crianca-e-do-adolescente":
        return True
    n = int(re.sub(r"\D", "", rotulo.split("-")[0]) or 0)
    return 228 <= n <= 244


# ---------------------------------------------------------------- arquivos
def artigos(slug):
    d = json.loads((TEXTO / f"{slug}.json").read_text(encoding="utf-8"))
    arts = {}

    def walk(x):
        if isinstance(x, dict):
            if "unit" in x and "texto" in x and "revisao" in x:
                arts[x["unit"]] = x
            for v in x.values():
                walk(v)
        elif isinstance(x, list):
            for v in x:
                walk(v)
    walk(d)
    return arts


def le(slug):
    f = SELOS / f"{slug}.json"
    return json.loads(f.read_text(encoding="utf-8")) if f.exists() else {"lei": slug, "selos": [], "ignorar": {}}


def grava(slug, d):
    SELOS.mkdir(exist_ok=True)
    ordem = ["lei", "LEIA", "selos", "ignorar", "pratica", "auto"]
    d = {k: d[k] for k in ordem if k in d} | {k: v for k, v in d.items() if k not in ordem}
    (SELOS / f"{slug}.json").write_text(json.dumps(d, ensure_ascii=False, indent=1) + "\n", encoding="utf-8")


def gera(slug):
    arts = artigos(slug)
    d = le(slug)
    d["LEIA"] = "Selos da lei seca. 'selos', 'ignorar' e 'pratica' à mão; 'auto' gerado por ferramentas/lei-seca/selos.py --gera (não editar). Regra: lei-seca/LEIA-ME.md, seção 9."
    auto = {}
    for u, a in arts.items():
        if a.get("revogado"):
            continue
        x = {"rev": a["revisao"]}
        leis = resumo_alteracoes(alteracoes(a["texto"]), f"{date.today().year - JANELA + 1}-01-01")
        if leis:
            x["alterado"] = {"data": leis[0]["data"], "leis": leis}
        if slug in PENAIS and crime(slug, a["rotulo"]):
            b = beneficios(a["texto"])
            if b:
                x["beneficios"] = b
        if len(x) > 1:
            auto[u] = x
    d["auto"] = auto
    grava(slug, d)
    return len(auto)


# ---------------------------------------------------------------- conferência
def app_unidades(app):
    cache = {}

    def unid(uid):
        lei = re.match(r"^(n[\w]+-\d{4})-art", uid)
        if not lei:
            return None
        lei = lei.group(1)
        if lei not in cache:
            f = Path(app) / "public" / "legal" / f"{lei}.json"
            cache[lei] = {u["id"]: u for u in json.loads(f.read_text(encoding="utf-8"))["units"]} if f.exists() else {}
        return cache[lei].get(uid)
    return unid


def sem_acento(s):
    return "".join(c for c in unicodedata.normalize("NFD", s) if unicodedata.category(c) != "Mn")


AC_FRASE = re.compile(r"procede[- ]se mediante|somente se procede|a[çc][ãa]o penal (?:depende|ser[áa] incondicionada|p[úu]blica incondicionada)", re.I)
PRAZO_FRASE = re.compile(r"[Dd]ecai|decad[êe]ncia|decadencial|[Pp]rescreve|prescri[çc][ãa]o ocorre|[Ee]xtingue-se,? em|caducar[áa]|imprescrit[íi]vel|(?:anula|pleite|requer|propost|impugnar)[^.;:]{0,90}\b(?:dias|anos?|meses)\b|\b(?:dias|anos?|meses)\b[^.;:]{0,50}(?:anula|pleite)")


def confere(app=None):
    erros, avisos = [], []
    unid = app_unidades(app) if app else None
    hed_selos = set()
    for f in sorted(SELOS.glob("*.json")):
        slug = f.stem
        if not (TEXTO / f"{slug}.json").exists():
            erros.append(f"{f.name}: não há lei-seca/texto/{slug}.json")
            continue
        arts = artigos(slug)
        d = json.loads(f.read_text(encoding="utf-8"))
        cobre = {}
        for i, s in enumerate(d.get("selos", [])):
            ref = f"{f.name} selo {i + 1} ({s.get('rotulo', s.get('unit'))}, {s.get('tipo')})"
            a = arts.get(s.get("unit"))
            if not a:
                erros.append(f"{ref}: artigo {s.get('unit')} não existe no texto da lei")
                continue
            if s.get("tipo") not in TIPOS:
                erros.append(f"{ref}: tipo desconhecido")
            for c in ("texto", "explica", "fonte", "rev", "conferido_em"):
                if not s.get(c):
                    erros.append(f"{ref}: falta '{c}'")
            if len(s.get("texto", "")) > 34 or len(s.get("alcance", "")) > 34:
                erros.append(f"{ref}: texto ou alcance do selo acima de 34 caracteres (o selo é curto; o detalhe vai em 'explica')")
            if len((s.get("explica") or "").split()) > 60:
                erros.append(f"{ref}: 'explica' com mais de 60 palavras")
            if s.get("rev") and s["rev"] != a["revisao"]:
                avisos.append(f"{ref}: o artigo mudou (revisão {s['rev']} -> {a['revisao']}); o selo sai do site até ser revisto")
            disp = dispositivos(a["texto"])
            for l in s.get("linhas", []):
                if l not in disp:
                    erros.append(f"{ref}: linha '{l}' não existe no artigo (existem: {', '.join(sorted(disp))[:200]})")
            for fo in s.get("fonte", []):
                if not fo.get("rotulo"):
                    erros.append(f"{ref}: fonte sem rótulo")
                tr, fu = fo.get("trecho"), fo.get("unit")
                if not fu or not tr:
                    # sem trecho só prazo de critério doutrinário (dito no 'explica') e súmula/enunciado citado pelo nome
                    if s.get("tipo") != "prazo" and not re.match(r"(Súmula|Enunciado|Tema|STF|STJ)\b", fo.get("rotulo", "")):  # prazo sem trecho só quando o critério é doutrinário (dito no 'explica')
                        erros.append(f"{ref}: fonte sem unit/trecho")
                    continue
                cobre.setdefault(fu, []).append(s)
                alvo = arts.get(fu)
                if alvo is None and fu.split("-art-")[0] == s["unit"].split("-art-")[0]:
                    erros.append(f"{ref}: a fonte {fu} não existe nesta lei")
                    continue
                if alvo is None and unid:
                    alvo = unid(fu)
                    if alvo is None:
                        erros.append(f"{ref}: a fonte {fu} não existe no app")
                        continue
                    alvo = {"texto": alvo["text"], "revisao": alvo["revision"]}
                    if fo.get("rev") and fo["rev"] != alvo["revisao"]:
                        avisos.append(f"{ref}: a lei da fonte mudou ({fu}: {fo['rev']} -> {alvo['revisao']}); rever o selo e atualizar 'rev' da fonte")
                if alvo is not None and sem_acento(tr) not in sem_acento(alvo["texto"]):
                    erros.append(f"{ref}: trecho da fonte não está no texto em vigor de {fu}: \"{tr}\"")
            if s.get("tipo") == "hediondo":
                hed_selos.add(s["unit"])
        # Toda frase de ação penal do texto tem selo que a cita como fonte (ou dispensa com motivo).
        ign = d.get("ignorar", {})
        for u, a in arts.items():
            if a.get("revogado"):
                continue
            if slug in ACAO_LEIS and AC_FRASE.search(a["texto"]) and u not in cobre and u not in ign.get("acao", {}):
                erros.append(f"{f.name}: {a['rotulo']} fala de ação penal e nenhum selo o cita como fonte (ou ponha em ignorar.acao com motivo)")
            if slug in ("codigo-civil", "codigo-de-defesa-do-consumidor") and PRAZO_FRASE.search(a["texto"]) \
                    and not any(s["unit"] == u and s["tipo"] == "prazo" for s in d.get("selos", [])) and u not in ign.get("prazo", {}):
                erros.append(f"{f.name}: {a['rotulo']} tem prazo de prescrição/decadência sem selo (ou ponha em ignorar.prazo com motivo)")
        # O "auto" está em dia com o texto?
        velhos = [u for u, x in d.get("auto", {}).items() if u in arts and x.get("rev") != arts[u]["revisao"]]
        if velhos:
            avisos.append(f"{f.name}: 'auto' desatualizado em {len(velhos)} artigo(s); rode selos.py --gera")
        # "Na prática" do selo Alterado (à mão): casa com uma lei do 'auto', curta, e com a trava de revisão.
        grupos = {(u, g["norma"]): g for u, x in d.get("auto", {}).items() for g in x.get("alterado", {}).get("leis", [])}
        feitos = set()
        for i, p_ in enumerate(d.get("pratica", [])):
            ref = f"{f.name} pratica[{i}] {p_.get('unit')} {p_.get('norma')}"
            if any(not p_.get(c) for c in ("unit", "norma", "rev", "texto")):
                erros.append(f"{ref}: falta unit, norma, rev ou texto")
                continue
            if (p_["unit"], p_["norma"]) not in grupos:
                erros.append(f"{ref}: essa lei não aparece nas alterações do artigo (confira o nome da norma no 'auto')")
            if len(p_["texto"].split()) > 25:
                erros.append(f"{ref}: 'Na prática' com mais de 25 palavras")
            if p_["unit"] in arts and p_["rev"] != arts[p_["unit"]]["revisao"]:
                avisos.append(f"{ref}: o artigo mudou (revisão {p_['rev']} -> {arts[p_['unit']]['revisao']}); a frase sai do site até ser revista")
            feitos.add((p_["unit"], p_["norma"]))
        um_ano = date.fromordinal(date.today().toordinal() - 365).isoformat()
        faltam = [k for k, g in grupos.items() if g["data"] >= um_ano and k not in feitos]
        if faltam:
            avisos.append(f"{f.name}: {len(faltam)} alteração(ões) dos últimos 12 meses sem 'Na prática' (ex.: {faltam[0][0]} {faltam[0][1]})")
    # Rol de hediondos ida e volta com a Lei 8.072 (precisa do app).
    if unid:
        rol = rol_hediondos(unid)
        mapa = {"Código Penal": "n2848-1940", "Lei nº 8.069": "n8069-1990"}
        for lei, art in rol:
            u = f"{mapa[lei]}-art-{art.lower()}"
            if u not in hed_selos:
                erros.append(f"Lei 8.072 cita o art. {art} ({lei}) como hediondo e não há selo nele")
        for u in hed_selos:
            if not any(f"{mapa[l]}-art-{a.lower()}" == u for l, a in rol):
                erros.append(f"selo de hediondo em {u}, que não está no rol da Lei 8.072")
    elif not app:
        avisos.append("sem --app: fontes de outras leis (8.072, 9.099...) e o rol de hediondos não foram conferidos")
    return erros, avisos


def rol_hediondos(unid):
    t = unid(f"{LEI_8072}-art-1")["text"]
    t = re.sub(r"\((?:Inciso|Al[íi]nea|Par[áa]grafo|“Caput”|\"Caput\")[^()]*(?:\([^()]*\)[^()]*)*\)", "", t)
    cp, _, pu = t.partition("Parágrafo único")
    out = set()
    for m in re.finditer(r"\(arts?\.\s*(\d+(?:-[A-Z])?)", cp):
        out.add(("Código Penal", m.group(1)))
    for linha in pu.split("\n\n"):
        if "8.069" in linha:
            for m in re.finditer(r"art\.\s*(\d+(?:\s*-\s*[A-Z])?)", linha):
                out.add(("Lei nº 8.069", re.sub(r"\s", "", m.group(1))))
    return sorted(out)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--gera", action="store_true", help="recalcula o 'auto' (Alterado e Benefícios) de todas as leis")
    ap.add_argument("--app", help="pasta codigo-fonte do clone do app (confere fontes de outras leis)")
    o = ap.parse_args()
    if o.gera:
        for f in sorted(TEXTO.glob("*.json")):
            print(f"{f.stem}: {gera(f.stem)} artigos com selo calculado")
    erros, avisos = confere(o.app)
    for a in avisos:
        print("AVISO", a)
    for e in erros:
        print("ERRO", e)
    print(f"selos: {len(erros)} erro(s), {len(avisos)} aviso(s)")
    sys.exit(1 if erros else 0)


if __name__ == "__main__":
    main()
