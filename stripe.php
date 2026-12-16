<?php
// Webhook da Stripe: stripe.php?conta=<apelido da conta em Integracoes>.
// O aviso so e aceito com a assinatura do endpoint (Stripe-Signature) conferida contra o segredo
// salvo para essa conta. Reenvio do mesmo evento e ignorado. O corpo nao e guardado: so a venda,
// sem nada do comprador (lib/stripe.php).

require __DIR__ . '/lib/util.php';
require_once __DIR__ . '/lib/stripe.php';
require_once __DIR__ . '/lib/stripe_sync.php';
require_once __DIR__ . '/lib/push.php';

header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    responder_json(405, ['ok' => false]);
}
$conta = is_string($_GET['conta'] ?? null) ? $_GET['conta'] : '';
$dados = track_config() && stripe_apelido_valido($conta) ? (stripe_contas()[$conta] ?? null) : null;
$segredo = is_array($dados) ? (string)($dados['whsec'] ?? '') : '';
$corpo = file_get_contents('php://input', false, null, 0, 1048576 + 1);
if ($segredo === '' || !is_string($corpo) || strlen($corpo) > 1048576
    || !stripe_assinatura_valida($corpo, (string)($_SERVER['HTTP_STRIPE_SIGNATURE'] ?? ''), $segredo)) {
    responder_json(401, ['ok' => false]);
}
$ev = json_decode($corpo, true);
$id = is_array($ev) ? stripe_id($ev['id'] ?? null, 'evt') : null;
if (!$id) {
    responder_json(400, ['ok' => false]);
}
// Aviso de teste num endereco da conta de verdade (ou o contrario) nao entra
if (!empty($ev['livemode']) !== !empty($dados['livemode'])) {
    responder_json(200, ['ok' => true, 'ignorado' => 'modo']);
}

$db = track_db();
$st = $db->prepare('SELECT 1 FROM stripe_eventos WHERE conta = ? AND id = ?');
$st->execute([$conta, $id]);
if ($st->fetchColumn()) {
    responder_json(200, ['ok' => true, 'ignorado' => 'repetido']);
}

// Venda e marca de "ja tratado" na mesma transacao: se algo falhar, a Stripe reenvia
$db->exec('BEGIN IMMEDIATE');
try {
    $r = stripe_tratar_evento($conta, $ev);
    $db->prepare('INSERT OR IGNORE INTO stripe_eventos (conta, id, em) VALUES (?, ?, ?)')->execute([$conta, $id, agora_utc()]);
    $db->prepare('DELETE FROM stripe_eventos WHERE em < ?')->execute([gmdate('Y-m-d H:i:s', time() - 60 * 86400)]);
    $db->exec('COMMIT');
} catch (Throwable $e) {
    $db->exec('ROLLBACK');
    error_log('stripe.php: ' . get_class($e) . ': ' . $e->getMessage());
    responder_json(500, ['ok' => false]);
}

// Negocio e nome do produto vem pela API, se houver chave de leitura; a falha nao segura o aviso
foreach ($r['pedidos'] as $pedido) {
    try {
        stripe_completar($conta, $pedido);
    } catch (Throwable $e) {
        error_log('stripe.php: completar: ' . $e->getMessage());
    }
    try {
        push_avisar_venda($pedido, true);
    } catch (Throwable $e) {
        error_log('stripe.php: aviso: ' . $e->getMessage());
    }
}
responder_json(200, ['ok' => true] + ($r['ignorado'] ?? null ? ['ignorado' => $r['ignorado']] : []));
