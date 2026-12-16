<?php
// API da Stripe falsa, so para o tests/fluxo.sh (servidor embutido do PHP, com este arquivo como
// roteador). So responde a GET; qualquer outro metodo e anotado, e o teste confere que nao houve.
//
//   rk_test_Leitura0000000000   -> le tudo
//   rk_test_SemFaturas00000000  -> sem permissao de ler faturas (403)
//   rk_test_Concorrente00000000 -> le tudo vazio e, no meio do teste da chave, muda a config do painel

header('Content-Type: application/json');
$sai = function (int $status, array $corpo): void {
    http_response_code($status);
    echo json_encode($corpo);
    exit;
};
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    file_put_contents(getenv('TRACK_DADOS') . '/stripe-falsa-escrita.txt', $_SERVER['REQUEST_METHOD'] . ' ' . $_SERVER['REQUEST_URI'] . "\n", FILE_APPEND);
    $sai(405, []);
}
$rota = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$chave = preg_replace('/^Bearer /', '', $_SERVER['HTTP_AUTHORIZATION'] ?? '');
if (!in_array($chave, ['rk_test_Leitura0000000000', 'rk_test_SemFaturas00000000', 'rk_test_Concorrente00000000'], true)) {
    $sai(401, ['error' => ['message' => 'Invalid API Key']]);
}
if ($chave === 'rk_test_Concorrente00000000') {
    if ($rota === '/v1/charges') {
        $arq = getenv('TRACK_DADOS') . '/config.php';
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($arq, true);
        }
        $cfg = require $arq;
        $cfg['mudou_no_meio'] = 'sim';
        file_put_contents($arq, "<?php\nreturn " . var_export($cfg, true) . ";\n");
    }
    $sai(200, ['object' => 'list', 'has_more' => false, 'data' => []]);
}
if ($chave === 'rk_test_SemFaturas00000000' && $rota === '/v1/invoices') {
    $sai(403, ['error' => ['message' => 'The provided key does not have the required permissions']]);
}
if (($_SERVER['HTTP_STRIPE_VERSION'] ?? '') === '') {
    $sai(400, ['error' => ['message' => 'sem versao']]);
}
$lista = fn(array $dados) => ['object' => 'list', 'has_more' => false, 'data' => $dados];
$ontem = time() - 86400;
$antiga = time() - 200 * 86400; // so aparece se a primeira busca ler o historico inteiro
$desde = (int)($_GET['created']['gte'] ?? 0);
switch (true) {
    case $rota === '/v1/charges' && ($_GET['limit'] ?? '') === '100':
        $sai(200, $lista(array_values(array_filter([
            ['id' => 'ch_hist2', 'status' => 'succeeded', 'paid' => true, 'captured' => true, 'livemode' => false,
                'amount' => 2900, 'amount_refunded' => 0, 'currency' => 'eur', 'created' => $ontem,
                'payment_intent' => 'pi_hist2', 'payment_method_details' => ['type' => 'card'],
                'balance_transaction' => ['id' => 'txn_2', 'currency' => 'brl', 'net' => 17000, 'fee' => 900],
                'invoice' => ['id' => 'in_hist2', 'subscription' => 'sub_hist2', 'amount_paid' => 2900, 'currency' => 'eur',
                    'billing_reason' => 'subscription_cycle', 'created' => $ontem,
                    'lines' => ['data' => [['price' => ['id' => 'price_ff', 'metadata' => ['negocio' => 'fitnessflag']]]]]]],
            ['id' => 'ch_hist1', 'status' => 'succeeded', 'paid' => true, 'captured' => true, 'livemode' => false,
                'amount' => 1500, 'amount_refunded' => 0, 'currency' => 'usd', 'created' => $antiga,
                'payment_intent' => 'pi_hist1', 'payment_method_details' => ['type' => 'card'],
                'balance_transaction' => ['id' => 'txn_1', 'currency' => 'brl', 'net' => 7800, 'fee' => 500], 'invoice' => null],
            ['id' => 'ch_falhou', 'status' => 'failed', 'paid' => false, 'livemode' => false, 'amount' => 999, 'currency' => 'usd',
                'created' => $ontem, 'payment_intent' => 'pi_falhou'],
        ], fn(array $ch) => $ch['created'] >= $desde))));
    case $rota === '/v1/checkout/sessions' && ($_GET['payment_intent'] ?? '') === 'pi_hist1':
        $sai(200, $lista([['id' => 'cs_hist1', 'mode' => 'payment', 'payment_status' => 'paid', 'amount_total' => 1500,
            'currency' => 'usd', 'created' => $antiga - 600, 'payment_intent' => 'pi_hist1',
            'customer_details' => ['email' => 'comprador-api@exemplo.test', 'name' => 'Compradora Da Api']]]));
    case $rota === '/v1/checkout/sessions/cs_hist1/line_items':
        $sai(200, $lista([['price' => ['id' => 'price_hist', 'metadata' => []]]]));
    case $rota === '/v1/prices/price_hist':
        $sai(200, ['id' => 'price_hist', 'metadata' => [], 'product' => ['id' => 'prod_hist', 'name' => 'Plano Teste EUA', 'metadata' => ['negocio' => 'saas']]]);
    case $rota === '/v1/prices/price_ff':
        $sai(200, ['id' => 'price_ff', 'metadata' => ['negocio' => 'fitnessflag'], 'product' => ['id' => 'prod_ff', 'name' => 'Fitness Flag Teste', 'metadata' => []]]);
    // Reembolsos e contestacoes em duas paginas: o que importa vem na segunda
    case $rota === '/v1/refunds' && ($_GET['limit'] ?? '') === '100':
        $sai(200, empty($_GET['starting_after'])
            ? ['object' => 'list', 'has_more' => true, 'data' => [['id' => 're_1', 'charge' => null]]]
            : $lista([['id' => 're_2', 'charge' => ['id' => 'ch_hist2', 'payment_intent' => 'pi_hist2', 'amount_refunded' => 500]]]));
    case $rota === '/v1/disputes' && ($_GET['limit'] ?? '') === '100':
        $sai(200, empty($_GET['starting_after'])
            ? ['object' => 'list', 'has_more' => true, 'data' => [['id' => 'dp_1']]]
            : $lista([['id' => 'dp_2', 'payment_intent' => 'pi_hist2', 'status' => 'won']]));
    case in_array($rota, ['/v1/charges', '/v1/checkout/sessions', '/v1/invoices', '/v1/refunds', '/v1/disputes', '/v1/prices', '/v1/products', '/v1/balance_transactions'], true):
        $sai(200, $lista([]));
}
$sai(404, ['error' => ['message' => 'rota desconhecida: ' . $rota]]);
