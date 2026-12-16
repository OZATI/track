<?php
// Navegacao: de onde vem cada visita (busca, IA, redes, campanha, direto), por onde ela
// entra e o que faz na pagina. Tudo calculado na hora, a partir dos eventos que o t.js
// mandou depois do aceite: nenhuma coluna nova, nada guardado alem do que ja se guardava.
//
// Visita = paginas vistas pelo mesmo visitante, no mesmo site, sem parar por mais de 30 min.
// A origem da visita e a do primeiro PageView dela.
//
// Robos de IA nao rodam JavaScript e nao aparecem aqui: veja docs/NAVEGACAO.md.

require_once __DIR__ . '/resumo.php';

const NAVEGACAO_PAUSA = 1800; // segundos sem pagina nova que fecham a visita

const NAVEGACAO_TIPOS = [
    'ia' => ['Respostas de IA', '#8B5CF6'],
    'busca' => ['Busca orgânica', '#22C55E'],
    'redes' => ['Redes e mensagens', '#EC4899'],
    'campanha' => ['Campanha', '#F59E0B'],
    'outros' => ['Outros sites', '#0EA5E9'],
    'direto' => ['Direto ou sem origem', '#9CA3AF'],
];

// fonte => dominios de onde a visita chega (o dominio e os subdominios dele). A IA vem
// antes da busca: gemini.google.com nao e busca no Google.
const NAVEGACAO_SITES = [
    'ia' => [
        'ChatGPT' => ['chatgpt.com', 'chat.openai.com'],
        'Perplexity' => ['perplexity.ai'],
        'Gemini' => ['gemini.google.com', 'bard.google.com'],
        'Copilot' => ['copilot.microsoft.com', 'copilot.cloud.microsoft', 'copilot.com'],
        'Claude' => ['claude.ai'],
        'Grok' => ['grok.com'],
        'DeepSeek' => ['chat.deepseek.com'],
        'Meta AI' => ['meta.ai'],
        'Le Chat' => ['chat.mistral.ai'],
        'You.com' => ['you.com'],
        'Poe' => ['poe.com'],
    ],
    'busca' => [
        'Bing' => ['bing.com'],
        'DuckDuckGo' => ['duckduckgo.com'],
        'Yahoo' => ['search.yahoo.com'],
        'Ecosia' => ['ecosia.org'],
        'Brave' => ['search.brave.com'],
        'Startpage' => ['startpage.com'],
        'Qwant' => ['qwant.com'],
        'Baidu' => ['baidu.com'],
        'Google' => ['com.google.android.googlequicksearchbox'],
    ],
    'redes' => [
        'Instagram' => ['instagram.com', 'com.instagram.android'],
        'Facebook' => ['facebook.com', 'fb.me', 'messenger.com'],
        'Threads' => ['threads.net', 'threads.com'],
        'LinkedIn' => ['linkedin.com', 'lnkd.in', 'com.linkedin.android'],
        'X' => ['x.com', 'twitter.com', 't.co'],
        'TikTok' => ['tiktok.com'],
        'YouTube' => ['youtube.com', 'youtu.be'],
        'Reddit' => ['reddit.com'],
        'Pinterest' => ['pinterest.com'],
        'WhatsApp' => ['whatsapp.com', 'wa.me', 'com.whatsapp'],
        'Telegram' => ['t.me', 'telegram.org', 'org.telegram.messenger'],
    ],
];

// utm_source (minusculo) => [tipo, fonte], quando o link veio etiquetado e nao e anuncio
const NAVEGACAO_ETIQUETAS = [
    'chatgpt.com' => ['ia', 'ChatGPT'], 'chatgpt' => ['ia', 'ChatGPT'], 'openai' => ['ia', 'ChatGPT'],
    'perplexity' => ['ia', 'Perplexity'], 'perplexity.ai' => ['ia', 'Perplexity'],
    'gemini' => ['ia', 'Gemini'], 'gemini.google.com' => ['ia', 'Gemini'],
    'copilot' => ['ia', 'Copilot'], 'copilot.com' => ['ia', 'Copilot'], 'copilot.microsoft.com' => ['ia', 'Copilot'],
    'claude' => ['ia', 'Claude'], 'claude.ai' => ['ia', 'Claude'],
    'grok' => ['ia', 'Grok'], 'grok.com' => ['ia', 'Grok'],
    'google' => ['busca', 'Google'], 'bing' => ['busca', 'Bing'], 'duckduckgo' => ['busca', 'DuckDuckGo'],
    'instagram' => ['redes', 'Instagram'], 'ig' => ['redes', 'Instagram'],
    'facebook' => ['redes', 'Facebook'], 'fb' => ['redes', 'Facebook'],
    'threads' => ['redes', 'Threads'], 'linkedin' => ['redes', 'LinkedIn'],
    'twitter' => ['redes', 'X'], 'x' => ['redes', 'X'], 'tiktok' => ['redes', 'TikTok'],
    'youtube' => ['redes', 'YouTube'], 'reddit' => ['redes', 'Reddit'], 'pinterest' => ['redes', 'Pinterest'],
    'whatsapp' => ['redes', 'WhatsApp'], 'telegram' => ['redes', 'Telegram'],
];

// O host e o dominio dado ou um subdominio dele (notchatgpt.com nao conta)
function navegacao_no_dominio(string $host, string $dominio): bool
{
    return $host === $dominio || str_ends_with($host, '.' . $dominio);
}

// Origem de uma visita: [tipo (chave de NAVEGACAO_TIPOS), fonte]. $referrer vem como o
// coletar.php grava: host e caminho, sem esquema. $dominio e o site visitado.
function navegacao_origem(?string $source, ?string $medium, ?string $campaign, ?string $referrer, string $dominio): array
{
    $src = mb_strtolower(trim((string)$source));
    $med = mb_strtolower(trim((string)$medium));
    $etiqueta = NAVEGACAO_ETIQUETAS[$src] ?? null;
    // O ChatGPT poe utm_source=chatgpt.com nos links que cita
    if ($etiqueta && $etiqueta[0] === 'ia') {
        return $etiqueta;
    }
    $pago = preg_match('/^(cpc|ppc|cpm|ads?|paid.*|display|pago)$/', $med) || preg_match('/ads$/', $src);
    if ($pago || trim((string)$campaign) !== '') {
        return ['campanha', $src !== '' ? mb_substr($src, 0, 60) : 'sem source'];
    }
    if ($src !== '') {
        return $etiqueta ?? ['campanha', mb_substr($src, 0, 60)];
    }

    $host = preg_replace('/^www\./', '', strtolower(explode('/', (string)$referrer, 2)[0]));
    if ($host === '') {
        return ['direto', 'Sem origem'];
    }
    // Referencia do proprio site: aceitou depois da primeira pagina, ou voltou apos a pausa
    if (navegacao_no_dominio($host, $dominio)) {
        return ['direto', 'Do próprio site'];
    }
    foreach (NAVEGACAO_SITES['ia'] as $fonte => $dominios) {
        foreach ($dominios as $d) {
            if (navegacao_no_dominio($host, $d)) {
                return ['ia', $fonte];
            }
        }
    }
    // Google e Yandex tem um dominio por pais. So a busca: mail.google.com e outros sites.
    if (preg_match('/^google\.(com(\.[a-z]{2})?|co\.[a-z]{2}|[a-z]{2,3})$/', $host)) {
        return ['busca', 'Google'];
    }
    if (preg_match('/^yandex\.(com(\.[a-z]{2})?|[a-z]{2,3})$/', $host)) {
        return ['busca', 'Yandex'];
    }
    foreach (['busca', 'redes'] as $tipo) {
        foreach (NAVEGACAO_SITES[$tipo] as $fonte => $dominios) {
            foreach ($dominios as $d) {
                if (navegacao_no_dominio($host, $d)) {
                    return [$tipo, $fonte];
                }
            }
        }
    }
    return ['outros', mb_substr($host, 0, 100)];
}

// As visitas do periodo. Com $pagina, so as que passaram por ela.
function navegacao_visitas(PDO $db, string $de, string $ate, string $dominio, string $pagina): array
{
    $sql = "SELECT visitante, em, dominio, pagina, utm_source, utm_medium, utm_campaign, referrer
            FROM eventos WHERE nome = 'PageView' AND em >= ? AND em < ?" . ($dominio !== '' ? ' AND dominio = ?' : '')
         . ' ORDER BY visitante, dominio, em, id';
    $st = $db->prepare($sql);
    $st->execute($dominio !== '' ? [$de, $ate, $dominio] : [$de, $ate]);

    $r = ['visitas' => 0, 'paginas' => 0, 'uma' => 0, 'visitantes' => [], 'tipos' => [], 'fontes' => [], 'entradas' => []];
    $atual = null;
    $fechar = function () use (&$atual, &$r, $pagina): void {
        if ($atual === null || ($pagina !== '' && !isset($atual['vistas'][$pagina]))) {
            return;
        }
        $r['visitas']++;
        $r['paginas'] += $atual['n'];
        $r['uma'] += $atual['n'] === 1 ? 1 : 0;
        $r['visitantes'][$atual['visitante']] = true;
        [$tipo, $fonte] = $atual['origem'];
        $r['tipos'][$tipo] = ($r['tipos'][$tipo] ?? 0) + 1;
        $k = $tipo . "\n" . $fonte;
        $r['fontes'][$k] = ($r['fontes'][$k] ?? 0) + 1;
        $ent = $atual['entrada'];
        $r['entradas'][$ent] = $r['entradas'][$ent] ?? ['visitas' => 0, 'paginas' => 0];
        $r['entradas'][$ent]['visitas']++;
        $r['entradas'][$ent]['paginas'] += $atual['n'];
    };
    while ($ev = $st->fetch(PDO::FETCH_ASSOC)) {
        $t = strtotime($ev['em'] . ' UTC');
        if ($atual === null || $atual['visitante'] !== $ev['visitante'] || $atual['dominio'] !== $ev['dominio'] || $t - $atual['t'] > NAVEGACAO_PAUSA) {
            $fechar();
            $atual = [
                'visitante' => $ev['visitante'], 'dominio' => $ev['dominio'], 'n' => 0, 'vistas' => [],
                'entrada' => $ev['dominio'] . $ev['pagina'],
                'origem' => navegacao_origem($ev['utm_source'], $ev['utm_medium'], $ev['utm_campaign'], $ev['referrer'], $ev['dominio']),
            ];
        }
        $atual['t'] = $t;
        $atual['n']++;
        $atual['vistas'][$ev['pagina']] = true;
    }
    $fechar();
    $r['visitantes'] = count($r['visitantes']);
    arsort($r['fontes']);
    uasort($r['entradas'], fn($a, $b) => $b['visitas'] <=> $a['visitas']);
    return $r;
}

function navegacao_render(PDO $db, string $de, string $ate, string $dominio, string $pagina): void
{
    $r = navegacao_visitas($db, $de, $ate, $dominio, $pagina);
    $n = $r['visitas'];
    $pct = fn(int $parte) => $n ? $parte * 100 / $n : null;
    $num = fn(int $v) => number_format($v, 0, ',', '.');

    echo titulo('Navegação', 'De onde vêm as visitas, por onde entram e o que fazem. Com o aviso de cookies ligado no site, só conta quem aceitou; o que foi coletado antes disso também aparece. Robôs não entram.');
    echo '<div class="rgrade">'
        . resumo_cartao($num($n), 'Visitas', 'Uma visita termina depois de 30 minutos sem página nova.')
        . resumo_cartao($num($r['visitantes']), 'Visitantes', 'Aparelhos diferentes que fizeram pelo menos uma visita no período.')
        . resumo_cartao($n ? number_format($r['paginas'] / $n, 1, ',', '.') : '—', 'Páginas por visita', 'Páginas abertas ÷ visitas.')
        . resumo_cartao($n ? number_format($pct($r['uma']), 0) . '%' : '—', 'Visitas de uma página', 'Visitas em que a pessoa abriu uma página e não abriu outra.')
        . '</div>';

    $partes = $cores = [];
    foreach (NAVEGACAO_TIPOS as $tipo => [$rotulo, $cor]) {
        $partes[$rotulo] = $r['tipos'][$tipo] ?? 0;
        $cores[$rotulo] = $cor;
    }
    $fontes = $ias = [];
    foreach ($r['fontes'] as $k => $v) {
        [$tipo, $fonte] = explode("\n", $k, 2);
        if (count($fontes) < 15) {
            $fontes[] = [e($fonte) . ' <span class="suave">' . e(NAVEGACAO_TIPOS[$tipo][0]) . '</span>', $num($v), $pct($v)];
        }
        if ($tipo === 'ia') {
            $ias[] = [e($fonte), $num($v), $pct($v)];
        }
    }
    echo '<div class="rgrade"><section class="rc c4"><div class="rc-cab"><span>Origem das visitas</span>'
        . info('Pelo utm_source do link ou pelo site de onde a pessoa veio, na primeira página da visita. Os resumos de IA dentro do Google chegam como Google.') . '</div>'
        . ($n ? resumo_rosca($partes, $cores, 'Visitas') : '<p class="suave">Nenhuma visita no período.</p>') . '</section>'
        . '<section class="rc c4"><div class="rc-cab"><span>Vindas de IA</span>' . info('Visitas que chegaram por um link em uma resposta do ChatGPT, Perplexity, Gemini, Copilot, Claude e parecidos.') . '</div>'
        . resumo_lista_aneis($ias, 'Nenhuma visita vinda de IA no período.') . '</section>'
        . '<section class="rc c4"><div class="rc-cab"><span>Fontes</span>' . info('As 15 origens com mais visitas.') . '</div>'
        . resumo_lista_aneis($fontes, 'Nenhuma visita no período.') . '</section></div>';

    echo titulo('Páginas de entrada', 'A primeira página de cada visita.') . '<div class="tabela"><table><tr><th>Página</th><th>Visitas</th><th>% das visitas</th><th>Páginas por visita</th></tr>';
    foreach (array_slice($r['entradas'], 0, 30, true) as $pag => $l) {
        echo '<tr><td>' . e((string)$pag) . '</td><td>' . $num($l['visitas']) . '</td><td>' . e(number_format($pct($l['visitas']), 1, ',', '.') . '%') . '</td><td>' . e(number_format($l['paginas'] / $l['visitas'], 1, ',', '.')) . '</td></tr>';
    }
    if (!$r['entradas']) {
        echo '<tr><td colspan="4" class="suave">Nenhuma visita no período.</td></tr>';
    }
    echo '</table></div>';

    $cond = ' AND em >= ? AND em < ?' . ($dominio !== '' ? ' AND dominio = ?' : '') . ($pagina !== '' ? ' AND pagina = ?' : '');
    $par = array_merge([$de, $ate], $dominio !== '' ? [$dominio] : [], $pagina !== '' ? [$pagina] : []);

    $secoes = consulta($db, "SELECT dominio, pagina, detalhe, COUNT(DISTINCT visitante) AS vis FROM eventos
                             WHERE nome = 'Secao' AND detalhe IS NOT NULL$cond GROUP BY dominio, pagina, detalhe ORDER BY vis DESC, detalhe LIMIT 40", $par);
    echo titulo('Até onde rolam', 'Visitantes que chegaram a cada seção marcada com data-trk-secao (ou avisada pelo evento Secao).')
        . '<div class="tabela"><table><tr><th>Página</th><th>Seção</th><th>Visitantes</th></tr>';
    foreach ($secoes as $s) {
        echo '<tr><td>' . e($s['dominio'] . $s['pagina']) . '</td><td>' . e($s['detalhe']) . '</td><td>' . $num((int)$s['vis']) . '</td></tr>';
    }
    if (!$secoes) {
        echo '<tr><td colspan="3" class="suave">Nenhuma seção medida no período. Marque as seções da página com data-trk-secao="nome".</td></tr>';
    }
    echo '</table></div>';

    $mcp = consulta($db, "SELECT detalhe, COUNT(*) AS vezes, COUNT(DISTINCT visitante) AS vis FROM eventos
                          WHERE nome = 'WebMCP'$cond GROUP BY detalhe ORDER BY vezes DESC, detalhe LIMIT 40", $par);
    echo titulo('Ferramentas WebMCP', 'Ferramentas do site chamadas por um agente de IA no navegador. Só o nome da ferramenta: o que foi escrito nela não sai da página.')
        . '<div class="tabela"><table><tr><th>Ferramenta</th><th>Chamadas</th><th>Visitantes</th></tr>';
    foreach ($mcp as $m) {
        echo '<tr><td>' . e((string)$m['detalhe']) . '</td><td>' . $num((int)$m['vezes']) . '</td><td>' . $num((int)$m['vis']) . '</td></tr>';
    }
    if (!$mcp) {
        echo '<tr><td colspan="3" class="suave">Nenhuma chamada no período.</td></tr>';
    }
    echo '</table></div>';
}
