# TP Informativos

Plugin WordPress do Tchau Pobreza: informativos do STJ e do STF comentados (tribunal > edição > julgado), buscador, calendário, "marcar como lido", flashcards para o Anki e dados estruturados.

## Skills e documentos (21/12/2026)

Passo a passo por tipo de trabalho em `.claude/skills/` (lei-comentada, caderno, leis-novas); as regras ficam nos `LEIA-ME.md` de cada pasta (SEO e IA de qualquer página: `docs/seo-paginas.md`; "Marcar como lido" no começo e no fim de toda página de leitura, com trava no `conferir`: `docs/lido.md`) e a skill só aponta. Todo PR roda `git diff --name-only origin/main...HEAD | python3 -B ferramentas/docs-do-pr.py`, que pelo mapa `docs/docs-do-pr.json` lista só os documentos que podem ter ficado defasados.

## Deploy

**Deploy (desde a 0.7.21):** todo merge no `main` dispara `.github/workflows/deploy.yml`, que envia o plugin ao servidor da Hostinger por SSH (rsync), limpa o cache do LiteSpeed e mostra a versão instalada. Segredos em Settings → Secrets and variables → Actions (`HOSTINGER_HOST`, `HOSTINGER_PORT`, `HOSTINGER_USER`, `HOSTINGER_PASSWORD` ou `HOSTINGER_SSH_KEY`, e opcional `HOSTINGER_WP_PATH`). Sem os segredos, o deploy é pulado com aviso. O arquivo `.deploy-actions` gravado no servidor desliga o atualizador antigo.

**PRs (desde 01/12/2026):** auto-merge ligado. Quem abre o PR ativa o auto-merge (método merge) logo depois de abrir. O GitHub só aceita o auto-merge se o `main` tiver check obrigatório (o `conferir`, em Settings → Rules → Rulesets); sem isso, a ativação volta com "clean status" e o PR fica para merge manual.

**Check `conferir` (desde 10/12/2026):** `.github/workflows/conferir.yml` roda em todo PR, sem filtro de paths (check obrigatório com filtro deixa o PR sem check e o auto-merge parado). Ele chama `ferramentas/conferir.sh`, que sempre faz `php -l` e valida JSON nos arquivos mudados e só roda as checagens de cadernos, lei seca e leis novas quando o PR mexe nessas áreas. Teste local: `git diff --name-only origin/main... | BASE=origin/main ferramentas/conferir.sh`.

**Versão (desde 10/12/2026): não suba a versão no PR.** O `main` guarda `0.MINOR.0` e o deploy carimba `0.MINOR.<nº do deploy>` no cabeçalho e no `TPI_VERSION` antes de enviar. Assim os PRs não brigam pela mesma linha e o cache de CSS/JS se renova a cada deploy. Subir o MINOR no `main` só em mudança grande, e raramente.

Antes da 0.7.21, o site se atualizava pelo próprio WordPress (`includes/atualizador.php`), lendo o `Version:` do branch `estavel`. Esse caminho continua no código como reserva.

- `main` é o branch de trabalho. Reserva (atualizador antigo): para publicar por ele, aumente o `Version:` (cabeçalho e `TPI_VERSION`) e envie o `main` para o `estavel`.
- O Git da Hostinger não é usado aqui: ele aceita um repositório por site, e essa vaga é do plugin do app (`Fastzinho/tchaupobreza`, branch `deploy`).
- Nunca edite arquivos direto no servidor: a próxima atualização sobrescreve.

## Vigia de informativos (01/12/2026)

`.github/workflows/vigia-informativos.yml` roda `ferramentas/informativos/vigia.py` de hora em hora (10h23–21h23 de Recife, seg a qua), sem IA: compara o site com a fonte oficial do STF e do STJ e grava as pendências em `estado.json` no branch `vigia-informativos` (texto extraído das edições novas em `edicoes/`). Uma rotina do Claude lê esse estado 3x por dia e só acorda a produção quando há novidade. Roteiro: `docs/rotinas/vigia-informativos.md`.

## Hubs de tribunal (0.76.0)

`/informativos/stj/` e `/informativos/stf/` (`tp_tipo = tribunal`) miram "informativo stj" e "informativo stf". Além do índice de edições e dos cards das últimas, `includes/hub-tribunal.php` monta, só com os julgados publicados (cache de 12 h, limpo ao salvar informativo): abertura curta com a última e a próxima edição e, num `<details>`, todas as teses da última (antes do índice, que continua no alto), teses vinculantes recentes (regra de `tpi_vinculante`, pela data da edição), matérias com a contagem do tribunal (levam à busca filtrada, que é noindex), convite ao app, texto-guia próprio de cada tribunal e a newsletter. O título do bloco de teses não diz "o que mais cai": o dado é o rito, não a cobrança em prova.

## Jurisprudência em Teses comentada (30/12/2026)

`/informativos/stj/jurisprudencia-em-teses/<tema>/`: uma página por tema (séries do STJ juntas, cada edição numa seção), montada de `teses/<tema>.json` por `includes/teses.php` (post type `tese_jt`, sincronizado como as leis novas). Nasce fora do Google (`indexar`); bloco nos cadernos, selo nos julgados e ponte no hub do STJ só para tema indexável. Regras e passo a passo: `teses/LEIA-ME.md`.

No ar no Google desde o lote 1 (30/12/2026): Interrogatório, Princípio da insignificância e Busca pessoal e domiciliar; com 3 temas indexáveis o hub entra no Google e liga o bloco em `/informativos/` (`tpt_bloco_hub_informativos`) e no hub do STJ. Para o app: `GET /wp-json/tp/v1/teses-indice` (chave `stj-jt-EEE-TT`, a mesma da coleta, → URL `#tese-E-T`, só tema indexável) e `?tp_embed=1&t=E-T` mostra só aquela tese, sem cabeçalho, fora do Google. O menu "Informativos" virou "Jurisprudência" (Visão geral, STJ, STF, Jurisprudência em Teses), sem hub novo. Substitui, na prática, o modelo `teses_hub`/`teses` abaixo, que nunca teve página publicada.

## Cobertura retroativa (0.7)

- `tp_tipo = teses_hub` e `teses`: hub e edições do Jurisprudência em Teses do STJ (`/informativos/stj/jurisprudencia-em-teses/edicao-NNN-tema/`) e grupos de teses de repercussão geral do STF (`/informativos/stf/teses-de-repercussao-geral/<assunto>/`). Uma página por edição.
- `tp_situacao` (`vigente`, `superada`, `revista`, `em_discussao`), `tp_situacao_motivo` e `tp_situacao_em`: faixa no topo do julgado e da edição de Teses quando a tese não está vigente.
- `tp_jt_edicao` no julgado: selo "Esta tese também está na Edição N do Jurisprudência em Teses", com link quando a edição tiver página.
- A faixa reaproveita `.tpi-aviso`; classes novas sem estilo próprio ainda: `.tpi-situacao--*`, `.tpi-situacao-chip`, `.tpi-selo-teses`, `.tpi-teses-lista`.
