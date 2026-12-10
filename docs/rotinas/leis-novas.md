# Rotina: leis novas (escrever as páginas)

Roda de segunda a sexta às 9h37 de Recife, em sessão nova. O vigia sem IA (workflow `leis-novas.yml`) já rodou às 7h17 e deixou as pendências em `estado.json` no branch `vigia-leis-novas`. Regras da página: `leis-novas/LEIA-ME.md`.

## Passos
1. Ler as pendências, sem clonar nada:
   `gh api repos/Fastzinho/tp-informativos/contents/estado.json?ref=vigia-leis-novas --jq .content | base64 -d`
   Campo `pendentes` (ordem: alta primeiro, mais antiga primeiro). **Lista vazia: encerrar a sessão aqui, sem PR e sem mensagem.**
2. Pegar no máximo **2 normas por dia** (tokens). O resto fica para o dia seguinte. Emenda constitucional e lei que mexe em código ou estatuto vêm antes.
3. Para cada uma:
   - Texto oficial: o link `legis.senado.leg.br/norma/<id>` do campo `fontes` (o Planalto não abre do container). Sem link do Senado, procurar no LexML (`https://www.lexml.gov.br/urn/urn:lex:br:federal:lei:AAAA-MM-DD;NUMERO`).
   - Ler também, no app ou na lei seca do site, o artigo que a norma altera (para a tabela antes × depois).
   - Decidir: entra (escrever) ou não entra. Norma "media" sem cara de prova: não escrever; anotar no PR do dia por que ficou de fora.
   - Escrever `leis-novas/<slug>.json` seguindo o LEIA-ME e a página-modelo `leis-novas/lei-15438-2026.json` (campo `fonte` = publicação do Senado).
   - Copiar o texto integral por script, nunca à mão: `python3 -I ferramentas/leis-novas/texto.py leis-novas/<slug>.json`.
4. `python3 -I ferramentas/leis-novas/confere.py` com zero problemas.
5. **Um PR por dia, só quando houver página** (regra de merges do projeto): branch `leis-novas/AAAA-MM-DD`, título "Leis novas: <números>", corpo com a lista e o motivo de cada uma. Ligar o auto-merge logo após abrir (`gh api -X PUT repos/Fastzinho/tp-informativos/pulls/N/ccr/auto_merge -f merge_method=merge`). Se der 422 "clean", mesclar direto com o check verde.
6. Quando o PR entrar no main, a norma passa sozinha a "publicada" no estado na rodada seguinte do vigia.

## Uma vez por semana (sexta)
- MPs com página: conferir no Congresso se foram convertidas, prorrogadas ou perderam a eficácia; atualizar `situacao` e `vigencia` no mesmo PR do dia.
- Se `estado.json` tiver `falhas` nas duas fontes por mais de 2 dias seguidos, avisar o Jonatan.

## Custo
Sessão vazia (sem pendência) encerra no passo 1. Medição de 2026: cerca de 4 normas altas por mês, ou seja, perto de 4 sessões com escrita e 1 PR em cada uma; o resto encerra cedo.
