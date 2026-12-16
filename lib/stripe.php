<?php
// Vendas da Stripe: contas configuradas, assinatura do webhook e o registro de cada venda.
//
// - Cada conta da Stripe (hoje uma; amanha, outra em outro pais) tem um apelido proprio, gravado em
//   cada venda, e o seu endereco de webhook: stripe.php?conta=<apelido>.
// - Valores ficam na moeda original, em unidades menores (centavos; iene nao tem centavo). O liquido
//   e a taxa vem do balance_transaction da Stripe, na moeda em que a conta recebe.
// - Toda venda vai para stripe_vendas. So a venda ao vivo em real e espelhada em vendas, que e o que
//   os totais em R$, o ROI e os avisos somam.
// - Reembolso e contestacao entram por pagamento em stripe_reversoes e valem para a venda chegue o
//   aviso deles antes ou depois dela.
// - Do comprador nao se guarda nada: nem nome, e-mail, telefone, documento, id de cliente ou o evento.

require_once __DIR__ . '/vendas.php';

const STRIPE_EVENTOS = [
    'checkout.session.completed',
    'checkout.session.async_payment_succeeded',
    'checkout.session.async_payment_failed',
    'invoice.paid',
    'invoice_payment.paid',
    'charge.refunded',
    'charge.dispute.created',
    'charge.dispute.updated',
    'charge.dispute.closed',
    'charge.dispute.funds_withdrawn',
    'charge.dispute.funds_reinstated',
];

// Contas salvas em Integracoes, pelo apelido (fora da pasta publica, em config.php)
function stripe_contas(): array
{
    $c = track_config()['stripe_contas'] ?? [];
    return is_array($c) ? array_filter($c, 'is_array') : [];
}

function stripe_apelido_valido(string $s): bool
{
    return (bool)preg_match('/^[a-z0-9][a-z0-9-]{0,29}$/', $s);
}

// Confere o cabecalho Stripe-Signature: HMAC-SHA256 de "t.corpo" com o segredo do endpoint,
// e horario a no maximo $tolerancia segundos de agora (contra reenvio de um aviso antigo)
function stripe_assinatura_valida(string $corpo, string $cabecalho, string $segredo, ?int $agora = null, int $tolerancia = 300): bool
{
    if ($segredo === '' || $cabecalho === '' || strlen($cabecalho) > 2000) {
        return false;
    }
    $t = null;
    $v1 = [];
    foreach (explode(',', $cabecalho) as $parte) {
        [$k, $v] = array_pad(explode('=', trim($parte), 2), 2, '');
        if ($k === 't' && preg_match('/^\d{1,12}$/', $v)) {
            $t = $v;
        } elseif ($k === 'v1' && preg_match('/^[a-f0-9]{64}$/', $v)) {
            $v1[] = $v;
        }
    }
    if ($t === null || !$v1 || abs(($agora ?? time()) - (int)$t) > $tolerancia) {
        return false;
    }
    $esperada = hash_hmac('sha256', $t . '.' . $corpo, $segredo);
    $ok = false;
    foreach ($v1 as $assinatura) {
        $ok = hash_equals($esperada, $assinatura) || $ok;
    }
    return $ok;
}

// ---------------------------------------------------------------- leitura dos objetos da Stripe
// Os avisos chegam na versao de API escolhida no endpoint: os campos que mudaram de lugar
// (invoice.subscription, price nas linhas) sao lidos nos dois formatos.

function stripe_id($v, string $prefixo): ?string
{
    if (is_array($v)) {
        $v = $v['id'] ?? null;
    }
    return is_string($v) && preg_match('/^' . $prefixo . '_[A-Za-z0-9_]{1,250}$/', $v) ? $v : null;
}

function stripe_moeda($v): ?string
{
    return is_string($v) && preg_match('/^[a-zA-Z]{3}$/', $v) ? strtoupper($v) : null;
}

function stripe_inteiro($v): ?int
{
    return is_int($v) ? $v : null;
}

function stripe_data($ts): string
{
    return is_int($ts) && $ts > 0 && $ts < 4102444800 ? gmdate('Y-m-d H:i:s', $ts) : agora_utc();
}

function stripe_visitante($ref): ?string
{
    return is_string($ref) && preg_match('/^trk_([a-f0-9]{32})$/', $ref, $m) ? $m[1] : null;
}

function stripe_negocio($metadata): ?string
{
    $n = is_array($metadata) ? ($metadata['negocio'] ?? null) : null;
    $n = is_string($n) ? strtolower(trim($n)) : '';
    return preg_match('/^[a-z0-9][a-z0-9_-]{0,39}$/', $n) ? $n : null;
}

function stripe_assinatura_da_fatura(array $inv): ?string
{
    return stripe_id($inv['subscription'] ?? null, 'sub')
        ?? stripe_id($inv['parent']['subscription_details']['subscription'] ?? null, 'sub');
}

// Negocio, preco e nome do produto a partir das linhas (da fatura ou da sessao)
function stripe_das_linhas(array $linhas, array $metadataExtra = []): array
{
    $r = ['negocio' => null, 'preco' => null, 'produto' => null];
    foreach ($linhas as $l) {
        if (!is_array($l)) {
            continue;
        }
        $preco = $l['price'] ?? null;
        $r['preco'] ??= stripe_id($preco, 'price') ?? stripe_id($l['pricing']['price_details']['price'] ?? null, 'price');
        if (is_array($preco)) {
            $produto = $preco['product'] ?? null;
            $r['negocio'] ??= stripe_negocio($preco['metadata'] ?? null) ?? (is_array($produto) ? stripe_negocio($produto['metadata'] ?? null) : null);
            if (is_array($produto)) {
                $r['produto'] ??= texto($produto['name'] ?? '', 160) ?: null;
            }
        }
    }
    foreach ($metadataExtra as $m) {
        $r['negocio'] ??= stripe_negocio($m);
    }
    return $r;
}

// ---------------------------------------------------------------- avisos (webhook)

// Trata um evento ja conferido. Devolve ['pedidos' => pedidos afetados, 'ignorado' => motivo ou null].
function stripe_tratar_evento(string $conta, array $ev): array
{
    $tipo = is_string($ev['type'] ?? null) ? $ev['type'] : '';
    $o = $ev['data']['object'] ?? null;
    if (!is_array($o) || !in_array($tipo, STRIPE_EVENTOS, true)) {
        return ['pedidos' => [], 'ignorado' => 'evento'];
    }
    $live = !empty($ev['livemode']);
    switch ($tipo) {
        case 'checkout.session.completed':
        case 'checkout.session.async_payment_succeeded':
        case 'checkout.session.async_payment_failed':
            $p = stripe_registrar_sessao($conta, $live, $o, $tipo === 'checkout.session.async_payment_failed', stripe_data($ev['created'] ?? null));
            return ['pedidos' => $p ? [$p] : [], 'ignorado' => $p ? null : 'sessao'];
        case 'invoice.paid':
            $p = stripe_registrar_fatura($conta, $live, $o);
            return ['pedidos' => $p ? [$p] : [], 'ignorado' => $p ? null : 'fatura'];
        case 'invoice_payment.paid':
            // API nova: o pagamento da fatura vem a parte. Liga o pagamento a venda da fatura.
            $fatura = stripe_id($o['invoice'] ?? null, 'in');
            $pi = stripe_id($o['payment']['payment_intent'] ?? null, 'pi');
            if (!$fatura || !$pi) {
                return ['pedidos' => [], 'ignorado' => 'fatura'];
            }
            $pedido = stripe_pedido($conta, $fatura);
            stripe_gravar(['pedido' => $pedido, 'conta' => $conta, 'livemode' => $live, 'pi' => $pi], false);
            return ['pedidos' => [$pedido]];
        case 'charge.refunded':
            $pi = stripe_id($o['payment_intent'] ?? null, 'pi') ?? stripe_id($o['id'] ?? null, 'ch');
            $valor = stripe_inteiro($o['amount_refunded'] ?? null);
            if (!$pi || $valor === null || $valor < 0) {
                return ['pedidos' => [], 'ignorado' => 'reembolso'];
            }
            return ['pedidos' => stripe_reverter($conta, $pi, $valor, null, 0)];
        default: // charge.dispute.*
            $pi = stripe_id($o['payment_intent'] ?? null, 'pi') ?? stripe_id($o['charge'] ?? null, 'ch');
            $st = is_string($o['status'] ?? null) && preg_match('/^[a-z_]{1,40}$/', $o['status']) ? $o['status'] : null;
            if (!$pi || !$st) {
                return ['pedidos' => [], 'ignorado' => 'contestacao'];
            }
            return ['pedidos' => stripe_reverter($conta, $pi, null, $st, (int)(stripe_inteiro($ev['created'] ?? null) ?? time()))];
    }
}

function stripe_pedido(string $conta, string $id): string
{
    return 'stripe:' . $conta . ':' . $id;
}

// Sessao do Checkout (link de pagamento). Pix e boleto chegam como "unpaid" e so contam
// quando vem o async_payment_succeeded.
function stripe_registrar_sessao(string $conta, bool $live, array $s, bool $falhou = false, ?string $pagaEm = null): ?string
{
    $modo = $s['mode'] ?? '';
    $sessao = stripe_id($s['id'] ?? null, 'cs');
    $valor = stripe_inteiro($s['amount_total'] ?? null);
    $moeda = stripe_moeda($s['currency'] ?? null);
    if (!$sessao || !in_array($modo, ['payment', 'subscription'], true) || $valor === null || $valor <= 0 || !$moeda) {
        return null; // sessao so de cadastro de cartao, ou teste gratis sem cobranca
    }
    $fatura = stripe_id($s['invoice'] ?? null, 'in');
    $pi = stripe_id($s['payment_intent'] ?? null, 'pi');
    if ($modo === 'subscription') {
        if (!$fatura) {
            return null; // a cobranca chega depois, no invoice.paid
        }
        $chave = $fatura;
    } else {
        $chave = $pi ?? $sessao;
    }
    $pago = !$falhou && in_array($s['payment_status'] ?? '', ['paid', 'no_payment_required'], true);
    $metodos = is_array($s['payment_method_types'] ?? null) ? array_values(array_filter($s['payment_method_types'], 'is_string')) : [];
    $linhas = stripe_das_linhas(is_array($s['line_items']['data'] ?? null) ? $s['line_items']['data'] : [], [$s['metadata'] ?? null]);
    $pedido = stripe_pedido($conta, $chave);
    stripe_gravar([
        'pedido' => $pedido, 'conta' => $conta, 'livemode' => $live,
        'tipo' => $modo === 'subscription' ? 'assinatura' : 'avulsa',
        'base' => $falhou ? 'refused' : ($pago ? 'paid' : 'waiting_payment'),
        'moeda' => $moeda, 'valor' => $valor,
        'pagamento' => count($metodos) === 1 ? texto($metodos[0], 40) : null,
        'visitante' => stripe_visitante($s['client_reference_id'] ?? null),
        'assinatura' => stripe_id($s['subscription'] ?? null, 'sub'),
        'pi' => $pi, 'sessao' => $sessao,
        'aprovada_em' => $pago ? $pagaEm : null,
        'criada_em' => stripe_data($s['created'] ?? null),
    ] + $linhas, true);
    return $pedido;
}

// Fatura paga de assinatura: a primeira cai no mesmo pedido da sessao; as seguintes sao renovacoes
function stripe_registrar_fatura(string $conta, bool $live, array $inv): ?string
{
    $id = stripe_id($inv['id'] ?? null, 'in');
    $sub = stripe_assinatura_da_fatura($inv);
    $valor = stripe_inteiro($inv['amount_paid'] ?? null);
    $moeda = stripe_moeda($inv['currency'] ?? null);
    if (!$id || !$sub || $valor === null || $valor <= 0 || !$moeda) {
        return null; // fatura avulsa (a venda ja vem pela sessao) ou de valor zero (teste gratis)
    }
    $motivo = $inv['billing_reason'] ?? '';
    $linhas = stripe_das_linhas(is_array($inv['lines']['data'] ?? null) ? $inv['lines']['data'] : [], [
        $inv['subscription_details']['metadata'] ?? null,
        $inv['parent']['subscription_details']['metadata'] ?? null,
        $inv['metadata'] ?? null,
    ]);
    $pedido = stripe_pedido($conta, $id);
    stripe_gravar([
        'pedido' => $pedido, 'conta' => $conta, 'livemode' => $live,
        'tipo' => $motivo === 'subscription_create' ? 'assinatura' : 'renovacao',
        'base' => 'paid', 'moeda' => $moeda, 'valor' => $valor,
        'assinatura' => $sub,
        'pi' => stripe_id($inv['payment_intent'] ?? null, 'pi'),
        'aprovada_em' => isset($inv['status_transitions']['paid_at']) ? stripe_data($inv['status_transitions']['paid_at']) : null,
        'criada_em' => stripe_data($inv['status_transitions']['paid_at'] ?? ($inv['created'] ?? null)),
    ] + $linhas, true);
    return $pedido;
}

// Reembolso (valor acumulado, so cresce) ou contestacao (vale o aviso mais novo). Devolve os pedidos afetados.
function stripe_reverter(string $conta, string $pi, ?int $reembolsado, ?string $disputa, int $disputaEm): array
{
    $db = track_db();
    $db->prepare('INSERT INTO stripe_reversoes (conta, pi, reembolsado, disputa, disputa_em) VALUES (?, ?, ?, ?, ?)
                  ON CONFLICT (conta, pi) DO UPDATE SET
                      reembolsado = MAX(stripe_reversoes.reembolsado, excluded.reembolsado),
                      disputa = CASE WHEN excluded.disputa IS NOT NULL AND excluded.disputa_em >= stripe_reversoes.disputa_em THEN excluded.disputa ELSE stripe_reversoes.disputa END,
                      disputa_em = MAX(stripe_reversoes.disputa_em, excluded.disputa_em)')
        ->execute([$conta, $pi, $reembolsado ?? 0, $disputa, $disputaEm]);
    $st = $db->prepare('SELECT pedido FROM stripe_vendas WHERE conta = ? AND pi = ?');
    $st->execute([$conta, $pi]);
    $pedidos = $st->fetchAll(PDO::FETCH_COLUMN);
    foreach ($pedidos as $p) {
        stripe_recalcular($p);
    }
    return $pedidos;
}

// Grava ou completa uma venda. $dados traz o que se sabe agora; o que veio antes e nao veio
// agora fica. "paid" nunca volta atras por um aviso atrasado.
function stripe_gravar(array $dados, bool $temVenda): void
{
    $db = track_db();
    $agora = agora_utc();
    $c = fn(string $k) => $dados[$k] ?? null;
    // Os ids da Stripe sao unicos: pagamento ja guardado por outro apelido (duas chaves da mesma
    // conta) nao entra de novo
    $st = $db->prepare("SELECT 1 FROM stripe_vendas WHERE conta <> ? AND (substr(pedido, length(conta) + 9) = ? OR pi = ?) LIMIT 1");
    $st->execute([$dados['conta'], substr($dados['pedido'], strlen('stripe:' . $dados['conta'] . ':')), $c('pi')]);
    if ($st->fetchColumn()) {
        return;
    }
    $db->prepare("INSERT INTO stripe_vendas (pedido, conta, livemode, tipo, base, status, moeda, valor, produto, negocio, preco, pagamento, visitante, assinatura, pi, sessao, criada_em, aprovada_em, atualizada_em)
                  VALUES (:pedido, :conta, :livemode, :tipo, :base, :base, :moeda, :valor, :produto, :negocio, :preco, :pagamento, :visitante, :assinatura, :pi, :sessao, :criada, :aprovada, :agora)
                  ON CONFLICT (pedido) DO UPDATE SET
                      tipo = CASE WHEN excluded.valor > 0 THEN excluded.tipo ELSE stripe_vendas.tipo END,
                      base = CASE WHEN excluded.valor = 0 OR stripe_vendas.base = 'paid' THEN stripe_vendas.base
                                  WHEN excluded.base = 'waiting_payment' AND stripe_vendas.base = 'refused' THEN stripe_vendas.base
                                  ELSE excluded.base END,
                      moeda = CASE WHEN excluded.valor > 0 THEN excluded.moeda ELSE stripe_vendas.moeda END,
                      valor = CASE WHEN excluded.valor > 0 THEN excluded.valor ELSE stripe_vendas.valor END,
                      produto = COALESCE(excluded.produto, stripe_vendas.produto),
                      negocio = COALESCE(excluded.negocio, stripe_vendas.negocio),
                      preco = COALESCE(excluded.preco, stripe_vendas.preco),
                      pagamento = COALESCE(excluded.pagamento, stripe_vendas.pagamento),
                      visitante = COALESCE(stripe_vendas.visitante, excluded.visitante),
                      assinatura = COALESCE(stripe_vendas.assinatura, excluded.assinatura),
                      pi = COALESCE(excluded.pi, stripe_vendas.pi),
                      sessao = COALESCE(stripe_vendas.sessao, excluded.sessao),
                      criada_em = CASE WHEN stripe_vendas.valor = 0 THEN excluded.criada_em ELSE MIN(stripe_vendas.criada_em, excluded.criada_em) END,
                      aprovada_em = COALESCE(stripe_vendas.aprovada_em, excluded.aprovada_em),
                      atualizada_em = excluded.atualizada_em")
        ->execute([
            ':pedido' => $dados['pedido'], ':conta' => $dados['conta'], ':livemode' => $dados['livemode'] ? 1 : 0,
            // Sem venda ainda (so o pagamento da fatura chegou): linha vazia, de valor 0, que o aviso da venda completa
            ':tipo' => $temVenda ? $dados['tipo'] : 'pendente', ':base' => $temVenda ? $dados['base'] : 'waiting_payment',
            ':moeda' => $temVenda ? $dados['moeda'] : 'XXX', ':valor' => $temVenda ? $dados['valor'] : 0,
            ':produto' => $c('produto'), ':negocio' => $c('negocio'), ':preco' => $c('preco'), ':pagamento' => $c('pagamento'),
            ':visitante' => $c('visitante'), ':assinatura' => $c('assinatura'), ':pi' => $c('pi'), ':sessao' => $c('sessao'),
            ':criada' => $c('criada_em') ?? $agora, ':aprovada' => $c('aprovada_em'), ':agora' => $agora,
        ]);
    stripe_recalcular($dados['pedido']);
}

// Situacao final: o que a venda era, mais reembolso e contestacao. Atualiza tambem o espelho em vendas.
function stripe_recalcular(string $pedido): void
{
    $db = track_db();
    $st = $db->prepare('SELECT * FROM stripe_vendas WHERE pedido = ?');
    $st->execute([$pedido]);
    $v = $st->fetch(PDO::FETCH_ASSOC);
    if (!$v) {
        return;
    }
    // Renovacao (e fatura que chegou antes da sessao): herda visitante e negocio da assinatura
    if ($v['assinatura'] && (!$v['visitante'] || !$v['negocio'])) {
        $st = $db->prepare('SELECT MAX(visitante) AS visitante, MAX(negocio) AS negocio FROM stripe_vendas WHERE conta = ? AND assinatura = ?');
        $st->execute([$v['conta'], $v['assinatura']]);
        $irma = $st->fetch(PDO::FETCH_ASSOC);
        $v['visitante'] = $v['visitante'] ?: $irma['visitante'];
        $v['negocio'] = $v['negocio'] ?: $irma['negocio'];
    }
    $rev = ['reembolsado' => 0, 'disputa' => null];
    if ($v['pi']) {
        $st = $db->prepare('SELECT reembolsado, disputa FROM stripe_reversoes WHERE conta = ? AND pi = ?');
        $st->execute([$v['conta'], $v['pi']]);
        $rev = $st->fetch(PDO::FETCH_ASSOC) ?: $rev;
    }
    $status = $v['base'];
    $reembolsado = min((int)$rev['reembolsado'], (int)$v['valor']);
    if ($status === 'paid') {
        $d = (string)$rev['disputa'];
        if ($d !== '' && $d !== 'won' && !str_starts_with($d, 'warning_') && $d !== 'prevented') {
            $status = 'chargedback';
        } elseif ($v['valor'] > 0 && $reembolsado >= (int)$v['valor']) {
            $status = 'refunded';
        }
    }
    $aprovada = $v['aprovada_em'] ?: ($v['base'] === 'paid' ? $v['criada_em'] : null);
    $db->prepare('UPDATE stripe_vendas SET status = ?, reembolsado = ?, aprovada_em = ?, visitante = ?, negocio = ? WHERE pedido = ?')
        ->execute([$status, $reembolsado, $aprovada, $v['visitante'], $v['negocio'], $pedido]);
    $v = ['status' => $status, 'reembolsado' => $reembolsado, 'aprovada_em' => $aprovada] + $v;
    stripe_espelhar($db, $v);
}

// Venda ao vivo em real: a mesma linha em vendas, com as etiquetas do clique do visitante no checkout
function stripe_espelhar(PDO $db, array $v): void
{
    if (!$v['livemode'] || $v['moeda'] !== 'BRL' || $v['valor'] <= 0) {
        return;
    }
    $utm = array_fill_keys(['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'], null);
    if ($v['visitante']) {
        $st = $db->prepare("SELECT utm_source, utm_medium, utm_campaign, utm_content, utm_term FROM eventos
                            WHERE visitante = ? AND nome = 'CliqueCheckout' AND em <= datetime(?, '+10 minutes') ORDER BY em DESC LIMIT 1");
        $st->execute([$v['visitante'], $v['aprovada_em'] ?: $v['criada_em']]);
        $utm = $st->fetch(PDO::FETCH_ASSOC) ?: $utm;
    }
    $liquido = null;
    if ($v['bt_moeda'] === 'BRL' && $v['bt_liquido'] !== null) {
        $liquido = (int)$v['bt_liquido'] - (int)$v['reembolsado'];
    } elseif ($v['reembolsado'] > 0) {
        $liquido = (int)$v['valor'] - (int)$v['reembolsado'];
    }
    $produto = $v['produto'] ?: ($v['negocio'] ? 'Stripe · ' . $v['negocio'] : 'Stripe');
    $db->prepare("INSERT INTO vendas (pedido, evento, status, produto, valor, pagamento, recebida_em, atualizada_em, visitante,
                                      utm_source, utm_medium, utm_campaign, utm_content, utm_term, referencia, tipo, fonte, aprovada_em, valor_liquido, moeda, negocio, conta)
                  VALUES (?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'stripe', ?, ?, 'BRL', ?, ?)
                  ON CONFLICT (pedido) DO UPDATE SET
                      status = excluded.status, produto = excluded.produto, valor = excluded.valor,
                      pagamento = COALESCE(NULLIF(excluded.pagamento, ''), vendas.pagamento),
                      atualizada_em = excluded.atualizada_em,
                      visitante = COALESCE(vendas.visitante, excluded.visitante),
                      utm_source = COALESCE(vendas.utm_source, excluded.utm_source),
                      utm_medium = COALESCE(vendas.utm_medium, excluded.utm_medium),
                      utm_campaign = COALESCE(vendas.utm_campaign, excluded.utm_campaign),
                      utm_content = COALESCE(vendas.utm_content, excluded.utm_content),
                      utm_term = COALESCE(vendas.utm_term, excluded.utm_term),
                      tipo = excluded.tipo, aprovada_em = COALESCE(vendas.aprovada_em, excluded.aprovada_em),
                      valor_liquido = excluded.valor_liquido, negocio = excluded.negocio")
        ->execute([$v['pedido'], $v['status'], $produto, (int)$v['valor'], (string)$v['pagamento'], $v['criada_em'], agora_utc(), $v['visitante'],
            $utm['utm_source'], $utm['utm_medium'], $utm['utm_campaign'], $utm['utm_content'], $utm['utm_term'],
            substr((string)strrchr($v['pedido'], ':'), 1), $v['tipo'], $v['aprovada_em'], $liquido, $v['negocio'], $v['conta']]);
}

// ---------------------------------------------------------------- moedas

// Moedas sem centavos e com tres casas, na Stripe (https://docs.stripe.com/currencies)
function stripe_casas(string $moeda): int
{
    if (in_array($moeda, ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'], true)) {
        return 0;
    }
    return in_array($moeda, ['BHD', 'JOD', 'KWD', 'OMR', 'TND'], true) ? 3 : 2;
}

function stripe_dinheiro(int $valor, string $moeda): string
{
    $simbolo = ['BRL' => 'R$', 'USD' => 'US$', 'EUR' => '€', 'GBP' => '£'][$moeda] ?? $moeda;
    $casas = stripe_casas($moeda);
    return $simbolo . ' ' . number_format($valor / (10 ** $casas), $casas, ',', '.');
}
