<?php
// Vendas da Stripe na aba Vendas: total por moeda (a conversao para R$ e so estimativa, a da propria
// Stripe), filtro por negocio e por conta. Nada do comprador aparece: a tabela nao o tem.

require_once __DIR__ . '/stripe.php';

function stripe_secao(PDO $db, string $periodo, array $parLink): void
{
    if (!(int)$db->query('SELECT COUNT(*) FROM stripe_vendas WHERE valor > 0')->fetchColumn() && !stripe_contas()) {
        return;
    }
    $temReal = (int)$db->query('SELECT COUNT(*) FROM stripe_vendas WHERE valor > 0 AND livemode = 1')->fetchColumn() > 0;
    $modo = $_GET['modo'] ?? ($temReal ? 'real' : 'teste');
    $modo = $modo === 'teste' ? 'teste' : 'real';
    $negocio = is_string($_GET['negocio'] ?? null) ? $_GET['negocio'] : '';
    $conta = is_string($_GET['conta'] ?? null) ? $_GET['conta'] : '';
    $negocios = $db->query('SELECT DISTINCT negocio FROM stripe_vendas WHERE negocio IS NOT NULL ORDER BY negocio')->fetchAll(PDO::FETCH_COLUMN);
    $contas = $db->query('SELECT DISTINCT conta FROM stripe_vendas ORDER BY conta')->fetchAll(PDO::FETCH_COLUMN);
    $negocio = $negocio === '-' || in_array($negocio, $negocios, true) ? $negocio : '';
    $conta = in_array($conta, $contas, true) ? $conta : '';

    [$de, $ate] = periodo_utc($periodo);
    $onde = 'valor > 0 AND livemode = ? AND criada_em >= ? AND criada_em < ?';
    $par = [$modo === 'real' ? 1 : 0, $de, $ate];
    if ($negocio === '-') {
        $onde .= ' AND negocio IS NULL';
    } elseif ($negocio !== '') {
        $onde .= ' AND negocio = ?';
        $par[] = $negocio;
    }
    if ($conta !== '') {
        $onde .= ' AND conta = ?';
        $par[] = $conta;
    }
    $st = $db->prepare("SELECT * FROM stripe_vendas WHERE $onde ORDER BY criada_em DESC");
    $st->execute($par);
    $linhas = $st->fetchAll(PDO::FETCH_ASSOC);

    $porMoeda = [];
    $estimativa = 0;
    $semConversao = 0;
    $aprovadas = 0;
    foreach ($linhas as $v) {
        if ($v['status'] !== 'paid') {
            continue;
        }
        $aprovadas++;
        $m = $v['moeda'];
        $porMoeda[$m] ??= ['valor' => 0, 'n' => 0];
        $porMoeda[$m]['valor'] += (int)$v['valor'] - (int)$v['reembolsado'];
        $porMoeda[$m]['n']++;
        $brl = stripe_liquido_brl($v);
        if ($brl === null) {
            $semConversao++;
        } else {
            $estimativa += $brl;
        }
    }
    ksort($porMoeda);

    echo '<h2 id="stripe" class="secao-titulo">Stripe</h2>';
    echo '<form method="get" action="./" class="linha-botoes stripe-filtros">';
    foreach (['aba' => 'vendas', 'periodo' => $periodo] as $k => $valor) {
        echo '<input type="hidden" name="' . e($k) . '" value="' . e($valor) . '">';
    }
    $opcoes = function (string $nome, string $rotulo, array $itens, string $atual): void {
        echo '<label>' . e($rotulo) . ' <select name="' . e($nome) . '">';
        foreach ($itens as $valor => $texto) {
            echo '<option value="' . e((string)$valor) . '"' . ((string)$valor === $atual ? ' selected' : '') . '>' . e($texto) . '</option>';
        }
        echo '</select></label>';
    };
    $opcoes('negocio', 'Negócio', ['' => 'Todos'] + array_combine($negocios, $negocios) + ['-' => 'Sem negócio'], $negocio);
    if (count($contas) > 1) {
        $opcoes('conta', 'Conta', ['' => 'Todas'] + array_combine($contas, $contas), $conta);
    }
    $opcoes('modo', 'Modo', ['real' => 'Vendas reais', 'teste' => 'Vendas de teste'], $modo);
    echo '<button type="submit">Filtrar</button></form>';
    if ($modo === 'teste') {
        echo '<p class="suave"><span class="selo alerta">Teste</span> Vendas do modo de teste da Stripe. Não entram em nenhum total do painel.</p>';
    }

    $cartoes = [];
    foreach ($porMoeda as $m => $t) {
        $cartoes[] = cartao_kpi('Pago em ' . $m, stripe_dinheiro($t['valor'], $m), $t['n'] . ($t['n'] === 1 ? ' venda' : ' vendas') . ', já sem reembolsos', 'carteira');
    }
    if ($aprovadas > $semConversao) {
        $cartoes[] = cartao_kpi('Líquido em R$ (estimativa)', '≈ ' . reais($estimativa), 'pela conversão da Stripe, depois das taxas' . ($semConversao ? '; ' . $semConversao . ' sem conversão ficaram de fora' : ''), 'calendario');
    }
    if (!$cartoes) {
        $cartoes[] = cartao_kpi('Vendas pagas', '0', 'no período e no filtro', 'vendas');
    }
    echo cartoes_kpi($cartoes);

    echo tabela_card_inicio('vendas-stripe', 'Vendas na Stripe', count($linhas), ['icone' => 'vendas', 'classe' => 'lista', 'busca' => 'Buscar negócio, produto ou pedido',
            'dica' => 'Valor na moeda em que o comprador pagou. A estimativa em R$ é o líquido que a Stripe calculou na conversão dela; sem ela, fica em branco. Sem nome, e-mail ou documento do comprador.'])
        . '<table><thead><tr><th>Quando</th><th data-filtro data-col="negocio">Negócio</th><th data-filtro data-col="produto">Produto</th><th data-col="valor">Valor</th><th data-filtro data-col="moeda">Moeda</th><th data-col="liquido">Líquido em R$</th><th data-filtro data-col="situacao">Situação</th><th data-filtro data-col="tipo">Tipo</th><th data-filtro data-col="conta">Conta</th><th data-secundaria data-col="visitante">Visitante</th></tr></thead><tbody>';
    $tipos = ['avulsa' => 'Compra única', 'assinatura' => 'Assinatura', 'renovacao' => 'Renovação'];
    foreach (array_slice($linhas, 0, 500) as $v) {
        [$sit, $cls] = situacao(['status' => $v['status'], 'evento' => null]);
        $brl = stripe_liquido_brl($v);
        $liquido = $brl === null || $v['status'] !== 'paid' ? '<span class="suave">—</span>'
            : e(($v['moeda'] === 'BRL' ? '' : '≈ ') . reais($brl)) . ($v['moeda'] === 'BRL' ? '' : ' <span class="suave">estimativa</span>');
        $valor = e(stripe_dinheiro((int)$v['valor'], $v['moeda']));
        if ($v['reembolsado'] > 0 && $v['status'] === 'paid') {
            $valor .= ' <span class="suave">(' . e(stripe_dinheiro((int)$v['reembolsado'], $v['moeda'])) . ' devolvidos)</span>';
        }
        $vis = $v['visitante']
            ? '<a href="' . e(link_visitante($v['visitante'], $parLink)) . '">' . e(substr($v['visitante'], 0, 8)) . '</a>'
            : '<span class="suave">—</span>';
        echo '<tr><td>' . e(data_local($v['criada_em'])) . '</td><td>' . e($v['negocio'] ?? '—') . '</td><td' . ($v['produto'] !== null ? ' data-produto-privado' : '') . '>' . e($v['produto'] ?? '—') . '</td>'
            . '<td>' . $valor . '</td><td>' . e($v['moeda']) . '</td><td>' . $liquido . '</td><td><span class="selo ' . $cls . '">' . e($sit) . '</span></td>'
            . '<td>' . e($tipos[$v['tipo']] ?? $v['tipo']) . '</td><td>' . e($v['conta']) . '</td><td>' . $vis . '</td></tr>';
    }
    if (!$linhas) {
        echo '<tr><td colspan="10" class="suave">Nenhuma venda da Stripe no período e no filtro.</td></tr>';
    }
    echo '</tbody></table>' . tabela_card_fim('venda', 'vendas');
}

// Liquido em centavos de real, quando a conta recebe em real (balance_transaction em BRL), menos o
// reembolso na mesma proporcao. null = sem conversao.
function stripe_liquido_brl(array $v): ?int
{
    if ($v['bt_moeda'] !== 'BRL' || $v['bt_liquido'] === null || $v['valor'] <= 0) {
        return null;
    }
    $devolvido = $v['reembolsado'] > 0 ? (int)round((int)$v['reembolsado'] * ((int)$v['bt_liquido'] + (int)$v['bt_taxa']) / (int)$v['valor']) : 0;
    return (int)$v['bt_liquido'] - $devolvido;
}
