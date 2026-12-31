#!/usr/bin/env python3
"""Trava do "Marcar como lido" no começo e no fim (regra em docs/lido.md, desde 31/12/2026).

Toda página de leitura de estudo tem a caixa de lido no TOPO e no FIM, as duas com o mesmo registro
(sincronizadas pelo tpi.js). Esta checagem reprova o PR quando:
  1. aparece um post type novo (register_post_type) que não está em LEITURA nem em ISENTOS; ou
  2. o renderizador de um tipo de leitura perde a caixa do topo ou a do fim.
Tipo novo de conteúdo: ponha em LEITURA (arquivo, função e as duas chamadas) ou em ISENTOS (com o motivo).
Roda em todo PR (é rápida). Uso: python3 -I ferramentas/lido.py
"""
import os
import re
import sys

RAIZ = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))

# post type -> lista de (arquivo, função, {rótulo: regex que precisa aparecer no corpo da função})
LEITURA = {
	'informativo': [('tp-informativos.php', 'tpi_wrap_content', {
		'topo': r"tpi_botao_lido\(\s*\$id,\s*true\s*\)",
		'fim': r"tpi_botao_lido\(\s*\$id\s*\)",
	})],
	'caderno': [('includes/cadernos.php', 'tpc_card', {
		'topo': r"tpc_botao_lido\(\s*\$p,\s*\$disc->post_title\s*\)",
		'fim': r"tpc_botao_lido\(\s*\$p,\s*\$disc->post_title,\s*true\s*\)",
	})],
	'lei_seca': [
		('includes/lei-seca.php', 'tpl_pagina_artigo', {
			'topo': r"tpl_caixa_lido\(\s*\$d,\s*true\s*\)",
			'fim': r"tpl_caixa_lido\(\s*\$d\s*\)",
		}),
		('includes/lei-seca.php', 'tpl_pagina_comentada', {
			'topo do artigo (?a=)': r"tpl_caixa_lido\(\s*\$um,\s*true\s*\)",
			'fim do artigo (?a=)': r"tpl_caixa_lido\(\s*\$um\s*\)",
			'topo da norma': r"tpi-lido tpi-lido--topo tpl-lido-norma",
			'fim da norma': r"tpi-lido tpl-lido-norma",
		}),
	],
	'lei_nova': [('includes/leis-novas.php', 'tpn_pagina', {
		'topo': r"tpn_caixa_lido\(\s*\$id\s*\)",
		'fim': r"tpn_caixa_lido\(\s*\$id,\s*true\s*\)",
	})],
	'tese_jt': [('includes/teses.php', 'tpt_pagina', {
		'topo': r"tpt_caixa_lido\(\s*\$id\s*\)",
		'fim': r"tpt_caixa_lido\(\s*\$id,\s*true\s*\)",
	})],
}

ISENTOS = {
	'concurso': 'página de concurso (edital, plano, links): não é leitura de estudo',
}


def corpo(texto, nome):
	m = re.search(r'^function\s+' + re.escape(nome) + r'\s*\(', texto, re.M)
	if not m:
		return None
	fim = re.search(r'^function\s+\w+\s*\(', texto[m.end():], re.M)
	return texto[m.start(): m.end() + fim.start()] if fim else texto[m.start():]


def ler(rel):
	with open(os.path.join(RAIZ, rel), encoding='utf-8') as f:
		return f.read()


def main():
	erros = []
	php = ['tp-informativos.php'] + sorted('includes/' + f for f in os.listdir(os.path.join(RAIZ, 'includes')) if f.endswith('.php'))
	tipos = set()
	for rel in php:
		for m in re.finditer(r"register_post_type\(\s*'([a-z_]+)'", ler(rel)):
			tipos.add(m.group(1))
			if m.group(1) not in LEITURA and m.group(1) not in ISENTOS:
				erros.append(f"{rel}: post type '{m.group(1)}' novo. Página de leitura tem lido no topo e no fim (docs/lido.md): ponha em LEITURA ou ISENTOS de ferramentas/lido.py.")
	for tipo, rends in LEITURA.items():
		if tipo not in tipos:
			erros.append(f"ferramentas/lido.py: '{tipo}' está em LEITURA mas não é mais registrado; tire da lista.")
		for rel, fn, exige in rends:
			c = corpo(ler(rel), fn)
			if c is None:
				erros.append(f"{rel}: função {fn}() sumiu; atualize ferramentas/lido.py para o renderizador novo de '{tipo}'.")
				continue
			for rot, rx in exige.items():
				if not re.search(rx, c):
					erros.append(f"{rel}: {fn}() ({tipo}) sem a caixa de lido do {rot}. Regra: lido no começo e no fim (docs/lido.md).")
	if erros:
		print('\n'.join(erros))
		return 1
	print(f"lido no topo e no fim: {sum(len(r) for r in LEITURA.values())} renderizadores de {len(LEITURA)} tipos; isentos: {', '.join(ISENTOS)}")
	return 0


if __name__ == '__main__':
	sys.exit(main())
