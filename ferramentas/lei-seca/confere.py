#!/usr/bin/env python3
"""Confere lei-seca/*.json antes do PR (regra em lei-seca/LEIA-ME.md). Sai com erro se algo fere a regra.

Uso: python3 ferramentas/lei-seca/confere.py [--avisos] [arquivos...]   (sem argumento, confere todos)
--avisos: lista também os pontos que a revisão (pessoa ou IA) deve olhar com lupa; não reprova o PR.
"""
import json
import re
import sys
from pathlib import Path

TIPOS = {"contexto", "exemplo", "tabela", "texto", "nao_confunda", "memorizar", "pegadinha", "secao"}
ORDEM = ["contexto", "exemplo", "tabela", "texto", "nao_confunda", "memorizar", "pegadinha"]
# Formato do modelo do art. 470 (0.59.0, Jonatan 09/12/2026): abertura, seções numeradas, memorizar.
# Jonatan, 17/12/2026: a questão para fixação saiu do comentário; o treino fica nas questões do app (regra 16).
ORDEM_NOVA = ["contexto", "secao", "memorizar", "pegadinha"]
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


def partes(b):
    """Texto das partes de uma 'secao' e da 'fixacao' (parágrafos, tabelas, enunciado, alternativas)."""
    out = []
    for pt in b.get("partes", []):
        out += ([pt.get("titulo", "")] + pt.get("colunas", []) + [c for l in pt.get("linhas", []) for c in l]) if isinstance(pt, dict) else [pt]
    out += [b.get("enunciado", ""), b.get("explicacao", "")] + list(b.get("alternativas", []))
    return [x for x in out if x]


def corpo(a):
    out = []
    for b in a.get("blocos", []):
        if b.get("tipo") in ("memorizar", "pegadinha"):
            continue
        out += [b.get("titulo", ""), b.get("texto", "")] + [c for l in b.get("linhas", []) for c in l] + partes(b)
    return " ".join(out)


def texto_blocos(a):
    out = []
    for b in a.get("blocos", []):
        out += [b.get("titulo", ""), b.get("texto", "")]
        out += [c for l in b.get("linhas", []) for c in l] + b.get("colunas", [])
        out += [i.get("texto", "") for i in b.get("itens", [])] + partes(b)
    return " ".join(out)


def confere_unica(d):
    """Lei curta em página única (seção 3): a página tem título, resumo (description), abertura e fecho opcionais."""
    erros = []
    c = d.get("comentada") or {}
    pronto = any(a.get("resumo") for a in d.get("artigos", []))
    if pronto and not c.get("resumo"):
        erros.append("página única: falta 'comentada.resumo' (description da página)")
    if palavras(c.get("resumo", "")) > 80:
        erros.append(f"página única: resumo com {palavras(c['resumo'])} palavras (máximo 80)")
    if pronto and not re.fullmatch(r"\d{4}-\d{2}-\d{2}", c.get("revisado_em", "")):
        erros.append("página única: falta 'comentada.revisado_em' (AAAA-MM-DD)")
    for k in ("abertura", "fecho"):
        for b in c.get(k, []):
            if b.get("tipo") not in ("contexto", "secao", "memorizar"):
                erros.append(f"página única: bloco '{b.get('tipo')}' em '{k}' (use contexto, secao ou memorizar)")
            for pt in b.get("partes", []):
                if isinstance(pt, dict) and len(pt.get("colunas", [])) > 5:
                    erros.append(f"página única: tabela de '{k}' com mais de 5 colunas")
        m = PROIBIDO.search(texto_blocos({"blocos": c.get(k, [])}))
        if m:
            erros.append(f"página única: vocabulário proibido em '{k}': '{m.group(0)}'")
        for tipo, n, trib in citacoes(texto_blocos({"blocos": c.get(k, [])})):
            erros.append(f"página única: cita {tipo} {n} em '{k}'; citação numerada vai no artigo, com o julgado no 'juris' (regra 12)")
    return erros


def confere(arq):
    erros = []
    d = json.loads(Path(arq).read_text(encoding="utf-8"))
    for k in ("slug", "titulo", "lei", "sigla", "id_app", "artigos"):
        if not d.get(k) and not (k == "artigos" and isinstance(d.get(k), list)):
            erros.append(f"falta '{k}' na lei")
    vistos = set()
    unica = d.get("formato") == "pagina_unica"
    if d.get("formato") not in (None, "pagina_unica"):
        erros.append(f"formato desconhecido: {d.get('formato')} (só 'pagina_unica', para lei curta)")
    if unica:
        erros += confere_unica(d)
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
        if "fixacao" in tipos:
            e("questão para fixação não entra mais no comentário (regra 16): o treino fica nas questões do app")
        if unica:  # página única (lei curta): o artigo é uma seção da página; abertura e seções curtas bastam
            for t in tipos:
                if t not in ORDEM_NOVA:
                    e(f"bloco '{t}' não entra na página única (use: {', '.join(ORDEM_NOVA)})")
            pos = [ORDEM_NOVA.index(t) for t in tipos if t in ORDEM_NOVA]
            if pos != sorted(pos):
                e("blocos fora da ordem: contexto, secao (uma ou mais), memorizar, pegadinha")
            if not tipos:
                e("artigo sem blocos")
        elif "secao" in tipos:  # formato do modelo do art. 470 (seção 5, regra 15)
            for t in tipos:
                if t not in ORDEM_NOVA:
                    e(f"bloco '{t}' não entra no formato novo (use: {', '.join(ORDEM_NOVA)})")
            pos = [ORDEM_NOVA.index(t) for t in tipos if t in ORDEM_NOVA]
            if pos != sorted(pos):
                e("blocos fora da ordem: contexto, secao (uma ou mais), memorizar, pegadinha")
            if tipos[:1] != ["contexto"] or tipos.count("contexto") != 1:
                e("o formato novo abre com um 'contexto' (o que é o instituto, em palavras simples)")
            if "secao" not in tipos:
                e("o formato novo tem ao menos uma 'secao'")
            # Regra 4 (21/12/2026): tabela que percorre os incisos pode ter uma linha por inciso.
            lim = max(8, len(re.findall(r"(?m)^\s*[IVXL]+\s*[-–—]", a.get("texto", ""))))
            for b in a.get("blocos", []):
                if b.get("tipo") == "secao":
                    if not b.get("titulo") or not b.get("partes"):
                        e("'secao' sem título ou sem partes")
                    for pt in b.get("partes", []):
                        if isinstance(pt, dict) and (len(pt.get("colunas", [])) > 4 or len(pt.get("linhas", [])) > lim):
                            e(f"tabela de seção maior que 4 colunas ou {lim} linhas (8, ou uma por inciso do artigo)")
                        elif not isinstance(pt, (dict, str)):
                            e("parte de seção tem de ser texto ou tabela")
        else:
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
        # No formato novo o "Para memorizar" é a síntese do modelo do art. 470: repetir o corpo é o objetivo.
        for i in ([] if "secao" in tipos else (mem or {}).get("itens", [])):
            if repete(i.get("texto", ""), base):
                e(f"'memorizar' repete a lei ou o comentário: {i.get('texto')}")
        if palavras(a["resumo"]) > 80:
            e(f"resumo com {palavras(a['resumo'])} palavras (máximo 80)")
        n = palavras(texto_blocos(a))
        if n < (20 if unica else 60):  # sem teto desde 04/12/2026 (seção 5, regra 1): o critério é cobertura
            e(f"comentário com {n} palavras (mínimo {20 if unica else 60})")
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
        n_pal = palavras(texto_blocos(a))
        if a.get("questoes", 0) >= 4 and n_pal < 200:  # auditoria 11/12/2026: indexável (4+ questões) e curto
            out.append(f"{r}: vai ao Google com {n_pal} palavras de comentário; cobre cada termo e cada parte do dispositivo (regra 14)?")
        if n_pal > 1200:
            out.append(f"{r}: comentário com {n_pal} palavras; cada bloco diz algo que a lei não diz (regra 9) e nada repete o caderno?")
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
