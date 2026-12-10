#!/usr/bin/env python3
"""Copia o texto integral de uma norma nova para leis-novas/<slug>.json (campo "texto"), sem passar pelo modelo de IA.

Fonte: a publicação no Senado (legis.senado.leg.br/norma/<id>/publicacao/<id>), que abre do GitHub e do container.
Decisão do Jonatan em 10/12/2026: a página da lei nova traz o texto integral, com o comentário (como a lei seca).

Uso: python3 -I ferramentas/leis-novas/texto.py leis-novas/<slug>.json [URL]   (sem URL, usa o campo "fonte")
     python3 -I ferramentas/leis-novas/texto.py --arquivo pagina.html leis-novas/<slug>.json   (HTML já baixado)
"""
import argparse
import html
import json
import re
import sys
import urllib.request

UA = "Mozilla/5.0 (compatible; tp-leis-novas/1.0)"


def baixa(url):
    req = urllib.request.Request(url, headers={"User-Agent": UA})
    with urllib.request.urlopen(req, timeout=60) as r:
        return r.read().decode("utf-8", "replace")


def paragrafos(pag):
    """Lista de {"t": texto} da epígrafe até antes do fecho ("Brasília, ..."); trechos entre aspas ganham "cit": true."""
    corpo = pag[pag.find("<body"):]
    out, dentro, comecou = [], False, False
    for cls, miolo in re.findall(r'<p(?:\s+class="([^"]*)")?[^>]*>(.*?)</p>', corpo, re.S | re.I):
        t = " ".join(html.unescape(re.sub(r"<[^>]+>", "", miolo)).split())
        if not t:
            continue
        if not comecou:
            if "Epigrafe" in (cls or "") or re.match(r"^(LEI|EMENDA CONSTITUCIONAL|MEDIDA PROVIS[ÓO]RIA)\b.*\bN[ºo°]", t):
                comecou = True
            else:
                continue
        if "LocalDataFecho" in (cls or "") or re.match(r"^Bras[ií]lia, \d", t):
            break
        t = re.sub(r"^Art\.\s+(\d)", r"Art. \1", t)
        abre = t.startswith(("“", '"'))
        item = {"t": t}
        if dentro or abre:
            item["cit"] = True
        if abre:
            dentro = True
        if dentro and re.search(r"[”\"]\s*(\(NR\)|\(AC\))?\s*$", t) and not (abre and len(t) < 3):
            dentro = False
        out.append(item)
    return out


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("json")
    ap.add_argument("url", nargs="?")
    ap.add_argument("--arquivo")
    a = ap.parse_args()
    d = json.load(open(a.json, encoding="utf-8"))
    pag = open(a.arquivo, encoding="utf-8", errors="replace").read() if a.arquivo else baixa(a.url or d.get("fonte", ""))
    ps = paragrafos(pag)
    if len(ps) < 3:
        sys.exit("Não achei o texto da norma nessa página (use a publicação do Senado).")
    d["texto"] = ps
    with open(a.json, "w", encoding="utf-8") as f:
        json.dump(d, f, ensure_ascii=False, indent=1)
        f.write("\n")
    print(f"{len(ps)} parágrafos gravados em {a.json}.")


if __name__ == "__main__":
    main()
