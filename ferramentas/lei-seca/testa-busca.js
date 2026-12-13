#!/usr/bin/env node
/* Trava da busca da lei seca do site (0.70.0, Jonatan 13/12/2026: "já pedi pra ajustar esse buscador algumas vezes").
 * Monta o índice como tpl_busca_itens() (includes/lei-seca.php): um item por lei (l=1) com nome, sigla, norma, número
 * sem ponto e apelidos (lidos de tpl_apelidos no PHP, fonte única), mais os artigos das leis da 1ª leva. Roda a busca
 * real (assets/tpv.js, TPVBusca) e confere o 1º resultado de cada busca de BUSCAS.
 * Busca que falhou na mão de alguém? Some uma linha em BUSCAS no mesmo PR da correção. Roda no "conferir".
 * Uso: node ferramentas/lei-seca/testa-busca.js */
'use strict';
const fs = require('fs'), path = require('path');
const raiz = path.join(__dirname, '..', '..');
const TPV = require(path.join(raiz, 'assets', 'tpv.js'));

// [busca, slug da lei esperada em 1º (ou "slug#art-N" para artigo)]
const BUSCAS = [
  ['14133', 'lei-de-licitacoes'], ['14.133', 'lei-de-licitacoes'], ['lei 14133', 'lei-de-licitacoes'], ['Lei nº 14.133/2021', 'lei-de-licitacoes'],
  ['licitações', 'lei-de-licitacoes'], ['nova lei de licitações', 'lei-de-licitacoes'], ['nllc', 'lei-de-licitacoes'],
  ['código penal', 'codigo-penal'], ['codigo penal', 'codigo-penal'], ['cp', 'codigo-penal'], ['codigo penla', 'codigo-penal'],
  ['código penal militar', 'codigo-penal-militar'], ['cpp', 'codigo-de-processo-penal'], ['código de processo penal', 'codigo-de-processo-penal'],
  ['constituição fed', 'constituicao-federal'], ['constituição federal', 'constituicao-federal'], ['cf', 'constituicao-federal'], ['constituicao', 'constituicao-federal'],
  ['código civil', 'codigo-civil'], ['cc', 'codigo-civil'], ['cpc', 'codigo-de-processo-civil'], ['ctn', 'codigo-tributario-nacional'],
  ['cdc', 'codigo-de-defesa-do-consumidor'], ['eca', 'estatuto-da-crianca-e-do-adolescente'], ['lep', 'lei-de-execucao-penal'],
  ['lindb', null], ['maria da penha', null], ['8112', null], ['lei de drogas', null],
  ['art 121 cp', 'codigo-penal#art-121'], ['art. 5 cf', 'constituicao-federal#art-5'], ['art 75 14133', 'lei-de-licitacoes#art-75'],
];

const php = fs.readFileSync(path.join(raiz, 'includes', 'lei-seca.php'), 'utf8');
const bloco = php.slice(php.indexOf('function tpl_apelidos'), php.indexOf('function tpl_busca_url'));
const apel = {};
for (const m of bloco.matchAll(/'([^']+)' => '([^']*)'/g)) apel[m[1]] = m[2];
if (Object.keys(apel).length < 20) { console.error('tpl_apelidos não encontrado no PHP'); process.exit(1); }

const dir = path.join(raiz, 'lei-seca'), itens = [], ids = {};
for (const f of fs.readdirSync(dir).filter(f => f.endsWith('.json'))) {
  const d = JSON.parse(fs.readFileSync(path.join(dir, f), 'utf8')), slug = d.slug || f.replace(/\.json$/, '');
  const tf = path.join(dir, 'texto', slug + '.json'), tx = fs.existsSync(tf) ? JSON.parse(fs.readFileSync(tf, 'utf8')) : {};
  const semPonto = s => String(s || '').replace(/(\d)\.(\d)/g, '$1$2');
  ids[d.lei] = slug;
  itens.push({ t: d.lei, d: d.sigla || '', g: d.norma || '', p: (semPonto((d.sigla || '') + ' ' + (d.norma || '')) + ' ' + (apel[d.id_app] || '')).trim(), x: 1, l: 1, q: (tx.totais || {}).questoes || 0, u: slug });
  if (!((tx.totais || {}).comentados) && (d.ordem || 0) >= 100) continue;
  for (const pt of tx.partes || []) for (const a of pt.artigos) {
    if (a.revogado) continue;
    itens.push({ t: a.rotulo + (a.rubrica ? ' · ' + a.rubrica : ''), d: d.sigla || '', g: pt.titulo || '', u: slug + '#' + a.rotulo.toLowerCase().replace(/[º°.]/g, '').replace(/\s+/g, '-') });
  }
}
TPV.prepara(itens);
let erros = 0;
for (const [b, esperado] of BUSCAS) {
  const q = TPV.norm(b.trim()).replace(/(\d)\.(\d)/g, '$1$2');
  const r = TPV.busca(itens, q, true), top = r[0] && r[0].u;
  const ok = esperado === null ? r.length > 0 && !!r[0].l : top === esperado;
  if (!ok) { erros++; console.error('FALHOU "' + b + '": esperado ' + (esperado || 'uma lei') + ', veio ' + (r.slice(0, 3).map(x => x.u).join(', ') || 'nada')); }
}
console.log(erros ? erros + ' de ' + BUSCAS.length + ' buscas falharam.' : 'busca da lei seca: ' + BUSCAS.length + ' buscas ok (' + itens.length + ' itens)');
process.exit(erros ? 1 : 0);
