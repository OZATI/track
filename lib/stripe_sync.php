<?php
// Leitura da Stripe com a chave restrita (rk_..., so leitura) de cada conta: historico de vendas,
// taxa e liquido (balance_transaction), reembolsos, contestacoes, negocio e nome do produto.
// So faz GET. A versao da API vai fixa no pedido, para os campos virem sempre no mesmo lugar.

require_once __DIR__ . '/stripe.php';

const STRIPE_API_VERSAO = '2024-06-20';
const STRIPE_PAGINAS_POR_BUSCA = 10;

// Em teste, TRACK_STRIPE_API aponta para um servidor falso local
function stripe_api_base(): string
{
    return rtrim(getenv('TRACK_STRIPE_API') ?: 'https://api.stripe.com', '/');
}

// Chave restrita. A secreta (sk_) mexe na conta inteira e nao e aceita.
function stripe_chave_valida(string $rk): bool
{
    return (bool)preg_match('/^rk_(live|test)_[A-Za-z0-9]{10,250}$/', $rk);
}

function stripe_segredo_valido(string $whsec): bool
{
    return (bool)preg_match('/^whsec_[A-Za-z0-9+\/=]{10,250}$/', $whsec);
}

// GET na API. Devolve o JSON, ou lanca RuntimeException com uma mensagem para a tela (sem a chave).
function stripe_api_get(string $rk, string $caminho, array $parametros = []): array
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('O PHP deste servidor está sem a extensão curl.');
    }
    $ch = curl_init(stripe_api_base() . '/v1/' . $caminho . ($parametros ? '?' . http_build_query($parametros) : ''));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $rk, 'Stripe-Version: ' . STRIPE_API_VERSAO],
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
    ]);
    $resposta = curl_exec($ch);
    $status = $resposta === false ? 0 : (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $json = is_string($resposta) ? json_decode($resposta, true) : null;
    if ($status === 200 && is_array($json)) {
        return $json;
    }
    if ($status === 0) {
        throw new RuntimeException('Sem conexão com a Stripe. O painel tenta de novo sozinho.');
    }
    if ($status === 401) {
        throw new RuntimeException('A Stripe recusou a chave. Confira se ela foi copiada inteira e não foi apagada.');
    }
    if ($status === 403) {
        throw new RuntimeException('A chave não tem permissão de leitura para ' . texto(explode('/', $caminho)[0], 40) . '. Na Stripe, marque "Leitura" nesse item.');
    }
    if ($status === 429) {
        throw new RuntimeException('A Stripe pediu uma pausa nas buscas. O painel tenta de novo sozinho.');
    }
    throw new RuntimeException('A Stripe respondeu com erro (' . $status . ').');
}

// Uma lista inteira, pagina por pagina (ate 5.000 itens)
function stripe_api_todos(string $rk, string $caminho, array $parametros = []): array
{
    $todos = [];
    $par = ['limit' => 100] + $parametros;
    for ($pagina = 0; $pagina < 50; $pagina++) {
        $r = stripe_api_get($rk, $caminho, $par);
        $lista = is_array($r['data'] ?? null) ? array_values(array_filter($r['data'], 'is_array')) : [];
        $todos = array_merge($todos, $lista);
        $ultimo = $lista ? (string)(end($lista)['id'] ?? '') : '';
        if (empty($r['has_more']) || $ultimo === '') {
            break;
        }
        $par['starting_after'] = $ultimo;
    }
    return $todos;
}

// Confere a chave lendo uma linha de cada lista que o painel usa
function stripe_api_testar(string $rk): void
{
    foreach (['charges', 'checkout/sessions', 'invoices', 'refunds', 'disputes', 'prices', 'products', 'balance_transactions'] as $lista) {
        stripe_api_get($rk, $lista, ['limit' => 1]);
    }
}

// Preco com o produto dentro (negocio e nome), lido uma vez por preco em cada pedido ao painel
function stripe_preco(string $rk, string $preco): array
{
    static $cache = [];
    return $cache[$rk . $preco] ??= stripe_api_get($rk, 'prices/' . rawurlencode($preco), ['expand' => ['product']]);
}

// Completa negocio e produto de uma venda que chegou pelo webhook sem eles
function stripe_completar(string $conta, string $pedido): void
{
    $rk = (string)(stripe_contas()[$conta]['rk'] ?? '');
    if (!stripe_chave_valida($rk)) {
        return;
    }
    $db = track_db();
    $st = $db->prepare('SELECT * FROM stripe_vendas WHERE pedido = ?');
    $st->execute([$pedido]);
    $v = $st->fetch(PDO::FETCH_ASSOC);
    if (!$v || ($v['negocio'] !== null && $v['produto'] !== null)) {
        return;
    }
    $preco = $v['preco'];
    if (!$preco && $v['sessao']) {
        $itens = stripe_api_get($rk, 'checkout/sessions/' . rawurlencode($v['sessao']) . '/line_items', ['limit' => 5]);
        $preco = stripe_das_linhas(is_array($itens['data'] ?? null) ? $itens['data'] : [])['preco'];
    }
    if (!$preco) {
        return;
    }
    $linhas = stripe_das_linhas([['price' => stripe_preco($rk, $preco)]]);
    $db->prepare('UPDATE stripe_vendas SET preco = ?, negocio = COALESCE(negocio, ?), produto = COALESCE(produto, ?) WHERE pedido = ?')
        ->execute([$preco, $linhas['negocio'], $linhas['produto'], $pedido]);
    stripe_recalcular($pedido);
}

// Uma cobranca paga da API -> a venda dela, com taxa e liquido. Devolve o pedido ou null.
function stripe_da_cobranca(string $conta, string $rk, array $ch): ?string
{
    if (($ch['status'] ?? '') !== 'succeeded' || empty($ch['paid']) || (array_key_exists('captured', $ch) && !$ch['captured'])) {
        return null; // tentativa que falhou ou valor so reservado
    }
    $db = track_db();
    $live = !empty($ch['livemode']);
    $pi = stripe_id($ch['payment_intent'] ?? null, 'pi') ?? stripe_id($ch['id'] ?? null, 'ch');
    if (!$pi) {
        return null;
    }
    $inv = is_array($ch['invoice'] ?? null) ? $ch['invoice'] : null;
    $pedido = null;
    if ($inv && stripe_assinatura_da_fatura($inv)) {
        $pedido = stripe_registrar_fatura($conta, $live, ['payment_intent' => $pi] + $inv);
        $st = $db->prepare('SELECT visitante FROM stripe_vendas WHERE conta = ? AND assinatura = ? AND visitante IS NOT NULL LIMIT 1');
        $st->execute([$conta, stripe_assinatura_da_fatura($inv)]);
        if ($pedido && ($inv['billing_reason'] ?? '') === 'subscription_create' && !$st->fetchColumn()) {
            $s = stripe_api_get($rk, 'checkout/sessions', ['subscription' => stripe_assinatura_da_fatura($inv), 'limit' => 1])['data'][0] ?? null;
            if (is_array($s)) {
                stripe_registrar_sessao($conta, $live, $s, false, stripe_data($ch['created'] ?? null));
            }
        }
    } else {
        $st = $db->prepare('SELECT pedido FROM stripe_vendas WHERE conta = ? AND pi = ? AND valor > 0 LIMIT 1');
        $st->execute([$conta, $pi]);
        $pedido = $st->fetchColumn() ?: null;
        if (!$pedido && str_starts_with($pi, 'pi_')) {
            $s = stripe_api_get($rk, 'checkout/sessions', ['payment_intent' => $pi, 'limit' => 1])['data'][0] ?? null;
            if (is_array($s)) {
                $pedido = stripe_registrar_sessao($conta, $live, ['payment_status' => 'paid'] + $s, false, stripe_data($ch['created'] ?? null));
            }
        }
        if (!$pedido) { // cobranca fora do Checkout (fatura avulsa, link antigo, cobranca manual)
            $valor = stripe_inteiro($ch['amount'] ?? null);
            $moeda = stripe_moeda($ch['currency'] ?? null);
            if (!$valor || $valor < 0 || !$moeda) {
                return null;
            }
            $pedido = stripe_pedido($conta, $pi);
            stripe_gravar(['pedido' => $pedido, 'conta' => $conta, 'livemode' => $live, 'tipo' => 'avulsa', 'base' => 'paid',
                'moeda' => $moeda, 'valor' => $valor, 'pi' => $pi, 'aprovada_em' => stripe_data($ch['created'] ?? null), 'negocio' => stripe_negocio($ch['metadata'] ?? null),
                'criada_em' => stripe_data($ch['created'] ?? null)], true);
        }
    }
    if (!$pedido) {
        return null;
    }
    $bt = is_array($ch['balance_transaction'] ?? null) ? $ch['balance_transaction'] : [];
    $metodo = texto($ch['payment_method_details']['type'] ?? '', 40) ?: null;
    $db->prepare('UPDATE stripe_vendas SET pi = ?, pagamento = COALESCE(?, pagamento), bt_moeda = COALESCE(?, bt_moeda),
                  bt_liquido = COALESCE(?, bt_liquido), bt_taxa = COALESCE(?, bt_taxa),
                  aprovada_em = COALESCE(aprovada_em, ?) WHERE pedido = ?')
        ->execute([$pi, $metodo, stripe_moeda($bt['currency'] ?? null), stripe_inteiro($bt['net'] ?? null), stripe_inteiro($bt['fee'] ?? null),
            stripe_data($ch['created'] ?? null), $pedido]);
    $reembolsado = stripe_inteiro($ch['amount_refunded'] ?? null);
    if ($reembolsado > 0) {
        stripe_reverter($conta, $pi, $reembolsado, null, 0);
    }
    stripe_recalcular($pedido);
    stripe_completar($conta, $pedido);
    return $pedido;
}

// Estado da busca de uma conta, nos ajustes
function stripe_sync_estado(string $conta): array
{
    // ?: null: ajuste apagado (definir_ajuste com null) volta como ''
    return ['ok_em' => ajuste('stripe_sync_ok:' . $conta) ?: null, 'erro' => ajuste('stripe_sync_erro:' . $conta) ?: null,
        'historico' => ajuste('stripe_sync_historico:' . $conta) ?: null];
}

function stripe_sync_zerar(string $conta): void
{
    foreach (['ok', 'erro', 'historico', 'cursor', 'inicio'] as $c) {
        definir_ajuste('stripe_sync_' . $c . ':' . $conta, null);
    }
    definir_ajuste('stripe_sync_tentativa', null);
}

function stripe_sync_vencida(): bool
{
    foreach (stripe_contas() as $c) {
        if (stripe_chave_valida((string)($c['rk'] ?? ''))) {
            return time() - (int)(ajuste('stripe_sync_tentativa') ?? 0) > 600;
        }
    }
    return false;
}

// Uma conta: as cobrancas desde a ultima busca (3 dias de folga, para a taxa que entra depois) ou,
// na primeira vez, todas, ate STRIPE_PAGINAS_POR_BUSCA paginas por vez; mais reembolsos e contestacoes recentes.
function stripe_sincronizar_conta(string $conta, string $rk): array
{
    $aj = fn(string $c) => ajuste('stripe_sync_' . $c . ':' . $conta) ?: null;
    $def = fn(string $c, ?string $v) => definir_ajuste('stripe_sync_' . $c . ':' . $conta, $v);
    $inicio = (int)($aj('inicio') ?: time());
    $def('inicio', (string)$inicio);
    $historico = $aj('historico') !== null;
    $desde = $historico ? max(0, (int)strtotime(($aj('ok') ?: agora_utc()) . ' UTC') - 3 * 86400) : 0;
    $cursor = $aj('cursor');
    $pedidos = [];
    for ($pagina = 0; $pagina < STRIPE_PAGINAS_POR_BUSCA; $pagina++) {
        $par = ['limit' => 100, 'expand' => ['data.balance_transaction', 'data.invoice']];
        if ($desde > 0) {
            $par['created'] = ['gte' => $desde];
        }
        if ($cursor) {
            $par['starting_after'] = $cursor;
        }
        $r = stripe_api_get($rk, 'charges', $par);
        $lista = is_array($r['data'] ?? null) ? $r['data'] : [];
        foreach ($lista as $ch) {
            if (is_array($ch) && ($p = stripe_da_cobranca($conta, $rk, $ch))) {
                $pedidos[$p] = true;
            }
        }
        $ultimo = $lista ? stripe_id(end($lista)['id'] ?? null, '(?:ch|py)') : null;
        if (empty($r['has_more']) || !$ultimo) {
            $cursor = null;
            break;
        }
        $cursor = $ultimo;
        $def('cursor', $cursor);
    }
    // Reembolso de venda antiga: a cobranca nao volta na janela, o reembolso sim
    $refunds = stripe_api_todos($rk, 'refunds', ['created' => ['gte' => time() - 30 * 86400], 'expand' => ['data.charge']]);
    foreach ($refunds as $re) {
        $ch = is_array($re['charge'] ?? null) ? $re['charge'] : null;
        $pi = $ch ? (stripe_id($ch['payment_intent'] ?? null, 'pi') ?? stripe_id($ch['id'] ?? null, 'ch')) : null;
        if ($pi && ($valor = stripe_inteiro($ch['amount_refunded'] ?? null)) > 0) {
            stripe_reverter($conta, $pi, $valor, null, 0);
        }
    }
    foreach (stripe_api_todos($rk, 'disputes') as $d) {
        $pi = stripe_id($d['payment_intent'] ?? null, 'pi') ?? stripe_id($d['charge'] ?? null, 'ch');
        if ($pi && is_string($d['status'] ?? null) && preg_match('/^[a-z_]{1,40}$/', $d['status'])) {
            stripe_reverter($conta, $pi, null, $d['status'], time());
        }
    }
    if ($cursor === null) {
        $def('cursor', null);
        $def('inicio', null);
        $def('historico', $aj('historico') ?? agora_utc());
        $def('ok', gmdate('Y-m-d H:i:s', $inicio));
    }
    $def('erro', null);
    return array_keys($pedidos);
}

// Todas as contas com chave. ['ok' => bool]; chamada pelo cron e pelo painel aberto.
function stripe_sincronizar(): array
{
    $db = track_db();
    $db->exec('BEGIN IMMEDIATE');
    if (time() - (int)(ajuste('stripe_sync_rodando') ?? 0) < 120) {
        $db->exec('COMMIT');
        return ['ok' => false, 'erro' => 'Já há uma busca em andamento.'];
    }
    definir_ajuste('stripe_sync_rodando', (string)time());
    definir_ajuste('stripe_sync_tentativa', (string)time());
    $db->exec('COMMIT');
    $ok = true;
    try {
        foreach (stripe_contas() as $conta => $c) {
            $conta = (string)$conta;
            $rk = (string)($c['rk'] ?? '');
            if (!stripe_chave_valida($rk)) {
                continue;
            }
            try {
                $pedidos = stripe_sincronizar_conta($conta, $rk);
                if (function_exists('push_avisar_venda')) {
                    foreach ($pedidos as $p) {
                        push_avisar_venda($p);
                    }
                }
            } catch (RuntimeException $e) {
                definir_ajuste('stripe_sync_erro:' . $conta, texto($e->getMessage(), 200));
                $ok = false;
            }
        }
    } finally {
        definir_ajuste('stripe_sync_rodando', null);
    }
    return ['ok' => $ok];
}
