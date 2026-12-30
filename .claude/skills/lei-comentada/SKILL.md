---
name: lei-comentada
description: Use para escrever ou rever uma leva de "Art. X comentado" de uma lei em lei-seca/<lei>.json (comentário publicado no site e aberto pelo app). Não use para explicar um artigo numa conversa nem para leis novas (skill leis-novas).
---
# Lei seca comentada: uma leva

Regras: `lei-seca/LEIA-ME.md` (seção 4 = fluxo, 5 = escrita, 9 = selos). Esta skill só dá a ordem. Escrita e revisão pedem modelo forte. Uma thread por lei; leva de 20 a 30 artigos seguidos; formato de referência: os artigos do Código Civil com blocos `secao` (regra 15).

## Entrada
Lei (slug), faixa de artigos, clone do app ao lado (`../tchaupobreza/codigo-fonte`). No app, gere antes `public/juris-links.json` (`node --experimental-strip-types scripts/juris-links/build.ts`): não está no git e sem ele os julgados saem vazios.

Lei curta (resolução, lei de poucos artigos): página única da norma, `"formato": "pagina_unica"` e objeto `comentada` (LEIA-ME, seção 3). Código e lei longa: uma página por artigo.

## Passos
0. **Dossiê do grupo** (seção 4, etapa 0) e portfólio de cobrança (regra 16c). Saída: por artigo, o que entra no comentário, o que vai ao caderno e o julgado que falta na base do app (vai num PR do app antes da leva).
1. `python3 -B ferramentas/lei-seca/atualiza.py lei-seca/<lei>.json --app ../tchaupobreza/codigo-fonte --novos <faixa>`. Esperado: esqueleto dos artigos novos, sem revogados.
2. **Escrever** por artigo `tema`, `resumo` (até 80 palavras), `blocos`, `juris`, `revisado_em`. Conferir ao escrever as regras 2, 9 e 11 a 16. Nada de questão no comentário (regra 16): quem pratica vai ao app pelo botão "Praticar".
3. `atualiza.py` de novo e `python3 -B ferramentas/lei-seca/confere.py`. Esperado: zero problemas.
4. `python3 -B ferramentas/lei-seca/selos.py --gera --app ../tchaupobreza/codigo-fonte`. Esperado: zero erros.
5. **Revisão independente** (etapa 3a): outro agente, que não escreveu, recebe lei + justificativas + teses + `confere.py --avisos` e aponta ERRO, SEM FONTE e RASO. Corrigir tudo.
6a. **SEO:** confira `docs/seo-paginas.md` (indexação por mérito, resposta citável no topo, links por número). Página nova ou title novo: seção "Uma página por intenção".
6. PR da leva pela skill `abrir-pr` do app (vale para os dois repositórios).
7. **Lacunas** (etapa 5): dispositivo ou julgado do comentário sem questão vira questão no PR do app da leva (skill `produzir-questoes` de lá); ponto que falta no caderno vai ao tema (skill `caderno`).

## Muda sozinho (não mexer)
Botão "Ver artigo comentado" e "Praticar" no app, links automáticos, ponte com os cadernos, Google com 4+ questões ou pela régua de qualidade (LEIA-ME seção 2).

## Pare e pergunte ao Jonatan se
- há julgado divergente sem tese firmada ou dúvida de mérito;
- o `atualiza.py` marcar `revisao_pendente` em artigo de leva anterior;
- a fonte oficial não abre e não há cópia confiável.
