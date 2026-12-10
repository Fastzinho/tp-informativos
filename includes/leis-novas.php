<?php
/**
 * 0.61.0: Leis novas (/leis-novas/<lei-N-ano>/). Pedido do Jonatan em 10/12/2026: pegar a cauda longa das buscas por
 * normas federais recém-publicadas ("lei 15.438", "lei 15.438/2026 o que muda").
 *
 * Fonte única: leis-novas/<slug>.json neste plugin (formato e regra em leis-novas/LEIA-ME.md). Quem descobre a norma é
 * o vigia diário (ferramentas/leis-novas/vigia.py, workflow leis-novas.yml); quem escreve a página é a rotina descrita em
 * docs/rotinas/leis-novas.md. Só existe página para norma que passou no filtro de relevância e tem texto próprio:
 * o texto integral da lei NÃO é copiado (a página linka a fonte oficial), para não ser cópia do Planalto.
 *
 * Reaproveita os blocos da lei seca comentada (tpl_bloco, tpl.css), o mesmo modelo de página e o mesmo sitemap.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TPN_DIR', dirname( __DIR__ ) . '/leis-novas' );

add_action( 'init', function () {
	register_post_type(
		'lei_nova',
		array(
			'labels'       => array(
				'name'          => 'Leis novas',
				'singular_name' => 'Lei nova',
				'all_items'     => 'Todas',
				'edit_item'     => 'Editar',
			),
			'description'  => 'O que muda com cada norma federal nova relevante para concursos. O conteúdo vem de leis-novas/*.json no plugin.',
			'public'       => true,
			'hierarchical' => false,
			'has_archive'  => false,
			'rewrite'      => array( 'slug' => 'leis-novas', 'with_front' => false ),
			'menu_icon'    => 'dashicons-megaphone',
			'show_in_rest' => false,
			'supports'     => array( 'title', 'editor', 'excerpt', 'custom-fields', 'author' ),
		)
	);
}, 20 );

function tpn_dados( $id ) {
	$d = json_decode( (string) get_post_meta( $id, 'tpn_dados', true ), true );
	return is_array( $d ) ? $d : array();
}
function tpn_arquivos() {
	$a = glob( TPN_DIR . '/*.json' );
	return $a ? $a : array();
}
function tpn_pronta( $d ) {
	return ! empty( $d['slug'] ) && ! empty( $d['titulo'] ) && ! empty( $d['resumo'] ) && ! empty( $d['blocos'] );
}
function tpn_indexavel( $id ) {
	$d = tpn_dados( $id );
	return tpn_pronta( $d ) && ! ( isset( $d['indexar'] ) && false === $d['indexar'] );
}

/* Sincronização leis-novas/*.json → posts (mesmo modelo da lei seca: só muda quando o arquivo muda). */
add_action( 'init', function () {
	$s = TPI_VERSION;
	foreach ( tpn_arquivos() as $f ) {
		$s .= '|' . basename( $f ) . ':' . filesize( $f ) . ':' . filemtime( $f );
	}
	$sig = md5( $s );
	if ( get_option( 'tpn_sync_assinatura' ) === $sig || get_transient( 'tpn_sync_trava' ) ) {
		return;
	}
	set_transient( 'tpn_sync_trava', 1, 60 );
	$vistos = array();
	foreach ( tpn_arquivos() as $f ) {
		$d = json_decode( (string) file_get_contents( $f ), true );
		if ( ! is_array( $d ) || ! tpn_pronta( $d ) ) {
			continue;
		}
		$slug     = sanitize_title( $d['slug'] );
		$vistos[] = $slug;
		$json     = wp_json_encode( $d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$hash     = md5( $json );
		$q        = get_posts( array( 'post_type' => 'lei_nova', 'post_status' => array( 'publish', 'draft' ), 'name' => $slug, 'numberposts' => 1 ) );
		$p        = $q ? $q[0] : null;
		if ( $p && 'publish' === $p->post_status && get_post_meta( $p->ID, 'tpn_hash', true ) === $hash ) {
			continue;
		}
		$texto = wp_strip_all_tags( (string) $d['resumo'] );
		$post  = array(
			'post_type'    => 'lei_nova',
			'post_status'  => 'publish',
			'post_title'   => $d['titulo'],
			'post_name'    => $slug,
			'post_excerpt' => $texto,
			'post_content' => $texto, // só para a busca do WP e o Rank Math; a página é montada de tpn_dados
			'post_author'  => 1,
		);
		if ( $p ) {
			$post['ID'] = $p->ID; // a data de publicação da página não muda nas revisões
		}
		$id = wp_insert_post( wp_slash( $post ), true );
		if ( is_wp_error( $id ) ) {
			continue;
		}
		update_post_meta( $id, 'tpn_dados', wp_slash( $json ) );
		update_post_meta( $id, 'tpn_hash', $hash );
	}
	// Arquivo apagado: a página sai do ar (rascunho), nunca é excluída.
	foreach ( get_posts( array( 'post_type' => 'lei_nova', 'post_status' => 'publish', 'numberposts' => -1 ) ) as $p ) {
		if ( ! in_array( $p->post_name, $vistos, true ) ) {
			wp_update_post( array( 'ID' => $p->ID, 'post_status' => 'draft' ) );
		}
	}
	update_option( 'tpn_sync_assinatura', $sig, false );
	delete_transient( 'tpn_sync_trava' );
	if ( get_option( 'tpn_rewrite_versao' ) !== TPI_VERSION ) {
		flush_rewrite_rules( false );
		update_option( 'tpn_rewrite_versao', TPI_VERSION, true );
	}
}, 30 );

/* Robots e sitemap: página pronta vai ao Google; "indexar": false tira sem tirar do ar. */
function tpn_nao_indexa() {
	return is_singular( 'lei_nova' ) && ! tpn_indexavel( get_queried_object_id() );
}
add_filter( 'rank_math/frontend/robots', function ( $r ) {
	if ( tpn_nao_indexa() ) {
		$r['index']  = 'noindex';
		$r['follow'] = 'follow';
	}
	return $r;
} );
add_filter( 'wp_robots', function ( $r ) {
	if ( tpn_nao_indexa() ) {
		unset( $r['index'] );
		$r['noindex'] = true;
		$r['follow']  = true;
	}
	return $r;
} );
add_action( 'init', function () {
	$o = get_option( 'rank-math-options-sitemap' );
	if ( ! is_array( $o ) || ( $o['pt_lei_nova_sitemap'] ?? '' ) === 'on' ) {
		return;
	}
	$o['pt_lei_nova_sitemap'] = 'on';
	update_option( 'rank-math-options-sitemap', $o );
	if ( class_exists( '\\RankMath\\Sitemap\\Cache' ) && method_exists( '\\RankMath\\Sitemap\\Cache', 'invalidate_storage' ) ) {
		\RankMath\Sitemap\Cache::invalidate_storage();
	}
}, 99 );
add_filter( 'rank_math/sitemap/exclude_post_type', function ( $excluir, $tipo ) {
	return 'lei_nova' === $tipo ? false : $excluir;
}, 10, 2 );
add_filter( 'rank_math/sitemap/entry', function ( $url, $tipo, $obj ) {
	if ( 'post' === $tipo && is_object( $obj ) && isset( $obj->post_type ) && 'lei_nova' === $obj->post_type && ! tpn_indexavel( $obj->ID ) ) {
		return false;
	}
	return $url;
}, 10, 3 );
add_filter( 'rank_math/frontend/title', function ( $title ) {
	return is_singular( 'lei_nova' ) ? get_the_title( get_queried_object_id() ) : $title;
} );
add_filter( 'rank_math/frontend/description', function ( $desc ) {
	if ( '' !== (string) $desc || ! is_singular( 'lei_nova' ) ) {
		return $desc;
	}
	return wp_strip_all_tags( (string) ( tpn_dados( get_queried_object_id() )['resumo'] ?? '' ) );
} );

/* Schema: Article sobre a Legislation, com a data da norma e a revisão. */
add_action( 'wp_head', function () {
	if ( ! is_singular( 'lei_nova' ) || ! apply_filters( 'tpi_schema_ativo', true ) ) {
		return;
	}
	$id     = get_queried_object_id();
	$d      = tpn_dados( $id );
	$a      = function_exists( 'tpi_autor' ) ? tpi_autor() : array( 'nome' => get_bloginfo( 'name' ), 'url' => home_url( '/' ) );
	$pessoa = array( '@type' => 'Person', 'name' => $a['nome'], 'url' => $a['url'] );
	$url    = get_permalink( $id );
	$tipos  = array( 'LEI' => 'Lei ordinária', 'LCP' => 'Lei complementar', 'MPV' => 'Medida provisória', 'EMC' => 'Emenda constitucional' );
	$leg    = array_filter( array(
		'@type'                 => 'Legislation',
		'name'                  => $d['norma'] ?? '',
		'legislationIdentifier' => $d['slug'] ?? '',
		'legislationDate'       => $d['data'] ?? '',
		'legislationType'       => $tipos[ $d['tipo'] ?? '' ] ?? '',
		'legislationJurisdiction' => 'BR',
		'url'                   => $d['fonte'] ?? '',
	) );
	$page = array( '@type' => 'WebPage', '@id' => $url, 'url' => $url, 'name' => wp_strip_all_tags( get_the_title( $id ) ), 'inLanguage' => 'pt-BR' );
	if ( ! empty( $d['revisado_em'] ) ) {
		$page['reviewedBy']   = $pessoa;
		$page['lastReviewed'] = $d['revisado_em'];
	}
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
		'about'               => $leg,
		'inLanguage'          => 'pt-BR',
		'isAccessibleForFree' => true,
	);
	$hub = get_page_by_path( 'leis-novas' );
	$bc  = array( '@type' => 'BreadcrumbList', 'itemListElement' => array() );
	$it  = $hub ? array( array( 'Leis novas', get_permalink( $hub ) ) ) : array();
	$it[] = array( wp_strip_all_tags( get_the_title( $id ) ), $url );
	foreach ( $it as $i => $x ) {
		$bc['itemListElement'][] = array( '@type' => 'ListItem', 'position' => $i + 1, 'name' => $x[0], 'item' => $x[1] );
	}
	echo '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@graph' => array( $page, $art, $bc ) ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n";
}, 30 );

/* Página: ficha da norma, o comentário (blocos da lei seca), leis alteradas com link para o artigo no site e a fonte. */
function tpn_data_br( $iso ) {
	$t = strtotime( (string) $iso );
	return $t ? wp_date( 'd/m/Y', $t ) : '';
}
function tpn_link_alterada( $alt ) {
	$rot = (array) ( $alt['rotulos'] ?? array() );
	if ( empty( $alt['site'] ) || ! function_exists( 'tpl_post_por' ) ) {
		return esc_html( implode( ', ', $rot ) );
	}
	$lei = tpl_post_por( sanitize_title( $alt['site'] ), 0 );
	if ( ! $lei || 'publish' !== $lei->post_status ) {
		return esc_html( implode( ', ', $rot ) );
	}
	$out = array();
	foreach ( $rot as $r ) {
		$out[] = '<a href="' . esc_url( tpl_url_lei_art( $lei->ID, $r ) ) . '">' . esc_html( $r ) . '</a>';
	}
	return implode( ', ', $out );
}
function tpn_pagina( $id ) {
	$d    = tpn_dados( $id );
	$fich = array(
		'Norma'     => esc_html( $d['norma'] ?? '' ),
		'Ementa'    => esc_html( $d['ementa'] ?? '' ),
		'Vigência'  => esc_html( $d['vigencia'] ?? '' ),
		'Situação'  => esc_html( $d['situacao'] ?? '' ),
	);
	$h = '<div class="tpl-artigo tpn-lei">';
	$h .= '<dl class="tpn-ficha">';
	foreach ( $fich as $k => $v ) {
		if ( '' !== $v ) {
			$h .= '<dt>' . esc_html( $k ) . '</dt><dd>' . $v . '</dd>';
		}
	}
	if ( ! empty( $d['fonte'] ) ) {
		$h .= '<dt>Texto oficial</dt><dd><a href="' . esc_url( $d['fonte'] ) . '" rel="nofollow noopener" target="_blank">abrir a publicação oficial</a></dd>';
	}
	$h .= '</dl>';
	if ( function_exists( 'tpl_bloco' ) ) {
		foreach ( (array) ( $d['blocos'] ?? array() ) as $b ) {
			$h .= tpl_bloco( $b );
		}
	}
	if ( ! empty( $d['alteradas'] ) ) {
		$h .= '<section class="tpl-sec" id="leis-alteradas"><h2>Leis alteradas</h2><ul>';
		foreach ( (array) $d['alteradas'] as $alt ) {
			$h .= '<li><strong>' . esc_html( $alt['lei'] ?? '' ) . '</strong>: ' . esc_html( $alt['mudanca'] ?? '' ) . ( ! empty( $alt['rotulos'] ) ? ' (' . tpn_link_alterada( $alt ) . ')' : '' ) . '</li>';
		}
		$h .= '</ul></section>';
	}
	if ( ! empty( $d['revisado_em'] ) ) {
		$h .= '<p class="tpl-revisado">Conferido com o texto oficial em ' . esc_html( tpn_data_br( $d['revisado_em'] ) ) . '.</p>';
	}
	$hub = get_page_by_path( 'leis-novas' );
	if ( $hub ) {
		$h .= '<p class="tpn-volta"><a href="' . esc_url( get_permalink( $hub ) ) . '">Ver todas as leis novas</a></p>';
	}
	if ( function_exists( 'tpv_cta' ) ) {
		$h .= tpv_cta( 'Estude a lei seca no app', 'No app você grifa, anota, responde às questões de cada artigo e o Estudo inteligente marca as revisões.', 'Abrir o app' );
	}
	return $h . '</div>';
}
add_filter( 'the_content', function ( $content ) {
	if ( ! is_singular( 'lei_nova' ) || get_the_ID() !== get_queried_object_id() || ! in_the_loop() ) {
		return $content;
	}
	return tpn_pagina( get_the_ID() );
}, 20 );
add_action( 'wp_enqueue_scripts', function () {
	if ( ! is_singular( 'lei_nova' ) ) {
		return;
	}
	wp_enqueue_style( 'tp-informativos', TPI_URL . 'assets/tpi.css', array(), TPI_VERSION );
	wp_enqueue_style( 'tp-lei-seca', TPI_URL . 'assets/tpl.css', array( 'tp-informativos' ), TPI_VERSION );
	if ( function_exists( 'tpv_assets' ) ) {
		tpv_assets();
	}
}, 11 );
add_filter( 'body_class', function ( $c ) {
	if ( is_singular( 'lei_nova' ) ) {
		$c[] = 'tpl-pagina';
		$c[] = 'tpi-pagina';
	}
	return $c;
} );
add_action( 'init', function () {
	if ( ! function_exists( 'register_block_template' ) ) {
		return;
	}
	register_block_template(
		'tp-informativos//single-lei_nova',
		array(
			'title'       => 'Lei nova',
			'description' => 'O que muda com cada norma federal nova.',
			'post_types'  => array( 'lei_nova' ),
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

/* Hub /leis-novas/ (página com o shortcode, criada uma vez) e bloco "Leis novas" na vitrine /lei-seca/. */
function tpn_recentes( $n = -1 ) {
	return get_posts( array( 'post_type' => 'lei_nova', 'post_status' => 'publish', 'numberposts' => $n, 'orderby' => 'date', 'order' => 'DESC' ) );
}
function tpn_lista( $posts ) {
	$h = '<ul class="tpn-lista">';
	foreach ( $posts as $p ) {
		$d  = tpn_dados( $p->ID );
		$h .= '<li><a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( get_the_title( $p ) ) . '</a>'
			. ( ! empty( $d['data'] ) ? ' <span class="tpn-data">' . esc_html( tpn_data_br( $d['data'] ) ) . '</span>' : '' ) . '</li>';
	}
	return $h . '</ul>';
}
add_shortcode( 'tp_leis_novas', function () {
	wp_enqueue_style( 'tp-informativos', TPI_URL . 'assets/tpi.css', array(), TPI_VERSION );
	wp_enqueue_style( 'tp-lei-seca', TPI_URL . 'assets/tpl.css', array( 'tp-informativos' ), TPI_VERSION );
	$p = tpn_recentes();
	$h = '<div class="tpn-hub">';
	$h .= $p ? tpn_lista( $p ) : '<p>As primeiras leis entram em breve.</p>';
	if ( function_exists( 'tpv_cta' ) ) {
		$h .= tpv_cta( 'Estude a lei seca no app', 'No app você grifa, anota, responde às questões de cada artigo e o Estudo inteligente marca as revisões.', 'Abrir o app' );
	}
	return $h . '</div>';
} );
add_action( 'init', function () {
	if ( get_option( 'tpn_hub_criado' ) || ! tpn_arquivos() ) {
		return;
	}
	if ( ! get_page_by_path( 'leis-novas' ) ) {
		wp_insert_post( array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'Leis novas: o que muda para concursos',
			'post_name'    => 'leis-novas',
			'post_content' => "<!-- wp:paragraph -->\n<p>As normas federais novas que mexem em matéria cobrada em concursos, explicadas em linguagem simples: o que mudou, desde quando vale e como pode cair na prova.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:shortcode -->\n[tp_leis_novas]\n<!-- /wp:shortcode -->",
			'post_author'  => 1,
		) );
	}
	update_option( 'tpn_hub_criado', 1, false );
}, 40 );
