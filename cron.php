<?php
// Tarefa agendada (cron) da hospedagem, a cada 5 minutos. Com o painel fechado, busca as vendas
// na Kiwify (o que dispara o aviso de venda nova), o gasto na Meta, o perfil do Instagram e os
// numeros do GA4 (conferencia), e manda os relatorios nos horarios escolhidos em Configuracoes.
// So pela linha de comando:
//
//   php /caminho/do/painel/cron.php            (a cada 5 minutos)
//   php cron.php --hora=12                     (teste: forca o relatorio das 12h)

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/lib/util.php';
require_once __DIR__ . '/lib/kiwify_sync.php';
require_once __DIR__ . '/lib/meta_sync.php';
require_once __DIR__ . '/lib/instagram_sync.php';
require_once __DIR__ . '/lib/ga4_sync.php';
require_once __DIR__ . '/lib/stripe_sync.php';
require_once __DIR__ . '/lib/push.php';
require_once __DIR__ . '/lib/orcamento.php';
require_once __DIR__ . '/lib/historico.php';

if (!track_config()) {
    fwrite(STDERR, "Painel ainda nao instalado.\n");
    exit(1);
}
definir_ajuste('cron_ultimo', agora_utc());
limpar_limites();
$forcada = null;
foreach ($argv as $a) {
    if (preg_match('/^--hora=(\d{1,2})$/', $a, $m)) {
        $forcada = (int)$m[1];
    }
}
$feito = [];
foreach ([['kiwify', 'kiwify_sync_vencida', 'kiwify_sincronizar'], ['meta', 'meta_sync_vencida', 'meta_sincronizar'], ['instagram', 'ig_sync_vencida', 'ig_sincronizar'], ['ga4', 'ga4_sync_vencida', 'ga4_sincronizar'], ['stripe', 'stripe_sync_vencida', 'stripe_sincronizar']] as [$nome, $vencida, $buscar]) {
    try {
        if ($forcada === null && $vencida()) {
            $r = $buscar();
            $feito[] = $nome . ':' . (!empty($r['ok']) ? 'ok' : 'falhou');
        }
    } catch (Throwable $e) {
        $feito[] = $nome . ':erro';
    }
}
// Historico (vendas da Kiwify e gasto da Meta de antes dos 89 dias), ate terminar
if ($forcada === null && historico_pendente()) {
    try {
        $h = historico_rodar(40);
        $feito[] = 'historico:' . $h['novas'] . ' venda(s)';
    } catch (Throwable $e) {
        $feito[] = 'historico:erro';
    }
}
// Programacoes de orcamento (lib/orcamento.php): antes dos relatorios, para o relatorio ja sair
// com o orcamento novo. Teste: php cron.php --agora="2026-10-07 08:05" (horario de Brasilia)
$agora = null;
foreach ($argv as $a) {
    if (preg_match('/^--agora=(.+)$/', $a, $m)) {
        $agora = new DateTime($m[1], fuso());
    }
}
try {
    $orcamentos = orc_executar_vencidas($agora);
} catch (Throwable $e) {
    $orcamentos = 'erro';
}
$enviados = relatorio_enviar_se_hora($forcada);
echo agora_utc(), ' ', implode(' ', $feito) ?: 'nada vencido', ' | orcamento: ', $orcamentos, ' | relatorio: ', $enviados, "\n";
