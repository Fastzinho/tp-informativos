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
 */

defined( 'ABSPATH' ) || exit;

function tpi_rodape_itens() {
	// [ endereço, rótulo ]
	return array(
		array( '/informativos/stj/', 'Informativo STJ comentado' ),
		array( '/informativos/stf/', 'Informativo STF comentado' ),
		array( '/lei-seca/constituicao-federal/', 'Constituição Federal atualizada' ),
		array( '/lei-seca/codigo-penal/', 'Código Penal comentado' ),
		array( '/lei-seca/codigo-civil/', 'Código Civil atualizado' ),
		array( '/como-estudar/cronograma-de-estudos-para-concurso/', 'Cronograma de estudos para concurso' ),
	);
}

function tpi_rodape_institucional() {
	return array(
		array( '/sobre/', 'Sobre' ),
		array( '/privacidade/', 'Privacidade' ),
		array( '/termos-de-uso/', 'Termos de uso' ),
		array( 'mailto:contato@tchaupobreza.com.br', 'contato@tchaupobreza.com.br' ),
		array( '/estudar/', 'Entrar no app' ),
	);
}

function tpi_rodape_lista( $itens ) {
	$h = '';
	foreach ( $itens as $i ) {
		$h .= '<li><a href="' . esc_attr( $i[0] ) . '">' . esc_html( $i[1] ) . '</a></li>';
	}
	return $h;
}

function tpi_rodape_html() {
	return '<nav class="tpi-rodape" aria-label="Rodapé" data-tpi="1">'
		. '<ul class="tpi-rod-hubs">' . tpi_rodape_lista( tpi_rodape_itens() ) . '</ul>'
		. '<ul class="tpi-rod-inst">' . tpi_rodape_lista( tpi_rodape_institucional() ) . '</ul>'
		. '</nav>'
		. '<style>'
		// O grupo do rodapé é flex com quebra: o nav ocupa a linha toda, abaixo da frase e do Instagram.
		. '.tpi-rodape{flex-basis:100%;order:3;font-size:var(--wp--preset--font-size--small)}'
		. '.tpi-rodape ul{display:flex;flex-wrap:wrap;gap:4px 20px;margin:0;padding:0;list-style:none}'
		. '.tpi-rod-hubs{padding-bottom:12px!important;margin-bottom:12px!important;border-bottom:1px solid #e2e8e1}'
		. '.tpi-rod-hubs a{font-weight:600}'
		. '.tpi-rodape a{display:inline-flex;align-items:center;min-height:32px;color:inherit}'
		. '.tpi-rodape a:focus-visible{outline:3px solid #b9955b;outline-offset:2px;border-radius:4px}'
		. '@media (max-width:600px){.tpi-rod-hubs{flex-direction:column;gap:0!important}.tpi-rodape ul{column-gap:16px}.tpi-rodape a{min-height:44px}}'
		. '</style>';
}

/* Troca o parágrafo de links do rodapé salvo no banco pelo nav daqui. Só mexe no parágrafo que tem os 3 links institucionais. */
add_filter( 'render_block', function ( $html, $block ) {
	if ( is_admin() || 'core/paragraph' !== ( $block['blockName'] ?? '' ) ) {
		return $html;
	}
	if ( false === strpos( $html, 'href="/sobre/"' ) || false === strpos( $html, 'href="/privacidade/"' ) || false === strpos( $html, 'href="/termos-de-uso/"' ) ) {
		return $html;
	}
	return tpi_rodape_html();
}, 20, 2 );
