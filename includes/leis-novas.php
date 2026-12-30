<?php
/**
 * 0.61.0: normas federais novas comentadas. Pedido do Jonatan em 10/12/2026: pegar a cauda longa das buscas por
 * normas federais recém-publicadas ("lei 15.438", "lei 15.438/2026 o que muda").
 * 0.62.0 (Jonatan, 10/12/2026): o endereço não diz "nova" (a norma envelhece): /lei-seca/lei-15438-2026/, ao lado das
 * outras leis; /leis-novas/... redireciona (301). Texto integral copiado por script; card igual ao das leis na vitrine.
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
			'rewrite'      => false, // endereço /lei-seca/<slug>/ pela regra abaixo (o lei_seca é hierárquico e pegaria tudo)
			'query_var'    => 'lei_nova',
			'menu_icon'    => 'dashicons-megaphone',
			'show_in_rest' => false,
			'supports'     => array( 'title', 'editor', 'excerpt', 'custom-fields', 'author' ),
		)
	);
	add_rewrite_rule( '^lei-seca/((?:lei|lc|mp|ec)-[0-9]+-[0-9]{4})/?$', 'index.php?lei_nova=$matches[1]', 'top' );
	// 0.64.0 (Jonatan, 10/12/2026): uma página para a norma (texto integral) e outra para o comentário, como a lei seca.
	add_rewrite_rule( '^lei-seca/((?:lei|lc|mp|ec)-[0-9]+-[0-9]{4})/comentada/?$', 'index.php?lei_nova=$matches[1]&tpn_vista=comentada', 'top' );
	// 21/12/2026: a página "Novidades legislativas" é filha da página /lei-seca/; sem esta regra o lei_seca (hierárquico) a pegaria.
	add_rewrite_rule( '^lei-seca/novidades-legislativas/?$', 'index.php?pagename=lei-seca/novidades-legislativas', 'top' );
}, 20 );
add_filter( 'query_vars', function ( $v ) {
	$v[] = 'tpn_vista';
	return $v;
} );
/* Página do comentário (/lei-seca/<slug>/comentada/) ou página da norma (/lei-seca/<slug>/, texto integral). */
function tpn_comentada() {
	return is_singular( 'lei_nova' ) && 'comentada' === get_query_var( 'tpn_vista' );
}
function tpn_url_comentada( $p ) {
	return trailingslashit( get_permalink( $p ) ) . 'comentada/';
}
/* H1 e title: a norma ("Lei 15.438/2026: texto integral") e o comentário ("Lei 15.438/2026 comentada: <assunto>"). */
function tpn_titulo_vista( $id, $comentada ) {
	$d = tpn_dados( $id );
	$t = (string) get_post_field( 'post_title', $id ); // não get_the_title: o filtro the_title chama esta função (recursão)
	if ( ! $comentada ) {
		return tpn_curto( $d ) . ': texto integral';
	}
	$c = tpn_curto( $d );
	return 0 === strpos( $t, $c . ':' ) ? $c . ' comentada:' . substr( $t, strlen( $c ) + 1 ) : $t;
}
add_filter( 'post_type_link', function ( $link, $post ) {
	return 'lei_nova' === $post->post_type ? home_url( '/lei-seca/' . $post->post_name . '/' ) : $link;
}, 10, 2 );
/* 0.62.0: /leis-novas/<slug>/ (0.61.0) → /lei-seca/<slug>/ e /leis-novas/ → vitrine, com 301. */
add_action( 'template_redirect', function () {
	$path = trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' );
	if ( preg_match( '#^leis-novas/((?:lei|lc|mp|ec)-[0-9]+-[0-9]{4})$#', $path, $m ) ) {
		wp_safe_redirect( home_url( '/lei-seca/' . $m[1] . '/' ), 301 );
		exit;
	}
	if ( 'leis-novas' === $path ) {
		wp_safe_redirect( home_url( '/lei-seca/novidades-legislativas/' ), 301 );
		exit;
	}
	if ( is_singular( 'lei_nova' ) ) {
		$destino = tpn_destino_lei_seca( get_queried_object_id() );
		if ( '' !== $destino ) {
			wp_safe_redirect( $destino, 301 );
			exit;
		}
	}
}, 1 );
/* A página-hub /leis-novas/ criada na 0.61.0 sai do ar (a vitrine /lei-seca/ faz esse papel). Roda uma vez. */
add_action( 'init', function () {
	if ( get_option( 'tpn_hub_removido' ) ) {
		return;
	}
	$hub = get_page_by_path( 'leis-novas' );
	if ( $hub ) {
		wp_update_post( array( 'ID' => $hub->ID, 'post_status' => 'draft', 'post_name' => 'leis-novas-antiga' ) );
	}
	update_option( 'tpn_hub_removido', 1, false );
}, 41 );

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
	return tpn_pronta( $d ) && ! ( isset( $d['indexar'] ) && false === $d['indexar'] ) && ! tpn_destino_lei_seca( $id );
}
/* 0.63.0 (Jonatan, 10/12/2026): lei autônoma que virou lei seca completa (campo "lei_seca" = slug em lei-seca/)
   deixa de ter página própria: o endereço da norma redireciona (301) para a lei comentada artigo por artigo,
   para não haver duas páginas na mesma busca. Só redireciona quando a página da lei seca está publicada. */
function tpn_destino_lei_seca( $id ) {
	$d    = tpn_dados( $id );
	$slug = isset( $d['lei_seca'] ) ? sanitize_title( (string) $d['lei_seca'] ) : '';
	if ( '' === $slug ) {
		return '';
	}
	$q = get_posts( array( 'post_type' => 'lei_seca', 'post_parent' => 0, 'post_status' => 'publish', 'name' => $slug, 'numberposts' => 1 ) );
	return $q ? (string) get_permalink( $q[0] ) : '';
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
	delete_transient( 'tpl_busca' ); // a busca da vitrine /lei-seca/ inclui as leis novas
	delete_transient( 'tpn_indice_v2' ); // lista das Novidades legislativas do app
	delete_transient( 'tpn_sync_trava' );
	if ( get_option( 'tpn_rewrite_versao' ) !== TPI_VERSION ) {
		flush_rewrite_rules( false );
		update_option( 'tpn_rewrite_versao', TPI_VERSION, true );
	}
}, 30 );

/* Robots e sitemap: página pronta vai ao Google; "indexar": false tira sem tirar do ar. */
/* 0.71.0 (auditoria 11/12/2026): só a comentada vai ao Google. O texto integral é cópia do texto oficial (não ganha do
   Planalto) e disputava a mesma busca ("Lei 15.438/2026") com a comentada: fica no ar e linkado, com noindex,follow,
   como as normas só com texto. O sitemap passa a listar a comentada. */
function tpn_nao_indexa() {
	return is_singular( 'lei_nova' ) && ( ! tpn_comentada() || ! tpn_indexavel( get_queried_object_id() ) );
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
	if ( 'post' === $tipo && is_object( $obj ) && isset( $obj->post_type ) && 'lei_nova' === $obj->post_type && is_array( $url ) ) {
		$url['loc'] = tpn_url_comentada( $obj ); // 0.71.0: a comentada é a página indexável
	}
	return $url;
}, 10, 3 );
add_filter( 'rank_math/frontend/title', function ( $title ) {
	return is_singular( 'lei_nova' ) ? tpn_titulo_vista( get_queried_object_id(), tpn_comentada() ) : $title;
} );
add_filter( 'rank_math/frontend/description', function ( $desc ) {
	if ( ! is_singular( 'lei_nova' ) ) {
		return $desc;
	}
	$d = tpn_dados( get_queried_object_id() );
	if ( tpn_comentada() ) {
		return wp_strip_all_tags( (string) ( $d['resumo'] ?? '' ) );
	}
	return wp_html_excerpt( 'Texto integral da ' . tpn_curto( $d ) . '. ' . (string) ( $d['ementa'] ?? '' ), 300, '...' );
} );
add_filter( 'rank_math/frontend/canonical', function ( $c ) {
	return tpn_comentada() ? tpn_url_comentada( get_queried_object_id() ) : $c;
} );
add_filter( 'the_title', function ( $t, $id = 0 ) {
	if ( is_singular( 'lei_nova' ) && (int) $id === get_queried_object_id() && ! is_admin() ) {
		return tpn_titulo_vista( $id, tpn_comentada() );
	}
	return $t;
}, 10, 2 );
add_filter( 'document_title_parts', function ( $p ) {
	if ( is_singular( 'lei_nova' ) ) {
		$p['title'] = tpn_titulo_vista( get_queried_object_id(), tpn_comentada() );
	}
	return $p;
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
	$url    = tpn_comentada() ? tpn_url_comentada( $id ) : get_permalink( $id );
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
	$page = array( '@type' => 'WebPage', '@id' => $url, 'url' => $url, 'name' => wp_strip_all_tags( tpn_titulo_vista( $id, tpn_comentada() ) ), 'inLanguage' => 'pt-BR' );
	if ( ! tpn_comentada() ) {
		// Página da norma: o texto é a própria Legislation; o Article (comentário) fica na página /comentada/.
		$page['about'] = $leg;
	}
	if ( ! empty( $d['revisado_em'] ) ) {
		$page['reviewedBy']   = $pessoa;
		$page['lastReviewed'] = $d['revisado_em'];
	}
	$art = array(
		'@type'               => 'Article',
		'@id'                 => $url . '#article',
		'headline'            => wp_strip_all_tags( tpn_titulo_vista( $id, tpn_comentada() ) ),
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
	$hub = get_page_by_path( 'lei-seca' );
	$bc  = array( '@type' => 'BreadcrumbList', 'itemListElement' => array() );
	$it  = $hub ? array( array( 'Lei seca', get_permalink( $hub ) ) ) : array();
	$it[] = array( tpn_curto( $d ), get_permalink( $id ) );
	if ( tpn_comentada() ) {
		$it[] = array( 'Comentada', $url );
	}
	foreach ( $it as $i => $x ) {
		$bc['itemListElement'][] = array( '@type' => 'ListItem', 'position' => $i + 1, 'name' => $x[0], 'item' => $x[1] );
	}
	$graph = tpn_comentada() ? array( $page, $art, $bc ) : array( $page, $bc );
	echo '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@graph' => $graph ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n";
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
function tpn_texto_html( $d ) {
	$h      = '';
	$ementa = trim( (string) ( $d['ementa'] ?? '' ) );
	foreach ( (array) ( $d['texto'] ?? array() ) as $par ) {
		$t   = (string) ( $par['t'] ?? '' );
		$htm = ( '' !== $ementa && trim( $t ) === $ementa ) ? tpn_ementa_html( $d ) : esc_html( $t );
		$h  .= '<p' . ( ! empty( $par['cit'] ) ? ' class="tpn-cit"' : ( preg_match( '/^Art\.\s/u', $t ) ? ' class="tpn-art"' : '' ) ) . '>' . $htm . '</p>';
	}
	return $h;
}
/* 21/12/2026 (Jonatan: "oportunidade de link interno pra lei que está alterando"): na ementa ("Altera a Lei nº 9.605,
   de 12 de fevereiro de 1998 (Lei dos Crimes Ambientais)..."), a 1ª menção de cada lei alterada que tem página publicada
   na lei seca vira link para ela. Por script, a partir do campo "alteradas" (site): procura o nome entre parênteses,
   o título da página da lei ou o número ("nº 9.605"). Lei sem página fica em texto. Volta o HTML já escapado. */
function tpn_ementa_html( $d ) {
	$ementa = (string) ( $d['ementa'] ?? '' );
	$h      = esc_html( $ementa );
	if ( '' === $ementa || empty( $d['alteradas'] ) || ! function_exists( 'tpl_post_por' ) ) {
		return $h;
	}
	$marcas = array();
	foreach ( (array) $d['alteradas'] as $alt ) {
		$site = sanitize_title( (string) ( $alt['site'] ?? '' ) );
		$lei  = '' !== $site ? tpl_post_por( $site, 0 ) : null;
		if ( ! $lei || 'publish' !== $lei->post_status ) {
			continue;
		}
		$rot   = (string) ( $alt['lei'] ?? '' );
		$cands = array();
		foreach ( array( $rot, (string) $lei->post_title ) as $nome ) {
			$nome = trim( preg_replace( '/\s*[(:].*$/u', '', $nome ) );
			if ( mb_strlen( $nome ) >= 3 && ! preg_match( '/^Lei( Complementar)? [\d.]+/u', $nome ) ) {
				$cands[] = '/(?<![\pL\d])' . preg_quote( esc_html( $nome ), '/' ) . '(?![\pL\d])/u';
			}
		}
		if ( preg_match( '/(\d{1,3}(?:\.\d{3})+|\d{3,})\s*\/\s*\d{4}/u', $rot . ' ' . $lei->post_title, $m ) ) {
			$cands[] = '/(?<=n\x{00BA} |n\x{00BA}s |, e |, )' . preg_quote( $m[1], '/' ) . '(?![\d.])/u';
		}
		foreach ( $cands as $re ) {
			if ( preg_match( $re, $h, $mm, PREG_OFFSET_CAPTURE ) ) {
				$k            = "\x01" . count( $marcas ) . "\x01";
				$marcas[ $k ] = '<a href="' . esc_url( get_permalink( $lei ) ) . '">' . $mm[0][0] . '</a>';
				$h            = substr_replace( $h, $k, $mm[0][1], strlen( $mm[0][0] ) );
				break;
			}
		}
	}
	return strtr( $h, $marcas );
}
function tpn_alteradas_html( $d, $comentada = false ) {
	if ( empty( $d['alteradas'] ) ) {
		return '';
	}
	$h      = '<section class="tpl-sec" id="leis-alteradas"><h2>Leis alteradas</h2><ul>';
	$cartoes = '';
	foreach ( (array) $d['alteradas'] as $alt ) {
		$h .= '<li><strong>' . esc_html( $alt['lei'] ?? '' ) . '</strong>: ' . esc_html( $alt['mudanca'] ?? '' ) . ( ! empty( $alt['rotulos'] ) ? ' (' . tpn_link_alterada( $alt ) . ')' : '' ) . '</li>';
		if ( $comentada ) {
			$cartoes .= tpn_como_ficou( $d, $alt );
		}
	}
	$h .= '</ul>';
	if ( '' !== $cartoes ) {
		$h .= '<h3 class="tpn-ficou__h">Como ficou o texto</h3><p class="tpn-ficou__dica">A redação atual de cada artigo alterado, com o que esta norma mudou em destaque. Abra para conferir sem sair da página.</p>' . $cartoes;
	}
	return $h . '</section>';
}
/* 21/12/2026 (Jonatan: "na novidade legislativa comentada, um card com a lei seca também, pro usuário não precisar
   trocar de página"): cada artigo alterado aparece fechado (<details>) com a redação atual, lida do texto da lei seca
   do site (lei-seca/texto/<lei>.json, o mesmo do card do artigo). Os dispositivos cuja nota cita esta norma ganham
   destaque. Só o artigo, nunca a lei inteira (página leve e sem repetir a lei seca). Artigo que o texto ainda não tem
   (lei sem página, ou texto desatualizado) fica só com o link da lista acima. */
function tpn_como_ficou( $d, $alt ) {
	$site = sanitize_title( (string) ( $alt['site'] ?? '' ) );
	if ( '' === $site || empty( $alt['rotulos'] ) || ! function_exists( 'tpl_texto' ) || ! function_exists( 'tpl_post_por' ) ) {
		return '';
	}
	$lei = tpl_post_por( $site, 0 );
	if ( ! $lei || 'publish' !== $lei->post_status ) {
		return '';
	}
	$arts = array();
	foreach ( (array) ( tpl_texto( $site )['partes'] ?? array() ) as $pt ) {
		foreach ( (array) ( $pt['artigos'] ?? array() ) as $a ) {
			$arts[ tpl_rot_norm( $a['rotulo'] ?? '' ) ] = $a;
		}
	}
	$pre = array( 'LEI' => 'Lei', 'LCP' => 'Lei Complementar', 'MPV' => 'Medida Provisória', 'EMC' => 'Emenda Constitucional' );
	$num = preg_quote( (string) ( $d['numero'] ?? '' ), '/' );
	$re  = '' !== $num ? '/' . ( $pre[ $d['tipo'] ?? 'LEI' ] ?? 'Lei' ) . '\s+n[º°o]\s*' . $num . '(?![\d.])/iu' : '';
	$nome = preg_replace( '/\s*\(.*\)$/u', '', (string) ( $alt['lei'] ?? '' ) );
	$h    = '';
	foreach ( (array) $alt['rotulos'] as $r ) {
		$a = $arts[ tpl_rot_norm( $r ) ] ?? null;
		if ( ! $a || empty( $a['texto'] ) || ! empty( $a['revogado'] ) ) {
			continue;
		}
		$corpo = preg_replace( '/\sid="[^"]*"/', '', tpl_lei_html( $a['texto'] ) ); // os ids são da página da lei, não desta
		if ( '' !== $re ) {
			$corpo = preg_replace_callback(
				'/<p class="([^"]*)"([^>]*)>(.*?)<\/p>/su',
				function ( $m ) use ( $re ) {
					return preg_match( $re, wp_strip_all_tags( $m[3] ) ) ? '<p class="' . $m[1] . ' tpn-novo"' . $m[2] . '>' . $m[3] . '</p>' : $m[0];
				},
				$corpo
			);
			// Artigo longo (CF art. 37, CLT...): fica o caput e os dispositivos que esta norma mudou, com "[...]" nos saltos.
			// O artigo inteiro está a um clique, no link do fim do cartão.
			preg_match_all( '/<p class="[^"]*"[^>]*>.*?<\/p>/su', $corpo, $ps );
			$ps = $ps[0];
			if ( count( $ps ) > 12 && preg_grep( '/tpn-novo/', $ps ) ) {
				$enx  = '';
				$pulo = false;
				foreach ( $ps as $i => $p ) {
					if ( 0 === $i || false !== strpos( $p, 'tpn-novo' ) ) {
						$enx .= ( $pulo ? '<p class="tpl-d tpn-salto" aria-hidden="true">[...]</p>' : '' ) . $p;
						$pulo = false;
					} else {
						$pulo = true;
					}
				}
				$corpo = $enx . ( $pulo ? '<p class="tpl-d tpn-salto" aria-hidden="true">[...]</p>' : '' );
			}
		}
		$h .= '<details class="tpl-lei tpl-lei--dobra tpn-ficou"><summary>' . esc_html( $r . ' ' . ( preg_match( '/^(Constitui|Lei|Consolida)/u', $nome ) ? 'da ' : 'do ' ) . $nome ) . ( ! empty( $a['rubrica'] ) ? ' · ' . esc_html( $a['rubrica'] ) : '' ) . '</summary>'
			. $corpo
			. '<p class="tpn-ficou__ir"><a href="' . esc_url( tpl_url_lei_art( $lei->ID, $r ) ) . '">Ver o ' . esc_html( $r ) . ' na lei seca, com questões e julgados</a></p></details>';
	}
	return $h;
}
/* 0.70.0 (Jonatan, 10/12/2026): flashcards na página comentada, no mesmo formato dos informativos.
   Campo "flashcards": [{frente, verso}] no JSON da norma. Mesma marcação (.tpi-flashcards), mesmo botão
   "Adicionar ao app" (tpi.js grava em tp_records) e mesmo .txt do Anki, com escolha card a card.
   Baralho "<disciplina>::Legislação recente": o 1º nível casa com a disciplina do app (Estudo inteligente). */
function tpn_tag( $d ) {
	return strtolower( str_replace( array( ' ', '.', '/' ), array( '', '', '_' ), tpn_curto( $d ) ) ); // ec142_2026
}
function tpn_cards_app( $id ) {
	$d    = tpn_dados( $id );
	$out  = array();
	$deck = ( ! empty( $d['disciplina'] ) ? $d['disciplina'] . '::' : '' ) . 'Legislação recente';
	$rot  = tpn_curto( $d );
	foreach ( (array) ( $d['flashcards'] ?? array() ) as $c ) {
		$frente = tpi_limpa_card( $c['frente'] ?? '' );
		$verso  = tpi_limpa_card( $c['verso'] ?? '' );
		if ( '' === $frente || '' === $verso ) {
			continue;
		}
		$out[] = array(
			'id'     => 'card:' . tpi_uuid_card( $id, $frente ),
			'front'  => $frente,
			'back'   => false === strpos( $verso, $rot ) ? $verso . ' (' . $rot . ')' : $verso,
			'deck'   => $deck,
			'tags'   => array( tpn_tag( $d ) ),
			'source' => array( 'kind' => 'free', 'guid' => 'tpn:' . $id, 'title' => (string) get_post_field( 'post_title', $id ), 'label' => $rot ),
		);
	}
	return $out;
}
function tpn_flashcards_html( $id, $d ) {
	$cards = tpn_cards_app( $id );
	$n     = count( $cards );
	if ( ! $n ) {
		return '';
	}
	$h = '<section class="tpl-sec tpn-flashcards"><h2 id="flashcards-para-fixar">Flashcards para fixar</h2><div class="tpi-flashcards">';
	foreach ( (array) $d['flashcards'] as $c ) {
		if ( '' === tpi_limpa_card( $c['frente'] ?? '' ) || '' === tpi_limpa_card( $c['verso'] ?? '' ) ) {
			continue;
		}
		$h .= '<div class="tpi-flashcard"><p class="tpi-flashcard__frente">' . esc_html( tpi_limpa_card( $c['frente'] ) ) . '</p><p class="tpi-flashcard__verso">' . esc_html( tpi_limpa_card( $c['verso'] ) ) . '</p></div>';
	}
	$h  .= '</div>';
	$ids = implode( ',', wp_list_pluck( $cards, 'id' ) );
	$h  .= '<div class="tpi-app" data-tpi-cards="' . esc_url( rest_url( 'tp/v1/lei-nova-flashcards/' . $id ) ) . '" data-tpi-ids="' . esc_attr( $ids ) . '" data-tpi-n="' . $n . '" hidden>'
		. '<button type="button" class="tpi-btn tpi-app__botao">' . esc_html( 'Adicionar ' . ( 1 === $n ? 'este flashcard' : 'estes ' . $n . ' flashcards' ) . ' ao app' ) . '</button>'
		. '<p class="tpi-app__dica">Eles entram nos seus Flashcards do Tchau Pobreza e voltam na hora certa, sozinhos.</p>'
		. '<p class="tpi-app__estado" role="status"></p></div>';
	$h  .= '<p class="tpi-anki"><a class="tpi-btn tpi-btn--anki" href="' . esc_url( rest_url( 'tp/v1/lei-nova-anki/' . $id ) ) . '" download rel="nofollow"' . ( $n > 1 ? ' data-tpi-sel="' . $n . '"' : '' ) . '>Baixar estes flashcards para o Anki</a><span class="tpi-anki__dica">Arquivo .txt. No Anki, use Arquivo e depois Importar.</span></p>';
	return $h . '</section>';
}
add_action( 'rest_api_init', function () {
	$ok = function ( $id ) {
		return 'lei_nova' === get_post_type( $id ) && 'publish' === get_post_status( $id );
	};
	register_rest_route( 'tp/v1', '/lei-nova-flashcards/(?P<id>\d+)', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true',
		'callback'            => function ( WP_REST_Request $r ) use ( $ok ) {
			$id = (int) $r['id'];
			if ( ! $ok( $id ) ) {
				return new WP_Error( 'tpn_invalido', 'Conteúdo não encontrado.', array( 'status' => 404 ) );
			}
			$res = new WP_REST_Response( array( 'cards' => tpn_cards_app( $id ) ) );
			$res->header( 'Cache-Control', 'public, max-age=600' );
			$res->header( 'X-Robots-Tag', 'noindex' );
			return $res;
		},
	) );
	register_rest_route( 'tp/v1', '/lei-nova-anki/(?P<id>\d+)', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true',
		'callback'            => function ( WP_REST_Request $r ) use ( $ok ) {
			$id = (int) $r['id'];
			if ( ! $ok( $id ) ) {
				return new WP_Error( 'tpn_invalido', 'Conteúdo não encontrado.', array( 'status' => 404 ) );
			}
			$d      = tpn_dados( $id );
			$so     = preg_match( '/^\d+(,\d+)*$/', (string) $r['c'] ) ? array_flip( array_map( 'intval', explode( ',', $r['c'] ) ) ) : null;
			$linhas = array( '#separator:tab', '#html:false', '#deck:Tchau Pobreza::Legislação recente::' . tpn_curto( $d ), '#tags column:3' );
			foreach ( tpn_cards_app( $id ) as $i => $c ) {
				if ( null === $so || isset( $so[ $i ] ) ) {
					$linhas[] = $c['front'] . "\t" . $c['back'] . "\t" . $c['tags'][0];
				}
			}
			header( 'Content-Type: text/plain; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( 'flashcards-' . ( $d['slug'] ?? $id ) . '.txt' ) . '"' );
			header( 'X-Robots-Tag: noindex' );
			echo implode( "\n", $linhas ) . "\n";
			exit;
		},
	) );
} );
/* Novidades legislativas no app (Jonatan, 21/12/2026): página própria com lido/não lido, como a Jurisprudência.
   O app lê esta lista leve (vizinha de tp/v1/lei-seca-indice) e abre a comentada no painel com ?tp_embed=1;
   não guarda cópia, então a norma publicada pela rotina aparece no app no mesmo dia. Chave k = slug (estável). */
function tpn_indice() {
	$c = get_transient( 'tpn_indice_v2' );
	if ( is_array( $c ) ) {
		return $c;
	}
	$items = array();
	foreach ( tpn_recentes() as $p ) {
		$d = tpn_dados( $p->ID );
		if ( ! tpn_pronta( $d ) ) {
			continue;
		}
		$destino = tpn_destino_lei_seca( $p->ID );
		$titulo  = (string) get_post_field( 'post_title', $p->ID );
		$alt     = array();
		foreach ( (array) ( $d['alteradas'] ?? array() ) as $a ) {
			if ( ! empty( $a['lei'] ) ) {
				$alt[] = preg_replace( '/\s*\(.*\)$/u', '', (string) $a['lei'] );
			}
		}
		$items[] = array(
			'k' => sanitize_title( $d['slug'] ),
			// 28/12/2026: id do post = o lido do site (tp_records "informativo:<i>", card das Novidades e caixa da comentada).
			// O app junta com o lido dele (reviewPreferences/leisNovas): lido num lado vale como lido nos dois.
			'i' => (int) $p->ID,
			'n' => tpn_curto( $d ),
			't' => false !== strpos( $titulo, ': ' ) ? substr( $titulo, strpos( $titulo, ': ' ) + 2 ) : $titulo,
			'd' => (string) ( $d['data'] ?? '' ),
			'p' => (string) get_the_date( 'Y-m-d', $p ), // quando entrou no site: o "novo" do app conta daqui
			'r' => wp_strip_all_tags( (string) $d['resumo'] ),
			's' => (string) ( $d['disciplina'] ?? '' ),
			'a' => array_values( array_unique( $alt ) ),
			'u' => '' !== $destino ? $destino : tpn_url_comentada( $p ),
		);
	}
	set_transient( 'tpn_indice_v2', $items, DAY_IN_SECONDS );
	return $items;
}
add_action( 'rest_api_init', function () {
	register_rest_route( 'tp/v1', '/leis-novas-indice', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true', // só normas publicadas
		'callback'            => function () {
			$res = rest_ensure_response( array( 'v' => 1, 'items' => tpn_indice() ) );
			$res->header( 'Cache-Control', 'public, max-age=3600' );
			$res->header( 'X-LiteSpeed-Cache-Control', 'no-cache' );
			$res->header( 'X-Robots-Tag', 'noindex' );
			return $res;
		},
	) );
} );
/* 0.64.0 (Jonatan, 10/12/2026): como na lei seca, a norma tem duas páginas.
   /lei-seca/<slug>/            página da norma: ficha, texto integral (aberto) e link para a comentada.
   /lei-seca/<slug>/comentada/  página do comentário: o que muda, blocos, fixação, leis alteradas e link para o texto. */
function tpn_pagina( $id, $comentada = false ) {
	$d    = tpn_dados( $id );
	$fich = array(
		'Norma'     => esc_html( $d['norma'] ?? '' ),
		'Ementa'    => $comentada ? '' : tpn_ementa_html( $d ),
		'Vigência'  => esc_html( $d['vigencia'] ?? '' ),
		'Situação'  => esc_html( $d['situacao'] ?? '' ),
	);
	$h = '<div class="tpl-artigo tpn-lei">' . ( $comentada ? tpn_caixa_lido( $id ) : '' );
	// 21/12/2026 (Jonatan, GEO): resposta citável no topo da comentada, com a data da conferência. As IAs e o trecho
	// em destaque do Google puxam o parágrafo que responde sozinho logo no começo; antes o resumo só ia para a description.
	if ( $comentada && ! empty( $d['resumo'] ) ) {
		$h .= '<p class="tpn-resumo"><strong>Em resumo:</strong> ' . wp_kses_post( (string) $d['resumo'] )
			. ( ! empty( $d['revisado_em'] ) ? ' <span class="tpn-resumo__data">(conferido com o texto oficial em ' . esc_html( tpn_data_br( $d['revisado_em'] ) ) . ')</span>' : '' ) . '</p>';
	}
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
	if ( $comentada ) {
		if ( function_exists( 'tpl_bloco' ) ) {
			foreach ( (array) ( $d['blocos'] ?? array() ) as $b ) {
				$h .= tpl_bloco( $b );
			}
		}
		$h .= tpn_flashcards_html( $id, $d );
		$h .= tpn_alteradas_html( $d, true );
		if ( ! empty( $d['texto'] ) ) {
			$h .= '<p class="tpn-ponte"><a href="' . esc_url( get_permalink( $id ) . '#texto-integral' ) . '">Ler o texto integral da ' . esc_html( tpn_curto( $d ) ) . ' <span aria-hidden="true">→</span></a></p>';
		}
		if ( ! empty( $d['revisado_em'] ) ) {
			$h .= '<p class="tpl-revisado">Conferido com o texto oficial em ' . esc_html( tpn_data_br( $d['revisado_em'] ) ) . '.</p>';
		}
		$h .= tpn_caixa_lido( $id, true ); // 30/12/2026 (Jonatan): "Marcar como lido" também no fim, o mesmo registro do topo.
	} else {
		$h .= '<p class="tpn-ponte"><a href="' . esc_url( tpn_url_comentada( $id ) ) . '"><strong>' . esc_html( tpn_curto( $d ) ) . ' comentada:</strong> o que muda, desde quando vale, questão de fixação e flashcards <span aria-hidden="true">→</span></a></p>';
		if ( ! empty( $d['texto'] ) ) {
			$h .= '<section class="tpl-sec tpn-texto" id="texto-integral"><h2>Texto integral da ' . esc_html( tpn_curto( $d ) ) . '</h2>' . tpn_texto_html( $d )
				. ( ! empty( $d['fonte'] ) ? '<p class="tpn-fonte">Fonte: <a href="' . esc_url( $d['fonte'] ) . '" rel="nofollow noopener" target="_blank">publicação oficial</a>.</p>' : '' )
				. '</section>';
		}
		$h .= tpn_alteradas_html( $d );
	}
	$hub = get_page_by_path( 'lei-seca' );
	if ( $hub ) {
		$h .= '<p class="tpn-volta"><a href="' . esc_url( tpn_pagina_url() ) . '">Ver todas as novidades legislativas</a> · <a href="' . esc_url( get_permalink( $hub ) ) . '">Leis comentadas</a></p>';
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
	return tpn_pagina( get_the_ID(), tpn_comentada() );
}, 20 );
add_action( 'wp_enqueue_scripts', function () {
	if ( ! is_singular( 'lei_nova' ) ) {
		return;
	}
	wp_enqueue_style( 'tp-informativos', TPI_URL . 'assets/tpi.css', array(), TPI_VERSION );
	wp_enqueue_style( 'tp-lei-seca', TPI_URL . 'assets/tpl.css', array( 'tp-informativos' ), TPI_VERSION );
	// 0.70.0: tpi.js na comentada (flashcards). 21/12/2026: em toda comentada, pela caixa de lido do topo.
	if ( tpn_comentada() ) {
		$cfg = tpi_supabase();
		wp_enqueue_script( 'tp-informativos', TPI_URL . 'assets/tpi.js', array(), TPI_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_localize_script( 'tp-informativos', 'TPI', array( 'url' => untrailingslashit( $cfg['url'] ), 'key' => $cfg['key'], 'appUrl' => $cfg['appUrl'], 'google' => $cfg['google'] ?? '', 'signup' => ! empty( $cfg['signup'] ), 'rest' => esc_url_raw( rest_url() ) ) );
	}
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
			'title'       => 'Norma comentada',
			'description' => 'O que muda com cada norma federal nova, com o texto integral.',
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

/* Seção "Novidades legislativas" na vitrine /lei-seca/ (cards no formato das leis). */
/* Jonatan 16/12/2026: ordem pela data da NORMA (mais recente primeiro), não pela data de publicação do post
   (normas antigas publicadas depois embaralhavam a grade). Empate: número maior primeiro. */
function tpn_recentes( $n = -1 ) {
	$posts = get_posts( array( 'post_type' => 'lei_nova', 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'date', 'order' => 'DESC' ) );
	usort(
		$posts,
		function ( $a, $b ) {
			$da = tpn_dados( $a->ID );
			$db = tpn_dados( $b->ID );
			$c  = strcmp( (string) ( $db['data'] ?? '' ), (string) ( $da['data'] ?? '' ) );
			return 0 !== $c ? $c : ( (int) str_replace( '.', '', (string) ( $db['numero'] ?? '' ) ) <=> (int) str_replace( '.', '', (string) ( $da['numero'] ?? '' ) ) );
		}
	);
	return $n > 0 ? array_slice( $posts, 0, $n ) : $posts;
}
/* "Lei 15.438/2026", "LC 240/2026", "MP 1.405/2026", "EC 142/2026" */
function tpn_curto( $d ) {
	$pre = array( 'LEI' => 'Lei', 'LCP' => 'LC', 'MPV' => 'MP', 'EMC' => 'EC' );
	return ( $pre[ $d['tipo'] ?? 'LEI' ] ?? 'Lei' ) . ' ' . ( $d['numero'] ?? '' ) . '/' . substr( (string) ( $d['data'] ?? '' ), 0, 4 );
}
/* 0.62.0: card no mesmo formato dos cards das leis da vitrine (tpv-card), para a página da lei seca ficar coerente. */
function tpn_card( $p ) {
	$d      = tpn_dados( $p->ID );
	$selo   = array( 'LEI' => 'Lei', 'LCP' => 'Lei complementar', 'MPV' => 'Medida provisória', 'EMC' => 'Emenda à CF' ); // selo curto: "Emenda constitucional" era cortado no card
	$titulo = (string) get_the_title( $p );
	$assunto = false !== strpos( $titulo, ': ' ) ? substr( $titulo, strpos( $titulo, ': ' ) + 2 ) : (string) ( $d['ementa'] ?? '' );
	$chips  = '';
	foreach ( (array) ( $d['alteradas'] ?? array() ) as $alt ) {
		$nome   = preg_replace( '/\s*\(.*\)$/u', '', (string) ( $alt['lei'] ?? '' ) );
		$chips .= '<span class="tpv-chip">' . esc_html( 'Altera ' . $nome ) . '</span>';
	}
	$destino = tpn_destino_lei_seca( $p->ID );
	return '<li class="tpv-card tpn-card"><a class="tpv-card__link" href="' . esc_url( '' !== $destino ? $destino : tpn_url_comentada( $p ) ) . '">'
		. '<span class="tpv-card__topo"><span class="tpv-card__selo">' . esc_html( $selo[ $d['tipo'] ?? 'LEI' ] ?? 'Lei' ) . '</span><span class="tpv-card__tempo">' . esc_html( tpn_data_br( $d['data'] ?? '' ) ) . '</span></span>'
		. '<span class="tpv-card__titulo">' . esc_html( tpn_curto( $d ) ) . '</span>'
		. '<span class="tpv-card__texto">' . esc_html( ucfirst( $assunto ) ) . '</span>'
		. ( $chips ? '<span class="tpv-chips">' . $chips . '</span>' : '' )
		. '<span class="tpv-card__acao">Ver o que muda <span aria-hidden="true">→</span></span></a></li>';
}
function tpn_grade( $posts ) {
	$h = '';
	foreach ( $posts as $p ) {
		$h .= tpn_card( $p );
	}
	return '<ul class="tpv-grade">' . $h . '</ul>';
}
/* 0.68.3 (Jonatan, 10/12/2026): vitrine da legislação no formato das edições dos informativos (tpi-edicoes, tpi.css):
   uma coluna por espécie, ano por ano (o mais recente aberto), um quadrinho por norma com número e data. */
function tpn_edicoes() {
	$cols = array(
		'Leis'                            => array( 'LEI' ),
		'Emendas e leis complementares'   => array( 'EMC', 'LCP' ),
		'Medidas provisórias'             => array( 'MPV' ),
	);
	$sigla = array( 'LEI' => '', 'LCP' => 'LC ', 'MPV' => '', 'EMC' => 'EC ' );
	$h     = '';
	foreach ( $cols as $nome => $tipos ) {
		$por_ano = array();
		foreach ( tpn_recentes() as $p ) {
			$d = tpn_dados( $p->ID );
			if ( in_array( $d['tipo'] ?? 'LEI', $tipos, true ) ) {
				$por_ano[ substr( (string) ( $d['data'] ?? '' ), 0, 4 ) ][] = array( $p, $d );
			}
		}
		if ( ! $por_ano ) {
			continue;
		}
		krsort( $por_ano );
		$h       .= '<div class="tpi-edicoes__col"><h3 class="tpi-edicoes__trib">' . esc_html( $nome ) . '</h3>';
		$primeiro = true;
		foreach ( $por_ano as $ano => $lista ) {
			$ul = '<ul class="tpi-edicoes__lista tpi-edicoes__lista--grade">';
			foreach ( $lista as list( $p, $d ) ) {
				$destino = tpn_destino_lei_seca( $p->ID );
				$url     = '' !== $destino ? $destino : tpn_url_comentada( $p );
				$titulo  = (string) get_post_field( 'post_title', $p->ID );
				$ul     .= '<li class="tpi-edicao"><a href="' . esc_url( $url ) . '" title="' . esc_attr( $titulo ) . '">'
					. '<span class="tpi-edicao__num">' . esc_html( ( $sigla[ $d['tipo'] ?? 'LEI' ] ?? '' ) . ( $d['numero'] ?? '' ) ) . '</span>'
					. '<span class="tpi-edicao__info"><time datetime="' . esc_attr( $d['data'] ?? '' ) . '">' . esc_html( wp_date( 'd/m', strtotime( (string) ( $d['data'] ?? '' ) ) ) ) . '</time></span>'
					. '<span class="tpi-sr"> (' . esc_html( $titulo ) . ')</span></a></li>';
			}
			$ul .= '</ul>';
			$tit = '<h4 class="tpi-edicoes__ano">' . esc_html( $ano ) . '</h4>';
			$h  .= $primeiro ? $tit . $ul : '<details class="tpi-edicoes__anterior"><summary>' . $tit . '<span class="tpi-edicoes__qtd">' . esc_html( count( $lista ) . ( 1 === count( $lista ) ? ' norma' : ' normas' ) ) . '</span></summary>' . $ul . '</details>';
			$primeiro = false;
		}
		$h .= '</div>';
	}
	return '' !== $h ? '<div class="tpi-edicoes tpn-edicoes">' . $h . '</div>' : '';
}
/* Leis da lei seca alteradas por lei nova nos últimos 12 meses: slug em lei-seca/ => quantas. Chip no card da lei. */
function tpn_alteradas_por_lei() {
	$out = array();
	foreach ( tpn_recentes() as $p ) {
		$d = tpn_dados( $p->ID );
		if ( empty( $d['data'] ) || strtotime( $d['data'] ) < time() - YEAR_IN_SECONDS ) {
			continue;
		}
		foreach ( (array) ( $d['alteradas'] ?? array() ) as $alt ) {
			if ( ! empty( $alt['site'] ) ) {
				$out[ $alt['site'] ] = ( $out[ $alt['site'] ] ?? 0 ) + 1;
			}
		}
	}
	return $out;
}
function tpn_lista( $posts ) {
	$h = '<ul class="tpn-lista">';
	foreach ( $posts as $p ) {
		$d  = tpn_dados( $p->ID );
		$destino = tpn_destino_lei_seca( $p->ID );
		$h      .= '<li><a href="' . esc_url( '' !== $destino ? $destino : tpn_url_comentada( $p ) ) . '">' . esc_html( get_the_title( $p ) ) . '</a>'
			. ( ! empty( $d['data'] ) ? ' <span class="tpn-data">' . esc_html( tpn_data_br( $d['data'] ) ) . '</span>' : '' ) . '</li>';
	}
	return $h . '</ul>';
}

/* Normas dos últimos 12 meses e as mais antigas, para a vitrine. */
function tpn_por_idade() {
	$rec = array();
	$ant = array();
	foreach ( tpn_recentes() as $p ) {
		$d = tpn_dados( $p->ID );
		if ( ! empty( $d['data'] ) && strtotime( $d['data'] ) < time() - YEAR_IN_SECONDS ) {
			$ant[] = $p;
		} else {
			$rec[] = $p;
		}
	}
	return array( $rec, $ant );
}

/* ---------------------------------------------------------------------------
 * Página "Novidades legislativas" (/lei-seca/novidades-legislativas/), Jonatan 21/12/2026: "página específica, com o
 * lido/não lido dos cards de informativos, acessível pelo menu da lei seca". Cada norma é um card como o dos julgados
 * (li.tpi-card[data-tpi-id]): o tpi.js põe o botão de lido e grava em tp_records (kind "informativo", id do post), o
 * mesmo registro da caixa de lido no topo da comentada. Agrupada por ano; a vitrine /lei-seca/ mostra só as últimas e
 * aponta para cá. Indexável: é o hub das normas (substitui a seção da vitrine), não um tipo novo de página fina.
 * ------------------------------------------------------------------------- */
define( 'TPN_PAGINA', 'novidades-legislativas' );
add_action( 'init', function () {
	if ( get_option( 'tpn_pagina_v1' ) ) {
		return;
	}
	$pai = get_page_by_path( 'lei-seca' );
	if ( ! $pai ) {
		return;
	}
	if ( ! get_page_by_path( 'lei-seca/' . TPN_PAGINA ) ) {
		wp_insert_post( array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_parent'  => $pai->ID,
			'post_title'   => 'Novidades legislativas: leis, emendas e MPs novas comentadas',
			'post_name'    => TPN_PAGINA,
			'post_content' => "<!-- wp:shortcode -->\n[tp_novidades_legislativas]\n<!-- /wp:shortcode -->",
			'post_author'  => 1,
		) );
	}
	update_option( 'tpn_pagina_v1', 1, false );
}, 41 );
function tpn_pagina_url() {
	$p = get_page_by_path( 'lei-seca/' . TPN_PAGINA );
	return $p ? (string) get_permalink( $p ) : home_url( '/lei-seca/' . TPN_PAGINA . '/' );
}
function tpn_eh_pagina() {
	if ( ! is_page() ) {
		return false;
	}
	$p = get_post( get_queried_object_id() );
	return $p && has_shortcode( (string) $p->post_content, 'tp_novidades_legislativas' );
}
/* Card no molde do julgado: linha de cima (espécie, data e disciplina), título com o assunto, "Em resumo" e chips. */
function tpn_card_lido( $p ) {
	$d       = tpn_dados( $p->ID );
	$destino = tpn_destino_lei_seca( $p->ID );
	$url     = '' !== $destino ? $destino : tpn_url_comentada( $p );
	$titulo  = (string) get_post_field( 'post_title', $p->ID );
	$assunto = false !== strpos( $titulo, ': ' ) ? substr( $titulo, strpos( $titulo, ': ' ) + 2 ) : $titulo;
	$alt     = array();
	foreach ( (array) ( $d['alteradas'] ?? array() ) as $a ) {
		if ( ! empty( $a['lei'] ) ) {
			$alt[] = preg_replace( '/\s*\(.*\)$/u', '', (string) $a['lei'] );
		}
	}
	$h = '<li class="tpi-card tpn-card" data-tpi-id="' . esc_attr( $p->ID ) . '" data-tpi-titulo="' . esc_attr( tpn_curto( $d ) ) . '">'
		. '<p class="tpi-card__ramo"><strong>' . esc_html( tpn_curto( $d ) ) . '</strong>'
		. ( ! empty( $d['data'] ) ? ' · <time datetime="' . esc_attr( $d['data'] ) . '">' . esc_html( wp_date( 'd/m/Y', strtotime( $d['data'] ) ) ) . '</time>' : '' )
		. ( ! empty( $d['disciplina'] ) ? ' · ' . esc_html( $d['disciplina'] ) : '' ) . '</p>'
		. '<h3 class="tpi-card__titulo"><a href="' . esc_url( $url ) . '">' . esc_html( function_exists( 'mb_strtoupper' ) ? mb_strtoupper( mb_substr( $assunto, 0, 1 ) ) . mb_substr( $assunto, 1 ) : ucfirst( $assunto ) ) . '</a></h3>'
		. ( ! empty( $d['resumo'] ) ? '<p class="tpi-card__resumo">' . esc_html( wp_strip_all_tags( (string) $d['resumo'] ) ) . '</p>' : '' );
	if ( $alt ) {
		$h .= '<p class="tpn-card__chips">';
		foreach ( array_unique( $alt ) as $a ) {
			$h .= '<span class="tpv-chip">' . esc_html( 'Altera ' . $a ) . '</span>';
		}
		$h .= '</p>';
	}
	return $h . '</li>';
}
add_shortcode( 'tp_novidades_legislativas', function () {
	$por_ano = array();
	$ids     = array();
	foreach ( tpn_recentes() as $p ) {
		if ( ! tpn_pronta( tpn_dados( $p->ID ) ) ) {
			continue;
		}
		$por_ano[ substr( (string) ( tpn_dados( $p->ID )['data'] ?? '' ), 0, 4 ) ][] = $p;
		$ids[] = $p->ID;
	}
	krsort( $por_ano );
	$hub = get_page_by_path( 'lei-seca' );
	$h   = '<div class="tpi-pagina tpn-novidades">'
		. '<p class="tpn-novidades__lead">As leis, leis complementares, medidas provisórias e emendas constitucionais novas que mexem em matéria de concurso, cada uma com o que mudou, desde quando vale, o texto como ficou e as questões. Entre na sua conta para marcar as que já leu e ver quantas faltam.</p>'
		. '<div class="tpi-progresso" data-tpi-progresso="' . esc_attr( implode( ',', $ids ) ) . '" data-tpi-nome="novidades legislativas" hidden><p class="tpi-progresso__texto"></p></div>';
	if ( ! $por_ano ) {
		return $h . '<p class="tpi-vazio">Ainda não há novidades comentadas.</p></div>';
	}
	$nav = '<nav class="tpn-novidades__anos" aria-label="Anos"><ul>';
	$sec = '';
	foreach ( $por_ano as $ano => $lista ) {
		$nav .= '<li><a href="#ano-' . esc_attr( $ano ) . '">' . esc_html( $ano ) . ' <span>' . count( $lista ) . '</span></a></li>';
		$sec .= '<section class="tpn-novidades__ano" id="ano-' . esc_attr( $ano ) . '"><h2 class="tpi-grupo">' . esc_html( 'Novidades legislativas de ' . $ano ) . '</h2><ol class="tpi-cards tpi-cards--julgados">';
		foreach ( $lista as $p ) {
			$sec .= tpn_card_lido( $p );
		}
		$sec .= '</ol></section>';
	}
	$h .= ( count( $por_ano ) > 1 ? $nav . '</ul></nav>' : '' ) . $sec;
	if ( $hub ) {
		$h .= '<p class="tpn-volta"><a href="' . esc_url( get_permalink( $hub ) ) . '">Ver todas as leis comentadas</a></p>';
	}
	if ( function_exists( 'tpv_cta' ) ) {
		$h .= tpv_cta( 'Estude as novidades no app', 'No app, cada norma nova entra na Lei seca com questões, e o Estudo inteligente marca as revisões.', 'Abrir o app' );
	}
	return $h . '</div>';
} );
add_action( 'wp_enqueue_scripts', function () {
	if ( ! tpn_eh_pagina() ) {
		return;
	}
	$cfg = tpi_supabase();
	wp_enqueue_style( 'tp-informativos', TPI_URL . 'assets/tpi.css', array(), TPI_VERSION );
	wp_enqueue_style( 'tp-lei-seca', TPI_URL . 'assets/tpl.css', array( 'tp-informativos' ), TPI_VERSION );
	wp_enqueue_script( 'tp-informativos', TPI_URL . 'assets/tpi.js', array(), TPI_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
	wp_localize_script( 'tp-informativos', 'TPI', array( 'url' => untrailingslashit( $cfg['url'] ), 'key' => $cfg['key'], 'appUrl' => $cfg['appUrl'], 'google' => $cfg['google'] ?? '', 'signup' => ! empty( $cfg['signup'] ), 'rest' => esc_url_raw( rest_url() ) ) );
	if ( function_exists( 'tpv_assets' ) ) {
		tpv_assets();
	}
}, 12 );
add_filter( 'body_class', function ( $c ) {
	if ( tpn_eh_pagina() ) {
		$c[] = 'tpi-pagina';
	}
	return $c;
} );
/* Caixa de lido no topo da comentada (mesmo registro do card da página de novidades). */
function tpn_caixa_lido( $id, $fim = false ) {
	return '<div class="tpi-lido' . ( $fim ? '' : ' tpi-lido--topo' ) . '" data-tpi-id="' . esc_attr( $id ) . '" data-tpi-tipo="norma" data-tpi-titulo="' . esc_attr( tpn_curto( tpn_dados( $id ) ) ) . '" data-tpi-montar hidden></div>';
}
