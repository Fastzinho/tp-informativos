<?php
/**
 * Sitemaps sem páginas vazias, para todos os tipos com página fora do Google.
 *
 * 29/12/2026 (lei seca) e 01/01/2027 (cadernos): o Rank Math calcula quantas páginas o sitemap de um tipo tem pelo
 * total de posts publicados e só depois tira os não indexáveis no filtro rank_math/sitemap/entry de cada módulo.
 * Quando a maior parte dos posts fica fora do Google, as últimas páginas saem vazias e dão 404, mas continuam
 * listadas no índice (lei_seca-sitemap12/13 em 29/12; caderno-sitemap8/9 em 01/01/2027, achados pelo monitor de SEO).
 * Aqui os não indexáveis saem da própria consulta, na contagem e na listagem. O filtro entry de cada módulo fica como
 * rede de segurança.
 *
 * Cada módulo registra o seu tipo no filtro tpi_sitemap_indexavel: tipo => array( função que diz se o post vai ao
 * Google, opção da assinatura da sincronização ). A lista dos fora é guardada por assinatura (muda quando um JSON
 * do módulo muda) e por um dia, porque algumas regras dependem de dados que não estão no JSON (cobertura do plano
 * nos concursos). Tipo novo com página noindex: registre aqui, senão o problema volta quando passar de 200 posts.
 */

function tpi_sitemap_regras() {
	$r = apply_filters( 'tpi_sitemap_indexavel', array() );
	return is_array( $r ) ? $r : array();
}

function tpi_sitemap_ids_fora( $tipo ) {
	$regras = tpi_sitemap_regras();
	if ( empty( $regras[ $tipo ] ) || ! is_callable( $regras[ $tipo ][0] ) ) {
		return array();
	}
	list( $teste, $opcao ) = $regras[ $tipo ];
	$chave = 'tpi_sitemap_fora_' . $tipo . '_' . substr( md5( (string) get_option( $opcao ) . TPI_VERSION ), 0, 12 );
	$ids   = get_transient( $chave );
	if ( is_array( $ids ) ) {
		return $ids;
	}
	$ids   = array();
	$todos = get_posts( array( 'post_type' => $tipo, 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids', 'no_found_rows' => true, 'suppress_filters' => true ) );
	foreach ( $todos as $id ) {
		if ( ! call_user_func( $teste, $id ) ) {
			$ids[] = (int) $id;
		}
	}
	set_transient( $chave, $ids, DAY_IN_SECONDS );
	return $ids;
}

function tpi_sitemap_where( $where, $tipo ) {
	$tipo = is_array( $tipo ) ? reset( $tipo ) : $tipo;
	if ( ! is_string( $tipo ) || ! isset( tpi_sitemap_regras()[ $tipo ] ) ) {
		return $where;
	}
	$ids = array_filter( array_map( 'intval', tpi_sitemap_ids_fora( $tipo ) ) );
	return $ids ? $where . ' AND p.ID NOT IN (' . implode( ',', $ids ) . ')' : $where;
}
add_filter( 'rank_math/sitemap/post_count/where', 'tpi_sitemap_where', 10, 2 );
add_filter( 'rank_math/sitemap/get_posts/where', 'tpi_sitemap_where', 10, 2 );

add_filter( 'tpi_sitemap_indexavel', function ( $r ) {
	$r['lei_seca'] = array( 'tpl_indexavel', 'tpl_sync_assinatura' );
	$r['caderno']  = array( 'tpc_vai_ao_google', 'tpc_sync_assinatura' );
	$r['lei_nova'] = array( 'tpn_indexavel', 'tpn_sync_assinatura' );
	$r['tese_jt']  = array( 'tpt_indexavel', 'tpt_sync_assinatura' );
	$r['concurso'] = array( 'tpcon_indexavel', 'tpcon_sync_assinatura' );
	return $r;
} );
