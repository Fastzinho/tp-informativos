# Lei seca comentada

Versão 1, 01/12/2026. Aprovada pelo Jonatan em 01/12/2026. Esta é a regra em vigor: mudou a regra, muda este arquivo no PR.

## 1. O que é
Texto didático curto sobre UM artigo da lei, aberto pelo botão "Ver artigo comentado" no app e publicado no site. Ajuda a entender e a não errar questão. Não substitui o caderno sistematizado (que organiza o tema todo).

## 2. Quais artigos recebem comentário (ordem e régua)
- Ordem: progressiva, do art. 1º ao fim da lei (decisão do Jonatan, 01/12/2026). Uma thread por lei.
- Pula: artigo revogado e artigo sem texto normativo próprio (só rubrica). Artigo sem nenhuma questão no app recebe comentário curto (perto de 100 palavras).
- Levas de 20 a 30 artigos seguidos por PR (regra de lote de Actions).
- Indexação separada da produção: a página "Art. X comentado" só vai ao Google (index + sitemap) se o artigo tiver 4 ou mais questões no app (basis.unit, contado por script). As demais ficam no ar com noindex,follow e funcionam normalmente no painel do app.

## 3. Onde fica (uma fonte só)
- Um arquivo por lei nesta pasta: `lei-seca/<slug-da-lei>.json` (ex.: `codigo-penal.json`). Vira `/lei-seca/<slug>/` (página da lei) e `/lei-seca/<slug>/art-N-comentado/` (um por artigo).
- O texto inteiro da lei fica em `lei-seca/texto/<slug>.json`, gerado pelo `atualiza.py` (nunca editar à mão). Vira uma página por Título (`/lei-seca/<slug>/parte-geral-titulo-ii-crime/`), com todos os artigos, questões, julgados e os links "Ver artigo comentado" e "Praticar no app". Nome de Título que a lei não traz vai em `titulos` no JSON da lei.
- Google: página da lei sempre; página de Título com média de 1,5 questão por artigo; artigo comentado com 4 ou mais questões.
- O app não guarda cópia: o botão "Ver artigo comentado" lê `GET /wp-json/tp/v1/lei-seca-indice` e abre a página com `?tp_embed=1` (abas Resumo | Comentado, fora do Google).
- Texto da lei, revisão, número e ids das questões e julgados vêm do app por script; só o comentário é escrito à mão.

## 4. Fluxo de uma leva
1. `python3 ferramentas/lei-seca/atualiza.py lei-seca/<lei>.json --app <clone do app>/codigo-fonte --novos 21-40` cria o esqueleto dos próximos artigos (sem revogados) e atualiza texto, revisão, questões e julgados de todos.
2. Escrever `tema`, `resumo`, `blocos`, `juris` (chaves do `public/juris-links.json` do app, só as que tratam do artigo) e `revisado_em` de cada artigo novo. Base: texto da lei, justificativas das questões do artigo (`questoes_ids`) e julgados vinculados.
3. Rodar `atualiza.py` de novo (preenche os julgados) e `python3 ferramentas/lei-seca/confere.py`. Zero problemas antes do PR.
4. PR com a leva inteira (lote de Actions). Artigo sem `resumo` fica de fora do site.

### Campos do artigo
| campo | quem preenche | uso |
|---|---|---|
| `unit`, `slug`, `rotulo` | atualiza.py | id da unidade no app, endereço (`art-N-comentado`, nunca renomear), "Art. 7º" |
| `texto`, `revisao`, `rubrica`, `questoes`, `questoes_ids` | atualiza.py | texto em vigor, hash da revisão, rubrica oficial, contagem para a régua de indexação |
| `tema` | à mão | nome curto do assunto (entra no title) |
| `resumo` | à mão | até 80 palavras; vazio = não publica |
| `blocos` | à mão | lista de blocos (abaixo) |
| `juris` | à mão (chaves) + atualiza.py (texto, rótulo, link) | julgados vigentes sobre o artigo |
| `revisado_em` | à mão | AAAA-MM-DD da conferência com o texto em vigor |
| `indexar` | à mão, raro | `false` tira do Google sem tirar do ar |
| `revisao_pendente` | atualiza.py | a lei mudou depois do comentário: sai do site e do app até ser revisto (apague o campo ao rever) |

### Blocos
`{"tipo": ...}` com `tipo` em: `contexto` (texto), `exemplo` (texto), `tabela` (titulo, colunas, linhas), `texto` (titulo, texto), `nao_confunda` (colunas, linhas), `memorizar` (itens: [{texto}]), `pegadinha` (texto). Campo opcional `ref` (lista de dispositivos: "caput", "§ 1º", "inciso II") para a fase 2 (trecho na justificativa da questão).

## 5. Regras de escrita (objetivas)
1. Tamanho do Comentado: artigo comum 100 a 450 palavras. Artigo grande (3 ou mais grupos de parágrafos/incisos com assuntos diferentes, ex.: art. 121 e 129 do CP, art. 5º da CF): um bloco por grupo, com título e âncora, até 150 palavras por bloco, teto de 1.200 palavras no total. Passou disso, corta exemplo antes de cortar regra. Resumo: sempre até 80 palavras + 3 a 6 itens de "para memorizar", qualquer que seja o artigo.
2. Toda frase rastreável a: texto da lei em vigor, julgado de `juris-links.json`, súmula/tese com número, ou justificativa de questão do app. Sem fonte, sai.
3. Exemplo com personagens de nome comum e situação do dia a dia; uma situação por modalidade no máximo.
4. Tabela só quando compara 2+ coisas (modalidades, artigo vizinho). Máximo 4 colunas, 5 linhas.
5. "Não confunda" compara com artigo vizinho ou crime parecido citando número do artigo e pena.
6. Proibido: "como pode cair na FGV/Cebraspe" com questão inventada; atribuir cobrança a banca sem questão real do app; opinião doutrinária sem autor; repetir o caderno (linkar).
7. Vocabulário público: "questões"; nunca "C/E", "itens", "grátis"; "sites de questões" em vez de nomes de concorrentes.
8. Jurisprudência: citar tribunal, número e ano (ex.: "Súmula 599 do STJ"). Superada não entra.

## 6. Trava quando a lei muda
- `atualiza.py` compara a `revisao` guardada com a do app. Se mudou num artigo já comentado, marca `revisao_pendente: true`: o artigo sai do site (rascunho) e do índice do app até ser revisto.
- O app também confere: se a revisão do índice for diferente da do texto que ele tem, não mostra o botão.
- Ao rever: conferir cada frase com o texto novo, ajustar o comentário, apagar `revisao_pendente` e atualizar `revisado_em`.

## 7. Como aparece (simetria com o julgado comentado)
- Botão "Ver artigo comentado", igual ao "Ver julgado comentado": só aparece se o artigo tiver comentário.
- Onde: barra do artigo na Lei seca e no IE (ao lado de Jurisprudência), justificativa da questão (junto de "Rever teoria") e janela da lei.
- Abre o mesmo painel por cima do estudo, com abas Resumo (abre primeiro: uma linha, para memorizar, pegadinha) e Comentado (texto completo). O painel mostra a página do site "Art. X comentado" (?tp_embed=1), como faz com o informativo.
- Texto da lei fica limpo; grifo/nota/card só nele; abrir não marca lido.
- Fase 2 (só se o botão for usado): trecho por parágrafo dentro da justificativa, usando `ref`.
- Site: todo artigo comentado tem página; só vai ao Google com 4+ questões no app (seção 2). A página da lei só vai ao Google com 20 artigos indexáveis.

## 8. Checagem antes do PR (script, não IA)
`python3 ferramentas/lei-seca/confere.py` (roda no PR pelo workflow Lei seca): slug no padrão e sem repetição; texto e revisão presentes; blocos conhecidos, na ordem e com os obrigatórios; 3 a 6 itens em memorizar; resumo até 80 palavras; comentário de 100 a 450 palavras (artigo grande: até 1.200, blocos de até 150); tabelas até 4 colunas e 5 linhas; vocabulário proibido; `revisado_em`; julgados com rótulo, texto e link oficial.
