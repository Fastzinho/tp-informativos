/* TP Informativos 0.41.0: regras de grifo, sublinhado e anotação da lei seca, portadas do app sem mudar o formato
 * gravado (codigo-fonte/src/lib/law-marks.ts e law-note.ts do repositório do app). O registro é o mesmo do app:
 * tp_records kind "law", data.marks e data.note. Mudou a regra lá, muda aqui (e o teste em ferramentas/lei-seca).
 *
 * Grifo: {i: id, l: linha (dispositivo), s/e: posição na linha, q: trecho, c: 0-2 cor, 3 sublinhado}.
 * A linha é o "texto canônico" do dispositivo (rótulo + espaço + texto com as notas), o mesmo que o PHP escreve
 * em cada <p> do card (tpl_linhas_lei), então a posição na tela é a posição gravada.
 */
(function (raiz) {
  'use strict';
  var UNDERLINE = 3, MAX_MARKS = 60, MAX_QUOTE = 600;
  var MARK_COLORS = ['Amarelo', 'Verde', 'Azul'];
  /* Vermelho (28/12/2026, Jonatan: "Falta uma cor vermelha"): código 4, depois do sublinhado, igual ao app
     (codigo-fonte/src/lib/law-marks.ts). Etapa 1: aceitar e mostrar, para o site não apagar ao gravar o grifo
     vermelho feito no app. Etapa 2 (02/01/2027): botão na barra (MARK_COLOR_CODES). */
  var RED = 4, MAX_COLOR = 4;
  var MARK_COLOR_NAMES = { 0: 'Amarelo', 1: 'Verde', 2: 'Azul', 4: 'Vermelho' };
  /* Etapa 2 (02/01/2027): o vermelho entra na barra, junto com o MARK_RED_ON do app. */
  var MARK_COLOR_CODES = [0, 1, 2, RED];
  function isUnderline(m) { return m.c === UNDERLINE; }
  function layer(c) { return c === UNDERLINE ? 1 : 0; }
  function int(v, max) { return typeof v === 'number' && Math.floor(v) === v && v >= 0 && v <= max; }
  function copia(m, extra) { var o = { i: m.i, l: m.l, s: m.s, e: m.e, q: m.q, c: m.c }; for (var k in extra) o[k] = extra[k]; return o; }

  function sanitizeMarks(v) {
    if (!Array.isArray(v)) return [];
    var out = [], seen = {};
    for (var n = 0; n < v.length; n++) {
      var m = v[n];
      if (!m || typeof m.i !== 'string' || !/^[a-z0-9]{1,16}$/i.test(m.i) || !int(m.l, 2000) || !int(m.s, 100000) || !int(m.e, 100000) || m.e <= m.s || !int(m.c, MAX_COLOR) || typeof m.q !== 'string' || !m.q.trim()) continue;
      var key = m.i + ':' + m.l; if (seen[key]) continue; seen[key] = 1;
      out.push({ i: m.i, l: m.l, s: m.s, e: m.e, q: m.q.slice(0, MAX_QUOTE), c: m.c });
      if (out.length >= MAX_MARKS) break;
    }
    return out;
  }

  /* Procura o trecho na linha guardada; se a linha mudou, na linha mais próxima que o contenha. */
  function locate(m, lines) {
    var at = lines[m.l];
    if (at !== undefined && at.slice(m.s, m.e) === m.q) return m;
    var order = lines.map(function (_, k) { return k; }).sort(function (a, b) { return Math.abs(a - m.l) - Math.abs(b - m.l); });
    for (var x = 0; x < order.length; x++) {
      var k = order[x], t = lines[k], best = -1, from = 0, j;
      while ((j = t.indexOf(m.q, from)) >= 0) { if (best < 0 || Math.abs(j - m.s) < Math.abs(best - m.s)) best = j; from = j + 1; }
      if (best >= 0) return copia(m, { l: k, s: best, e: best + m.q.length, moved: true });
    }
    return null;
  }
  function anchor(marks, lines) {
    var placed = [], lost = [];
    marks.forEach(function (m) { var p = locate(m, lines); if (p) placed.push(p); else lost.push(m); });
    return { placed: placed, lost: lost };
  }
  function newMarkId() { return Math.random().toString(36).slice(2, 10) || 'm' + Date.now().toString(36); }
  /* Um destaque novo substitui as partes dos antigos que ele cobre (mesma linha e mesma camada). */
  function addMarks(marks, add) {
    var out = marks.slice();
    add.forEach(function (n) {
      var next = [];
      out.forEach(function (m) {
        if (m.l !== n.l || m.e <= n.s || m.s >= n.e || layer(m.c) !== layer(n.c)) { next.push(m); return; }
        if (m.s < n.s) next.push(copia(m, { e: n.s, q: m.q.slice(0, n.s - m.s) }));
        if (m.e > n.e) next.push(copia(m, { i: newMarkId(), s: n.e, q: m.q.slice(n.e - m.s) }));
      });
      out = next.concat([n]);
    });
    return sanitizeMarks(out.filter(function (m) { return m.q.trim(); }).sort(function (a, b) { return a.l - b.l || a.s - b.s; }));
  }
  function removeMark(marks, id) { return marks.filter(function (m) { return m.i !== id; }); }
  function recolorMark(marks, id, c) {
    return addMarks(marks.filter(function (m) { return m.i !== id; }), marks.filter(function (m) { return m.i === id; }).map(function (m) { return copia(m, { c: c }); }));
  }
  function copyMark(marks, id, c) {
    var nid = newMarkId();
    return addMarks(marks, marks.filter(function (m) { return m.i === id; }).map(function (m) { return copia(m, { i: nid, c: c }); }));
  }
  function pieces(text, start, marks) {
    var end = start + text.length, cuts = {}; cuts[start] = 1; cuts[end] = 1;
    marks.forEach(function (m) { if (m.e > start && m.s < end) { cuts[Math.max(start, m.s)] = 1; cuts[Math.min(end, m.e)] = 1; } });
    var list = Object.keys(cuts).map(Number).sort(function (a, b) { return a - b; }), out = [];
    for (var k = 0; k < list.length - 1; k++) {
      var a = list[k], b = list[k + 1]; if (b <= a) continue;
      var on = function (x) { return x.s <= a && x.e >= b; };
      var hl = null, ul = null;
      marks.forEach(function (x) { if (on(x)) { if (isUnderline(x)) { if (!ul) ul = x; } else if (!hl) hl = x; } });
      out.push({ t: text.slice(a - start, b - start), o: a, m: hl, u: ul });
    }
    return out.length ? out : [{ t: text, o: start }];
  }
  /* Tira espaços das pontas da seleção (tocar duas vezes numa palavra costuma pegar o espaço seguinte). */
  function trimRange(text, s, e) {
    s = Math.max(0, Math.min(s, text.length)); e = Math.max(s, Math.min(e, text.length));
    while (s < e && /\s/.test(text[s])) s++; while (e > s && /\s/.test(text[e - 1])) e--;
    return { s: s, e: e, q: text.slice(s, e) };
  }
  function rangesToMarks(texts, ranges, c) {
    var id = newMarkId(), out = [];
    ranges.forEach(function (r) { var t = texts[r.l]; if (t === undefined) return; var x = trimRange(t, r.s, r.e); if (x.q) out.push({ i: id, l: r.l, s: x.s, e: x.e, q: x.q.slice(0, MAX_QUOTE), c: c }); });
    return out;
  }

  /* Anotação: cada linha que começa com «citação» abre um trecho, mostrado abaixo do dispositivo da citação. */
  function norm(s) { return String(s).replace(/[ \s]+/g, ' ').trim().toLowerCase(); }
  function splitNote(note) {
    var out = [];
    String(note || '').split('\n').forEach(function (l) { if (!out.length || l.replace(/^\s+/, '').charAt(0) === '«') out.push(l); else out[out.length - 1] += '\n' + l; });
    return out;
  }
  function quoteOf(seg) { var m = seg.replace(/^\s+/, '').match(/^«([^»]+)»/); return m ? m[1] : ''; }
  function findLine(quote, lineTexts) {
    var q = norm(quote); if (q.length < 2) return -1;
    var ls = lineTexts.map(norm), i = -1, k;
    for (k = 0; k < ls.length; k++) if (ls[k].indexOf(q) >= 0) return k;
    var ns = [60, 30];
    for (var n = 0; n < ns.length; n++) {
      if (q.length <= ns[n]) continue;
      var p = q.slice(0, ns[n]).trim();
      for (k = 0; k < ls.length; k++) if (ls[k].indexOf(p) >= 0) return k;
    }
    for (k = 0; k < ls.length; k++) if (ls[k].length >= 12 && q.indexOf(ls[k]) === 0) { i = k; break; }
    return i;
  }
  function placeNote(note, lineTexts) { return splitNote(note).map(function (text) { return { text: text, line: findLine(quoteOf(text), lineTexts) }; }); }
  function replaceSeg(note, i, text) {
    var segs = splitNote(note), t = text.replace(/\s+$/, '');
    if (i < 0 || i >= segs.length) segs.push(t); else segs[i] = t;
    return segs.filter(function (s) { return s.trim(); }).join('\n');
  }
  function splitSeg(seg) {
    var q = quoteOf(seg);
    return q ? { quote: q, rest: seg.replace(/^\s+/, '').slice(q.length + 2).replace(/^\s+/, '') } : { quote: '', rest: seg };
  }
  function coversLine(quote, plainLine) {
    var q = norm(quote), l = norm(plainLine);
    return !!q && !!l && l.indexOf(q.slice(0, Math.min(q.length, 40))) >= 0 && q.length >= 0.7 * l.length;
  }
  function joinSeg(quote, rest) { return !rest.trim() ? '' : quote ? '«' + quote + '» ' + rest.trim() : rest.trim(); }

  /* Card do trecho (Jonatan 14/12/2026): o mesmo cloze do app (clozeFromSelection em law-marks.ts), mas a partir das
     linhas e posições da seleção. O trecho vira [[lacuna]]; sobe do 1º dispositivo marcado até o caput, um por nível
     (alínea → inciso → § → caput), e põe (…) onde pula linhas. Notas de alteração fora da lacuna saem do card. */
  function levelOf(p) { return /^Art(?:igo)?\.?\s*\d/.test(p) ? 0 : /^(§\s*\d|Par[áa]grafo [úu]nico)/i.test(p) ? 1 : /^[IVXLCDM]+(?:\s*[-–]\s*[A-Z]+)?\s*[-–—]/.test(p) ? 2 : /^[a-z]\)/.test(p) ? 3 : -1; }
  var NOTA_ALT = /\s*\((?:Reda[çc][ãa]o dada|Inclu[íi]d|Acrescid|Acrescentad|Revogad|Vide|Vig[êe]ncia|Renumerad|Vetad|Alterad|Regulamento)[^()]*\)/gi;
  function semNotas(t) { return t.split(/(\[\[.+?\]\])/).map(function (x, k) { return k % 2 ? x : x.replace(NOTA_ALT, ''); }).join('').replace(/[ \t\u00a0]+/g, ' ').trim(); }
  function clozeDeLinhas(lines, ranges) {
    var hit = {}, ks = [];
    ranges.slice().sort(function (a, b) { return a.l - b.l || b.s - a.s; }).forEach(function (r) {
      var t = lines[r.l]; if (t === undefined) return;
      var x = trimRange(t, r.s, r.e); if (!x.q) return;
      var cur = hit[r.l] === undefined ? t : hit[r.l];
      hit[r.l] = cur.slice(0, x.s) + '[[' + x.q + ']]' + cur.slice(x.e);
      if (ks.indexOf(r.l) < 0) ks.push(r.l);
    });
    if (!ks.length) return '';
    var first = Math.min.apply(null, ks), last = Math.max.apply(null, ks), ctx = [], need = levelOf(lines[first]);
    for (var j = first - 1; j >= 0 && need !== 0; j--) { var lv = levelOf(lines[j]); if (lv >= 0 && (need < 0 || lv < need)) { ctx.unshift(j); need = lv; } }
    for (j = first; j <= last; j++) ctx.push(j);
    var out = [], prev = -1;
    ctx.forEach(function (k) { if (prev >= 0 && k > prev + 1) out.push('(…)'); out.push(semNotas(hit[k] !== undefined ? hit[k] : lines[k])); prev = k; });
    return out.join('\n\n');
  }

  var API = {
    UNDERLINE: UNDERLINE, MAX_MARKS: MAX_MARKS, MAX_QUOTE: MAX_QUOTE, MARK_COLORS: MARK_COLORS, MARK_COLOR_NAMES: MARK_COLOR_NAMES, MARK_COLOR_CODES: MARK_COLOR_CODES, RED: RED, MAX_COLOR: MAX_COLOR, isUnderline: isUnderline,
    sanitizeMarks: sanitizeMarks, anchor: anchor, addMarks: addMarks, removeMark: removeMark, recolorMark: recolorMark,
    copyMark: copyMark, newMarkId: newMarkId, pieces: pieces, trimRange: trimRange, rangesToMarks: rangesToMarks,
    splitNote: splitNote, quoteOf: quoteOf, findLine: findLine, placeNote: placeNote, replaceSeg: replaceSeg,
    splitSeg: splitSeg, coversLine: coversLine, joinSeg: joinSeg, levelOf: levelOf, clozeDeLinhas: clozeDeLinhas
  };
  if (typeof module === 'object' && module.exports) module.exports = API; else raiz.TPLG = API;
})(this);
