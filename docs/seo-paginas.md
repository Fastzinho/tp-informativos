# SEO das páginas do site (busca e IA)

Regras para quem cria ou muda página indexável (lei seca comentada, leis novas, cadernos, concursos, guias, informativos). As skills que mexem nessas páginas apontam para cá. Regras de cada tipo de página continuam no LEIA-ME da pasta; aqui fica só o que vale para todas. Consolidado em 21/12/2026 (Jonatan: "incorporar nas skills as principais práticas").

## Medir antes de mudar
1. Search Console pela aba **Páginas**, filtrando a seção pelo endereço e tirando home e páginas institucionais. Nunca CTR médio nem a aba Consultas (esconde a maior parte dos cliques).
2. Mudança grande só depois da reavaliação com data marcada. Volume de busca: Ubersuggest e Planejador do Google; o volume do Bing não serve de pauta.

## Indexação por mérito
3. Só vai ao Google a página que tem conteúdo próprio: artigo comentado com 4 ou mais questões no app; página da lei com ao menos um comentado; de leis novas, só a `/comentada/` (o texto integral é noindex); tema de caderno com página própria pelo critério de `cadernos/LEIA-ME.md`. O resto fica no ar com `noindex,follow`.
4. Tipo novo de página indexável só depois da medição de indexação (meta: metade do sitemap indexada; reavaliação 15/01/2027). Antes disso, nasce `noindex,follow`. Exceção (21/12/2026): `/lei-seca/novidades-legislativas/` nasce indexável, porque substitui a seção de novidades da vitrine (é o hub das normas, com conteúdo próprio), e a vitrine passou a mostrar só as 6 mais recentes.
5. Peso: o Google lê até 2 MB de HTML. O workflow de peso avisa acima de 1,8 MB; passou, enxugar ou dividir com 301.

## Uma página por intenção
6. Cada busca tem uma página dona. Antes de criar página, procure no site quem já responde à mesma busca; se existir, melhore a existente ou ligue as duas, nunca duas páginas para a mesma busca.
7. Vocabulário público: "questões" (nunca "C/E", "itens"); concorrente pelo nome só nos guias comparativos, com critérios e data de conferência.

## Título, descrição e dados estruturados
8. Title com o termo que as pessoas buscam no começo; descrição até 160 caracteres, em frases inteiras. Aviso de "title longo" em "Art. X ... comentado" e de URL longa de julgado: ignorar (mudar URL exige 301 e não compensa).
9. Schema: o que o plugin já gera (Legislation, Article, Person, Breadcrumb). Não usar schema de Quiz nem FAQ para rich result.

## Links internos
10. Link feito na hora de montar a página, por código (`includes/links-*.php`), nunca escrito à mão nos JSON: só para página publicada e indexável, na 1ª menção, com teto por tema, texto do link = a própria menção. Para ganhar link, basta citar a norma, o artigo ou o processo pelo número.
11. Nota do texto da lei ("Redação dada pela Lei nº X, de AAAA") aponta para a página comentada da norma (21/12/2026). Norma nova publicada ganha os links no deploy seguinte.

## IA (respostas do ChatGPT, Gemini, Google)
12. Resposta citável no topo: um parágrafo que responde sozinho (o que é, o que mudou, desde quando), com data. Nos cadernos é o "Em 30 segundos"; nas leis novas, o "Em resumo" da comentada.
13. Data de atualização verdadeira: `revisado_em` e "atualizado em" só mudam com mudança real de conteúdo.
14. Robôs de IA liberados no robots.txt e no CDN; páginas públicas em HTML do servidor, sem depender de JS. O `llms.txt` existe, mas não é prioridade (nenhum buscador grande confirma que o usa).
15. Bing: o IndexNow só envia URL do sitemap, 1 vez a cada 24 h, até 150 por dia (`includes/bing.php`). O ChatGPT não depende do índice do Bing.
15a. Sitemap sem página vazia: tipo com página `noindex` precisa estar registrado em `includes/sitemap-sem-vazios.php` (filtro `tpi_sitemap_indexavel`), senão o Rank Math pagina pelo total de posts e as últimas páginas do sitemap dão 404 (lei seca 29/12/2026, cadernos 01/01/2027).

## O que não fazer
16. Nada de rotina semanal de IA para SEO: script sem IA ou decisão pontual. Nada de link pago, troca de links ou texto de enchimento para indexar.
