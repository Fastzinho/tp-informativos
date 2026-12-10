# Leis novas

Versão 1, 10/12/2026 (pedido do Jonatan: pegar a cauda longa das buscas por normas federais recém-publicadas). Esta é a regra em vigor: mudou a regra, muda este arquivo no PR.

## 1. O que é
Uma página por norma federal nova que mexe em matéria de prova: `/leis-novas/<slug>/`, com o que mudou explicado para quem está começando, desde quando vale e uma questão de fixação. A lista fica em `/leis-novas/` e as 6 mais recentes aparecem na vitrine `/lei-seca/`.

## 2. Por que não copiar a lei
O texto integral já está no Planalto, no Senado e em vários sites. Página que só copia o texto vira duplicata: o Google escolhe a versão oficial e a nossa cai em "Rastreada, mas não indexada" e pesa contra o site inteiro (política de conteúdo em escala do Google). Por isso a página **não transcreve a lei**: explica o que muda e linka a publicação oficial. Sem conteúdo próprio, não há página.

## 3. Quais normas entram (filtro de relevância)
O vigia diário (`ferramentas/leis-novas/vigia.py`, workflow `leis-novas.yml`, 7h17 e 18h17 de Recife) lê a resenha da Presidência e a lista do Senado e classifica pela ementa:
- **ignorar**: homenagem, dia/semana/mês, cultura, turismo, título de cidade, selo, crédito e orçamento, criação de cargos e varas, doação de bens, universidades;
- **alta**: emenda constitucional; altera lei de prova (lista `LEIS_DE_PROVA` e nomes como Código, Estatuto, Lei Maria da Penha); matéria penal; tema de prova (violência contra a mulher, criança, idoso, pessoa com deficiência, família, recursos, servidores, tributos, segurança pública, organização do Executivo...);
- **media**: norma geral nova (estatuto, marco legal, política ou sistema nacional);
- **baixa**: ajuste setorial. Fica registrada, sem página.
Vira página: toda **alta**; **media** só se a pessoa que escreve achar que cai em prova. Decretos e mensagens de veto não entram. Medição em 2026: cerca de 50 normas altas por ano (4 por mês) de cerca de 330 publicadas.
Filtro errou (norma útil ignorada ou inútil marcada como alta)? Ajuste a regex ou a lista no `vigia.py` no mesmo PR, com o exemplo no commit.

## 4. Onde fica
- Um arquivo por norma: `leis-novas/<slug>.json`, com slug `lei-N-AAAA`, `lc-N-AAAA`, `mp-N-AAAA` ou `ec-N-AAAA` (N sem ponto). O nome nunca muda depois de publicado.
- Estado do vigia (o que já foi visto e o que está pendente): `estado.json` no branch `vigia-leis-novas`. Não editar à mão. A norma vira "publicada" sozinha quando o arquivo dela chega ao main.

### Campos
| campo | uso |
|---|---|
| `slug`, `tipo` (LEI, LCP, MPV, EMC), `numero` ("15.438") | identificação |
| `norma` | nome oficial ("Lei nº 15.438, de 18 de junho de 2026") |
| `titulo` | title e H1. Começa pelo número como as pessoas buscam ("Lei 15.438/2026: ...") e diz o assunto |
| `resumo` | description do Google, até 320 caracteres |
| `data`, `ementa` | do vigia |
| `vigencia` | o que diz o artigo de vigência (data da publicação, vacatio de N dias...). MP: "perde a eficácia em ... se não for convertida em lei" |
| `situacao` | "Em vigor", "Aguardando vigência", "MP em tramitação", "Convertida na Lei ...", "Perdeu a eficácia" |
| `fonte` | link https oficial (Senado, Planalto, Câmara, LexML ou DOU) |
| `alteradas` | `[{lei, site, rotulos, mudanca}]`: `site` é o slug da lei em `lei-seca/` (vazio se não tem página); `rotulos` vira link para o artigo na lei seca |
| `blocos` | o comentário, nos mesmos blocos da lei seca (`lei-seca/LEIA-ME.md`, seção Blocos, formato novo) |
| `revisado_em` | AAAA-MM-DD da conferência com o texto oficial |
| `indexar` | `false` tira do Google sem tirar do ar (raro) |

## 5. Regras de escrita
1. Mesma régua da lei seca comentada para iniciante (regra 15 do `lei-seca/LEIA-ME.md`): todo termo técnico explicado na primeira vez, abertura que diz o que é o assunto, seções numeradas em pergunta, "Imagine que..." com nomes comuns.
2. Estrutura mínima: `contexto`; "O que mudou?" com tabela antes × depois; "A quem se aplica / quando vale" (inclusive o que fica de fora); "Desde quando vale" (vigência e, se for lei penal mais grave, a irretroatividade); `memorizar` de 1 item; `pegadinha`; `fixacao` autoral de 5 alternativas, sem atribuir a banca.
3. Toda frase rastreável ao texto da norma, ao texto da lei alterada ou a julgado citado com tribunal, número e ano. Nada de "especialistas dizem", previsão de julgamento ou opinião sem autor.
4. Mínimo de 350 palavras de conteúdo próprio (o `confere.py` barra). Sem teto.
5. Não transcrever a norma inteira; citar só o trecho necessário entre aspas.
6. MP: dizer o prazo (60 dias prorrogáveis por mais 60) e atualizar a `situacao` quando for convertida ou perder a eficácia (a rotina confere as MPs publicadas uma vez por semana).
7. Vocabulário público: "questões"; nunca "grátis".

## 6. Conferência
`python3 -I ferramentas/leis-novas/confere.py` com zero problemas antes do PR. No PR, o workflow roda o mesmo e testa se as fontes respondem ao GitHub.
