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


def cabecalho(t):
    t = t.strip()
    return bool(t) and len(t) < 200 and t.upper() == t and t[:1] not in "\"“'" and "VETADO" not in t and not t.startswith("§") and (
        bool(ROMANO.match(t)) or bool(PRELIM.match(t)) or bool(re.match(r"^(D[OA]S?|E) [A-ZÁÉÍÓÚÂÊÔÃÕÇ]{2}", t)))


def limpa_units(units):
    """Cabeçalhos e rubrica do artigo seguinte às vezes vêm colados no fim do texto do anterior (ex.: fim do art. 7º
    e do art. 52 do CP, art. 250 do CPP). Saem do texto e vão para o cabeçalho do artigo seguinte."""
    rot = lambda t: bool(ROMANO.match(t.strip().upper()))
    out = []
    for i, u in enumerate(units):
        u = dict(u)
        partes = u["text"].split("\n\n")
        cola, rubrica = [], ""
        while len(partes) > 1:
            last = partes[-1].strip()
            if cabecalho(last) or rot(last):
                cola.insert(0, partes.pop().strip())
            elif len(partes) > 2 and rot(partes[-2]) and len(last) < 120 and not FIM_FRASE.search(last) and last[:1] not in "\"“'§":
                cola[0:0] = [partes[-2].strip(), last]
                partes = partes[:-2]
            elif not cola and not rubrica and len(last) < 90 and not FIM_FRASE.search(last) and not re.match(r"^(§|[IVXL]+ -|[a-z]\)|Pena\s*[-–]|Parágrafo|[\"“'])", last):
                partes.pop()
                rubrica = last
            else:
                break
        if cola or rubrica:
            u["text"] = "\n\n".join(partes)
        if i + 1 < len(units) and (cola or (rubrica and not rubrica[:1].islower())):
            h = cola + list(units[i + 1].get("heading") or [])
            if rubrica and not rubrica[:1].islower():
                if not rubrica_de(units[i + 1]):
                    h.append(rubrica)
                elif rubrica.endswith(","):  # nome partido em duas linhas: "Do Imposto ... entre Estados," + "Distrito Federal e Municípios"
                    j = max(k for k, x in enumerate(h) if x and not x.isupper() and not x.startswith("("))
                    h[j] = rubrica + " " + h[j]
            units[i + 1] = dict(units[i + 1], heading=h)
        out.append(u)
    return out


def revogado(u):
    if so_nota_de_revogacao(u):
        return True
    return bool(re.match(r"^Art\. [^ ]+ *(?:\(Revogad|Revogad[oa]\b(?!\s+[a-záéíóúâêôãõç]))", u["text"])) or "(Revogado" in u["text"][:80]


def so_nota_de_revogacao(u):
    """Artigo cujo texto é só a nota entre parênteses de revogação ou veto, ex.: "Art. 231-A. (Artigo acrescido ... e revogado ...)"."""
    m = re.match(r"^Art\. [^ ]+\s*\(([^()]*)\)\s*$", u["text"].strip())
    return bool(m and re.search(r"revogad|vetad", m.group(1), re.I))


def numero(rotulo):
    m = re.match(r"Art\. (\d+)", rotulo)
    return int(m.group(1)) if m else -1


def slug_de(rotulo):
    m = re.match(r"Art\. (\d+)(?:º)?((?:-[A-Z])*)", rotulo)
    return f"art-{m.group(1)}{m.group(2).lower()}-comentado"


def julgado(k, prec):
    p = prec.get(k)
    if not p or p.get("status") != "vigente":
        return None
    quem = ESPECIE.get(p.get("species"), "{c} {n}").format(n=p.get("number"), c=p.get("court"))
    return {"k": k, "quem": quem, "texto": (p.get("text") or "").strip(), "url": p.get("url", "")}


ROMANO = re.compile(r"^(PARTE|SUBT[ÍI]TULO|T[ÍI]TULO|CAP[ÍI]TULO|SE[ÇC][ÃA]O|LIVRO)\s*([IVXLC]+(?:-[A-Z])?|[ÚU]NICO|GERAL|ESPECIAL|PRIMEIRO|SEGUNDO|COMPLEMENTAR)?$")

PRELIM = re.compile(r"^DISPOSI[ÇC](?:[ÃA]O|[ÕO]ES) PRELIMINAR(?:ES)?$")


def frase(t):
    """Nome do título em caixa de frase, com o artigo do original ("DA PRESCRIÇÃO E DA DECADÊNCIA" → "Da prescrição e da decadência")."""
    t = t.strip().lower()
    return t[:1].upper() + t[1:]


def estrutura(units, doc=None):
    """Divide a lei em partes navegáveis (um Título por seção) a partir dos cabeçalhos em CAIXA ALTA.

    A base do app não traz os cabeçalhos que vêm antes do art. 1º (nem alguns no meio da lei): o JSON da lei os
    repõe em "cabecalhos" ({"Art. 1º": ["PARTE GERAL", "TÍTULO I", "DA APLICAÇÃO DA LEI PENAL"]}).
    Grupo = Parte e Livro, quando a lei tem."""
    doc = doc or {}
    extra = doc.get("cabecalhos", {})
    tem_parte = any(ROMANO.match(x.strip()) and x.strip().startswith("PARTE") for u in units for x in (u.get("heading") or []))
    partes, atual, parte, livro = [], None, ("Parte Geral" if tem_parte and not extra else ""), ""
    for u in units:
        h = list(extra.get(u["label"].rstrip("."), [])) + [x for x in (u.get("heading") or []) if x.strip()]
        blocos, i = [], 0
        while i < len(h):
            m = ROMANO.match(h[i].strip())
            if PRELIM.match(h[i].strip()):
                blocos.append(("PRELIMINAR", "", frase(h[i].strip())))
                i += 1
            elif m:
                nome = []
                i += 1
                while i < len(h) and h[i].isupper() and not ROMANO.match(h[i].strip()):
                    nome.append(h[i].strip()); i += 1
                blocos.append((m.group(1).upper(), m.group(2) or "", " ".join(nome)))
            else:
                i += 1
        caps, ant = [], ""
        for tipo, num, nome in blocos:
            if tipo == "PARTE":
                parte = "Parte " + num.capitalize()
                if ant != "LIVRO":
                    livro = ""
            elif tipo == "LIVRO":
                livro = ("Livro " + {"PRIMEIRO": "I", "SEGUNDO": "II"}.get(num, num.capitalize() if num.isalpha() and not re.fullmatch(r"[IVXLC]+", num) else num)
                         + (" · " + frase(nome) if nome else "")).strip()
            elif tipo == "PRELIMINAR":
                atual = {"parte": "", "titulo": nome, "nome": "", "arts": []}
                partes.append(atual)
            elif tipo.startswith("T"):
                atual = {"parte": " · ".join(x for x in (parte, livro) if x), "titulo": "Título " + num.capitalize() if num in ("ÚNICO", "UNICO") else "Título " + num,
                         "nome": frase(nome) if nome else "", "arts": []}
                partes.append(atual)
            elif tipo.startswith("SUB") or tipo.startswith("CAP"):
                rot = ("Subtítulo " if tipo.startswith("SUB") else "Capítulo ") + (num.capitalize() if num in ("ÚNICO", "UNICO") else num)
                if tipo.startswith("CAP"):
                    caps = [c for c in caps if c.startswith("Subtítulo")]
                else:
                    caps = []
                caps.append((rot + (" · " + frase(nome) if nome else "")).strip())
            ant = tipo
        if atual is None:
            atual = {"parte": " · ".join(x for x in (parte, livro) if x), "titulo": "Título I", "nome": "", "arts": []}
            partes.append(atual)
        atual["arts"].append((u, " › ".join(caps) if caps else None))
    return partes


def gera_texto(doc, units, por, jl, destino):
    comentados = {x["unit"]: x["slug"] for x in doc.get("artigos", []) if x.get("resumo") and not x.get("revisao_pendente")}
    nomes = doc.get("titulos", {})  # nome dos títulos que a lei não traz no texto (ex.: Título I da Parte Geral do CP)
    out, mapa, usados = [], {}, set()
    for p in estrutura(units, doc):
        chave = p["parte"] + " " + p["titulo"]
        nome = nomes.get(chave) or p["nome"]
        arts = []
        for u, cap in p["arts"]:
            arts.append({"unit": u["id"], "revisao": u.get("revision", ""), "rotulo": u["label"].rstrip("."), "rubrica": rubrica_de(u), "capitulo": cap or "",
                         "texto": u["text"], "revogado": revogado(u), "questoes": len(por.get(u["id"], {})),
                         "julgados": len(jl.get(u["id"], [])), "comentado": comentados.get(u["id"], "")})
        vivos = [a for a in arts if not a["revogado"]]
        base = re.sub(r"[^a-z0-9]+", "-", unicodedata.normalize("NFKD", (p["titulo"] + " " + nome).lower()).encode("ascii", "ignore").decode()).strip("-")
        slug, k = base, 2
        while slug in usados:
            slug, k = f"{base}-{k}", k + 1
        usados.add(slug)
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
