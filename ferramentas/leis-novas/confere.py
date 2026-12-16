#!/usr/bin/env python3
"""Confere as páginas de leis novas (leis-novas/*.json) antes do PR. Regra: leis-novas/LEIA-ME.md.

Uso: python3 -I ferramentas/leis-novas/confere.py   (zero problemas = pode abrir o PR)
"""
import glob
import json
import os
import re
import sys

RAIZ = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
PASTA = os.path.join(RAIZ, "leis-novas")
TIPOS_BLOCO = {"contexto", "secao", "tabela", "texto", "nao_confunda", "memorizar", "pegadinha", "fixacao", "exemplo"}
FONTES = ("legis.senado.leg.br", "www.planalto.gov.br", "planalto.gov.br", "www2.camara.leg.br", "www.camara.leg.br", "www.lexml.gov.br", "in.gov.br", "www.in.gov.br")
OBRIG = ("slug", "tipo", "numero", "norma", "titulo", "resumo", "data", "ementa", "vigencia", "situacao", "fonte", "blocos", "revisado_em")
MIN_PALAVRAS = 350


def texto_blocos(blocos):
    partes = []
    for b in blocos:
        for k in ("texto", "enunciado", "explicacao", "titulo"):
            if isinstance(b.get(k), str):
                partes.append(b[k])
        for p in b.get("partes", []) or []:
            partes.append(p if isinstance(p, str) else json.dumps(p, ensure_ascii=False))
        for i in b.get("itens", []) or []:
            partes.append(i.get("texto", ""))
        for a in b.get("alternativas", []) or []:
            partes.append(a)
    return " ".join(partes)


def confere(arq):
    erros = []
    nome = os.path.splitext(os.path.basename(arq))[0]
    try:
        d = json.load(open(arq, encoding="utf-8"))
    except ValueError as ex:
        return [f"JSON inválido: {ex}"]
    for c in OBRIG:
        if not d.get(c):
            erros.append(f"falta o campo {c}")
    if d.get("slug") != nome:
        erros.append(f"slug {d.get('slug')!r} diferente do nome do arquivo {nome!r}")
    if not re.fullmatch(r"(lei|lc|mp|ec)-\d+-\d{4}", nome):
        erros.append("nome do arquivo fora do padrão lei-N-AAAA, lc-N-AAAA, mp-N-AAAA ou ec-N-AAAA")
    num = (d.get("numero") or "").replace(".", "")
    if num and num not in (d.get("titulo") or "").replace(".", ""):
        erros.append("o título precisa trazer o número da norma (é o que a pessoa busca)")
    if len(d.get("resumo") or "") > 320:
        erros.append("resumo com mais de 320 caracteres (é a description do Google)")
    if not str(d.get("fonte", "")).startswith("https://") or not any(f in d.get("fonte", "") for f in FONTES):
        erros.append("fonte precisa ser link https oficial (Senado, Planalto, Câmara, LexML ou DOU)")
    for c in ("data", "revisado_em"):
        if d.get(c) and not re.fullmatch(r"\d{4}-\d{2}-\d{2}", d[c]):
            erros.append(f"{c} fora do formato AAAA-MM-DD")
    if d.get("tipo") == "MPV" and "perde" not in (d.get("vigencia", "") + d.get("situacao", "")).lower() and "convert" not in d.get("situacao", "").lower():
        erros.append("medida provisória: a vigência ou a situação precisa dizer até quando vale (perde a eficácia se não convertida)")
    texto = d.get("texto") or []
    if len(texto) < 3:
        erros.append("falta o texto integral (rode ferramentas/leis-novas/texto.py; decisão do Jonatan em 10/12/2026)")
    blocos = d.get("blocos") or []
    tipos = [b.get("tipo") for b in blocos]
    for t in tipos:
        if t not in TIPOS_BLOCO:
            erros.append(f"bloco de tipo desconhecido: {t}")
    if "contexto" not in tipos:
        erros.append("falta o bloco contexto (abertura em palavras simples)")
    if "fixacao" not in tipos and "pegadinha" not in tipos:
        erros.append("falta questão de fixação ou pegadinha")
    palavras = len(re.findall(r"\w+", texto_blocos(blocos)))
    if palavras < MIN_PALAVRAS:
        erros.append(f"conteúdo próprio curto: {palavras} palavras (mínimo {MIN_PALAVRAS}, regra contra página fina)")
    for alt in d.get("alteradas") or []:
        site = alt.get("site")
        if site and not os.path.exists(os.path.join(RAIZ, "lei-seca", site + ".json")):
            erros.append(f"alteradas: lei-seca/{site}.json não existe (deixe site vazio)")
    ls = d.get("lei_seca")
    if ls and not os.path.exists(os.path.join(RAIZ, "lei-seca", ls + ".json")):
        erros.append(f"lei_seca: lei-seca/{ls}.json não existe (lei autônoma só ganha o campo quando a lei seca dela entra)")
    # 0.70.0 (Jonatan, 10/12/2026): flashcards na comentada, como nos informativos.
    cards = d.get("flashcards") or []
    if not (4 <= len(cards) <= 12):
        erros.append(f"flashcards: {len(cards)} (de 4 a 12, um por mudança cobrável; leis-novas/LEIA-ME.md, seção 5, regra 8)")
    frentes = [str(c.get("frente", "")).strip() for c in cards]
    if any(not f or not str(c.get("verso", "")).strip() for f, c in zip(frentes, cards)):
        erros.append("flashcards: cartão sem frente ou sem verso")
    if len(set(frentes)) != len(frentes):
        erros.append("flashcards: frente repetida (o id do cartão no app sai da frente)")
    # "Direitos Humanos" também é disciplina do app (Lei 15.582/2026, Estatuto da Pessoa Idosa).
    if cards and not str(d.get("disciplina", "")).startswith(("Direito ", "Direitos ")):
        erros.append('flashcards: falta "disciplina" com o nome da disciplina do app (ex.: "Direito Penal"), 1º nível do baralho')
    for b in blocos:
        if b.get("tipo") == "fixacao" and b.get("gabarito") not in [a[:1] for a in b.get("alternativas", [])]:
            erros.append("fixação: gabarito não bate com nenhuma alternativa")
    return erros


def main():
    arqs = sorted(glob.glob(os.path.join(PASTA, "*.json")))
    total = 0
    for a in arqs:
        for e in confere(a):
            print(f"{os.path.relpath(a, RAIZ)}: {e}")
            total += 1
    print(f"{len(arqs)} páginas de leis novas, {total} problema(s).")
    sys.exit(1 if total else 0)


if __name__ == "__main__":
    main()
