# Lei seca comentada

Versão 3, 01/12/2026 (tela única e teste da novidade). Aprovada pelo Jonatan em 01/12/2026. Esta é a regra em vigor: mudou a regra, muda este arquivo no PR.

## 1. O que é
Texto didático curto sobre UM artigo da lei, aberto pelo botão "Ver artigo comentado" no app e publicado no site. Ajuda a entender e a não errar questão. Não substitui o caderno sistematizado (que organiza o tema todo).

## 2. Quais artigos recebem comentário (ordem e régua)
- Ordem: progressiva, do art. 1º ao fim da lei (decisão do Jonatan, 01/12/2026). Uma thread por lei.
- Pula: artigo revogado e artigo sem texto normativo próprio (só rubrica). Artigo sem nenhuma questão no app recebe comentário curto (perto de 100 palavras).
- Levas de 20 a 30 artigos seguidos por PR (regra de lote de Actions).
- Indexação separada da produção: a página "Art. X comentado" só vai ao Google (index + sitemap) se o artigo tiver 4 ou mais questões no app (contadas por script: as de lei com `basis.unit` no artigo mais as de jurisprudência ligadas a ele pelo `juris-links.json`, como o Praticar do app; regra de 03/12/2026). As demais ficam no ar com noindex,follow e funcionam normalmente no painel do app.

## 3. Onde fica (uma fonte só)
- Um arquivo por lei nesta pasta: `lei-seca/<slug-da-lei>.json` (ex.: `codigo-penal.json`). Vira `/lei-seca/<slug>/` (página da lei) e `/lei-seca/<slug>/art-N-comentado/` (um por artigo).
- O texto inteiro da lei fica em `lei-seca/texto/<slug>.json`, gerado pelo `atualiza.py` (nunca editar à mão). Desde a 0.36.0 (pedido do Jonatan em 01/12/2026) a lei inteira fica numa página só, no formato do caderno: sumário lateral com busca (por Título, agrupado por Parte e Livro; acha número e rubrica de artigo; Enter com o número leva ao artigo) e um card por artigo com o texto em vigor, questões, julgados, "Ver artigo comentado" e "Praticar no app". As antigas páginas por Título redirecionam (301) para a âncora do Título (`slugs_antigos` no JSON do CP).
- Cabeçalhos que a base do app não traz (os de antes do art. 1º e alguns no meio da lei) vão em `cabecalhos` no JSON da lei (`{"Art. 1º": ["PARTE GERAL", "TÍTULO I", "DA APLICAÇÃO DA LEI PENAL"]}`). Nome de Título que a lei não traz vai em `titulos` (chave "<grupo> <Título N>"). `prep` é "do" ou "da" (Art. 5º da CF).
- Leis no site (escolha do Jonatan em 01/12/2026): CP e as 9 leis com mais questões no app (CF, CC, CPC, CPP, Lei 14.133, ECA, LEP, CDC, CTN). Lei nova entra pela ordem do número de questões no app; a vitrine `/lei-seca/` lista as próximas.
- Google: a página da lei só vai ao índice quando tem ao menos um artigo comentado (o texto puro é cópia do oficial); artigo comentado com 4 ou mais questões.
- O app não guarda cópia: o botão "Ver artigo comentado" lê `GET /wp-json/tp/v1/lei-seca-indice` e abre a página com `?tp_embed=1` (tela única com a lei recolhida no topo, fora do Google).
- Texto da lei, revisão, número e ids das questões e julgados vêm do app por script; só o comentário é escrito à mão.
- Julgados no card do artigo (0.40.0, pedido do Jonatan em 03/12/2026): o chip "N julgados" abre a lista dos julgados vinculados ao artigo no app (`public/juris-links.json`), com rótulo, dispositivo, alerta de redação alterada e link para o julgado comentado do site quando existe (mesma regra de casamento do app). Só a lista leve vai no HTML; a tese e a fonte oficial ficam em `lei-seca/juris/<lei>.json` (gerado pelo `atualiza.py`, nunca editar) e são lidas ao abrir, por `GET /wp-json/tp/v1/lei-seca-juris?lei=<slug>&k=<chaves>`. Motivo: a CF tem 775 vínculos; a tese inteira no HTML somaria ~450 KB e é texto oficial repetido em toda a web.
- Card do artigo com tudo dentro (0.42.0, pedido do Jonatan em 03/12/2026): o chip dos julgados tem o martelinho e abre a lista dentro do card, abaixo do texto; o chip "Comentado" é o link do artigo comentado (abre no modal; Ctrl/clique do meio abre a página). A linha "Ver artigo comentado" fora do card saiu. Sem JS, a lista abre pelo `<summary>`.
- Filtro Todos / Não lidos / Lidos na página da lei (0.40.0): só visual (o HTML segue com a lei inteira), usa o lido da conta (registro `law` do app). Visitante vê o filtro e, ao tocar em Não lidos ou Lidos, recebe o convite para entrar. Não há lido só no aparelho.
- Grifo (3 cores), sublinhado e anotação no card do artigo (0.41.0, pedido do Jonatan em 03/12/2026): gravam no MESMO registro do app (`law:<unit>`, `data.marks` e `data.note`), com as regras do app portadas em `assets/tplg.js` (teste: `node ferramentas/lei-seca/testa-grifos.js`, roda no workflow). Para a posição bater, cada `<p>` do card traz o texto canônico do dispositivo, dividido como o app divide (`tpl_linhas_lei`, porta de `lines()`/`lineText()` de `legal-library.tsx`; conferido igual ao app nas 5.758 unidades das 10 leis em 03/12/2026). Mudou a divisão ou o formato do grifo no app, muda aqui. Cada gravação relê o registro, aplica a operação no que está no banco e só troca `marks` e `note`. Só com conta; o visitante vê a barra e recebe o convite para entrar.

## 4. Fluxo de uma leva
0. **Dossiê do grupo antes de escrever (ultraespecialização, Jonatan, 04/12/2026).** Mesmo trabalho preparatório dos cadernos, feito por grupo da lei (Título ou Capítulo), não por artigo. Junta: (a) o que já existe no app sobre o grupo, ou seja, texto, questões, julgados vinculados (`juris-links.json`) e o caderno do tema; (b) julgados que caem em prova e faltam na base de jurisprudência do app, como as ADIs e os MS clássicos, que vão para um PR do app antes da leva (regra 12); (c) pesquisa nos sites que comentam lei seca (sites de questões, leitores de lei comentada, blogs de jurisprudência) para mapear que pontos e julgados eles cobrem e nós não. Desses sites só se tira a lista de pontos, nunca o texto. Cada ponto novo precisa de fonte própria: lei, julgado oficial ou questão. Sai uma lista por artigo: o que entra no comentário e o que vai ao caderno.
1. `python3 ferramentas/lei-seca/atualiza.py lei-seca/<lei>.json --app <clone do app>/codigo-fonte --novos 21-40` cria o esqueleto dos próximos artigos (sem revogados) e atualiza texto, revisão, questões e julgados de todos.
2. Escrever `tema`, `resumo`, `blocos`, `juris` (chaves do `public/juris-links.json` do app, só as que tratam do artigo) e `revisado_em` de cada artigo novo. Base: texto da lei, justificativas das questões do artigo (`questoes_ids`) e julgados vinculados.
3. Rodar `atualiza.py` de novo (preenche os julgados) e `python3 ferramentas/lei-seca/confere.py`. Zero problemas antes do PR.
3a. **Revisão independente antes do PR (Jonatan, 03/12/2026).** Leva de até ~60 artigos. Um revisor que não escreveu o texto (pessoa ou agente de IA) recebe, por artigo, o texto da lei, as justificativas das questões, as teses completas dos julgados e a saída de `confere.py --avisos`, e aponta ERRO (afirmação falsa ou imprecisa), SEM FONTE e pegadinha que descreve algo verdadeiro como falso. Tudo corrigido antes do PR. Motivo: na CF, escrita sem essa etapa, a revisão no fim achou 203 problemas em 273 artigos (62 erros de conteúdo, cerca de 1 a cada 4 artigos), e corrigir no fim custou mais que revisar por leva.
4. PR com a leva inteira (lote de Actions). Artigo sem `resumo` fica de fora do site.
5. Comentário gera questões (pedido do Jonatan em 03/12/2026, vale para toda lei comentada, CP incluído). Depois da leva: (a) as questões de jurisprudência cujo precedente está no `juris` do artigo passam a contar no artigo, calculadas no build do app pelo mapa precedente → artigo, sem mudar o fundamento (`basis`) da questão; (b) fechar lacunas, não bater quantidade (Jonatan, 03/12/2026): todo dispositivo em vigor (caput, parágrafo, inciso) e todo julgado citado no comentário precisa de ao menos uma questão, inclusive em artigo de transição; medir com script antes de cada leva. Questões novas em pares Certo/Errado e com as regras de `docs/conteudo/05-questoes.md` do app, num PR do app por leva. (c) O comentário cobre lacunas (Jonatan, 04/12/2026): o ponto que não está no caderno do tema ou que não tem questão entra no comentário e vira pendência, ou seja, vai ao caderno (com "Rever teoria") e ganha questão, no mesmo PR do app da leva.

### Campos do artigo
| campo | quem preenche | uso |
|---|---|---|
| `unit`, `slug`, `rotulo` | atualiza.py | id da unidade no app, endereço (`art-N-comentado`, nunca renomear), "Art. 7º" |
| `texto`, `revisao`, `rubrica`, `questoes`, `questoes_ids` | atualiza.py | texto em vigor, hash da revisão, rubrica oficial, contagem para a régua de indexação |
| `tema` | à mão | nome curto do assunto (entra no title) |
| `resumo` | à mão | até 80 palavras; vazio = não publica. Desde a v3 não aparece na tela: é a description do Google |
| `blocos` | à mão | lista de blocos (abaixo) |
| `juris` | à mão (chaves) + atualiza.py (texto, rótulo, link) | julgados vigentes sobre o artigo |
| `revisado_em` | à mão | AAAA-MM-DD da conferência com o texto em vigor |
| `indexar` | à mão, raro | `false` tira do Google sem tirar do ar |
| `revisao_pendente` | atualiza.py | a lei mudou depois do comentário: sai do site e do app até ser revisto (apague o campo ao rever) |

### Blocos
`{"tipo": ...}` com `tipo` em: `contexto` (texto), `exemplo` (texto), `tabela` (titulo, colunas, linhas), `texto` (titulo, texto), `nao_confunda` (colunas, linhas), `memorizar` (itens: [{texto}]), `pegadinha` (texto). Obrigatório só `pegadinha`; os demais entram quando dizem algo que a lei não diz (regra 9). Campo opcional `ref` (lista de dispositivos: "caput", "§ 1º", "inciso II") para a fase 2 (trecho na justificativa da questão).

## 5. Regras de escrita (objetivas)
1. **Tamanho: sem teto, critério de cobertura (Jonatan, 04/12/2026).** O comentário tem o tamanho necessário para o leitor entender tudo o que é do artigo: (a) todo dispositivo em vigor (caput, parágrafo, inciso) com o que a lei não diz (regra 9); (b) todo julgado relevante sobre o artigo, inclusive os clássicos de controle concentrado e do Plenário (ADI, ADC, ADPF, MS), que precisam estar no `juris` (regra 12; se faltar na base do app, cadastrar lá antes). Teoria que não é do artigo vai por link ao caderno, sem repetir. Mínimo de 60 palavras. Artigo com 3 ou mais grupos de dispositivos com assuntos diferentes: um bloco por grupo, com título e âncora. Resumo: até 80 palavras (só description). "Para memorizar": opcional, de 1 a 3 itens. Motivo da troca: o teto antigo (450, ou 1.200 em artigo grande) deixava de fora julgados que caem em prova (comparação com a skill /explicar-lei-seca nos arts. 62 e 144 da CF, 04/12/2026).
2. Toda frase rastreável a: texto da lei em vigor, julgado do campo `juris` do artigo (regra 12), ou justificativa de questão do app. Lei citada pelo número (ex.: "a lei complementar é a LRF") vale quando a lei tem página de lei seca no site ou aparece numa justificativa de questão do artigo; aí vira link interno. Sem fonte, sai.
3. Exemplo com personagens de nome comum e situação do dia a dia; uma situação por modalidade no máximo.
4. Tabela só quando compara 2+ coisas (modalidades, artigo vizinho). Máximo 4 colunas, 5 linhas.
5. "Não confunda" compara com artigo vizinho ou crime parecido citando número do artigo e pena.
6. Proibido: "como pode cair na FGV/Cebraspe" com questão inventada; atribuir cobrança a banca sem questão real do app; opinião doutrinária sem autor; repetir o caderno (linkar).
7. Vocabulário público: "questões"; nunca "C/E", "itens", "grátis"; "sites de questões" em vez de nomes de concorrentes.
8. Jurisprudência: citar tribunal, número e ano (ex.: "Súmula 599 do STJ"). Superada não entra.

9. **Teste da novidade (v3, 01/12/2026).** O leitor já tem o texto da lei. Cada bloco precisa dizer algo que o dispositivo não diz: alcance de uma palavra, exceção de julgado, exemplo, distinção com artigo vizinho, pegadinha de questão real. O `contexto` não reescreve o artigo; se só faria isso, não existe. O `memorizar` não copia inciso nem pena: item com 70% das palavras já na lei ou no corpo, e sem número novo, é barrado pelo `confere.py`. Mesmo erro e mesma correção dos cadernos (docs/conteudo/11-13-cadernos.md, seção 12.1, do app). Medição de 01/12/2026: 86% dos itens de memorizar do CP repetiam a lei ou o comentário; 1.291 foram cortados por script.
10. **Um ponto, um lugar.** O julgado aparece uma vez. Se um bloco o explica, a tela mostra só o link da fonte no fim; a lista "Jurisprudência sobre o artigo" mostra o texto inteiro apenas dos julgados que nenhum bloco citou.
11. **Só o que é do artigo.** Súmula ou tema que pertence a outro artigo (ex.: Súmula 610 do STF é do art. 157, não do art. 14) não entra: vira link para o artigo dele ou para o caderno.
12. **Citação numerada só com o julgado no `juris` (03/12/2026).** Tema, súmula, SV, informativo ou tese citados pelo número têm de estar no campo `juris` do próprio artigo, para a tese aparecer na página e ser conferida. Se o julgado é de outro artigo, vale a regra 11. O `confere.py` barra.
13. **Fidelidade ao texto (achados da revisão da CF, 03/12/2026).** (a) Paráfrase não corta ressalva: "salvo", "exceto", "só", "exclusivamente", "em única instância", "de natureza alimentícia", "na forma de lei complementar" vão junto, porque a questão de prova testa justamente a ressalva. (b) Número, prazo, idade, quórum e limite com a mesma fronteira da lei ("mais de 35 e menos de 70", não "entre 35 e 70"). (c) Julgado com o verbo e o alcance da tese ("mitigar" não vira "afastar"; "efeitos financeiros" não vira "efeitos"). (d) O sujeito do dispositivo é o da lei (juízes dos Tribunais Eleitorais não são "o juiz eleitoral"). (e) Lista ou "só" fechado apenas quando a lei fecha. (f) Artigo alterado por emenda recente: escrever a partir do texto em vigor do campo `texto`, nunca de memória. O `confere.py --avisos` lista os pontos (a), (e) e (f) para o revisor.

## 6. Trava quando a lei muda
- `atualiza.py` compara a `revisao` guardada com a do app. Se mudou num artigo já comentado, marca `revisao_pendente: true`: o artigo sai do site (rascunho) e do índice do app até ser revisto.
- O app também confere: se a revisão do índice for diferente da do texto que ele tem, não mostra o botão.
- Ao rever: conferir cada frase com o texto novo, ajustar o comentário, apagar `revisao_pendente` e atualizar `revisado_em`.

## 7. Como aparece (simetria com o julgado comentado)
- Botão "Ver artigo comentado", igual ao "Ver julgado comentado": só aparece se o artigo tiver comentário.
- Onde: barra do artigo na Lei seca e no IE (ao lado de Jurisprudência), justificativa da questão (junto de "Rever teoria") e janela da lei.
- Abre o mesmo painel por cima do estudo, em tela única (v3, pedido do Jonatan em 01/12/2026: as abas Resumo | Comentado repetiam o conteúdo). Topo: título e texto da lei recolhido; depois o comentário. O painel mostra a página do site "Art. X comentado" (?tp_embed=1). Na página pública, o texto da lei vem aberto e não há "Em resumo".
- Texto da lei fica limpo; grifo/nota/card só nele; abrir não marca lido.
- Fase 2 (só se o botão for usado): trecho por parágrafo dentro da justificativa, usando `ref`.
- Site: todo artigo comentado tem página; só vai ao Google com 4+ questões no app (seção 2). A página da lei vai ao Google quando tem ao menos um artigo comentado (seção 3; é o que o código faz desde a 0.35.0).

## 8. Checagem antes do PR (script, não IA)
`python3 ferramentas/lei-seca/confere.py` (roda no PR pelo workflow Lei seca): slug no padrão e sem repetição; texto e revisão presentes; blocos conhecidos, na ordem e com a pegadinha; memorizar opcional com 1 a 3 itens e sem repetir a lei ou o corpo (regra 9); resumo até 80 palavras; comentário com no mínimo 60 palavras (sem teto; `--avisos` lista os acima de 1.200 para a revisão); tabelas até 4 colunas e 5 linhas; vocabulário proibido; `revisado_em`; julgados com rótulo, texto e link oficial; citação numerada (tema, súmula, SV, informativo, tese) presente no `juris` do artigo (regra 12).
`confere.py --avisos` não reprova; lista para a revisão da etapa 3a as frases com "só", "nunca", "exclusivamente" e afins, o resumo que omite ressalva da lei, o artigo alterado por emenda de 2023 em diante e a EC citada que não aparece no texto. Conferência de números por script foi testada em 03/12/2026 e descartada: 42 alertas na CF e no CP, nenhum erro real (exemplos, frações e datas geram ruído).

## Ponte com os cadernos (0.43.0, SEO, 04/12/2026)
A página do artigo comentado ganha "Teoria no caderno:" com os temas escritos que citam a unidade em `dispositivos`, e o tema do caderno ganha "Artigos comentados:". Vem do campo `dispositivos` dos cadernos; não há campo novo aqui.

Desde a 0.51.0, a menção "art. X da LEI" no texto dos cadernos e dos informativos também vira link para o artigo comentado publicado (regras no `cadernos/LEIA-ME.md`, seção "Links automáticos no texto"). Artigo novo ganha os links no deploy seguinte.

## 9. Selos nos artigos (0.53.0, pedido do Jonatan em 06-07/12/2026)
Marcas curtas no card do artigo (página da lei) e na página do artigo comentado (também no painel do app). Tocar no selo abre a explicação, a fonte e, no texto da lei, uma barrinha nos parágrafos a que ele se refere. O aluno esconde os selos que quiser na caixa "Selos nos artigos" do topo da página (escolha guardada no aparelho).

**Um arquivo por lei:** `lei-seca/selos/<lei>.json`, separado do comentário (não cruza com as threads de comentário).
- `selos` (à mão): `hediondo` (rol da Lei 8.072, art. 1º), `acao` (só onde foge da regra; sem selo = pública incondicionada, art. 100 do CP, dito no topo da página) e `prazo` (prescrição ou decadência no CC e no CDC; critério do CC/2002: prescrição só nos arts. 205 e 206, os demais prazos extintivos são de decadência). Campos: `unit`, `tipo`, `subtipo` (ação: representacao, queixa, varia), `texto` e `alcance` (até 34 caracteres cada; o alcance diz o parágrafo), `linhas` (caminhos marcados: "caput", "§ 2º", "§ 1º, IV", "Parágrafo único"), `explica` (até 60 palavras), `fonte` (rótulo + `unit` + `trecho` literal do texto em vigor; súmula e enunciado só pelo nome), `rev` (revisão do artigo na conferência) e `conferido_em`.
- `ignorar` (à mão): artigo que o script aponta e que não leva selo, com o motivo.
- `auto` (gerado, nunca editar): "Alterado em AAAA" (redação mudada nos últimos 12 meses, pelas notas oficiais do texto) e "Benefícios em tese" (CP, crimes do ECA e do CDC): transação (pena máxima até 2 anos), sursis processual (mínima até 1 ano) e ANPP (mínima inferior a 4 anos; "caso" quando o tipo tem violência, ameaça ou resultado lesão/morte, ou é de ação privada), pela pena de cada figura, sem causas de aumento ou diminuição. Sursis da pena (art. 77) não entra: depende da pena aplicada.

**Trava:** selo com `rev` diferente da revisão em vigor do artigo não aparece (o mesmo vale para o `auto`). Ao rever, conferir com o texto novo e atualizar `rev` e `conferido_em`.

**Fluxo:** depois do `atualiza.py`, rodar `python3 ferramentas/lei-seca/selos.py --gera --app <clone do app>/codigo-fonte`. Zero erros antes do PR. O script confere: artigo, linhas e trecho da fonte no texto em vigor; rol de hediondos ida e volta com a Lei 8.072 (só com `--app`); toda frase de ação penal do CP com selo ou dispensa; todo prazo de prescrição/decadência do CC e do CDC com selo ou dispensa. Sem `--app` (no workflow) as fontes de outras leis não são conferidas. Selo novo à mão passa pela revisão independente (etapa 3a) antes do PR; a primeira leva (07/12/2026) passou e teve 15 correções.

**Fora, por decisão:** ANPP como certeza (depende do caso), prescrição penal calculada (depende da pena aplicada e da idade), "pública incondicionada" em todo crime (ruído). Próximos candidatos: inconstitucional pelo STF, competência do Júri, equiparados a hediondo quando as leis entrarem no site.
