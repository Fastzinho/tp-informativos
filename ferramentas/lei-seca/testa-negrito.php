<?php
/**
 * Renderiza todos os blocos de todas as leis comentadas (lei-seca/*.json) e das leis novas com o código da página
 * (tpl_bloco em includes/lei-seca.php) e reprova se sobrar "**" no HTML: negrito cru na tela.
 * Origem: 30/12/2026, print do art. 9º da LIA ("preço **superior**" dentro da tabela).
 * Uso: php ferramentas/lei-seca/testa-negrito.php
 */
define( 'ABSPATH', __DIR__ );
function add_action() {}
function add_filter() {}
function add_shortcode() {}
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $t ) { return esc_html( $t ); }
function sanitize_title( $t ) { return strtolower( preg_replace( '/[^a-z0-9]+/i', '-', (string) $t ) ); }
require dirname( __DIR__, 2 ) . '/includes/lei-seca.php';

// Teste fixo: cada tipo de bloco que recebe texto livre.
$amostra = array(
	array( 'tipo' => 'secao', 'titulo' => 'x', 'partes' => array( 'a **b** c', array( 'colunas' => array( 'A **x**', 'B' ), 'linhas' => array( array( 'I **1**', 'preço **superior**' ) ) ) ) ),
	array( 'tipo' => 'tabela', 'colunas' => array( '**c**' ), 'linhas' => array( array( '**l**', '**m**' ) ) ),
	array( 'tipo' => 'nao_confunda', 'colunas' => array( 'a' ), 'linhas' => array( array( '**l**', '**m**' ) ) ),
	array( 'tipo' => 'memorizar', 'itens' => array( array( 'texto' => 'Registro **antes**' ) ) ),
	array( 'tipo' => 'pegadinha', 'texto' => 'Não é **obrigatório**' ),
	array( 'tipo' => 'exemplo', 'texto' => 'Imagine **Ana**' ),
	array( 'tipo' => 'texto', 'titulo' => 't', 'texto' => 'um **dois**' ),
	array( 'tipo' => 'contexto', 'texto' => 'Abre **aqui**' ),
);
$falhas = 0;
foreach ( $amostra as $b ) {
	$h = tpl_bloco( $b );
	if ( false !== strpos( $h, '**' ) || false === strpos( $h, '<strong>' ) ) {
		fwrite( STDERR, "ERRO amostra {$b['tipo']}: negrito não convertido: $h\n" );
		$falhas++;
	}
}

// Varredura: todo bloco publicado.
$raiz  = dirname( __DIR__, 2 );
$total = 0;
foreach ( array_merge( glob( "$raiz/lei-seca/*.json" ), glob( "$raiz/leis-novas/*.json" ) ?: array() ) as $arq ) {
	$d = json_decode( file_get_contents( $arq ), true );
	if ( ! is_array( $d ) ) {
		continue;
	}
	$grupos = array();
	foreach ( (array) ( $d['artigos'] ?? array() ) as $a ) {
		$grupos[ $a['rotulo'] ?? '?' ] = (array) ( $a['blocos'] ?? array() );
	}
	$c = (array) ( $d['comentada'] ?? array() );
	$grupos['abertura'] = (array) ( $c['abertura'] ?? array() );
	$grupos['fecho']    = (array) ( $c['fecho'] ?? array() );
	if ( isset( $d['blocos'] ) ) {
		$grupos['página'] = (array) $d['blocos'];
	}
	foreach ( $grupos as $rot => $blocos ) {
		foreach ( $blocos as $b ) {
			if ( ! is_array( $b ) ) {
				continue;
			}
			$total++;
			$h = tpl_bloco( $b );
			if ( false !== strpos( $h, '**' ) ) {
				fwrite( STDERR, 'ERRO ' . basename( $arq ) . " $rot (" . ( $b['tipo'] ?? '?' ) . '): "**" na página. Feche o negrito em par (**x**) ou confira tpl_md_inline' . "\n" );
				$falhas++;
			}
		}
	}
}
echo "negrito: $total blocos renderizados, $falhas erro(s)\n";
exit( $falhas ? 1 : 0 );
