// Confere o t.js sem navegador: nada antes do aceite, e limpeza na recusa.
// Uso: node tests/consentimento.js
'use strict';
const fs = require('fs');
const vm = require('vm');
const assert = require('assert');
const codigo = fs.readFileSync(__dirname + '/../t.js', 'utf8');
const VID = 'a'.repeat(32);

function pagina(antes = {}) {
  const guarda = new Map(Object.entries(antes.localStorage || {}));
  const pedidos = [], leituras = [], ouvintes = {};
  const link = { tagName: 'A', textContent: 'Comprar', href: antes.href || 'https://pay.kiwify.com.br/x?sck=' + (antes.sck || ''),
    classList: { contains: () => false }, hasAttribute: () => false,
    getAttribute() { return this.href; }, closest() { return this; } };
  const document = {
    currentScript: { src: 'https://track.exemplo.com.br/t.js' }, referrer: '',
    querySelectorAll: (s) => (s === '[data-trk-secao]' ? antes.secoes || [] : [link]),
    addEventListener: (tipo, f) => (ouvintes[tipo] = ouvintes[tipo] || []).push(f),
  };
  const window = Object.assign({ fetch: true,
    addEventListener: (tipo, f) => (ouvintes[tipo] = ouvintes[tipo] || []).push(f) }, antes.window || {});
  vm.runInNewContext(codigo, {
    window, document, URL, location: { href: 'https://exemplo.com.br/oferta/?utm_source=x' },
    localStorage: {
      getItem: (k) => { leituras.push(k); return guarda.has(k) ? guarda.get(k) : null; },
      setItem: (k, v) => guarda.set(k, v), removeItem: (k) => guarda.delete(k),
    },
    fetch: (url, op) => {
      pedidos.push(JSON.parse(op.body));
      return Promise.resolve({ ok: true, json: () => Promise.resolve({ ok: true, vid: VID }) });
    },
  });
  const disparar = (tipo, ev) => (ouvintes[tipo] || []).forEach((f) => f(ev));
  return {
    window, guarda, pedidos, leituras, link, disparar,
    clicar: () => { disparar('pointerdown', { target: link }); disparar('click', { target: link }); },
    sinal: (v) => disparar('trk:consentimento', { detail: v }),
  };
}
const espera = () => new Promise((r) => setTimeout(r, 0));
const nomes = (p) => p.pedidos.map((d) => d.evento || 'consentimento:' + d.consentimento);

(async () => {
  // Sem resposta: nem pedido, nem identificador (lido ou gravado), nem sck
  let p = pagina({ window: { trkQueue: [{ evento: 'Secao', detalhe: 'preco' }] } });
  p.clicar();
  p.window.trk('VSL_Play');
  await espera();
  assert.deepStrictEqual([p.pedidos.length, p.leituras.length, p.guarda.size], [0, 0, 0]);
  assert.strictEqual(p.link.href, 'https://pay.kiwify.com.br/x?sck=');
  for (const v of ['true', 1, {}, null]) p.sinal(v);
  assert.strictEqual(p.pedidos.length, 0);

  // Aceite depois: so o PageView (o que veio antes e descartado), e ai os cliques
  p.sinal(true);
  p.sinal(true);
  await espera();
  assert.deepStrictEqual(nomes(p), ['PageView']);
  assert.strictEqual(p.pedidos[0].consentimento, true);
  assert.strictEqual(p.guarda.get('trk_vid'), VID);
  assert.ok(p.link.href.endsWith('sck=trk_' + VID));
  p.clicar();
  assert.deepStrictEqual(nomes(p), ['PageView', 'CliqueCheckout']);

  // Retirada: apaga identificador e sck, avisa o servidor uma vez e para de medir
  await espera();
  p.sinal(false);
  p.clicar();
  p.window.trk('VSL_50');
  await espera();
  assert.deepStrictEqual(nomes(p), ['PageView', 'CliqueCheckout', 'consentimento:false']);
  assert.strictEqual(p.guarda.size, 0);
  assert.ok(!p.link.href.includes('trk_'));

  // Fila da pagina: so o que foi carimbado com o aceite; o que entrou antes dele nao vai
  p = pagina({ window: { trkConsent: true, trkQueue: [{ evento: 'VSL_Play', aceito: false }, { evento: 'WhatsApp' },
    { evento: 'Secao', detalhe: 'preco', aceito: true }] } });
  await espera();
  assert.deepStrictEqual(nomes(p), ['PageView', 'Secao']);

  // Aceite retirado com o pedido ainda no ar: a resposta nao regrava o identificador
  p = pagina({ window: { trkConsent: true } });
  p.sinal(false);
  await espera();
  await espera();
  assert.strictEqual(p.guarda.size, 0);
  // e, como a resposta regravou o cookie, o pedido de apagar sai de novo
  assert.deepStrictEqual(nomes(p), ['PageView', 'consentimento:false', 'consentimento:false']);

  // Recusa pelo aviso com o localStorage vazio: o cookie pode estar vivo, o pedido sai
  p = pagina();
  p.sinal(false);
  assert.deepStrictEqual(nomes(p), ['consentimento:false']);

  // Recusa em outra aba (chave removida ou esvaziada): esta para de enviar e tira o sck
  for (const ev of [{ key: 'trk_vid', newValue: null }, { key: 'trk_vid', newValue: '' }, { key: null }]) {
    p = pagina({ window: { trkConsent: true } });
    await espera();
    assert.ok(p.link.href.includes('trk_'));
    p.disparar('storage', ev);
    p.clicar();
    p.window.trk('VSL_50');
    assert.deepStrictEqual(nomes(p), ['PageView']);
    assert.ok(!p.link.href.includes('trk_'));
  }
  // Chave de outro assunto, ou identificador gravado por outra aba: segue medindo
  p = pagina({ window: { trkConsent: true } });
  await espera();
  p.disparar('storage', { key: 'outra', newValue: null });
  p.disparar('storage', { key: 'trk_vid', newValue: VID });
  p.window.trk('VSL_50');
  assert.deepStrictEqual(nomes(p), ['PageView', 'VSL_50']);

  // Voltar do navegador: pagina restaurada depois de uma recusa nao envia mais
  p = pagina({ window: { trkConsent: true } });
  await espera();
  p.disparar('pageshow', { persisted: true });
  p.window.trk('VSL_25');
  await espera();
  p.guarda.clear();
  p.disparar('pageshow', { persisted: true });
  p.window.trk('VSL_50');
  assert.deepStrictEqual(nomes(p), ['PageView', 'VSL_25']);

  // Quem so recusou nao gera pedido nenhum; um sck que nao e do painel fica
  p = pagina({ window: { trkConsent: false }, sck: 'outro' });
  assert.strictEqual(p.pedidos.length, 0);
  assert.ok(p.link.href.endsWith('sck=outro'));

  // Rolagem (data-trk-secao): nao observa antes do aceite, avisa uma vez por secao e para na retirada
  const obs = [];
  class Observador {
    constructor(f) { this.f = f; this.ligado = true; obs.push(this); }
    observe() {}
    disconnect() { this.ligado = false; }
  }
  const secao = { getAttribute: () => 'preco' };
  const semNome = { getAttribute: () => '  ' };
  p = pagina({ window: { IntersectionObserver: Observador }, secoes: [secao, semNome] });
  assert.strictEqual(obs.length, 0);
  p.sinal(true);
  assert.strictEqual(obs.length, 1);
  obs[0].f([{ isIntersecting: false, target: secao }, { isIntersecting: true, target: semNome }]);
  assert.deepStrictEqual(nomes(p), ['PageView']);
  obs[0].f([{ isIntersecting: true, target: secao }]);
  obs[0].f([{ isIntersecting: true, target: secao }]);
  assert.deepStrictEqual(nomes(p), ['PageView', 'Secao']);
  assert.strictEqual(p.pedidos[1].detalhe, 'preco');
  await espera();
  p.sinal(false);
  assert.strictEqual(obs[0].ligado, false);
  obs[0].f([{ isIntersecting: true, target: { getAttribute: () => 'faq' } }]);
  await espera();
  assert.deepStrictEqual(nomes(p), ['PageView', 'Secao', 'consentimento:false']);

  // Link de pagamento da Stripe: client_reference_id so depois do aceite, e sai na retirada
  const STRIPE = 'https://buy.stripe.com/test_abc?prefilled_promo_code=X';
  p = pagina({ href: STRIPE });
  p.clicar();
  assert.strictEqual(p.link.href, STRIPE);
  p.sinal(true);
  await espera();
  assert.strictEqual(p.link.href, STRIPE + '&client_reference_id=trk_' + VID);
  p.clicar();
  assert.deepStrictEqual(nomes(p), ['PageView', 'CliqueCheckout']);
  p.sinal(false);
  assert.strictEqual(p.link.href, STRIPE);

  // Endereco de outro site que so contem o nome do checkout nao recebe o identificador
  for (const href of ['https://outro-site.example/pagina?ref=buy.stripe.com', 'https://buy.stripe.com.outro-site.example/pagar',
    'https://outro-site.example/?u=pay.kiwify.com.br', 'https://pay.kiwify.com.br.outro-site.example/x']) {
    p = pagina({ href, window: { trkConsent: true } });
    await espera();
    p.clicar();
    assert.strictEqual(p.link.href, href, href);
  }

  // client_reference_id ou sck que outro pos nao e trocado nem apagado
  for (const href of ['https://buy.stripe.com/x?client_reference_id=parceiro7', 'https://pay.kiwify.com.br/x?sck=parceiro7']) {
    p = pagina({ href, window: { trkConsent: true } });
    await espera();
    p.clicar();
    assert.strictEqual(p.link.href, href);
    p.sinal(false);
    assert.strictEqual(p.link.href, href);
  }

  console.log('consentimento.js: ok');
})().catch((e) => { console.error(e); process.exit(1); });
