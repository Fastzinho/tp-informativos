<?php
// Teste do link automático para normas novas comentadas (includes/links-normas.php), fora do WordPress.
// Uso: php ferramentas/links/testa-normas.php   (na raiz do repo). Casos fixos + contagem nos cadernos.
define('ABSPATH','/'); define('DAY_IN_SECONDS',86400);
$R = dirname( __DIR__, 2 );
function get_option($k){return 'x';} function get_transient($k){return false;} function set_transient(...$a){}
function esc_url($u){return htmlspecialchars($u,ENT_QUOTES);}
$GLOBALS['N']=[];
foreach (glob("$R/leis-novas/*.json") as $f) { $d=json_decode(file_get_contents($f),true); $GLOBALS['N'][$d['slug']]=$d; }
function get_posts($a){ $o=[]; foreach($GLOBALS['N'] as $s=>$d){$p=new stdClass; $p->ID=$s; $o[]=$p;} return $o; }
function tpn_dados($id){ return $GLOBALS['N'][$id]; }
function tpn_indexavel($id){ $d=$GLOBALS['N'][$id]; return !empty($d['blocos']) && empty($d['lei_seca']) && !(isset($d['indexar']) && false===$d['indexar']); }
function tpn_url_comentada($p){ return "https://x/lei-seca/{$p->ID}/comentada/"; }
require "$R/includes/links-normas.php";
$casos = [
 ['Prazo de 12 meses (Lei 15.438/2026) e de novo a Lei 15.438/2026.', 1],
 ['Desde a Lei nº 15.353/2026 a presunção é absoluta; a Lei 15.438/2026 mudou o prazo.', 2],
 ['A Lei 15.280/2025 não tem página comentada.', 0],
 ['<h3>Lei 15.438/2026</h3><div class="tpc-ce"><p>Lei 15.438/2026</p></div><p>Lei 15.438/2026</p>', 1],
 ['<a href="/x">Lei 15.438/2026</a>', 0],
 ['A Lei 115.438/2026 não existe.', 0],
 ['A Medida Provisória nº 1.405/2026, de 03/12/2026 (<a href="https://www.planalto.gov.br/x">texto oficial no Planalto</a>), criou cargos.', 1],
];
$ok=true;
foreach ($casos as [$h,$esp]) { $r=tpln_linkar($h); $n=substr_count($r,'class="tpl-cita tpln"'); if($n!==$esp){$ok=false; echo "FALHOU ($n!=$esp): $r\n";} }
echo $ok ? "casos fixos ok\n" : ""; if(!$ok) exit(1);
$tot=0;
foreach (glob("$R/cadernos/*.json") as $f) { $j=json_decode(file_get_contents($f),true);
  foreach ($j['temas'] as $t) { $r=tpln_linkar('<div class="tpc-30s"><p>'.($t['resumo']??'').'</p></div>');
    if(preg_match_all('/<a class="tpl-cita tpln" href="([^"]*)">(.*?)<\/a>/u',$r,$mm)) foreach($mm[1] as $k=>$u){ $tot++; echo "$j[slug]#$t[slug]: {$mm[2][$k]} -> $u\n"; } } }
echo "links nos resumos: $tot\n";
// 29/12/2026: páginas de concurso (situação do próximo concurso) e página de área ("Como escolher").
$tc=0;
foreach (array_merge(glob("$R/concursos/*.json"),glob("$R/concursos/areas/*.json")) as $f) { $j=json_decode(file_get_contents($f),true);
  $h=(string)($j['escolher']??''); foreach ($j['proximo']['itens']??[] as $it) $h.='<li><b>'.$it[0].':</b> '.$it[1].'</li>';
  if(preg_match_all('/<a class="tpl-cita tpln" href="([^"]*)">(.*?)<\/a>/u',tpln_linkar($h),$mm)) foreach($mm[1] as $k=>$u){ $tc++; echo basename($f,'.json').": {$mm[2][$k]} -> $u\n"; } }
echo "links nos concursos: $tc\n";
