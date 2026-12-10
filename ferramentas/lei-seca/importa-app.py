#!/usr/bin/env python3
"""Traz para a lei seca do site TODAS as normas do acervo do app que ainda não estão aqui (Jonatan, 10/12/2026).

Cria só o arquivo da lei (lei-seca/<slug>.json, sem artigos comentados); o texto vem depois pelo atualiza.py.
Comentário é outra frente: a página de lei sem comentário fica fora do Google (tpl_indexavel), porque é cópia
do texto oficial; serve ao leitor e ao app.

Uso: python3 -I ferramentas/lei-seca/importa-app.py --app ../tchaupobreza/codigo-fonte [--seco]
Imprime os arquivos criados. Nunca altera arquivo que já existe.
"""
import argparse
import json
import re
import unicodedata
from pathlib import Path

RAIZ = Path(__file__).resolve().parents[2]
LS = RAIZ / "lei-seca"
# Mesmo padrão do endereço das normas novas (includes/leis-novas.php): slug de lei seca não pode casar com ele.
NORMA_NOVA = re.compile(r"^(?:lei|lc|mp|ec)-[0-9]+-[0-9]{4}$")
MASC = ("código", "estatuto", "regimento", "pacto", "plano", "marco", "decreto", "provimento", "tratado", "acordo")


def slugify(s):
    s = re.sub(r"(?<=\d)\.(?=\d)", "", re.sub(r"\bn[º°o]\.?\s*", "", s))
    s = unicodedata.normalize("NFKD", s).encode("ascii", "ignore").decode().lower()
    s = re.sub(r"\([^)]*\)", " ", s) if len(s) > 60 else s
    s = re.sub(r"[^a-z0-9]+", "-", s).strip("-")
    return s[:70].rsplit("-", 1)[0] if len(s) > 70 else s


def nomes_app(app):
    src = (app / "src/data/law-names.ts").read_text(encoding="utf-8")
    const = dict(re.findall(r"(\w+)='([^']*)'", src.split("export", 1)[0]))
    out = {}
    for lid, nome, esp in re.findall(r"'([^']+)':\['([^']*)',([^\]]*)\]", src):
        esp = esp.strip()
        out[lid] = (nome, const.get(esp, esp.strip("'\"")))
    return out


def especie_do_titulo(t):
    m = re.match(r"(Lei Complementar|Lei|Decreto-Lei|Decreto|Resolução \w+|Provimento \w+|Emenda Constitucional|Portaria \w*|Instrução Normativa \w*)", t)
    return m.group(1) if m else ""


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--app", required=True, type=Path)
    ap.add_argument("--seco", action="store_true", help="só lista, não grava")
    a = ap.parse_args()
    idx = json.loads((a.app / "src/data/legal-index.json").read_text(encoding="utf-8"))
    nomes = nomes_app(a.app)
    ja = {}
    for f in LS.glob("*.json"):
        d = json.loads(f.read_text(encoding="utf-8"))
        ja[d.get("id_app")] = d["slug"]
    usados = set(ja.values())
    criados = []
    for i, x in enumerate(sorted(idx, key=lambda x: -(x.get("count") or 0))):
        if x["id"] in ja:
            continue
        titulo = re.sub(r"\s+e suas altera[çc][õo]es.*$", "", x["title"]).strip()
        num = x.get("number") or ""
        if x["id"] in nomes:
            nome, esp = nomes[x["id"]]
        else:
            m = re.match(r"^(.*?)\s*\((.+)\)\s*$", titulo)
            nome = (m.group(2)[0].upper() + m.group(2)[1:]) if m else titulo
            esp = especie_do_titulo(titulo)
        sigla = (f"{esp} {num}".strip() if esp and num and esp[0].isupper() and not esp.startswith(("CF", "CE")) else esp or num) or nome
        sigla = re.sub(r"/\d{4}$", "", sigla) if re.match(r"^(Lei|LC|Decreto|Decreto-Lei)\b", sigla) else sigla
        slug = slugify(nome)
        if NORMA_NOVA.match(slug):
            slug = re.sub(r"^(lei|lc|mp|ec)-", lambda m: {"lei": "lei-federal-", "lc": "lei-complementar-"}.get(m.group(1), m.group(0)), slug)
        if NORMA_NOVA.match(slug) or slug in usados:
            slug = slugify(nome + " " + num.replace(".", "").replace("/", " "))
        if NORMA_NOVA.match(slug) or slug in usados:
            slug = slugify("norma " + x["id"])
        usados.add(slug)
        prep = "do" if nome.lower().startswith(MASC) else "da"
        norma = titulo if titulo != nome else f"{esp} nº {num}".strip()
        d = {
            "slug": slug,
            "titulo": f"{nome} ({sigla}) atualizada" if sigla and sigla != nome else f"{nome} atualizada",
            "lei": nome,
            "sigla": sigla,
            "prep": prep,
            "norma": norma,
            "id_app": x["id"],
            "especie": esp,
            "descricao": f"{nome} inteira, com o texto em vigor, o número de questões e a jurisprudência de cada artigo e o link para praticar no app.",
            "ordem": 100 + i,
            "artigos": [],
            "fonte": x.get("sourceUrl", ""),
        }
        criados.append(slug)
        if not a.seco:
            (LS / f"{slug}.json").write_text(json.dumps(d, ensure_ascii=False, indent=1) + "\n", encoding="utf-8")
    print("\n".join(criados))
    print(f"# {len(criados)} normas novas na lei seca", flush=True)


if __name__ == "__main__":
    main()
