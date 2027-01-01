<?php
/**
 * Links do rodapé (0.54.0, pedido do Jonatan em 08/12/2026).
 *
 * O rodapé é a parte de modelo "footer" salva no banco. Como no menu (menu.php), o parágrafo de links salvo lá
 * (Sobre · Calendário · Privacidade · Termos · e-mail · Abrir a plataforma) é trocado na hora de montar a página.
 * Assim os links ficam versionados aqui e voltam ao que está no banco se este arquivo sair.
 *
 * Por que estes links:
 * - O cabeçalho já leva aos 5 hubs (Concursos, Informativos, Cadernos, Lei seca, Como estudar). Repetir os mesmos
 *   no rodapé quase não soma: o Google trata link repetido em todas as páginas como navegação. O rodapé leva então
 *   ao 2º nível que o cabeçalho não tem e que queremos ranquear: os hubs "informativo STJ/STF" (alvo de SEO dos
 *   informativos, 02/12), as 3 leis comentadas mais procuradas e o gerador de cronograma.
 * - Âncora = o assunto do título da página de destino, uma por destino, para não disputar termo com outra página.
 * - "Abrir a plataforma" ia para /?tp_app=1, que é bloqueado no robots.txt e não passa sinal: agora vai a /estudar/.
 * - "Calendário dos informativos" saiu (busca ~0, 02/12); segue linkado no hub /informativos/.
 * - Máximo de 6 links de conteúdo. Lista grande de links no rodapé dilui e parece bloco de SEO.
 * - 0.54.1 (Jonatan achou feio a linha única em negrito sublinhado): colunas com título pequeno, links em peso normal
 *   sem sublinhado (sublinhado no hover/foco), marca e frase à esquerda, institucional numa linha discreta embaixo.
 *   A frase do banco passa de "Plano de estudo" para "Plataforma de estudos" (posicionamento da home desde 12/11).
 * - Selo (pedido do Jonatan em 30/12/2026): selo "Verificada por Reclame AQUI" (RA Verificada, plano Iniciante, verificação
 *   mensal) na coluna da marca. O código é o oficial do painel do Reclame Aqui, modelo horizontal_1 (142 x 52), sem
 *   alteração (os termos de uso do selo proíbem mudar o código). O script (~13 KB, S3 do Reclame Aqui) monta o selo
 *   dentro do div; o espaço fica reservado no CSS para não empurrar o rodapé (CLS). Se a verificação mensal cair, o
 *   próprio script deixa de mostrar o selo; nesse caso, tirar daqui.
 */

defined( 'ABSPATH' ) || exit;

function tpi_rodape_grupos() {
	// título => [ [ endereço, rótulo ], ... ]. Mesmos destinos e âncoras de 0.54.0.
	return array(
		'Jurisprudência'     => array(
			array( '/informativos/stj/', 'Informativo STJ comentado' ),
			array( '/informativos/stf/', 'Informativo STF comentado' ),
		),
		'Lei seca comentada' => array(
			array( '/lei-seca/constituicao-federal/', 'Constituição Federal atualizada' ),
			array( '/lei-seca/codigo-penal/', 'Código Penal comentado' ),
			array( '/lei-seca/codigo-civil/', 'Código Civil atualizado' ),
		),
		'Para estudar'       => array(
			array( '/como-estudar/cronograma-de-estudos-para-concurso/', 'Cronograma de estudos para concurso' ),
			array( '/planos/', 'Planos e preços' ),
			array( '/estudar/', 'Entrar no app' ),
		),
	);
}

function tpi_rodape_institucional() {
	return array(
		array( '/sobre/', 'Sobre' ),
		array( '/privacidade/', 'Privacidade' ),
		array( '/termos-de-uso/', 'Termos de uso' ),
		array( 'mailto:contato@tchaupobreza.com.br', 'contato@tchaupobreza.com.br' ),
	);
}

/* Código oficial do selo RA Verificada, copiado do painel (Compartilhar selo > Para site em HTML > Modelo 4). Não alterar. */
function tpi_rodape_selo_ra() {
	return '<div class="tpi-rod-selo"><div id="ra-verified-seal"><script type="text/javascript" id="ra-embed-verified-seal" src="https://s3.amazonaws.com/raichu-beta/ra-verified/bundle.js" data-id="RmJFenNUVW5sYkhIUkIzcDp0Y2hhdS1wb2JyZXph" data-target="ra-verified-seal" data-model="horizontal_1"></script></div></div>';
}

function tpi_rodape_lista( $itens ) {
	$h = '';
	foreach ( $itens as $i ) {
		$h .= '<li><a href="' . esc_attr( $i[0] ) . '">' . esc_html( $i[1] ) . '</a></li>';
	}
	return $h;
}

function tpi_rodape_html() {
	$cols = '';
	$n    = 0;
	foreach ( tpi_rodape_grupos() as $titulo => $itens ) {
		$id    = 'tpi-rod-t' . ( ++$n );
		$cols .= '<div class="tpi-rod-col"><h2 id="' . $id . '">' . esc_html( $titulo ) . '</h2><ul aria-labelledby="' . $id . '">' . tpi_rodape_lista( $itens ) . '</ul></div>';
	}
	return '<nav class="tpi-rodape" aria-label="Rodapé" data-tpi="1">' . $cols . '</nav>'
		. tpi_rodape_selo_ra()
		. '<ul class="tpi-rod-inst" aria-label="Institucional">' . tpi_rodape_lista( tpi_rodape_institucional() ) . '</ul>'
		. tpi_rodape_css();
}

function tpi_rodape_css() {
	$g = 'footer.wp-block-template-part .alignwide:has(>.tpi-rodape)';
	return '<style>'
		// Sem :has (navegador antigo): o grupo segue flex com quebra e o nav e a linha institucional ocupam a linha toda.
		. '.tpi-rodape,.tpi-rod-inst,.tpi-rod-selo{flex-basis:100%}'
		. '.tpi-rod-selo{order:4;min-height:52px;margin-top:12px}'
		. '.tpi-rodape{order:3;display:grid;grid-template-columns:repeat(3,minmax(0,max-content));gap:24px 56px;font-family:Manrope,system-ui,sans-serif}'
		. '.tpi-rod-col h2{margin:0 0 10px;font-size:12px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#263c35}'
		. '.tpi-rodape ul,.tpi-rod-inst{margin:0;padding:0;list-style:none}'
		. '.tpi-rodape li a{display:inline-flex;align-items:center;min-height:32px;font-size:15px;font-weight:400;color:#4c5d55;text-decoration:none}'
		. '.tpi-rodape li a:hover,.tpi-rod-inst a:hover{color:#2c5748;text-decoration:underline;text-underline-offset:3px}'
		. '.tpi-rod-inst{order:5;display:flex;flex-wrap:wrap;gap:4px 24px;margin-top:20px!important;padding-top:16px!important;border-top:1px solid #e2e8e1;font-size:13px}'
		. '.tpi-rod-inst a{display:inline-flex;align-items:center;min-height:32px;color:#5f6b65;text-decoration:none}'
		. '.tpi-rodape a:focus-visible,.tpi-rod-inst a:focus-visible{outline:3px solid #b9955b;outline-offset:2px;border-radius:4px}'
		. '.tpi-rod-marca{display:block;margin-bottom:6px;font-size:18px;font-weight:800;color:#263c35}'
		// Com :has: marca e Instagram à esquerda, colunas à direita, institucional embaixo.
		. $g . '{display:grid;grid-template-columns:minmax(220px,1fr) minmax(0,2.2fr);gap:8px 64px;align-items:start}'
		. $g . '>p:not(.tp-social){grid-column:1;grid-row:1;margin:0;max-width:340px;color:#5f6b65}'
		. $g . '>.tp-social{grid-column:1;grid-row:2}'
		. $g . '>.tpi-rodape{grid-column:2;grid-row:1/span 2;justify-content:end}'
		. $g . '>.tpi-rod-selo{grid-column:1;grid-row:3}'
		. $g . '>.tpi-rod-inst{grid-column:1/-1;grid-row:4}'
		. '@media (max-width:900px){' . $g . '{grid-template-columns:1fr;gap:8px}' . $g . '>.tpi-rodape{grid-column:1;grid-row:3;justify-content:start;margin-top:16px}' . $g . '>.tpi-rod-selo{grid-column:1;grid-row:4}' . $g . '>.tpi-rod-inst{grid-column:1;grid-row:5}}'
		. '@media (max-width:600px){.tpi-rodape{grid-template-columns:1fr 1fr;gap:20px 24px}.tpi-rod-col:last-child{grid-column:1/-1}.tpi-rodape li a,.tpi-rod-inst a{min-height:44px}}'
		. '</style>';
}

/* Troca o parágrafo de links do rodapé salvo no banco pelo nav daqui e ajusta a frase da marca. Só mexe nesses dois parágrafos. */
add_filter( 'render_block', function ( $html, $block ) {
	if ( is_admin() || 'core/paragraph' !== ( $block['blockName'] ?? '' ) ) {
		return $html;
	}
	if ( false !== strpos( $html, '<strong>Tchau Pobreza</strong> · Plano de estudo para concursos pelo edital.' ) ) {
		return str_replace( '<strong>Tchau Pobreza</strong> · Plano de estudo para concursos pelo edital.', '<strong class="tpi-rod-marca">Tchau Pobreza</strong>Plataforma de estudos para concursos pelo edital.', $html );
	}
	if ( false === strpos( $html, 'href="/sobre/"' ) || false === strpos( $html, 'href="/privacidade/"' ) || false === strpos( $html, 'href="/termos-de-uso/"' ) ) {
		return $html;
	}
	return tpi_rodape_html();
}, 20, 2 );
