<?php
/*
 * 0.51.0 (SEO e leitura, pedido do Jonatan em 07/12/2026): link automático das menções a artigos para o artigo
 * comentado da lei seca, nos cadernos e nos informativos.
 *
 * Feito na hora de montar a página, não num script que reescreve os JSON: só existe link para artigo comentado
 * PUBLICADO (mapa tpl_por_unit()), então o link some junto quando o artigo sai do ar (revisao_pendente) e nunca
 * fica quebrado; artigo comentado novo ganha os links no deploy seguinte, sem rodar nada.
 *
 * Regras (auditoria de 07/12/2026, aprovadas pelo Jonatan):
 * 1. Só artigo com página comentada publicada. Sem página, a menção fica como está (o leis.js do app continua
 *    abrindo a lei em janela nela).
 * 2. Uma vez por artigo em cada contexto (tema do caderno ou informativo), na primeira menção, e no máximo
 *    TPLA_MAX links por contexto. O resto segue na lista "Artigos comentados:" do fim do tema.
 * 3. O texto do link é a própria menção ("art. 5º, LXIII, da CF"): varia naturalmente, sem âncora exata repetida.
 * 4. Menção com a lei ("art. 121 do CP") vale sempre. Menção sem a lei ("art. 121") só no caderno e só quando o
 *    tema lista esse artigo em "dispositivos" (um único artigo com esse número); se outra lei aparece logo depois,
 *    não vira link.
 * 5. Não mexe em título, link, citação literal da lei, afirmação de Certo/Errado (o link poderia entregar a
 *    resposta), pegadinhas, rodapés de fonte e metadados. "Constituição do Amazonas", "CF/67", "Código Civil de
 *    1916" e afins não contam.
 * O link tem data-tpl-modal: o clique simples abre o comentário na gaveta (tpi.js); Ctrl/botão do meio abre a página.
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'TPLA_MAX' ) ) {
	define( 'TPLA_MAX', 10 );
}

/* Leis com página na lei seca: id do app => endereço, sigla e nomes pelos quais o texto a cita. */
function tpla_leis() {
	static $m = null;
	if ( null !== $m ) {
		return $m;
	}
	$k = 'tpla_leis_' . substr( md5( (string) get_option( 'tpl_sync_assinatura' ) ), 0, 8 );
	$c = get_transient( $k );
	if ( is_array( $c ) ) {
		return $m = $c;
	}
	$m = array();
	foreach ( get_posts( array( 'post_type' => 'lei_seca', 'post_status' => 'publish', 'post_parent' => 0, 'numberposts' => -1 ) ) as $p ) {
		$d = tpl_dados( $p->ID );
		if ( empty( $d['id_app'] ) ) {
			continue;
		}
		$m[ $d['id_app'] ] = array(
			'u' => get_permalink( $p ),
			'n' => tpla_nomes( $d['id_app'], $d ),
		);
	}
	set_transient( $k, $m, DAY_IN_SECONDS );
	return $m;
}

/* Nomes de cada lei. A sigla e o nome vêm do JSON da lei seca; os extras cobrem a escrita comum dos cadernos. */
function tpla_nomes( $id, $d ) {
	$extras = array(
		'nCF-1988'    => array( 'Constituição Federal', 'Constituição da República', 'Constituição', 'CF/88', 'CF/1988', 'CRFB/88', 'CRFB' ),
		'n10406-2002' => array( 'CC/2002', 'CC/02' ),
		'n13105-2015' => array( 'CPC/2015', 'CPC/15' ),
	);
	$n = array_merge( array( (string) ( $d['sigla'] ?? '' ), (string) ( $d['lei'] ?? '' ) ), $extras[ $id ] ?? array() );
	return array_values( array_unique( array_filter( $n ) ) );
}

/* Regex das menções com a lei, montado uma vez por página. Grupo 1: número; 2: letra (-A); 3: nome da lei. */
function tpla_regex() {
	static $rx = null;
	if ( null !== $rx ) {
		return $rx;
	}
	$nomes = array();
	foreach ( tpla_leis() as $id => $l ) {
		foreach ( $l['n'] as $n ) {
			$nomes[ $n ] = $id;
		}
	}
	if ( ! $nomes ) {
		return $rx = array( '', array() );
	}
	uksort( $nomes, function ( $a, $b ) {
		return mb_strlen( $b ) - mb_strlen( $a );
	} );
	$alts = array();
	foreach ( array_keys( $nomes ) as $n ) {
		$q = preg_quote( $n, '/' );
		if ( 'Constituição' === $n ) { // a estadual não é a CF
			$q .= '(?!\s+(?:d[oea]s?\s+(?!República|Brasil)\p{Lu}|[Ee]stadual|[Pp]aulista|[Mm]ineira|[Ff]luminense|[Gg]aúcha))';
		}
		$alts[] = $q;
	}
	$sp   = '(?:\s|&nbsp;|\x{00A0})';
	$disp = '(?:' . $sp . '*,?' . $sp . '*(?:caput|§§?' . $sp . '*\d+(?:º|°|&ordm;)?(?:-[A-Z])?|parágrafo único|(?:inciso' . $sp . '+)?[IVXLC]+(?![\w])|al[íi]nea' . $sp . '+["“]?[a-z]["”]?|[a-z]\))(?:' . $sp . '+e' . $sp . '+(?:§' . $sp . '*\d+(?:º|°|&ordm;)?|[IVXLC]+(?![\w])))?)*';
	$rx   = array(
		'/(?<![\p{L}\d])[Aa]rt\.' . $sp . '*(\d{1,3}(?:\.\d{3})?)(?:º|°|&ordm;)?(-[A-Z])?' . $disp . $sp . '*,?' . $sp . '+d[oa]' . $sp . '+(' . implode( '|', $alts ) . ')(?![\p{L}\d\/])(?!' . $sp . '+de' . $sp . '+1(?:8\d\d|9[0-7]\d|98[0-7]))(?!' . $sp . '+(?:Militar|Eleitoral))/u',
		$nomes,
	);
	return $rx;
}

/* Unidade do app: "1.228" + "-A" => n10406-2002-art-1-228-a (o ponto de milhar vira hífen, como no app). */
function tpla_unit( $id, $num, $letra ) {
	return $id . '-art-' . str_replace( '.', '-', $num ) . strtolower( (string) $letra );
}

/* Contexto de um tema ou informativo. $disp = unidades de "dispositivos" (só para a menção sem a lei). */
function tpla_ctx( $disp = array() ) {
	$com = function_exists( 'tpl_por_unit' ) ? tpl_por_unit() : array();
	$num = array();
	foreach ( (array) $disp as $u ) {
		if ( isset( $com[ $u ] ) && preg_match( '/-art-(\d+(?:-\d{3})?(?:-[a-z])?)$/', $u, $m ) ) {
			$num[ $m[1] ][] = $u;
		}
	}
	$num = array_map( function ( $us ) {
		return 1 === count( array_unique( $us ) ) ? $us[0] : null; // dois artigos com o mesmo número: ambíguo, sem link
	}, $num );
	return array( 'com' => $com, 'num' => array_filter( $num ), 'ja' => array(), 'n' => 0 );
}

function tpla_a( $u, $com, $txt ) {
	return '<a class="tpl-cita" href="' . esc_url( $com[ $u ]['u'] . tpla_frag( $txt ) ) . '" data-tpl-modal>' . $txt . '</a>';
}

/* Algarismo romano do inciso => número (XLVI => 46). Usado também por tpl_disp_id() em includes/lei-seca.php. */
function tpl_romano( $r ) {
	$v = array( 'I' => 1, 'V' => 5, 'X' => 10, 'L' => 50, 'C' => 100 );
	$n = 0;
	$r = strtoupper( (string) $r );
	for ( $i = 0, $l = strlen( $r ); $i < $l; $i++ ) {
		$a  = $v[ $r[ $i ] ] ?? 0;
		$b  = $i + 1 < $l ? ( $v[ $r[ $i + 1 ] ] ?? 0 ) : 0;
		$n += $a < $b ? -$a : $a;
	}
	return $n;
}

/* 17/12/2026: "art. 121, § 2º, IV, do CP" => "#d-p2-i4", a âncora do dispositivo no texto da lei do comentado (esquema em
   tpl_disp_id(), includes/lei-seca.php). Vale o primeiro dispositivo citado; sem dispositivo, sem âncora. O Google
   descarta o "#" (a página indexada é a mesma): o ganho é a gaveta e a página abrirem no ponto citado. */
function tpla_frag( $txt ) {
	$t = html_entity_decode( wp_strip_all_tags( (string) $txt ), ENT_QUOTES, 'UTF-8' );
	$t = str_replace( "\u{00A0}", ' ', $t );
	if ( ! preg_match( '/^[Aa]rt\.\s*\d{1,3}(?:\.\d{3})?[º°]?(?:-[A-Z])?(.*)$/su', $t, $m ) ) {
		return '';
	}
	$d = preg_split( '/\s+d[oa]\s+/u', $m[1] )[0]; // só a parte antes de "do CP"
	if ( '' === trim( $d, " ,\t" ) ) {
		return '';
	}
	if ( preg_match( '/^\s*,?\s*caput\b/u', $d ) ) {
		return '#d-caput';
	}
	$par = '';
	$inc = '';
	$ali = '';
	if ( preg_match( '/§§?\s*(\d+)\s*[º°]?(?:-([A-Z]))?/u', $d, $x ) ) {
		$par = 'p' . $x[1] . strtolower( $x[2] ?? '' );
	} elseif ( preg_match( '/parágrafo único/u', $d ) ) {
		$par = 'pu';
	}
	if ( preg_match( '/(?:^|[\s,])(?:inciso\s+)?([IVXLC]+)(?:-([A-Z]))?(?![\p{L}\d])/u', $d, $x, PREG_OFFSET_CAPTURE ) ) {
		$inc = 'i' . tpl_romano( $x[1][0] ) . strtolower( $x[2][0] ?? '' );
		$p   = preg_match( '/§|parágrafo único/u', $d, $y, PREG_OFFSET_CAPTURE ) ? $y[0][1] : PHP_INT_MAX;
		if ( $x[1][1] < $p ) {
			$par = ''; // "XIII e § 1º": o inciso vem antes, é do caput; o parágrafo é outro dispositivo citado
		}
	}
	if ( preg_match( '/al[íi]nea\s+["“]?([a-z])\b|(?:^|[\s,])([a-z])\)/u', $d, $x ) ) {
		$ali = '' !== ( $x[1] ?? '' ) ? $x[1] : ( $x[2] ?? '' );
	}
	$id = implode( '-', array_filter( array( $par, $inc, $ali ), 'strlen' ) );
	return '' !== $id ? '#d-' . $id : '';
}

/* Aplica as regras a um pedaço de HTML. Só nós de texto fora das marcas puladas. */
function tpla_linkar( $html, &$ctx ) {
	if ( '' === $html || empty( $ctx['com'] ) || false === stripos( $html, 'art.' ) ) {
		return $html;
	}
	list( $rx, $nomes ) = tpla_regex();
	$pular  = array( 'a', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'q', 'blockquote', 'button', 'summary', 'script', 'style', 'svg', 'code', 'pre', 'label', 'select', 'textarea', 'header', 'figcaption', 'noscript', 'template' );
	$classe = '/\b(?:tpc-kicker|tpc-norma|tpc-jacaiu|tpc-rel|tpc-cta|tpc-ce|tpc-trocas|tpc-literal|tpc-trechos|tpc-fonte|tpc-macete__sigla|tpc-juris__quem|tpi-flash|tpi-cards|tpl-peg|tpl-fix)\b/';
	$vazias = array( 'br', 'img', 'hr', 'input', 'source', 'meta', 'link', 'wbr', 'col', 'area', 'base', 'embed', 'track', 'param' );
	$partes = preg_split( '/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
	$pilha  = array();
	$skip   = 0;
	$n      = count( $partes );
	for ( $i = 0; $i < $n; $i++ ) {
		$p = $partes[ $i ];
		if ( '' === $p ) {
			continue;
		}
		if ( '<' === $p[0] ) {
			if ( ! preg_match( '/^<(\/?)([a-zA-Z][a-zA-Z0-9]*)/', $p, $t ) ) {
				continue; // comentário, doctype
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
				$f = ( in_array( $nome, $pular, true ) || ( preg_match( '/\bclass="([^"]*)"/', $p, $c ) && preg_match( $classe, $c[1] ) ) ) ? 1 : 0;
				$pilha[] = array( $nome, $f );
				$skip   += $f;
			}
			continue;
		}
		if ( $skip > 0 || $ctx['n'] >= TPLA_MAX || false === stripos( $p, 'art.' ) ) {
			continue;
		}
		// Texto que vem depois deste nó (até ~80 letras), para saber se a menção sem lei é de outra lei.
		$depois = '';
		for ( $j = $i + 1; $j < $n && mb_strlen( $depois ) < 80; $j++ ) {
			if ( '' !== $partes[ $j ] && '<' !== $partes[ $j ][0] ) {
				$depois .= $partes[ $j ];
			}
		}
		$partes[ $i ] = tpla_texto( $p, $depois, $rx, $nomes, $ctx );
	}
	return implode( '', $partes );
}

function tpla_texto( $s, $depois, $rx, $nomes, &$ctx ) {
	$out = '';
	$pos = 0;
	$len = strlen( $s );
	// Menções com a lei e, no caderno, sem a lei, na ordem do texto.
	$achados = array();
	if ( $rx && preg_match_all( $rx, $s, $mm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
		foreach ( $mm as $m ) {
			$achados[ $m[0][1] ] = array( $m[0][0], tpla_unit( $nomes[ $m[3][0] ], $m[1][0], $m[2][0] ?? '' ) );
		}
	}
	if ( $ctx['num'] && preg_match_all( '/(?<![\p{L}\d])[Aa]rt\.(?:\s|&nbsp;|\x{00A0})*(\d{1,3}(?:\.\d{3})?)(?:º|°|&ordm;)?(-[A-Z])?(?![\d.]\d)/u', $s, $mm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
		foreach ( $mm as $m ) {
			$ini = $m[0][1];
			if ( isset( $achados[ $ini ] ) ) {
				continue;
			}
			$fim  = $ini + strlen( $m[0][0] );
			$cauda = wp_strip_all_tags( substr( $s, $fim, 80 ) . ' ' . $depois );
			$cauda = mb_substr( $cauda, 0, 70 );
			if ( preg_match( '/\b(?:CP|CF|CC|CPP|CPC|CTN|CDC|ECA|LEP|CLT|ADCT|LINDB|LC|Lei|Código|Constituição|Decreto|Estatuto|Resolução|Regimento|Convenção|Súmula|Emenda|EC|MP)\b/u', $cauda ) ) {
				continue;
			}
			$k = str_replace( '.', '-', $m[1][0] ) . strtolower( $m[2][0] ?? '' );
			if ( isset( $ctx['num'][ $k ] ) ) {
				$achados[ $ini ] = array( $m[0][0], $ctx['num'][ $k ] );
			}
		}
	}
	if ( ! $achados ) {
		return $s;
	}
	ksort( $achados );
	foreach ( $achados as $ini => $a ) {
		list( $txt, $u ) = $a;
		if ( $ini < $pos || $ctx['n'] >= TPLA_MAX || isset( $ctx['ja'][ $u ] ) || ! isset( $ctx['com'][ $u ] ) ) {
			continue;
		}
		$out .= substr( $s, $pos, $ini - $pos ) . tpla_a( $u, $ctx['com'], $txt );
		$pos  = $ini + strlen( $txt );
		$ctx['ja'][ $u ] = 1;
		$ctx['n']++;
	}
	return $out . substr( $s, $pos, $len - $pos );
}

/* "Leia na íntegra: art. 13 do CP" no card da lei do caderno: um artigo comentado vai ao comentário; senão, à
   âncora do (primeiro) artigo na página da lei, quando a lei tem página. Sem página, texto puro como antes. */
function tpla_leia( $l ) {
	$ref = (string) ( $l['ref'] ?? '' );
	$id  = (string) ( $l['norma'] ?? '' );
	$art = array_values( (array) ( $l['artigos'] ?? array() ) );
	if ( '' === $ref || '' === $id || ! $art || ! function_exists( 'tpl_por_unit' ) ) {
		return esc_html( $ref );
	}
	$leis = tpla_leis();
	if ( ! isset( $leis[ $id ] ) ) {
		return esc_html( $ref );
	}
	$rot = rtrim( trim( (string) $art[0] ), '.' ); // "Art. 13." => "Art. 13"
	if ( 1 === count( $art ) && preg_match( '/^Art\.\s*(\d{1,3}(?:\.\d{3})?)º?(-[A-Z])?$/u', $rot, $m ) ) {
		$com = tpl_por_unit();
		$u   = tpla_unit( $id, $m[1], $m[2] ?? '' );
		if ( isset( $com[ $u ] ) ) {
			return tpla_a( $u, $com, esc_html( $ref ) );
		}
	}
	return '<a href="' . esc_url( $leis[ $id ]['u'] . '#' . tpl_ancora( $rot ) ) . '">' . esc_html( $ref ) . '</a>';
}
