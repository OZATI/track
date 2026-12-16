/*
 * Painel de rastreio (OZATI/track): manda os eventos da pagina para o painel e liga a
 * venda da Kiwify ou da Stripe ao visitante.
 *
 * Cada site tem um modo, escolhido no painel (Configuracoes > Cookies e aceite):
 * - "Espera o Aceitar" (todo site novo): nada e medido antes do aceite (LGPD). Sem ele o t.js
 *   nao grava nem le identificador no navegador e nao mexe nos links.
 * - "Mede sem esperar" (os sites que ja estavam cadastrados quando o aviso chegou): mede como
 *   antes, ate a pagina avisar uma recusa.
 * Enquanto a pagina nao deu sinal, o t.js pergunta o modo ao painel (um pedido sem pagina, sem
 * identificador e sem cookie). Num site que espera o Aceitar, ponha data-exige-aceite na tag
 * <script> e nem essa pergunta sai.
 *
 * A pagina e quem pergunta e guarda a escolha; o t.js so obedece ao sinal, que ela da em toda
 * visita:
 *   window.trkConsent = true;   // aceitou     (false = recusou; sem a variavel = nao respondeu)
 *   document.dispatchEvent(new CustomEvent('trk:consentimento', { detail: true }));
 * A variavel vale para quando o t.js ainda vai carregar; o evento, para quando ja carregou
 * (na duvida, a pagina manda os dois). So o valor true libera. false, na recusa ou na
 * retirada do aceite, apaga o identificador (navegador e cookie) e o sck dos links, e para a
 * medicao nas outras abas abertas do site. O cookie e httponly (so o servidor apaga, e ele pode
 * existir com o localStorage vazio): a recusa dada pelo evento sempre manda o pedido de apagar.
 *
 * Uso, no fim do <body>, DEPOIS do script de atribuicao da pagina:
 *   <script src="https://track.SEU-DOMINIO/t.js" defer></script>
 *
 * - Depois do aceite: PageView; CliqueCheckout, WhatsApp e Botao nos cliques (todos, e um log).
 *   Link da pagina da bio (data-bio="<nome do link>"): BioClique, alem do WhatsApp se for.
 *   O que aconteceu antes do aceite e descartado. Na fila trkQueue, so vai o item que a pagina
 *   carimbou ja com o aceite dado: trkQueue.push({ evento: 'VSL_Play', aceito: window.trkConsent === true }).
 * - Elemento com data-trk-secao="nome": Secao, uma vez por carregamento, quando a pessoa rola ate ele.
 * - Poe sck=trk_<visitante> no link do checkout: a Kiwify devolve o sck na venda, e o
 *   painel liga a compra a quem clicou. A pagina precisa ter o script da UTMify com
 *   data-utmify-prevent-xcod-sck, para a UTMify nao sobrescrever o sck. sck que ja vem
 *   preenchido por outro (parceiro, afiliado) nao e trocado.
 * - Nos links buy.stripe.com, o mesmo em client_reference_id, que a Stripe devolve na venda.
 * - Nao manda nada para Meta, Google ou UTMify. So para o painel.
 */
(function () {
  'use strict';

  var script = document.currentScript;
  if (!script || !window.fetch) return;
  // Pasta do painel (funciona na raiz, track.dominio/t.js, ou em subpasta, admin.dominio/utm/t.js)
  var PAINEL = new URL('.', script.src).href.replace(/\/$/, '');
  var CHAVE = 'trk_vid';
  var vid = null;
  var RECUSA = 'trk_recusa'; // a pessoa recusou: o site que mede sem esperar nao recomeca
  var aceitou = false; // so o true da pagina muda isto
  var livre = false; // o painel disse que este site mede sem esperar, e nao houve recusa
  var fila = null; // o que aconteceu enquanto o painel nao respondeu o modo
  var geracao = 0; // muda quando a medicao para: resposta de antes nao grava nada

  function medindo() { return aceitou || livre; }
  function recusado() {
    try { return !!localStorage.getItem(RECUSA); } catch (e) { return false; }
  }

  function guardado() {
    try { return localStorage.getItem(CHAVE); } catch (e) { return null; }
  }

  // Etiquetas de um endereco (padrao: a pagina). No clique do checkout, as do LINK da
  // Kiwify: e o que a pagina de fato mandou, e o painel compara com o que a Kiwify gravou.
  function etiquetas(endereco) {
    var q, o = {};
    try { q = new URL(endereco || location.href).searchParams; } catch (e) { return o; }
    ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'].forEach(function (k) {
      var v = q.get(k);
      if (v) o[k] = v;
    });
    return o;
  }

  function ehCheckout(a) {
    if (a.classList.contains('js-checkout')) return true;
    // Pelo dominio inteiro: o endereco de outro site pode conter o nome do checkout
    try {
      var h = new URL(a.href).hostname;
      return h === 'pay.kiwify.com.br' || h === 'buy.stripe.com';
    } catch (e) { return false; }
  }
  // Parametro do identificador: o link de pagamento da Stripe devolve client_reference_id; a Kiwify, sck
  function parametro(u) {
    return u.hostname === 'buy.stripe.com' ? 'client_reference_id' : 'sck';
  }
  function checkouts(fazer) {
    Array.prototype.forEach.call(document.querySelectorAll('a'), function (a) { if (ehCheckout(a)) fazer(a); });
  }

  // O identificador vai no link do checkout (sck na Kiwify, client_reference_id na Stripe), e so
  // em campo vazio ou ja nosso: sck de parceiro fica. Roda depois do script de atribuicao
  // da pagina (que remonta o link no clique), por isso escuta no document.
  function marcar(a) {
    if (!medindo() || !vid) return;
    try {
      var u = new URL(a.href), p = parametro(u), atual = u.searchParams.get(p);
      // A Stripe e coisa nova: so com o Aceitar, mesmo no site que mede sem esperar
      if (p === 'client_reference_id' && !aceitou) return;
      if (atual && atual.indexOf('trk_') !== 0) return;
      u.searchParams.set(p, 'trk_' + vid);
      a.href = u.toString();
    } catch (e) {}
  }
  // Na retirada do aceite: tira so o que o painel pos
  function desmarcar(a) {
    try {
      var u = new URL(a.href), p = parametro(u);
      if ((u.searchParams.get(p) || '').indexOf('trk_') !== 0) return;
      u.searchParams.delete(p);
      a.href = u.toString();
    } catch (e) {}
  }

  function postar(dados, semCookie) {
    return fetch(PAINEL + '/coletar.php', {
      method: 'POST',
      body: JSON.stringify(dados),
      credentials: semCookie ? 'omit' : 'include',
      keepalive: true,
      headers: { 'Content-Type': 'text/plain' }
    });
  }

  function apagarCookie() {
    try { postar({ consentimento: false }).catch(function () {}); } catch (e) {}
  }

  function enviar(evento, detalhe, endereco) {
    if (fila) { if (fila.length < 50) fila.push([evento, detalhe, endereco]); return; }
    if (!medindo()) return;
    var minha = geracao;
    var dados = {
      evento: evento,
      detalhe: detalhe || '',
      url: location.href.split('#')[0],
      referrer: document.referrer,
      utms: etiquetas(endereco),
      vid: vid
    };
    if (aceitou) dados.consentimento = true;
    try {
      postar(dados).then(function (r) { return r.ok ? r.json() : null; })
        .then(function (d) {
          if (!d || !d.vid) return;
          // A recusa veio com o pedido no ar: a resposta acabou de regravar o cookie
          if (!medindo()) { apagarCookie(); return; }
          if (minha === geracao) {
            vid = d.vid;
            try { localStorage.setItem(CHAVE, vid); } catch (e) {}
            checkouts(marcar);
          }
        })
        .catch(function () {});
    } catch (e) {}
  }

  // Rolagem: cada elemento com data-trk-secao="nome" avisa uma vez por carregamento da pagina,
  // quando chega aos 60% de cima da tela. So observa depois do aceite.
  var observador = null;
  var vistas = {};
  function observar() {
    if (observador || !window.IntersectionObserver) return;
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', function () { if (aceitou) observar(); });
      return;
    }
    var secoes = document.querySelectorAll('[data-trk-secao]');
    if (!secoes.length) return;
    observador = new window.IntersectionObserver(function (itens) {
      itens.forEach(function (i) {
        if (!i.isIntersecting || !aceitou) return;
        var nome = (i.target.getAttribute('data-trk-secao') || '').trim().slice(0, 60);
        if (!nome || Object.prototype.hasOwnProperty.call(vistas, nome)) return;
        vistas[nome] = true;
        enviar('Secao', nome);
      });
    }, { rootMargin: '0px 0px -40% 0px' });
    Array.prototype.forEach.call(secoes, function (s) { observador.observe(s); });
  }
  function pararDeObservar() {
    if (observador) observador.disconnect();
    observador = null;
  }

  // Para de medir nesta aba, sem pedir nada ao servidor
  function parar() {
    geracao++;
    aceitou = false;
    livre = false;
    fila = null;
    vid = null;
    pararDeObservar();
    checkouts(desmarcar);
  }

  function consentir(sinal, peloEvento) {
    if (sinal === true) {
      if (aceitou) return;
      var jaMedia = livre;
      aceitou = true;
      livre = false;
      // O que esperava a resposta do modo veio antes do aceite: descartado
      fila = null;
      try { localStorage.removeItem(RECUSA); } catch (e) {}
      if (jaMedia) { checkouts(marcar); observar(); return; }
      geracao++;
      vid = guardado();
      enviar('PageView');
      checkouts(marcar);
      observar();
    } else if (sinal === false) {
      var tinha = medindo() || vid || guardado();
      parar();
      try { localStorage.setItem(RECUSA, '1'); } catch (e) {}
      // Grava vazio antes de remover: assim as outras abas recebem o evento storage
      // mesmo quando o identificador ainda nao tinha sido guardado
      try { localStorage.setItem(CHAVE, ''); } catch (e) {}
      try { localStorage.removeItem(CHAVE); } catch (e) {}
      if (peloEvento || tinha) apagarCookie();
    }
  }

  // Sem sinal da pagina: pergunta o modo. So o "livre: true" do painel liga a medicao
  function perguntar() {
    if (script.hasAttribute && script.hasAttribute('data-exige-aceite')) return;
    if (recusado()) return;
    fila = [['PageView']];
    var minha = geracao;
    var responder = function (d) {
      if (minha !== geracao || aceitou) return;
      var espera = fila || [];
      fila = null;
      if (!d || d.livre !== true || window.trkConsent === false || recusado()) return;
      livre = true;
      vid = guardado();
      espera.forEach(function (x) { enviar(x[0], x[1], x[2]); });
      checkouts(marcar);
    };
    try {
      postar({ modo: true }, true)
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(responder, function () { responder(null); });
    } catch (e) { responder(null); }
  }

  function alvo(e) {
    return e.target && e.target.closest ? e.target.closest('a, button') : null;
  }

  document.addEventListener('pointerdown', function (e) {
    var a = alvo(e);
    if (a && a.tagName === 'A' && ehCheckout(a)) marcar(a);
  });

  document.addEventListener('click', function (e) {
    var a = alvo(e);
    if (!a || !(medindo() || fila)) return;
    var href = a.getAttribute('href') || '';
    var texto = (a.textContent || '').replace(/\s+/g, ' ').trim().slice(0, 80);
    if (a.hasAttribute('data-bio')) enviar('BioClique', a.getAttribute('data-bio'));
    if (a.tagName === 'A' && ehCheckout(a)) {
      marcar(a);
      enviar('CliqueCheckout', texto, a.href);
    } else if (/wa\.me|api\.whatsapp\.com|whatsapp:/i.test(href)) {
      enviar('WhatsApp', texto);
    } else if (a.hasAttribute('data-botao')) {
      enviar('Botao', a.getAttribute('data-botao'));
    }
  });

  document.addEventListener('trk:consentimento', function (e) { consentir(e.detail, true); });
  if (window.addEventListener) {
    // Recusa dada em outra aba do site
    window.addEventListener('storage', function (e) {
      if ((medindo() || fila) && (e.key === null || (e.key === CHAVE && !e.newValue) || (e.key === RECUSA && e.newValue))) parar();
    });
    // Voltar/Avancar traz a pagina da memoria, como estava antes de uma recusa
    window.addEventListener('pageshow', function (e) {
      if (e.persisted && medindo() && (window.trkConsent === false || recusado() || (aceitou && !guardado()))) parar();
    });
  }
  consentir(window.trkConsent);
  if (window.trkConsent !== true && window.trkConsent !== false) perguntar();

  // Permite que scripts do site enviem eventos customizados para o painel (ex.: VSL_Play, VSL_50)
  window.trk = function (evento, detalhe, endereco) {
    enviar(evento, detalhe, endereco);
  };
  if (window.trkQueue && Array.isArray(window.trkQueue)) {
    while (window.trkQueue.length) {
      var item = window.trkQueue.shift();
      // Carimbado com o aceite vai sempre; sem carimbo, so espera a resposta do modo
      if (item && (item.aceito === true || fila || livre)) enviar(item.evento, item.detalhe, item.endereco);
    }
  }
})();
