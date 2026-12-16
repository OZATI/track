<?php
// Aceite por site: quais sites so medem depois do Aceitar do aviso de cookies.
//
// Guardado no banco (ajustes, chave aceite_por_site), como {"host": true|false}, host sem www.
// true = espera o Aceitar; false = mede sem esperar, como antes do aviso existir.
// Site que nao esta no mapa (cadastrado depois) espera o Aceitar.

// Na atualizacao de um painel que ja estava no ar, os sites ja cadastrados continuam medindo
// como mediam. Estes entram esperando o Aceitar.
const ACEITE_DESDE_JA = ['ozati.co', 'nave.ozati.co'];

function aceite_host(string $host): string
{
    return preg_replace('/^www\./', '', strtolower($host));
}

// Os sites cadastrados (config.php, origens), um por host
function aceite_cadastrados(): array
{
    $hosts = [];
    foreach ((array)((track_config() ?? [])['origens'] ?? []) as $o) {
        $h = aceite_host((string)parse_url((string)$o, PHP_URL_HOST));
        if ($h !== '') {
            $hosts[$h] = true;
        }
    }
    return array_map('strval', array_keys($hosts));
}

// O mapa host => espera o Aceitar. Na primeira leitura depois da atualizacao, e gravado com os
// sites cadastrados naquele momento; $instalacaoNova grava todos esperando o Aceitar.
function aceite_mapa(bool $instalacaoNova = false): array
{
    $v = ajuste('aceite_por_site');
    if ($v === null) {
        $inicial = [];
        foreach (aceite_cadastrados() as $h) {
            $inicial[$h] = $instalacaoNova || in_array($h, ACEITE_DESDE_JA, true);
        }
        // OR IGNORE: dois pedidos ao mesmo tempo nao trocam o que o primeiro gravou
        track_db()->prepare('INSERT OR IGNORE INTO ajustes (chave, valor) VALUES (?, ?)')
            ->execute(['aceite_por_site', json_encode((object)$inicial)]);
        $v = ajuste('aceite_por_site');
    }
    $m = json_decode((string)$v, true);
    return is_array($m) ? $m : [];
}

// Na duvida (site fora do mapa ou valor estranho), espera o Aceitar
function aceite_exigido(string $host): bool
{
    return (aceite_mapa()[aceite_host($host)] ?? true) !== false;
}

function aceite_salvar(array $exige): void
{
    $m = aceite_mapa();
    foreach (aceite_cadastrados() as $h) {
        if (array_key_exists($h, $exige)) {
            $m[$h] = (bool)$exige[$h];
        }
    }
    definir_ajuste('aceite_por_site', json_encode((object)$m));
}
