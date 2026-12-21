#!/usr/bin/env python3
"""Origem dos julgados citados nos cadernos (Jonatan, 14/12/2026: "citar a origem dos julgados com informação de verdade").

Lista as citações de jurisprudência SEM identificador (súmula, tema, processo, informativo, Jurisprudência em Teses) e,
para cada uma, os candidatos mais parecidos no acervo oficial de jurisprudência (STF/STJ, coletado das páginas oficiais;
fica fora do git, em /mnt/project-files/juris/). O script só SUGERE: quem revisa confere o texto do candidato e só então
escreve o identificador. O que não bate fica como pendente, nunca chutado.

Uso:
  python3 ferramentas/juris_origem.py --acervo /mnt/project-files/juris cadernos/direito-administrativo.json > saida.json
  python3 ferramentas/juris_origem.py --contar            # só o volume por caderno (sem acervo)
"""
import argparse
import glob
import json
import math
import re
import sys
import unicodedata
from collections import Counter, defaultdict

# Identificador que já basta (a citação está ok).
ID = re.compile(
    r'\b(?:AREsp|EREsp|REsp|RHC|HC|ARE|RE|ADPFs?|ADIs?|ADOs?|ADCs?|RMS|MS|MIs?|Rcl|CC|Pet|APn|IAC|AI|Inq|AP|AgRg|EDcl|EAREsp|RvCr|QO|SL|STA|IDC|AO|ACO|IF|SE|SEC|HDE|PUIL)\b'
    r'\s*(?:n[º°o.]*\s*)?\d|\bTemas?\s*(?:Repetitivos?\s*)?\d|\bS[úu]mulas?\s*(?:Vinculantes?\s*)?(?:n[º°o.]*\s*)?\d|\b(?:Informativos?|Inf\.)\s*(?:Edi[çc][ãa]o\s+)?(?:Extraordin[áa]ri[ao]\s*)?\d|\bSV\s*\d'
    r'|\bIRDR\b|\bEnunciados?\s+(?:Administrativos?\s*)?(?:n[º°o.]*\s*)?\d|\bJurisprud[êe]ncia em Teses\b(?:\s+do\s+STJ)?,?\s*(?:ed(?:ição)?\.?\s*)?\d|\bAc[óo]rd[ãa]o\s*(?:n[º°o.]*\s*)?\d',
    re.I,
)
# Não é citação de julgado: o tribunal como órgão ("subsídio dos ministros do STF") ou afirmação de prova que pode ser falsa.
NAO_CITA = re.compile(r'\b(?:ministros?|[Pp]residentes?|membros?)\s+(?:d[oa]s?\s+)?(?:[^,;.]{0,25}\s(?:ou|e)\s+d[oa]\s+)?(?:STF|STJ)\b|\b(?:[Aa]colhida|julga|julgar|compete)\s+(?:pel[oa]\s+|a[oa]\s+|o\s+)?(?:STF|STJ)\b')
CAMPO_PULA = re.compile(r'(?:^pegadinha\.afirmacao$|\.errado$|\.afirmacao$)')
TRIBUNAL = re.compile(r'\b(STJ|STF|Supremo|Superior Tribunal de Justiça|TST|TSE)\b')
PULA = {'base', 'slug', 'tax', 'dispositivos', 'mudancas', 'titulo', 'fontes', 'lei', 'mapa', 'ja_caiu', 'incidencia', 'juris'}
PULA_CHAVE = {'url', 'link', 'u', 'src', 'fonte'}


def sem_tags(h):
    return re.sub(r'<[^>]+>', '', h or '')


def frases(s):
    # não quebra em "ed. 12", "n. 5", "art. 5º", "Min. Fulano"
    return re.split(r'(?<!\bed)(?<!\bn)(?<!\bart)(?<!\barts)(?<!\bMin)(?<=[.])\s+(?=[A-ZÁÉÍÓÚÂÊÔÃÕÇ(])', s)


def walk(v, caminho):
    if isinstance(v, str):
        yield caminho, v
    elif isinstance(v, list):
        for i, x in enumerate(v):
            yield from walk(x, f'{caminho}[{i}]')
    elif isinstance(v, dict):
        for k, x in v.items():
            if k not in PULA_CHAVE:
                yield from walk(x, f'{caminho}.{k}')


def citacoes(caderno):
    """Citações sem identificador: frases que citam tribunal no texto corrido + itens de `juris` sem processo."""
    d = json.load(open(caderno, encoding='utf-8'))
    out = []
    for t in d.get('temas', []):
        slug = t.get('slug', '?')
        for i, j in enumerate(t.get('juris') or []):
            quem, texto = j.get('quem') or '', sem_tags(j.get('texto') or '')
            if not ID.search(quem + ' ' + texto):
                out.append({'tema': slug, 'campo': f'juris[{i}]', 'quem': quem, 'frase': texto})
        for k, v in t.items():
            if k in PULA:
                continue
            for cam, s in walk(v, k):
                if CAMPO_PULA.search(cam):
                    continue
                for f in frases(sem_tags(s)):
                    m = TRIBUNAL.search(NAO_CITA.sub('', f))
                    if m and not ID.search(f):
                        out.append({'tema': slug, 'campo': cam, 'quem': m.group(1), 'frase': f.strip()})
    return out


# ---------------------------------------------------------------- busca no acervo (BM25 simples, sem dependência)
VAZIAS = set('a o as os de da do das dos e em no na nos nas um uma por para com sem que se ao aos ou mas nao sua seu suas seus '
             'pelo pela pelos pelas como mais ser sao foi ha esta este essa esse isso ja so ate entre sobre quando'.split())


def termos(s):
    s = unicodedata.normalize('NFKD', (s or '').lower())
    s = ''.join(c for c in s if not unicodedata.combining(c))
    return [w[:7] for w in re.findall(r'[a-z0-9]{3,}', s) if w not in VAZIAS]


def carregar_acervo(pasta):
    docs = []

    def add(trib, rotulo, texto, link, extra=''):
        docs.append({'trib': trib, 'rotulo': rotulo, 'texto': texto, 'link': link, 'extra': extra})

    def it(nome):
        return json.load(open(f'{pasta}/{nome}', encoding='utf-8'))['itens']

    for x in it('stf-sumulas-vinculantes.json'):
        add('STF', f"Súmula Vinculante {x['numero']}", x.get('enunciado') or '', x.get('link_oficial'), x.get('situacao') or '')
    for x in it('stf-sumulas.json'):
        add('STF', f"Súmula {x['numero']} do STF", x.get('enunciado') or '', x.get('link_oficial'), x.get('situacao') or '')
    for x in it('stj-sumulas.json'):
        add('STJ', f"Súmula {x['numero']} do STJ", x.get('enunciado') or '', x.get('link_oficial'), x.get('situacao') or '')
    for x in it('stj-temas-repetitivos.json'):
        add('STJ', f"STJ, Tema {x['numero']} (repetitivo)", (x.get('tese') or '') + ' ' + (x.get('questao') or ''), x.get('link_oficial'), x.get('situacao') or '')
    for x in it('stf-temas-repercussao-geral.json'):
        add('STF', f"STF, Tema {x['numero']} (RG, {x.get('leading_case') or ''})", (x.get('tese') or '') + ' ' + (x.get('titulo') or ''), x.get('link_tese_oficial') or x.get('link_oficial'), x.get('situacao') or '')
    for x in it('stj-teses.json'):
        add('STJ', f"STJ, Jurisprudência em Teses, ed. {x['edicao']}, tese {x['tese']}", x.get('texto') or '', x.get('link_oficial'), 'arquivada' if str(x.get('arquivada')) == 'True' else (x.get('situacao') or ''))
    for x in it('stj-informativos.json'):
        proc = re.split(r',\s*Rel', x.get('processo') or '')[0]
        ed = ('Edição Extraordinária ' if str(x.get('edicao_extraordinaria')) == 'True' else '') + str(x['edicao'])
        add('STJ', f"STJ, {proc}, Informativo {ed}", (x.get('destaque') or '') + ' ' + (x.get('tema') or ''), x.get('link_oficial'), (x.get('data_julgamento') or '')[:4])
    for x in it('stf-informativos.json'):
        add('STF', f"STF, {x.get('processo') or ''}, Informativo {x['edicao']}", ' '.join(str(x.get(k) or '') for k in ('titulo', 'tese', 'resumo')).replace('None', ''), x.get('link_edicao_oficial'), (x.get('data_julgamento') or '')[:4])
    return docs


class Busca:
    def __init__(self, docs):
        self.docs = docs
        self.tf = [Counter(termos(d['texto'])) for d in docs]
        self.len = [sum(c.values()) or 1 for c in self.tf]
        self.media = sum(self.len) / len(self.len)
        df = Counter()
        self.inv = defaultdict(list)
        for i, c in enumerate(self.tf):
            for w in c:
                df[w] += 1
                self.inv[w].append(i)
        n = len(docs)
        self.idf = {w: math.log(1 + (n - f + .5) / (f + .5)) for w, f in df.items()}

    def top(self, consulta, trib=None, k=5):
        q = set(termos(consulta))
        nota = defaultdict(float)
        for w in q:
            for i in self.inv.get(w, ()):
                if trib and self.docs[i]['trib'] != trib:
                    continue
                f = self.tf[i][w]
                nota[i] += self.idf[w] * f * 2.2 / (f + 1.2 * (.25 + .75 * self.len[i] / self.media))
        melhores = sorted(nota.items(), key=lambda x: -x[1])[:k]
        return [dict(self.docs[i], nota=round(s, 1), texto=self.docs[i]['texto'][:400]) for i, s in melhores]


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('arquivos', nargs='*')
    ap.add_argument('--acervo', default='/mnt/project-files/juris')
    ap.add_argument('--contar', action='store_true')
    ap.add_argument('-k', type=int, default=5)
    ap.add_argument('--base', help='ref do git (ex.: origin/main): só AVISA (::warning) a citação nova sem identificador')
    a = ap.parse_args()
    arqs = a.arquivos or sorted(glob.glob('cadernos/*.json'))
    if a.base:
        import os
        import subprocess
        import tempfile
        n = 0
        for f in arqs:
            antes = set()
            r = subprocess.run(['git', 'show', f'{a.base}:{f}'], capture_output=True, text=True)
            if r.returncode == 0:
                with tempfile.NamedTemporaryFile('w', suffix='.json', delete=False, encoding='utf-8') as tmp:
                    tmp.write(r.stdout)
                try:
                    antes = {c['frase'] for c in citacoes(tmp.name)}
                except Exception:
                    antes = set()
                os.unlink(tmp.name)
            for c in citacoes(f):
                if c['frase'] not in antes:
                    n += 1
                    print(f"::warning file={f}::[{c['tema']}] {c['campo']}: julgado sem origem (súmula, tema, processo/informativo ou Jurisprudência em Teses): \"{c['frase'][:140]}\"")
        print(f'juris_origem: {n} citação(ões) nova(s) sem identificador (só aviso).')
        return 0
    if a.contar:
        tot = 0
        for f in arqs:
            n = len(citacoes(f))
            tot += n
            if n:
                print(f'{n:5} {f}')
        print(f'{tot:5} total')
        return 0
    busca = Busca(carregar_acervo(a.acervo))
    saida = []
    for f in arqs:
        for c in citacoes(f):
            trib = {'Supremo': 'STF', 'Superior Tribunal de Justiça': 'STJ'}.get(c['quem'], c['quem'])
            trib = trib if trib in ('STF', 'STJ') else (None if 'STF' in c['quem'] and 'STJ' in c['quem'] else None)
            c['caderno'] = f
            c['candidatos'] = busca.top(c['frase'], trib if trib in ('STF', 'STJ') else None, a.k)
            saida.append(c)
    json.dump(saida, sys.stdout, ensure_ascii=False, indent=1)
    return 0


if __name__ == '__main__':
    sys.exit(main())
