# Jurisprudência em Teses comentada

Versão 1, 30/12/2026 (pedido do Jonatan: "iniciar uma aba para comentar cada edição do Jurisprudência em Teses"). Esta é a regra em vigor: mudou a regra, muda este arquivo no PR. Código: `includes/teses.php`.

## 1. O que é
Uma página por **tema** do Jurisprudência em Teses do STJ, em `/informativos/stj/jurisprudencia-em-teses/<tema>/`, e o hub em `/informativos/stj/jurisprudencia-em-teses/`. Cada edição é uma seção da página do tema (`#edicao-260`), e cada tese tem âncora própria (`#tese-260-4`).

**Por que tema e não edição (medição de 30/12/2026, Ubersuggest Brasil):** busca pelo número da edição tem 0 a 10 por mês; a busca é pelo assunto ("superendividamento jurisprudência stj" 70, "impenhorabilidade do bem de família jurisprudência stj" 90). O STJ publica séries do mesmo assunto ("Bem de família" I a VI, "Princípio da insignificância" I a III): uma página por edição faria seis páginas disputarem a mesma busca. Série = uma página; edição nova da série entra como seção nova.

**O que a página tem que o PDF do STJ não tem** (é isso que justifica a página existir): o comentário em palavras simples, o aviso de **se a tese ainda vale** (o compêndio guarda teses com julgados antigos e não marca divergência do STF), as pegadinhas e a ligação com o caderno, a lei seca e os julgados comentados do site. Sem comentário em todas as teses, a página não sai (o `includes/teses.php` não publica, e o `confere.py` barra).

## 2. Onde fica e formato
Um arquivo por tema: `teses/<slug>.json`. O slug é o assunto, sem número de edição (`interrogatorio`, `bem-de-familia`), e nunca muda depois de publicado.

| campo | uso |
|---|---|
| `slug`, `tema` | identificação; `tema` é o nome curto ("Interrogatório") usado no hub, nos blocos e no breadcrumb |
| `titulo` | title e H1, até ~70 caracteres. Modelo: "<Tema>: jurisprudência do STJ em teses comentada (edição N)" ou "(edições N a M)" |
| `resumo` | description e "Em resumo" do topo, até 320 caracteres, respondendo sozinho às principais teses |
| `disciplina` | nome da disciplina como no app (agrupa o hub) |
| `contexto` | abertura: o que é o instituto, em palavras simples, e o que a edição reúne. Aceita a marcação da lei seca (`**negrito**`, `*latim*`, linhas com `- `) |
| `edicoes` | `[{edicao, titulo_oficial, ramo, julgados_ate, disponibilizada, fonte, teses}]` |
| `teses[]` | `{n, texto, dispositivos, acordaos, informativos, situacao, comentario, pegadinha?, alerta?, repetitivo?}` |
| `memorizar` | 1 a 3 frases |
| `cadernos` | `["disciplina#tema"]` dos temas do caderno que tratam da teoria (vira o bloco "Jurisprudência em Teses" no tema e o link de volta) |
| `revisado_em` | AAAA-MM-DD da conferência |
| `indexar` | `true` libera o Google, o bloco nos cadernos e o selo nos julgados. Tema novo nasce `false` até o Jonatan aprovar o formato |

A página do tema tem "Marcar como lido" no topo e no fim, o mesmo registro (`informativo:<post_id>`), como toda página de leitura (`docs/lido.md`, 31/12/2026).

`texto`, `dispositivos`, `acordaos` e `informativos` **não são escritos à mão**: saem do script (seção 4). `situacao`: `vigente`, `superada`, `revista` ou `em_discussao`. `alerta`: frase curta do que o leitor precisa saber antes de usar a tese (divergência no STF, julgado mais recente antigo, lei nova).

## 3. Regras de escrita
1. A régua é a da lei seca comentada para iniciante (`lei-seca/LEIA-ME.md`, regras 13 a 16): todo termo técnico explicado na primeira vez, "Imagine que..." com nomes comuns quando ajudar, fidelidade às ressalvas da tese ("necessariamente", "somente", "salvo"), nada de questão de fixação.
2. Cada tese: o que ela quer dizer, por que (a lógica da regra), o dispositivo de lei por trás e, quando houver, o contraponto (tese vizinha, divergência). Mínimo de 60 palavras por tese.
3. **Atualidade é obrigatória.** Antes de escrever, conferir cada tese contra: repetitivos e RG do acervo (`/mnt/project-files/juris/`), súmulas, lei posterior à edição e julgados do STF sobre o mesmo ponto. Divergência ou superação vira `situacao`/`alerta` e é explicada no comentário. Exemplo do piloto: a tese 8 da edição 260 (réu foragido) tem liminar referendada em sentido contrário na 2ª Turma do STF (HC 233.191, 2023).
4. Toda frase rastreável ao texto oficial da tese, ao dispositivo citado, aos julgados de origem ou a julgado posterior citado com tribunal, número e ano. Sem fonte, sai.
5. A teoria do instituto fica no caderno: o comentário explica a tese e linka (campo `cadernos`), sem repetir o tema.
6. Vocabulário público: "questões"; nunca "C/E", "itens", "grátis".

## 4. Passo a passo de um tema
1. Baixar a página oficial de cada edição: `curl -s "https://scon.stj.jus.br/SCON/jt/doc.jsp?livre=%27<N>%27+INPATH%28TIT%29" -o <N>.html` (o SCON responde do ambiente; ver memória da coleta oficial).
2. Esqueleto sem IA: `python3 -I /mnt/project-files/juris/teses-comentadas/extrair.py <N>.html > <N>.json` (texto oficial, dispositivos, acórdãos e informativos de cada tese). O script ignora a "Edição Extraordinária" do Informativo (numeração própria, não é o periódico) e número impossível digitado pelo STJ, e lê os dois formatos de acórdão ("Rel. Min." das edições novas e "Rel. Ministro" das antigas): confira que nenhum acórdão saiu sem relator.
3. Conferir a atualidade (regra 3) e escrever `contexto`, `comentario`, `pegadinha`, `alerta`, `memorizar` e `cadernos`.
4. `python3 -I ferramentas/teses/confere.py` (também roda no check `conferir` do PR).
5. Tema com várias edições: todas no mesmo arquivo, na ordem da série.

## 5. Escolha dos temas (critério do piloto, 30/12/2026)
Pela ordem: (a) matéria de prova dos planos do app (Penal e Processo Penal primeiro); (b) assunto com busca própria ("<tema> stj"); (c) teses com julgados de 2021 em diante (as antigas pedem mais conferência e valem menos); (d) temas que já têm caderno, julgados comentados ou questões no app, para a linkagem nos dois sentidos.

## 6. Ligações automáticas (sem rotina)
- Tema do caderno listado em `cadernos` ganha o bloco "Jurisprudência em Teses" (`tpt_bloco_caderno`, chamado em `includes/cadernos.php`).
- Julgado comentado do STJ cujo processo está entre os `acordaos` de uma tese ganha o selo "Esta tese também está na Edição N..." com link para a tese (`tpi_selo_teses`).
- "art. N do CPP" e "Lei N/AAAA" no comentário viram link pela lei seca (mesmas regras dos cadernos); o "Veja também" linka o dispositivo e o informativo do site, quando existem.
- O hub `/informativos/stj/` mostra a ponte para o hub de teses quando ele vai ao Google (3 temas indexáveis, `TPT_MIN_HUB`).
Todas só para tema com `indexar: true`.
