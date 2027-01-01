<?php
/**
 * Menu do cabeçalho (0.41.0, pedido do Jonatan em 03/12/2026).
 *
 * O cabeçalho é a parte de modelo "header" salva no banco. Em vez de editar o banco de novo (tpv_menu_v1/v2,
 * tpl_menu_v1/v2), o <nav class="tp-nav"> e o <style> logo depois dele são trocados na hora de montar a página.
 * Assim o menu fica versionado aqui e volta ao que está no banco se este arquivo sair.
 *
 * - "Estudar" leva a /estudar/ (0.41.1, 03/12/2026): é a página do app que entra no Google; ?tp_app=1 é bloqueado no robots.txt
 *   e não passa sinal de link. O app é o mesmo.
 * - "Concursos" (/concursos/) é o primeiro item: é a porta de entrada dos planos (regra de 01/12).
 * - Os itens somem por prioridade conforme a tela encolhe e vão para o botão "Menu" (details/summary: abre por
 *   teclado e leitor de tela sem JS). Nenhum item fica inalcançável no celular, como acontecia com Lei seca,
 *   Como estudar e Como funciona.
 * - Corrige a rolagem lateral entre 721 e 1023 px (o menu antigo passava da largura da tela).
 * - Fonte dos itens em 15 px em todas as larguras.
 * - O seletor "Lei seca" abre ao passar o mouse (22/12/2026, pedido do Jonatan); toque e teclado continuam no clique.
 * - Seletores em botão dividido (28/12/2026, Jonatan: "o botão de lei seca não funciona"): o nome leva ao hub e a seta
 *   abre a lista. Antes o nome era o próprio <summary>, então o clique nunca navegava (Concursos, Informativos, Lei seca).
 */

defined( 'ABSPATH' ) || exit;

function tpi_menu_itens() {
	// [ endereço, rótulo, prioridade ] — prioridade 1 nunca some; 2, 3 e 4 vão para o "Menu" nessa ordem.
	return array(
		// 23/12/2026 (Jonatan escolheu no cartão): "Concursos" vira seletor por área. Só Policiais tem página própria;
		// as outras áreas levam ao trecho delas no hub. A lista acompanha tpcon_areas() (includes/concursos.php).
		array( '/concursos/', 'Concursos', 1, array(
			array( '/concursos/', 'Todos os concursos' ),
			array( '/concursos/policiais/', 'Policiais' ),
			array( '/concursos/#tribunais', 'Tribunais e MP' ),
			array( '/concursos/#carreiras-juridicas', 'Carreiras jurídicas' ),
			array( '/concursos/#medicina', 'Medicina' ),
		) ),
		// 27/12/2026 (pedido do Jonatan): "Informativos" vira seletor com os hubs de tribunal, que miram "informativo stj"
		// e "informativo stf" e só tinham link no rodapé e no corpo das páginas. As URLs são as mesmas (nada de página nova).
		// 30/12/2026 (OK do Jonatan): o seletor vira "Jurisprudência", porque o Jurisprudência em Teses não é informativo, e abre
		// com "Visão geral" (/informativos/, que ganhou o bloco das Teses). Sem hub novo: os endereços não mudam.
		array( '/informativos/', 'Jurisprudência', 2, array(
			array( '/informativos/', 'Visão geral' ),
			array( '/informativos/stj/', 'Informativo STJ' ),
			array( '/informativos/stf/', 'Informativo STF' ),
			array( '/informativos/stj/jurisprudencia-em-teses/', 'Jurisprudência em Teses' ),
		) ),
		array( '/cadernos/', 'Cadernos', 2 ),
		// 0.7x (21/12/2026, pedido do Jonatan): "Lei seca" vira seletor expansível com as Novidades legislativas.
		// 31/12/2026 (Jonatan: "Leis comentadas" levava a todas as leis): "Todas as leis" abre o hub e "Leis comentadas"
		// vai direto ao bloco delas no mesmo hub (âncora, sem URL nova disputando a busca com /lei-seca/). No celular, o
		// 1º item vira o próprio "Lei seca" e os demais entram recuados, então "Leis comentadas" passa a aparecer lá também.
		array( '/lei-seca/', 'Lei seca', 3, array(
			array( '/lei-seca/', 'Todas as leis' ),
			array( '/lei-seca/#leis-comentadas', 'Leis comentadas' ),
			array( '/lei-seca/novidades-legislativas/', 'Novidades legislativas' ),
		) ),
		array( '/como-estudar/', 'Como estudar', 3 ),
		array( '/estudo-inteligente/', 'Como funciona', 4 ),
		// 01/01/2027 (Jonatan): plano pago no ar. Abaixo de 1200 px não cabe na barra sem tirar outro item: vai para o "Menu".
		array( '/planos/', 'Planos', 4 ),
	);
}

function tpi_menu_html() {
	$seta  = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';
	$barra = '';
	$mais  = '';
	$chev  = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>';
	foreach ( tpi_menu_itens() as $i ) {
		list( $url, $rotulo, $prio ) = $i;
		$subs   = isset( $i[3] ) ? $i[3] : array();
		$secao  = in_array( $url, array( '/estudo-inteligente/', '/planos/' ), true ) ? '' : ' data-secao="1"';
		if ( $subs ) {
			// Seletor expansível (details/summary: abre por teclado e leitor de tela sem JS).
			$lista = '';
			foreach ( $subs as $s ) {
				$lista .= '<a href="' . esc_attr( $s[0] ) . '" class="tp-nav-link">' . esc_html( $s[1] ) . '</a>';
			}
			// 28/12/2026: botão dividido. O nome é link para o hub (antes era o <summary> e o clique só abria a lista);
			// a seta ao lado é o <summary> que abre e fecha a lista. No toque e no teclado são duas ações distintas.
			$barra .= '<div class="tp-nav-grupo tp-n' . $prio . '"><a href="' . esc_attr( $url ) . '" class="tp-nav-link tp-nav-rotulo"' . $secao . '>' . esc_html( $rotulo ) . '</a>'
				. '<details><summary aria-label="' . esc_attr( 'Abrir a lista de ' . $rotulo ) . '">' . $chev . '</summary><div class="tp-nav-painel tp-nav-painel--esq">' . $lista . "</div></details></div>\n";
			foreach ( $subs as $k => $s ) {
				$mais .= '<a href="' . esc_attr( $s[0] ) . '" class="tp-nav-link tp-m' . $prio . ( $k ? ' tp-nav-sub' : '' ) . '"' . $secao . '>' . esc_html( $k ? $s[1] : $rotulo ) . "</a>\n";
			}
			continue;
		}
		$barra .= '<a href="' . esc_attr( $url ) . '" class="tp-nav-link tp-n' . $prio . '"' . $secao . '>' . esc_html( $rotulo ) . "</a>\n"; // 0.46.0: espaço entre os links (o Google juntava "InformativosCadernos" no título do sitelink); no flex, não muda o layout
		if ( $prio > 1 ) {
			$mais .= '<a href="' . esc_attr( $url ) . '" class="tp-nav-link tp-m' . $prio . '"' . $secao . '>' . esc_html( $rotulo ) . "</a>\n";
		}
	}
	$menu = '<details class="tp-nav-mais"><summary><span>Menu</span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg></summary>'
		. '<div class="tp-nav-painel">' . $mais . '</div></details>';
	$js = '<script>(function(){var ds=document.querySelectorAll(".tp-nav details");if(!ds.length)return;'
		. 'document.addEventListener("click",function(e){ds.forEach(function(d){if(d.open&&!d.contains(e.target))d.open=false})});'
		. 'document.addEventListener("keydown",function(e){if(e.key!=="Escape")return;ds.forEach(function(d){if(d.open){d.open=false;d.querySelector("summary").focus()}})});'
		// Seletor com o mouse (22/12/2026): abre ao passar por cima e fecha 300 ms depois de sair. Toque e teclado seguem no clique.
		// O clique do mouse não alterna: senão o 1º clique fecharia o que o hover acabou de abrir.
		// O hover vale para o grupo inteiro (nome + seta); o clique no nome segue o link.
		. 'document.querySelectorAll(".tp-nav-grupo").forEach(function(g){var t,p="",d=g.querySelector("details"),s=d.querySelector("summary");'
		. 'g.addEventListener("pointerenter",function(e){if(e.pointerType!=="mouse")return;clearTimeout(t);d.open=true});'
		. 'g.addEventListener("pointerleave",function(e){if(e.pointerType!=="mouse")return;t=setTimeout(function(){if(!d.querySelector(":focus-visible"))d.open=false},300)});'
		. 's.addEventListener("pointerdown",function(e){p=e.pointerType});'
		. 's.addEventListener("click",function(e){if(e.detail&&p==="mouse"){e.preventDefault();clearTimeout(t);d.open=true}})})})();</script>';
	return '<nav class="tp-nav" aria-label="Principal" data-tpi="1">' . $barra . $menu
		. "\n" . '<a href="/estudar/" class="tp-nav-cta">Estudar' . $seta . '</a></nav>' . tpi_menu_css() . $js;
}

function tpi_menu_css() {
	return '<style>'
		. 'header.wp-block-template-part{border-bottom:1px solid #e2e8e1;background:#fff}'
		. '.tp-nav{display:flex;align-items:center;gap:4px;font-family:Manrope,system-ui,sans-serif}'
		. '.tp-nav-link,.tp-nav-mais summary,.tp-nav-grupo summary{font-size:15px;font-weight:600;letter-spacing:-.1px;color:#4c5d55;text-decoration:none;padding:10px 12px;border-radius:10px;white-space:nowrap;transition:color .15s,background .15s}'
		. '.tp-nav-link:hover,.tp-nav-mais summary:hover,.tp-nav-mais[open] summary,.tp-nav-grupo summary:hover,.tp-nav-grupo [open] summary{color:#2c5748;background:#edf3ed}'
		. '.tp-nav-link[aria-current]{color:#2c5748;box-shadow:inset 0 -2px 0 #b9955b}'
		. '.tp-nav-mais{position:relative;display:none}'
		. '.tp-nav-mais summary{display:flex;align-items:center;gap:6px;cursor:pointer;list-style:none;user-select:none}'
		. '.tp-nav-mais summary::-webkit-details-marker{display:none}'
		. '.tp-nav-mais summary svg{width:18px;height:18px;fill:none;stroke:currentColor;stroke-width:2.2;stroke-linecap:round}'
		. '.tp-nav-painel{position:absolute;right:0;top:calc(100% + 8px);z-index:50;min-width:220px;display:flex;flex-direction:column;padding:6px;background:#fff;border:1px solid #e2e8e1;border-radius:14px;box-shadow:0 18px 40px -18px #263c3555}'
		. '.tp-nav-painel .tp-nav-link{padding:12px 14px;box-shadow:none}'
		. '.tp-nav-painel .tp-nav-link[aria-current]{background:#edf3ed}'
		. '.tp-m1,.tp-m2,.tp-m3,.tp-m4{display:none}' // tp-m1: seletor de prioridade 1 (Concursos) nunca sai da barra
		// Grupo = nome (link) + seta (summary). O painel se posiciona pelo grupo, não pelo details.
		. '.tp-nav-grupo{position:relative;display:flex;align-items:center}'
		. '.tp-nav-grupo .tp-nav-rotulo{padding-right:2px;border-radius:10px 0 0 10px}'
		. '.tp-nav-grupo summary{display:flex;align-items:center;justify-content:center;padding:12px 9px 12px 3px;border-radius:0 10px 10px 0;cursor:pointer;list-style:none;user-select:none}'
		. '.tp-nav-grupo:hover .tp-nav-rotulo,.tp-nav-grupo:has([open]) .tp-nav-rotulo{color:#2c5748;background:#edf3ed}'
		. '.tp-nav-grupo:hover summary{color:#2c5748;background:#edf3ed}'
		. '.tp-nav-grupo summary::-webkit-details-marker{display:none}'
		. '.tp-nav-grupo summary svg{width:16px;height:16px;fill:none;stroke:currentColor;stroke-width:2.2;stroke-linecap:round;stroke-linejoin:round;transition:transform .15s}'
		. '.tp-nav-grupo [open] summary svg{transform:rotate(180deg)}'
		. '.tp-nav-painel--esq{right:auto;left:0}'
		// Ponte invisível no vão de 8 px entre o rótulo e o painel, para o menu não fechar no caminho do mouse.
		. '.tp-nav-grupo .tp-nav-painel::before{content:"";position:absolute;left:0;right:0;top:-9px;height:9px}'
		. '.tp-nav-painel .tp-nav-sub{padding-left:28px;font-weight:500}'
		. '.tp-nav-cta{display:inline-flex;align-items:center;gap:8px;margin-left:6px;font-size:15px;font-weight:700;letter-spacing:-.1px;color:#fff;background:#2c5748;text-decoration:none;padding:11px 18px 11px 20px;border-radius:12px;box-shadow:0 6px 16px -8px #2c574899;white-space:nowrap;transition:background .15s,transform .15s}'
		. '.tp-nav-cta:hover{background:#1f4135;transform:translateY(-1px)}'
		. '.tp-nav-cta svg{width:17px;height:17px;fill:none;stroke:currentColor;stroke-width:2.2;stroke-linecap:round;stroke-linejoin:round;transition:transform .15s}'
		. '.tp-nav-cta:hover svg{transform:translateX(2px)}'
		. '.tp-nav a:focus-visible,.tp-nav details summary:focus-visible{outline:3px solid #b9955b;outline-offset:3px}'
		// Prioridade 4 (Como funciona e Planos) vai para o Menu.
		. '@media (max-width:1199px){.tp-n4{display:none}.tp-m4{display:block}.tp-nav-mais{display:block}}'
		// Prioridade 3 (Lei seca, Como estudar).
		. '@media (max-width:1023px){.tp-n3{display:none}.tp-m3{display:block}}'
		// Celular: só Concursos, Menu e Estudar.
		. '@media (max-width:767px){.tp-n2{display:none}.tp-m2{display:block}.tp-nav{gap:0;position:relative}.tp-nav-mais{position:static}.tp-nav-painel{max-width:calc(100vw - 24px)}.tp-nav-link,.tp-nav-mais summary{padding:10px 9px}.tp-nav-cta{margin-left:4px;padding:10px 14px}.tp-nav-cta svg{display:none}}'
		. '@media (max-width:480px){header.wp-block-template-part .has-global-padding{padding-left:16px;padding-right:16px}header .tp-logo{gap:6px}header .tp-logo-name>span{font-size:12px}header .tp-logo-name strong{font-size:18px}.tp-nav-mais summary span{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}.tp-nav-mais summary{padding:10px}}'
		. '@media (max-width:400px){header .tp-logo-mark{display:none}}'
		. '@media (max-width:359px){header.wp-block-template-part .has-global-padding{padding-left:12px;padding-right:12px}.tp-nav-link{padding:10px 6px}.tp-nav-cta{padding:9px 11px}header .tp-logo-name strong{font-size:17px}}'
		. '@media (prefers-reduced-motion:reduce){.tp-nav *{transition:none}}'
		. '</style>';
}

/* Troca o menu salvo no banco (nav + o <style> logo depois dele) pelo menu daqui. Só mexe no bloco que tem o nav. */
add_filter( 'render_block', function ( $html, $block ) {
	if ( is_admin() || false === strpos( $html, '<nav class="tp-nav"' ) || false !== strpos( $html, 'data-tpi="1"' ) ) {
		return $html;
	}
	$novo = preg_replace( '#<nav class="tp-nav"[^>]*>.*?</nav>\s*(<style>header\.wp-block-template-part.*?</style>)?#s', tpi_menu_html(), $html, 1 );
	return is_string( $novo ) ? $novo : $html;
}, 20, 2 );
