<?php
/**
 * 0.53.0: selos da lei seca (pedido do Jonatan em 06-07/12/2026). Marcas curtas no card do artigo, sempre com texto
 * (nunca só ícone, nunca verde ou vermelho, que no app são Certo/Errado) e com a explicação e a fonte ao tocar.
 *
 * Fonte: lei-seca/selos/<lei>.json. "selos" (à mão: hediondo, ação penal fora da regra, prazo) e "auto" (gerado por
 * ferramentas/lei-seca/selos.py --gera: "Alterado em" e "Benefícios em tese"). Regra: lei-seca/LEIA-ME.md, seção 9.
 * - Trava: selo cuja revisão não é a do texto em vigor do artigo não aparece (a lei mudou, o selo espera revisão).
 * - O selo fica no cabeçalho do card, fora dos <p> do texto: o grifo (tplg.js) usa o texto canônico de cada <p>.
 *   A barrinha que mostra o parágrafo a que o selo se refere é CSS num atributo do <p>, visível com o selo aberto.
 * - O aluno esconde os selos que quiser (todos ou por tipo); a escolha fica no aparelho e é aplicada antes de os
 *   cards serem desenhados (sem salto de layout).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* Tipos na ordem em que aparecem; chave curta = classe e preferência do aluno. */
function tpls_tipos() {
	return array(
		'hed' => array( 'Crime hediondo', 'i-hed' ),
		'aca' => array( 'Ação penal fora da regra', 'i-aca' ),
		'ben' => array( 'Benefícios em tese', 'i-ben' ),
		'pra' => array( 'Prazos de prescrição e decadência', 'i-pra' ),
		'alt' => array( 'Alterado nos últimos 12 meses', 'i-alt' ),
	);
}

function tpls_dados( $slug ) {
	static $cache = array();
	$slug = sanitize_file_name( (string) $slug );
	if ( ! isset( $cache[ $slug ] ) ) {
		$f               = TPL_DIR . '/selos/' . $slug . '.json';
		$d               = file_exists( $f ) ? json_decode( (string) file_get_contents( $f ), true ) : null;
		$cache[ $slug ] = is_array( $d ) ? $d : array();
	}
	return $cache[ $slug ];
}

function tpls_data_br( $iso ) {
	$p = explode( '-', (string) $iso );
	return 3 === count( $p ) ? $p[2] . '/' . $p[1] . '/' . $p[0] : (string) $iso;
}

/*
 * Selos de um artigo: lista de array( tipo, classe, texto, alcance, painel HTML, linhas[] ). $unit e $rev vêm do texto
 * em vigor (lei-seca/texto/<lei>.json ou do artigo comentado).
 */
function tpls_do_artigo( $slug, $unit, $rev ) {
	$d = tpls_dados( $slug );
	if ( ! $d || ! $unit ) {
		return array();
	}
	$out    = array();
	$queixa = false;
	$ordem  = array( 'hediondo' => 'hed', 'acao' => 'aca', 'prazo' => 'pra' );
	foreach ( (array) ( $d['selos'] ?? array() ) as $s ) {
		if ( ( $s['unit'] ?? '' ) !== $unit || ( $s['rev'] ?? '' ) !== $rev || ! isset( $ordem[ $s['tipo'] ?? '' ] ) ) {
			continue; // trava: a lei mudou depois da conferência
		}
		$t   = $ordem[ $s['tipo'] ];
		$cls = $t;
		if ( 'aca' === $t && 'queixa' === ( $s['subtipo'] ?? '' ) ) {
			$cls    = 'aca tpl-selo--pri';
			$queixa = true;
		}
		$fontes = array();
		foreach ( (array) ( $s['fonte'] ?? array() ) as $f ) {
			$r = (string) ( $f['rotulo'] ?? '' );
			if ( '' !== $r && ! in_array( $r, $fontes, true ) ) {
				$fontes[] = $r;
			}
		}
		$painel = '<p>' . esc_html( (string) ( $s['explica'] ?? '' ) ) . '</p>'
			. '<p class="tpl-selo-fonte">Fonte: ' . esc_html( implode( '; ', $fontes ) ) . ( ! empty( $s['conferido_em'] ) ? ' · conferido com o texto em vigor em ' . esc_html( tpls_data_br( $s['conferido_em'] ) ) : '' ) . '</p>';
		$out[] = array( $t, $cls, (string) ( $s['texto'] ?? '' ), (string) ( $s['alcance'] ?? '' ), $painel, (array) ( $s['linhas'] ?? array() ) );
	}
	$auto = (array) ( $d['auto'][ $unit ] ?? array() );
	if ( $auto && ( $auto['rev'] ?? '' ) === $rev ) {
		if ( ! empty( $auto['beneficios'] ) ) {
			$b = tpls_beneficios( (array) $auto['beneficios'], $queixa );
			if ( $b ) {
				$out[] = $b;
			}
		}
		if ( ! empty( $auto['alterado']['data'] ) && strtotime( $auto['alterado']['data'] ) >= strtotime( '-365 days' ) ) {
			$pra = array(); // "Na prática" à mão, por lei nova, com a mesma trava de revisão
			foreach ( (array) ( $d['pratica'] ?? array() ) as $p ) {
				if ( ( $p['unit'] ?? '' ) === $unit && ( $p['rev'] ?? '' ) === $rev && ! empty( $p['norma'] ) ) {
					$pra[ $p['norma'] ] = (string) ( $p['texto'] ?? '' );
				}
			}
			$alt = tpls_alterado( (array) ( $auto['alterado']['leis'] ?? array() ), $pra );
			if ( $alt ) {
				$out[] = array( 'alt', 'alt', 'Alterado em ' . substr( $auto['alterado']['data'], 0, 4 ), '', $alt[0], $alt[1] );
			}
		}
	}
	return $out;
}

/*
 * 0.66.0 (10/12/2026, pedido do Jonatan: o quadro "Alterado" só listava dispositivo e lei). Sumário por lei nova dos
 * últimos 12 meses, com o verbo da própria nota oficial (incluiu, nova redação, revogou), sem corte de itens, e a
 * barrinha nos parágrafos que mudaram, gerados pelo selos.py --gera. A frase "Na prática" (até 25 palavras, só com o
 * texto em vigor) é à mão, em "pratica" do JSON da lei.
 */
function tpls_onde( $o ) {
	$fixo = array( 'pena' => 'pena do caput', 'artigo' => 'artigo inteiro', 'Parágrafo único' => 'parágrafo único' );
	if ( isset( $fixo[ $o ] ) ) {
		return $fixo[ $o ];
	}
	$o = preg_replace( '/^caput, /', 'inciso ', (string) $o );
	return preg_replace( '/, ([a-z])\)$/', ', alínea $1', $o );
}
function tpls_alterado( $leis, $pra = array() ) {
	$rot   = array( 'inc' => 'Incluiu', 'red' => 'Nova redação', 'rev' => 'Revogou' );
	$itens = '';
	$marca = array();
	foreach ( $leis as $g ) {
		if ( empty( $g['data'] ) || strtotime( $g['data'] ) < strtotime( '-365 days' ) ) {
			continue;
		}
		$data   = substr( (string) $g['data'], 5 ) === '12-31' ? substr( (string) $g['data'], 0, 4 ) : tpls_data_br( $g['data'] );
		$itens .= '<li><b>' . esc_html( $g['norma'] . ', de ' . $data ) . '</b>';
		foreach ( $rot as $k => $r ) {
			if ( ! empty( $g[ $k ] ) ) {
				$itens .= '<br>' . esc_html( $r . ': ' . implode( '; ', array_map( 'tpls_onde', (array) $g[ $k ] ) ) . '.' );
			}
		}
		if ( ! empty( $pra[ $g['norma'] ] ) ) {
			$itens .= '<br><i>Na prática:</i> ' . esc_html( $pra[ $g['norma'] ] );
		}
		$itens .= '</li>';
		foreach ( (array) ( $g['linhas'] ?? array() ) as $l ) {
			$marca[ $l ] = 1;
		}
	}
	if ( '' === $itens ) {
		return null;
	}
	return array( '<p>O que mudou nos últimos 12 meses. Confira se o seu material já traz o texto novo.</p><ul>' . $itens . '</ul><p class="tpl-selo-fonte">Fonte: notas de redação do texto oficial.</p>', array_keys( $marca ) );
}

/* "Benefícios em tese": selo pelo caput (ou pela 1ª figura) e tabela de todas as figuras no painel. */
function tpls_beneficios( $figs, $queixa ) {
	$nome = array( 't' => 'transação', 's' => 'sursis processual', 'a' => 'ANPP' );
	$val  = array( 's' => 'sim', 'n' => 'não', 'v' => 'caso*', 'q' => 'caso**' );
	$alg  = false;
	$linhas = '';
	foreach ( $figs as $i => $f ) {
		if ( $queixa && 's' === ( $f['a'] ?? '' ) ) {
			$figs[ $i ]['a'] = 'q';
			$f['a']          = 'q';
		}
		foreach ( array( 't', 's', 'a' ) as $k ) {
			$alg = $alg || 's' === ( $f[ $k ] ?? '' );
		}
		$linhas .= '<tr><th scope="row">' . esc_html( $f['onde'] ) . '</th><td>' . esc_html( $f['pena'] ) . '</td>';
		foreach ( array( 't', 's', 'a' ) as $k ) {
			$v       = (string) ( $f[ $k ] ?? 'n' );
			$linhas .= '<td class="tpl-b-' . esc_attr( $v ) . '">' . esc_html( $val[ $v ] ?? $v ) . '</td>';
		}
		$linhas .= '</tr>';
	}
	if ( ! $alg ) {
		return null; // nenhuma figura admite nenhum dos três: sem selo
	}
	$cap = $figs[0];
	$tem = array();
	foreach ( array( 't', 's', 'a' ) as $k ) {
		if ( 's' === ( $cap[ $k ] ?? '' ) ) {
			$tem[] = $nome[ $k ];
		}
	}
	$texto  = $tem ? 'Em tese: ' . implode( ', ', $tem ) : 'Benefícios em tese';
	$alc    = $tem ? ( 'caput' === $cap['onde'] ? '' : $cap['onde'] ) : 'só em parte';
	$painel = '<p>Pela pena prevista em cada figura, sem contar causas de aumento ou diminuição, concurso de crimes nem as condições do acusado.</p>'
		. '<div class="tpl-tab"><table class="tpl-selo-tab"><thead><tr><th scope="col">Figura</th><th scope="col">Pena</th><th scope="col">Transação</th><th scope="col">Sursis</th><th scope="col">ANPP</th></tr></thead><tbody>' . $linhas . '</tbody></table></div>'
		. '<p class="tpl-selo-fonte">Transação: pena máxima até 2 anos (Lei 9.099, arts. 61 e 76). Sursis processual: pena mínima até 1 ano (Lei 9.099, art. 89). ANPP: pena mínima inferior a 4 anos, sem violência ou grave ameaça (CPP, art. 28-A).'
		. ' *Caso: tipo com violência, ameaça ou resultado lesão ou morte, e o ANPP depende do caso concreto.' . ( $queixa ? ' **Caso: crime de ação privada; o ANPP é proposto pelo Ministério Público na ação pública.' : '' )
		. ' Na violência doméstica contra a mulher não cabem transação nem sursis processual (Lei 11.340, art. 41) nem ANPP (CPP, art. 28-A, § 2º, IV).</p>';
	return array( 'ben', 'ben', $texto, $alc, $painel, array() );
}

/* Marcas para tpl_linhas_lei: caminho do dispositivo ('caput', '§ 2º', '§ 1º, IV') => tipos. */
function tpls_marcas( $selos ) {
	$m = array();
	foreach ( $selos as $s ) {
		foreach ( $s[5] as $l ) {
			$m[ $l ][] = $s[0];
		}
	}
	return $m;
}

/* Linha de selos (botões) + painéis. $id_base precisa ser único na página. */
function tpls_html( $selos, $id_base, $rotulo ) {
	if ( ! $selos ) {
		return array( '', '' );
	}
	$tipos  = tpls_tipos();
	$botoes = '';
	$pain   = '';
	foreach ( $selos as $i => $s ) {
		$pid     = 'sp-' . $id_base . '-' . $i;
		$botoes .= '<li class="tpl-selo-li tpl-selo-li--' . esc_attr( $s[0] ) . '"><button type="button" class="tpl-selo tpl-selo--' . esc_attr( $s[1] ) . '" data-tpl-selo="' . esc_attr( $s[0] ) . '" aria-expanded="false" aria-controls="' . esc_attr( $pid ) . '">'
			. '<svg aria-hidden="true" focusable="false"><use href="#tpl-' . esc_attr( $tipos[ $s[0] ][1] ) . '"/></svg>' . esc_html( $s[2] ) . ( '' !== $s[3] ? ' <small>' . esc_html( $s[3] ) . '</small>' : '' ) . '</button></li>';
		$pain   .= '<div class="tpl-selo-pop tpl-selo-pop--' . esc_attr( $s[0] ) . '" id="' . esc_attr( $pid ) . '" hidden>' . $s[4] . '</div>';
	}
	return array( '<ul class="tpl-selos" aria-label="' . esc_attr( 'Selos do ' . $rotulo ) . '">' . $botoes . '</ul>', $pain );
}

/* Ícones (uma vez por página, por <use>). */
function tpls_sprite() {
	$i = array(
		'i-hed' => '<path d="M12 3 4 6v6c0 4.5 3.4 8 8 9 4.6-1 8-4.5 8-9V6z"/><path d="M12 8v5"/><path d="M12 16.5h.01"/>',
		'i-aca' => '<path d="M4 20h16"/><path d="M6 16 16.5 5.5a2.1 2.1 0 0 1 3 3L9 19H6z"/>',
		'i-ben' => '<path d="M12 3v18"/><path d="M5 7h14"/><path d="m5 7-3 7a3 3 0 0 0 6 0z"/><path d="m19 7-3 7a3 3 0 0 0 6 0z"/>',
		'i-pra' => '<path d="M6 3h12M6 21h12"/><path d="M7 3c0 5 10 5 10 9s-10 4-10 9"/><path d="M17 3c0 5-10 5-10 9"/>',
		'i-alt' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
	);
	$h = '<svg width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false">';
	foreach ( $i as $k => $p ) {
		$h .= '<symbol id="tpl-' . $k . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">' . $p . '</symbol>';
	}
	return $h . '</svg>';
}

/*
 * Caixa "Selos" no topo da página da lei: o que é cada selo e a escolha do aluno (sem JS, a caixa abre e fecha pelo
 * <details>). O script logo depois aplica a escolha guardada antes de os cards aparecerem.
 */
function tpls_caixa( $slug ) {
	$d = tpls_dados( $slug );
	if ( ! $d ) {
		return '';
	}
	$tem = array();
	foreach ( (array) ( $d['selos'] ?? array() ) as $s ) {
		$tem[ array( 'hediondo' => 'hed', 'acao' => 'aca', 'prazo' => 'pra' )[ $s['tipo'] ] ?? '' ] = 1;
	}
	foreach ( (array) ( $d['auto'] ?? array() ) as $a ) {
		if ( ! empty( $a['beneficios'] ) ) {
			$tem['ben'] = 1;
		}
		if ( ! empty( $a['alterado']['data'] ) && strtotime( $a['alterado']['data'] ) >= strtotime( '-365 days' ) ) {
			$tem['alt'] = 1;
		}
	}
	$tipos = tpls_tipos();
	$ops   = '';
	foreach ( $tipos as $k => $t ) {
		if ( isset( $tem[ $k ] ) ) {
			$ops .= '<label class="tpl-selos-op"><input type="checkbox" value="' . esc_attr( $k ) . '" checked> <span class="tpl-selo tpl-selo--' . esc_attr( $k ) . '"><svg aria-hidden="true" focusable="false"><use href="#tpl-' . esc_attr( $t[1] ) . '"/></svg>' . esc_html( $t[0] ) . '</span></label>';
		}
	}
	if ( '' === $ops ) {
		return '';
	}
	$regra = isset( $tem['aca'] ) ? ' Artigo sem selo de ação penal: ação pública incondicionada (art. 100).' : '';
	return tpls_sprite() . '<details class="tpl-selos-cfg"><summary>Selos nos artigos<span class="tpl-selos-cfg__n"></span></summary>'
		. '<p>Toque num selo para ver a explicação e a fonte. Cada selo diz a que parágrafo se refere.' . esc_html( $regra ) . '</p>'
		. '<fieldset><legend>Mostrar estes selos</legend>' . $ops . '</fieldset></details>'
		. '<script>(function(){var o=[];try{o=(localStorage.getItem("tpl-selos-off")||"").split(",").filter(Boolean);}catch(e){}var r=document.documentElement;o.forEach(function(k){r.classList.add("tpl-sem-"+k);});var c=document.currentScript.previousElementSibling;c.querySelectorAll("input").forEach(function(i){i.checked=o.indexOf(i.value)<0;});var n=c.querySelector(".tpl-selos-cfg__n");function conta(){var x=c.querySelectorAll("input:not(:checked)").length;n.textContent=x?" · "+x+(x>1?" ocultos":" oculto"):"";}conta();c.addEventListener("change",function(e){var i=e.target;r.classList.toggle("tpl-sem-"+i.value,!i.checked);o=[].map.call(c.querySelectorAll("input:not(:checked)"),function(x){return x.value;});try{localStorage.setItem("tpl-selos-off",o.join(","));}catch(e){}conta();});})();</script>';
}

/* Abrir e fechar o painel do selo (delegado, uma vez por página) e a barrinha nos parágrafos do selo aberto. */
function tpls_script() {
	return '<script>(function(){if(window.tplSelos)return;window.tplSelos=1;document.addEventListener("click",function(e){var b=e.target.closest&&e.target.closest("button.tpl-selo[aria-controls]");if(!b)return;var p=document.getElementById(b.getAttribute("aria-controls"));if(!p)return;var ab=b.getAttribute("aria-expanded")!=="true";var card=b.closest(".tpl-art,.tpl-selos-box");if(card){card.querySelectorAll("button.tpl-selo[aria-expanded=true]").forEach(function(x){if(x!==b){x.setAttribute("aria-expanded","false");var q=document.getElementById(x.getAttribute("aria-controls"));if(q)q.hidden=true;}});card.setAttribute("data-tpl-ver",ab?b.getAttribute("data-tpl-selo"):"");}b.setAttribute("aria-expanded",String(ab));p.hidden=!ab;});})();</script>';
}

/*
 * 0.56.0 (08/12/2026, pedido do Jonatan: o art. 151 do CP aparecia sem selo de ação penal no leitor do app).
 * GET tp/v1/lei-seca-selos?lei=<id da lei no app, ex.: n2848-1940>: os selos de cada artigo da lei, já montados como
 * no site, para o app mostrar no card do artigo. Cada selo leva a revisão em que foi conferido; o app só o mostra se
 * ela for a do texto que ele tem (mesma trava do site). Lei sem arquivo de selos: lista vazia.
 */
function tpls_slug_da_lei( $lei ) {
	if ( ! preg_match( '/^n[A-Za-z0-9]+-\d{4}$/', (string) $lei ) ) {
		return '';
	}
	$pre = $lei . '-art-';
	foreach ( (array) glob( TPL_DIR . '/selos/*.json' ) as $f ) {
		$slug = basename( $f, '.json' );
		$d    = tpls_dados( $slug );
		foreach ( (array) ( $d['selos'] ?? array() ) as $s ) {
			if ( 0 === strpos( (string) ( $s['unit'] ?? '' ), $pre ) ) {
				return $slug;
			}
		}
		foreach ( array_keys( (array) ( $d['auto'] ?? array() ) ) as $u ) {
			if ( 0 === strpos( (string) $u, $pre ) ) {
				return $slug;
			}
		}
	}
	return '';
}
function tpls_da_lei( $lei ) {
	$slug = tpls_slug_da_lei( $lei );
	if ( '' === $slug ) {
		return array();
	}
	$d    = tpls_dados( $slug );
	$revs = array(); // unidade => revisões em que há selo
	foreach ( (array) ( $d['selos'] ?? array() ) as $s ) {
		if ( ! empty( $s['unit'] ) && ! empty( $s['rev'] ) ) {
			$revs[ $s['unit'] ][ $s['rev'] ] = 1;
		}
	}
	foreach ( (array) ( $d['auto'] ?? array() ) as $u => $a ) {
		if ( ! empty( $a['rev'] ) ) {
			$revs[ $u ][ $a['rev'] ] = 1;
		}
	}
	$out   = array();
	$notas = array();
	foreach ( $revs as $u => $rr ) {
		foreach ( array_keys( $rr ) as $r ) {
			foreach ( tpls_do_artigo( $slug, $u, $r ) as $s ) {
				$it = array( 'k' => $s[0], 'c' => $s[1], 'x' => $s[2], 'a' => $s[3], 'p' => $s[4], 'l' => array_values( $s[5] ), 'r' => $r );
				// A nota longa dos benefícios é igual em quase todo artigo: vai uma vez só, em "notas", e o item aponta para ela.
				$i = strpos( $s[4], '<p class="tpl-selo-fonte">' );
				if ( 'ben' === $s[0] && false !== $i ) {
					$n               = substr( md5( substr( $s[4], $i ) ), 0, 8 );
					$notas[ $n ]     = substr( $s[4], $i );
					$it['p']         = substr( $s[4], 0, $i );
					$it['n']         = $n;
				}
				$out[ $u ][] = $it;
			}
		}
	}
	return array( 'slug' => $slug, 'items' => $out, 'notas' => $notas );
}
add_action( 'rest_api_init', function () {
	register_rest_route( 'tp/v1', '/lei-seca-selos', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true', // mesmos selos da página pública da lei
		'args'                => array( 'lei' => array( 'type' => 'string', 'required' => true ) ),
		'callback'            => function ( $req ) {
			$res = rest_ensure_response( array( 'v' => 1 ) + ( tpls_da_lei( (string) $req['lei'] ) ?: array( 'items' => new stdClass() ) ) );
			$res->header( 'Cache-Control', 'public, max-age=3600' );
			$res->header( 'X-LiteSpeed-Cache-Control', 'no-cache' );
			return $res;
		},
	) );
} );
