// Painel: filtros, seletores, dicas e o resto da tela. Tudo o que liga eventos na tela fica em
// iniciar(), que roda de novo quando a tela e trocada sem recarregar (navegacao suave, no fim
// do arquivo): filtros, abas, ordenar e os formularios buscam a tela nova e trocam o corpo da
// pagina, sem voltar para o topo. Os ouvintes de document e window passam por ouvir(), para
// serem soltos antes da troca.
// Filtros: escolher ja aplica (sem botao Aplicar). Mudar o dominio zera a pagina. Listas de
// varios (Produto, Fonte de trafego) e o periodo aplicam ao fechar, clicando fora.
(function () {
  'use strict';
  var ouvintes = [];
  function ouvir(alvo, tipo, fn, op) { alvo.addEventListener(tipo, fn, op); ouvintes.push([alvo, tipo, fn, op]); }
  function soltarOuvintes() {
    for (var i = 0; i < ouvintes.length; i++) { ouvintes[i][0].removeEventListener(ouvintes[i][1], ouvintes[i][2], ouvintes[i][3]); }
    ouvintes = [];
  }
  // Envia um formulario pelo mesmo caminho do clique (a navegacao suave pega o "submit")
  function enviar(f) {
    var ev;
    try { ev = new Event('submit', { bubbles: true, cancelable: true }); } catch (x) { f.submit(); return; }
    if (f.dispatchEvent(ev)) { f.submit(); }
  }
  // A pasta do painel (de onde veio este arquivo): as telas do nucleo moram fora dela (ex.: /conta/)
  var PAINEL = ((document.currentScript && document.currentScript.src) || location.href).split('?')[0].replace(/[^\/]*$/, '');
  // App: o service worker deixa instalar o painel e mostra as notificacoes (sw.php). Uma vez so.
  var sw = 'serviceWorker' in navigator ? navigator.serviceWorker.register(PAINEL + 'sw.php', { scope: PAINEL }).catch(function () { return null; }) : null;

  // Ctrl+Shift+E ou o (i) da barra das abas esconde e mostra os (i) de informacao da tela toda. Fica
  // num cookie que o servidor le (a classe sem-info sai no <html>, lib/layout.php): a tela ja chega sem
  // eles. Fora do iniciar(): o <html> e o document ficam na navegacao suave.
  var alternarInfo = function () {
    var sem = document.documentElement.classList.toggle('sem-info');
    document.cookie = 'track_sem_info=' + (sem ? '1; max-age=31536000' : '; max-age=0') + '; path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
    Array.prototype.forEach.call(document.querySelectorAll('[data-info-alternar]'), function (b) { b.setAttribute('aria-pressed', sem ? 'false' : 'true'); });
    var a = document.querySelector('.aviso-atalho') || document.body.appendChild(document.createElement('div'));
    a.className = 'aviso-atalho';
    a.setAttribute('role', 'status');
    a.textContent = sem ? 'Ícones de informação (i) escondidos. O (i) da barra ou Ctrl+Shift+E mostra de novo.' : 'Ícones de informação (i) de volta. O (i) da barra ou Ctrl+Shift+E esconde.';
    clearTimeout(a.timer);
    a.timer = setTimeout(function () { if (a.parentNode) { a.parentNode.removeChild(a); } }, 2600);
  };
  document.addEventListener('keydown', function (e) {
    if ((e.ctrlKey || e.metaKey) && e.shiftKey && (e.key || '').toLowerCase() === 'e') { e.preventDefault(); alternarInfo(); }
  });
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-info-alternar]');
    if (!b) { return; }
    var mais = b.closest('details');
    if (mais) { mais.open = false; }
    alternarInfo();
  });

  function iniciar() {
  var topoEl = document.querySelector('.topo');
  if (topoEl) {
    var attTopo = function () {
      var h = topoEl.offsetHeight;
      if (h > 0) { document.documentElement.style.setProperty('--topo-alt', h + 'px'); }
    };
    attTopo();
    if (window.ResizeObserver) {
      new ResizeObserver(attTopo).observe(topoEl);
    } else {
      ouvir(window, 'resize', attTopo);
    }
  }
  // Tabelas inteligentes (tabela.js): antes dos seletores, que desenham o "Por pagina"
  if (window.Tabela) { window.Tabela.ligar(document); }
  var form = document.getElementById('filtros');
  if (form) {
    var datas = form.querySelector('[data-datas]');
    var mostrarDatas = function (sim) {
      if (!datas) { return; }
      datas.hidden = !sim;
      var ds = datas.querySelectorAll('input');
      for (var i = 0; i < ds.length; i++) { ds[i].disabled = !sim; }
    };
    form.addEventListener('change', function (e) {
      var alvo = e.target;
      if (alvo.closest && alvo.closest('[data-multi], .sel-multi')) { return; }
      if (alvo.hasAttribute('data-periodo')) {
        if (alvo.value === 'personalizado') {
          mostrarDatas(true);
          var primeira = datas && datas.querySelector('input');
          if (primeira) { primeira.focus(); }
          return;
        }
        mostrarDatas(false);
      }
      // Escolheu o "De": abre o "Até"; o filtro roda quando o "Até" e escolhido
      if (alvo.type === 'date' && alvo.name === 'de' && form.elements.ate) {
        form.elements.ate.min = alvo.value;
        form.elements.ate.focus();
        try { if (form.elements.ate.showPicker) { form.elements.ate.showPicker(); } } catch (x) {}
        return;
      }
      if (alvo.type === 'date' && datas && Array.prototype.some.call(datas.querySelectorAll('input'), function (d) { return !d.value; })) { return; }
      if (alvo.getAttribute('data-reinicia') === 'pagina' && form.elements.pagina) {
        form.elements.pagina.value = '';
      }
      enviar(form);
    });
  }
  // Vendas pela API da Kiwify em segundo plano (so quando a ultima busca tem mais de
  // 10 minutos). Chegou venda nova ou mudou alguma: recarrega a tela com os numeros.
  var sync = document.querySelector('[data-sync]');
  var token = document.getElementById('csrf-painel') || document.querySelector('#form-sair input[name=csrf]');
  if (sync && token && window.fetch) {
    var texto = sync.querySelector('[data-sync-texto]');
    // O Atualizar da barra lateral gira enquanto a busca roda (no Resumo, e o unico sinal dela)
    var giro = document.querySelector('[data-atualizar-lateral]');
    // (nome proprio: o orcamento em massa do gestor declara outra "parar", de outro formato, no mesmo escopo)
    var pararGiro = function () { if (giro) { giro.classList.remove('girando'); } };
    if (giro) { giro.classList.add('girando'); }
    if (texto) { texto.textContent = 'Buscando vendas na API da Kiwify…'; }
    fetch(PAINEL + 'sincronizar.php', { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF': token.value } })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        pararGiro();
        if (d && d.buscou && (d.novas || d.atualizadas || !d.ok)) { navegar(location.href, { manter: true, substituir: true }); return; }
        if (texto) { texto.textContent = 'Vendas da Kiwify pelo webhook e pela API · nada novo agora'; }
      })
      .catch(function () {
        pararGiro();
        if (texto) { texto.textContent = 'Não foi possível buscar as vendas agora. Use o botão Atualizar vendas.'; }
      });
  }

  // Dicas do (i) e dos graficos: uma caixa so, fixa na tela (nao e cortada por tabela com
  // rolagem). Mouse: aparece ao passar e some ao sair. Clique ou toque: fixa ate clicar fora
  // ou apertar Esc (no celular nao existe "passar o mouse"). Teclado: aparece no foco.
  // data-dica-titulo vira a primeira linha, em negrito; o texto respeita as quebras de linha.
  var caixa = null, alvoDica = null, fixa = false;
  function posicionar() {
    if (!caixa || !alvoDica) { return; }
    var r = alvoDica.getBoundingClientRect();
    var larg = caixa.offsetWidth, alt = caixa.offsetHeight;
    var x = Math.min(Math.max(8, r.left + r.width / 2 - larg / 2), window.innerWidth - larg - 8);
    var y = r.bottom + 8 + alt > window.innerHeight ? r.top - alt - 8 : r.bottom + 8;
    caixa.style.left = x + 'px';
    caixa.style.top = Math.max(8, y) + 'px';
  }
  function mostrar(alvo) {
    var texto = alvo.getAttribute('data-dica');
    if (!texto) { return; }
    if (alvo.hasAttribute('data-ver-anuncio') && window.matchMedia && window.matchMedia('(max-width:767px)').matches) { return; } // em tela estreita o tooltip do olho so atrapalha o clique
    // Uma camada flutuante por vez (13/11/2026): com o menu "..." aberto, a dica nao abre por cima
    var menuAberto = document.querySelector('details.menu-linha[open]');
    if (menuAberto && !menuAberto.contains(alvo)) { return; }
    if (previaFixa) { return; }
    if (!caixa) { caixa = document.createElement('div'); caixa.className = 'dica'; caixa.id = 'dica-painel'; caixa.setAttribute('role', 'tooltip'); document.body.appendChild(caixa); }
    caixa.textContent = '';
    var titulo = alvo.getAttribute('data-dica-titulo');
    if (titulo) { var b = document.createElement('b'); b.textContent = titulo; caixa.appendChild(b); }
    var corpo = document.createElement('span'); corpo.textContent = texto; caixa.appendChild(corpo);
    if (alvoDica && alvoDica !== alvo) { alvoDica.removeAttribute('aria-describedby'); }
    alvoDica = alvo;
    alvo.setAttribute('aria-describedby', 'dica-painel');
    caixa.style.display = 'block';
    posicionar();
  }
  function esconder() {
    if (caixa) { caixa.style.display = 'none'; }
    if (alvoDica) { alvoDica.removeAttribute('aria-describedby'); }
    alvoDica = null;
    fixa = false;
  }
  var comDica = function (el) { return el && el.closest ? el.closest('[data-dica]') : null; };
  ouvir(document, 'pointerover', function (e) { var a = comDica(e.target); if (e.pointerType === 'mouse' && a && !fixa) { mostrar(a); } });
  ouvir(document, 'pointerout', function (e) { var a = comDica(e.target); if (e.pointerType === 'mouse' && a && !fixa && !a.contains(e.relatedTarget)) { esconder(); } });
  ouvir(document, 'focusin', function (e) { var a = comDica(e.target); if (a && !fixa) { mostrar(a); } });
  ouvir(document, 'focusout', function () { if (!fixa) { esconder(); } });
  // Clique ou toque no (i) ou num grafico fixa a dica; dentro de link, aba ou rotulo, nao navega.
  // Botao com dica (data-dica-botao, ex.: a analise diaria so com o icone): o clique e do botao.
  ouvir(document, 'click', function (e) {
    var a = comDica(e.target);
    if (a && a.hasAttribute('data-dica-botao')) { esconder(); return; }
    if (a) {
      if (a.closest('a, button, summary, label')) { e.preventDefault(); e.stopPropagation(); }
      if (fixa && alvoDica === a) { esconder(); } else { mostrar(a); fixa = true; }
      return;
    }
    if (fixa) { esconder(); }
  }, true);
  ouvir(document, 'keydown', function (e) { if (e.key === 'Escape' && alvoDica) { esconder(); } });
  ouvir(window, 'scroll', function () { if (fixa) { posicionar(); } else { esconder(); } }, true);
  ouvir(window, 'resize', function () { if (fixa) { posicionar(); } });

  // O "..." da linha (13/11/2026, pedido do Kenio). Uma camada flutuante por vez: abrir um menu fecha a dica e os
  // outros menus (e a dica nao abre com ele aberto, no mostrar() acima). Aberto, o menu vira position: fixed (classe
  // flutua): sai do corte da area que rola e de baixo das celulas fixas. Fica embaixo da linha, alinhado ao "...";
  // se nao couber, em cima da linha; sempre dentro da tela. Esc fecha (o ouvinte de Esc la embaixo), clicar fora
  // fecha, e rolar ou mudar o tamanho da tela reposiciona (ou fecha, se a linha saiu da tela).
  // A area livre da tela para o que flutua: no celular, sem a barra do polegar (embaixo) e a barra do menu (em cima)
  function areaLivre() {
    var m = 8, cima = m, baixo = window.innerHeight - m;
    var barra = document.querySelector('.nav-celular'), topo = document.querySelector('.lateral');
    if (barra && getComputedStyle(barra).position === 'fixed') { var rb = barra.getBoundingClientRect(); if (rb.height && rb.top < baixo + m) { baixo = rb.top - m; } }
    if (topo && /sticky|fixed/.test(getComputedStyle(topo).position)) { var rt = topo.getBoundingClientRect(); if (rt.width >= window.innerWidth - 1 && rt.top <= 0 && rt.bottom > 0) { cima = rt.bottom + m; } }
    return { m: m, cima: cima, baixo: baixo };
  }
  function posMenu(d) {
    var p = d.querySelector('.menu-linha-painel'), s = d.querySelector('summary');
    if (!p || !s) { return; }
    var linha = (d.closest('tr') || d).getBoundingClientRect(), rs = s.getBoundingClientRect(), area = areaLivre(), m = area.m, cima = area.cima, baixo = area.baixo;
    if (rs.bottom < cima || rs.top > baixo) { d.open = false; return; }
    var larg = p.offsetWidth, alt = p.offsetHeight;
    var x = Math.min(Math.max(m, rs.right - larg), window.innerWidth - larg - m);
    var y = linha.bottom + 4;
    if (y + alt > baixo) { y = linha.top - alt - 4; }
    if (y < cima) { y = Math.max(cima, baixo - alt); }
    p.style.left = Math.round(x) + 'px';
    p.style.top = Math.round(y) + 'px';
    // Um pai com transform (a entrada animada do <main>, por exemplo) vira a referencia do position: fixed e desloca o
    // menu. Mede onde ele ficou e corrige a diferenca: o menu cai no lugar mesmo com a animacao parada no meio.
    var real = p.getBoundingClientRect(), dx = real.left - x, dy = real.top - y;
    if (Math.abs(dx) > 0.5 || Math.abs(dy) > 0.5) { p.style.left = Math.round(x - dx) + 'px'; p.style.top = Math.round(y - dy) + 'px'; }
  }
  ouvir(document, 'toggle', function (e) {
    var d = e.target;
    if (!d.matches || !d.matches('details.menu-linha')) { return; }
    var p = d.querySelector('.menu-linha-painel');
    if (d.open) {
      esconder();
      fecharPrevia();
      Array.prototype.forEach.call(document.querySelectorAll('details.menu-linha[open]'), function (o) { if (o !== d) { o.open = false; } });
      d.classList.add('flutua');
      posMenu(d);
    } else {
      d.classList.remove('flutua');
      if (p) { p.style.left = ''; p.style.top = ''; }
    }
  }, true);
  ouvir(document, 'click', function (e) {
    var d = document.querySelector('details.menu-linha[open]');
    if (d && !d.contains(e.target)) { d.open = false; }
  });
  ouvir(window, 'scroll', function () { var d = document.querySelector('details.menu-linha[open].flutua'); if (d) { posMenu(d); } }, true);
  ouvir(window, 'resize', function () { var d = document.querySelector('details.menu-linha[open].flutua'); if (d) { posMenu(d); } });

  // A miniatura do criativo (13/11/2026, pedido do Kenio): ao passar o mouse, no foco ou no toque, a previa de 192 px.
  // Uma camada por vez: ela fecha a dica e o menu, e o menu e o popup a fecham. Fica embaixo da linha (ou em cima, se
  // nao couber), dentro da area livre. Mouse: some ao sair; toque ou clique: fica ate tocar fora ou apertar Esc.
  var previa = null, previaDe = null, previaFixa = false;
  function fecharPrevia() { if (previa) { previa.hidden = true; } previaDe = null; previaFixa = false; }
  function posPrevia() {
    if (!previa || !previaDe) { return; }
    var area = areaLivre(), linha = (previaDe.closest('tr') || previaDe).getBoundingClientRect(), rb = previaDe.getBoundingClientRect();
    if (rb.bottom < area.cima || rb.top > area.baixo) { fecharPrevia(); return; }
    var larg = previa.offsetWidth, alt = previa.offsetHeight;
    var x = Math.min(Math.max(area.m, rb.left), window.innerWidth - larg - area.m);
    var y = linha.bottom + 4;
    if (y + alt > area.baixo) { y = linha.top - alt - 4; }
    if (y < area.cima) { y = Math.max(area.cima, area.baixo - alt); }
    previa.style.left = Math.round(x) + 'px';
    previa.style.top = Math.round(y) + 'px';
  }
  function abrirPrevia(b, fixar) {
    var src = b.getAttribute('data-criativo') || '';
    if (!/^meta-criativo\.php\?/.test(src)) { return; }
    if (document.querySelector('details.menu-linha[open]') || document.querySelector('dialog.anuncio-pop[open]')) { return; }
    esconder();
    if (!previa) {
      previa = document.createElement('div'); previa.className = 'criativo-previa'; previa.hidden = true;
      var im = document.createElement('img'); im.width = 192; im.height = 192; im.alt = ''; previa.appendChild(im);
      document.body.appendChild(previa);
    }
    var img = previa.querySelector('img');
    if (img.getAttribute('src') !== src) { img.src = src; }
    img.alt = b.getAttribute('data-nome') || '';
    previa.hidden = false; previaDe = b; previaFixa = !!fixar;
    posPrevia();
  }
  var comMini = function (el) { return el && el.closest ? el.closest('button.criativo-mini') : null; };
  ouvir(document, 'pointerover', function (e) { var b = comMini(e.target); if (b && e.pointerType === 'mouse' && !previaFixa) { abrirPrevia(b, false); } });
  ouvir(document, 'pointerout', function (e) { var b = comMini(e.target); if (b && e.pointerType === 'mouse' && !previaFixa && previaDe === b && !b.contains(e.relatedTarget)) { fecharPrevia(); } });
  ouvir(document, 'focusin', function (e) { var b = comMini(e.target); if (b && !previaFixa) { abrirPrevia(b, false); } });
  ouvir(document, 'focusout', function (e) { if (comMini(e.target) && !previaFixa) { fecharPrevia(); } });
  ouvir(document, 'click', function (e) {
    var b = comMini(e.target);
    if (b) { if (previaFixa && previaDe === b) { fecharPrevia(); } else { abrirPrevia(b, true); } return; }
    if (previaFixa) { fecharPrevia(); }
  });
  ouvir(document, 'keydown', function (e) { if (e.key === 'Escape' && previaDe) { fecharPrevia(); } });
  ouvir(window, 'scroll', function () { if (previaDe) { if (previaFixa) { posPrevia(); } else { fecharPrevia(); } } }, true);
  ouvir(window, 'resize', function () { if (previaDe) { posPrevia(); } });

  // O popup "Ver o anuncio" (13/11/2026, pedido do Kenio): o olho da linha abre um <dialog> modal com o nome, o
  // conjunto, o selo do status, as setas (a ordem da tabela como esta na tela, com o filtro e a ordenacao de agora; o
  // teclado anda com as setas), a previa da Meta e os numeros do periodo. Uma camada por vez: abrir fecha o menu, a dica
  // e a previa da miniatura. Esc e o clique fora fecham; o foco volta ao olho do anuncio que estava na tela.
  // A previa vem do meta-previa.php (Alicerce), so ao abrir ou trocar de anuncio ou de formato. Tudo o que vem da Meta
  // entra com textContent; o iframe so com o endereco da Meta (www.facebook.com), com sandbox e sem referrer. Se a Meta
  // falhar, a reserva (a nossa imagem, os textos e o Gerenciador): o anuncio nunca deixa de aparecer.
  var pop = document.getElementById('anuncio-pop');
  var apOlho = null, apDados = {}, apPedido = 0, apUltimo = null;
  // So a previa oficial da Meta, pelo caminho inteiro (o mesmo que o servidor e a CSP aceitam; seguranca, N3)
  var PREVIA_META = /^https:\/\/www\.facebook\.com\/ads\/api\/preview_iframe\.php\?/;
  var SELO_CLASSE = { ativo: 'ok', pausado: 'neutro', arquivado: 'neutro', conjunto_pausado: 'alerta', campanha_pausada: 'alerta', em_analise: 'alerta', reprovado: 'erro', com_problema: 'erro' };
  var SELO_TEXTO = { ativo: 'Ativo', pausado: 'Pausado', arquivado: 'Arquivado', conjunto_pausado: 'Conjunto pausado', campanha_pausada: 'Campanha pausada', em_analise: 'Em análise', reprovado: 'Reprovado', com_problema: 'Com problema' };
  var STATUS_META = { ACTIVE: 'ativo', PAUSED: 'pausado', ADSET_PAUSED: 'conjunto_pausado', CAMPAIGN_PAUSED: 'campanha_pausada', IN_PROCESS: 'em_analise', PENDING_REVIEW: 'em_analise', PREAPPROVED: 'em_analise',
    DISAPPROVED: 'reprovado', WITH_ISSUES: 'com_problema', PENDING_BILLING_INFO: 'com_problema', ARCHIVED: 'arquivado', DELETED: 'arquivado' };
  function apEl(sel) { return pop.querySelector(sel); }
  function novo(tag, classe, texto) { var n = document.createElement(tag); if (classe) { n.className = classe; } if (texto !== undefined && texto !== null) { n.textContent = String(texto); } return n; }
  function olhos() {
    return Array.prototype.filter.call(document.querySelectorAll('.tabela.gestor tbody tr[data-id] [data-ver-anuncio]'), function (b) { var tr = b.closest('tr'); return tr && !tr.hidden && tr.getClientRects().length > 0; });
  }
  function lerDados(b) { try { return JSON.parse(b.getAttribute('data-anuncio') || '{}') || {}; } catch (e) { return {}; } }
  function pintarSelo(chave, texto) {
    var s = apEl('[data-ap-selo]');
    if (!SELO_CLASSE[chave]) { s.hidden = true; return; }
    s.className = 'selo ap-selo ' + SELO_CLASSE[chave]; s.textContent = texto ? String(texto) : SELO_TEXTO[chave]; s.hidden = false;
  }
  function linkGer(href) {
    if (!href || !/^https:\/\/([a-z0-9-]+\.)*facebook\.com\//.test(href)) { return null; }
    var a = novo('a', 'ap-ger', 'Abrir no Gerenciador'); a.href = href; a.target = '_blank'; a.rel = 'noopener noreferrer'; return a;
  }
  function imagemNossa(src, nome) {
    if (!src || !/^meta-criativo\.php\?/.test(src)) { return null; }
    var i = novo('img', 'ap-mini-grande'); i.src = src; i.alt = nome || ''; return i;
  }
  function apCorpo(nos) { var c = apEl('[data-ap-corpo]'); while (c.firstChild) { c.removeChild(c.firstChild); } nos.forEach(function (n) { if (n) { c.appendChild(n); } }); }
  function apNumeros(d) {
    var p = apEl('[data-ap-num]'); p.textContent = '';
    [['Gasto', d.gasto], ['Vendas', d.vendas], ['ROI', d.roi], ['CTR', d.ctr]].forEach(function (x) {
      if (!x[1]) { return; } var s = novo('span', null, x[0] + ' '); s.appendChild(novo('b', null, x[1])); p.appendChild(s);
    });
  }
  function apFormatos(lista, atual) {
    var box = apEl('[data-ap-formatos]'); box.textContent = '';
    if (!Array.isArray(lista) || lista.length < 2) { box.hidden = true; return; }
    lista.forEach(function (f) {
      if (!f || !/^[a-z_]{2,20}$/.test(String(f.id))) { return; }
      var b = novo('button', null, f.nome || f.id); b.type = 'button'; b.setAttribute('data-ap-formato', f.id); b.setAttribute('aria-pressed', String(f.id === atual)); box.appendChild(b);
    });
    box.hidden = !box.firstChild;
  }
  function apReserva(rv) {
    var box = novo('div', 'ap-reserva'), img = imagemNossa(rv.img, apDados.nome) || imagemNossa(apDados.mini, apDados.nome);
    if (img) { box.appendChild(img); }
    if (rv.titulo) { box.appendChild(novo('p', 'ap-r-titulo', rv.titulo)); }
    if (rv.texto) { box.appendChild(novo('p', 'ap-r-texto', rv.texto)); }
    if (rv.descricao) { box.appendChild(novo('p', 'ap-r-desc', rv.descricao)); }
    if (rv.botao) { box.appendChild(novo('span', 'ap-r-botao', rv.botao)); }
    if (!box.firstChild) { box.appendChild(novo('p', 'ap-carregando', 'A Meta não mandou a prévia deste anúncio.')); }
    return box;
  }
  // A previa da Meta e um iframe de outro dominio: se o Facebook devolver a pagina de "previa expirada", ela carrega
  // normalmente e o painel nao enxerga o erro. Por isso a reserva (imagem maior, textos do criativo) fica ABERTA por padrao,
  // logo acima da previa, num bloco compacto; quem nao quer ve-la fecha no resumo.
  function apAlternativa(rv) {
    var d = novo('details', 'ap-alt'), s = novo('summary', null, 'Imagem e textos do anúncio');
    d.open = true;
    d.appendChild(s); d.appendChild(apReserva(rv || {}));
    return d;
  }
  function apMostrar(j) {
    apUltimo = j;
    if (j.status && SELO_CLASSE[j.status.selo]) { pintarSelo(j.status.selo, j.status.texto); }
    apFormatos(j.formatos, j.formato);
    var nos = [];
    if (j.aviso) { nos.push(novo('p', 'ap-aviso', j.aviso)); }
    if (typeof j.iframe_src === 'string' && PREVIA_META.test(j.iframe_src)) {
      var f = document.createElement('iframe');
      f.title = 'Prévia do anúncio';
      f.setAttribute('referrerpolicy', 'no-referrer');
      f.setAttribute('sandbox', 'allow-scripts allow-same-origin'); // sem allow-popups (seguranca, N1): o clique dentro da previa nao abre a pagina de venda
      if (Array.isArray(j.iframe_tam) && j.iframe_tam.length === 2) {
        f.width = String(Math.max(200, Math.min(1000, Number(j.iframe_tam[0]) || 0)));
        f.height = String(Math.max(200, Math.min(1400, Number(j.iframe_tam[1]) || 0)));
      }
      f.src = j.iframe_src;
      var moldura = novo('div', 'ap-moldura'); moldura.appendChild(f);
      nos.push(apAlternativa(j.reserva)); // em cima da previa (que tem uns 690 px): embaixo dela, ninguem acharia
      nos.push(moldura);
    } else {
      nos.push(apReserva(j.reserva || {}));
    }
    nos.push(linkGer(j.reserva && j.reserva.gerenciador) || linkGer(apDados.ger)); // o da Meta, se valer; senao, o da linha
    apCorpo(nos);
    apEscala();
  }
  // A previa da Meta cabe na largura que sobra: encolhe na proporcao (nunca aumenta)
  function apEscala() {
    var m = pop && pop.querySelector('.ap-moldura'), f = m && m.querySelector('iframe');
    if (!f) { return; }
    var c = apEl('[data-ap-corpo]'), cs = getComputedStyle(c);
    var livre = c.clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight);
    var w = Number(f.width) || 540, h = Number(f.height) || 690, k = Math.min(1, livre / w);
    f.style.transform = k < 1 ? 'scale(' + k.toFixed(4) + ')' : '';
    m.style.width = Math.floor(w * k) + 'px';
    m.style.height = Math.floor(h * k) + 'px';
  }
  function apErro(st) {
    var msg = st === 403 ? 'Você não tem acesso a este anúncio.' : st === 404 ? 'Este anúncio não existe mais na Meta.' : 'Não deu para carregar a prévia agora.';
    var nos = [imagemNossa(apDados.mini, apDados.nome), novo('p', 'ap-erro', msg)];
    if (st !== 403 && st !== 404) { var t = novo('button', 'botao', 'Tentar de novo'); t.type = 'button'; t.setAttribute('data-ap-tentar', ''); nos.push(t); }
    nos.push(linkGer(apDados.ger));
    apCorpo(nos);
  }
  function apCarregar(formato) {
    var d = apDados, pedido = ++apPedido;
    apCorpo([imagemNossa(d.mini, d.nome), novo('p', 'ap-carregando', 'Carregando a prévia…')]);
    fetch('meta-previa.php?id=' + encodeURIComponent(d.id || '') + (formato ? '&formato=' + encodeURIComponent(formato) : ''), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { return r.json().then(function (j) { return { st: r.status, j: j }; }, function () { return { st: r.status, j: null }; }); })
      .then(function (x) { if (pedido !== apPedido || !pop.open) { return; } if (x.j && x.j.ok) { apMostrar(x.j); } else { apErro(x.st); } })
      .catch(function () { if (pedido === apPedido && pop.open) { apErro(0); } });
  }
  function apMostrarAnuncio(b) {
    var lista = olhos(), i = lista.indexOf(b);
    apOlho = b; apDados = lerDados(b);
    apEl('#ap-nome').textContent = apDados.nome || 'Anúncio';
    apEl('[data-ap-conj]').textContent = apDados.conjunto || '';
    pintarSelo(STATUS_META[apDados.status], null);
    apEl('[data-ap-pos]').textContent = i >= 0 ? (i + 1) + ' de ' + lista.length : '';
    var ant = apEl('[data-ap-ant]'), prox = apEl('[data-ap-prox]'), semAnt = i <= 0, semProx = i < 0 || i >= lista.length - 1;
    var tinhaFoco = document.activeElement;
    ant.disabled = semAnt;
    prox.disabled = semProx;
    // O botao que fica desabilitado perde o foco (o foco cai no body, fora do popup) e as setas do teclado deixavam de chegar:
    // depois de atualizar os dois botoes, o foco passa para o outro (ou para o Fechar, se os dois ficam desabilitados).
    if ((tinhaFoco === ant && semAnt) || (tinhaFoco === prox && semProx)) {
      var vizinho = !semAnt ? ant : (!semProx ? prox : apEl('[data-ap-fechar]'));
      if (vizinho) { vizinho.focus(); }
    }
    apEl('[data-ap-formatos]').hidden = true;
    apNumeros(apDados);
    apCarregar('');
  }
  function apAndar(passo) { var lista = olhos(), alvo = lista[lista.indexOf(apOlho) + passo]; if (alvo) { apMostrarAnuncio(alvo); } }
  if (pop && typeof pop.showModal === 'function') {
    ouvir(document, 'click', function (e) {
      var b = e.target.closest ? e.target.closest('[data-ver-anuncio]') : null;
      if (!b) { return; }
      e.preventDefault();
      Array.prototype.forEach.call(document.querySelectorAll('details.menu-linha[open]'), function (d) { d.open = false; });
      esconder(); fecharPrevia();
      apMostrarAnuncio(b);
      if (!pop.open) { pop.showModal(); }
    });
    pop.addEventListener('click', function (e) {
      if (e.target === pop) { pop.close(); return; }
      var t = e.target.closest ? e.target.closest('button') : null;
      if (!t || t.disabled) { return; }
      if (t.hasAttribute('data-ap-fechar')) { pop.close(); }
      else if (t.hasAttribute('data-ap-ant')) { apAndar(-1); }
      else if (t.hasAttribute('data-ap-prox')) { apAndar(1); }
      else if (t.hasAttribute('data-ap-tentar')) { apCarregar(''); }
      else if (t.hasAttribute('data-ap-formato')) {
        Array.prototype.forEach.call(pop.querySelectorAll('[data-ap-formato]'), function (x) { x.setAttribute('aria-pressed', String(x === t)); });
        apCarregar(t.getAttribute('data-ap-formato'));
      }
    });
    ouvir(window, 'resize', function () { if (pop.open) { apEscala(); } });
    ouvir(document, 'securitypolicyviolation', function (e) {
      if (!pop.open || (e.effectiveDirective || e.violatedDirective || '').indexOf('frame-src') !== 0) { return; }
      var m = pop.querySelector('.ap-moldura');
      if (!m) { return; }
      var aviso = novo('p', 'ap-aviso', 'A prévia da Meta não abriu aqui. Abaixo, a imagem e os textos do anúncio.');
      m.parentNode.insertBefore(aviso, m);
      m.parentNode.replaceChild(apReserva((apUltimo && apUltimo.reserva) || {}), m);
      var alt = pop.querySelector('.ap-alt'); if (alt) { alt.parentNode.removeChild(alt); }
    });
    // As setas andam entre os anuncios com o popup aberto, mesmo que o foco tenha caido no body (o popup e modal, mas o body
    // recebe a tecla quando o elemento focado some ou fica desabilitado).
    ouvir(document, 'keydown', function (e) {
      if (!pop.open || (e.target.closest && e.target.closest('input, select, textarea'))) { return; }
      // Segurar a seta repete o evento: so o primeiro anda, para nao gastar o limite de aberturas da previa (meta-previa.php)
      if (e.key === 'ArrowLeft') { e.preventDefault(); if (!e.repeat) { apAndar(-1); } } else if (e.key === 'ArrowRight') { e.preventDefault(); if (!e.repeat) { apAndar(1); } }
    });
    pop.addEventListener('close', function () {
      if (pop.open) { return; } // o evento chega depois: se o popup ja reabriu, o corpo novo nao se esvazia
      apPedido++;
      apCorpo([]); // o iframe sai junto: um video da Meta para de tocar
      if (apOlho && document.contains(apOlho) && apOlho.getClientRects().length) { apOlho.focus(); }
    });
  }

  // Sombra de "tem mais colunas" (13/11/2026, pedido do Kenio): a tabela vai para uma caixa (.rolagem-gestor), e a
  // caixa ganha tem-mais-direita e tem-mais-esquerda conforme a rolagem. O CSS poe a sombra na borda da caixa, por
  // cima de tudo e sem pegar clique (lib/layout.php). Atualiza no scroll, no resize e quando a tabela muda de largura
  // (colunas ligadas ou desligadas).
  Array.prototype.forEach.call(document.querySelectorAll('.tabela.gestor'), function (s) {
    var caixa = s.parentElement && s.parentElement.classList.contains('rolagem-gestor') ? s.parentElement : null;
    if (!caixa) { caixa = document.createElement('div'); caixa.className = 'rolagem-gestor'; s.parentNode.insertBefore(caixa, s); caixa.appendChild(s); }
    var marcar = function () {
      var fim = s.scrollWidth - s.clientWidth;
      caixa.classList.toggle('tem-mais-direita', fim > 1 && s.scrollLeft < fim - 1);
      caixa.classList.toggle('tem-mais-esquerda', s.scrollLeft > 1);
    };
    ouvir(s, 'scroll', marcar, { passive: true });
    ouvir(window, 'resize', marcar);
    if (window.ResizeObserver) { var t = s.querySelector('table'); var ro = new ResizeObserver(marcar); ro.observe(s); if (t) { ro.observe(t); } }
    marcar();
  });

  // Instalar como app (o service worker e registrado uma vez, la em cima)
  var instalavel = null;
  var instalado = window.matchMedia && window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
  var app = document.querySelector('[data-app]');
  function mostrarApp() {
    if (!app) { return; }
    var estado = app.querySelector('[data-app-estado]');
    var botao = app.querySelector('[data-instalar]');
    var ios = /iPhone|iPad|iPod/.test(navigator.userAgent);
    botao.hidden = !instalavel || instalado;
    app.querySelector('[data-ios]').hidden = !ios || instalado;
    app.querySelector('[data-outro]').hidden = ios || instalado || !!instalavel;
    estado.textContent = instalado ? 'O painel já está instalado como app neste aparelho.'
      : (instalavel ? 'Pode instalar o painel como app neste aparelho.' : 'Veja abaixo como instalar neste aparelho.');
  }
  ouvir(window, 'beforeinstallprompt', function (e) { e.preventDefault(); instalavel = e; mostrarApp(); });
  ouvir(window, 'appinstalled', function () { instalado = true; instalavel = null; mostrarApp(); });
  if (app) {
    app.querySelector('[data-instalar]').addEventListener('click', function () {
      if (!instalavel) { return; }
      instalavel.prompt();
      instalavel.userChoice.then(function () { instalavel = null; mostrarApp(); });
    });
    mostrarApp();
  }

  // Notificacoes neste aparelho (Configuracoes): ligar, testar e desligar
  var push = document.querySelector('[data-push]');
  function chamar(acao, corpo) {
    return fetch(PAINEL + 'notificacoes.php?acao=' + acao, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'X-CSRF': token ? token.value : '', 'Content-Type': 'application/json' },
      body: JSON.stringify(corpo || {})
    }).then(function (r) { return r.json(); });
  }
  function chaveBytes(b64) {
    var s = (b64 + '===='.slice(b64.length % 4 || 4)).replace(/-/g, '+').replace(/_/g, '/');
    var bin = atob(s), out = new Uint8Array(bin.length);
    for (var i = 0; i < bin.length; i++) { out[i] = bin.charCodeAt(i); }
    return out;
  }
  function nomeAparelho() {
    var ua = navigator.userAgent;
    var so = /iPhone|iPad/.test(ua) ? 'iPhone' : (/Android/.test(ua) ? 'Android' : (/Mac/.test(ua) ? 'Mac' : (/Windows/.test(ua) ? 'Windows' : 'Computador')));
    var nav = /Edg\//.test(ua) ? 'Edge' : (/Chrome\//.test(ua) ? 'Chrome' : (/Firefox\//.test(ua) ? 'Firefox' : (/Safari\//.test(ua) ? 'Safari' : 'navegador')));
    return so + ' · ' + nav + (instalado ? ' (app)' : '');
  }
  if (push && sw) {
    var estadoP = push.querySelector('[data-push-estado]');
    var ligar = push.querySelector('[data-push-ligar]');
    var testar = push.querySelector('[data-push-testar]');
    var desligar = push.querySelector('[data-push-desligar]');
    var avisar = function (t) { estadoP.textContent = t; };
    var atualizar = function () {
      sw.then(function (reg) {
        if (!reg || !('PushManager' in window) || !('Notification' in window)) {
          avisar(/iPhone|iPad/.test(navigator.userAgent) && !instalado
            ? 'No iPhone, as notificações funcionam com o painel instalado na Tela de Início (veja em Aplicativo).'
            : 'Este navegador não recebe notificações. Use o Chrome, o Edge, o Firefox ou o Safari atualizado.');
          return;
        }
        reg.pushManager.getSubscription().then(function (sub) {
          var negado = Notification.permission === 'denied';
          ligar.hidden = !!sub || negado;
          testar.hidden = desligar.hidden = !sub;
          avisar(sub ? 'Ligadas neste aparelho.' : (negado ? 'As notificações estão bloqueadas neste navegador. Libere nas configurações do site (cadeado na barra de endereço) e recarregue.' : 'Desligadas neste aparelho.'));
        });
      });
    };
    ligar.addEventListener('click', function () {
      avisar('Ligando…');
      Notification.requestPermission().then(function (perm) {
        if (perm !== 'granted') { atualizar(); return null; }
        // ready: o service worker ja ativo (na primeira visita ele ainda esta instalando)
        return Promise.all([navigator.serviceWorker.ready, chamar('chave')]).then(function (r) {
          if (!r[1].ok) { throw new Error(r[1].erro || 'Não foi possível ligar.'); }
          return r[0].pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: chaveBytes(r[1].chave) });
        }).then(function (sub) {
          var j = sub.toJSON();
          j.aparelho = nomeAparelho();
          return chamar('inscrever', j);
        }).then(function (r) {
          if (r && !r.ok) { throw new Error(r.erro); }
          atualizar();
        });
      }).catch(function (e) { avisar(e && e.message ? e.message : 'Não foi possível ligar as notificações.'); });
    });
    testar.addEventListener('click', function () {
      avisar('Enviando…');
      chamar('testar').then(function (r) { avisar(r.ok ? 'Enviado. A notificação deve chegar em instantes.' : (r.erro || 'Falhou.')); });
    });
    desligar.addEventListener('click', function () {
      sw.then(function (reg) { return reg.pushManager.getSubscription(); }).then(function (sub) {
        if (!sub) { return null; }
        return chamar('cancelar', { endpoint: sub.endpoint }).then(function () { return sub.unsubscribe(); });
      }).then(atualizar);
    });
    atualizar();
  }

  // Celular: listas viram cartoes; cada celula leva o titulo da coluna (data-rotulo)
  var listas = document.querySelectorAll('.tabela.lista table');
  for (var li = 0; li < listas.length; li++) {
    var linhasL = listas[li].rows;
    if (!linhasL.length) { continue; }
    var rotulos = [], secundarias = [];
    for (var hc = 0; hc < linhasL[0].cells.length; hc++) {
      secundarias.push(linhasL[0].cells[hc].hasAttribute('data-secundaria'));
      var th = linhasL[0].cells[hc].cloneNode(true);
      var infos = th.querySelectorAll('.info');
      for (var ii = 0; ii < infos.length; ii++) { infos[ii].parentNode.removeChild(infos[ii]); }
      rotulos.push(th.textContent.replace(/\s+/g, ' ').trim());
    }
    for (var r = 1; r < linhasL.length; r++) {
      var col = 0;
      for (var c = 0; c < linhasL[r].cells.length; c++) {
        var cel = linhasL[r].cells[c];
        if (cel.colSpan === 1 && rotulos[col]) { cel.setAttribute('data-rotulo', rotulos[col]); }
        if (cel.colSpan === 1 && secundarias[col]) { cel.classList.add('secundaria'); }
        col += cel.colSpan;
      }
    }
  }

  // Menu "Mais" da barra de baixo: fecha ao tocar fora ou ao escolher
  var navMais = document.querySelector('.nav-mais');
  if (navMais) {
    ouvir(document, 'click', function (e) { if (navMais.open && !navMais.contains(e.target)) { navMais.open = false; } });
  }

  // Atualizar (so o icone): gira enquanto a busca roda
  var atualizar = document.querySelectorAll('.form-atualizar');
  for (var fa = 0; fa < atualizar.length; fa++) {
    atualizar[fa].addEventListener('submit', function (e) {
      var b = e.target.querySelector('.botao-icone, .conta-icone');
      if (b) { b.classList.add('girando'); b.setAttribute('aria-busy', 'true'); }
    });
  }

  // Formularios marcados com data-auto (filtros do Resumo) enviam ao mudar
  var autos = document.querySelectorAll('form[data-auto]');
  for (var a = 0; a < autos.length; a++) {
    autos[a].addEventListener('change', function (e) { if (!e.target.closest('.sel-multi')) { enviar(this); } });
  }


  // Aparencia: a cor livre mostra a previa enquanto arrasta e grava ao escolher. Mesmo limite
  // de luminosidade do lib/tema.php: base escura, texto claro.
  function luminosidade(hex) {
    var c = [1, 3, 5].map(function (i) {
      var v = parseInt(hex.substr(i, 2), 16) / 255;
      return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
    });
    return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
  }
  var cores = document.querySelectorAll('[data-tema-cor]');
  for (var tc = 0; tc < cores.length; tc++) {
    cores[tc].addEventListener('input', function () {
      var raiz = document.documentElement;
      raiz.style.setProperty('--base', this.value);
      raiz.setAttribute('data-base', '');
      raiz.setAttribute('data-tema', luminosidade(this.value) < 0.4 ? 'escuro' : 'claro');
      raiz.setAttribute('data-bs-theme', luminosidade(this.value) < 0.4 ? 'dark' : 'light');
      var hex = this.closest('form').querySelector('[data-tema-hex]');
      if (hex) { hex.textContent = this.value.toUpperCase(); }
    });
    cores[tc].addEventListener('change', function () { enviar(this.form); });
  }
  var menuTema = document.querySelector('.tema-menu');
  if (menuTema) {
    ouvir(document, 'click', function (e) { if (menuTema.open && !menuTema.contains(e.target)) { menuTema.open = false; } });
  }

  // Pergunta antes: ligar ou pausar na Meta (gestor), apagar despesa (financeiro) e mudar o
  // orcamento (com a variacao; mais de 20% de uma vez pode reiniciar o aprendizado da Meta)
  function reais(c) { return 'R$ ' + (c / 100).toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.'); }
  function centavos(t) {
    t = String(t).replace(/[^\d,.]/g, '');
    if (t.indexOf(',') !== -1) { t = t.replace(/\./g, '').replace(',', '.'); } else if (/\.\d{3}$/.test(t)) { t = t.replace(/\./g, ''); }
    var v = Math.round(parseFloat(t) * 100);
    return isNaN(v) ? null : v;
  }
  ouvir(document, 'submit', function (e) {
    var f = e.target;
    if (f && f.hasAttribute && f.hasAttribute('data-orcamento')) {
      var ob = f.elements.objeto;
      var op = ob.tagName === 'SELECT' ? ob.options[ob.selectedIndex] : ob;
      var atual = parseInt(op.getAttribute('data-atual'), 10), novo = centavos(f.elements.valor.value);
      if (novo === null) { return; }
      var pct = atual ? Math.round((novo - atual) * 100 / atual) : 0;
      var msg = 'Mudar o orçamento de ' + reais(atual) + ' para ' + reais(novo) + ' por dia (' + (pct > 0 ? '+' : '') + pct + '%) na Meta?';
      if (Math.abs(pct) > 20) { msg += '\n\nMais de 20% de uma vez: a Meta pode reiniciar o aprendizado da campanha.'; }
      if (!window.confirm(msg)) { e.preventDefault(); }
      return;
    }
    if (f && f.hasAttribute && f.hasAttribute('data-confirma') && !window.confirm(f.getAttribute('data-confirma') || 'Confirmar?')) {
      e.preventDefault();
    }
  });
  // Orcamento no cabecalho da analise diaria: o lapis abre o campo na linha, ja selecionado;
  // o X, Esc ou clicar fora fecha; com varios conjuntos, escolher o conjunto traz o valor dele
  Array.prototype.forEach.call(document.querySelectorAll('details.orc-inline'), function (d) {
    var f = d.querySelector('form'), campo = f.elements.valor, ob = f.elements.objeto;
    var inicial = campo.value;
    d.addEventListener('toggle', function () {
      if (d.open) { campo.focus(); campo.select(); } else { campo.value = inicial; }
    });
    d.querySelector('[data-orc-fecha]').addEventListener('click', function () { d.open = false; });
    f.addEventListener('keydown', function (e) { if (e.key === 'Escape') { d.open = false; d.querySelector('summary').focus(); } });
    ouvir(document, 'click', function (e) { if (d.open && !d.contains(e.target) && !e.target.closest('.sel-painel, .sel-fundo')) { d.open = false; } });
    if (ob && ob.tagName === 'SELECT') {
      ob.addEventListener('change', function () {
        var c = parseInt(ob.options[ob.selectedIndex].getAttribute('data-atual'), 10) || 0;
        campo.value = (c / 100).toFixed(2).replace('.', ',');
        inicial = campo.value;
      });
    }
  });
  // Financeiro: "Ate" so aparece na despesa que se repete
  var despesa = document.querySelector('[data-despesa]');
  if (despesa) {
    var rep = despesa.querySelector('[data-repete]'), ate = despesa.querySelector('[data-ate]');
    if (rep && ate) { rep.addEventListener('change', function () { ate.hidden = rep.value === 'unico'; }); }
  }
  // Programar orcamento: "Repete" mostra os dias da semana; "Uma vez", a data
  var progs = document.querySelectorAll('[data-programar]');
  for (var pg = 0; pg < progs.length; pg++) {
    (function (f) {
      var mostrar = function () {
        var tipo = f.querySelector('input[name=tipo]:checked');
        var partes = f.querySelectorAll('[data-so]');
        for (var i = 0; i < partes.length; i++) { partes[i].hidden = !tipo || partes[i].getAttribute('data-so') !== tipo.value; }
      };
      f.addEventListener('change', mostrar);
      mostrar();
    })(progs[pg]);
  }
  // ---------------------------------------------------------------- gestor
  // Marcar (uma a uma ou as da pagina), o selo "N marcadas", o menu Acoes das marcadas (Gerenciador
  // da Meta, grafico comparativo, copiar ID, fixar no topo, filtrar, ver o proximo nivel, ativar,
  // desativar e orcamento), o "..." de cada linha e o modo foco
  var gCard = document.querySelector('[data-gestor-nivel]');
  if (gCard) {
    var gTabela = gCard.querySelector('table');
    var gCorpo = gTabela && gTabela.tBodies[0];
    var selTodos = gCard.querySelector('[data-sel-todos]');
    var caixas = Array.prototype.slice.call(gCard.querySelectorAll('input[data-sel]'));
    var um = gCard.getAttribute('data-um') || 'item', varios = gCard.getAttribute('data-varios') || 'itens';
    var fem = gCard.getAttribute('data-fem') === '1';
    var soMarcadas = false, graficoAberto = false;
    var gBox = gCard.querySelector('[data-grafico]');
    var gDados = null;
    if (gBox && gBox.getAttribute('data-serie')) { try { gDados = JSON.parse(gBox.getAttribute('data-serie')); } catch (x) { gDados = null; } }
    var marcadas = function () { return caixas.filter(function (c) { return c.checked; }); };
    var nomeDe = function (c) { return (c.getAttribute('aria-label') || '').replace(/^Marcar /, ''); };
    var visivel = function (c) { var tr = c.closest('tr'); return tr && !tr.hidden; };
    var avisarTabela = function () { if (gTabela) { gTabela.dispatchEvent(new Event('tabela:mudou')); } };
    // Texto curto no botao por um instante ("Copiado")
    var piscar = function (b, txt) {
      var s = b && b.querySelector('span');
      if (!s) { return; }
      var antes = s.getAttribute('data-antes') || s.textContent;
      s.setAttribute('data-antes', antes);
      s.textContent = txt;
      setTimeout(function () { s.textContent = antes; }, 1600);
    };
    var copiar = function (texto, b) {
      var reserva = function () {
        var t = document.createElement('textarea');
        t.value = texto; t.setAttribute('readonly', ''); t.style.position = 'fixed'; t.style.opacity = '0';
        document.body.appendChild(t); t.select();
        try { document.execCommand('copy'); piscar(b, 'Copiado'); } catch (x) {}
        document.body.removeChild(t);
      };
      if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(texto).then(function () { piscar(b, 'Copiado'); }, reserva); } else { reserva(); }
    };

    // Fixar no topo: guardado neste navegador (os IDs da Meta nao se repetem entre os niveis)
    var lerFix = function () { try { return JSON.parse(localStorage.getItem('gestor-fixadas') || '[]') || []; } catch (x) { return []; } };
    var guardarFix = function (l) { try { localStorage.setItem('gestor-fixadas', JSON.stringify(l.slice(-300))); } catch (x) {} };
    var ordemOriginal = gCorpo ? Array.prototype.slice.call(gCorpo.rows) : [];
    var aplicarFix = function () {
      if (!gCorpo) { return; }
      var fix = lerFix();
      var fixa = function (tr) { var id = tr.getAttribute('data-id'); return !!id && fix.indexOf(id) !== -1; };
      var linhas = ordemOriginal.filter(fixa).concat(ordemOriginal.filter(function (tr) { return !fixa(tr); }));
      linhas.forEach(function (tr) {
        tr.classList.toggle('fixada', fixa(tr));
        var b = tr.querySelector('[data-fixar-id] span');
        if (b) { b.textContent = fixa(tr) ? 'Desafixar' : 'Fixar no topo'; }
        gCorpo.appendChild(tr);
      });
      avisarTabela();
    };
    var alternarFix = function (ids) {
      var fix = lerFix();
      var todas = ids.every(function (id) { return fix.indexOf(id) !== -1; });
      fix = fix.filter(function (id) { return ids.indexOf(id) === -1; });
      if (!todas) { fix = fix.concat(ids); }
      guardarFix(fix);
      aplicarFix();
      contar();
    };

    // Filtrar selecionadas: as outras linhas saem da tabela (tabela.js conta e pagina sem elas)
    var aplicarSo = function () {
      caixas.forEach(function (c) { var tr = c.closest('tr'); if (tr) { tr.classList.toggle('fora-filtro', soMarcadas && !c.checked); } });
      avisarTabela();
    };

    function contar() {
      var m = marcadas(), n = m.length;
      Array.prototype.forEach.call(gCard.querySelectorAll('[data-sel-conta]'), function (b) { b.textContent = String(n); });
      var rotulo = n === 1 ? (fem ? 'marcada' : 'marcado') : (fem ? 'marcadas' : 'marcados');
      var rot = gCard.querySelector('[data-sel-rotulo]');
      if (rot) { rot.textContent = rotulo; }
      var chip = gCard.querySelector('[data-sel-chip]');
      if (chip) { chip.hidden = !n; }
      var nasPaginas = caixas.filter(visivel), nPag = nasPaginas.filter(function (c) { return c.checked; }).length;
      if (selTodos) { selTodos.checked = nPag > 0 && nPag === nasPaginas.length; selTodos.indeterminate = nPag > 0 && nPag < nasPaginas.length; }
      Array.prototype.forEach.call(gCard.querySelectorAll('[data-precisa-sel]'), function (b) { b.disabled = !n; });
      var so = gCard.querySelector('[data-so-marcadas]');
      if (so) { so.disabled = !soMarcadas && !n; so.querySelector('span').textContent = soMarcadas ? 'Mostrar todas' : 'Filtrar selecionadas'; }
      var fixarB = gCard.querySelector('[data-fixar] span');
      if (fixarB) { var fix = lerFix(); fixarB.textContent = n && m.every(function (c) { return fix.indexOf(c.value) !== -1; }) ? 'Desafixar' : 'Fixar no topo'; }
      var nota = gCard.querySelector('[data-sel-nota]');
      if (nota) { nota.textContent = n ? n + ' ' + (n === 1 ? um : varios) + ' ' + rotulo + (n > 25 ? ': ativar, desativar e orçamento vão até 25 de uma vez' : '') : 'Marque uma ou mais na tabela.'; }
      // Gerenciador da Meta ja com as marcadas selecionadas
      var ger = gCard.querySelector('[data-gerenciador]');
      if (ger) {
        var campo = ger.getAttribute('data-gerenciador-campo');
        ger.href = ger.getAttribute('data-gerenciador') + (n && campo ? '&' + campo + '=' + m.map(function (c) { return c.value; }).join(',') : '');
      }
      caixas.forEach(function (c) { var tr = c.closest('tr'); if (tr) { tr.classList.toggle('marcada', c.checked); } });
      if (graficoAberto) { desenharGrafico(); }
    }
    caixas.forEach(function (c) { c.addEventListener('change', contar); });
    if (selTodos) {
      selTodos.addEventListener('change', function () {
        caixas.filter(visivel).forEach(function (c) { c.checked = selTodos.checked; });
        contar();
      });
    }
    // A pagina da tabela mudou (por pagina, setas): a caixa "todas" vale para as linhas a mostra
    if (gTabela) { gTabela.addEventListener('tabela:mudou', function () { setTimeout(contar, 0); }); }
    var limpa = gCard.querySelector('[data-sel-limpa]');
    if (limpa) {
      limpa.addEventListener('click', function () {
        caixas.forEach(function (c) { c.checked = false; });
        if (soMarcadas) { soMarcadas = false; aplicarSo(); }
        contar();
      });
    }

    // Botoes do menu Acoes e do "..." de cada linha
    gCard.addEventListener('click', function (e) {
      var b = e.target.closest && e.target.closest('button');
      if (!b || b.disabled) { return; }
      if (b.hasAttribute('data-copiar-ids')) { copiar(marcadas().map(function (c) { return c.value; }).join(','), b); }
      else if (b.hasAttribute('data-copiar-id')) { copiar(b.getAttribute('data-copiar-id'), b); }
      else if (b.hasAttribute('data-fixar')) { alternarFix(marcadas().map(function (c) { return c.value; })); }
      else if (b.hasAttribute('data-fixar-id')) { alternarFix([b.getAttribute('data-fixar-id')]); b.closest('details').open = false; }
      else if (b.hasAttribute('data-so-marcadas')) { soMarcadas = !soMarcadas; aplicarSo(); contar(); }
      else if (b.hasAttribute('data-grafico-abre')) {
        graficoAberto = b.closest('.menu-linha') ? true : !graficoAberto;
        var menu = b.closest('details');
        if (menu) { menu.open = false; }
        if (gBox) { gBox.hidden = !graficoAberto; }
        Array.prototype.forEach.call(gCard.querySelectorAll('.botao-icone[data-grafico-abre]'), function (x) { x.setAttribute('aria-pressed', graficoAberto ? 'true' : 'false'); });
        desenharGrafico();
      }
      else if (b.hasAttribute('data-grafico-fecha')) {
        graficoAberto = false;
        gBox.hidden = true;
        Array.prototype.forEach.call(gCard.querySelectorAll('.botao-icone[data-grafico-abre]'), function (x) { x.setAttribute('aria-pressed', 'false'); });
      }
      else if (b.hasAttribute('data-metrica')) {
        Array.prototype.forEach.call(gBox.querySelectorAll('[data-metrica]'), function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
        desenharGrafico();
      }
    });

    // Ativar e desativar as marcadas: os IDs entram no formulario, com a confirmacao na tela
    var idsNoForm = function (f, lista) {
      Array.prototype.forEach.call(f.querySelectorAll('input[name="ids[]"]'), function (i) { i.parentNode.removeChild(i); });
      lista.forEach(function (c) { var i = document.createElement('input'); i.type = 'hidden'; i.name = 'ids[]'; i.value = c.value; f.appendChild(i); });
    };
    var parar = function (e) { e.preventDefault(); e.stopPropagation(); };
    Array.prototype.forEach.call(gCard.querySelectorAll('form[data-massa]'), function (f) {
      f.addEventListener('submit', function (e) {
        var m = marcadas();
        if (!m.length || m.length > 25) { parar(e); return; }
        idsNoForm(f, m);
        var nomes = m.slice(0, 6).map(nomeDe).join(', ') + (m.length > 6 ? ' e mais ' + (m.length - 6) : '');
        f.setAttribute('data-confirma', f.getAttribute('data-massa') + ' ' + m.length + ' ' + (m.length === 1 ? um : varios) + ' na Meta?\n\n' + nomes);
      });
    });
    // Alterar o orcamento das marcadas: valor ou percentual; a confirmacao mostra de quanto para
    // quanto em cada uma (e o aviso de mais de 20%, que pode reiniciar o aprendizado da Meta)
    var orcF = gCard.querySelector('form[data-orc-massa]');
    if (orcF) {
      var orcNota = orcF.querySelector('[data-orc-massa-nota]');
      var orcNotaInicial = orcNota.textContent;
      gCard.querySelector('[data-orc-massa-abre]').addEventListener('click', function () {
        orcF.hidden = !orcF.hidden;
        orcNota.textContent = orcNotaInicial;
        if (!orcF.hidden) { orcF.elements.valor.focus(); }
        var d = orcF.closest('details');
        if (d && window.Tabela && window.Tabela.posicionarMenu) { window.Tabela.posicionarMenu(d); }
      });
      Array.prototype.forEach.call(orcF.querySelectorAll('input[name=modo]'), function (r) {
        r.addEventListener('change', function () { orcF.elements.valor.placeholder = r.value === 'pct' ? '15 ou -10' : '50,00'; orcF.elements.valor.focus(); });
      });
      orcF.addEventListener('submit', function (e) {
        var todas = marcadas();
        var m = todas.filter(function (c) { return c.hasAttribute('data-orc'); });
        var pct = orcF.querySelector('input[name=modo]:checked').value === 'pct';
        var bruto = orcF.elements.valor.value;
        var v = pct ? parseFloat(String(bruto).replace(',', '.').replace(/[^\d.+-]/g, '')) : centavos(bruto);
        if (todas.length > 25) { parar(e); orcNota.textContent = 'Marque até 25 de uma vez.'; return; }
        if (!m.length) { parar(e); orcNota.textContent = 'Nenhuma das marcadas tem orçamento diário próprio (o orçamento fica na campanha, ou é total): mude na análise diária ou no Gerenciador.'; return; }
        if (v === null || isNaN(v) || (pct && (v <= -90 || v > 300))) { parar(e); orcNota.textContent = pct ? 'Confira o percentual: 15 sobe 15%, -10 desce 10%.' : 'Confira o valor (ex.: 50,00).'; return; }
        idsNoForm(orcF, m);
        var maior = 0;
        var linhas = m.map(function (c) {
          var atual = parseInt(c.getAttribute('data-orc'), 10);
          var novo = pct ? Math.round(atual * (1 + v / 100)) : v;
          var p = atual ? Math.round((novo - atual) * 100 / atual) : 0;
          maior = Math.max(maior, Math.abs(p));
          return nomeDe(c) + ': ' + reais(atual) + ' → ' + reais(novo) + ' (' + (p > 0 ? '+' : '') + p + '%)';
        });
        var msg = 'Mudar o orçamento diário de ' + m.length + ' ' + (m.length === 1 ? um : varios) + ' na Meta?\n\n' + linhas.slice(0, 8).join('\n')
          + (linhas.length > 8 ? '\n… e mais ' + (linhas.length - 8) : '')
          + (todas.length > m.length ? '\n\n' + (todas.length - m.length) + ' sem orçamento diário próprio ficam como estão.' : '');
        if (maior > 20) { msg += '\n\nMais de 20% de uma vez: a Meta pode reiniciar o aprendizado.'; }
        orcF.setAttribute('data-confirma', msg);
      });
    }

    // Grafico comparativo: ate 5 marcadas, dia a dia (ou acumulado), na metrica escolhida
    var acum = gBox && gBox.querySelector('[data-acumulado]');
    if (acum) { acum.addEventListener('change', function () { desenharGrafico(); }); }
    var diaCurto = function (d) { return d.slice(8, 10) + '/' + d.slice(5, 7); };
    var serieDe = function (s, met, acumulado) {
      var g = 0, f = 0, v = 0, pct = gDados.imposto;
      return gDados.dias.map(function (d, i) {
        var gi = s ? s[0][i] : 0, fi = s ? s[1][i] : 0, vi = s ? s[2][i] : 0;
        if (acumulado) { g += gi; f += fi; v += vi; } else { g = gi; f = fi; v = vi; }
        var imp = Math.round(g * pct / 100);
        if (met === 'lucro') { return (f - imp - g) / 100; }
        if (met === 'fat') { return f / 100; }
        if (met === 'gasto') { return g / 100; }
        if (met === 'vendas') { return v; }
        if (met === 'roi') { return g ? (f - imp) / g : null; }
        return v ? g / v / 100 : null; // cpa
      });
    };
    var formatar = function (met, x) {
      if (x === null) { return '—'; }
      if (met === 'vendas') { return String(Math.round(x)); }
      if (met === 'roi') { return x.toFixed(2).replace('.', ','); }
      return reais(Math.round(x * 100));
    };
    var curto = function (met, x) {
      if (met === 'roi') { return (Math.round(x * 100) / 100).toString().replace('.', ','); }
      if (Math.abs(x) >= 1000) { return (x / 1000).toFixed(1).replace('.', ',') + ' mil'; }
      return String(Math.round(x));
    };
    function desenharGrafico() {
      if (!gBox || !graficoAberto) { return; }
      var corpo = gBox.querySelector('[data-grafico-corpo]');
      corpo.textContent = '';
      var nota = function (t) { var p = document.createElement('p'); p.className = 'suave'; p.textContent = t; corpo.appendChild(p); };
      if (!gDados) { nota('O gráfico compara dia a dia: escolha no topo um período de 2 a 92 dias (7 dias, este mês, de uma data a outra...).'); return; }
      var todas = marcadas();
      if (!todas.length) { nota('Marque de 1 a 5 na tabela para comparar.'); return; }
      if (todas.length > 5) { nota('Mostrando as 5 primeiras marcadas.'); }
      var bMet = gBox.querySelector('[data-metrica][aria-pressed=true]');
      var met = bMet ? bMet.getAttribute('data-metrica') : 'lucro';
      var acumulado = !!(acum && acum.checked);
      var series = todas.slice(0, 5).map(function (c, i) { return { nome: nomeDe(c), cor: i, id: c.value, v: serieDe(gDados.s[c.value], met, acumulado) }; });
      var vals = [];
      series.forEach(function (s) { s.v.forEach(function (x) { if (x !== null) { vals.push(x); } }); });
      var min = Math.min.apply(null, [0].concat(vals)), max = Math.max.apply(null, [0].concat(vals));
      if (max === min) { max = min + 1; }
      // Linhas da grade em numeros redondos (1, 2, 2,5 ou 5 vezes a potencia de 10)
      var bruto = (max - min) / 4, mag = Math.pow(10, Math.floor(Math.log(bruto) / Math.LN10)), rel = bruto / mag;
      var passoY = (rel <= 1 ? 1 : rel <= 2 ? 2 : rel <= 2.5 ? 2.5 : rel <= 5 ? 5 : 10) * mag;
      min = Math.floor(min / passoY) * passoY;
      max = Math.ceil(max / passoY) * passoY;
      var W = 760, H = 250, ml = 56, mr = 14, mt = 12, mb = 26, n = gDados.dias.length;
      var X = function (i) { return ml + (n === 1 ? (W - ml - mr) / 2 : i * (W - ml - mr) / (n - 1)); };
      var Y = function (v) { return mt + (max - v) * (H - mt - mb) / (max - min); };
      var NS = 'http://www.w3.org/2000/svg';
      var svg = document.createElementNS(NS, 'svg');
      svg.setAttribute('viewBox', '0 0 ' + W + ' ' + H);
      svg.setAttribute('class', 'gg-svg');
      svg.setAttribute('role', 'img');
      svg.setAttribute('aria-label', 'Gráfico comparativo: ' + (bMet ? bMet.textContent : '') + (acumulado ? ' acumulado' : ' por dia'));
      var el = function (tag, at, pai) { var x = document.createElementNS(NS, tag); for (var k in at) { x.setAttribute(k, at[k]); } (pai || svg).appendChild(x); return x; };
      for (var val = min; val <= max + passoY / 2; val += passoY) {
        var y = Y(val);
        el('line', { x1: ml, x2: W - mr, y1: y, y2: y, 'class': 'gg-grade' });
        el('text', { x: ml - 8, y: y + 4, 'class': 'gg-eixo', 'text-anchor': 'end' }).textContent = curto(met, val);
      }
      if (min < 0) { el('line', { x1: ml, x2: W - mr, y1: Y(0), y2: Y(0), 'class': 'gg-zero' }); }
      var passo = Math.max(1, Math.ceil(n / 7));
      for (var i = 0; i < n; i += passo) { el('text', { x: X(i), y: H - 6, 'class': 'gg-eixo', 'text-anchor': 'middle' }).textContent = diaCurto(gDados.dias[i]); }
      series.forEach(function (s) {
        var d = '', pula = true;
        s.v.forEach(function (x, j) { if (x === null) { pula = true; return; } d += (pula ? 'M' : 'L') + X(j).toFixed(1) + ' ' + Y(x).toFixed(1); pula = false; });
        if (d) { el('path', { d: d, 'class': 'gg-linha gg-c' + s.cor }); }
        s.v.forEach(function (x, j) {
          if (x === null) { return; }
          var c = el('circle', { cx: X(j).toFixed(1), cy: Y(x).toFixed(1), r: n > 40 ? 2 : 3, 'class': 'gg-ponto gg-c' + s.cor });
          el('title', {}, c).textContent = s.nome + ' · ' + diaCurto(gDados.dias[j]) + ': ' + formatar(met, x);
        });
      });
      corpo.appendChild(svg);
      // Legenda com o resultado no periodo inteiro
      var leg = document.createElement('ul');
      leg.className = 'gg-legenda';
      series.forEach(function (s) {
        var li = document.createElement('li'), cor = document.createElement('i'), b = document.createElement('b');
        cor.className = 'gg-c' + s.cor;
        var noPeriodo = serieDe(gDados.s[s.id], met, true);
        b.textContent = formatar(met, noPeriodo[noPeriodo.length - 1]);
        li.appendChild(cor); li.appendChild(document.createTextNode(s.nome + ' ')); li.appendChild(b);
        leg.appendChild(li);
      });
      corpo.appendChild(leg);
    }

    aplicarFix();
    contar();
  }
  // ---------------------------------------------------------------- telas montaveis
  // Modo de montar a tela (lib/grade.php, o lapis da barra lateral): GridStack na grade, os blocos
  // da biblioteca entram arrastando, o X (ou arrastar de volta para a lista) tira, e o layout vai no formulario de
  // Salvar. Esc cancela, Ctrl+S salva; sair com mudanca sem salvar pergunta antes.
  var pEd = document.querySelector('[data-painel-editar]');
  // No celular so se monta o layout do celular: o lapis ja leva aparelho=celular e, sem ele no
  // endereco, a tela troca sozinha (nunca monta o do computador sem saber)
  var pCel = window.matchMedia && window.matchMedia('(max-width: 640px)').matches;
  if (pCel) {
    Array.prototype.forEach.call(document.querySelectorAll('a.lapis-tela:not(.atual)'), function (a) {
      var u = new URL(a.href, location.href);
      u.searchParams.set('aparelho', 'celular');
      a.href = u.href;
    });
  }
  // (o print, post ou story, monta em qualquer aparelho: o quadro tem tamanho fixo)
  if (pEd && pCel && (new URL(location.href).searchParams.get('aparelho') || 'computador') === 'computador') {
    var pU = new URL(location.href);
    pU.searchParams.set('aparelho', 'celular');
    location.replace(pU.href);
    pEd = null;
  }
  if (pEd && window.GridStack) {
    var pForm = document.querySelector('[data-painel-form]');
    var pGradeEl = pEd.querySelector('.grid-stack');
    var pSujo = false;
    // Print: o quadro tem altura fixa (data-linhas-max); nada entra nem passa dela
    var pLinhasMax = parseInt(pEd.getAttribute('data-linhas-max'), 10) || 0;
    var pGrid = GridStack.init({
      column: parseInt(pEd.getAttribute('data-painel-colunas'), 10) || 12,
      // Linha da grade = a da tela (110 px; no print, 96) + o espaco entre cartoes: o cartao fica do mesmo tamanho
      cellHeight: parseInt(pEd.getAttribute('data-linha'), 10) || 122,
      margin: parseInt(pEd.getAttribute('data-margem'), 10) || 6, float: false, animate: true,
      minRow: pLinhasMax || 4, maxRow: pLinhasMax,
      acceptWidgets: '.painel-novo', removable: '.painel-biblioteca',
      resizable: { handles: 'se' },
      draggable: { handle: '.grid-stack-item-content', cancel: 'button, a, input, select, textarea, summary, .info' }
    }, pGradeEl);
    var pModelo = function (tipo) {
      var t = document.querySelector('template[data-painel-modelo="' + tipo + '"]');
      return t ? t.innerHTML : '';
    };
    // Na lista, o bloco que ja esta na tela fica apagado (nao arrasta de novo); ao sair, volta
    var pNaLista = function (tipo, livre) {
      var it = pEd.querySelector('.painel-novo[data-tipo="' + tipo + '"]');
      if (!it) { return; }
      it.classList.toggle('usado', !livre);
      if (livre) { it.removeAttribute('aria-disabled'); } else { it.setAttribute('aria-disabled', 'true'); }
      var marca = it.querySelector('.painel-novo-usado');
      if (!livre && !marca) {
        marca = document.createElement('small');
        marca.className = 'painel-novo-usado';
        marca.textContent = 'na tela';
        it.firstElementChild.appendChild(marca);
      } else if (livre && marca) { marca.parentNode.removeChild(marca); }
    };
    var pMarcar = function () { pSujo = true; };
    // O olho do bloco (censurar ao compartilhar): o item leva data-censura conforme o botao
    var pCensura = function (item) {
      var b = item.querySelector('[data-painel-censura]');
      item.toggleAttribute('data-censura', !!b && b.getAttribute('aria-pressed') === 'true');
    };
    GridStack.setupDragIn('.painel-biblioteca .painel-novo', { appendTo: 'body', helper: 'clone' });
    pGrid.on('dropped', function (e, antes, novo) {
      var el = novo && novo.el;
      if (!el) { return; }
      var tipo = el.getAttribute('data-tipo') || el.getAttribute('gs-id');
      el.classList.remove('painel-novo', 'usado');
      ['hidden', 'data-tipo', 'data-dica', 'data-dica-titulo', 'data-dica-botao', 'aria-disabled'].forEach(function (a) { el.removeAttribute(a); });
      var miolo = el.querySelector('.grid-stack-item-content');
      if (miolo) { miolo.innerHTML = pModelo(tipo); }
      pCensura(el);
      pNaLista(tipo, false);
      pMarcar();
    });
    pGrid.on('removed', function (e, itens) {
      (itens || []).forEach(function (n) { var t = n.id || (n.el && n.el.getAttribute('gs-id')); if (t) { pNaLista(t, true); } });
      pMarcar();
    });
    pGrid.on('change', pMarcar);
    pEd.addEventListener('click', function (e) {
      var b = e.target.closest && e.target.closest('[data-painel-tirar]');
      if (b) { e.preventDefault(); pGrid.removeWidget(b.closest('.grid-stack-item')); return; }
      var c = e.target.closest && e.target.closest('[data-painel-censura]');
      if (c) {
        e.preventDefault();
        c.setAttribute('aria-pressed', c.getAttribute('aria-pressed') === 'true' ? 'false' : 'true');
        pCensura(c.closest('.grid-stack-item'));
        pMarcar();
      }
    });
    // Print: o quadro tem altura fixa e o GridStack recusa calado o bloco que nao cabe. A lista apaga o
    // que nao cabe mais, o grafico entra na altura que sobra (ate o minimo dele) e a dica diz quanto
    // espaco tem; cheio, e tirar um bloco (o X) para abrir lugar
    if (pLinhasMax) {
      var pEspaco = document.querySelector('[data-print-espaco]');
      var pCaber = function () {
        var usadas = pGrid.engine.nodes.reduce(function (m, n) { return Math.max(m, n.y + n.h); }, 0);
        var livres = Math.max(0, pLinhasMax - usadas);
        Array.prototype.forEach.call(pEd.querySelectorAll('.painel-biblioteca .painel-novo'), function (it) {
          if (!it.hasAttribute('data-h0')) { it.setAttribute('data-h0', it.getAttribute('gs-h') || '1'); }
          var h0 = parseInt(it.getAttribute('data-h0'), 10) || 1;
          var minH = parseInt(it.getAttribute('gs-min-h'), 10) || 1;
          var h = Math.max(minH, Math.min(h0, livres || h0));
          it.setAttribute('gs-h', h);
          it.classList.toggle('nao-cabe', !pGrid.willItFit({ w: parseInt(it.getAttribute('gs-w'), 10) || 1, h: h }));
        });
        if (pEspaco) {
          pEspaco.textContent = pGrid.willItFit({ w: 2, h: 1 })
            ? (livres > 0 ? 'Livre no quadro: ' + livres + (livres === 1 ? ' linha.' : ' linhas.') : 'Livre no quadro: meia linha.')
            : 'O quadro está cheio: tire um bloco (o X) para colocar outro.';
        }
      };
      pGrid.on('added removed change', pCaber);
      pCaber();
    }
    // Busca na biblioteca: pelo nome do bloco
    var pBusca = pEd.querySelector('[data-painel-busca]');
    if (pBusca) {
      pBusca.addEventListener('input', function () {
        var q = pBusca.value.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim();
        Array.prototype.forEach.call(pEd.querySelectorAll('.painel-novo'), function (it) {
          var nome = it.textContent.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
          it.classList.toggle('fora-da-busca', q !== '' && nome.indexOf(q) === -1);
        });
      });
    }
    // Voltar ao padrao: troca a grade pelo layout padrao (so vale depois de Salvar)
    var pPadrao = document.querySelector('[data-painel-padrao]');
    if (pPadrao) {
      pPadrao.addEventListener('click', function () {
        if (!window.confirm('Voltar esta tela ao padrão? As mudanças só valem depois de Salvar.')) { return; }
        var padrao = [];
        try { padrao = JSON.parse(pEd.getAttribute('data-padrao') || '[]'); } catch (x) { padrao = []; }
        // removeAll com o evento: no GridStack 14, sem ele os cartoes saem da grade mas ficam na tela
        pGrid.removeAll(true);
        Array.prototype.forEach.call(pEd.querySelectorAll('.painel-novo'), function (it) { pNaLista(it.getAttribute('data-tipo'), true); });
        pGrid.batchUpdate();
        padrao.forEach(function (i) {
          var lista = pEd.querySelector('.painel-novo[data-tipo="' + i.tipo + '"]');
          var el = document.createElement('div');
          el.className = 'grid-stack-item';
          ['gs-min-w', 'gs-min-h', 'gs-max-w', 'gs-max-h'].forEach(function (a) { if (lista && lista.getAttribute(a)) { el.setAttribute(a, lista.getAttribute(a)); } });
          el.setAttribute('gs-id', i.tipo);
          el.setAttribute('gs-x', i.x); el.setAttribute('gs-y', i.y); el.setAttribute('gs-w', i.w); el.setAttribute('gs-h', i.h);
          el.innerHTML = '<div class="grid-stack-item-content">' + pModelo(i.tipo) + '</div>';
          pCensura(el);
          pGradeEl.appendChild(el);
          pGrid.makeWidget(el);
          pNaLista(i.tipo, false);
        });
        pGrid.batchUpdate(false);
        pMarcar();
      });
    }
    // Salvar: o layout (tipo, x, y, largura e altura) vai no formulario
    if (pForm) {
      pForm.addEventListener('submit', function () {
        var itens = pGrid.save(false).map(function (n) { return { tipo: n.id, x: n.x || 0, y: n.y || 0, w: n.w || 1, h: n.h || 1 }; });
        pForm.elements.layout.value = JSON.stringify(itens);
        // O olho vale para a tela toda: vao os blocos da grade e os marcados entre eles
        var marcados = pGrid.getGridItems().filter(function (el) { return el.hasAttribute('data-censura'); }).map(function (el) { return el.gridstackNode && el.gridstackNode.id; });
        pForm.elements.censura.value = JSON.stringify({ presentes: itens.map(function (i) { return i.tipo; }), marcados: marcados.filter(Boolean) });
        pSujo = false;
      });
    }
    // Sair com mudanca sem salvar: pergunta antes (Cancelar, trocar de aparelho, fechar a aba)
    Array.prototype.forEach.call(document.querySelectorAll('[data-painel-cancelar], [data-painel-troca]'), function (a) {
      a.addEventListener('click', function (e) {
        if (pSujo && !window.confirm('Sair sem salvar? As mudanças desta tela se perdem.')) { e.preventDefault(); return; }
        pSujo = false;
      });
    });
    // (o navegador pergunta; ficando na tela, a barra de carregando nao pode ficar)
    ouvir(window, 'beforeunload', function (e) { if (pSujo) { document.documentElement.classList.remove('navegando'); e.preventDefault(); e.returnValue = ''; } });
    ouvir(document, 'keydown', function (e) {
      if ((e.ctrlKey || e.metaKey) && (e.key === 's' || e.key === 'S') && pForm) {
        e.preventDefault();
        if (pForm.requestSubmit) { pForm.requestSubmit(); } else { pForm.submit(); }
      } else if (e.key === 'Escape' && !(e.target.closest && e.target.closest('input, select, textarea')) && !document.querySelector('details[open].menu-linha')) {
        var c = document.querySelector('[data-painel-cancelar]');
        if (c) { c.click(); }
      }
    });
  }

  // ---------------------------------------------------------------- print e modo compartilhar
  // A camera da barra de cima (print_dialogo em lib/layout.php): pede o quadro do print do Resumo
  // (./?aba=geral&print=post, lib/grade.php), esconde o que a pessoa marcou e gera o PNG com o
  // screenshot.js (modern-screenshot, MIT, copiado no painel por causa da CSP; so carrega aqui). A
  // fonte vem da pasta fontes/ do painel: a imagem nao enxerga a do Google. Sai sempre em 4K (2160 px
  // de largura). As escolhas ficam guardadas neste navegador. O olho da barra liga o modo compartilhar
  // (para gravar video ou mostrar a tela): um cookie que o servidor le (a classe compartilhando no
  // <html> borra os blocos censurados, lib/grade.php) e, aqui, as mesmas trocas de nomes e valores do
  // print, em todas as telas, ate desligar pelo mesmo olho.
  var privLer = function () {
    var p = null;
    try { p = JSON.parse(localStorage.getItem('track_privacidade') || 'null'); } catch (x) { p = null; }
    p = p && typeof p === 'object' ? p : {};
    return { formato: p.formato === 'story' ? 'story' : 'post', produtos: p.produtos !== false, valores: !!p.valores };
  };
  var privGravar = function (p) { try { localStorage.setItem('track_privacidade', JSON.stringify(p)); } catch (x) {} };
  var apelidosDe = function (el) {
    try { return JSON.parse((el && el.getAttribute('data-produtos')) || '{}') || {}; } catch (x) { return {}; }
  };
  // Troca, dentro de raiz, os nomes dos produtos pelo apelido (Produto A...) e os valores em reais
  // por "R$ •••": nos textos, nas opcoes dos seletores e nas dicas
  var esconderDados = function (raiz, op, apelidos) {
    var nomes = Object.keys(apelidos).filter(function (n) { return n.length > 1; }).sort(function (a, b) { return b.length - a.length; });
    var reNomes = op.produtos && nomes.length ? new RegExp(nomes.map(function (n) { return n.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); }).join('|'), 'g') : null;
    // Reais e as moedas das vendas da Stripe (simbolo ou codigo de tres letras)
    var reValor = op.valores ? /(?:R\$|US\$|€|£)\s?-?\d{1,3}(?:\.\d{3})*(?:,\d{1,3})?|\b[A-Z]{3}\s-?\d{1,3}(?:\.\d{3})*,\d{2,3}|\b(?:BIF|CLP|DJF|GNF|JPY|KMF|KRW|MGA|PYG|RWF|VND|VUV|XAF|XOF|XPF)\s-?\d{1,3}(?:\.\d{3})*/g : null;
    if (op.produtos) {
      Array.prototype.forEach.call(raiz.querySelectorAll('[data-produto-privado]'), function (el) { el.textContent = 'Produto'; });
    }
    if (!reNomes && !reValor) { return; }
    var trocar = function (t) {
      if (reNomes) { t = t.replace(reNomes, function (m) { return apelidos[m] || m; }); }
      return reValor ? t.replace(reValor, function (m) { return m.match(/^[^\d-]+/)[0].trim() + ' •••'; }) : t;
    };
    var andar = document.createTreeWalker(raiz, NodeFilter.SHOW_TEXT, null);
    var textos = [];
    while (andar.nextNode()) { textos.push(andar.currentNode); }
    textos.forEach(function (n) {
      if (/^(SCRIPT|STYLE)$/.test(n.parentNode.nodeName)) { return; }
      var novo = trocar(n.nodeValue);
      if (novo !== n.nodeValue) { n.nodeValue = novo; }
    });
    Array.prototype.forEach.call(raiz.querySelectorAll('[data-dica], [data-dica-titulo], [title], [aria-label]'), function (el) {
      ['data-dica', 'data-dica-titulo', 'title', 'aria-label'].forEach(function (a) {
        var v = el.getAttribute(a);
        if (v) { var novo = trocar(v); if (novo !== v) { el.setAttribute(a, novo); } }
      });
    });
  };
  var priv = privLer();
  var compartilhando = document.documentElement.classList.contains('compartilhando');
  if (compartilhando) {
    esconderDados(document.body, priv, apelidosDe(document.querySelector('[data-produtos]')));
  }
  document.documentElement.classList.add('compartilhar-pronto'); // a tela aparece (lib/layout.php)
  Array.prototype.forEach.call(document.querySelectorAll('[data-compartilhar]'), function (b) {
    b.addEventListener('click', function () {
      document.cookie = 'track_compartilhar=' + (compartilhando ? '; max-age=0' : '1; max-age=31536000') + '; path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
      location.reload();
    });
  });
  var dPrint = document.querySelector('[data-print-dialogo]');
  if (dPrint && typeof dPrint.showModal === 'function') {
    var fOp = dPrint.querySelector('[data-print-opcoes]');
    var res = dPrint.querySelector('[data-print-resultado]');
    var st = dPrint.querySelector('[data-print-status]');
    var img = dPrint.querySelector('[data-print-imagem]');
    var bGerar = dPrint.querySelector('[data-print-gerar]');
    var bCopiar = dPrint.querySelector('[data-print-copiar]');
    var bComp = dPrint.querySelector('[data-print-compartilhar]');
    var aMontar = dPrint.querySelector('[data-print-montar]');
    var atual = null; // a imagem gerada: { blob, nome }
    var recarregar = false; // compartilhando, mudou o que esconder: recarrega ao fechar
    var status = function (txt, erro) { st.textContent = txt || ''; st.classList.toggle('erro', !!erro); };
    var lerOp = function () {
      var el = fOp.elements;
      return { formato: el.formato.value === 'story' ? 'story' : 'post', produtos: el.produtos.checked, valores: el.valores.checked };
    };
    var acertarMontar = function () { if (aMontar) { aMontar.href = aMontar.getAttribute('data-' + lerOp().formato); } };
    var opcoes = function () { fOp.hidden = false; res.hidden = true; status(''); };
    fOp.elements.formato.value = priv.formato;
    fOp.elements.produtos.checked = priv.produtos;
    fOp.elements.valores.checked = priv.valores;
    acertarMontar();
    fOp.addEventListener('change', acertarMontar);
    Array.prototype.forEach.call(document.querySelectorAll('[data-print-abrir]'), function (b) {
      b.addEventListener('click', function () {
        var mais = b.closest('details');
        if (mais) { mais.open = false; }
        opcoes();
        dPrint.showModal();
      });
    });
    dPrint.querySelector('[data-print-fechar]').addEventListener('click', function () { dPrint.close(); });
    dPrint.addEventListener('click', function (e) { if (e.target === dPrint) { dPrint.close(); } }); // fora da caixa
    dPrint.addEventListener('close', function () { if (recarregar) { location.reload(); } });
    dPrint.querySelector('[data-print-voltar]').addEventListener('click', opcoes);
    // A biblioteca so carrega na primeira imagem
    var carregarLib = function () {
      if (window.modernScreenshot) { return Promise.resolve(window.modernScreenshot); }
      return new Promise(function (ok, falha) {
        var s = document.createElement('script');
        s.src = new URL(dPrint.getAttribute('data-lib'), location.href).href;
        s.onload = function () { if (window.modernScreenshot) { ok(window.modernScreenshot); } else { falha(new Error('lib')); } };
        s.onerror = function () { falha(new Error('lib')); };
        document.head.appendChild(s);
      });
    };
    // O quadro do print, com o periodo e o produto do topo (lembrados) e, no Resumo, a fonte de trafego
    var pedirQuadro = function (formato) {
      var q = new URLSearchParams();
      q.set('aba', 'geral');
      q.set('print', formato);
      var aqui = new URL(location.href);
      if ((aqui.searchParams.get('aba') || 'geral') === 'geral') {
        aqui.searchParams.getAll('canal[]').forEach(function (c) { q.append('canal[]', c); });
      }
      return fetch(PAINEL + '?' + q.toString(), { credentials: 'same-origin', cache: 'no-store' }).then(function (r) {
        if (!r.ok) { throw new Error('rede'); }
        return r.text();
      });
    };
    var gerar = function (op) {
      var palco = null;
      bGerar.disabled = true;
      status('Gerando a imagem…');
      Promise.all([carregarLib(), pedirQuadro(op.formato)]).then(function (r) {
        palco = document.createElement('div');
        palco.className = 'print-palco';
        palco.setAttribute('aria-hidden', 'true');
        palco.innerHTML = r[1];
        var tela = palco.querySelector('[data-print-tela]');
        if (!tela) { throw new Error('sessao'); }
        document.body.appendChild(palco);
        esconderDados(tela, op, apelidosDe(tela));
        var fonte = new URL(dPrint.getAttribute('data-fonte'), location.href).href;
        // A Inter do Google precisa estar carregada na pagina: e com ela que o quadro e medido, e a
        // imagem desenha com a mesma Inter (a copia da pasta fontes/)
        var carregar = document.fonts && document.fonts.load ? Promise.all(['400', '500', '600'].map(function (w) { return document.fonts.load(w + ' 13px Inter'); })).catch(function () {}) : Promise.resolve();
        return carregar.then(function () {
          return r[0].domToBlob(tela, {
            scale: 4, // 4K: 2160 px de largura
            type: 'image/png',
            backgroundColor: getComputedStyle(tela).backgroundColor,
            font: { cssText: "@font-face{font-family:'Inter';font-style:normal;font-weight:100 900;font-display:block;src:url('" + fonte + "') format('woff2');}" },
            filter: function (n) { return !(n.classList && n.classList.contains('info')); }
          });
        });
      }).then(function (blob) {
        var d = new Date();
        var dois = function (n) { return (n < 10 ? '0' : '') + n; };
        atual = { blob: blob, nome: 'resumo-' + op.formato + '-' + d.getFullYear() + dois(d.getMonth() + 1) + dois(d.getDate()) + '-' + dois(d.getHours()) + dois(d.getMinutes()) + '.png' };
        var leitor = new FileReader();
        leitor.onload = function () { img.src = leitor.result; }; // data: (a CSP aceita data:, nao blob:)
        leitor.readAsDataURL(blob);
        var w = 540 * 4;
        var h = (op.formato === 'story' ? 960 : 540) * 4;
        dPrint.querySelector('[data-print-tamanho]').textContent = (op.formato === 'story' ? 'Story 9:16' : 'Post 1:1') + ' · ' + w + ' × ' + h + ' px · PNG de ' + Math.max(1, Math.round(blob.size / 1024)) + ' KB';
        var arq = new File([blob], atual.nome, { type: 'image/png' });
        bComp.hidden = !(navigator.canShare && navigator.canShare({ files: [arq] }));
        bCopiar.hidden = !(navigator.clipboard && navigator.clipboard.write && window.ClipboardItem);
        fOp.hidden = true;
        res.hidden = false;
        status(bComp.hidden ? 'Pronto. Copie e cole no WhatsApp ou baixe o arquivo.' : 'Pronto. Compartilhar abre o WhatsApp, o Instagram e os outros apps do aparelho.');
      }).catch(function (err) {
        var m = err && err.message;
        status(m === 'sessao' ? 'A sessão expirou. Recarregue a página e entre de novo.' : m === 'lib' ? 'Não deu para carregar o gerador de imagem. Recarregue a página e tente de novo.' : 'Não deu para gerar a imagem. Tente de novo em instantes.', true);
      }).then(function () {
        bGerar.disabled = false;
        if (palco && palco.parentNode) { palco.parentNode.removeChild(palco); }
      });
    };
    fOp.addEventListener('submit', function (e) {
      e.preventDefault(); // o formulario so junta as opcoes: nao navega
      var op = lerOp();
      var antes = privLer();
      recarregar = recarregar || (compartilhando && (op.produtos !== antes.produtos || op.valores !== antes.valores));
      privGravar(op);
      gerar(op);
    });
    bCopiar.addEventListener('click', function () {
      if (!atual) { return; }
      navigator.clipboard.write([new ClipboardItem({ 'image/png': atual.blob })]).then(function () {
        status('Imagem copiada. Cole no WhatsApp, no Instagram ou onde quiser.');
      }, function () { status('O navegador não deixou copiar. Use Compartilhar ou Baixar.', true); });
    });
    bComp.addEventListener('click', function () {
      if (!atual) { return; }
      navigator.share({ files: [new File([atual.blob], atual.nome, { type: 'image/png' })], title: 'Resumo' }).catch(function (err) {
        if (!err || err.name !== 'AbortError') { status('Não deu para compartilhar. Use Copiar ou Baixar.', true); }
      });
    });
    dPrint.querySelector('[data-print-baixar]').addEventListener('click', function () {
      if (!atual || !img.src) { return; }
      var a = document.createElement('a');
      a.href = img.src;
      a.download = atual.nome;
      document.body.appendChild(a);
      a.click();
      a.parentNode.removeChild(a);
    });
  }

  // Modo foco: a tela fica so com o gestor; continua na troca de tela (ordenar, filtrar) ate sair
  // pelo mesmo botao ou com o Esc
  var bFoco = document.querySelector('[data-foco]');
  var foco = function (sim) {
    document.documentElement.classList.toggle('modo-foco', sim);
    if (bFoco) { bFoco.setAttribute('aria-pressed', sim ? 'true' : 'false'); }
    try { sessionStorage.setItem('gestor-foco', sim ? '1' : '0'); } catch (x) {}
  };
  if (bFoco) {
    var focoSalvo = false;
    try { focoSalvo = sessionStorage.getItem('gestor-foco') === '1'; } catch (x) {}
    foco(focoSalvo);
    bFoco.addEventListener('click', function () { foco(!document.documentElement.classList.contains('modo-foco')); });
    // Esc sai do foco so quando nao ha nada aberto (antes, o Esc fecha o que estiver aberto)
    ouvir(document, 'keydown', function (e) {
      if (e.key !== 'Escape' || !document.documentElement.classList.contains('modo-foco')) { return; }
      if (aberto || document.querySelector('details[open], .tcard-pop:not([hidden]), dialog[open]') || (e.target.closest && e.target.closest('input, select, textarea'))) { return; }
      foco(false);
    }, true);
  } else {
    document.documentElement.classList.remove('modo-foco');
  }

  // Gestor: seletor de colunas. A lista da direita (na ordem dela) vai no formulario; a da
  // esquerda so marca e desmarca. Arrastar, subir, descer e tirar mudam a ordem.
  var painelCols = document.querySelector('[data-colunas]');
  if (painelCols) {
    var lista = painelCols.querySelector('[data-colunas-ordem]');
    var marcas = painelCols.querySelectorAll('[data-colunas-todas] input[type=checkbox]');
    var inicial = lista.innerHTML;
    var estado = [];
    for (var m = 0; m < marcas.length; m++) { estado.push(marcas[m].checked); marcas[m].removeAttribute('name'); }
    var modelo = lista.querySelector('li');
    function rotulo(k) {
      var b = painelCols.querySelector('[data-colunas-todas] label[data-coluna="' + k + '"] b');
      return b ? b.textContent : k;
    }
    function novoItem(k) {
      var li;
      if (modelo) { li = modelo.cloneNode(true); } else {
        li = document.createElement('li');
        li.innerHTML = '<span class="alca" aria-hidden="true">\u2630</span><span></span><button type="button" class="discreto" data-sobe aria-label="Subir">\u2191</button><button type="button" class="discreto" data-desce aria-label="Descer">\u2193</button><button type="button" class="discreto" data-tira aria-label="Tirar">\u00d7</button>';
      }
      li.setAttribute('draggable', 'true');
      li.setAttribute('data-coluna', k);
      li.children[1].textContent = rotulo(k);
      return li;
    }
    function marcar(k, sim) {
      var c = painelCols.querySelector('[data-colunas-todas] input[value="' + k + '"]');
      if (c) { c.checked = sim; }
    }
    for (var n = 0; n < marcas.length; n++) {
      marcas[n].addEventListener('change', function () {
        var k = this.value;
        var li = lista.querySelector('li[data-coluna="' + k + '"]');
        if (this.checked && !li) { lista.appendChild(novoItem(k)); }
        if (!this.checked && li) { li.parentNode.removeChild(li); }
      });
    }
    lista.addEventListener('click', function (e) {
      var bt = e.target.closest && e.target.closest('button');
      if (!bt) { return; }
      var li = bt.closest('li');
      if (bt.hasAttribute('data-sobe') && li.previousElementSibling) { lista.insertBefore(li, li.previousElementSibling); }
      if (bt.hasAttribute('data-desce') && li.nextElementSibling) { lista.insertBefore(li.nextElementSibling, li); }
      if (bt.hasAttribute('data-tira')) { marcar(li.getAttribute('data-coluna'), false); li.parentNode.removeChild(li); }
    });
    var arrastado = null;
    lista.addEventListener('dragstart', function (e) {
      arrastado = e.target.closest('li');
      if (arrastado) { arrastado.classList.add('arrastando'); e.dataTransfer.effectAllowed = 'move'; try { e.dataTransfer.setData('text/plain', ''); } catch (x) {} }
    });
    lista.addEventListener('dragover', function (e) {
      var alvo = e.target.closest && e.target.closest('li');
      if (!arrastado || !alvo || alvo === arrastado) { return; }
      e.preventDefault();
      var r = alvo.getBoundingClientRect();
      lista.insertBefore(arrastado, e.clientY > r.top + r.height / 2 ? alvo.nextSibling : alvo);
    });
    lista.addEventListener('dragend', function () { if (arrastado) { arrastado.classList.remove('arrastando'); } arrastado = null; });
    var busca = painelCols.querySelector('[data-colunas-busca]');
    var sem = function (t) { return t.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); };
    if (busca) {
      busca.addEventListener('input', function () {
        var q = sem(busca.value);
        var ls = painelCols.querySelectorAll('[data-colunas-todas] label');
        for (var i = 0; i < ls.length; i++) { ls[i].style.display = sem(ls[i].textContent).indexOf(q) === -1 ? 'none' : ''; }
      });
      busca.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); } });
    }
    // Modelos (Campanha, Conjunto, Criativo): montam a lista da direita; salvar continua
    // sendo no Salvar. O modelo igual a lista de agora fica marcado.
    var modelos = painelCols.querySelectorAll('[data-modelo]');
    function marcarModelo() {
      var agora = Array.prototype.map.call(lista.querySelectorAll('li'), function (li) { return li.getAttribute('data-coluna'); }).join(',');
      for (var i = 0; i < modelos.length; i++) {
        var ks = []; try { ks = JSON.parse(modelos[i].getAttribute('data-modelo')); } catch (x) {}
        modelos[i].setAttribute('aria-pressed', ks.join(',') === agora ? 'true' : 'false');
      }
    }
    for (var mo = 0; mo < modelos.length; mo++) {
      modelos[mo].addEventListener('click', function () {
        var ks = []; try { ks = JSON.parse(this.getAttribute('data-modelo')); } catch (x) { return; }
        lista.innerHTML = '';
        for (var i = 0; i < marcas.length; i++) { marcas[i].checked = ks.indexOf(marcas[i].value) !== -1; }
        for (var j = 0; j < ks.length; j++) { lista.appendChild(novoItem(ks[j])); }
        marcarModelo();
      });
    }
    painelCols.addEventListener('change', marcarModelo);
    lista.addEventListener('click', function () { setTimeout(marcarModelo, 0); });
    lista.addEventListener('dragend', marcarModelo);
    painelCols.querySelector('[data-colunas-cancela]').addEventListener('click', function () {
      lista.innerHTML = inicial;
      for (var i = 0; i < marcas.length; i++) { marcas[i].checked = estado[i]; }
      marcarModelo();
      painelCols.closest('details').open = false;
    });
    painelCols.addEventListener('submit', function () {
      var velhos = painelCols.querySelectorAll('input[data-col-ordem]');
      for (var i = 0; i < velhos.length; i++) { velhos[i].parentNode.removeChild(velhos[i]); }
      var itens = lista.querySelectorAll('li');
      for (var j = 0; j < itens.length; j++) {
        var h = document.createElement('input');
        h.type = 'hidden'; h.name = 'cols[]'; h.value = itens[j].getAttribute('data-coluna'); h.setAttribute('data-col-ordem', '');
        painelCols.appendChild(h);
      }
    });
  }

  // Tabela que ordena na tela (table[data-ordenar], ex.: a analise diaria): clicar no titulo
  // ordena; de novo, inverte. Numero comeca do maior, texto de A a Z e data do mais recente. O
  // valor vem em data-v (sem data-v, o texto da celula); celula sem valor fica sempre no fim. So
  // as linhas do corpo mudam (o total fica em cima). A escolha fica guardada neste navegador.
  function valorCelula(td, tipo) {
    var v = td.hasAttribute('data-v') ? td.getAttribute('data-v') : td.textContent.trim();
    if (tipo !== 'num') { return v; }
    if (!td.hasAttribute('data-v')) { v = v.replace(/[\u2212\u2013]/g, '-').replace(/[^\d,.-]/g, '').replace(/\./g, '').replace(',', '.'); }
    return v === '' || isNaN(parseFloat(v)) ? '' : parseFloat(v);
  }
  Array.prototype.forEach.call(document.querySelectorAll('table[data-ordenar]'), function (tab) {
    var corpo = tab.tBodies[0];
    if (!corpo) { return; }
    var chave = 'ordem-' + tab.getAttribute('data-ordenar');
    var ths = tab.querySelectorAll('th[data-tipo]');
    var linhas = Array.prototype.slice.call(corpo.rows);
    if (linhas.length < 2) { return; }
    function ordenar(th, dir) {
      var i = th.cellIndex, tipo = th.getAttribute('data-tipo');
      var lista = linhas.slice().sort(function (a, b) {
        var va = a.cells[i] ? valorCelula(a.cells[i], tipo) : '', vb = b.cells[i] ? valorCelula(b.cells[i], tipo) : '';
        if (va === '' || vb === '') { return va === vb ? 0 : (va === '' ? 1 : -1); }
        var c = tipo === 'num' ? va - vb : String(va).localeCompare(String(vb), 'pt-BR', { sensitivity: 'base', numeric: true });
        return dir === 'asc' ? c : -c;
      });
      for (var j = 0; j < lista.length; j++) { corpo.appendChild(lista[j]); }
      for (var k = 0; k < ths.length; k++) { ths[k].removeAttribute('aria-sort'); }
      th.setAttribute('aria-sort', dir === 'asc' ? 'ascending' : 'descending');
      tab.dispatchEvent(new Event('tabela:mudou'));
    }
    Array.prototype.forEach.call(ths, function (th) {
      if (th.hasAttribute('data-inicial')) { th.setAttribute('aria-sort', th.getAttribute('data-inicial') === 'asc' ? 'ascending' : 'descending'); }
      var bt = th.querySelector('.ordena');
      if (!bt) { return; }
      bt.addEventListener('click', function () {
        var primeiro = th.getAttribute('data-tipo') === 'texto' ? 'asc' : 'desc';
        var agora = th.getAttribute('aria-sort');
        var dir = agora === (primeiro === 'asc' ? 'ascending' : 'descending') ? (primeiro === 'asc' ? 'desc' : 'asc') : primeiro;
        ordenar(th, dir);
        try { localStorage.setItem(chave, JSON.stringify({ col: th.getAttribute('data-col'), dir: dir })); } catch (x) {}
      });
    });
    var salva = null;
    try { salva = JSON.parse(localStorage.getItem(chave) || 'null'); } catch (x) { salva = null; }
    if (salva && salva.col) {
      var thS = tab.querySelector('th[data-tipo][data-col="' + salva.col + '"]');
      if (thS) { ordenar(thS, salva.dir === 'asc' ? 'asc' : 'desc'); }
    }
  });

  // Gestor: largura das colunas. Na borda do titulo aparece a linha; arrastar muda a largura
  // (guardada neste navegador, por nivel); dois cliques na linha voltam ao tamanho normal.
  var tabelaL = document.querySelector('table[data-larguras]');
  if (tabelaL) {
    var chaveL = 'gestor-larguras-' + tabelaL.getAttribute('data-larguras');
    var guardadas = {};
    try { guardadas = JSON.parse(localStorage.getItem(chaveL) || '{}') || {}; } catch (x) { guardadas = {}; }
    var ths = tabelaL.querySelectorAll('th[data-col]');
    function aplicar(th, px) {
      th.style.width = px ? px + 'px' : '';
      th.style.minWidth = px ? px + 'px' : '';
      th.style.maxWidth = px ? px + 'px' : '';
      th.classList.toggle('largura-fixa', !!px);
    }
    function guardar() { try { localStorage.setItem(chaveL, JSON.stringify(guardadas)); } catch (x) {} }
    for (var t = 0; t < ths.length; t++) {
      (function (th) {
        var col = th.getAttribute('data-col');
        if (guardadas[col]) { aplicar(th, guardadas[col]); }
        var alca = document.createElement('span');
        alca.className = 'redim';
        alca.setAttribute('aria-hidden', 'true');
        alca.title = 'Arraste para mudar a largura (dois cliques: tamanho normal)';
        th.appendChild(alca);
        alca.addEventListener('pointerdown', function (e) {
          e.preventDefault();
          var x0 = e.clientX, w0 = th.getBoundingClientRect().width;
          alca.classList.add('ativo');
          alca.setPointerCapture(e.pointerId);
          function mover(ev) { aplicar(th, Math.max(28, Math.round(w0 + ev.clientX - x0))); }
          function soltar() {
            alca.classList.remove('ativo');
            alca.removeEventListener('pointermove', mover);
            alca.removeEventListener('pointerup', soltar);
            guardadas[col] = Math.round(th.getBoundingClientRect().width);
            guardar();
          }
          alca.addEventListener('pointermove', mover);
          alca.addEventListener('pointerup', soltar);
        });
        alca.addEventListener('dblclick', function () { aplicar(th, 0); delete guardadas[col]; guardar(); });
        alca.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); });
      })(ths[t]);
    }
  }
  // ---------------------------------------------------------------- seletores
  // Todo <select> do painel no mesmo padrao do Produto: botao com o texto e a seta, e uma lista
  // propria (embaixo, ou em cima se faltar espaco; no celular, um painel de baixo com fundo
  // escuro e opcoes grandes). O <select> continua no formulario, escondido: o envio e o
  // "change" dos filtros seguem iguais. Teclado: setas, Home, End, Enter, Esc e busca digitando.
  // data-nativo: fica o nativo (o periodo tem o seletor proprio, com calendario).
  var celular = window.matchMedia ? window.matchMedia('(max-width: 640px)') : { matches: false };
  var aberto = null, fundo = null, seqSel = 0;
  function abrirPainel(painel, caixa, fechar) {
    if (aberto && aberto.painel !== painel) { aberto.fechar(false); }
    aberto = { painel: painel, caixa: caixa, fechar: fechar };
    painel.hidden = false;
    painel.classList.remove('acima');
    if (celular.matches) {
      painel.classList.add('folha');
      if (!fundo) {
        fundo = document.createElement('div');
        fundo.className = 'sel-fundo';
        fundo.addEventListener('click', function () { if (aberto) { aberto.fechar(false); } });
        document.body.appendChild(fundo);
      }
      fundo.hidden = false;
      document.body.classList.add('com-folha');
    } else {
      painel.classList.remove('folha');
      var r = caixa.getBoundingClientRect();
      var precisa = Math.min(painel.scrollHeight, 340) + 12;
      if (window.innerHeight - r.bottom < precisa && r.top > window.innerHeight - r.bottom) { painel.classList.add('acima'); }
      // Nao deixa a lista sair da tela pela direita
      painel.style.left = '';
      var pr = painel.getBoundingClientRect();
      if (pr.right > window.innerWidth - 8) { painel.style.left = Math.min(0, window.innerWidth - 8 - pr.right) + 'px'; }
    }
  }
  function fecharPainel(painel) {
    painel.hidden = true;
    if (fundo) { fundo.hidden = true; }
    document.body.classList.remove('com-folha');
    if (aberto && aberto.painel === painel) { aberto = null; }
  }
  ouvir(document, 'click', function (e) { if (aberto && !aberto.caixa.contains(e.target) && !aberto.painel.contains(e.target)) { aberto.fechar(false); } });
  function seta() { return '<svg class="sel-seta" viewBox="0 0 16 16" aria-hidden="true"><path d="M4 6l4 4 4-4"/></svg>'; }

  function seletor(sel) {
    if (sel.hasAttribute('data-nativo') || sel.multiple || sel.getAttribute('data-feito')) { return; }
    sel.setAttribute('data-feito', '1');
    var id = 'sel' + (++seqSel);
    var caixa = document.createElement('div');
    caixa.className = 'sel';
    var botao = document.createElement('button');
    botao.type = 'button';
    botao.className = 'sel-botao';
    botao.setAttribute('aria-haspopup', 'listbox');
    botao.setAttribute('aria-expanded', 'false');
    botao.setAttribute('aria-controls', id);
    var texto = document.createElement('span');
    texto.className = 'sel-texto';
    botao.appendChild(texto);
    botao.insertAdjacentHTML('beforeend', seta());
    var rotulo = sel.closest('label');
    if (rotulo) { botao.setAttribute('aria-label', (rotulo.firstElementChild && rotulo.firstElementChild !== sel ? rotulo.firstElementChild.textContent : rotulo.textContent).replace(/\s+/g, ' ').trim()); }
    var lista = document.createElement('div');
    lista.className = 'sel-painel';
    lista.id = id;
    lista.setAttribute('role', 'listbox');
    lista.tabIndex = -1;
    lista.hidden = true;
    sel.parentNode.insertBefore(caixa, sel.nextSibling);
    caixa.appendChild(botao);
    caixa.appendChild(lista);
    sel.classList.add('sel-nativo');
    sel.tabIndex = -1;
    sel.setAttribute('aria-hidden', 'true');
    var ativo = -1, busca = '', buscaT = null;
    function atualizar() {
      var o = sel.options[sel.selectedIndex];
      texto.textContent = o ? o.textContent : '';
      botao.disabled = sel.disabled;
    }
    function marcar(i) {
      var ops = lista.children;
      if (ativo >= 0 && ops[ativo]) { ops[ativo].classList.remove('ativo'); }
      ativo = i;
      if (ops[i]) {
        ops[i].classList.add('ativo');
        lista.setAttribute('aria-activedescendant', ops[i].id);
        if (ops[i].scrollIntoView) { ops[i].scrollIntoView({ block: 'nearest' }); }
      }
    }
    function montar() {
      lista.textContent = '';
      Array.prototype.forEach.call(sel.options, function (o, i) {
        var d = document.createElement('div');
        d.className = 'sel-op';
        d.id = id + '-' + i;
        d.setAttribute('role', 'option');
        d.setAttribute('aria-selected', o.selected ? 'true' : 'false');
        if (o.disabled) { d.setAttribute('aria-disabled', 'true'); }
        d.textContent = o.textContent;
        d.addEventListener('click', function (e) { e.stopPropagation(); escolher(i); });
        d.addEventListener('mousemove', function () { if (ativo !== i) { marcar(i); } });
        lista.appendChild(d);
      });
    }
    function fechar(foco) {
      botao.setAttribute('aria-expanded', 'false');
      fecharPainel(lista);
      if (foco) { botao.focus(); }
    }
    function abrir() {
      montar();
      botao.setAttribute('aria-expanded', 'true');
      abrirPainel(lista, caixa, fechar);
      marcar(Math.max(0, sel.selectedIndex));
      lista.focus({ preventScroll: true });
    }
    function escolher(i) {
      var o = sel.options[i];
      if (!o || o.disabled) { return; }
      fechar(true);
      if (sel.selectedIndex !== i) {
        sel.selectedIndex = i;
        atualizar();
        sel.dispatchEvent(new Event('change', { bubbles: true }));
      }
    }
    botao.addEventListener('click', function (e) { e.stopPropagation(); if (lista.hidden) { abrir(); } else { fechar(true); } });
    botao.addEventListener('keydown', function (e) {
      if (['ArrowDown', 'ArrowUp', 'Enter', ' '].indexOf(e.key) !== -1) { e.preventDefault(); abrir(); }
    });
    lista.addEventListener('keydown', function (e) {
      var n = sel.options.length;
      if (e.key === 'ArrowDown') { e.preventDefault(); marcar(Math.min(n - 1, ativo + 1)); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); marcar(Math.max(0, ativo - 1)); }
      else if (e.key === 'Home') { e.preventDefault(); marcar(0); }
      else if (e.key === 'End') { e.preventDefault(); marcar(n - 1); }
      else if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); escolher(ativo); }
      else if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); fechar(true); }
      else if (e.key === 'Tab') { fechar(false); }
      else if (e.key.length === 1) {
        busca += e.key.toLowerCase();
        clearTimeout(buscaT);
        buscaT = setTimeout(function () { busca = ''; }, 700);
        for (var i = 0; i < n; i++) {
          if (sel.options[i].textContent.trim().toLowerCase().indexOf(busca) === 0) { marcar(i); break; }
        }
      }
    });
    sel.addEventListener('change', atualizar);
    atualizar();
  }
  Array.prototype.forEach.call(document.querySelectorAll('select'), seletor);

  // Listas de varios (Produto no topo, Fonte de trafego no Resumo): o mesmo botao e o mesmo painel
  // dos seletores (no celular, painel de baixo). "Todos" e a primeira caixa: marcar Todos
  // desmarca o resto; marcar um item desmarca Todos; sem nenhum, volta para Todos. Aplica ao
  // fechar (clicar fora, tocar no fundo ou Esc), se mudou alguma coisa. Sem JavaScript, fica o
  // <details> com as caixas e o botao Filtrar.
  Array.prototype.forEach.call(document.querySelectorAll('details[data-multi]'), function (multi) {
    var f = multi.closest('form');
    var painel = multi.querySelector('.multi-painel');
    if (!f || !painel) { return; }
    var todos = painel.querySelector('[data-multi-todos]');
    var marcas = Array.prototype.filter.call(painel.querySelectorAll('input[type=checkbox]'), function (c) { return c !== todos; });
    var nomes = { um: multi.getAttribute('data-um') || 'item', varios: multi.getAttribute('data-varios') || 'itens' };
    var caixa = document.createElement('div');
    caixa.className = 'sel sel-multi';
    var botao = document.createElement('button');
    botao.type = 'button';
    botao.className = 'sel-botao';
    botao.setAttribute('aria-haspopup', 'dialog');
    botao.setAttribute('aria-expanded', 'false');
    botao.innerHTML = '<span class="sel-texto"></span>' + seta();
    var rotuloTodos = todos ? todos.parentNode.textContent.trim() : 'Todos';
    var estado = function () { return marcas.map(function (c) { return c.checked ? '1' : '0'; }).join(''); };
    var mostrar = function () {
      var m = marcas.filter(function (c) { return c.checked; });
      if (todos) { todos.checked = !m.length; }
      botao.querySelector('.sel-texto').textContent = !m.length ? rotuloTodos : (m.length === 1 ? m[0].parentNode.textContent.trim() : m.length + ' ' + nomes.varios);
    };
    painel.classList.add('sel-painel');
    painel.setAttribute('role', 'dialog');
    painel.hidden = true;
    multi.parentNode.insertBefore(caixa, multi);
    caixa.appendChild(botao);
    caixa.appendChild(painel);
    multi.parentNode.removeChild(multi);
    var inicial = estado();
    mostrar();
    if (todos) {
      todos.addEventListener('change', function () {
        if (todos.checked) { marcas.forEach(function (c) { c.checked = false; }); }
        mostrar();
      });
    }
    marcas.forEach(function (c) { c.addEventListener('change', mostrar); });
    var fechar = function (foco, desistir) {
      botao.setAttribute('aria-expanded', 'false');
      fecharPainel(painel);
      if (foco) { botao.focus(); }
      if (!desistir && estado() !== inicial) { inicial = estado(); enviar(f); }
    };
    botao.addEventListener('click', function (e) {
      e.stopPropagation();
      if (painel.hidden) { botao.setAttribute('aria-expanded', 'true'); abrirPainel(painel, caixa, fechar); } else { fechar(true); }
    });
    painel.addEventListener('keydown', function (e) { if (e.key === 'Escape') { e.stopPropagation(); fechar(true); } });
  });

  // ---------------------------------------------------------------- calendario
  var MESES = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
  function doisDig(n) { return (n < 10 ? '0' : '') + n; }
  function iso(d) { return d.getFullYear() + '-' + doisDig(d.getMonth() + 1) + '-' + doisDig(d.getDate()); }
  function lerIso(t) { var p = String(t || '').split('-'); return p.length === 3 ? new Date(+p[0], +p[1] - 1, +p[2]) : null; }
  function br(t, ano) { var p = String(t || '').split('-'); return p.length === 3 ? p[2] + '/' + p[1] + (ano ? '/' + p[0] : '') : ''; }
  // Calendario de um mes: um dia (intervalo: false) ou do primeiro ao ultimo (intervalo: true).
  // o: {intervalo, de, ate, min, max, aoEscolher(de, ate)}
  function calendario(o) {
    var el = document.createElement('div');
    el.className = 'cal';
    var base = lerIso(o.ate || o.de) || new Date();
    var mes = new Date(base.getFullYear(), base.getMonth(), 1);
    var de = o.de || '', ate = o.ate || '', escolhendo = false, sobre = '';
    function desenhar() {
      var hoje = iso(new Date());
      var h = '<div class="cal-cab"><button type="button" data-mes="-1" aria-label="Mês anterior">‹</button><b>' + MESES[mes.getMonth()].charAt(0).toUpperCase() + MESES[mes.getMonth()].slice(1) + ' de ' + mes.getFullYear() + '</b><button type="button" data-mes="1" aria-label="Próximo mês">›</button></div>'
        + '<div class="cal-sem"><span>Dom</span><span>Seg</span><span>Ter</span><span>Qua</span><span>Qui</span><span>Sex</span><span>Sáb</span></div><div class="cal-dias">';
      var d = new Date(mes.getFullYear(), mes.getMonth(), 1 - mes.getDay());
      var fim = escolhendo && sobre ? (sobre < de ? de : sobre) : ate;
      var ini = escolhendo && sobre && sobre < de ? sobre : de;
      for (var i = 0; i < 42; i++) {
        var t = iso(d), cls = 'cal-dia';
        if (d.getMonth() !== mes.getMonth()) { cls += ' fora'; }
        if (t === hoje) { cls += ' hoje'; }
        if (o.intervalo) {
          if (ini && t === ini) { cls += ' inicio'; }
          if (fim && t === fim) { cls += ' fim'; }
          if (ini && fim && t > ini && t < fim) { cls += ' no-intervalo'; }
        } else if (t === de) { cls += ' inicio fim'; }
        var fora = (o.min && t < o.min) || (o.max && t > o.max);
        h += '<button type="button" class="' + cls + '" data-dia="' + t + '"' + (fora ? ' disabled' : '') + ' aria-label="' + br(t, true) + '">' + d.getDate() + '</button>';
        d.setDate(d.getDate() + 1);
      }
      el.innerHTML = h + '</div>';
    }
    el.addEventListener('click', function (e) {
      e.stopPropagation();
      var m = e.target.closest('[data-mes]');
      if (m) { mes.setMonth(mes.getMonth() + (+m.getAttribute('data-mes'))); desenhar(); return; }
      var b = e.target.closest('[data-dia]');
      if (!b || b.disabled) { return; }
      var t = b.getAttribute('data-dia');
      if (!o.intervalo) { de = ate = t; desenhar(); o.aoEscolher(t, t); return; }
      if (!escolhendo) { de = t; ate = ''; escolhendo = true; }
      else { if (t < de) { ate = de; de = t; } else { ate = t; } escolhendo = false; sobre = ''; }
      desenhar();
      o.aoEscolher(de, ate);
    });
    el.addEventListener('mouseover', function (e) {
      var b = e.target.closest && e.target.closest('[data-dia]');
      if (escolhendo && b && b.getAttribute('data-dia') !== sobre) { sobre = b.getAttribute('data-dia'); desenhar(); }
    });
    desenhar();
    return el;
  }

  // ---------------------------------------------------------------- periodo do topo
  // Um botao so ("Ultimos 7 dias", "25/09 a 06/10"): os prontos a esquerda e o calendario do
  // primeiro ao ultimo dia a direita. Manda periodo=personalizado com de e ate (o index.php
  // ja entende). Sem JavaScript, ficam o select e as duas datas.
  var campoP = document.querySelector('[data-periodo-campo]');
  if (campoP && form) {
    var selP = campoP.querySelector('select[name=periodo]');
    var datasP = campoP.querySelector('[data-datas]');
    var caixaP = document.createElement('div');
    caixaP.className = 'sel';
    var botaoP = document.createElement('button');
    botaoP.type = 'button';
    botaoP.className = 'sel-botao';
    botaoP.setAttribute('aria-haspopup', 'dialog');
    botaoP.setAttribute('aria-expanded', 'false');
    botaoP.setAttribute('aria-label', 'Período: ' + campoP.getAttribute('data-rotulo'));
    botaoP.innerHTML = '<svg class="ico" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M3 9h18M8 2v4M16 2v4"/></svg><span class="sel-texto"></span>' + seta();
    botaoP.querySelector('.sel-texto').textContent = campoP.getAttribute('data-rotulo');
    var painelP = document.createElement('div');
    painelP.className = 'sel-painel periodo-painel';
    painelP.setAttribute('role', 'dialog');
    painelP.setAttribute('aria-label', 'Escolher o período');
    painelP.hidden = true;
    var prontos = document.createElement('div');
    prontos.className = 'periodo-prontos';
    Array.prototype.forEach.call(selP.options, function (o) {
      if (o.value === 'personalizado') { return; }
      var b = document.createElement('button');
      b.type = 'button';
      b.textContent = o.textContent;
      if (o.selected) { b.className = 'atual'; }
      b.addEventListener('click', function (e) {
        e.stopPropagation();
        selP.value = o.value;
        Array.prototype.forEach.call(datasP.querySelectorAll('input'), function (i) { i.disabled = true; });
        fecharP(false, true);
        botaoP.querySelector('.sel-texto').textContent = o.textContent;
        enviar(form);
      });
      prontos.appendChild(b);
    });
    // Calendario: o primeiro e o ultimo dia; clicar fora aplica (um dia so tambem vale). Esc desiste.
    var de0 = campoP.getAttribute('data-de'), ate0 = campoP.getAttribute('data-ate'), hojeP = campoP.getAttribute('data-hoje');
    var de = de0, ate = ate0;
    var escolhido = document.createElement('span');
    var mostrarEscolha = function () {
      escolhido.textContent = de && ate ? (de === ate ? br(de, true) : br(de) + ' a ' + br(ate, true)) + ' · clique fora para aplicar' : 'Agora o último dia (ou clique fora para ver só esse dia)';
    };
    var mexeu = false;
    var cal = calendario({ intervalo: true, de: de, ate: ate, max: hojeP, aoEscolher: function (a, b) { de = a; ate = b; mexeu = true; mostrarEscolha(); } });
    var ladoCal = document.createElement('div');
    ladoCal.className = 'periodo-cal';
    ladoCal.appendChild(cal);
    var pe = document.createElement('div');
    pe.className = 'periodo-pe';
    pe.appendChild(escolhido);
    ladoCal.appendChild(pe);
    painelP.appendChild(prontos);
    painelP.appendChild(ladoCal);
    escolhido.textContent = 'Escolha um pronto ou, no calendário, o primeiro e o último dia';
    var aplicarP = function () {
      var fim = ate || de;
      if (!de || (de === de0 && fim === ate0 && selP.value === 'personalizado')) { return; }
      selP.value = 'personalizado';
      Array.prototype.forEach.call(datasP.querySelectorAll('input'), function (i) { i.disabled = false; });
      form.elements.de.value = de;
      form.elements.ate.value = fim;
      botaoP.querySelector('.sel-texto').textContent = de === fim ? br(de, true) : br(de) + ' a ' + br(fim);
      enviar(form);
    };
    // desistir: Esc (fica o que estava); fechar de outro jeito (clique fora, tocar no fundo) aplica
    var fecharP = function (foco, desistir) {
      botaoP.setAttribute('aria-expanded', 'false');
      fecharPainel(painelP);
      if (foco) { botaoP.focus(); }
      if (!desistir && mexeu) { mexeu = false; aplicarP(); }
    };
    botaoP.addEventListener('click', function (e) {
      e.stopPropagation();
      if (painelP.hidden) { mexeu = false; botaoP.setAttribute('aria-expanded', 'true'); abrirPainel(painelP, caixaP, fecharP); } else { fecharP(true); }
    });
    painelP.addEventListener('keydown', function (e) { if (e.key === 'Escape') { e.stopPropagation(); fecharP(true, true); } });
    caixaP.appendChild(botaoP);
    caixaP.appendChild(painelP);
    selP.classList.add('sel-nativo');
    selP.tabIndex = -1;
    selP.setAttribute('aria-hidden', 'true');
    datasP.hidden = true;
    datasP.setAttribute('data-sem-js', '');
    campoP.appendChild(caixaP);
  }

  // ---------------------------------------------------------------- datas soltas
  // Campos de data fora do topo (Financeiro, Programar orcamento): o mesmo calendario, de um dia
  Array.prototype.forEach.call(document.querySelectorAll('input[type=date]'), function (inp) {
    if (inp.closest('[data-datas]')) { return; }
    var caixa = document.createElement('div');
    caixa.className = 'sel campo-data';
    var botao = document.createElement('button');
    botao.type = 'button';
    botao.className = 'sel-botao';
    botao.setAttribute('aria-haspopup', 'dialog');
    botao.setAttribute('aria-expanded', 'false');
    botao.innerHTML = '<span class="sel-texto"></span><svg class="ico" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M3 9h18M8 2v4M16 2v4"/></svg>';
    var texto = botao.querySelector('.sel-texto');
    var painel = document.createElement('div');
    painel.className = 'sel-painel';
    painel.setAttribute('role', 'dialog');
    painel.hidden = true;
    var mostrar = function () { texto.textContent = inp.value ? br(inp.value, true) : (inp.required ? 'Escolher a data' : 'Sem data'); };
    var fechar = function (foco) { botao.setAttribute('aria-expanded', 'false'); fecharPainel(painel); if (foco) { botao.focus(); } };
    var cal = calendario({ intervalo: false, de: inp.value, min: inp.min, max: inp.max, aoEscolher: function (d) {
      inp.value = d; mostrar(); fechar(true); inp.dispatchEvent(new Event('change', { bubbles: true }));
    } });
    painel.appendChild(cal);
    if (!inp.required) {
      var limpar = document.createElement('button');
      limpar.type = 'button';
      limpar.className = 'discreto neutro';
      limpar.textContent = 'Sem data';
      limpar.style.marginTop = '8px';
      limpar.addEventListener('click', function (e) { e.stopPropagation(); inp.value = ''; mostrar(); fechar(true); });
      painel.appendChild(limpar);
    }
    botao.addEventListener('click', function (e) {
      e.stopPropagation();
      if (painel.hidden) { botao.setAttribute('aria-expanded', 'true'); abrirPainel(painel, caixa, fechar); } else { fechar(true); }
    });
    painel.addEventListener('keydown', function (e) { if (e.key === 'Escape') { e.stopPropagation(); fechar(true); } });
    inp.parentNode.insertBefore(caixa, inp.nextSibling);
    caixa.appendChild(botao);
    caixa.appendChild(painel);
    inp.type = 'hidden';
    mostrar();
  });

  // O menu "..." das linhas (menu_linha) e do tabela.js: abre por cima da tabela e fecha sozinho

  // ---------------------------------------------------------------- barra lateral
  // No celular, a barra do admin (CMS, UTM, aparencia, configuracoes e perfil) fica recolhida
  // numa linha so; a seta abre e fecha. Os filtros ficam sempre a mostra. No computador, a
  // barra e a coluna da esquerda, sempre aberta.
  var lateral = document.querySelector('[data-lateral]');
  if (lateral) {
    var alterna = lateral.querySelector('[data-lateral-alterna]');
    if (alterna) {
      alterna.addEventListener('click', function () {
        var sim = !lateral.classList.contains('aberta');
        lateral.classList.toggle('aberta', sim);
        alterna.setAttribute('aria-expanded', sim ? 'true' : 'false');
      });
    }
    ouvir(document, 'click', function (e) {
      if (lateral.classList.contains('aberta') && (!lateral.contains(e.target) || e.target === lateral)) { lateral.classList.remove('aberta'); if (alterna) { alterna.setAttribute('aria-expanded', 'false'); } }
    });
  }

  // Esc fecha o que estiver aberto: colunas, produto, aparencia
  ouvir(document, 'keydown', function (e) {
    if (e.key !== 'Escape') { return; }
    if (aberto) { aberto.fechar(true); return; }
    Array.prototype.forEach.call(document.querySelectorAll('details.colunas[open], details.multi[open], details.tema-menu[open], details.orc-inline[open], details.menu-linha[open]'), function (d) { d.open = false; });
    var lat = document.querySelector('[data-lateral].aberta');
    if (lat) { lat.classList.remove('aberta'); }
  });
  // Foto do perfil: qualquer imagem, de qualquer tamanho. O navegador corta no centro, reduz
  // para 512 x 512 (nitida na bolinha mesmo em tela de iPhone) e comprime em JPEG ate caber em
  // 64 KB, baixando a qualidade aos poucos (e o tamanho, se precisar). O servidor so confere.
  var foto = document.querySelector('[data-foto-arquivo]');
  if (foto) {
    foto.addEventListener('change', function () {
      var arq = foto.files && foto.files[0];
      var aviso = document.querySelector('[data-foto-aviso]');
      var dizer = function (t) { if (aviso) { aviso.textContent = t; } };
      if (!arq) { return; }
      dizer('Preparando a foto…');
      comprimirFoto(arq, 64 * 1024).then(function (jpeg) {
        var dados = new FormData(foto.form);
        dados.set('foto', jpeg, 'perfil.jpg');
        dizer('Enviando…');
        navegar(foto.form.action, { corpo: dados, manter: true });
      }).catch(function () { dizer('Este navegador não abriu essa imagem. Tente uma foto em JPEG ou PNG (no iPhone, Ajustes › Câmera › Formatos › Mais compatível).'); });
    });
  }
  }

  // A CSP do painel (img-src 'self' data:) nao deixa abrir imagem de endereco blob:. Por isso o
  // arquivo e decodificado direto (createImageBitmap, ja na orientacao certa da foto do celular)
  // ou, em navegador antigo, lido como data: URL.
  function abrirImagem(arq) {
    if (window.createImageBitmap) {
      return createImageBitmap(arq, { imageOrientation: 'from-image' }).catch(function () { return createImageBitmap(arq); }).catch(function () { return lerComoDados(arq); });
    }
    return lerComoDados(arq);
  }
  function lerComoDados(arq) {
    return new Promise(function (ok, falha) {
      var leitor = new FileReader();
      leitor.onload = function () {
        var img = new Image();
        img.onload = function () { ok(img); };
        img.onerror = falha;
        img.src = leitor.result;
      };
      leitor.onerror = falha;
      leitor.readAsDataURL(arq);
    });
  }
  function comprimirFoto(arq, limite) {
    return abrirImagem(arq).then(function (img) { return new Promise(function (ok, falha) {
        var largura = img.naturalWidth || img.width, altura = img.naturalHeight || img.height;
        var lado = Math.min(largura, altura);
        if (!lado) { falha(); return; }
        var tentar = function (tam, q) {
          var c = document.createElement('canvas');
          c.width = c.height = tam;
          var g = c.getContext('2d');
          g.imageSmoothingQuality = 'high';
          g.fillStyle = '#fff';
          g.fillRect(0, 0, tam, tam);
          g.drawImage(img, (largura - lado) / 2, (altura - lado) / 2, lado, lado, 0, 0, tam, tam);
          c.toBlob(function (b) {
            if (!b) { falha(); return; }
            if (b.size <= limite) { ok(b); return; }
            if (q > 0.5) { tentar(tam, Math.round((q - 0.08) * 100) / 100); return; }
            if (tam > 256) { tentar(Math.round(tam * 0.8), 0.86); return; }
            falha();
          }, 'image/jpeg', q);
        };
        tentar(Math.min(512, lado), 0.9);
    }); });
  }

  // ---------------------------------------------------------------- navegacao suave
  // Filtros, abas, ordenar, chaves e os formularios do painel trocam a tela sem recarregar: o
  // painel busca a tela nova (ou envia o formulario e segue o redirecionamento), troca o corpo da
  // pagina e liga tudo de novo, no mesmo ponto da rolagem. Mudou de tela (outra aba, outra
  // campanha): volta para cima. O endereco, o voltar e o avancar continuam funcionando. Outra
  // pagina (Configuracoes, CMS, sair), erro ou navegador antigo: vai do jeito normal.
  var navegacao = 0;
  // A atualizacao em segundo plano (a busca de vendas que termina com numeros novos) troca o corpo da pagina. Com o popup do
  // anuncio aberto, a troca espera ele fechar: senao o popup some e o foco cai no <body>.
  var adiado = null;
  document.addEventListener('close', function (e) {
    if (adiado && e.target && e.target.id === 'anuncio-pop') {
      var u = adiado; adiado = null;
      if (u === semAncora(location.href)) { navegar(location.href, { manter: true, substituir: true }); }
    }
  }, true);
  function caminho(u) { return u.pathname.replace(/index\.php$/, ''); }
  function mesmaPagina(u) { return u.origin === location.origin && caminho(u) === caminho(location); }
  // A mesma tela: mesma aba e, na analise diaria, o mesmo objeto (os niveis do gestor, a ordem e
  // os filtros nao contam: a rolagem fica onde estava)
  function tela(u) {
    var aba = u.searchParams.get('aba') || 'geral';
    return aba + (aba === 'campanha' ? '|' + (u.searchParams.get('id') || '') + '|' + (u.searchParams.get('nivel') || '') : '');
  }
  function trocar(doc) {
    var raiz = document.documentElement, nova = doc.documentElement;
    // data-bs-theme: o modo do Tabler (claro ou escuro) acompanha o tema escolhido
    ['class', 'data-tema', 'data-base', 'data-bs-theme', 'style'].forEach(function (a) {
      var v = nova.getAttribute(a);
      if (v === null) { raiz.removeAttribute(a); } else { raiz.setAttribute(a, v); }
    });
    document.title = doc.title;
    var estilosNovos = doc.head.querySelectorAll('style'), estilos = document.head.querySelectorAll('style');
    for (var i = 0; i < estilosNovos.length; i++) {
      if (!estilos[i]) { document.head.appendChild(estilosNovos[i].cloneNode(true)); } else if (estilos[i].textContent !== estilosNovos[i].textContent) { estilos[i].textContent = estilosNovos[i].textContent; }
    }
    Array.prototype.forEach.call(doc.body.querySelectorAll('script'), function (sc) { sc.parentNode.removeChild(sc); });
    // <noscript> vira HTML comum no DOMParser: o <style> dele (menu lateral aberto, display:flex !important) passaria a valer
    // na tela com JavaScript e deixaria o menu do admin aberto sobre o conteudo em tela estreita
    Array.prototype.forEach.call(doc.body.querySelectorAll('noscript'), function (ns) { ns.parentNode.removeChild(ns); });
    soltarOuvintes();
    raiz.replaceChild(document.adoptNode(doc.body), document.body);
  }
  function navegar(url, op) {
    op = op || {};
    var alvo = new URL(url, location.href);
    if (!window.fetch || !window.DOMParser || !history.pushState) {
      if (op.corpo && op.form) { op.form.submit(); } else { location.href = alvo.href; }
      return;
    }
    var seq = ++navegacao;
    var y = window.scrollY, antes = new URL(location.href);
    // Rolagem para o lado de cada tabela (ordenar pela coluna do fim nao volta a tabela para o comeco)
    var lados = Array.prototype.map.call(document.querySelectorAll('.tabela'), function (t) { return t.scrollLeft; });
    var alturas = Array.prototype.map.call(document.querySelectorAll('.tabela'), function (t) { return t.scrollTop; });
    if (op.corpo && window.Tabela && window.Tabela.lembrar) { window.Tabela.lembrar(); }
    document.documentElement.classList.add('navegando');
    var pedido = op.corpo ? fetch(alvo.href, { method: 'POST', body: op.corpo, credentials: 'same-origin' }) : fetch(alvo.href, { credentials: 'same-origin' });
    pedido.then(function (r) {
      var final = new URL(r.url || alvo.href);
      if (alvo.hash && !final.hash) { final.hash = alvo.hash; }
      if (!mesmaPagina(final) || (r.headers.get('content-type') || '').indexOf('text/html') === -1) { location.href = final.href; return null; }
      return r.text().then(function (html) { return [final, html]; });
    }).then(function (res) {
      if (!res || seq !== navegacao) { return; }
      var popAberto = document.getElementById('anuncio-pop');
      if (op.manter && op.substituir && popAberto && popAberto.open) { adiado = semAncora(location.href); return; }
      var doc = new DOMParser().parseFromString(res[1], 'text/html');
      if (!doc.body || !doc.body.children.length) { location.href = res[0].href; return; }
      var manter = op.manter !== undefined ? op.manter : tela(res[0]) === tela(antes);
      if (op.historico !== false) {
        try { history.replaceState({ y: y }, ''); } catch (x) {}
        var igual = res[0].href === antes.href;
        history[op.substituir || igual ? 'replaceState' : 'pushState']({ y: 0 }, '', res[0].href);
        if ('scrollRestoration' in history) { history.scrollRestoration = 'manual'; }
      }
      trocar(doc);
      // Outra tela entra com a animacao (CSS em main); a mesma tela (filtro, ordenar) so troca os numeros
      if (manter) { document.documentElement.classList.add('fica'); }
      ultima = semAncora(location.href);
      iniciar();
      if (window.Casca) { window.Casca.ligar(); } // a lateral, o topo e o filtro da casca (casca.js) sao do corpo que acabou de trocar
      var ancora = res[0].hash && document.getElementById(res[0].hash.slice(1));
      if (op.y !== undefined) { window.scrollTo(0, op.y); } else if (ancora) { ancora.scrollIntoView(); } else { window.scrollTo(0, manter ? y : 0); }
      if (manter) {
        Array.prototype.forEach.call(document.querySelectorAll('.tabela'), function (t, i) {
          if (lados[i]) { t.scrollLeft = lados[i]; }
          if (op.corpo && alturas[i]) { t.scrollTop = alturas[i]; }
        });
      }
    }).catch(function () {
      // Erro de rede: o formulario enviado pode ter ido; recarrega a tela que estava, sem reenviar
      location.href = op.corpo ? location.href : alvo.href;
    }).then(function () {
      if (seq === navegacao) { document.documentElement.classList.remove('navegando'); }
    });
  }
  // Carregando outra pagina inteira (outro modulo da barra lateral, o lapis, Configuracoes): a
  // mesma barra do alto ate a pagina nova chegar. Voltar pelo historico (bfcache) tira a barra.
  var saindo = function () {
    document.documentElement.classList.add('navegando');
    setTimeout(function () { document.documentElement.classList.remove('navegando'); }, 15000);
  };
  window.addEventListener('pageshow', function () { document.documentElement.classList.remove('navegando'); });
  // Links da mesma pagina do painel (abas, niveis do gestor, ordenar, trilha...). Depois dos
  // ouvintes da tela (a dica do (i) num link cancela o clique).
  window.addEventListener('click', function (e) {
    if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) { return; }
    var a = e.target.closest && e.target.closest('a[href]');
    if (!a || a.target || a.hasAttribute('download')) { return; }
    var u = new URL(a.href, location.href);
    var soAncora = u.hash && u.pathname === location.pathname && u.search === location.search;
    if (a.hasAttribute('data-recarrega') || !mesmaPagina(u)) {
      if (u.origin === location.origin && !soAncora) { saindo(); }
      return;
    }
    if (u.hash && u.search === location.search) { return; } // ancora na mesma tela
    e.preventDefault();
    navegar(u.href);
  });
  // Formularios: filtros (GET) buscam a tela nova; os de acao (POST: chave, orcamento, despesa,
  // atualizar...) enviam e mostram a tela para onde o painel voltaria. Depois da confirmacao.
  window.addEventListener('submit', function (e) {
    var f = e.target;
    if (!e.defaultPrevented && f && f.tagName === 'FORM' && !f.target && f.hasAttribute('data-recarrega')) { saindo(); }
    if (e.defaultPrevented || !f || f.tagName !== 'FORM' || f.target || f.hasAttribute('data-recarrega')) { return; }
    var botao = e.submitter || null;
    var metodo = ((botao && botao.getAttribute('formmethod')) || f.getAttribute('method') || 'get').toLowerCase();
    var acao = new URL((botao && botao.getAttribute('formaction')) || f.getAttribute('action') || location.href, location.href);
    if (acao.origin !== location.origin) { return; }
    var dados = new FormData(f);
    if (botao && botao.name) { dados.append(botao.name, botao.value); }
    if (metodo === 'get') {
      if (!mesmaPagina(acao)) { return; }
      acao.search = new URLSearchParams(dados).toString();
      e.preventDefault();
      navegar(acao.href);
      return;
    }
    e.preventDefault();
    navegar(acao.href, { corpo: dados, form: f });
  });
  // Voltar e avancar: busca a tela daquele endereco e volta para a rolagem de la. So a ancora
  // mudou (ex.: #perfil): fica com o navegador.
  var semAncora = function (h) { return String(h).split('#')[0]; };
  var ultima = semAncora(location.href);
  window.addEventListener('popstate', function (e) {
    if (semAncora(location.href) === ultima) { return; }
    navegar(location.href, { historico: false, y: (e.state && e.state.y) || 0 });
  });

  iniciar();
})();
