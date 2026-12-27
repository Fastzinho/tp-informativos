<?php
/**
 * 0.70.0 (Jonatan, 10/12/2026): cartão do app na coluna lateral também na Lei Seca (artigo comentado),
 * nos Cadernos (página do tema) e no Como Estudar (guia), no molde do cartão dos informativos.
 *
 * - Texto conforme a página: quem chega pela lei seca quer treinar o artigo; pelo caderno, praticar o tema;
 *   pelo guia, montar o plano. Oferta que não bate com a página converte pouco.
 * - Só no desktop (>= 1280px), na margem direita, fixo ao rolar. Abaixo disso some: no celular vale a chamada
 *   que cada página já tem DEPOIS do conteúdo (nada atrapalha a leitura).
 * - Sem newsletter aqui: a lista atual é uma só ("Newsletter informativos", STJ e STF às quartas) e não sabe
 *   avisar mudança de uma lei específica. Prometer "avise quando esta lei mudar" seria prometer o que o site não cumpre.
 * - Medição: todo botão do app com data-tpa-secao dispara no Google Analytics o evento "app_cta_clique"
 *   com secao (informativo | lei_seca | caderno | como_estudar) e local (lateral | conteudo | hub = convite dos hubs
 *   /informativos/stj/ e /stf/, desde 0.76.2). Sem dado pessoal.
 * - Vocabulário (22/12/2026, fim do modo visitante): chamadas para o app usam "Experimente gratuitamente" (decisão do
 *   Jonatan, docs/decisoes/produto.md do app). Sem prazo de teste nem preço até o plano pago existir.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Atributos de medição para um link do app. Marca a página para imprimir o script de medição no rodapé. */
function tpa_attr( $secao, $local ) {
	$GLOBALS['tpa_medir'] = true;
	return ' data-tpa-secao="' . esc_attr( $secao ) . '" data-tpa-local="' . esc_attr( $local ) . '"';
}

/**
 * Coluna lateral só com o cartão do app. Tem de ser filho direto do .entry-content (o CSS posiciona por ele).
 * $c: secao, titulo, itens (até 3 frases), url, botao.
 */
function tpa_lateral( $c ) {
	$ok    = '<svg viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M3.5 8.5l3 3 6-7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
	$itens = '';
	foreach ( array_slice( (array) $c['itens'], 0, 3 ) as $i ) {
		$itens .= '<li>' . $ok . esc_html( $i ) . '</li>';
	}
	$uid = 'tpa-lat-' . wp_unique_id();
	return '<aside class="tpa-lateral" aria-labelledby="' . $uid . '"><div class="tpa-lateral__fixo"><section class="tpa-app">'
		. '<p class="tpa-app__selo"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3" y="6" width="14" height="14" rx="2.5" fill="none" stroke="currentColor" stroke-width="2"/><path d="M7 3h11.5A2.5 2.5 0 0 1 21 5.5V17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>App do Tchau Pobreza</p>'
		. '<p class="tpa-app__titulo" id="' . $uid . '">' . esc_html( $c['titulo'] ) . '</p>'
		. ( $itens ? '<ul class="tpa-app__lista">' . $itens . '</ul>' : '' )
		. '<a class="tpa-app__btn" href="' . esc_url( $c['url'] ) . '" rel="nofollow"' . tpa_attr( $c['secao'], 'lateral' ) . '>' . esc_html( $c['botao'] ) . ' <span aria-hidden="true">→</span></a>'
		. '</section></div></aside>';
}

/* Estilo: arquivo pequeno, só nas páginas que podem ter o cartão. */
add_action( 'wp_enqueue_scripts', function () {
	if ( is_singular( array( 'lei_seca', 'caderno' ) ) || ( function_exists( 'tpv_eh_guia' ) && tpv_eh_guia() ) ) {
		wp_enqueue_style( 'tp-app-cta', TPI_URL . 'assets/tpa.css', array(), TPI_VERSION );
	}
}, 13 );

/* Medição dos cliques (todas as seções, lateral e chamadas no conteúdo). Script inline curto, só onde há botão marcado. */
add_action( 'wp_footer', function () {
	if ( empty( $GLOBALS['tpa_medir'] ) ) {
		return;
	}
	echo '<script id="tpa-medir">document.addEventListener("click",function(e){var a=e.target.closest&&e.target.closest("a[data-tpa-secao]");if(a&&typeof window.gtag==="function")window.gtag("event","app_cta_clique",{secao:a.getAttribute("data-tpa-secao"),local:a.getAttribute("data-tpa-local")||"",origem:location.pathname});});</script>' . "\n";
}, 30 );
