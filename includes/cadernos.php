<?php
/**
 * 0.8.0: Cadernos sistematizados por disciplina (/cadernos/<disciplina>/).
 *
 * Modelo híbrido (decisão do Jonatan em 10/11/2026): uma página por disciplina, um card por tema com âncora
 * (/cadernos/direito-penal/#peculato). O tema também é um post filho, mas o endereço dele redireciona (301) para a
 * âncora até o tema ganhar página própria ("pagina_propria": true), quando crescer ou tiver impressões no Search Console.
 *
 * Fonte única: cadernos/<disciplina>.json neste plugin. O conteúdo é revisado no PR e sincronizado com os posts
 * na primeira requisição depois do deploy (sem senha de aplicação, sem editar no painel; uma edição no painel é
 * sobrescrita na próxima mudança do JSON). Formato documentado em cadernos/LEIA-ME.md.
 *
 * Card do tema: incidência em prova (só com amostra declarada), Em 30 segundos, esquema, ilustração, lei seca, macete,
 * jurisprudência, pegadinha C/E, aprofundamento recolhível, praticar no app e relacionados.
 * Marcar como lido: o mesmo do informativo (tpi.js), em tp_records kind "informativo", id "informativo:<post_id>",
 * com data.tipo = "caderno". O app não lê esse kind, então não há mistura com os julgados.
 *
 * Indexação: a disciplina só é indexável com pelo menos tpc_min_index() temas escritos (com "Em 30 segundos");
 * antes disso sai com noindex,follow e fica fora do sitemap (evita página rasa, política de scaled content).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TPC_DIR', dirname( __DIR__ ) . '/cadernos' );

function tpc_min_index() {
	return (int) apply_filters( 'tpc_min_index', 8 );
}

/* ---------------------------------------------------------------------------
 * 1. Tipo de conteúdo
 * ------------------------------------------------------------------------- */
add_action( 'init', function () {
	register_post_type(
		'caderno',
		array(
			'labels'       => array(
				'name'          => 'Cadernos',
				'singular_name' => 'Caderno',
				'all_items'     => 'Todos',
				'edit_item'     => 'Editar',
			),
			'description'  => 'Cadernos sistematizados por disciplina. O conteúdo vem de cadernos/*.json no plugin.',
			'public'       => true,
			'hierarchical' => true,
			'has_archive'  => false, // o hub /cadernos/ é uma Página comum com [tp_cadernos]
			'rewrite'      => array( 'slug' => 'cadernos', 'with_front' => false ),
			'menu_icon'    => 'dashicons-welcome-learn-more',
			'show_in_rest' => true,
			'rest_base'    => 'cadernos',
			'supports'     => array( 'title', 'editor', 'excerpt', 'page-attributes', 'revisions', 'custom-fields', 'author' ),
		)
	);
	foreach ( array( 'tpc_tipo', 'tpc_slug', 'tpc_hash', 'tpc_dados' ) as $k ) {
		register_post_meta( 'caderno', $k, array( 'type' => 'string', 'single' => true, 'show_in_rest' => true, 'auth_callback' => function () {
			return current_user_can( 'edit_posts' );
		} ) );
	}
} );

/* Dados do post (JSON guardado em tpc_dados). */
function tpc_dados( $id ) {
	$d = json_decode( (string) get_post_meta( $id, 'tpc_dados', true ), true );
	return is_array( $d ) ? $d : array();
}
function tpc_eh_disciplina( $id ) {
	return 'disciplina' === get_post_meta( $id, 'tpc_tipo', true );
}
function tpc_temas( $disc_id ) {
	return get_posts( array( 'post_type' => 'caderno', 'post_parent' => $disc_id, 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'menu_order', 'order' => 'ASC' ) );
}
function tpc_escrito( $t ) {
	return '' !== trim( wp_strip_all_tags( (string) ( $t['resumo'] ?? '' ) ) );
}
function tpc_n_escritos( $disc_id ) {
	$n = 0;
	foreach ( tpc_temas( $disc_id ) as $p ) {
		$n += tpc_escrito( tpc_dados( $p->ID ) ) ? 1 : 0;
	}
	return $n;
}
function tpc_indexavel( $id ) {
	if ( tpc_eh_disciplina( $id ) ) {
		return tpc_n_escritos( $id ) >= tpc_min_index();
	}
	$d = tpc_dados( $id ); // tema com página própria
	return ! empty( $d['pagina_propria'] ) && tpc_escrito( $d ) && tpc_indexavel( wp_get_post_parent_id( $id ) );
}
/* 0.21.3: decisão da poda trimestral (playbook seção 11). "indexar": false no JSON da disciplina (ou do tema com
   página própria) tira a página do Google (noindex,follow e fora do sitemap) sem tirar nada do ar: a página, o hub,
   o "Rever teoria"/"Ler o resumo" do app e os links dos informativos continuam iguais. */
function tpc_vai_ao_google( $id ) {
	if ( ! tpc_indexavel( $id ) ) {
		return false;
	}
	$d = tpc_dados( $id );
	if ( isset( $d['indexar'] ) && false === $d['indexar'] ) {
		return false;
	}
	$pai = tpc_eh_disciplina( $id ) ? 0 : wp_get_post_parent_id( $id );
	return $pai ? tpc_vai_ao_google( $pai ) : true;
}

/* ---------------------------------------------------------------------------
 * 2. Sincronização: cadernos/*.json → posts
 *    Roda quando a assinatura dos arquivos (nome, tamanho, data) muda. Trava de 2 min contra corrida.
 * ------------------------------------------------------------------------- */
function tpc_arquivos() {
	$a = glob( TPC_DIR . '/*.json' );
	return $a ? $a : array();
}
function tpc_assinatura_arquivos() {
	$s = TPI_VERSION;
	foreach ( tpc_arquivos() as $f ) {
		$s .= '|' . basename( $f ) . ':' . filesize( $f ) . ':' . filemtime( $f );
	}
	return md5( $s );
}
add_action( 'init', function () {
	$sig = tpc_assinatura_arquivos();
	if ( get_option( 'tpc_sync_assinatura' ) === $sig || get_transient( 'tpc_sync_trava' ) ) {
		return;
	}
	set_transient( 'tpc_sync_trava', 1, 2 * MINUTE_IN_SECONDS );
	$ok = true;
	foreach ( tpc_arquivos() as $f ) {
		$ok = tpc_sincroniza( $f ) && $ok;
	}
	if ( $ok ) {
		tpc_aposenta_cadernos();
		update_option( 'tpc_sync_assinatura', $sig, true );
	}
	tpc_garante_hub();
	delete_transient( 'tpc_indice_v3' );
	delete_transient( 'tpc_sync_trava' );
}, 30 );

function tpc_post_por( $slug, $parent ) {
	$q = get_posts( array( 'post_type' => 'caderno', 'post_status' => array( 'publish', 'draft', 'private' ), 'name' => $slug, 'post_parent' => $parent, 'numberposts' => 1 ) );
	return $q ? $q[0] : null;
}

function tpc_upsert( $slug, $parent, $titulo, $resumo, $ordem, $tipo, $dados ) {
	$json = wp_json_encode( $dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	$hash = md5( $titulo . '|' . $ordem . '|' . $json );
	$p    = tpc_post_por( $slug, $parent );
	$veio = 0;
	if ( ! $p && 'tema' === $tipo ) {
		// 0.22.0: tema que mudou de caderno (divisão de caderno grande) reaproveita o post que já existe em outro
		// caderno, só trocando o pai. O id fica o mesmo, e com ele o lido do aluno ("informativo:<id>"), o selo
		// Atualizado e o índice do app. Os slugs são únicos entre cadernos (ferramentas/sobreposicao.py).
		$outros = get_posts( array( 'post_type' => 'caderno', 'post_status' => array( 'publish', 'draft', 'private' ), 'name' => $slug, 'post_parent__not_in' => array( 0, $parent ), 'numberposts' => 2 ) );
		if ( 1 === count( $outros ) ) {
			$p    = $outros[0];
			$veio = (int) $p->post_parent;
		}
	}
	if ( $p && ! $veio && get_post_meta( $p->ID, 'tpc_hash', true ) === $hash && 'publish' === $p->post_status ) {
		return $p->ID;
	}
	$texto = wp_strip_all_tags( (string) $resumo );
	$post  = array(
		'post_type'    => 'caderno',
		'post_status'  => 'publish',
		'post_title'   => $titulo,
		'post_name'    => $slug,
		'post_parent'  => $parent,
		'menu_order'   => $ordem,
		'post_excerpt' => $texto,
		'post_content' => $texto, // só para a busca do WP e a análise do Rank Math; a página é montada de tpc_dados
		'post_author'  => 1,
	);
	if ( $p ) {
		$post['ID'] = $p->ID;
	}
	$id = wp_insert_post( wp_slash( $post ), true );
	if ( is_wp_error( $id ) ) {
		return 0;
	}
	if ( $veio && ! in_array( (string) $veio, (array) get_post_meta( $id, 'tpc_pai_antigo' ), true ) ) {
		add_post_meta( $id, 'tpc_pai_antigo', $veio ); // um valor por caderno antigo: o endereço velho redireciona
	}
	update_post_meta( $id, 'tpc_tipo', $tipo );
	update_post_meta( $id, 'tpc_slug', $slug );
	update_post_meta( $id, 'tpc_dados', wp_slash( $json ) );
	update_post_meta( $id, 'tpc_hash', $hash );
	return $id;
}

function tpc_sincroniza( $arquivo ) {
	$c = json_decode( (string) file_get_contents( $arquivo ), true );
	if ( ! is_array( $c ) || empty( $c['slug'] ) || empty( $c['titulo'] ) ) {
		return false;
	}
	$slug  = sanitize_title( $c['slug'] );
	$temas = isset( $c['temas'] ) && is_array( $c['temas'] ) ? $c['temas'] : array();
	$disc  = $c;
	unset( $disc['temas'] );
	$disc['_versao'] = md5( (string) file_get_contents( $arquivo ) ); // qualquer mudança nos temas atualiza a data da disciplina
	$disc_id = tpc_upsert( $slug, 0, $c['titulo'], $c['descricao'] ?? '', (int) ( $c['ordem'] ?? 0 ), 'disciplina', $disc );
	if ( ! $disc_id ) {
		return false;
	}
	$vistos = array();
	foreach ( array_values( $temas ) as $i => $t ) {
		if ( empty( $t['slug'] ) || empty( $t['titulo'] ) ) {
			continue;
		}
		$ts       = sanitize_title( $t['slug'] );
		$vistos[] = $ts;
		tpc_upsert( $ts, $disc_id, $t['titulo'], $t['resumo'] ?? '', $i + 1, 'tema', $t );
	}
	// Tema que saiu do JSON vira rascunho (não apaga: o histórico de lidos guarda o id do post).
	foreach ( get_posts( array( 'post_type' => 'caderno', 'post_parent' => $disc_id, 'post_status' => 'publish', 'numberposts' => -1 ) ) as $p ) {
		if ( ! in_array( $p->post_name, $vistos, true ) ) {
			wp_update_post( array( 'ID' => $p->ID, 'post_status' => 'draft' ) );
		}
	}
	return true;
}

/* Página /cadernos/ com [tp_cadernos], criada uma vez se não existir. */
function tpc_garante_hub() {
	if ( get_option( 'tpc_hub_criado' ) || ! tpc_arquivos() ) {
		return;
	}
	if ( ! get_page_by_path( 'cadernos' ) ) {
		wp_insert_post( array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'Cadernos sistematizados',
			'post_name'    => 'cadernos',
			'post_content' => "<!-- wp:paragraph -->\n<p>Resumos organizados por disciplina e por tema, com esquemas, lei seca, jurisprudência, macetes e pegadinhas de banca, sempre atualizados.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:shortcode -->\n[tp_cadernos]\n<!-- /wp:shortcode -->",
			'post_author'  => 1,
		) );
	}
	update_option( 'tpc_hub_criado', 1, false );
}

/* 0.22.0: /cadernos/<caderno antigo>/<tema>/ de um tema que mudou de caderno → 301 para o lugar novo
   (o WordPress daria 404, porque o post agora é filho de outro caderno). ?tp_embed=1 do app segue junto. */
function tpc_tema_mudou_de_caderno() {
	if ( ! is_404() ) {
		return;
	}
	$base = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	$path = trim( (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' );
	if ( '' !== $base && 0 === strpos( $path, $base . '/' ) ) {
		$path = substr( $path, strlen( $base ) + 1 );
	}
	if ( ! preg_match( '#^cadernos/([^/]+)/([^/]+)$#', $path, $m ) ) {
		return;
	}
	$disc = tpc_post_por( sanitize_title( $m[1] ), 0 );
	if ( ! $disc ) {
		return;
	}
	$slug = sanitize_title( $m[2] );
	foreach ( tpc_temas_que_sairam( $disc->ID ) as $p ) {
		if ( $p->post_name === $slug ) {
			$url = isset( $_GET['tp_embed'] ) ? add_query_arg( 'tp_embed', '1', get_permalink( $p ) ) : tpc_link_tema( $p );
			wp_safe_redirect( $url, 301 );
			exit;
		}
	}
}
add_action( 'template_redirect', 'tpc_tema_mudou_de_caderno', 5 ); // antes do palpite de 404 do WordPress (prioridade 10)

/* 31/12/2026: caderno aposentado (JSON saiu do repositório) → destino do 301. A página da disciplina vira rascunho
   na sincronização, só depois que todos os temas foram para outros cadernos (mesmo post, mesmo lido). O endereço
   velho responde 301; a âncora #tema vai junto pelo navegador e o hub a leva ao lugar novo (tpc_ancoras_aposentados).
   /cadernos/<aposentado>/<tema>/ continua no 301 de tpc_tema_mudou_de_caderno. Nunca reaproveite um slug daqui. */
function tpc_aposentados() {
	return array(
		'legislacao-estadual-e-organica'  => 'cadernos/#legislacao-estadual',
		'legislacao-tributaria-de-alagoas' => 'cadernos/legislacao-de-alagoas/',
	);
}
function tpc_eh_estadual( $id ) {
	$d = tpc_dados( $id );
	return 'estadual' === ( $d['grupo_hub'] ?? '' );
}
function tpc_aposenta_cadernos() {
	foreach ( array_keys( tpc_aposentados() ) as $slug ) {
		$p = tpc_post_por( $slug, 0 );
		if ( ! $p || 'publish' !== $p->post_status || tpc_temas( $p->ID ) ) {
			continue;
		}
		wp_update_post( array( 'ID' => $p->ID, 'post_status' => 'draft' ) );
	}
}
function tpc_ancoras_aposentados() {
	$h = '';
	foreach ( array_keys( tpc_aposentados() ) as $slug ) {
		$p = tpc_post_por( $slug, 0 );
		if ( $p ) {
			$h .= tpc_ancoras_antigas( $p->ID );
		}
	}
	return $h;
}
add_action( 'template_redirect', function () {
	if ( ! is_404() ) {
		return;
	}
	$base = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	$path = trim( (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' );
	if ( '' !== $base && 0 === strpos( $path, $base . '/' ) ) {
		$path = substr( $path, strlen( $base ) + 1 );
	}
	$mapa = tpc_aposentados();
	if ( preg_match( '#^cadernos/([^/]+)$#', $path, $m ) && isset( $mapa[ $m[1] ] ) ) {
		wp_safe_redirect( home_url( '/' . $mapa[ $m[1] ] ), 301 );
		exit;
	}
}, 5 );

/* ---------------------------------------------------------------------------
 * 3. Endereços: tema sem página própria → âncora na página da disciplina (301)
 * ------------------------------------------------------------------------- */
add_action( 'template_redirect', function () {
	if ( ! is_singular( 'caderno' ) ) {
		return;
	}
	$id = get_queried_object_id();
	if ( tpc_eh_disciplina( $id ) ) {
		return;
	}
	if ( tpc_eh_embed() ) { // leitura no app: o tema sozinho, sem redirecionar para a âncora
		return;
	}
	$d   = tpc_dados( $id );
	$pai = wp_get_post_parent_id( $id );
	if ( empty( $d['pagina_propria'] ) && $pai ) {
		wp_safe_redirect( get_permalink( $pai ) . '#' . get_post_field( 'post_name', $id ), 301 );
		exit;
	}
} );
/*
 * 0.15.4: "Praticar este tema" abre no app a prática só daquele tema (antes abria o app genérico).
 * O app acha os itens pelo índice tp/v1/cadernos-indice (campos tax e dispositivos) com o id do post.
 * Sem visitante=1 desde 22/12/2026 (fim do modo visitante): quem não tem conta passa pelo login e volta ao tema.
 * 0.18.6: sem utm_* (link interno com UTM abre sessão nova no GA e apaga a origem real). O clique é medido pelo
 * evento caderno_praticar (tpi.js) e a origem do aluno passa a ser gravada na própria página do caderno.
 * "praticar" no JSON do tema ainda manda, para um destino escolhido à mão.
 */
function tpc_link_praticar( $p, $t ) {
	if ( ! empty( $t['praticar'] ) ) {
		return $t['praticar'];
	}
	return add_query_arg(
		array(
			'tema' => (int) $p->ID,
		),
		home_url( '/estudar/' )
	);
}
function tpc_link_tema( $p ) {
	$d = tpc_dados( $p->ID );
	return ! empty( $d['pagina_propria'] ) ? get_permalink( $p ) : get_permalink( $p->post_parent ) . '#' . $p->post_name;
}

/*
 * 0.8.1: [tp_caderno tema="direito-penal#peculato"] no card de conceito do julgado (o render.py põe o shortcode
 * quando o conceito tem "caderno" no JSON). Vira um <a href> real para o tema, renderizado no servidor, e só
 * quando o tema está publicado e escrito (tem "Em 30 segundos"); antes disso não imprime nada, para não mandar o
 * leitor a uma âncora inexistente. Aceita vários temas separados por vírgula. Assim o link aparece sozinho nos
 * julgados antigos quando o tema entra no caderno (o deploy limpa o cache do LiteSpeed).
 */
function tpc_tema_por_ref( $ref ) {
	$partes = array_map( 'sanitize_title', explode( '#', trim( $ref ), 2 ) );
	if ( 2 !== count( $partes ) || '' === $partes[0] || '' === $partes[1] ) {
		return null;
	}
	$disc = tpc_post_por( $partes[0], 0 );
	$tema = ( $disc && 'publish' === $disc->post_status ) ? tpc_post_por( $partes[1], $disc->ID ) : null;
	if ( ! $tema ) {
		// 0.12.21: o julgado pode ter marcado o tema no caderno do ramo (direito-penal#trafico-de-drogas) e o tema
		// morar em outro caderno (Legislação Penal Especial). Vale o tema publicado com esse slug, se só houver um.
		$achados = get_posts( array( 'post_type' => 'caderno', 'post_status' => 'publish', 'name' => $partes[1], 'post_parent__not_in' => array( 0 ), 'numberposts' => 2 ) );
		$tema    = 1 === count( $achados ) ? $achados[0] : null;
	}
	return ( $tema && 'publish' === $tema->post_status && tpc_escrito( tpc_dados( $tema->ID ) ) ) ? $tema : null;
}
add_shortcode( 'tp_caderno', function ( $a ) {
	$a     = shortcode_atts( array( 'tema' => '' ), $a, 'tp_caderno' );
	$links = array();
	foreach ( array_filter( array_map( 'trim', explode( ',', (string) $a['tema'] ) ) ) as $ref ) {
		$t = tpc_tema_por_ref( $ref );
		if ( ! $t ) {
			continue;
		}
		// 0.9.1: mesmo link do casamento automático (seção 9), com prévia na página; o href continua real.
		foreach ( tpc_indice() as $i ) {
			if ( (int) $i['id'] === (int) $t->ID ) {
				$links[] = tpc_link_conceito( $i, true );
			}
		}
	}
	if ( $links ) {
		wp_enqueue_style( 'tp-cadernos', TPI_URL . 'assets/tpc.css', array(), TPI_VERSION );
	}
	return implode( '', $links );
} );

/* ---------------------------------------------------------------------------
 * 4. Robots e sitemap
 * ------------------------------------------------------------------------- */
function tpc_atual_nao_indexavel() {
	if ( tpc_eh_embed() ) {
		return true;
	}
	if ( is_singular( 'caderno' ) ) {
		return ! tpc_vai_ao_google( get_queried_object_id() );
	}
	if ( is_page( 'cadernos' ) ) { // hub sem nenhuma disciplina indexável
		foreach ( get_posts( array( 'post_type' => 'caderno', 'post_parent' => 0, 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) {
			if ( tpc_indexavel( $id ) ) {
				return false;
			}
		}
		return true;
	}
	return false;
}
add_filter( 'rank_math/frontend/robots', function ( $r ) {
	if ( tpc_atual_nao_indexavel() ) {
		$r['index']  = 'noindex';
		$r['follow'] = 'follow';
	}
	return $r;
} );
add_filter( 'wp_robots', function ( $r ) {
	if ( tpc_atual_nao_indexavel() ) {
		unset( $r['index'] );
		$r['noindex'] = true;
		$r['follow']  = true;
	}
	return $r;
} );
add_action( 'init', function () {
	$o = get_option( 'rank-math-options-sitemap' );
	if ( ! is_array( $o ) || ( $o['pt_caderno_sitemap'] ?? '' ) === 'on' ) {
		return;
	}
	$o['pt_caderno_sitemap'] = 'on';
	update_option( 'rank-math-options-sitemap', $o );
	if ( class_exists( '\\RankMath\\Sitemap\\Cache' ) && method_exists( '\\RankMath\\Sitemap\\Cache', 'invalidate_storage' ) ) {
		\RankMath\Sitemap\Cache::invalidate_storage();
	}
}, 99 );
add_filter( 'rank_math/sitemap/exclude_post_type', function ( $excluir, $tipo ) {
	return 'caderno' === $tipo ? false : $excluir;
}, 10, 2 );
add_filter( 'rank_math/sitemap/entry', function ( $url, $tipo, $obj ) {
	if ( 'post' === $tipo && is_object( $obj ) && isset( $obj->post_type ) && 'caderno' === $obj->post_type && ! tpc_vai_ao_google( $obj->ID ) ) {
		return false;
	}
	return $url;
}, 10, 3 );

/* ---------------------------------------------------------------------------
 * 5. Montagem da página
 * ------------------------------------------------------------------------- */
function tpc_niveis() {
	return array( 'alta' => 'Alta incidência', 'media' => 'Média incidência', 'baixa' => 'Baixa incidência' );
}
/*
 * 0.12.1: parágrafo da lei seca. O artigo vai inteiro (ferramentas/conferir_lei.py reprova corte calado), então a
 * epígrafe ("Furto qualificado") ganha estilo de rubrica e o corte explícito "(...)" fica visível como corte.
 */
function tpc_lei_p( $para ) {
	if ( in_array( $para, array( '(...)', '[...]', '...' ), true ) ) {
		return '<p class="tpc-lei__corte" title="Trecho omitido; o artigo inteiro está na Lei seca do app">(...)</p>';
	}
	$disp = preg_match( '/^(Art\.|§|Pena\b|Par[áa]grafo|[IVXLC]+\s*[-–]|[a-z]\)|\()/u', $para );
	if ( ! $disp && mb_strlen( $para ) <= 160 && ! preg_match( '/[.;:,]$/u', $para ) ) {
		return '<p class="tpc-lei__epigrafe">' . esc_html( $para ) . '</p>';
	}
	return '<p>' . esc_html( $para ) . '</p>';
}

/* 0.24.0: lei seca contextualizada (Jonatan, 23/11/2026). O caderno não copia mais o artigo inteiro: explica cada
   dispositivo com a origem ("§ 2º", "Pena") e destaca só a redação que a banca cobra ao pé da letra ("trechos", que o
   conferir_lei.py exige literais no acervo). O texto completo fica na Lei seca do app; a citação "art. 13 do CP" do
   rodapé vira, no navegador, o botão que abre o artigo do acervo em janela (tp-leis). Assim o caderno não substitui a
   leitura da lei e não envelhece quando ela muda: o conferir_lei.py avisa pelo "conferido" (hash do artigo). */
function tpc_lei_regras( $l ) {
	/* 14/12/2026 (Jonatan): "Art. 78." solto não diz de que lei é. Cada bloco abre com a referência completa ("Art. 78 do
	   Código Tributário Nacional"), tirada do campo `ref`, que todo bloco tem e o conferir.sh exige com a norma. Vale para o
	   site e para o app (que mostra a mesma página com ?tp_embed=1), sem mexer nas 5,5 mil regras dos JSON. */
	$ref = trim( (string) ( $l['ref'] ?? '' ) );
	$h   = '' !== $ref ? '<p class="tpc-norma">' . esc_html( mb_strtoupper( mb_substr( $ref, 0, 1 ) ) . mb_substr( $ref, 1 ) ) . '</p>' : '';
	$h  .= '<ul class="tpc-regras">';
	foreach ( $l['regras'] as $r ) {
		$h .= '<li>' . tpc_html( $r ) . '</li>';
	}
	$h .= '</ul>';
	if ( ! empty( $l['trechos'] ) && is_array( $l['trechos'] ) ) {
		$h .= '<p class="tpc-trechos"><span class="tpc-rotulo">Redação que cai ao pé da letra</span>';
		foreach ( $l['trechos'] as $x ) {
			$h .= '<q class="tpc-lei">' . esc_html( $x ) . '</q>';
		}
		$h .= '</p>';
	}
	$h .= tpc_literalidades( $l['literalidades'] ?? null );
	$h .= '<p class="tpc-fonte">Leia na íntegra: ' . ( function_exists( 'tpla_leia' ) ? tpla_leia( $l ) : esc_html( $l['ref'] ?? '' ) ); // 0.51.0
	if ( ! empty( $l['url'] ) ) {
		$h .= ' · <a href="' . esc_url( $l['url'] ) . '" rel="noopener" target="_blank">texto oficial</a>';
	}
	return $h . ' · <a href="' . esc_url( home_url( '/estudar/' ) ) . '">Ler na Lei seca do app</a></p>';
}

/* 0.26.0: literalidade que a banca troca (playbook, seção 13.3). Só onde há troca real: o trecho literal do acervo, com a
   palavra trocada marcada ("marcas"), e logo abaixo a afirmação de prova, o gabarito dela e o porquê, num card só. O
   conferir_lei.py exige o trecho literal no artigo e cada marca dentro do trecho. */
function tpc_literalidades( $lits ) {
	if ( empty( $lits ) || ! is_array( $lits ) ) {
		return '';
	}
	$h = '';
	foreach ( $lits as $x ) {
		$tr = (string) ( $x['trecho'] ?? '' );
		$gb = (string) ( $x['gabarito'] ?? '' );
		if ( '' === $tr || empty( $x['afirmacao'] ) || ! in_array( $gb, array( 'C', 'E' ), true ) ) {
			continue;
		}
		$q = esc_html( $tr );
		foreach ( (array) ( $x['marcas'] ?? array() ) as $m ) {
			$m = esc_html( (string) $m );
			if ( '' !== $m ) {
				$q = preg_replace( '/' . preg_quote( $m, '/' ) . '/u', '<mark>' . $m . '</mark>', $q, 1 );
			}
		}
		/* 12/12/2026: rótulos fixos ("Literalidade que a banca troca", "Gabarito da afirmação acima:", "Por quê:")
		   saem do HTML e vêm do CSS (tpc.css, ::before). Eram ~200 KB repetidos no caderno de Processo Civil (972
		   caixas), que chegou a 1,9 MB, perto do corte de 2 MB do Googlebot. O leitor vê o mesmo texto. */
		$h .= '<div class="tpc-literal"><q class="tpc-lei">' . $q . '</q>'
			. '<p class="tpc-af">' . tpc_html( $x['afirmacao'] ) . '</p>'
			. '<p class="tpc-gab"><b>' . ( 'C' === $gb ? 'Certo' : 'Errado' ) . '.</b></p>'
			. ( ! empty( $x['porque'] ) ? '<p class="tpc-pq">' . tpc_html( $x['porque'] ) . '</p>' : '' )
			. '</div>';
	}
	return $h;
}

/* 0.26.0: "Cada figura, em uma linha" (playbook, seção 13.2). Tabela de completude: toda figura, espécie ou classificação
   que a prova cobra recebe uma definição curta e, se houver, o ponto de atenção. Vem depois do esquema. */
function tpc_figuras( $f, $hb = 'h3', $sec = null ) {
	$linhas = is_array( $f['linhas'] ?? null ) ? $f['linhas'] : array();
	if ( ! $linhas ) {
		return '';
	}
	$col = is_array( $f['colunas'] ?? null ) && 3 === count( $f['colunas'] ) ? $f['colunas'] : array( 'Figura', 'O que é', 'Atenção' );
	$h   = '<section class="tpc-bloco"><' . $hb . '>' . esc_html( $f['titulo'] ?? ( $sec ? $sec( 'cada figura, em uma linha' ) : 'Cada figura, em uma linha' ) ) . ( ! empty( $f['rotulo'] ) ? ' <span class="tpc-tag">' . esc_html( $f['rotulo'] ) . '</span>' : '' ) . '</' . $hb . '>';
	$h  .= '<div class="tpc-rolagem"><table class="tpc-figuras"><thead><tr><th>' . esc_html( $col[0] ) . '</th><th>' . esc_html( $col[1] ) . '</th><th>' . esc_html( $col[2] ) . '</th></tr></thead><tbody>';
	$grupo = null;
	foreach ( $linhas as $l ) {
		if ( ! empty( $l['grupo'] ) && $l['grupo'] !== $grupo ) {
			$grupo = $l['grupo'];
			$h    .= '<tr class="tpc-figuras__grupo"><th colspan="3" scope="colgroup">' . esc_html( $grupo ) . '</th></tr>';
		}
		$h .= '<tr><td><strong>' . tpc_html( $l['nome'] ?? '' ) . '</strong></td><td>' . tpc_html( $l['o_que_e'] ?? '' ) . '</td><td>' . tpc_html( $l['atencao'] ?? '' ) . '</td></tr>';
	}
	return $h . '</tbody></table></div></section>';
}

/* 0.26.0: "Para entender este tema" (playbook, seção 13.7). Só em tema que depende de conceito de outro tema: até três
   itens, cada um com a ideia em uma frase simples e o link para o tema onde ela está explicada.
   0.39.2: o link usa tpc_link_tema (âncora #tema na página da matéria; URL própria só com "pagina_propria"). Antes
   ia para a URL antiga do tema, que dá 301 para a âncora: link interno para redirecionamento (Search Console). */
function tpc_para_entender( $itens, $irmaos = array() ) {
	if ( empty( $itens ) || ! is_array( $itens ) ) {
		return '';
	}
	$mapa = array();
	foreach ( (array) $irmaos as $ir ) {
		$mapa[ $ir->post_name ] = $ir;
	}
	$h = '<aside class="tpc-ponte"><p class="tpc-rotulo">Para entender este tema</p><ul>';
	foreach ( array_slice( $itens, 0, 3 ) as $x ) {
		$h .= '<li>' . tpc_html( $x['texto'] ?? '' );
		$sl = (string) ( $x['tema'] ?? '' );
		if ( $sl && isset( $mapa[ $sl ] ) ) {
			$h .= ' <a href="' . esc_url( tpc_link_tema( $mapa[ $sl ] ) ) . '">Ver: ' . esc_html( $mapa[ $sl ]->post_title ) . '</a>';
		}
		$h .= '</li>';
	}
	return $h . '</ul></aside>';
}

function tpc_html( $s ) {
	return wp_kses_post( (string) $s );
}

/* 0.16.0: última mudança relevante do tema ("mudancas" no JSON), para o selo "Atualizado" de quem já tinha lido.
   Só entram lei nova ou alterada, correção de erro e jurisprudência que muda a conclusão (regras no LEIA-ME).
   A data do post não serve: reordenar o caderno ou trocar uma vírgula também a muda. */
function tpc_tipos_mudanca() {
	return array( 'lei' => 'Lei alterada', 'correcao' => 'Correção', 'juris' => 'Jurisprudência nova' );
}
function tpc_mudanca( $t ) {
	$m     = array( 'em' => '', 'nota' => '' );
	$tipos = tpc_tipos_mudanca();
	foreach ( (array) ( $t['mudancas'] ?? array() ) as $x ) {
		$em = (string) ( $x['em'] ?? '' );
		$nt = trim( wp_strip_all_tags( (string) ( $x['nota'] ?? '' ) ) );
		$tp = (string) ( $x['tipo'] ?? '' );
		if ( $nt && isset( $tipos[ $tp ] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $em ) && $em > $m['em'] ) {
			$m = array( 'em' => $em, 'nota' => $tipos[ $tp ] . ': ' . $nt );
		}
	}
	return $m;
}

/* 0.16.5: ilustração do tema ("figura" no JSON), depois do esquema. Só onde o desenho ensina algo que a tabela não
   mostra (estrutura, posição, fluxo); o esquema em HTML continua sendo o texto equivalente para o Google e o leitor
   de tela. Arquivos em assets/figuras/: a versão larga no computador e, quando houver, a vertical no celular
   (<picture> pela largura da tela), com largura e altura declaradas para não deslocar a página. */
/* 0.23.0: mapa da lei ("mapa" no JSON). Tabela com TODOS os crimes da lei no tema geral dela, gerada e conferida contra
   o acervo por ferramentas/mapa_lei.py (conduta, pena e, à mão, o que a banca troca). Com mais de 12 linhas fica
   recolhida em <details>: o texto continua no HTML (o Google lê) e a página não vira um rolo para quem só quer o card. */
function tpc_mapa( $mapas, $hb = 'h3' ) {
	if ( empty( $mapas ) || ! is_array( $mapas ) ) {
		return '';
	}
	$h = '';
	foreach ( $mapas as $m ) {
		$linhas = is_array( $m['linhas'] ?? null ) ? $m['linhas'] : array();
		if ( ! $linhas ) {
			continue;
		}
		$troca = false;
		foreach ( $linhas as $li ) {
			if ( ! empty( $li['troca'] ) ) {
				$troca = true;
				break;
			}
		}
		$n    = count( $linhas );
		$tab  = '<div class="tpc-rolagem"><table class="tpc-mapa__tabela"><thead><tr><th scope="col">Conduta</th><th scope="col">Pena</th>' . ( $troca ? '<th scope="col">O que a banca troca</th>' : '' ) . '</tr></thead><tbody>';
		foreach ( $linhas as $li ) {
			$tab .= '<tr><td><strong class="tpc-mapa__art">Art. ' . esc_html( $li['art'] ?? '' ) . '</strong> ' . esc_html( $li['conduta'] ?? '' ) . '</td>'
				. '<td>' . esc_html( $li['pena'] ?? '' ) . '</td>'
				. ( $troca ? '<td>' . esc_html( $li['troca'] ?? '' ) . '</td>' : '' ) . '</tr>';
		}
		$tab .= '</tbody></table></div>';
		$h   .= '<section class="tpc-bloco tpc-mapa"><' . $hb . '>Mapa da lei' . ( ! empty( $m['rotulo'] ) ? ' <span class="tpc-tag">' . esc_html( $m['rotulo'] ) . '</span>' : '' ) . '</' . $hb . '>';
		if ( $n > 12 ) {
			$h .= '<details class="tpc-mapa__dobra"><summary>Ver as ' . (int) $n . ' condutas, com a pena de cada uma</summary>' . $tab . '</details>';
		} else {
			$h .= $tab;
		}
		$h .= '</section>';
	}
	return $h;
}

function tpc_figura_src( $arq ) {
	$arq = (string) $arq;
	return preg_match( '#^figuras/[a-z0-9-]+\.(svg|webp|png|jpg)$#', $arq ) ? TPI_URL . 'assets/' . $arq . '?v=' . TPI_VERSION : '';
}
function tpc_figura( $f, $hb = 'h3' ) {
	if ( ! is_array( $f ) || empty( $f['alt'] ) ) {
		return ''; // sem texto alternativo não publica
	}
	$src = tpc_figura_src( $f['src'] ?? '' );
	if ( ! $src ) {
		return '';
	}
	$w   = (int) ( $f['largura'] ?? 0 );
	$a   = (int) ( $f['altura'] ?? 0 );
	$dim = $w && $a ? ' width="' . $w . '" height="' . $a . '"' : '';
	$cel = tpc_figura_src( $f['src_celular'] ?? '' );
	$h   = '<section class="tpc-bloco"><' . $hb . '>Ilustração' . ( ! empty( $f['rotulo'] ) ? ' <span class="tpc-tag">' . esc_html( $f['rotulo'] ) . '</span>' : '' ) . '</' . $hb . '>';
	$h  .= '<figure class="tpc-figura' . ( $cel ? ' tpc-figura--dupla' : '' ) . '"><a class="tpc-figura__link" href="' . esc_url( $src ) . '" target="_blank" rel="noopener" title="Abrir a ilustração em tamanho grande"><picture>';
	if ( $cel ) {
		$wc  = (int) ( $f['largura_celular'] ?? 0 );
		$ac  = (int) ( $f['altura_celular'] ?? 0 );
		$h  .= '<source media="(max-width: 1023px)" srcset="' . esc_url( $cel ) . '"' . ( $wc && $ac ? ' width="' . $wc . '" height="' . $ac . '"' : '' ) . '>';
	}
	$h .= '<img src="' . esc_url( $src ) . '"' . $dim . ' alt="' . esc_attr( $f['alt'] ) . '" loading="lazy" decoding="async"></picture></a>';
	if ( ! empty( $f['legenda'] ) ) {
		$h .= '<figcaption>' . tpc_html( $f['legenda'] ) . ' <a href="' . esc_url( $src ) . '" target="_blank" rel="noopener">Ampliar</a></figcaption>';
	}
	return $h . '</figure></section>';
}

/* Mesmo marcador do informativo (tpi.js cuida do estado e do login). */
function tpc_botao_lido( $p, $disc_titulo, $fim = false ) {
	// 0.44.0 (Google lê só os 2 MB iniciais do HTML; Processual Civil chegou a 2,09 MB): o caderno manda só a caixa
	// com os data-*; o tpi.js (montaLido) põe dentro o botão, os ícones e o convite, iguais aos de antes. Eram ~1,4 KB
	// por caixa, duas por tema (≈270 KB no Processual Civil). A caixa já saía com hidden e só aparecia pelo JS.
	return '<div class="tpi-lido tpi-lido--topo tpc-lido' . ( $fim ? ' tpc-lido--fim' : '' ) . '" data-tpi-id="' . esc_attr( $p->ID ) . '" data-tpi-tipo="caderno" data-tpi-titulo="' . esc_attr( $disc_titulo . ': ' . $p->post_title ) . '" data-tpi-url="' . esc_url( tpc_link_tema( $p ) ) . '"' . tpi_attr_mudanca( tpc_mudanca( tpc_dados( $p->ID ) ) ) . ' data-tpi-montar hidden></div>';
}

function tpc_incidencia( $inc ) {
	if ( ! is_array( $inc ) || empty( $inc['nivel'] ) || empty( $inc['base'] ) ) {
		return ''; // sem amostra declarada não há selo
	}
	// Só Alta e Média: a base de incidência classifica parte dos itens, então pouca ocorrência não prova
	// que o tema cai pouco (regra da base em /incidencia, 10/11/2026). "Baixa" e "0 de N" nunca aparecem.
	$niveis = tpc_niveis();
	$nivel  = in_array( $inc['nivel'], array( 'alta', 'media' ), true ) ? $inc['nivel'] : '';
	if ( ! $nivel ) {
		return '';
	}
	$h = '<p class="tpc-freq"><span class="tpc-pill tpc-pill--' . $nivel . '">' . esc_html( $niveis[ $nivel ] ) . '</span> <span class="tpc-freq__base">' . esc_html( $inc['base'] ) . '</span>';
	if ( ! empty( $inc['bancas'] ) && is_array( $inc['bancas'] ) ) {
		$b = array();
		foreach ( $inc['bancas'] as $banca => $n ) {
			$b[] = esc_html( $banca ) . ' <b>' . (int) $n . '</b>';
		}
		$h .= ' <span class="tpc-freq__bancas">' . implode( ' · ', $b ) . '</span>';
	}
	return $h . '</p>';
}

/* 0.66.0 (Jonatan 10/12/2026, SEO on-page): na página própria do tema ($solo), os títulos das seções levam o termo
   do tema ("Prisão preventiva: esquema", "Prisão preventiva na lei seca"), como fazem os concorrentes da 1ª página.
   O termo é o título até os dois-pontos. No card dentro do caderno os títulos continuam curtos (o tema já está no h2). */
function tpc_termo( $titulo ) {
	return trim( explode( ':', (string) $titulo )[0] );
}

function tpc_card( $p, $disc, $irmaos, $nivel_h = 2, $solo = false ) {
	$t    = tpc_dados( $p->ID );
	$tm   = tpc_termo( $p->post_title );
	$sec  = $solo ? function ( $s, $sep = ': ' ) use ( $tm ) {
		return $tm . $sep . $s;
	} : null;
	$tit  = function ( $curto, $s, $sep = ': ' ) use ( $sec ) {
		return esc_html( $sec ? $sec( $s, $sep ) : $curto );
	};
	$slug = $p->post_name;
	$hn   = 'h' . $nivel_h;
	$hb   = 'h' . ( $nivel_h + 1 );
	$escr = tpc_escrito( $t );
	$h    = '<article class="tpc-tema' . ( $escr ? '' : ' is-rascunho' ) . '" id="' . esc_attr( $slug ) . '" aria-labelledby="tpc-t-' . esc_attr( $slug ) . '">';
	$h   .= '<header class="tpc-tema__topo">';
	if ( ! empty( $t['base'] ) || ! empty( $t['grupo'] ) ) {
		$h .= '<p class="tpc-kicker">' . esc_html( implode( ' · ', array_filter( array( $t['grupo'] ?? '', $t['base'] ?? '' ) ) ) ) . '</p>';
	}
	$h .= '<' . $hn . ' id="tpc-t-' . esc_attr( $slug ) . '" class="tpc-tema__titulo">' . esc_html( $p->post_title ) . ' <a class="tpc-ancora" href="#' . esc_attr( $slug ) . '" aria-label="Link para este tema">#</a></' . $hn . '>';
	$h .= tpc_incidencia( $t['incidencia'] ?? null );
	if ( ! empty( $t['revisado_em'] ) ) {
		$cur = tpc_autor( tpc_dados( $disc->ID ) );
		$h  .= '<p class="tpc-revisado">Revisado por ' . esc_html( $cur['nome'] ) . ' em <time datetime="' . esc_attr( $t['revisado_em'] ) . '">' . esc_html( tpi_data_br( $t['revisado_em'] ) ) . '</time></p>';
	}
	$h .= tpc_botao_lido( $p, $disc->post_title );
	if ( ! empty( $t['ja_caiu'] ) && is_array( $t['ja_caiu'] ) ) { // 0.26.0: prova de cobrança numa linha, fora do texto de estudo
		$h .= '<p class="tpc-jacaiu"><span>Já caiu em:</span> ' . esc_html( implode( '; ', array_map( 'strval', $t['ja_caiu'] ) ) ) . '</p>';
	}
	$h .= '</header>';
	$h .= tpc_para_entender( $t['para_entender'] ?? null, $irmaos );

	if ( $escr ) {
		$h .= '<div class="tpc-30s"><p class="tpc-rotulo">Em 30 segundos</p>' . tpc_html( wpautop( $t['resumo'] ) ) . '</div>';
	} else {
		$h .= '<p class="tpc-aviso">Este tema está sendo escrito. Enquanto isso, a lei e a prática já estão disponíveis.</p>';
	}

	if ( ! empty( $t['esquema']['html'] ) ) {
		$h .= '<section class="tpc-bloco"><' . $hb . '>' . $tit( 'Esquema', 'esquema' ) . ( ! empty( $t['esquema']['rotulo'] ) ? ' <span class="tpc-tag">' . esc_html( $t['esquema']['rotulo'] ) . '</span>' : '' ) . '</' . $hb . '><div class="tpc-rolagem">' . tpc_html( $t['esquema']['html'] ) . '</div></section>';
	}

	$h .= tpc_figuras( $t['figuras'] ?? null, $hb, $sec );
	$h .= tpc_figura( $t['figura'] ?? null, $hb );
	$h .= tpc_mapa( $t['mapa'] ?? null, $hb );

	if ( ! empty( $t['lei'] ) && is_array( $t['lei'] ) ) {
		$so_regras = ! array_filter( $t['lei'], function ( $l ) {
			return empty( $l['regras'] );
		} );
		$h .= '<section class="tpc-bloco"><' . $hb . '>' . ( $so_regras ? $tit( 'Na lei seca', 'na lei seca', ' ' ) . ' <span class="tpc-tag">cada dispositivo, em resumo</span>' : $tit( 'Lei seca', 'na lei seca', ' ' ) . ' <span class="tpc-tag">texto oficial</span>' ) . '</' . $hb . '>';
		foreach ( $t['lei'] as $l ) {
			if ( ! empty( $l['regras'] ) && is_array( $l['regras'] ) ) {
				$h .= tpc_lei_regras( $l );
				continue;
			}
			$paras = array_filter( array_map( 'trim', preg_split( "/\n\s*\n/", (string) ( $l['texto'] ?? '' ) ) ) );
			$h    .= '<blockquote class="tpc-lei">';
			foreach ( $paras as $para ) {
				$h .= tpc_lei_p( $para );
			}
			$h .= '</blockquote><p class="tpc-fonte">' . esc_html( $l['fonte'] ?? '' );
			if ( ! empty( $l['url'] ) ) {
				$h .= ' · <a href="' . esc_url( $l['url'] ) . '" rel="noopener" target="_blank">texto oficial</a>';
			}
			$h .= ' · <a href="' . esc_url( home_url( '/estudar/' ) ) . '">Ler na Lei seca do app</a></p>';
		}
		$h .= '</section>';
	}

	if ( ! empty( $t['detalhes'] ) && is_array( $t['detalhes'] ) ) { // 0.26.0: o que a prova cobra além do resumo, sempre à vista
		$h .= '<section class="tpc-bloco"><' . $hb . '>' . $tit( 'Detalhes que caem', 'detalhes que caem em prova' ) . '</' . $hb . '><ul class="tpc-detalhes">';
		foreach ( $t['detalhes'] as $x ) {
			$h .= '<li>' . tpc_html( $x ) . '</li>';
		}
		$h .= '</ul></section>';
	}

	if ( ! empty( $t['macetes'] ) && is_array( $t['macetes'] ) ) {
		$h .= '<section class="tpc-bloco"><' . $hb . '>' . $tit( 'Macete', 'macete' ) . '</' . $hb . '><div class="tpc-macetes">';
		foreach ( $t['macetes'] as $m ) {
			$h .= '<div class="tpc-macete"><strong class="tpc-macete__sigla">' . esc_html( $m['sigla'] ?? '' ) . '</strong><span class="tpc-macete__texto">' . tpc_html( $m['texto'] ?? '' ) . '</span></div>';
		}
		$h .= '</div></section>';
	}

	if ( ! empty( $t['juris'] ) && is_array( $t['juris'] ) ) {
		$h .= '<section class="tpc-bloco"><' . $hb . '>' . $tit( 'Jurisprudência', 'na jurisprudência', ' ' ) . '</' . $hb . '><ul class="tpc-juris">';
		foreach ( $t['juris'] as $j ) {
			$h .= '<li><span class="tpc-juris__quem">' . esc_html( $j['quem'] ?? '' ) . '</span><span>' . tpc_html( $j['texto'] ?? '' ) . '</span>';
			if ( empty( $j['url'] ) ) {
				$j['url'] = tpc_comentado_por_quem( $j['quem'] ?? '' ); // 0.45.0
			}
			if ( ! empty( $j['url'] ) ) {
				/* 0.10.2: só o post do site é "julgado comentado"; link de tribunal diz que é a fonte oficial. */
				$interno = 0 === strpos( $j['url'], '/' ) || false !== strpos( $j['url'], wp_parse_url( home_url(), PHP_URL_HOST ) );
				$rotulo  = $j['link'] ?? ( $interno ? 'Ver julgado comentado' : 'Ver no site do tribunal' );
				$h      .= '<a href="' . esc_url( $j['url'] ) . '"' . ( $interno ? '' : ' rel="noopener"' ) . '>' . esc_html( $rotulo ) . '</a>';
			}
			$h .= '</li>';
		}
		$h .= '</ul></section>';
	}

	$h .= tpc_julgados_recentes( $p->ID, $hb, $sec ); // 0.49.0
	if ( function_exists( 'tpt_bloco_caderno' ) && $p->post_parent ) { // 30/12/2026: tema -> Jurisprudência em Teses comentada
		$h .= tpt_bloco_caderno( get_post_field( 'post_name', $p->post_parent ) . '#' . $p->post_name, $hb );
	}

	$pg = $t['pegadinha'] ?? null;
	if ( is_array( $pg ) && ! empty( $pg['afirmacao'] ) && in_array( $pg['gabarito'] ?? '', array( 'C', 'E' ), true ) ) {
		$gab = 'C' === $pg['gabarito'] ? 'Certo' : 'Errado';
		$h  .= '<section class="tpc-bloco"><' . $hb . '>' . $tit( 'Pegadinha de banca', 'pegadinha de banca' ) . ' <span class="tpc-tag">Questão</span></' . $hb . '>'
			. '<div class="tpc-ce" data-gab="' . esc_attr( $pg['gabarito'] ) . '"><p class="tpc-ce__afirmacao">' . tpc_html( $pg['afirmacao'] ) . '</p>'
			. '<details class="tpc-ce__gabarito"><summary>Ver gabarito</summary><p><strong>Gabarito: ' . $gab . '.</strong> ' . tpc_html( $pg['explicacao'] ?? '' ) . '</p></details></div></section>';
	}

	if ( ! empty( $t['pegadinhas'] ) && is_array( $t['pegadinhas'] ) ) { // 0.26.0: trocas reais de prova, Errado e Certo lado a lado
		$h .= '<section class="tpc-bloco"><' . $hb . '>' . $tit( 'Pegadinhas que já caíram', 'pegadinhas que já caíram' ) . '</' . $hb . '><ul class="tpc-trocas">';
		foreach ( $t['pegadinhas'] as $x ) {
			$h .= '<li><p><strong class="is-errado">Errado:</strong> ' . tpc_html( $x['errado'] ?? '' ) . '</p><p><strong class="is-certo">Certo:</strong> ' . tpc_html( $x['certo'] ?? '' ) . '</p>'
				. ( ! empty( $x['fonte'] ) ? '<p class="tpc-fonte">' . esc_html( $x['fonte'] ) . '</p>' : '' ) . '</li>';
		}
		$h .= '</ul></section>';
	}

	if ( ! empty( $t['aprofundamento'] ) ) {
		$h .= '<details class="tpc-fundo"><summary><span>Aprofundamento</span> <span class="tpc-fundo__sub">' . esc_html( $t['aprofundamento_rotulo'] ?? 'doutrina e divergências' ) . '</span></summary><div class="tpc-fundo__corpo">' . tpc_html( $t['aprofundamento'] ) . '</div></details>';
	}

	if ( $escr ) { // 0.11.4: o mesmo botão no fim do tema, onde a leitura termina; os dois andam juntos (mesmo data-tpi-id)
		$h .= tpc_botao_lido( $p, $disc->post_title, true );
	}

	// 0.43.0: artigos comentados da lei seca citados em "dispositivos" (só os que já têm página publicada).
	$com = ( ! empty( $t['dispositivos'] ) && function_exists( 'tpl_por_unit' ) ) ? array_intersect_key( tpl_por_unit(), array_flip( (array) $t['dispositivos'] ) ) : array();
	if ( $com ) {
		$h .= '<p class="tpc-rel tpc-comentados"><span>Artigos comentados:</span>';
		foreach ( (array) $t['dispositivos'] as $u ) {
			if ( isset( $com[ $u ] ) ) {
				$h .= ' <a href="' . esc_url( $com[ $u ]['u'] ) . '">' . esc_html( $com[ $u ]['r'] ) . '</a>';
			}
		}
		$h .= '</p>';
	}

	$praticar = tpc_link_praticar( $p, $t );
	$h       .= '<p class="tpc-cta"><span><strong>Pratique ' . esc_html( mb_strtolower( $p->post_title ) ) . ' agora.</strong> Questões no estilo da banca, com revisão espaçada.</span><a class="tpc-cta__botao" data-tpc-praticar="' . esc_attr( $p->ID ) . '"' . tpa_attr( 'caderno', 'conteudo' ) . ' href="' . esc_url( $praticar ) . '">Praticar este tema</a></p>';

	// Relacionados: os do JSON (slugs da mesma disciplina) ou, sem eles, os vizinhos de sumário.
	$rel  = array();
	$mapa = array();
	foreach ( $irmaos as $ir ) {
		$mapa[ $ir->post_name ] = $ir;
	}
	if ( ! empty( $t['relacionados'] ) && is_array( $t['relacionados'] ) ) {
		foreach ( $t['relacionados'] as $r ) {
			if ( isset( $mapa[ $r ] ) ) {
				$rel[] = $mapa[ $r ];
			} else {
				// 0.23.1: tema de outro caderno (Execução Penal ↔ Legislação Penal Especial), se o slug for único.
				$fora = tpc_tema_por_ref( 'outro-caderno#' . $r );
				if ( $fora ) {
					$rel[] = $fora;
				}
			}
		}
	} else {
		$i = array_search( $slug, array_keys( $mapa ), true );
		foreach ( array( $i - 1, $i + 1 ) as $k ) {
			$v = array_values( $mapa );
			if ( false !== $i && isset( $v[ $k ] ) ) {
				$rel[] = $v[ $k ];
			}
		}
	}
	if ( $rel ) {
		$h .= '<p class="tpc-rel"><span>Relacionados:</span>';
		foreach ( $rel as $r ) {
			$h .= ' <a href="' . esc_url( tpc_link_tema( $r ) ) . '">' . esc_html( $r->post_title ) . '</a>';
		}
		$h .= '</p>';
	}
	if ( function_exists( 'tpla_linkar' ) ) { // 0.51.0: menções a artigos viram link para o artigo comentado
		$ctx = tpla_ctx( $t['dispositivos'] ?? array() );
		$h   = tpla_linkar( $h, $ctx );
	}
	if ( function_exists( 'tplj_linkar' ) ) { // 14/12/2026: processo citado com julgado comentado no site vira link
		$h = tplj_linkar( $h );
	}
	if ( function_exists( 'tpln_linkar' ) ) { // 15/12/2026: "Lei 15.438/2026" com página comentada no site vira link
		$h = tpln_linkar( $h );
	}
	return $h . '</article>';
}

/*
 * 0.43.0 (SEO, 04/12/2026): unidade do app -> temas escritos que a citam em "dispositivos". Usado pelo artigo
 * comentado da lei seca para apontar a teoria do tema. Chave com a assinatura dos JSONs: mudou caderno, muda o mapa.
 */
function tpc_temas_por_unit( $unit ) {
	if ( '' === (string) $unit ) {
		return array();
	}
	$k = 'tpc_por_unit_' . substr( tpc_assinatura_arquivos(), 0, 8 );
	$m = get_transient( $k );
	if ( ! is_array( $m ) ) {
		$m     = array();
		$discs = array();
		foreach ( get_posts( array( 'post_type' => 'caderno', 'post_status' => 'publish', 'post_parent__not_in' => array( 0 ), 'numberposts' => -1, 'orderby' => 'menu_order', 'order' => 'ASC' ) ) as $p ) {
			$t = tpc_dados( $p->ID );
			if ( empty( $t['dispositivos'] ) || ! tpc_escrito( $t ) ) {
				continue;
			}
			if ( ! isset( $discs[ $p->post_parent ] ) ) {
				$pai                      = get_post( $p->post_parent );
				$discs[ $p->post_parent ] = ( $pai && 'publish' === $pai->post_status ) ? preg_replace( '/^Caderno de /', '', $pai->post_title ) : null;
			}
			if ( null === $discs[ $p->post_parent ] ) {
				continue;
			}
			foreach ( (array) $t['dispositivos'] as $u ) {
				$m[ $u ][] = array( 'u' => tpc_link_tema( $p ), 't' => $p->post_title, 'c' => $discs[ $p->post_parent ] );
			}
		}
		set_transient( $k, $m, DAY_IN_SECONDS );
	}
	return $m[ $unit ] ?? array();
}

/*
 * 0.45.0 (SEO, 04/12/2026, pedido do Jonatan): julgado citado no tema sem "url" ganha o link do julgado comentado do
 * site quando o número do processo bate (STF/STJ + classe + número, como o atualiza.py da lei seca). Sem rotina: o
 * link aparece sozinho quando um informativo novo comentar um processo que o caderno cita. Medido em 04/12: 0 de
 * 1.416 julgados batiam (os comentados são de 2025-2026; os cadernos citam precedentes clássicos).
 */
function tpc_chaves_proc( $court, $s ) {
	$out = array();
	if ( ! preg_match_all( '/\b(EAREsp|AREsp|EREsp|REsp|RHC|HC|ARE|RE|ADPF|ADI|ADO|ADC|RMS|MS|Rcl|CC|Pet|APn|IAC|AI|Inq|AP)\s*(?:n[º°o.]*\s*)?(\d[\d.]*\d)/i', (string) $s, $m, PREG_SET_ORDER ) ) {
		return $out;
	}
	foreach ( $m as $x ) {
		$n = ltrim( str_replace( '.', '', $x[2] ), '0' );
		if ( strlen( $n ) >= 3 ) {
			$out[] = $court . ':' . strtoupper( $x[1] ) . $n;
		}
	}
	return $out;
}
function tpc_comentado_por_quem( $quem ) {
	$court = false !== strpos( (string) $quem, 'STF' ) ? 'STF' : ( false !== strpos( (string) $quem, 'STJ' ) ? 'STJ' : '' );
	if ( '' === $court ) {
		return '';
	}
	$mapa = wp_cache_get( 'tpc_comentados', 'tpc' );
	if ( ! is_array( $mapa ) ) {
		$k    = 'tpc_comentados_' . substr( md5( TPI_VERSION . '|' . (string) wp_count_posts( 'informativo' )->publish . '|' . (string) get_lastpostmodified( 'gmt', 'informativo' ) ), 0, 8 );
		$mapa = get_transient( $k );
		if ( ! is_array( $mapa ) ) {
			$mapa = array();
			$ids  = get_posts( array( 'post_type' => 'informativo', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids', 'meta_query' => array( array( 'key' => 'tp_processo', 'compare' => '!=', 'value' => '' ) ) ) );
			foreach ( $ids as $id ) {
				if ( 'periodico' === tpi_meta( $id, 'tp_tipo' ) ) {
					continue;
				}
				foreach ( tpc_chaves_proc( (string) tpi_meta( $id, 'tp_tribunal' ), tpi_meta( $id, 'tp_processo' ) ) as $c ) {
					if ( ! isset( $mapa[ $c ] ) ) {
						$mapa[ $c ] = get_permalink( $id );
					}
				}
			}
			set_transient( $k, $mapa, DAY_IN_SECONDS );
		}
		wp_cache_set( 'tpc_comentados', $mapa, 'tpc' );
	}
	foreach ( tpc_chaves_proc( $court, $quem ) as $c ) {
		if ( isset( $mapa[ $c ] ) ) {
			return $mapa[ $c ];
		}
	}
	return '';
}

/*
 * 0.49.0 (SEO, 04/12/2026, pedido do Jonatan): o julgado comentado já aponta para o tema ([tp_caderno tema="disc#tema"]
 * no conteúdo, posto pelo render.py); aqui sai o caminho de volta, tema -> julgados comentados ("Julgados recentes").
 * Script puro, sem rotina: julgado novo com o shortcode entra sozinho no próximo carregamento sem cache.
 * Medido em 04/12: 121 de 139 julgados apontam para algum tema; 113 temas ganham o bloco.
 */
function tpc_julgados_por_tema() {
	$c = wp_cache_get( 'tpc_julgados_tema', 'tpc' );
	if ( is_array( $c ) ) {
		return $c;
	}
	$k = 'tpc_jul_tema_' . substr( md5( tpc_assinatura_arquivos() . '|' . (string) wp_count_posts( 'informativo' )->publish . '|' . (string) get_lastpostmodified( 'gmt', 'informativo' ) ), 0, 8 );
	$m = get_transient( $k );
	if ( ! is_array( $m ) ) {
		$m = array();
		global $wpdb;
		$linhas = $wpdb->get_results( "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_type = 'informativo' AND post_status = 'publish' AND post_content LIKE '%[tp\\_caderno %' ORDER BY post_date DESC" );
		$tema_de = array();
		foreach ( (array) $linhas as $l ) {
			if ( ! preg_match_all( '/\[tp_caderno\s+tema="([^"]+)"/', $l->post_content, $mm ) ) {
				continue;
			}
			$vistos = array();
			foreach ( $mm[1] as $lista ) {
				foreach ( array_filter( array_map( 'trim', explode( ',', $lista ) ) ) as $ref ) {
					if ( ! array_key_exists( $ref, $tema_de ) ) {
						$t              = tpc_tema_por_ref( $ref );
						$tema_de[ $ref ] = $t ? (int) $t->ID : 0;
					}
					$tid = $tema_de[ $ref ];
					if ( ! $tid || isset( $vistos[ $tid ] ) ) {
						continue;
					}
					$vistos[ $tid ] = 1;
					$id    = (int) $l->ID;
					$num   = tpi_meta( $id, 'tp_numero' );
					$trib  = tpi_meta( $id, 'tp_tribunal' );
					$pai   = wp_get_post_parent_id( $id );
					if ( ! $num && $pai ) {
						$num = tpi_meta( $pai, 'tp_numero' );
					}
					if ( ! $trib && $pai ) {
						$trib = tpi_meta( $pai, 'tp_tribunal' );
					}
					$m[ $tid ][] = array(
						'u' => get_permalink( $id ),
						't' => get_the_title( $id ),
						'q' => trim( $trib . ( $num ? ( function_exists( 'tpi_e_extra' ) && tpi_e_extra( $id ) ? ' · Edição Extraordinária ' : ' · Informativo ' ) . $num : '' ) ),
					);
				}
			}
		}
		set_transient( $k, $m, DAY_IN_SECONDS );
	}
	wp_cache_set( 'tpc_julgados_tema', $m, 'tpc' );
	return $m;
}
function tpc_julgados_recentes( $tema_id, $hb, $sec = null ) {
	$lista = tpc_julgados_por_tema()[ (int) $tema_id ] ?? array();
	if ( ! $lista ) {
		return '';
	}
	$h = '<section class="tpc-bloco"><' . $hb . '>' . esc_html( $sec ? $sec( 'julgados recentes' ) : 'Julgados recentes' ) . ' <span class="tpc-tag">comentados</span></' . $hb . '><ul class="tpc-juris tpc-recentes">';
	foreach ( array_slice( $lista, 0, 5 ) as $j ) {
		$h .= '<li><span class="tpc-juris__quem">' . esc_html( $j['q'] ) . '</span><a href="' . esc_url( $j['u'] ) . '">' . esc_html( $j['t'] ) . '</a></li>';
	}
	return $h . '</ul></section>';
}

/* Autor: o do site (tpi_autor) ou o do JSON ("autor": {"nome","credenciais","url"}), para disciplinas fora do Direito. */
/*
 * 0.29.6 (piloto de SEO, 26/11/2026): tema com página própria aparece no caderno só como card curto (título, "Em 30
 * segundos" e o link para a página). O texto completo fica numa URL só, para o caderno não competir com a página do
 * tema. O id/âncora continua igual: sumário, busca e links antigos #slug caem aqui e seguem para o tema.
 */
function tpc_card_curto( $p, $disc ) {
	$t    = tpc_dados( $p->ID );
	$slug = $p->post_name;
	$url  = get_permalink( $p );
	$h    = '<article class="tpc-tema tpc-tema--curto" id="' . esc_attr( $slug ) . '" aria-labelledby="tpc-t-' . esc_attr( $slug ) . '">';
	$h   .= '<header class="tpc-tema__topo">';
	if ( ! empty( $t['base'] ) || ! empty( $t['grupo'] ) ) {
		$h .= '<p class="tpc-kicker">' . esc_html( implode( ' · ', array_filter( array( $t['grupo'] ?? '', $t['base'] ?? '' ) ) ) ) . '</p>';
	}
	$h .= '<h2 id="tpc-t-' . esc_attr( $slug ) . '" class="tpc-tema__titulo"><a href="' . esc_url( $url ) . '">' . esc_html( $p->post_title ) . '</a></h2>';
	$h .= tpc_incidencia( $t['incidencia'] ?? null );
	$h .= tpc_botao_lido( $p, $disc->post_title );
	$h .= '</header>';
	// 0.29.8: o link para a página vem logo abaixo do título, como botão (no rodapé do card passava batido).
	$h .= '<p class="tpc-tema__ir"><a class="tpc-tema__ir-link" href="' . esc_url( $url ) . '">Abrir o tema completo <span aria-hidden="true">→</span></a></p>';
	$h .= '<div class="tpc-30s"><p class="tpc-rotulo">Em 30 segundos</p>' . tpc_html( wpautop( $t['resumo'] ) ) . '</div>';
	return $h . '</article>';
}

function tpc_autor( $d ) {
	$a = tpi_autor();
	if ( ! empty( $d['autor']['nome'] ) ) {
		$a = array( 'nome' => $d['autor']['nome'], 'credenciais' => $d['autor']['credenciais'] ?? '', 'url' => $d['autor']['url'] ?? '' );
	}
	return $a;
}

/* 0.17.0 (Jonatan 17/11/2026): mesma assinatura dos informativos ("Por Jonatan Ramos · atualizado em ...").
   Com "autor" no JSON, vale o autor dado. "revisado_em" entra como mais uma data. */
function tpc_assinatura( $disc_id, $d ) {
	return tpi_byline( array(
		array( 'atualizado em', get_the_modified_date( 'Y-m-d', $disc_id ) ),
		array( mb_strtolower( $d['revisado_rotulo'] ?? 'conferido' ) . ' em', (string) ( $d['revisado_em'] ?? '' ) ),
	), tpc_autor( $d ) );
}

function tpc_pagina_disciplina( $id ) {
	$disc  = get_post( $id );
	$d     = tpc_dados( $id );
	$temas = tpc_temas( $id );
	$h     = '<div class="tpc alignwide">';
	$h    .= tpc_assinatura( $id, $d );
	if ( ! empty( $d['descricao'] ) ) {
		$h .= '<p class="tpc-lede">' . esc_html( $d['descricao'] ) . '</p>';
	}
	if ( ! $temas ) {
		return $h . '<p class="tpc-aviso">Os primeiros temas deste caderno entram em breve.</p>' . tpc_ancoras_antigas( $id ) . '</div>';
	}
	$ids = wp_list_pluck( $temas, 'ID' );
	$h  .= '<p class="tpi-progresso" data-tpi-progresso="' . esc_attr( implode( ',', $ids ) ) . '" data-tpi-nome="temas deste caderno" hidden><span class="tpi-progresso__barra" aria-hidden="true"><span></span></span><span class="tpi-progresso__texto"></span></p>';
	$h  .= '<div class="tpc-grade">';

	// Sumário (agrupado; cada tema com a cor da incidência e o marcador de lido).
	$h    .= '<nav class="tpc-sumario" aria-label="Sumário do caderno"><label class="tpc-rotulo" for="tpc-busca">Buscar no caderno</label><input id="tpc-busca" class="tpc-busca" type="search" placeholder="Ex.: ' . esc_attr( mb_strtolower( $temas[0]->post_title ) ) . '" autocomplete="off"><ol class="tpc-sumario__lista">';
	$grupo = null;
	foreach ( $temas as $p ) {
		$t = tpc_dados( $p->ID );
		$g = (string) ( $t['grupo'] ?? '' );
		if ( $g !== $grupo && '' !== $g ) {
			$h .= '<li class="tpc-sumario__grupo">' . esc_html( $g ) . '</li>';
		}
		$grupo = $g;
		$nv    = $t['incidencia']['nivel'] ?? '';
		$busca = remove_accents( mb_strtolower( $p->post_title . ' ' . ( $t['base'] ?? '' ) . ' ' . implode( ' ', (array) ( $t['palavras'] ?? array() ) ) ) );
		$solo  = tpc_indexavel( $p->ID ); // 0.29.8: tema com página própria abre a página direto do sumário
		$h    .= '<li><a href="' . ( $solo ? esc_url( get_permalink( $p ) ) : '#' . esc_attr( $p->post_name ) ) . '"' . ( $solo ? ' data-tpc-ancora="' . esc_attr( $p->post_name ) . '"' : '' ) . ' data-tpc-busca="' . esc_attr( $busca ) . '" data-tpc-lido="' . esc_attr( $p->ID ) . '"' . tpi_attr_mudanca( tpc_mudanca( $t ) ) . ( tpc_escrito( $t ) ? '' : ' class="is-rascunho"' ) . '>'
			. '<span class="tpc-sumario__nome">' . esc_html( $p->post_title ) . ( $solo ? ' <span class="tpc-sumario__pagina" aria-hidden="true" title="Abre a página do tema">↗</span>' : '' ) . '</span>'
			. ( isset( tpc_niveis()[ $nv ] ) ? '<i class="tpc-ponto tpc-ponto--' . esc_attr( $nv ) . '" title="' . esc_attr( tpc_niveis()[ $nv ] ) . '"></i><span class="tpi-sr"> (' . esc_html( tpc_niveis()[ $nv ] ) . ')</span>' : '' )
			. '<span class="tpc-sumario__lido" hidden></span></a></li>';
	}
	$h .= '</ol><p class="tpc-sumario__vazio" hidden>Nenhum tema com esse termo.</p></nav>';

	$h .= '<div class="tpc-temas">';
	foreach ( $temas as $p ) {
		$h .= tpc_indexavel( $p->ID ) ? tpc_card_curto( $p, $disc ) : tpc_card( $p, $disc, $temas );
	}
	$h .= '</div></div>';

	// Rodapé: fontes, aviso de mudança da lei, links para os informativos do ramo.
	$juridico = false;
	foreach ( $temas as $p ) {
		$t        = tpc_dados( $p->ID );
		$juridico = $juridico || ! empty( $t['lei'] ) || ! empty( $t['juris'] );
	}
	$h .= '<footer class="tpc-rodape">';
	if ( ! empty( $d['fontes'] ) ) {
		$h .= '<p><strong>Fontes:</strong> ' . tpc_html( $d['fontes'] ) . '</p>';
	} elseif ( $juridico ) {
		$h .= '<p><strong>Fontes:</strong> textos legais das bases oficiais (Planalto e Câmara dos Deputados); súmulas, teses e julgados dos sites do STF e do STJ.</p><p><strong>A lei muda.</strong> Cada caderno mostra quando o conteúdo foi conferido.</p>';
	}
	$h .= '<p>Achou algo errado ou desatualizado? Avise em contato@tchaupobreza.com.br.</p>';
	if ( ! empty( $d['ramo'] ) ) {
		$t = get_term_by( 'slug', $d['ramo'], 'ramo_direito' );
		if ( $t && ! is_wp_error( $t ) ) {
			$h .= '<p>Veja também os <a href="' . esc_url( get_term_link( $t ) ) . '">julgados comentados de ' . esc_html( $t->name ) . '</a>.</p>';
		}
	}
	return $h . '</footer>' . tpc_ancoras_antigas( $id ) . '</div>';
}

/*
 * 0.22.0: tema que saiu deste caderno para outro (divisão de caderno grande). O que vem depois do # não chega
 * ao servidor, então o link antigo /cadernos/<este>/#tema leva ao lugar novo por um script curto, só quando a
 * âncora não existe mais nesta página. Os links /cadernos/<este>/<tema>/ saem por 301 (tpc_tema_mudou_de_caderno).
 */
function tpc_temas_que_sairam( $disc_id ) {
	return get_posts( array( 'post_type' => 'caderno', 'post_status' => 'publish', 'numberposts' => -1, 'meta_key' => 'tpc_pai_antigo', 'meta_value' => (string) $disc_id, 'post_parent__not_in' => array( 0, (int) $disc_id ) ) );
}
function tpc_ancoras_antigas( $disc_id ) {
	$mapa = array();
	foreach ( tpc_temas_que_sairam( $disc_id ) as $p ) {
		$mapa[ $p->post_name ] = tpc_link_tema( $p );
	}
	if ( ! $mapa ) {
		return '';
	}
	return '<script>(function(m){var h=decodeURIComponent(location.hash.slice(1));if(h&&m[h]&&!document.getElementById(h)){location.replace(m[h]);}})(' . wp_json_encode( $mapa, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . ');</script>';
}

function tpc_pagina_tema( $id ) {
	$p   = get_post( $id );
	$pai = get_post( $p->post_parent );
	// 0.66.0: autor e data à vista no topo (já estavam só no schema). A data muda só quando o texto do tema muda (tpc_hash).
	$by  = tpi_byline( array( array( 'atualizado em', get_the_modified_date( 'Y-m-d', $p->ID ) ) ), tpc_autor( tpc_dados( $pai->ID ) ) );
	$h   = '<div class="tpc tpc--solo">' . $by . tpc_card( $p, $pai, tpc_temas( $pai->ID ), 2, true );
	// 0.70.0: cartão do app na lateral (desktop) com o convite a praticar ESTE tema (mesmo link do "Praticar este tema").
	if ( ! tpc_eh_embed() ) {
		$h = tpa_lateral( array(
			'secao'  => 'caderno',
			'titulo' => 'Pratique este tema no app',
			'itens'  => array( 'Questões no estilo da banca', 'Revisão espaçada do que você errar', 'Experimente gratuitamente' ),
			'url'    => tpc_link_praticar( $p, tpc_dados( $p->ID ) ),
			'botao'  => 'Praticar este tema',
		) ) . $h;
	}
	return $h . '<p class="tpc-voltar"><a href="' . esc_url( get_permalink( $pai ) ) . '">Ver o ' . esc_html( $pai->post_title ) . ' completo</a></p></div>';
}

add_filter( 'the_content', function ( $content ) {
	if ( ! is_singular( 'caderno' ) || get_the_ID() !== get_queried_object_id() ) {
		return $content;
	}
	$id = get_the_ID();
	return tpc_eh_disciplina( $id ) ? tpc_pagina_disciplina( $id ) : tpc_pagina_tema( $id );
}, 20 );

/* 0.11.4: caderno indexável ligado a um ramo dos informativos (campo "ramo" do JSON), para o link de volta.
   0.24.0: na ordem da vitrine, para o ramo dividido (Penal: Parte Geral e Parte Especial) cair no caderno principal. */
function tpc_caderno_do_ramo( $ramo ) {
	foreach ( get_posts( array( 'post_type' => 'caderno', 'post_parent' => 0, 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'menu_order title', 'order' => 'ASC' ) ) as $p ) {
		$d = tpc_dados( $p->ID );
		if ( ( $d['ramo'] ?? '' ) === $ramo && tpc_indexavel( $p->ID ) ) {
			return $p;
		}
	}
	return null;
}

/* Hub: [tp_cadernos] lista as disciplinas com o número de temas e o progresso de leitura.
   0.11.4: só as indexáveis (com tpc_min_index() temas escritos). As outras seguem no ar para quem chega
   pelo link do informativo, mas não entram na vitrine enquanto estão rasas. */
add_shortcode( 'tp_cadernos', function () {
	$discs = array_values( array_filter( get_posts( array( 'post_type' => 'caderno', 'post_parent' => 0, 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'menu_order title', 'order' => 'ASC' ) ), function ( $p ) {
		return tpc_indexavel( $p->ID ) || tpc_eh_estadual( $p->ID ); // 31/12/2026: caderno estadual raso aparece na faixa, fora do Google
	} ) );
	if ( ! $discs ) {
		return '<p class="tpi-vazio">Os primeiros cadernos entram aqui em breve.</p>';
	}
	// 0.14.0: vitrine com busca de temas, cards com descrição e prévia dos temas, ponte para os guias e para o app.
	$cards = '';
	$cards_est = ''; // 31/12/2026: faixa "Legislação estadual" (um caderno por estado, "grupo_hub": "estadual")
	$busca = array();
	$total = 0;
	$pos   = 0;
	foreach ( $discs as $p ) {
		$d      = tpc_dados( $p->ID );
		$temas  = tpc_temas( $p->ID );
		$ids    = wp_list_pluck( $temas, 'ID' );
		$nome   = $d['disciplina'] ?? $p->post_title;
		$amostra = array();
		foreach ( $temas as $t ) {
			$td = tpc_dados( $t->ID );
			if ( ! tpc_escrito( $td ) ) {
				continue;
			}
			$total++;
			$busca[] = array( 't' => $t->post_title, 'd' => $nome, 'u' => tpc_link_tema( $t ), 'g' => (string) ( $td['grupo'] ?? '' ) ); // 0.68.1: sai o 'p' (palavras é lista; virava o texto "Array" em todos os temas)
			if ( count( $amostra ) < 4 ) {
				$amostra[] = $t->post_title;
			}
		}
		$desc   = wp_strip_all_tags( (string) ( $d['descricao'] ?? '' ) );
		// 26/12/2026: estrela de favorito (botão irmão do link, porque botão dentro de <a> é HTML inválido). Sem JS fica escondida.
		$card   = '<li class="tpv-card tpi-edicao" data-tpv-fav="' . esc_attr( $p->post_name ) . '" data-tpv-i="' . (int) $pos++ . '"' . ( $ids ? ' data-tpi-ids="' . esc_attr( implode( ',', $ids ) ) . '"' : '' ) . '>'
			. '<button type="button" class="tpv-fav" aria-pressed="false" aria-label="' . esc_attr( 'Favoritar ' . $nome ) . '" title="Favoritar: aparece primeiro" hidden><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M12 2.8l2.8 5.7 6.3.9-4.55 4.43 1.07 6.27L12 17.13 6.38 20.1l1.07-6.27L2.9 9.4l6.3-.9z"/></svg></button>'
			. '<a class="tpv-card__link" href="' . esc_url( get_permalink( $p ) ) . '">'
			. '<span class="tpv-card__topo"><span class="tpv-card__selo">' . esc_html( sprintf( _n( '%d tema', '%d temas', count( $ids ) ), count( $ids ) ) ) . '</span>'
			. ( $ids ? '<span class="tpi-edicao__lidos" hidden></span>' : '' ) . '</span>'
			. '<span class="tpv-card__titulo">' . esc_html( $nome ) . '</span>'
			. ( $desc ? '<span class="tpv-card__texto">' . esc_html( wp_trim_words( $desc, 28 ) ) . '</span>' : '' )
			. ( $amostra ? '<span class="tpv-chips">' . implode( '', array_map( function ( $x ) {
				return '<span class="tpv-chip">' . esc_html( $x ) . '</span>';
			}, $amostra ) ) . '</span>' : '' )
			. '<span class="tpv-card__acao">Abrir caderno <span aria-hidden="true">→</span></span>'
			. '</a></li>';
		if ( tpc_eh_estadual( $p->ID ) ) {
			$cards_est .= $card;
		} else {
			$cards .= $card;
		}
	}
	$h  = '<div class="tpv alignwide">';
	$h .= '<section class="tpv-hero" aria-label="Buscar nos cadernos">'
		. '<p class="tpv-hero__olho">' . esc_html( sprintf( '%d disciplinas · %d temas escritos', count( $discs ), $total ) ) . '</p>'
		. '<label class="tpv-hero__titulo" for="tpv-busca">Que tema você quer revisar?</label>'
		. '<div class="tpv-busca"><input id="tpv-busca" type="search" autocomplete="off" placeholder="Ex.: peculato, lesão corporal, ICMS" data-tpv-busca>'
		. '<ul class="tpv-busca__lista" data-tpv-resultados hidden></ul></div>'
		. '<p class="tpv-hero__nota">Cada tema mostra onde o assunto já caiu em prova, explica o que decide a questão e reúne os detalhes que caem e as pegadinhas das bancas.</p>'
		. '<script type="application/json" data-tpv-indice>' . wp_json_encode( $busca, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG ) . '</script>'
		. '</section>';
	// 0.28.1: abertura (a auditoria contou 100 palavras na página): como o caderno é feito e como ele se liga ao app.
	$h .= '<h2 class="tpv-secao">Disciplinas</h2>'
		. '<p class="tpv-secao__texto">Os cadernos são escritos a partir da lei em vigor, da jurisprudência do STF e do STJ e de questões de provas reais, e servem para todos os cargos que cobram a disciplina. Cada afirmação errada que costuma aparecer em prova vem ao lado da versão correta. Quando a lei muda, o tema é conferido de novo, e a data de atualização aparece no topo de cada caderno.</p>'
		. '<p class="tpv-secao__texto">Use a busca acima para ir direto a um tema ou abra a disciplina para ler na ordem. No app, cada questão tem o botão "Rever teoria", que abre o tema certo do caderno.</p>'
		. '<ul class="tpv-grade" data-tpv-favs>' . $cards . '</ul>'
		// 26/12/2026: favoritos sobem para o topo só no navegador do aluno (o HTML do Google segue na ordem da vitrine).
		// Roda logo depois da lista, antes da pintura, para a grade não pular. O clique fica em assets/tpv.js.
		. '<p class="screen-reader-text" role="status" data-tpv-fav-aviso></p>'
		. '<script>(function(){var u=document.querySelector("[data-tpv-favs]"),f=[];try{f=JSON.parse(localStorage.getItem("tpv-cadernos-fav")||"[]")}catch(e){}'
		. 'if(!u||!Array.isArray(f))return;var lis=[].slice.call(u.children);'
		. 'lis.forEach(function(li){var b=li.querySelector(".tpv-fav");if(b)b.hidden=false;var on=f.indexOf(li.getAttribute("data-tpv-fav"))!==-1;li.classList.toggle("is-fav",on);if(b)b.setAttribute("aria-pressed",on?"true":"false")});'
		. 'lis.filter(function(li){return li.classList.contains("is-fav")}).reverse().forEach(function(li){u.insertBefore(li,u.firstChild)});})();</script>';
	if ( $cards_est ) {
		$h .= '<h2 class="tpv-secao" id="legislacao-estadual">Legislação estadual</h2>'
			. '<p class="tpv-secao__texto">Um caderno por estado, com a Constituição do Estado, os estatutos e as leis próprias que os editais estaduais cobram.</p>'
			. '<ul class="tpv-grade">' . $cards_est . '</ul>';
	}
	$h .= tpc_ancoras_aposentados();
	$h .= tpv_ponte_guias( array( 'como-estudar-lei-seca', 'como-estudar-jurisprudencia', 'como-estudar-por-questoes' ), 'Como usar os cadernos no seu estudo' );
	$h .= tpv_cta( 'Transforme o caderno em plano de estudo', 'Escolha o seu concurso e o Tchau Pobreza monta o cronograma pelo edital, com questões e revisões agendadas.', 'Começar pelo meu edital' );
	return $h . '</div>';
} );

/* ---------------------------------------------------------------------------
 * 6. Tema do site: modelo próprio, trilha e classes
 * ------------------------------------------------------------------------- */
add_action( 'init', function () {
	if ( ! function_exists( 'register_block_template' ) ) {
		return;
	}
	register_block_template(
		'tp-informativos//single-caderno',
		array(
			'title'       => 'Caderno',
			'description' => 'Páginas dos cadernos sistematizados (disciplina e tema).',
			'post_types'  => array( 'caderno' ),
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

add_filter( 'render_block_core/post-title', function ( $html, $block ) {
	static $feito = false;
	if ( $feito || ! is_singular( 'caderno' ) || ! empty( $block['attrs']['isLink'] ) ) {
		return $html;
	}
	$feito = true;
	$itens = array( '<a href="' . esc_url( home_url( '/cadernos/' ) ) . '">Cadernos</a>' );
	foreach ( array_reverse( get_post_ancestors( get_queried_object_id() ) ) as $anc ) {
		$itens[] = '<a href="' . esc_url( get_permalink( $anc ) ) . '">' . esc_html( get_the_title( $anc ) ) . '</a>';
	}
	return '<nav class="tpi-trilha alignwide" aria-label="Trilha de navegação"><ol><li>' . implode( '</li><li>', $itens ) . '</li></ol></nav>' . $html;
}, 10, 2 );

add_filter( 'body_class', function ( $c ) {
	if ( is_singular( 'caderno' ) ) {
		$c[] = 'tpi-pagina';
		$c[] = 'tpc-pagina';
	}
	return $c;
} );

/* ---------------------------------------------------------------------------
 * 7. Dados estruturados: WebPage + Article + BreadcrumbList (sem FAQPage: o Google restringiu esse
 *    resultado a sites de governo e saúde em 2023)
 * ------------------------------------------------------------------------- */
add_action( 'wp_head', function () {
	if ( ! is_singular( 'caderno' ) || ! apply_filters( 'tpi_schema_ativo', true ) ) {
		return;
	}
	$id    = get_queried_object_id();
	$d     = tpc_dados( $id );
	$a     = tpc_autor( tpc_eh_disciplina( $id ) ? $d : tpc_dados( wp_get_post_parent_id( $id ) ) );
	$pessoa = array( '@type' => 'Person', 'name' => $a['nome'], 'url' => $a['url'] );
	$autor  = $pessoa; // 0.17.0: a assinatura visível é da pessoa
	$url   = get_permalink( $id );
	$page  = array( '@type' => 'WebPage', '@id' => $url, 'url' => $url, 'name' => wp_strip_all_tags( get_the_title( $id ) ), 'inLanguage' => 'pt-BR' );
	if ( ! tpc_eh_disciplina( $id ) && ! empty( $d['revisado_em'] ) ) { // revisão humana só no tema lido de fato
		$page['reviewedBy']   = $pessoa;
		$page['lastReviewed'] = $d['revisado_em'];
	}
	$art = array(
		'@type'               => 'Article',
		'@id'                 => $url . '#article',
		'headline'            => wp_strip_all_tags( get_the_title( $id ) ),
		'description'         => $d['descricao'] ?? wp_strip_all_tags( (string) ( $d['resumo'] ?? '' ) ),
		'datePublished'       => get_post_time( 'c', true, $id ),
		'dateModified'        => get_post_modified_time( 'c', true, $id ),
		'author'              => $autor,
		'editor'              => $pessoa,
		'publisher'           => array( '@type' => 'Organization', 'name' => get_bloginfo( 'name' ), 'url' => home_url( '/' ) ),
		'mainEntityOfPage'    => $url,
		'isPartOf'            => array( '@id' => $url ),
		'inLanguage'          => 'pt-BR',
		'isAccessibleForFree' => true,
	);
	if ( tpc_eh_disciplina( $id ) ) {
		$art['about'] = array( '@type' => 'Thing', 'name' => $d['disciplina'] ?? get_the_title( $id ) );
		$partes       = array();
		foreach ( tpc_temas( $id ) as $p ) {
			if ( tpc_escrito( tpc_dados( $p->ID ) ) ) {
				$partes[] = array( '@type' => 'WebPageElement', 'name' => $p->post_title, 'url' => tpc_link_tema( $p ) );
			}
		}
		if ( $partes ) {
			$art['hasPart'] = $partes;
		}
	}
	$itens = array( array( 'name' => 'Cadernos', 'url' => home_url( '/cadernos/' ) ) );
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

/* 0.29.6: title da página própria do tema na grafia buscada ("seo_titulo" no JSON), sem mudar o nome do tema.
   0.52.0 (07/12/2026): a página da disciplina sai com title de busca ("Resumo de X: teoria e questões de concurso")
   em vez de "Caderno de X - Tchau Pobreza". Ubersuggest BR 07/12: "resumo de direito administrativo" 320/mês x
   "apostila" 90; constitucional 260 x 110; penal 170; civil 140; "caderno de X" sem volume. H1 e URL não mudam;
   "seo_titulo" no JSON da disciplina ainda vence o modelo. */
function tpc_titulo_seo_disciplina( $d ) {
	$n = trim( (string) ( $d['disciplina'] ?? '' ) );
	if ( '' === $n ) {
		return '';
	}
	$n = preg_replace( '/: (.+)$/u', ' ($1)', $n ); // "Direito Penal: Parte Geral" -> "Direito Penal (Parte Geral)"
	foreach ( array( "Resumo de $n: teoria e questões de concurso", "Resumo de $n para concursos", "Resumo de $n" ) as $t ) {
		if ( mb_strlen( $t ) <= 65 ) {
			return $t;
		}
	}
	return "Resumo de $n";
}
add_filter( 'rank_math/frontend/title', function ( $title ) {
	if ( ! is_singular( 'caderno' ) ) {
		return $title;
	}
	$id = get_queried_object_id();
	$d  = tpc_dados( $id );
	if ( ! empty( $d['seo_titulo'] ) ) {
		return $d['seo_titulo'];
	}
	if ( tpc_eh_disciplina( $id ) ) {
		$t = tpc_titulo_seo_disciplina( $d );
		return '' !== $t ? $t : $title;
	}
	return $title;
} );

/* Descrição para o Rank Math. 0.66.0: o campo "descricao" do JSON vence sempre (o Rank Math já vinha com o resumo
   inteiro, ~900 caracteres, e a descrição curta escrita para a busca nunca chegava ao HTML). Vale só no tema.
   Sem ele, só preenche vazio. */
add_filter( 'rank_math/frontend/description', function ( $desc ) {
	if ( ! is_singular( 'caderno' ) ) {
		return $desc;
	}
	$id = get_queried_object_id();
	$d  = tpc_dados( $id );
	if ( ! empty( $d['descricao'] ) && ! tpc_eh_disciplina( $id ) ) { // na disciplina "descricao" é o texto de abertura, longo
		return wp_strip_all_tags( (string) $d['descricao'] );
	}
	if ( '' !== (string) $desc ) {
		return $desc;
	}
	return wp_strip_all_tags( (string) ( $d['descricao'] ?? $d['resumo'] ?? '' ) );
} );

/* ---------------------------------------------------------------------------
 * 8. Assets
 * ------------------------------------------------------------------------- */
add_action( 'wp_enqueue_scripts', function () {
	$conteudo = is_singular() ? (string) get_post_field( 'post_content', get_queried_object_id() ) : '';
	if ( ! is_singular( 'caderno' ) && ! has_shortcode( $conteudo, 'tp_cadernos' ) ) {
		return;
	}
	wp_enqueue_style( 'tp-informativos', TPI_URL . 'assets/tpi.css', array(), TPI_VERSION );
	wp_enqueue_style( 'tp-cadernos', TPI_URL . 'assets/tpc.css', array( 'tp-informativos' ), TPI_VERSION );
	if ( has_shortcode( $conteudo, 'tp_cadernos' ) ) {
		tpv_assets();
	}
	$cfg = tpi_supabase();
	// 28/12/2026: grifo, sublinhado e nota no tema do caderno (Jonatan: "os recursos de anotação nos cadernos").
	// As regras são as da lei seca (tplg.js, ~4 KB gzip), antes do tpi.js; também no tema aberto dentro do app (?tp_embed=1).
	$dep = array();
	if ( is_singular( 'caderno' ) ) {
		wp_enqueue_script( 'tp-lei-grifos', TPI_URL . 'assets/tplg.js', array(), TPI_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		$dep = array( 'tp-lei-grifos' );
	}
	wp_enqueue_script( 'tp-informativos', TPI_URL . 'assets/tpi.js', $dep, TPI_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
	wp_localize_script( 'tp-informativos', 'TPI', array( 'url' => untrailingslashit( $cfg['url'] ), 'key' => $cfg['key'], 'appUrl' => $cfg['appUrl'], 'google' => $cfg['google'] ?? '', 'signup' => ! empty( $cfg['signup'] ), 'rest' => esc_url_raw( rest_url() ), 'card' => tpi_card_cfg() ) );
}, 11 );

/* ---------------------------------------------------------------------------
 * 9. Link dos informativos para os cadernos (0.9.1, decisão do Jonatan em 10/11/2026)
 *    No fim de cada "Conceito de base" do julgado (core/details com a classe tpi-conceito), quando o título do
 *    conceito cita um tema escrito do caderno, entra um link real <a href> para a âncora do tema. Com JavaScript,
 *    o clique abre uma prévia na própria página (gaveta no computador, folha de baixo no celular); o href continua
 *    sendo o do caderno. O conceito fica no julgado: nada sai da página nem é copiado do caderno.
 *    Marcação explícita ([tp_caderno tema="disc#tema"], seção 3) vence. Sem ela, casamento automático: título do tema
 *    ou um dos "conceitos" do JSON no título do conceito, palavra inteira, sem acento; vence o termo mais longo.
 *    Assim os julgados antigos, sem marcação, também ganham o link quando o tema entra no caderno.
 * ------------------------------------------------------------------------- */
function tpc_norm( $s ) {
	$s = remove_accents( mb_strtolower( wp_strip_all_tags( html_entity_decode( (string) $s, ENT_QUOTES, 'UTF-8' ) ) ) );
	return ' ' . trim( preg_replace( '/[^a-z0-9]+/', ' ', $s ) ) . ' ';
}
/**
 * Palavras lidas de um tema (texto visível: resumo, lei, juris, detalhes, figuras etc.), sem os campos de ligação e busca.
 * O app usa para estimar o tempo de leitura da etapa Teoria do IE (antes era um "2 min por tema" fixo; um tema médio passa
 * de 1.000 palavras). 14/12/2026.
 */
function tpc_palavras_tema( $v, $chave = '' ) {
	static $fora = array( 'slug', 'tax', 'dispositivos', 'conceitos', 'palavras', 'relacionados', 'mudancas', 'grupo', 'base', 'arquivo', 'arquivo_celular', 'img', 'id' );
	if ( in_array( $chave, $fora, true ) ) {
		return 0;
	}
	if ( is_string( $v ) ) {
		$txt = trim( html_entity_decode( wp_strip_all_tags( $v ), ENT_QUOTES, 'UTF-8' ) );
		return '' === $txt ? 0 : count( preg_split( '/\s+/u', $txt ) );
	}
	$n = 0;
	if ( is_array( $v ) ) {
		foreach ( $v as $k => $x ) {
			$n += tpc_palavras_tema( $x, is_string( $k ) ? $k : $chave );
		}
	}
	return $n;
}
function tpc_indice() {
	$idx = get_transient( 'tpc_indice_v3' );
	if ( is_array( $idx ) ) {
		return $idx;
	}
	$idx = array();
	foreach ( get_posts( array( 'post_type' => 'caderno', 'post_status' => 'publish', 'numberposts' => -1, 'post_parent__not_in' => array( 0 ), 'orderby' => 'menu_order', 'order' => 'ASC' ) ) as $p ) {
		$t = tpc_dados( $p->ID );
		if ( ! tpc_escrito( $t ) || 'publish' !== get_post_status( $p->post_parent ) ) {
			continue;
		}
		$chaves = array();
		foreach ( array_merge( array( $p->post_title ), (array) ( $t['conceitos'] ?? array() ) ) as $c ) {
			$n = trim( tpc_norm( $c ) );
			if ( strlen( $n ) >= 4 ) {
				$chaves[] = $n;
			}
		}
		$tem = array();
		if ( ! empty( $t['esquema']['html'] ) ) {
			$tem[] = 'esquema';
		}
		if ( ! empty( $t['lei'] ) ) {
			$tem[] = 'lei seca';
		}
		if ( ! empty( $t['juris'] ) ) {
			$tem[] = 'jurisprudência';
		}
		if ( ! empty( $t['pegadinha'] ) ) {
			$tem[] = 'pegadinha';
		}
		$ult = array_pop( $tem );
		$idx[] = array(
			'id'     => $p->ID,
			'titulo' => $p->post_title,
			'chaves' => $chaves,
			'url'    => tpc_link_tema( $p ),
			'disc'   => get_the_title( $p->post_parent ),
			'grupo'  => (string) ( $t['grupo'] ?? '' ),
			'tem'    => $tem ? implode( ', ', $tem ) . ' e ' . $ult : (string) $ult,
			// 0.11.0: ligação com o app (tópico da taxonomia e dispositivo do acervo) e endereço do próprio tema, que abre embutido.
			'tax'    => array_values( array_filter( array_map( 'strval', (array) ( $t['tax'] ?? array() ) ) ) ),
			'dis'    => array_values( array_filter( array_map( 'strval', (array) ( $t['dispositivos'] ?? array() ) ) ) ),
			'post'   => get_permalink( $p ),
			'mud'    => tpc_mudanca( $t ), // 0.16.0
			'pal'    => tpc_palavras_tema( $t ), // 14/12/2026: tamanho de leitura do tema, para o app estimar o tempo
		);
	}
	set_transient( 'tpc_indice_v3', $idx, DAY_IN_SECONDS );
	return $idx;
}
function tpc_tema_para( $texto ) {
	$alvo   = tpc_norm( $texto );
	$melhor = null;
	$tam    = 0;
	foreach ( tpc_indice() as $t ) {
		foreach ( $t['chaves'] as $c ) {
			if ( strlen( $c ) > $tam && false !== strpos( $alvo, ' ' . $c . ' ' ) ) {
				$melhor = $t;
				$tam    = strlen( $c );
			}
		}
	}
	return $melhor;
}
function tpc_link_conceito( $t, $com_tema = false ) {
	$meta = implode( ' · ', array_filter( array( $t['grupo'], $t['tem'] ) ) );
	return '<p class="tpi-conceito__caderno tpc-ir"><a class="tpc-ir__link" href="' . esc_url( $t['url'] ) . '" data-tpc-previa="' . esc_attr( $t['id'] ) . '">'
		. '<span class="tpc-ir__icone" aria-hidden="true"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 7v14"/><path d="M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z"/></svg></span>'
		. '<span>Aprofundar no ' . esc_html( $t['disc'] . ( $com_tema ? ': ' . $t['titulo'] : '' ) ) . ' <span aria-hidden="true">→</span></span></a>'
		. ( $meta ? '<span class="tpc-ir__meta">' . esc_html( $meta ) . '</span>' : '' ) . '</p>';
}
add_filter( 'render_block_core/details', function ( $html, $block ) {
	if ( ! is_singular( 'informativo' ) || false === strpos( (string) ( $block['attrs']['className'] ?? '' ), 'tpi-conceito' ) ) {
		return $html;
	}
	// Conceito já marcado com [tp_caderno] pelo projeto dos informativos: a marcação explícita vence.
	if ( false !== strpos( $html, 'tpi-conceito__caderno' ) || false !== strpos( $html, '[tp_caderno' ) ) {
		return $html;
	}
	if ( ! preg_match( '#<summary[^>]*>(.*?)</summary>#s', $html, $m ) ) {
		return $html;
	}
	$t = tpc_tema_para( $m[1] );
	if ( ! $t ) {
		return $html;
	}
	wp_enqueue_style( 'tp-cadernos', TPI_URL . 'assets/tpc.css', array(), TPI_VERSION );
	$pos = strrpos( $html, '</details>' );
	return false === $pos ? $html : substr( $html, 0, $pos ) . tpc_link_conceito( $t ) . substr( $html, $pos );
}, 10, 2 );

/* Prévia: só os blocos de leitura rápida; o resto fica no caderno. */
function tpc_previa_html( $p ) {
	$t   = tpc_dados( $p->ID );
	$pai = get_post( $p->post_parent );
	$h   = '<div class="tpc tpc-previa">';
	if ( ! empty( $t['base'] ) || ! empty( $t['grupo'] ) ) {
		$h .= '<p class="tpc-kicker">' . esc_html( implode( ' · ', array_filter( array( $t['grupo'] ?? '', $t['base'] ?? '' ) ) ) ) . '</p>';
	}
	$h .= '<h2 class="tpc-tema__titulo" id="tpc-previa-titulo">' . esc_html( $p->post_title ) . '</h2>';
	$h .= tpc_incidencia( $t['incidencia'] ?? null );
	$h .= tpc_botao_lido( $p, $pai->post_title );
	$h .= '<div class="tpc-30s"><p class="tpc-rotulo">Em 30 segundos</p>' . tpc_html( wpautop( $t['resumo'] ?? '' ) ) . '</div>';
	if ( ! empty( $t['esquema']['html'] ) ) {
		$h .= '<div class="tpc-rolagem">' . tpc_html( $t['esquema']['html'] ) . '</div>';
	}
	if ( ! empty( $t['lei'][0]['regras'] ) ) {
		$h .= tpc_lei_regras( $t['lei'][0] );
	} elseif ( ! empty( $t['lei'][0]['texto'] ) ) {
		$h .= '<blockquote class="tpc-lei">';
		foreach ( array_filter( array_map( 'trim', preg_split( "/\n\s*\n/", (string) $t['lei'][0]['texto'] ) ) ) as $para ) {
			$h .= tpc_lei_p( $para );
		}
		$h .= '</blockquote>';
	}
	return $h . '</div>';
}
add_action( 'rest_api_init', function () {
	register_rest_route( 'tp/v1', '/caderno-previa/(?P<id>\d+)', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true', // só conteúdo publicado e público
		'callback'            => function ( WP_REST_Request $req ) {
			$p = get_post( (int) $req['id'] );
			if ( ! $p || 'caderno' !== $p->post_type || 'publish' !== $p->post_status || ! $p->post_parent || ! tpc_escrito( tpc_dados( $p->ID ) ) ) {
				return new WP_Error( 'tpc_invalido', 'Tema não encontrado.', array( 'status' => 404 ) );
			}
			$t   = tpc_dados( $p->ID );
			$res = rest_ensure_response( array(
				'html'     => tpc_previa_html( $p ),
				'url'      => tpc_link_tema( $p ),
				'caderno'  => get_the_title( $p->post_parent ),
				'praticar' => tpc_link_praticar( $p, $t ),
			) );
			$res->header( 'Cache-Control', 'public, max-age=600' );
			return $res;
		},
	) );
} );

/* ---------------------------------------------------------------------------
 * 10. Leitura no app (0.11.0, decisão do Jonatan em 10/11/2026: "contextual em fases")
 *     O Estudo inteligente mostra "Ler o resumo" num tópico novo e "Rever teoria" depois de um erro, abrindo o tema
 *     num painel do app (o mesmo do julgado comentado). Duas peças, nenhuma no Supabase:
 *     - GET tp/v1/cadernos-indice: temas escritos com os campos tax e dispositivos do JSON, leve e com cache;
 *     - ?tp_embed=1 no endereço do tema: só o card, sem cabeçalho e rodapé do site, fora do índice (noindex + X-Robots-Tag),
 *       com o canonical na âncora do caderno. O conteúdo continua num lugar só (o JSON), sem cópia no app.
 * ------------------------------------------------------------------------- */
function tpc_eh_embed() {
	if ( ! isset( $_GET['tp_embed'] ) || '1' !== $_GET['tp_embed'] || ! is_singular( 'caderno' ) ) {
		return false;
	}
	return ! tpc_eh_disciplina( get_queried_object_id() );
}
add_action( 'template_redirect', function () {
	if ( tpc_eh_embed() && ! headers_sent() ) {
		header( 'X-Robots-Tag: noindex, follow', true );
	}
}, 5 );
add_filter( 'rank_math/frontend/canonical', function ( $c ) {
	return tpc_eh_embed() ? tpc_link_tema( get_post( get_queried_object_id() ) ) : $c;
} );
add_filter( 'body_class', function ( $c ) {
	if ( tpc_eh_embed() ) {
		$c[] = 'tp-embed';
	}
	return $c;
} );
add_action( 'wp', function () {
	if ( ! tpc_eh_embed() ) {
		return;
	}
	add_filter( 'show_admin_bar', '__return_false' );
	remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
	remove_action( 'wp_print_styles', 'print_emoji_styles' );
	remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
} );
add_action( 'wp_enqueue_scripts', function () {
	if ( tpc_eh_embed() ) {
		wp_dequeue_script( 'hostinger-reach-embed' );
	}
}, 999 );
add_action( 'wp_head', function () {
	if ( ! tpc_eh_embed() ) {
		return;
	}
	// Links do tema (julgados, lei, caderno completo) abrem fora do painel. O botão "Praticar" some: o aluno já está no app.
	echo '<base target="_blank">' . "\n";
	echo '<style id="tpc-embed">body.tp-embed header.wp-block-template-part,body.tp-embed footer.wp-block-template-part,body.tp-embed .tpi-trilha,body.tp-embed .tpc-cta,body.tp-embed .tpc-ancora,body.tp-embed .wp-block-post-title,#wpadminbar{display:none!important}html{margin-top:0!important}body.tp-embed main{margin-top:0!important;padding-top:16px!important}</style>' . "\n";
}, 1 );

add_action( 'rest_api_init', function () {
	register_rest_route( 'tp/v1', '/cadernos-indice', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true', // só temas publicados e escritos
		'callback'            => function () {
			$items = array();
			foreach ( tpc_indice() as $i ) {
				if ( empty( $i['tax'] ) && empty( $i['dis'] ) ) {
					continue;
				}
				$items[] = array(
					'i' => (int) $i['id'], // 0.12.6: o lido do aluno é o registro "informativo:<i>" (o mesmo do botão Marcar como lido)
					'u' => $i['post'],  // abre embutido (?tp_embed=1)
					'a' => $i['url'],   // "Abrir no site": âncora no caderno
					't' => $i['titulo'],
					'c' => $i['disc'],
					'g' => $i['grupo'],
					'x' => $i['tax'],
					'd' => $i['dis'],
				);
				// 14/12/2026: palavras do tema (o app estima o tempo de leitura da etapa Teoria por aqui).
				if ( ! empty( $i['pal'] ) ) {
					$items[ count( $items ) - 1 ]['w'] = (int) $i['pal'];
				}
				// 0.16.0: última mudança relevante (AAAA-MM-DD e frase); o app compara com o readAt do lido que já baixou.
				if ( ! empty( $i['mud']['em'] ) ) {
					$items[ count( $items ) - 1 ]['m'] = $i['mud']['em'];
					$items[ count( $items ) - 1 ]['n'] = $i['mud']['nota'];
				}
			}
			$res = rest_ensure_response( array( 'v' => 1, 'items' => $items ) );
			// O transient (limpo a cada sincronização) deixa a resposta barata; navegador e CDN seguram por 1 h.
			$res->header( 'Cache-Control', 'public, max-age=3600' );
			$res->header( 'X-LiteSpeed-Cache-Control', 'no-cache' );
			return $res;
		},
	) );
} );
