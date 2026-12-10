/* Vitrine 0.14.0: busca de temas no hub /cadernos/. */
(function () {
  var input = document.querySelector('[data-tpv-busca]');
  var lista = document.querySelector('[data-tpv-resultados]');
  var dados = document.querySelector('[data-tpv-indice]');
  if (!input || !lista || !dados) return;
  var temas = [];
  try { temas = JSON.parse(dados.textContent) || []; } catch (e) { return; }
  function norm(s) { return (s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); }
  function prepara() { temas.forEach(function (t) { t.n = norm(t.t + ' ' + (t.g || '') + ' ' + (t.p || '') + ' ' + t.d).replace(/(\d)\.(\d)/g, '$1$2'); t.nt = norm(t.t).replace(/(\d)\.(\d)/g, '$1$2'); }); }
  prepara();
  /* 0.35.0 (lei seca): índice grande vem do servidor só quando a pessoa usa a busca. */
  var fonte = dados.getAttribute('data-tpv-url'), lei = !!fonte, baixando = false;
  function baixa() {
    if (!fonte || baixando) return;
    baixando = true;
    fetch(fonte, { credentials: 'omit' }).then(function (r) { return r.json(); }).then(function (j) { temas = j || []; prepara(); fonte = null; render(); }).catch(function () { baixando = false; });
  }
  var ativo = -1;
  function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
  function render() {
    var q = norm(input.value.trim()).replace(/(\d)\.(\d)/g, '$1$2');
    ativo = -1;
    baixa();
    if (q.length < 2 && !(lei && /^\d$/.test(q))) { lista.hidden = true; lista.innerHTML = ''; return; }
    var partes = (lei ? q.replace(/\bart(igo)?\.?\s*/g, '') : q).split(/\s+/).filter(Boolean);
    var num = lei ? (q.match(/\d+(?:-[a-z])?/) || [''])[0] : '';
    var exato = num ? new RegExp('^art\\. ' + num + '(º|o)?( |$)') : null;
    var achados = temas.filter(function (t) {
      return partes.every(function (p) { return exato && p === num ? (exato.test(t.nt) || (t.x && t.n.indexOf(p) !== -1)) : t.n.indexOf(p) !== -1; });
    });
    achados.sort(function (a, b) { return (b.nt.indexOf(q) === 0) - (a.nt.indexOf(q) === 0) || (b.nt.indexOf(q) !== -1) - (a.nt.indexOf(q) !== -1); });
    lista.innerHTML = achados.length
      ? achados.slice(0, 10).map(function (t) { return '<li><a href="' + esc(t.u) + '">' + esc(t.t) + '<small>' + esc(t.d) + (t.g ? ' · ' + esc(t.g) : '') + '</small></a></li>'; }).join('')
      : '<li class="tpv-busca__vazio">' + (lei && fonte ? 'Carregando os artigos…' : 'Nada encontrado. Tente outra palavra.') + '</li>';
    lista.hidden = false;
  }
  input.addEventListener('input', render);
  input.addEventListener('keydown', function (e) {
    var links = lista.querySelectorAll('a');
    if (!links.length) return;
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault();
      ativo = (ativo + (e.key === 'ArrowDown' ? 1 : -1) + links.length) % links.length;
      links.forEach(function (a, i) { a.classList.toggle('is-ativo', i === ativo); });
      links[ativo].scrollIntoView({ block: 'nearest' });
    } else if (e.key === 'Enter') {
      e.preventDefault();
      window.location.href = links[Math.max(ativo, 0)].href;
    } else if (e.key === 'Escape') {
      lista.hidden = true;
    }
  });
  document.addEventListener('click', function (e) { if (!e.target.closest('.tpv-busca')) lista.hidden = true; });
  input.addEventListener('focus', render);
})();
