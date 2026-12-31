---
name: caderno
description: Use para escrever, reformar, corrigir ou dividir um tema dos cadernos sistematizados (cadernos/<disciplina>.json), inclusive o ponto que falta para uma questão do app. Não use para comentário de artigo (skill lei-comentada).
---
# Caderno: escrever ou corrigir um tema

Regras: `cadernos/LEIA-ME.md` (campos do tema, lei, origem do julgado, links) e, no app, `docs/conteudo/11-13-cadernos.md` + seção 5.3 de `docs/conteudo/05-questoes.md`. Esta skill só dá a ordem.

## Entrada
Disciplina e tema (slug), ou a lista de pontos que outra frente mandou (questões, lei comentada, leis novas). Clone do app ao lado (`../tchaupobreza/codigo-fonte`).

## Passos
1. Achar o tema pelo `tax` (nó da taxonomia) ou pelos `dispositivos`. Ponto de outro tema: corrija o `tax` da questão, não inche o tema errado.
   Lei de um estado vai sempre no caderno `Legislação de <estado>`; lei nacional nunca vai para caderno estadual (`cadernos/LEIA-ME.md`, seção "Legislação estadual").
2. Escrever no lugar certo do tema (resumo, esquema, figuras, lei, juris, detalhes, pegadinhas), sem repetir o que já está no card. Mudança de lei ou correção: registrar em `mudancas`.
3. Julgado: origem conferida no acervo (`python3 ferramentas/juris_origem.py --acervo /mnt/project-files/juris cadernos/<caderno>.json`); sem origem achada, fica pendente, nunca chute.
4. Lei: `python3 ferramentas/conferir_lei.py --acervo ../tchaupobreza/codigo-fonte/public/legal` (e `--carimbar … cadernos/<caderno>.json` quando conferido).
5. `git diff --name-only origin/main...HEAD | BASE=origin/main bash ferramentas/conferir.sh`. Esperado: "Tudo certo." (cobre JSON, sobreposição, lei do artigo, repetição).
6a. **SEO:** confira `docs/seo-paginas.md` (indexação por mérito, resposta citável no topo, links por número). Página nova ou title novo: seção "Uma página por intenção".
6. PR pela skill `abrir-pr` do app. Se o tema mudou por causa de questões, o PR do app do mesmo lote vai junto.

## Pare e pergunte ao Jonatan se
- a mudança pede renomear o slug de um tema publicado (o lido do aluno depende dele);
- o tema precisa ser dividido ou fundido com outro (seção 11 do playbook).
