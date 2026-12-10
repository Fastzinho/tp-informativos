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
    if (q.length < 2 && !(lei && /^\d$/.test(q))) { abre(false); lista.innerHTML = ''; return; }
    var partes = (lei ? q.replace(/\bart(igo)?\.?\s*/g, '') : q).split(/\s+/).filter(Boolean);
    var num = lei ? (q.match(/\d+(?:-[a-z])?/) || [''])[0] : '';
    var exato = num ? new RegExp('^art\\. ' + num + '(º|o)?( |$)') : null;
    var achados = temas.filter(function (t) {
      return partes.every(function (p) { return exato && p === num ? (exato.test(t.nt) || (t.x && t.n.indexOf(p) !== -1)) : t.n.indexOf(p) !== -1; });
    });
    /* 0.68.1: ordem por relevância. Antes valia só "o título contém a frase", e "atos admi" casava dentro de
       "contr-atos admi-nistrativos". Agora pesa mais a palavra do título que COMEÇA com o termo (com o plural
       simples tirado: "atos" acha "ato"), depois o termo solto no título e, por último, grupo e palavras-chave. */
    var regras = partes.map(function (p) {
      var raiz = p.length > 3 ? p.replace(/s$/, '') : p;
      return { p: p, ini: new RegExp('(^|[^a-z0-9])' + raiz.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')) };
    });
    var frase = new RegExp('(^|[^a-z0-9])' + regras.map(function (r) { return r.ini.source.replace('(^|[^a-z0-9])', ''); }).join('[a-z0-9]*[^a-z0-9]+'));
    achados.forEach(function (t) {
      var s = 0;
      if (exato && exato.test(t.nt)) s += 100;
      if (t.nt.indexOf(q) === 0) s += 8;
      if (frase.test(t.nt)) s += 6;
      regras.forEach(function (r) {
        if (r.ini.test(t.nt)) s += 4;
        else if (t.nt.indexOf(r.p) !== -1) s += 1;
        else if (r.ini.test(t.n)) s += 1;
      });
      t.s = s;
    });
    achados.sort(function (a, b) { return b.s - a.s; });
    lista.innerHTML = achados.length
      ? achados.slice(0, 10).map(function (t, i) { return '<li role="option" id="tpv-op-' + i + '" aria-selected="false"><a href="' + esc(t.u) + '" tabindex="-1">' + esc(t.t) + '<small>' + esc(t.d) + (t.g ? ' · ' + esc(t.g) : '') + '</small></a></li>'; }).join('')
      : '<li class="tpv-busca__vazio" role="option" aria-disabled="true">' + (lei && fonte ? 'Carregando os artigos…' : 'Nada encontrado. Tente outra palavra.') + '</li>';
    abre(true);
  }
  /* 0.68.1: combobox acessível (leitor de tela anuncia a lista aberta e a opção marcada pelas setas). */
  lista.id = lista.id || 'tpv-resultados';
  lista.setAttribute('role', 'listbox');
  input.setAttribute('role', 'combobox');
  input.setAttribute('aria-autocomplete', 'list');
  input.setAttribute('aria-controls', lista.id);
  input.setAttribute('aria-expanded', 'false');
  function abre(sim) {
    lista.hidden = !sim;
    input.setAttribute('aria-expanded', sim ? 'true' : 'false');
    if (!sim) { ativo = -1; input.removeAttribute('aria-activedescendant'); }
  }
  function marca(links) {
    links.forEach(function (a, i) { a.classList.toggle('is-ativo', i === ativo); a.parentNode.setAttribute('aria-selected', i === ativo ? 'true' : 'false'); });
    input.setAttribute('aria-activedescendant', links[ativo].parentNode.id);
    links[ativo].scrollIntoView({ block: 'nearest' });
  }
  input.addEventListener('input', render);
  input.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      if (!lista.hidden) { e.preventDefault(); abre(false); }
      return;
    }
    if (lista.hidden && e.key === 'ArrowDown') { render(); }
    var links = lista.querySelectorAll('a');
    if (!links.length || lista.hidden) return;
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault();
      ativo = (ativo + (e.key === 'ArrowDown' ? 1 : -1) + links.length) % links.length;
      marca(links);
    } else if (e.key === 'Home' || e.key === 'End') {
      if (ativo === -1) return;
      e.preventDefault();
      ativo = e.key === 'Home' ? 0 : links.length - 1;
      marca(links);
    } else if (e.key === 'Enter') {
      e.preventDefault();
      window.location.href = links[Math.max(ativo, 0)].href;
    }
  });
  document.addEventListener('click', function (e) { if (!e.target.closest('.tpv-busca')) abre(false); });
  document.addEventListener('focusin', function (e) { if (!e.target.closest('.tpv-busca')) abre(false); });
  input.addEventListener('focus', render);
})();
