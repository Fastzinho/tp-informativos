<?php
/**
 * 0.33.0: Lei seca comentada (/lei-seca/<lei>/art-<n>-comentado/). Decisão do Jonatan em 01/12/2026.
 *
 * Fonte única: lei-seca/<lei>.json neste plugin (formato e regra em lei-seca/LEIA-ME.md). O texto da lei, a revisão,
 * a contagem de questões e os julgados vêm do app por ferramentas/lei-seca/atualiza.py; o comentário é escrito à mão
 * no JSON e conferido por ferramentas/lei-seca/confere.py no PR.
 *
 * - Uma página por artigo comentado, filha da página da lei. Artigo sem "resumo" (esqueleto) ou com
 *   "revisao_pendente" (a lei mudou depois do comentário) não é publicado.
 * - Google (política de scaled content): o artigo só vai ao índice e ao sitemap com 4 ou mais questões no app
 *   (tpl_min_questoes); os demais ficam no ar com noindex,follow e funcionam no painel do app.
 * - 0.34.0: estrutura inteira da lei (desenho aprovado): página da lei (números, mais cobrados, partes, comentados) e
 *   uma página por Título com o texto em vigor de todos os artigos (lei-seca/texto/<lei>.json, gerado do app). A parte
 *   vai ao Google com média de 1,5 questão por artigo (régua dos ramos); a página da lei, sempre. /lei-seca/ lista as leis.
 * - App: botão "Ver artigo comentado" (simetria com "Ver julgado comentado"). O app lê GET tp/v1/lei-seca-indice
 *   (unidade da lei → endereço e revisão) e abre a página com ?tp_embed=1, que mostra Resumo | Comentado sem cabeçalho
 *   e rodapé do site, fora do índice. Se a revisão do índice não for a mesma do texto que o app tem, o app não mostra
 *   o botão (trava quando a lei muda).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TPL_DIR', dirname( __DIR__ ) . '/lei-seca' );

function tpl_min_questoes() {
	return (int) apply_filters( 'tpl_min_questoes', 4 );
}

/* ---------------------------------------------------------------------------
 * 1. Tipo de conteúdo
 * ------------------------------------------------------------------------- */
add_action( 'init', function () {
	register_post_type(
		'lei_seca',
		array(
			'labels'       => array(
				'name'          => 'Lei seca comentada',
				'singular_name' => 'Artigo comentado',
				'all_items'     => 'Todos',
				'edit_item'     => 'Editar',
			),
			'description'  => 'Lei seca comentada artigo por artigo. O conteúdo vem de lei-seca/*.json no plugin.',
			'public'       => true,
			'hierarchical' => true,
			'has_archive'  => false,
			'rewrite'      => array( 'slug' => 'lei-seca', 'with_front' => false ),
			'menu_icon'    => 'dashicons-book-alt',
			'show_in_rest' => false,
			'supports'     => array( 'title', 'editor', 'excerpt', 'page-attributes', 'custom-fields', 'author' ),
		)
	);
	// Endereço novo: as regras de reescrita são refeitas uma vez por versão.
	if ( get_option( 'tpl_rewrite_versao' ) !== TPI_VERSION ) {
		flush_rewrite_rules( false );
		update_option( 'tpl_rewrite_versao', TPI_VERSION, true );
	}
}, 20 );

function tpl_dados( $id ) {
	$d = json_decode( (string) get_post_meta( $id, 'tpl_dados', true ), true );
	return is_array( $d ) ? $d : array();
}
function tpl_eh_lei( $id ) {
	return 'lei' === get_post_meta( $id, 'tpl_tipo', true );
}
function tpl_tipo( $id ) {
	return (string) get_post_meta( $id, 'tpl_tipo', true );
}
function tpl_filhos( $lei_id, $tipo ) {
	return get_posts( array( 'post_type' => 'lei_seca', 'post_parent' => $lei_id, 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'menu_order', 'order' => 'ASC', 'meta_key' => 'tpl_tipo', 'meta_value' => $tipo ) );
}
function tpl_artigos( $lei_id ) {
	return tpl_filhos( $lei_id, 'artigo' );
}
function tpl_partes( $lei_id ) {
	return tpl_filhos( $lei_id, 'parte' );
}
/* 0.34.0: texto inteiro da lei, dividido em partes (lei-seca/texto/<lei>.json, gerado pelo atualiza.py). */
function tpl_texto( $slug ) {
	$f = TPL_DIR . '/texto/' . sanitize_file_name( $slug ) . '.json';
	$d = file_exists( $f ) ? json_decode( (string) file_get_contents( $f ), true ) : null;
	return is_array( $d ) ? $d : array();
}
function tpl_indexavel( $id ) {
	if ( tpl_eh_lei( $id ) ) {
		$d = tpl_dados( $id );
		if ( isset( $d['indexar'] ) && false === $d['indexar'] ) {
			return false;
		}
		return true; // 0.34.0: com o texto inteiro, a página da lei vai ao Google
	}
	$d   = tpl_dados( $id );
	$lei = tpl_dados( wp_get_post_parent_id( $id ) );
	if ( ( isset( $d['indexar'] ) && false === $d['indexar'] ) || ( isset( $lei['indexar'] ) && false === $lei['indexar'] ) ) {
		return false;
	}
	if ( 'parte' === tpl_tipo( $id ) ) { // mesma régua dos ramos: média de 1,5 questão por artigo
		return (int) ( $d['n'] ?? 0 ) > 0 && (int) ( $d['questoes'] ?? 0 ) / (int) $d['n'] >= 1.5;
	}
	return (int) ( $d['questoes'] ?? 0 ) >= tpl_min_questoes();
}

/* ---------------------------------------------------------------------------
 * 2. Sincronização: lei-seca/*.json → posts (mesmo modelo dos cadernos)
 * ------------------------------------------------------------------------- */
function tpl_arquivos() {
	$a = glob( TPL_DIR . '/*.json' );
	return $a ? $a : array();
}
add_action( 'init', function () {
	$s = TPI_VERSION;
	foreach ( array_merge( tpl_arquivos(), (array) glob( TPL_DIR . '/texto/*.json' ) ) as $f ) {
		$s .= '|' . basename( $f ) . ':' . filesize( $f ) . ':' . filemtime( $f );
	}
	$sig = md5( $s );
	if ( get_option( 'tpl_sync_assinatura' ) === $sig || get_transient( 'tpl_sync_trava' ) ) {
		return;
	}
	set_transient( 'tpl_sync_trava', 1, 2 * MINUTE_IN_SECONDS );
	$ok = true;
	foreach ( tpl_arquivos() as $f ) {
		$ok = tpl_sincroniza( $f ) && $ok;
	}
	if ( $ok ) {
		update_option( 'tpl_sync_assinatura', $sig, true );
	}
	delete_transient( 'tpl_indice' );
	delete_transient( 'tpl_sync_trava' );
}, 30 );

function tpl_post_por( $slug, $parent ) {
	$q = get_posts( array( 'post_type' => 'lei_seca', 'post_status' => array( 'publish', 'draft', 'private' ), 'name' => $slug, 'post_parent' => $parent, 'numberposts' => 1 ) );
	return $q ? $q[0] : null;
}

function tpl_upsert( $slug, $parent, $titulo, $resumo, $ordem, $tipo, $dados, $status = 'publish' ) {
	$json = wp_json_encode( $dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	$hash = md5( $titulo . '|' . $ordem . '|' . $status . '|' . $json );
	$p    = tpl_post_por( $slug, $parent );
	if ( $p && get_post_meta( $p->ID, 'tpl_hash', true ) === $hash ) {
		return $p->ID;
	}
	if ( ! $p && 'publish' !== $status ) {
		return 0; // esqueleto nunca publicado: nada a criar
	}
	$texto = wp_strip_all_tags( (string) $resumo );
	$post  = array(
		'post_type'    => 'lei_seca',
		'post_status'  => $status,
		'post_title'   => $titulo,
		'post_name'    => $slug,
		'post_parent'  => $parent,
		'menu_order'   => $ordem,
		'post_excerpt' => $texto,
		'post_content' => $texto, // só para a busca do WP e o Rank Math; a página é montada de tpl_dados
		'post_author'  => 1,
	);
	if ( $p ) {
		$post['ID'] = $p->ID;
	}
	$id = wp_insert_post( wp_slash( $post ), true );
	if ( is_wp_error( $id ) ) {
		return 0;
	}
	update_post_meta( $id, 'tpl_tipo', $tipo );
	update_post_meta( $id, 'tpl_dados', wp_slash( $json ) );
	update_post_meta( $id, 'tpl_hash', $hash );
	return $id;
}

function tpl_titulo_artigo( $a, $lei ) {
	return $a['rotulo'] . ' do ' . $lei['lei'] . ' comentado';
}

function tpl_sincroniza( $arquivo ) {
	$c = json_decode( (string) file_get_contents( $arquivo ), true );
	if ( ! is_array( $c ) || empty( $c['slug'] ) || empty( $c['titulo'] ) || empty( $c['lei'] ) ) {
		return false;
	}
	$artigos = isset( $c['artigos'] ) && is_array( $c['artigos'] ) ? $c['artigos'] : array();
	$lei     = $c;
	unset( $lei['artigos'] );
	$texto          = tpl_texto( $c['slug'] );
	$lei['_versao'] = md5( (string) file_get_contents( $arquivo ) . ( $texto['gerado_em'] ?? '' ) );
	$lei['totais']  = $texto['totais'] ?? array();
	$lei['top']     = $texto['top'] ?? array();
	$lei['mapa']    = array();
	$lei['partes']  = array();
	foreach ( (array) ( $texto['partes'] ?? array() ) as $pt ) {
		$resumo = $pt;
		unset( $resumo['artigos'] );
		$lei['partes'][] = $resumo;
		foreach ( $pt['artigos'] as $a ) {
			$lei['mapa'][ $a['unit'] ] = $pt['slug'];
		}
	}
	$lei_id         = tpl_upsert( sanitize_title( $c['slug'] ), 0, $c['titulo'], $c['descricao'] ?? '', (int) ( $c['ordem'] ?? 0 ), 'lei', $lei );
	if ( ! $lei_id ) {
		return false;
	}
	$vistos = array();
	foreach ( array_values( $artigos ) as $i => $a ) {
		if ( empty( $a['slug'] ) || empty( $a['rotulo'] ) ) {
			continue;
		}
		$pronto = ! empty( $a['resumo'] ) && empty( $a['revisao_pendente'] );
		$slug   = sanitize_title( $a['slug'] );
		if ( $pronto ) {
			$vistos[] = $slug;
		}
		tpl_upsert( $slug, $lei_id, tpl_titulo_artigo( $a, $c ), $a['resumo'] ?? '', $i + 1, 'artigo', $a, $pronto ? 'publish' : 'draft' );
	}
	foreach ( (array) ( $texto['partes'] ?? array() ) as $i => $pt ) {
		$pt['lei'] = $c['slug'];
		$vistos[]  = sanitize_title( $pt['slug'] );
		tpl_upsert( sanitize_title( $pt['slug'] ), $lei_id, tpl_titulo_parte( $pt, $c ), '', 1000 + $i, 'parte', $pt );
	}
	foreach ( array_merge( tpl_artigos( $lei_id ), tpl_partes( $lei_id ) ) as $p ) {
		if ( ! in_array( $p->post_name, $vistos, true ) ) {
			wp_update_post( array( 'ID' => $p->ID, 'post_status' => 'draft' ) );
		}
	}
	return true;
}

function tpl_intervalo( $pt ) {
	$num = function ( $r ) {
		return trim( preg_replace( '/^Art\.\s*/u', '', $r ) );
	};
	return $pt['de'] === $pt['ate'] ? 'art. ' . $num( $pt['de'] ) : 'arts. ' . $num( $pt['de'] ) . ' a ' . $num( $pt['ate'] );
}
function tpl_titulo_parte( $pt, $lei ) {
	return $lei['lei'] . ': ' . mb_strtolower( mb_substr( $pt['nome'], 0, 1 ) ) . mb_substr( $pt['nome'], 1 ) . ' (' . tpl_intervalo( $pt ) . ')';
}

/* ---------------------------------------------------------------------------
 * 3. Robots, sitemap, título, descrição e schema
 * ------------------------------------------------------------------------- */
function tpl_eh_embed() {
	return is_singular( 'lei_seca' ) && isset( $_GET['tp_embed'] ) && '1' === $_GET['tp_embed'] && ! tpl_eh_lei( get_queried_object_id() );
}
function tpl_nao_indexa() {
	return is_singular( 'lei_seca' ) && ( tpl_eh_embed() || ! tpl_indexavel( get_queried_object_id() ) );
}
add_filter( 'rank_math/frontend/robots', function ( $r ) {
	if ( tpl_nao_indexa() ) {
		$r['index']  = 'noindex';
		$r['follow'] = 'follow';
	}
	return $r;
} );
add_filter( 'wp_robots', function ( $r ) {
	if ( tpl_nao_indexa() ) {
		unset( $r['index'] );
		$r['noindex'] = true;
		$r['follow']  = true;
	}
	return $r;
} );
add_action( 'template_redirect', function () {
	if ( tpl_eh_embed() && ! headers_sent() ) {
		header( 'X-Robots-Tag: noindex, follow', true );
	}
}, 5 );
add_filter( 'rank_math/frontend/canonical', function ( $c ) {
	return tpl_eh_embed() ? get_permalink( get_queried_object_id() ) : $c;
} );
add_action( 'init', function () {
	$o = get_option( 'rank-math-options-sitemap' );
	if ( ! is_array( $o ) || ( $o['pt_lei_seca_sitemap'] ?? '' ) === 'on' ) {
		return;
	}
	$o['pt_lei_seca_sitemap'] = 'on';
	update_option( 'rank-math-options-sitemap', $o );
	if ( class_exists( '\\RankMath\\Sitemap\\Cache' ) && method_exists( '\\RankMath\\Sitemap\\Cache', 'invalidate_storage' ) ) {
		\RankMath\Sitemap\Cache::invalidate_storage();
	}
}, 99 );
add_filter( 'rank_math/sitemap/exclude_post_type', function ( $excluir, $tipo ) {
	return 'lei_seca' === $tipo ? false : $excluir;
}, 10, 2 );
add_filter( 'rank_math/sitemap/entry', function ( $url, $tipo, $obj ) {
	if ( 'post' === $tipo && is_object( $obj ) && isset( $obj->post_type ) && 'lei_seca' === $obj->post_type && ! tpl_indexavel( $obj->ID ) ) {
		return false;
	}
	return $url;
}, 10, 3 );

add_filter( 'rank_math/frontend/title', function ( $title ) {
	if ( ! is_singular( 'lei_seca' ) ) {
		return $title;
	}
	$id = get_queried_object_id();
	if ( tpl_eh_lei( $id ) ) {
		return get_the_title( $id ) . ' para concursos | ' . get_bloginfo( 'name' );
	}
	if ( 'parte' === tpl_tipo( $id ) ) {
		return get_the_title( $id ) . ' | ' . get_bloginfo( 'name' );
	}
	$d = tpl_dados( $id );
	return get_the_title( $id ) . ( ! empty( $d['tema'] ) ? ': ' . $d['tema'] : '' );
} );
add_filter( 'rank_math/frontend/description', function ( $desc ) {
	if ( '' !== (string) $desc || ! is_singular( 'lei_seca' ) ) {
		return $desc;
	}
	$id = get_queried_object_id();
	$d  = tpl_dados( $id );
	if ( 'parte' === tpl_tipo( $id ) ) {
		$d['_lei_nome'] = tpl_dados( wp_get_post_parent_id( $id ) )['lei'] ?? '';
		return tpl_lede_parte( $d );
	}
	return wp_strip_all_tags( (string) ( $d['descricao'] ?? $d['resumo'] ?? '' ) );
} );

add_action( 'wp_head', function () {
	if ( ! is_singular( 'lei_seca' ) || tpl_eh_embed() || ! apply_filters( 'tpi_schema_ativo', true ) ) {
		return;
	}
	$id     = get_queried_object_id();
	$d      = tpl_dados( $id );
	$a      = tpi_autor();
	$pessoa = array( '@type' => 'Person', 'name' => $a['nome'], 'url' => $a['url'] );
	$url    = get_permalink( $id );
	$page   = array( '@type' => 'WebPage', '@id' => $url, 'url' => $url, 'name' => wp_strip_all_tags( get_the_title( $id ) ), 'inLanguage' => 'pt-BR' );
	if ( ! empty( $d['revisado_em'] ) ) {
		$page['reviewedBy']   = $pessoa;
		$page['lastReviewed'] = $d['revisado_em'];
	}
	$art = array(
		'@type'               => 'Article',
		'@id'                 => $url . '#article',
		'headline'            => wp_strip_all_tags( get_the_title( $id ) ),
		'description'         => wp_strip_all_tags( (string) ( $d['descricao'] ?? $d['resumo'] ?? '' ) ),
		'datePublished'       => get_post_time( 'c', true, $id ),
		'dateModified'        => get_post_modified_time( 'c', true, $id ),
		'author'              => $pessoa,
		'publisher'           => array( '@type' => 'Organization', 'name' => get_bloginfo( 'name' ), 'url' => home_url( '/' ) ),
		'mainEntityOfPage'    => $url,
		'inLanguage'          => 'pt-BR',
		'isAccessibleForFree' => true,
	);
	if ( ! tpl_eh_lei( $id ) ) {
		$lei          = tpl_dados( wp_get_post_parent_id( $id ) );
		$art['about'] = array( '@type' => 'Legislation', 'name' => ( $lei['norma'] ?? '' ) . ', ' . ( $d['rotulo'] ?? '' ), 'legislationIdentifier' => $d['unit'] ?? '' );
	}
	$itens = array();
	foreach ( array_reverse( get_post_ancestors( $id ) ) as $anc ) {
		$itens[] = array( 'name' => get_the_title( $anc ), 'url' => get_permalink( $anc ) );
	}
	$itens[] = array( 'name' => get_the_title( $id ), 'url' => $url );
	$bc      = array( '@type' => 'BreadcrumbList', 'itemListElement' => array() );
	foreach ( $itens as $i => $it ) {
		$bc['itemListElement'][] = array( '@type' => 'ListItem', 'position' => $i + 1, 'name' => wp_strip_all_tags( $it['name'] ), 'item' => $it['url'] );
	}
	echo '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@graph' => array( $page, $art, $bc ) ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n";
}, 30 );

/* ---------------------------------------------------------------------------
 * 4. Montagem da página
 * ------------------------------------------------------------------------- */
function tpl_lei_html( $texto ) {
	$h = '';
	foreach ( preg_split( "/\n\n+/", (string) $texto ) as $p ) {
		$p = trim( $p );
		if ( '' === $p ) {
			continue;
		}
		$nota = '';
		if ( preg_match( '/\s*(\((?:Artigo|Par[áa]grafo|Inciso|Al[íi]nea|Reda[çc][ãa]o|Inclu[íi]d|Acrescid|Vide)[^()]*(?:\([^()]*\)[^()]*)*\))\s*$/u', $p, $m ) ) {
			$nota = $m[1];
			$p    = trim( substr( $p, 0, -strlen( $m[0] ) ) );
		}
		if ( preg_match( '/^(Art\.\s*\d+[º°]?(?:-[A-Z])?\.?|§\s*\d+[º°]?|Parágrafo único\.?|Pena(?=\s*[-–]))(.*)$/su', $p, $m ) ) {
			$h .= '<p class="tpl-d"><strong>' . esc_html( $m[1] ) . '</strong>' . esc_html( $m[2] );
		} elseif ( ! preg_match( '/[.:;,)]$/u', $p ) && mb_strlen( $p ) < 90 && ! preg_match( '/^([IVXLC]+\s*-|[a-z]\))/u', $p ) ) {
			$h .= '<p class="tpl-rub">' . esc_html( $p );
		} else {
			$h .= '<p class="tpl-d' . ( preg_match( '/^[a-z]\)/u', $p ) ? ' tpl-ali' : ( preg_match( '/^[IVXLC]+\s*-/u', $p ) ? ' tpl-inc' : '' ) ) . '">' . esc_html( $p );
		}
		$h .= ( $nota ? ' <small class="tpl-nota">' . esc_html( $nota ) . '</small>' : '' ) . '</p>';
	}
	return $h;
}

function tpl_tabela( $b ) {
	$h = '<div class="tpl-tab"><table>';
	if ( ! empty( $b['colunas'] ) ) {
		$h .= '<thead><tr>';
		foreach ( $b['colunas'] as $c ) {
			$h .= '<th scope="col">' . esc_html( $c ) . '</th>';
		}
		$h .= '</tr></thead>';
	}
	$h .= '<tbody>';
	foreach ( (array) ( $b['linhas'] ?? array() ) as $l ) {
		$h .= '<tr>';
		foreach ( array_values( (array) $l ) as $i => $c ) {
			$h .= 0 === $i ? '<th scope="row">' . esc_html( $c ) . '</th>' : '<td>' . esc_html( $c ) . '</td>';
		}
		$h .= '</tr>';
	}
	return $h . '</tbody></table></div>';
}

function tpl_bloco( $b ) {
	$tit = esc_html( $b['titulo'] ?? '' );
	switch ( $b['tipo'] ?? '' ) {
		case 'contexto':
			return '<p class="tpl-lede">' . esc_html( $b['texto'] ?? '' ) . '</p>';
		case 'exemplo':
			return '<section class="tpl-sec"><h2>Exemplo prático</h2><p>' . esc_html( $b['texto'] ?? '' ) . '</p></section>';
		case 'texto':
			return '<section class="tpl-sec" id="' . esc_attr( sanitize_title( $b['titulo'] ?? '' ) ) . '"><h2>' . $tit . '</h2><p>' . esc_html( $b['texto'] ?? '' ) . '</p></section>';
		case 'tabela':
			return '<section class="tpl-sec"><h2>' . ( $tit ? $tit : 'Quadro' ) . '</h2>' . tpl_tabela( $b ) . '</section>';
		case 'nao_confunda':
			return '<section class="tpl-sec"><h2>Não confunda</h2>' . tpl_tabela( $b ) . '</section>';
		case 'memorizar':
			$h = '<section class="tpl-sec tpl-mem"><h2>Para memorizar</h2><ul>';
			foreach ( (array) ( $b['itens'] ?? array() ) as $i ) {
				$h .= '<li>' . esc_html( $i['texto'] ?? '' ) . '</li>';
			}
			return $h . '</ul></section>';
		case 'pegadinha':
			return '<p class="tpl-peg"><strong>Pegadinha:</strong> ' . esc_html( $b['texto'] ?? '' ) . '</p>';
	}
	return '';
}

function tpl_juris( $d ) {
	if ( empty( $d['juris'] ) ) {
		return '';
	}
	$h = '<section class="tpl-sec tpl-juris"><h2>Jurisprudência sobre o artigo</h2><ul>';
	foreach ( $d['juris'] as $j ) {
		$h .= '<li><p class="tpl-quem">' . esc_html( $j['quem'] ?? '' ) . '</p><p>' . esc_html( $j['texto'] ?? '' ) . '</p>'
			. ( ! empty( $j['url'] ) ? '<a href="' . esc_url( $j['url'] ) . '" rel="noopener" target="_blank">Fonte oficial</a>' : '' ) . '</li>';
	}
	return $h . '</ul></section>';
}

function tpl_bloco_tipo( $d, $tipo ) {
	foreach ( (array) ( $d['blocos'] ?? array() ) as $b ) {
		if ( ( $b['tipo'] ?? '' ) === $tipo ) {
			return $b;
		}
	}
	return null;
}

/* Na página pública o resumo é só a frase (memorizar e pegadinha vêm no fim do comentário, sem repetir);
   no painel do app ($completo) a aba Resumo traz os três. */
function tpl_resumo( $d, $mais = '', $completo = false ) {
	$h   = '<div class="tpl-resumo"><p class="tpl-rot">Em resumo</p><p>' . esc_html( $d['resumo'] ?? '' ) . '</p>';
	$mem = $completo ? tpl_bloco_tipo( $d, 'memorizar' ) : null;
	$peg = $completo ? tpl_bloco_tipo( $d, 'pegadinha' ) : null;
	if ( $mem ) {
		$h .= '<p class="tpl-rot">Para memorizar</p><ul>';
		foreach ( (array) $mem['itens'] as $i ) {
			$h .= '<li>' . esc_html( $i['texto'] ?? '' ) . '</li>';
		}
		$h .= '</ul>';
	}
	if ( $peg ) {
		$h .= '<p class="tpl-peg"><strong>Pegadinha:</strong> ' . esc_html( $peg['texto'] ) . '</p>';
	}
	return $h . $mais . '</div>';
}

function tpl_comentado( $d ) {
	$h = '';
	foreach ( (array) ( $d['blocos'] ?? array() ) as $b ) {
		$h .= tpl_bloco( $b );
	}
	return $h . tpl_juris( $d );
}

function tpl_link_app() {
	return add_query_arg( array( 'visitante' => 1 ), home_url( '/estudar/' ) );
}

function tpl_pagina_artigo( $id ) {
	$p   = get_post( $id );
	$d   = tpl_dados( $id );
	$lei = tpl_dados( $p->post_parent );
	if ( tpl_eh_embed() ) {
		$alterna = '<div class="tpr-alterna" role="tablist" aria-label="Formato do comentário" data-tpr-evento="artigo_formato">'
			. '<button type="button" role="tab" id="tpr-tab-resumo" aria-controls="tpr-resumo" aria-selected="true">Resumo</button>'
			. '<button type="button" role="tab" id="tpr-tab-cards" aria-controls="tpr-cards" aria-selected="false" tabindex="-1">Comentado</button></div>';
		return '<div class="tpl tpl-embed-wrap"><p class="tpl-kicker">Artigo comentado</p><h1 class="tpl-h1">' . esc_html( $d['rotulo'] . ' do ' . $lei['sigla'] ) . ( ! empty( $d['tema'] ) ? ' · ' . esc_html( $d['tema'] ) : '' ) . '</h1>'
			. $alterna
			. '<section id="tpr-resumo" role="tabpanel" aria-labelledby="tpr-tab-resumo">' . tpl_resumo( $d, '<p class="tpr-mais"><button type="button" class="tpr-ir" data-tpr-ir="cards">Ler o comentário completo</button></p>', true ) . '</section>'
			. '<div id="tpr-cards" role="tabpanel" aria-labelledby="tpr-tab-cards" hidden>' . tpl_comentado( $d ) . '</div></div>';
	}
	$irmaos = tpl_artigos( $p->post_parent );
	$pos    = 0;
	foreach ( $irmaos as $i => $x ) {
		if ( (int) $x->ID === (int) $id ) {
			$pos = $i;
		}
	}
	$ant = $pos > 0 ? $irmaos[ $pos - 1 ] : null;
	$prx = $pos < count( $irmaos ) - 1 ? $irmaos[ $pos + 1 ] : null;
	$nq  = (int) ( $d['questoes'] ?? 0 );

	$h  = '<div class="tpl">';
	$parte = $lei['mapa'][ $d['unit'] ?? '' ] ?? '';
	$h .= '<p class="tpl-trilha"><a href="' . esc_url( get_permalink( $p->post_parent ) ) . '">' . esc_html( get_the_title( $p->post_parent ) ) . '</a>'
		. ( $parte ? ' › <a href="' . esc_url( tpl_url_parte( $p->post_parent, $parte ) . '#' . tpl_ancora( $d['rotulo'] ?? '' ) ) . '">Ver no texto da lei</a>' : '' ) . '</p>';
	$h .= tpi_byline( array( array( 'atualizado em', get_the_modified_date( 'Y-m-d', $id ) ), array( 'conferido com o texto em vigor em', (string) ( $d['revisado_em'] ?? '' ) ) ) );
	$h .= '<section class="tpl-lei" aria-label="Texto da lei"><p class="tpl-rot">Texto da lei' . ( ! empty( $d['rubrica'] ) ? ' · ' . esc_html( $d['rubrica'] ) : '' ) . '</p>' . tpl_lei_html( $d['texto'] ?? '' )
		. '<p class="tpl-fonte">' . esc_html( $lei['norma'] ?? '' ) . ( ! empty( $lei['fonte'] ) ? ' · <a href="' . esc_url( $lei['fonte'] ) . '" rel="noopener" target="_blank">texto oficial no Planalto</a>' : '' ) . '</p></section>';
	$h .= tpl_resumo( $d );
	$h .= '<div class="tpl-com"><h2 class="tpl-h2">Comentário</h2>' . tpl_comentado( $d ) . '</div>';
	$h .= '<aside class="tpl-cta"><p class="tpl-cta__t">' . ( $nq ? esc_html( sprintf( _n( '%d questão no app sobre este artigo', '%d questões no app sobre este artigo', $nq ), $nq ) ) : 'Estude este artigo no app' ) . '</p>'
		. '<p>No app do Tchau Pobreza você lê a lei seca com este comentário ao lado, responde às questões de cada artigo e revisa no momento certo.</p>'
		. '<p><a class="tpi-btn" href="' . esc_url( tpl_link_app() ) . '" rel="nofollow" data-tpl-app="' . (int) $id . '">Estudar a lei seca no app</a></p></aside>';
	$h .= '<nav class="tpl-nav" aria-label="Artigos vizinhos">'
		. ( $ant ? '<a rel="prev" href="' . esc_url( get_permalink( $ant ) ) . '"><small>Anterior</small>' . esc_html( tpl_dados( $ant->ID )['rotulo'] ?? '' ) . '</a>' : '<span></span>' )
		. ( $prx ? '<a rel="next" href="' . esc_url( get_permalink( $prx ) ) . '"><small>Próximo</small>' . esc_html( tpl_dados( $prx->ID )['rotulo'] ?? '' ) . '</a>' : '<span></span>' )
		. '</nav>';
	return $h . '</div>';
}

function tpl_link_pratica( $lei, $unit ) {
	return add_query_arg( array( 'lei' => $lei['id_app'] ?? '', 'art' => $unit, 'visitante' => 1 ), home_url( '/estudar/' ) );
}
function tpl_ancora( $rotulo ) {
	return sanitize_title( str_replace( 'º', '', $rotulo ) );
}
function tpl_url_parte( $lei_id, $slug ) {
	return trailingslashit( get_permalink( $lei_id ) ) . $slug . '/';
}
function tpl_n( $n, $um, $varios ) {
	return number_format_i18n( (int) $n ) . ' ' . ( 1 === (int) $n ? $um : $varios );
}
function tpl_lede_parte( $pt ) {
	return 'Texto em vigor dos ' . tpl_intervalo( $pt ) . ' do ' . ( $pt['_lei_nome'] ?? 'Código Penal' ) . ' (' . $pt['parte'] . ', ' . $pt['titulo'] . '), com o número de questões e a jurisprudência de cada artigo e o link para praticar no app.';
}

function tpl_pagina_lei( $id ) {
	$d   = tpl_dados( $id );
	$tot = (array) ( $d['totais'] ?? array() );
	$h   = '<div class="tpl tpl-lei-pg"><p class="tpl-lede">' . esc_html( $d['descricao'] ?? '' ) . '</p>';
	$h  .= tpi_byline( array( array( 'atualizado em', get_the_modified_date( 'Y-m-d', $id ) ) ) );
	if ( $tot ) {
		$h .= '<div class="tpl-stats">';
		foreach ( array( array( 'artigos', 'artigos em vigor' ), array( 'questoes', 'questões no app' ), array( 'com_julgado', 'artigos com jurisprudência' ), array( 'comentados', 'artigos comentados' ) ) as $k ) {
			$h .= '<div><b>' . esc_html( number_format_i18n( (int) ( $tot[ $k[0] ] ?? 0 ) ) ) . '</b><span>' . esc_html( $k[1] ) . '</span></div>';
		}
		$h .= '</div>';
	}
	if ( ! empty( $d['top'] ) ) {
		$max = max( 1, (int) $d['top'][0]['questoes'] );
		$h  .= '<h2 class="tpl-h2">Os artigos com mais questões</h2><ol class="tpl-top">';
		foreach ( $d['top'] as $t ) {
			$url = $t['comentado'] ? trailingslashit( get_permalink( $id ) ) . $t['comentado'] . '/' : tpl_url_parte( $id, $t['parte'] ) . '#' . tpl_ancora( $t['rotulo'] );
			$h  .= '<li><a href="' . esc_url( $url ) . '"><span>' . esc_html( $t['rotulo'] . ( $t['rubrica'] ? ' · ' . $t['rubrica'] : '' ) ) . '</span><i style="width:' . (int) round( $t['questoes'] / $max * 100 ) . '%"></i><b>' . esc_html( tpl_n( $t['questoes'], 'questão', 'questões' ) ) . '</b></a></li>';
		}
		$h .= '</ol>';
	}
	if ( ! empty( $d['partes'] ) ) {
		$h    .= '<h2 class="tpl-h2">Leia por parte</h2>';
		$grupo = '';
		foreach ( $d['partes'] as $pt ) {
			if ( $pt['parte'] !== $grupo ) {
				$h    .= ( $grupo ? '</ol>' : '' ) . '<p class="tpl-rot tpl-grupo">' . esc_html( $pt['parte'] ) . '</p><ol class="tpl-lista">';
				$grupo = $pt['parte'];
			}
			$h .= '<li><a href="' . esc_url( tpl_url_parte( $id, $pt['slug'] ) ) . '"><strong>' . esc_html( $pt['titulo'] ) . '</strong> <span>' . esc_html( $pt['nome'] ) . '<small>' . esc_html( tpl_intervalo( $pt ) . ' · ' . tpl_n( $pt['questoes'], 'questão', 'questões' ) ) . '</small></span></a></li>';
		}
		$h .= '</ol>';
	}
	$arts = tpl_artigos( $id );
	if ( $arts ) {
		$h .= '<h2 class="tpl-h2">Artigos comentados</h2><p class="tpl-cont">' . esc_html( tpl_n( count( $arts ), 'artigo comentado', 'artigos comentados' ) ) . ' até agora. Os comentários entram em ordem, do art. 1º ao fim.</p><ol class="tpl-lista tpl-lista--com">';
		foreach ( $arts as $p ) {
			$a  = tpl_dados( $p->ID );
			$h .= '<li><a href="' . esc_url( get_permalink( $p ) ) . '"><strong>' . esc_html( $a['rotulo'] ?? '' ) . '</strong> <span>' . esc_html( $a['tema'] ?? '' ) . '</span></a></li>';
		}
		$h .= '</ol>';
	}
	$h .= '<aside class="tpl-cta"><p class="tpl-cta__t">Estude a lei seca no app</p><p>Grife, anote, responda às questões de cada artigo e deixe o Estudo inteligente montar as revisões.</p><p><a class="tpi-btn" href="' . esc_url( tpl_link_app() ) . '" rel="nofollow">Abrir o app</a></p></aside>';
	return $h . ( ! empty( $d['fonte'] ) ? '<p class="tpl-fonte">' . esc_html( $d['norma'] ?? '' ) . ' · <a href="' . esc_url( $d['fonte'] ) . '" rel="noopener" target="_blank">texto oficial no Planalto</a></p>' : '' ) . '</div>';
}

function tpl_pagina_parte( $id ) {
	$p      = get_post( $id );
	$pt     = tpl_dados( $id );
	$lei    = tpl_dados( $p->post_parent );
	$lei_id = $p->post_parent;
	$pt['_lei_nome'] = $lei['lei'] ?? '';
	$caps   = array();
	foreach ( $pt['artigos'] as $a ) {
		if ( $a['capitulo'] ) {
			$caps[] = array( $a['capitulo'], tpl_ancora( $a['rotulo'] ) );
		}
	}
	$h  = '<div class="tpl tpl-parte">';
	$h .= '<p class="tpl-trilha"><a href="' . esc_url( get_permalink( $lei_id ) ) . '">' . esc_html( get_the_title( $lei_id ) ) . '</a> › ' . esc_html( $pt['parte'] . ' › ' . $pt['titulo'] ) . '</p>';
	$h .= '<p class="tpl-lede">' . esc_html( tpl_lede_parte( $pt ) ) . '</p>';
	$h .= '<p class="tpl-cont">' . esc_html( tpl_n( $pt['n'], 'artigo', 'artigos' ) . ' · ' . tpl_n( $pt['questoes'], 'questão no app', 'questões no app' ) ) . ' · texto conferido toda semana com o Planalto</p>';
	if ( count( $caps ) > 1 ) {
		$h .= '<details class="tpl-sumario"><summary>Capítulos deste título</summary><ol>';
		foreach ( $caps as $c ) {
			$h .= '<li><a href="#' . esc_attr( $c[1] ) . '">' . esc_html( $c[0] ) . '</a></li>';
		}
		$h .= '</ol></details>';
	}
	foreach ( $pt['artigos'] as $a ) {
		if ( $a['capitulo'] ) {
			$h .= '<h2 class="tpl-cap">' . esc_html( $a['capitulo'] ) . '</h2>';
		}
		$anc = tpl_ancora( $a['rotulo'] );
		if ( $a['revogado'] ) {
			$h .= '<p class="tpl-revog" id="' . esc_attr( $anc ) . '">' . esc_html( $a['rotulo'] ) . ' · revogado</p>';
			continue;
		}
		$chips = ( $a['questoes'] ? '<span>' . esc_html( tpl_n( $a['questoes'], 'questão no app', 'questões no app' ) ) . '</span>' : '' )
			. ( $a['julgados'] ? '<span>' . esc_html( tpl_n( $a['julgados'], 'julgado', 'julgados' ) ) . '</span>' : '' );
		$acoes = ( $a['comentado'] ? '<a class="tpl-com-link" href="' . esc_url( trailingslashit( get_permalink( $lei_id ) ) . $a['comentado'] . '/' ) . '">Ver artigo comentado</a>' : '' )
			. ( $a['questoes'] ? '<a href="' . esc_url( tpl_link_pratica( $lei, $a['unit'] ) ) . '" rel="nofollow" data-tpl-app="' . esc_attr( $a['unit'] ) . '">' . esc_html( 1 === (int) $a['questoes'] ? 'Praticar a questão no app' : 'Praticar as ' . $a['questoes'] . ' questões no app' ) . '</a>' : '' );
		$h .= '<article class="tpl-art" id="' . esc_attr( $anc ) . '"><header><h3>' . esc_html( $a['rotulo'] . ( $a['rubrica'] ? ' · ' . $a['rubrica'] : '' ) ) . '</h3>' . ( $chips ? '<p class="tpl-chips">' . $chips . '</p>' : '' ) . '</header>'
			. '<div class="tpl-lei tpl-lei--card">' . tpl_lei_html( $a['texto'] ) . '</div>'
			. ( $acoes ? '<p class="tpl-acoes">' . $acoes . '</p>' : '' ) . '</article>';
	}
	$irmas = $lei['partes'] ?? array();
	$pos   = 0;
	foreach ( $irmas as $i => $x ) {
		if ( $x['slug'] === $p->post_name ) {
			$pos = $i;
		}
	}
	$ant = $pos > 0 ? $irmas[ $pos - 1 ] : null;
	$prx = $pos < count( $irmas ) - 1 ? $irmas[ $pos + 1 ] : null;
	$h  .= '<aside class="tpl-cta"><p class="tpl-cta__t">Treine este título no app</p><p>Na Lei seca do app, escolha este título no sumário e responda às questões na ordem da lei, com revisão programada do que você errar.</p><p><a class="tpi-btn" href="' . esc_url( tpl_link_app() ) . '" rel="nofollow">Abrir o app</a></p></aside>';
	$h  .= '<nav class="tpl-nav" aria-label="Partes vizinhas">'
		. ( $ant ? '<a rel="prev" href="' . esc_url( tpl_url_parte( $lei_id, $ant['slug'] ) ) . '"><small>Anterior</small>' . esc_html( $ant['titulo'] . ' · ' . $ant['nome'] ) . '</a>' : '<span></span>' )
		. ( $prx ? '<a rel="next" href="' . esc_url( tpl_url_parte( $lei_id, $prx['slug'] ) ) . '"><small>Próximo</small>' . esc_html( $prx['titulo'] . ' · ' . $prx['nome'] ) . '</a>' : '<span></span>' )
		. '</nav>';
	return $h . ( ! empty( $lei['fonte'] ) ? '<p class="tpl-fonte">' . esc_html( $lei['norma'] ?? '' ) . ' · <a href="' . esc_url( $lei['fonte'] ) . '" rel="noopener" target="_blank">texto oficial no Planalto</a></p>' : '' ) . '</div>';
}

add_filter( 'the_content', function ( $content ) {
	if ( ! is_singular( 'lei_seca' ) || get_the_ID() !== get_queried_object_id() || ! in_the_loop() ) {
		return $content;
	}
	$id = get_the_ID();
	$t  = tpl_tipo( $id );
	return 'lei' === $t ? tpl_pagina_lei( $id ) : ( 'parte' === $t ? tpl_pagina_parte( $id ) : tpl_pagina_artigo( $id ) );
}, 20 );

/* ---------------------------------------------------------------------------
 * 5. Assets e modo embutido (?tp_embed=1, painel do app)
 * ------------------------------------------------------------------------- */
add_action( 'wp_enqueue_scripts', function () {
	if ( ! is_singular( 'lei_seca' ) ) {
		return;
	}
	wp_enqueue_style( 'tp-informativos', TPI_URL . 'assets/tpi.css', array(), TPI_VERSION );
	wp_enqueue_style( 'tp-lei-seca', TPI_URL . 'assets/tpl.css', array( 'tp-informativos' ), TPI_VERSION );
	$cfg = tpi_supabase();
	wp_enqueue_script( 'tp-informativos', TPI_URL . 'assets/tpi.js', array(), TPI_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
	wp_localize_script( 'tp-informativos', 'TPI', array( 'url' => untrailingslashit( $cfg['url'] ), 'key' => $cfg['key'], 'appUrl' => $cfg['appUrl'], 'google' => $cfg['google'] ?? '', 'signup' => ! empty( $cfg['signup'] ), 'rest' => esc_url_raw( rest_url() ) ) );
}, 11 );
add_filter( 'body_class', function ( $c ) {
	if ( is_singular( 'lei_seca' ) ) {
		$c[] = 'tpl-pagina';
		$c[] = 'tpi-pagina'; // esconde o "Escrito por" do tema se o modelo acima não estiver ativo
		if ( tpl_eh_embed() ) {
			$c[] = 'tp-embed';
		}
	}
	return $c;
} );
add_action( 'wp', function () {
	if ( tpl_eh_embed() ) {
		add_filter( 'show_admin_bar', '__return_false' );
	}
} );
add_action( 'wp_head', function () {
	if ( ! tpl_eh_embed() ) {
		return;
	}
	echo '<base target="_blank">' . "\n";
	echo '<style id="tpl-embed">body.tp-embed header.wp-block-template-part,body.tp-embed footer.wp-block-template-part,body.tp-embed .wp-block-post-title,#wpadminbar{display:none!important}html{margin-top:0!important}body.tp-embed main{margin-top:0!important;padding-top:16px!important}</style>' . "\n";
}, 1 );

/* 0.33.1: modelo próprio, como nos cadernos. O "single" do tema traz "Escrito por <usuário> em" (sem data neste
   tipo), tags e "Mais posts"; a assinatura, a trilha e os vizinhos já vêm do plugin. */
add_action( 'init', function () {
	if ( ! function_exists( 'register_block_template' ) ) {
		return;
	}
	register_block_template(
		'tp-informativos//single-lei_seca',
		array(
			'title'       => 'Lei seca comentada',
			'description' => 'Páginas da lei e do artigo comentado.',
			'post_types'  => array( 'lei_seca' ),
			'content'     => '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->
<!-- wp:group {"tagName":"main","style":{"spacing":{"margin":{"top":"var:preset|spacing|50"}}},"layout":{"type":"constrained"}} -->
<main class="wp-block-group" style="margin-top:var(--wp--preset--spacing--50)">
<!-- wp:group {"align":"full","style":{"spacing":{"padding":{"top":"var:preset|spacing|40","bottom":"var:preset|spacing|60"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull" style="padding-top:var(--wp--preset--spacing--40);padding-bottom:var(--wp--preset--spacing--60)">
<!-- wp:post-title {"level":1} /-->
<!-- wp:post-content {"align":"full","layout":{"type":"constrained"}} /-->
</div>
<!-- /wp:group -->
</main>
<!-- /wp:group -->
<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->',
		)
	);
} );

/* ---------------------------------------------------------------------------
 * 6. Índice para o app: unidade da lei → página (botão "Ver artigo comentado")
 * ------------------------------------------------------------------------- */
function tpl_indice() {
	$c = get_transient( 'tpl_indice' );
	if ( is_array( $c ) ) {
		return $c;
	}
	$items = array();
	foreach ( get_posts( array( 'post_type' => 'lei_seca', 'post_status' => 'publish', 'post_parent__not_in' => array( 0 ), 'numberposts' => -1, 'orderby' => 'menu_order', 'order' => 'ASC' ) ) as $p ) {
		$d = tpl_dados( $p->ID );
		if ( empty( $d['unit'] ) ) {
			continue;
		}
		$items[] = array(
			'n' => $d['unit'],             // unidade da lei no app (public/legal/<lei>.json)
			'r' => $d['revisao'] ?? '',     // revisão do texto comentado; diferente da do app = sem botão
			'i' => (int) $p->ID,
			'u' => get_permalink( $p ),     // o app abre com ?tp_embed=1
			't' => get_the_title( $p ),
			'm' => $d['tema'] ?? '',
		);
	}
	set_transient( 'tpl_indice', $items, DAY_IN_SECONDS );
	return $items;
}
add_action( 'rest_api_init', function () {
	register_rest_route( 'tp/v1', '/lei-seca-indice', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true', // só artigos publicados
		'callback'            => function () {
			$res = rest_ensure_response( array( 'v' => 1, 'items' => tpl_indice() ) );
			$res->header( 'Cache-Control', 'public, max-age=3600' );
			$res->header( 'X-LiteSpeed-Cache-Control', 'no-cache' );
			return $res;
		},
	) );
} );

/* ---------------------------------------------------------------------------
 * 7. Página /lei-seca/ ([tp_lei_seca]): lista das leis. Criada uma vez, como o hub dos cadernos.
 * ------------------------------------------------------------------------- */
add_shortcode( 'tp_lei_seca', function () {
	$leis = get_posts( array( 'post_type' => 'lei_seca', 'post_parent' => 0, 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'menu_order', 'order' => 'ASC' ) );
	wp_enqueue_style( 'tp-informativos', TPI_URL . 'assets/tpi.css', array(), TPI_VERSION );
	wp_enqueue_style( 'tp-lei-seca', TPI_URL . 'assets/tpl.css', array( 'tp-informativos' ), TPI_VERSION );
	$h = '<div class="tpl"><ol class="tpl-lista">';
	foreach ( $leis as $p ) {
		$d  = tpl_dados( $p->ID );
		$t  = (array) ( $d['totais'] ?? array() );
		$h .= '<li><a href="' . esc_url( get_permalink( $p ) ) . '"><strong>' . esc_html( $d['sigla'] ?? '' ) . '</strong> <span>' . esc_html( get_the_title( $p ) )
			. '<small>' . esc_html( tpl_n( $t['artigos'] ?? 0, 'artigo', 'artigos' ) . ' · ' . tpl_n( $t['comentados'] ?? 0, 'comentado', 'comentados' ) ) . '</small></span></a></li>';
	}
	return $h . '</ol></div>';
} );
add_action( 'init', function () {
	if ( get_option( 'tpl_hub_criado' ) || ! tpl_arquivos() ) {
		return;
	}
	if ( ! get_page_by_path( 'lei-seca' ) ) {
		wp_insert_post( array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'Lei seca atualizada e comentada',
			'post_name'    => 'lei-seca',
			'post_content' => "<!-- wp:paragraph -->\n<p>As leis mais cobradas em concursos com o texto em vigor, o número de questões e a jurisprudência de cada artigo, e o comentário artigo por artigo.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:shortcode -->\n[tp_lei_seca]\n<!-- /wp:shortcode -->",
			'post_author'  => 1,
		) );
	}
	update_option( 'tpl_hub_criado', 1, false );
}, 40 );

/* Item "Lei seca" no menu do cabeçalho, depois de "Cadernos" (mesma técnica do tpv_menu_v1: roda uma vez). */
add_action( 'init', function () {
	if ( get_option( 'tpl_menu_v1' ) ) {
		return;
	}
	global $wpdb;
	$ancora = '<a href="/cadernos/" class="tp-nav-link">Cadernos</a>';
	$novo   = '<a href="/lei-seca/codigo-penal/" class="tp-nav-link tp-nav-hide" style="white-space:nowrap">Lei seca</a>';
	$feito  = false;
	foreach ( get_posts( array( 'post_type' => 'wp_template_part', 'post_status' => 'any', 'numberposts' => 20, 'suppress_filters' => true ) ) as $p ) {
		$c = $p->post_content;
		if ( false === strpos( $c, $ancora ) || false !== strpos( $c, 'href="/lei-seca/' ) ) {
			continue;
		}
		$wpdb->update( $wpdb->posts, array( 'post_content' => str_replace( $ancora, $ancora . $novo, $c ) ), array( 'ID' => $p->ID ) );
		clean_post_cache( $p->ID );
		$feito = true;
	}
	update_option( 'tpl_menu_v1', $feito ? 'inserido' : 'nao-achou', false );
}, 61 );
