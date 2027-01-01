<?php
/**
 * 0.18.0: Páginas de concurso (/concursos/<slug>/): guia de estudos + edital verticalizado.
 * 0.25.0: título "Edital verticalizado SIGLA ANO: cargo" (era "Guia de estudos ...") e página da PM-AL.
 * 0.50.0: o edital verticalizado sai em planilha (CSV para Excel) e em PDF (impressão do navegador), com as marcações
 *         T/Q/R do aparelho; title do Rank Math termina em "· PDF e planilha". Motivo: nas buscas "edital verticalizado
 *         pcpe/pmpe" (Ubersuggest, 04/12/2026) o topo é de PDFs para baixar e de páginas que oferecem o arquivo.
 *         Campos opcionais no JSON: "pesos_nota" (aviso sob o gráfico de pesos) e "ordem_guia" (texto do passo
 *         "Por onde começar") para edital que só dá o peso por bloco, como o de Agente da PC-PE.
 *
 * Piloto aprovado pelo Jonatan em 17/11/2026 (thread "Criar páginas de estudo por concurso"), com 5 concursos.
 * Página de ESTUDO, não de notícia: ficha curta e datada do edital (banca, vagas, inscrições, prova, edital),
 * "Como estudar para X" em 4 passos gerados dos dados do edital + 1 parágrafo escrito à mão sobre a banca,
 * e o edital verticalizado com as colunas T/Q/R (teoria, questões, revisão), salvas no aparelho (localStorage).
 *
 * Fontes:
 * - concursos/<slug>.json: parte editorial (revisada no PR). Formato em concursos/LEIA-ME.md.
 * - Questões por tópico e texto do edital: concursos.json gravado pelo deploy do app (plugin tchau-pobreza,
 *   app/concursos.json, gerado por scripts/coverage/concursos.ts). Quando entram questões no app, a página muda
 *   sozinha no próximo deploy dele. Se o arquivo do app não existir, vale a cópia concursos/dados-app.json.
 * - concursos/links.json: tópico do edital → tema do caderno.
 *
 * Indexação: só com pelo menos tpcon_min_index() dos tópicos com questões no app (antes, noindex,follow e fora do
 * sitemap), contra página rasa (política de scaled content).
 * Vocabulário: "questões", nunca "Certo/Errado". Nada de "o plano é gratuito": desde 01/01/2027 há plano pago, e a chamada é "experimente gratuitamente" (Jonatan).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TPCON_DIR', dirname( __DIR__ ) . '/concursos' );

function tpcon_min_index() {
	return (float) apply_filters( 'tpcon_min_index', 0.6 );
}

/* ---------------------------------------------------------------------------
 * 1. Tipo de conteúdo
 * ------------------------------------------------------------------------- */
add_action( 'init', function () {
	register_post_type(
		'concurso',
		array(
			'labels'       => array(
				'name'          => 'Concursos',
				'singular_name' => 'Concurso',
				'all_items'     => 'Todos',
				'edit_item'     => 'Editar',
			),
			'description'  => 'Guias de estudo por concurso. O conteúdo vem de concursos/*.json no plugin e do deploy do app.',
			'public'       => true,
			'hierarchical' => false,
			'has_archive'  => false, // o hub /concursos/ é uma Página comum com [tp_concursos]
			'rewrite'      => array( 'slug' => 'concursos', 'with_front' => false ),
			'menu_icon'    => 'dashicons-clipboard',
			'show_in_rest' => true,
			'rest_base'    => 'concursos',
			'supports'     => array( 'title', 'editor', 'excerpt', 'revisions', 'custom-fields', 'author' ),
		)
	);
	foreach ( array( 'tpcon_hash', 'tpcon_dados' ) as $k ) {
		register_post_meta( 'concurso', $k, array( 'type' => 'string', 'single' => true, 'show_in_rest' => true, 'auth_callback' => function () {
			return current_user_can( 'edit_posts' );
		} ) );
	}
} );

function tpcon_dados( $id ) {
	$d = json_decode( (string) get_post_meta( $id, 'tpcon_dados', true ), true );
	return is_array( $d ) ? $d : array();
}

/* ---------------------------------------------------------------------------
 * 2. Dados do app (questões por tópico e texto do edital)
 * ------------------------------------------------------------------------- */
function tpcon_arquivo_app() {
	$app = WP_PLUGIN_DIR . '/tchau-pobreza/app/concursos.json';
	$app = apply_filters( 'tpcon_arquivo_app', $app );
	return is_readable( $app ) ? $app : TPCON_DIR . '/dados-app.json';
}

/* Plano do app ($id = id do plano no catálogo, ex.: pmpe). Guardado em transient pela data do arquivo. */
function tpcon_plano( $id ) {
	static $mem = array();
	if ( isset( $mem[ $id ] ) ) {
		return $mem[ $id ];
	}
	$f     = tpcon_arquivo_app();
	$chave = 'tpcon_' . md5( $f . '|' . (string) @filemtime( $f ) . '|' . $id );
	$p     = get_transient( $chave );
	if ( ! is_array( $p ) ) {
		$todos = json_decode( (string) @file_get_contents( $f ), true );
		$p     = array();
		if ( isset( $todos['planos'][ $id ] ) ) {
			$p           = $todos['planos'][ $id ];
			$p['gerado'] = $todos['gerado'] ?? '';
			$p['pronto'] = (int) ( $todos['pronto'] ?? 3 );
		}
		if ( ! $p && TPCON_DIR . '/dados-app.json' !== $f ) { // plano novo ainda não está no app instalado
			$reserva = json_decode( (string) @file_get_contents( TPCON_DIR . '/dados-app.json' ), true );
			if ( isset( $reserva['planos'][ $id ] ) ) {
				$p           = $reserva['planos'][ $id ];
				$p['gerado'] = $reserva['gerado'] ?? '';
				$p['pronto'] = (int) ( $reserva['pronto'] ?? 3 );
			}
		}
		set_transient( $chave, $p, DAY_IN_SECONDS );
	}
	return $mem[ $id ] = $p;
}

/* 23/12/2026 (Jonatan: "a gente ganha cliques com edital verticalizado de PC-MG que ainda não saiu"): página com o
 * edital completo transcrito aqui, sem plano do app ligado a ele (Receita 2026, MP-PE, TRT-23). O campo "edital_local"
 * aponta para concursos/editais/<arquivo>.json, no mesmo formato do concursos.json do app (disciplinas, grupos, tópicos),
 * com questões zeradas. A página esconde os selos de questões e diz, no texto de "app_texto", o que o app cobre.
 * Quando o plano do app passar a ter este edital e 60% dos tópicos com questões, tire "edital_local" e a página volta a
 * ler o app (antes disso, tirar o campo manda a página para noindex). */
function tpcon_sem_app( $c ) {
	return ! empty( $c['edital_local'] );
}
function tpcon_plano_c( $c ) {
	if ( ! tpcon_sem_app( $c ) ) {
		return tpcon_plano( $c['plano'] ?? '' );
	}
	static $mem = array();
	$f = TPCON_DIR . '/editais/' . basename( (string) $c['edital_local'] ) . '.json';
	if ( ! isset( $mem[ $f ] ) ) {
		$p          = json_decode( (string) @file_get_contents( $f ), true );
		$mem[ $f ]  = is_array( $p ) ? array_merge( $p, array( 'gerado' => '', 'pronto' => 3 ) ) : array();
	}
	return $mem[ $f ];
}

function tpcon_cobertura( $plano, $sem_peso_zero = false ) {
	$total = 0;
	$com   = 0;
	$pr    = (int) ( $plano['pronto'] ?? 3 );
	foreach ( $plano['disciplinas'] ?? array() as $d ) {
		if ( $sem_peso_zero && isset( $d['peso'] ) && 0.0 === (float) $d['peso'] ) {
			continue; // 13/12/2026: na matriz do ENAMED, os conteúdos de peso 0 atravessam as áreas e não têm questões próprias.
		}
		foreach ( $d['topicos'] as $t ) {
			$total++;
			$com += ( (int) $t['questoes'] >= $pr ) ? 1 : 0;
		}
	}
	return array( $com, $total );
}

function tpcon_indexavel( $id ) {
	$d     = tpcon_dados( $id );
	// 23/12/2026: edital completo transcrito com guia próprio indexa mesmo sem questões no app (a busca quer o edital verticalizado).
	if ( tpcon_excecao_index( $d ) || ( tpcon_sem_app( $d ) && tpcon_plano_c( $d ) ) ) {
		return true;
	}
	$plano = tpcon_plano( $d['plano'] ?? '' );
	list( $com, $total ) = tpcon_cobertura( $plano, 'medicina' === tpcon_area( $d ) );
	return $total > 0 && $com / $total >= tpcon_min_index();
}

/**
 * 13/12/2026 (piloto de medicina, Jonatan escolheu "Indexar com exceção sinalizada"): página sem questões no app pode
 * indexar se o JSON trouxer "indexar_sem_questoes" com "motivo" e "revisar_em" (AAAA-MM-DD). A exceção vence sozinha
 * na data de revisão: depois dela a página volta à regra dos 60% até alguém renovar ou tirar o campo.
 */
function tpcon_excecao_index( $c ) {
	$e = $c['indexar_sem_questoes'] ?? null;
	if ( ! is_array( $e ) || empty( $e['motivo'] ) || empty( $e['revisar_em'] ) ) {
		return false;
	}
	return wp_date( 'Y-m-d' ) <= (string) $e['revisar_em'];
}

/** Área do guia: "" (jurídico, o padrão) ou "medicina" (piloto de 13/12/2026: sem lei seca, sem questões no app). */
function tpcon_area( $c ) {
	return 'medicina' === ( $c['area'] ?? '' ) ? 'medicina' : '';
}

/* ---------------------------------------------------------------------------
 * 3. Sincronização: concursos/<slug>.json → posts (mesmo esquema dos cadernos)
 * ------------------------------------------------------------------------- */
function tpcon_arquivos() {
	$a = glob( TPCON_DIR . '/*.json' );
	return array_values( array_filter( $a ? $a : array(), function ( $f ) {
		return ! in_array( basename( $f ), array( 'dados-app.json', 'links.json' ), true );
	} ) );
}
add_action( 'init', function () {
	$s = TPI_VERSION;
	foreach ( tpcon_arquivos() as $f ) {
		$s .= '|' . basename( $f ) . ':' . filesize( $f ) . ':' . filemtime( $f );
	}
	$sig = md5( $s );
	if ( get_option( 'tpcon_sync_assinatura' ) === $sig || get_transient( 'tpcon_sync_trava' ) ) {
		return;
	}
	set_transient( 'tpcon_sync_trava', 1, 2 * MINUTE_IN_SECONDS );
	$ok     = true;
	$vistos = array();
	foreach ( tpcon_arquivos() as $f ) {
		$slug = tpcon_sincroniza( $f );
		$ok   = $slug && $ok;
		if ( $slug ) {
			$vistos[] = $slug;
		}
	}
	if ( $ok ) {
		foreach ( get_posts( array( 'post_type' => 'concurso', 'post_status' => 'publish', 'numberposts' => -1 ) ) as $p ) {
			if ( ! in_array( $p->post_name, $vistos, true ) ) {
				wp_update_post( array( 'ID' => $p->ID, 'post_status' => 'draft' ) );
			}
		}
		update_option( 'tpcon_sync_assinatura', $sig, true );
	}
	tpcon_garante_hub();
	delete_transient( 'tpcon_sync_trava' );
}, 31 );

/* 0.25.0: o título começa pelo que se busca ("edital verticalizado pmpe" = 1.000/mês no Ubersuggest, 24/11/2026;
 * "guia de estudos pm pe" = 0). "Guia de estudos" fica no fim do title e no sobretítulo. */
function tpcon_titulo( $c ) {
	if ( ! empty( $c['titulo'] ) ) { // 13/12/2026: exame sem cargo nem edital verticalizado na busca (ENAMED)
		return (string) $c['titulo'];
	}
	$extra = ! empty( $c['ano'] ) ? ' ' . $c['ano'] : ( tpcon_referencia( $c ) ? ' (pré-edital)' : '' );
	return 'Edital verticalizado ' . $c['sigla'] . $extra . ': ' . $c['cargo'];
}

/* Campo referencia (09/12/2026): cargo sem edital próprio nem anterior (ex.: PC-TO Oficial Investigador, cargo criado em 2025).
 * "referencia" diz em qual edital de outro órgão a página se apoia ("edital da PC-PE 2026 (Cebraspe)");
 * troca os textos de "último edital" e marca o título como pré-edital. Sai do JSON no dia do edital. */
/* Campo lista_previsao (23/12/2026): o edital saiu, mas o plano do app ainda é o da previsão (PC-TO Oficial Investigador).
 * A ficha já segue o edital oficial; o texto do campo avisa, no topo da ficha, que a lista de tópicos ainda é a da previsão,
 * e a linha de fontes deixa de dizer "transcrito do edital oficial". Tirar o campo quando o plano for refeito pelo edital. */
function tpcon_lista_previsao( $c ) {
	return ! empty( $c['lista_previsao'] ) ? (string) $c['lista_previsao'] : '';
}

function tpcon_referencia( $c ) {
	return ( empty( $c['ano'] ) && ! empty( $c['referencia'] ) ) ? (string) $c['referencia'] : '';
}

/* 0.50.0: title do Rank Math. Era "· guia de estudos" (sem busca); a busca "edital verticalizado <sigla>" quer o arquivo. */
function tpcon_titulo_seo( $c ) {
	return tpcon_titulo( $c ) . ' · PDF e planilha';
}

function tpcon_sincroniza( $arquivo ) {
	$c = json_decode( (string) file_get_contents( $arquivo ), true );
	if ( ! is_array( $c ) || empty( $c['slug'] ) || ( empty( $c['plano'] ) && empty( $c['edital_local'] ) ) || empty( $c['sigla'] ) || empty( $c['cargo'] ) ) {
		return '';
	}
	$slug   = sanitize_title( $c['slug'] );
	$titulo = tpcon_titulo( $c );
	$json   = wp_json_encode( $c, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	$hash   = md5( tpcon_titulo_seo( $c ) . '|' . $json ); // o title do Rank Math entra no hash para mudar junto
	$q      = get_posts( array( 'post_type' => 'concurso', 'post_status' => array( 'publish', 'draft', 'private' ), 'name' => $slug, 'numberposts' => 1 ) );
	$p      = $q ? $q[0] : null;
	if ( $p && get_post_meta( $p->ID, 'tpcon_hash', true ) === $hash && 'publish' === $p->post_status ) {
		return $slug;
	}
	$post = array(
		'post_type'    => 'concurso',
		'post_status'  => 'publish',
		'post_title'   => $titulo,
		'post_name'    => $slug,
		'menu_order'   => (int) ( $c['ordem'] ?? 0 ),
		'post_excerpt' => $c['descricao'] ?? '',
		// Só para a busca do WP e a análise do Rank Math; a página é montada de tpcon_dados.
		'post_content' => ( $c['descricao'] ?? '' ) . "\n\n" . wp_strip_all_tags( (string) ( $c['banca_texto'] ?? '' ) ),
		'post_author'  => 1,
	);
	if ( $p ) {
		$post['ID'] = $p->ID;
	}
	$id = wp_insert_post( wp_slash( $post ), true );
	if ( is_wp_error( $id ) ) {
		return '';
	}
	update_post_meta( $id, 'tpcon_dados', wp_slash( $json ) );
	update_post_meta( $id, 'tpcon_hash', $hash );
	// Rank Math: o JSON é a fonte (como nos guias de Como estudar).
	update_post_meta( $id, 'rank_math_title', tpcon_titulo_seo( $c ) );
	if ( ! empty( $c['descricao'] ) ) {
		update_post_meta( $id, 'rank_math_description', $c['descricao'] );
	}
	$kw = array_filter( array_merge( array( $c['palavra_chave'] ?? '' ), (array) ( $c['secundarias'] ?? array() ) ) );
	if ( $kw ) {
		update_post_meta( $id, 'rank_math_focus_keyword', implode( ',', array_map( 'trim', $kw ) ) );
	}
	return $slug;
}

/* Página /concursos/ com [tp_concursos], criada uma vez se não existir. */
function tpcon_garante_hub() {
	if ( get_option( 'tpcon_hub_criado' ) || ! tpcon_arquivos() ) {
		return;
	}
	if ( ! get_page_by_path( 'concursos' ) ) {
		$id = wp_insert_post( array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'Guias de estudo por concurso',
			'post_name'    => 'concursos',
			'post_content' => "<!-- wp:paragraph -->\n<p>Como estudar para cada concurso, com o edital verticalizado em checklist e as questões do app em cada tópico.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:shortcode -->\n[tp_concursos]\n<!-- /wp:shortcode -->",
			'post_author'  => 1,
		), true );
		if ( ! is_wp_error( $id ) ) {
			update_post_meta( $id, 'rank_math_description', 'Guias de estudo por concurso: como estudar, por onde começar e o edital verticalizado em checklist, com as questões do app em cada tópico.' );
			update_post_meta( $id, 'rank_math_focus_keyword', 'guia de estudos concurso,edital verticalizado' );
		}
	}
	update_option( 'tpcon_hub_criado', 1, false );
}

/* ---------------------------------------------------------------------------
 * 4. Robots e sitemap
 * ------------------------------------------------------------------------- */
function tpcon_atual_nao_indexavel() {
	return is_singular( 'concurso' ) && ! tpcon_indexavel( get_queried_object_id() );
}
add_filter( 'rank_math/frontend/robots', function ( $r ) {
	if ( tpcon_atual_nao_indexavel() ) {
		$r['index']  = 'noindex';
		$r['follow'] = 'follow';
	}
	return $r;
} );
add_filter( 'wp_robots', function ( $r ) {
	if ( tpcon_atual_nao_indexavel() ) {
		unset( $r['index'] );
		$r['noindex'] = true;
		$r['follow']  = true;
	}
	return $r;
} );
add_action( 'init', function () {
	$o = get_option( 'rank-math-options-sitemap' );
	if ( ! is_array( $o ) || ( $o['pt_concurso_sitemap'] ?? '' ) === 'on' ) {
		return;
	}
	$o['pt_concurso_sitemap'] = 'on';
	update_option( 'rank-math-options-sitemap', $o );
	if ( class_exists( '\\RankMath\\Sitemap\\Cache' ) && method_exists( '\\RankMath\\Sitemap\\Cache', 'invalidate_storage' ) ) {
		\RankMath\Sitemap\Cache::invalidate_storage();
	}
}, 99 );
add_filter( 'rank_math/sitemap/exclude_post_type', function ( $excluir, $tipo ) {
	return 'concurso' === $tipo ? false : $excluir;
}, 10, 2 );
add_filter( 'rank_math/sitemap/entry', function ( $url, $tipo, $obj ) {
	if ( 'post' === $tipo && is_object( $obj ) && isset( $obj->post_type ) && 'concurso' === $obj->post_type && ! tpcon_indexavel( $obj->ID ) ) {
		return false;
	}
	return $url;
}, 10, 3 );

/* ---------------------------------------------------------------------------
 * 5. Montagem da página
 * ------------------------------------------------------------------------- */
/* 0.18.6: sem utm_* (link interno com UTM abre sessão nova no GA e apaga a origem real, como Google).
 * O botão clicado vai no evento concurso_cta (tpcon.js); a origem do aluno é gravada na própria página do concurso. */
function tpcon_link_app( $c, $onde ) {
	if ( empty( $c['plano'] ) ) { // sem plano no app (MP-PE, TRT-23): leva à escolha de concurso
		return add_query_arg( array( 'pagina' => 'concursos' ), home_url( '/estudar/' ) );
	}
	return add_query_arg(
		array(
			'plano' => $c['plano'],
		),
		home_url( '/estudar/' )
	);
}

/* Regras de concursos/links.json (lidas uma vez por página). */
function tpcon_links() {
	static $j = null;
	if ( null === $j ) {
		$j = json_decode( (string) @file_get_contents( TPCON_DIR . '/links.json' ), true );
		$j = is_array( $j ) ? $j : array();
	}
	return $j;
}

/*
 * 0.22.2: cadernos de uma disciplina do edital (posts de disciplina publicados), em ordem de preferência.
 * 1º "disciplinas" do links.json (nome composto, como "Direito Civil e Empresarial"); 2º o nome sem "Noções de",
 * comparado sem acento com o campo "disciplina" dos cadernos. Antes só o 1º tópico casado por regra decidia o
 * caderno da disciplina, e "Noções de Direito Administrativo" (PF) ficava sem link apesar do caderno no ar.
 */
function tpcon_cadernos_da_disciplina( $nome ) {
	static $mem = array(), $por_nome = null;
	if ( isset( $mem[ $nome ] ) ) {
		return $mem[ $nome ];
	}
	$slugs = array();
	foreach ( (array) ( tpcon_links()['disciplinas'] ?? array() ) as $r ) {
		if ( ! empty( $r['padrao'] ) && @preg_match( '/' . str_replace( '/', '\/', $r['padrao'] ) . '/u', $nome ) ) {
			$slugs = (array) ( $r['cadernos'] ?? array() );
			break;
		}
	}
	if ( ! $slugs && function_exists( 'tpc_arquivos' ) ) {
		if ( null === $por_nome ) {
			$por_nome = array();
			foreach ( tpc_arquivos() as $arq ) {
				$d = json_decode( (string) @file_get_contents( $arq ), true );
				if ( ! empty( $d['slug'] ) && ! empty( $d['disciplina'] ) ) {
					$por_nome[ trim( tpc_norm( $d['disciplina'] ) ) ] = $d['slug'];
				}
			}
		}
		$n = trim( tpc_norm( $nome ) );
		$n = preg_replace( '/^(nocoes basicas de|nocoes de|conhecimentos de|fundamentos de) /', '', $n );
		if ( isset( $por_nome[ $n ] ) ) {
			$slugs = array( $por_nome[ $n ] );
		}
	}
	$posts = array();
	foreach ( $slugs as $s ) {
		$p = function_exists( 'tpc_post_por' ) ? tpc_post_por( sanitize_title( $s ), 0 ) : null;
		if ( $p && 'publish' === $p->post_status ) {
			$posts[] = $p;
		}
	}
	return $mem[ $nome ] = $posts;
}

/*
 * Tema do caderno para o tópico do edital ($cads = cadernos da disciplina).
 * 1º regra explícita do links.json (vale para qualquer disciplina; "tema" vazio = sem link, para corrigir casamento
 * errado). 2º (0.22.2) casamento automático dos cadernos: título do tema ou um dos "conceitos" no texto do tópico,
 * palavra inteira, sem acento, vence o termo mais longo (o mesmo dos informativos, tpc_tema_para), mas só entre os
 * temas dos cadernos da própria disciplina, para "Poder constituinte" do Constitucional não cair no Administrativo.
 */
function tpcon_tema_caderno( $titulo, $cads = array() ) {
	if ( ! function_exists( 'tpc_tema_por_ref' ) ) {
		return null;
	}
	foreach ( (array) ( tpcon_links()['regras'] ?? array() ) as $r ) {
		if ( @preg_match( '/' . str_replace( '/', '\/', $r['padrao'] ) . '/u', $titulo ) ) {
			return '' === (string) ( $r['tema'] ?? '' ) ? null : tpc_tema_por_ref( $r['tema'] );
		}
	}
	if ( ! $cads || ! function_exists( 'tpc_indice' ) ) {
		return null;
	}
	static $ids_por_cad = array();
	$ok = array();
	foreach ( $cads as $c ) {
		if ( ! isset( $ids_por_cad[ $c->ID ] ) ) {
			$ids_por_cad[ $c->ID ] = array_flip( wp_list_pluck( tpc_temas( $c->ID ), 'ID' ) );
		}
		$ok += $ids_por_cad[ $c->ID ];
	}
	$alvo   = tpc_norm( $titulo );
	$melhor = null;
	$tam    = 0;
	foreach ( tpc_indice() as $t ) {
		if ( ! isset( $ok[ (int) $t['id'] ] ) ) {
			continue;
		}
		foreach ( $t['chaves'] as $ch ) {
			if ( strlen( $ch ) > $tam && false !== strpos( $alvo, ' ' . $ch . ' ' ) ) {
				$melhor = $t;
				$tam    = strlen( $ch );
			}
		}
	}
	return $melhor ? get_post( (int) $melhor['id'] ) : null;
}

function tpcon_lista_e( $itens ) {
	if ( count( $itens ) < 2 ) {
		return implode( '', $itens );
	}
	$ult = array_pop( $itens );
	return implode( ', ', $itens ) . ' e ' . $ult;
}

function tpcon_dias_ate( $ymd ) {
	$tz = wp_timezone();
	$a  = new DateTime( 'today', $tz );
	$b  = new DateTime( $ymd, $tz );
	return (int) $a->diff( $b )->format( '%r%a' );
}

function tpcon_guia( $c, $plano, $total ) {
	$pr    = (int) ( $plano['pronto'] ?? 3 );
	$discs = $plano['disciplinas'] ?? array();
	// Disciplinas alternativas ("Língua Estrangeira · Inglês" e "· Espanhol": o candidato escolhe uma) contam uma vez.
	$ws = tpcon_disc_objetiva( $discs );
	$nome  = 'medicina' === tpcon_area( $c ) ? $c['sigla'] : $c['sigla'] . ' ' . $c['cargo'];
	// Tempo
	if ( ! empty( $c['prova_data'] ) && tpcon_dias_ate( $c['prova_data'] ) > 0 ) {
		$sem   = (int) floor( tpcon_dias_ate( $c['prova_data'] ) / 7 );
		// 0.70.0: reta final pela mesma regra do cronograma (1 a 4 semanas, como o gerador), para os números baterem.
		$reta  = $sem >= 20 ? 4 : ( $sem >= 10 ? 3 : ( $sem >= 5 ? 2 : 1 ) );
		$est   = max( $sem - $reta, 1 );
		$tempo = 'Faltam <b>' . $sem . ' semanas</b> até a prova (' . esc_html( tpi_data_br( $c['prova_data'] ) ) . '). Para ver os ' . $total . ' tópicos uma vez e guardar ' . ( 1 === $reta ? 'a última semana' : 'as ' . $reta . ' últimas semanas' ) . ' só para revisão, a conta dá <b>' . (int) ceil( $total / $est ) . ' tópicos por semana</b>.'
			. ( $sem >= 1 ? ' O <a href="#cronograma">cronograma pronto logo abaixo</a> mostra as horas de cada disciplina.' : '' );
	} elseif ( tpcon_referencia( $c ) ) {
		$tempo = 'Ainda não há edital nem data de prova. Estudar pela base provável (' . esc_html( tpcon_referencia( $c ) ) . ') adianta o trabalho: quando o edital sair, você compara com esta lista e ajusta só o que mudou. O <a href="#cronograma">cronograma modelo logo abaixo</a> mostra as horas de cada disciplina.';
	} elseif ( ! empty( $c['edital_anterior'] ) ) {
		$tempo = 'Ainda não há data de prova. Estudar pelo edital de ' . esc_html( $c['edital_anterior'] ) . ' adianta o trabalho: quando o novo sair, você compara com esta lista e ajusta só o que mudou. O <a href="#cronograma">cronograma modelo logo abaixo</a> mostra as horas de cada disciplina.';
	} else {
		$tempo = 'Divida os ' . $total . ' tópicos pelas semanas que você tem até a prova e guarde o último mês só para revisão. O <a href="#cronograma">cronograma modelo logo abaixo</a> mostra as horas de cada disciplina.';
	}
	// Ordem
	$ordem = '';
	if ( count( $ws ) >= 2 ) {
		$pesos = array_map( function ( $d ) {
			return (float) $d['peso'];
		}, $ws );
		$mx    = max( $pesos );
		$exato = max( $pesos ) - min( $pesos ) < 0.01;
		$igual = ( $mx - min( $pesos ) ) / $mx < 0.1;
		if ( $igual ) {
			usort( $ws, function ( $a, $b ) {
				return count( $b['topicos'] ) - count( $a['topicos'] );
			} );
			$ordem = 'Na ' . esc_html( $c['sigla'] ) . ', ' . ( $exato ? 'todas as disciplinas da objetiva valem o mesmo (' . round( $ws[0]['peso'] ) . ' questões cada)' : 'as disciplinas da objetiva valem quase o mesmo' )
				. '. Então o que decide é o tamanho: <b>' . esc_html( $ws[0]['nome'] ) . '</b> (' . count( $ws[0]['topicos'] ) . ' tópicos) e <b>' . esc_html( $ws[1]['nome'] ) . '</b> (' . count( $ws[1]['topicos'] ) . ') pedem mais semanas. Comece por elas e encaixe as curtas no meio.';
		} else {
			$soma = array_sum( $pesos );
			usort( $ws, function ( $a, $b ) {
				return $b['peso'] <=> $a['peso'];
			} );
			$corte = isset( $ws[3] ) ? (float) $ws[3]['peso'] : -1;
			$top   = array_values( array_filter( array_slice( $ws, 0, 3 ), function ( $d ) use ( $corte ) {
				return (float) $d['peso'] > $corte + 0.01;
			} ) );
			if ( 1 === count( $top ) ) {
				$ordem = '<b>' . esc_html( $top[0]['nome'] ) . '</b> sozinha vale ' . round( $top[0]['peso'] / $soma * 100 ) . '% da prova. Comece por ela e distribua o resto, que pesa parecido, pelo tamanho de cada disciplina.';
			}
		}
		if ( ! $igual && count( $top ) > 1 ) {
			$ordem = 'As ' . ( 2 === count( $top ) ? 'duas' : 'três' ) . ' que mais pesam são ' . tpcon_lista_e( array_map( function ( $d ) use ( $soma ) {
				return '<b>' . esc_html( $d['nome'] ) . '</b> (' . round( $d['peso'] / $soma * 100 ) . '%)';
			}, $top ) ) . '. Juntas, valem ' . round( array_sum( array_column( $top, 'peso' ) ) / $soma * 100 ) . '% da prova. Comece por elas e deixe as leves para intercalar.';
		}
	}
	// 0.50.0: quando o edital só dá o peso por bloco (ex.: PC-PE Agente), o JSON traz o texto do passo.
	if ( ! empty( $c['ordem_guia'] ) ) {
		$ordem = wp_kses_post( $c['ordem_guia'] );
	}
	// Lacunas
	$fracas = array();
	$vistas = array();
	foreach ( $discs as $d ) {
		$base = trim( explode( ' · ', $d['nome'] )[0] );
		if ( isset( $vistas[ $base ] ) ) {
			continue;
		}
		$vistas[ $base ] = 1;
		$d['nome']       = $base;
		$n = count( $d['topicos'] );
		$k = count( array_filter( $d['topicos'], function ( $t ) use ( $pr ) {
			return (int) $t['questoes'] >= $pr;
		} ) );
		if ( $n && (float) $d['peso'] > 0 && $k / $n < 0.5 ) {
			$fracas[] = '<b>' . esc_html( $d['nome'] ) . '</b>';
		}
	}
	$lacuna = tpcon_sem_app( $c ) ? wp_kses_post( (string) ( $c['app_texto'] ?? '' ) ) : ( 'medicina' === tpcon_area( $c )
		? 'As questões do app vêm da prova oficial do Enamed 2026 (gabarito definitivo do Inep) e cobrem as 7 áreas. Os 21 conteúdos transversais da matriz não têm questões próprias: eles caem dentro das áreas. A teoria fica no Caderno de Medicina do site.'
		: ( $fracas
		? 'No app, ainda há poucas questões de ' . tpcon_lista_e( $fracas ) . '. Para essas, estude pela teoria e use os tópicos abaixo como roteiro. No app, o painel do plano tem o botão “Pedir este tópico”.'
		: 'Todas as disciplinas da objetiva já têm questões no app, então dá para estudar cada tópico com teoria e questões no mesmo dia.' ) );
	$passos = array(
		array( 'Tempo', 'Quanto estudar por semana', $tempo ),
		array( 'Ordem', 'Por onde começar', $ordem ),
		array( 'Método', 'Teoria, questões e revisão', 'Leia a teoria do tópico, resolva questões no mesmo dia e revise antes de esquecer. É o que as colunas T, Q e R do edital abaixo acompanham.' ),
		array( 'Lacunas', 'Onde o app ainda não ajuda', $lacuna ),
	);
	$h = '<section class="tpcon-guia" id="como-estudar"><h2>Como estudar para ' . esc_html( $nome ) . '</h2>'
		. '<p class="tpcon-sub">Um roteiro em quatro passos, montado com o peso das disciplinas e o tamanho deste edital.</p><ol class="tpcon-passos">';
	foreach ( array_values( array_filter( $passos, function ( $p ) {
		return '' !== $p[2];
	} ) ) as $i => $p ) {
		$h .= '<li><span class="tpcon-k">' . ( $i + 1 ) . ' · ' . esc_html( $p[0] ) . '</span><h3>' . esc_html( $p[1] ) . '</h3><p>' . $p[2] . '</p></li>';
	}
	$h .= '</ol>';
	if ( ! empty( $c['banca_texto'] ) ) {
		$h .= '<div class="tpcon-banca"><h3>Como a banca costuma cobrar (' . esc_html( $c['banca'] ) . ')</h3>' . wp_kses_post( $c['banca_texto'] ) . '</div>';
	}
	return $h . tpcon_links_prova( $c ) . '</section>';
}

/* 29/12/2026: norma nova citada pelo número ("Lei 15.598/2026", "Medida Provisória nº 1.405/2026") na situação do próximo
 * concurso e no "Como escolher" da página de área vira link para a página comentada (includes/links-normas.php). Só
 * para norma publicada e indexável; o que já é link (ex.: o texto oficial no Planalto) fica como está. */
function tpcon_links_normas( $html ) {
	return function_exists( 'tpln_linkar' ) ? tpln_linkar( $html ) : $html;
}

/* 16/12/2026 (auditoria do GSC, Jonatan "sim"): os guias de prova estavam na posição 7-8 do Google e as páginas de
 * concurso não os linkavam (só 7 de 12 do Cebraspe, à mão no banca_texto). A linha sai sozinha, sem repetir link que
 * o banca_texto já tem: nota de corte em toda página fora da medicina; Cebraspe e "deixar em branco" quando a banca é Cebraspe. */
function tpcon_links_prova( $c ) {
	if ( 'medicina' === tpcon_area( $c ) ) {
		return '';
	}
	$ja    = (string) ( $c['banca_texto'] ?? '' );
	$guias = array( 'nota-de-corte-concurso' => 'nota de corte: quanto acertar para passar' );
	if ( false !== stripos( (string) ( $c['banca'] ?? '' ), 'cebraspe' ) ) {
		$guias['cebraspe-uma-errada-anula-uma-certa'] = 'como a nota do Cebraspe funciona (uma errada anula uma certa)';
		$guias['deixar-em-branco-ou-chutar-cebraspe'] = 'quando deixar em branco ou chutar';
	}
	$links = array();
	foreach ( $guias as $slug => $ancora ) {
		if ( false === strpos( $ja, '/como-estudar/' . $slug . '/' ) ) {
			$links[] = '<a href="' . esc_url( home_url( '/como-estudar/' . $slug . '/' ) ) . '">' . esc_html( $ancora ) . '</a>';
		}
	}
	return $links ? '<p class="tpcon-prova">Na hora da prova: ' . tpcon_lista_e( $links ) . '.</p>' : '';
}

/* ---------------------------------------------------------------------------
 * 0.70.0: cronograma pronto (pedido do Jonatan em 11/12/2026). No ChatGPT, ~43% das menções do site são de
 * cronograma e plano de estudo, e a porta nº 1 vinda de lá é /concursos/pc-pe-agente/. A seção responde
 * "cronograma de X semanas para <cargo>" no HTML do servidor (robôs de IA não rodam o gerador em JS).
 * A conta é a MESMA do gerador (assets/tpcrono.js, calcular()), com a semana-padrão dele (2 h de segunda a
 * sexta, 4 h no sábado) e dificuldade igual para todas: mudou a regra lá, mude aqui e no texto do guia.
 * Sem data de prova, modelo de 16 a 52 semanas (o menor prazo com 1 h por tópico). Prova a menos de 1 semana: a seção sai.
 * ------------------------------------------------------------------------- */
const TPCON_CRONO_DIAS = array( 2, 2, 2, 2, 2, 4, 0 );

/* Reparte n unidades inteiras pelos pesos (maior resto), igual ao repartir() do tpcrono.js. */
function tpcon_repartir( $pesos, $n ) {
	$soma = array_sum( $pesos ) ?: 1;
	$base = array_map( function ( $p ) use ( $soma, $n ) {
		return (int) floor( $p / $soma * $n );
	}, $pesos );
	$resto = array();
	foreach ( $pesos as $i => $p ) {
		$resto[] = array( $i, $p / $soma * $n - $base[ $i ] );
	}
	usort( $resto, function ( $a, $b ) {
		return $b[1] <=> $a[1];
	} );
	$falta = $n - array_sum( $base );
	for ( $k = 0; $k < $falta; $k++ ) {
		$base[ $resto[ $k % count( $resto ) ][0] ]++;
	}
	foreach ( $pesos as $i => $p ) {
		if ( $p > 0 && 0 === $base[ $i ] && $n >= count( $pesos ) ) {
			$mx = array_keys( $base, max( $base ) )[0];
			$base[ $mx ]--;
			$base[ $i ]++;
		}
	}
	return $base;
}

function tpcon_horas( $h ) {
	$t  = round( $h * 2 ) / 2;
	$hh = (int) floor( $t );
	if ( ! $hh ) {
		return '30 min';
	}
	return $hh . 'h' . ( $t - $hh ? '30' : '' );
}

/* Disciplinas da objetiva, contando uma vez as alternativas ("Língua Estrangeira · Inglês" / "· Espanhol"). */
function tpcon_disc_objetiva( $discs ) {
	$ws = array();
	foreach ( $discs as $d ) {
		if ( (float) $d['peso'] <= 0 ) {
			continue;
		}
		$base = trim( explode( ' · ', $d['nome'] )[0] );
		if ( ! isset( $ws[ $base ] ) ) {
			$ws[ $base ] = array_merge( $d, array( 'nome' => $base ) );
		}
	}
	return array_values( $ws );
}

/* Conta do cronograma: semanas (W), de matéria nova (B), reta final (R) e horas por disciplina. */
function tpcon_crono_conta( $c, $plano ) {
	$ms = tpcon_disc_objetiva( $plano['disciplinas'] ?? array() );
	if ( ! $ms ) {
		return null;
	}
	$com_data = false;
	if ( ! empty( $c['prova_data'] ) && tpcon_dias_ate( $c['prova_data'] ) > 0 ) {
		$W = (int) floor( tpcon_dias_ate( $c['prova_data'] ) / 7 );
		if ( $W < 1 ) {
			return null;
		}
		$com_data = true;
	} else {
		// Sem data: o menor prazo, entre 16 semanas (padrão do gerador) e 52, que dá 1 hora a cada tópico novo.
		$tops = array_sum( array_map( function ( $m ) {
			return max( 1, count( $m['topicos'] ) );
		}, $ms ) );
		$est  = array_sum( TPCON_CRONO_DIAS ) - array_sum( array_map( function ( $h ) {
			return $h >= 1 ? max( 0.5, round( $h * 0.2 * 2 ) / 2 ) : 0;
		}, TPCON_CRONO_DIAS ) );
		for ( $W = 16; $W < 52; $W++ ) {
			$reta = $W >= 20 ? 4 : 3;
			if ( $tops / ( $W - $reta ) <= $est ) {
				break;
			}
		}
	}
	$R    = $W >= 20 ? 4 : ( $W >= 10 ? 3 : ( $W >= 5 ? 2 : 1 ) );
	$B    = max( 1, $W - $R );
	$dias = TPCON_CRONO_DIAS;
	$rev  = array_map( function ( $h ) {
		return $h >= 1 ? max( 0.5, round( $h * 0.2 * 2 ) / 2 ) : 0;
	}, $dias );
	$S    = array_sum( $dias ) - array_sum( $rev );
	$sP   = array_sum( array_map( function ( $m ) {
		return (float) $m['peso'];
	}, $ms ) );
	$sT   = array_sum( array_map( function ( $m ) {
		return max( 1, count( $m['topicos'] ) );
	}, $ms ) );
	$pontos = array_map( function ( $m ) use ( $sP, $sT ) {
		return 0.5 * (float) $m['peso'] / $sP + 0.5 * max( 1, count( $m['topicos'] ) ) / $sT;
	}, $ms );
	$unid = tpcon_repartir( $pontos, (int) round( $S * 2 ) );
	$rows = array();
	foreach ( $ms as $i => $m ) {
		$n      = max( 1, count( $m['topicos'] ) );
		$rows[] = array(
			'nome'    => $m['nome'],
			'parte'   => (float) $m['peso'] / $sP,
			'h'       => $unid[ $i ] / 2,
			'topicos' => $n,
			'semana'  => $n / $B,
		);
	}
	return array(
		'W'        => $W,
		'B'        => $B,
		'R'        => $R,
		'com_data' => $com_data,
		'total_h'  => array_sum( $dias ),
		'rev_h'    => array_sum( $rev ),
		'rows'     => $rows,
	);
}

function tpcon_cronograma( $c, $plano ) {
	$r = tpcon_crono_conta( $c, $plano );
	if ( ! $r ) {
		return '';
	}
	$nome = 'medicina' === tpcon_area( $c ) ? $c['sigla'] : $c['sigla'] . ' ' . $c['cargo'];
	$num  = function ( $x ) {
		return number_format_i18n( $x, fmod( round( $x, 1 ), 1 ) ? 1 : 0 );
	};
	$h  = '<section class="tpcon-crono" id="cronograma">';
	$h .= '<h2>Cronograma de estudos ' . esc_html( $nome ) . ': ' . ( $r['com_data'] ? $r['W'] . ' semanas até a prova' : 'modelo de ' . $r['W'] . ' semanas' ) . '</h2>';
	$h .= '<p class="tpcon-sub">' . ( $r['com_data']
		? 'Contando de hoje (' . esc_html( date_i18n( 'd/m/Y' ) ) . ') até a prova (' . esc_html( tpi_data_br( $c['prova_data'] ) ) . '), faltam <b>' . $r['W'] . ' semanas</b>: '
		: 'Ainda não há data de prova, então este é um modelo de <b>' . $r['W'] . ' semanas</b>' . ( $r['W'] > 16 ? ' (o prazo que dá cerca de 1 hora a cada tópico novo)' : '' ) . ': ' )
		. $r['B'] . ' de matéria nova e ' . ( 1 === $r['R'] ? 'a última' : 'as ' . $r['R'] . ' últimas' ) . ' de reta final, só com revisão, questões e simulados. '
		. 'A conta vale para quem estuda <b>' . $r['total_h'] . ' horas por semana</b> (2 h de segunda a sexta e 4 h no sábado, domingo de folga). '
		. 'Em cada dia, cerca de 20% do tempo vai para revisão; o resto se divide entre as disciplinas, metade pelo peso na prova e metade pelo número de tópicos.</p>';
	$h .= '<div class="tpcon-crono-rolar"><table class="tpcon-crono-t"><caption>Horas por semana em cada disciplina (' . $r['B'] . ' semanas de matéria nova)</caption>'
		. '<thead><tr><th scope="col">Disciplina</th><th scope="col">Peso na prova</th><th scope="col">Horas por semana</th><th scope="col">Tópicos por semana</th></tr></thead><tbody>';
	foreach ( $r['rows'] as $m ) {
		$h .= '<tr><th scope="row">' . esc_html( $m['nome'] ) . '</th><td>' . round( $m['parte'] * 100 ) . '%</td><td>' . esc_html( tpcon_horas( $m['h'] ) ) . '</td><td>' . ( (int) $m['topicos'] > 1 ? esc_html( $num( $m['semana'] ) ) . ' <span class="tpcon-crono-de">de ' . (int) $m['topicos'] . '</span>' : '-' ) . '</td></tr>';
	}
	$h .= '<tr class="tpcon-crono-rev"><th scope="row">Revisão e questões do que já estudou</th><td>-</td><td>' . esc_html( tpcon_horas( $r['rev_h'] ) ) . '</td><td>-</td></tr>';
	$h .= '</tbody><tfoot><tr><th scope="row">Total</th><td>100%</td><td>' . (int) $r['total_h'] . 'h</td><td></td></tr></tfoot></table></div>';
	// O gerador avisa quando sobra menos de 1 h por tópico. Aqui, um aviso só: quantas horas o prazo pede para dar
	// pelo menos 1 hora de matéria nova a cada tópico (mantida a proporção de revisão).
	$top_sem = array_sum( array_column( $r['rows'], 'semana' ) );
	$estudo  = $r['total_h'] - $r['rev_h'];
	$precisa = (int) ceil( $top_sem * $r['total_h'] / max( $estudo, 1 ) );
	if ( $precisa > $r['total_h'] ) {
		$h .= '<p class="tpcon-crono-alerta">Com ' . $r['total_h'] . ' horas por semana, sobra menos de 1 hora para cada tópico novo. Para ver todos com calma ' . ( $r['com_data'] ? 'até a prova' : 'em ' . $r['W'] . ' semanas' ) . ', a conta pede cerca de <b>' . $precisa . ' horas por semana</b>. Sem esse tempo, comece pelos tópicos que mais caem' . ( tpcon_incidencia( $c ) ? ' (veja <a href="#provas-anteriores">o que mais caiu nas provas anteriores</a>)' : '' ) . '.</p>';
	}
	if ( ! empty( $c['pesos_nota'] ) ) {
		$h .= '<p class="tpcon-pesos-nota">Os pesos por disciplina são estimados, porque o edital só dá o peso por bloco.</p>';
	}
	$h .= '<p class="tpcon-crono-reta"><b>Reta final (' . ( 1 === $r['R'] ? 'última semana' : 'últimas ' . $r['R'] . ' semanas' ) . '):</b> sem tópico novo. Um simulado completo por semana, revisão dos erros dele e das disciplinas de maior peso, e questões dos tópicos em que você mais erra. Na semana da prova, só revisão leve.</p>';
	$gerador = shortcode_exists( 'tp_cronograma' ) && ! empty( $c['slug'] )
		? '<a class="tpcon-btn" href="' . esc_url( home_url( '/como-estudar/cronograma-de-estudos-para-concurso/?edital=' . rawurlencode( $c['slug'] ) . '#gerador' ) ) . '">Ajustar às suas horas no gerador</a>'
		: '';
	$h .= '<p class="tpcon-ctas"><a class="tpcon-btn tpcon-btn--pri" data-tpcon-cta="cronograma" href="' . esc_url( tpcon_link_app( $c, 'cronograma' ) ) . '">Seguir este cronograma no app</a>' . $gerador . '</p>';
	$h .= '<p class="tpcon-crono-obs">Estuda mais ou menos horas? As proporções continuam valendo: com 28 horas por semana, dobre cada linha. O gerador monta a semana dia a dia e a lista de tópicos de cada semana com as suas horas. No app, o Estudo inteligente refaz a conta sozinho quando você perde um dia.</p>';
	return $h . '</section>';
}

/* ---------------------------------------------------------------------------
 * O que mais caiu nas provas anteriores (0.74.0, pedido do Jonatan em 23/12/2026)
 * Dados em concursos/incidencia/<slug>.json (só contagens; o texto das provas não entra no repositório público).
 * Gerados fora daqui pelo script de incidência (raio-x, ver concursos/LEIA-ME.md). Sem o arquivo, nada aparece.
 * ------------------------------------------------------------------------- */
function tpcon_incidencia( $c ) {
	static $mem = array();
	$slug = (string) ( $c['slug'] ?? '' );
	if ( '' === $slug || ! preg_match( '/^[a-z0-9-]+$/', $slug ) ) {
		return array();
	}
	if ( ! isset( $mem[ $slug ] ) ) {
		$f            = TPCON_DIR . '/incidencia/' . $slug . '.json';
		$d            = is_readable( $f ) ? json_decode( (string) file_get_contents( $f ), true ) : null;
		// Regra de amostra (LEIA-ME): pelo menos 2 provas e 100 questões, senão a seção não aparece.
		$ok           = is_array( $d ) && ( $d['plano'] ?? '' ) === ( $c['plano'] ?? '' ) && count( $d['provas'] ?? array() ) >= 2 && (int) ( $d['questoes'] ?? 0 ) >= 100;
		$mem[ $slug ] = $ok ? $d : array();
	}
	return $mem[ $slug ];
}

/* Título curto do tópico do edital: até o primeiro ponto ou dois-pontos que deixe pelo menos 12 letras. Tópico que
 * lista várias leis ("Lei nº 13.869/19 (...). Lei nº 7.492/86 ...") vira "Leis do item N do edital": cortado, ficaria
 * só o nome da primeira lei, e as questões em geral são das outras. */
function tpcon_titulo_curto( $t, $cod = '' ) {
	$t = trim( (string) $t );
	if ( '' !== $cod && preg_match_all( '/\bLei (?:Federal |Complementar )?n[º°.o]/iu', $t ) >= 2 ) {
		return 'Leis do item ' . $cod . ' do edital';
	}
	if ( preg_match( '/^(.{12,}?)[.:;](\s|$)/u', $t, $m ) ) {
		$t = $m[1];
	}
	return mb_strlen( $t ) > 90 ? rtrim( mb_substr( $t, 0, 88 ) ) . '…' : $t;
}

function tpcon_provas_anteriores( $c, $plano ) {
	$inc = tpcon_incidencia( $c );
	if ( ! $inc || empty( $inc['assuntos'] ) ) {
		return '';
	}
	$np     = count( $inc['provas'] );
	// Família (LEIA-ME): sem prova anterior do órgão, provas de cargo parecido de outros órgãos, ditas como tal.
	$fam    = (string) ( $inc['familia'] ?? '' );
	$ach    = $inc['achados'] ?? array();
	$discs  = array();
	foreach ( $plano['disciplinas'] ?? array() as $d ) {
		$discs[ $d['id'] ] = $d['nome'];
	}
	$provas = array();
	$bancas = array();
	foreach ( $inc['provas'] as $p ) {
		$rot      = esc_html( $p['banca'] . ' ' . $p['ano'] );
		$provas[] = ! empty( $p['url'] ) ? '<a href="' . esc_url( $p['url'] ) . '" rel="nofollow noopener" target="_blank">' . $rot . '</a>' : $rot;
		$bancas[ $p['banca'] ] = 1;
	}
	$ancora = function ( $topico ) {
		return '#d-' . esc_attr( explode( ':', $topico . ':' )[0] );
	};
	$cards = '';
	if ( ! empty( $ach['banca'] ) ) {
		$b      = $ach['banca'];
		$cards .= '<div class="tpcon-ach"><p class="tpcon-ach-k">Na banca</p><p class="tpcon-ach-n">' . (int) $b['com'] . ' <small>de ' . (int) $b['provas'] . ' provas</small></p>'
			. '<p>Das ' . (int) $b['provas'] . ' ' . esc_html( $b['rotulo'] ) . ' (' . (int) $b['de'] . ' a ' . (int) $b['ate'] . '), ' . (int) $b['com'] . ' cobraram <a href="' . $ancora( $b['topico'] ) . '">' . esc_html( $b['titulo'] ) . '</a>.</p></div>';
	}
	if ( ! empty( $ach['cargo'] ) ) {
		$k      = $ach['cargo'];
		$cards .= '<div class="tpcon-ach"><p class="tpcon-ach-k">No cargo</p><p class="tpcon-ach-n">' . (int) $k['questoes'] . ' <small>questões</small></p>'
			. '<p><a href="' . $ancora( $k['topico'] ) . '">' . esc_html( $k['titulo'] ) . '</a> ' . ( (int) $k['provas'] === $np && $np > 1 ? 'caiu nas ' . $np . ( $fam ? ' provas' : ' últimas provas' ) : 'caiu ' . (int) $k['questoes'] . ' vezes nas ' . $np . ( $fam ? ' provas' : ' últimas provas' ) ) . ' de ' . esc_html( $fam ? $fam : $c['sigla'] . ' ' . $c['cargo'] ) . ' (' . tpcon_lista_e( $provas ) . ').</p></div>';
	}
	if ( ! empty( $ach['geral'] ) ) {
		$g      = $ach['geral'];
		$cards .= '<div class="tpcon-ach"><p class="tpcon-ach-k">No edital</p><p class="tpcon-ach-n">' . (int) $g['metade'] . ' <small>tópicos</small></p>'
			. '<p>renderam metade das ' . (int) $inc['questoes'] . ' questões. Dos ' . (int) $g['topicos'] . ' tópicos do edital, ' . (int) $g['caidos'] . ' caíram pelo menos uma vez.</p></div>';
	}
	$h  = '<section class="tpcon-inc" id="provas-anteriores">';
	$h .= '<h2>O que mais caiu nas provas anteriores</h2>';
	$h .= '<p class="tpcon-sub">' . (int) $inc['questoes'] . ' questões ' . ( $fam ? 'de matéria deste edital em ' . $np . ' provas de ' . esc_html( $fam ) . ', o cargo mais parecido' : 'das ' . ( 2 === $np ? 'duas' : $np ) . ' últimas provas de ' . esc_html( $c['sigla'] . ' ' . $c['cargo'] ) ) . ', separadas pelos tópicos deste edital'
		. ( ! empty( $ach['banca'] ) ? ', mais ' . (int) $ach['banca']['provas'] . ' provas da ' . esc_html( $ach['banca']['banca'] ) . ' em cargos parecidos' : '' ) . '.</p>';
	$h .= $cards ? '<div class="tpcon-achs">' . $cards . '</div>' : '';
	$h .= '<details class="tpcon-inc-mais"><summary>Ver os ' . min( 10, count( $inc['assuntos'] ) ) . ' tópicos que mais caíram</summary><ol class="tpcon-inc-l">';
	foreach ( array_slice( $inc['assuntos'], 0, 10 ) as $a ) {
		list( $did, $cod ) = explode( ':', $a['topico'] . ':' );
		$h .= '<li><b>' . (int) $a['questoes'] . '</b><span><a href="#d-' . esc_attr( $did ) . '">' . esc_html( tpcon_titulo_curto( $a['titulo'], $cod ) ) . '</a> <em>' . esc_html( $discs[ $did ] ?? $a['disciplina'] ) . ( (int) $a['provas'] === $np && $np > 1 ? ' · nas ' . $np . ' provas' : '' ) . '</em></span></li>';
	}
	$h .= '</ol></details>';
	$h .= '<p class="tpcon-inc-obs">Tendência, não garantia: com ' . $np . ' provas' . ( count( $bancas ) > 1 ? ' de bancas diferentes (' . esc_html( implode( ' e ', array_keys( $bancas ) ) ) . ')' : '' ) . ', o peso de cada disciplina continua sendo o do edital. '
		. 'A separação por tópico é automática e conferida à mão nos destaques. No edital acima, o selo <span class="tpcon-chip tpcon-chip--caiu">caiu 2×</span> mostra quantas questões de prova anterior cada tópico teve. '
		. ( $fam ? '' : '<a data-tpcon-cta="provas" href="' . esc_url( tpcon_link_app( $c, 'provas' ) ) . '">Resolver as provas anteriores no app →</a>' )
		. ( ! empty( $inc['nota'] ) ? ' ' . esc_html( $inc['nota'] ) : '' ) . '</p>';
	return $h . '</section>';
}

/* Soma dos pesos contando uma vez as disciplinas alternativas ("Língua Estrangeira · Inglês" / "· Espanhol"). */
function tpcon_soma_pesos( $discs ) {
	$por = array();
	foreach ( $discs as $d ) {
		$base         = trim( explode( ' · ', $d['nome'] )[0] );
		$por[ $base ] = max( $por[ $base ] ?? 0, (float) $d['peso'] );
	}
	$s = array_sum( $por );
	return $s > 0 ? $s : 1;
}

function tpcon_cores() {
	return array( '#2c5748', '#b9955b', '#4f7fa0', '#a8432f', '#6b8f3c', '#8a5f0c', '#6b4fa0', '#3f8f86', '#c06c84', '#5f6f7a', '#9c7a3c', '#2f5f8a', '#7a4f3c', '#4c8a5a', '#a05f8a' );
}

/* 0.38.0 (2026-12-01, thread "Facilitar a escolha do edital"): página por cargo, com links entre os cargos do mesmo
 * órgão (mesma sigla) e o atalho para ver todos os cargos do órgão no app (/estudar/?orgao=<sigla>). O app tem mais
 * cargos que o site: página no site só sai onde há procura (ficha de pesquisa). O app aceita a sigla com ou sem hífen. */
function tpcon_slug_orgao( $sigla ) {
	return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( remove_accents( (string) $sigla ) ) ), '-' );
}
function tpcon_outros_cargos( $id, $c ) {
	$sigla = (string) ( $c['sigla'] ?? '' );
	if ( '' === $sigla ) {
		return '';
	}
	$irmaos = array();
	foreach ( get_posts( array( 'post_type' => 'concurso', 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'menu_order title', 'order' => 'ASC', 'exclude' => array( (int) $id ) ) ) as $p ) {
		$d = tpcon_dados( $p->ID );
		if ( ( $d['sigla'] ?? '' ) === $sigla ) {
			$irmaos[] = '<li><a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( 'Guia de estudos ' . $sigla . ': ' . ( $d['cargo'] ?? '' ) ) . '</a></li>';
		}
	}
	/* "plano_parecido" (25/12/2026, TRT-23): o botão abre o plano de outro órgão com edital quase igual (TRT-4); o órgão
	 * desta página não tem cargos no app, então o link "Ver todos os cargos" não aparece. */
	if ( ( empty( $c['plano'] ) || ! empty( $c['plano_parecido'] ) ) && ! $irmaos ) {
		return ''; // órgão ainda sem plano no app (MP-PE, TRT-23): não há cargos para mostrar
	}
	$app = add_query_arg( array( 'orgao' => tpcon_slug_orgao( $sigla ) ), home_url( '/estudar/' ) );
	return '<section class="tpcon-outros" aria-labelledby="outros-cargos"><h2 id="outros-cargos">Outros cargos · ' . esc_html( $sigla ) . '</h2>'
		. ( $irmaos ? '<ul>' . implode( '', $irmaos ) . '</ul>' : '' )
		. ( empty( $c['plano'] ) || ! empty( $c['plano_parecido'] ) ? '' : '<p><a class="tpcon-btn" data-tpcon-cta="orgao" href="' . esc_url( $app ) . '">Ver todos os cargos (' . esc_html( $sigla ) . ') no app <span aria-hidden="true">→</span></a></p>' ) . '</section>';
}

function tpcon_pagina( $id ) {
	$c     = tpcon_dados( $id );
	$plano = tpcon_plano_c( $c );
	if ( ! $c || ! $plano ) {
		return '<p>O edital deste concurso ainda está sendo preparado.</p>';
	}
	$pr    = (int) ( $plano['pronto'] ?? 3 );
	$discs = $plano['disciplinas'];
	list( $com, $total ) = tpcon_cobertura( $plano );
	$app   = tpcon_link_app( $c, 'topo' );
	$cores = tpcon_cores();
	$conf  = $c['conferido_em'] ?? '';

	$h  = '<div class="tpcon" data-plano="' . esc_attr( $c['plano'] ) . '" data-slug="' . esc_attr( $c['slug'] ?? '' ) . '" data-total="' . (int) $total . '">';
	// Topo
	$h .= '<section class="tpcon-topo"><div class="tpcon-intro">';
	$h .= '<p class="tpcon-eyebrow">Guia de estudos · ' . esc_html( $c['banca'] ) . '</p>';
	$h .= '<h1 class="tpcon-h1">' . str_replace( esc_html( $c['sigla'] ), '<span class="tpcon-nw">' . esc_html( $c['sigla'] ) . '</span>', esc_html( tpcon_titulo( $c ) ) ) . '<small>' . esc_html( $c['orgao'] ) . '</small></h1>';
	$h .= 'medicina' === tpcon_area( $c )
		? '<p class="tpcon-lede">Por onde começar, um cronograma pronto com as horas de cada área por semana e os <b>' . (int) $total . '</b> tópicos da matriz oficial em checklist, para marcar o que você já estudou, praticou e revisou. Cada área mostra quantas questões o app tem. A lista também sai em PDF e em planilha.</p>'
		: '<p class="tpcon-lede">Por onde começar, um cronograma pronto com as horas de cada disciplina por semana até a prova e os <b>' . (int) $total . '</b> tópicos do edital em checklist, para marcar o que você já estudou, praticou e revisou. ' . ( tpcon_sem_app( $c ) ? 'Quando há, cada tópico leva ao caderno que explica o assunto.' : 'Cada tópico mostra quantas questões o app tem e qual caderno explica o assunto.' ) . ' A lista também sai em PDF e em planilha.</p>';
	$h .= tpi_byline( array( array( 'conferido no edital em', $conf ) ) );
	$h .= '<p class="tpcon-ctas"><a class="tpcon-btn tpcon-btn--pri" data-tpcon-cta="topo" href="' . esc_url( $app ) . '">Estudar por este edital</a><a class="tpcon-btn" href="#como-estudar">Como estudar</a><a class="tpcon-btn" href="#baixar">Baixar PDF ou planilha</a></p>';
	// 0.38.1: a situação do próximo concurso fica na coluna da esquerda, embaixo dos botões. Na ficha, ela
	// deixava a coluna da direita muito mais alta e abria um buraco branco ao lado do título (PC-MG, 01/12).
	$prox = '';
	if ( ! empty( $c['proximo']['itens'] ) && is_array( $c['proximo']['itens'] ) ) {
		$px = $c['proximo']; // 11/12/2026: era $pr, que apagava o mínimo de questões e zerava os selos dos tópicos
		$prox .= '<div class="tpcon-proximo tpcon-proximo--intro"><p class="tpcon-proximo-t"><strong>Situação do próximo concurso</strong> <span>atualizada em ' . esc_html( tpi_data_br( (string) ( $px['atualizado_em'] ?? '' ) ) ) . '</span></p><ul>';
		foreach ( $px['itens'] as $it ) {
			$prox .= '<li><b>' . esc_html( $it[0] ?? '' ) . ':</b> ' . wp_kses_post( $it[1] ?? '' ) . '</li>';
		}
		$prox .= '</ul></div>';
		$prox  = tpcon_links_normas( $prox ); // 29/12/2026: "Lei 15.598/2026", "MP nº 1.405/2026" → página comentada
	}
	$h .= $prox . '</div>';
	// Ficha
	$h .= '<aside class="tpcon-ficha" aria-label="Dados do edital"><header><h2>Ficha do edital</h2><span>conferida em ' . esc_html( tpi_data_br( $conf ) ) . '</span></header>';
	if ( tpcon_lista_previsao( $c ) ) {
		$h .= '<p class="tpcon-anterior">' . esc_html( tpcon_lista_previsao( $c ) ) . '</p>';
	} elseif ( tpcon_referencia( $c ) ) {
		$h .= '<p class="tpcon-anterior">Ainda não há edital da ' . esc_html( $c['sigla'] ) . '. Esta página usa como base provável o ' . esc_html( tpcon_referencia( $c ) ) . '. Quando o edital sair, esta mesma página passa a seguir o oficial.</p>';
	} elseif ( ! empty( $c['edital_anterior'] ) ) {
		$h .= '<p class="tpcon-anterior">Ainda não há edital novo. Esta página segue o último edital (' . esc_html( $c['edital_anterior'] ) . '), que costuma servir de base para o próximo.</p>';
	}
	$h .= '<dl>';
	$h .= '<div><dt>Banca</dt><dd>' . esc_html( $c['banca'] ) . '</dd></div>';
	$h .= '<div><dt>Vagas</dt><dd>' . ( ! empty( $c['vagas'] ) ? esc_html( $c['vagas'] ) : '<span class="tpcon-fraco">Ver no edital</span>' ) . '</dd></div>';
	if ( ! empty( $c['inscricoes_ate'] ) ) {
		$h .= '<div><dt>Inscrições</dt><dd data-tpcon-insc="' . esc_attr( $c['inscricoes_ate'] ) . '">até ' . esc_html( tpi_data_br( $c['inscricoes_ate'] ) ) . '</dd></div>';
	} else {
		$h .= '<div><dt>Inscrições</dt><dd><span class="tpcon-fraco">Sem edital aberto</span></dd></div>';
	}
	$h .= '<div><dt>Prova</dt><dd>' . ( ! empty( $c['prova_data'] ) ? '<span data-tpcon-prova="' . esc_attr( $c['prova_data'] ) . '">' . esc_html( tpi_data_br( $c['prova_data'] ) ) . '</span>' : '<span class="tpcon-fraco">Sem data</span>' ) . '<span class="tpcon-sub2">' . esc_html( $c['prova'] ?? '' ) . '</span></dd></div>';
	$h .= '<div><dt>Edital</dt><dd>' . esc_html( $c['edital'] ) . ( ! empty( $c['retificacao'] ) ? '<span class="tpcon-sub2">' . esc_html( $c['retificacao'] ) . '</span>' : '' ) . '</dd></div>';
	$h .= '</dl><footer>' . ( tpcon_referencia( $c ) ? 'Sem edital: vagas e banca vêm de notícias, com a data ao lado. Confira sempre' : 'Dados copiados do edital oficial. Retificações posteriores podem mudar datas. Confira sempre' ) . ' na <a href="' . esc_url( $c['url_banca'] ) . '" rel="nofollow noopener" target="_blank">página da banca</a>.</footer></aside></section>';

	// Resumo: progresso + peso
	$soma = tpcon_soma_pesos( $discs );
	$h   .= '<section class="tpcon-resumo"><div class="tpcon-painel"><h2>Seu progresso neste edital</h2><div class="tpcon-prog" aria-live="polite"></div>'
		. ( tpcon_sem_app( $c )
			? '<p class="tpcon-cob">' . wp_kses_post( (string) ( $c['app_texto'] ?? '' ) ) . '</p>'
			: ( 'medicina' === tpcon_area( $c ) && ! $com
			? '<p class="tpcon-cob">O app ainda não tem questões de medicina. O plano já organiza o cronograma pelo peso de cada área e marca o que você estudou.</p>'
			: '<p class="tpcon-cob"><b>' . $com . ' de ' . $total . '</b> tópicos já têm questões no app (' . number_format_i18n( (int) ( $plano['questoes'] ?? 0 ) ) . ' questões).</p>' ) )
		. ( tpcon_sem_app( $c ) ? '' : '<div class="tpcon-bar"><i style="width:' . esc_attr( round( $com / max( $total, 1 ) * 100, 1 ) ) . '%"></i></div>' ) . '</div>';
	$h   .= '<div class="tpcon-painel"><h2>Peso de cada disciplina na prova</h2><div class="tpcon-pesos" role="img" aria-label="Peso de cada disciplina na prova">';
	foreach ( $discs as $i => $d ) {
		if ( (float) $d['peso'] > 0 ) {
			$h .= '<span style="flex:' . esc_attr( (float) $d['peso'] ) . ';background:' . esc_attr( $cores[ $i % count( $cores ) ] ) . '"></span>';
		}
	}
	$h .= '</div><ul class="tpcon-leg">';
	foreach ( $discs as $i => $d ) {
		$h .= '<li><i style="background:' . ( (float) $d['peso'] > 0 ? esc_attr( $cores[ $i % count( $cores ) ] ) : 'var(--tpi-linha)' ) . '"></i><span>' . esc_html( $d['nome'] ) . '</span><em>' . ( (float) $d['peso'] > 0 ? round( $d['peso'] / $soma * 100 ) . '%' : ( 'medicina' === tpcon_area( $c ) ? 'dentro das áreas' : 'só discursiva' ) ) . '</em></li>';
	}
	$h .= '</ul>' . ( ! empty( $c['pesos_nota'] ) ? '<p class="tpcon-pesos-nota">' . esc_html( $c['pesos_nota'] ) . '</p>' : '' ) . '</div></section>';

	// 23/12/2026 (Jonatan: "o edital verticalizado demora muito pra chegar"): o edital, que é o que se busca, vem logo
	// depois do resumo; provas anteriores, guia e cronograma vêm depois dele.
	$inc = tpcon_incidencia( $c );

	// Edital verticalizado
	$h .= '<section class="tpcon-corpo" id="edital"><nav class="tpcon-sum" aria-label="Disciplinas"><h2>Disciplinas</h2><ol>';
	foreach ( $discs as $i => $d ) {
		$h .= '<li><a href="#d-' . esc_attr( $d['id'] ) . '"><span>' . esc_html( $d['nome'] ) . '</span><em data-tpcon-cont="' . esc_attr( $d['id'] ) . '">0/' . count( $d['topicos'] ) . '</em></a></li>';
	}
	$h .= '</ol></nav><div class="tpcon-lista">';
	$h .= '<h2>' . ( 'medicina' === tpcon_area( $c ) ? 'Matriz do ' . esc_html( $c['sigla'] ) . ' em checklist' : 'Edital verticalizado ' . esc_html( $c['sigla'] . ' ' . $c['cargo'] ) ) . '</h2>';
	$h .= '<p class="tpcon-so-impressao">' . esc_html( tpcon_titulo( $c ) . ' · ' . $c['edital'] ) . ' · ' . esc_html( preg_replace( '#^https?://#', '', get_permalink( $id ) ) ) . '</p>';
	$h .= '<p class="tpcon-sub">Marque <b>T</b> quando estudar a teoria, <b>Q</b> quando resolver questões e <b>R</b> quando revisar. O texto de cada tópico é o do edital.' . ( $inc ? ' O selo <span class="tpcon-chip tpcon-chip--caiu">caiu 2×</span> conta as questões de <a href="#provas-anteriores">provas anteriores</a> no tópico.' : '' ) . ' Quer montar o seu do zero? Veja <a href="' . esc_url( home_url( '/como-estudar/edital-verticalizado/' ) ) . '">Edital verticalizado: o que é e como fazer o seu</a>.</p>';
	// 0.50.0: os botões dependem do tpcon.js (ficam escondidos sem JS; o Ctrl+P continua imprimindo só a lista).
	$h .= '<div class="tpcon-baixar" id="baixar" hidden><p class="tpcon-baixar-t"><b>Baixar este edital verticalizado</b> com as suas marcações T, Q e R deste aparelho:</p>'
		. '<div class="tpcon-baixar-b"><button type="button" class="tpcon-btn" data-tpcon-baixar="pdf" hidden>Imprimir ou salvar em PDF</button>'
		. '<button type="button" class="tpcon-btn" data-tpcon-baixar="csv" hidden>Baixar planilha (Excel)</button></div></div>';
	$h .= '<div class="tpcon-filtros" hidden><input type="search" id="tpcon-busca" placeholder="Buscar tópico (ex.: tortura, crase)" aria-label="Buscar tópico"><div class="tpcon-seg" role="group" aria-label="Filtro"><button type="button" data-f="todos" aria-pressed="true">Todos</button><button type="button" data-f="pendentes" aria-pressed="false">Falta estudar</button><button type="button" data-f="questoes" aria-pressed="false">Com questões</button></div></div>';
	$abrir = $total <= 100 ? count( $discs ) : 2;
	foreach ( $discs as $i => $d ) {
		$n      = count( $d['topicos'] );
		$k      = 0;
		$linhas = '';
		$grupo  = '';
		$cads   = tpcon_cadernos_da_disciplina( $d['nome'] );
		$conta  = array(); // cadernos casados nos tópicos, para a disciplina sem caderno próprio
		foreach ( $d['topicos'] as $j => $t ) {
			$q    = (int) $t['questoes'];
			$k   += $q >= $pr ? 1 : 0;
			$cod  = (string) $t['cod'];
			$pai  = false !== strpos( $cod, '.' ) ? explode( '.', $cod )[0] : '';
			if ( $pai && ! empty( $d['grupos'][ $pai ] ) && $pai !== $grupo ) {
				$grupo   = $pai;
				$linhas .= '<li class="tpcon-grupo"><span class="tpcon-cod">' . esc_html( $pai ) . '</span><p>' . esc_html( $d['grupos'][ $pai ] ) . '</p></li>';
			}
			$tema  = tpcon_tema_caderno( $t['titulo'], $cads );
			if ( $tema ) {
				$conta[ $tema->post_parent ] = ( $conta[ $tema->post_parent ] ?? 0 ) + 1;
			}
			$chip  = ( ( 'medicina' === tpcon_area( $c ) || tpcon_sem_app( $c ) ) && ! $q ) ? '' : ( $q >= $pr ? '<span class="tpcon-chip tpcon-chip--ok">' . $q . ' questões no app</span>'
				: ( $q > 0 ? '<span class="tpcon-chip">' . $q . ' ' . ( 1 === $q ? 'questão' : 'questões' ) . ', ainda pouco</span>' : '<span class="tpcon-chip">Ainda sem questões</span>' ) );
			$links = $tema ? '<a href="' . esc_url( tpc_link_tema( $tema ) ) . '" title="' . esc_attr( $tema->post_title ) . '">Ler no caderno →</a>' : '';
			$links .= $q >= $pr ? '<a href="' . esc_url( tpcon_link_app( $c, 'topico' ) ) . '" data-tpcon-cta="topico">Praticar</a>' : '';
			$tid    = $d['id'] . ':' . ( '' !== $cod ? $cod : $j );
			$caiu   = ! empty( $inc['topicos'][ $d['id'] . ':' . $cod ] ) ? $inc['topicos'][ $d['id'] . ':' . $cod ] : null;
			$selo   = $caiu ? '<span class="tpcon-chip tpcon-chip--caiu" title="' . esc_attr( (int) $caiu['q'] . ' ' . ( 1 === (int) $caiu['q'] ? 'questão' : 'questões' ) . ' em ' . (int) $caiu['p'] . ' de ' . count( $inc['provas'] ) . ' provas anteriores' ) . '">caiu ' . (int) $caiu['q'] . '×</span>' : '';
			$linhas .= '<li class="tpcon-t" data-id="' . esc_attr( $tid ) . '" data-q="' . ( $q >= $pr ? 1 : 0 ) . '"><span class="tpcon-cod">' . esc_html( $cod ) . '</span><div class="tpcon-tx"><p>' . esc_html( $t['titulo'] ) . '</p><div class="tpcon-tags">' . $selo . $chip . $links . '</div></div><div class="tpcon-trq">';
			foreach ( array( 'T' => 'Teoria', 'Q' => 'Questões', 'R' => 'Revisão' ) as $col => $rot ) {
				$linhas .= '<input type="checkbox" data-c="' . $col . '" aria-label="' . esc_attr( $rot . ': ' . mb_substr( $t['titulo'], 0, 60 ) ) . '">';
			}
			$linhas .= '</div></li>';
		}
		// Caderno da disciplina; sem caderno próprio, o mais casado nos tópicos (ex.: legislação → Legislação Penal Especial).
		arsort( $conta );
		$cad_id   = $cads ? $cads[0]->ID : ( $conta ? (int) array_key_first( $conta ) : 0 );
		$cad_link = $cad_id ? '<a href="' . esc_url( get_permalink( $cad_id ) ) . '">' . esc_html( get_the_title( $cad_id ) ) . ' →</a>' : '';
		$h       .= '<details class="tpcon-disc" id="d-' . esc_attr( $d['id'] ) . '"' . ( $i < $abrir ? ' open' : '' ) . '><summary><h3>' . esc_html( $d['nome'] ) . '</h3><span class="tpcon-mini"><i data-tpcon-barra="' . esc_attr( $d['id'] ) . '"></i></span>'
			. '<span class="tpcon-meta"><span>' . $n . ' tópicos</span><span>' . ( (float) $d['peso'] > 0 ? ( ! empty( $c['pesos_nota'] ) ? 'cerca de ' : 'peso ' ) . esc_html( number_format_i18n( (float) $d['peso'], fmod( (float) $d['peso'], 1 ) ? 1 : 0 ) ) . ' questões' : ( 'medicina' === tpcon_area( $c ) ? 'cai dentro das áreas' : 'sem questão objetiva' ) ) . '</span>' . ( tpcon_sem_app( $c ) ? '' : '<span>' . $k . ' com questões</span>' ) . $cad_link . '</span></summary>'
			. '<div class="tpcon-cols" aria-hidden="true"><span>Item</span><span>Tópico do edital</span><span class="tpcon-trq"><span>T</span><span>Q</span><span>R</span></span></div><ol class="tpcon-ts">' . $linhas . '</ol></details>';
	}
	$h .= '<p class="tpcon-nada" hidden>Nenhum tópico com esse filtro.</p></div></section>';
	$h .= tpcon_provas_anteriores( $c, $plano );
	$h .= tpcon_guia( $c, $plano, $total );
	$h .= tpcon_cronograma( $c, $plano );

	$h .= 'medicina' === tpcon_area( $c ) ? '' : tpcon_outros_cargos( $id, $c );
	// Chamada final + fontes
	$final = tpcon_sem_app( $c ) && empty( $c['plano'] )
		? 'O app ainda não tem um plano com este edital. Enquanto isso, escolha o concurso mais parecido: ele monta o cronograma pelo peso de cada disciplina, traz a lei seca e marca as revisões do dia.'
		: ( 'medicina' === tpcon_area( $c )
		? 'Experimente gratuitamente o plano de ' . esc_html( $c['sigla'] ) . ': ele monta o cronograma pelo peso de cada área, guarda o que você já estudou e marca as revisões do dia. Traz também questões da prova oficial do Inep com comentário, ligadas ao Caderno de Medicina.'
		: 'Experimente gratuitamente o plano de ' . esc_html( $c['sigla'] . ' ' . $c['cargo'] ) . ': ele já monta o cronograma pelo peso de cada disciplina, traz a lei seca de cada tópico e marca as revisões do dia.' );
	$h .= '<section class="tpcon-final"><div><h2>Estude por este edital no app</h2><p>' . $final . '</p></div><a class="tpcon-btn" data-tpcon-cta="final" href="' . esc_url( tpcon_link_app( $c, 'final' ) ) . '">' . ( empty( $c['plano'] ) ? 'Escolher no app' : 'Começar o plano' ) . '</a></section>';
	$gerado = ! empty( $plano['gerado'] ) ? tpi_data_br( substr( $plano['gerado'], 0, 10 ) ) : '';
	$h .= '<footer class="tpcon-fontes"><p><b>Fonte:</b> ' . esc_html( $c['edital'] ) . ( ! empty( $c['retificacao'] ) ? '. ' . esc_html( $c['retificacao'] ) : '' ) . ( tpcon_lista_previsao( $c ) ? ' A lista de tópicos ainda é a da previsão feita antes do edital; confira o conteúdo programático no edital oficial. A divisão em tópicos é do Tchau Pobreza.</p>' : ( tpcon_referencia( $c ) ? ' Conteúdo programático montado a partir do ' . esc_html( tpcon_referencia( $c ) ) . ' e das leis do estado; a divisão em tópicos é do Tchau Pobreza.</p>' : ' Conteúdo programático transcrito do edital oficial; a divisão em tópicos é do Tchau Pobreza.</p>' ) )
		. ( $gerado ? '<p>Questões e pesos contados pelo app em ' . esc_html( $gerado ) . '. Esta página não é afiliada à banca nem ao órgão.</p>' : '' ) . '</footer>';
	// Chamada fixa no celular
	$h .= '<div class="tpcon-fixo"><p><b>' . esc_html( $c['sigla'] . ' · ' . $c['cargo'] ) . '</b>' . ( ! empty( $c['prova_data'] ) ? '<span data-tpcon-prova-curta="' . esc_attr( $c['prova_data'] ) . '">Prova em ' . esc_html( tpi_data_br( $c['prova_data'] ) ) . '</span>' : ( tpcon_referencia( $c ) ? 'Plano pela base provável' : 'Plano pelo último edital' ) ) . '</p><a class="tpcon-btn tpcon-btn--pri" data-tpcon-cta="fixo" href="' . esc_url( tpcon_link_app( $c, 'fixo' ) ) . '">Estudar no app</a></div>';
	return $h . '</div>';
}

add_filter( 'the_content', function ( $content ) {
	if ( ! is_singular( 'concurso' ) || get_the_ID() !== get_queried_object_id() ) {
		return $content;
	}
	return tpcon_pagina( get_the_ID() );
}, 20 );

/* Hub: [tp_concursos]
 * 0.31.0 (pedido do Jonatan em 30/11): visual igual ao hub /como-estudar/. Na página /concursos/ o shortcode imprime
 * o hero com o H1 (o título do tema sai, ver tpv_eh_hub em vitrine.php), os guias separados em "com prova marcada"
 * (prova mais próxima primeiro) e "pelo último edital", e depois o que cada guia traz. Com compacto="1" (usado
 * dentro de /como-estudar/) sai só a grade de cartões.
 */
function tpcon_cartao( $p ) {
	$c     = tpcon_dados( $p->ID );
	$plano = tpcon_plano_c( $c );
	list( $com, $total ) = tpcon_cobertura( $plano );
	$pct   = $total ? (int) round( 100 * $com / $total ) : 0;
	$prova = ! empty( $c['prova_data'] ) ? tpcon_dias_ate( $c['prova_data'] ) : null;
	$prazo = ( null !== $prova && $prova >= 0 ) ? ( 0 === $prova ? 'prova hoje' : ( 1 === $prova ? 'falta 1 dia' : 'faltam ' . $prova . ' dias' ) ) : '';
	$data  = ! empty( $c['prova_data'] ) ? 'Prova em ' . tpi_data_br( $c['prova_data'] ) : ( tpcon_referencia( $c ) ? 'Pré-edital, base: ' . tpcon_referencia( $c ) : 'Pelo último edital (' . ( $c['edital_anterior'] ?? '' ) . ')' );
	return '<li class="tpcon-cartao"><a href="' . esc_url( get_permalink( $p ) ) . '">'
		. '<span class="tpcon-cartao__topo"><span class="tpcon-cartao__banca">' . esc_html( $c['banca'] ?? '' ) . '</span>'
		. ( $prazo ? '<span class="tpcon-cartao__prazo">' . esc_html( $prazo ) . '</span>' : '' ) . '</span>'
		. '<span class="tpcon-cartao__titulo"><strong>' . esc_html( $c['sigla'] ?? '' ) . '</strong> · ' . esc_html( $c['cargo'] ?? '' ) . '</span>'
		. '<span class="tpcon-cartao__data">' . esc_html( $data ) . '</span>'
		. ( tpcon_sem_app( $c ) ? '<span class="tpcon-cartao__cob">' . (int) $total . ' tópicos do edital em checklist</span>' : '' )
		. ( ! tpcon_sem_app( $c ) && $total && ( $com || 'medicina' !== tpcon_area( $c ) ) ? '<span class="tpcon-cartao__barra" aria-hidden="true"><span style="width:' . $pct . '%"></span></span>'
			. '<span class="tpcon-cartao__cob">' . (int) $com . ' de ' . (int) $total . ' tópicos com questões no app</span>' : '' )
		. '<span class="tpcon-cartao__acao">Ver o guia <span aria-hidden="true">→</span></span>'
		. '</a></li>';
}
/** Separa os concursos: com prova marcada (data mais próxima primeiro) e pelo último edital (ordem do JSON). */
function tpcon_grupos( $ps ) {
	$marcada = array();
	$ultimo  = array();
	foreach ( $ps as $p ) {
		$c = tpcon_dados( $p->ID );
		if ( ! empty( $c['prova_data'] ) && tpcon_dias_ate( $c['prova_data'] ) >= 0 ) {
			$marcada[] = array( $c['prova_data'], $p );
		} else {
			$ultimo[] = $p;
		}
	}
	usort( $marcada, function ( $x, $y ) {
		return strcmp( $x[0], $y[0] );
	} );
	return array( array_column( $marcada, 1 ), $ultimo );
}
function tpcon_grade( $ps ) {
	$h = '';
	foreach ( $ps as $p ) {
		$h .= tpcon_cartao( $p );
	}
	return '<ul class="tpcon-hub">' . $h . '</ul>';
}

add_shortcode( 'tp_concursos', function ( $atts ) {
	$atts = shortcode_atts( array( 'compacto' => '' ), $atts );
	$ps   = get_posts( array( 'post_type' => 'concurso', 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'menu_order title', 'order' => 'ASC' ) );
	if ( ! $ps ) {
		return '';
	}
	wp_enqueue_style( 'tp-informativos', TPI_URL . 'assets/tpi.css', array(), TPI_VERSION );
	wp_enqueue_style( 'tp-concursos', TPI_URL . 'assets/tpcon.css', array( 'tp-informativos' ), TPI_VERSION );
	// 13/12/2026: medicina fica numa seção própria, depois dos guias jurídicos (o site é jurídico; piloto de demanda).
	$med = array_values( array_filter( $ps, function ( $p ) {
		return 'medicina' === tpcon_area( tpcon_dados( $p->ID ) );
	} ) );
	$ps_jur = array_values( array_filter( $ps, function ( $p ) {
		return 'medicina' !== tpcon_area( tpcon_dados( $p->ID ) );
	} ) );
	list( $marcada, $ultimo ) = tpcon_grupos( $ps_jur );
	if ( $atts['compacto'] ) {
		return tpcon_grade( array_merge( $marcada, $ultimo ) );
	}
	$conf = '';
	foreach ( $ps as $p ) {
		$c    = tpcon_dados( $p->ID );
		$conf = max( $conf, (string) ( $c['conferido_em'] ?? '' ) );
	}
	$assina = function_exists( 'tpi_byline' ) ? tpi_byline( array( array( 'editais conferidos até', $conf ) ) ) : '';
	$pil    = array();
	$h      = '<div class="tpv alignwide">';
	$h     .= '<section class="tpv-hero tpv-hero--hub"><p class="tpv-hero__olho">' . esc_html( count( $ps ) . ' guias · feitos a partir do edital oficial' ) . '</p>'
		. '<h1 class="tpv-hero__h1">' . esc_html( get_the_title( get_queried_object_id() ) ) . '</h1>'
		. '<!--tpv-lede-->' . $assina . '<nav class="tpv-pilulas" aria-label="Nesta página">';
	// 23/12/2026 (Jonatan escolheu no cartão): o hub se divide por área, na ordem do seletor do menu. Dentro de cada área,
	// a prova mais próxima vem primeiro e depois os guias pelo último edital. Só Policiais (15 guias) tem página própria.
	$por_area = array();
	foreach ( array_merge( $marcada, $ultimo ) as $p ) {
		$por_area[ tpcon_grupo( tpcon_dados( $p->ID ) ) ][] = $p;
	}
	foreach ( tpcon_areas() as $k => $a ) {
		if ( ! empty( $por_area[ $k ] ) ) {
			$h .= '<a class="tpv-pilula" href="#' . esc_attr( $a['ancora'] ) . '">' . esc_html( $a['titulo'] ) . '</a>';
		}
	}
	if ( $med ) {
		$h .= '<a class="tpv-pilula" href="#medicina">Medicina</a>';
	}
	$h .= '<a class="tpv-pilula" href="#o-que-tem">O que tem no guia</a></nav></section>';
	foreach ( tpcon_areas() as $k => $a ) {
		if ( empty( $por_area[ $k ] ) ) {
			continue;
		}
		$h .= '<h2 class="tpv-secao" id="' . esc_attr( $a['ancora'] ) . '">' . esc_html( $a['titulo'] ) . '</h2><p class="tpv-secao__texto">' . $a['texto']
			. ' Com prova marcada primeiro, pela data; depois, os guias pelo último edital, que é atualizado quando o novo sair.</p>' . tpcon_grade( $por_area[ $k ] );
	}
	if ( $med ) {
		$h .= '<h2 class="tpv-secao" id="medicina">Medicina</h2><p class="tpv-secao__texto">Guias de exames médicos montados pela matriz ou edital oficial. O app organiza o cronograma e traz questões de prova oficial comentadas; a teoria fica no <a href="/cadernos/medicina/">Caderno de Medicina</a>.</p>' . tpcon_grade( $med );
	}
	// 0.28.1: a auditoria contou 42 palavras na página; o texto que explica o guia fica, agora em lista e depois dos cartões.
	$h .= '<h2 class="tpv-secao" id="o-que-tem">O que tem em cada guia</h2><ul class="tpcon-traz">'
		. '<li><strong>Ficha conferida no edital.</strong> Banca, vagas, inscrições e data da prova, com a data em que conferimos e o link oficial.</li>'
		. '<li><strong>Peso de cada disciplina.</strong> Quanto cada matéria vale na prova, para dividir as horas de estudo.</li>'
		. '<li><strong>Roteiro de estudo.</strong> Por onde começar e um cronograma pronto com as horas de cada disciplina por semana até a prova, mais o gerador já carregado com o edital para ajustar às suas horas.</li>'
		. '<li><strong>Edital verticalizado em checklist.</strong> O conteúdo programático tópico por tópico, na redação do próprio edital, com as marcas de teoria, questões e revisão salvas no seu navegador.</li>'
		. '<li><strong>Questões e caderno por tópico.</strong> Quantas questões o app já tem sobre cada tópico e o link para o tema no caderno, quando existe.</li>'
		. '</ul>';
	$h .= '<p class="tpv-secao__texto">Novos guias entram quando o app já tem questões para a maior parte do edital. Para montar o seu próprio checklist de qualquer concurso, veja <a href="' . esc_url( home_url( '/como-estudar/edital-verticalizado/' ) ) . '">edital verticalizado: a lista por concurso e como fazer o seu</a>.</p>'
		. '<p class="tpv-secao__texto">Ainda escolhendo o concurso? Veja <a href="' . esc_url( home_url( '/como-estudar/concursos-mais-dificeis/' ) ) . '">quais são os concursos mais difíceis do Brasil</a> e <a href="' . esc_url( home_url( '/como-estudar/nota-de-corte-concurso/' ) ) . '">quanto acertar para passar (nota de corte)</a>.</p>';
	$h .= tpv_cta( 'Seu concurso não está na lista?', 'O app tem planos para outros editais: escolha o seu e estude pelos tópicos dele, com questões e revisões agendadas.', 'Escolher meu concurso', add_query_arg( array( 'pagina' => 'concursos' ), tpv_app_url() ) );
	return $h . '</div>';
} );

/* Lista de editais verticalizados: [tp_editais_verticalizados]
 * 23/12/2026 (Jonatan escolheu no cartão): o guia /como-estudar/edital-verticalizado/ vira o hub de "edital verticalizado".
 * No Google, os 3 primeiros resultados são listas de editais prontos e depois vêm os "como montar"; uma página só
 * atende as duas buscas, sem URL nova disputando com o guia e com /concursos/. A lista sai das páginas publicadas,
 * por área na ordem do menu; dentro da área, prova marcada primeiro (pela data) e depois o último edital.
 */
add_shortcode( 'tp_editais_verticalizados', function () {
	$ps = get_posts( array( 'post_type' => 'concurso', 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'menu_order title', 'order' => 'ASC' ) );
	if ( ! $ps ) {
		return '';
	}
	wp_enqueue_style( 'tp-informativos', TPI_URL . 'assets/tpi.css', array(), TPI_VERSION );
	wp_enqueue_style( 'tp-concursos', TPI_URL . 'assets/tpcon.css', array( 'tp-informativos' ), TPI_VERSION );
	list( $marcada, $ultimo ) = tpcon_grupos( $ps );
	$areas = array();
	foreach ( tpcon_areas() as $k => $a ) {
		$areas[ $k ] = $a['titulo'];
	}
	$areas['medicina'] = 'Medicina';
	$por = array();
	foreach ( array_merge( $marcada, $ultimo ) as $p ) {
		$c = tpcon_dados( $p->ID );
		$por[ 'medicina' === tpcon_area( $c ) ? 'medicina' : tpcon_grupo( $c ) ][] = $p;
	}
	// 23/12/2026 (Jonatan): a lista corrida ficou longa demais. Vira uma tabela por área, cada área recolhível
	// (<details>: o texto continua no HTML para o Google). Todas vêm fechadas: a lista inteira cabe numa tela.
	$h = '<div class="tpcon-ev">';
	foreach ( $areas as $k => $titulo ) {
		if ( empty( $por[ $k ] ) ) {
			continue;
		}
		$n  = count( $por[ $k ] );
		$h .= '<details class="tpcon-ev-area"><summary><span>' . esc_html( $titulo ) . '</span> <span class="tpcon-ev-n">' . $n . ( 1 === $n ? ' edital' : ' editais' ) . ' <span aria-hidden="true">▾</span></span></summary>'
			. '<div class="tpcon-crono-rolar tpcon-comparar"><table class="tpcon-crono-t tpcon-ev-t"><thead><tr><th scope="col">Concurso</th><th scope="col">Banca</th><th scope="col">Prova</th><th scope="col">Tópicos</th></tr></thead><tbody>';
		foreach ( $por[ $k ] as $p ) {
			$c = tpcon_dados( $p->ID );
			list( , $total ) = tpcon_cobertura( tpcon_plano_c( $c ) );
			$quando = ( ! empty( $c['prova_data'] ) && tpcon_dias_ate( $c['prova_data'] ) >= 0 ) ? tpi_data_br( $c['prova_data'] )
				: ( tpcon_referencia( $c ) ? 'Pré-edital' : 'Último edital: ' . ( $c['edital_anterior'] ?? '' ) );
			$h .= '<tr><th scope="row"><a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( ( $c['sigla'] ?? '' ) . ' · ' . ( $c['cargo'] ?? '' ) ) . '</a></th>'
				. '<td>' . esc_html( preg_replace( '/\s*\(.*$|;.*$/u', '', (string) ( $c['banca'] ?? '' ) ) ) . '</td><td>' . esc_html( $quando ) . '</td><td>' . ( $total ? (int) $total : '' ) . '</td></tr>';
		}
		$h .= '</tbody></table></div></details>';
	}
	return $h . '</div>';
} );

/* ---------------------------------------------------------------------------
 * 5b. Áreas (23/12/2026): seletor "Concursos" do menu, seções do hub e a página /concursos/policiais/
 * ------------------------------------------------------------------------- */
/** Áreas na ordem do menu. "pagina" = slug da página própria, filha do hub (só onde há 3+ guias e busca: Policiais). */
function tpcon_areas() {
	return array(
		'policial'  => array( 'titulo' => 'Policiais', 'ancora' => 'policiais', 'pagina' => 'policiais', 'texto' => 'Polícias Civil, Militar, Federal, Rodoviária Federal e Penal. Para comparar banca, vagas, escolaridade e data de prova lado a lado, veja <a href="/concursos/policiais/">concursos policiais</a>.' ),
		'tribunais' => array( 'titulo' => 'Tribunais e MP', 'ancora' => 'tribunais', 'pagina' => '', 'texto' => 'Cargos de servidor em tribunais, Ministério Público e Defensorias: técnico, analista, escrevente e oficial de justiça.' ),
		'juridicas' => array( 'titulo' => 'Carreiras jurídicas', 'ancora' => 'carreiras-juridicas', 'pagina' => '', 'texto' => 'Carreiras jurídicas que exigem bacharelado em Direito: magistratura (ENAM), Ministério Público e Defensoria Pública.' ),
		'outros'    => array( 'titulo' => 'Fiscais e outros', 'ancora' => 'outros', 'pagina' => '', 'texto' => 'Receita Federal, INSS, Detran e outros órgãos.' ),
	);
}
/** Área do guia (campo "grupo" do JSON); sem o campo, cai em "outros". */
function tpcon_grupo( $c ) {
	$g = (string) ( $c['grupo'] ?? '' );
	return isset( tpcon_areas()[ $g ] ) ? $g : 'outros';
}
/** Config da página de área: concursos/areas/<slug>.json (título, SEO, textos e escolaridade por guia). */
function tpcon_area_cfg( $slug ) {
	$c = json_decode( (string) @file_get_contents( TPCON_DIR . '/areas/' . basename( $slug ) . '.json' ), true );
	return is_array( $c ) ? $c : array();
}
/* A página de área é filha da página /concursos/. Sem a regra abaixo, o tipo "concurso" (/concursos/<slug>/) a pegaria. */
add_action( 'init', function () {
	foreach ( tpcon_areas() as $a ) {
		if ( $a['pagina'] ) {
			add_rewrite_rule( '^concursos/(' . preg_quote( $a['pagina'], '/' ) . ')/?$', 'index.php?pagename=concursos/$matches[1]', 'top' );
		}
	}
}, 20 );
/* Cria ou atualiza a página de área quando o JSON muda (título e Rank Math vêm do JSON, como nos guias). */
add_action( 'init', function () {
	$hub = get_page_by_path( 'concursos' );
	if ( ! $hub ) {
		return;
	}
	foreach ( tpcon_areas() as $k => $a ) {
		if ( ! $a['pagina'] ) {
			continue;
		}
		$cfg  = tpcon_area_cfg( $a['pagina'] );
		$hash = md5( TPI_VERSION . wp_json_encode( $cfg ) );
		if ( ! $cfg || get_option( 'tpcon_area_' . $a['pagina'] ) === $hash ) {
			continue;
		}
		$pg   = get_page_by_path( 'concursos/' . $a['pagina'] );
		$post = array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_parent'  => $hub->ID,
			'post_title'   => (string) $cfg['titulo'],
			'post_name'    => $a['pagina'],
			'post_excerpt' => (string) ( $cfg['descricao'] ?? '' ),
			'post_content' => "<!-- wp:shortcode -->\n[tp_concursos_area grupo=\"" . $k . "\"]\n<!-- /wp:shortcode -->",
			'post_author'  => 1,
		);
		if ( $pg ) {
			$post['ID'] = $pg->ID;
		}
		$id = wp_insert_post( wp_slash( $post ), true );
		if ( is_wp_error( $id ) ) {
			continue;
		}
		update_post_meta( $id, 'rank_math_title', (string) ( $cfg['titulo_seo'] ?? $cfg['titulo'] ) );
		update_post_meta( $id, 'rank_math_description', (string) ( $cfg['descricao'] ?? '' ) );
		update_post_meta( $id, 'rank_math_focus_keyword', implode( ',', array_filter( array_merge( array( $cfg['palavra_chave'] ?? '' ), (array) ( $cfg['secundarias'] ?? array() ) ) ) ) );
		update_option( 'tpcon_area_' . $a['pagina'], $hash, false );
		flush_rewrite_rules( false );
	}
}, 42 );

/** Linha da tabela comparativa da página de área. */
function tpcon_area_linha( $p, $cfg ) {
	$c = tpcon_dados( $p->ID );
	list( $com, $total ) = tpcon_cobertura( tpcon_plano_c( $c ) );
	$esc   = (string) ( $cfg['escolaridade'][ $p->post_name ] ?? '' );
	$prova = ! empty( $c['prova_data'] ) && tpcon_dias_ate( $c['prova_data'] ) >= 0 ? tpi_data_br( $c['prova_data'] ) : 'Último edital: ' . ( $c['edital_anterior'] ?? '' );
	if ( empty( $c['prova_data'] ) && empty( $c['edital_anterior'] ) ) {
		$prova = 'Sem data';
	}
	return '<tr><th scope="row"><a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( $c['sigla'] . ' · ' . $c['cargo'] ) . '</a></th>'
		. '<td>' . esc_html( $esc ) . '</td><td>' . esc_html( $c['banca'] ?? '' ) . '</td><td>' . esc_html( $c['vagas'] ?? '' ) . '</td><td>' . esc_html( $prova ) . '</td>'
		. '<td>' . ( tpcon_sem_app( $c ) || ! $total ? '—' : (int) round( 100 * $com / $total ) . '%' ) . '</td></tr>';
}

add_shortcode( 'tp_concursos_area', function ( $atts ) {
	$atts  = shortcode_atts( array( 'grupo' => '' ), $atts );
	$areas = tpcon_areas();
	$k     = (string) $atts['grupo'];
	if ( empty( $areas[ $k ]['pagina'] ) ) {
		return '';
	}
	$cfg = tpcon_area_cfg( $areas[ $k ]['pagina'] );
	$ps  = array_values( array_filter( get_posts( array( 'post_type' => 'concurso', 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'menu_order title', 'order' => 'ASC' ) ), function ( $p ) use ( $k ) {
		return $k === tpcon_grupo( tpcon_dados( $p->ID ) );
	} ) );
	if ( ! $ps || ! $cfg ) {
		return '';
	}
	list( $marcada, $ultimo ) = tpcon_grupos( $ps );
	$conf = '';
	foreach ( $ps as $p ) {
		$conf = max( $conf, (string) ( tpcon_dados( $p->ID )['conferido_em'] ?? '' ) );
	}
	$assina = function_exists( 'tpi_byline' ) ? tpi_byline( array( array( 'editais conferidos até', $conf ) ) ) : '';
	$h      = '<div class="tpv alignwide">';
	$h     .= '<section class="tpv-hero tpv-hero--hub"><p class="tpv-hero__olho">' . esc_html( count( $ps ) . ' guias · ' . count( $marcada ) . ' com prova marcada' ) . '</p>'
		. '<h1 class="tpv-hero__h1">' . esc_html( (string) $cfg['titulo'] ) . '</h1>'
		. '<p class="tpv-hero__lede">' . wp_kses_post( (string) ( $cfg['lede'] ?? '' ) ) . '</p>' . $assina . '<nav class="tpv-pilulas" aria-label="Nesta página">'
		. '<a class="tpv-pilula" href="#comparar">Comparar</a>'
		. ( $marcada ? '<a class="tpv-pilula" href="#com-prova">Com prova marcada</a>' : '' )
		. ( $ultimo ? '<a class="tpv-pilula" href="#ultimo-edital">Pelo último edital</a>' : '' )
		. ( ! empty( $cfg['escolher'] ) ? '<a class="tpv-pilula" href="#como-escolher">Como escolher</a>' : '' )
		. '</nav></section>';
	$linhas = '';
	foreach ( array_merge( $marcada, $ultimo ) as $p ) {
		$linhas .= tpcon_area_linha( $p, $cfg );
	}
	$h .= '<h2 class="tpv-secao" id="comparar">Comparar os concursos</h2><p class="tpv-secao__texto">Banca, vagas e data de prova copiadas de cada edital (ou do último, quando ainda não há novo). A última coluna mostra quantos tópicos do edital já têm questões no app.</p>'
		. '<div class="tpcon-crono-rolar tpcon-comparar"><table class="tpcon-crono-t"><thead><tr><th scope="col">Concurso</th><th scope="col">Escolaridade</th><th scope="col">Banca</th><th scope="col">Vagas</th><th scope="col">Prova</th><th scope="col">Tópicos com questões</th></tr></thead><tbody>' . $linhas . '</tbody></table></div>';
	if ( $marcada ) {
		$h .= '<h2 class="tpv-secao" id="com-prova">Com prova marcada</h2><p class="tpv-secao__texto">Edital publicado e data de prova definida. A prova mais próxima vem primeiro.</p>' . tpcon_grade( $marcada );
	}
	if ( $ultimo ) {
		$h .= '<h2 class="tpv-secao" id="ultimo-edital">Pelo último edital</h2><p class="tpv-secao__texto">Ainda sem edital novo. O guia segue o último publicado, porque a maior parte do conteúdo costuma se repetir, e é atualizado quando o novo sair.</p>' . tpcon_grade( $ultimo );
	}
	if ( ! empty( $cfg['escolher'] ) ) {
		$h .= '<h2 class="tpv-secao" id="como-escolher">Como escolher entre os concursos policiais</h2><div class="tpv-secao__texto">' . tpcon_links_normas( wp_kses_post( (string) $cfg['escolher'] ) ) . '</div>';
	}
	$h .= '<p class="tpv-secao__texto">Outras áreas: <a href="' . esc_url( home_url( '/concursos/' ) ) . '">todos os guias de estudo por concurso</a>.</p>';
	$h .= tpv_cta( 'Comece pelo seu edital', 'No app, escolha o concurso e estude pelos tópicos dele, com questões, lei seca e revisões agendadas.', 'Escolher meu concurso', add_query_arg( array( 'pagina' => 'concursos' ), tpv_app_url() ) );
	return $h . '</div>';
} );

/* ---------------------------------------------------------------------------
 * 6. Modelo do tema (sem o título do bloco: o H1 sai da página), classes e trilha
 * ------------------------------------------------------------------------- */
add_action( 'init', function () {
	if ( ! function_exists( 'register_block_template' ) ) {
		return;
	}
	register_block_template(
		'tp-informativos//single-concurso',
		array(
			'title'       => 'Concurso',
			'description' => 'Guias de estudo por concurso (/concursos/<slug>/).',
			'post_types'  => array( 'concurso' ),
			'content'     => '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->
<!-- wp:group {"tagName":"main","style":{"spacing":{"margin":{"top":"var:preset|spacing|40"}}},"layout":{"type":"constrained"}} -->
<main class="wp-block-group" style="margin-top:var(--wp--preset--spacing--40)">
<!-- wp:group {"align":"full","style":{"spacing":{"padding":{"top":"var:preset|spacing|30","bottom":"var:preset|spacing|60"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull" style="padding-top:var(--wp--preset--spacing--30);padding-bottom:var(--wp--preset--spacing--60)">
<!-- wp:post-content {"align":"wide","layout":{"type":"constrained","contentSize":"1180px"}} /-->
</div>
<!-- /wp:group -->
</main>
<!-- /wp:group -->
<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->',
		)
	);
} );

add_filter( 'body_class', function ( $c ) {
	if ( is_singular( 'concurso' ) ) {
		$c[] = 'tpi-pagina';
		$c[] = 'tpcon-pagina';
	}
	return $c;
} );

/* Trilha no topo do conteúdo (o modelo não tem o bloco de título, onde os cadernos põem a trilha). */
add_filter( 'the_content', function ( $content ) {
	if ( ! is_singular( 'concurso' ) || get_the_ID() !== get_queried_object_id() ) {
		return $content;
	}
	$c = tpcon_dados( get_the_ID() );
	return '<nav class="tpi-trilha" aria-label="Trilha de navegação"><ol><li><a href="' . esc_url( home_url( '/concursos/' ) ) . '">Concursos</a></li><li>' . esc_html( ( $c['sigla'] ?? '' ) . ' ' . ( $c['cargo'] ?? '' ) ) . '</li></ol></nav>' . $content;
}, 21 );

/* ---------------------------------------------------------------------------
 * 7. Dados estruturados: WebPage + Article + BreadcrumbList (sem JobPosting/Event/FAQ)
 * ------------------------------------------------------------------------- */
add_action( 'wp_head', function () {
	if ( ! is_singular( 'concurso' ) || ! apply_filters( 'tpi_schema_ativo', true ) ) {
		return;
	}
	$id     = get_queried_object_id();
	$c      = tpcon_dados( $id );
	$autor  = tpi_schema_autor( (int) get_post_field( 'post_author', $id ) );
	$pessoa = array( '@id' => $autor['@id'] );
	$url    = get_permalink( $id );
	$titulo = wp_strip_all_tags( get_the_title( $id ) );
	$page   = array( '@type' => 'WebPage', '@id' => $url, 'url' => $url, 'name' => $titulo, 'inLanguage' => 'pt-BR' );
	if ( ! empty( $c['conferido_em'] ) ) {
		$page['lastReviewed'] = $c['conferido_em'];
		$page['reviewedBy']   = $pessoa;
	}
	$art = array(
		'@type'               => 'Article',
		'@id'                 => $url . '#article',
		'headline'            => $titulo,
		'description'         => $c['descricao'] ?? '',
		'datePublished'       => get_post_time( 'c', true, $id ),
		'dateModified'        => get_post_modified_time( 'c', true, $id ),
		'author'              => $pessoa,
		'publisher'           => array( '@id' => tpi_schema_org_id() ),
		'mainEntityOfPage'    => $url,
		'isPartOf'            => array( '@id' => $url ),
		'inLanguage'          => 'pt-BR',
		'about'               => array( '@type' => 'Thing', 'name' => trim( ( $c['sigla'] ?? '' ) . ' ' . ( $c['cargo'] ?? '' ) ) ),
	);
	$bc  = array(
		'@type'           => 'BreadcrumbList',
		'itemListElement' => array(
			array( '@type' => 'ListItem', 'position' => 1, 'name' => 'Concursos', 'item' => home_url( '/concursos/' ) ),
			array( '@type' => 'ListItem', 'position' => 2, 'name' => $titulo, 'item' => $url ),
		),
	);
	echo '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@graph' => array( $page, $art, $bc, tpi_schema_org(), $autor ) ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n";
}, 30 );

add_filter( 'rank_math/frontend/description', function ( $desc ) {
	if ( '' !== (string) $desc || ! is_singular( 'concurso' ) ) {
		return $desc;
	}
	$c = tpcon_dados( get_queried_object_id() );
	return (string) ( $c['descricao'] ?? '' );
} );

/* ---------------------------------------------------------------------------
 * 8. Assets
 * ------------------------------------------------------------------------- */
add_action( 'wp_enqueue_scripts', function () {
	$cont = (string) get_post_field( 'post_content', get_queried_object_id() );
	$hub  = is_page() && ( has_shortcode( $cont, 'tp_concursos' ) || has_shortcode( $cont, 'tp_concursos_area' ) );
	if ( ! is_singular( 'concurso' ) && ! $hub ) {
		return;
	}
	if ( $hub ) { // 0.31.0: antes o hub não carregava o tpi.css e os cartões ficavam sem borda (variáveis --tpi-* vazias)
		wp_enqueue_style( 'tp-informativos', TPI_URL . 'assets/tpi.css', array(), TPI_VERSION );
		wp_enqueue_style( 'tp-concursos', TPI_URL . 'assets/tpcon.css', array( 'tp-informativos' ), TPI_VERSION );
		tpv_assets();
		return;
	}
	wp_enqueue_style( 'tp-informativos', TPI_URL . 'assets/tpi.css', array(), TPI_VERSION );
	wp_enqueue_style( 'tp-concursos', TPI_URL . 'assets/tpcon.css', array( 'tp-informativos' ), TPI_VERSION );
	wp_enqueue_script( 'tp-concursos', TPI_URL . 'assets/tpcon.js', array(), TPI_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
} );
