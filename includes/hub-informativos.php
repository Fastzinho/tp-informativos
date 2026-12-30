<?php
/**
 * Texto-guia do hub /informativos/ (0.58.0, pedido de 09/12/2026).
 *
 * O hub é uma Página comum do WP (texto salvo no banco, com [tp_buscador], [tp_ultimos] e [tp_calendario]) e tinha
 * ~190 palavras de texto próprio. Este bloco vai depois das listas, no fim da página, e explica o que são os
 * informativos do STJ e do STF, como usá-los no estudo e para onde seguir. Fica no código (e não no banco) para
 * ser versionado e revisado como o resto do conteúdo.
 *
 * Regras de SEO: o hub mira "informativos STJ e STF" (os dois juntos). "Informativo STJ" e "informativo STF",
 * separados, são das páginas de tribunal (/informativos/stj/ e /informativos/stf/): aqui elas recebem links com
 * essa âncora, uma vez cada, e o texto não disputa a busca delas. O guia "como estudar jurisprudência" tem página
 * própria em /como-estudar/; aqui só um parágrafo e o link, sem repetir o guia.
 * Só na página sem busca (a busca é noindex e mostra resultados no lugar).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* Quantos julgados comentados estão publicados (cache de 12 h). */
function tpi_hub_total_julgados() {
	$n = get_transient( 'tpi_hub_total_julgados' );
	if ( false === $n ) {
		global $wpdb;
		$n = (int) $wpdb->get_var(
			"SELECT COUNT(1) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
			 WHERE p.post_type = 'informativo' AND p.post_status = 'publish' AND m.meta_key = 'tp_tipo' AND m.meta_value = 'julgado'"
		);
		set_transient( 'tpi_hub_total_julgados', $n, 12 * HOUR_IN_SECONDS );
	}
	return (int) $n;
}

function tpi_hub_guia_html() {
	$u     = function ( $p ) {
		return esc_url( home_url( $p ) );
	};
	$total = tpi_hub_total_julgados();
	$conta = $total >= 100 ? ' Já são ' . number_format_i18n( $total ) . ' julgados comentados no site.' : '';

	$h  = '<section class="tpi-hub alignwide tpi-hub-guia" aria-labelledby="tpi-guia-titulo">';
	$h .= '<h2 id="tpi-guia-titulo">O que são os informativos do STJ e do STF</h2>';
	$h .= '<p>Os informativos de jurisprudência são boletins que o Superior Tribunal de Justiça e o Supremo Tribunal Federal publicam com o resumo das decisões mais relevantes de cada período: a tese firmada, o caso e o processo de origem. Os dois tribunais avisam que o informativo não é repositório oficial de jurisprudência, porque o que vale é o acórdão; mesmo assim, ele é a forma mais rápida de acompanhar o que mudou, e as bancas tiram dele boa parte das questões de jurisprudência.</p>';
	$h .= '<p>O <a href="' . $u( '/informativos/stj/' ) . '">Informativo STJ comentado</a> reúne a interpretação da lei federal: Direito Penal e Processual Penal, Civil, Processo Civil, Administrativo, Tributário, Consumidor e outras matérias. O <a href="' . $u( '/informativos/stf/' ) . '">Informativo STF comentado</a> traz a palavra final sobre a Constituição, com as ações de controle de constitucionalidade e os temas de repercussão geral. Cada página de tribunal mostra a edição mais recente e todas as anteriores.' . $conta . '</p>';

	$h .= function_exists( 'tpt_bloco_hub_informativos' ) ? tpt_bloco_hub_informativos() : '';

	$h .= '<h2>O que cada julgado comentado traz</h2>';
	$h .= '<ul>';
	$h .= '<li><strong>A tese em uma frase</strong>, com o tribunal, o órgão julgador, o número do processo e a data, e o link para a fonte oficial.</li>';
	$h .= '<li><strong>O comentário</strong>: o caso, a regra aplicada, por que o tribunal decidiu assim, o que muda na prática e quando a tese não se aplica.</li>';
	$h .= '<li><strong>Como cai na prova</strong>: questões no estilo Cebraspe e FGV, com gabarito comentado.</li>';
	$h .= '<li><strong>Flashcards</strong> prontos para revisar no Anki, e a opção de marcar o julgado como lido.</li>';
	$h .= '<li><strong>Situação da tese</strong>: a data da última conferência e, se o entendimento foi superado ou revisto, um aviso no topo.</li>';
	$h .= '</ul>';
	$h .= '<p>Cada edição tem duas leituras: o <strong>Comentado</strong>, com o estudo completo, e o <strong>Resumo</strong>, para revisar rápido ou imprimir. Para estudar um assunto, use a busca acima ou a lista por ramo do Direito.</p>';

	$h .= '<h2>Como usar os informativos no estudo para concurso</h2>';
	$h .= '<p>Leia o informativo da semana, faça as questões do julgado e guarde a tese num flashcard; depois, volte a ela pela <a href="' . $u( '/como-estudar/revisao-espacada/' ) . '">revisão espaçada</a>. A tese faz mais sentido ao lado do artigo de lei que ela interpreta e da teoria do assunto: por isso os julgados levam à <a href="' . $u( '/lei-seca/' ) . '">lei seca comentada</a> e aos <a href="' . $u( '/cadernos/' ) . '">resumos por disciplina</a>. O passo a passo completo está no guia <a href="' . $u( '/como-estudar/como-estudar-jurisprudencia/' ) . '">como estudar jurisprudência para concurso</a>.</p>';
	$h .= '</section>';
	return $h;
}

add_filter( 'the_content', function ( $content ) {
	if ( ! is_page( 'informativos' ) || ! in_the_loop() || ! is_main_query() || get_the_ID() !== get_queried_object_id() ) {
		return $content;
	}
	if ( function_exists( 'tpi_busca_ativa' ) && tpi_busca_ativa() ) {
		return $content;
	}
	return $content . tpi_hub_guia_html();
}, 30 );
