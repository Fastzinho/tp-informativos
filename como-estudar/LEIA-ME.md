# Como estudar (guias de método de estudo)

Cada `NN-<slug>.html` vira um post nativo do WordPress em `/como-estudar/<slug>/`. O cabeçalho em comentário define
`slug`, `categoria` (nome exato de uma categoria de `_categorias.json`), `title (Rank Math)` (vira o título do post),
`description` (meta description e resumo), `palavra-chave` e `secundárias` (foco no Rank Math).

- O plugin sincroniza na primeira visita depois do deploy (`includes/como-estudar.php`).
- Post já existente só é atualizado pelo arquivo se não foi editado no painel depois da última sincronização. Editou no WordPress? A partir daí, vale o painel.
- `_hub.html` cria a página `/como-estudar/` uma vez só; depois disso ela é editada no painel.
- Regra editorial: só método de estudo. Conceito jurídico vai para os cadernos, julgado para os informativos, nada de nome de concurso no título e nada mirando "plano de estudo" genérico. Desde 26/11/2026, "plano/planejamento de estudos para concurso" e "planilha de estudos para concurso" são do guia de cronograma (SERP igual à de "cronograma"); a home mira "plataforma de estudos para concursos". Exceção aprovada pelo Jonatan em 04/12/2026: guias que ajudam a escolher o concurso ou a fixar a meta de nota (`concursos-mais-dificeis`, `nota-de-corte-concurso`), desde que todo número venha de documento oficial (edital, resultado, "demanda de candidatos por vaga") e o que for opinião esteja dito como opinião. Preços de terceiros (guia TEC/QC) levam a data da conferência no texto e devem ser conferidos de novo a cada 3 meses ou quando o GSC mostrar queda.

## Resposta curta no topo (0.51.1)
Todo guia abre com um parágrafo `<p><strong>Resposta curta:</strong> …</p>` logo depois do cabeçalho: 1 a 3 frases que respondem à pergunta do title com um critério objetivo, um número ou uma regra prática, antes do desenvolvimento. É o trecho que buscadores e IAs citam. Todo número dele precisa estar no corpo do guia, com a fonte; regra prática nossa é dita como tal no corpo. Não use FAQPage (não gera rich result) e não mexa em title/H1 por causa dele.

## Gerador de cronograma (0.29.0)
O guia `16-cronograma-de-estudos-para-concurso.html` traz o shortcode `[tp_cronograma]`, desenhado por `includes/cronograma.php` (o post é gravado sem usuário e o kses tiraria `<input>` do corpo). A conta roda no navegador (`assets/tpcrono.js`), sem enviar nada ao servidor. "Carregar um edital" lê os concursos publicados pela rota `/wp-json/tp/v1/cronograma-edital/<slug>`; a lista mostra só os indexáveis. Link direto: `?edital=<slug>#gerador` (a seção "Como estudar para X" das páginas /concursos/ já usa). Regras práticas do gerador (reta final de 1 a 4 semanas, 20% do dia para revisão, metade pelo peso e metade pelo tamanho) estão ditas no texto do guia; mudou no JS, mude no texto.

## Hub por etapas (0.30.0)
Desde 30/11/2026 o hub `/como-estudar/` lista os guias pelas etapas do método (Planejar, Estudar a teoria e a lei, Praticar, Revisar, Na hora da prova, Ferramentas), definidas em `tpv_etapas()` em `includes/vitrine.php`. **Guia novo: inclua o slug numa etapa**, na ordem de leitura; se ficar fora, aparece em "Mais guias" no fim do hub. O selo do card, a trilha da capa (aponta para `/como-estudar/#<etapa>`) e o "Continue lendo" usam a etapa. A `categoria` do cabeçalho continua obrigatória, mas só define a cor e a arte da capa; as páginas de categoria estão com noindex e fora do sitemap.

## Title sem o nome do site (0.43.0)
Desde 04/12/2026 o plugin grava o `rank_math_title` de cada guia igual ao `title (Rank Math)` do cabeçalho, sem " - Tchau Pobreza" no fim (o Google mostra o nome do site à parte, e o sufixo cortava metade dos títulos). Mantenha o title em até ~60 caracteres. Cada guia deve linkar, no corpo, as páginas de conteúdo do assunto (lei seca comentada, caderno da disciplina, informativos STJ/STF, páginas /concursos/), não só a página geral.
