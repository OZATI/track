<?php
// Contas da Stripe: apelido, segredo do webhook e (opcional) chave restrita so leitura.
// Segredo e chave ficam na configuracao, FORA da pasta publica, e nunca voltam para a tela.

require __DIR__ . '/lib/util.php';
require __DIR__ . '/lib/layout.php';
require_once __DIR__ . '/lib/stripe_sync.php';
require_once __DIR__ . '/lib/integracoes.php';

exigir_login('integracoes');
$erros = [];
$aviso = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $cfg = track_config();
    $contas = stripe_contas();
    $acao = (string)($_POST['acao'] ?? '');
    $apelido = strtolower(trim((string)($_POST['apelido'] ?? '')));

    if (!csrf_valido()) {
        $erros[] = 'Sessão expirada. Recarregue a página.';
    } elseif (!dentro_do_limite('stripe-api:' . ip_conexao(), 20, 600)) {
        $erros[] = 'Muitas tentativas. Espere alguns minutos.';
    } elseif (!stripe_apelido_valido($apelido)) {
        $erros[] = 'O apelido da conta leva só letras minúsculas, números e hífen (ex.: brasil, eua).';
    } elseif ($acao === 'salvar') {
        $antes = $contas[$apelido] ?? null;
        $nome = texto($_POST['nome'] ?? '', 60) ?: ($antes['nome'] ?? $apelido);
        $whsec = trim((string)($_POST['whsec'] ?? '')) ?: (string)($antes['whsec'] ?? '');
        $rk = trim((string)($_POST['rk'] ?? '')) ?: (string)($antes['rk'] ?? '');
        $live = ($_POST['modo'] ?? 'teste') === 'real';
        // A mesma conta em dois apelidos contaria cada venda duas vezes
        $repetida = false;
        foreach ($contas as $outro => $o) {
            if ((string)$outro !== $apelido && (($rk !== '' && $rk === (string)($o['rk'] ?? '')) || ($whsec !== '' && $whsec === (string)($o['whsec'] ?? '')))) {
                $repetida = true;
            }
        }
        if (preg_match('/^sk_/', $rk)) {
            $erros[] = 'Essa é a chave secreta (sk_), que pode mexer no dinheiro da conta. Crie uma chave restrita (rk_) só com leitura. Nada foi salvo.';
        } elseif ($rk !== '' && !stripe_chave_valida($rk)) {
            $erros[] = 'A chave restrita começa com rk_live_ ou rk_test_. Nada foi salvo.';
        } elseif ($rk !== '' && str_starts_with($rk, 'rk_live_') !== $live) {
            $erros[] = 'A chave é do modo ' . (str_starts_with($rk, 'rk_live_') ? 'real' : 'de teste') . ' e a conta está marcada como ' . ($live ? 'real' : 'de teste') . '. Nada foi salvo.';
        } elseif (!stripe_segredo_valido($whsec)) {
            $erros[] = 'O segredo do webhook começa com whsec_. Copie na Stripe, na página do endpoint. Nada foi salvo.';
        } elseif ($repetida) {
            $erros[] = 'Essa chave ou esse segredo de webhook já está em outra conta do painel. Cada conta da Stripe entra uma vez só. Nada foi salvo.';
        } elseif ($antes && !empty($antes['livemode']) !== $live) {
            $erros[] = 'Essa conta já existe no outro modo. Use outro apelido (ex.: ' . $apelido . '-teste), para venda de teste não se misturar com venda real.';
        } else {
            try {
                if ($rk !== '' && $rk !== (string)($antes['rk'] ?? '')) {
                    stripe_api_testar($rk);
                }
                // Relida agora: o teste da chave demora, e regravar a config de antes dele desfaria
                // o que mudou no meio (usuario removido, senha trocada, acesso retirado)
                if (function_exists('opcache_invalidate')) {
                    @opcache_invalidate(track_arquivo_config(), true);
                }
                $cfg = track_config(true);
                if (!$cfg) {
                    throw new RuntimeException('Não foi possível ler a configuração do painel.');
                }
                $cfg['stripe_contas'][$apelido] = ['nome' => $nome, 'whsec' => $whsec, 'rk' => $rk, 'livemode' => $live,
                    'salva_em' => agora_utc(), 'salva_por' => usuario_atual()];
                if (track_salvar_config($cfg)) {
                    if ($rk !== (string)($antes['rk'] ?? '')) {
                        stripe_sync_zerar($apelido);
                    }
                    $aviso = 'Conta salva.' . ($rk !== '' ? ' Ao abrir o painel, ele busca as vendas dessa conta.' : ' Sem chave de leitura, as vendas chegam só pelo webhook, sem taxa nem líquido.');
                } else {
                    $erros[] = 'Não foi possível gravar a configuração. Confira as permissões de ' . track_pasta_dados() . '.';
                }
            } catch (RuntimeException $e) {
                $erros[] = $e->getMessage() . ' Nada foi salvo.';
            }
        }
    } elseif ($acao === 'testar') {
        $rk = (string)($contas[$apelido]['rk'] ?? '');
        if (!stripe_chave_valida($rk)) {
            $erros[] = 'Essa conta não tem chave de leitura salva.';
        } else {
            try {
                stripe_api_testar($rk);
                $aviso = 'Conexão OK: a chave lê cobranças, faturas, reembolsos, contestações e produtos.';
            } catch (RuntimeException $e) {
                $erros[] = $e->getMessage();
            }
        }
    } elseif ($acao === 'remover') {
        unset($cfg['stripe_contas'][$apelido]);
        if (track_salvar_config($cfg)) {
            stripe_sync_zerar($apelido);
            $aviso = 'Conta removida do painel; as vendas já guardadas ficam. Apague também o webhook e a chave na Stripe, se não for usar mais.';
        } else {
            $erros[] = 'Não foi possível gravar a configuração. Confira as permissões de ' . track_pasta_dados() . '.';
        }
    } else {
        $erros[] = 'Ação inválida.';
    }
}

$contas = stripe_contas();
$base = (https() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? '') . rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/\\');
pagina_inicio('Stripe');
casca_inicio('integracoes');
?>
<?php integracoes_topo('vendas', 'Stripe'); ?>
<main>
  <?php foreach ($erros as $erro): ?><p class="erro"><?= e($erro) ?></p><?php endforeach; ?>
  <?php if ($aviso): ?><p class="aviso-ok"><?= e($aviso) ?></p><?php endif; ?>

  <?php foreach ($contas as $slug => $c): $slug = (string)$slug; $s = stripe_sync_estado($slug); ?>
  <section class="cartao">
    <h2><?= e($c['nome'] ?? $slug) ?> <span class="selo <?= !empty($c['livemode']) ? 'ok' : 'alerta' ?>"><?= !empty($c['livemode']) ? 'Modo real' : 'Modo de teste' ?></span></h2>
    <div class="tabela"><table>
      <tr><th>Apelido</th><td><code><?= e($slug) ?></code></td></tr>
      <tr><th>Segredo do webhook</th><td class="suave">guardado, não aparece mais</td></tr>
      <tr><th>Chave de leitura</th><td><?= empty($c['rk']) ? '<span class="suave">sem chave: só o webhook, sem taxa nem líquido</span>' : '<code>' . e(substr((string)$c['rk'], 0, 8) . '…' . substr((string)$c['rk'], -4)) . '</code>' ?></td></tr>
      <?php if (!empty($c['rk'])): ?>
      <tr><th>Última busca</th><td><?= $s['ok_em'] ? e(data_local($s['ok_em'], 'd/m/Y H:i')) : '<span class="suave">ainda não feita</span>' ?><?= $s['erro'] ? '<br><span class="erro">' . e($s['erro']) . '</span>' : '' ?></td></tr>
      <tr><th>Histórico</th><td><?= $s['historico'] ? 'Completo' : '<span class="suave">em andamento ou ainda não começou</span>' ?></td></tr>
      <?php endif; ?>
      <tr><th>Salva</th><td><?= e(data_local($c['salva_em'] ?? null, 'd/m/Y H:i')) ?> <span class="suave">por <?= e($c['salva_por'] ?? '') ?></span></td></tr>
    </table></div>
    <details><summary>Endereço do webhook desta conta</summary>
      <pre><?= e($base . '/stripe.php?conta=' . $slug) ?></pre>
      <p class="suave">Na Stripe: <strong>Desenvolvedores → Webhooks → Adicionar destino</strong>, com esse endereço e os eventos:</p>
      <pre><?= e(implode("\n", STRIPE_EVENTOS)) ?></pre>
    </details>
    <form method="post" action="stripe-api.php" class="linha-botoes">
      <input type="hidden" name="csrf" value="<?= e(token_csrf()) ?>">
      <input type="hidden" name="apelido" value="<?= e($slug) ?>">
      <?php if (!empty($c['rk'])): ?><button type="submit" name="acao" value="testar">Testar conexão</button><?php endif; ?>
      <button type="submit" name="acao" value="remover" class="discreto">Remover conta</button>
    </form>
  </section>
  <?php endforeach; ?>

  <section class="cartao">
    <h2><?= $contas ? 'Ligar outra conta ou trocar uma chave' : 'Ligar uma conta da Stripe' ?></h2>
    <p class="suave">Uma conta por país ou empresa, cada uma com o seu apelido. Para trocar o segredo ou a chave de uma conta, repita o apelido dela; campo em branco fica como está.
      A chave é <strong>restrita (rk_) e só de leitura</strong>: Cobranças, Sessões de checkout, Faturas, Reembolsos, Contestações, Preços, Produtos e Transações de saldo, todos em "Leitura". O painel nunca aceita a chave secreta (sk_).</p>
    <form method="post" action="stripe-api.php" autocomplete="off">
      <input type="hidden" name="csrf" value="<?= e(token_csrf()) ?>">
      <input type="hidden" name="acao" value="salvar">
      <label>Apelido <input type="text" name="apelido" autocapitalize="none" spellcheck="false" placeholder="brasil" required></label>
      <label>Nome na tela <input type="text" name="nome" placeholder="OZATI Brasil"></label>
      <label>Modo <select name="modo"><option value="teste">Teste (sandbox)</option><option value="real">Real</option></select></label>
      <label>Segredo do webhook (whsec_) <input type="password" name="whsec" autocomplete="off" spellcheck="false"></label>
      <label>Chave restrita de leitura (rk_, opcional) <input type="password" name="rk" autocomplete="off" spellcheck="false"></label>
      <button type="submit">Conferir e salvar</button>
    </form>
  </section>

  <section class="cartao">
    <h2><?= com_info('Como a venda se liga à visita', 'O t.js coloca client_reference_id=trk_<visitante> nos links buy.stripe.com, só depois de a pessoa aceitar a medição. A Stripe devolve esse código na venda.') ?></h2>
    <p class="suave">Venda em real, no modo real, entra em Vendas e nos totais em R$. Venda em outra moeda aparece em <strong>Vendas → Stripe</strong>, com o total por moeda e, quando a Stripe informa, uma estimativa em R$. Venda de teste nunca entra nos totais.
      O negócio de cada venda (para o filtro) vem de <code>metadata.negocio</code> no produto ou no preço, na Stripe.</p>
  </section>
</main>
<?php
casca_fim();
pagina_fim();
