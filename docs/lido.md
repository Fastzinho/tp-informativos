# "Marcar como lido": no começo e no fim

Regra do Jonatan (31/12/2026, depois de apontar a falta três vezes: Novidades legislativas, lei comentada e Juris em Teses).

1. **Toda página de leitura de estudo tem a caixa de lido no topo e no fim.** Leitura de estudo = julgado comentado, tema de caderno, artigo comentado (página do artigo, `?a=` e embed do app), lei comentada em página única (por artigo e da norma inteira), novidade legislativa comentada e tema do Juris em Teses. Conteúdo novo do mesmo tipo de leitura entra com as duas caixas desde o primeiro PR.
2. **As duas caixas gravam o mesmo registro** e ficam sincronizadas pelo `assets/tpi.js` (marcar em uma pinta a outra). Caixa genérica: `.tpi-lido[data-tpi-id][data-tpi-montar]` (`informativo:<post_id>`); artigo de lei: `.tpl-lido-com` (`law:<unit>`, o mesmo "Já li" do app); norma inteira: `.tpl-lido-norma`. A do topo leva `tpi-lido--topo`; a do fim pergunta "Terminou a leitura?".
3. **A página que usa caixa genérica carrega o `tpi.js`** (com `wp_localize_script( 'tpi', 'TPI', ... )`), senão a caixa fica escondida.
4. **Trava automática:** `ferramentas/lido.py` roda em todo PR (`ferramentas/conferir.sh`) e reprova quando um renderizador de leitura perde a caixa do topo ou do fim, ou quando surge um post type novo fora das listas `LEITURA`/`ISENTOS`. Tipo novo: cadastre lá (isento só com motivo; hoje só `concurso`).
5. Não é leitura de estudo (sem caixa): páginas de concurso, guias "como estudar", hubs e vitrines (estes usam o lido nos cards, quando há).
