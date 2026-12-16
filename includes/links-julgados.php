<?php
/*
 * 14/12/2026 (pedido do Jonatan): julgado citado no caderno com o número do processo ("STJ, REsp 2.002.734-SP,
 * Informativo 885") vira link para o julgado comentado do site, quando ele existe. Mesmo desenho dos artigos
 * (includes/links-artigos.php): feito na hora de montar a página, só para post publicado (mapa de
 * tpc_comentado_por_quem), 1ª menção de cada julgado por tema, no máximo TPLJ_MAX por tema. O clique simples abre a
 * tese e o destaque oficial na gaveta (tpi.js, data-tpj-modal), também dentro do app (?tp_embed=1); Ctrl/botão do
 * meio abre a página. O texto do link é a menção do processo.
 *
 * Por que só com processo: "(STJ)" sozinho não identifica o julgado (ver "Origem do julgado" em cadernos/LEIA-ME.md).
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'TPLJ_MAX' ) ) {
	define( 'TPLJ_MAX', 10 );
}

/* Classe processual -> tribunal quando o texto não diz. Ambíguas (HC, MS, Pet, CC...) tentam os dois. */
function tplj_tribunais( $classe, $antes ) {
	if ( preg_match( '/\b(STF|STJ)\b[^()]*$/', $antes, $m ) ) {
		return array( $m[1] );
	}
	$c = strtoupper( $classe );
	if ( in_array( $c, array( 'RESP', 'ARESP', 'ERESP', 'EARESP', 'APN', 'RHC' ), true ) ) {
		return array( 'STJ' );
	}
	if ( in_array( $c, array( 'RE', 'ARE', 'ADI', 'ADPF', 'ADO', 'ADC', 'AI', 'INQ', 'AP' ), true ) ) {
		return array( 'STF' );
	}
	return array( 'STJ', 'STF' );
}

function tplj_texto( $s, &$ctx ) {
	$rx = '/(?<![\p{L}\d])(?:(?:AgInt|AgRg|EDcl|QO)\s+(?:n[oa]s?\s+|na\s+|no\s+)?)*(EAREsp|AREsp|EREsp|REsp|RHC|HC|ARE|RE|ADPF|ADI|ADO|ADC|RMS|MS|Rcl|CC|Pet|APn|AI|Inq|AP)(?:\s|&nbsp;|\x{00A0})*(?:n[º°o.]*\s*)?(\d{1,3}(?:\.\d{3})+|\d{3,7})(?:[-\/][A-Z]{2})?(?:\s+(?:AgR|ED|MC-Ref|QO))?/u';
	if ( ! preg_match_all( $rx, $s, $mm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
		return $s;
	}
	$out = '';
	$pos = 0;
	foreach ( $mm as $m ) {
		if ( $ctx['n'] >= TPLJ_MAX ) {
			break;
		}
		$ini = $m[0][1];
		$txt = $m[0][0];
		$url = '';
		foreach ( tplj_tribunais( $m[1][0], substr( $s, max( 0, $ini - 80 ), min( 80, $ini ) ) ) as $trib ) {
			$u = tpc_comentado_por_quem( $trib . ' ' . $m[1][0] . ' ' . $m[2][0] );
			if ( '' !== $u ) {
				if ( '' !== $url && $u !== $url ) { // os dois tribunais têm o número: não dá para saber qual
					$url = '';
					break;
				}
				$url = $u;
			}
		}
		if ( '' === $url || isset( $ctx['ja'][ $url ] ) ) {
			continue;
		}
		$ctx['ja'][ $url ] = 1;
		++$ctx['n'];
		$out .= substr( $s, $pos, $ini - $pos ) . '<a class="tpl-cita tplj" href="' . esc_url( $url ) . '" data-tpj-modal>' . $txt . '</a>';
		$pos  = $ini + strlen( $txt );
	}
	return $out . substr( $s, $pos );
}

/* Só nós de texto fora de título, link, citação literal, Certo/Errado, bloco de jurisprudência (já tem o link dele)
   e rodapés. Mesma lógica de pilha do tpla_linkar(). */
function tplj_linkar( $html ) {
	if ( '' === $html || ! function_exists( 'tpc_comentado_por_quem' ) || ! preg_match( '/\b(?:REsp|AREsp|EAREsp|ADI|RE|HC|Rcl|MS|Pet|CC|ADPF|ARE|RHC)\b/', $html ) ) {
		return $html;
	}
	$ctx    = array( 'ja' => array(), 'n' => 0 );
	$pular  = array( 'a', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'q', 'blockquote', 'button', 'summary', 'script', 'style', 'svg', 'code', 'pre', 'label', 'select', 'textarea', 'header', 'figcaption', 'noscript', 'template' );
	$classe = '/\b(?:tpc-kicker|tpc-norma|tpc-jacaiu|tpc-rel|tpc-cta|tpc-ce|tpc-literal|tpc-trechos|tpc-fonte|tpc-juris|tpi-flash|tpi-cards|tpl-peg|tpl-fix)\b/';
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
		if ( $skip > 0 || $ctx['n'] >= TPLJ_MAX ) {
			continue;
		}
		$partes[ $i ] = tplj_texto( $p, $ctx );
	}
	return implode( '', $partes );
}
