<?php
/**
 * Bing: IndexNow com critério e description no tamanho que o Bing aceita (frente de SEO no Bing, 11/12/2026).
 *
 * Medido no Bing Webmaster Tools em 11/12/2026: o Rank Math mandou 5,5 mil avisos IndexNow desde 09/11 para cerca
 * de 1,5 mil URLs do sitemap (picos de 1,2 mil num dia), e o Bing rastreou 2. O FAQ do IndexNow diz que cada URL
 * enviada conta na cota de rastreamento do site e que reenviar URL sem mudança desperdiça essa cota. O Bing tinha
 * só 43 páginas no índice.
 *
 * 1. Só avisa o IndexNow sobre o que está no sitemap. O teste é o próprio filtro rank_math/sitemap/entry, que cada
 *    tipo já usa para decidir o que é indexável (lei seca por questões, caderno por tpc_vai_ao_google, concurso por
 *    cobertura, lei nova só a comentada). Assim o aviso nunca vai para página noindex, e lei nova avisa o endereço
 *    da comentada, não o do texto integral.
 * 2. No máximo 1 aviso por URL a cada 24 h e no máximo TPI_INDEXNOW_TETO avisos automáticos por dia. Sincronização
 *    em lote (deploy que mexe em centenas de posts) não vira rajada: o que passa do teto fica para o sitemap, que o
 *    Bing lê sozinho. O envio manual do painel do Rank Math não passa por aqui.
 * 3. Garante os tipos públicos marcados no Instant Indexing do Rank Math (só acrescenta, nunca tira). Antes, a lei
 *    seca (57% do sitemap) não aparecia nos envios.
 * 4. Description com mais de 160 caracteres (o Bing marca como erro; o Google corta na tela) é encurtada em frases
 *    inteiras; se a 1ª frase já passa, corta na última vírgula ou espaço antes de 157 e põe reticências. Mediana
 *    medida antes: 282 caracteres (lei seca, cadernos e concursos).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const TPI_INDEXNOW_TETO   = 150;
const TPI_INDEXNOW_TIPOS  = array( 'post', 'page', 'informativo', 'caderno', 'concurso', 'lei_seca', 'lei_nova' );
const TPI_DESCRICAO_MAX   = 160;

/* ---------------------------------------------------------------------------
 * 1 e 2. Filtro do aviso automático do Rank Math
 * ------------------------------------------------------------------------- */
function tpi_indexnow_url_do_sitemap( $post ) {
	if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status ) {
		return '';
	}
	$entrada = apply_filters( 'rank_math/sitemap/entry', array( 'loc' => get_permalink( $post ) ), 'post', $post );
	if ( ! is_array( $entrada ) || empty( $entrada['loc'] ) ) {
		return '';
	}
	return (string) $entrada['loc'];
}

function tpi_indexnow_pode_avisar( $url, $agora = null ) {
	$agora = null === $agora ? time() : (int) $agora;
	$log   = get_option( 'tpi_indexnow_log', array() );
	if ( ! is_array( $log ) || ! isset( $log['dia'], $log['urls'] ) ) {
		$log = array( 'dia' => '', 'n' => 0, 'urls' => array() );
	}
	$dia = gmdate( 'Y-m-d', $agora );
	if ( $log['dia'] !== $dia ) {
		$log['dia'] = $dia;
		$log['n']   = 0;
	}
	foreach ( $log['urls'] as $k => $t ) {
		if ( $agora - (int) $t >= DAY_IN_SECONDS ) {
			unset( $log['urls'][ $k ] );
		}
	}
	$chave = md5( $url );
	$pode  = ! isset( $log['urls'][ $chave ] ) && $log['n'] < TPI_INDEXNOW_TETO;
	if ( $pode ) {
		$log['urls'][ $chave ] = $agora;
		$log['n']++;
	}
	update_option( 'tpi_indexnow_log', $log, false );
	return $pode;
}

add_filter( 'rank_math/instant_indexing/publish_url', function ( $url, $post ) {
	if ( ! $url ) {
		return $url;
	}
	if ( 'trash' === ( $post->post_status ?? '' ) ) {
		return $url; // saída do ar: o aviso ajuda o Bing a tirar a página
	}
	$loc = tpi_indexnow_url_do_sitemap( $post );
	if ( '' === $loc ) {
		return false;
	}
	return tpi_indexnow_pode_avisar( $loc ) ? $loc : false;
}, 20, 2 );

/* ---------------------------------------------------------------------------
 * 3. Tipos marcados no Instant Indexing (só acrescenta)
 * ------------------------------------------------------------------------- */
add_action( 'init', function () {
	$o = get_option( 'rank-math-options-instant-indexing' );
	if ( ! is_array( $o ) ) {
		return; // módulo nunca configurado: não liga nada sozinho
	}
	$atual = isset( $o['bing_post_types'] ) && is_array( $o['bing_post_types'] ) ? $o['bing_post_types'] : array();
	$falta = array_diff( TPI_INDEXNOW_TIPOS, $atual );
	if ( ! $falta ) {
		return;
	}
	$o['bing_post_types'] = array_values( array_unique( array_merge( $atual, $falta ) ) );
	update_option( 'rank-math-options-instant-indexing', $o );
}, 99 );

/* ---------------------------------------------------------------------------
 * 4. Description até 160 caracteres
 * ------------------------------------------------------------------------- */
function tpi_descricao_curta( $d, $max = TPI_DESCRICAO_MAX ) {
	$d = trim( preg_replace( '/\s+/u', ' ', (string) $d ) );
	if ( mb_strlen( $d ) <= $max ) {
		return $d;
	}
	// Frases inteiras enquanto couberem.
	$frases = preg_split( '/(?<=[.!?])\s+(?=[A-ZÁÉÍÓÚÂÊÔÃÕÇ0-9"“(])/u', $d );
	$saida  = '';
	foreach ( $frases as $f ) {
		$teste = '' === $saida ? $f : $saida . ' ' . $f;
		if ( mb_strlen( $teste ) > $max ) {
			break;
		}
		$saida = $teste;
	}
	if ( '' !== $saida && mb_strlen( $saida ) >= 70 ) {
		return $saida;
	}
	// A 1ª frase já passa: corta na última vírgula (ou espaço) antes do limite e fecha com reticências.
	$corte = mb_substr( $d, 0, $max - 1 );
	$pos   = mb_strrpos( $corte, ', ' );
	if ( false === $pos || $pos < 80 ) {
		$pos = mb_strrpos( $corte, ' ' );
	}
	$corte = rtrim( mb_substr( $corte, 0, false === $pos ? $max - 1 : $pos ), " ,;:-–(" );
	return $corte . '…';
}

add_filter( 'rank_math/frontend/description', function ( $d ) {
	return is_string( $d ) && '' !== $d ? tpi_descricao_curta( $d ) : $d;
}, 99 );
