#!/usr/bin/env python3
"""Peso do HTML das páginas grandes (auditoria de 11/12/2026).

O Googlebot lê só os primeiros 2 MB de cada HTML (Google, mar/2026). A página da lei inteira (/lei-seca/<lei>/) e o
caderno inteiro (/cadernos/<disciplina>/) crescem a cada artigo comentado ou tema novo. Este script lê o sitemap,
baixa essas páginas uma a uma (o servidor compartilhado não gosta de rajada) e avisa as que passam do limite.

Uso: python3 ferramentas/peso_paginas.py [LIMITE_MB=1.8]
Saída: anotação ::warning:: do GitHub para cada página acima do limite; código 0 sempre (é aviso, não trava).
"""
import re
import sys
import urllib.request

SITE = 'https://tchaupobreza.com.br/'
LIMITE = float(sys.argv[1]) if len(sys.argv) > 1 else 1.8
UA = {'User-Agent': 'tp-peso-paginas/1.0 (+https://tchaupobreza.com.br/)'}


def baixa(url):
    with urllib.request.urlopen(urllib.request.Request(url, headers=UA), timeout=90) as r:
        return r.read()


def urls():
    indice = baixa(SITE + 'sitemap_index.xml').decode('utf-8', 'replace')
    for sm in re.findall(r'<loc>([^<]+)</loc>', indice):
        if not re.search(r'/(caderno|lei_seca)-sitemap\d*\.xml$', sm):
            continue
        try:
            xml = baixa(sm).decode('utf-8', 'replace')
        except Exception as e:  # um arquivo do sitemap fora do ar não derruba a checagem
            print(f'::warning::sitemap {sm} não abriu ({e})')
            continue
        for u in re.findall(r'<loc>([^<]+)</loc>', xml):
            caminho = u.replace(SITE, '').strip('/').split('/')
            if len(caminho) == 2 and caminho[0] in ('lei-seca', 'cadernos'):
                yield u


def main():
    acima = 0
    for u in sorted(set(urls())):
        try:
            mb = len(baixa(u)) / 1e6
        except Exception as e:
            print(f'::warning::{u} não abriu ({e})')
            continue
        marca = 'ACIMA' if mb > LIMITE else 'ok'
        print(f'{mb:5.2f} MB  {marca:5}  {u}')
        if mb > LIMITE:
            acima += 1
            print(f'::warning::{u} tem {mb:.2f} MB de HTML (limite de aviso {LIMITE} MB; o Googlebot lê 2 MB)')
    print(f'{acima} página(s) acima de {LIMITE} MB')


if __name__ == '__main__':
    main()
