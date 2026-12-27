<?php
/**
 * Hubs de tribunal mais completos (0.76.0, pedido do Jonatan em 27/12/2026).
 *
 * /informativos/stj/ e /informativos/stf/ miram "informativo stj" (12,1 mil/mês) e "informativo stf" (8,1 mil/mês,
 * Ubersuggest 02/12/2026) e eram quase só listas (~1.100 palavras, sem texto próprio). Mesmas URLs, nada de página nova.
 * Tudo sai dos julgados já publicados, sem trabalho manual nem rotina de IA:
 *
 * 1. Abertura curta no topo: última edição (número, data, julgados) e a próxima pelo calendário. O índice de números
 *    continua logo depois (Jonatan, 09/12: "precisa rolar demais pra chegar nos quadrados"), por isso a abertura é curta.
 * 2. "Teses vinculantes recentes": julgados com recurso repetitivo / tema de relevância (STJ) ou repercussão geral (STF),
 *    lidos do campo processo pela mesma regra do selo (tpi_vinculante). O título NÃO diz "o que mais cai": o dado é o
 *    rito do julgamento, não a cobrança em prova.
 * 3. "Por matéria": ramos do Direito com a contagem DESTE tribunal, levando à busca filtrada (tribunal + ramo; a busca é
 *    noindex, então não disputa nada no Google), e convite para as questões no app.
 * 4. Texto-guia no fim, próprio de cada tribunal. Não repete o guia do hub geral (/informativos/), que mira os dois juntos.
 *
 * Cache: transient de 12 h por tribunal, limpo quando um informativo é salvo.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const TPI_HUBT_TESES = 8;

/* Julgados publicados do tribunal: id => [ ramo principal (nome, slug), vinculante ]. Cache de 12 h. */
function tpi_hubt_dados( $trib ) {
	$chave = 'tpi_hubt_' . strtolower( $trib );
	$d     = get_transient( $chave );
	if ( is_array( $d ) ) {
		return $d;
	}
	$ids = get_posts(
		array(
			'post_type'      => 'informativo',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'meta_query'     => array(
				array( 'key' => 'tp_tipo', 'value' => 'julgado' ),
				array( 'key' => 'tp_tribunal', 'value' => $trib ),
			),
		)
	);
	update_object_term_cache( $ids, 'informativo' ); // uma consulta para todos, e não uma por julgado
	update_meta_cache( 'post', $ids );
	$ramos = array();
	$teses = array();
	foreach ( $ids as $id ) {
		$r = function_exists( 'tpi_ramo_principal' ) ? tpi_ramo_principal( $id ) : null;
		if ( $r ) {
			if ( ! isset( $ramos[ $r->slug ] ) ) {
				$ramos[ $r->slug ] = array( 'nome' => $r->name, 'n' => 0 );
			}
			$ramos[ $r->slug ]['n']++;
		}
		if ( tpi_vinculante( $id ) ) {
			// Ordem pela data de divulgação da edição, não pela do post: as edições retroativas foram publicadas depois.
			$ed           = wp_get_post_parent_id( $id );
			$teses[ $id ] = (string) ( $ed ? tpi_meta( $ed, 'tp_data_publicacao' ) : '' );
		}
	}
	arsort( $teses, SORT_STRING );
	$teses = array_slice( array_keys( $teses ), 0, TPI_HUBT_TESES );
	uasort( $ramos, function ( $a, $b ) {
		return $b['n'] <=> $a['n'] ?: strcmp( $a['nome'], $b['nome'] );
	} );
	$d = array( 'total' => count( $ids ), 'ramos' => $ramos, 'teses' => $teses );
	set_transient( $chave, $d, 12 * HOUR_IN_SECONDS );
	return $d;
}

add_action( 'save_post_informativo', function () {
	delete_transient( 'tpi_hubt_stj' );
	delete_transient( 'tpi_hubt_stf' );
} );

/* "Tema 1.370" a partir do campo processo; vazio se não houver número. */
function tpi_hubt_tema( $id ) {
	$proc = (string) tpi_meta( $id, 'tp_processo' );
	// Formatos reais: "(Tema 1.218 RG)", "(Tema Repetitivo 1.362)", "(Tema de Relevância 1.495)".
	return preg_match( '/\bTema(?:\s+(?:de\s+Relev[âa]ncia|Repetitivo))?\s*(?:n[º°o.]*\s*)?(\d[\d.]*\d|\d)/iu', $proc, $m ) ? 'Tema ' . $m[1] : '';
}

/* 1. Abertura: o que é a página, a última edição e a próxima. */
function tpi_hubt_abertura( $trib ) {
	$nome = 'STJ' === $trib ? 'Superior Tribunal de Justiça' : 'Supremo Tribunal Federal';
	$d    = tpi_hubt_dados( $trib );
	$h    = '<div class="tpi-hubt-abertura">';
	$h   .= '<p>Todas as edições do Informativo ' . $trib . ' (' . $nome . ') comentadas para concursos'
		. ( $d['total'] >= 50 ? ', com ' . number_format_i18n( $d['total'] ) . ' julgados explicados' : '' )
		. '. Cada julgado traz a tese, o comentário, questões no estilo FGV e Cebraspe e flashcards.</p>';
	$ult   = tpi_ultimo_periodico( $trib );
	$fatos = array();
	$lista = '';
	if ( $ult ) {
		$filhos = get_posts( array( 'post_type' => 'informativo', 'post_status' => 'publish', 'post_parent' => $ult->ID, 'posts_per_page' => 100, 'orderby' => 'menu_order date', 'order' => 'ASC', 'no_found_rows' => true ) );
		$n      = count( $filhos );
		// 27/12/2026 (Jonatan escolheu, a partir de um brief): todas as teses da última edição à vista no topo, sem empurrar
		// os quadrados para baixo (pedido de 09/12). <details> fechado: o texto já vem no HTML e o Google lê.
		if ( $n ) {
			$itens = '';
			foreach ( $filhos as $f ) {
				$r      = function_exists( 'tpi_ramo_principal' ) ? tpi_ramo_principal( $f ) : null;
				$itens .= '<li><a href="' . esc_url( get_permalink( $f ) ) . '">' . esc_html( get_the_title( $f ) ) . '</a>' . ( $r ? ' <span class="tpi-hubt-meta">' . esc_html( $r->name ) . '</span>' : '' ) . '</li>';
			}
			$lista = '<details class="tpi-hubt-ultima"><summary>Ver as ' . $n . ' teses do Informativo ' . esc_html( tpi_meta( $ult->ID, 'tp_numero' ) ) . '</summary><ul>' . $itens . '</ul></details>';
		}
		$data  = tpi_meta( $ult->ID, 'tp_data_publicacao' );
		$fatos[] = '<strong>Último:</strong> <a href="' . esc_url( get_permalink( $ult ) ) . '">Informativo ' . esc_html( tpi_meta( $ult->ID, 'tp_numero' ) ) . '</a>'
			. ( $data ? ', divulgado em ' . esc_html( tpi_data_br( $data ) ) : '' ) . ( $n ? ', ' . $n . ' julgados' : '' );
	}
	foreach ( tpi_calendario_pendentes( $trib ) as $c ) {
		$fatos[] = '<strong>Próximo:</strong> Informativo ' . (int) $c['numero'] . ', ' . ( ! empty( $c['estimada'] ) ? 'data estimada ' : 'previsto para ' ) . esc_html( tpi_data_br( $c['data'] ) );
		break;
	}
	if ( $fatos ) {
		$h .= '<p class="tpi-hubt-fatos">' . implode( ' <span aria-hidden="true">·</span> ', $fatos ) . '</p>';
	}
	return $h . $lista . '</div>';
}

/* 2. Teses vinculantes recentes. */
function tpi_hubt_teses( $trib ) {
	$d = tpi_hubt_dados( $trib );
	if ( count( $d['teses'] ) < 3 ) {
		return '';
	}
	$rito = 'STJ' === $trib ? 'recursos repetitivos (e temas de relevância)' : 'repercussão geral';
	$h    = '<section class="tpi-hubt-teses" aria-labelledby="tpi-hubt-teses-titulo"><h2 id="tpi-hubt-teses-titulo">Teses vinculantes recentes do ' . $trib . '</h2>';
	$h   .= '<p>Julgados em ' . $rito . ': a tese vale para todos os processos com a mesma questão, e juízes e tribunais devem segui-la. Os mais novos primeiro.</p><ul>';
	foreach ( $d['teses'] as $id ) {
		$tema = tpi_hubt_tema( $id );
		$ed   = wp_get_post_parent_id( $id );
		$info = array_filter( array( tpi_vinculante( $id ) . ( $tema ? ', ' . $tema : '' ), $ed ? 'Informativo ' . tpi_meta( $ed, 'tp_numero' ) : '' ) );
		$h   .= '<li><a href="' . esc_url( get_permalink( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a>'
			. ( $info ? ' <span class="tpi-hubt-meta">' . esc_html( implode( ' · ', $info ) ) . '</span>' : '' ) . '</li>';
	}
	return $h . '</ul></section>';
}

/* 3. Por matéria (busca filtrada por tribunal e ramo) + convite para as questões no app. */
function tpi_hubt_materias( $trib ) {
	$d = tpi_hubt_dados( $trib );
	if ( ! $d['ramos'] ) {
		return '';
	}
	$hub = home_url( '/informativos/' );
	$h   = '<section class="tpi-ramos tpi-hubt-materias" aria-labelledby="tpi-hubt-mat-titulo"><h2 id="tpi-hubt-mat-titulo">Informativo ' . $trib . ' por matéria</h2><ul>';
	foreach ( $d['ramos'] as $slug => $r ) {
		$url = add_query_arg( array( 'tribunal' => strtolower( $trib ), 'ramo' => $slug ), $hub );
		$h  .= '<li><a href="' . esc_url( $url ) . '">' . esc_html( $r['nome'] ) . ' <span class="tpi-ramos__n">' . (int) $r['n'] . '</span></a></li>';
	}
	$h .= '</ul></section>';
	// Convite fora da <section class="tpi-ramos">: lá dentro o estilo dos botões de matéria (.tpi-ramos a, fundo branco)
	// pintava o botão de branco sobre branco (texto só aparecia no hover, visto pelo Jonatan em 27/12/2026).
	// Mesma porta do botão "Estudar" do menu (?tp_app=1 é bloqueado no robots.txt).
	// local "hub": separa no Analytics o convite do hub dos convites dos julgados.
	$attr = function_exists( 'tpa_attr' ) ? tpa_attr( 'informativo', 'hub' ) : '';
	$h   .= '<div class="tpi-app-cta tpi-hubt-app"><p class="tpi-app-cta__titulo">Treine a jurisprudência do ' . $trib . ' com questões</p>'
		. '<p>No app você resolve as questões de jurisprudência do ' . $trib . ', com a correção na hora e o seu desempenho guardado.</p>'
		. '<p><a class="tpi-btn" href="' . esc_url( home_url( '/estudar/' ) ) . '" rel="nofollow"' . $attr . '>Experimente gratuitamente</a></p></div>';
	return $h;
}

/* 4. Texto-guia próprio do tribunal, no fim da página. */
function tpi_hubt_guia( $trib ) {
	$u = function ( $p ) {
		return esc_url( home_url( $p ) );
	};
	$h = '<section class="tpi-hub tpi-hub-guia" aria-labelledby="tpi-hubt-guia-titulo">';
	if ( 'STJ' === $trib ) {
		$h .= '<h2 id="tpi-hubt-guia-titulo">O que é o Informativo STJ</h2>';
		$h .= '<p>O Informativo de Jurisprudência do STJ é o boletim em que o Superior Tribunal de Justiça resume as teses mais relevantes julgadas pelas Turmas, pelas Seções e pela Corte Especial. Como o STJ dá a última palavra sobre a lei federal, é nele que aparecem as decisões de Direito Penal e Processual Penal, Civil, Processo Civil, Administrativo, Tributário, Consumidor e Previdenciário que as bancas mais transformam em questão.</p>';
		$h .= '<p>Além das edições numeradas, o tribunal publica Edições Extraordinárias nos meses de recesso (janeiro e julho). As datas seguem o calendário oficial do STJ, que está na tabela de próximas datas desta página. Os julgados em recurso repetitivo (com número de Tema) obrigam juízes e tribunais e merecem atenção dobrada.</p>';
	} else {
		$h .= '<h2 id="tpi-hubt-guia-titulo">O que é o Informativo STF</h2>';
		$h .= '<p>O Informativo STF é o boletim em que o Supremo Tribunal Federal resume as decisões mais relevantes do Plenário e das Turmas. Como o STF guarda a Constituição, é nele que aparecem os julgados de Direito Constitucional, os limites dos direitos fundamentais, a repartição de competências entre União, estados e municípios e o controle de constitucionalidade das leis.</p>';
		$h .= '<p>As teses de repercussão geral (com número de Tema) valem para todos os processos com a mesma questão, e as decisões em ação direta (ADI, ADC, ADPF) têm efeito para todos. As datas seguem o calendário que o próprio tribunal divulga, que está na tabela de próximas datas desta página.</p>';
	}
	$outro = 'STJ' === $trib ? 'STF' : 'STJ';
	$h .= '<h2>Como estudar o Informativo ' . $trib . ' para concurso</h2>';
	$h .= '<p>Comece pela tese em destaque de cada julgado e só depois leia o comentário. Resolva as questões logo em seguida e guarde a tese num flashcard. Para fixar, ligue o julgado ao artigo de lei que ele interpreta, na <a href="' . $u( '/lei-seca/' ) . '">lei seca comentada</a>, e à teoria do assunto, nos <a href="' . $u( '/cadernos/' ) . '">cadernos por disciplina</a>. O passo a passo completo está no guia <a href="' . $u( '/como-estudar/como-estudar-jurisprudencia/' ) . '">como estudar jurisprudência</a>.</p>';
	$h .= '<p>Veja também o <a href="' . $u( '/informativos/' . strtolower( $outro ) . '/' ) . '">Informativo ' . $outro . ' comentado</a> e a <a href="' . $u( '/informativos/' ) . '">busca nos informativos do STJ e do STF</a> por tema, processo ou ramo.</p>';
	return $h . '</section>';
}
