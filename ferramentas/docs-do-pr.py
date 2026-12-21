#!/usr/bin/env python3
"""Diz quais documentos um PR pode ter deixado defasados, sem IA e sem ler documento nenhum.

Uso (na raiz do repo): git diff --name-only origin/main...HEAD | python3 -B ferramentas/docs-do-pr.py
Lê o mapa docs/docs-do-pr.json (padrão de caminho -> documentos). O agente só abre os documentos listados e só
reescreve se o PR mudou comportamento, comando ou regra; PR só de conteúdo sai com "nada a rever".
Pedido do Jonatan em 21/12/2026: reflexão no fim de cada PR sem cada PR ler tudo.
"""
import fnmatch, json, os, sys

def main():
    raiz = os.getcwd()
    mapa = json.load(open(os.path.join(raiz, 'docs', 'docs-do-pr.json'), encoding='utf-8'))
    arquivos = [l.strip() for l in sys.stdin if l.strip()]
    docs = {}
    for f in arquivos:
        for regra in mapa['regras']:
            if any(fnmatch.fnmatch(f, p) for p in regra['caminhos']):
                if regra.get('docs'):
                    for d in regra['docs']:
                        docs.setdefault(d, set()).add(f)
                break  # a primeira regra que casa vale (as mais específicas vêm antes)
    mudou_doc = [f for f in arquivos if f in docs]
    print('## Documentos')
    if not docs:
        print('Nada a rever: o PR não toca em código ou rotina com documento próprio.')
        return
    for d in sorted(docs):
        feito = ' (já mexido neste PR)' if d in arquivos else ''
        print(f'- `{d}`{feito}: por {", ".join(sorted(docs[d])[:3])}{" e outros" if len(docs[d]) > 3 else ""}')
    print('Abra só a seção afetada de cada um. Atualize se o PR mudou comportamento, comando ou regra; senão escreva "sem mudança".')

if __name__ == '__main__':
    main()
