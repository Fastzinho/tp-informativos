<?php
// Teste do link automático para artigos comentados (includes/links-artigos.php), fora do WordPress.
// Uso: php ferramentas/links/testa-links.php   (na raiz do repo). Casos fixos + contagem nos cadernos.
// Banco de provas do linker fora do WordPress: stubs mínimos + mapas montados dos JSON da lei seca.
define('ABSPATH','/'); define('DAY_IN_SECONDS',86400);
$R = dirname( __DIR__, 2 );
function get_option($k){return 'x';} function get_transient($k){return false;} function set_transient(...$a){}
function esc_url($u){return htmlspecialchars($u,ENT_QUOTES);} function esc_html($s){return htmlspecialchars($s,ENT_QUOTES);}
function wp_strip_all_tags($s){return strip_tags($s);} function sanitize_title($s){return trim(preg_replace('/[^a-z0-9]+/','-',strtolower($s)),'-');}
function tpl_ancora($r){return sanitize_title(str_replace('º','',$r));}
$GLOBALS['LEIS']=[]; $GLOBALS['COM']=[];
foreach (glob("$R/lei-seca/*.json") as $f) { $d=json_decode(file_get_contents($f),true);
  $GLOBALS['LEIS'][$d['id_app']] = $d;
  foreach ($d['artigos'] as $a) if (!empty($a['resumo']) && empty($a['revisao_pendente']))
    $GLOBALS['COM'][$a['unit']] = ['u'=>"https://x/lei-seca/{$d['slug']}/{$a['slug']}/", 'r'=>$a['rotulo']]; }
function tpl_por_unit(){return $GLOBALS['COM'];}
function get_posts($a){ $o=[]; foreach($GLOBALS['LEIS'] as $id=>$d){$p=new stdClass; $p->ID=$id; $o[]=$p;} return $o; }
function tpl_dados($id){ $d=$GLOBALS['LEIS'][$id]; unset($d['artigos']); return $d; }
function get_permalink($p){ return 'https://x/lei-seca/'.$GLOBALS['LEIS'][$p->ID]['slug'].'/'; }
require "$R/includes/links-artigos.php";
// casos fixos
$casos = [
 ['O art. 121 do CP e o art. 5º, LXIII, da CF.', [], 2],
 ['Ver art. 157, I, da Constituição do Amazonas.', [], 0],
 ['Art. 186 do Código Civil de 1916 não; art. 186 do Código Civil sim.', [], 1],
 ['O art. 121 cuida do homicídio; de novo o art. 121.', ['n2848-1940-art-121'], 1],
 ['O art. 121 da Lei 8.112 é outro.', ['n2848-1940-art-121'], 0],
 ['<h3>Art. 121 do CP</h3><div class="tpc-ce"><p>art. 121 do CP</p></div><p>art. 121 do CP</p>', [], 1],
 ['art. 1.228 do CC e art. 121-A do CP e art. 5º da CF/88', [], 3],
 ['art. 5º da CF/67', [], 0],
 ['art. 121 do CPP', [], 0],
];
$ok=true;
foreach ($casos as [$h,$d,$esp]) { $c=tpla_ctx($d); $r=tpla_linkar($h,$c); if($c['n']!==$esp){$ok=false; echo "FALHOU ($c[n]!=$esp): $r\n";} }
echo $ok ? "casos fixos ok\n" : ""; if(!$ok) exit(1);
echo tpla_leia(['ref'=>'art. 13 do CP','norma'=>'n2848-1940','artigos'=>['Art. 13.']]),"\n";
echo tpla_leia(['ref'=>'arts. 1.228 a 1.230 do CC','norma'=>'n10406-2002','artigos'=>['Art. 1.228.','Art. 1.229.']]),"\n";
// cadernos inteiros (campos de texto, como o card monta)
$tot=0;$temas=0;$com=0;$t0=microtime(true);$ex=[];$porcad=[];
foreach (glob("$R/cadernos/*.json") as $f) { $j=json_decode(file_get_contents($f),true);
  foreach ($j['temas'] as $t) { $temas++;
    $h='<header><p class="tpc-kicker">'.esc_html($t['base']??'').'</p><h2>'.esc_html($t['titulo']??'').'</h2></header>';
    $h.='<div class="tpc-30s"><p>'.($t['resumo']??'').'</p></div>';
    foreach (['detalhes','aprofundamento','esquema','blocos','secoes','topicos'] as $k) if(isset($t[$k])) $h.='<section>'.implode(' ', array_map(fn($x)=>is_string($x)?"<p>$x</p>":'<p>'.implode(' ',array_filter(array_map(fn($y)=>is_string($y)?$y:'',(array)$x))).'</p>', (array)$t[$k])).'</section>';
    if(!empty($t['pegadinha']['afirmacao'])) $h.='<div class="tpc-ce"><p>'.$t['pegadinha']['afirmacao'].'</p></div>';
    $c=tpla_ctx($t['dispositivos']??[]); $r=tpla_linkar($h,$c); $tot+=$c['n']; if($c['n'])$com++;
    $porcad[$j['slug']]=($porcad[$j['slug']]??0)+$c['n'];
    if(preg_match_all('/<a class="tpl-cita"[^>]*>(.*?)<\/a>/u',$r,$mm)) foreach($mm[1] as $x) if(count($ex)<40 && mt_rand(0,30)==0) $ex[]=$x;
  } }
printf("cadernos: %d temas, %d com link, %d links, %.2fs\n",$temas,$com,$tot,microtime(true)-$t0);
arsort($porcad); print_r(array_slice($porcad,0,8)); echo implode(' | ',$ex),"\n";
// 17/12/2026: âncora do dispositivo citado (tpla_frag) e o mesmo esquema no texto da lei (tpl_disp_id).
$fr = [
 ['art. 121, § 2º, IV, do CP', '#d-p2-i4'], ['art. 5º, LXIII, da CF', '#d-i63'], ['art. 121 do CP', ''],
 ['art. 157, § 2º-A, I, do CP', '#d-p2a-i1'], ['art. 121, caput, do CP', '#d-caput'], ['art. 14, parágrafo único, do CP', '#d-pu'],
 ['art. 121, § 2º, VII, a), do CP', '#d-p2-i7-a'], ['art. 5º, XLVI-A, da CF', '#d-i46a'], ['art. 155, §§ 1º e 4º, do CP', '#d-p1'],
 ['art. 5º, inciso XI, da CF', '#d-i11'], ['art. 121 do CC', ''], ['art. 1.228, § 1º, do CC', '#d-p1'],
];
foreach ($fr as [$t,$esp]) { $r=tpla_frag($t); if($r!==$esp){$ok=false; echo "FRAG FALHOU: $t => $r (esperado $esp)\n";} }
if(!$ok) exit(1);
echo "âncoras dos links ok\n";
