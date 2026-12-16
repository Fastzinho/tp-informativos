/* TP Informativos 0.60.0: busca dinâmica no texto da lei (pedido do Jonatan em 10/12/2026: "o filtro só contempla
 * os títulos"; "conforme eu preencho, o texto inteiro já vai se filtrando").
 *
 * - Procura na rubrica e no texto de cada artigo (a lei inteira já está no HTML: nenhum byte a mais baixado).
 * - Sem acento e sem ordem: "reducao cond" acha "Redução a condição análoga à de escravo" (todas as palavras, em
 *   qualquer ordem; palavra de 1 letra não conta).
 * - Filtra por ARTIGO, não por inciso solto: o inciso sem o caput perde o sentido. Esconde os artigos, capítulos e
 *   títulos sem correspondência; o sumário mostra só os títulos com resultado.
 * - Número ("149", "art. 1.228", "121-A") mostra aquele artigo (o Enter continua levando a ele).
 * - Destaque do termo pela CSS Custom Highlight API: não mexe no DOM, então não briga com os grifos do aluno
 *   (tplg.js). Navegador sem a API filtra igual, só sem o destaque.
 * - Índice montado na primeira busca (textContent, sem layout); filtro com espera de 180 ms entre teclas.
 * - Limpou a busca, volta tudo e mantém na tela o artigo que a pessoa abriu.
 */
(function () {
  'use strict';
  var busca = document.querySelector('.tpl-lei-pg [data-tpl-busca]');
  var texto = document.querySelector('.tpl-lei-pg .tpl-texto');
  if (!busca || !texto) return;

  /* Normalização que preserva o tamanho (1 caractere vira 1), para o destaque cair na posição certa. */
  var TAB = { 'à': 'a', 'á': 'a', 'â': 'a', 'ã': 'a', 'ä': 'a', 'ç': 'c', 'è': 'e', 'é': 'e', 'ê': 'e', 'ë': 'e', 'ì': 'i', 'í': 'i', 'î': 'i', 'ï': 'i', 'ñ': 'n', 'ò': 'o', 'ó': 'o', 'ô': 'o', 'õ': 'o', 'ö': 'o', 'ù': 'u', 'ú': 'u', 'û': 'u', 'ü': 'u', 'ý': 'y', 'ÿ': 'y' };
  function norm(s) {
    var l = String(s).toLowerCase();
    if (l.length !== s.length) l = String(s).replace(/[A-ZÀ-Þ]/g, function (c) { return c.toLowerCase(); });
    return l.replace(/[à-ÿ]/g, function (c) { return TAB[c] || c; });
  }

  var sumario = busca.closest('.tpc-sumario');
  var vazio = sumario && sumario.querySelector('.tpc-sumario__vazio');
  var status = document.createElement('p');
  status.className = 'tpl-busca-status';
  status.setAttribute('role', 'status');
  status.setAttribute('aria-live', 'polite');
  busca.insertAdjacentElement('afterend', status);
  busca.setAttribute('aria-describedby', 'tpl-busca-dica');
  var dica = document.createElement('span');
  dica.id = 'tpl-busca-dica'; dica.className = 'tpi-sr';
  dica.textContent = 'O texto da lei é filtrado enquanto você digita.';
  busca.insertAdjacentElement('afterend', dica);

  var idx = null, ativo = false, timer = 0, ultimaQ = '';
  var temHL = !!(window.CSS && CSS.highlights && window.Highlight);

  function montar() {
    idx = [];
    texto.querySelectorAll('section.tpl-tit').forEach(function (sec) {
      var itens = [];
      for (var el = sec.firstElementChild; el; el = el.nextElementSibling) {
        if (el.classList.contains('tpl-art')) {
          var h4 = el.querySelector('header h4'), lin = el.querySelector('.tpl-linhas');
          var t = (h4 ? h4.textContent : '') + ' \n ' + (lin ? lin.textContent : '');
          itens.push({ el: el, tipo: 'art', n: norm(t), h4: h4, lin: lin });
        } else if (el.classList.contains('tpl-cap') || el.classList.contains('tpl-revog')) {
          itens.push({ el: el, tipo: el.classList.contains('tpl-cap') ? 'cap' : 'rev' });
        }
      }
      idx.push({ sec: sec, itens: itens, link: sumario && sumario.querySelector('a[href="#' + sec.id + '"]') });
    });
  }

  /* "149", "art. 149", "1.228", "121-A", "5º" → id da âncora (mesma regra do Enter, em lei-seca.php). */
  function idNumero(q) {
    var m = q.replace(/^art(igo)?\.?\s*/, '').match(/^(\d[\d.]*)(?:º|o)?(?:\s*-?\s*([a-z]))?$/);
    if (!m) return null;
    var n = parseInt(m[1].replace(/\./g, ''), 10);
    return 'art-' + (n >= 1000 ? Math.floor(n / 1000) + '-' + String(n % 1000).padStart(3, '0') : n) + (m[2] ? '-' + m[2] : '');
  }

  function mostrarTudo() {
    if (!ativo) return;
    ativo = false;
    texto.classList.remove('is-buscando');
    idx.forEach(function (g) {
      g.sec.hidden = false;
      g.itens.forEach(function (it) { it.el.hidden = false; });
    });
    texto.querySelectorAll('.tpl-grupo-rot').forEach(function (p) { p.hidden = false; });
    if (temHL) CSS.highlights.delete('tpl-busca');
    status.textContent = '';
    /* Volta ao artigo que a pessoa abriu durante a busca, em vez de cair num ponto qualquer da lei. */
    var alvo = location.hash && document.getElementById(location.hash.slice(1));
    if (alvo && texto.contains(alvo)) alvo.scrollIntoView({ block: 'start' });
  }

  function destacar(visiveis, termos) {
    if (!temHL) return;
    var ranges = [], MAX = 1500;
    for (var v = 0; v < visiveis.length && ranges.length < MAX; v++) {
      [visiveis[v].h4, visiveis[v].lin].forEach(function (raiz) {
        if (!raiz) return;
        var w = document.createTreeWalker(raiz, NodeFilter.SHOW_TEXT), no;
        while ((no = w.nextNode()) && ranges.length < MAX) {
          var nt = norm(no.nodeValue);
          if (nt.length !== no.nodeValue.length) continue;
          termos.forEach(function (t) {
            var i = 0;
            while ((i = nt.indexOf(t, i)) > -1 && ranges.length < MAX) {
              var r = new Range(); r.setStart(no, i); r.setEnd(no, i + t.length); ranges.push(r); i += t.length;
            }
          });
        }
      });
    }
    var hl = new Highlight();
    ranges.forEach(function (r) { hl.add(r); });
    CSS.highlights.set('tpl-busca', hl);
  }

  function filtrar() {
    var bruto = busca.value.trim();
    var q = norm(bruto).replace(/\s+/g, ' ');
    if (q === ultimaQ) return;
    ultimaQ = q;
    var alvoNum = idNumero(q);
    var alvoLetras = !!alvoNum && !/-[a-z]$/.test(alvoNum);
    var termos = q.split(/[\s,;:()"“”]+/).filter(function (t) { return t.length > 1; });
    /* Menos de 3 letras: o filtro dos títulos (tpi.js) basta; não esconde a lei por "pr". */
    if (!alvoNum && (q.length < 3 || !termos.length)) { mostrarTudo(); return; }
    if (!idx) montar();
    ativo = true;
    texto.classList.add('is-buscando');
    texto.querySelectorAll('.tpl-grupo-rot').forEach(function (p) { p.hidden = true; });
    var total = 0, visiveis = [];
    idx.forEach(function (g) {
      var n = 0, cap = null, capN = 0;
      g.itens.forEach(function (it) {
        if (it.tipo === 'cap') { if (cap) cap.hidden = !capN; cap = it.el; capN = 0; return; }
        var ok = false;
        if (it.tipo === 'art') {
          /* "350" acha o 350 e os artigos com letra que vêm depois dele (350-A, 350-B), que costumam ser os
             incluídos por lei recente; "350-a" acha só o 350-A. */
          if (alvoNum) ok = it.el.id === alvoNum || (alvoLetras && it.el.id.indexOf(alvoNum + '-') === 0 && /^-[a-z]$/.test(it.el.id.slice(alvoNum.length)));
          else { ok = true; for (var k = 0; k < termos.length; k++) { if (it.n.indexOf(termos[k]) < 0) { ok = false; break; } } }
        }
        it.el.hidden = !ok;
        if (ok) { n++; capN++; visiveis.push(it); }
      });
      if (cap) cap.hidden = !capN;
      g.sec.hidden = !n;
      if (g.link) { var li = g.link.closest('li'); if (li) li.hidden = !n; }
      total += n;
    });
    if (sumario) sumario.querySelectorAll('.tpc-sumario__grupo').forEach(function (li) { li.hidden = true; });
    if (vazio) vazio.hidden = true; /* o status já diz "nenhum artigo" */
    status.textContent = total ? (total === 1 ? '1 artigo encontrado' : total.toLocaleString('pt-BR') + ' artigos encontrados') : 'Nenhum artigo com esse termo.';
    if (alvoNum) { if (temHL) CSS.highlights.delete('tpl-busca'); } else destacar(visiveis, termos);
    /* Quem está no meio da lei não fica olhando um vazio: sobe ao começo do texto filtrado. */
    if (texto.getBoundingClientRect().top < 0) texto.scrollIntoView({ block: 'start' });
  }

  /* Monta o índice quando a pessoa entra na caixa (no ócio), para a primeira tecla já filtrar sem espera. */
  busca.addEventListener('focus', function () {
    if (idx) return;
    (window.requestIdleCallback || function (f) { return setTimeout(f, 1); })(function () { if (!idx) montar(); });
  });
  busca.addEventListener('input', function () {
    clearTimeout(timer);
    timer = setTimeout(filtrar, busca.value ? 180 : 0);
  });
  /* O tpi.js filtra os títulos no mesmo evento; este roda depois e acerta o sumário pelo resultado real. */
  busca.addEventListener('search', function () { if (!busca.value) { clearTimeout(timer); ultimaQ = ''; mostrarTudo(); } });
  busca.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && busca.value) { busca.value = ''; clearTimeout(timer); ultimaQ = ''; mostrarTudo(); busca.dispatchEvent(new Event('input')); }
    if (e.key === 'Enter' && !e.defaultPrevented && ativo) {
      var primeiro = texto.querySelector('section.tpl-tit:not([hidden]) .tpl-art:not([hidden])');
      if (primeiro) { e.preventDefault(); primeiro.scrollIntoView({ block: 'start' }); }
    }
  });
})();
