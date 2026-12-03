#!/usr/bin/env python3
"""Confere lei-seca/*.json antes do PR (regra em lei-seca/LEIA-ME.md). Sai com erro se algo fere a regra.

Uso: python3 ferramentas/lei-seca/confere.py [--avisos] [arquivos...]   (sem argumento, confere todos)
--avisos: lista também os pontos que a revisão (pessoa ou IA) deve olhar com lupa; não reprova o PR.
"""
import json
import re
import sys
from pathlib import Path

TIPOS = {"contexto", "exemplo", "tabela", "texto", "nao_confunda", "memorizar", "pegadinha"}
ORDEM = ["contexto", "exemplo", "tabela", "texto", "nao_confunda", "memorizar", "pegadinha"]
STOP = set("a o e é de da do das dos que em no na nos nas um uma para por com se não ao à as os ou mais mas como só já ser foi sua seu lei art artigo pelo pela isso esse essa este esta quando ele ela há também mesmo".split())
PROIBIDO = re.compile(r"\b(C/E|itens?|grátis|gratuito|QConcursos|TEC Concursos|como pode cair na)\b", re.I)


# Citação numerada no comentário (Tema, Súmula, SV, Informativo, tese do Jurisprudência em Teses). Regra 12 da seção 5.
CITA = re.compile(r"\b(Súmulas? Vinculantes?|SV|Súmulas?|Temas?(?: repetitivos?| de repercussão geral)?|Informativos?|Inf\.|[Tt]eses?)"
                  r"\s+((?:\d+(?:\.\d+)?(?:\s*(?:,|e)\s*(?=\d))?)+)(?:\s+do\s+(STF|STJ))?")
# Palavras que fecham a regra; a revisão confere se a lei fecha mesmo (achados da revisão da CF, 03/12/2026).
ABSOLUTO = re.compile(r"\b(só|somente|apenas|nunca|livre escolha|livremente|exclusivamente|em nenhum caso|jamais)\b(?! turno)", re.I)
RESSALVA = re.compile(r"\b(salvo|exceto|ressalvad[oa]s?|ressalva|excetuad[oa]s?|em única instância|na forma d[ae] lei complementar)\b", re.I)
EC_RECENTE = re.compile(r"Emenda Constitucional nº (\d+), de (202[3-9])")


def citacoes(t):
    """[(rótulo normalizado, número, tribunal ou '')] de cada citação numerada do texto."""
    out = []
    for m in CITA.finditer(t):
        tipo = m.group(1).lower()
        tipo = ("sv" if tipo.startswith(("súmula vinc", "súmulas vinc", "sv")) else "súmula" if tipo.startswith("súmula")
                else "tema" if tipo.startswith("tema") else "tese" if tipo.startswith("tese") else "informativo")
        for n in re.findall(r"\d+(?:\.\d+)?", m.group(2)):
            if tipo != "tese" and "." in n:
                continue  # número com ponto fora de tese é ADI/ano/valor, não citação de súmula/tema
            out.append((tipo, n, m.group(3) or ""))
    return out


def citacao_no_juris(tipo, n, trib, juris):
    """A citação tem de ser um dos julgados do campo juris do artigo (assim a tese aparece e pode ser conferida)."""
    pad = {"sv": rf"Súmula Vinculante {n}\b", "súmula": rf"Súmula {n}\b", "tema": rf"Tema(?: repetitivo)? {n}\b",
           "tese": rf"Teses {re.escape(n)}\b", "informativo": rf"Informativo {n}\b"}[tipo]
    for j in juris:
        q = j.get("quem", "") if isinstance(j, dict) else ""
        if re.search(pad, q) and (not trib or trib in q or tipo == "sv"):
            return True
    return False


def palavras(t):
    return len(re.findall(r"\w+", t or ""))


def termos(t):
    return {w for w in re.findall(r"[a-zà-ú0-9]+", (t or "").lower()) if w not in STOP and len(w) > 2}


def repete(frase, base):
    """Teste da novidade (seção 5, regra 9): 70% das palavras já estão na lei ou no corpo, sem número novo."""
    t = termos(frase)
    novos = set(re.findall(r"\d+", frase)) - set(re.findall(r"\d+", base))
    return bool(t) and len(t & termos(base)) / len(t) >= 0.7 and not novos


def corpo(a):
    out = []
    for b in a.get("blocos", []):
        if b.get("tipo") in ("memorizar", "pegadinha"):
            continue
        out += [b.get("titulo", ""), b.get("texto", "")] + [c for l in b.get("linhas", []) for c in l]
    return " ".join(out)


def texto_blocos(a):
    out = []
    for b in a.get("blocos", []):
        out += [b.get("titulo", ""), b.get("texto", "")]
        out += [c for l in b.get("linhas", []) for c in l] + b.get("colunas", [])
        out += [i.get("texto", "") for i in b.get("itens", [])]
    return " ".join(out)


def confere(arq):
    erros = []
    d = json.loads(Path(arq).read_text(encoding="utf-8"))
    for k in ("slug", "titulo", "lei", "sigla", "id_app", "artigos"):
        if not d.get(k) and not (k == "artigos" and isinstance(d.get(k), list)):
            erros.append(f"falta '{k}' na lei")
    vistos = set()
    for a in d.get("artigos", []):
        r = a.get("rotulo", "?")
        e = lambda m: erros.append(f"{r}: {m}")
        if not re.fullmatch(r"art-\d+(-[a-z])*-comentado", a.get("slug", "")):
            e("slug fora do padrão art-N-comentado")
        if a.get("slug") in vistos:
            e("slug repetido")
        vistos.add(a.get("slug"))
        for k in ("unit", "texto", "revisao"):
            if not a.get(k):
                e(f"falta '{k}' (rode atualiza.py)")
        if not a.get("resumo"):
            continue  # esqueleto: não é publicado
        tipos = [b.get("tipo") for b in a.get("blocos", [])]
        for t in tipos:
            if t not in TIPOS:
                e(f"bloco de tipo desconhecido: {t}")
        for t in ("pegadinha",):
            if t not in tipos:
                e(f"falta o bloco obrigatório '{t}'")
        pos = [ORDEM.index(t) for t in tipos if t in ORDEM]
        if pos != sorted(pos):
            e("blocos fora da ordem: contexto, exemplo, tabela, texto, nao_confunda, memorizar, pegadinha")
        mem = next((b for b in a["blocos"] if b.get("tipo") == "memorizar"), None)
        if mem is not None and not 1 <= len(mem.get("itens", [])) <= 3:
            e("'memorizar' é opcional, mas quando existe tem de 1 a 3 itens")
        base = a.get("texto", "") + " " + corpo(a)
        for i in (mem or {}).get("itens", []):
            if repete(i.get("texto", ""), base):
                e(f"'memorizar' repete a lei ou o comentário: {i.get('texto')}")
        if palavras(a["resumo"]) > 80:
            e(f"resumo com {palavras(a['resumo'])} palavras (máximo 80)")
        n = palavras(texto_blocos(a))
        grande = sum(1 for b in a["blocos"] if b.get("tipo") == "texto") >= 3
        teto = 1200 if grande else 450
        if not 60 <= n <= teto:
            e(f"comentário com {n} palavras (de 60 a {teto})")
        if grande:
            for b in a["blocos"]:
                if b.get("tipo") == "texto" and palavras(b.get("texto")) > 150:
                    e(f"bloco '{b.get('titulo')}' com mais de 150 palavras")
        for b in a["blocos"]:
            if b.get("tipo") in ("tabela", "nao_confunda") and (len(b.get("colunas", [])) > 4 or len(b.get("linhas", [])) > 5):
                e("tabela maior que 4 colunas ou 5 linhas")
        m = PROIBIDO.search(a["resumo"] + " " + texto_blocos(a))
        if m:
            e(f"vocabulário proibido: '{m.group(0)}'")
        if not re.fullmatch(r"\d{4}-\d{2}-\d{2}", a.get("revisado_em", "")):
            e("falta 'revisado_em' (AAAA-MM-DD)")
        for tipo, n, trib in citacoes(a["resumo"] + " " + texto_blocos(a)):
            if not citacao_no_juris(tipo, n, trib, a.get("juris", [])):
                e(f"cita {tipo} {n}{' do ' + trib if trib else ''} sem o julgado no campo 'juris' do artigo (regra 12)")
        for j in a.get("juris", []):
            if not (isinstance(j, dict) and j.get("quem") and j.get("texto") and j.get("url", "").startswith("https://")):
                e(f"julgado sem rótulo, texto ou link oficial: {j}")
    return erros


def avisos(arq):
    """Pontos para a revisão olhar com lupa (seção 8). Não reprovam: muitos são certos."""
    out = []
    d = json.loads(Path(arq).read_text(encoding="utf-8"))
    for a in d.get("artigos", []):
        if not a.get("resumo"):
            continue
        r, lei = a.get("rotulo", "?"), a.get("texto", "")
        corpo_ = a["resumo"] + " " + " ".join(b.get("texto", "") for b in a.get("blocos", []) if b.get("tipo") in ("contexto", "texto"))
        for frase in re.split(r"(?<=[.;:])\s+", corpo_):
            m = ABSOLUTO.search(frase)
            if m:
                out.append(f"{r}: '{m.group(0)}' fecha a regra; a lei fecha mesmo? -> {frase.strip()[:160]}")
        if RESSALVA.search(lei) and not RESSALVA.search(a["resumo"]):
            out.append(f"{r}: a lei tem ressalva ({RESSALVA.search(lei).group(0)}) e o resumo não; o resumo a omite?")
        for n, ano in sorted(set(EC_RECENTE.findall(lei))):
            out.append(f"{r}: texto alterado pela EC {n}/{ano}; o comentário segue a redação nova?")
        for n in sorted(set(re.findall(r"\bEC (\d+)", corpo_))):
            if not re.search(rf"Emenda Constitucional nº {n}\b", lei):
                out.append(f"{r}: cita a EC {n}, que não aparece no texto do artigo; conferir número e conteúdo")
    return out


def main():
    args = sys.argv[1:]
    av = "--avisos" in args
    arqs = [a for a in args if a != "--avisos"] or sorted(str(p) for p in Path("lei-seca").glob("*.json"))
    total = 0
    for a in arqs:
        for er in confere(a):
            print(f"{a}: {er}")
            total += 1
        if av:
            for x in avisos(a):
                print(f"{a}: AVISO {x}")
    print(f"{len(arqs)} arquivo(s), {total} problema(s)")
    sys.exit(1 if total else 0)


if __name__ == "__main__":
    main()
