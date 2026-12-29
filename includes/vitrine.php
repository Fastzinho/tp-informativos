<?php
/**
 * Vitrine (0.14.0): visual compartilhado das páginas de entrada orgânica.
 * - /cadernos/ ([tp_cadernos], em cadernos.php) e /como-estudar/ ([tp_como_estudar]): busca, cards, pontes e chamada para o app.
 * - Guias da seção Como estudar (posts): barra de dados, sumário, resposta curta em destaque, chamada em painel,
 *   fontes discretas, autor e "Continue lendo".
 * CSS e JS em assets/tpv.css e assets/tpv.js.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function tpv_assets() {
	wp_enqueue_style( 'tp-vitrine', TPI_URL . 'assets/tpv.css', array(), TPI_VERSION );
	wp_enqueue_script( 'tp-vitrine', TPI_URL . 'assets/tpv.js', array(), TPI_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
}

function tpv_app_url() {
	return home_url( '/estudar/' );
}

/** Painel verde de chamada para o app. */
function tpv_cta( $titulo, $texto, $botao, $url = '' ) {
	return '<section class="tpv-cta"><div><h2 class="tpv-cta__titulo">' . esc_html( $titulo ) . '</h2><p class="tpv-cta__texto">' . esc_html( $texto ) . '</p></div>'
		. '<a class="tpv-cta__botao" href="' . esc_url( $url ? $url : tpv_app_url() ) . '">' . esc_html( $botao ) . ' <span aria-hidden="true">→</span></a></section>';
}

/** Guias publicados da seção (posts sincronizados). */
function tpv_guias() {
	static $g = null;
	if ( null === $g ) {
		$g = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'numberposts' => 60, 'meta_key' => 'tpce_hash', 'orderby' => 'date', 'order' => 'ASC' ) );
	}
	return $g;
}
function tpv_guia( $slug ) {
	foreach ( tpv_guias() as $p ) {
		if ( $p->post_name === $slug ) {
			return $p;
		}
	}
	return null;
}
function tpv_minutos( $p ) {
	return max( 2, (int) round( str_word_count( wp_strip_all_tags( $p->post_content ) ) / 200 ) );
}
function tpv_cat( $p ) {
	$c = get_the_category( $p->ID );
	return $c ? $c[0] : null;
}

/*
 * 0.30.0: o hub /como-estudar/ se organiza pelas etapas do método (pedido do Jonatan em 30/11/2026), e não pelas
 * 3 categorias do WordPress, que misturavam planejamento com memória e método com banca. As categorias continuam
 * existindo só por dentro (capa e cor do guia) e as páginas delas saem do índice. Guia novo: inclua o slug numa
 * etapa abaixo, na ordem de leitura. Guia fora do mapa cai em "Mais guias" no fim, para nunca sumir do hub.
 */
function tpv_etapas() {
	return array(
		'planejar'    => array( 'Planejar o estudo', 'Antes de abrir o material: escolher o concurso olhando dados, transformar o edital numa lista, decidir quanto tempo vai para cada matéria e montar a rotina até a prova.', array( 'concursos-mais-dificeis', 'edital-verticalizado', 'como-estudar-para-concurso-sem-edital', 'ciclo-de-estudos', 'cronograma-de-estudos-para-concurso' ), 'Planejar' ),
		'estudar'     => array( 'Estudar a teoria e a lei', 'Como ler a lei seca procurando o que a banca troca, por onde começar a Constituição e como encaixar a jurisprudência sem acumular.', array( 'como-estudar-lei-seca', 'como-grifar-lei-seca', 'como-estudar-constituicao-federal', 'como-estudar-jurisprudencia' ), 'Estudar' ),
		'praticar'    => array( 'Praticar com questões', 'Questões logo depois da teoria, o jeito como a banca escreve um item errado e o que os gabaritos oficiais mostram.', array( 'como-estudar-por-questoes', 'como-resolver-questoes-do-cebraspe', 'raio-x-provas-cebraspe' ), 'Praticar' ),
		'revisar'     => array( 'Revisar sem esquecer', 'Revisar pouco antes de esquecer, com intervalos que crescem, e usar flashcards sem perder horas.', array( 'revisao-espacada', 'anki-para-concursos' ), 'Revisar' ),
		'prova'       => array( 'Na hora da prova', 'Quanto vale o acerto, o erro e o item em branco, quanto é preciso acertar para passar e quando vale chutar.', array( 'cebraspe-uma-errada-anula-uma-certa', 'nota-de-corte-concurso', 'deixar-em-branco-ou-chutar-cebraspe' ), 'Prova' ),
		'ferramentas' => array( 'Escolher as ferramentas', 'Que tipo de site usar em cada fase, qual banco de questões assinar e quando não precisa assinar nenhum.', array( 'melhor-site-para-estudar-para-concurso', 'qconcursos-ou-tec-concursos' ), 'Ferramentas' ),
	);
}
/** Etapa do guia: array( slug, nome ) ou null. */
function tpv_etapa( $p ) {
	foreach ( tpv_etapas() as $slug => $e ) {
		if ( in_array( $p->post_name, $e[2], true ) ) {
			return array( $slug, $e[0] );
		}
	}
	return null;
}

function tpv_card_guia( $p, $num = 0, $capa = false ) {
	$c   = tpv_etapa( $p );
	$img = $capa ? get_the_post_thumbnail_url( $p, 'medium_large' ) : '';
	return '<li class="tpv-card' . ( $img ? ' tpv-card--capa' : '' ) . '"><a class="tpv-card__link" href="' . esc_url( get_permalink( $p ) ) . '">'
		. ( $img ? '<img class="tpv-card__capa" src="' . esc_url( $img ) . '" alt="" width="768" height="403" loading="lazy" decoding="async">' : '' )
		. '<span class="tpv-card__topo">' . ( $num ? '<span class="tpv-card__num">' . (int) $num . '</span>' : '' )
		. ( $c ? '<span class="tpv-card__selo">' . esc_html( $c[1] ) . '</span>' : '' )
		. '<span class="tpv-card__tempo">' . esc_html( tpv_minutos( $p ) . ' min' ) . '</span></span>'
		. '<span class="tpv-card__titulo">' . esc_html( get_the_title( $p ) ) . '</span>'
		. ( $p->post_excerpt ? '<span class="tpv-card__texto">' . esc_html( $p->post_excerpt ) . '</span>' : '' )
		. '<span class="tpv-card__acao">Ler o guia <span aria-hidden="true">→</span></span>'
		. '</a></li>';
}

/** Faixa com até 3 guias (por slug), para ligar cadernos e informativos aos guias. */
function tpv_ponte_guias( $slugs, $titulo ) {
	$itens = '';
	foreach ( $slugs as $s ) {
		$p = tpv_guia( $s );
		if ( $p ) {
			$itens .= tpv_card_guia( $p );
		}
	}
	if ( ! $itens ) {
		return '';
	}
	return '<h2 class="tpv-secao">' . esc_html( $titulo ) . '</h2><ul class="tpv-grade tpv-grade--3">' . $itens . '</ul>'
		. '<p class="tpv-mais"><a href="' . esc_url( home_url( '/como-estudar/' ) ) . '">Ver todos os guias de como estudar <span aria-hidden="true">→</span></a></p>';
}

/* ---------------------------------------------------------------------------
 * Hub /como-estudar/
 * ------------------------------------------------------------------------- */
add_shortcode( 'tp_como_estudar', function () {
	$guias = tpv_guias();
	if ( ! $guias ) {
		return '';
	}
	$h  = '<div class="tpv alignwide">';
	// 0.30.1: um hero só. O H1 e a introdução da página entram no painel verde (antes o título do tema ficava solto
	// acima e o painel repetia um segundo título). O texto da introdução vem do painel do WP (ver tpv_hub_lede).
	$assina = function_exists( 'tpi_byline' ) ? tpi_byline( array( array( 'atualizado em', '2026-11-30' ) ) ) : '';
	$h .= '<section class="tpv-hero tpv-hero--hub"><p class="tpv-hero__olho">' . esc_html( count( $guias ) . ' guias · com dados de provas oficiais' ) . '</p>'
		. '<h1 class="tpv-hero__h1">' . esc_html( get_the_title( get_queried_object_id() ) ) . '</h1>'
		. '<!--tpv-lede-->' . $assina
		. '<nav class="tpv-pilulas" aria-label="Etapas do estudo">';
	// Guias por etapa, na ordem do mapa; o que não estiver no mapa vai para "Mais guias".
	$grupos = array();
	$usados = array();
	foreach ( tpv_etapas() as $slug => $e ) {
		$itens = array();
		foreach ( $e[2] as $gs ) {
			$p = tpv_guia( $gs );
			if ( $p ) {
				$itens[]             = $p;
				$usados[ $p->ID ] = true;
			}
		}
		if ( $itens ) {
			$grupos[ $slug ] = array( $e[0], $e[1], $itens, $e[3] ?? $e[0] );
		}
	}
	$resto = array_values( array_filter( $guias, function ( $p ) use ( $usados ) {
		return ! isset( $usados[ $p->ID ] );
	} ) );
	if ( $resto ) {
		$grupos['mais-guias'] = array( 'Mais guias', '', $resto, 'Mais guias' );
	}
	foreach ( $grupos as $slug => $g ) {
		$h .= '<a class="tpv-pilula" href="#' . esc_attr( $slug ) . '">' . esc_html( $g[3] ) . '</a>'; // 0.30.2: nome curto
	}
	$concursos = shortcode_exists( 'tp_concursos' ) ? do_shortcode( '[tp_concursos compacto="1"]' ) : '';
	if ( $concursos ) {
		$h .= '<a class="tpv-pilula" href="#por-concurso">Concursos</a>';
	}
	$h .= '</nav></section>';

	// 0.19.0: o método em 6 passos (como-estudar/_pilar.html) logo abaixo do hero.
	list( $metodo, $duvidas ) = tpv_pilar();
	$h .= $metodo;
	$h .= '<h2 class="tpv-secao" id="guias">Todos os guias, etapa por etapa</h2>'
		. '<p class="tpv-secao__texto">Os guias seguem a ordem do método: primeiro planejar, depois estudar, praticar, revisar e, por fim, a prova.</p>';
	foreach ( $grupos as $slug => $g ) {
		$itens = '';
		foreach ( $g[2] as $p ) {
			$itens .= tpv_card_guia( $p );
		}
		$h .= '<h3 class="tpv-secao tpv-secao--etapa" id="' . esc_attr( $slug ) . '">' . esc_html( $g[0] ) . '</h3>'
			. ( $g[1] ? '<p class="tpv-secao__texto">' . esc_html( $g[1] ) . '</p>' : '' )
			. '<ul class="tpv-grade">' . $itens . '</ul>';
	}
	// 0.22.2: guias por concurso dentro de Como estudar (pedido do Jonatan em 22/11). A URL continua /concursos/<slug>/.
	// 0.30.0: vem depois da biblioteca do método, com texto curto.
	if ( $concursos ) {
		$h .= '<h2 class="tpv-secao" id="por-concurso">O método aplicado ao seu concurso</h2>'
			. '<p class="tpv-secao__texto">O edital de cada concurso em tópicos, com o peso das matérias, um roteiro até a prova e as questões de cada tópico.</p>'
			. $concursos
			. '<p class="tpv-secao__texto"><a href="' . esc_url( home_url( '/concursos/' ) ) . '">Ver todos os concursos →</a></p>';
	}
	$h .= $duvidas;
	$h .= '<h2 class="tpv-secao">Quer estudar a matéria?</h2><ul class="tpv-grade tpv-grade--2">'
		. '<li class="tpv-card tpv-card--destaque"><a class="tpv-card__link" href="' . esc_url( home_url( '/cadernos/' ) ) . '"><span class="tpv-card__titulo">Cadernos sistematizados</span><span class="tpv-card__texto">Resumo, esquema, lei seca, jurisprudência e pegadinha de cada tema, por disciplina.</span><span class="tpv-card__acao">Ver cadernos <span aria-hidden="true">→</span></span></a></li>'
		. '<li class="tpv-card tpv-card--destaque"><a class="tpv-card__link" href="' . esc_url( home_url( '/informativos/' ) ) . '"><span class="tpv-card__titulo">Informativos comentados</span><span class="tpv-card__texto">Os julgados do STJ e do STF que importam para concurso, explicados e com questões.</span><span class="tpv-card__acao">Ver informativos <span aria-hidden="true">→</span></span></a></li>'
		. '</ul>';
	$h .= tpv_cta( 'Prefere que o plano saia pronto?', 'O Tchau Pobreza faz esses 6 passos por você: escolha o seu edital e receba os tópicos, o ciclo pelo peso das matérias, as questões de cada tópico e as revisões na data certa.', 'Começar pelo meu edital' );
	return $h . '</div>';
} );

/**
 * 0.19.0: topo da página /como-estudar/ como página principal de "como estudar para concurso".
 * Devolve array( método, dúvidas ): o método vai logo abaixo do hero e as dúvidas depois dos guias por categoria.
 */
function tpv_pilar() {
	$f = dirname( __DIR__ ) . '/como-estudar/_pilar.html';
	if ( ! file_exists( $f ) ) {
		return array( '', '' );
	}
	$html = (string) file_get_contents( $f );
	$html = trim( preg_replace( '/^\s*<!--.*?-->/s', '', $html ) );
	$corte = strpos( $html, '<h2 class="tpv-secao" id="duvidas">' );
	$metodo  = false === $corte ? $html : substr( $html, 0, $corte );
	$duvidas = false === $corte ? '' : substr( $html, $corte );
	return array( '<div class="tpv-pilar">' . $metodo . '</div>', $duvidas );
}

/* 0.19.0: título, intro e SEO da página /como-estudar/ mirando "como estudar para concurso" (uma vez; depois vale o painel). */
add_action( 'init', function () {
	if ( get_option( 'tpv_hub_v3' ) ) {
		return;
	}
	$p = get_page_by_path( 'como-estudar' );
	if ( ! $p ) {
		return;
	}
	$dados = array( 'ID' => $p->ID );
	if ( 'Como estudar para concursos' === $p->post_title ) {
		$dados['post_title'] = 'Como estudar para concurso: o método do zero à prova';
	}
	if ( false !== strpos( $p->post_content, 'Guias diretos sobre o jeito de estudar' ) ) {
		$dados['post_content'] = "<!-- wp:paragraph -->\n<p>Como estudar para concurso quando você está começando do zero: o método em 6 passos, do edital à revisão, e os guias que aprofundam cada um, com dados de provas oficiais. Escrito por quem está estudando para concurso e constrói o Tchau Pobreza.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:shortcode -->\n[tp_como_estudar]\n<!-- /wp:shortcode -->";
	}
	if ( count( $dados ) > 1 ) {
		wp_update_post( $dados );
	}
	update_post_meta( $p->ID, 'rank_math_title', 'Como estudar para concurso do zero: o método em 6 passos' );
	update_post_meta( $p->ID, 'rank_math_description', 'Como estudar para concurso do zero em 6 passos: edital em tópicos, horas pelo peso, teoria com a lei, questões, revisão espaçada e jurisprudência.' );
	update_post_meta( $p->ID, 'rank_math_focus_keyword', 'como estudar para concurso,como estudar para concurso do zero,como começar a estudar para concurso' );
	update_option( 'tpv_hub_v3', 1, false );
}, 51 );

/* A página /como-estudar/ nasceu com a lista em HTML (0.13.0). Se ninguém a editou, troca pela vitrine. */
add_action( 'init', function () {
	if ( get_option( 'tpv_hub_v2' ) ) {
		return;
	}
	$p = get_page_by_path( 'como-estudar' );
	if ( $p && false !== strpos( $p->post_content, 'Guias diretos sobre o jeito de estudar' ) && false === strpos( $p->post_content, 'Ver todos' ) ) {
		wp_update_post( array(
			'ID'           => $p->ID,
			'post_content' => "<!-- wp:paragraph -->\n<p>Guias diretos sobre o jeito de estudar para concurso: como a prova funciona, como estudar lei seca e jurisprudência, como revisar e como organizar o edital. Escritos por quem está estudando para concurso e constrói o Tchau Pobreza.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:shortcode -->\n[tp_como_estudar]\n<!-- /wp:shortcode -->",
		) );
	}
	update_option( 'tpv_hub_v2', 1, false );
}, 50 );

/* ---------------------------------------------------------------------------
 * Guia (post da seção)
 * ------------------------------------------------------------------------- */
function tpv_eh_guia() {
	return is_singular( 'post' ) && '' !== (string) get_post_meta( get_queried_object_id(), 'tpce_hash', true );
}

add_filter( 'the_content', function ( $html ) {
	// Só dentro do bloco core/post-content da página (o Rank Math e outros também passam pelo the_content).
	global $tpv_no_corpo;
	if ( empty( $tpv_no_corpo ) || ! tpv_eh_guia() || get_the_ID() !== get_queried_object_id() || false !== strpos( $html, '<!--tpv-guia-->' ) ) {
		return $html;
	}
	$p     = get_post( get_queried_object_id() );

	// Âncoras e sumário a partir dos H2.
	$toc   = array();
	$usado = array();
	$html  = preg_replace_callback( '#<h2>(.*?)</h2>#s', function ( $m ) use ( &$toc, &$usado ) {
		$txt = wp_strip_all_tags( $m[1] );
		$id  = sanitize_title( $txt );
		$id  = isset( $usado[ $id ] ) ? $id . '-' . ( ++$usado[ $id ] ) : $id;
		$usado[ $id ] = $usado[ $id ] ?? 1;
		if ( 'fontes' !== $id ) {
			$toc[] = '<li><a href="#' . esc_attr( $id ) . '">' . esc_html( $txt ) . '</a></li>';
		}
		return '<h2 id="' . esc_attr( $id ) . '">' . $m[1] . '</h2>';
	}, $html );

	// Resposta curta em destaque.
	$html = preg_replace( '#<p><strong>Resposta curta:</strong>#', '<p class="tpv-resposta"><strong>Resposta curta:</strong>', $html, 1 );

	// Bloco final "Fazendo isso no Tchau Pobreza" + botão vira painel.
	$html = preg_replace_callback( '#<h2 id="[^"]*">([^<]+)</h2>\s*<p>((?:(?!</p>).)*)</p>\s*<p><a class="tp-cta" href="([^"]+)">([^<]*)</a></p>#s', function ( $m ) {
		return '<section class="tpv-cta tpv-cta--guia"><div><h2 class="tpv-cta__titulo">' . $m[1] . '</h2><p class="tpv-cta__texto">' . $m[2] . '</p></div>'
			. '<a class="tpv-cta__botao" href="' . esc_url( $m[3] ) . '"' . ( false !== strpos( $m[3], '/estudar' ) ? tpa_attr( 'como_estudar', 'conteudo' ) : '' ) . '>' . $m[4] . ' <span aria-hidden="true">→</span></a></section>';
	}, $html );

	// Fontes discretas.
	$html = preg_replace( '#<h2 id="fontes">Fontes</h2>\s*<ul>#', '<h2 id="fontes" class="tpv-fontes__titulo">Fontes</h2><ul class="tpv-fontes">', $html );

	$e     = tpv_etapa( $p );
	$sum   = count( $toc ) >= 3 ? '<details class="tpv-sumario" open><summary>Neste guia</summary><ol>' . implode( '', $toc ) . '</ol></details>' : '';

	// Autor e continue lendo.
	$autor = '<aside class="tpv-autor"><p class="tpv-autor__nome">' . esc_html( get_the_author_meta( 'display_name', $p->post_author ) ) . '</p>'
		. '<p class="tpv-autor__texto">Estuda para concurso e constrói o Tchau Pobreza. Os números deste guia vêm de editais, gabaritos definitivos e provas oficiais, contados por nós; as fontes estão acima.</p>'
		. '<p><a href="' . esc_url( home_url( '/sobre/' ) ) . '">Sobre o projeto <span aria-hidden="true">→</span></a></p></aside>';
	// 0.29.1: primeiro os guias que o texto cita (são os mais ligados ao assunto), depois os da mesma etapa (0.30.0), depois o resto.
	$rel = array();
	foreach ( tpv_guias() as $g ) {
		if ( $g->ID !== $p->ID && false !== strpos( $p->post_content, '/como-estudar/' . $g->post_name . '/' ) ) {
			$rel[] = $g;
		}
	}
	foreach ( array( true, false ) as $mesma ) {
		foreach ( tpv_guias() as $g ) {
			$ge = tpv_etapa( $g );
			$ok = ! $mesma || ( $e && $ge && $ge[0] === $e[0] );
			if ( $ok && $g->ID !== $p->ID && ! in_array( $g, $rel, true ) ) {
				$rel[] = $g;
			}
		}
	}
	$cont = '';
	foreach ( array_slice( $rel, 0, 3 ) as $g ) {
		$cont .= tpv_card_guia( $g, 0, true );
	}
	$fim = $autor . ( $cont ? '<section class="tpv-relacionados alignwide"><h2 class="tpv-secao">Continue lendo</h2><ul class="tpv-grade tpv-grade--3">' . $cont . '</ul>'
		. '<p class="tpv-mais"><a href="' . esc_url( home_url( '/como-estudar/' ) ) . '">Ver todos os guias de como estudar <span aria-hidden="true">→</span></a></p></section>' : '' );

	// 0.70.0: cartão do app na lateral (desktop): quem lê um guia de método quer o plano pronto.
	$lat = tpa_lateral( array(
		'secao'  => 'como_estudar',
		'titulo' => 'Monte seu plano no app',
		'itens'  => array( 'Plano pelo edital do seu concurso', 'O Estudo inteligente marca as revisões', 'Experimente gratuitamente' ),
		'url'    => tpv_app_url(),
		'botao'  => 'Montar meu plano',
	) );
	return '<!--tpv-guia-->' . $lat . $sum . $html . $fim;
}, 30 );

add_filter( 'pre_render_block', function ( $pre, $block ) {
	if ( 'core/post-content' === ( $block['blockName'] ?? '' ) ) {
		$GLOBALS['tpv_no_corpo'] = true;
	}
	return $pre;
}, 10, 2 );
add_filter( 'render_block_core/post-content', function ( $html ) {
	$GLOBALS['tpv_no_corpo'] = false;
	return $html;
} );

/* 0.15.0: capa do guia. O título do tema vira um painel com trilha, título, resumo e autor. */
function tpv_capa_arte( $slug ) {
	$a = array(
		'provas-e-bancas'           => '<rect x="38" y="14" width="124" height="132" rx="10"/><path d="M58 40h40M58 66h40M58 92h40M58 118h40"/><circle cx="118" cy="40" r="8"/><circle cx="144" cy="40" r="8" class="c"/><circle cx="118" cy="66" r="8" class="c"/><circle cx="144" cy="66" r="8"/><circle cx="118" cy="92" r="8" class="c"/><circle cx="144" cy="92" r="8"/><circle cx="118" cy="118" r="8"/><circle cx="144" cy="118" r="8" class="c"/>',
		'lei-seca-e-jurisprudencia' => '<path d="M100 30c-18-10-44-12-66-6v108c22-6 48-4 66 6 18-10 44-12 66-6V24c-22-6-48-4-66 6z"/><path d="M100 30v108"/><path d="M48 50h36M48 66h36M48 82h28M116 50h36M116 66h36M116 82h28" class="f"/><path d="M116 100h36" class="c2"/>',
		'memoria-e-organizacao'     => '<rect x="26" y="52" width="92" height="64" rx="8" transform="rotate(-8 72 84)"/><rect x="46" y="44" width="92" height="64" rx="8" transform="rotate(4 92 76)"/><rect x="66" y="38" width="92" height="64" rx="8" class="b"/><path d="M80 86l14 8 22-26" class="c2"/><path d="M30 146c30-4 60-22 80-46s40-36 64-40" class="f"/>',
	);
	$d = $a[ $slug ] ?? $a['memoria-e-organizacao'];
	return '<svg class="tpv-capa__arte" viewBox="0 0 200 160" aria-hidden="true" focusable="false">' . $d . '</svg>';
}

add_filter( 'render_block_core/post-title', function ( $html, $block ) {
	static $feito = false;
	if ( $feito || ! tpv_eh_guia() || ! empty( $block['attrs']['isLink'] ) || get_the_ID() !== get_queried_object_id() ) {
		return $html;
	}
	$feito = true;
	$p     = get_post( get_queried_object_id() );
	$c     = tpv_cat( $p );
	$e     = tpv_etapa( $p );
	$lede  = (string) get_post_meta( $p->ID, 'rank_math_description', true );
	$lede  = '' !== $lede ? $lede : $p->post_excerpt;
	$nome  = get_the_author_meta( 'display_name', $p->post_author );
	$ini   = '';
	foreach ( array_slice( preg_split( '/\s+/', trim( $nome ) ), 0, 2 ) as $w ) {
		$ini .= mb_substr( $w, 0, 1 );
	}
	$hub   = home_url( '/como-estudar/' );
	return '<header class="tpv-capa tpv-capa--' . esc_attr( $c ? $c->slug : 'geral' ) . '">'
		. '<div class="tpv-capa__texto">'
		. '<nav class="tpv-capa__trilha" aria-label="Você está em"><a href="' . esc_url( $hub ) . '">Como estudar</a>'
		. ( $e ? '<span aria-hidden="true">/</span><a href="' . esc_url( $hub . '#' . $e[0] ) . '">' . esc_html( $e[1] ) . '</a>' : '' ) . '</nav>'
		. '<h1 class="wp-block-post-title tpv-capa__titulo">' . esc_html( get_the_title( $p ) ) . '</h1>'
		. ( '' !== $lede ? '<p class="tpv-capa__lede">' . esc_html( $lede ) . '</p>' : '' )
		. '<div class="tpv-capa__meta"><span class="tpv-capa__avatar" aria-hidden="true">' . esc_html( mb_strtoupper( $ini ) ) . '</span>'
		. '<span><a class="tpv-capa__autor" href="' . esc_url( home_url( '/sobre/' ) ) . '">' . esc_html( $nome ) . '</a>'
		. '<span class="tpv-capa__dados">' . esc_html( tpv_minutos( $p ) . ' min de leitura' ) . ' · Atualizado em <time datetime="' . esc_attr( get_the_modified_date( 'Y-m-d', $p ) ) . '">' . esc_html( get_the_modified_date( 'd/m/Y', $p ) ) . '</time></span></span></div>'
		. '</div>' . tpv_capa_arte( $c ? $c->slug : '' ) . '</header>';
}, 10, 2 );

/*
 * 0.29.1: nos guias, o modelo do tema repetia "Mais posts" (lista com data, incluindo o próprio guia) e a navegação
 * anterior/próximo por data, logo abaixo do "Continue lendo". Os dois saem só nos guias.
 */
add_filter( 'render_block_core/group', function ( $html ) {
	if ( ! tpv_eh_guia() ) {
		return $html;
	}
	if ( false !== strpos( $html, 'wp-block-query' ) && false !== stripos( $html, 'Mais posts' ) && false === strpos( $html, 'wp-block-post-content' ) ) {
		return '';
	}
	if ( false !== strpos( $html, 'wp-block-post-navigation-link' ) && false === strpos( $html, 'wp-block-post-content' ) ) {
		return '';
	}
	return $html;
} );

add_filter( 'body_class', function ( $c ) {
	if ( tpv_eh_guia() ) {
		$c[] = 'tpv-guia';
	}
	if ( tpv_eh_hub() ) {
		$c[] = 'tpv-hub';
	}
	return $c;
} );

add_action( 'wp_enqueue_scripts', function () {
	$conteudo = is_singular() ? (string) get_post_field( 'post_content', get_queried_object_id() ) : '';
	if ( tpv_eh_guia() || is_category() || has_shortcode( $conteudo, 'tp_como_estudar' ) ) {
		tpv_assets();
	}
	if ( has_shortcode( $conteudo, 'tp_como_estudar' ) ) { // 0.19.0: assinatura (tpi-byline) no topo do método
		wp_enqueue_style( 'tp-informativos', TPI_URL . 'assets/tpi.css', array(), TPI_VERSION );
	}
}, 12 );

/* 0.14.3: item "Como estudar" no menu do cabeçalho (parte de modelo "header" salva no editor do site).
   Roda uma vez; no celular fica oculto (tp-nav-hide) para não estourar a largura, mas o link segue no HTML. */
add_action( 'init', function () {
	if ( get_option( 'tpv_menu_v1' ) ) { return; }
	$partes = get_posts( array( 'post_type' => 'wp_template_part', 'post_status' => 'any', 'numberposts' => 20, 'suppress_filters' => true ) );
	$ancora = '<a href="/cadernos/" class="tp-nav-link">Cadernos</a>';
	$novo   = '<a href="/como-estudar/" class="tp-nav-link tp-nav-hide" style="white-space:nowrap">Como estudar</a>';
	$feito  = false;
	foreach ( $partes as $p ) {
		$c = $p->post_content;
		if ( false === strpos( $c, $ancora ) || false !== strpos( $c, 'href="/como-estudar/"' ) ) { continue; }
		// Direto no banco: wp_update_post sem usuário logado passaria pelo kses e tiraria o <style> do cabeçalho.
		global $wpdb;
		$wpdb->update( $wpdb->posts, array( 'post_content' => str_replace( $ancora, $ancora . $novo, $c ) ), array( 'ID' => $p->ID ) );
		clean_post_cache( $p->ID );
		$feito = true;
	}
	update_option( 'tpv_menu_v1', $feito ? 'inserido' : 'nao-achou', false );
}, 60 );

/* 0.22.2: menu sem "Perguntas" (âncora da home, sem uso nas outras páginas) e "Como funciona" levando à página do
   método completo (/estudo-inteligente/), pedido do Jonatan em 22/11. Mesma técnica do tpv_menu_v1: roda uma vez. */
add_action( 'init', function () {
	if ( get_option( 'tpv_menu_v2' ) ) { return; }
	$partes = get_posts( array( 'post_type' => 'wp_template_part', 'post_status' => 'any', 'numberposts' => 20, 'suppress_filters' => true ) );
	$feito  = false;
	foreach ( $partes as $p ) {
		$c = $p->post_content;
		if ( false === strpos( $c, 'tp-nav-link' ) ) { continue; }
		$n = preg_replace( '#<a href="/\#perguntas"[^>]*>[^<]*</a>#', '', $c );
		$n = str_replace( 'href="/#como-funciona"', 'href="/estudo-inteligente/"', $n );
		if ( $n === $c ) { continue; }
		global $wpdb; // direto no banco, como no v1 (o kses tiraria o <style> do cabeçalho)
		$wpdb->update( $wpdb->posts, array( 'post_content' => $n ), array( 'ID' => $p->ID ) );
		clean_post_cache( $p->ID );
		$feito = true;
	}
	update_option( 'tpv_menu_v2', $feito ? 'trocado' : 'nao-achou', false );
}, 61 );

/* 0.15.0: imagem destacada dos guias (como-estudar/capas/<slug>.png, gerada por ferramentas/capas-como-estudar.js).
   Vira og:image no Rank Math e imagem do Article. Troca a imagem quando o arquivo muda (hash em tpv_capa_hash). */
add_action( 'init', function () {
	$dir = plugin_dir_path( TPI_ARQUIVO ) . 'como-estudar/capas/';
	$arq = glob( $dir . '*.png' );
	if ( ! $arq ) {
		return;
	}
	$assin = md5( implode( '|', array_map( 'md5_file', $arq ) ) );
	if ( get_option( 'tpv_capas_sig' ) === $assin || get_transient( 'tpv_capas_lock' ) ) {
		return;
	}
	set_transient( 'tpv_capas_lock', 1, 120 );
	require_once ABSPATH . 'wp-admin/includes/image.php';
	foreach ( $arq as $f ) {
		$slug = basename( $f, '.png' );
		$p    = get_page_by_path( $slug, OBJECT, 'post' );
		$hash = md5_file( $f );
		if ( ! $p || get_post_meta( $p->ID, 'tpv_capa_hash', true ) === $hash ) {
			continue;
		}
		$up = wp_upload_bits( 'capa-' . $slug . '.png', null, file_get_contents( $f ) );
		if ( ! empty( $up['error'] ) ) {
			continue;
		}
		$id = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => get_the_title( $p ), 'post_status' => 'inherit' ), $up['file'], $p->ID );
		if ( is_wp_error( $id ) || ! $id ) {
			continue;
		}
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $up['file'] ) );
		update_post_meta( $id, '_wp_attachment_image_alt', 'Capa do guia: ' . get_the_title( $p ) );
		$velho = (int) get_post_thumbnail_id( $p->ID );
		set_post_thumbnail( $p->ID, $id );
		update_post_meta( $p->ID, 'tpv_capa_hash', $hash );
		if ( $velho && $velho !== $id && get_post_meta( $velho, '_wp_attachment_image_alt', true ) && 0 === strpos( (string) get_post_meta( $velho, '_wp_attachment_image_alt', true ), 'Capa do guia:' ) ) {
			wp_delete_attachment( $velho, true );
		}
	}
	update_option( 'tpv_capas_sig', $assin, false );
	delete_transient( 'tpv_capas_lock' );
}, 70 );

/* 0.15.1: no guia a capa já faz o papel da imagem destacada; não imprimir a figura do tema (evita baixar 1200px escondidos). */
add_filter( 'render_block_core/post-featured-image', function ( $html ) {
	return ( tpv_eh_guia() && get_the_ID() === get_queried_object_id() ) ? '' : $html;
} );

/* ---------------------------------------------------------------------------
 * 0.30.1: hero único no hub /como-estudar/
 * ------------------------------------------------------------------------- */
function tpv_eh_hub() {
	if ( ! is_page() ) {
		return false;
	}
	$c = (string) get_post_field( 'post_content', get_queried_object_id() );
	return has_shortcode( $c, 'tp_como_estudar' ) || has_shortcode( $c, 'tp_concursos' ) || has_shortcode( $c, 'tp_concursos_area' ); // 0.31.0: /concursos/ também; 23/12/2026: páginas de área
}
// O título do tema sai: o H1 é impresso dentro do hero.
add_filter( 'render_block_core/post-title', function ( $html, $block ) {
	if ( ! tpv_eh_hub() || ! empty( $block['attrs']['isLink'] ) || get_the_ID() !== get_queried_object_id() ) {
		return $html;
	}
	return '';
}, 10, 2 );
// A introdução (parágrafo antes do shortcode, editável no painel) vira o texto do hero.
add_filter( 'the_content', function ( $html ) {
	global $tpv_no_corpo;
	if ( empty( $tpv_no_corpo ) || ! tpv_eh_hub() || false === strpos( $html, '<!--tpv-lede-->' ) ) {
		return $html;
	}
	$i    = strpos( $html, '<div class="tpv alignwide">' );
	$lede = false === $i ? '' : trim( wp_strip_all_tags( substr( $html, 0, $i ) ) );
	$html = false === $i ? $html : substr( $html, $i );
	return str_replace( '<!--tpv-lede-->', '' !== $lede ? '<p class="tpv-hero__lede">' . esc_html( $lede ) . '</p>' : '', $html );
}, 99 );

/*
 * 0.46.0 (SEO, 04/12/2026): o title de /sobre/ saía "Sobre o Tchau Pobreza - Tchau Pobreza" (marca repetida) e o Google
 * trocou o título do sitelink pelo texto do menu ("InformativosCadernos Estudar"). Title próprio, sem repetir a marca.
 * Roda uma vez; depois disso vale o que estiver no painel.
 */
add_action( 'init', function () {
	if ( get_option( 'tpv_sobre_title_v1' ) ) {
		return;
	}
	$p = get_page_by_path( 'sobre' );
	if ( $p ) {
		update_post_meta( $p->ID, 'rank_math_title', 'Sobre o Tchau Pobreza: quem faz e como funciona' );
	}
	update_option( 'tpv_sobre_title_v1', $p ? 'feito' : 'sem-pagina', false );
}, 63 );

/*
 * 29/12/2026: /imprensa/ não recebia link de nenhuma página (só do llms.txt). A página /sobre/ é editada no painel, então o
 * link entra na hora de montar, logo abaixo do título "Para imprensa e parceiros". Se o painel já tiver o link, ou se o
 * título mudar, nada é acrescentado.
 */
function tpv_sobre_imprensa( $html ) {
	if ( false !== strpos( $html, '/imprensa/' ) ) {
		return $html;
	}
	$link = '<p>Foto, logo, dados do Raio-X do Cebraspe e sugestões de pauta estão na página de <a href="/imprensa/">material para imprensa</a>.</p>';
	$novo = preg_replace( '~<h2\b[^>]*>\s*Para imprensa e parceiros\s*</h2>~u', '$0' . $link, $html, 1 );
	return null === $novo ? $html : $novo;
}
add_filter( 'the_content', function ( $html ) {
	if ( ! is_page( 'sobre' ) || ! in_the_loop() || ! is_main_query() || get_the_ID() !== get_queried_object_id() ) {
		return $html;
	}
	return tpv_sobre_imprensa( $html );
}, 20 );
