# Páginas de concurso (/concursos/<slug>/)

Guia de estudos + edital verticalizado por concurso. Código em `includes/concursos.php`, estilos em `assets/tpcon.css`, marcações T/Q/R em `assets/tpcon.js` (salvas no aparelho).

## Arquivos
- `<slug>.json`: parte editorial, uma por concurso. Sincroniza com o post (tipo `concurso`) no deploy, como os cadernos.
- `dados-app.json`: cópia de reserva das questões por tópico. Vale só se o app instalado ainda não tiver `wp-content/plugins/tchau-pobreza/app/concursos.json` (gerado no build do app por `scripts/coverage/concursos.ts`). Quando o app tem o arquivo, a página usa o dele e se atualiza a cada deploy do app.
- `links.json`: ligação do edital com os cadernos (o link só aparece se o tema estiver publicado e escrito).
  - `disciplinas`: disciplina do edital → cadernos, só para nomes que não batem com o campo `disciplina` do caderno (ex.: "Direito Civil e Empresarial"). O prefixo "Noções de" e os acentos já são ignorados, então "Noções de Direito Administrativo" acha o caderno de Direito Administrativo sozinho.
  - `regras`: tópico → tema (regex no título, vale a primeira que casar; `"tema": ""` tira o link). Sem regra, o tópico casa sozinho com o título ou os `conceitos` dos temas dos cadernos da própria disciplina (termo mais longo vence). Use regra só para corrigir casamento errado ou ligar o que o automático não acha.

## Campos do `<slug>.json`
| campo | uso |
|---|---|
| `slug`, `ordem` | URL e ordem no hub |
| `plano` | id do plano no catálogo do app (ex.: `pmpe`); liga os tópicos e o botão do app (`/estudar/?plano=`) |
| `sigla`, `cargo`, `orgao`, `ano` | título "Edital verticalizado SIGLA ANO: cargo" (sem `ano` quando não há edital novo) |
| `edital_anterior` | ano do último edital, quando ainda não há edital novo (mostra o aviso na ficha) |
| `referencia` | opcional (desde 09/12/2026): cargo sem edital próprio nem anterior (ex.: PC-TO Oficial Investigador, cargo novo). Diz em que edital de outro órgão a página se apoia ("edital da PC-PE 2026 (Cebraspe, Agente de Polícia)"). Com `ano` vazio, o título ganha "(pré-edital)" e os avisos de "último edital" viram "base provável". Vagas e banca, sem edital, vão com "(noticiadas em DD/MM/AAAA)". No dia do edital: tire `referencia`, preencha `ano` e a ficha, e troque o plano do app pelo do edital, na mesma URL |
| `lista_previsao` | opcional (desde 23/12/2026): o edital saiu, mas o plano do app ainda é o da previsão (PC-TO Oficial Investigador). Preencha `ano` e a ficha pelo edital e ponha aqui o aviso (texto simples) que aparece no topo da ficha; a linha de fontes passa a dizer que a lista ainda é a da previsão. Tire o campo quando o plano for refeito pelo edital |
| `banca`, `vagas`, `inscricoes_ate`, `prova_data`, `prova`, `edital`, `retificacao`, `url_banca` | ficha do edital (datas AAAA-MM-DD; os dias que faltam são calculados no navegador) |
| `conferido_em` | data em que conferimos o edital (ficha, assinatura e `lastReviewed`) |
| `palavra_chave`, `secundarias`, `descricao` | Rank Math (foco, secundárias e descrição). Foco = "edital verticalizado <sigla como se digita>" (ex.: pmpe, sem hífen), que é o que tem busca; "guia de estudos" vai nas secundárias |
| `proximo` | opcional: caixa "Situação do próximo concurso" na ficha, quando há anúncio sem edital. `atualizado_em` (AAAA-MM-DD) e `itens` ([rótulo, texto]). Só fatos confirmados; previsão de data só como fala atribuída. Tirar quando o edital sair |
| `banca_texto` | parágrafo escrito à mão sobre como a banca cobra (HTML simples) |
| `pesos_nota`, `ordem_guia` | opcionais: quando o edital só dá o peso por bloco (ex.: PC-PE Agente, 20 questões de Direito e 40 de Específicos), o app reparte por igual dentro do bloco. `pesos_nota` avisa isso sob o gráfico de pesos e `ordem_guia` (HTML simples) troca o texto calculado do passo "Por onde começar" |
| `area` | opcional (13/12/2026): `"medicina"` para o piloto de medicina. A página tira lei seca e caderno dos textos, esconde o "Ainda sem questões" dos tópicos e, sem questão nenhuma, troca a barra de cobertura por um aviso; no hub, o guia vai para a seção **Medicina**, depois dos jurídicos, e some de "Outros cargos" |
| `titulo` | opcional (13/12/2026): troca o título padrão "Edital verticalizado SIGLA ANO: cargo" quando a busca não é "edital verticalizado" (ex.: ENAMED, foco "enamed 2027") |
| `indexar_sem_questoes` | opcional (13/12/2026): `{"motivo": "...", "revisar_em": "AAAA-MM-DD"}` indexa a página abaixo dos 60% de tópicos com questões. Só com OK do Jonatan. Vence sozinha na data: depois dela volta a regra dos 60% |

## Regras
- Página por cargo (decisão de 01/12/2026), só onde há procura (ficha de pesquisa em /mnt/project-files/seo/fichas/). Cargos da mesma `sigla` se ligam sozinhos no bloco "Outros cargos", que também leva ao app com todos os cargos do órgão (`/estudar/?orgao=<sigla>`).
- Página de estudo, não de notícia: nada de salário, requisitos ou cronograma completo do concurso (datas de todas as etapas).
- Cronograma de estudos pronto (0.70.0, seção `#cronograma`, pedido do Jonatan em 11/12/2026): sai sozinho dos dados do plano, sem texto à mão. Usa a MESMA conta do gerador (`assets/tpcrono.js`, `calcular()`) com a semana-padrão dele (14 h: 2 h de segunda a sexta, 4 h no sábado) e dificuldade igual: mudou a regra no gerador, mude em `tpcon_crono_conta()` e no texto do guia do cronograma. Com prova marcada, semanas até a prova (a seção some a menos de 1 semana); sem data, modelo de 16 a 52 semanas, o menor prazo que dá 1 h a cada tópico novo. Quando 14 h não dão 1 h por tópico, um aviso diz quantas horas o prazo pede. É HTML do servidor de propósito: robôs de IA (o ChatGPT manda gente para estas páginas) não rodam o gerador. Não criar página de cronograma por concurso: ela disputaria a busca com esta.
- Vocabulário: "questões" (nunca Certo/Errado ou C/E) e sem "grátis".
- Baixar (0.50.0): a lista sai em planilha (CSV com `;` e BOM, que o Excel abre com acento) e em PDF pela impressão do navegador, com as marcações T/Q/R do aparelho. Não há arquivo no servidor nem pedido de e-mail. O title do Rank Math é o título da página + " · PDF e planilha", porque a busca "edital verticalizado <sigla>" quer o arquivo.
- Foco do órgão com mais de um cargo: o termo curto ("edital verticalizado pcpe") fica com o cargo de mais vagas, e os outros levam o cargo no foco (como PC-MG Investigador e Delegado).
- Indexa só com 60% ou mais dos tópicos com questões no app (`tpcon_min_index`); abaixo disso, noindex e fora do sitemap. Exceção só pelo campo `indexar_sem_questoes`, com OK do Jonatan (primeira: ENAMED, piloto de medicina, até 24/01/2027).
- Medicina (piloto de 13/12/2026): página só do ENAMED. Na conta dos 60%, guia com `area: "medicina"` ignora as disciplinas de peso 0 (os 21 conteúdos transversais da matriz). Questões no app desde 13/12/2026 (prova Enamed 2026) e teoria em `cadernos/medicina.json`. A residência de Patos-PB (`rmpatos`) ficou só no app: ~10 buscas/mês e inscrições encerradas.
- Links para os guias de prova (16/12/2026, auditoria do GSC): `tpcon_links_prova()` põe no fim do guia a linha "Na hora da prova" com nota de corte (toda página fora da medicina) e, se a banca é Cebraspe, os guias do Cebraspe e de deixar em branco. Não repete link que o `banca_texto` já tem, então não precisa escrever esses links à mão. O hub linka concursos mais difíceis e nota de corte. Medir a posição dos guias no GSC em 31/01/2027.
- Concurso novo: crie o JSON com um `plano` que exista no app. Confira os fatos do `banca_texto` no edital.
