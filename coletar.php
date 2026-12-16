<?php
// Recebe os eventos das paginas de venda (enviados pelo t.js).
//
// Consentimento (LGPD), por site (lib/aceite.php, Configuracoes > Cookies e aceite):
// - site que espera o Aceitar: sem "consentimento": true no pedido, nada e gravado: nem cookie,
//   nem visitante, nem evento, nem contagem anonima.
// - site que mede sem esperar (os que ja estavam cadastrados): grava tambem o pedido que nao
//   traz o campo "consentimento", como antes.
// Nos dois, false apaga o cookie trk_vid e nao grava nada.
// (O limite de pedidos, abaixo, guarda um HMAC do IP contra abuso, apagado pelo cron depois de 24h.)
//
// Identidade do visitante: cookie trk_vid gravado por ESTE servidor. Quando a pagina
// e do mesmo site do painel (exemplo.com.br -> track.exemplo.com.br), o cookie vale para o
// dominio inteiro e o Safari nao o apaga. Para sites diferentes, o t.js guarda o id no
// navegador e manda junto (o Safari pode apagar em 7 dias).

require __DIR__ . '/lib/util.php';
require __DIR__ . '/lib/aceite.php';

// Lista fechada: o que o t.js e as paginas mandam. Nome fora dela e recusado. Quem instala
// o painel pode somar nomes proprios em 'eventos_extras' no config.php.
// E-mail que veio numa etiqueta ou num caminho nao e gravado
function sem_email(string $v): string
{
    return preg_replace('~[^\s@/?&=]+(?:@|%40)[^\s@/?&=]+\.[^\s@/?&=]+~iu', '[email]', $v) ?? '';
}

const EVENTOS_CONHECIDOS = ['PageView', 'CliqueCheckout', 'WhatsApp', 'Botao', 'BioClique', 'Secao',
    'WebMCP', 'VSL_Play', 'VSL_25', 'VSL_50', 'VSL_75', 'VSL_Pitch', 'VSL_100'];

header('Cache-Control: no-store');
$cfg = track_config();

$origem = $_SERVER['HTTP_ORIGIN'] ?? '';
$permitida = $cfg && in_array($origem, $cfg['origens'] ?? [], true);
if ($permitida) {
    header('Access-Control-Allow-Origin: ' . $origem);
    header('Access-Control-Allow-Credentials: true');
    header('Vary: Origin');
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    header('Access-Control-Allow-Methods: POST');
    header('Access-Control-Allow-Headers: Content-Type');
    http_response_code(204);
    exit;
}
if (!$cfg) {
    responder_json(503, ['ok' => false]);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !$permitida) {
    responder_json(403, ['ok' => false]);
}
if (!dentro_do_limite('coleta:' . ip_para_limite(), 240, 60)) {
    responder_json(429, ['ok' => false]);
}

$corpo = json_decode((string)file_get_contents('php://input', false, null, 0, 16384), true);
if (!is_array($corpo)) {
    responder_json(400, ['ok' => false]);
}

$hostOrigem = strtolower((string)parse_url($origem, PHP_URL_HOST));
$hostPainel = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
$mesmoSite = $hostPainel !== '' && dominio_registravel($hostPainel) === dominio_registravel($hostOrigem);
$opcoes = [
    'expires' => time() + 180 * 86400,
    'path' => '/',
    'secure' => https(),
    'httponly' => true,
    'samesite' => 'Lax',
];
if ($mesmoSite && filter_var($hostPainel, FILTER_VALIDATE_IP) === false && str_contains($hostPainel, '.')) {
    $opcoes['domain'] = '.' . dominio_registravel($hostPainel);
}

// O t.js pergunta se este site espera o Aceitar. So responde: nao grava nada nem mexe em cookie
if ($corpo === ['modo' => true]) {
    responder_json(200, ['ok' => true, 'livre' => !aceite_exigido($hostOrigem)]);
}

// Antes de ler qualquer outra coisa do pedido: so segue quem aceitou (o true literal) ou o
// pedido sem o campo, vindo de um site que mede sem esperar
$consentimento = $corpo['consentimento'] ?? null;
$semResposta = !array_key_exists('consentimento', $corpo) && !aceite_exigido($hostOrigem);
if ($consentimento !== true && !$semResposta) {
    if ($consentimento === false && isset($_COOKIE['trk_vid'])) {
        setcookie('trk_vid', '', ['expires' => 1] + $opcoes);
    }
    responder_json(200, ['ok' => true, 'gravado' => false]);
}

$nome = texto($corpo['evento'] ?? '', 60);
// No site que mede sem esperar, o pedido sem o campo segue a regra de nomes de antes
$nomeOk = $semResposta
    ? preg_match('/^[A-Za-z][A-Za-z0-9_:\-]{0,59}$/', $nome) === 1
    : in_array($nome, [...EVENTOS_CONHECIDOS, ...array_values((array)($cfg['eventos_extras'] ?? []))], true);
if (!$nomeOk) {
    responder_json(400, ['ok' => false, 'erro' => 'evento desconhecido']);
}

// A pagina informada tem de ser do mesmo dominio que fez o pedido (Origin)
$url = texto($corpo['url'] ?? '', 800);
$hostUrl = strtolower((string)parse_url($url, PHP_URL_HOST));
if ($hostUrl === '' || $hostUrl !== $hostOrigem) {
    responder_json(400, ['ok' => false]);
}
$dominio = preg_replace('/^www\./', '', $hostUrl);
// Uma pagina so com ou sem a barra do fim (pagina_normal, em lib/util.php)
$pagina = mb_substr(pagina_normal((string)parse_url($url, PHP_URL_PATH)), 0, 200);

$utms = [];
$recebidas = is_array($corpo['utms'] ?? null) ? $corpo['utms'] : [];
foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'] as $k) {
    $v = sem_email(texto($recebidas[$k] ?? '', 300));
    $utms[$k] = $v === '' ? null : $v;
}

// De onde veio: de outro site, so o dominio (o caminho pode ter e-mail ou token); do proprio
// site, dominio e caminho. Parametros nunca.
$ref = texto($corpo['referrer'] ?? '', 800);
$referrer = null;
if ($ref !== '' && ($h = parse_url($ref, PHP_URL_HOST))) {
    $h = strtolower($h);
    $interno = dominio_registravel($h) === dominio_registravel($hostUrl);
    $referrer = mb_substr(sem_email($h . ($interno ? (string)parse_url($ref, PHP_URL_PATH) : '')), 0, 300);
}

$detalhe = sem_email(texto($corpo['detalhe'] ?? '', 200));
// WebMCP: lista fechada, os nomes das ferramentas do site em 'webmcp_ferramentas' no config.php
if ($nome === 'WebMCP') {
    // Evento novo: so com o Aceitar, mesmo no site que mede sem esperar
    if ($semResposta) {
        responder_json(200, ['ok' => true, 'gravado' => false]);
    }
    $detalhe = $corpo['detalhe'] ?? null;
    if (!is_string($detalhe) || !in_array($detalhe, (array)($cfg['webmcp_ferramentas'] ?? []), true)) {
        responder_json(400, ['ok' => false, 'erro' => 'ferramenta invalida']);
    }
}
// Secao: so um nome curto (letras, numeros, _ e -), sem frase, e-mail ou numero de documento
if ($nome === 'Secao' && !$semResposta) {
    $detalhe = $corpo['detalhe'] ?? null;
    if (!is_string($detalhe) || !preg_match('/^[\p{L}\p{N}][\p{L}\p{N}_-]{0,59}$/uD', $detalhe) || preg_match('/\d{6}/', $detalhe)) {
        responder_json(400, ['ok' => false, 'erro' => 'secao invalida']);
    }
}

// Visitante: cookie do servidor > id que o navegador guardou > novo
$vid = $_COOKIE['trk_vid'] ?? '';
if (!is_string($vid) || !preg_match('/^[a-f0-9]{32}$/', $vid)) {
    $vid = is_string($corpo['vid'] ?? null) ? $corpo['vid'] : '';
}
if (!preg_match('/^[a-f0-9]{32}$/', $vid)) {
    $vid = bin2hex(random_bytes(16));
}

setcookie('trk_vid', $vid, $opcoes);

[$dispositivo, $sistema, $navegador] = aparelho(texto($_SERVER['HTTP_USER_AGENT'] ?? '', 500));
// Com 'guardar_ip' => false no config.php, visitante e evento ficam sem IP nenhum
$ip = ($cfg['guardar_ip'] ?? true) === false ? null : ip_parcial(ip_cliente());
$agora = agora_utc();

$db = track_db();
$db->prepare('INSERT OR IGNORE INTO visitantes (id, criado_em, visto_em, dispositivo, sistema, navegador, ip) VALUES (?, ?, ?, ?, ?, ?, ?)')
    ->execute([$vid, $agora, $agora, $dispositivo, $sistema, $navegador, $ip]);
$db->prepare('UPDATE visitantes SET visto_em = ?, dispositivo = ?, sistema = ?, navegador = ?, ip = ? WHERE id = ?')
    ->execute([$agora, $dispositivo, $sistema, $navegador, $ip, $vid]);
$db->prepare('INSERT INTO eventos (visitante, em, dominio, pagina, nome, detalhe, utm_source, utm_medium, utm_campaign, utm_content, utm_term, referrer, ip, dispositivo)
              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
    ->execute([$vid, $agora, $dominio, $pagina, $nome, $detalhe ?: null,
        $utms['utm_source'], $utms['utm_medium'], $utms['utm_campaign'], $utms['utm_content'], $utms['utm_term'],
        $referrer, $ip, $dispositivo . ' · ' . $navegador]);

if (random_int(1, 200) === 1) {
    limpar_antigos();
}

responder_json(200, ['ok' => true, 'vid' => $vid]);
