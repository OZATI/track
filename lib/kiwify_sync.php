<?php
require_once __DIR__ . '/ofertas.php';
// Busca as vendas pela API da Kiwify e grava na mesma tabela do webhook.
//
// Primeira busca: os ultimos 89 dias (a API aceita no maximo 90 entre o inicio e o fim). Depois,
// so o que mudou desde a ultima busca (filtro updated_at da API), o que traz venda nova, Pix
// pago, reembolso e chargeback. Uma vez por dia, os 89 dias de novo. Quem chama: o painel, em
// segundo plano, quando a ultima busca tem mais de 10 minutos, e o botao "Atualizar vendas".
// O que e mais antigo vem do historico (kiwify_historico_passo, no fim do arquivo), e as
// vendas ficam guardadas: sao o historico do faturamento (desde 23/10/2026 nao saem com a
// retencao, que vale para visitas e eventos).
//
// LGPD: igual ao webhook. Nome, e-mail, telefone, CPF e endereco do comprador vem na
// resposta e sao descartados aqui; so pedido, produto, valor, status e etiquetas ficam.

require_once __DIR__ . '/kiwify_api.php';
require_once __DIR__ . '/push.php';

const KIWIFY_SYNC_INTERVALO = 600;  // segundos entre buscas automaticas
const KIWIFY_SYNC_PAGINAS = 30;     // teto por busca (100 vendas por pagina)
const KIWIFY_HIST_JANELA = 89;      // dias por consulta (a API aceita ate 90 entre o inicio e o fim)
const KIWIFY_HIST_VAZIAS = 4;       // janelas seguidas sem venda (quase um ano) = chegou no comeco das vendas
const KIWIFY_HIST_PISO = '2019-01-01'; // antes disso a Kiwify nao vendia

// Busca automatica vencida? (e nao ha outra em andamento)
function kiwify_sync_vencida(): bool
{
    if (!kiwify_api_chave()) {
        return false;
    }
    $ultima = (int)(ajuste('kiwify_sync_tentativa') ?? 0);
    return time() - $ultima >= KIWIFY_SYNC_INTERVALO;
}

// Estado para a tela: quando buscou, o que trouxe, erro
function kiwify_sync_estado(): array
{
    $resumo = json_decode((string)ajuste('kiwify_sync_resumo'), true);
    return [
        'ok_em' => ajuste('kiwify_sync_ok_em'),
        'resumo' => is_array($resumo) ? $resumo : null,
        'erro' => ajuste('kiwify_sync_erro'),
        'adiada' => ajuste('kiwify_sync_adiada'), // limite interno ou pausa: nao e erro
    ];
}

// $completa = ignora a ultima busca e rele o periodo todo
function kiwify_sincronizar(bool $completa = false): array
{
    $k = kiwify_api_chave();
    if (!$k) {
        return ['ok' => false, 'erro' => 'Nenhuma chave da API salva.'];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'erro' => 'O PHP deste servidor está sem a extensão curl.'];
    }
    $db = track_db();

    // Trava: uma busca por vez (a outra aba ou o botao esperam a proxima)
    $db->exec('BEGIN IMMEDIATE');
    $emAndamento = (int)(ajuste('kiwify_sync_rodando') ?? 0);
    if (time() - $emAndamento < 120) {
        $db->exec('COMMIT');
        return ['ok' => false, 'ocupado' => true, 'erro' => 'Já há uma busca em andamento. Tente de novo em instantes.'];
    }
    definir_ajuste('kiwify_sync_rodando', (string)time());
    definir_ajuste('kiwify_sync_tentativa', (string)time());
    $db->exec('COMMIT');

    try {
        $r = kiwify_sync_buscar($k, $completa);
    } finally {
        definir_ajuste('kiwify_sync_rodando', null);
    }
    if ($r['ok']) {
        definir_ajuste('kiwify_sync_ok_em', $r['inicio']);
        if ($r['completa']) {
            definir_ajuste('kiwify_sync_completa_em', (string)time());
        }
        definir_ajuste('kiwify_sync_resumo', json_encode(['novas' => $r['novas'], 'atualizadas' => $r['atualizadas'], 'lidas' => $r['lidas'], 'completa' => $r['completa']]));
        definir_ajuste('kiwify_sync_erro', null);
        definir_ajuste('kiwify_sync_adiada', null);
    } elseif (!empty($r['adiada'])) {
        definir_ajuste('kiwify_sync_adiada', $r['erro']);
    } else {
        definir_ajuste('kiwify_sync_erro', $r['erro']);
        definir_ajuste('kiwify_sync_adiada', null);
    }
    return $r;
}

function kiwify_sync_buscar(array $k, bool $completa): array
{
    $inicio = agora_utc();
    $t = kiwify_api_token_salvo($k);
    if (!$t['ok']) {
        return $t;
    }
    $agora = new DateTime('now', new DateTimeZone('UTC'));
    $consulta = [
        'start_date' => kiwify_api_data((clone $agora)->modify('-' . KIWIFY_HIST_JANELA . ' days')),
        'end_date' => kiwify_api_data((clone $agora)->modify('+1 day')),
        'view_full_sale_details' => 'true',
        'page_size' => '100',
    ];
    $ultimaOk = ajuste('kiwify_sync_ok_em');
    // Uma vez por dia rele tudo: a lista vem por ordem de atualizacao, e venda que muda
    // durante uma busca longa pode pular de pagina
    $ultimaCompleta = (int)(ajuste('kiwify_sync_completa_em') ?? 0);
    $completa = $completa || !$ultimaOk || time() - $ultimaCompleta > 86400;
    if (!$completa) {
        // Folga de 15 minutos: venda que mudou durante a busca anterior entra de novo
        $desde = new DateTime($ultimaOk, new DateTimeZone('UTC'));
        $consulta['updated_at_start_date'] = kiwify_api_data($desde->modify('-15 minutes'));
        $consulta['updated_at_end_date'] = $consulta['end_date'];
    }
    $r = kiwify_sync_paginas($k, $t, $consulta, true);
    return $r['ok'] ? $r + ['inicio' => $inicio, 'completa' => $completa] : $r;
}

// Le as paginas de uma consulta a /sales (ate KIWIFY_SYNC_PAGINAS, a partir de $pagina) e grava
// cada venda. $avisar: manda o aviso de venda nova (o historico nao avisa: sao vendas antigas).
// $t: o token, pedido de novo aqui se vencer. 'proxima': a pagina em que parou, se nao leu tudo.
function kiwify_sync_paginas(array $k, array &$t, array $consulta, bool $avisar, int $pagina = 1): array
{
    $tokenNovo = false;
    $novas = $atualizadas = $lidas = $vistas = 0;
    $proxima = null;
    for ($fim = $pagina + KIWIFY_SYNC_PAGINAS; $pagina < $fim; $pagina++) {
        [$status, $corpo] = kiwify_api_get('/sales', $consulta + ['page_number' => (string)$pagina], $t['token'], $k['account_id']);
        if ($status === 401 && !$tokenNovo) {
            // Token guardado venceu ou foi revogado: pede outro uma vez e repete a pagina
            $tokenNovo = true;
            $t = kiwify_api_token_salvo($k, true);
            if (!$t['ok']) {
                return $t;
            }
            $pagina--;
            continue;
        }
        if ($status === KIWIFY_ADIADA || $status === 429) {
            $m = $status === 429 ? 'A Kiwify pediu uma pausa nas buscas (muitas chamadas). O painel espera e tenta sozinho.' : kiwify_api_mensagem($corpo);
            return ['ok' => false, 'adiada' => true, 'erro' => $m . ($lidas ? ' ' . $lidas . ' venda(s) já gravadas.' : '')];
        }
        if ($status !== 200) {
            $m = kiwify_api_mensagem($corpo);
            $erro = $status === 0 ? 'Sem conexão com a API da Kiwify.' : 'A API da Kiwify respondeu HTTP ' . $status . ($m ? ': ' . $m : '') . '.';
            return ['ok' => false, 'erro' => $erro . ($lidas ? ' ' . $lidas . ' venda(s) gravadas antes do erro.' : '')];
        }
        $lista = is_array($corpo['data'] ?? null) ? $corpo['data'] : [];
        $vistas += count($lista);
        foreach ($lista as $venda) {
            if (!is_array($venda)) {
                continue;
            }
            $r = kiwify_sync_gravar($venda);
            if ($r === 'nova') {
                $novas++;
            } elseif ($r === 'atualizada') {
                $atualizadas++;
            }
            if ($r !== 'igual' && $avisar) {
                try {
                    push_avisar_venda(texto($venda['id'] ?? '', 100));
                } catch (Throwable $e) {
                    // aviso que falhou nao para a busca
                }
            }
            $lidas++;
        }
        // count = total do periodo; para quando ja veio tudo (ou a pagina veio vazia)
        // (pela pagina e pelo tamanho que a API devolveu: a busca pode ter comecado no meio)
        $total = (int)($corpo['pagination']['count'] ?? 0);
        $tamanho = max(count($lista), (int)($corpo['pagination']['page_size'] ?? 0));
        if (!$lista || ($pagina - 1) * $tamanho + count($lista) >= $total) {
            break;
        }
        $proxima = $pagina + 1 < $fim ? null : $pagina + 1;
    }
    return ['ok' => true, 'novas' => $novas, 'atualizadas' => $atualizadas, 'lidas' => $lidas, 'vistas' => $vistas, 'proxima' => $proxima];
}

// Data da Kiwify (ISO, UTC) no formato do banco
function kiwify_sync_data($iso): ?string
{
    if (!is_string($iso) || $iso === '') {
        return null;
    }
    try {
        return (new DateTime($iso))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    } catch (Exception $e) {
        return null;
    }
}

// Grava uma venda da API. Devolve 'nova', 'atualizada' ou 'igual'.
function kiwify_sync_gravar(array $v): string
{
    $pedido = texto($v['id'] ?? '', 100);
    if ($pedido === '') {
        return 'igual';
    }
    $tr = is_array($v['tracking'] ?? null) ? $v['tracking'] : [];
    $campo = function (string $c) use ($tr) {
        $x = texto($tr[$c] ?? '', 300);
        return $x === '' ? null : $x;
    };
    $sck = $campo('sck');
    $visitante = ($sck && preg_match('/^trk_([a-f0-9]{32})$/', $sck, $m)) ? $m[1] : null;
    $valor = $v['payment']['charge_amount'] ?? null;
    $valor = is_int($valor) || (is_string($valor) && ctype_digit($valor)) ? (int)$valor : null;
    // Liquido: o que a Kiwify repassa depois das taxas (base do lucro e do ROI)
    $liquido = $v['payment']['net_amount'] ?? $v['net_amount'] ?? null;
    $liquido = is_int($liquido) || (is_string($liquido) && ctype_digit($liquido)) ? (int)$liquido : null;
    $produtoApi = is_array($v['product'] ?? null) ? $v['product'] : [];
    $produtoNome = texto($produtoApi['name'] ?? $produtoApi['product_name'] ?? '', 200);
    $produtoId = texto($produtoApi['product_id'] ?? $produtoApi['id'] ?? '', 120) ?: null;
    $ofertaId = texto($produtoApi['product_offer_id'] ?? $produtoApi['offer_id'] ?? '', 120) ?: null;
    $ofertaNome = texto($produtoApi['product_offer_name'] ?? $produtoApi['offer_name'] ?? '', 200) ?: null;
    $precoBase = oferta_centavos($produtoApi['product_base_price'] ?? $produtoApi['base_price'] ?? $v['product_base_price'] ?? null);
    $tipoCatalogo = strtolower((string)($v['type'] ?? ''));
    $tipoCatalogo = in_array($tipoCatalogo, ['bump', 'upsell'], true) ? $tipoCatalogo : (!empty($v['parent_order_id']) ? 'bump' : 'principal');
    $criada = kiwify_sync_data($v['created_at'] ?? null) ?? agora_utc();

    $linha = [
        'referencia' => texto($v['reference'] ?? '', 40) ?: null,
        'status' => texto($v['status'] ?? '', 40),
        'produto' => $produtoNome,
        'valor' => $valor,
        'pagamento' => texto($v['payment_method'] ?? '', 40),
        'tipo' => texto($v['type'] ?? '', 20) ?: null,
        'pedido_pai' => texto($v['parent_order_id'] ?? '', 100) ?: null,
        'aprovada_em' => kiwify_sync_data($v['approved_date'] ?? null),
    ];

    $db = track_db();
    $ofertaIdInterno = oferta_registrar($db, $produtoId, $ofertaId, $produtoNome, $precoBase, $tipoCatalogo);
    $st = $db->prepare('SELECT status, fonte, valor, referencia, tipo, aprovada_em FROM vendas WHERE pedido = ?');
    $st->execute([$pedido]);
    $antes = $st->fetch();

    $db->prepare('INSERT INTO vendas (pedido, evento, status, produto, valor, pagamento, recebida_em, atualizada_em, visitante, sck, src,
                                      utm_source, utm_medium, utm_campaign, utm_content, utm_term,
                                      referencia, tipo, pedido_pai, fonte, aprovada_em, valor_liquido,
                                      produto_id, oferta_id, oferta_nome, preco_base)
                  VALUES (?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'api\', ?, ?, ?, ?, ?, ?)
                  ON CONFLICT (pedido) DO UPDATE SET
                      status = excluded.status,
                      valor_liquido = COALESCE(excluded.valor_liquido, vendas.valor_liquido),
                      atualizada_em = CASE WHEN vendas.status IS excluded.status THEN vendas.atualizada_em ELSE excluded.atualizada_em END,
                      produto = COALESCE(NULLIF(excluded.produto, \'\'), vendas.produto),
                      produto_id = COALESCE(excluded.produto_id, vendas.produto_id),
                      oferta_id = COALESCE(excluded.oferta_id, vendas.oferta_id),
                      oferta_nome = COALESCE(excluded.oferta_nome, vendas.oferta_nome),
                      preco_base = COALESCE(excluded.preco_base, vendas.preco_base),
                      valor = COALESCE(excluded.valor, vendas.valor),
                      pagamento = COALESCE(NULLIF(excluded.pagamento, \'\'), vendas.pagamento),
                      visitante = COALESCE(vendas.visitante, excluded.visitante),
                      sck = COALESCE(vendas.sck, excluded.sck),
                      src = COALESCE(vendas.src, excluded.src),
                      utm_source = COALESCE(vendas.utm_source, excluded.utm_source),
                      utm_medium = COALESCE(vendas.utm_medium, excluded.utm_medium),
                      utm_campaign = COALESCE(vendas.utm_campaign, excluded.utm_campaign),
                      utm_content = COALESCE(vendas.utm_content, excluded.utm_content),
                      utm_term = COALESCE(vendas.utm_term, excluded.utm_term),
                      referencia = COALESCE(excluded.referencia, vendas.referencia),
                      tipo = COALESCE(excluded.tipo, vendas.tipo),
                      pedido_pai = COALESCE(excluded.pedido_pai, vendas.pedido_pai),
                      aprovada_em = COALESCE(excluded.aprovada_em, vendas.aprovada_em),
                      fonte = CASE WHEN vendas.fonte IN (\'webhook\', \'ambos\') THEN \'ambos\' ELSE \'api\' END')
        ->execute([$pedido, $linha['status'], $linha['produto'], $linha['valor'], $linha['pagamento'], $criada, agora_utc(),
            $visitante, $sck, $campo('src'), $campo('utm_source'), $campo('utm_medium'), $campo('utm_campaign'), $campo('utm_content'), $campo('utm_term'),
            $linha['referencia'], $linha['tipo'], $linha['pedido_pai'], $linha['aprovada_em'], $liquido,
            $produtoId, $ofertaIdInterno, $ofertaNome, $precoBase]);

    if (!$antes) {
        return 'nova';
    }
    $mudou = (string)$antes['status'] !== $linha['status']
        || ($antes['fonte'] !== 'ambos' && $antes['fonte'] !== 'api')
        || $antes['referencia'] === null || $antes['tipo'] === null;
    return $mudou ? 'atualizada' : 'igual';
}

// ---------------------------------------------------------------- historico
// A busca normal le os ultimos 89 dias. O historico volta no tempo, uma janela de 89 dias por
// passo (a API nao limita quao antigo, so o tamanho da janela), ate o comeco das vendas:
// KIWIFY_HIST_VAZIAS janelas seguidas sem venda ou KIWIFY_HIST_PISO. Grava como a busca normal,
// sem o aviso de venda nova. Roda em segundo plano (sincronizar.php, com o painel aberto, e o
// cron.php), com a mesma trava da busca normal. Estado nos ajustes:
//   kiwify_hist_ate     ate onde (para tras) ja buscou, Y-m-d em UTC; as janelas sao [ate - 89, ate)
//   kiwify_hist_pagina  pagina em que a janela parou (janela com mais de 3.000 vendas)
//   kiwify_hist_vazias  janelas seguidas sem venda
//   kiwify_hist_fim     quando terminou: o historico esta completo
//   kiwify_hist_erro    o ultimo erro (a busca tenta de novo no proximo passo)
function kiwify_historico_pendente(): bool
{
    return kiwify_api_chave() !== null && !ajuste('kiwify_hist_fim');
}

// Para a tela (Integracoes): ate onde buscou, se terminou e a venda mais antiga guardada
function kiwify_historico_estado(): array
{
    $primeira = track_db()->query('SELECT MIN(recebida_em) FROM vendas WHERE fonte IS NULL OR fonte <> \'stripe\'')->fetchColumn();
    return ['ate' => ajuste('kiwify_hist_ate'), 'fim' => ajuste('kiwify_hist_fim'), 'erro' => ajuste('kiwify_hist_erro'),
        'primeira' => $primeira ? (string)$primeira : null];
}

// Um passo: uma janela (ou as proximas paginas dela). ['ok', 'novas', 'fim'] ou o erro.
function kiwify_historico_passo(): array
{
    $k = kiwify_api_chave();
    if (!$k || ajuste('kiwify_hist_fim')) {
        return ['ok' => true, 'novas' => 0, 'fim' => true];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'erro' => 'O PHP deste servidor está sem a extensão curl.'];
    }
    $db = track_db();
    $db->exec('BEGIN IMMEDIATE');
    if (time() - (int)(ajuste('kiwify_sync_rodando') ?? 0) < 120) {
        $db->exec('COMMIT');
        return ['ok' => false, 'ocupado' => true, 'erro' => 'Já há uma busca em andamento.'];
    }
    definir_ajuste('kiwify_sync_rodando', (string)time());
    $db->exec('COMMIT');
    try {
        $utc = new DateTimeZone('UTC');
        // Comeca um dia depois do inicio da busca normal: as duas se encostam, sem buraco
        $ate = new DateTime((ajuste('kiwify_hist_ate') ?: (new DateTime('today', $utc))->modify('-' . (KIWIFY_HIST_JANELA - 1) . ' days')->format('Y-m-d')) . ' 00:00:00', $utc);
        $piso = new DateTime(KIWIFY_HIST_PISO . ' 00:00:00', $utc);
        $de = max($piso, (clone $ate)->modify('-' . KIWIFY_HIST_JANELA . ' days'));
        if ($ate <= $piso) {
            definir_ajuste('kiwify_hist_fim', agora_utc());
            return ['ok' => true, 'novas' => 0, 'fim' => true];
        }
        $t = kiwify_api_token_salvo($k);
        if (!$t['ok']) {
            definir_ajuste('kiwify_hist_erro', $t['erro'] ?? 'Não deu para entrar na API da Kiwify.');
            return $t;
        }
        $consulta = ['start_date' => kiwify_api_data($de), 'end_date' => kiwify_api_data($ate), 'view_full_sale_details' => 'true', 'page_size' => '100'];
        $r = kiwify_sync_paginas($k, $t, $consulta, false, max(1, (int)(ajuste('kiwify_hist_pagina') ?? 1)));
        if (!$r['ok']) {
            if (empty($r['adiada'])) {
                definir_ajuste('kiwify_hist_erro', $r['erro']);
            }
            return $r;
        }
        definir_ajuste('kiwify_hist_erro', null);
        if ($r['proxima']) { // a janela continua no proximo passo
            definir_ajuste('kiwify_hist_pagina', (string)$r['proxima']);
            return ['ok' => true, 'novas' => $r['novas'], 'fim' => false];
        }
        // Janela lida: a proxima e a de antes
        $vazias = $r['vistas'] || ajuste('kiwify_hist_pagina') ? 0 : (int)(ajuste('kiwify_hist_vazias') ?? 0) + 1;
        definir_ajuste('kiwify_hist_pagina', null);
        definir_ajuste('kiwify_hist_vazias', (string)$vazias);
        definir_ajuste('kiwify_hist_ate', $de->format('Y-m-d'));
        $fim = $vazias >= KIWIFY_HIST_VAZIAS || $de <= $piso;
        if ($fim) {
            definir_ajuste('kiwify_hist_fim', agora_utc());
        }
        return ['ok' => true, 'novas' => $r['novas'], 'fim' => $fim];
    } finally {
        definir_ajuste('kiwify_sync_rodando', null);
    }
}

// Uma linha para a tela: completo (desde a venda mais antiga) ou ate onde ja foi
function kiwify_historico_texto(): string
{
    $h = kiwify_historico_estado();
    $data = fn(?string $d) => $d ? (new DateTime(substr($d, 0, 10)))->format('d/m/Y') : '';
    if ($h['fim']) {
        return 'Histórico completo' . ($h['primeira'] ? ': vendas desde ' . $data($h['primeira']) : '');
    }
    return $h['ate'] ? 'Buscando o histórico de vendas: já foi até ' . $data($h['ate']) : 'Histórico de vendas: começa na próxima busca';
}
