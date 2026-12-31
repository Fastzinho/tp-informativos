<?php
/**
 * 30/12/2026: Jurisprudência em Teses do STJ comentada (pedido do Jonatan: "uma aba para comentar cada edição").
 *
 * Uma página por TEMA, não por edição: o STJ publica séries ("Bem de família" I a VI, "Princípio da insignificância"
 * I a III) e páginas separadas para cada edição da mesma série disputariam a mesma busca. Quase ninguém busca pelo
 * número da edição (Ubersuggest, 30/12/2026: 0 a 10 por mês); a busca é pelo tema ("<tema> jurisprudência stj").
 * Cada edição vira uma seção com âncora (#edicao-260) dentro da página do tema.
 *
 * Endereços: /informativos/stj/jurisprudencia-em-teses/ (hub) e /informativos/stj/jurisprudencia-em-teses/<tema>/.
 * Fonte única: teses/<tema>.json neste plugin (formato e regras em teses/LEIA-ME.md), sincronizado para o post type
 * tese_jt como as leis novas (só muda quando o arquivo muda). O esqueleto de cada edição (texto oficial, dispositivos,
 * acórdãos, informativos) sai por script da página oficial do STJ; o modelo escreve só o comentário.
 *
 * Indexação: nasce fora do Google ("indexar": true no JSON libera a página; o hub vai ao Google quando houver
 * TPT_MIN_HUB temas indexáveis).
 *
 * Ligações automáticas, sem rotina (só para tema indexável, para o piloto não aparecer nas vitrines):
 * - tema do caderno listado em "cadernos" ganha o bloco "Jurisprudência em Teses" (includes/cadernos.php);
 * - julgado comentado cujo processo está entre os acórdãos de uma tese ganha o selo com link (tpi_selo_teses);
 * - "art. N do CPP" nos comentários vira link pela lei seca (tpla_linkar), "Lei N/AAAA" pela tpln_linkar.
 * O código antigo de teses_hub/teses (posts "informativo", 0.7) nunca teve página publicada e continua como reserva.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TPT_DIR', dirname( __DIR__ ) . '/teses' );
define( 'TPT_BASE', 'informativos/stj/jurisprudencia-em-teses' );
define( 'TPT_HUB', 'jurisprudencia-em-teses' ); // post_name do hub
if ( ! defined( 'TPT_MIN_HUB' ) ) {
	define( 'TPT_MIN_HUB', 3 );
}

add_action( 'init', function () {
	register_post_type(
		'tese_jt',
		array(
			'labels'       => array(
				'name'          => 'Jurisprudência em Teses',
				'singular_name' => 'Tema do Jurisprudência em Teses',
				'all_items'     => 'Todos',
				'edit_item'     => 'Editar',
			),
			'description'  => 'Jurisprudência em Teses do STJ comentada, por tema. O conteúdo vem de teses/*.json no plugin.',
			'public'       => true,
			'hierarchical' => false,
			'has_archive'  => false,
			'rewrite'      => false, // endereço pelas regras abaixo (o "informativo" é hierárquico e pegaria tudo)
			'query_var'    => 'tese_jt',
			'menu_icon'    => 'dashicons-book-alt',
			'show_in_rest' => false,
			'supports'     => array( 'title', 'editor', 'excerpt', 'custom-fields', 'author' ),
		)
	);
	add_rewrite_rule( '^' . TPT_BASE . '/?$', 'index.php?tese_jt=' . TPT_HUB, 'top' );
	add_rewrite_rule( '^' . TPT_BASE . '/([a-z0-9-]+)/?$', 'index.php?tese_jt=$matches[1]', 'top' );
}, 20 );

add_filter( 'post_type_link', function ( $link, $post ) {
	if ( 'tese_jt' !== $post->post_type ) {
		return $link;
	}
	return home_url( '/' . TPT_BASE . '/' . ( TPT_HUB === $post->post_name ? '' : $post->post_name . '/' ) );
}, 10, 2 );

function tpt_url_hub() {
	return home_url( '/' . TPT_BASE . '/' );
}
function tpt_dados( $id ) {
	$d = json_decode( (string) get_post_meta( $id, 'tpt_dados', true ), true );
	return is_array( $d ) ? $d : array();
}
function tpt_arquivos() {
	$a = glob( TPT_DIR . '/*.json' );
	return $a ? $a : array();
}
function tpt_pronto( $d ) {
	if ( empty( $d['slug'] ) || empty( $d['titulo'] ) || empty( $d['resumo'] ) || empty( $d['edicoes'] ) ) {
		return false;
	}
	foreach ( (array) $d['edicoes'] as $e ) {
		foreach ( (array) ( $e['teses'] ?? array() ) as $t ) {
			if ( empty( $t['comentario'] ) ) {
				return false; // tese sem comentário = cópia do STJ; a página não sai
			}
		}
	}
	return true;
}
function tpt_eh_hub( $id ) {
	return TPT_HUB === get_post_field( 'post_name', $id );
}
function tpt_temas() {
	static $c = null;
	if ( null === $c ) {
		// Sem post_name__not_in: o WP_Query não tem esse argumento, e o hub na lista fazia tpt_indexavel() recursar sem fim (erro 500).
		$c = array_values( array_filter( get_posts( array( 'post_type' => 'tese_jt', 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC' ) ), function ( $p ) {
			return TPT_HUB !== $p->post_name;
		} ) );
	}
	return $c;
}
function tpt_indexavel( $id ) {
	if ( tpt_eh_hub( $id ) ) {
		$n = 0;
		foreach ( tpt_temas() as $p ) {
			$n += tpt_indexavel( $p->ID ) ? 1 : 0;
		}
		return $n >= TPT_MIN_HUB;
	}
	$d = tpt_dados( $id );
	return tpt_pronto( $d ) && ! empty( $d['indexar'] );
}

/* Sincronização teses/*.json → posts. O hub é um post a mais, criado aqui. */
add_action( 'init', function () {
	$s = TPI_VERSION;
	foreach ( tpt_arquivos() as $f ) {
		$s .= '|' . basename( $f ) . ':' . filesize( $f ) . ':' . filemtime( $f );
	}
	$sig = md5( $s );
	if ( get_option( 'tpt_sync_assinatura' ) === $sig || get_transient( 'tpt_sync_trava' ) ) {
		return;
	}
	set_transient( 'tpt_sync_trava', 1, 60 );
	$vistos = array( TPT_HUB );
	$fila   = array( array( TPT_HUB, 'Jurisprudência em Teses do STJ comentada', 'As teses do STJ explicadas por tema, com o texto oficial, se ainda valem e os julgados de origem.', null ) );
	foreach ( tpt_arquivos() as $f ) {
		$d = json_decode( (string) file_get_contents( $f ), true );
		if ( is_array( $d ) && tpt_pronto( $d ) ) {
			$fila[] = array( sanitize_title( $d['slug'] ), $d['titulo'], wp_strip_all_tags( (string) $d['resumo'] ), $d );
		}
	}
	foreach ( $fila as $x ) {
		list( $slug, $titulo, $texto, $d ) = $x;
		$vistos[] = $slug;
		$json     = null === $d ? '{}' : wp_json_encode( $d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$hash     = md5( $titulo . $json );
		$q        = get_posts( array( 'post_type' => 'tese_jt', 'post_status' => array( 'publish', 'draft' ), 'name' => $slug, 'numberposts' => 1 ) );
		$p        = $q ? $q[0] : null;
		if ( $p && 'publish' === $p->post_status && get_post_meta( $p->ID, 'tpt_hash', true ) === $hash ) {
			continue;
		}
		$post = array(
			'post_type'    => 'tese_jt',
			'post_status'  => 'publish',
			'post_title'   => $titulo,
			'post_name'    => $slug,
			'post_excerpt' => $texto,
			'post_content' => $texto, // só para a busca do WP e o Rank Math; a página é montada do JSON
			'post_author'  => 1,
		);
		if ( $p ) {
			$post['ID'] = $p->ID;
		}
		$id = wp_insert_post( wp_slash( $post ), true );
		if ( is_wp_error( $id ) ) {
			continue;
		}
		update_post_meta( $id, 'tpt_dados', wp_slash( $json ) );
		update_post_meta( $id, 'tpt_hash', $hash );
	}
	foreach ( get_posts( array( 'post_type' => 'tese_jt', 'post_status' => 'publish', 'numberposts' => -1 ) ) as $p ) {
		if ( ! in_array( $p->post_name, $vistos, true ) ) {
			wp_update_post( array( 'ID' => $p->ID, 'post_status' => 'draft' ) ); // arquivo apagado: sai do ar, nunca é excluído
		}
	}
	update_option( 'tpt_sync_assinatura', $sig, false );
	delete_transient( 'tpt_mapas' );
	delete_transient( 'tpt_indice_app' );
	delete_transient( 'tpt_sync_trava' );
	if ( get_option( 'tpt_rewrite_versao' ) !== TPI_VERSION ) {
		flush_rewrite_rules( false );
		update_option( 'tpt_rewrite_versao', TPI_VERSION, true );
	}
}, 30 );

/* Mapas para as ligações automáticas: processo → [página, edição, tese] e "disc#tema" do caderno → páginas. */
function tpt_chave_processo( $p ) {
	if ( ! preg_match( '/\b(EAREsp|AREsp|EREsp|REsp|RHC|HC|RMS|MS|Rcl|CC|Pet|APn|AI|Inq|RE|ARE)\s*n?[º°o.]*\s*(\d{1,3}(?:\.\d{3})+|\d{3,7})/u', (string) $p, $m ) ) {
		return '';
	}
	return strtoupper( $m[1] ) . str_replace( '.', '', $m[2] );
}
function tpt_mapas() {
	static $m = null;
	if ( null !== $m ) {
		return $m;
	}
	$k = 'tpt_mapas';
	$c = get_transient( $k );
	if ( is_array( $c ) ) {
		return $m = $c;
	}
	$m = array( 'proc' => array(), 'cad' => array(), 'ed' => array() );
	foreach ( tpt_temas() as $p ) {
		if ( ! tpt_indexavel( $p->ID ) ) {
			continue; // piloto ou tema em revisão: sem bloco no caderno e sem selo no julgado até ir ao Google
		}
		$d = tpt_dados( $p->ID );
		$u = get_permalink( $p );
		foreach ( (array) ( $d['cadernos'] ?? array() ) as $ref ) {
			$m['cad'][ (string) $ref ][] = array( 'u' => $u, 't' => (string) ( $d['tema'] ?? $p->post_title ), 'e' => wp_list_pluck( (array) $d['edicoes'], 'edicao' ) );
		}
		foreach ( (array) $d['edicoes'] as $e ) {
			$n                    = (int) ( $e['edicao'] ?? 0 );
			$m['ed'][ $n ]        = $u . '#edicao-' . $n;
			foreach ( (array) ( $e['teses'] ?? array() ) as $t ) {
				foreach ( (array) ( $t['acordaos'] ?? array() ) as $a ) {
					$ch = tpt_chave_processo( $a['proc'] ?? '' );
					if ( $ch && ! isset( $m['proc'][ $ch ] ) ) {
						$m['proc'][ $ch ] = array( 'u' => $u . '#tese-' . $n . '-' . (int) $t['n'], 'e' => $n, 't' => (int) $t['n'], 'tema' => (string) ( $d['tema'] ?? '' ) );
					}
				}
			}
		}
	}
	set_transient( $k, $m, DAY_IN_SECONDS );
	return $m;
}
/* Selo do julgado comentado (chamado por tpi_selo_teses): pela edição marcada no post ou pelo processo. */
function tpt_selo_julgado( $id, $edicao = 0 ) {
	$m = tpt_mapas();
	if ( $edicao && isset( $m['ed'][ $edicao ] ) ) {
		return array( 'u' => $m['ed'][ $edicao ], 'e' => $edicao, 't' => 0, 'tema' => '' );
	}
	$trib = tpi_meta( $id, 'tp_tribunal' ) ?: tpi_meta( wp_get_post_parent_id( $id ), 'tp_tribunal' );
	if ( 'STJ' !== strtoupper( (string) $trib ) ) {
		return null; // HC 123.456 do STF não é o HC 123.456 do STJ
	}
	$ch = tpt_chave_processo( tpi_meta( $id, 'tp_processo' ) );
	return ( $ch && isset( $m['proc'][ $ch ] ) ) ? $m['proc'][ $ch ] : null;
}
/* Bloco no tema do caderno (chamado por includes/cadernos.php). */
function tpt_bloco_caderno( $ref, $hb ) {
	$lista = tpt_mapas()['cad'][ $ref ] ?? array();
	if ( ! $lista ) {
		return '';
	}
	$h = '<section class="tpc-bloco"><' . $hb . '>Jurisprudência em Teses <span class="tpc-tag">STJ comentado</span></' . $hb . '><ul class="tpc-juris">';
	foreach ( $lista as $x ) {
		$h .= '<li><span class="tpc-juris__quem">STJ · ' . esc_html( 1 === count( $x['e'] ) ? 'Edição ' . $x['e'][0] : 'Edições ' . implode( ', ', $x['e'] ) ) . '</span><a href="' . esc_url( $x['u'] ) . '">' . esc_html( $x['t'] ) . ': as teses do STJ explicadas</a></li>';
	}
	return $h . '</ul></section>';
}

/* O hub de teses já vai ao Google? (3 temas indexáveis; antes disso, o piloto fica fora das vitrines.) */
function tpt_hub_no_ar() {
	$q = get_posts( array( 'post_type' => 'tese_jt', 'post_status' => 'publish', 'name' => TPT_HUB, 'numberposts' => 1 ) );
	return $q && tpt_indexavel( $q[0]->ID );
}

/* Ponte no hub /informativos/stj/. */
function tpt_ponte_stj() {
	if ( ! tpt_hub_no_ar() ) {
		return '';
	}
	return '<section class="tpi-hub tpi-hubt-jt" aria-labelledby="tpi-hubt-jt-titulo"><h2 id="tpi-hubt-jt-titulo">Jurisprudência em Teses comentada</h2><p>As teses que o STJ reúne por assunto, explicadas uma a uma, com o aviso de quando uma delas foi superada: <a href="' . esc_url( tpt_url_hub() ) . '">ver os temas do Jurisprudência em Teses</a>.</p></section>';
}

/* Bloco no hub /informativos/ (decisão do Jonatan, 30/12/2026: sem hub novo de "Jurisprudência"; a página de informativos
 * e a do STJ ganham o bloco, e o menu "Jurisprudência" abre com "Visão geral"). Lista os temas indexáveis: link interno direto. */
function tpt_bloco_hub_informativos() {
	if ( ! tpt_hub_no_ar() ) {
		return '';
	}
	$li = '';
	foreach ( tpt_temas() as $p ) {
		if ( tpt_indexavel( $p->ID ) ) {
			$d   = tpt_dados( $p->ID );
			$li .= '<li><a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( $d['tema'] ?? $p->post_title ) . '</a></li>';
		}
	}
	return '<h2 id="tpi-guia-teses">Jurisprudência em Teses comentada</h2><p>Além dos informativos, o STJ reúne no <strong>Jurisprudência em Teses</strong> os entendimentos sobre um mesmo assunto. Aqui, cada tema tem as teses explicadas uma a uma, com o aviso de quando uma delas foi superada ou está em discussão: <a href="' . esc_url( tpt_url_hub() ) . '">ver todos os temas</a>.</p><ul>' . $li . '</ul>';
}

/* ---- App (pedido do Jonatan, 30/12/2026: "link pra jurisprudência em teses comentada nas questões do app") ----
 * GET tp/v1/teses-indice: {"v":1,"items":{"stj-jt-260-04":"<url da página>#tese-260-4", ...}} só de tema indexável.
 * A chave é o id da tese na coleta oficial (/mnt/project-files/juris/stj-teses.json), o mesmo que o app guarda nas
 * questões feitas do Jurisprudência em Teses. O app abre a URL com ?tp_embed=1&t=<edição>-<tese>: só aquela tese,
 * sem cabeçalho e rodapé, fora do Google (mesmo desenho do tema do caderno e do julgado comentado). */
function tpt_chave_app( $edicao, $tese ) {
	return sprintf( 'stj-jt-%03d-%02d', (int) $edicao, (int) $tese );
}
function tpt_indice_app() {
	$c = get_transient( 'tpt_indice_app' );
	if ( is_array( $c ) ) {
		return $c;
	}
	$items = array();
	foreach ( tpt_temas() as $p ) {
		if ( ! tpt_indexavel( $p->ID ) ) {
			continue;
		}
		$u = get_permalink( $p );
		foreach ( (array) tpt_dados( $p->ID )['edicoes'] as $e ) {
			foreach ( (array) ( $e['teses'] ?? array() ) as $t ) {
				$items[ tpt_chave_app( $e['edicao'], $t['n'] ) ] = $u . '#tese-' . (int) $e['edicao'] . '-' . (int) $t['n'];
			}
		}
	}
	set_transient( 'tpt_indice_app', $items, DAY_IN_SECONDS );
	return $items;
}
add_action( 'rest_api_init', function () {
	register_rest_route( 'tp/v1', '/teses-indice', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true', // só temas publicados e indexáveis
		'callback'            => function () {
			$res = rest_ensure_response( array( 'v' => 1, 'items' => (object) tpt_indice_app() ) );
			$res->header( 'Cache-Control', 'public, max-age=3600' );
			$res->header( 'X-LiteSpeed-Cache-Control', 'no-cache' );
			$res->header( 'X-Robots-Tag', 'noindex' );
			return $res;
		},
	) );
} );
function tpt_eh_embed() {
	return is_singular( 'tese_jt' ) && isset( $_GET['tp_embed'] ) && '1' === $_GET['tp_embed'] && ! tpt_eh_hub( get_queried_object_id() );
}
/* "260-4" → [edição, tese] encontrados na página; null se não houver. */
function tpt_tese_pedida( $d ) {
	if ( ! isset( $_GET['t'] ) || ! preg_match( '/^(\d{1,4})-(\d{1,3})$/', (string) wp_unslash( $_GET['t'] ), $m ) ) {
		return null;
	}
	foreach ( (array) $d['edicoes'] as $e ) {
		if ( (int) $e['edicao'] !== (int) $m[1] ) {
			continue;
		}
		foreach ( (array) $e['teses'] as $t ) {
			if ( (int) $t['n'] === (int) $m[2] ) {
				return array( $e, $t );
			}
		}
	}
	return null;
}
function tpt_pagina_embed( $id ) {
	$d  = tpt_dados( $id );
	$et = tpt_tese_pedida( $d );
	if ( ! $et ) {
		return tpt_pagina( $id ); // sem tese pedida: a página inteira, no modo embutido
	}
	list( $e, $t ) = $et;
	$h  = '<div class="tpl-artigo tpt tpt-embed"><p class="tpl-kicker">Jurisprudência em Teses comentada</p>';
	$h .= '<h1 class="tpl-h1">' . esc_html( (string) ( $d['tema'] ?? '' ) ) . ': edição ' . (int) $e['edicao'] . ', tese ' . (int) $t['n'] . '</h1>';
	$h .= tpt_tese_html( $e, $t );
	$h .= '<p class="tpn-volta"><a href="' . esc_url( get_permalink( $id ) . '#tese-' . (int) $e['edicao'] . '-' . (int) $t['n'] ) . '">Ver todas as teses de ' . esc_html( (string) ( $d['tema'] ?? '' ) ) . ' no site</a></p>';
	$h  = function_exists( 'tplj_linkar' ) ? tplj_linkar( $h ) : $h;
	if ( function_exists( 'tpla_linkar' ) ) {
		$ctx = tpla_ctx();
		$h   = tpla_linkar( $h, $ctx );
	}
	return $h . '</div>';
}
add_action( 'template_redirect', function () {
	if ( tpt_eh_embed() && ! headers_sent() ) {
		header( 'X-Robots-Tag: noindex, follow', true );
	}
}, 5 );
add_filter( 'rank_math/frontend/canonical', function ( $c ) {
	return tpt_eh_embed() ? get_permalink( get_queried_object_id() ) : $c;
} );
add_action( 'wp', function () {
	if ( tpt_eh_embed() ) {
		add_filter( 'show_admin_bar', '__return_false' );
	}
} );
add_action( 'wp_head', function () {
	if ( ! tpt_eh_embed() ) {
		return;
	}
	echo '<base target="_blank">' . "\n";
	echo '<style id="tpt-embed">body.tp-embed header.wp-block-template-part,body.tp-embed footer.wp-block-template-part,body.tp-embed .wp-block-post-title,body.tp-embed .tpv-cta,#wpadminbar{display:none!important}html{margin-top:0!important}body.tp-embed main{margin-top:0!important;padding-top:16px!important}</style>' . "\n";
}, 1 );

/* Robots e sitemap. */
function tpt_nao_indexa() {
	return is_singular( 'tese_jt' ) && ( tpt_eh_embed() || ! tpt_indexavel( get_queried_object_id() ) );
}
add_filter( 'rank_math/frontend/robots', function ( $r ) {
	if ( tpt_nao_indexa() ) {
		$r['index']  = 'noindex';
		$r['follow'] = 'follow';
	}
	return $r;
} );
add_filter( 'wp_robots', function ( $r ) {
	if ( tpt_nao_indexa() ) {
		unset( $r['index'] );
		$r['noindex'] = true;
		$r['follow']  = true;
	}
	return $r;
} );
add_action( 'init', function () {
	$o = get_option( 'rank-math-options-sitemap' );
	if ( ! is_array( $o ) || ( $o['pt_tese_jt_sitemap'] ?? '' ) === 'on' ) {
		return;
	}
	$o['pt_tese_jt_sitemap'] = 'on';
	update_option( 'rank-math-options-sitemap', $o );
	if ( class_exists( '\\RankMath\\Sitemap\\Cache' ) && method_exists( '\\RankMath\\Sitemap\\Cache', 'invalidate_storage' ) ) {
		\RankMath\Sitemap\Cache::invalidate_storage();
	}
}, 99 );
add_filter( 'rank_math/sitemap/exclude_post_type', function ( $excluir, $tipo ) {
	return 'tese_jt' === $tipo ? false : $excluir;
}, 10, 2 );
add_filter( 'rank_math/sitemap/entry', function ( $url, $tipo, $obj ) {
	if ( 'post' === $tipo && is_object( $obj ) && isset( $obj->post_type ) && 'tese_jt' === $obj->post_type && ! tpt_indexavel( $obj->ID ) ) {
		return false;
	}
	return $url;
}, 10, 3 );
add_filter( 'rank_math/frontend/description', function ( $desc ) {
	if ( ! is_singular( 'tese_jt' ) ) {
		return $desc;
	}
	$id = get_queried_object_id();
	return tpt_eh_hub( $id ) ? 'Jurisprudência em Teses do STJ comentada por tema: o texto oficial de cada tese, o que ela quer dizer, se ainda vale e os julgados de origem. Para concursos e prática.' : wp_strip_all_tags( (string) ( tpt_dados( $id )['resumo'] ?? '' ) );
} );

/* Schema: Article + Breadcrumb (Informativos > STJ > Jurisprudência em Teses > tema). */
add_action( 'wp_head', function () {
	if ( ! is_singular( 'tese_jt' ) || ! apply_filters( 'tpi_schema_ativo', true ) ) {
		return;
	}
	$id     = get_queried_object_id();
	$d      = tpt_dados( $id );
	$url    = get_permalink( $id );
	$a      = function_exists( 'tpi_autor' ) ? tpi_autor() : array( 'nome' => get_bloginfo( 'name' ), 'url' => home_url( '/' ) );
	$pessoa = array( '@type' => 'Person', 'name' => $a['nome'], 'url' => $a['url'] );
	$bc     = array( array( 'Informativos', home_url( '/informativos/' ) ), array( 'STJ', home_url( '/informativos/stj/' ) ), array( 'Jurisprudência em Teses', tpt_url_hub() ) );
	if ( ! tpt_eh_hub( $id ) ) {
		$bc[] = array( (string) ( $d['tema'] ?? get_the_title( $id ) ), $url );
	}
	$itens = array();
	foreach ( $bc as $i => $x ) {
		$itens[] = array( '@type' => 'ListItem', 'position' => $i + 1, 'name' => $x[0], 'item' => $x[1] );
	}
	$graph = array( array( '@type' => 'BreadcrumbList', 'itemListElement' => $itens ) );
	if ( ! tpt_eh_hub( $id ) ) {
		$art = array(
			'@type'               => 'Article',
			'@id'                 => $url . '#article',
			'headline'            => wp_strip_all_tags( get_the_title( $id ) ),
			'description'         => wp_strip_all_tags( (string) ( $d['resumo'] ?? '' ) ),
			'datePublished'       => get_post_time( 'c', true, $id ),
			'dateModified'        => get_post_modified_time( 'c', true, $id ),
			'author'              => $pessoa,
			'publisher'           => array( '@type' => 'Organization', 'name' => get_bloginfo( 'name' ), 'url' => home_url( '/' ) ),
			'mainEntityOfPage'    => $url,
			'inLanguage'          => 'pt-BR',
			'isAccessibleForFree' => true,
			'about'               => array( '@type' => 'Thing', 'name' => (string) ( $d['tema'] ?? '' ) . ' na jurisprudência do STJ' ),
		);
		if ( ! empty( $d['revisado_em'] ) ) {
			$art['lastReviewed'] = $d['revisado_em'];
			$art['reviewedBy']   = $pessoa;
		}
		$graph[] = $art;
	}
	echo '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@graph' => $graph ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n";
}, 30 );

/* ---- Página ---- */
function tpt_data_br( $iso ) {
	$t = strtotime( (string) $iso );
	return $t ? wp_date( 'd/m/Y', $t ) : '';
}
function tpt_md( $t ) {
	if ( function_exists( 'tpl_md' ) ) {
		$h = tpl_md( (string) $t );
	} else {
		$h = wpautop( esc_html( (string) $t ) );
	}
	return preg_replace( '/(?<![\w*])\*([^*\n]+)\*(?![\w*])/u', '<em>$1</em>', $h ); // *latim* em itálico
}
/* "Art. 186 do CPP." → link para o artigo comentado ou para a âncora na página da lei, como o "Leia na íntegra". */
function tpt_dispositivo( $txt ) {
	$txt = rtrim( trim( (string) $txt ), '.' );
	if ( function_exists( 'tpla_linkar' ) && function_exists( 'tpla_ctx' ) ) {
		$ctx = tpla_ctx();
		$com = tpla_linkar( esc_html( $txt ), $ctx );
		if ( $ctx['n'] ) {
			return $com;
		}
	}
	if ( function_exists( 'tpla_leis' ) && function_exists( 'tpl_ancora' ) && preg_match( '/^(Art\.\s*\d{1,3}(?:\.\d{3})?º?(?:-[A-Z])?)(?:,.*?)?,?\s+d[oa]\s+(.+)$/u', $txt, $m ) ) {
		foreach ( tpla_leis() as $l ) {
			if ( in_array( trim( $m[2] ), $l['n'], true ) ) {
				return '<a href="' . esc_url( $l['u'] . '#' . tpl_ancora( $m[1] ) ) . '">' . esc_html( $txt ) . '</a>';
			}
		}
	}
	return esc_html( $txt );
}

/* "JESUÍNO RISSATO (DESEMBARGADOR CONVOCADO DO TJDFT)" -> "Jesuíno Rissato (Desembargador Convocado do TJDFT)". */
function tpt_nome_proprio( $s ) {
	$s = mb_convert_case( mb_strtolower( (string) $s ), MB_CASE_TITLE );
	$s = preg_replace_callback( '/\b(Do|Da|Dos|Das|De|E)\b/u', function ( $m ) { return mb_strtolower( $m[1] ); }, $s );
	return preg_replace_callback( '/\b(Tj|Trf|Tjdft)(\w*)\b/u', function ( $m ) { return mb_strtoupper( $m[0] ); }, $s );
}

/* Acórdão em texto puro: a busca do SCON por link direto redireciona (302) e não é estável; o link oficial é o da edição. */
function tpt_link_acordao( $a ) {
	$proc = (string) ( $a['proc'] ?? '' );
	$meta = implode( ', ', array_filter( array( ! empty( $a['rel'] ) ? 'Rel. Min. ' . tpt_nome_proprio( $a['rel'] ) : '', ! empty( $a['orgao'] ) ? mb_convert_case( mb_strtolower( $a['orgao'] ), MB_CASE_TITLE ) : '', $a['pub'] ?? '' ) ) );
	return '<li><strong>' . esc_html( $proc ) . '</strong>' . ( $meta ? ', ' . esc_html( $meta ) : '' ) . '</li>';
}
/* Informativo citado: o comentado do site, se houver; senão, só o número. */
function tpt_informativo( $n ) {
	static $edicoes = null;
	if ( null === $edicoes ) {
		$edicoes = array();
		foreach ( get_posts( array( 'post_type' => 'informativo', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids', 'meta_query' => array( array( 'key' => 'tp_tipo', 'value' => 'periodico' ), array( 'key' => 'tp_tribunal', 'value' => 'STJ' ) ) ) ) as $pid ) {
			if ( function_exists( 'tpi_e_extra' ) && tpi_e_extra( $pid ) ) {
				continue;
			}
			$edicoes[ (int) tpi_meta( $pid, 'tp_numero' ) ] = get_permalink( $pid );
		}
	}
	$rot = 'Informativo ' . (int) $n . ' do STJ';
	return isset( $edicoes[ (int) $n ] ) ? '<a href="' . esc_url( $edicoes[ (int) $n ] ) . '">' . esc_html( $rot ) . '</a>' : esc_html( $rot );
}
function tpt_situacao( $t ) {
	$rot = array(
		'vigente'      => array( 'Vale', 'vigente' ),
		'superada'     => array( 'Superada', 'superada' ),
		'revista'      => array( 'Revista', 'revista' ),
		'em_discussao' => array( 'Em discussão', 'em_discussao' ),
	);
	$s = $rot[ $t['situacao'] ?? 'vigente' ] ?? $rot['vigente'];
	$h = '<p class="tpt-situacao tpi-situacao--' . esc_attr( $s[1] ) . '"><span class="tpt-chip">' . esc_html( $s[0] ) . '</span>';
	if ( ! empty( $t['alerta'] ) ) {
		$h .= ' <span class="tpt-alerta">' . esc_html( $t['alerta'] ) . '</span>';
	}
	return $h . '</p>';
}
function tpt_tese_html( $e, $t ) {
	$n   = (int) $e['edicao'];
	$id  = 'tese-' . $n . '-' . (int) $t['n'];
	$h   = '<article class="tpt-tese" id="' . esc_attr( $id ) . '"><h3>Tese ' . (int) $t['n'] . ( ! empty( $t['repetitivo'] ) ? ' <span class="tpt-tag">Tema ' . (int) $t['repetitivo'] . ' (repetitivo)</span>' : '' ) . '</h3>';
	$h  .= '<blockquote class="tpt-oficial"><p>' . esc_html( (string) $t['texto'] ) . '</p><footer>Texto oficial, edição ' . $n . '</footer></blockquote>';
	$h  .= tpt_situacao( $t );
	$h  .= '<div class="tpt-comentario">' . tpt_md( $t['comentario'] ) . '</div>';
	if ( ! empty( $t['pegadinha'] ) ) {
		$h .= '<p class="tpl-peg"><strong>Pegadinha:</strong> ' . esc_html( (string) $t['pegadinha'] ) . '</p>';
	}
	$ref = array();
	foreach ( (array) ( $t['dispositivos'] ?? array() ) as $x ) {
		$ref[] = tpt_dispositivo( $x );
	}
	foreach ( (array) ( $t['informativos'] ?? array() ) as $x ) {
		$ref[] = tpt_informativo( $x );
	}
	if ( $ref ) {
		$h .= '<p class="tpt-ref"><span>Veja também:</span> ' . implode( ' · ', $ref ) . '</p>';
	}
	if ( ! empty( $t['acordaos'] ) ) {
		$h .= '<details class="tpt-acordaos"><summary>Julgados de origem (' . count( $t['acordaos'] ) . ')</summary><ul>';
		foreach ( $t['acordaos'] as $a ) {
			$h .= tpt_link_acordao( $a );
		}
		$h .= '</ul>' . ( ! empty( $e['fonte'] ) ? '<p><a href="' . esc_url( $e['fonte'] ) . '#TEMA' . (int) $t['n'] . '" rel="nofollow noopener" target="_blank">Ver os julgados na página oficial do STJ</a></p>' : '' ) . '</details>';
	}
	return $h . '</article>';
}
/* 31/12/2026 (Jonatan: "lido no começo e no fim", regra em docs/lido.md): caixa de lido do tema, o mesmo registro do site
   (tp_records "informativo:<id do post>", tpi.js) no topo e no fim, sincronizadas. Chega vazia e o tpi.js monta. */
function tpt_caixa_lido( $id, $fim = false ) {
	return '<div class="tpi-lido' . ( $fim ? '' : ' tpi-lido--topo' ) . '" data-tpi-id="' . esc_attr( $id ) . '" data-tpi-tipo="teses" data-tpi-titulo="' . esc_attr( 'Jurisprudência em Teses: ' . (string) ( tpt_dados( $id )['tema'] ?? get_the_title( $id ) ) ) . '" data-tpi-url="' . esc_url( get_permalink( $id ) ) . '" data-tpi-montar hidden></div>';
}
function tpt_pagina( $id ) {
	$d = tpt_dados( $id );
	$h = '<div class="tpl-artigo tpt">' . tpt_caixa_lido( $id );
	if ( ! empty( $d['resumo'] ) ) {
		$h .= '<p class="tpn-resumo"><strong>Em resumo:</strong> ' . esc_html( (string) $d['resumo'] )
			. ( ! empty( $d['revisado_em'] ) ? ' <span class="tpn-resumo__data">(conferido em ' . esc_html( tpt_data_br( $d['revisado_em'] ) ) . ')</span>' : '' ) . '</p>';
	}
	if ( ! empty( $d['contexto'] ) ) {
		$h .= '<div class="tpl-lede">' . tpt_md( $d['contexto'] ) . '</div>';
	}
	// Sumário: edições e teses (âncoras estáveis para os links dos cadernos, dos julgados e do app).
	$h .= '<nav class="tpt-sumario" aria-label="Teses desta página"><ul>';
	foreach ( (array) $d['edicoes'] as $e ) {
		$n  = (int) $e['edicao'];
		$h .= '<li><a href="#edicao-' . $n . '">Edição ' . $n . ': ' . esc_html( (string) ( $e['titulo_oficial'] ?? '' ) ) . '</a> (' . count( (array) $e['teses'] ) . ' teses)</li>';
	}
	$h .= '</ul></nav>';
	foreach ( (array) $d['edicoes'] as $e ) {
		$n  = (int) $e['edicao'];
		$h .= '<section class="tpl-sec tpt-edicao" id="edicao-' . $n . '"><h2>Edição ' . $n . ': ' . esc_html( (string) ( $e['titulo_oficial'] ?? '' ) ) . '</h2>';
		$h .= '<p class="tpt-ficha">' . esc_html( (string) ( $e['ramo'] ?? '' ) ) . ' · julgados publicados até ' . esc_html( tpt_data_br( $e['julgados_ate'] ?? '' ) ) . ' · edição de ' . esc_html( tpt_data_br( $e['disponibilizada'] ?? '' ) );
		if ( ! empty( $e['fonte'] ) ) {
			$h .= ' · <a href="' . esc_url( $e['fonte'] ) . '" rel="nofollow noopener" target="_blank">página oficial no STJ</a>';
		}
		$h .= '</p>';
		foreach ( (array) $e['teses'] as $t ) {
			$h .= tpt_tese_html( $e, $t );
		}
		$h .= '</section>';
	}
	if ( ! empty( $d['memorizar'] ) ) {
		$h .= '<section class="tpl-sec tpl-mem"><h2>Para memorizar</h2><ul>';
		foreach ( (array) $d['memorizar'] as $m ) {
			$h .= '<li>' . esc_html( (string) $m ) . '</li>';
		}
		$h .= '</ul></section>';
	}
	// Caminho para a teoria: os temas do caderno.
	$cad = array();
	if ( function_exists( 'tpc_tema_por_ref' ) ) {
		foreach ( (array) ( $d['cadernos'] ?? array() ) as $ref ) {
			$tema = tpc_tema_por_ref( $ref );
			if ( $tema ) {
				$cad[] = '<a href="' . esc_url( get_permalink( $tema ) ) . '">' . esc_html( $tema->post_title ) . '</a>';
			}
		}
	}
	if ( $cad ) {
		$h .= '<p class="tpn-ponte"><strong>Teoria do assunto no caderno:</strong> ' . implode( ' · ', $cad ) . '</p>';
	}
	if ( ! empty( $d['revisado_em'] ) ) {
		$h .= '<p class="tpl-revisado">Teses conferidas com a página oficial do STJ e com julgados posteriores em ' . esc_html( tpt_data_br( $d['revisado_em'] ) ) . '. O texto oficial de cada tese é do STJ; o comentário é do Tchau Pobreza.</p>';
	}
	$h .= tpt_caixa_lido( $id, true );
	$h .= '<p class="tpn-volta"><a href="' . esc_url( tpt_url_hub() ) . '">Todos os temas do Jurisprudência em Teses</a> · <a href="' . esc_url( home_url( '/informativos/stj/' ) ) . '">Informativo STJ</a></p>';
	if ( function_exists( 'tpv_cta' ) ) {
		$h .= tpv_cta( 'Treine estas teses no app', 'No app, as teses do STJ viram questões com revisão no momento certo, junto com a lei seca e os informativos.', 'Abrir o app' );
	}
	$h = function_exists( 'tplj_linkar' ) ? tplj_linkar( $h ) : $h;
	if ( function_exists( 'tpla_linkar' ) ) {
		$ctx = tpla_ctx();
		$h   = tpla_linkar( $h, $ctx );
	}
	$h = function_exists( 'tpln_linkar' ) ? tpln_linkar( $h ) : $h;
	return $h . '</div>';
}
function tpt_hub() {
	$h  = '<div class="tpl-artigo tpt tpt-hub">';
	$h .= '<div class="tpl-lede"><p>O <strong>Jurisprudência em Teses</strong> é a publicação em que o STJ reúne, por assunto, os entendimentos repetidos das suas turmas e seções. Cada edição traz cerca de dez teses curtas, com os julgados que as sustentam. Desde 2013 são mais de 280 edições e 3.400 teses.</p>'
		. '<p>Aqui cada tema ganha uma página com o texto oficial de cada tese, o que ela quer dizer em palavras simples, se ainda vale (o compêndio guarda teses antigas e algumas foram superadas ou têm divergência no STF) e os julgados de origem. Séries do mesmo assunto (por exemplo, "Bem de família" I a VI) ficam juntas numa página só.</p></div>';
	$por = array();
	foreach ( tpt_temas() as $p ) {
		$d                                         = tpt_dados( $p->ID );
		$por[ (string) ( $d['disciplina'] ?? 'Outros' ) ][] = array( $p, $d );
	}
	ksort( $por );
	foreach ( $por as $disc => $itens ) {
		$h .= '<section class="tpl-sec"><h2>' . esc_html( $disc ) . '</h2><ul class="tpt-lista">';
		foreach ( $itens as $x ) {
			list( $p, $d ) = $x;
			$eds           = wp_list_pluck( (array) $d['edicoes'], 'edicao' );
			$nt            = 0;
			foreach ( (array) $d['edicoes'] as $e ) {
				$nt += count( (array) $e['teses'] );
			}
			$h .= '<li><a href="' . esc_url( get_permalink( $p ) ) . '"><strong>' . esc_html( (string) ( $d['tema'] ?? $p->post_title ) ) . '</strong></a> <span class="tpt-ficha">' . esc_html( ( 1 === count( $eds ) ? 'Edição ' : 'Edições ' ) . implode( ', ', $eds ) . ' · ' . $nt . ' teses' ) . '</span></li>';
		}
		$h .= '</ul></section>';
	}
	$h .= '<p class="tpn-volta"><a href="' . esc_url( home_url( '/informativos/stj/' ) ) . '">Informativo STJ comentado</a> · <a href="' . esc_url( home_url( '/como-estudar/como-estudar-jurisprudencia/' ) ) . '">Como estudar jurisprudência</a></p>';
	return $h . '</div>';
}
add_filter( 'the_content', function ( $content ) {
	if ( ! is_singular( 'tese_jt' ) || get_the_ID() !== get_queried_object_id() || ! in_the_loop() ) {
		return $content;
	}
	if ( tpt_eh_hub( get_the_ID() ) ) {
		return tpt_hub();
	}
	return tpt_eh_embed() ? tpt_pagina_embed( get_the_ID() ) : tpt_pagina( get_the_ID() );
}, 20 );
add_action( 'wp_enqueue_scripts', function () {
	if ( ! is_singular( 'tese_jt' ) ) {
		return;
	}
	wp_enqueue_style( 'tp-informativos', TPI_URL . 'assets/tpi.css', array(), TPI_VERSION );
	wp_enqueue_style( 'tp-lei-seca', TPI_URL . 'assets/tpl.css', array( 'tp-informativos' ), TPI_VERSION );
	wp_enqueue_style( 'tp-cadernos', TPI_URL . 'assets/tpc.css', array(), TPI_VERSION ); // gaveta dos links de artigo e julgado
	wp_enqueue_style( 'tp-teses', TPI_URL . 'assets/tpt.css', array( 'tp-lei-seca' ), TPI_VERSION );
	// 31/12/2026: tpi.js para o "Marcar como lido" do tema (topo e fim). O hub não tem lido.
	if ( ! tpt_eh_hub( get_queried_object_id() ) ) {
		$cfg = tpi_supabase();
		wp_enqueue_script( 'tp-informativos', TPI_URL . 'assets/tpi.js', array(), TPI_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_localize_script( 'tp-informativos', 'TPI', array( 'url' => untrailingslashit( $cfg['url'] ), 'key' => $cfg['key'], 'appUrl' => $cfg['appUrl'], 'google' => $cfg['google'] ?? '', 'signup' => ! empty( $cfg['signup'] ), 'rest' => esc_url_raw( rest_url() ) ) );
	}
	if ( function_exists( 'tpv_assets' ) ) {
		tpv_assets();
	}
}, 11 );
add_filter( 'body_class', function ( $c ) {
	if ( is_singular( 'tese_jt' ) ) {
		$c[] = 'tpl-pagina';
		$c[] = 'tpi-pagina';
		if ( tpt_eh_embed() ) {
			$c[] = 'tp-embed';
		}
	}
	return $c;
} );
add_action( 'init', function () {
	if ( ! function_exists( 'register_block_template' ) ) {
		return;
	}
	register_block_template(
		'tp-informativos//single-tese_jt',
		array(
			'title'       => 'Jurisprudência em Teses comentada',
			'description' => 'Teses do STJ por tema, com comentário.',
			'post_types'  => array( 'tese_jt' ),
			'content'     => '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->
<!-- wp:group {"tagName":"main","style":{"spacing":{"margin":{"top":"var:preset|spacing|50"}}},"layout":{"type":"constrained"}} -->
<main class="wp-block-group" style="margin-top:var(--wp--preset--spacing--50)">
<!-- wp:group {"align":"full","style":{"spacing":{"padding":{"top":"var:preset|spacing|40","bottom":"var:preset|spacing|60"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull" style="padding-top:var(--wp--preset--spacing--40);padding-bottom:var(--wp--preset--spacing--60)">
<!-- wp:post-title {"level":1,"align":"wide"} /-->
<!-- wp:post-content {"align":"full","layout":{"type":"constrained"}} /-->
</div>
<!-- /wp:group -->
</main>
<!-- /wp:group -->
<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->',
		)
	);
} );
