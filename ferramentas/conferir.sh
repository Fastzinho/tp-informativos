#!/usr/bin/env bash
# Conferência única dos PRs (check obrigatório "conferir" do main, desde 10/12/2026).
#
# Roda em TODO PR, para o auto-merge nunca ficar esperando um check que não existe. Recebe a lista de
# arquivos mudados (um por linha, na entrada padrão) e só roda as checagens pesadas da área que o PR mexeu:
#   sempre      php -l nos .php mudados, JSON válido nos .json mudados, aviso se o PR mexeu na versão,
#               lido no topo e no fim de toda página de leitura (ferramentas/lido.py, docs/lido.md, desde 31/12/2026)
#   cadernos    sobreposição entre temas, repetição dentro do tema (playbook, seções 11 e 12) e lei do artigo
#               (norma_na_lei.py: bloco lei sem norma no ref trava; artigo solto em texto novo só avisa)
#               e origem do julgado (juris_origem.py: julgado novo sem súmula/tema/processo só avisa)
#   lei seca    confere.py, testa-grifos.js, selos.py e testa-busca.js (buscas que já falharam)
#   leis novas  confere.py e teste do Senado a partir do GitHub (sem gravar estado)
#   teses       ferramentas/teses/confere.py (Jurisprudência em Teses comentada, desde 30/12/2026)
# PR que só mexe em concursos/, docs/ etc. passa em poucos segundos.
#
# Uso local:  git diff --name-only origin/main... | ferramentas/conferir.sh
# Variável opcional BASE (ex.: origin/main) para a checagem de repetição dos cadernos.
set -uo pipefail
cd "$(dirname "$0")/.."

mapfile -t ARQ < <(grep -v '^$' || true)
echo "Arquivos mudados: ${#ARQ[@]}"

falhas=0
rodar() { # rodar "nome" comando...
	echo "::group::$1"
	if "${@:2}"; then echo "ok: $1"; else echo "::error::Falhou: $1"; falhas=$((falhas + 1)); fi
	echo "::endgroup::"
}
mexeu() { # mexeu 'regex' → 0 se algum arquivo mudado casa
	printf '%s\n' "${ARQ[@]}" | grep -Eq "$1"
}

# A própria conferência mudou: roda tudo.
TUDO=0
mexeu '^(ferramentas/conferir\.sh|\.github/workflows/conferir\.yml)$' && TUDO=1

# --- Sempre (só nos arquivos mudados que ainda existem) ---
php_mudados=(); json_mudados=()
for f in "${ARQ[@]}"; do
	[ -f "$f" ] || continue
	case "$f" in
		*.php) php_mudados+=("$f") ;;
		*.json) json_mudados+=("$f") ;;
	esac
done
if [ ${#php_mudados[@]} -gt 0 ]; then
	rodar "php -l (${#php_mudados[@]} arquivos)" bash -c 'for f in "$@"; do php -l "$f" >/dev/null || { php -l "$f"; exit 1; }; done' _ "${php_mudados[@]}"
fi
if [ ${#json_mudados[@]} -gt 0 ]; then
	rodar "JSON válido (${#json_mudados[@]} arquivos)" python3 -I -c '
import json, sys
ruins = []
for f in sys.argv[1:]:
    try:
        json.load(open(f, encoding="utf-8"))
    except Exception as e:
        ruins.append(f"{f}: {e}")
print("\n".join(ruins))
sys.exit(1 if ruins else 0)' "${json_mudados[@]}"
fi

# Lido no começo e no fim (regra do Jonatan, 31/12/2026). Rápida: roda em todo PR.
rodar "lido no topo e no fim" python3 -I ferramentas/lido.py

# Versão: quem carimba é o deploy (.github/workflows/deploy.yml). PR que sobe a versão gera conflito com os outros.
if mexeu '^tp-informativos\.php$' && [ -n "${BASE:-}" ] && git rev-parse -q --verify "$BASE" >/dev/null; then
	if git diff "$BASE" -- tp-informativos.php | grep -Eq "^[-+].*(\* Version:|define\( 'TPI_VERSION')"; then
		echo "::warning file=tp-informativos.php::Não suba a versão no PR: o deploy carimba sozinho (0.MINOR.<nº do deploy>). Mudar a versão no PR só gera conflito com os outros PRs."
	fi
fi

# --- Cadernos ---
if [ $TUDO = 1 ] || mexeu '^(cadernos/[^/]+\.json|ferramentas/sobreposicao\.py|ferramentas/repeticao\.py|ferramentas/norma_na_lei\.py|ferramentas/juris_origem\.py|ferramentas/poda/sobreposicao-conhecida\.json)$'; then
	rodar "cadernos: sobreposição" python3 ferramentas/sobreposicao.py --ci
	rodar "cadernos: lei do artigo" python3 -I ferramentas/norma_na_lei.py --ci ${BASE:+--base "$BASE"}
	if [ -n "${BASE:-}" ]; then
		rodar "cadernos: origem do julgado (só avisa)" python3 -I ferramentas/juris_origem.py --base "$BASE"
	fi
	if [ -n "${BASE:-}" ]; then
		rodar "cadernos: repetição" python3 ferramentas/repeticao.py --ci --base "$BASE"
	else
		echo "::warning::cadernos: repetição pulada (sem BASE)"
	fi
fi

# --- Lei seca ---
if [ $TUDO = 1 ] || mexeu '^(lei-seca/([^/]+|selos/[^/]+|texto/[^/]+)\.json|ferramentas/lei-seca/(selos\.py|confere\.py|testa-grifos\.js|testa-busca\.js|testa-negrito\.php)|assets/(tplg|tpv)\.js|includes/lei-seca\.php)$'; then
	rodar "lei seca: confere" python3 ferramentas/lei-seca/confere.py
	rodar "lei seca: grifos" node ferramentas/lei-seca/testa-grifos.js
	rodar "lei seca: selos" python3 ferramentas/lei-seca/selos.py
	rodar "lei seca: busca" node ferramentas/lei-seca/testa-busca.js
	rodar "lei seca: negrito na página" php ferramentas/lei-seca/testa-negrito.php
fi

# --- Leis novas ---
if [ $TUDO = 1 ] || mexeu '^(leis-novas/|ferramentas/leis-novas/|\.github/workflows/leis-novas\.yml$)'; then
	rodar "leis novas: confere" python3 -I ferramentas/leis-novas/confere.py
	rodar "leis novas: negrito na página" php ferramentas/lei-seca/testa-negrito.php
	# Teste de rede (o Senado às vezes não responde): só informa, não reprova o PR (igual ao workflow antigo).
	echo "::group::leis novas: Senado a partir do GitHub (só informa)"
	# 14/12/2026: com prazo. Sem ele, o Senado sem resposta prendia o job até o timeout de 6 min (PR #443, cancelado).
	timeout 60 python3 -I ferramentas/leis-novas/vigia.py --estado "${RUNNER_TEMP:-/tmp}/estado-leis-novas" --main . | head -40 || true
	timeout 60 python3 -I ferramentas/leis-novas/resolucoes.py --estado "${RUNNER_TEMP:-/tmp}/estado-resolucoes" | head -20 || true
	echo "::endgroup::"
fi

# --- Jurisprudência em Teses comentada ---
if [ $TUDO = 1 ] || mexeu '^(teses/|ferramentas/teses/)'; then
	rodar "teses: confere" python3 -I ferramentas/teses/confere.py
fi

if [ $falhas -gt 0 ]; then
	echo "::error::$falhas checagem(ns) falharam."
	exit 1
fi
echo "Tudo certo."
