<?php
/*
 * 15/12/2026 (pedido do Jonatan, links internos de SEO): menção a norma nova que tem página comentada no site
 * ("Lei 15.438/2026", "Lei nº 15.353/2026", "LC 230/2026", "EC 142/2026") vira link para /lei-seca/<slug>/comentada/
 * no texto dos cadernos. Mesmo desenho dos artigos e dos julgados (links-artigos.php, links-julgados.php): feito na
 * hora de montar a página, só para norma publicada e indexável (a que redireciona para a lei seca fica de fora),
 * 1ª menção de cada norma por tema, no máximo TPLN_MAX por tema, texto do link = a própria menção. Nada se escreve
 * à mão nos JSON: norma nova publicada ganha os links no deploy seguinte; para o caderno ganhar o link, basta citar
 * a norma pelo número e ano.
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'TPLN_MAX' ) ) {
	define( 'TPLN_MAX', 5 );
}

/* "LEI|15.438|2026" => URL da comentada. Cache pela assinatura da sincronização das normas. */
function tpln_mapa() {
	static $m = null;
	if ( null !== $m ) {
		return $m;
	}
	if ( ! function_exists( 'tpn_dados' ) ) {
		return $m = array();
	}
	$k = 'tpln_mapa_' . substr( md5( (string) get_option( 'tpn_sync_assinatura' ) ), 0, 8 );
	$c = get_transient( $k );
	if ( is_array( $c ) ) {
		return $m = $c;
	}
	$m = array();
	foreach ( get_posts( array( 'post_type' => 'lei_nova', 'post_status' => 'publish', 'numberposts' => -1 ) ) as $p ) {
		$d = tpn_dados( $p->ID );
		if ( empty( $d['numero'] ) || empty( $d['data'] ) || ! tpn_indexavel( $p->ID ) ) {
			continue;
		}
		$tipo = in_array( $d['tipo'] ?? 'LEI', array( 'LEI', 'LCP', 'MPV', 'EMC' ), true ) ? ( $d['tipo'] ?? 'LEI' ) : 'LEI';
		$m[ tpln_chave( $tipo, (string) $d['numero'], substr( (string) $d['data'], 0, 4 ) ) ] = tpn_url_comentada( $p );
	}
	set_transient( $k, $m, DAY_IN_SECONDS );
	return $m;
}

function tpln_chave( $tipo, $num, $ano ) {
	return $tipo . '|' . str_replace( '.', '', $num ) . '|' . $ano;
}

/* Grupo 1: tipo como escrito; 2: número; 3: ano. "Lei 15.438/2026", "Lei nº 15.438/2026", "Lei Complementar 230/2026". */
function tpln_texto( $s, &$ctx ) {
	$rx = '/(?<![\p{L}\d])(Lei Complementar|Lei|LC|Medida Provisória|MP|Emenda Constitucional|EC)(?:\s|&nbsp;|\x{00A0})+(?:n[º°o.]*(?:\s|&nbsp;|\x{00A0})*)?(\d{1,2}\.\d{3}|\d{1,4})\/(\d{4})(?![\d])/u';
	if ( ! preg_match_all( $rx, $s, $mm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
		return $s;
	}
	$tipos = array( 'Lei' => 'LEI', 'Lei Complementar' => 'LCP', 'LC' => 'LCP', 'Medida Provisória' => 'MPV', 'MP' => 'MPV', 'Emenda Constitucional' => 'EMC', 'EC' => 'EMC' );
	$out   = '';
	$pos   = 0;
	foreach ( $mm as $m ) {
		if ( $ctx['n'] >= TPLN_MAX ) {
			break;
		}
		$url = $ctx['mapa'][ tpln_chave( $tipos[ $m[1][0] ], $m[2][0], $m[3][0] ) ] ?? '';
		if ( '' === $url || isset( $ctx['ja'][ $url ] ) ) {
			continue;
		}
		$ctx['ja'][ $url ] = 1;
		++$ctx['n'];
		$ini  = $m[0][1];
		$out .= substr( $s, $pos, $ini - $pos ) . '<a class="tpl-cita tpln" href="' . esc_url( $url ) . '">' . $m[0][0] . '</a>';
		$pos  = $ini + strlen( $m[0][0] );
	}
	return $out . substr( $s, $pos );
}

/* Só nós de texto fora de título, link, citação literal, Certo/Errado (o link poderia entregar a resposta) e rodapés.
   Mesma lógica de pilha do tpla_linkar(). */
function tpln_linkar( $html ) {
	if ( '' === $html || ! preg_match( '/\b(?:Lei|LC|MP|Medida|EC|Emenda)\b/', $html ) ) {
		return $html;
	}
	$mapa = tpln_mapa();
	if ( ! $mapa ) {
		return $html;
	}
	$ctx    = array( 'mapa' => $mapa, 'ja' => array(), 'n' => 0 );
	$pular  = array( 'a', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'q', 'blockquote', 'button', 'summary', 'script', 'style', 'svg', 'code', 'pre', 'label', 'select', 'textarea', 'header', 'figcaption', 'noscript', 'template' );
	$classe = '/\b(?:tpc-kicker|tpc-norma|tpc-jacaiu|tpc-rel|tpc-cta|tpc-ce|tpc-trocas|tpc-literal|tpc-trechos|tpc-fonte|tpc-juris__quem|tpi-flash|tpi-cards|tpl-peg|tpl-fix)\b/';
	$vazias = array( 'br', 'img', 'hr', 'input', 'source', 'meta', 'link', 'wbr', 'col', 'area', 'base', 'embed', 'track', 'param' );
	$partes = preg_split( '/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
	$pilha  = array();
	$skip   = 0;
	foreach ( $partes as $i => $p ) {
		if ( '' === $p ) {
			continue;
		}
		if ( '<' === $p[0] ) {
			if ( ! preg_match( '/^<(\/?)([a-zA-Z][a-zA-Z0-9]*)/', $p, $t ) ) {
				continue;
			}
			$nome = strtolower( $t[2] );
			if ( '/' === $t[1] ) {
				for ( $j = count( $pilha ) - 1; $j >= 0; $j-- ) {
					if ( $pilha[ $j ][0] === $nome ) {
						for ( $k = count( $pilha ) - 1; $k >= $j; $k-- ) {
							$skip -= $pilha[ $k ][1];
						}
						array_splice( $pilha, $j );
						break;
					}
				}
			} elseif ( ! in_array( $nome, $vazias, true ) && '/>' !== substr( $p, -2 ) ) {
				$f       = ( in_array( $nome, $pular, true ) || ( preg_match( '/\bclass="([^"]*)"/', $p, $c ) && preg_match( $classe, $c[1] ) ) ) ? 1 : 0;
				$pilha[] = array( $nome, $f );
				$skip   += $f;
			}
			continue;
		}
		if ( $skip > 0 || $ctx['n'] >= TPLN_MAX ) {
			continue;
		}
		$partes[ $i ] = tpln_texto( $p, $ctx );
	}
	return implode( '', $partes );
}

/*
 * 21/12/2026 (Jonatan: linkagem de relevância para as novidades legislativas): a nota oficial do texto da lei
 * ("(Parágrafo acrescido pela Lei nº 15.438, de 18/6/2026)", "(... pela Emenda Constitucional nº 143, de 2026)") vira
 * link para a página comentada da norma, quando ela existe e é indexável. É o link mais relevante que a norma pode
 * receber: o artigo alterado aponta para a lei que o alterou. Recebe o texto cru da nota e devolve HTML escapado.
 * O texto visível não muda (o grifo do app conta caracteres do texto, não das tags).
 */
function tpln_nota( $nota ) {
	$mapa = tpln_mapa();
	$rx   = '/(Lei Complementar|Lei|Medida Provisória|Emenda Constitucional)\s+n[º°o.]*\s*(\d{1,2}\.\d{3}|\d{1,4}),\s+de\s+(?:\d{1,2}(?:º)?\s*(?:\/|de\s+\p{L}+\s+de)\s*(?:\d{1,2}\/)?\s*)?(\d{4})/u';
	if ( ! $mapa || ! preg_match_all( $rx, $nota, $mm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
		return esc_html( $nota );
	}
	$tipos = array( 'Lei' => 'LEI', 'Lei Complementar' => 'LCP', 'Medida Provisória' => 'MPV', 'Emenda Constitucional' => 'EMC' );
	$out   = '';
	$pos   = 0;
	foreach ( $mm as $m ) {
		$url = $mapa[ tpln_chave( $tipos[ $m[1][0] ], $m[2][0], $m[3][0] ) ] ?? '';
		if ( '' === $url ) {
			continue;
		}
		$ini  = $m[0][1];
		$out .= esc_html( substr( $nota, $pos, $ini - $pos ) ) . '<a class="tpln" href="' . esc_url( $url ) . '">' . esc_html( $m[0][0] ) . '</a>';
		$pos  = $ini + strlen( $m[0][0] );
	}
	return $out . esc_html( substr( $nota, $pos ) );
}
