# Leis novas

Versão 2, 10/12/2026 (pedidos do Jonatan: pegar a cauda longa das buscas por normas federais recém-publicadas; texto integral na página; endereço sem "nova"). Esta é a regra em vigor: mudou a regra, muda este arquivo no PR.

## 1. O que é
Duas páginas por norma federal nova que mexe em matéria de prova, como a lei seca (Jonatan, 10/12/2026, 0.64.0): a **página da norma** `/lei-seca/<slug>/` (ex.: `/lei-seca/lei-15438-2026/`), com a ficha e o **texto integral** aberto, e a **página comentada** `/lei-seca/<slug>/comentada/`, com o que mudou explicado para quem está começando, desde quando vale, uma questão de fixação e as leis alteradas. Uma linka a outra; os cards da vitrine abrem a comentada. Título da norma: "Lei 15.438/2026: texto integral"; da comentada: "Lei 15.438/2026 comentada: <assunto>" (montados do `titulo`). As duas vêm do mesmo JSON. **Só a comentada vai ao Google** (auditoria de 11/12/2026, 0.71.0): ela está no sitemap e o texto integral fica com noindex,follow, no ar e linkado, porque é cópia do texto oficial e disputaria a mesma busca. Na questão de fixação, as alternativas continuam começando por "A)" no JSON (o confere usa a letra); a tela tira o prefixo. **Página "Novidades legislativas"** `/lei-seca/novidades-legislativas/` (Jonatan, 21/12/2026): lista completa, por ano (âncoras `#ano-<ano>`), cada norma num card como o dos julgados (`li.tpi-card[data-tpi-id]`), com o botão de lido do tpi.js (tp_records, kind `informativo`, id do post) e o "Você leu X de Y"; a comentada tem a mesma caixa de lido no topo. Entra pelo menu do cabeçalho ("Lei seca" virou seletor: Leis comentadas / Novidades legislativas). **Indexável desde o início**, como exceção à regra de nascer noindex: é o hub das normas que substitui a seção da vitrine, não um tipo novo de página fina. A vitrine `/lei-seca/` mostra só as 6 mais recentes (âncora `#novidades-legislativas`) e linka a página. A ideia de página por ano (`/lei-seca/novidades-legislativas-<ano>/`) fica suspensa: o ano vira seção desta página, para não haver duas páginas na mesma busca; reavaliar só se o ano fechado tiver busca e volume próprios. O lido do site e o do app (Novidades legislativas do app, `reviewPreferences/leisNovas`) ainda são separados. Na página da norma, a ementa linka cada lei alterada que tem página publicada na lei seca (`tpn_ementa_html`, pelo campo `alteradas[].site`; nada a preencher à mão). O endereço nunca diz "nova", porque a norma envelhece. `/leis-novas/...` (0.61.0) redireciona.

## 2. Texto integral com comentário, nunca só o texto
Decisão do Jonatan (10/12/2026), igual à lei seca: a página copia a norma inteira, **copiada por script** (`ferramentas/leis-novas/texto.py`, da publicação do Senado), nunca transcrita pelo modelo (tokens). Página só com o texto seria duplicata do Planalto (o Google escolhe a oficial; política de conteúdo em escala), por isso o comentário é obrigatório e vem antes: sem comentário, não há página.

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
- Norma pendente que a rotina leu e decidiu não virar página (ex.: o artigo que mexia na lei de prova foi vetado): entra em `ferramentas/leis-novas/fora.json` (`{"<slug>": "motivo"}`) no PR do dia. O vigia passa a norma para "fora" e ela sai das pendências.
- App (21/12/2026): a lista leve `tp/v1/leis-novas-indice` alimenta a página "Novidades legislativas" do app, com lido/não lido. O slug é a chave do lido (mais um motivo para nunca mudar), e o card mostra `titulo` (sem o número), `resumo`, `disciplina` e as leis de `alteradas`. A lista some do cache quando um arquivo daqui muda. A comentada tem "Marcar como lido" no topo e no fim (30/12/2026, Jonatan), os dois no mesmo registro. Desde 28/12/2026 cada item traz também `i` (id do post), a chave do lido do site (`informativo:<i>`): o app junta os dois lidos, e lido num lado vale nos dois.

### Campos
| campo | uso |
|---|---|
| `slug`, `tipo` (LEI, LCP, MPV, EMC), `numero` ("15.438") | identificação |
| `norma` | nome oficial ("Lei nº 15.438, de 18 de junho de 2026") |
| `titulo` | title e H1. Começa pelo número como as pessoas buscam ("Lei 15.438/2026: ...") e diz o assunto |
| `resumo` | description do Google, até 320 caracteres. Desde 21/12/2026 também aparece no topo da página comentada ("Em resumo:", com a data de `revisado_em`): escreva-o para responder sozinho (o que mudou, para quem, desde quando), porque é o trecho que IAs e buscadores citam |
| `data`, `ementa` | do vigia |
| `vigencia` | o que diz o artigo de vigência (data da publicação, vacatio de N dias...). MP: "perde a eficácia em ... se não for convertida em lei" |
| `situacao` | "Em vigor", "Aguardando vigência", "MP em tramitação", "Convertida na Lei ...", "Perdeu a eficácia" |
| `fonte` | link https oficial (Senado, Planalto, Câmara, LexML ou DOU) |
| `lei_seca` | só lei autônoma que já tem lei seca completa: slug em `lei-seca/` (seção 6a); a página da norma vira redirecionamento |
| `alteradas` | `[{lei, site, rotulos, mudanca}]`: `site` é o slug da lei em `lei-seca/` (vazio se não tem página); `rotulos` vira link para o artigo na lei seca e, na comentada, um cartão fechado "Como ficou o texto" com a redação atual do artigo (lida de `lei-seca/texto/<site>.json`), em destaque os dispositivos cuja nota cita esta norma; artigo com mais de 12 dispositivos mostra só o caput e os alterados (21/12/2026). Por isso confira os rótulos: rótulo errado = cartão some |
| `texto` | gerado por `texto.py` (nunca à mão): `[{t, cit}]`, `cit` = trecho entre aspas (dispositivo alterado). Norma com mais de 6 mil caracteres aparece recolhida |
| `blocos` | o comentário, nos mesmos blocos da lei seca (`lei-seca/LEIA-ME.md`, seção Blocos, formato novo) |
| `disciplina` | nome exato da disciplina no app ("Direito Penal", "Direito Constitucional"...): 1º nível do baralho dos flashcards, para o Estudo inteligente |
| `flashcards` | `[{frente, verso}]`, de 4 a 12 (regra 8 da seção 5); aparecem na comentada com "Adicionar ao app" e "Baixar para o Anki" |
| `revisado_em` | AAAA-MM-DD da conferência com o texto oficial |
| `indexar` | `false` tira do Google sem tirar do ar (raro) |

## 5. Regras de escrita
1. Mesma régua da lei seca comentada para iniciante (regra 15 do `lei-seca/LEIA-ME.md`): todo termo técnico explicado na primeira vez, abertura que diz o que é o assunto, seções numeradas em pergunta, "Imagine que..." com nomes comuns.
2. Estrutura mínima: `contexto`; "O que mudou?" com tabela antes × depois; "A quem se aplica / quando vale" (inclusive o que fica de fora); "Desde quando vale" (vigência e, se for lei penal mais grave, a irretroatividade); `memorizar` de 1 item; `pegadinha`; `fixacao` autoral de 5 alternativas, sem atribuir a banca.
3. Toda frase rastreável ao texto da norma, ao texto da lei alterada ou a julgado citado com tribunal, número e ano. Nada de "especialistas dizem", previsão de julgamento ou opinião sem autor.
4. Mínimo de 350 palavras de conteúdo próprio (o `confere.py` barra). Sem teto.
5. No comentário, citar só o trecho necessário; o texto inteiro vai no campo `texto`.
6. MP: dizer o prazo (60 dias prorrogáveis por mais 60) e atualizar a `situacao` quando for convertida ou perder a eficácia (a rotina confere as MPs publicadas uma vez por semana).
8. **Flashcards** (Jonatan, 10/12/2026, como nos informativos): de 4 a 12 por norma, um por mudança cobrável (o que entrou, o que saiu, prazo, quem pode, desde quando, o que fica de fora). Frente = pergunta curta que se responde sem ver a página; verso = resposta direta com o dispositivo. Nada que não esteja no comentário. Nunca mudar a frente de um cartão publicado: o id no app sai dela (mudar a frente cria um cartão novo para quem já importou).
7. Vocabulário público: "questões"; nunca "grátis".

## 6. Pacote completo (Jonatan, 10/12/2026)
A página é só uma parte. Cada norma relevante sai resolvida no mesmo dia: texto no acervo do app e na lei seca do site, comentário do artigo alterado revisto, cadernos corrigidos, questões existentes atualizadas e questões novas para cada dispositivo novo ou alterado. Passo a passo em `docs/rotinas/leis-novas.md`.

## 6a. Por tipo de norma (Jonatan, 10/12/2026)
- **Norma que altera lei existente** (a maioria; ex.: Lei 15.438/2026): fica com a página própria (`/lei-seca/<slug>/`, texto integral + o que muda). Ela pega a busca pelo número enquanto a norma é notícia. O comentário de fundo vai para o **artigo alterado** (`/lei-seca/<lei>/art-N-comentado/`), onde a busca fica depois ("art. 103 CP"); a página da norma linka para ele em `alteradas`.
- **Lei autônoma relevante** (cria estatuto, instituto ou regime próprio que cai em prova): primeiro sai a página da norma, como qualquer outra. Depois ela entra na lei seca completa (`lei-seca/<nome>.json`, comentário artigo por artigo, mesmo fluxo e régua do `lei-seca/LEIA-ME.md`), em levas próprias e com o tamanho anunciado ao Jonatan antes (tokens). Quando a página da lei seca estiver publicada, a norma ganha `"lei_seca": "<nome>"`: o endereço da norma passa a redirecionar (301) para a lei comentada, sai do sitemap e o card da vitrine aponta para lá.
- Nunca duas páginas indexáveis para a mesma norma (texto numa, comentário noutra): disputariam a mesma busca.

## 7. Conferência
`python3 -I ferramentas/leis-novas/confere.py` com zero problemas antes do PR. No PR, o workflow roda o mesmo e testa se as fontes respondem ao GitHub.

## 8. Artigo no JusBrasil (norma de peso; retomado pelo Jonatan em 29/12/2026)
Norma de peso **e recente** (emenda constitucional, mudança em código ou estatuto, lei muito cobrada; publicada no Diário Oficial há no máximo 3 dias) ganha também um artigo curto para o JusBrasil, assinado pelo Jonatan.
- **Por que, mesmo com nofollow:** o JusBrasil marca os links como nofollow e a moderação pode tirá-los (tirou no artigo da EC 143/2026, em 22/12/2026). O objetivo não é passar força de posição: é a **menção da marca** nas respostas de IA, que leem o JusBrasil, e o tráfego de quem busca a lei nova.
- **Funcionar sem o link:** o nome **Tchau Pobreza** e o domínio `tchaupobreza.com.br` vão no texto corrido da seção final ("Para estudar a lei a fundo"), de forma natural, para a menção sobreviver se a moderação tirar o link.
- **Âncora sem número de lei:** o JusBrasil transforma "Lei X/AAAA" em link automático para a legislação dele e pica a âncora. Use algo como "idade máxima na PM, comentada no Tchau Pobreza".
- **Um link só**, para a comentada, com `?utm_source=jusbrasil&utm_medium=artigo&utm_campaign=<slug>`; tags sugeridas no fim.
- **Texto próprio, não cópia:** 300 a 500 palavras, cara de notícia (o que mudou, para quem, desde quando, onde foi escrito). O comentário por dispositivo, os quadros completos e as questões ficam só no site.
- **Título de outra intenção:** "O que muda com a Lei X/AAAA: <efeito principal>" (o site fica com "Lei X/AAAA: <efeito>" e a comentada), para não disputarem a mesma busca.
- Mesma fidelidade da página (seção 5): só o que está na norma e na comentada, com os artigos citados.
- **Arquivo:** fora do git, na pasta do projeto (`jusbrasil/<slug>.md`). O site publica primeiro, e o JusBrasil sai no mesmo dia.
- **Publicação:** pelo navegador do Jonatan, logado no JusBrasil. O Claude preenche o editor e só publica com o OK dele; sem navegador, avisa que o arquivo está pronto.
- **Dá para editar depois de publicado:** erro ou link retirado se corrige no próprio artigo, sem apagar e republicar.
- **Só norma recente:** a busca por uma lei nova acontece nos primeiros dias, e a moderação leva até 7 dias úteis. Norma antiga, fila de 2026 e resolução não ganham artigo lá.
