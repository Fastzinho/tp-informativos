#!/usr/bin/env python3
"""Artigo sem a lei ao lado nos cadernos (Jonatan, 14/12/2026: "Art. 78." solto, sem dizer que é do CTN).

Duas checagens:

1. ERRO (trava o PR): todo bloco `lei` com `regras` precisa de `ref` com a norma ("art. 78 do CTN", "Lei 7.347/1985").
   O card abre com essa referência (tpc_lei_regras em includes/cadernos.php), então é ela que diz de que lei são os
   "Art. N." das regras, das literalidades e do "Por quê".

2. AVISO (só no texto novo do PR, com --base): menção "art. N" sem a lei perto, em tema que cita mais de uma norma
   (resumo, detalhes, esquema, figuras, pegadinhas, aprofundamento). Heurística: pode haver falso alarme ("art. 6º da
   mesma lei"); serve para lembrar a regra do LEIA-ME, não reprova. O acervo antigo (~1,3 mil menções) não é avisado.

Uso:  python3 ferramentas/norma_na_lei.py [--ci] [--base origin/main] [cadernos/x.json ...]
"""
import argparse
import glob
import json
import re
import subprocess
import sys

ART = re.compile(r'\b[Aa]rts?\.\s*\d+[º°]?(?:-[A-Z])?')
# Lei logo depois ("art. 37 da CF", "art. 6º, § 3º, da Lei 8.987/1995") ...
DEPOIS = re.compile(
    r'^[^.;:()]{0,60}?\b(?:d[oa]s?|n[oa]s?)\s+(?:Lei|LC|Decreto|Código|Constituição|Estatuto|Resolução|Regimento|Emenda|'
    r'Pacto|Convenção|Protocolo|Provimento|Regulamento|Consolidação|Carta|Declaração|Ato|Instrução|Portaria|Medida|'
    r'mesm[oa]|própri[oa]|[A-Z][A-Za-z]{1,6}\b)',
    re.S,
)
# ... ou logo antes ("Lei 8.987/1995, art. 6º", "CF, art. 37", "no CTN (art. 78)").
ANTES = re.compile(r'(?:\b(?:Lei|LC|Decreto|Código|Constituição|Estatuto|Resolução)\b(?:[^.;]|\.(?=\d)){0,40}|\b[A-Z][A-Za-z]{1,6}\b),?\s*\(?$')
REF_SEM_NORMA = re.compile(r'^\s*(?:arts?\.|artigos?|§|caput|par[áa]grafo|inciso)', re.I)
REF_COM_NORMA = re.compile(r'\b(?:d[oa]s?|n[oa]s?)\s+\S')


def sem_tags(h):
    return re.sub(r'<[^>]+>', '', h or '')


def textos(t):
    """Texto corrido do tema (fora do card da lei, que já abre com a referência)."""
    for k in ('resumo', 'aprofundamento'):
        if isinstance(t.get(k), str):
            yield k, '', t[k]
    for x in t.get('detalhes') or []:
        yield 'detalhes', '', x
    e = t.get('esquema')
    if isinstance(e, dict) and e.get('html'):
        yield 'esquema', '', e['html']
    f = t.get('figuras')
    for x in (f.get('linhas') or []) if isinstance(f, dict) else []:
        for k in ('o_que_e', 'atencao'):
            if x.get(k):
                yield 'figuras', x.get('grupo') or '', x[k]
    for x in t.get('pegadinhas') or []:
        for k in ('errado', 'certo'):
            if x.get(k):
                yield 'pegadinhas', '', x[k]


def normas(t):
    n = {l.get('norma') for l in t.get('lei') or [] if l.get('norma')}
    n |= {re.sub(r'-art-.*', '', x) for x in t.get('dispositivos') or []}
    return n


def soltas(contexto, texto):
    s = sem_tags(texto)
    if contexto and (DEPOIS.match(' do ' + contexto) or re.search(r'\b(?:Lei|Decreto|Código|[A-Z]{2,6})\b', contexto)):
        return []  # grupo da tabela já diz a lei ("Prescrição (Lei 9.873/1999)")
    out = []
    for m in ART.finditer(s):
        if DEPOIS.match(s[m.end():]) or ANTES.search(s[max(0, m.start() - 50):m.start()]):
            continue
        out.append(s[max(0, m.start() - 40):m.end() + 30].strip())
    return out


def carregar(caminho, rev=None):
    try:
        if rev:
            txt = subprocess.run(['git', 'show', f'{rev}:{caminho}'], capture_output=True, text=True, check=True).stdout
            return json.loads(txt)
        with open(caminho, encoding='utf-8') as fh:
            return json.load(fh)
    except Exception:
        return None


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('arquivos', nargs='*')
    ap.add_argument('--base', help='ref do git (ex.: origin/main): avisa só o texto que não existia lá')
    ap.add_argument('--ci', action='store_true', help='formato ::error/::warning do GitHub Actions')
    a = ap.parse_args()
    arqs = a.arquivos or sorted(glob.glob('cadernos/*.json'))
    erros = avisos = 0
    for arq in arqs:
        d = carregar(arq)
        if not isinstance(d, dict):
            continue
        antes = carregar(arq, a.base) if a.base else None
        velhos = set()
        if isinstance(antes, dict):
            for t in antes.get('temas', []):
                velhos |= {x for _, _, x in textos(t)}
        for t in d.get('temas', []):
            slug = t.get('slug', '?')
            for l in t.get('lei') or []:
                if not l.get('regras'):
                    continue
                ref = (l.get('ref') or '').strip()
                if not ref or (REF_SEM_NORMA.match(ref) and not REF_COM_NORMA.search(ref)):
                    erros += 1
                    msg = f'{arq} [{slug}]: bloco lei sem a norma no "ref" ({ref or "vazio"!r}). Escreva "art. N do CTN", "arts. X e Y da Lei 8.112/1990".'
                    print(f'::error file={arq}::{msg}' if a.ci else 'ERRO ' + msg)
            if not a.base or len(normas(t)) < 2:
                continue
            for campo, ctx, x in textos(t):
                if x in velhos:
                    continue
                for trecho in soltas(ctx, x):
                    avisos += 1
                    msg = f'{arq} [{slug}] {campo}: "{trecho}": diga de que lei é o artigo (o tema cita mais de uma norma).'
                    print(f'::warning file={arq}::{msg}' if a.ci else 'AVISO ' + msg)
    print(f'norma_na_lei: {erros} erro(s), {avisos} aviso(s).')
    return 1 if erros else 0


if __name__ == '__main__':
    sys.exit(main())
