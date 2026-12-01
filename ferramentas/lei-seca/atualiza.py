#!/usr/bin/env python3
"""Lei seca comentada: traz do app o texto da lei, a revisão, as questões e os julgados de cada artigo.

Uso (com um clone do app em ../tchaupobreza):
  python3 ferramentas/lei-seca/atualiza.py lei-seca/codigo-penal.json --app ../tchaupobreza/codigo-fonte
  python3 ferramentas/lei-seca/atualiza.py lei-seca/codigo-penal.json --app ... --novos 21-40

- Atualiza em cada artigo: texto, revisao, rubrica, questoes (número), questoes_ids e, quando o artigo
  lista chaves em "juris", o texto, o rótulo e o link de cada julgado. Nunca toca no comentário
  (tema, resumo, blocos, revisado_em).
- --novos A-B cria o esqueleto dos artigos A a B (na ordem da lei, sem revogados) com "resumo" vazio.
  Artigo sem resumo não é publicado.
- Se a revisão de um artigo já comentado mudou, avisa: o comentário precisa ser revisto (regra da trava).
O app é privado; o script só copia o que já é público (texto da lei, contagem e ids de questões, julgados).
"""
import argparse
import json
import re
import sys
import unicodedata
from pathlib import Path

NOTA = re.compile(r"\s*\((?:Artigo|Par[áa]grafo|Inciso|Al[íi]nea|Reda[çc][ãa]o|Inclu[íi]d|Acrescid|Nome jur[íi]dico|Vide|Revogad)[^()]*(?:\([^()]*\)[^()]*)*\)\s*$")
FIM_FRASE = re.compile(r"[.:;)\]]$")
ESPECIE = {"sumula": "Súmula {n} do {c}", "sumula-vinculante": "Súmula Vinculante {n}", "informativo": "{c}, Informativo {n}",
           "tese": "{c}, Jurisprudência em Teses {n}", "repetitivo": "{c}, Tema repetitivo {n}", "rg": "{c}, Tema {n} de repercussão geral"}


def carrega_app(app: Path, lei_id: str):
    ler = lambda f: json.loads((app / f).read_text(encoding="utf-8"))
    lei = ler(f"public/legal/{lei_id}.json")
    man = ler("public/questions/manifest.json")
    qs = [q for f in man["files"] for q in ler("public/questions/" + f["file"])]
    prec = {p["key"]: p for r in man.get("reading", []) for p in ler("public/questions/" + r["file"]) if "key" in p}
    jl = ler("public/juris-links.json") if (app / "public/juris-links.json").exists() else {}
    por = {}
    for q in qs:
        u = (q.get("basis") or {}).get("unit")
        if u:
            por.setdefault(u, {})[q["id"]] = 1
    return lei, por, prec, jl


def rubrica_de(u):
    h = [x for x in (u.get("heading") or []) if x and not x.isupper() and not x.startswith("(")]
    return NOTA.sub("", h[-1]).strip() if h else ""


def limpa_units(units):
    """Rubrica do artigo seguinte às vezes vem colada no fim do texto do anterior (ex.: fim do art. 7º do CP)."""
    out = []
    for i, u in enumerate(units):
        u = dict(u)
        partes = u["text"].split("\n\n")
        sobra = partes[-1].strip() if len(partes) > 1 else ""
        if sobra and len(sobra) < 90 and not FIM_FRASE.search(sobra) and not re.match(r"^(§|[IVXL]+ -|[a-z]\)|Pena\s*[-–]|Parágrafo)", sobra):
            u["text"] = "\n\n".join(partes[:-1])
            if i + 1 < len(units) and not rubrica_de(units[i + 1]):
                units[i + 1] = dict(units[i + 1], heading=(units[i + 1].get("heading") or []) + [sobra])
        out.append(u)
    return out


def revogado(u):
    return bool(re.match(r"^Art\. [^ ]+ *\(?Revogad", u["text"])) or "(Revogado" in u["text"][:80]


def numero(rotulo):
    m = re.match(r"Art\. (\d+)", rotulo)
    return int(m.group(1)) if m else -1


def slug_de(rotulo):
    m = re.match(r"Art\. (\d+)(?:º)?(?:-([A-Z]))?", rotulo)
    return f"art-{m.group(1)}{('-' + m.group(2).lower()) if m.group(2) else ''}-comentado"


def julgado(k, prec):
    p = prec.get(k)
    if not p or p.get("status") != "vigente":
        return None
    quem = ESPECIE.get(p.get("species"), "{c} {n}").format(n=p.get("number"), c=p.get("court"))
    return {"k": k, "quem": quem, "texto": (p.get("text") or "").strip(), "url": p.get("url", "")}


ROMANO = re.compile(r"^(PARTE|T[ÍI]TULO|CAP[ÍI]TULO|SE[ÇC][ÃA]O|LIVRO)\s*([IVXLC]+(?:-[A-Z])?|[ÚU]NICO|GERAL|ESPECIAL)?$")


def frase(t):
    t = t.strip().lower()
    for m in ("da ", "do ", "das ", "dos "):
        if t.startswith(m):
            t = t[len(m):]
            break
    return t[:1].upper() + t[1:]


def estrutura(units):
    """Divide a lei em partes navegáveis (um Título por página) a partir dos cabeçalhos em CAIXA ALTA."""
    partes, atual, parte_nome = [], None, "Parte Geral"
    for u in units:
        h = [x for x in (u.get("heading") or []) if x.strip()]
        blocos, i = [], 0
        while i < len(h):
            m = ROMANO.match(h[i].strip())
            if m:
                nome = []
                i += 1
                while i < len(h) and h[i].isupper() and not ROMANO.match(h[i].strip()):
                    nome.append(h[i].strip()); i += 1
                blocos.append((m.group(1), m.group(2) or "", " ".join(nome)))
            else:
                i += 1
        cap = None
        for tipo, num, nome in blocos:
            t = tipo.upper()
            if t == "PARTE":
                parte_nome = "Parte " + num.capitalize()
            elif t.startswith("T"):
                atual = {"parte": parte_nome, "titulo": "Título " + num, "nome": frase(nome) if nome else "", "arts": []}
                partes.append(atual)
            elif t.startswith("CAP"):
                cap = ("Capítulo " + num + (" · " + frase(nome) if nome else "")).strip()
        if atual is None:
            atual = {"parte": parte_nome, "titulo": "Título I", "nome": "", "arts": []}
            partes.append(atual)
        atual["arts"].append((u, cap))
    return partes


def gera_texto(doc, units, por, jl, destino):
    comentados = {x["unit"]: x["slug"] for x in doc.get("artigos", []) if x.get("resumo") and not x.get("revisao_pendente")}
    nomes = doc.get("titulos", {})  # nome dos títulos que a lei não traz no texto (ex.: Título I da Parte Geral do CP)
    out, mapa = [], {}
    for p in estrutura(units):
        chave = p["parte"] + " " + p["titulo"]
        nome = nomes.get(chave) or p["nome"]
        arts = []
        for u, cap in p["arts"]:
            arts.append({"unit": u["id"], "rotulo": u["label"].rstrip("."), "rubrica": rubrica_de(u), "capitulo": cap or "",
                         "texto": u["text"], "revogado": revogado(u), "questoes": len(por.get(u["id"], {})),
                         "julgados": len(jl.get(u["id"], [])), "comentado": comentados.get(u["id"], "")})
        vivos = [a for a in arts if not a["revogado"]]
        slug = re.sub(r"[^a-z0-9]+", "-", unicodedata.normalize("NFKD", (p["parte"] + " " + p["titulo"] + " " + nome).lower()).encode("ascii", "ignore").decode()).strip("-")
        for a in arts:
            mapa[a["unit"]] = slug
        out.append({"slug": slug, "parte": p["parte"], "titulo": p["titulo"], "nome": nome,
                    "de": arts[0]["rotulo"], "ate": arts[-1]["rotulo"], "n": len(vivos),
                    "questoes": sum(a["questoes"] for a in vivos), "artigos": arts})
    vivos = [a for p in out for a in p["artigos"] if not a["revogado"]]
    top = sorted(vivos, key=lambda a: -a["questoes"])[:10]
    texto = {"lei": doc["slug"], "gerado_em": __import__("datetime").date.today().isoformat(),
             "totais": {"artigos": len(vivos), "questoes": sum(a["questoes"] for a in vivos),
                        "com_questao": sum(1 for a in vivos if a["questoes"]), "com_julgado": sum(1 for a in vivos if a["julgados"]),
                        "comentados": len(comentados)},
             "top": [{"unit": a["unit"], "rotulo": a["rotulo"], "rubrica": a["rubrica"], "questoes": a["questoes"], "parte": mapa[a["unit"]], "comentado": a["comentado"]} for a in top],
             "partes": out}
    destino.parent.mkdir(parents=True, exist_ok=True)
    destino.write_text(json.dumps(texto, ensure_ascii=False, separators=(",", ":")) + "\n", encoding="utf-8")
    return len(out)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("arquivo")
    ap.add_argument("--app", required=True, help="pasta codigo-fonte do clone do app")
    ap.add_argument("--novos", help="intervalo de artigos a criar, ex.: 21-40")
    a = ap.parse_args()
    arq = Path(a.arquivo)
    doc = json.loads(arq.read_text(encoding="utf-8"))
    lei, por, prec, jl = carrega_app(Path(a.app), doc["id_app"])
    doc.setdefault("fonte", lei.get("sourceUrl", ""))
    units = limpa_units(lei["units"])
    por_id = {u["id"]: u for u in units}
    arts = doc.setdefault("artigos", [])
    ja = {x["unit"] for x in arts}
    if a.novos:
        de, ate = map(int, a.novos.split("-"))
        for u in units:
            if de <= numero(u["label"]) <= ate and u["id"] not in ja and not revogado(u):
                arts.append({"unit": u["id"], "slug": slug_de(u["label"]), "rotulo": u["label"].rstrip("."), "tema": rubrica_de(u),
                             "resumo": "", "blocos": [], "juris": []})
    ordem = {u["id"]: i for i, u in enumerate(units)}
    arts.sort(key=lambda x: ordem.get(x["unit"], 10**6))
    avisos = 0
    for x in arts:
        u = por_id.get(x["unit"])
        if not u:
            print(f"AVISO {x['unit']}: não existe mais no app", file=sys.stderr); avisos += 1; continue
        if x.get("revisao") and x["revisao"] != u.get("revision") and x.get("resumo"):
            print(f"TRAVA {x['rotulo']}: o texto da lei mudou; revise o comentário e atualize revisado_em", file=sys.stderr); avisos += 1
            x["revisao_pendente"] = True
        x["revisao"] = u.get("revision", "")
        x["rubrica"] = rubrica_de(u)
        x["texto"] = u["text"]
        ids = sorted(por.get(u["id"], {}))
        x["questoes"] = len(ids)
        x["questoes_ids"] = ids
        x["juris"] = [j for j in (julgado(j["k"] if isinstance(j, dict) else j, prec) for j in x.get("juris", [])) if j]
    arq.write_text(json.dumps(doc, ensure_ascii=False, indent=1) + "\n", encoding="utf-8")
    n = gera_texto(doc, units, por, jl, arq.parent / "texto" / arq.name)
    print(f"{len(arts)} artigos, {sum(1 for x in arts if x.get('resumo'))} comentados, {n} partes no texto, {avisos} avisos")


if __name__ == "__main__":
    main()
