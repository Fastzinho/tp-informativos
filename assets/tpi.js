/* TP Informativos 0.16.0: "marcar como lido" com a conta do app (Supabase), sem dependências.
 *
 * - Lê a sessão que o app (?tp_app=1) guarda no localStorage deste domínio.
 * - Grava em public.tp_records: kind "informativo", id "informativo:<post_id>". A RLS do banco
 *   (user_id = auth.uid()) garante que cada pessoa só lê e grava os próprios registros.
 * - O HTML vem igual para todos (pode ficar em cache); o estado é aplicado aqui.
 */
(function () {
  var C = window.TPI;
  if (!C || !C.url || !C.key) return;
  var CHAVE = 'tchau-supabase-' + new URL(C.url).hostname; // mesma storageKey do app
  var KIND = 'informativo';

  function lerSessao() {
    try {
      var s = JSON.parse(localStorage.getItem(CHAVE) || 'null');
      if (s && s.currentSession) s = s.currentSession; // formato antigo do supabase-js
      return s && s.access_token && s.user && s.user.id ? s : null;
    } catch (e) { return null; }
  }

  function renovar(s) {
    return fetch(C.url + '/auth/v1/token?grant_type=refresh_token', {
      method: 'POST',
      headers: { apikey: C.key, 'Content-Type': 'application/json' },
      body: JSON.stringify({ refresh_token: s.refresh_token })
    }).then(function (r) { if (!r.ok) throw new Error('sessao'); return r.json(); })
      .then(function (n) {
        if (!n.expires_at && n.expires_in) n.expires_at = Math.floor(Date.now() / 1000) + n.expires_in;
        try { localStorage.setItem(CHAVE, JSON.stringify(n)); } catch (e) {}
        return n;
      });
  }

  var sessaoP = null;
  function sessao() {
    if (sessaoP) return sessaoP;
    var s = lerSessao();
    if (!s) return (sessaoP = Promise.resolve(null));
    var vence = (s.expires_at || 0) * 1000;
    sessaoP = vence - Date.now() > 60000 ? Promise.resolve(s) : renovar(s).catch(function () { return null; });
    return sessaoP;
  }

  function api(s, caminho, opcoes) {
    opcoes = opcoes || {};
    opcoes.headers = Object.assign({ apikey: C.key, Authorization: 'Bearer ' + s.access_token, 'Content-Type': 'application/json' }, opcoes.headers || {});
    return fetch(C.url + '/rest/v1/' + caminho, opcoes).then(function (r) {
      if (r.status === 401) throw new Error('jwt');
      if (!r.ok) return r.text().then(function (t) { throw new Error(t || r.status); });
      return r.status === 204 ? null : r.text().then(function (t) { return t ? JSON.parse(t) : null; });
    });
  }

  /* Mostra o código do erro do banco (ex.: 23514), para o suporte saber a causa sem abrir o console. */
  function detalhe(err) {
    try { var o = JSON.parse(err.message); return o && (o.code || o.message) ? ' (erro ' + (o.code || '') + (o.message ? ': ' + o.message : '') + ')' : ''; }
    catch (e) { return /^\d{3}$/.test(String(err && err.message)) ? ' (erro ' + err.message + ')' : ''; }
  }

  var lidos = {}; /* id do post -> quando foi lido (ISO; '1' se o registro não tiver data) */
  var semSessao = false;

  /* 0.16.0: selo "Atualizado". O servidor põe data-tpi-mudou (AAAA-MM-DD da última mudança relevante, registrada à mão)
     e data-tpi-mudou-nota (o que mudou). Acende só para quem leu ANTES dessa data; no mesmo dia, vale a leitura. */
  function diaLocal(iso) {
    var d = new Date(iso);
    if (isNaN(d)) return '';
    return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2);
  }
  function atualizado(el, id) {
    var em = el && el.getAttribute('data-tpi-mudou');
    var r = lidos[id];
    if (!em || semSessao || typeof r !== 'string' || r.length < 10) return false;
    var dia = diaLocal(r);
    return !!dia && em > dia;
  }
  function dataBR(ymd) { var p = String(ymd).split('-'); return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : ymd; }
  var ICONE_ATUAL = '<svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" class="i-atual"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/></svg>';
  /* Ícones check e check-check do Lucide, os mesmos do app (Lei seca e Jurisprudência). */
  var SVG = '<svg viewBox="0 0 24 24" width="17" height="17" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" ';
  var ICONE_UM = SVG + 'class="i-um" stroke-width="2"><path d="M20 6 9 17l-5-5"/></svg>';
  var ICONE_DOIS = SVG + 'class="i-dois" stroke-width="2.4"><path d="M18 6 7 17l-5-5"/><path d="m22 10-7.5 7.5L13 16"/></svg>';

  /* 0.44.0: a caixa de "lido" do caderno chega vazia (data-tpi-montar) para o HTML caber nos 2 MB que o Google lê;
     aqui ela ganha o mesmo conteúdo que o PHP imprimia antes (tpc_botao_lido). */
  function montaLido(box) {
    if (!box.hasAttribute('data-tpi-montar') || box.querySelector('.tpi-lido__botao')) return;
    /* 30/12/2026: caixa do fim sem o estilo do topo (Novidades legislativas) ganha a pergunta "Terminou a leitura?" e, como
       a do fim do caderno, não repete o aviso para leitor de tela (o do topo já anuncia). */
    var fim = box.classList.contains('tpc-lido--fim') || !box.classList.contains('tpi-lido--topo');
    var t = box.getAttribute('data-tpi-titulo') || '';
    var k = t.indexOf(': ');
    var tema = k > -1 ? t.slice(k + 2) : t;
    var esc = function (x) { return String(x).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
    box.innerHTML = (box.classList.contains('tpi-lido--topo') ? '' : '<p class="tpi-lido__pergunta">Terminou a leitura?</p>')
      + '<p class="tpi-lido__estado tpi-sr"' + (fim ? ' aria-hidden="true"' : ' role="status"') + '></p>'
      + '<button type="button" class="tpi-lido__botao" aria-pressed="false" aria-label="Marcar ' + esc(tema) + ' como lido" title="Marcar como lido">'
      + ICONE_UM + ICONE_DOIS + '<span class="tpi-lido__acao" aria-hidden="true">Marcar como lido</span></button>'
      + '<p class="tpi-lido__erro" role="status"></p>'
      + '<p class="tpi-lido__convite" hidden>Para salvar, <a href="' + esc(C.appUrl) + '">entre na sua conta do Tchau Pobreza</a>. Os temas que você marcar ficam guardados junto com o resto dos seus estudos.</p>';
  }

  function pintaControle(box, lido) {
    montaLido(box);
    box.classList.toggle('is-lido', lido);
    var estado = box.querySelector('.tpi-lido__estado');
    var novoEstado = lido ? ({ caderno: 'Tema marcado como lido.', norma: 'Norma marcada como lida.', teses: 'Tema marcado como lido.' }[box.getAttribute('data-tpi-tipo')] || 'Julgado marcado como lido.') : '';
    if (estado.textContent !== novoEstado) estado.textContent = novoEstado;
    var botao = box.querySelector('.tpi-lido__botao');
    botao.setAttribute('aria-pressed', String(lido));
    botao.title = semSessao ? 'Marcar como lido: entre na sua conta para salvar o que já leu'
      : (lido ? 'Lido. Clique para desmarcar' : 'Marcar como lido');
    box.querySelector('.tpi-lido__acao').textContent = lido ? 'Lido' : 'Marcar como lido';
    /* 0.16.0: leu antes da última mudança relevante. O ✓✓ continua (segue lido); a faixa diz o que mudou e o
       "Entendi" renova a leitura. No caderno, só a caixa do topo mostra a faixa (a do fim fica igual sem texto). */
    var at = lido && atualizado(box, box.getAttribute('data-tpi-id'));
    box.classList.toggle('is-atualizado', at);
    var faixa = box.querySelector('.tpi-lido__mudou');
    if (at && box.classList.contains('tpi-lido--topo') && !box.classList.contains('tpc-lido--fim')) {
      if (!faixa) {
        faixa = document.createElement('div'); faixa.className = 'tpi-lido__mudou'; faixa.setAttribute('role', 'note');
        box.insertBefore(faixa, box.querySelector('.tpi-lido__erro'));
      }
      faixa.innerHTML = '<p><span class="tpi-mudou__selo">' + ICONE_ATUAL + 'Atualizado</span> <span class="tpi-mudou__data">em ' + dataBR(box.getAttribute('data-tpi-mudou')) + ', depois da sua leitura.</span> <span class="tpi-mudou__nota"></span></p>'
        + '<button type="button" class="tpi-lido__entendi">Entendi</button>';
      faixa.querySelector('.tpi-mudou__nota').textContent = box.getAttribute('data-tpi-mudou-nota') || '';
      faixa.hidden = false;
    } else if (faixa) faixa.hidden = true;
  }

  /* Cards da edição: botão ✓ / ✓✓ igual ao do app. Para o visitante sem conta aparece o ✓ cinza
     com a dica de que dá para salvar; o clique abre o convite para entrar, sem gravar nada. */
  function pintaCards() {
    document.querySelectorAll('.tpi-cards--julgados li.tpi-card[data-tpi-id]').forEach(function (li) {
      var lido = !semSessao && !!lidos[li.getAttribute('data-tpi-id')];
      var at = lido && atualizado(li, li.getAttribute('data-tpi-id'));
      li.classList.toggle('is-lido', lido);
      li.classList.toggle('is-atualizado', at);
      var b = li.querySelector('.tpi-card__lido');
      if (!b) { /* fica em posição absoluta, num espaço reservado pelo CSS: não empurra o layout (sem CLS) */
        var titulo = li.getAttribute('data-tpi-titulo') || (li.querySelector('.tpi-card__titulo') || {}).textContent || 'este julgado';
        b = document.createElement('button'); b.type = 'button'; b.className = 'tpi-card__lido';
        /* Nome acessível fixo; o estado vai em aria-pressed (botão de alternância, igual ao app). */
        b.setAttribute('aria-label', 'Lido: ' + String(titulo).trim());
        b.innerHTML = ICONE_UM + ICONE_DOIS;
        li.appendChild(b);
      }
      b.setAttribute('aria-pressed', String(lido));
      b.title = semSessao ? 'Marcar como lido: entre na sua conta para salvar o que já leu'
        : at ? 'Atualizado em ' + dataBR(li.getAttribute('data-tpi-mudou')) + ', depois da sua leitura. ' + (li.getAttribute('data-tpi-mudou-nota') || '') + ' Clique para marcar como lido de novo'
        : (lido ? 'Lido. Clique para desmarcar' : 'Marcar como lido');
      var sr = b.querySelector('.tpi-sr');
      if (at && !sr) { sr = document.createElement('span'); sr.className = 'tpi-sr'; b.appendChild(sr); }
      if (sr) sr.textContent = at ? ' (atualizado depois da sua leitura)' : '';
    });
  }

  /* 0.11.4: filtro do caderno pela leitura (Todos / Não lidos / Lidos), no mesmo desenho do app (Jurisprudência
     e Lei seca). Só para quem tem conta; é só visual: o HTML segue com todos os temas. */
  var CH_FILTRO = 'tpc-filtro-leitura';
  var filtro = 'all';
  try { filtro = localStorage.getItem(CH_FILTRO) || 'all'; } catch (e) {}
  function pintaFiltro() {
    var prog = document.querySelector('.tpc-cabeca [data-tpi-progresso], .tpc [data-tpi-progresso]');
    var cards = document.querySelectorAll('.tpc-temas > .tpc-tema');
    if (!prog || !cards.length) return;
    var ids = prog.getAttribute('data-tpi-progresso').split(',').filter(Boolean);
    var n = ids.filter(function (i) { return lidos[i]; }).length;
    var ativo = !semSessao; /* 0.12.4: aparece para quem tem conta mesmo antes de ler algo, como no app */
    var caixa = document.querySelector('.tpc-filtro');
    if (!caixa && ativo) {
      caixa = document.createElement('div'); caixa.className = 'tpc-filtro'; caixa.setAttribute('role', 'radiogroup'); caixa.setAttribute('aria-label', 'Filtrar pela leitura');
      [['all', 'Todos', ''], ['unread', 'Não lidos', ICONE_UM], ['read', 'Lidos', ICONE_DOIS]].forEach(function (o) {
        var b = document.createElement('button'); b.type = 'button'; b.setAttribute('role', 'radio'); b.setAttribute('data-f', o[0]);
        b.className = 'tpc-filtro__botao' + (o[2] ? '' : ' tpc-filtro__todos');
        b.innerHTML = o[2] || '<span>' + o[1] + '</span>';
        b.setAttribute('data-rotulo', o[1]);
        b.addEventListener('click', function () {
          filtro = filtro === o[0] ? 'all' : o[0]; /* tocar de novo no ativo volta para Todos, como no app */
          try { localStorage.setItem(CH_FILTRO, filtro); } catch (e) {}
          pintaFiltro();
        });
        caixa.appendChild(b);
      });
      prog.insertAdjacentElement('afterend', caixa);
    }
    if (caixa) caixa.hidden = !ativo;
    var conta = { all: ids.length, unread: ids.length - n, read: n };
    var f = ativo && conta[filtro] ? filtro : 'all'; /* filtro vazio (ex.: Lidos sem nada lido) mostra todos */
    if (caixa) caixa.querySelectorAll('button').forEach(function (b) {
      var k = b.getAttribute('data-f'), on = f === k, q = conta[k];
      b.classList.toggle('on', on); b.classList.toggle('zero', !q && k !== 'all');
      b.setAttribute('aria-checked', String(on));
      b.setAttribute('aria-label', b.getAttribute('data-rotulo') + ' (' + q + ')');
      b.title = b.getAttribute('data-rotulo') + ' · ' + q + (q === 1 ? ' tema' : ' temas') + (on && k !== 'all' ? '. Toque de novo para ver todos' : '');
    });
    cards.forEach(function (art) {
      var box = art.querySelector('.tpc-lido[data-tpi-id]');
      var lido = !!(box && lidos[box.getAttribute('data-tpi-id')]);
      var some = (f === 'read' && !lido) || (f === 'unread' && lido);
      art.hidden = some;
      var a = document.querySelector('.tpc-sumario a[href="#' + art.id + '"], .tpc-sumario a[data-tpc-ancora="' + art.id + '"]');
      if (a && a.parentNode) a.parentNode.classList.toggle('tpc-filtrado', some);
    });
  }
  /* Link para um tema escondido pelo filtro (sumário, informativo, Google): volta para Todos. */
  function mostraAlvo() {
    var alvo = location.hash && document.getElementById(decodeURIComponent(location.hash.slice(1)));
    if (alvo && alvo.hidden && alvo.classList.contains('tpc-tema')) {
      filtro = 'all'; try { localStorage.setItem(CH_FILTRO, filtro); } catch (e) {}
      pintaFiltro(); alvo.scrollIntoView();
    }
  }
  window.addEventListener('hashchange', mostraAlvo);

  function pintaTudo() {
    document.querySelectorAll('.tpi-lido[data-tpi-id]').forEach(function (box) {
      box.hidden = false;
      pintaControle(box, !!lidos[box.getAttribute('data-tpi-id')]);
    });
    pintaCards();
    pintaFiltro(); mostraAlvo();
    document.querySelectorAll('[data-tpi-progresso]').forEach(function (p) {
      var ids = p.getAttribute('data-tpi-progresso').split(',').filter(Boolean);
      var n = ids.filter(function (i) { return lidos[i]; }).length;
      p.querySelector('.tpi-progresso__barra span').style.width = (ids.length ? Math.round(100 * n / ids.length) : 0) + '%';
      p.querySelector('.tpi-progresso__texto').innerHTML = 'Você leu <strong>' + n + ' de ' + ids.length + '</strong> ' + (p.getAttribute('data-tpi-nome') || 'julgados desta edição') + '.';
      p.hidden = false;
    });
    /* 0.8.0: sumário dos cadernos. ✓✓ verde ao lado do tema lido (o item é link para a âncora, não botão). */
    document.querySelectorAll('a[data-tpc-lido]').forEach(function (a) {
      var lido = !!lidos[a.getAttribute('data-tpc-lido')];
      var at = lido && atualizado(a, a.getAttribute('data-tpc-lido'));
      a.classList.toggle('is-lido', lido);
      a.classList.toggle('is-atualizado', at);
      var el = a.querySelector('.tpc-sumario__lido');
      if (el) {
        el.innerHTML = at ? ICONE_ATUAL + '<span class="tpi-sr"> Atualizado depois da sua leitura</span>' : lido ? ICONE_DOIS + '<span class="tpi-sr"> Lido</span>' : '';
        el.title = at ? 'Atualizado em ' + dataBR(a.getAttribute('data-tpi-mudou')) + ': ' + (a.getAttribute('data-tpi-mudou-nota') || '') : '';
        el.hidden = !lido;
      }
    });
    document.querySelectorAll('.tpi-edicao[data-tpi-ids]').forEach(function (li) {
      var ids = li.getAttribute('data-tpi-ids').split(',').filter(Boolean);
      var n = ids.filter(function (i) { return lidos[i]; }).length;
      var todos = ids.length && n === ids.length;
      li.classList.toggle('is-lido', !!todos);
      var el = li.querySelector('.tpi-edicao__lidos');
      /* Indicador (não é botão: a linha toda é link). Todos lidos = ✓✓ verde + "10/10"; parcial = ✓ cinza + "3/10"; nenhum = ✓ cinza + "0/10".
         0.16.9: o "0/N" também aparece; só o ✓ cinza era lido como "já li" (caso do STJ 907).
         0.16.3: a contagem aparece também com tudo lido, para STF e STJ ficarem iguais no hub. */
      if (el) {
        el.innerHTML = (todos ? ICONE_DOIS : ICONE_UM)
          + '<span class="tpi-edicao__conta" aria-hidden="true">' + n + '/' + ids.length + '</span>'
          + '<span class="tpi-sr">' + (todos ? ' Lido' : ' ' + n + ' de ' + ids.length + ' julgados lidos') + '</span>';
        el.hidden = false;
      }
    });
  }

  /* Sem conta: o botão aparece igual para todos (o visitante descobre que dá para salvar);
     ao clicar, em vez de gravar, abre o convite para entrar no app. */
  function semConta() {
    semSessao = true;
    mostraApp();
    document.querySelectorAll('.tpi-lido[data-tpi-id]').forEach(function (box) { box.hidden = false; pintaControle(box, false); });
    pintaCards();
    pintaLei();
  }

  /* 0.37.0: lido da lei seca, no card do artigo da página da lei (pedido do Jonatan em 01/12/2026). É o MESMO
     registro do app (tp_records kind "law", id "law:<unit>", data {law, revision, read, star, note, marks?, ie?}):
     marcar aqui aparece na Lei seca do app e vice-versa. O lido só vale na redação atual (revision igual à do card,
     data-tpl-rev, a mesma regra de lawState no app). A gravação relê o registro e mantém grifos, nota, estrela e o
     lido do Estudo inteligente (ie); só read e revision mudam. Sem conta, o clique abre o convite para entrar. */
  var LEI = { lidos: {}, pendente: '' };
  function cardsLei() { return document.querySelectorAll('article.tpl-art[data-tpl-unit]'); }
  /* 28/12/2026 (Jonatan: "as leis comentadas também refletirem isso"): caixa "Marcar como lido" na página do artigo
     comentado e em cada artigo da lei curta comentada (página única). Grava o MESMO registro "law:<unit>" do card da
     página da lei e do "Já li" do app: ler o comentário marca o artigo como lido na Lei seca e no Meu plano do app. */
  function caixasLeiCom() { return document.querySelectorAll('.tpl-lido-com[data-tpl-unit]'); }
  function pintaLeiCom() {
    caixasLeiCom().forEach(function (box) {
      var lido = leiLido(box);
      var r = LEI.lidos[box.getAttribute('data-tpl-unit')];
      var mudou = !semSessao && !!r && !!r.read && !lido;
      var b = box.querySelector('.tpi-lido__botao');
      if (!b) {
        var rot = box.getAttribute('data-tpl-rotulo') || 'este artigo';
        box.innerHTML = (box.classList.contains('tpi-lido--topo') ? '' : '<p class="tpi-lido__pergunta">Terminou a leitura?</p>')
          + '<p class="tpi-lido__estado tpi-sr" role="status"></p>'
          + '<button type="button" class="tpi-lido__botao" aria-pressed="false">' + ICONE_UM + ICONE_DOIS
          + '<span class="tpi-lido__acao" aria-hidden="true">Marcar como lido</span></button>';
        b = box.querySelector('.tpi-lido__botao');
        b.setAttribute('aria-label', 'Marcar ' + rot + ' como lido');
      }
      box.hidden = false;
      box.classList.toggle('is-lido', lido);
      b.setAttribute('aria-pressed', String(lido));
      b.title = semSessao ? 'Marcar como lido: entre na sua conta para salvar o que já leu'
        : lido ? 'Lido. Clique para desmarcar'
        : mudou ? 'A redação deste artigo mudou depois da sua leitura. Clique para marcar como lido de novo'
        : 'Marcar como lido';
      var ac = box.querySelector('.tpi-lido__acao'), t = lido ? 'Lido' : 'Marcar como lido';
      if (ac.textContent !== t) ac.textContent = t;
      var est = box.querySelector('.tpi-lido__estado'), te = lido ? 'Artigo marcado como lido.' : '';
      if (est.textContent !== te) est.textContent = te;
    });
    pintaNorma();
  }
  /* 28/12/2026: "Marcar a norma inteira como lida" no fim da lei curta em página única (21 a 39 artigos um a um cansa, e o ✓
     da norma no Meu plano do app só sai com todos). Grava os mesmos registros law:<unit> de cada artigo, de uma vez, mantendo
     grifos, nota, estrela e o lido do IE. Com tudo lido, o botão desmarca a norma. "Desfazer" volta cada artigo ao que era antes
     do último clique (quem já tinha lido o art. 3 continua com ele lido). */
  var NORMA = { antes: null };
  function caixasNorma() { return Array.prototype.slice.call(document.querySelectorAll('.tpl-unica .tpl-lido-com[data-tpl-unit]')); }
  function pintaNorma() {
    var arts = caixasNorma();
    if (arts.length < 2) return;
    var n = arts.filter(leiLido).length, todos = n === arts.length;
    /* 31/12/2026: a caixa da norma inteira fica no topo (compacta) e no fim; as duas mostram o mesmo estado. */
    document.querySelectorAll('.tpl-lido-norma').forEach(function (box) {
    if (!box.querySelector('.tpi-lido__botao')) {
      var topo = box.classList.contains('tpi-lido--topo');
      box.innerHTML = '<p class="tpi-lido__pergunta"' + (topo ? ' hidden' : '') + '></p><p class="tpi-lido__estado tpi-sr"' + (topo ? ' aria-hidden="true"' : ' role="status"') + '></p>'
        + '<button type="button" class="tpi-lido__botao tpl-lido-norma__botao" aria-pressed="false">' + ICONE_UM + ICONE_DOIS
        + '<span class="tpi-lido__acao" aria-hidden="true"></span></button>'
        + '<button type="button" class="tpi-lido__entendi tpl-lido-norma__desfazer" hidden>Desfazer</button>'
        + '<p class="tpi-lido__erro" role="status"></p>';
    }
    box.hidden = false;
    box.classList.toggle('is-lido', todos && !semSessao);
    var b = box.querySelector('.tpl-lido-norma__botao');
    b.setAttribute('aria-pressed', String(todos && !semSessao));
    var acao = semSessao || !todos ? 'Marcar a norma inteira como lida' : 'Norma lida';
    b.setAttribute('aria-label', semSessao || !todos ? 'Marcar os ' + arts.length + ' artigos como lidos' : 'Norma lida. Clique para desmarcar os ' + arts.length + ' artigos');
    b.title = semSessao ? 'Entre na sua conta para salvar o que já leu' : todos ? 'Clique para desmarcar todos os artigos' : 'Marca os ' + arts.length + ' artigos como lidos';
    box.querySelector('.tpi-lido__acao').textContent = acao;
    box.querySelector('.tpi-lido__pergunta').textContent = semSessao ? 'Terminou a norma?' : n + ' de ' + arts.length + ' artigos lidos';
    box.querySelector('.tpl-lido-norma__desfazer').hidden = !NORMA.antes || semSessao;
    });
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest('.tpl-lido-norma__botao, .tpl-lido-norma__desfazer');
    if (!b) return;
    var box = b.closest('.tpl-lido-norma');
    if (!box || box.getAttribute('aria-busy') === 'true') return;
    if (semSessao) { if (!abreLogin(b)) location.href = linkAppDeVolta(); return; }
    var arts = caixasNorma(), desfazer = b.classList.contains('tpl-lido-norma__desfazer');
    var alvo = {}, antesNovo = null;
    if (desfazer) {
      if (!NORMA.antes) return;
      alvo = NORMA.antes;
    } else {
      var todos = arts.every(leiLido);
      antesNovo = {};
      arts.forEach(function (a) {
        var u = a.getAttribute('data-tpl-unit'), r = LEI.lidos[u];
        antesNovo[u] = r && r.read ? { read: true, revision: r.revision || '' } : null;
        alvo[u] = todos ? null : { read: true, revision: a.getAttribute('data-tpl-rev') || '' };
      });
    }
    var units = Object.keys(alvo).filter(function (u) {
      var r = LEI.lidos[u], t = alvo[u];
      return t ? !(r && r.read && r.revision === t.revision) : !!(r && r.read);
    });
    if (!units.length) { NORMA.antes = null; pintaLei(); return; }
    var velho = {};
    units.forEach(function (u) {
      velho[u] = LEI.lidos[u];
      var t = alvo[u];
      LEI.lidos[u] = Object.assign({}, LEI.lidos[u] || {}, t ? { read: true, revision: t.revision } : { read: false });
    });
    pintaLei();
    box.setAttribute('aria-busy', 'true');
    var erro = box.querySelector('.tpi-lido__erro'); if (erro) erro.textContent = '';
    function gravar(s) {
      if (!s) throw new Error('sessao');
      var ids = units.map(function (u) { return '"law:' + u + '"'; }).join(',');
      return api(s, 'tp_records?select=id,data&kind=eq.law&id=in.(' + encodeURIComponent(ids) + ')').then(function (linhas) {
        var tem = {};
        (linhas || []).forEach(function (l) { tem[l.id] = l.data || {}; });
        var corpo = units.map(function (u) {
          var d = Object.assign({ star: false, note: '' }, tem['law:' + u] || {}), t = alvo[u];
          d.law = u;
          if (t) { d.read = true; d.revision = t.revision; } else d.read = false;
          return { user_id: s.user.id, id: 'law:' + u, kind: 'law', data: d };
        });
        return api(s, 'tp_records?on_conflict=user_id,id', {
          method: 'POST',
          headers: { Prefer: 'resolution=merge-duplicates,return=minimal' },
          body: JSON.stringify(corpo)
        }).then(function () { return s; });
      });
    }
    sessao().then(function (s) {
      return Promise.resolve(gravar(s)).catch(function (err) {
        if (String(err && err.message) !== 'jwt' || !s) throw err;
        sessaoP = renovar(s).catch(function () { return null; });
        return sessaoP.then(gravar);
      });
    }).then(function (s) {
      NORMA.antes = desfazer ? null : antesNovo;
      try { localStorage.setItem('tchau-records-changed:' + s.user.id, String(Date.now())); } catch (e) {}
      if (window.parent !== window) units.forEach(function (u) {
        try { window.parent.postMessage({ tp: 'lido', id: 'law:' + u, lido: !!alvo[u], em: alvo[u] ? new Date().toISOString() : '' }, location.origin); } catch (e) {}
      });
      if (typeof window.gtag === 'function') window.gtag('event', 'lei_norma_lida', { n: units.length, desfazer: desfazer ? 1 : 0 });
      pintaLei();
      var f = box.querySelector(desfazer ? '.tpl-lido-norma__botao' : '.tpl-lido-norma__desfazer'); if (f && !f.hidden) f.focus();
    }).catch(function (err) {
      if (window.console) console.error('[tp-informativos] falha ao salvar a norma lida:', err && err.message);
      units.forEach(function (u) { LEI.lidos[u] = velho[u]; });
      pintaLei();
      if (erro) erro.textContent = String(err && err.message) === 'sessao' || String(err && err.message) === 'jwt' ? 'Sua sessão expirou. Entre de novo e tente outra vez.' : 'Não foi possível salvar. Tente de novo.' + detalhe(err);
    }).finally(function () { box.removeAttribute('aria-busy'); });
  });
  function leiLido(art) {
    var r = LEI.lidos[art.getAttribute('data-tpl-unit')];
    return !semSessao && !!r && !!r.read && r.revision === art.getAttribute('data-tpl-rev');
  }
  function pintaLei() {
    cardsLei().forEach(function (art) {
      var lido = leiLido(art);
      var r = LEI.lidos[art.getAttribute('data-tpl-unit')];
      var mudou = !semSessao && !!r && !!r.read && !lido; /* leu numa redação anterior do artigo */
      art.classList.toggle('is-lido', lido);
      var b = art.querySelector('.tpl-lido');
      if (!b) {
        var cab = art.querySelector('header');
        if (!cab) return;
        var h = cab.querySelector('h4');
        b = document.createElement('button'); b.type = 'button'; b.className = 'tpl-lido';
        b.setAttribute('aria-label', 'Lido: ' + String((h && h.textContent) || 'artigo').trim());
        b.innerHTML = ICONE_UM + ICONE_DOIS;
        cab.insertBefore(b, cab.querySelector('.tpl-praticar'));
      }
      b.setAttribute('aria-pressed', String(lido));
      b.title = semSessao ? 'Marcar como lido: entre na sua conta para salvar o que já leu'
        : lido ? 'Lido. Clique para desmarcar'
        : mudou ? 'A redação deste artigo mudou depois da sua leitura. Clique para marcar como lido de novo'
        : 'Marcar como lido';
    });
    pintaLeiCom();
    pintaFiltroLei();
  }
  /* 0.40.0: filtro Todos / Não lidos / Lidos na página da lei (pedido do Jonatan em 03/12/2026), no desenho do
     filtro do caderno e do app. É só visual: o HTML (o que o Google vê) segue com a lei inteira. Some também o
     capítulo, o Título, o rótulo de Parte e o item do sumário que ficarem sem artigo. Visitante vê o filtro; tocar
     em Não lidos ou Lidos abre o convite para entrar (o lido mora na conta, como no app). */
  var CH_FILTRO_LEI = 'tpl-filtro-leitura';
  var filtroLei = 'all';
  try { filtroLei = localStorage.getItem(CH_FILTRO_LEI) || 'all'; } catch (e) {}
  function pintaFiltroLei() {
    var texto = document.querySelector('.tpl-lei-pg .tpl-texto');
    if (!texto) return;
    var cards = texto.querySelectorAll('article.tpl-art[data-tpl-unit]');
    if (cards.length < 2) return;
    var n = 0;
    cards.forEach(function (a) { if (leiLido(a)) n++; });
    var conta = { all: cards.length, unread: cards.length - n, read: n };
    var caixa = document.querySelector('.tpl-filtro');
    if (!caixa) {
      caixa = document.createElement('div'); caixa.className = 'tpl-filtro';
      caixa.innerHTML = '<span class="tpl-filtro__rot" id="tpl-filtro-rot">Mostrar</span><div class="tpc-filtro" role="radiogroup" aria-labelledby="tpl-filtro-rot"></div><p class="tpl-filtro__conta" role="status" aria-live="polite"></p>';
      var grupo = caixa.querySelector('.tpc-filtro');
      [['all', 'Todos', ''], ['unread', 'Não lidos', ICONE_UM], ['read', 'Lidos', ICONE_DOIS]].forEach(function (o) {
        var b = document.createElement('button'); b.type = 'button'; b.setAttribute('role', 'radio'); b.setAttribute('data-f', o[0]);
        b.className = 'tpc-filtro__botao' + (o[2] ? '' : ' tpc-filtro__todos');
        b.innerHTML = o[2] || '<span>' + o[1] + '</span>';
        b.setAttribute('data-rotulo', o[1]);
        b.addEventListener('click', function () {
          if (semSessao && o[0] !== 'all') { if (!abreLogin(b, { geral: true })) location.href = linkAppDeVolta(); return; }
          filtroLei = filtroLei === o[0] ? 'all' : o[0]; /* tocar de novo no ativo volta para Todos, como no app */
          try { localStorage.setItem(CH_FILTRO_LEI, filtroLei); } catch (e) {}
          pintaFiltroLei();
        });
        grupo.appendChild(b);
      });
      /* Setas trocam a opção, como num grupo de rádio. */
      grupo.addEventListener('keydown', function (e) {
        if (['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].indexOf(e.key) < 0) return;
        var bs = [].slice.call(grupo.querySelectorAll('button')), i = bs.indexOf(document.activeElement);
        if (i < 0) return;
        e.preventDefault();
        bs[(i + (e.key === 'ArrowLeft' || e.key === 'ArrowUp' ? bs.length - 1 : 1)) % bs.length].focus();
      });
      var grade = document.querySelector('.tpl-lei-pg .tpc-grade');
      if (!grade) return;
      grade.parentNode.insertBefore(caixa, grade);
    }
    var f = !semSessao && conta[filtroLei] ? filtroLei : 'all'; /* filtro vazio mostra todos */
    caixa.querySelectorAll('button').forEach(function (b) {
      var k = b.getAttribute('data-f'), on = f === k, q = conta[k];
      b.classList.toggle('on', on); b.classList.toggle('zero', !semSessao && !q && k !== 'all');
      b.setAttribute('aria-checked', String(on));
      b.tabIndex = on ? 0 : -1;
      b.setAttribute('aria-label', b.getAttribute('data-rotulo') + (semSessao ? '' : ' (' + q + ')'));
      b.title = semSessao && k !== 'all' ? b.getAttribute('data-rotulo') + ': entre na sua conta para filtrar pelo que já leu'
        : b.getAttribute('data-rotulo') + (semSessao ? '' : ' · ' + q + (q === 1 ? ' artigo' : ' artigos')) + (on && k !== 'all' ? '. Toque de novo para ver todos' : '');
    });
    var vis = 0;
    cards.forEach(function (a) {
      var some = f !== 'all' && ((f === 'read') !== leiLido(a));
      if (a.hidden !== some) a.hidden = some;
      if (!some) vis++;
    });
    /* Capítulos, Títulos e rótulos de Parte sem artigo visível somem junto (e o item do sumário do Título). */
    texto.querySelectorAll('p.tpl-revog').forEach(function (p) { p.hidden = f !== 'all'; });
    texto.querySelectorAll('section.tpl-tit').forEach(function (sec) {
      var cap = null, capTem = false, tem = false;
      [].forEach.call(sec.children, function (el) {
        if (el.matches('h3.tpl-cap')) { if (cap) cap.hidden = !capTem; cap = el; capTem = false; }
        else if (el.matches('article.tpl-art') && !el.hidden) { capTem = true; tem = true; }
      });
      if (cap) cap.hidden = !capTem;
      sec.hidden = !tem;
      var li = document.querySelector('.tpc-sumario a[href="#' + sec.id + '"]');
      if (li && li.parentNode) li.parentNode.classList.toggle('tpc-filtrado', !tem);
    });
    texto.querySelectorAll('p.tpl-grupo-rot').forEach(function (rot) {
      var el = rot.nextElementSibling, tem = false;
      while (el && !el.matches('p.tpl-grupo-rot')) { if (el.matches('section.tpl-tit') && !el.hidden) { tem = true; break; } el = el.nextElementSibling; }
      rot.hidden = !tem;
    });
    var msg = f === 'all' ? '' : 'Mostrando ' + vis + ' de ' + cards.length + ' artigos (' + (f === 'read' ? 'lidos' : 'não lidos') + ').';
    var st = caixa.querySelector('.tpl-filtro__conta');
    if (st.textContent !== msg) st.textContent = msg;
    mostraAlvoLei();
  }
  /* Link para um artigo ou Título escondido pelo filtro (sumário, busca, Google): volta para Todos. */
  function mostraAlvoLei() {
    var alvo = location.hash && document.getElementById(decodeURIComponent(location.hash.slice(1)));
    if (!alvo || !alvo.closest('.tpl-texto')) return;
    if (alvo.hidden || (alvo.closest('[hidden]'))) {
      filtroLei = 'all'; try { localStorage.setItem(CH_FILTRO_LEI, filtroLei); } catch (e) {}
      pintaFiltroLei(); alvo.scrollIntoView();
    }
  }
  window.addEventListener('hashchange', mostraAlvoLei);
  function carregarLei(s) {
    var cards = Array.prototype.slice.call(cardsLei()).concat(Array.prototype.slice.call(caixasLeiCom()));
    if (!cards.length) return;
    var pref = {};
    cards.forEach(function (a) { pref[a.getAttribute('data-tpl-unit').split('-art-')[0]] = 1; });
    var ler = function (s) {
      return Promise.all(Object.keys(pref).map(function (p) {
        return api(s, 'tp_records?select=id,read:data->read,rev:data->>revision,marks:data->marks,note:data->>note&kind=eq.law&id=like.' + encodeURIComponent('law:' + p + '-*') + '&limit=5000');
      }));
    };
    ler(s).catch(function (err) {
      if (String(err && err.message) !== 'jwt') throw err;
      sessaoP = renovar(s).catch(function () { return null; });
      return sessaoP.then(function (n) { if (!n) throw err; return ler(n); });
    }).then(function (grupos) {
      grupos.forEach(function (linhas) {
        (linhas || []).forEach(function (l) { LEI.lidos[l.id.replace(/^law:/, '')] = { read: l.read === true, revision: l.rev || '', marks: l.marks || [], note: l.note || '' }; });
      });
      pintaLei();
      pintaGrifosTodos();
      if (LEI.pendente) { /* entrou pelo convite do lido: conclui o clique que a pessoa já tinha dado */
        var pu = LEI.pendente.replace(/[^\w.-]/g, '');
        var art = document.querySelector('article.tpl-art[data-tpl-unit="' + pu + '"], .tpl-lido-com[data-tpl-unit="' + pu + '"]');
        LEI.pendente = '';
        if (art && !leiLido(art)) { var b = art.querySelector('.tpl-lido, .tpi-lido__botao'); if (b) b.click(); }
      }
    }).catch(function (err) { if (window.console) console.error('[tp-informativos] lido da lei:', err && err.message); pintaLei(); });
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest('.tpl-lido, .tpl-lido-com .tpi-lido__botao');
    if (!b) return;
    var art = b.closest('article.tpl-art[data-tpl-unit], .tpl-lido-com[data-tpl-unit]');
    if (!art || art.getAttribute('aria-busy') === 'true') return;
    var unit = art.getAttribute('data-tpl-unit'), rev = art.getAttribute('data-tpl-rev') || '';
    if (semSessao) {
      LEI.pendente = unit;
      if (!abreLogin(b)) location.href = linkAppDeVolta();
      return;
    }
    var antes = LEI.lidos[unit];
    var novo = !leiLido(art);
    NORMA.antes = null; /* o "Desfazer" da norma inteira vale só até o próximo clique num artigo */
    LEI.lidos[unit] = Object.assign({}, antes || {}, { read: novo, revision: rev }); pintaLei(); /* resposta imediata; desfaz se falhar */
    art.setAttribute('aria-busy', 'true');
    var rid = encodeURIComponent('law:' + unit);
    function gravar(s) {
      if (!s) throw new Error('sessao');
      return api(s, 'tp_records?select=data&kind=eq.law&id=eq.' + rid).then(function (linhas) {
        var d = Object.assign({ star: false, note: '' }, (linhas && linhas[0] && linhas[0].data) || {});
        d.law = unit; d.revision = rev; d.read = novo;
        return api(s, 'tp_records?on_conflict=user_id,id', {
          method: 'POST',
          headers: { Prefer: 'resolution=merge-duplicates,return=minimal' },
          body: JSON.stringify({ user_id: s.user.id, id: 'law:' + unit, kind: 'law', data: d })
        }).then(function () { return s; });
      });
    }
    sessao().then(function (s) {
      return Promise.resolve(gravar(s)).catch(function (err) {
        if (String(err && err.message) !== 'jwt' || !s) throw err;
        sessaoP = renovar(s).catch(function () { return null; });
        return sessaoP.then(gravar);
      });
    }).then(function (s) {
      /* O app aberto em outra aba relê os registros (mesmo aviso que o app usa entre abas). */
      try { localStorage.setItem('tchau-records-changed:' + s.user.id, String(Date.now())); } catch (e) {}
      /* Dentro do painel do app (Meu plano, Lei seca): o ✓ do chip vale na hora, como no tema do caderno. */
      if (window.parent !== window) try { window.parent.postMessage({ tp: 'lido', id: 'law:' + unit, lido: novo, em: novo ? new Date().toISOString() : '' }, location.origin); } catch (e) {}
      if (typeof window.gtag === 'function') window.gtag('event', 'lei_lido', { unit: unit, lido: novo ? 1 : 0 });
    }).catch(function (err) {
      if (window.console) console.error('[tp-informativos] falha ao salvar o lido da lei:', err && err.message);
      LEI.lidos[unit] = antes; pintaLei();
      alert(String(err && err.message) === 'sessao' || String(err && err.message) === 'jwt' ? 'Sua sessão expirou. Entre de novo e tente outra vez.' : 'Não foi possível salvar. Tente de novo.' + detalhe(err));
    }).finally(function () { art.removeAttribute('aria-busy'); });
  });

  /* 0.41.0: grifo (3 cores), sublinhado e anotação no card do artigo (pedido do Jonatan em 03/12/2026), no MESMO
     registro do app (law:<unit>, data.marks e data.note) e com as regras dele (tplg.js). Cada <p> do card traz o
     texto canônico do dispositivo (tpl_linhas_lei no PHP), então posição na tela = posição gravada.
     Segurança dos dados: cada gravação relê o registro na hora, aplica a operação sobre o que está no banco (um
     grifo feito no app depois que a página abriu não se perde), valida (sanitizeMarks) e só troca marks/note.
     Se a leitura falhar, não grava. Grifo que a redação nova não tem mais fica guardado, só não aparece. */
  var G = window.TPLG;
  var ORIGINAL = typeof WeakMap === 'function' ? new WeakMap() : null;
  function linhasDe(art) { return [].slice.call(art.querySelectorAll('.tpl-linhas > p:not(.tpl-minha-nota)')); }
  function textosDe(art) {
    return linhasDe(art).map(function (p) { return ORIGINAL && ORIGINAL.has(p) ? ORIGINAL.get(p).t : p.textContent; });
  }
  function registroLei(unit) { return LEI.lidos[unit] || {}; }
  function marksDe(unit) { var r = registroLei(unit); return G ? G.sanitizeMarks(Array.isArray(r.marks) ? r.marks : []) : []; }
  /* Envolve o trecho [s, e) da linha num <mark>, atravessando os nós de texto (rótulo em <strong>, notas em <small>). */
  function pintaTrecho(p, s, e, cria) {
    var andou = 0, w = document.createTreeWalker(p, NodeFilter.SHOW_TEXT), nos = [], n;
    while ((n = w.nextNode())) nos.push(n);
    nos.forEach(function (t) {
      var a = andou, b = andou + t.data.length; andou = b;
      if (b <= s || a >= e) return;
      var ini = Math.max(s, a) - a, fim = Math.min(e, b) - a, alvo = t;
      if (fim < alvo.data.length) alvo.splitText(fim);
      if (ini > 0) alvo = alvo.splitText(ini);
      var m = cria(); alvo.parentNode.insertBefore(m, alvo); m.appendChild(alvo);
    });
  }
  function pintaGrifos(art) {
    if (!G || !ORIGINAL) return;
    var unit = art.getAttribute('data-tpl-unit'), ps = linhasDe(art);
    if (!ps.length) return;
    ps.forEach(function (p) {
      if (ORIGINAL.has(p)) p.innerHTML = ORIGINAL.get(p).h;
      else ORIGINAL.set(p, { h: p.innerHTML, t: p.textContent });
    });
    [].forEach.call(art.querySelectorAll('.tpl-minha-nota, .tpl-nota-form'), function (el) { el.parentNode.removeChild(el); });
    if (semSessao) return;
    var textos = textosDe(art), r = registroLei(unit);
    var ok = G.anchor(marksDe(unit), textos).placed;
    /* Grifo por fora, sublinhado por dentro (mesma ordem do app). */
    ok.filter(G.isUnderline).forEach(function (m) {
      pintaTrecho(ps[m.l], m.s, m.e, function () { var el = document.createElement('mark'); el.className = 'tpl-mk u'; el.setAttribute('data-mark', m.i); el.title = 'Sublinhado. Toque para remover'; return el; });
    });
    ok.filter(function (m) { return !G.isUnderline(m); }).forEach(function (m) {
      pintaTrecho(ps[m.l], m.s, m.e, function () { var el = document.createElement('mark'); el.className = 'tpl-mk c' + m.c; el.setAttribute('data-mark', m.i); el.title = 'Grifo ' + (G.MARK_COLOR_NAMES[m.c] || 'colorido').toLowerCase() + '. Toque para trocar a cor ou remover'; return el; });
    });
    /* Anotação: cada «citação» abaixo do dispositivo de onde saiu; o resto no fim do artigo. */
    var caixa = art.querySelector('.tpl-linhas');
    G.placeNote(r.note || '', textos).forEach(function (g, k) {
      if (!g.text.trim()) return;
      var x = G.splitSeg(g.text), q = x.quote && g.line >= 0 && x.rest && G.coversLine(x.quote, textos[g.line]) ? '' : x.quote;
      var el = document.createElement('div'); el.className = 'tpl-minha-nota'; el.tabIndex = 0; el.setAttribute('role', 'button');
      el.setAttribute('data-seg', String(k)); el.title = 'Editar anotação';
      if (q) { var qq = document.createElement('q'); qq.textContent = q.length > 90 ? q.slice(0, 87) + '…' : q; el.appendChild(qq); el.appendChild(document.createTextNode(x.rest ? ' ' : '')); }
      el.appendChild(document.createTextNode(x.rest));
      el.setAttribute('aria-label', 'Sua anotação' + (q ? ' sobre «' + q + '»' : '') + ': ' + x.rest + '. Editar');
      var ref = g.line >= 0 ? ps[g.line] : null;
      if (ref) ref.parentNode.insertBefore(el, ref.nextSibling); else caixa.appendChild(el);
    });
  }
  function pintaGrifosTodos() {
    if (!G) return;
    cardsLei().forEach(function (art) {
      var r = LEI.lidos[art.getAttribute('data-tpl-unit')];
      if ((r && ((r.marks && r.marks.length) || r.note)) || art.querySelector('mark.tpl-mk, .tpl-minha-nota')) pintaGrifos(art);
    });
  }

  /* Gravação: relê o registro, aplica a operação no que está no banco e grava só marks e note. */
  function avisoGrifo(art, txt) {
    var a = art.querySelector('.tpl-grifo-aviso');
    if (!a) { a = document.createElement('p'); a.className = 'tpl-grifo-aviso'; a.setAttribute('role', 'status'); art.appendChild(a); }
    a.textContent = txt || '';
  }
  function salvaGrifo(art, op) {
    var unit = art.getAttribute('data-tpl-unit'), rev = art.getAttribute('data-tpl-rev') || '', textos = textosDe(art);
    var antes = Object.assign({}, registroLei(unit));
    var depois = op(G.sanitizeMarks(antes.marks || []), antes.note || '', textos);
    if (!depois) return;
    LEI.lidos[unit] = Object.assign({}, antes, depois); pintaGrifos(art); avisoGrifo(art, '');
    var rid = encodeURIComponent('law:' + unit);
    function gravar(s) {
      if (!s) throw new Error('sessao');
      return api(s, 'tp_records?select=data&kind=eq.law&id=eq.' + rid).then(function (linhas) {
        if (!Array.isArray(linhas)) throw new Error('leitura');
        var atual = (linhas[0] && linhas[0].data) || null;
        var d = atual ? Object.assign({}, atual) : { law: unit, revision: rev, read: false, star: false, note: '' };
        var novo = op(G.sanitizeMarks(d.marks || []), typeof d.note === 'string' ? d.note : '', textos);
        if (!novo) throw new Error('mudou');
        d.marks = G.sanitizeMarks(novo.marks);
        d.note = String(novo.note || '');
        if (!d.law) d.law = unit;
        return api(s, 'tp_records?on_conflict=user_id,id', {
          method: 'POST',
          headers: { Prefer: 'resolution=merge-duplicates,return=minimal' },
          body: JSON.stringify({ user_id: s.user.id, id: 'law:' + unit, kind: 'law', data: d })
        }).then(function () { LEI.lidos[unit] = Object.assign({}, LEI.lidos[unit] || {}, { marks: d.marks, note: d.note }); pintaGrifos(art); return s; });
      });
    }
    return sessao().then(function (s) {
      return gravar(s).catch(function (err) {
        if (String(err && err.message) !== 'jwt') throw err;
        sessaoP = renovar(s).catch(function () { return null; });
        return sessaoP.then(gravar);
      });
    }).then(function (s) {
      try { localStorage.setItem('tchau-records-changed:' + s.user.id, String(Date.now())); } catch (e) {}
      if (typeof window.gtag === 'function') window.gtag('event', 'lei_grifo', { unit: unit });
    }).catch(function (err) {
      if (window.console) console.error('[tp-informativos] falha ao salvar grifo/nota:', err && err.message);
      LEI.lidos[unit] = antes; pintaGrifos(art);
      var m = String(err && err.message);
      avisoGrifo(art, m === 'sessao' || m === 'jwt' ? 'Sua sessão expirou. Entre de novo e tente outra vez.'
        : m === 'mudou' ? 'Esta anotação mudou em outro aparelho. Recarregue a página e tente de novo.'
        : 'Não foi possível salvar. Tente de novo.' + detalhe(err));
    });
  }
  /* Operações: recebem o que está no banco e devolvem {marks, note}; null = nada a fazer. */
  function limpa(m) { return { i: m.i, l: m.l, s: m.s, e: m.e, q: m.q, c: m.c }; }
  function opAdd(ranges, c, anc) {
    return function (marks, note, textos) {
      var add = G.rangesToMarks(textos, ranges, c); if (!add.length) return null;
      var a = (anc || G.anchor)(marks, textos);
      return { marks: G.addMarks(a.placed.map(limpa), add).concat(a.lost), note: note };
    };
  }
  function opMarks(fn, anc) {
    return function (marks, note, textos) { var a = (anc || G.anchor)(marks, textos); return { marks: fn(a.placed.map(limpa)).concat(a.lost), note: note }; };
  }
  /* Troca o trecho igual a `velho` (vazio = acrescenta). Se ele não existe mais no banco, não grava por cima. */
  function opNota(velho, novo) {
    return function (marks, note) {
      var segs = G.splitNote(note), i = -1;
      if (velho) { i = segs.indexOf(velho); if (i < 0) return null; }
      return { marks: marks, note: G.replaceSeg(note, i, novo) };
    };
  }

  /* 0.9x (28/12/2026, Jonatan: "adicionar os recursos de anotação nos cadernos"): grifo, sublinhado e nota também no
     tema do caderno, com a mesma barra e as mesmas regras (tplg.js). O que muda é só onde mora e como o texto se divide:
     - Registro próprio por tema: tp_records kind "settings", id "caderno-marcas:<id do post do tema>" (o mesmo id do
       "Marcar como lido", que fica em outro registro: desmarcar o lido apaga aquele registro, nunca os grifos).
       Sem SQL: "settings" já existe e o app ignora ids que não conhece. Mesmo formato do grifo da lei ({i,l,s,e,q,c}
       e a nota com «citação»), então o app pode listar tudo no Meu caderno sem conversão.
     - As "linhas" são os blocos de texto do tema (parágrafo, item, célula...), na ordem da página. O texto do caderno é
       revisado sempre: a âncora é o trecho (q). Se o bloco mudou de lugar, anchor() acha o trecho no bloco mais
       próximo; se o trecho sumiu, o grifo continua guardado e aparece no fim do tema como "trecho que mudou", com
       opção de descartar. A nota cuja citação sumiu vai para o fim do tema, nunca se perde.
     - Dentro do app (?tp_embed=1) a barra também aparece; o "Card" vai para o app (postMessage), que liga o card ao
       tema do edital. App antigo, sem esse aviso: a barra fica sem "Card" e acima do trecho (o botão do app é embaixo). */
  var CAD = { on: false, reg: {}, appCard: false, dentroApp: window.top !== window || document.body.classList.contains('tp-embed') };
  var CAD_PREFIXO = 'caderno-marcas:', CAD_MAX_BYTES = 90000;
  var CAD_BLOCO = 'p, li, td, th, dt, dd, h3, h4, h5, h6, figcaption, blockquote, .tpc-macete, .tpc-literal > q';
  var CAD_FORA = '.tpc-tema__topo, .tpi-lido, .tpc-cta, .tpc-rel, .tpc-ponte, summary, nav, form, button, .tpl-minha-nota, .tpl-nota-form, .tpl-grifo-aviso, .tpc-minhas, .tpi-sr';
  function ehCad(art) { return !!art && art.classList.contains('tpc-tema'); }
  function idCad(art) { return art.getAttribute('data-tpc-gid') || ''; }
  function temasCad() { return [].slice.call(document.querySelectorAll('article.tpc-tema[data-tpc-gid]')); }
  function blocosCad(art) {
    return [].slice.call(art.querySelectorAll(CAD_BLOCO)).filter(function (b) {
      return !b.closest(CAD_FORA) && !b.querySelector(CAD_BLOCO);
    });
  }
  /* Âncora do caderno, mais cautelosa que a da lei (o texto do caderno é revisado o tempo todo e repete muito as mesmas
     expressões). Fora do lugar gravado, o trecho só muda de bloco quando há prova boa de que é o mesmo:
     - na mesma posição dentro do bloco, a até 15 blocos de distância (parágrafo novo antes dele só desloca o índice);
     - ou aparece uma vez só no tema e tem 20+ caracteres;
     - ou é longo (40+ caracteres): vai para a ocorrência mais próxima.
     Fora disso ("reclusão", "dolo" repetidos) vira "trecho que mudou" e fica guardado: melhor mostrar à parte que
     grifar a frase errada. */
  function anchorCad(marks, lines) {
    var placed = [], lost = [];
    marks.forEach(function (m) {
      var at = lines[m.l];
      if (at !== undefined && at.slice(m.s, m.e) === m.q) { placed.push(m); return; }
      var achados = [];
      lines.forEach(function (t, k) { var j = -1; while ((j = t.indexOf(m.q, j + 1)) >= 0) achados.push({ l: k, s: j }); });
      achados.sort(function (a, b) { return Math.abs(a.l - m.l) - Math.abs(b.l - m.l) || Math.abs(a.s - m.s) - Math.abs(b.s - m.s); });
      var mesma = achados.filter(function (a) { return a.s === m.s && Math.abs(a.l - m.l) <= 15; });
      var x = mesma.length ? mesma[0] : (achados.length === 1 && m.q.length >= 20) || (achados.length && m.q.length >= 40) ? achados[0] : null;
      if (!x) { lost.push(m); return; }
      placed.push({ i: m.i, l: x.l, s: x.s, e: x.s + m.q.length, q: m.q, c: m.c, moved: true });
    });
    return { placed: placed, lost: lost };
  }
  function ancDe(art) { return ehCad(art) ? anchorCad : G.anchor; }
  /* Citação da nota única no tema: a nota fica embaixo do 1º bloco que contém a citação, então um trecho repetido
     ("reclusão de 2 a 12 anos" no resumo e na lei) ganha palavras vizinhas até aparecer num bloco só. */
  function citacaoCad(textos, r) {
    var t = textos[r.l]; if (t === undefined) return '';
    var x = G.trimRange(t, r.s, r.e), s = x.s, e = x.e;
    function n(v) { return String(v).replace(/[\s\u00a0]+/g, ' ').trim().toLowerCase(); }
    function vezes(q) { var k = n(q), c = 0; textos.forEach(function (b) { if (n(b).indexOf(k) >= 0) c++; }); return c; }
    for (var passo = 0; passo < 40 && vezes(t.slice(s, e)) > 1 && (e - s) < 200; passo++) {
      if (e < t.length) { e++; while (e < t.length && !/\s/.test(t[e])) e++; }
      else if (s > 0) { s--; while (s > 0 && !/\s/.test(t[s - 1])) s--; }
      else break;
    }
    return t.slice(s, e).replace(/\s+/g, ' ').trim();
  }
  /* Adaptadores: a barra, a nota e o clique servem à lei e ao caderno pelas mesmas funções. */
  function linhasAlvo(art) { return ehCad(art) ? blocosCad(art) : linhasDe(art); }
  function textosAlvo(art) { return ehCad(art) ? blocosCad(art).map(function (b) { return b.textContent; }) : textosDe(art); }
  function pintaAlvo(art) { return ehCad(art) ? pintaCad(art) : pintaGrifos(art); }
  function salvaAlvo(art, op) { return ehCad(art) ? salvaCad(art, op) : salvaGrifo(art, op); }
  function registroAlvo(art) { return ehCad(art) ? (CAD.reg[idCad(art)] || {}) : registroLei(art.getAttribute('data-tpl-unit')); }
  function fimAlvo(art) { return ehCad(art) ? caixaCad(art) : art.querySelector('.tpl-linhas'); }

  /* Onde entra a nota de um bloco: logo depois dele; numa tabela, depois da tabela (div entre células quebra a grade). */
  function depoisDe(b) { return b.closest('.tpc-rolagem') || b.closest('table') || b; }
  function caixaCad(art) {
    var c = art.querySelector(':scope > .tpc-minhas');
    if (!c) {
      c = document.createElement('div'); c.className = 'tpc-minhas';
      var fim = art.querySelector(':scope > .tpc-lido--fim, :scope > .tpc-cta');
      if (fim) art.insertBefore(c, fim); else art.appendChild(c);
    }
    return c;
  }
  function tiraMarcas(art) {
    [].forEach.call(art.querySelectorAll('mark.tpl-mk'), function (m) {
      var pai = m.parentNode; if (!pai) return;
      while (m.firstChild) pai.insertBefore(m.firstChild, m);
      pai.removeChild(m); pai.normalize();
    });
    [].forEach.call(art.querySelectorAll('.tpl-minha-nota, .tpl-nota-form, .tpc-minhas'), function (el) { el.parentNode.removeChild(el); });
  }
  function pintaCad(art) {
    if (!G) return;
    tiraMarcas(art);
    if (semSessao) return;
    var r = registroAlvo(art), bs = blocosCad(art), textos = bs.map(function (b) { return b.textContent; });
    var a = anchorCad(G.sanitizeMarks(Array.isArray(r.marks) ? r.marks : []), textos);
    a.placed.filter(G.isUnderline).forEach(function (m) {
      pintaTrecho(bs[m.l], m.s, m.e, function () { var el = document.createElement('mark'); el.className = 'tpl-mk u'; el.setAttribute('data-mark', m.i); el.title = 'Sublinhado. Toque para remover'; return el; });
    });
    a.placed.filter(function (m) { return !G.isUnderline(m); }).forEach(function (m) {
      pintaTrecho(bs[m.l], m.s, m.e, function () { var el = document.createElement('mark'); el.className = 'tpl-mk c' + m.c; el.setAttribute('data-mark', m.i); el.title = 'Grifo ' + (G.MARK_COLOR_NAMES[m.c] || 'colorido').toLowerCase() + '. Toque para trocar a cor ou remover'; return el; });
    });
    G.placeNote(r.note || '', textos).forEach(function (g, k) {
      if (!g.text.trim()) return;
      var x = G.splitSeg(g.text), q = x.quote && g.line >= 0 && x.rest && G.coversLine(x.quote, textos[g.line]) ? '' : x.quote;
      var el = document.createElement('div'); el.className = 'tpl-minha-nota'; el.tabIndex = 0; el.setAttribute('role', 'button');
      el.setAttribute('data-seg', String(k)); el.title = 'Editar anotação';
      if (q) { var qq = document.createElement('q'); qq.textContent = q.length > 90 ? q.slice(0, 87) + '…' : q; el.appendChild(qq); el.appendChild(document.createTextNode(x.rest ? ' ' : '')); }
      el.appendChild(document.createTextNode(x.rest));
      el.setAttribute('aria-label', 'Sua anotação' + (q ? ' sobre «' + q + '»' : '') + ': ' + x.rest + '. Editar');
      var ref = g.line >= 0 && bs[g.line] ? depoisDe(bs[g.line]) : null;
      if (ref) ref.parentNode.insertBefore(el, ref.nextSibling); else caixaCad(art).appendChild(el);
    });
    /* Grifo cujo trecho saiu do texto na revisão: guardado e mostrado aqui, para a pessoa não perder o que marcou. */
    if (a.lost.length) {
      var box = document.createElement('div'); box.className = 'tpc-grifo-perdido';
      var t = document.createElement('p'); t.textContent = a.lost.length === 1 ? 'Um trecho que você grifou mudou na revisão deste tema:' : a.lost.length + ' trechos que você grifou mudaram na revisão deste tema:';
      var ul = document.createElement('ul'), vistos = {};
      a.lost.forEach(function (m) { if (vistos[m.i]) return; vistos[m.i] = 1; var li = document.createElement('li'); li.textContent = '«' + m.q + '»'; ul.appendChild(li); });
      var bt = document.createElement('button'); bt.type = 'button'; bt.className = 'tpc-grifo-perdido__x'; bt.textContent = 'Descartar estes grifos';
      bt.addEventListener('click', function () { salvaCad(art, function (marks, note, tx) { var b2 = anchorCad(marks, tx); return b2.lost.length ? { marks: b2.placed.map(limpa), note: note } : null; }); });
      box.appendChild(t); box.appendChild(ul); box.appendChild(bt); caixaCad(art).appendChild(box);
    }
    var cx = art.querySelector(':scope > .tpc-minhas'); if (cx && !cx.firstChild) cx.parentNode.removeChild(cx);
  }
  /* Mede como o Postgres (texto do jsonb, com espaço depois de ":" e ","): ~5% a mais que o JSON.stringify. */
  function bytesCad(d) { var s = JSON.stringify(d); try { return Math.ceil(new TextEncoder().encode(s).length * 1.08); } catch (e) { return Math.ceil(s.length * 1.2); } }
  function salvaCad(art, op) {
    var id = idCad(art), textos = textosAlvo(art), rid = encodeURIComponent(CAD_PREFIXO + id);
    if (!id) return;
    var antes = Object.assign({}, registroAlvo(art));
    var depois = op(G.sanitizeMarks(antes.marks || []), antes.note || '', textos);
    if (!depois) return;
    CAD.reg[id] = Object.assign({}, antes, depois); pintaCad(art); avisoGrifo(art, '');
    var lido = art.querySelector('.tpc-lido[data-tpi-id]');
    function gravar(s) {
      if (!s) throw new Error('sessao');
      return api(s, 'tp_records?select=data&kind=eq.settings&id=eq.' + rid).then(function (linhas) {
        if (!Array.isArray(linhas)) throw new Error('leitura');
        var atual = (linhas[0] && linhas[0].data) || null;
        var d = atual ? Object.assign({}, atual) : { v: 1, tema: Number(id) };
        var novo = op(G.sanitizeMarks(d.marks || []), typeof d.note === 'string' ? d.note : '', textos);
        if (!novo) throw new Error('mudou');
        d.marks = G.sanitizeMarks(novo.marks); d.note = String(novo.note || '');
        d.tema = Number(id); d.em = new Date().toISOString();
        if (lido) { d.titulo = lido.getAttribute('data-tpi-titulo') || ''; d.url = lido.getAttribute('data-tpi-url') || ''; }
        var fim = function () { CAD.reg[id] = { marks: d.marks, note: d.note }; pintaCad(art); return s; };
        /* Tudo apagado: o registro sai do banco (não fica um vazio por tema). */
        if (!d.marks.length && !d.note.trim()) return atual ? api(s, 'tp_records?kind=eq.settings&id=eq.' + rid, { method: 'DELETE' }).then(fim) : fim();
        if (bytesCad(d) > CAD_MAX_BYTES) throw new Error('grande');
        return api(s, 'tp_records?on_conflict=user_id,id', {
          method: 'POST',
          headers: { Prefer: 'resolution=merge-duplicates,return=minimal' },
          body: JSON.stringify({ user_id: s.user.id, id: CAD_PREFIXO + id, kind: 'settings', data: d })
        }).then(fim);
      });
    }
    return sessao().then(function (s) {
      return gravar(s).catch(function (err) {
        if (String(err && err.message) !== 'jwt') throw err;
        sessaoP = renovar(s).catch(function () { return null; });
        return sessaoP.then(gravar);
      });
    }).then(function (s) {
      try { localStorage.setItem('tchau-records-changed:' + s.user.id, String(Date.now())); } catch (e) {}
      if (typeof window.gtag === 'function') window.gtag('event', 'caderno_grifo', { tema: id, dentro_app: CAD.dentroApp ? 1 : 0 });
    }).catch(function (err) {
      if (window.console) console.error('[tp-informativos] falha ao salvar grifo/nota do caderno:', err && err.message);
      CAD.reg[id] = antes; pintaCad(art);
      var m = String(err && err.message);
      avisoGrifo(art, m === 'sessao' || m === 'jwt' ? 'Sua sessão expirou. Entre de novo e tente outra vez.'
        : m === 'mudou' ? 'Esta anotação mudou em outro aparelho. Recarregue a página e tente de novo.'
        : m === 'grande' ? 'Este tema chegou ao limite de grifos e anotações. Apague alguma para continuar.'
        : 'Não foi possível salvar. Tente de novo.' + detalhe(err));
    });
  }
  function carregarCad(s) {
    if (!CAD.on) return;
    var ids = temasCad().map(idCad), grupos = [];
    for (var k = 0; k < ids.length; k += 40) grupos.push(ids.slice(k, k + 40));
    var ler = function (s) {
      return Promise.all(grupos.map(function (g) {
        var lista = g.map(function (x) { return '"' + CAD_PREFIXO + x + '"'; }).join(',');
        return api(s, 'tp_records?select=id,marks:data->marks,note:data->>note&kind=eq.settings&id=in.(' + encodeURIComponent(lista) + ')');
      }));
    };
    ler(s).catch(function (err) {
      if (String(err && err.message) !== 'jwt') throw err;
      sessaoP = renovar(s).catch(function () { return null; });
      return sessaoP.then(function (n) { if (!n) throw err; return ler(n); });
    }).then(function (res) {
      res.forEach(function (linhas) { (linhas || []).forEach(function (l) { CAD.reg[l.id.slice(CAD_PREFIXO.length)] = { marks: l.marks || [], note: l.note || '' }; }); });
      temasCad().forEach(function (art) { var r = CAD.reg[idCad(art)]; if (r && ((r.marks && r.marks.length) || r.note)) pintaCad(art); });
    }).catch(function (err) { if (window.console) console.error('[tp-informativos] grifos do caderno:', err && err.message); });
  }
  if (G && ORIGINAL) {
    [].forEach.call(document.querySelectorAll('article.tpc-tema:not(.tpc-tema--curto)'), function (art) {
      var b = art.querySelector('.tpc-lido[data-tpi-id]');
      if (b) { art.setAttribute('data-tpc-gid', b.getAttribute('data-tpi-id')); art.classList.add('tpc-grifavel'); CAD.on = true; }
    });
    if (CAD.on) document.documentElement.setAttribute('data-tpc-grifo', '1');
  }
  /* O app novo marca o documento do iframe (data-tp-app-card) quando sabe receber o card do trecho. */
  function appRecebeCard() { return CAD.dentroApp && document.documentElement.hasAttribute('data-tp-app-card'); }
  /* Card do trecho no caderno: fora do app, a janela do site (a mesma do botão "Criar card"); no app, o card do app. */
  function cardCad(art, st) {
    var texto = String(st.texto || '').replace(/[ \t\u00a0]+/g, ' ').replace(/\s*\n\s*/g, '\n').trim().slice(0, 6000);
    var h = art.querySelector('.tpc-tema__titulo'), titulo = ((h && h.firstChild && h.firstChild.textContent) || document.title || '').trim();
    fechaBarra(true);
    if (!texto) return;
    if (CAD.dentroApp) {
      if (appRecebeCard()) try { window.parent.postMessage({ tp: 'card-trecho', text: texto, title: titulo }, location.origin); } catch (e) {}
      return;
    }
    var cfg = C.card || {};
    CARD.abre({ type: 'basic', front: '', back: texto, deck: cfg.deck || 'Geral', source: { kind: 'free', title: titulo }, origem: 'caderno' }, null);
  }

  /* Barra única de grifo: aparece ao selecionar texto de um artigo ou ao tocar num grifo. Visitante vê a barra e,
     ao escolher, recebe o convite para entrar (o grifo mora na conta, como no app). */
  var BAR = null, barEstado = null, COR_CH = 'tp-law:markColor';
  function ultimaCor() { try { var c = Number(localStorage.getItem(COR_CH)); return G.MARK_COLOR_CODES.indexOf(c) >= 0 ? c : 0; } catch (e) { return 0; } }
  function grosso() { return typeof matchMedia === 'function' && matchMedia('(pointer: coarse)').matches; }
  function montaBarra() {
    BAR = document.createElement('div'); BAR.className = 'tpl-gbar'; BAR.setAttribute('role', 'toolbar'); BAR.hidden = true;
    BAR.addEventListener('mousedown', function (e) { e.preventDefault(); });
    BAR.addEventListener('keydown', function (e) { if (e.key === 'Escape') fechaBarra(true); });
    document.body.appendChild(BAR);
    BAR.addEventListener('click', function (e) {
      var b = e.target.closest('button'); if (!b || !barEstado) return;
      var st = barEstado, acao = b.getAttribute('data-a'), art = st.art;
      if (semSessao) { if (!abreLogin(b, { geral: true })) location.href = linkAppDeVolta(); return; }
      if (acao === 'cor') {
        var c = Number(b.getAttribute('data-c'));
        try { localStorage.setItem(COR_CH, String(c)); } catch (er) {}
        if (st.modo === 'sel') salvaAlvo(art, opAdd(st.ranges, c, ancDe(art)));
        else if (st.hl) salvaAlvo(art, opMarks(function (ms) { return G.recolorMark(ms, st.hl.id, c); }, ancDe(art)));
        else if (st.ul) salvaAlvo(art, opMarks(function (ms) { return G.copyMark(ms, st.ul, c); }, ancDe(art)));
      } else if (acao === 'sub') {
        if (st.modo === 'sel') salvaAlvo(art, opAdd(st.ranges, G.UNDERLINE, ancDe(art)));
        else if (st.ul) salvaAlvo(art, opMarks(function (ms) { return G.removeMark(ms, st.ul); }, ancDe(art)));
        else if (st.hl) salvaAlvo(art, opMarks(function (ms) { return G.copyMark(ms, st.hl.id, G.UNDERLINE); }, ancDe(art)));
      } else if (acao === 'rem') {
        salvaAlvo(art, opMarks(function (ms) { if (st.hl) ms = G.removeMark(ms, st.hl.id); if (st.ul) ms = G.removeMark(ms, st.ul); return ms; }, ancDe(art)));
      } else if (acao === 'card' && ehCad(art)) {
        cardCad(art, st);
        return;
      } else if (acao === 'card') {
        var tx = textosDe(art), frente = G.clozeDeLinhas ? G.clozeDeLinhas(tx, st.ranges) : '';
        var rot = ((art.querySelector('h4 .tpi-sr') || {}).textContent || '').replace(/\s*·\s*$/, '').trim();
        var cfg = C.card || {};
        fechaBarra(true);
        CARD.abre({ type: 'cloze', front: frente || st.texto.trim(), back: '', deck: cfg.deck || 'Lei seca', origem: 'lei',
          source: { kind: 'law', law: art.getAttribute('data-tpl-unit'), label: rot, title: cfg.deck || '', revision: art.getAttribute('data-tpl-rev') || '' } }, b);
        return;
      } else if (acao === 'nota') {
        var q = String(st.texto || '').trim().replace(/\s+/g, ' ');
        if (ehCad(art) && st.ranges && st.ranges.length) q = citacaoCad(textosAlvo(art), st.ranges[0]) || q;
        else if (ehCad(art) && st.modo === 'mark') {
          /* Tocou num grifo do caderno: a nota é sobre o trecho grifado (30/12/2026). */
          var mid = st.hl ? st.hl.id : st.ul, tx = textosAlvo(art);
          var pm = anchorCad(G.sanitizeMarks(registroAlvo(art).marks || []), tx).placed.filter(function (m) { return m.i === mid; })[0];
          q = pm ? citacaoCad(tx, { l: pm.l, s: pm.s, e: pm.e }) : '';
          if (!q) { fechaBarra(true); return; }
        }
        fechaBarra(true);
        abreNota(art, '', q, G.findLine(q, textosAlvo(art)));
        return;
      }
      fechaBarra(true);
    });
  }
  function fechaBarra(limpaSel) {
    if (BAR) BAR.hidden = true;
    barEstado = null;
    if (limpaSel) { var s = window.getSelection && window.getSelection(); if (s) s.removeAllRanges(); }
  }
  function mostraBarra(st, rect) {
    if (!BAR) montaBarra();
    barEstado = st;
    var cor = st.modo === 'mark' ? (st.hl ? st.hl.c : -1) : ultimaCor(), subOn = st.modo === 'mark' && !!st.ul;
    var h = '<span class="tpl-gbar__rot" aria-hidden="true">✎<em>Grifar</em></span>';
    G.MARK_COLOR_CODES.forEach(function (c) {
      var n = G.MARK_COLOR_NAMES[c];
      var rot = (st.modo === 'sel' || !st.hl ? 'Grifar em ' : 'Trocar para ') + n.toLowerCase();
      h += '<button type="button" class="tpl-gbar__cor c' + c + (c === cor ? ' on' : '') + '" data-a="cor" data-c="' + c + '" aria-label="' + rot + '" title="' + rot + '"' + (st.modo === 'mark' ? ' aria-pressed="' + (c === cor) + '"' : '') + '><i aria-hidden="true"></i></button>';
    });
    var rs = subOn ? 'Tirar sublinhado' : 'Sublinhar';
    h += '<button type="button" class="tpl-gbar__sub' + (subOn ? ' on' : '') + '" data-a="sub" aria-label="' + rs + '" title="' + rs + '"' + (st.modo === 'mark' ? ' aria-pressed="' + subOn + '"' : '') + '>S</button><span class="tpl-gbar__sep" aria-hidden="true"></span>';
    h += st.modo === 'sel'
      ? '<button type="button" data-a="nota" aria-label="Anotar sobre o trecho" title="Anotar sobre o trecho">✍<span>Nota</span></button>'
        + (!ehCad(st.art) || !CAD.dentroApp || appRecebeCard() ? '<button type="button" data-a="card" aria-label="Criar flashcard do trecho" title="Criar flashcard do trecho">▤<span>Card</span></button>' : '')
      : (ehCad(st.art) ? '<button type="button" data-a="nota" aria-label="Anotar sobre o trecho grifado" title="Anotar sobre o trecho grifado">✍<span>Nota</span></button>' : '')
        + '<button type="button" data-a="rem" aria-label="Remover destaque" title="Remover destaque">✕<span>Remover</span></button>';
    BAR.innerHTML = h;
    /* Caderno (30/12/2026, Jonatan: "grifar nos cadernos está sem anotação"): no tema aberto no app o iframe tem menos
       de 760 px e a barra virava só ícones; "✍" sozinho não dizia que ali se anota. Ver tpc.css (.tpl-gbar--cad). */
    BAR.classList.toggle('tpl-gbar--cad', ehCad(st.art));
    BAR.setAttribute('aria-label', st.modo === 'sel' ? 'Grifar o trecho selecionado' : 'Destaque');
    BAR.hidden = false; BAR.style.visibility = 'hidden'; BAR.style.left = '0px'; BAR.style.top = '0px';
    var w = BAR.offsetWidth, hh = BAR.offsetHeight, vw = window.innerWidth, vh = window.innerHeight;
    /* No toque, a barra vai abaixo do trecho para não brigar com o menu do sistema (copiar, selecionar tudo). */
    /* Caderno no app antigo: o botão "Criar card deste trecho" do app fica embaixo do trecho, então a barra vai em cima. */
    var acima = st.modo === 'sel' && ehCad(st.art) && CAD.dentroApp && !appRecebeCard() && rect.top - hh - 10 >= 8;
    var baixo = !acima && (grosso() || rect.top - hh - 10 < 70), y = baixo ? rect.bottom + 10 : rect.top - hh - 10;
    if (baixo && y + hh > vh - 8) y = Math.max(8, rect.top - hh - 10);
    BAR.style.left = Math.min(vw - w - 8, Math.max(8, rect.left + rect.width / 2 - w / 2)) + 'px';
    BAR.style.top = y + 'px'; BAR.style.visibility = '';
  }
  function posicao(p, node, off) { var r = document.createRange(); r.setStart(p, 0); r.setEnd(node, off); return r.toString().length; }
  function leSelecao() {
    var sel = window.getSelection && window.getSelection();
    var fora = function () { if (barEstado && barEstado.modo === 'sel') fechaBarra(false); };
    if (!sel || !sel.rangeCount || sel.isCollapsed) return fora();
    var r = sel.getRangeAt(0), ini = r.startContainer.nodeType === 1 ? r.startContainer : r.startContainer.parentElement;
    var caixa = ini && ini.closest && ini.closest('.tpl-linhas'), art = caixa && caixa.closest('article.tpl-art[data-tpl-unit]');
    if (!caixa || !art || !caixa.contains(r.endContainer)) {
      /* Tema do caderno: a seleção começa num bloco de texto e termina no mesmo tema. */
      art = CAD.on && ini && ini.closest ? ini.closest('article.tpc-tema[data-tpc-gid]') : null;
      if (!art || ini.closest(CAD_FORA) || !art.contains(r.endContainer)) return fora();
    }
    var ranges = [];
    linhasAlvo(art).forEach(function (p, l) {
      if (!r.intersectsNode(p)) return;
      var len = p.textContent.length;
      var s = p.contains(r.startContainer) ? posicao(p, r.startContainer, r.startOffset) : 0;
      var e = p.contains(r.endContainer) ? posicao(p, r.endContainer, r.endOffset) : len;
      if (e > s) ranges.push({ l: l, s: s, e: e });
    });
    if (!ranges.length) return fora();
    mostraBarra({ modo: 'sel', art: art, ranges: ranges, texto: sel.toString() }, r.getBoundingClientRect());
  }
  /* Formulário da anotação: no lugar do trecho (editar) ou abaixo do dispositivo da citação (nova). */
  function editaNota(el) {
    var art = el.closest('article.tpl-art[data-tpl-unit], article.tpc-tema[data-tpc-gid]'); if (!art) return;
    var segs = G.splitNote(registroAlvo(art).note || ''), velho = segs[Number(el.getAttribute('data-seg'))];
    if (velho === undefined) return;
    var x = G.splitSeg(velho);
    abreNota(art, velho, x.quote, -2, el, x.rest);
  }
  function abreNota(art, velho, quote, linha, noLugar, semente) {
    [].forEach.call(art.querySelectorAll('.tpl-nota-form'), function (f) { f.parentNode.removeChild(f); });
    var f = document.createElement('form'); f.className = 'tpl-nota-form';
    var id = 'tpl-nota-' + Math.random().toString(36).slice(2, 8);
    f.innerHTML = (quote ? '<p></p>' : '') + '<label class="tpi-sr" for="' + id + '">Sua anotação</label><textarea id="' + id + '" maxlength="4000"></textarea>'
      + '<div><button type="submit" class="tpl-nota-salvar">Salvar nota</button><button type="button" data-a="cancelar">Cancelar</button>' + (velho ? '<button type="button" data-a="apagar">Apagar</button>' : '') + '</div>';
    if (quote) f.querySelector('p').textContent = 'Sobre «' + (quote.length > 120 ? quote.slice(0, 117) + '…' : quote) + '»';
    var ta = f.querySelector('textarea'); ta.value = semente || '';
    ta.placeholder = quote ? 'Sua anotação sobre este trecho' : 'Sua anotação sobre este artigo';
    if (noLugar) noLugar.parentNode.replaceChild(f, noLugar);
    else { var ps = linhasAlvo(art), ref = linha >= 0 ? ps[linha] : null; if (ref && ehCad(art)) ref = depoisDe(ref); if (ref) ref.parentNode.insertBefore(f, ref.nextSibling); else fimAlvo(art).appendChild(f); }
    ta.focus(); ta.setSelectionRange(ta.value.length, ta.value.length);
    function fecha() { pintaAlvo(art); }
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      if (semSessao) { if (!abreLogin(ta, { geral: true })) location.href = linkAppDeVolta(); return; }
      var novo = G.joinSeg(quote || '', ta.value);
      if (!velho && !novo) { fecha(); return; }
      salvaAlvo(art, opNota(velho, novo));
    });
    f.addEventListener('click', function (e) {
      var b = e.target.closest('button[data-a]'); if (!b) return;
      if (b.getAttribute('data-a') === 'apagar') salvaAlvo(art, opNota(velho, '')); else fecha();
    });
    f.addEventListener('keydown', function (e) { if (e.key === 'Escape') { e.preventDefault(); fecha(); } });
  }
  if (G && ORIGINAL && (document.querySelector('.tpl-linhas') || CAD.on)) {
    var tSel = 0;
    document.addEventListener('selectionchange', function () { clearTimeout(tSel); tSel = setTimeout(leSelecao, grosso() ? 250 : 60); });
    document.addEventListener('click', function (e) {
      if (BAR && BAR.contains(e.target)) return;
      var m = e.target.closest && e.target.closest('mark.tpl-mk');
      var sel = window.getSelection && window.getSelection();
      if (m && (!sel || sel.isCollapsed) && !semSessao) {
        var art = m.closest('article.tpl-art[data-tpl-unit], article.tpc-tema[data-tpc-gid]');
        if (art && ehCad(art) && e.target.closest('a[href]')) art = null; /* grifo num link do caderno: o link vale */
        var hl = e.target.closest('mark.tpl-mk:not(.u)'), ul = e.target.closest('mark.tpl-mk.u');
        if (art) {
          mostraBarra({ modo: 'mark', art: art, hl: hl ? { id: hl.getAttribute('data-mark'), c: Number((hl.className.match(/c(\d)/) || [0, 0])[1]) } : null, ul: ul ? ul.getAttribute('data-mark') : null }, m.getBoundingClientRect());
          return;
        }
      }
      var n = e.target.closest && e.target.closest('.tpl-minha-nota');
      if (n) { editaNota(n); return; }
      if (barEstado && barEstado.modo === 'mark') fechaBarra(false);
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && barEstado) fechaBarra(false);
      var n = e.target.closest && e.target.closest('.tpl-minha-nota');
      if (n && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); editaNota(n); }
    });
    window.addEventListener('scroll', function () { if (barEstado) { if (barEstado.modo === 'mark') fechaBarra(false); else leSelecao(); } }, { passive: true });
  }

  /* Card do trecho (Jonatan 14/12/2026, o mesmo do app): selecionar um trecho e criar o flashcard ali mesmo, com o
     baralho decidido pela origem (C.card, posto pelo PHP): lei seca = nome da lei (como o app), caderno = disciplina,
     julgado = "<ramo>::Informativos" (como "Adicionar ao app"). Baralho com nome de disciplina entra nessa disciplina
     no Estudo inteligente. Grava em tp_records kind "flashcard", no formato do app (cardData em src/platform/api.ts).
     Na lei seca o botão fica na barra de grifo (cloze do trecho, como no app); no caderno e no julgado, um botão
     pequeno aparece junto da seleção, só para quem entrou. A janela fica no canto (não cobre o texto) para dar para
     copiar mais coisa enquanto escreve. No painel do app (?tp_embed=1) não aparece: lá o app tem o dele. */
  var CARD = (function () {
    var cfg = C.card || null, painel = null, dados = null, volta = null, botao = null, selAtual = '';
    var dentroApp = window.top !== window || document.body.classList.contains('tp-embed');
    function uid() {
      if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
      return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) { var r = Math.random() * 16 | 0; return (c === 'x' ? r : (r & 3 | 8)).toString(16); });
    }
    function monta() {
      painel = document.createElement('section'); painel.className = 'tpk-card'; painel.hidden = true;
      painel.setAttribute('role', 'dialog'); painel.setAttribute('aria-labelledby', 'tpk-tit');
      painel.innerHTML = '<header><h2 id="tpk-tit">Novo flashcard</h2><button type="button" class="tpk-x" data-a="fechar" aria-label="Fechar">✕</button></header>'
        + '<form><p class="tpk-dica"></p>'
        + '<label for="tpk-frente">Frente</label><textarea id="tpk-frente" rows="4" maxlength="6000"></textarea>'
        + '<label for="tpk-verso">Verso</label><textarea id="tpk-verso" rows="4" maxlength="6000"></textarea>'
        + '<p class="tpk-deck"></p><p class="tpk-estado" role="status" aria-live="polite"></p>'
        + '<div class="tpk-acoes"><button type="submit" class="tpk-salvar">Salvar card</button><button type="button" data-a="fechar">Fechar</button></div></form>';
      document.body.appendChild(painel);
      painel.addEventListener('click', function (e) { var b = e.target.closest('[data-a="fechar"]'); if (b) fecha(); });
      painel.addEventListener('keydown', function (e) { if (e.key === 'Escape') { e.preventDefault(); fecha(); } });
      painel.querySelector('form').addEventListener('submit', function (e) { e.preventDefault(); salva(); });
    }
    function abre(d, origem) {
      if (semSessao || !lerSessao()) { if (!abreLogin(origem, { geral: true })) location.href = linkAppDeVolta(); return; }
      if (!painel) monta();
      dados = d; volta = origem || null;
      var cloze = d.type === 'cloze', f = painel.querySelector('#tpk-frente'), v = painel.querySelector('#tpk-verso');
      painel.querySelector('.tpk-dica').textContent = cloze
        ? 'O trecho entre [[ ]] vira lacuna. Ajuste se quiser; o verso é opcional.'
        : 'Escreva na frente a pergunta que este trecho responde.';
      f.value = d.front || ''; v.value = d.back || '';
      f.placeholder = cloze ? '' : 'Ex.: o que caracteriza…?';
      v.placeholder = cloze ? 'Comentário (opcional)' : '';
      painel.querySelector('.tpk-deck').textContent = 'Vai para o baralho ' + (d.deck || 'Geral') + '. Ele entra na sua revisão no app.';
      var est = painel.querySelector('.tpk-estado'); est.textContent = '';
      var sv = painel.querySelector('.tpk-salvar'); sv.disabled = false; sv.textContent = 'Salvar card';
      painel.hidden = false;
      (cloze ? f : (f.value ? v : f)).focus();
      if (typeof window.gtag === 'function') window.gtag('event', 'card_trecho_abrir', { origem: d.origem || '', pagina: location.pathname });
    }
    function fecha() { if (painel) painel.hidden = true; dados = null; if (volta && volta.focus && document.contains(volta)) volta.focus(); volta = null; }
    function salva() {
      if (!dados) return;
      var f = painel.querySelector('#tpk-frente').value.trim(), v = painel.querySelector('#tpk-verso').value.trim();
      var est = painel.querySelector('.tpk-estado'), sv = painel.querySelector('.tpk-salvar');
      var cloze = dados.type === 'cloze';
      if (!f) { est.textContent = 'Escreva a frente do card.'; return; }
      if (cloze && !/\[\[.+?\]\]/.test(f)) { est.textContent = 'Marque ao menos um trecho entre [[ ]] como lacuna.'; return; }
      if (!cloze && !v) { est.textContent = 'Escreva o verso do card.'; return; }
      var d = dados, linha = function (s) {
        return { user_id: s.user.id, id: 'card:' + uid(), kind: 'flashcard', data: {
          type: d.type, front: f, back: v, deck: d.deck || 'Geral', topic: '', tags: [], source: d.source || { kind: 'free' },
          suspended: false, srs: srsNovo(), log: [] } };
      };
      var grava = function (s) { return api(s, 'tp_records?on_conflict=user_id,id', { method: 'POST', headers: { Prefer: 'return=minimal' }, body: JSON.stringify(linha(s)) }); };
      sv.disabled = true; sv.textContent = 'Salvando…'; est.textContent = '';
      sessao().then(function (s) {
        if (!s) throw new Error('sessao');
        return grava(s).catch(function (err) {
          if (String(err && err.message) !== 'jwt') throw err;
          sessaoP = renovar(s).catch(function () { return null; });
          return sessaoP.then(function (n) { if (!n) throw err; s = n; return grava(n); });
        }).then(function () { return s; });
      }).then(function (s) {
        try { localStorage.setItem('tchau-records-changed:' + s.user.id, String(Date.now())); } catch (e) {}
        dados = null; sv.textContent = 'Card salvo';
        est.innerHTML = 'Card salvo nos seus Flashcards. <a href="' + linkApp() + '">Ver no app</a>';
        if (typeof window.gtag === 'function') window.gtag('event', 'card_trecho_salvar', { origem: d.origem || '', pagina: location.pathname });
      }).catch(function (err) {
        if (window.console) console.error('[tp-informativos] falha ao salvar o card:', err && err.message);
        sv.disabled = false; sv.textContent = 'Salvar card';
        est.textContent = /^(jwt|sessao)$/.test(String(err && err.message)) ? 'Sua sessão expirou. Entre de novo no app e volte aqui.' : 'Não deu para salvar agora. Tente de novo.' + detalhe(err);
      });
    }

    /* Caderno e julgado: botão junto da seleção. */
    var FORA = 'input, textarea, select, button, nav, form, .tpk-card, .tpk-btn, .tpl-gbar, .tpl-linhas, .tpc-sumario, .tpi-dialogo, dialog, .tpc-grifavel';
    function escopo(no) {
      var el = no && (no.nodeType === 1 ? no : no.parentElement);
      if (!el || !el.closest || el.closest(FORA)) return null;
      return el.closest('.tpc, .entry-content');
    }
    function tituloDe(no) {
      var el = no && (no.nodeType === 1 ? no : no.parentElement), tema = el && el.closest && el.closest('article.tpc-tema');
      var h = tema && tema.querySelector('.tpc-tema__titulo');
      return ((h ? h.firstChild && h.firstChild.textContent : '') || cfg.title || document.title || '').trim();
    }
    function esconde() { if (botao) botao.hidden = true; selAtual = ''; }
    function le() {
      var sel = window.getSelection && window.getSelection();
      if (!sel || !sel.rangeCount || sel.isCollapsed) return esconde();
      var r = sel.getRangeAt(0), a = escopo(r.startContainer);
      if (!a || escopo(r.endContainer) !== a) return esconde();
      var t = sel.toString().replace(/[ \t ]+/g, ' ').replace(/\s*\n\s*/g, '\n').trim();
      if (t.length < 3) return esconde();
      selAtual = t.slice(0, 6000);
      if (!botao) {
        botao = document.createElement('button'); botao.type = 'button'; botao.className = 'tpk-btn'; botao.hidden = true;
        botao.innerHTML = '<span aria-hidden="true">▤</span> Criar card';
        botao.setAttribute('aria-label', 'Criar flashcard do trecho selecionado');
        botao.addEventListener('mousedown', function (e) { e.preventDefault(); });
        botao.addEventListener('click', function () {
          var s = window.getSelection && window.getSelection(), no = s && s.rangeCount ? s.getRangeAt(0).startContainer : null;
          var titulo = tituloDe(no), texto = selAtual;
          var src = cfg.kind === 'informativo'
            ? { kind: 'informativo', url: cfg.url || '', title: cfg.title || titulo, label: cfg.label || '' }
            : { kind: 'free', title: titulo };
          esconde(); if (s) s.removeAllRanges();
          abre({ type: 'basic', front: '', back: texto, deck: cfg.deck || 'Geral', source: src, origem: cfg.kind || 'caderno' }, null);
        });
        document.body.appendChild(botao);
      }
      var rect = r.getBoundingClientRect(), vw = window.innerWidth, vh = window.innerHeight;
      botao.hidden = false; botao.style.visibility = 'hidden';
      var w = botao.offsetWidth, hh = botao.offsetHeight;
      var baixo = grosso() || rect.top - hh - 10 < 70, y = baixo ? rect.bottom + 10 : rect.top - hh - 10;
      if (baixo && y + hh > vh - 8) y = Math.max(8, rect.top - hh - 10);
      botao.style.left = Math.min(vw - w - 8, Math.max(8, rect.left + rect.width / 2 - w / 2)) + 'px';
      botao.style.top = y + 'px'; botao.style.visibility = '';
    }
    if (cfg && !dentroApp && cfg.kind !== 'law' && lerSessao()) {
      var tK = 0;
      document.addEventListener('selectionchange', function () { clearTimeout(tK); tK = setTimeout(le, grosso() ? 250 : 80); });
      window.addEventListener('scroll', function () { if (botao && !botao.hidden) le(); }, { passive: true });
    }
    return { abre: abre };
  })();

  function carregar(s) {
    carregarLei(s);
    carregarCad(s);
    /* 0.16.0: traz também quando foi lido (data.readAt; sem ele, a criação do registro), para o selo "Atualizado". */
    var ler = function (s) { return api(s, 'tp_records?select=id,r:data->>readAt,c:created_at&kind=eq.' + KIND + '&limit=5000'); };
    return ler(s).catch(function (err) {
      if (String(err && err.message) !== 'jwt') throw err;
      sessaoP = renovar(s).catch(function () { return null; });
      return sessaoP.then(function (n) { if (!n) throw err; return ler(n); });
    }).then(function (linhas) {
      (linhas || []).forEach(function (l) { lidos[l.id.replace(KIND + ':', '')] = String(l.r || l.c || '1'); });
      pintaTudo();
      concluiPendente();
      return checaApp(s);
    }).catch(function () { pintaTudo(); mostraApp(); });
  }
  sessao().then(function (s) { pintaConta(s); return s ? carregar(s) : semConta(); });
  /* 0.9.1: conteúdo inserido depois (prévia do caderno) pede para repintar os marcadores de lido. */
  document.addEventListener('tpi:repintar', function () {
    sessao().then(function (s) { if (s && !semSessao) pintaTudo(); else semConta(); });
  });

  /* 0.10.0: a pessoa vê se entrou. Três estados, decididos aqui (o HTML é o mesmo para todos, fica em cache
     e é o que o Google vê): sem conta, visitante (sessão anônima do app: salva só neste aparelho) e com conta.
     - Topo: o cabeçalho é do tema (editor do site), achado pelo botão "Estudar" (a.tp-nav-cta). Se ele sumir,
       só o aviso perto das ações continua.
     - Aviso perto das ações (lido / flashcards / sumário do caderno), um por página. */
  var estadoConta = 'fora';
  function nomeDe(u) {
    var m = (u && u.user_metadata) || {};
    var n = String(m.full_name || m.name || m.given_name || '').trim().split(/\s+/)[0];
    return n || String((u && u.email) || '').split('@')[0] || 'você';
  }
  function mascara(email) {
    var p = String(email || '').split('@');
    return p.length === 2 ? p[0].slice(0, 2) + '•••@' + p[1] : '';
  }
  function linkAppDeVolta() { var a = document.createElement('a'); a.href = C.appUrl; linkDeVolta(a); return a.href; }
  function pintaConta(s) {
    estadoConta = !s ? 'fora' : (s.user && s.user.is_anonymous ? 'visitante' : 'conta');
    document.documentElement.setAttribute('data-tpi-conta', estadoConta);
    try { pintaTopo(s); } catch (e) {}
    try { pintaStatus(s); } catch (e) {}
  }
  function pintaTopo(s) {
    document.querySelectorAll('a.tp-nav-cta').forEach(function (cta) {
      var pai = cta.parentNode;
      pai.querySelectorAll('.tpi-nav-entrar, .tpi-nav-conta').forEach(function (x) { x.remove(); });
      if (!cta.getAttribute('data-tpi-txt')) cta.setAttribute('data-tpi-txt', cta.innerHTML);
      cta.innerHTML = cta.getAttribute('data-tpi-txt');
      if (estadoConta === 'fora') {
        var e = document.createElement('a');
        e.className = 'tpi-nav-entrar'; e.href = linkAppDeVolta(); e.textContent = 'Entrar';
        e.addEventListener('click', function (ev) { if (abreLogin(e, { geral: true })) ev.preventDefault(); });
        /* mesmo tamanho de letra e altura do "Estudar" do tema, seja qual for o estilo do cabeçalho */
        var cs = getComputedStyle(cta);
        e.style.fontSize = cs.fontSize; e.style.fontFamily = cs.fontFamily; e.style.minHeight = cta.offsetHeight + 'px';
        pai.insertBefore(e, cta);
        return;
      }
      /* Com sessão: só o botão da conta ao lado. O "Estudar" fica igual para todos e em todas as páginas
         (0.68.2): o rótulo trocado só nas páginas com este script deixava o mesmo botão com dois textos e
         larguras pelo site, e empurrava o cabeçalho depois de carregar. */
      var mc = menuConta(s), bt = mc.querySelector('.tpi-nav-conta__botao');
      bt.style.fontFamily = getComputedStyle(cta).fontFamily;
      pai.insertBefore(mc, cta);
    });
  }
  function menuConta(s) {
    var u = s.user, visitante = estadoConta === 'visitante';
    var box = document.createElement('div'); box.className = 'tpi-nav-conta';
    var b = document.createElement('button'); b.type = 'button'; b.className = 'tpi-nav-conta__botao' + (visitante ? ' is-visitante' : '');
    b.setAttribute('aria-expanded', 'false'); b.setAttribute('aria-haspopup', 'true');
    if (visitante) {
      b.innerHTML = '<span class="tpi-nav-conta__ponto" aria-hidden="true"></span><span class="tpi-nav-conta__rotulo">Visitante</span>';
      b.setAttribute('aria-label', 'Modo visitante: ver opções');
    } else {
      b.textContent = nomeDe(u).charAt(0).toUpperCase();
      b.setAttribute('aria-label', 'Sua conta: ' + nomeDe(u));
    }
    var m = document.createElement('div'); m.className = 'tpi-nav-conta__menu'; m.hidden = true;
    var topo = document.createElement('p'); topo.className = 'tpi-nav-conta__quem';
    var forte = document.createElement('strong');
    forte.textContent = visitante ? 'Modo visitante' : nomeDe(u);
    topo.appendChild(forte);
    topo.appendChild(document.createTextNode(visitante ? 'Seu progresso fica só neste aparelho.' : mascara(u.email)));
    m.appendChild(topo);
    var item = function (txt, href) { var a = document.createElement('a'); a.textContent = txt; a.href = href; m.appendChild(a); return a; };
    if (visitante) item('Criar conta', linkAppDeVolta()).className = 'is-destaque';
    item('Abrir meu estudo', C.appUrl);
    item('Meus flashcards', linkApp());
    if (!visitante) {
      var sair = document.createElement('button'); sair.type = 'button'; sair.textContent = 'Sair';
      sair.addEventListener('click', function () { sairDaConta(s); });
      m.appendChild(sair);
    }
    var fecha = function () { m.hidden = true; b.setAttribute('aria-expanded', 'false'); };
    b.addEventListener('click', function (ev) {
      var abrir = m.hidden; m.hidden = !abrir; b.setAttribute('aria-expanded', String(abrir));
      /* Foco no 1º item só pelo teclado (detail 0); com mouse ou dedo, nada fica com contorno. */
      if (abrir && !ev.detail) { var p = m.querySelector('a, button'); if (p) p.focus(); }
    });
    document.addEventListener('click', function (e) { if (!box.contains(e.target)) fecha(); });
    box.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !m.hidden) { fecha(); b.focus(); } });
    box.appendChild(b); box.appendChild(m);
    return box;
  }
  /* Sair aqui sai também do app: os dois guardam a sessão na mesma chave deste domínio. */
  function sairDaConta(s) {
    var fim = function () { try { localStorage.removeItem(CHAVE); } catch (e) {} location.reload(); };
    fetch(C.url + '/auth/v1/logout?scope=local', { method: 'POST', headers: { apikey: C.key, Authorization: 'Bearer ' + s.access_token } })
      .then(fim, fim);
  }
  function pintaStatus(s) {
    var velho = document.querySelector('.tpi-conta-status'); if (velho) velho.remove();
    var alvo = document.querySelector('.tpi-app[data-tpi-ids]') || document.querySelector('[data-tpi-progresso]')
      || document.querySelector('.tpc-sumario') || document.querySelector('.tpi-lido[data-tpi-id]:not(.tpi-lido--topo)');
    if (!alvo) return;
    var p = document.createElement('p'); p.className = 'tpi-conta-status is-' + estadoConta;
    var txt = document.createElement('span');
    var ponto = '<span class="tpi-conta-status__ponto" aria-hidden="true"></span>';
    var comCards = !!document.querySelector('.tpi-app[data-tpi-ids]');
    if (estadoConta === 'conta') {
      txt.appendChild(document.createTextNode('Conectado como '));
      var n = document.createElement('strong'); n.textContent = nomeDe(s.user); txt.appendChild(n);
      txt.appendChild(document.createTextNode(comCards ? '. O que você ler e os flashcards vão para a sua conta.' : '. O que você ler fica salvo na sua conta.'));
      p.innerHTML = ponto; p.appendChild(txt);
    } else {
      txt.textContent = estadoConta === 'visitante' ? 'Modo visitante: seu progresso fica só neste aparelho.'
        : (comCards ? 'Você não entrou. O que você ler e os flashcards não ficam salvos.' : 'Você não entrou. O que você ler não fica salvo.');
      p.innerHTML = ponto; p.appendChild(txt);
      var a = document.createElement('a'); a.href = linkAppDeVolta();
      a.textContent = estadoConta === 'visitante' ? 'Criar conta' : 'Entrar';
      if (estadoConta === 'fora') a.addEventListener('click', function (ev) { if (abreLogin(a, { geral: true })) ev.preventDefault(); });
      p.appendChild(a);
    }
    alvo.parentNode.insertBefore(p, alvo);
  }

  /* 0.7.16: o visitante clicou em "Marcar como lido", entrou no app e voltou (o app lê ?voltar=):
     completa a marcação que ele pediu, uma vez só, se ainda estiver valendo (30 min). */
  var PENDENTE = 'tpi-marcar-pendente';
  function guardaPendente(id) {
    try { localStorage.setItem(PENDENTE, JSON.stringify({ id: id, at: Date.now() })); } catch (e) {}
  }
  function concluiPendente() {
    var p = null;
    try { p = JSON.parse(localStorage.getItem(PENDENTE) || 'null'); localStorage.removeItem(PENDENTE); } catch (e) { return; }
    if (!p || !p.id || Date.now() - p.at > 30 * 60 * 1000 || lidos[p.id]) return;
    var box = document.querySelector('[data-tpi-id="' + String(p.id).replace(/[^0-9]/g, '') + '"]');
    var botao = box && box.querySelector('.tpi-lido__botao, .tpi-card__lido');
    if (botao) botao.click();
  }
  /* Link do convite com o endereço desta página, para o app trazer a pessoa de volta depois do login. */
  function linkDeVolta(a) {
    try {
      var u = new URL(a.getAttribute('href'), location.href);
      u.searchParams.set('voltar', location.pathname + location.search);
      a.href = u.href;
    } catch (e) {}
  }

  /* 0.7.17: login no próprio informativo (modal), sem mandar a pessoa para o app.
     Mesma conta e mesma sessão do app: a resposta do Supabase Auth é gravada na mesma chave do
     localStorage que o supabase-js do app usa. Nada disto (nem o script do Google) carrega antes
     de a pessoa abrir o modal. */
  var dlg = null, voltaFoco = null, emailEnviado = '';
  function auth(caminho, corpo) {
    return fetch(C.url + '/auth/v1/' + caminho, {
      method: 'POST', headers: { apikey: C.key, 'Content-Type': 'application/json' }, body: JSON.stringify(corpo)
    }).then(function (r) {
      return r.text().then(function (t) {
        var d = null; try { d = t ? JSON.parse(t) : null; } catch (e) {}
        if (!r.ok) { var err = new Error(msgErro(r.status, d)); err.status = r.status; throw err; }
        return d;
      });
    });
  }
  function msgErro(status, d) {
    var m = String((d && (d.msg || d.error_description || d.message || d.error_code)) || '').toLowerCase();
    if (status === 429 || /rate|security purposes/.test(m)) return 'Muitas tentativas seguidas. Espere um minuto e tente de novo.';
    if (/expired|invalid|otp/.test(m) && /token|otp|code/.test(m)) return 'Código inválido ou vencido. Confira o e-mail ou peça outro.';
    if (/signup|signups/.test(m)) return 'Não encontramos uma conta com este e-mail.';
    if (/email/.test(m) && /invalid|valid/.test(m)) return 'Confira o e-mail digitado.';
    return 'Não foi possível entrar agora. Tente de novo.';
  }
  function entrou(s) {
    if (!s || !s.access_token || !s.user) throw new Error('Não foi possível entrar agora. Tente de novo.');
    if (!s.expires_at && s.expires_in) s.expires_at = Math.floor(Date.now() / 1000) + s.expires_in;
    try { localStorage.setItem(CHAVE, JSON.stringify(s)); } catch (e) {}
    try { localStorage.removeItem('tp-voltar'); } catch (e) {}
    medeCadastro(s.user);
    sessaoP = Promise.resolve(s); semSessao = false;
    fechaLogin();
    pintaConta(s);
    var t = document.createElement('p');
    t.className = 'tpi-login-ok'; t.setAttribute('role', 'status');
    t.textContent = 'Pronto, você entrou. Seu progresso fica salvo na sua conta.';
    document.body.appendChild(t); setTimeout(function () { t.remove(); }, 5000);
    carregar(s);
  }
  /* Mesma conversão do app (registration_completed, uma vez por conta, só com consentimento):
     a marca no localStorage é a mesma, então o app não conta de novo. */
  function medeCadastro(u) {
    try {
      if (!u || !u.id || u.is_anonymous) return;
      var marca = 'tp_oaiq_cadastro:' + u.id;
      if (localStorage.getItem(marca)) return;
      var ids = (u.identities || []).filter(function (i) { return i.provider && i.provider !== 'anonymous'; })
        .map(function (i) { return Date.parse(i.created_at || ''); }).filter(function (n) { return !isNaN(n); });
      var criada = ids.length ? Math.min.apply(null, ids) : Date.parse(u.created_at || '');
      var d = Date.now() - criada;
      if (isNaN(criada) || d < -300000 || d > 3600000) return;
      if ((window.tpiCookies ? window.tpiCookies.ok : localStorage.getItem('tpi_cookies') === 'sim') && typeof window.oaiq === 'function') { // 0.7.22: segue a regra do site (sem aviso = mede até a pessoa recusar)
        window.oaiq('measure', 'registration_completed', { type: 'customer_action' });
        localStorage.setItem(marca, 'enviado');
      } else localStorage.setItem(marca, 'pendente');
    } catch (e) {}
  }
  function aviso(txt, info) { var a = dlg.querySelector('.tpi-login__aviso'); a.textContent = txt || ''; a.classList.toggle('is-info', !!info); }
  function ocupado(form, sim) {
    var b = form.querySelector('button[type=submit]');
    b.disabled = sim; if (sim) { b.setAttribute('data-txt', b.textContent); b.textContent = 'Aguarde…'; } else if (b.getAttribute('data-txt')) b.textContent = b.getAttribute('data-txt');
  }
  function passo(qual) {
    dlg.querySelector('.tpi-login__email').hidden = qual !== 'email';
    dlg.querySelector('.tpi-login__codigo').hidden = qual !== 'codigo';
    var g = dlg.querySelector('.tpi-login__google'); if (g) g.hidden = qual !== 'email';
    aviso('');
    var campo = dlg.querySelector(qual === 'email' ? 'input[type=email]' : 'input[name=codigo]');
    if (campo) setTimeout(function () { campo.focus(); }, 0);
  }
  var gsi = null;
  function botaoGoogle(alvo) {
    if (!C.google || !window.crypto || !crypto.subtle) { var ou = alvo.nextElementSibling; if (ou) ou.remove(); alvo.remove(); return; }
    gsi = gsi || new Promise(function (ok, falha) {
      if (window.google && google.accounts && google.accounts.id) return ok();
      var sc = document.createElement('script'); sc.src = 'https://accounts.google.com/gsi/client'; sc.async = true;
      sc.onload = ok; sc.onerror = function () { gsi = null; falha(); }; document.head.appendChild(sc);
    });
    var bruto = btoa(String.fromCharCode.apply(null, crypto.getRandomValues(new Uint8Array(32))));
    Promise.all([gsi, crypto.subtle.digest('SHA-256', new TextEncoder().encode(bruto))]).then(function (r) {
      var hash = Array.prototype.map.call(new Uint8Array(r[1]), function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
      var g = window.google.accounts.id;
      g.initialize({ client_id: C.google, nonce: hash, ux_mode: 'popup', use_fedcm_for_button: true, callback: function (resp) {
        aviso('Entrando…', true);
        auth('token?grant_type=id_token', { provider: 'google', id_token: resp.credential, nonce: bruto }).then(entrou).catch(function (e) { aviso(e.message); });
      } });
      g.renderButton(alvo, { type: 'standard', theme: 'outline', size: 'large', text: 'continue_with', shape: 'rectangular', logo_alignment: 'center', locale: 'pt-BR', width: Math.min(360, alvo.clientWidth || 300) });
    }).catch(function () { alvo.innerHTML = '<p class="tpi-login__nota">O botão do Google não carregou. Use o e-mail abaixo.</p>'; });
  }
  function montaLogin() {
    dlg = document.createElement('dialog');
    dlg.className = 'tpi-login';
    dlg.setAttribute('aria-labelledby', 'tpi-login-titulo');
    dlg.innerHTML = '<button type="button" class="tpi-login__fechar" aria-label="Fechar">×</button>'
      + '<h2 id="tpi-login-titulo"></h2>'
      + '<p class="tpi-login__sub"></p>'
      + (C.google ? '<div class="tpi-login__google"></div><p class="tpi-login__ou"><span>ou</span></p>' : '')
      + '<form class="tpi-login__email"><label>Seu e-mail<input type="email" name="email" autocomplete="email" required></label>'
      + '<button type="submit" class="tpi-login__principal">Receber código por e-mail</button>'
      + '<p class="tpi-login__nota">Sem senha.' + (C.signup ? ' Se for sua primeira vez, sua conta é criada na hora.' : '') + '</p></form>'
      + '<form class="tpi-login__codigo" hidden><p class="tpi-login__nota tpi-login__enviado"></p>'
      + '<label>Código<input name="codigo" inputmode="numeric" autocomplete="one-time-code" maxlength="10" required></label>'
      + '<button type="submit" class="tpi-login__principal">Entrar</button>'
      + '<button type="button" class="tpi-login__link tpi-login__outro">Usar outro e-mail</button></form>'
      + '<p class="tpi-login__aviso" role="status"></p>'
      + '<p class="tpi-login__nota tpi-login__rodape">Mesma conta do app Tchau Pobreza. <a href="' + (C.privacidade || '/privacidade/') + '" target="_blank" rel="noopener">Privacidade</a></p>';
    document.body.appendChild(dlg);
    dlg.querySelector('.tpi-login__fechar').addEventListener('click', fechaLogin);
    dlg.addEventListener('click', function (e) { if (e.target === dlg) fechaLogin(); }); /* clique fora */
    dlg.addEventListener('close', function () {
      /* Desistiu antes de pedir o código: não deixa o julgado pendente para uma volta futura. */
      if (semSessao && !emailEnviado) { try { localStorage.removeItem(PENDENTE); localStorage.removeItem(APP_PENDENTE); } catch (x) {} }
      if (voltaFoco) voltaFoco.focus();
    });
    dlg.querySelector('.tpi-login__outro').addEventListener('click', function () { passo('email'); });
    dlg.querySelector('.tpi-login__email').addEventListener('submit', function (e) {
      e.preventDefault(); var f = e.currentTarget, email = f.email.value.trim();
      ocupado(f, true); aviso('');
      /* Se a pessoa usar o link do e-mail em vez do código, o app abre e devolve para cá. */
      try { localStorage.setItem('tp-voltar', JSON.stringify({ url: location.origin + location.pathname + location.search, at: Date.now() })); } catch (x) {}
      var dest = C.appUrl ? '?redirect_to=' + encodeURIComponent(C.appUrl) : '';
      auth('otp' + dest, { email: email, create_user: !!C.signup }).then(function () {
        emailEnviado = email;
        dlg.querySelector('.tpi-login__enviado').innerHTML = 'Enviamos um código para <strong></strong>. Digite aqui, ou clique no link do e-mail: você volta para este julgado.';
        dlg.querySelector('.tpi-login__enviado strong').textContent = email;
        passo('codigo');
      }).catch(function (x) { aviso(x.message); }).finally(function () { ocupado(f, false); });
    });
    dlg.querySelector('.tpi-login__codigo').addEventListener('submit', function (e) {
      e.preventDefault(); var f = e.currentTarget, token = f.codigo.value.replace(/\D/g, '');
      ocupado(f, true); aviso('');
      auth('verify', { type: 'email', email: emailEnviado, token: token }).then(entrou)
        .catch(function (x) { aviso(x.message); }).finally(function () { ocupado(f, false); });
    });
    var g = dlg.querySelector('.tpi-login__google'); if (g) botaoGoogle(g);
  }
  function abreLogin(origem, motivo) {
    if (typeof HTMLDialogElement !== 'function' || !window.fetch) return false;
    if (!dlg) montaLogin();
    voltaFoco = origem;
    /* 0.9.0: o texto do convite segue o que a pessoa clicou (marcar lido ou levar os flashcards). */
    var n = motivo && motivo.cards;
    dlg.querySelector('#tpi-login-titulo').textContent = n ? 'Guarde ' + (n === 1 ? 'este flashcard' : 'estes ' + n + ' flashcards') + '.' : 'Salve seu progresso.';
    dlg.querySelector('.tpi-login__sub').textContent = motivo && motivo.geral
      ? 'Entre para guardar o que você ler e levar os flashcards ao app, com revisão no dia certo. Você continua nesta página.'
      : n
      ? 'Entre e eles vão direto para os seus Flashcards no app, com revisão espaçada: cada um volta no dia certo para você não esquecer. Você continua nesta página.'
      : 'Entre para marcar ' + (document.querySelector('.tpc') ? 'este tema' : 'este julgado') + ' como lido. Você continua nesta página, e ele fica guardado com o resto dos seus estudos, em qualquer aparelho.';
    if (!dlg.open) { dlg.showModal(); passo(dlg.querySelector('.tpi-login__codigo').hidden ? 'email' : 'codigo'); }
    return true;
  }
  function fechaLogin() { if (dlg && dlg.open) dlg.close(); }

  /* 0.9.0: "Adicionar ao app". Grava os flashcards do julgado (ou da edição) direto em tp_records, kind
     "flashcard", no formato que o app lê (src/platform/api.ts, cardData). O id de cada card vem pronto do PHP
     (fixo por julgado + frente): ON CONFLICT DO NOTHING faz a segunda importação só completar o que falta,
     sem duplicar nem zerar o progresso de quem já revisou. Só os ids ficam no HTML; o texto vem do REST no clique. */
  var APP_PENDENTE = 'tpi-importar-pendente';
  var linkApp = function () { try { var u = new URL(C.appUrl, location.href); u.searchParams.set('aba', 'flashcards'); return u.href; } catch (e) { return C.appUrl; } };
  function mostraApp() { document.querySelectorAll('.tpi-app[data-tpi-ids]').forEach(function (b) { b.hidden = false; if (grupoDe(b)) pintaApp(b, 0); }); }
  function todosIdsDe(box) { return (box.getAttribute('data-tpi-ids') || '').split(',').filter(Boolean); }
  /* idsDe = os escolhidos (todos, se a página não tem escolha card a card). */
  function idsDe(box) {
    var ids = todosIdsDe(box), g = grupoDe(box);
    return g ? ids.filter(function (id, i) { return g.caixas[i].checked; }) : ids;
  }
  var noApp = {}; /* ids que a última conferência achou no app */

  /* 0.16.10: escolher quais flashcards levar. No julgado, cada .tpi-flashcard ganha uma caixinha no canto (todas
     marcadas). O link do Anki passa a baixar só os marcados (?c=índices, um arquivo, uma importação) e o
     "Adicionar ao app" grava só eles. Sem JavaScript, nada muda: o link baixa todos. */
  var GRUPOS = [];
  function grupoDe(box) { for (var i = 0; i < GRUPOS.length; i++) if (GRUPOS[i].box === box) return GRUPOS[i]; return null; }
  function pintaGrupo(g) {
    var sel = [], n = g.caixas.length;
    g.caixas.forEach(function (c, i) { if (c.checked) sel.push(i); c.closest('.tpi-flashcard').classList.toggle('is-fora', !c.checked); });
    var k = sel.length, a = g.link;
    a.textContent = !k ? 'Nenhum flashcard selecionado' : k === n ? g.texto
      : k === 1 ? 'Baixar o flashcard selecionado para o Anki' : 'Baixar os ' + k + ' selecionados para o Anki';
    a.href = g.base + (k && k < n ? (g.base.indexOf('?') < 0 ? '?' : '&') + 'c=' + sel.join(',') : '');
    if (k) a.removeAttribute('aria-disabled'); else a.setAttribute('aria-disabled', 'true');
    if (g.box && !g.box.hidden) pintaApp(g.box, idsDe(g.box).filter(function (id) { return noApp[id]; }).length);
  }
  document.querySelectorAll('a.tpi-btn--anki[data-tpi-sel]').forEach(function (link) {
    var n = parseInt(link.getAttribute('data-tpi-sel'), 10), lista = null;
    document.querySelectorAll('.tpi-flashcards').forEach(function (l) { if (l.compareDocumentPosition(link) & Node.DOCUMENT_POSITION_FOLLOWING) lista = l; });
    var cards = lista ? lista.querySelectorAll('.tpi-flashcard') : [];
    if (!n || cards.length !== n) return; /* conteúdo e meta fora de sincronia: melhor não oferecer a escolha */
    var box = link.closest('.tpi-anki') && link.closest('.tpi-anki').previousElementSibling;
    if (!box || !box.matches('.tpi-app[data-tpi-ids]') || todosIdsDe(box).length !== n) box = null;
    var g = { link: link, base: link.getAttribute('href'), texto: link.textContent, box: box, caixas: [] };
    Array.prototype.forEach.call(cards, function (card, i) {
      var rot = document.createElement('label'), c = document.createElement('input');
      rot.className = 'tpi-flashcard__sel';
      c.type = 'checkbox'; c.checked = true;
      c.setAttribute('aria-label', 'Levar o flashcard ' + (i + 1) + (box ? ' para o app ou o Anki' : ' para o Anki'));
      rot.appendChild(c); card.classList.add('tem-sel'); card.insertBefore(rot, card.firstChild);
      c.addEventListener('change', function () { pintaGrupo(g); });
      g.caixas.push(c);
    });
    var dica = document.createElement('p');
    dica.className = 'tpi-flashcards__dica';
    dica.textContent = 'Desmarque os que não quiser levar' + (box ? ' para o app ou o Anki.' : ' para o Anki.');
    lista.parentNode.insertBefore(dica, lista);
    link.addEventListener('click', function (e) { if (link.getAttribute('aria-disabled') === 'true') e.preventDefault(); });
    GRUPOS.push(g);
  });

  function pintaApp(box, tem, novos) {
    var n = idsDe(box).length, botao = box.querySelector('.tpi-app__botao'), estado = box.querySelector('.tpi-app__estado');
    var parcial = grupoDe(box) && n < todosIdsDe(box).length;
    box.hidden = false;
    if (!n) { box.classList.remove('is-feito'); botao.textContent = 'Nenhum flashcard selecionado'; botao.disabled = true; estado.textContent = ''; return; }
    var todos = tem >= n;
    box.classList.toggle('is-feito', todos);
    botao.textContent = todos ? (n === 1 ? (parcial ? 'O selecionado já está no app' : 'Este flashcard já está no app') : (parcial ? 'Os ' + n + ' selecionados já estão no app' : 'Estes ' + n + ' flashcards já estão no app'))
      : (tem ? 'Adicionar os ' + (n - tem) + ' que faltam ao app'
        : parcial ? (n === 1 ? 'Adicionar o selecionado ao app' : 'Adicionar os ' + n + ' selecionados ao app')
        : (n === 1 ? 'Adicionar este flashcard ao app' : 'Adicionar estes ' + n + ' flashcards ao app'));
    botao.disabled = todos;
    if (novos === undefined && !tem) { estado.textContent = ''; return; }
    var txt = novos === undefined ? (todos ? '' : tem + ' de ' + n + ' já estão nos seus Flashcards. ')
      : novos ? (novos === 1 ? '1 flashcard adicionado' : novos + ' flashcards adicionados') + ' aos seus Flashcards. '
      : 'Você já tinha estes flashcards. ';
    estado.innerHTML = '';
    estado.appendChild(document.createTextNode(txt));
    var a = document.createElement('a'); a.href = linkApp(); a.textContent = 'Revisar no app'; estado.appendChild(a);
  }
  function checaApp(s) {
    var caixas = document.querySelectorAll('.tpi-app[data-tpi-ids]');
    if (!caixas.length) return;
    var todos = [];
    caixas.forEach(function (b) { todos = todos.concat(todosIdsDe(b)); });
    var ler = function (s) { return api(s, 'tp_records?select=id&kind=eq.flashcard&id=in.(' + todos.map(encodeURIComponent).join(',') + ')'); };
    return ler(s).catch(function (err) { /* token vencido numa aba antiga: renova uma vez */
      if (String(err && err.message) !== 'jwt') throw err;
      sessaoP = renovar(s).catch(function () { return null; });
      return sessaoP.then(function (n) { if (!n) throw err; return ler(n); });
    }).then(function (linhas) {
      var tem = noApp = {}; (linhas || []).forEach(function (l) { tem[l.id] = true; });
      caixas.forEach(function (b) { pintaApp(b, idsDe(b).filter(function (i) { return tem[i]; }).length); });
      concluiApp();
    }).catch(function () { mostraApp(); });
  }
  function concluiApp() {
    var p = null;
    try { p = JSON.parse(localStorage.getItem(APP_PENDENTE) || 'null'); localStorage.removeItem(APP_PENDENTE); } catch (e) { return; }
    if (!p || !p.url || Date.now() - p.at > 30 * 60 * 1000) return;
    var box = null;
    document.querySelectorAll('.tpi-app[data-tpi-cards]').forEach(function (b) { if (b.getAttribute('data-tpi-cards') === p.url) box = b; });
    var g = box && grupoDe(box); /* volta a escolha feita antes do login, se a página recarregou */
    if (g && p.sel) { var ids = todosIdsDe(box); g.caixas.forEach(function (c, i) { c.checked = p.sel.indexOf(ids[i]) >= 0; }); pintaGrupo(g); }
    var botao = box && box.querySelector('.tpi-app__botao');
    if (botao && !botao.disabled) botao.click();
  }
  function srsNovo() { /* createEmptyCard do ts-fsrs, como o newSrs() do app */
    return { due: new Date().toISOString(), stability: 0, difficulty: 0, elapsed_days: 0, scheduled_days: 0, learning_steps: 0, reps: 0, lapses: 0, state: 0 };
  }
  function importa(box) {
    var botao = box.querySelector('.tpi-app__botao'), estado = box.querySelector('.tpi-app__estado');
    if (box.getAttribute('aria-busy') === 'true') return;
    if (semSessao) {
      try { localStorage.setItem(APP_PENDENTE, JSON.stringify({ url: box.getAttribute('data-tpi-cards'), sel: grupoDe(box) ? idsDe(box) : null, at: Date.now() })); } catch (e) {}
      if (abreLogin(botao, { cards: idsDe(box).length })) return;
      estado.innerHTML = 'Para guardar, <a href="' + C.appUrl + '">entre na sua conta do Tchau Pobreza</a>.';
      linkDeVolta(estado.querySelector('a'));
      return;
    }
    box.setAttribute('aria-busy', 'true'); botao.disabled = true;
    var antes = botao.textContent; botao.textContent = 'Adicionando…'; estado.textContent = '';
    var cards = fetch(box.getAttribute('data-tpi-cards'), { credentials: 'omit' }).then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); });
    function gravar(s, lista) {
      if (!s) throw new Error('sessao');
      var linhas = lista.map(function (c) {
        return { user_id: s.user.id, id: c.id, kind: 'flashcard', data: {
          type: c.type === 'ce' ? 'ce' : 'basic', front: c.front, back: c.back, deck: c.deck, topic: '', tags: c.tags || [], source: c.source || { kind: 'free' },
          suspended: false, srs: srsNovo(), log: [],
          answer: c.type === 'ce' ? (c.answer === 'E' ? 'E' : 'C') : undefined /* 0.70.0: cartão Certo/Errado; undefined some no JSON */
        } };
      });
      return api(s, 'tp_records?on_conflict=user_id,id&select=id', {
        method: 'POST', headers: { Prefer: 'resolution=ignore-duplicates,return=representation' }, body: JSON.stringify(linhas)
      });
    }
    Promise.all([sessao(), cards]).then(function (r) {
      var s = r[0], lista = (r[1] && r[1].cards) || [], quero = {};
      idsDe(box).forEach(function (id) { quero[id] = true; });
      lista = lista.filter(function (c) { return quero[c.id]; }); /* só os escolhidos */
      if (!lista.length) throw new Error('vazio');
      return Promise.resolve().then(function () { return gravar(s, lista); }).catch(function (err) {
        if (String(err && err.message) !== 'jwt' || !s) throw err;
        sessaoP = renovar(s).catch(function () { return null; });
        return sessaoP.then(function (n) { s = n; return gravar(n, lista); });
      }).then(function (novas) {
        try { localStorage.setItem('tchau-records-changed:' + s.user.id, String(Date.now())); } catch (e) {} /* aba do app aberta recarrega */
        box.removeAttribute('aria-busy');
        lista.forEach(function (c) { noApp[c.id] = true; });
        pintaApp(box, idsDe(box).length, (novas || []).length);
        document.dispatchEvent(new CustomEvent('tpi:flashcards-importados', { detail: { n: (novas || []).length } }));
      });
    }).catch(function (err) {
      if (window.console) console.error('[tp-informativos] falha ao importar os flashcards:', err && err.message);
      box.removeAttribute('aria-busy'); botao.disabled = false; botao.textContent = antes;
      estado.textContent = /^(jwt|sessao)$/.test(String(err && err.message)) ? 'Sua sessão expirou. Entre de novo no app e volte aqui.'
        : 'Não foi possível adicionar agora. Tente de novo.' + detalhe(err);
    });
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest('.tpi-app__botao');
    if (b) importa(b.closest('.tpi-app'));
  });
  /* 0.11.1: a aba do julgado aberta antes de importar a edição em outra aba (ou restaurada pelo Voltar) mostrava
     "Adicionar" com cards que já estavam no app. Clicar não duplicava (mesmo id, ON CONFLICT DO NOTHING), mas confundia.
     Reconfere quando outra aba avisa (tchau-records-changed, gravado aqui e no app), na volta pelo histórico e ao
     voltar para a aba (no máximo 1 vez por minuto, para não gastar egress à toa). */
  var ultimaConferida = Date.now();
  function reconfere(forca) {
    if (semSessao || !document.querySelector('.tpi-app[data-tpi-ids]')) return;
    if (!forca && Date.now() - ultimaConferida < 60000) return;
    ultimaConferida = Date.now();
    sessao().then(function (s) { if (s) checaApp(s); });
  }
  window.addEventListener('storage', function (e) { if (e.key && e.key.indexOf('tchau-records-changed:') === 0) reconfere(true); });
  window.addEventListener('pageshow', function (e) { if (e.persisted) reconfere(true); });
  document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible') reconfere(false); });

  document.addEventListener('click', function (e) {
    var entendi = e.target.closest('.tpi-lido__entendi');
    var botao = entendi || e.target.closest('.tpi-lido__botao, .tpi-card__lido');
    if (!botao) return;
    var box = botao.closest('[data-tpi-id]');
    if (!box || box.getAttribute('aria-busy') === 'true') return; /* caixa do artigo comentado: handler do lido da lei */
    if (semSessao) {
      guardaPendente(box.getAttribute('data-tpi-id'));
      if (abreLogin(botao)) return;
      /* Sem <dialog> (navegador antigo): convite com link para o app, que traz de volta. */
      var convite = box.querySelector('.tpi-lido__convite');
      if (!convite && box.classList.contains('tpi-card')) { /* card: cria o convite na hora, no fim do card */
        convite = document.createElement('p'); convite.className = 'tpi-lido__convite tpi-card__convite';
        convite.innerHTML = 'Para salvar o que já leu, <a href="' + C.appUrl + '">entre na sua conta do Tchau Pobreza</a>. Fica guardado junto com o resto dos seus estudos, em qualquer dispositivo.';
        box.appendChild(convite);
      }
      if (convite) { convite.hidden = false; var a = convite.querySelector('a'); if (a) { linkDeVolta(a); a.focus(); } }
      return;
    }
    var id = box.getAttribute('data-tpi-id');
    var antes = lidos[id];
    /* 0.16.0: "Entendi" (ou o ✓✓ âmbar do card) renova a leitura em vez de desmarcar. */
    var renova = !!antes && (!!entendi || (box.classList.contains('tpi-card') && atualizado(box, id)));
    var novo = renova || !antes;
    var erro = box.querySelector('.tpi-lido__erro') || { textContent: '' };
    erro.textContent = '';
    var agora = new Date().toISOString();
    lidos[id] = novo ? agora : false; pintaTudo(); /* resposta imediata; desfaz se falhar */
    if (renova) { var b0 = box.querySelector('.tpi-lido__botao, .tpi-card__lido'); if (b0) b0.focus(); }
    box.setAttribute('aria-busy', 'true');
    function gravar(s) {
      if (!s) throw new Error('sessao');
      var rid = encodeURIComponent(KIND + ':' + id);
      if (!novo) return api(s, 'tp_records?kind=eq.' + KIND + '&id=eq.' + rid, { method: 'DELETE' });
      return api(s, 'tp_records?on_conflict=user_id,id', {
        method: 'POST',
        headers: { Prefer: 'resolution=merge-duplicates,return=minimal' },
        body: JSON.stringify({
          user_id: s.user.id, id: KIND + ':' + id, kind: KIND,
          data: {
            postId: Number(id), read: true, readAt: agora,
            title: box.getAttribute('data-tpi-titulo') || '', url: box.getAttribute('data-tpi-url') || '',
            court: box.getAttribute('data-tpi-trib') || '', issue: Number(box.getAttribute('data-tpi-num')) || null,
            tipo: box.getAttribute('data-tpi-tipo') || 'julgado'
          }
        })
      });
    }
    sessao().then(function (s) {
      /* Token vencido (401): renova uma vez com o refresh_token e tenta de novo. */
      return Promise.resolve(gravar(s)).catch(function (err) {
        if (String(err && err.message) !== 'jwt' || !s) throw err;
        sessaoP = renovar(s).catch(function () { return null; });
        return sessaoP.then(gravar);
      });
    }).then(function () {
      /* 0.12.6: dentro do painel do app (?tp_embed=1), avisa o app para o check do passo "Resumo do caderno" mudar na hora. */
      if (window.parent !== window) try { window.parent.postMessage({ tp: 'lido', id: KIND + ':' + id, lido: novo, em: novo ? agora : '' }, location.origin); } catch (e) {}
    }).catch(function (err) {
      if (window.console) console.error('[tp-informativos] falha ao salvar o lido:', err && err.message);
      if (String(err && err.message) === 'jwt') err = new Error('sessao');
      lidos[id] = antes; pintaTudo();
      if (!box.querySelector('.tpi-lido__erro')) { alert(String(err && err.message) === 'sessao' ? 'Sua sessão expirou. Entre de novo no app e volte aqui.' : 'Não foi possível salvar. Tente de novo.'); return; }
      erro.textContent = String(err && err.message) === 'sessao'
        ? 'Sua sessão expirou. Entre de novo no app e volte aqui.'
        : 'Não foi possível salvar. Tente de novo.' + detalhe(err);
    }).finally(function () { box.removeAttribute('aria-busy'); });
  });
})();

/* 0.7.6: formulário da newsletter (Kit) envia sem sair da página. Sem JS, o POST normal leva à página de sucesso do Kit. */
(function () {
  /* 0.74.0: atalho para a caixa de entrada nos webmails mais comuns (a busca do Gmail inclui Spam e Promoções). */
  var WEBMAIL = [
    [/^(gmail|googlemail)\.com$/, 'Abrir o Gmail', 'https://mail.google.com/mail/u/0/#search/from%3Anewsletter%40tchaupobreza.com.br+in%3Aanywhere'],
    [/^(hotmail|outlook|live|msn)\.(com|com\.br)$/, 'Abrir o Outlook', 'https://outlook.live.com/mail/0/'],
    [/^yahoo\.(com|com\.br)$/, 'Abrir o Yahoo Mail', 'https://mail.yahoo.com/']
  ];
  /* 0.74.0: troca o formulário pelo cartão "Falta 1 passo" (modelo em <template>, ver tpi_nl_confirmacao_html). */
  function mostraConfirmacao(f, aviso) {
    var modelo = f.querySelector('template.tpi-nl-ok-modelo');
    if (!modelo || !modelo.content || !modelo.content.firstElementChild) return false;
    var campo = f.querySelector('input[type="email"]');
    var email = campo ? campo.value.trim() : '';
    var cartao = modelo.content.firstElementChild.cloneNode(true);
    var alvo = cartao.querySelector('[data-tpi-nl-email]');
    if (alvo) alvo.textContent = email;
    var dominio = (email.split('@')[1] || '').toLowerCase();
    var link = cartao.querySelector('.tpi-nl-ok__webmail');
    for (var i = 0; link && i < WEBMAIL.length; i++) {
      if (WEBMAIL[i][0].test(dominio)) {
        link.textContent = WEBMAIL[i][1];
        link.href = WEBMAIL[i][2];
        link.hidden = false;
        break;
      }
    }
    var escondidos = f.querySelectorAll('.tpi-nl-rotulo, .tpi-nl-campos, .tpi-nl-aviso');
    escondidos.forEach(function (el) { el.hidden = true; });
    aviso.textContent = '';
    aviso.hidden = true;
    f.appendChild(cartao);
    var corrigir = cartao.querySelector('.tpi-nl-ok__corrigir');
    if (corrigir) {
      corrigir.addEventListener('click', function () {
        cartao.remove();
        escondidos.forEach(function (el) { el.hidden = false; });
        aviso.hidden = false;
        var botao = f.querySelector('button[type="submit"]');
        if (botao) botao.disabled = false;
        if (campo) { campo.focus(); campo.select(); }
      });
    }
    cartao.focus({ preventScroll: true });
    if (cartao.getBoundingClientRect().top < 0 && !f.closest('.tpi-lateral')) cartao.scrollIntoView({ block: 'center' });
    return true;
  }
  document.querySelectorAll('form.tpi-nl-form').forEach(function (f) {
    f.addEventListener('submit', function (ev) {
      if (!window.fetch || !window.FormData) return;
      ev.preventDefault();
      var botao = f.querySelector('button');
      var aviso = f.querySelector('.tpi-nl-status');
      if (!aviso) {
        aviso = document.createElement('p');
        aviso.className = 'tpi-nl-status';
        aviso.setAttribute('role', 'status');
        f.appendChild(aviso);
      }
      botao.disabled = true;
      aviso.textContent = 'Enviando...';
      fetch(f.action, { method: 'POST', body: new FormData(f), headers: { Accept: 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (d && d.status === 'quarantined' && d.url) {
            window.location.href = d.url; // checagem anti-robô do Kit; depois dela a inscrição segue
            return;
          }
          if (d && d.status === 'success') {
            document.dispatchEvent(new CustomEvent('tpi:newsletter-inscrito', { detail: { origem: f.getAttribute('data-origem') || '' } })); // 0.7.13: conversão (includes/medicao.php)
            if (!mostraConfirmacao(f, aviso)) {
              f.querySelector('.tpi-nl-campos').hidden = true;
              aviso.textContent = 'Falta 1 passo: confirme no seu e-mail. Enviamos uma mensagem de newsletter@tchaupobreza.com.br; se não chegar em 2 minutos, olhe o Spam e a aba Promoções.';
            }
          } else {
            botao.disabled = false;
            aviso.textContent = (d && d.mensagem) || 'Não deu certo. Confira o e-mail digitado e tente de novo.';
          }
        })
        .catch(function () { f.submit(); });
    });
  });
})();

/* 0.7.19: filtro por tópico na página do ramo. Sem JavaScript, os chips são âncoras para cada grupo. */
(function () {
  var nav = document.querySelector('.tpi-topicos');
  if (!nav) return;
  var status = document.getElementById('tpi-topicos-status');
  nav.addEventListener('click', function (e) {
    var a = e.target.closest('a[data-tpi-topico]');
    if (!a) return;
    e.preventDefault();
    var alvo = a.getAttribute('data-tpi-topico');
    nav.querySelectorAll('a[data-tpi-topico]').forEach(function (x) {
      if (x === a) x.setAttribute('aria-current', 'true'); else x.removeAttribute('aria-current');
    });
    var n = 0;
    document.querySelectorAll('.tpi-topico[data-tpi-topico]').forEach(function (s) {
      var ver = !alvo || s.getAttribute('data-tpi-topico') === alvo;
      s.hidden = !ver;
      if (ver) n += s.querySelectorAll('li.tpi-card').length;
    });
    if (status) status.textContent = alvo ? 'Mostrando ' + n + (n === 1 ? ' julgado' : ' julgados') + ' de ' + a.firstChild.textContent.trim() + '.' : 'Mostrando todos os julgados.';
  });
})();

/* 0.8.0: cadernos. Busca no sumário e pegadinha Certo/Errado. Sem JavaScript, o sumário são âncoras e o
   gabarito abre em <details>. */
(function () {
  var busca = document.getElementById('tpc-busca');
  if (busca) {
    var vazio = document.querySelector('.tpc-sumario__vazio');
    var norm = function (s) { return String(s).toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); };
    busca.addEventListener('input', function () {
      var q = norm(busca.value.trim()), n = 0;
      document.querySelectorAll('.tpc-sumario__lista li').forEach(function (li) {
        var a = li.querySelector('a[data-tpc-busca]');
        if (!a) { li.hidden = !!q; return; } /* rótulo de grupo some durante a busca */
        var ok = !q || norm(a.getAttribute('data-tpc-busca')).indexOf(q) > -1;
        li.hidden = !ok; if (ok) n++;
      });
      if (vazio) vazio.hidden = n > 0;
    });
  }
  document.querySelectorAll('.tpc-ce[data-gab]').forEach(function (box) {
    var det = box.querySelector('details');
    if (!det) return;
    var gab = box.getAttribute('data-gab');
    var opcoes = document.createElement('div');
    opcoes.className = 'tpc-ce__opcoes';
    opcoes.setAttribute('role', 'group');
    opcoes.setAttribute('aria-label', 'Sua resposta');
    var veredito = document.createElement('p');
    veredito.className = 'tpc-ce__veredito'; veredito.setAttribute('role', 'status');
    [['C', 'Certo'], ['E', 'Errado']].forEach(function (o) {
      var b = document.createElement('button');
      b.type = 'button'; b.className = 'tpc-ce__opcao'; b.textContent = o[1];
      b.addEventListener('click', function () {
        var ok = o[0] === gab;
        opcoes.querySelectorAll('button').forEach(function (x) { x.setAttribute('aria-pressed', String(x === b)); });
        veredito.textContent = ok ? 'Você acertou.' : 'Não foi dessa vez.';
        veredito.className = 'tpc-ce__veredito ' + (ok ? 'is-ok' : 'is-erro');
        det.open = true;
      });
      opcoes.appendChild(b);
    });
    box.insertBefore(opcoes, det);
    box.insertBefore(veredito, det);
  });
})();

/* 0.9.1: prévia do caderno a partir do conceito do informativo. O link é real (href para o tema do caderno);
   aqui o clique simples abre a prévia num <dialog>. Ctrl/Cmd/botão do meio seguem o link normalmente. */
(function () {
  var C = window.TPI || {};
  var base = (C.rest || '/wp-json/') + 'tp/v1/caderno-previa/';
  var dlg = null, cache = {};
  function monta() {
    dlg = document.createElement('dialog');
    dlg.className = 'tpc-gaveta';
    dlg.setAttribute('aria-labelledby', 'tpc-gaveta-titulo');
    dlg.innerHTML = '<div class="tpc-gaveta__alca" aria-hidden="true"></div>'
      + '<header class="tpc-gaveta__topo"><p><span>Prévia do caderno</span><strong id="tpc-gaveta-titulo"></strong></p>'
      + '<button type="button" class="tpc-gaveta__fechar" aria-label="Fechar prévia">×</button></header>'
      + '<div class="tpc-gaveta__corpo" tabindex="-1"></div>'
      + '<footer class="tpc-gaveta__pe"><a class="tpc-gaveta__ver" href="#">Ver o tema completo no caderno</a><a class="tpc-gaveta__praticar" href="#">Praticar este tema no app</a></footer>';
    document.body.appendChild(dlg);
    dlg.querySelector('.tpc-gaveta__fechar').addEventListener('click', function () { dlg.close(); });
    dlg.addEventListener('click', function (e) { if (e.target === dlg) dlg.close(); });
    dlg.addEventListener('close', function () { document.documentElement.classList.remove('tpc-sem-rolagem'); });
  }
  function mostra(d, a) {
    dlg.querySelector('#tpc-gaveta-titulo').textContent = d.caderno || '';
    var corpo = dlg.querySelector('.tpc-gaveta__corpo');
    corpo.innerHTML = d.html; corpo.scrollTop = 0;
    dlg.querySelector('.tpc-gaveta__ver').href = d.url || a.href;
    dlg.querySelector('.tpc-gaveta__praticar').href = d.praticar || '/estudar/';
    dlg.querySelector('.tpc-gaveta__praticar').setAttribute('data-tpc-praticar', a.getAttribute('data-tpc-previa') || '');
    document.dispatchEvent(new CustomEvent('tpi:repintar'));
  }
  document.addEventListener('click', function (e) {
    var a = e.target.closest('a[data-tpc-previa]');
    if (!a || e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
    if (typeof HTMLDialogElement !== 'function' || !window.fetch) return; /* navegador antigo: segue o link */
    e.preventDefault();
    if (!dlg) monta();
    var id = a.getAttribute('data-tpc-previa');
    dlg.querySelector('.tpc-gaveta__corpo').innerHTML = '<p class="tpc-gaveta__carregando">Carregando…</p>';
    dlg.querySelector('.tpc-gaveta__ver').href = a.href;
    if (!dlg.open) { dlg.showModal(); document.documentElement.classList.add('tpc-sem-rolagem'); }
    if (typeof window.gtag === 'function') window.gtag('event', 'caderno_previa', { tema_id: id, origem: location.pathname });
    (cache[id] ? Promise.resolve(cache[id]) : fetch(base + id).then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); }))
      .then(function (d) { cache[id] = d; mostra(d, a); })
      .catch(function () { dlg.close(); location.href = a.href; }); /* falhou: vai para o caderno */
  });
})();

/* 0.15.4: clique em "Praticar este tema" (no fim do tema e na gaveta da prévia) vai para o GA.
   Mede cliques do caderno → prática no app (0.18.6: o link não leva mais UTM). */
(function () {
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[data-tpc-praticar]');
    if (!a || typeof window.gtag !== 'function') return;
    window.gtag('event', 'caderno_praticar', { tema_id: a.getAttribute('data-tpc-praticar'), origem: location.pathname, gaveta: a.classList.contains('tpc-gaveta__praticar') ? 1 : 0 });
  });
})();

/* 0.21.0: Comentado | Resumo na página da edição. Mesma URL; #resumo (ou #resumo-N) abre o resumo. */
(function () {
  var abas = document.querySelectorAll('.tpr-alterna [role=tab]');
  if (!abas.length) return;
  var lista = document.querySelector('.tpr-alterna');
  function abre(q, marca) {
    abas.forEach(function (b) {
      var s = b.id === 'tpr-tab-' + q;
      b.setAttribute('aria-selected', s ? 'true' : 'false');
      b.tabIndex = s ? 0 : -1;
      var p = document.getElementById(b.getAttribute('aria-controls'));
      if (p) p.hidden = !s;
    });
    // 0.29.101: na edição o Resumo é o padrão, então quem escolhe os cards ganha #comentado (o recarregar mantém a escolha).
    var padrao = document.getElementById('tpr-tab-' + q) && document.getElementById('tpr-tab-' + q) === abas[0];
    if (marca && history.replaceState) history.replaceState(null, '', padrao ? location.pathname + location.search : (q === 'resumo' ? '#resumo' : '#comentado'));
    if (marca && typeof window.gtag === 'function') window.gtag('event', lista.getAttribute('data-tpr-evento') || 'edicao_formato', { formato: q, origem: location.pathname });
    // 0.21.1: trocou de aba lá embaixo (ex.: "Ler o comentário completo"): volta ao começo do texto, logo abaixo das abas.
    var painel = document.getElementById('tpr-tab-' + q) && document.getElementById(document.getElementById('tpr-tab-' + q).getAttribute('aria-controls'));
    if (marca && painel && painel.getBoundingClientRect().top < 0) window.scrollTo(0, window.scrollY + painel.getBoundingClientRect().top - lista.offsetHeight - 12);
  }
  abas.forEach(function (b) {
    b.addEventListener('click', function () { abre(b.id.replace('tpr-tab-', ''), true); });
    b.addEventListener('keydown', function (e) {
      if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
      var o = b.id === 'tpr-tab-cards' ? 'resumo' : 'cards';
      abre(o, true); document.getElementById('tpr-tab-' + o).focus();
    });
  });
  function peloHash() {
    if (location.hash === '#comentado') { abre('cards', false); return; }
    if (/^#resumo/.test(location.hash)) {
      abre('resumo', false);
      var alvo = document.getElementById(location.hash.slice(1));
      if (!alvo) alvo = document.querySelector('.tpr-alterna');
      if (alvo) alvo.scrollIntoView();
    }
  }
  peloHash();
  window.addEventListener('hashchange', peloHash);
  document.addEventListener('click', function (e) {
    var ir = e.target.closest && e.target.closest('[data-tpr-ir]');
    if (ir) { abre(ir.getAttribute('data-tpr-ir'), true); document.getElementById('tpr-tab-' + ir.getAttribute('data-tpr-ir')).focus({ preventScroll: true }); return; }
    var b = e.target.closest && e.target.closest('[data-tpr-imprimir]');
    if (!b) return;
    if (typeof window.gtag === 'function') window.gtag('event', 'edicao_imprimir', { origem: location.pathname });
    window.print();
  });
})();

/* 0.36.2: na página da lei, "Ver artigo comentado" abre o comentário numa gaveta, sem trocar de página (pedido do
   Jonatan em 01/12/2026). O link continua real (href para a página do artigo, que segue indexável); o clique simples
   busca essa página e mostra o resumo e o comentário. Ctrl/Cmd/botão do meio, ou falha na busca, seguem o link. */
(function () {
  var dlg = null, cache = {};
  function monta() {
    dlg = document.createElement('dialog');
    dlg.className = 'tpc-gaveta tpl-gaveta';
    dlg.setAttribute('aria-labelledby', 'tpl-gaveta-titulo');
    dlg.innerHTML = '<div class="tpc-gaveta__alca" aria-hidden="true"></div>'
      + '<header class="tpc-gaveta__topo"><p><span>Artigo comentado</span><strong id="tpl-gaveta-titulo"></strong></p>'
      + '<button type="button" class="tpc-gaveta__fechar" aria-label="Fechar comentário">×</button></header>'
      + '<div class="tpc-gaveta__corpo tpl" tabindex="-1"></div>'
      + '<footer class="tpc-gaveta__pe"><a class="tpc-gaveta__ver" href="#">Abrir a página do artigo</a><a class="tpc-gaveta__praticar" href="#" rel="nofollow">Praticar no app</a></footer>';
    document.body.appendChild(dlg);
    dlg.querySelector('.tpc-gaveta__fechar').addEventListener('click', function () { dlg.close(); });
    dlg.addEventListener('click', function (e) { if (e.target === dlg) dlg.close(); });
    dlg.addEventListener('close', function () { document.documentElement.classList.remove('tpc-sem-rolagem'); });
  }
  function extrai(html, jul) {
    var doc = new DOMParser().parseFromString(html, 'text/html');
    if (jul) { /* 14/12/2026: julgado comentado citado no caderno (data-tpj-modal): a tese em uma frase e o destaque oficial. */
      var tese = doc.querySelector('.tpi-tese'), dest = doc.querySelector('.tpi-destaque'), t1 = doc.querySelector('h1');
      if (!tese && !dest) throw new Error('sem julgado');
      return { titulo: t1 ? t1.textContent.trim() : '', html: (tese ? tese.outerHTML : '') + (dest ? dest.outerHTML : '') };
    }
    var com = doc.querySelector('.tpl-com');
    if (!com) throw new Error('sem comentário');
    var res = doc.querySelector('.tpl-resumo');
    var h1 = doc.querySelector('h1');
    return { titulo: h1 ? h1.textContent.trim() : '', html: (res ? res.outerHTML : '') + com.outerHTML, doc: doc };
  }
  /* Jonatan, 17/12/2026: link com o dispositivo ("art. 121, § 2º, IV, do CP" => #d-p2-i4) mostra no topo
     da gaveta o trecho citado do texto da lei, com o que vem abaixo dele (incisos do parágrafo, alíneas do inciso). */
  function trecho(doc, hash) {
    if (!/^#d-[a-z0-9-]+$/.test(hash || '')) return '';
    var id = hash.slice(1), el = doc.getElementById(id);
    if (!el || !el.closest('.tpl-lei')) return '';
    var ps = [el], n = el.nextElementSibling;
    while (n && n.id && n.id.indexOf(id + '-') === 0) { ps.push(n); n = n.nextElementSibling; }
    var h = ps.map(function (p) { var c = p.cloneNode(true); c.removeAttribute('id'); return c.outerHTML; }).join('');
    return '<section class="tpl-citado" aria-label="Trecho citado"><p class="tpl-citado__rot">Trecho citado</p>' + h + '</section>';
  }
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[data-tpl-modal],a[data-tpj-modal]');
    if (!a || e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
    if (typeof HTMLDialogElement !== 'function' || !window.fetch || !window.DOMParser) return;
    e.preventDefault();
    if (!dlg) monta();
    var url = a.href, jul = a.hasAttribute('data-tpj-modal');
    dlg.querySelector('.tpc-gaveta__topo span').textContent = jul ? 'Julgado comentado' : 'Artigo comentado';
    dlg.querySelector('.tpc-gaveta__ver').textContent = jul ? 'Ler o comentário completo' : 'Abrir a página do artigo';
    var art = a.closest('.tpl-art');
    var rot = art && art.querySelector('h4');
    dlg.querySelector('#tpl-gaveta-titulo').textContent = rot ? rot.textContent : '';
    dlg.querySelector('.tpc-gaveta__corpo').innerHTML = '<p class="tpc-gaveta__carregando">Carregando…</p>';
    dlg.querySelector('.tpc-gaveta__ver').href = url;
    var pr = dlg.querySelector('.tpc-gaveta__praticar');
    var prat = art && art.querySelector('a.tpl-praticar[href]'); var link = prat ? prat.href : ''; /* 0.71.0 */
    pr.hidden = !link; if (link) pr.href = link;
    if (!dlg.open) { dlg.showModal(); document.documentElement.classList.add('tpc-sem-rolagem'); }
    if (typeof window.gtag === 'function') window.gtag('event', jul ? 'julgado_comentado_modal' : 'lei_comentario_modal', { url: url, origem: location.pathname });
    var pag = url.split('#')[0], hash = a.hash || '';
    (cache[pag] ? Promise.resolve(cache[pag]) : fetch(pag, { credentials: 'same-origin' }).then(function (r) { if (!r.ok) throw new Error(r.status); return r.text(); }).then(function (h) { return extrai(h, jul); }))
      .then(function (d) {
        cache[pag] = d;
        if (d.titulo) dlg.querySelector('#tpl-gaveta-titulo').textContent = d.titulo;
        var corpo = dlg.querySelector('.tpc-gaveta__corpo');
        corpo.innerHTML = (!jul && d.doc ? trecho(d.doc, hash) : '') + d.html; corpo.scrollTop = 0; corpo.focus();
      })
      .catch(function () { dlg.close(); location.href = url; });
  });
})();

/* 17/12/2026: página do comentado aberta com #d-... (Ctrl+clique no link do caderno, "Abrir a página do artigo" da gaveta):
   no painel do app o texto da lei vem recolhido; abre e rola até o dispositivo, que o CSS destaca (:target). */
(function () {
  function vai() {
    var h = location.hash;
    if (!/^#d-[a-z0-9-]+$/.test(h)) return;
    var el = document.getElementById(h.slice(1));
    if (!el || !el.closest('.tpl-lei')) return;
    var det = el.closest('details');
    if (det && !det.open) { det.open = true; el.scrollIntoView({ block: 'center' }); }
  }
  vai();
  window.addEventListener('hashchange', vai);
})();

/* 0.40.0: julgados do artigo na página da lei. O chip "N julgados" do card abre a lista (<details>, que já funciona
   sem JS); ao abrir, as teses vêm de tp/v1/lei-seca-juris (só as daquele artigo), fora do HTML da página. */
(function () {
  var C = window.TPI || {};
  if (!document.querySelector('details.tpl-jj')) return;
  // 0.42.0: com JS, o chip com o martelinho abre a lista e o <summary> dentro do card some (sem JS, ele fica).
  document.documentElement.classList.add('tpl-js');
  var feito = {};
  function carrega(d) {
    if (feito[d.id] || !window.fetch || !C.rest) return;
    feito[d.id] = 1;
    var lis = d.querySelectorAll('li[data-k]');
    var ks = [].map.call(lis, function (li) { return li.getAttribute('data-k'); });
    var est = d.querySelector('.tpl-jj__estado');
    est.textContent = 'Carregando as teses…';
    var url = C.rest + 'tp/v1/lei-seca-juris' + (C.rest.indexOf('?') < 0 ? '?' : '&') + 'lei=' + encodeURIComponent(d.getAttribute('data-tpl-lei') || '') + '&k=' + encodeURIComponent(ks.join(','));
    fetch(url, { credentials: 'omit' }).then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); }).then(function (j) {
      var t = (j && j.teses) || {};
      lis.forEach(function (li) {
        var x = t[li.getAttribute('data-k')];
        if (!x) return;
        if (x.t) {
          var p = document.createElement('p'); p.className = 'tpl-jj__tese'; p.textContent = x.t;
          li.insertBefore(p, li.querySelector('.tpl-jj__links'));
        }
        if (/^https:\/\//.test(x.u || '')) {
          var a = document.createElement('a'); a.href = x.u; a.rel = 'noopener nofollow'; a.target = '_blank';
          a.innerHTML = 'Fonte oficial<span class="tpi-sr"> (abre em nova aba)</span>';
          li.querySelector('.tpl-jj__links').appendChild(a);
        }
      });
      est.textContent = '';
    }).catch(function () {
      feito[d.id] = 0;
      est.textContent = 'Não deu para carregar o texto das teses agora. Feche e abra de novo para tentar outra vez.';
    });
  }
  document.querySelectorAll('details.tpl-jj').forEach(function (d) {
    d.addEventListener('toggle', function () {
      var b = document.querySelector('.tpl-chip-jj[aria-controls="' + d.id + '"]');
      if (b) b.setAttribute('aria-expanded', String(d.open));
      if (d.open) carrega(d);
    });
  });
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('.tpl-chip-jj');
    if (!b) return;
    var d = document.getElementById(b.getAttribute('aria-controls'));
    if (!d) return;
    d.open = !d.open;
    if (d.open) { var s = d.querySelector('ul'); if (s) s.focus({ preventScroll: true }); d.scrollIntoView({ block: 'nearest' }); }
    if (typeof window.gtag === 'function' && d.open) window.gtag('event', 'lei_julgados_abrir', { origem: location.pathname });
  });
})();

/* 0.55.0: coluna lateral. Marca no sumário a seção que está na tela (aria-current) e mede os cliques. */
(function () {
  var nav = document.querySelector('.tpi-lateral__sumario');
  var gt = function (nome, p) { if (typeof window.gtag === 'function') window.gtag('event', nome, p); };
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[data-tpi-lateral-app]');
    if (a) gt('lateral_app_clique', { post_id: a.getAttribute('data-tpi-lateral-app') });
  });
  document.addEventListener('tpi:newsletter-inscrito', function (e) {
    gt('generate_lead', { origem: (e.detail && e.detail.origem) || '' });
  });
  if (!nav || !('IntersectionObserver' in window)) return;
  var links = Array.prototype.slice.call(nav.querySelectorAll('a[href^="#"]'));
  var alvos = links.map(function (a) { return document.getElementById(decodeURIComponent(a.getAttribute('href').slice(1))); });
  var atual = -1;
  function marca(i) {
    if (i === atual) return;
    atual = i;
    links.forEach(function (a, j) { if (j === i) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current'); });
    var a = links[i], box = nav;
    if (a && box && box.scrollHeight > box.clientHeight) {
      var r = a.getBoundingClientRect(), b = box.getBoundingClientRect();
      if (r.top < b.top || r.bottom > b.bottom) box.scrollTop += r.top - b.top - 40;
    }
  }
  function calcula() {
    var i = -1;
    alvos.forEach(function (el, j) { if (el && el.getBoundingClientRect().top < window.innerHeight * 0.3) i = j; });
    marca(i);
  }
  var io = new IntersectionObserver(calcula, { rootMargin: '0px 0px -70% 0px' });
  alvos.forEach(function (el) { if (el) io.observe(el); });
  calcula();
})();

/* 0.71.0 (auditoria 11/12/2026): o botão Praticar dos cards da lei sai do servidor sem endereço e sem ícone, para a
   página do Código Civil caber nos 2 MB que o Googlebot lê. Aqui ele ganha o endereço do app (data-tpl-pratica da
   página, com __ART__ no lugar do artigo) e o rótulo completo para leitor de tela. */
(function () {
  function monta() {
    var pg = document.querySelector('[data-tpl-pratica]');
    if (!pg) return;
    var base = pg.getAttribute('data-tpl-pratica') || '';
    if (base.indexOf('__ART__') < 0) return;
    pg.querySelectorAll('a.tpl-praticar:not([href])').forEach(function (a) {
      var art = a.closest('[data-tpl-unit]');
      if (!art) return;
      var n = parseInt(a.getAttribute('data-n'), 10) || 0;
      a.href = base.replace('__ART__', encodeURIComponent(art.getAttribute('data-tpl-unit')));
      a.rel = 'nofollow';
      a.setAttribute('aria-label', n === 1 ? 'Praticar a questão deste artigo no app' : 'Praticar as ' + n + ' questões deste artigo no app');
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', monta); else monta();
})();

/* 13/12/2026: botão "Compartilhar" logo abaixo do título (julgado, edição, caderno, lei seca). O link é
   sempre o canonical da página, sem parâmetros de app e de campanha. No celular abre a folha de compartilhar do
   sistema; no computador copia o link. Fora do painel do app (?tp_embed=1) e de qualquer iframe: lá o app tem o dele.
   Evento GA4 link_share (tipo "site"), o mesmo nome do app. */
(function () {
  if (window.top !== window || document.body.classList.contains('tp-embed')) return;
  function limpa(u) {
    try {
      var x = new URL(u, location.href);
      if (x.origin !== location.origin || /^\/estudar(\/|$)/.test(x.pathname)) return '';
      Array.from(x.searchParams.keys()).forEach(function (k) { if (/^(tp_embed|tp_app|visitante|voltar|fbclid|gclid|msclkid|utm_.+)$/i.test(k)) x.searchParams.delete(k); });
      return x.toString();
    } catch (e) { return ''; }
  }
  function monta() {
    var h1 = document.querySelector('main h1, h1.wp-block-post-title');
    if (!h1 || document.querySelector('.tpi-share')) return;
    var can = document.querySelector('link[rel="canonical"]');
    var url = limpa(can ? can.href : location.href.split('#')[0]);
    if (!url || new URL(url).pathname === '/') return;
    var titulo = (h1.textContent || document.title).trim();
    var toque = typeof navigator.share === 'function' && window.matchMedia && matchMedia('(pointer:coarse)').matches;
    var b = document.createElement('button');
    b.type = 'button'; b.className = 'tpi-share'; b.title = 'Compartilhar o link desta página';
    var ICONE = '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.59 13.51 6.83 3.98"/><path d="m15.41 6.51-6.82 3.98"/></svg>';
    b.innerHTML = ICONE + '<span aria-live="polite">Compartilhar</span>';
    var rot = b.querySelector('span'), t = 0;
    function diz(m) { clearTimeout(t); rot.textContent = m; t = setTimeout(function () { rot.textContent = 'Compartilhar'; }, 2500); }
    function conta(m) { try { if (window.gtag) window.gtag('event', 'link_share', { tipo: 'site', metodo: m }); } catch (e) {} }
    function copia() {
      if (!navigator.clipboard) { diz('Copie o endereço da barra'); conta('failed'); return; }
      navigator.clipboard.writeText(url).then(function () { diz('Link copiado'); conta('copied'); }, function () { diz('Copie o endereço da barra'); conta('failed'); });
    }
    b.addEventListener('click', function () {
      if (!toque) { copia(); return; }
      navigator.share({ title: titulo, url: url }).then(function () { conta('shared'); }, function (e) { if (e && e.name === 'AbortError') conta('cancel'); else copia(); });
    });
    /* Caixa de bloco com o mesmo alinhamento do título: no layout "constrained" do tema, ela fica na coluna do texto. */
    var cx = document.createElement('div');
    cx.className = 'tpi-share-cx' + (h1.classList.contains('alignwide') ? ' alignwide' : '');
    cx.appendChild(b);
    h1.insertAdjacentElement('afterend', cx);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', monta); else monta();
})();

/* 0.73.0 (pedido do Jonatan, 17/12/2026): botão "Imprimir ou salvar em PDF" ao lado de Compartilhar no julgado, na
   edição e nas teses. No celular o mesmo diálogo oferece "Salvar como PDF". Na edição com Resumo, imprime o Resumo
   (CSS da 0.21.0); no resto, o comentário inteiro. Antes de imprimir (botão ou Ctrl+P) abre gabaritos e conceitos;
   depois fecha o que estava fechado. Evento GA4 edicao_imprimir (o mesmo do Resumo), com o tipo da página. */
(function () {
  var corpo = document.body;
  var tipo = (corpo.className.match(/\btpi-tipo-(julgado|periodico|teses)\b/) || [])[1];
  if (!tipo || window.top !== window || corpo.classList.contains('tp-embed')) return;
  var abertos = [];
  window.addEventListener('beforeprint', function () {
    abertos = [];
    document.querySelectorAll('.entry-content details:not([open])').forEach(function (d) { d.open = true; abertos.push(d); });
  });
  window.addEventListener('afterprint', function () { abertos.forEach(function (d) { d.open = false; }); abertos = []; });
  var cx = document.querySelector('.tpi-share-cx');
  if (!cx || cx.querySelector('.tpi-share--imprimir')) return;
  var b = document.createElement('button');
  b.type = 'button'; b.className = 'tpi-share tpi-share--imprimir';
  b.innerHTML = '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9V3h12v6"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="7"/></svg><span class="tpi-share__longo">Imprimir ou salvar em PDF</span><span class="tpi-share__curto">Imprimir / PDF</span>';
  b.setAttribute('aria-label', 'Imprimir ou salvar em PDF');
  b.addEventListener('click', function () {
    if (typeof window.gtag === 'function') window.gtag('event', 'edicao_imprimir', { origem: location.pathname, tipo: tipo, local: 'topo' });
    window.print();
  });
  cx.appendChild(b);
})();
