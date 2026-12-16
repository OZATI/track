<?php
// Configuracoes do UTM (aba Configuracoes, no canto direito das abas do painel): instalar o painel
// como app, as notificacoes de venda e de relatorio (lib/push.php) e o teto do orcamento pela Meta.
// As preferencias sao por usuario; a inscricao e por aparelho (notificacoes.php, pelo painel.js).
// Foto, senha, aparencia e Sair sao do admin inteiro: ficam em Minha conta (conta.php).

require __DIR__ . '/lib/util.php';
require __DIR__ . '/lib/layout.php';
require_once __DIR__ . '/lib/push.php';
require_once __DIR__ . '/lib/orcamento.php';
require_once __DIR__ . '/lib/aceite.php';

exigir_login();

$usuario = (string)usuario_atual();
$erros = [];
$aviso = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!csrf_valido()) {
        $erros[] = 'Sessão expirada. Recarregue a página.';
    } elseif (($_POST['acao'] ?? '') === 'salvar') {
        push_salvar_prefs($usuario, [
            'aprovadas' => ($_POST['aprovadas'] ?? '') === '1', 'pendentes' => ($_POST['pendentes'] ?? '') === '1',
            'valor' => ($_POST['valor'] ?? '') === '1', 'produto' => ($_POST['produto'] ?? '') === '1',
            'campanha' => ($_POST['campanha'] ?? '') === '1', 'canal' => ($_POST['canal'] ?? '') === '1', 'nome' => ($_POST['nome'] ?? '') === '1',
            'relatorio_horas' => (array)($_POST['horas'] ?? []), 'relatorio_padrao' => (string)($_POST['padrao'] ?? ''),
        ]);
        $nome = texto($_POST['app_nome'] ?? '', 30);
        $cfg = track_config();
        if ($nome !== '' && $nome !== ($cfg['app_nome'] ?? '')) {
            $cfg['app_nome'] = $nome;
            track_salvar_config($cfg);
        }
        $aviso = 'Configurações salvas.';
    } elseif (($_POST['acao'] ?? '') === 'teto') {
        // Teto do orcamento pelo painel: vale para todos (e da conta, nao do usuario)
        $teto = fin_centavos((string)($_POST['teto'] ?? ''));
        if ($teto === null || $teto < ORC_MINIMO) {
            $erros[] = 'Teto inválido. Use um valor em reais, como 300,00.';
        } else {
            definir_ajuste('orcamento_teto', (string)$teto);
            $aviso = 'Teto do orçamento salvo: ' . reais($teto) . ' por dia.';
        }
    } elseif (($_POST['acao'] ?? '') === 'marco') {
        $data = trim((string)($_POST['data_mudanca'] ?? ''));
        $mudou = texto($_POST['o_que_mudou'] ?? '', 100);
        if ($data !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $data)) {
            $erros[] = 'Data da mudança inválida. Use o formato AAAA-MM-DD.';
        } else {
            definir_ajuste('data_mudanca', $data !== '' ? $data : null);
            definir_ajuste('o_que_mudou', $mudou !== '' ? $mudou : null);
            $aviso = 'Marco da mudança salvo.';
        }
    } elseif (($_POST['acao'] ?? '') === 'aceite') {
        if (!usuario_pode('integracoes')) {
            http_response_code(403);
            $erros[] = 'Só quem tem acesso a Integrações muda o aceite dos sites.';
        } else {
            $exige = [];
            $recebidos = is_array($_POST['exige'] ?? null) ? $_POST['exige'] : [];
            foreach (aceite_cadastrados() as $h) {
                $v = $recebidos[$h] ?? null;
                if ($v === '1' || $v === '0') {
                    $exige[$h] = $v === '1';
                }
            }
            aceite_salvar($exige);
            $aviso = 'Aceite dos sites salvo.';
        }
    }
}

$p = push_prefs($usuario);
$aparelhos = push_aparelhos($usuario);
$cronUltimo = ajuste('cron_ultimo');
$cronVivo = $cronUltimo && strtotime($cronUltimo . ' UTC') >= time() - 20 * 60;
$exemplo = ['pedido' => 'exemplo', 'produto' => 'Produto Exemplo 2.0', 'valor' => 6700, 'pagamento' => 'pix',
    'utm_source' => 'MetaAds', 'utm_medium' => 'conjunto|111', 'utm_term' => 'Instagram_Reels', 'utm_campaign' => 'TL 1|120120'];
$previaVenda = push_msg_venda($exemplo, 'aprovada', ['aprovadas' => true] + $p);
$previaRelatorio = push_com_nome(relatorio_msg(['fat' => 71062, 'vendas' => 9, 'gasto' => 29815, 'imposto' => 3623, 'lucro' => 37624, 'roi' => 2.13], $p['relatorio_padrao'], 23), $p);
$nomeApp = track_config()['app_nome'] ?? 'Painel de vendas';
$dataMudanca = ajuste('data_mudanca') ?? '';
$oQueMudou = ajuste('o_que_mudou') ?? '';

// Secoes (casca: lateral de Configuracoes, lib/casca.php): cada cartao e uma secao, aberta por ?s=. Os cartoes das outras ficam no HTML com
// `hidden` (os formularios continuam inteiros: salvar nunca apaga o que a secao aberta nao mostra) e a gravacao e a mesma de antes.
$secao = casca_config_atual();
if ($secao === 'aceite' && !usuario_pode('integracoes')) {
    $secao = 'notificacoes';
}
$de = casca_config_de();
$qs = casca_config_qs($secao, $de);
$tituloSecao = ['aparencia' => 'Aparência e tema', 'notificacoes' => 'Notificações', 'aplicativo' => 'Aplicativo', 'orcamento' => 'Orçamento pelo painel', 'marco' => 'Antes × depois', 'aceite' => 'Cookies e aceite'][$secao];
$oculta = fn(string $s) => $secao === $s ? '' : ' hidden';

// Uma opcao Mostrar/Esconder ou Habilitado/Desabilitado, com o (i)
$opcao = function (string $campo, string $rotulo, string $dica, bool $ligado, string $sim, string $nao): string {
    return '<label class="cfg-campo"><span>' . com_info($rotulo, $dica) . '</span><select name="' . e($campo) . '" data-previa>'
        . '<option value="1"' . ($ligado ? ' selected' : '') . '>' . e($sim) . '</option><option value="0"' . (!$ligado ? ' selected' : '') . '>' . e($nao) . '</option></select></label>';
};
$previa = fn(array $m) => '<div class="cfg-previa"><span class="cfg-previa-icone">' . icone('trafego', 18) . '</span><div><b>' . e($m['titulo']) . '</b>'
    . ($m['corpo'] !== '' ? '<span>' . e($m['corpo']) . '</span>' : '') . '</div></div>';

pagina_inicio('Configurações do UTM');
casca_inicio();
topo_pagina();
abas_painel('configuracoes');
?>
<main class="cfg">
  <?php foreach ($erros as $erro): ?><p class="erro"><?= e($erro) ?></p><?php endforeach; ?>
  <?php if ($aviso): ?><p class="aviso-ok"><?= e($aviso) ?></p><?php endif; ?>
  <h1 class="cfg-titulo"><?= e($tituloSecao) ?></h1>

  <div class="cfg-grade">
    <section class="cartao cas-cfg-tema"<?= $oculta('aparencia') ?>>
      <h2>Aparência e tema</h2>
      <p class="suave">Claro, escuro, pretão ou uma cor de fundo só sua. Vale para você, no admin inteiro. <b>Sistema</b> usa o tema do seu aparelho no momento em que você escolhe.</p>
      <?= tema_form('./configuracoes.php?' . $qs, admin_base()) ?>
    </section>

    <section class="cartao" data-app<?= $oculta('aplicativo') ?>>
      <h2><?= com_info('Aplicativo', 'Instala o painel como um app no celular ou no computador: abre em tela cheia, com ícone próprio, e recebe as notificações.') ?></h2>
      <p class="suave" data-app-estado>Veja abaixo como instalar neste aparelho.</p>
      <button type="button" data-instalar hidden>Instalar o app</button>
      <p class="suave" data-ios hidden>No iPhone: toque em <strong>Compartilhar</strong> e em <strong>Adicionar à Tela de Início</strong>. As notificações no iPhone só funcionam com o app instalado assim.</p>
      <p class="suave" data-outro hidden>Neste navegador, use o menu e a opção <strong>Instalar app</strong> ou <strong>Adicionar à tela inicial</strong>. No computador, o Chrome e o Edge mostram o botão de instalar na barra de endereço.</p>
    </section>

    <section class="cartao" data-push<?= $oculta('notificacoes') ?>>
      <h2><?= com_info('Notificações neste aparelho', 'Liga as notificações só neste aparelho. Ligue em cada celular ou computador em que quiser receber.') ?></h2>
      <p class="suave" data-push-estado>Verificando…</p>
      <div class="linha-botoes">
        <button type="button" data-push-ligar hidden>Ligar notificações</button>
        <button type="button" data-push-testar class="discreto neutro" hidden>Enviar um teste</button>
        <button type="button" data-push-desligar class="discreto" hidden>Desligar neste aparelho</button>
      </div>
      <?php if ($aparelhos): ?>
      <p class="suave cfg-aparelhos"><?= count($aparelhos) ?> aparelho(s) seu(s) com notificações:
        <?= e(implode(', ', array_map(fn($a) => ($a['aparelho'] ?: 'aparelho') . ' (desde ' . data_local($a['criado_em'], 'd/m') . ')', $aparelhos))) ?></p>
      <?php endif; ?>
    </section>

    <form method="post" action="configuracoes.php?<?= e($qs) ?>" class="cartao"<?= $oculta('orcamento') ?>>
      <h2><?= com_info('Orçamento pelo painel', 'O maior orçamento diário que alguém pode pôr numa campanha ou conjunto pelo painel, na hora ou numa programação. Vale para todos os usuários. Para mudar o orçamento por aqui, o token da API Meta precisa de ads_management.') ?></h2>
      <input type="hidden" name="csrf" value="<?= e(token_csrf()) ?>"><input type="hidden" name="acao" value="teto">
      <label class="cfg-campo"><span>Teto por dia (R$)</span><input name="teto" inputmode="decimal" value="<?= e(number_format(orc_teto() / 100, 2, ',', '.')) ?>"></label>
      <p class="suave"><?= gestor_pode_editar() ? 'O token da API Meta pode mudar o orçamento.' : 'O token da API Meta só lê: gere um com ads_management em Integrações → Meta Ads para mudar o orçamento por aqui.' ?></p>
      <button type="submit">Salvar teto</button>
    </form>

    <form method="post" action="configuracoes.php?<?= e($qs) ?>" class="cartao"<?= $oculta('marco') ?>>
      <h2><?= com_info('Antes × depois (Marco de mudança)', 'Data de uma mudança importante no site ou na oferta para comparar os resultados antes e depois no Resumo.') ?></h2>
      <input type="hidden" name="csrf" value="<?= e(token_csrf()) ?>"><input type="hidden" name="acao" value="marco">
      <label class="cfg-campo"><span>Data da mudança</span><input type="date" name="data_mudanca" value="<?= e($dataMudanca) ?>" placeholder="AAAA-MM-DD"></label>
      <label class="cfg-campo"><span>O que mudou</span><input type="text" name="o_que_mudou" maxlength="100" value="<?= e($oQueMudou) ?>" placeholder="Ex.: VSL removida da /oferta/"></label>
      <button type="submit">Salvar marco</button>
    </form>

    <?php if (usuario_pode('integracoes')): $sitesAceite = aceite_cadastrados(); ?>
    <form method="post" action="configuracoes.php?<?= e($qs) ?>" class="cartao"<?= $oculta('aceite') ?>>
      <h2><?= com_info('Cookies e aceite', 'Escolha, por site, se o painel espera a pessoa tocar em Aceitar no aviso de cookies para começar a medir.') ?></h2>
      <input type="hidden" name="csrf" value="<?= e(token_csrf()) ?>"><input type="hidden" name="acao" value="aceite">
      <?php if (!$sitesAceite): ?>
      <p class="suave">Nenhum site cadastrado ainda.</p>
      <?php endif; ?>
      <?php foreach ($sitesAceite as $h): $ex = aceite_exigido($h); ?>
      <label class="cfg-campo"><span><?= e($h) ?></span><select name="exige[<?= e($h) ?>]">
        <option value="0"<?= !$ex ? ' selected' : '' ?>>Mede sem esperar</option>
        <option value="1"<?= $ex ? ' selected' : '' ?>>Espera o Aceitar</option>
      </select></label>
      <?php endforeach; ?>
      <p class="suave"><b>Espera o Aceitar:</b> nada é medido até o aviso de cookies do site avisar que a pessoa aceitou. Só ligue com o aviso já funcionando nas páginas, senão a medição desse site para.</p>
      <p class="suave"><b>Mede sem esperar:</b> mede como antes. Se o aviso do site avisar uma recusa, para e apaga o identificador.</p>
      <?php if ($sitesAceite): ?><button type="submit">Salvar</button><?php endif; ?>
    </form>
    <?php endif; ?>
  </div>

  <form method="post" action="configuracoes.php?<?= e($qs) ?>" class="cfg-grade"<?= $oculta('notificacoes') ?>>
    <input type="hidden" name="csrf" value="<?= e(token_csrf()) ?>"><input type="hidden" name="acao" value="salvar">
    <section class="cartao">
      <h2><?= com_info('Notificações de venda', 'Chegam na hora em que a venda entra no painel (pelo webhook da Kiwify ou pela busca na API).') ?></h2>
      <p class="suave">Seja avisado sempre que entrar uma venda:</p>
      <?= $opcao('aprovadas', 'Enviar vendas aprovadas', 'Avisa quando o pagamento é aprovado.', $p['aprovadas'], 'Habilitado', 'Desabilitado') ?>
      <?= $opcao('pendentes', 'Enviar vendas pendentes', 'Avisa quando alguém gera um Pix ou boleto, antes de pagar.', $p['pendentes'], 'Habilitado', 'Desabilitado') ?>
      <?= $opcao('valor', 'Valor da venda', 'Mostra o valor cobrado na notificação. Esconda se o celular fica à vista de outras pessoas.', $p['valor'], 'Mostrar', 'Esconder') ?>
      <?= $opcao('produto', 'Nome do produto', 'Mostra o produto vendido no título.', $p['produto'], 'Mostrar', 'Esconder') ?>
      <?= $opcao('canal', 'Canal da venda', 'Mostra de onde a venda veio (Instagram · anúncio, orgânico, direto...). Só o nosso painel tem.', $p['canal'], 'Mostrar', 'Esconder') ?>
      <?= $opcao('campanha', 'Campanha (utm_campaign)', 'Mostra o nome da campanha da Meta que trouxe a venda.', $p['campanha'], 'Mostrar', 'Esconder') ?>
      <?= $opcao('nome', 'Nome do painel', 'Começa o título pelo nome do app (campo Nome do app, em Notificações de relatório). Útil para quem acompanha mais de um painel no mesmo celular.', $p['nome'], 'Mostrar', 'Esconder') ?>
      <h3>Prévia</h3>
      <?= $previa($previaVenda) ?>
    </section>

    <section class="cartao">
      <h2><?= com_info('Notificações de relatório', 'Um resumo do dia nos horários escolhidos. Dependem da tarefa agendada da hospedagem (a cada 5 minutos).') ?></h2>
      <?php if (!$cronVivo): ?>
      <p class="erro">A tarefa agendada ainda não está rodando no servidor<?= $cronUltimo ? ' (última vez em ' . e(data_local($cronUltimo, 'd/m H:i')) . ')' : '' ?>: os relatórios não saem até ela ser ligada na hospedagem.</p>
      <?php endif; ?>
      <p class="suave">Horários:</p>
      <div class="cfg-horas">
        <?php foreach (PUSH_HORAS as $h): ?>
        <label class="cfg-chave"><span><?= e(($h === 8 ? 'Das 08:00 (resultado de ontem)' : 'Das ' . $h . ':00')) ?></span>
          <input type="checkbox" name="horas[]" value="<?= $h ?>"<?= in_array($h, $p['relatorio_horas'], true) ? ' checked' : '' ?>><i aria-hidden="true"></i></label>
        <?php endforeach; ?>
      </div>
      <p class="suave">Padrão da notificação:</p>
      <div class="cfg-padroes">
        <label><input type="radio" name="padrao" value="lucro"<?= $p['relatorio_padrao'] === 'lucro' ? ' checked' : '' ?>> <b>Status de lucro</b> <span class="suave">quanto lucrou até a hora</span></label>
        <label><input type="radio" name="padrao" value="detalhado"<?= $p['relatorio_padrao'] === 'detalhado' ? ' checked' : '' ?>> <b>Resumo detalhado</b> <span class="suave">faturamento, gasto, lucro, ROI e vendas</span></label>
        <label><input type="radio" name="padrao" value="criativo"<?= $p['relatorio_padrao'] === 'criativo' ? ' checked' : '' ?>> <b>Notificações criativas</b> <span class="suave">uma frase para cada horário, com o lucro e as vendas</span></label>
      </div>
      <h3>Prévia (23h)</h3>
      <?= $previa($previaRelatorio) ?>
      <label class="cfg-campo"><span><?= com_info('Nome do app', 'O nome que aparece embaixo do ícone quando o painel é instalado.') ?></span>
        <input type="text" name="app_nome" maxlength="30" value="<?= e($nomeApp) ?>"></label>
      <div class="linha-botoes"><button type="submit">Salvar</button></div>
    </section>
  </form>
</main>
<?php
casca_fim();
pagina_fim();
