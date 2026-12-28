#!/usr/bin/env node
/* Regras de grifo e anotação do site (assets/tplg.js) contra os mesmos casos do app
   (tests/law-marks.test.ts e tests/law-note.test.ts do repositório do app). Uso: node ferramentas/lei-seca/testa-grifos.js */
const assert = require('node:assert/strict');
const path = require('node:path');
const T = require(path.join(__dirname, '../../assets/tplg.js'));
const { anchor, addMarks, sanitizeMarks, pieces, rangesToMarks, trimRange, removeMark, recolorMark, copyMark, UNDERLINE } = T;
{

const lines=['Art. 121. Matar alguém:','Pena - reclusão, de seis a vinte anos.'];
// Seleção vira destaque sem os espaços das pontas.
assert.deepEqual(trimRange(lines[0],9,17),{s:10,e:17,q:'Matar a'});
const m=rangesToMarks(lines,[{l:1,s:7,e:15}],1);
assert.equal(m.length,1);assert.equal(m[0].q,'reclusão');assert.equal(m[0].c,1);
// Seleção em duas linhas: mesmo id nas duas partes.
const two=rangesToMarks(lines,[{l:0,s:10,e:23},{l:1,s:0,e:6}],0);
assert.equal(two.length,2);assert.equal(two[0].i,two[1].i);

// Ancoragem: texto igual fica no lugar.
let r=anchor(m,lines);assert.equal(r.placed.length,1);assert.equal(r.lost.length,0);assert.ok(!r.placed[0].moved);
// Redação mudou: o trecho é reencontrado em outra posição.
const novo=['Art. 121. Matar alguém:','Pena - reclusão, de doze a trinta anos.'];
r=anchor([{i:'a',l:1,s:25,e:30,q:'vinte',c:0},{i:'b',l:1,s:7,e:15,q:'reclusão',c:0}],novo);
assert.equal(r.lost.length,1);assert.equal(r.lost[0].q,'vinte');assert.equal(r.placed[0].q,'reclusão');
// Dispositivo trocou de linha (novo parágrafo inserido antes).
r=anchor([{i:'c',l:1,s:7,e:15,q:'reclusão',c:2}],['Art. 121. Matar alguém:','§ 1º Novo.','Pena - reclusão, de seis a vinte anos.']);
assert.equal(r.placed[0].l,2);assert.equal(r.placed[0].s,7);assert.ok(r.placed[0].moved);

// Destaque novo sobre um antigo: o antigo é cortado, não duplicado.
const base=[{i:'x',l:0,s:0,e:20,q:'Art. 121. Matar algu',c:0}];
const after=addMarks(base,[{i:'y',l:0,s:5,e:9,q:'121.',c:2}]);
assert.equal(after.length,3);
assert.deepEqual(after.map(x=>[x.s,x.e,x.c]),[[0,5,0],[5,9,2],[9,20,0]]);
assert.equal(after[0].q,'Art. ');assert.equal(after[2].q,' Matar algu');
assert.equal(removeMark(after,'y').length,2);
assert.equal(recolorMark(after,'y',1).find(x=>x.i==='y').c,1);

// Pedaços para desenhar um texto que começa no meio da linha.
assert.deepEqual(pieces('Matar alguém:',10,[{i:'m',l:0,s:10,e:15,q:'Matar',c:0}]).map(p=>[p.t,!!p.m]),[['Matar',true],[' alguém:',false]]);
assert.deepEqual(pieces('abc',0,[]).map(p=>p.t),['abc']);

// Validação descarta lixo e limita a quantidade.
assert.deepEqual(sanitizeMarks([{i:'ok',l:0,s:1,e:2,q:'x',c:0},{i:'bad',l:0,s:3,e:2,q:'x',c:0},{i:'c9',l:0,s:0,e:1,q:'x',c:9},null,'x']).map(x=>x.i),['ok']);
assert.equal(sanitizeMarks(Array.from({length:99},(_,k)=>({i:'m'+k,l:0,s:0,e:1,q:'x',c:0}))).length,60);
assert.deepEqual(sanitizeMarks('nada'),[]);

// Sublinhado é outra camada: sublinhar dentro de um grifo não corta o grifo.
{
 const g=[{i:'g',l:1,s:0,e:15,q:'Pena - reclusão',c:0}];
 const both=addMarks(g,[{i:'u',l:1,s:7,e:15,q:'reclusão',c:UNDERLINE}]);
 assert.equal(both.length,2);assert.deepEqual(both.find(x=>x.i==='g'),g[0]);
 // Um sublinhado novo corta o sublinhado antigo, não o grifo.
 const u2=addMarks(both,[{i:'v',l:1,s:0,e:4,q:'Pena',c:UNDERLINE}]);
 assert.equal(u2.filter(x=>x.c===UNDERLINE).length,2);assert.equal(u2.filter(x=>x.c===0).length,1);
 // Pedaços trazem grifo e sublinhado juntos.
 const ps=pieces(lines[1],0,both);
 assert.deepEqual(ps.map(p=>[p.t,p.m?.i||'',p.u?.i||'']),[['Pena - ','g',''],['reclusão','g','u'],[', de seis a vinte anos.','','']]);
 // Sublinhar o grifo inteiro com um toque, e passar o sublinhado para grifo.
 const cp=copyMark(g,'g',UNDERLINE);assert.equal(cp.length,2);assert.ok(cp.some(x=>x.c===UNDERLINE&&x.q==='Pena - reclusão'&&x.i!=='g'));
 const rc=recolorMark([{i:'u',l:1,s:7,e:15,q:'reclusão',c:UNDERLINE},{i:'h',l:1,s:0,e:9,q:'Pena - re',c:1}],'u',2);
 assert.deepEqual(rc.map(x=>[x.i,x.s,x.e,x.c]),[['h',0,7,1],['u',7,15,2]]);
 // Gravação aceita o sublinhado e o vermelho (4, desde 28/12/2026, igual ao app) e recusa estilo desconhecido.
 assert.deepEqual(sanitizeMarks([{i:'u',l:0,s:0,e:1,q:'x',c:UNDERLINE},{i:'z',l:0,s:0,e:1,q:'x',c:4},{i:'w',l:0,s:0,e:1,q:'x',c:5}]).map(x=>x.i),['u','z']);
}

}
{
const { splitNote, quoteOf, findLine, placeNote, replaceSeg, splitSeg, coversLine, joinSeg } = T;

const lines=['Art. 105. Compete ao Superior Tribunal de Justiça:','I - processar e julgar, originariamente:','a) nos crimes comuns, os Governadores;','e) o litígio entre Estado estrangeiro ou organismo internacional e a União, o Estado, o Distrito Federal ou o Território;','II - julgar, em recurso ordinário:'];
const note='Lembrar do STF.\n«e) o litígio entre Estado estrangeiro ou organismo internacional e a União, o Estado, o Distrito Federal ou o Território;» Se for CONTRA município, é STJ!\ncontinua aqui\n«nos crimes comuns» governador';
assert.deepEqual(splitNote(note),['Lembrar do STF.','«e) o litígio entre Estado estrangeiro ou organismo internacional e a União, o Estado, o Distrito Federal ou o Território;» Se for CONTRA município, é STJ!\ncontinua aqui','«nos crimes comuns» governador']);
assert.equal(quoteOf('«abc» x'),'abc');assert.equal(quoteOf('sem citação'),'');
const p=placeNote(note,lines);
assert.deepEqual(p.map(s=>s.line),[-1,3,2]);
// Espaços e quebras diferentes não atrapalham; seleção que atravessa dispositivos vale onde começa.
assert.equal(findLine('processar  e julgar,\noriginariamente: a) nos crimes comuns, os Governadores; e) o litígio entre',lines),1);
assert.equal(findLine('texto que não existe',lines),-1);
// Editar um trecho preserva os outros; vazio apaga; -1 acrescenta.
assert.equal(replaceSeg(note,2,''),'Lembrar do STF.\n«e) o litígio entre Estado estrangeiro ou organismo internacional e a União, o Estado, o Distrito Federal ou o Território;» Se for CONTRA município, é STJ!\ncontinua aqui');
assert.equal(replaceSeg('a',-1,'«b» c'),'a\n«b» c');
assert.equal(replaceSeg('',-1,'«b» c'),'«b» c');
assert.equal(replaceSeg('a\n«b» c',0,'x'),'x\n«b» c');
assert.deepEqual(splitSeg('«abc»  comentário\nlinha 2'),{quote:'abc',rest:'comentário\nlinha 2'});
assert.deepEqual(splitSeg('sem citação'),{quote:'',rest:'sem citação'});
// Citação = alínea inteira: repete o que está em cima. Trecho curto de um inciso longo: não repete.
assert.equal(coversLine('e) o litígio entre Estado estrangeiro ou organismo internacional e a União, o Estado, o Distrito Federal ou o Território;',lines[3]),true);
assert.equal(coversLine('Distrito Federal',lines[3]),false);
assert.equal(joinSeg('abc',' novo comentário '),'«abc» novo comentário');
assert.equal(joinSeg('abc','  '),'');
assert.equal(joinSeg('','livre'),'livre');
}
{
// Card do trecho (14/12/2026): mesmo cloze do app, a partir das linhas e posições da seleção.
const { clozeDeLinhas, levelOf } = T;
const ls=['Art. 312. Apropriar-se o funcionário público de dinheiro, valor ou qualquer outro bem móvel:','Pena - reclusão, de dois a doze anos, e multa.','§ 1º Aplica-se a mesma pena, se o funcionário público, embora não tendo a posse:','I - texto do inciso (Incluído pela Lei nº 1, de 2000)','a) alínea qualquer','§ 2º Se o funcionário concorre culposamente:'];
assert.deepEqual(ls.map(levelOf),[0,-1,1,2,3,1]);
// Trecho no caput: só o caput.
assert.equal(clozeDeLinhas(ls,[{l:0,s:10,e:22}]),'Art. 312. [[Apropriar-se]] o funcionário público de dinheiro, valor ou qualquer outro bem móvel:');
// Trecho na alínea: sobe inciso, § e caput, com (…) onde pula; nota de alteração fora da lacuna sai.
assert.equal(clozeDeLinhas(ls,[{l:4,s:3,e:9}]),'Art. 312. Apropriar-se o funcionário público de dinheiro, valor ou qualquer outro bem móvel:\n\n(…)\n\n§ 1º Aplica-se a mesma pena, se o funcionário público, embora não tendo a posse:\n\nI - texto do inciso\n\na) [[alínea]] qualquer');
// Dois trechos na mesma linha e espaço nas pontas.
assert.equal(clozeDeLinhas(['Art. 1º Não há crime sem lei anterior que o defina.'],[{l:0,s:7,e:15},{l:0,s:29,e:37}]),'Art. 1º [[Não há]] crime sem lei [[anterior]] que o defina.');
assert.equal(clozeDeLinhas(ls,[]),'');
}
console.log('testa-grifos: ok');
