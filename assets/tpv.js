/* Vitrine 0.14.0: busca de temas no hub /cadernos/. */
/* 0.70.0: a regra de busca e de ordem é uma função pura (TPVBusca), testada no node contra o índice real
   (ferramentas/lei-seca/testa-busca.js, roda no "conferir") com as buscas que já falharam. Mexeu aqui, rode o teste. */
var TPVBusca = (function () {
  var PARADAS = { lei: 1, leis: 1, n: 1, no: 1, numero: 1, de: 1, da: 1, do: 1, das: 1, dos: 1, e: 1, a: 1, o: 1, em: 1, na: 1, sobre: 1, federal: 0 };
  /* Distância de edição até 1 (troca de duas letras vizinhas conta 1). */
  function perto(a, b) {
    if (a === b) return true;
    if (Math.abs(a.length - b.length) > 1) return false;
    var i = 0; while (i < a.length && a[i] === b[i]) i++;
    if (a.length === b.length) return a.slice(i + 1) === b.slice(i + 1) || (a[i] === b[i + 1] && a[i + 1] === b[i] && a.slice(i + 2) === b.slice(i + 2));
    return a.length > b.length ? a.slice(i + 1) === b.slice(i) : a.slice(i) === b.slice(i + 1);
  }
  /* O nome da lei é a busca, palavra por palavra (com tolerância a 1 letra): "codigo penla" = "Código Penal". */
  function igual(nt, partes) {
    var ws = nt.split(/[^a-z0-9]+/).filter(Boolean);
    return ws.length === partes.length && partes.every(function (p, i) { return p === ws[i] || (p.length >= 4 && perto(p, ws[i])); });
  }
  function norm(s) { return (s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); }
  function prepara(temas) { temas.forEach(function (t) { t.n = norm(t.t + ' ' + (t.g || '') + ' ' + (t.p || '') + ' ' + t.d).replace(/(\d)\.(\d)/g, '$1$2'); t.nt = norm(t.t).replace(/(\d)\.(\d)/g, '$1$2'); }); return temas; }
  /* q já normalizada (norm + número sem ponto); lei = índice da lei seca. Devolve os itens que batem, do melhor ao pior. */
  function busca(temas, q, lei) {
    var temArt = lei && /\bart(igo)?s?\b/.test(q);
    var partes = (lei ? q.replace(/\bart(igo)?\.?\s*/g, '').replace(/[^a-z0-9-]+/g, ' ') : q).split(/\s+/).filter(Boolean);
    /* 0.70.0 (lei seca): "lei", "de", "nº" não precisam estar no item ("lei 14133", "lei de drogas"). */
    if (lei) { var sem = partes.filter(function (p) { return !PARADAS[p]; }); if (sem.length) partes = sem; }
    var num = lei ? (q.match(/\d+(?:-[a-z])?/) || [''])[0] : '';
    var exato = num ? new RegExp('^art\\. ' + num + '(º|o)?( |$)') : null;
    var achados = temas.filter(function (t) {
      return partes.every(function (p) { return exato && p === num ? (exato.test(t.nt) || (t.x && t.n.indexOf(p) !== -1)) : t.n.indexOf(p) !== -1; });
    });
    /* 0.70.0: nada bateu? Tenta erro de digitação de 1 letra (ou 2 letras trocadas) no nome das leis ("codigo penla"). */
    if (lei && !achados.length) {
      achados = temas.filter(function (t) {
        if (!t.l) return false;
        var ws = t.n.split(/[^a-z0-9]+/);
        return partes.every(function (p) { return t.n.indexOf(p) !== -1 || (p.length >= 4 && ws.some(function (w) { return perto(p, w) || perto(p, w.slice(0, p.length)); })); });
      });
    }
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
      /* 0.70.0: a lei vem antes dos artigos quando a busca não pede artigo; nome igual à busca primeiro
         ("código penal" = CP, não CP Militar); sigla/apelido como palavra inteira ("cp" ≠ "cpp"); empate pela
         quantidade de questões no app (a lei mais estudada primeiro). */
      if (lei) {
        partes.forEach(function (p) { if (new RegExp('(^|[^a-z0-9])' + p.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '([^a-z0-9]|$)').test(t.n)) s += 3; });
        if (t.l && !temArt) s += 15 + (igual(t.nt, partes) ? 30 : 0) + Math.min(6, Math.log(1 + (t.q || 0)) / Math.LN10 * 2);
      }
      t.s = s;
    });
    achados.sort(function (a, b) { return b.s - a.s; });
    return achados;
  }
  return { norm: norm, prepara: prepara, busca: busca };
})();
if (typeof module !== 'undefined') module.exports = TPVBusca;
if (typeof document !== 'undefined') (function () {
  var input = document.querySelector('[data-tpv-busca]');
  var lista = document.querySelector('[data-tpv-resultados]');
  var dados = document.querySelector('[data-tpv-indice]');
  if (!input || !lista || !dados) return;
  var temas = [];
  try { temas = JSON.parse(dados.textContent) || []; } catch (e) { return; }
  var norm = TPVBusca.norm;
  function prepara() { TPVBusca.prepara(temas); }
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
    var achados = TPVBusca.busca(temas, q, lei);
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

/* Favoritos na vitrine dos cadernos (26/12/2026). A ordem inicial é aplicada pelo script logo depois da lista
   (cadernos.php, [tp_cadernos]); aqui fica o clique: grava no navegador, sobe ou devolve o card ao lugar. */
if (typeof document !== 'undefined') (function () {
  var u = document.querySelector('[data-tpv-favs]');
  if (!u) return;
  var CH = 'tpv-cadernos-fav';
  var aviso = document.querySelector('[data-tpv-fav-aviso]');
  function le() { try { var f = JSON.parse(localStorage.getItem(CH) || '[]'); return Array.isArray(f) ? f : []; } catch (e) { return []; } }
  /* data-tpv-i = posição na ordem da vitrine (servidor); quem sai dos favoritos volta ao seu lugar. */
  function arruma(f) {
    var lis = [].slice.call(u.children);
    lis.sort(function (a, b) {
      var fa = f.indexOf(a.getAttribute('data-tpv-fav')) !== -1 ? 0 : 1, fb = f.indexOf(b.getAttribute('data-tpv-fav')) !== -1 ? 0 : 1;
      return fa - fb || (+a.getAttribute('data-tpv-i')) - (+b.getAttribute('data-tpv-i'));
    });
    lis.forEach(function (li) { u.appendChild(li); });
  }
  u.addEventListener('click', function (e) {
    var b = e.target.closest('.tpv-fav');
    if (!b) return;
    var li = b.closest('[data-tpv-fav]'), slug = li.getAttribute('data-tpv-fav');
    var f = le(), on = f.indexOf(slug) === -1;
    f = f.filter(function (s) { return s !== slug; });
    if (on) f.push(slug);
    try { localStorage.setItem(CH, JSON.stringify(f)); } catch (er) {}
    li.classList.toggle('is-fav', on);
    b.setAttribute('aria-pressed', on ? 'true' : 'false');
    var nome = (li.querySelector('.tpv-card__titulo') || {}).textContent || '';
    arruma(f);
    b.focus({ preventScroll: true });
    if (on) li.scrollIntoView({ block: 'nearest', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
    if (aviso) aviso.textContent = on ? nome + ' favoritado: aparece primeiro.' : nome + ' saiu dos favoritos.';
    if (typeof window.gtag === 'function') window.gtag('event', 'caderno_favoritar', { caderno: slug, favorito: on ? 1 : 0 });
  });
})();
