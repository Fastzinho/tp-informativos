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
 *   30/12/2026 (Jonatan, cartão): também vai ao Google, nas leis liberadas em tpl_leis_regua_qualidade(), o artigo
 *   com comentário no formato novo (bloco "secao"), revisado e com tpl_min_palavras() palavras ou mais, mesmo com
 *   menos questões (o GSC mostrou que o número de questões não prevê impressão). Lote 1: CF, CPC e CC.
 * - 0.36.0 (Jonatan, 01/12/2026): formato do caderno. /lei-seca/ é vitrine (busca de artigo em todas as leis e cards);
 *   a página da lei traz a lei inteira (lei-seca/texto/<lei>.json, gerado do app) com sumário e busca do caderno e um
 *   card por artigo. As páginas por Título (0.34) saíram e redirecionam para a âncora. A página da lei vai ao Google só
 *   quando tem artigo comentado.
 * - App: botão "Ver artigo comentado" (simetria com "Ver julgado comentado"). O app lê GET tp/v1/lei-seca-indice
 *   (unidade da lei → endereço e revisão) e abre a página com ?tp_embed=1, que mostra o comentário (tela única desde a 0.39.0)
 *   sem cabeçalho e rodapé do site, fora do índice. Se a revisão do índice não for a mesma do texto que o app tem, o app não mostra
 *   o botão (trava quando a lei muda).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TPL_DIR', dirname( __DIR__ ) . '/lei-seca' );

function tpl_min_questoes() {
	return (int) apply_filters( 'tpl_min_questoes', 4 );
}
/* 30/12/2026: régua de qualidade (lote 1). O CP fica de fora até a medição de ~27/01/2027 (lote 2). */
function tpl_leis_regua_qualidade() {
	return (array) apply_filters( 'tpl_leis_regua_qualidade', array( 'constituicao-federal', 'codigo-de-processo-civil', 'codigo-civil' ) );
}
function tpl_min_palavras() {
	return (int) apply_filters( 'tpl_min_palavras', 250 );
}
/* Palavras do comentário, contadas como o texto_blocos() + palavras() do ferramentas/lei-seca/confere.py. */
function tpl_palavras_comentario( $a ) {
	$out = array();
	foreach ( (array) ( $a['blocos'] ?? array() ) as $b ) {
		$out[] = (string) ( $b['titulo'] ?? '' );
		$out[] = (string) ( $b['texto'] ?? '' );
		foreach ( (array) ( $b['linhas'] ?? array() ) as $l ) {
			foreach ( (array) $l as $c ) {
				$out[] = (string) $c;
			}
		}
		foreach ( (array) ( $b['colunas'] ?? array() ) as $c ) {
			$out[] = (string) $c;
		}
		foreach ( (array) ( $b['itens'] ?? array() ) as $i ) {
			$out[] = is_array( $i ) ? (string) ( $i['texto'] ?? '' ) : '';
		}
		foreach ( (array) ( $b['partes'] ?? array() ) as $pt ) {
			if ( is_array( $pt ) ) {
				$out[] = (string) ( $pt['titulo'] ?? '' );
				foreach ( (array) ( $pt['colunas'] ?? array() ) as $c ) {
					$out[] = (string) $c;
				}
				foreach ( (array) ( $pt['linhas'] ?? array() ) as $l ) {
					foreach ( (array) $l as $c ) {
						$out[] = (string) $c;
					}
				}
			} else {
				$out[] = (string) $pt;
			}
		}
		$out[] = (string) ( $b['enunciado'] ?? '' );
		$out[] = (string) ( $b['explicacao'] ?? '' );
		foreach ( (array) ( $b['alternativas'] ?? array() ) as $c ) {
			$out[] = (string) $c;
		}
	}
	return (int) preg_match_all( '/\w+/u', implode( ' ', $out ) );
}
function tpl_passa_regua_qualidade( $d, $lei ) {
	if ( ! in_array( (string) ( $lei['slug'] ?? '' ), tpl_leis_regua_qualidade(), true ) ) {
		return false;
	}
	$novo = false;
	foreach ( (array) ( $d['blocos'] ?? array() ) as $b ) {
		if ( 'secao' === ( $b['tipo'] ?? '' ) ) {
			$novo = true;
			break;
		}
	}
	return $novo && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $d['revisado_em'] ?? '' ) ) && tpl_palavras_comentario( $d ) >= tpl_min_palavras();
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
/*
 * 28/12/2026 (Jonatan, cartão): formato do comentado pelo tamanho da norma. Lei curta ("formato": "pagina_unica" no
 * JSON) tem uma página só, /lei-seca/<lei>/comentada/, com uma seção por artigo (âncora #art-N); código e lei longa
 * seguem com uma página por artigo. O índice do app e os cards da lei apontam para comentada/?a=art-N#art-N: com "a",
 * a página mostra só aquele artigo (painel do app e gaveta do site) e fica fora do Google (canônico na página inteira).
 */
function tpl_eh_unica( $lei ) {
	return 'pagina_unica' === ( $lei['formato'] ?? '' );
}
function tpl_eh_comentada( $id ) {
	return 'comentada' === tpl_tipo( $id );
}
function tpl_url_com( $permalink, $rotulo ) {
	$anc = tpl_ancora( $rotulo );
	return add_query_arg( 'a', $anc, $permalink ) . '#' . $anc;
}
/* Link relativo do chip "Comentado" (atualiza.py): "art-N-comentado" ganha a barra; "comentada/?a=art-N#art-N" não. */
function tpl_href_com( $rel ) {
	return false !== strpbrk( (string) $rel, '?#' ) ? (string) $rel : $rel . '/';
}
function tpl_sel_artigo() {
	return isset( $_GET['a'] ) ? sanitize_title( wp_unslash( (string) $_GET['a'] ) ) : ''; // phpcs:ignore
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
		// 0.35.0: a lei inteira é cópia do texto oficial; vai ao Google quando já tem comentário (o que a diferencia).
		return (int) ( $d['totais']['comentados'] ?? 0 ) > 0;
	}
	$d   = tpl_dados( $id );
	$lei = tpl_dados( wp_get_post_parent_id( $id ) );
	if ( tpl_eh_comentada( $id ) && is_singular( 'lei_seca' ) && get_queried_object_id() === (int) $id && '' !== tpl_sel_artigo() ) {
		return false; // um artigo só (?a=): o canônico é a página inteira
	}
	if ( ( isset( $d['indexar'] ) && false === $d['indexar'] ) || ( isset( $lei['indexar'] ) && false === $lei['indexar'] ) ) {
		return false;
	}
	return (int) ( $d['questoes'] ?? 0 ) >= tpl_min_questoes() || ( ! tpl_eh_comentada( $id ) && tpl_passa_regua_qualidade( $d, $lei ) );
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
	// 0.65.1: com ~300 leis a sincronização passa de 2 min; trava atômica (add_option falha se já existe) e de 15 min,
	// senão duas requisições sincronizam juntas e o WordPress cria cópias "-2".
	$trava = get_option( 'tpl_sync_trava_ts' );
	if ( $trava && time() - (int) $trava < 15 * MINUTE_IN_SECONDS ) {
		return;
	}
	delete_option( 'tpl_sync_trava_ts' );
	if ( ! add_option( 'tpl_sync_trava_ts', time(), '', false ) ) {
		return;
	}
	set_transient( 'tpl_sync_trava', 1, 15 * MINUTE_IN_SECONDS );
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 600 ); // phpcs:ignore
	}
	$ok     = true;
	$slugs  = array();
	foreach ( tpl_arquivos() as $f ) {
		$ok      = tpl_sincroniza( $f ) && $ok;
		$c       = json_decode( (string) file_get_contents( $f ), true );
		$slugs[] = sanitize_title( (string) ( $c['slug'] ?? '' ) );
	}
	// Lei que não tem arquivo (inclusive as cópias "-2" da corrida de 10/12/2026) sai do ar.
	if ( $ok ) {
		$visto = array();
		foreach ( get_posts( array( 'post_type' => 'lei_seca', 'post_parent' => 0, 'post_status' => array( 'publish', 'draft', 'private' ), 'numberposts' => -1, 'orderby' => 'ID', 'order' => 'ASC', 'meta_key' => 'tpl_tipo', 'meta_value' => 'lei' ) ) as $p ) {
			if ( ! in_array( $p->post_name, $slugs, true ) ) {
				if ( 'publish' === $p->post_status ) {
					wp_update_post( array( 'ID' => $p->ID, 'post_status' => 'draft' ) );
				}
			} elseif ( isset( $visto[ $p->post_name ] ) ) {
				// Duas leis com o mesmo endereço (corrida de 10/12/2026): fica a mais antiga, a outra vai para a lixeira.
				wp_trash_post( $p->ID );
			} else {
				$visto[ $p->post_name ] = $p->ID;
			}
		}
	}
	delete_option( 'tpl_sync_trava_ts' );
	if ( $ok ) {
		update_option( 'tpl_sync_assinatura', $sig, true );
	}
	delete_transient( 'tpl_indice' );
	delete_transient( 'tpl_busca' );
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

function tpl_prep( $lei ) {
	return ( $lei['prep'] ?? 'do' ) . ' ';
}
function tpl_titulo_artigo( $a, $lei ) {
	return $a['rotulo'] . ' ' . tpl_prep( $lei ) . $lei['lei'] . ' comentado';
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
	$vistos  = array();
	$unica   = tpl_eh_unica( $c );
	$prontos = array();
	foreach ( array_values( $artigos ) as $i => $a ) {
		if ( empty( $a['slug'] ) || empty( $a['rotulo'] ) ) {
			continue;
		}
		$pronto = ! empty( $a['resumo'] ) && empty( $a['revisao_pendente'] );
		if ( $unica ) {
			if ( $pronto ) {
				$prontos[] = $a; // lei curta: os artigos vão para a página única, sem página própria
			}
			continue;
		}
		$slug   = sanitize_title( $a['slug'] );
		if ( $pronto ) {
			$vistos[] = $slug;
		}
		tpl_upsert( $slug, $lei_id, tpl_titulo_artigo( $a, $c ), $a['resumo'] ?? '', $i + 1, 'artigo', $a, $pronto ? 'publish' : 'draft' );
	}
	if ( $unica ) {
		$com   = (array) ( $c['comentada'] ?? array() );
		$dados = array_merge( $com, array( 'artigos' => $prontos, 'questoes' => 0 ) );
		foreach ( $prontos as $a ) {
			$dados['questoes'] += (int) ( $a['questoes'] ?? 0 );
		}
		$ok_pg = $prontos && ! empty( $com['resumo'] );
		tpl_upsert( 'comentada', $lei_id, (string) ( $com['titulo'] ?? ( ( $c['norma'] ?? $c['lei'] ) . ' comentada' ) ), $com['resumo'] ?? '', 0, 'comentada', $dados, $ok_pg ? 'publish' : 'draft' );
	}
	// 0.35.0: a lei inteira fica numa página só (como o caderno); as antigas páginas por Título saem do ar e
	// redirecionam para a âncora do Título (tpl_redireciona_parte).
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
function tpl_nome_parte( $pt ) {
	return trim( $pt['titulo'] . ( '' !== (string) $pt['nome'] && $pt['nome'] !== $pt['titulo'] ? ' · ' . $pt['nome'] : '' ) );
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
/* 0.35.0: /lei-seca/<lei>/<parte>/ (páginas por Título até a 0.34) → /lei-seca/<lei>/#<titulo>, com 301. */
add_action( 'template_redirect', function () {
	if ( ! is_404() ) {
		return;
	}
	$path = trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' );
	if ( ! preg_match( '#^lei-seca/([a-z0-9-]+)/([a-z0-9-]+)$#', $path, $m ) ) {
		return;
	}
	$lei = tpl_post_por( $m[1], 0 );
	if ( ! $lei || 'publish' !== $lei->post_status ) {
		return;
	}
	// 31/12/2026: /lei-seca/<lei>/comentada/ de lei sem página única (Código Penal, Crimes Ambientais) volta para a
	// própria lei. Antes o palpite do WordPress levava à "comentada" de outra norma (Código de Ética do TJPB).
	// 302: a lei pode virar página única depois (Código Penal é reavaliado em 15/01/2027).
	if ( 'comentada' === $m[2] ) {
		wp_safe_redirect( get_permalink( $lei ), 302 );
		exit;
	}
	$d    = tpl_dados( $lei->ID );
	$novo = (string) ( $d['slugs_antigos'][ $m[2] ] ?? '' );
	foreach ( (array) ( $d['partes'] ?? array() ) as $pt ) {
		$novo = $novo ? $novo : ( $pt['slug'] === $m[2] ? $pt['slug'] : '' );
	}
	if ( $novo ) {
		wp_safe_redirect( get_permalink( $lei ) . '#' . $novo, 301 );
		exit;
	}
}, 1 );
/*
 * 31/12/2026: o palpite de URL do WordPress (redirect_guess_404_permalink) procura o slug em qualquer norma e
 * levava /lei-seca/<lei>/<x>/ para a página de outra lei. Em /lei-seca/<lei>/<x>/ o palpite fica dentro da lei pedida:
 * uma página dela cujo slug começa com <x>; sem isso, a própria lei.
 */
add_filter( 'pre_redirect_guess_404_permalink', function ( $pre ) {
	$path = trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' );
	if ( null !== $pre || ! preg_match( '#^lei-seca/([a-z0-9-]+)/([a-z0-9-]+)$#', $path, $m ) ) {
		return $pre;
	}
	$lei = tpl_post_por( $m[1], 0 );
	if ( ! $lei || 'publish' !== $lei->post_status ) {
		return $pre;
	}
	global $wpdb;
	$filho = $wpdb->get_var( $wpdb->prepare(
		"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'lei_seca' AND post_status = 'publish' AND post_parent = %d AND post_name LIKE %s ORDER BY menu_order LIMIT 1",
		$lei->ID,
		$wpdb->esc_like( $m[2] ) . '%'
	) );
	return $filho ? get_permalink( (int) $filho ) : get_permalink( $lei );
} );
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
/*
 * 29/12/2026: o Rank Math calcula quantas páginas o sitemap da lei seca tem pelo total de posts publicados e só depois
 * tira os não indexáveis no filtro entry acima. Com ~2/3 dos posts fora do Google, as últimas páginas ficavam vazias
 * e davam 404 (lei_seca-sitemap12 e 13 no índice). Aqui os não indexáveis saem da própria consulta, na contagem e na
 * listagem, e o índice passa a ter só páginas com URL. O filtro entry continua como rede de segurança.
 * A lista é guardada por assinatura da sincronização (muda quando um JSON da lei seca muda) e por um dia.
 */
function tpl_ids_fora_do_sitemap() {
	$chave = 'tpl_sitemap_fora_' . md5( (string) get_option( 'tpl_sync_assinatura' ) . TPI_VERSION );
	$ids   = get_transient( $chave );
	if ( is_array( $ids ) ) {
		return $ids;
	}
	$ids   = array();
	$todos = get_posts( array( 'post_type' => 'lei_seca', 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids', 'no_found_rows' => true, 'suppress_filters' => true ) );
	foreach ( $todos as $id ) {
		if ( ! tpl_indexavel( $id ) ) {
			$ids[] = (int) $id;
		}
	}
	set_transient( $chave, $ids, DAY_IN_SECONDS );
	return $ids;
}
function tpl_sitemap_where( $where, $tipo ) {
	if ( 'lei_seca' !== ( is_array( $tipo ) ? reset( $tipo ) : $tipo ) ) {
		return $where;
	}
	$ids = array_filter( array_map( 'intval', tpl_ids_fora_do_sitemap() ) );
	return $ids ? $where . ' AND p.ID NOT IN (' . implode( ',', $ids ) . ')' : $where;
}
add_filter( 'rank_math/sitemap/post_count/where', 'tpl_sitemap_where', 10, 2 );
add_filter( 'rank_math/sitemap/get_posts/where', 'tpl_sitemap_where', 10, 2 );

add_filter( 'rank_math/frontend/title', function ( $title ) {
	if ( ! is_singular( 'lei_seca' ) ) {
		return $title;
	}
	$id = get_queried_object_id();
	if ( tpl_eh_lei( $id ) ) {
		return get_the_title( $id ) . ' com questões e jurisprudência por artigo';
	}
	if ( tpl_eh_comentada( $id ) ) {
		return get_the_title( $id ); // o título já traz o tema entre parênteses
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
	if ( tpl_eh_lei( $id ) ) {
		return tpl_descricao_lei( $d );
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
		'description'         => tpl_eh_lei( $id ) ? tpl_descricao_lei( $d ) : wp_strip_all_tags( (string) ( $d['descricao'] ?? $d['resumo'] ?? '' ) ),
		'datePublished'       => get_post_time( 'c', true, $id ),
		'dateModified'        => get_post_modified_time( 'c', true, $id ),
		'author'              => $pessoa,
		'publisher'           => array( '@type' => 'Organization', 'name' => get_bloginfo( 'name' ), 'url' => home_url( '/' ) ),
		'mainEntityOfPage'    => $url,
		'inLanguage'          => 'pt-BR',
		'isAccessibleForFree' => true,
	);
	if ( tpl_eh_comentada( $id ) ) {
		$lei          = tpl_dados( wp_get_post_parent_id( $id ) );
		$art['about'] = array( '@type' => 'Legislation', 'name' => (string) ( $lei['norma'] ?? '' ), 'legislationIdentifier' => (string) ( $lei['id_app'] ?? '' ) );
	} elseif ( ! tpl_eh_lei( $id ) ) {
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
/*
 * Jonatan, 17/12/2026: âncora em cada dispositivo do texto da lei do comentado, para o link do caderno ou
 * de outro comentário ("art. 121, § 2º, IV, do CP") abrir a gaveta e a página no ponto exato. Esquema do id:
 * d-caput, d-p2 (§ 2º), d-p2a (§ 2º-A), d-pu (parágrafo único), d-i4 (inciso IV do caput), d-p2-i4, d-p2-i7-a
 * (alínea). O mesmo esquema sai de tpla_frag() (includes/links-artigos.php, onde fica tpl_romano()). O Google ignora o "#": é só leitura.
 */
/* Id do dispositivo de uma linha do texto da lei; $st guarda o parágrafo e o inciso em curso. '' = sem id. */
function tpl_disp_id( $p, &$st ) {
	if ( preg_match( '/^Art\.\s*\d/u', $p ) ) {
		$st = array( 'par' => '', 'inc' => '' );
		return 'd-caput';
	}
	if ( preg_match( '/^§\s*(\d+)\s*[º°o]?(?:-([A-Z]))?/u', $p, $m ) ) {
		$st = array( 'par' => 'p' . $m[1] . strtolower( $m[2] ?? '' ), 'inc' => '' );
		return 'd-' . $st['par'];
	}
	if ( preg_match( '/^Parágrafo único/u', $p ) ) {
		$st = array( 'par' => 'pu', 'inc' => '' );
		return 'd-pu';
	}
	if ( preg_match( '/^([IVXLC]+)(?:-([A-Z]))?\s*[-–—]/u', $p, $m ) ) {
		$st['inc'] = ( '' !== $st['par'] ? $st['par'] . '-' : '' ) . 'i' . tpl_romano( $m[1] ) . strtolower( $m[2] ?? '' );
		return 'd-' . $st['inc'];
	}
	if ( preg_match( '/^([a-z])\)/u', $p, $m ) ) {
		$base = '' !== $st['inc'] ? $st['inc'] : $st['par'];
		return 'd-' . ( '' !== $base ? $base . '-' : '' ) . $m[1];
	}
	return '';
}

function tpl_lei_html( $texto ) {
	$h   = '';
	$st  = array( 'par' => '', 'inc' => '' );
	$ids = array();
	foreach ( preg_split( "/\n\n+/", (string) $texto ) as $p ) {
		$p = trim( $p );
		if ( '' === $p ) {
			continue;
		}
		$id = tpl_disp_id( $p, $st );
		if ( '' !== $id && isset( $ids[ $id ] ) ) {
			$id = ''; // repetido (texto com dois "§ 1º", por exemplo): fica só o primeiro
		}
		$ids[ $id ] = 1;
		$ia = '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '';
		$nota = '';
		if ( preg_match( '/\s*(\((?:Artigo|Par[áa]grafo|Inciso|Al[íi]nea|Reda[çc][ãa]o|Inclu[íi]d|Acrescid|Vide)[^()]*(?:\([^()]*\)[^()]*)*\))\s*$/u', $p, $m ) ) {
			$nota = $m[1];
			$p    = trim( substr( $p, 0, -strlen( $m[0] ) ) );
		}
		if ( preg_match( '/^(Art\.\s*\d{1,3}(?:\.\d{3})*[º°]?(?:-[A-Z])?\.?|§\s*\d+[º°]?|Parágrafo único\.?|Pena(?=\s*[-–]))(.*)$/su', $p, $m ) ) {
			$h .= '<p class="tpl-d"' . $ia . '><strong>' . esc_html( $m[1] ) . '</strong>' . esc_html( $m[2] );
		} elseif ( ! preg_match( '/[.:;,)]$/u', $p ) && mb_strlen( $p ) < 90 && ! preg_match( '/^([IVXLC]+\s*-|[a-z]\))/u', $p ) ) {
			$h .= '<p class="tpl-rub">' . esc_html( $p );
		} else {
			$h .= '<p class="tpl-d' . ( preg_match( '/^[a-z]\)/u', $p ) ? ' tpl-ali' : ( preg_match( '/^[IVXLC]+(?:-[A-Z])?\s*[-–—]/u', $p ) ? ' tpl-inc' : '' ) ) . '"' . $ia . '>' . esc_html( $p );
		}
		$h .= ( $nota ? ' <small class="tpl-nota">' . ( function_exists( 'tpln_nota' ) ? tpln_nota( $nota ) : esc_html( $nota ) ) . '</small>' : '' ) . '</p>';
	}
	return $h;
}

/*
 * 0.41.0: texto do artigo no card da página da lei, dividido em dispositivos EXATAMENTE como o app divide
 * (lines() e lineText() em src/components/study/legal-library.tsx): o texto de cada <p> é o "texto canônico" do
 * dispositivo (rótulo + espaço + texto com as notas). É nele que o grifo do app guarda a posição, então o grifo
 * feito aqui aparece no mesmo lugar no app e vice-versa (tplg.js). Mudou a divisão no app, muda aqui; o teste
 * ferramentas/lei-seca/testa-grifos.mjs compara as duas com o texto de todas as leis.
 */
function tpl_trim_js( $s ) {
	return preg_replace( '/^[\s\x{00A0}\x{FEFF}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}]+|[\s\x{00A0}\x{FEFF}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}]+$/u', '', (string) $s );
}
function tpl_linhas_dados( $texto ) {
	$t   = preg_replace( '/(\d)o(?![\p{L}\d])/u', '$1º', (string) $texto ); // ordinals() do app
	$out = array();
	foreach ( explode( "\n\n", $t ) as $l ) {
		if ( '' === $l ) {
			continue;
		}
		$t2   = tpl_trim_js( $l );
		$kind = 'p';
		$rot  = '';
		$m    = null;
		$S    = '[\s\x{00A0}\x{FEFF}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}]';
		if ( preg_match( '/^(Art(?:igo)?\.?' . $S . '*\d[\d.]*' . $S . '*[º°o]?(?:' . $S . '*[-–]' . $S . '*[A-Z]+)?\.?)' . $S . '*[-–]?' . $S . '*/u', $t2, $m ) ) {
			$kind = 'caput';
		} elseif ( preg_match( '/^(§' . $S . '*\d+[º°o]?(?:' . $S . '*[-–]' . $S . '*[A-Z]+)?\.?|Par[áa]grafo [úu]nico\.?)' . $S . '*[-–]?' . $S . '*/iu', $t2, $m ) ) {
			$kind = 'par';
		} elseif ( preg_match( '/^([IVXLCDM]+(?:' . $S . '*[-–]' . $S . '*[A-Z]+)?' . $S . '*[-–—])' . $S . '*/u', $t2, $m ) ) {
			$kind = 'inc';
		} elseif ( preg_match( '/^([a-z]\))' . $S . '*/u', $t2, $m ) ) {
			$kind = 'ali';
		} elseif ( preg_match( '/^(\d+[.)])' . $S . '+/u', $t2, $m ) ) {
			$kind = 'item';
		} elseif ( preg_match( '/^(Pena' . $S . '*[-–—:])' . $S . '*/u', $t2, $m ) ) {
			$kind = 'pena';
		} else {
			$m    = null;
			$core = tpl_trim_js( preg_replace( '/' . $S . '*\([^()]*\)' . $S . '*$/u', '', $t2 ) );
			if ( preg_match( '/^[A-ZÁÉÍÓÚÂÊÔÃÕÇ]/u', $core ) && tpl_len_js( $core ) <= 160 && ! preg_match( '/[.;:,–"”-]$/u', $core ) ) {
				$kind = 'sub';
			}
		}
		if ( $m ) {
			$rot  = $m[1];
			$body = substr( $t2, strlen( $m[0] ) );
		} else {
			$body = $t2;
		}
		$parts = preg_split( '/(\((?:[^()]|\([^()]*\))*\))/u', $body, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
		$out[] = array( 'kind' => $kind, 'rot' => $rot, 'parts' => $parts ? $parts : array() );
	}
	return $out;
}
/* Tamanho como o JavaScript conta (unidades UTF-16), para a regra "até 160" do app. */
function tpl_len_js( $s ) {
	return (int) ( strlen( (string) mb_convert_encoding( (string) $s, 'UTF-16LE', 'UTF-8' ) ) / 2 );
}
/* 0.53.0: caminho do dispositivo para os selos ('caput', '§ 2º-A', 'Parágrafo único', '§ 1º, IV'), igual ao selos.py. */
function tpl_rot_norm( $r ) {
	$r = trim( preg_replace( '/[\s\x{00A0}]+/u', ' ', (string) $r ) );
	$r = trim( preg_replace( '/[.\-–—\s]+$/u', '', $r ) );
	$r = preg_replace( '/^§\s*/u', '§ ', $r );
	$r = preg_replace( '/(\d)[°o]/u', '$1º', $r );
	$r = preg_replace( '/\s*[-–]\s*/u', '-', $r );
	return preg_match( '/^par[áa]grafo/iu', $r ) ? 'Parágrafo único' : $r;
}
function tpl_linhas_lei( $texto, $marcas = array() ) {
	$classe = array( 'inc' => 'tpl-d tpl-inc', 'ali' => 'tpl-d tpl-ali', 'sub' => 'tpl-rub' );
	$h      = '';
	$par    = 'caput';
	$inc    = '';
	foreach ( tpl_linhas_dados( $texto ) as $x ) {
		$sel = '';
		if ( $marcas ) {
			if ( 'caput' === $x['kind'] ) {
				$par = 'caput';
				$inc = '';
			} elseif ( 'par' === $x['kind'] ) {
				$par = tpl_rot_norm( $x['rot'] );
				$inc = '';
			} elseif ( 'inc' === $x['kind'] ) {
				$inc = tpl_rot_norm( $x['rot'] );
			}
			$t = (array) ( $marcas[ $par ] ?? array() );
			if ( '' !== $inc && in_array( $x['kind'], array( 'inc', 'ali', 'item' ), true ) ) {
				$t = array_merge( $t, (array) ( $marcas[ $par . ', ' . $inc ] ?? array() ) );
			}
			$sel = $t ? ' data-tpl-selos="' . esc_attr( implode( ' ', array_unique( $t ) ) ) . '"' : '';
		}
		$h .= '<p class="' . ( $classe[ $x['kind'] ] ?? 'tpl-d' ) . '"' . $sel . '>' . ( '' !== $x['rot'] ? '<strong>' . esc_html( $x['rot'] ) . '</strong> ' : '' );
		foreach ( $x['parts'] as $pt ) {
			$h .= preg_match( '/^\((?=[^)]*(reda[çc][ãa]o|inclu[íi]d|acrescid|acrescentad|transformad|revogad|vide|vig[êe]ncia|nome jur[íi]dico|regulamento|vetad|renumerad|promulga|execu[çc][ãa]o suspensa|declara|convers[ãa]o|alterad|cancelad|suprimid|publicad|em vigor))/iu', $pt ) ? '<small class="tpl-nota">' . ( function_exists( 'tpln_nota' ) ? tpln_nota( $pt ) : esc_html( $pt ) ) . '</small>' : esc_html( $pt );
		}
		$h .= '</p>';
	}
	return $h;
}

function tpl_tabela( $b ) {
	$h = '<div class="tpl-tab"><table>';
	if ( ! empty( $b['colunas'] ) ) {
		$h .= '<thead><tr>';
		foreach ( $b['colunas'] as $c ) {
			$h .= '<th scope="col">' . tpl_md_inline( $c ) . '</th>';
		}
		$h .= '</tr></thead>';
	}
	$h .= '<tbody>';
	foreach ( (array) ( $b['linhas'] ?? array() ) as $l ) {
		$h .= '<tr>';
		foreach ( array_values( (array) $l ) as $i => $c ) {
			$h .= 0 === $i ? '<th scope="row">' . tpl_md_inline( $c ) . '</th>' : '<td>' . tpl_md_inline( $c ) . '</td>';
		}
		$h .= '</tr>';
	}
	return $h . '</tbody></table></div>';
}

/* 0.59.0 (Jonatan, 09/12/2026: "comentar é fazer o iniciante entender o dispositivo"). Formato do modelo do art. 470:
   seções numeradas com parágrafos, listas, negrito e tabelas no meio do texto, e a questão para fixação.
   Marcação mínima: linha em branco separa parágrafos, linha que começa com "- " vira item de lista, **x** vira negrito. */
function tpl_md( $t ) {
	$h = '';
	foreach ( preg_split( '/\n\s*\n/u', trim( (string) $t ) ) as $par ) {
		$linhas = preg_split( '/\n/u', trim( $par ) );
		$lista  = '';
		$texto  = array();
		foreach ( $linhas as $l ) {
			if ( preg_match( '/^-\s+(.*)$/u', $l, $m ) ) {
				$lista .= '<li>' . tpl_md_inline( $m[1] ) . '</li>';
			} else {
				$texto[] = tpl_md_inline( $l );
			}
		}
		if ( $texto ) {
			$h .= '<p>' . implode( ' ', $texto ) . '</p>';
		}
		if ( '' !== $lista ) {
			$h .= '<ul class="tpl-lista">' . $lista . '</ul>';
		}
	}
	return $h;
}
/* 30/12/2026 (Jonatan, print do art. 9º da LIA): o negrito **x** aparecia cru nas tabelas, no "Para memorizar" e na pegadinha,
   que usavam esc_html. Todo texto de bloco passa por aqui; ferramentas/lei-seca/testa-negrito.php renderiza tudo e reprova "**" na página. */
function tpl_md_inline( $t ) {
	return preg_replace( '/\*\*(.+?)\*\*/u', '<strong>$1</strong>', esc_html( $t ) );
}
function tpl_fixacao( $b ) {
	$h = '<section class="tpl-sec tpl-fix"><h2>' . esc_html( $b['titulo'] ?? 'Questão para fixação' ) . '</h2>' . tpl_md( $b['enunciado'] ?? '' ) . '<ol class="tpl-alt" type="A">';
	foreach ( (array) ( $b['alternativas'] ?? array() ) as $alt ) {
		// 0.71.0: a lista já numera em letra (type="A"); as leis novas trazem "A) ..." no texto (o confere delas exige),
		// o que mostrava "A. A) ...". Tira o prefixo só na tela.
		$h .= '<li>' . tpl_md_inline( preg_replace( '/^\s*\(?[A-E][\).]\s+/u', '', (string) $alt ) ) . '</li>';
	}
	$h .= '</ol><details class="tpl-gab"><summary>Ver gabarito</summary><p><strong>Gabarito: ' . esc_html( $b['gabarito'] ?? '' ) . '.</strong></p>'
		. ( ! empty( $b['explicacao'] ) ? tpl_md( $b['explicacao'] ) : '' ) . '</details>';
	return $h . '</section>';
}

function tpl_bloco( $b ) {
	$tit = esc_html( $b['titulo'] ?? '' );
	switch ( $b['tipo'] ?? '' ) {
		case 'contexto':
			return false !== strpos( (string) ( $b['texto'] ?? '' ), "\n" ) || false !== strpos( (string) ( $b['texto'] ?? '' ), '**' )
				? '<div class="tpl-lede">' . tpl_md( $b['texto'] ?? '' ) . '</div>'
				: '<p class="tpl-lede">' . esc_html( $b['texto'] ?? '' ) . '</p>';
		case 'secao':
			$h = '<section class="tpl-sec" id="' . esc_attr( sanitize_title( $b['titulo'] ?? '' ) ) . '"><h2>' . $tit . '</h2>';
			foreach ( (array) ( $b['partes'] ?? array() ) as $pt ) {
				$h .= is_array( $pt ) ? ( ! empty( $pt['titulo'] ) ? '<h3>' . esc_html( $pt['titulo'] ) . '</h3>' : '' ) . tpl_tabela( $pt ) : tpl_md( $pt );
			}
			return $h . '</section>';
		case 'fixacao':
			return tpl_fixacao( $b );
		case 'exemplo':
			return '<section class="tpl-sec"><h2>Exemplo prático</h2><p>' . tpl_md_inline( $b['texto'] ?? '' ) . '</p></section>';
		case 'texto':
			return '<section class="tpl-sec" id="' . esc_attr( sanitize_title( $b['titulo'] ?? '' ) ) . '"><h2>' . $tit . '</h2><p>' . tpl_md_inline( $b['texto'] ?? '' ) . '</p></section>';
		case 'tabela':
			return '<section class="tpl-sec"><h2>' . ( $tit ? $tit : 'Quadro' ) . '</h2>' . tpl_tabela( $b ) . '</section>';
		case 'nao_confunda':
			return '<section class="tpl-sec"><h2>Não confunda</h2>' . tpl_tabela( $b ) . '</section>';
		case 'memorizar':
			$h = '<section class="tpl-sec tpl-mem"><h2>Para memorizar</h2><ul>';
			foreach ( (array) ( $b['itens'] ?? array() ) as $i ) {
				$h .= '<li>' . tpl_md_inline( $i['texto'] ?? '' ) . '</li>';
			}
			return $h . '</ul></section>';
		case 'pegadinha':
			return '<p class="tpl-peg"><strong>Pegadinha:</strong> ' . tpl_md_inline( $b['texto'] ?? '' ) . '</p>';
	}
	return '';
}

/* 0.39.0 (Jonatan, 01/12/2026): um ponto, um lugar. O julgado já explicado num bloco não é transcrito de novo:
   vira só o link da fonte. A lista inteira fica para os que nenhum bloco citou. */
function tpl_juris_citado( $d, $j ) {
	$chave = trim( preg_replace( '/^(STF|STJ|TST|TSE|TNU)\s*,\s*/u', '', (string) ( $j['quem'] ?? '' ) ) );
	if ( '' === $chave ) {
		return false;
	}
	$txt = '';
	foreach ( (array) ( $d['blocos'] ?? array() ) as $b ) {
		$txt .= ' ' . ( $b['titulo'] ?? '' ) . ' ' . ( $b['texto'] ?? '' );
		foreach ( (array) ( $b['linhas'] ?? array() ) as $l ) {
			$txt .= ' ' . implode( ' ', (array) $l );
		}
		foreach ( (array) ( $b['itens'] ?? array() ) as $i ) {
			$txt .= ' ' . ( $i['texto'] ?? '' );
		}
		foreach ( (array) ( $b['partes'] ?? array() ) as $pt ) {
			$txt .= ' ' . ( is_array( $pt ) ? implode( ' ', array_map( function ( $l ) { return implode( ' ', (array) $l ); }, (array) ( $pt['linhas'] ?? array() ) ) ) : $pt );
		}
	}
	return false !== mb_stripos( $txt, $chave );
}

function tpl_juris( $d ) {
	if ( empty( $d['juris'] ) ) {
		return '';
	}
	$lista  = '';
	$fontes = array();
	foreach ( $d['juris'] as $j ) {
		if ( tpl_juris_citado( $d, $j ) ) {
			if ( ! empty( $j['url'] ) ) {
				$fontes[] = '<a href="' . esc_url( $j['url'] ) . '" rel="noopener" target="_blank">' . esc_html( $j['quem'] ?? '' ) . '</a>';
			}
			continue;
		}
		$lista .= '<li><p class="tpl-quem">' . esc_html( $j['quem'] ?? '' ) . '</p><p>' . esc_html( $j['texto'] ?? '' ) . '</p>'
			. ( ! empty( $j['url'] ) ? '<a href="' . esc_url( $j['url'] ) . '" rel="noopener" target="_blank">Fonte oficial</a>' : '' ) . '</li>';
	}
	$h = $lista ? '<section class="tpl-sec tpl-juris"><h2>Jurisprudência sobre o artigo</h2><ul>' . $lista . '</ul></section>' : '';
	return $h . ( $fontes ? '<p class="tpl-fontes">Fonte oficial: ' . implode( ' · ', $fontes ) . '</p>' : '' );
}

function tpl_comentado( $d ) {
	$h = '';
	foreach ( (array) ( $d['blocos'] ?? array() ) as $b ) {
		$h .= tpl_bloco( $b );
	}
	return tpl_comentado_links( $h, $d ) . tpl_juris( $d );
}

/*
 * 16/12/2026 (pedido do Jonatan: "faltando linkagem interna nos artigos comentados"): os mesmos links automáticos dos
 * cadernos, agora no comentário. Sem rotina de IA e só para página publicada (mapas de cada include), como lá:
 * - artigo citado com a lei ("art. 5º da CF") ou da própria lei sem o nome dela ("art. 157", no comentário do CP) vai
 *   ao artigo comentado; a menção sem lei não vira link se outra lei aparece logo depois (regra do tpla_texto);
 *   o próprio artigo não se linka; no máximo TPLA_MAX por página;
 * - processo com julgado comentado no site ("REsp 1.234.567") vai ao informativo comentado (links-julgados.php);
 *   "(STJ)" sem processo não tem alvo: a correção é no texto (origem do julgado, lei-seca/LEIA-ME.md);
 * - "Lei 15.397/2026" com página comentada vai a ela (links-normas.php).
 */
function tpl_comentado_links( $h, $d ) {
	$unit = (string) ( $d['unit'] ?? '' );
	if ( function_exists( 'tpla_linkar' ) && function_exists( 'tpl_por_unit' ) && false !== ( $k = strpos( $unit, '-art-' ) ) ) {
		$pre  = substr( $unit, 0, $k + 5 );
		$disp = array_values( array_filter( array_keys( tpl_por_unit() ), function ( $u ) use ( $pre ) {
			return 0 === strpos( $u, $pre );
		} ) );
		$ctx  = tpla_ctx( $disp );
		$ctx['ja'][ $unit ] = 1;
		$h = tpla_linkar( $h, $ctx );
	}
	if ( function_exists( 'tplj_linkar' ) ) {
		$h = tplj_linkar( $h );
	}
	if ( function_exists( 'tpln_linkar' ) ) {
		$h = tpln_linkar( $h );
	}
	return $h;
}

/* 28/12/2026 (Jonatan: "as leis comentadas também refletirem isso"): caixa "Marcar como lido" do artigo comentado. Chega
   vazia e o tpi.js monta (caixasLeiCom). Grava o MESMO registro "law:<unit>" do card da página da lei e do "Já li" do app, na
   redação comentada (revisao): ler o comentário marca o artigo como lido na Lei seca e no Meu plano do app. $topo = botão
   compacto; sem ele, a caixa "Terminou a leitura?" do fim. */
function tpl_caixa_lido( $a, $topo = false ) {
	if ( empty( $a['unit'] ) ) {
		return '';
	}
	return '<div class="tpi-lido tpl-lido-com' . ( $topo ? ' tpi-lido--topo' : '' ) . '" data-tpl-unit="' . esc_attr( $a['unit'] ) . '" data-tpl-rev="' . esc_attr( $a['revisao'] ?? '' ) . '" data-tpl-rotulo="' . esc_attr( $a['rotulo'] ?? '' ) . '" hidden></div>';
}

function tpl_link_app() {
	return home_url( '/estudar/' ); // 22/12/2026: sem modo visitante.
}

function tpl_pagina_artigo( $id ) {
	$p   = get_post( $id );
	$d   = tpl_dados( $id );
	$lei = tpl_dados( $p->post_parent );
	// 0.53.0: os selos do artigo também na página do comentado (e no painel do app, que abre esta página).
	$selos = function_exists( 'tpls_do_artigo' ) ? tpls_do_artigo( $lei['slug'] ?? '', $d['unit'] ?? '', $d['revisao'] ?? '' ) : array();
	$sbox  = '';
	if ( $selos ) {
		list( $sul, $spop ) = tpls_html( $selos, 'c', $d['rotulo'] ?? '' );
		$sbox = tpls_sprite() . '<div class="tpl-selos-box">' . $sul . $spop . '</div>' . tpls_script();
	}
	if ( tpl_eh_embed() ) {
		// 0.39.0 (Jonatan, 01/12/2026): tela única. Saíram as abas Resumo | Comentado, o "Ler o comentário completo"
		// e o "Em resumo", que repetiam a lei e o próprio comentário. O texto da lei fica recolhido no topo.
		return '<div class="tpl tpl-embed-wrap"><p class="tpl-kicker">Artigo comentado</p><h1 class="tpl-h1">' . esc_html( $d['rotulo'] . ' ' . tpl_prep( $lei ) . $lei['sigla'] ) . ( ! empty( $d['tema'] ) ? ' · ' . esc_html( $d['tema'] ) : '' ) . '</h1>'
			. tpl_caixa_lido( $d, true ) . $sbox . '<details class="tpl-lei tpl-lei--dobra" open><summary>Texto da lei' . ( ! empty( $d['rubrica'] ) ? ' · ' . esc_html( $d['rubrica'] ) : '' ) . '</summary>' . tpl_lei_html( $d['texto'] ?? '' ) . '</details>'
			. '<div class="tpl-com">' . tpl_comentado( $d ) . '</div>' . tpl_caixa_lido( $d ) . '</div>';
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
		. ( $parte ? ' › <a href="' . esc_url( get_permalink( $p->post_parent ) . '#' . tpl_ancora( $d['rotulo'] ?? '' ) ) . '">Ver no texto da lei</a>' : '' ) . '</p>';
	$h .= tpi_byline( array( array( 'atualizado em', get_the_modified_date( 'Y-m-d', $id ) ), array( 'conferido com o texto em vigor em', (string) ( $d['revisado_em'] ?? '' ) ) ) );
	$h .= '<section class="tpl-lei" aria-label="Texto da lei"><p class="tpl-rot">Texto da lei' . ( ! empty( $d['rubrica'] ) ? ' · ' . esc_html( $d['rubrica'] ) : '' ) . '</p>' . tpl_lei_html( $d['texto'] ?? '' )
		. tpl_fonte( $lei ) . '</section>' . $sbox;
	$h .= tpl_caixa_lido( $d, true );
	$h .= '<div class="tpl-com"><h2 class="tpl-h2">Comentário</h2>' . tpl_comentado( $d ) . '</div>' . tpl_caixa_lido( $d );
	// 0.43.0: o tema do caderno que trata deste artigo (campo "dispositivos"), no lugar de só /cadernos/.
	$temas = function_exists( 'tpc_temas_por_unit' ) ? tpc_temas_por_unit( $d['unit'] ?? '' ) : array();
	if ( $temas ) {
		$h .= '<p class="tpl-caderno"><span>Teoria no caderno:</span>';
		foreach ( array_slice( $temas, 0, 3 ) as $t ) {
			$h .= ' <a href="' . esc_url( $t['u'] ) . '">' . esc_html( $t['t'] ) . '<small> · ' . esc_html( $t['c'] ) . '</small></a>';
		}
		$h .= '</p>';
	}
	$h .= '<aside class="tpl-cta"><p class="tpl-cta__t">' . ( $nq ? esc_html( sprintf( _n( '%d questão no app sobre este artigo', '%d questões no app sobre este artigo', $nq ), $nq ) ) : 'Estude este artigo no app' ) . '</p>'
		. '<p>No app do Tchau Pobreza você lê a lei seca com este comentário ao lado, responde às questões de cada artigo e revisa no momento certo.</p>'
		. '<p><a class="tpi-btn" href="' . esc_url( tpl_link_app() ) . '" rel="nofollow" data-tpl-app="' . (int) $id . '"' . tpa_attr( 'lei_seca', 'conteudo' ) . '>Estudar a lei seca no app</a></p></aside>';
	$h .= '<nav class="tpl-nav" aria-label="Artigos vizinhos">'
		. ( $ant ? '<a rel="prev" href="' . esc_url( get_permalink( $ant ) ) . '"><small>Anterior</small>' . esc_html( tpl_dados( $ant->ID )['rotulo'] ?? '' ) . '</a>' : '<span></span>' )
		. ( $prx ? '<a rel="next" href="' . esc_url( get_permalink( $prx ) ) . '"><small>Próximo</small>' . esc_html( tpl_dados( $prx->ID )['rotulo'] ?? '' ) . '</a>' : '<span></span>' )
		. '</nav>';
	// 0.70.0: cartão do app na lateral (desktop), com o convite a treinar ESTE artigo; abre o artigo no app quando a lei está nele.
	$lat = tpa_lateral( array(
		'secao'  => 'lei_seca',
		'titulo' => $nq ? sprintf( _n( 'Treine a %d questão deste artigo', 'Treine as %d questões deste artigo', $nq ), $nq ) : 'Treine este artigo no app',
		'itens'  => array( 'Este comentário ao lado da lei', 'Revisão no momento certo', 'Experimente gratuitamente' ),
		'url'    => ! empty( $lei['id_app'] ) && ! empty( $d['unit'] ) ? tpl_link_pratica( $lei, $d['unit'] ) : tpl_link_app(),
		'botao'  => $nq ? 'Responder no app' : 'Abrir no app',
	) );
	return $lat . $h . '</div>';
}

/* Comentário de um artigo da página única; $sub desce os títulos um nível (h2 -> h3), porque lá o artigo é o h2. */
function tpl_com_artigo( $a, $sub ) {
	$h = tpl_comentado( $a );
	return $sub ? str_replace( array( '<h2', '</h2>' ), array( '<h3', '</h3>' ), $h ) : $h;
}
function tpl_blocos_soltos( $blocos ) {
	$h = '';
	foreach ( (array) $blocos as $b ) {
		$h .= tpl_bloco( $b );
	}
	return function_exists( 'tpln_linkar' ) ? tpln_linkar( $h ) : $h;
}
/* 28/12/2026: página única da lei curta comentada (/lei-seca/<lei>/comentada/). Ver tpl_eh_unica(). */
function tpl_pagina_comentada( $id ) {
	$p      = get_post( $id );
	$d      = tpl_dados( $id );
	$lei_id = (int) $p->post_parent;
	$lei    = tpl_dados( $lei_id );
	$arts   = (array) ( $d['artigos'] ?? array() );
	$url    = get_permalink( $id );
	$sel    = tpl_sel_artigo();
	$um     = null;
	foreach ( $arts as $a ) {
		if ( '' !== $sel && tpl_ancora( $a['rotulo'] ) === $sel ) {
			$um = $a;
		}
	}
	$tit_art = function ( $a ) use ( $lei ) {
		return $a['rotulo'] . ' ' . tpl_prep( $lei ) . ( $lei['sigla'] ?? '' ) . ( ! empty( $a['tema'] ) ? ' · ' . $a['tema'] : '' );
	};
	$texto = function ( $a, $dobra ) {
		$t = tpl_lei_html( $a['texto'] ?? '' );
		if ( ! $dobra ) {
			return $t;
		}
		// Página inteira: vários artigos, então os ids de dispositivo (d-caput...) sairiam repetidos.
		// 31/12/2026 (Jonatan: "a página do artigo comentado tá sem o dispositivo"): o texto vem aberto; a pessoa pode recolher.
		return '<details class="tpl-lei tpl-lei--dobra" open><summary>Texto do ' . esc_html( $a['rotulo'] ) . '</summary>' . preg_replace( '/ id="d-[a-z0-9-]+"/', '', $t ) . '</details>';
	};
	// Um artigo só (?a=art-N): painel do app, gaveta do site e link compartilhado. Fora do Google.
	if ( $um ) {
		if ( tpl_eh_embed() ) {
			return '<div class="tpl tpl-embed-wrap"><p class="tpl-kicker">Artigo comentado</p><h1 class="tpl-h1">' . esc_html( $tit_art( $um ) ) . '</h1>' . tpl_caixa_lido( $um, true )
				. '<details class="tpl-lei tpl-lei--dobra" open><summary>Texto da lei</summary>' . tpl_lei_html( $um['texto'] ?? '' ) . '</details>'
				. '<div class="tpl-com">' . tpl_com_artigo( $um, false ) . '</div>' . tpl_caixa_lido( $um ) . '</div>';
		}
		return '<div class="tpl"><p class="tpl-trilha"><a href="' . esc_url( get_permalink( $lei_id ) ) . '">' . esc_html( get_the_title( $lei_id ) ) . '</a> › <a href="' . esc_url( $url . '#' . $sel ) . '">' . esc_html( get_the_title( $id ) ) . '</a></p>'
			. '<p class="tpl-kicker">' . esc_html( $tit_art( $um ) ) . '</p>' . tpl_caixa_lido( $um, true )
			. '<section class="tpl-lei" aria-label="Texto da lei">' . tpl_lei_html( $um['texto'] ?? '' ) . tpl_fonte( $lei ) . '</section>'
			. '<div class="tpl-com"><h2 class="tpl-h2">Comentário</h2>' . tpl_com_artigo( $um, false ) . '</div>' . tpl_caixa_lido( $um )
			. '<p class="tpl-caderno"><a href="' . esc_url( $url . '#' . $sel ) . '">Ver a norma comentada inteira</a></p></div>';
	}
	$h  = '<div class="tpl tpl-unica">';
	$h .= '<p class="tpl-trilha"><a href="' . esc_url( get_permalink( $lei_id ) ) . '">' . esc_html( get_the_title( $lei_id ) ) . '</a> › Comentada</p>';
	$h .= tpi_byline( array( array( 'atualizado em', get_the_modified_date( 'Y-m-d', $id ) ), array( 'conferido com o texto em vigor em', (string) ( $d['revisado_em'] ?? '' ) ) ) );
	// 31/12/2026 (regra docs/lido.md): lido no começo e no fim. No topo, a norma inteira (compacta); no fim, a mesma caixa.
	$h .= count( $arts ) > 1 ? '<div class="tpi-lido tpi-lido--topo tpl-lido-norma" hidden></div>' : '';
	$h .= '<div class="tpl-com">' . tpl_blocos_soltos( $d['abertura'] ?? array() ) . '</div>';
	$h .= '<nav class="tpl-sumario-com" aria-label="Artigos comentados"><p class="tpl-rot">Artigos comentados</p><ul>';
	foreach ( $arts as $a ) {
		$h .= '<li><a href="#' . esc_attr( tpl_ancora( $a['rotulo'] ) ) . '"><b>' . esc_html( str_replace( 'Art. ', "Art.\u{00A0}", $a['rotulo'] ) ) . '</b><span>' . esc_html( $a['tema'] ?? '' ) . '</span></a></li>';
	}
	$h .= '</ul></nav>';
	foreach ( $arts as $a ) {
		$anc = tpl_ancora( $a['rotulo'] );
		$nq  = (int) ( $a['questoes'] ?? 0 );
		$h  .= '<section class="tpl-art-com" id="' . esc_attr( $anc ) . '" aria-labelledby="' . esc_attr( $anc ) . '-h"><h2 id="' . esc_attr( $anc ) . '-h">' . esc_html( $a['rotulo'] . ( ! empty( $a['tema'] ) ? ' · ' . $a['tema'] : '' ) ) . '</h2>'
			. $texto( $a, true )
			. '<div class="tpl-com">' . tpl_com_artigo( $a, true ) . '</div>'
			. tpl_caixa_lido( $a, true )
			. ( $nq && ! empty( $lei['id_app'] ) ? '<p class="tpl-art-com__app"><a href="' . esc_url( tpl_link_pratica( $lei, $a['unit'] ) ) . '" rel="nofollow"' . tpa_attr( 'lei_seca', 'conteudo' ) . '>' . esc_html( sprintf( _n( 'Praticar %d questão deste artigo no app', 'Praticar %d questões deste artigo no app', $nq ), $nq ) ) . '</a></p>' : '' )
			. '</section>';
	}
	$h .= '<div class="tpl-com">' . tpl_blocos_soltos( $d['fecho'] ?? array() ) . '</div>';
	// 28/12/2026: "Marcar a norma inteira como lida" (tpi.js, pintaNorma), com desfazer. Chega vazia; só com 2+ artigos.
	$h .= count( $arts ) > 1 ? '<div class="tpi-lido tpl-lido-norma" hidden></div>' : '';
	$h .= '<footer class="tpc-rodape">' . tpl_fonte( $lei ) . '<p><a href="' . esc_url( get_permalink( $lei_id ) ) . '">Ler a norma inteira com as questões de cada artigo</a></p></footer>';
	$h .= tpv_cta_lei();
	$lat = tpa_lateral( array(
		'secao'  => 'lei_seca',
		'titulo' => $d['questoes'] ? sprintf( _n( 'Treine a %d questão desta norma', 'Treine as %d questões desta norma', (int) $d['questoes'] ), (int) $d['questoes'] ) : 'Treine esta norma no app',
		'itens'  => array( 'Este comentário ao lado da lei', 'Revisão no momento certo', 'Experimente gratuitamente' ),
		'url'    => ! empty( $lei['id_app'] ) ? add_query_arg( 'lei', $lei['id_app'], home_url( '/estudar/' ) ) : tpl_link_app(),
		'botao'  => 'Abrir no app',
	) );
	return $lat . $h . '</div>';
}

/* 21/12/2026: 'praticar' => 1 faz o app abrir as questões do artigo (não só o texto da lei). */
function tpl_link_pratica( $lei, $unit ) {
	return add_query_arg( array( 'lei' => $lei['id_app'] ?? '', 'art' => $unit, 'praticar' => 1 ), home_url( '/estudar/' ) );
}
function tpl_ancora( $rotulo ) {
	return sanitize_title( str_replace( 'º', '', $rotulo ) );
}
function tpl_n( $n, $um, $varios ) {
	return number_format_i18n( (int) $n ) . ' ' . ( 1 === (int) $n ? $um : $varios );
}
/* Fonte oficial: o rótulo segue o endereço (Planalto ou Câmara dos Deputados). */
function tpl_fonte( $lei ) {
	if ( empty( $lei['fonte'] ) ) {
		return '';
	}
	$host = (string) wp_parse_url( $lei['fonte'], PHP_URL_HOST );
	$quem = false !== strpos( $host, 'camara.leg.br' ) ? 'texto oficial na Câmara dos Deputados' : ( false !== strpos( $host, 'planalto.gov.br' ) ? 'texto oficial no Planalto' : 'texto oficial' );
	return '<p class="tpl-fonte">' . esc_html( $lei['norma'] ?? '' ) . ' · <a href="' . esc_url( $lei['fonte'] ) . '" rel="noopener" target="_blank">' . esc_html( $quem ) . '</a></p>';
}
function tpl_url_lei_art( $lei_id, $rotulo ) {
	return get_permalink( $lei_id ) . '#' . tpl_ancora( $rotulo );
}

/*
 * 0.40.0: julgados do artigo na página da lei (pedido do Jonatan em 03/12/2026, como o "3 julgados" do app). No HTML
 * vai só a lista leve (rótulo, dispositivo, alerta de redação e link para o julgado comentado do site): é o que
 * diferencia a página e leva aos hubs de informativos sem copiar texto oficial. A tese e o link da fonte oficial são
 * lidos sob demanda (tp/v1/lei-seca-juris) ao abrir, para a página da CF (775 vínculos) não pesar no celular.
 */
function tpl_julgados_card( $jj, $anc, $lei_slug ) {
	if ( ! $jj ) {
		return '';
	}
	$li = '';
	foreach ( $jj as $j ) {
		$aviso = '';
		if ( ! empty( $j['w'] ) ) {
			$aviso = 0 === strpos( $j['w'], 'rev:' ) ? 'Dispositivo revogado depois (' . substr( $j['w'], 4 ) . ').' : 'Redação alterada depois do julgado (' . $j['w'] . ').';
		}
		$links = array();
		if ( ! empty( $j['c'] ) ) {
			$links[] = '<a href="' . esc_url( $j['c'] ) . '">Julgado comentado</a>';
		}
		$li .= '<li data-k="' . esc_attr( $j['k'] ) . '"><p class="tpl-jj__quem"><b>' . esc_html( $j['q'] ?? '' ) . '</b>' . ( ! empty( $j['p'] ) ? ' <span>' . esc_html( $j['p'] ) . '</span>' : '' ) . '</p>'
			. ( $aviso ? '<p class="tpl-jj__aviso">' . esc_html( $aviso ) . '</p>' : '' )
			. '<p class="tpl-jj__links">' . implode( ' ', $links ) . '</p></li>';
	}
	return '<details class="tpl-jj" id="jj-' . esc_attr( $anc ) . '" data-tpl-lei="' . esc_attr( $lei_slug ) . '"><summary>Jurisprudência sobre o artigo (' . count( $jj ) . ')</summary>'
		. '<p class="tpl-jj__estado" role="status"></p><ul tabindex="-1">' . $li . '</ul></details>';
}

/* Teses dos julgados da lei (lei-seca/juris/<lei>.json, gerado pelo atualiza.py). */
function tpl_teses( $slug ) {
	static $cache = array();
	$slug = sanitize_file_name( $slug );
	if ( ! isset( $cache[ $slug ] ) ) {
		$f              = TPL_DIR . '/juris/' . $slug . '.json';
		$d              = ( '' !== $slug && file_exists( $f ) ) ? json_decode( (string) file_get_contents( $f ), true ) : null;
		$cache[ $slug ] = is_array( $d ) ? $d : array();
	}
	return $cache[ $slug ];
}
add_action( 'rest_api_init', function () {
	register_rest_route( 'tp/v1', '/lei-seca-juris', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true', // teses públicas (as mesmas do app e das fontes oficiais)
		'args'                => array(
			'lei' => array( 'required' => true, 'sanitize_callback' => 'sanitize_title' ),
			'k'   => array( 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ),
		),
		'callback'            => function ( $req ) {
			$todas = tpl_teses( (string) $req['lei'] );
			$out   = array();
			foreach ( array_slice( array_filter( explode( ',', (string) $req['k'] ) ), 0, 200 ) as $k ) {
				if ( isset( $todas[ $k ] ) ) {
					$out[ $k ] = array( 't' => (string) ( $todas[ $k ]['t'] ?? '' ), 'u' => esc_url_raw( (string) ( $todas[ $k ]['u'] ?? '' ) ) );
				}
			}
			$res = rest_ensure_response( array( 'v' => 1, 'teses' => (object) $out ) );
			$res->header( 'Cache-Control', 'public, max-age=86400' );
			return $res;
		},
	) );
} );

/* Card de um artigo no texto da lei: texto em vigor, números do app e as ações. */
function tpl_card_artigo( $a, $lei, $lei_id ) {
	$anc = tpl_ancora( $a['rotulo'] );
	if ( $a['revogado'] ) {
		return '<p class="tpl-revog" id="' . esc_attr( $anc ) . '">' . esc_html( $a['rotulo'] ) . ' · revogado</p>';
	}
	// 0.37.1: o número de questões vai no botão Praticar (como no app), não num chip.
	// 0.40.0: com a lista dos julgados no card, o chip vira o botão que a abre (a lista funciona sem JS pelo <details>).
	// 0.42.0 (pedido do Jonatan em 03/12/2026): tudo dentro do card. O chip dos julgados ganha o martelinho e o
	// "comentado" vira o link que abre o artigo comentado no modal (a[data-tpl-modal]); a lista dos julgados fica
	// dentro do card, abaixo do texto, e a linha "Ver artigo comentado" de fora do card sai.
	$jj     = (array) ( $a['jj'] ?? array() );
	$nj     = tpl_n( $a['julgados'], 'julgado', 'julgados' );
	// 0.71.0 (auditoria 11/12/2026): os ícones saem do HTML e vêm do CSS (::before em tpl.css). A página do Código Civil
	// tinha 3,8 MB, 1,2 MB só de SVG repetido, e o Googlebot lê os primeiros 2 MB. O link de praticar do modal vem do
	// botão Praticar do mesmo card (tpi.js), não de um atributo repetido no chip.
	$chips = ( $a['julgados'] ? ( $jj ? '<button type="button" class="tpl-chip-jj" aria-controls="jj-' . esc_attr( $anc ) . '" aria-expanded="false"><span>' . esc_html( $nj ) . '</span></button>' : '<span class="tpl-chip-jjs" title="Jurisprudência sobre o artigo">' . esc_html( $nj ) . '</span>' ) : '' )
		. ( $a['comentado'] ? '<a class="tpl-chip-com" href="' . esc_attr( tpl_href_com( $a['comentado'] ) ) . '" data-tpl-modal><span>Comentado</span><span class="tpi-sr"> · ' . esc_html( $a['rotulo'] ) . ' comentado</span></a>' : '' );
	// 0.36.3: "Praticar" vira botãozinho no canto direito do card, como no app (pedido do Jonatan em 01/12/2026).
	// 0.71.0: o endereço do app (o mesmo para todos os cards, muda só o artigo), o rel e o rótulo completo para leitor
	// de tela são montados pelo tpi.js a partir do data-tpl-unit do card e do data-tpl-pratica da página. O app só
	// funciona com JS. O link do chip "Comentado" é relativo à página da lei (o artigo comentado é filho dela).
	$praticar = $a['questoes'] ? '<a class="tpl-praticar" data-n="' . (int) $a['questoes'] . '">Praticar ' . (int) $a['questoes'] . '</a>' : '';
	// 0.37.0: unidade e redação do artigo para o botão de lido (tpi.js), o mesmo registro "law" do app.
	// 0.37.1: a linha de cima (chips, lido e Praticar) vai para dentro do card, e o rótulo "Art. 1º" não se repete
	// (o texto da lei já começa com ele). O h4 continua no HTML para leitor de tela e sumário: o rótulo fica oculto
	// e só a rubrica aparece (pedido do Jonatan em 01/12/2026).
	$titulo = '<span class="tpi-sr">' . esc_html( $a['rotulo'] . ( $a['rubrica'] ? ' · ' : '' ) ) . '</span>' . esc_html( $a['rubrica'] );
	// 0.53.0: selos (hediondo, ação penal, prazo, benefícios em tese, alterado) numa linha própria do cabeçalho.
	$selos = function_exists( 'tpls_do_artigo' ) ? tpls_do_artigo( $lei['slug'] ?? '', $a['unit'], $a['revisao'] ?? '' ) : array();
	list( $selos_ul, $selos_pop ) = $selos ? tpls_html( $selos, $anc, $a['rotulo'] ) : array( '', '' );
	return '<article class="tpl-art" id="' . esc_attr( $anc ) . '" data-tpl-unit="' . esc_attr( $a['unit'] ) . '" data-tpl-rev="' . esc_attr( $a['revisao'] ?? '' ) . '">'
		. '<div class="tpl-lei tpl-lei--card"><header><h4' . ( $a['rubrica'] ? '' : ' class="tpl-h-sr"' ) . '>' . $titulo . '</h4>' . ( $chips ? '<p class="tpl-chips">' . $chips . '</p>' : '' ) . $praticar . $selos_ul . '</header>' . $selos_pop
		. '<div class="tpl-linhas">' . tpl_linhas_lei( $a['texto'], $selos ? tpls_marcas( $selos ) : array() ) . '</div>'
		. tpl_julgados_card( $jj, $anc, $lei['slug'] ?? '' ) . '</div></article>';
}

/*
 * 0.35.0: página da lei no formato do caderno (pedido do Jonatan em 01/12/2026): a lei inteira numa página, com
 * sumário lateral e busca (mesmo componente do caderno, .tpc-sumario) e um card por artigo. O artigo comentado tem
 * página própria, como o tema "solo" do caderno, e o card leva a ela.
 */
/*
 * 31/12/2026 (Jonatan: "E a lei comentada completa?"): na lei curta (página única), o comentário inteiro só era
 * alcançável pelo link "Ver a norma comentada inteira" dentro de um artigo (?a=art-N). Agora a página da norma abre
 * com o atalho para /lei-seca/<lei>/comentada/. Código e lei longa (uma página por artigo) não têm essa página.
 */
function tpl_ponte_comentada( $id, $d ) {
	if ( tpl_eh_embed() || ! tpl_eh_unica( $d ) ) {
		return '';
	}
	$com = tpl_post_por( 'comentada', $id );
	if ( ! $com || 'publish' !== $com->post_status ) {
		return '';
	}
	$n = count( (array) ( tpl_dados( $com->ID )['artigos'] ?? array() ) );
	return '<p class="tpn-ponte tpl-ponte-com"><a href="' . esc_url( get_permalink( $com ) ) . '"><strong>Ler a lei comentada inteira</strong>'
		. ( $n ? ': ' . esc_html( tpl_n( $n, 'artigo comentado', 'artigos comentados' ) ) . ' numa página só, com sumário' : '' )
		. ' <span aria-hidden="true">→</span></a></p>';
}
function tpl_pagina_lei( $id ) {
	$d   = tpl_dados( $id );
	$tx  = tpl_texto( $d['slug'] ?? get_post_field( 'post_name', $id ) );
	$tot = (array) ( $tx['totais'] ?? $d['totais'] ?? array() );
	$pts = (array) ( $tx['partes'] ?? array() );
	$h   = '<div class="tpc alignwide tpl-lei-pg" data-tpl-pratica="' . esc_url( tpl_link_pratica( $d, '__ART__' ) ) . '">'; // 0.71.0: base do Praticar (tpi.js)
	$h  .= tpl_eh_embed() ? '' : tpl_troca_lei( $id );
	$h  .= tpi_byline( array( array( 'atualizado em', (string) ( $tx['gerado_em'] ?? get_the_modified_date( 'Y-m-d', $id ) ) ) ) );
	$h  .= '<p class="tpc-lede">' . esc_html( tpl_descricao_lei( $d, $tx ) ) . '</p>';
	$h  .= tpl_ponte_comentada( $id, $d );
	if ( $tot ) {
		$h .= '<div class="tpl-stats">';
		foreach ( array( array( 'artigos', 'artigos em vigor' ), array( 'questoes', 'questões no app' ), array( 'com_julgado', 'artigos com jurisprudência' ), array( 'comentados', 'artigos comentados' ) ) as $k ) {
			if ( ! (int) ( $tot[ $k[0] ] ?? 0 ) ) {
				continue; // 0.36.3: caixa zerada ("0 artigos comentados") passa a ideia de página vazia
			}
			$h .= '<div><b>' . esc_html( number_format_i18n( (int) ( $tot[ $k[0] ] ?? 0 ) ) ) . '</b><span>' . esc_html( $k[1] ) . '</span></div>';
		}
		$h .= '</div>';
	}
	$h .= tpl_mais_cobrados( $tx, $id );
	$h .= function_exists( 'tpls_caixa' ) ? tpls_caixa( $d['slug'] ?? get_post_field( 'post_name', $id ) ) : ''; // 0.53.0: selos
	if ( ! $pts ) {
		return $h . '</div>';
	}
	$h .= '<div class="tpc-grade">';

	// Sumário: um item por Título, agrupado por Parte e Livro; a busca acha também o número e a rubrica dos artigos.
	// 0.60.0: com 3+ letras, a busca filtra também o texto da lei (assets/tplb.js), artigo por artigo.
	$h    .= '<nav class="tpc-sumario" aria-label="Sumário da lei"><label class="tpc-rotulo" for="tpc-busca">Buscar na lei</label><input id="tpc-busca" class="tpc-busca" type="search" placeholder="Ex.: 121, furto, prescrição" autocomplete="off" data-tpl-busca><ol class="tpc-sumario__lista">';
	$grupo = null;
	foreach ( $pts as $pt ) {
		if ( $pt['parte'] !== $grupo && '' !== $pt['parte'] ) {
			$h .= '<li class="tpc-sumario__grupo">' . esc_html( $pt['parte'] ) . '</li>';
		}
		$grupo = $pt['parte'];
		$chave = array( $pt['titulo'], $pt['nome'] );
		foreach ( $pt['artigos'] as $a ) {
			$num     = preg_replace( '/[^0-9A-Za-z-]/', '', str_replace( 'Art. ', '', $a['rotulo'] ) );
			$chave[] = 'art ' . $num . ' ' . str_replace( '.', '', $num ) . ' ' . $a['rubrica'] . ' ' . $a['capitulo'];
		}
		$h .= '<li><a href="#' . esc_attr( $pt['slug'] ) . '" data-tpc-busca="' . esc_attr( remove_accents( mb_strtolower( implode( ' ', $chave ) ) ) ) . '"><span class="tpc-sumario__nome">' . esc_html( tpl_nome_parte( $pt ) ) . '</span></a></li>';
	}
	$h .= '</ol><p class="tpc-sumario__vazio" hidden>Nada com esse termo. Para ir a um artigo, digite o número e tecle Enter.</p></nav>';

	$h .= '<div class="tpc-temas tpl-texto">';
	$grupo = null;
	foreach ( $pts as $pt ) {
		if ( $pt['parte'] !== $grupo && '' !== $pt['parte'] ) {
			$h .= '<p class="tpl-grupo-rot">' . esc_html( $pt['parte'] ) . '</p>';
		}
		$grupo = $pt['parte'];
		$h    .= '<section class="tpl-tit" id="' . esc_attr( $pt['slug'] ) . '" aria-labelledby="' . esc_attr( $pt['slug'] ) . '-h"><h2 class="tpl-tit__h" id="' . esc_attr( $pt['slug'] ) . '-h">' . esc_html( tpl_nome_parte( $pt ) ) . '</h2>'
			. '<p class="tpl-cont">' . esc_html( ucfirst( tpl_intervalo( $pt ) ) . ' · ' . tpl_n( $pt['questoes'], 'questão no app', 'questões no app' ) ) . '</p>';
		foreach ( $pt['artigos'] as $a ) {
			if ( $a['capitulo'] ) {
				$h .= '<h3 class="tpl-cap">' . esc_html( $a['capitulo'] ) . '</h3>';
			}
			$h .= tpl_card_artigo( $a, $d, $id );
		}
		$h .= '</section>';
	}
	$h .= '</div></div>';
	$h .= tpv_cta_lei();
	$h .= function_exists( 'tpls_script' ) ? tpls_script() : '';
	return $h . '<footer class="tpc-rodape">' . tpl_fonte( $d ) . '<p><strong>A lei muda.</strong> O texto é conferido toda semana com a fonte oficial, e a data de atualização aparece no topo.</p><p>Achou algo errado ou desatualizado? Avise em contato@tchaupobreza.com.br.</p></footer>'
		. '<script>(function(){var b=document.querySelector("[data-tpl-busca]");if(!b)return;b.addEventListener("keydown",function(e){if(e.key!=="Enter")return;var m=b.value.trim().toLowerCase().replace(/^art(igo)?\.?\s*/,"").match(/^(\d[\d.]*)(?:º|o)?(?:\s*-?\s*([a-z]))?$/);if(!m)return;e.preventDefault();var n=parseInt(m[1].replace(/\./g,""),10);var id="art-"+(n>=1000?Math.floor(n/1000)+"-"+String(n%1000).padStart(3,"0"):n)+(m[2]?"-"+m[2]:"");var el=document.getElementById(id);if(el){location.hash=id;}else{var v=document.querySelector(".tpc-sumario__vazio");if(v){v.hidden=false;}}});})();</script>'
		. '</div>';
}

/*
 * 0.36.3 (pedido do Jonatan em 01/12/2026, "título e hero não estão otimizados"): o texto de abertura e a meta
 * description dizem o que só esta página tem (questões e jurisprudência por artigo, comentário quando houver) e a data
 * de conferência com o texto oficial, com os números reais. O busca "constituição federal" é do Planalto; o diferencial
 * é o que entra no título e no snippet.
 */
function tpl_descricao_lei( $d, $tx = null ) {
	$tx  = $tx ?? tpl_texto( $d['slug'] ?? '' );
	$tot = (array) ( $tx['totais'] ?? $d['totais'] ?? array() );
	$lei = (string) ( $d['lei'] ?? '' );
	if ( ! $tot || '' === $lei ) {
		return (string) ( $d['descricao'] ?? '' );
	}
	$fem  = 'a' === substr( (string) ( $d['prep'] ?? 'do' ), -1 );
	$data = ! empty( $tx['gerado_em'] ) ? mysql2date( 'd/m/Y', $tx['gerado_em'] ) : '';
	$q    = (int) ( $tot['questoes'] ?? 0 );
	$j    = (int) ( $tot['com_julgado'] ?? 0 );
	$c    = (int) ( $tot['comentados'] ?? 0 );
	$f    = $lei . ' em vigor' . ( $data ? ', ' . ( $fem ? 'conferida' : 'conferido' ) . ' com o texto oficial em ' . $data : '' );
	$mais = array();
	if ( $q ) {
		$mais[] = tpl_n( $q, 'questão', 'questões' ) . ' ligadas aos artigos';
	}
	if ( $j ) {
		$mais[] = 'a jurisprudência ligada a eles';
	}
	if ( $c ) {
		$mais[] = 'o comentário de ' . tpl_n( $c, 'artigo', 'artigos' );
	}
	if ( $mais ) {
		$ult = array_pop( $mais );
		$f  .= ', com ' . ( $mais ? implode( ', ', $mais ) . ' e ' : '' ) . $ult;
	}
	return $f . '.';
}

/* Os artigos mais cobrados, à vista no topo (antes ficavam num <details> fechado que ninguém abria). */
function tpl_mais_cobrados( $tx, $lei_id ) {
	$top = array_slice( (array) ( $tx['top'] ?? array() ), 0, 8 );
	if ( ! $top ) {
		return '';
	}
	$h = '<nav class="tpl-cobrados" aria-label="Artigos mais cobrados"><p class="tpl-cobrados__rot">Mais cobrados nas questões</p><ul>';
	foreach ( $top as $t ) {
		$com = ! empty( $t['comentado'] );
		$url = $com ? trailingslashit( get_permalink( $lei_id ) ) . tpl_href_com( $t['comentado'] ) : '#' . tpl_ancora( $t['rotulo'] );
		$h  .= '<li><a href="' . esc_url( $url ) . '"' . ( $com ? ' data-tpl-modal' : '' ) . ' title="' . esc_attr( $t['rubrica'] ?? '' ) . '"><b>' . esc_html( $t['rotulo'] ) . '</b><span>' . esc_html( tpl_n( $t['questoes'], 'questão', 'questões' ) ) . '</span></a></li>';
	}
	return $h . '</ul></nav>';
}

function tpv_cta_lei() {
	return '<aside class="tpl-cta tpl-cta--lei"><p class="tpl-cta__t">Estude esta lei no app</p><p>Grife, anote, responda às questões de cada artigo e deixe o Estudo inteligente montar as revisões.</p><p><a class="tpi-btn" href="' . esc_url( tpl_link_app() ) . '" rel="nofollow"' . tpa_attr( 'lei_seca', 'conteudo' ) . '>Abrir o app</a></p></aside>';
}

add_filter( 'the_content', function ( $content ) {
	if ( ! is_singular( 'lei_seca' ) || get_the_ID() !== get_queried_object_id() || ! in_the_loop() ) {
		return $content;
	}
	$id = get_the_ID();
	if ( 'comentada' === tpl_tipo( $id ) ) {
		return tpl_pagina_comentada( $id );
	}
	return 'lei' === tpl_tipo( $id ) ? tpl_pagina_lei( $id ) : tpl_pagina_artigo( $id );
}, 20 );

/* ---------------------------------------------------------------------------
 * 5. Assets e modo embutido (?tp_embed=1, painel do app)
 * ------------------------------------------------------------------------- */
add_action( 'wp_enqueue_scripts', function () {
	if ( ! is_singular( 'lei_seca' ) ) {
		return;
	}
	wp_enqueue_style( 'tp-informativos', TPI_URL . 'assets/tpi.css', array(), TPI_VERSION );
	if ( tpl_eh_lei( get_queried_object_id() ) ) {
		wp_enqueue_style( 'tp-cadernos', TPI_URL . 'assets/tpc.css', array( 'tp-informativos' ), TPI_VERSION ); // sumário e grade do caderno
	}
	wp_enqueue_style( 'tp-lei-seca', TPI_URL . 'assets/tpl.css', array( 'tp-informativos' ), TPI_VERSION );
	$cfg = tpi_supabase();
	// 0.41.0: regras de grifo e anotação do app (tplg.js) só na página da lei, antes do tpi.js.
	$dep = array();
	if ( tpl_eh_lei( get_queried_object_id() ) && ! tpl_eh_embed() ) {
		wp_enqueue_script( 'tp-lei-grifos', TPI_URL . 'assets/tplg.js', array(), TPI_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		$dep = array( 'tp-lei-grifos' );
	}
	wp_enqueue_script( 'tp-informativos', TPI_URL . 'assets/tpi.js', $dep, TPI_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
	wp_localize_script( 'tp-informativos', 'TPI', array( 'url' => untrailingslashit( $cfg['url'] ), 'key' => $cfg['key'], 'appUrl' => $cfg['appUrl'], 'google' => $cfg['google'] ?? '', 'signup' => ! empty( $cfg['signup'] ), 'rest' => esc_url_raw( rest_url() ), 'card' => tpi_card_cfg() ) );
	// 0.60.0: busca dinâmica no texto da lei (tplb.js, ~3 KB), só na página da lei, depois do tpi.js (filtro dos títulos).
	// 0.70.0: barra "Trocar de lei" usa a busca da vitrine.
	if ( tpl_eh_lei( get_queried_object_id() ) && ! tpl_eh_embed() && function_exists( 'tpv_assets' ) ) {
		tpv_assets();
	}
	if ( tpl_eh_lei( get_queried_object_id() ) ) {
		wp_enqueue_script( 'tp-lei-busca', TPI_URL . 'assets/tplb.js', array( 'tp-informativos' ), TPI_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
	}
}, 11 );
add_filter( 'body_class', function ( $c ) {
	if ( is_singular( 'lei_seca' ) ) {
		$c[] = 'tpl-pagina';
		if ( tpl_eh_lei( get_queried_object_id() ) ) {
			$c[] = 'tpl-pagina--lei';
		}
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

/* ---------------------------------------------------------------------------
 * 6. Índice para o app: unidade da lei → página (botão "Ver artigo comentado")
 * ------------------------------------------------------------------------- */
/*
 * 0.43.0 (SEO, 04/12/2026): unidade do app -> artigo comentado publicado, para o caderno linkar o artigo do tema
 * (campo "dispositivos" dos temas). Antes, os cadernos quase não apontavam para a lei comentada (Penal: 1 link).
 * Chave com a assinatura do último sync: muda a lei, muda o mapa.
 */
function tpl_por_unit() {
	$k = 'tpl_por_unit_' . substr( md5( (string) get_option( 'tpl_sync_assinatura' ) ), 0, 8 );
	$c = get_transient( $k );
	if ( is_array( $c ) ) {
		return $c;
	}
	$out  = array();
	$leis = array();
	foreach ( get_posts( array( 'post_type' => 'lei_seca', 'post_status' => 'publish', 'post_parent__not_in' => array( 0 ), 'numberposts' => -1, 'orderby' => 'menu_order', 'order' => 'ASC' ) ) as $p ) {
		$d = tpl_dados( $p->ID );
		if ( ! isset( $leis[ $p->post_parent ] ) ) {
			$leis[ $p->post_parent ] = tpl_dados( $p->post_parent );
		}
		$lei = $leis[ $p->post_parent ];
		if ( tpl_eh_comentada( $p->ID ) ) {
			foreach ( (array) ( $d['artigos'] ?? array() ) as $a ) {
				if ( ! empty( $a['unit'] ) && ! empty( $a['rotulo'] ) ) {
					$out[ $a['unit'] ] = array( 'u' => tpl_url_com( get_permalink( $p ), $a['rotulo'] ), 'r' => $a['rotulo'] . ' ' . tpl_prep( $lei ) . ( $lei['sigla'] ?? '' ) );
				}
			}
			continue;
		}
		if ( empty( $d['unit'] ) || empty( $d['rotulo'] ) ) {
			continue;
		}
		$out[ $d['unit'] ] = array(
			'u' => get_permalink( $p ),
			'r' => $d['rotulo'] . ' ' . tpl_prep( $lei ) . ( $lei['sigla'] ?? '' ),
		);
	}
	set_transient( $k, $out, DAY_IN_SECONDS );
	return $out;
}

function tpl_indice() {
	$c = get_transient( 'tpl_indice' );
	if ( is_array( $c ) ) {
		return $c;
	}
	$items = array();
	foreach ( get_posts( array( 'post_type' => 'lei_seca', 'post_status' => 'publish', 'post_parent__not_in' => array( 0 ), 'numberposts' => -1, 'orderby' => 'menu_order', 'order' => 'ASC' ) ) as $p ) {
		$d = tpl_dados( $p->ID );
		if ( tpl_eh_comentada( $p->ID ) ) {
			foreach ( (array) ( $d['artigos'] ?? array() ) as $a ) {
				if ( empty( $a['unit'] ) || empty( $a['rotulo'] ) ) {
					continue;
				}
				$lei     = tpl_dados( $p->post_parent );
				$items[] = array(
					'n' => $a['unit'],
					'r' => $a['revisao'] ?? '',
					'i' => (int) $p->ID,
					'u' => tpl_url_com( get_permalink( $p ), $a['rotulo'] ),
					't' => tpl_titulo_artigo( $a, $lei ),
					'm' => $a['tema'] ?? '',
				);
			}
			continue;
		}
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
 * 7. Página /lei-seca/ ([tp_lei_seca]): vitrine no formato de /cadernos/ (0.35.0). Busca por artigo ou assunto em
 *    todas as leis (índice leve em tp/v1/lei-seca-busca, baixado só quando a pessoa usa a busca), cards das leis
 *    no ar e a lista das próximas, na ordem do número de questões no app.
 * ------------------------------------------------------------------------- */
function tpl_leis() {
	return get_posts( array( 'post_type' => 'lei_seca', 'post_parent' => 0, 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'menu_order', 'order' => 'ASC', 'meta_key' => 'tpl_tipo', 'meta_value' => 'lei' ) );
}
/* 0.65.0 (Jonatan, 10/12/2026): todas as normas do acervo do app estão na lei seca (texto; comentário é outra frente).
   Grupo da lista "Todas as leis" da vitrine, pela espécie que o importa-app.py grava. */
function tpl_grupo( $d ) {
	$e = (string) ( $d['especie'] ?? '' ) . ' ' . (string) ( $d['sigla'] ?? '' ) . ' ' . (string) ( $d['lei'] ?? '' );
	if ( preg_match( '/estadual|^CE|\bCE-|Constitui[çc][ãa]o d[aoe] (?!Rep)|Estado d|de SP|de PE|da Para[íi]ba|do Acre|do Amazonas|de Minas|do Rio/u', $e ) ) {
		return 'Normas estaduais';
	}
	if ( preg_match( '/CNJ|CNMP|Provimento|Regimento|Resolu[çc][ãa]o|NSCGJ|TJSP|Corregedoria|Portaria|Instru[çc][ãa]o/u', $e ) ) {
		return 'CNJ, CNMP, tribunais e conselhos';
	}
	if ( preg_match( '/^\s*Decreto(?!-Lei)|Conven[çc][ãa]o|Pacto|Estatuto de Roma|Tratado/u', $e ) ) {
		return 'Decretos, tratados e convenções';
	}
	return 'Leis federais';
}
/* Pílulas do card de lei (Jonatan, 10/12/2026): alteração recente, questões no app e artigos com julgado, em todos os cards. */
function tpl_chips_lei( $t, $alt ) {
	return ( $alt ? '<span class="tpv-chip tpn-chip">' . esc_html( tpl_n( $alt, 'alteração recente', 'alterações recentes' ) ) . '</span>' : '' )
		. ( ! empty( $t['questoes'] ) ? '<span class="tpv-chip">' . esc_html( tpl_n( $t['questoes'], 'questão no app', 'questões no app' ) ) . '</span>' : '' )
		. ( ! empty( $t['com_julgado'] ) ? '<span class="tpv-chip">' . esc_html( tpl_n( $t['com_julgado'], 'artigo com julgado', 'artigos com julgado' ) ) . '</span>' : '' );
}
/* 0.70.0: apelidos e siglas de estudante por id do app (o mesmo APELIDOS de lib/busca-lei.ts do app). Só o que o nome e a sigla não trazem. */
function tpl_apelidos( $id ) {
	static $m = array(
		'nCF-1988' => 'cf crfb cf88 constituicao carta magna', 'n2848-1940' => 'cp codigo penal', 'n3689-1941' => 'cpp processo penal',
		'n10406-2002' => 'cc codigo civil', 'n13105-2015' => 'cpc ncpc processo civil', 'n5172-1966' => 'ctn tributario', 'n8078-1990' => 'cdc consumidor',
		'n8069-1990' => 'eca crianca adolescente', 'n7210-1984' => 'lep execucao penal', 'n9503-1997' => 'ctb transito', 'n4657-1942' => 'lindb licc introducao',
		'n14133-2021' => 'nllc licitacao licitacoes contratos administrativos nova lei licitacoes', 'n8429-1992' => 'lia improbidade',
		'n11343-2006' => 'drogas entorpecentes trafico', 'n11340-2006' => 'violencia domestica maria penha', 'n9099-1995' => 'jecrim jec juizados',
		'n12850-2013' => 'orcrim organizacao criminosa', 'n13869-2019' => 'abuso autoridade', 'n9613-1998' => 'lavagem capitais',
		'n10826-2003' => 'desarmamento armas porte', 'n8072-1990' => 'hediondos', 'n5452-1943' => 'clt trabalho', 'n8906-1994' => 'eaoab oab advocacia',
		'n9784-1999' => 'lpa processo administrativo', 'n12527-2011' => 'lai acesso informacao', 'n13709-2018' => 'lgpd dados pessoais',
		'n12846-2013' => 'anticorrupcao empresa limpa', 'n101-2000' => 'lrf responsabilidade fiscal', 'n8112-1990' => 'rju regime juridico servidores federais',
		'n35-1979' => 'loman magistratura', 'n12016-2009' => 'ms mandado seguranca', 'n7347-1985' => 'acp acao civil publica', 'n9868-1999' => 'adi adc',
		'n9882-1999' => 'adpf', 'n1001-1969' => 'cpm penal militar', 'n1002-1969' => 'cppm processo penal militar', 'n4737-1965' => 'eleitoral',
		'n10741-2003' => 'idoso estatuto idoso', 'n13146-2015' => 'lbi pcd deficiencia inclusao', 'n3688-1941' => 'lcp contravencoes',
		'n9605-1998' => 'ambiental meio ambiente', 'n13964-2019' => 'anticrime', 'n12965-2014' => 'marco civil internet', 'n9394-1996' => 'ldb educacao',
		'n8213-1991' => 'previdencia beneficios', 'n8742-1993' => 'loas assistencia social', 'n80-1994' => 'londp defensoria', 'n8625-1993' => 'lonmp ministerio publico',
		'n75-1993' => 'lompu mpu', 'n6015-1973' => 'lrp registros publicos', 'n8935-1994' => 'cartorios notarios registradores', 'nCNN-2023' => 'cnn provimento 149',
		'n7960-1989' => 'prisao temporaria', 'n9296-1996' => 'interceptacao telefonica escuta', 'n13445-2017' => 'migracao estrangeiro',
		'n123-2006' => 'simples nacional microempresa me epp', 'n6404-1976' => 'sa sociedades anonimas', 'n11101-2005' => 'falencia recuperacao judicial',
		'n9307-1996' => 'arbitragem', 'n8245-1991' => 'inquilinato locacao', 'n6830-1980' => 'lef execucao fiscal', 'n10257-2001' => 'cidade urbanistico',
		'n13140-2015' => 'mediacao', 'n12594-2012' => 'sinase', 'n214-2025' => 'reforma tributaria ibs cbs',
	);
	return $m[ $id ] ?? '';
}
/* Endereço do índice da busca, com versão (muda quando as leis ou as normas recentes mudam). */
function tpl_busca_url() {
	return add_query_arg( 'v', substr( md5( TPI_VERSION . get_option( 'tpl_sync_assinatura' ) . get_option( 'tpn_sync_assinatura' ) ), 0, 8 ), rest_url( 'tp/v1/lei-seca-busca' ) );
}
/* 0.70.0 (Jonatan, 13/12/2026: "estou na 14.133 e quero ir pro Código Penal, só voltando pra tela inicial"): barra
   "Trocar de lei" fixa no topo da página da lei. A busca é a mesma da vitrine (assets/tpv.js, índice baixado só no
   primeiro toque); abaixo, links HTML para as leis mais estudadas (as da 1ª leva, que são as indexadas) e para a lista
   completa. Não lista as ~300 leis em toda página: seria um bloco de 300 links repetido em 300 páginas. */
function tpl_troca_lei( $atual ) {
	$links = '';
	foreach ( tpl_leis() as $p ) {
		$d = tpl_dados( $p->ID );
		if ( (int) ( $d['ordem'] ?? 999 ) >= 100 || $p->ID === $atual ) {
			continue;
		}
		$links .= '<a href="' . esc_url( get_permalink( $p ) ) . '" title="' . esc_attr( $d['lei'] ?? '' ) . '">' . esc_html( $d['sigla'] ?? ( $d['lei'] ?? '' ) ) . '</a>';
	}
	return '<div class="tpl-troca" role="search" aria-label="Trocar de lei"><label class="tpl-troca__rotulo" for="tpv-busca"><svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 4 3 8l4 4M3 8h14M17 20l4-4-4-4M21 16H7"/></svg><span>Trocar de lei</span></label><div class="tpv-busca">'
		. '<input id="tpv-busca" type="search" autocomplete="off" placeholder="Digite a lei: CP, 14133, art. 121 CP…" data-tpv-busca>'
		. '<ul class="tpv-busca__lista" data-tpv-resultados hidden></ul></div>'
		. '<script type="application/json" data-tpv-indice data-tpv-url="' . esc_url( tpl_busca_url() ) . '">[]</script></div>'
		. '<nav class="tpl-troca__leis" aria-label="Leis mais estudadas">' . $links . '<a href="' . esc_url( home_url( '/lei-seca/#todas-as-leis' ) ) . '">Todas as leis</a></nav>';
}
function tpl_busca_itens() {
	$c = get_transient( 'tpl_busca' );
	if ( is_array( $c ) ) {
		return $c;
	}
	$out = array();
	foreach ( tpl_leis() as $p ) {
		$d   = tpl_dados( $p->ID );
		$url = get_permalink( $p );
		// 0.70.0 (Jonatan, 13/12/2026: "código penal" só achava o CP Militar e "14133" não achava nada): TODA lei tem um
		// item próprio na busca (l = é lei; q = questões no app, para desempate), com número sem ponto e os apelidos de
		// quem estuda (tpl_apelidos). Antes as leis da 1ª leva entravam só artigo por artigo, sem o nome nem o número.
		$out[] = array(
			't' => $d['lei'] ?? get_the_title( $p ),
			'd' => $d['sigla'] ?? '',
			'g' => (string) ( $d['norma'] ?? '' ),
			'p' => trim( preg_replace( '/(\d)\.(\d)/', '$1$2', (string) ( $d['sigla'] ?? '' ) . ' ' . (string) ( $d['norma'] ?? '' ) ) . ' ' . tpl_apelidos( $d['id_app'] ?? '' ) ), // só para achar, não aparece
			'x' => 1,
			'l' => 1,
			'q' => (int) ( $d['totais']['questoes'] ?? 0 ),
			'u' => $url,
		);
		// 0.65.0: com ~300 leis, artigo por artigo pesaria megabytes; lei sem comentário entra só pelo item acima.
		// As leis da 1ª leva (ordem < 100, as mais cobradas) seguem também artigo por artigo, comentadas ou não.
		if ( empty( $d['totais']['comentados'] ) && (int) ( $d['ordem'] ?? 0 ) >= 100 ) {
			continue;
		}
		$tx  = tpl_texto( $d['slug'] ?? $p->post_name );
		foreach ( (array) ( $tx['partes'] ?? array() ) as $pt ) {
			foreach ( $pt['artigos'] as $a ) {
				if ( $a['revogado'] ) {
					continue;
				}
				$out[] = array(
					't' => $a['rotulo'] . ( $a['rubrica'] ? ' · ' . $a['rubrica'] : '' ),
					'd' => $d['sigla'] ?? '',
					'g' => tpl_nome_parte( $pt ),
					'u' => $a['comentado'] ? trailingslashit( $url ) . $a['comentado'] . '/' : $url . '#' . tpl_ancora( $a['rotulo'] ),
				);
			}
		}
	}
	// 0.62.0: as normas recentes (includes/leis-novas.php) também aparecem na busca, pelo número e pelo assunto.
	if ( function_exists( 'tpn_recentes' ) ) {
		foreach ( tpn_recentes() as $p ) {
			$d     = tpn_dados( $p->ID );
			$num   = (string) ( $d['numero'] ?? '' );
			$out[] = array(
				't' => get_the_title( $p ),
				'd' => tpn_curto( $d ),
				// número sem ponto, com ano curto (15438/26) e as palavras que as pessoas usam para norma recente.
				'g' => trim( ( $d['norma'] ?? '' ) . ' ' . str_replace( '.', '', $num ) . ' ' . str_replace( '.', '', $num ) . '/' . substr( (string) ( $d['data'] ?? '' ), 2, 2 ) . ' lei nova recente' ),
				'x' => 1,
				'u' => get_permalink( $p ),
			);
		}
	}
	set_transient( 'tpl_busca', $out, DAY_IN_SECONDS );
	return $out;
}
add_action( 'rest_api_init', function () {
	register_rest_route( 'tp/v1', '/lei-seca-busca', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true',
		'callback'            => function () {
			$res = rest_ensure_response( tpl_busca_itens() );
			$res->header( 'Cache-Control', 'public, max-age=86400' );
			return $res;
		},
	) );
} );

add_shortcode( 'tp_lei_seca', function () {
	$leis = tpl_leis();
	wp_enqueue_style( 'tp-informativos', TPI_URL . 'assets/tpi.css', array(), TPI_VERSION );
	wp_enqueue_style( 'tp-lei-seca', TPI_URL . 'assets/tpl.css', array( 'tp-informativos' ), TPI_VERSION );
	if ( function_exists( 'tpv_assets' ) ) {
		tpv_assets();
	}
	$cards     = '';
	$narts     = 0;
	$ncom      = 0;
	$alteradas = function_exists( 'tpn_alteradas_por_lei' ) ? tpn_alteradas_por_lei() : array();
	$nnormas   = function_exists( 'tpn_recentes' ) ? count( tpn_recentes() ) : 0;
	$grupos = array();
	foreach ( $leis as $p ) {
		$d      = tpl_dados( $p->ID );
		$t      = (array) ( $d['totais'] ?? array() );
		$narts += (int) ( $t['artigos'] ?? 0 );
		$ncom  += (int) ( $t['comentados'] ?? 0 );
		if ( empty( $t['comentados'] ) ) {
			// 0.65.3 (Jonatan): mesmo card das leis comentadas e das normas recentes (tpv-card).
			$esp  = (string) ( $d['especie'] ?? '' );
			$num  = trim( preg_replace( '/^' . preg_quote( $esp, '/' ) . '\s*/u', '', (string) ( $d['sigla'] ?? '' ) ) );
			$card = '<li class="tpv-card"><a class="tpv-card__link" href="' . esc_url( get_permalink( $p ) ) . '">'
				. '<span class="tpv-card__topo"><span class="tpv-card__selo">' . esc_html( '' !== $esp ? $esp : 'Norma' ) . '</span><span class="tpv-card__tempo">' . esc_html( tpl_n( $t['artigos'] ?? 0, 'artigo', 'artigos' ) ) . '</span></span>'
				. '<span class="tpv-card__titulo">' . esc_html( $d['lei'] ?? get_the_title( $p ) ) . '</span>'
				. '<span class="tpv-card__texto">' . esc_html( ( '' !== $num && $num !== ( $d['lei'] ?? '' ) ? $esp . ' ' . $num . '. ' : '' ) . 'Texto em vigor, artigo por artigo.' ) . '</span>'
				. '<span class="tpv-chips">' . tpl_chips_lei( $t, (int) ( $alteradas[ $d['slug'] ?? $p->post_name ] ?? 0 ) ) . '</span>'
				. '<span class="tpv-card__acao">Ler a lei <span aria-hidden="true">→</span></span></a></li>';
			$grupos[ tpl_grupo( $d ) ][] = array( (int) ( $t['questoes'] ?? 0 ), $card );
			continue;
		}
		$chips  = tpl_chips_lei( $t, (int) ( $alteradas[ $d['slug'] ?? $p->post_name ] ?? 0 ) );
		$cards .= '<li class="tpv-card' . ( ! empty( $t['comentados'] ) ? ' tpv-card--destaque' : '' ) . '"><a class="tpv-card__link" href="' . esc_url( get_permalink( $p ) ) . '">'
			. '<span class="tpv-card__topo"><span class="tpv-card__selo">' . esc_html( $d['sigla'] ?? '' ) . '</span><span class="tpv-card__tempo">' . esc_html( tpl_n( $t['artigos'] ?? 0, 'artigo', 'artigos' ) ) . '</span></span>'
			. '<span class="tpv-card__titulo">' . esc_html( $d['lei'] ?? get_the_title( $p ) ) . '</span>'
			. '<span class="tpv-card__texto">' . esc_html( ( $d['norma'] ?? '' ) . '. ' . ( ! empty( $t['comentados'] ) ? tpl_n( $t['comentados'], 'artigo comentado', 'artigos comentados' ) . ', em ordem, do art. 1º ao fim.' : 'Texto em vigor, artigo por artigo.' ) ) . '</span>'
			. '<span class="tpv-chips">' . $chips . '</span>'
			. '<span class="tpv-card__acao">Ler a lei <span aria-hidden="true">→</span></span></a></li>';
	}
	$todas = '';
	foreach ( array( 'Leis federais', 'Decretos, tratados e convenções', 'CNJ, CNMP, tribunais e conselhos', 'Normas estaduais' ) as $g ) {
		if ( empty( $grupos[ $g ] ) ) {
			continue;
		}
		usort( $grupos[ $g ], function ( $a, $b ) {
			return $b[0] <=> $a[0];
		} );
		$todas .= '<details class="tpl-todas"' . ( 'Leis federais' === $g ? ' open' : '' ) . '><summary>' . esc_html( $g ) . ' <span>(' . count( $grupos[ $g ] ) . ')</span></summary><ul class="tpv-grade">' . implode( '', array_column( $grupos[ $g ], 1 ) ) . '</ul></details>';
	}
	$h  = '<div class="tpv alignwide">';
	$h .= '<section class="tpv-hero" aria-label="Buscar na lei seca">'
		. '<p class="tpv-hero__olho">' . esc_html( tpl_n( count( $leis ), 'lei', 'leis' ) . ' · ' . number_format_i18n( $narts ) . ' artigos · ' . tpl_n( $ncom, 'comentado', 'comentados' ) . ( $nnormas ? ' · ' . tpl_n( $nnormas, 'norma recente', 'normas recentes' ) : '' ) ) . '</p>'
		. '<label class="tpv-hero__titulo" for="tpv-busca">Que artigo você procura?</label>'
		. '<div class="tpv-busca"><input id="tpv-busca" type="search" autocomplete="off" placeholder="Ex.: art. 121 CP, prescrição, lei 15.438" data-tpv-busca>'
		. '<ul class="tpv-busca__lista" data-tpv-resultados hidden></ul></div>'
		. '<p class="tpv-hero__nota">Digite o número do artigo, a sigla da lei, o número de uma lei recente ou um assunto. Cada artigo mostra o texto em vigor, quantas questões e julgados o app tem sobre ele e o link para praticar.</p>'
		. '<script type="application/json" data-tpv-indice data-tpv-url="' . esc_url( tpl_busca_url() ) . '">[]</script>'
		. '</section>'
		. tpi_byline( array( array( 'atualizado em', (string) get_the_modified_date( 'Y-m-d', $leis ? $leis[0]->ID : 0 ) ) ) );
	$h .= '<h2 class="tpv-secao" id="leis-comentadas">Leis comentadas</h2>' // 31/12/2026: alvo do item "Leis comentadas" do menu
		. '<p class="tpv-secao__texto">Cada lei está inteira numa página, com sumário e busca, na ordem do texto oficial. Os artigos comentados têm página própria, com o comentário, a jurisprudência e as pegadinhas, e os comentários entram em ordem, do art. 1º ao fim.</p>'
		. '<ul class="tpv-grade">' . $cards . '</ul>';
	// 0.68.3 (Jonatan, 10/12/2026): legislação no formato das edições dos informativos (número + data, por ano).
	// Jonatan 10/12 (tarde): voltou ao card padrão das vitrines (tpv-card), como as demais seções.
	if ( function_exists( 'tpn_grade' ) && function_exists( 'tpn_recentes' ) ) {
		// 17/12/2026 (Jonatan): "Novidades legislativas" por ano. 21/12/2026: a lista completa, com lido/não lido, foi para
		// a página própria (/lei-seca/novidades-legislativas/); aqui ficam só as 6 mais recentes e o link (sem repetir a página).
		$ultimas = array_slice( tpn_recentes(), 0, 6 );
		if ( $ultimas ) {
			$pag = function_exists( 'tpn_pagina_url' ) ? tpn_pagina_url() : home_url( '/lei-seca/novidades-legislativas/' );
			// O id antigo (legislacao-recente) continua valendo para links antigos.
			$h .= '<span id="legislacao-recente"></span><h2 class="tpv-secao" id="novidades-legislativas">Novidades legislativas</h2><p class="tpv-secao__texto">As normas federais novas que mexem em matéria de prova: o que mudou, desde quando vale e o texto integral. Estas são as mais recentes.</p>'
				. tpn_grade( $ultimas )
				. '<p class="tpn-ver-todas"><a href="' . esc_url( $pag ) . '">Ver todas as novidades legislativas <span aria-hidden="true">→</span></a></p>';
		}
	}
	if ( $todas ) {
		$h .= '<h2 class="tpv-secao" id="todas-as-leis">Todas as leis do app</h2><p class="tpv-secao__texto">O texto em vigor de cada norma cobrada nos planos do app, artigo por artigo, com o número de questões e o link para praticar. Em ordem de questões.</p>' . $todas;
	}
	$h .= tpv_cta( 'Estude a lei seca no app', 'No app você grifa, anota, responde às questões de cada artigo e o Estudo inteligente marca as revisões.', 'Abrir o app' );
	return $h . '</div>';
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

/* 0.35.0: o item do menu passa a abrir a vitrine /lei-seca/ (antes abria direto o Código Penal). Roda uma vez. */
add_action( 'init', function () {
	if ( get_option( 'tpl_menu_v2' ) || ! get_option( 'tpl_menu_v1' ) ) {
		return;
	}
	global $wpdb;
	$feito = false;
	foreach ( get_posts( array( 'post_type' => 'wp_template_part', 'post_status' => 'any', 'numberposts' => 20, 'suppress_filters' => true ) ) as $p ) {
		if ( false === strpos( $p->post_content, 'href="/lei-seca/codigo-penal/" class="tp-nav-link' ) ) {
			continue;
		}
		$wpdb->update( $wpdb->posts, array( 'post_content' => str_replace( 'href="/lei-seca/codigo-penal/" class="tp-nav-link', 'href="/lei-seca/" class="tp-nav-link', $p->post_content ) ), array( 'ID' => $p->ID ) );
		clean_post_cache( $p->ID );
		$feito = true;
	}
	update_option( 'tpl_menu_v2', $feito ? 'trocado' : 'nao-achou', false );
}, 62 );

/* Item "Lei seca" no menu do cabeçalho, depois de "Cadernos" (mesma técnica do tpv_menu_v1: roda uma vez). */
add_action( 'init', function () {
	if ( get_option( 'tpl_menu_v1' ) ) {
		return;
	}
	global $wpdb;
	$ancora = '<a href="/cadernos/" class="tp-nav-link">Cadernos</a>';
	$novo   = '<a href="/lei-seca/" class="tp-nav-link tp-nav-hide" style="white-space:nowrap">Lei seca</a>';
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
