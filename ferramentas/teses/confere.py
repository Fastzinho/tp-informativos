#!/usr/bin/env python3
"""Confere teses/*.json (Jurisprudência em Teses comentada). Regras em teses/LEIA-ME.md.
Uso: python3 -I ferramentas/teses/confere.py [arquivos...]   (sem argumentos: todos)
Trava: campos obrigatórios, slug = nome do arquivo, tese sem comentário, comentário curto, texto oficial
diferente da coleta (quando /mnt/project-files/juris/stj-teses.json existe), vocabulário proibido,
resumo longo. Só avisa: alerta sem situação, comentário que repete o texto oficial."""
import glob, json, os, re, sys

RAIZ = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
COLETA = '/mnt/project-files/juris/stj-teses.json'
SIT = {'vigente', 'superada', 'revista', 'em_discussao'}
PROIBIDO = re.compile(r'\b(grátis|gratuit[oa]s?|C/E)\b', re.I)
MIN_PAL = 60

def palavras(s):
    return len(re.findall(r'\w+', s or ''))

def norm(s):
    return re.sub(r'\W+', ' ', (s or '').lower()).strip()

def main(args):
    arqs = args or sorted(glob.glob(os.path.join(RAIZ, 'teses', '*.json')))
    oficial = {}
    if os.path.exists(COLETA):
        for t in json.load(open(COLETA, encoding='utf-8'))['itens']:
            oficial[(t['edicao'], t['tese'])] = t['texto']
    erros, avisos = [], []
    for f in arqs:
        if not f.endswith('.json') or '/teses/' not in f.replace('\\', '/') and not f.startswith('teses/'):
            continue
        if not os.path.exists(f):
            continue
        d = json.load(open(f, encoding='utf-8'))
        nome = os.path.basename(f)[:-5]
        e = lambda m: erros.append(f'{nome}: {m}')
        for k in ('slug', 'tema', 'titulo', 'resumo', 'disciplina', 'contexto', 'edicoes', 'revisado_em'):
            if not d.get(k):
                e(f'falta "{k}"')
        if d.get('slug') != nome:
            e('slug diferente do nome do arquivo')
        if len(d.get('resumo', '')) > 320:
            e('resumo com mais de 320 caracteres')
        if len(d.get('titulo', '')) > 75:
            avisos.append(f'{nome}: título com mais de 75 caracteres (o Google corta)')
        for ref in d.get('cadernos', []):
            if '#' not in ref:
                e(f'caderno "{ref}" fora do formato disciplina#tema')
        textos = [d.get('contexto', ''), d.get('resumo', '')] + list(d.get('memorizar', []))
        for ed in d.get('edicoes', []):
            n = ed.get('edicao')
            for k in ('edicao', 'titulo_oficial', 'julgados_ate', 'disponibilizada', 'fonte', 'teses'):
                if not ed.get(k):
                    e(f'edição {n}: falta "{k}"')
            for t in ed.get('teses', []):
                tid = f'edição {n}, tese {t.get("n")}'
                if t.get('situacao', 'vigente') not in SIT:
                    e(f'{tid}: situação inválida')
                if palavras(t.get('comentario')) < MIN_PAL:
                    e(f'{tid}: comentário com menos de {MIN_PAL} palavras')
                of = oficial.get((n, t.get('n')))
                if of and norm(of) != norm(t.get('texto')):
                    e(f'{tid}: texto oficial diferente da coleta do STJ')
                if t.get('alerta') and t.get('situacao', 'vigente') == 'vigente' and 'Diverg' not in t['alerta'] and 'anterior' not in t['alerta'] and 'mais recente' not in t['alerta']:
                    avisos.append(f'{tid}: alerta com situação "vigente"; confira se não é "revista" ou "em_discussao"')
                if norm(t.get('texto')) and norm(t.get('texto')) in norm(t.get('comentario')):
                    avisos.append(f'{tid}: o comentário copia o texto oficial')
                textos += [t.get('comentario', ''), t.get('pegadinha', '')]
        for s in textos:
            m = PROIBIDO.search(s or '')
            if m:
                e(f'vocabulário proibido: "{m.group(0)}"')
    for a in avisos:
        print('aviso:', a)
    for x in erros:
        print('ERRO:', x)
    print(f'{len(arqs)} arquivo(s), {len(erros)} erro(s), {len(avisos)} aviso(s)')
    return 1 if erros else 0

if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))
