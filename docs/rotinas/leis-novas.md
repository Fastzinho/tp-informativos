# Rotina: leis novas (escrever as páginas)

Roda de segunda a sexta às 14h37 de Recife (desde 28/12/2026), em sessão nova. O vigia sem IA (workflow `leis-novas.yml`, agendado para 7h17, mas o GitHub atrasa 6 a 7 horas) já rodou e deixou as pendências em `estado.json` no branch `vigia-leis-novas`. Regras da página: `leis-novas/LEIA-ME.md`.

## Passos
1. Ler as pendências, sem clonar nada:
   `gh api repos/Fastzinho/tp-informativos/contents/estado.json?ref=vigia-leis-novas --jq .content | base64 -d`
   Campo `pendentes` (ordem: alta primeiro, mais antiga primeiro). **Lista vazia, `resolucoes.json` (passo 1b) sem pendente e `leis-novas/fila/` sem arquivo: encerrar a sessão aqui, sem PR e sem mensagem.** Com fila, seguir para "Fila de 2026" abaixo (hoje PAUSADA: ver a seção; com a fila pausada e sem pendência, encerrar aqui).
1b. **Resoluções do CNMP, do CNJ e do TSE** (desde 16/12/2026, pedido do Jonatan): mesmo comando com `resolucoes.json` no lugar de `estado.json`. Campo `pendentes` (alta primeiro). Entra **1 ato por dia**, além das 2 normas do passo 2. Não tem página no site: o pacote é o do app e dos cadernos.
   - Ato que altera resolução do acervo do app (ex.: `nCNJ...` em `codigo-fonte/sources/legal/`): atualizar o texto como no passo 3b. Ato autônomo que cai em prova de carreira (MP, magistratura, cartórios, eleitoral): importar no acervo (`import.py` + `package.py --novas`), com a URL oficial do campo `url`.
   - Cadernos e questões: passos 3e a 3g (questões com base no texto do ato no acervo).
   - Depois do PR, pôr o slug em `ferramentas/leis-novas/resolucoes-tratadas.json` com `"feita: app PR #N"`; ato sem cara de prova vai com `"fora: <motivo>"`. Os dois saem das pendências na rodada seguinte do vigia. O arquivo entra no PR do site do dia (ou num PR só dele, se não houver outro).
   - Lista vazia: nada a fazer aqui. Só ela não abre sessão de escrita.
2. Pegar no máximo **2 normas por dia** (tokens; o pacote completo pesa). O resto fica para o dia seguinte. Emenda constitucional e lei que mexe em código ou estatuto vêm antes.
3. **Pacote completo por norma** (regra do Jonatan, 10/12/2026: "já resolve a legislação, atualiza os cadernos, as questões existentes e cria questões novas"; também no `docs/DECISOES.md` do app). Clone raso dos dois repositórios lado a lado (`tp-informativos` e `tchaupobreza`). Para cada norma:
   a. **Texto oficial:** o link `legis.senado.leg.br/norma/<id>` do campo `fontes` (o Planalto não abre do container). Sem ele, o LexML (`https://www.lexml.gov.br/urn/urn:lex:br:federal:lei:AAAA-MM-DD;NUMERO`).
   b. **Legislação no app:** se a norma altera lei do acervo, rode no app os passos 2 a 4 do `codigo-fonte/scripts/legal/VIGIA.md` só para as normas alteradas (`vigiar.py texto --ids <norma>`, conferir, `aplicar --artigos`). Se a Câmara ainda não consolidou, aplique a partir do texto da lei alteradora com um `fixes` no manifest (VIGIA.md, passo 1). Lei nova autônoma que cai em prova: importar no acervo (`import.py` + `package.py --novas`).
   c. **Página:** `leis-novas/<slug>.json` pelo `leis-novas/LEIA-ME.md` e a página-modelo `leis-novas/lei-15438-2026.json`; texto integral por script: `python3 -I ferramentas/leis-novas/texto.py leis-novas/<slug>.json`. Na mesma passada, `disciplina` e os `flashcards` (regra 8 do LEIA-ME, de 4 a 12). Norma "media" sem cara de prova, ou "alta" cujo trecho de prova foi vetado: não escrever; pôr o slug e o motivo em `ferramentas/leis-novas/fora.json` (sai das pendências) e anotar no PR.
   c2. **Tipo de norma** (`leis-novas/LEIA-ME.md`, seção 6a): norma que altera lei existente leva o comentário de fundo ao artigo alterado (passo d). Lei autônoma relevante: só a página da norma nesta rotina; avisar o Jonatan no PR, com o número de artigos, que ela pede lei seca completa (levas próprias, fora desta rotina).
   d. **Lei seca do site:** `ferramentas/lei-seca/atualiza.py` na lei alterada (se ela tem página em `lei-seca/`); artigo comentado que ficar com `revisao_pendente` tem o comentário revisto no mesmo PR (`lei-seca/LEIA-ME.md`, seção 6).
   e. **Cadernos:** procurar nos `cadernos/*.json` o artigo alterado e o assunto (ex.: "seis meses", "decadência"), inclusive quadros, tabelas, literalidades e pegadinhas. Corrigir e registrar em `mudancas` do tema.
   f. **Questões existentes (app):** `vigiar.py impacto` + busca pelo número do artigo em `stem`/`explanation`. Resposta igual: atualizar `quote`/`explanation`. Gabarito que muda: `retired` + `retiredNote` com a norma e id novo (nunca inverter no mesmo id).
   g. **Questões novas (app):** cada dispositivo novo ou alterado ganha questão, em pares Certo/Errado, pelo `docs/conteudo/05-questoes.md` do app (faixa de 48% a 55% de Errado). Depois: `classificacao.ts --update`, `scripts/cycle/plans.ts` e `npm test` nos testes afetados.
4. `python3 -I ferramentas/leis-novas/confere.py` (e `ferramentas/lei-seca/confere.py` se mexeu na lei seca) com zero problemas.
5. **No máximo 1 PR por repositório por dia** (regra de merges do projeto), só quando houver mudança:
   - **tp-informativos:** branch `leis-novas/AAAA-MM-DD`, título "Leis novas: <números>" (página, lei seca e cadernos juntos).
   - **tchaupobreza:** branch `lei-seca/norma-AAAA-MM-DD`, título "Lei seca: <números> (texto e questões)".
   Corpo com as duas linhas de atribuição do projeto, a lista e o motivo de cada uma. Ligar o auto-merge logo após abrir (`gh api -X PUT repos/Fastzinho/<repo>/pulls/N/ccr/auto_merge -f merge_method=merge`); 422 "clean" = mesclar direto com o check verde. **Deixar para o Jonatan** (sem auto-merge) quando houver gabarito trocado, mais de 10 itens aposentados, artigo removido ou dúvida de mérito.
5b. **Norma de peso e recente (DOU há até 3 dias; nunca da fila de 2026):** escrever o artigo do JusBrasil pela seção 8 do `leis-novas/LEIA-ME.md` no arquivo `jusbrasil/<slug>.md` da pasta do projeto e avisar o Jonatan com o link do arquivo (publicação só com o OK dele, pelo navegador).
6. Quando o PR do site entrar no main, a norma passa sozinha a "publicada" no estado na rodada seguinte do vigia.

## Fila de 2026 (Jonatan, 10/12/2026)
**PAUSADA desde 11/12/2026 (auditoria geral do site, OK do Jonatan):** não pegar normas da fila. Volta quando o Google tiver indexado pelo menos 50% do sitemap (GSC > Páginas) ou em 15/01/2027, o que vier primeiro; quem retomar apaga esta linha. As pendências do dia (passo 1 em diante) seguem normais.

Depois das pendências do dia (ou se não houver nenhuma, em vez de encerrar no passo 1), pegar até **8 normas** de `leis-novas/fila/2026.json`, na ordem, pulando as que já têm `leis-novas/<slug>.json`. Para estas, **só a página** (passo 3c: JSON + `texto.py`, comentário e flashcards pela régua do LEIA-ME), sem o pacote completo: o acervo do app já recebeu essas mudanças pela vigia semanal. Entram no mesmo PR do site do dia. Fila vazia: apagar o arquivo no PR e avisar o Jonatan que acabou.

## Uma vez por semana (sexta)
- MPs com página: conferir no Congresso se foram convertidas, prorrogadas ou perderam a eficácia; atualizar `situacao` e `vigencia` no mesmo PR do dia.
- Se `estado.json` tiver `falhas` nas duas fontes por mais de 2 dias seguidos, avisar o Jonatan.
- **TSE à mão:** o site do TSE recusa robôs, então `resolucoes.json` sempre traz a falha do TSE. Toda sexta, buscar na web "resolução TSE" dos últimos 7 dias (notícias do próprio TSE primeiro) e tratar o que achar como no passo 1b. Em ano de eleição (resoluções de março), conferir todas as do calendário eleitoral.
- Se `resolucoes.json` tiver falha do CNMP ou do CNJ por mais de 2 dias seguidos, avisar o Jonatan.

## Custo
Sessão vazia (sem pendência de lei ou de resolução e sem fila) encerra no passo 1. Medição de 2026: cerca de 4 normas altas por mês, ou seja, perto de 4 sessões com escrita, 1 PR no site e 1 no app em cada uma (o do app gasta uns 5 minutos de Actions); o resto encerra cedo.
