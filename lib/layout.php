<?php
// HTML comum do painel. Sem framework; CSS aqui, JS em painel.js (a CSP so aceita script do proprio painel).

require_once __DIR__ . '/tema.php';
require_once __DIR__ . '/perfil.php';
require_once __DIR__ . '/admin_tela.php'; // nucleo do admin: CSS comum, barra lateral, cabecalho
require_once __DIR__ . '/componentes.php'; // cartoes com icone e a tabela inteligente
require_once __DIR__ . '/casca.php'; // lateral da secao, barra de topo e Ctrl K (padrao de interface dos paineis)


// Modo compartilhar (o olho da barra das abas), para gravar video ou mostrar a tela: o cookie vem do
// painel.js e a classe sai no <html> ja do servidor, entao os blocos censurados chegam borrados
function compartilhando(): bool
{
    return ($_COOKIE['track_compartilhar'] ?? '') === '1';
}

// Classes do <html> que vem dos cookies do painel.js: o modo compartilhar e os (i) escondidos
// (Ctrl+Shift+E). Saem do servidor para a tela ja chegar certa.
function html_classe(): string
{
    $c = array_keys(array_filter(['compartilhando' => compartilhando(), 'sem-info' => ($_COOKIE['track_sem_info'] ?? '') === '1']));
    return $c ? ' class="' . implode(' ', $c) . '"' : '';
}

function pagina_inicio(string $titulo): void
{
    header('Content-Type: text/html; charset=utf-8');
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store');
    ?><!doctype html>
<html lang="pt-BR"<?= tema_atributos() ?><?= html_classe() ?> data-bs-theme="<?= tema_escuro(tema_atual()) ? 'dark' : 'light' ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<title><?= e($titulo) ?> · <?= e((string)((track_config() ?? [])['app_nome'] ?? '') ?: 'Admin') ?></title>
<link rel="manifest" href="<?= e(admin_base()) ?>manifest.php">
<meta name="theme-color" content="<?= e(tema_atual()) ?>">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<link rel="icon" href="<?= e(admin_base()) ?><?= is_file(__DIR__ . '/../../favicon.svg') ? '../favicon.svg' : 'app-192.png' ?>">
<meta name="apple-mobile-web-app-title" content="<?= e((string)((track_config() ?? [])['app_nome'] ?? 'Painel')) ?>">
<link rel="apple-touch-icon" href="<?= e(admin_base()) ?><?= is_file(__DIR__ . '/../../apple-touch-icon.png') ? '../apple-touch-icon.png' : 'app-192.png' ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<?php // Tabler (MIT, vendor/tabler): a base de componentes do admin. Antes do CSS do painel, que manda;
// as cores do Tabler seguem as do tema (admin_css_base). Ver docs/TABLER.md. ?>
<link rel="stylesheet" href="<?= e(admin_base()) ?><?= TABLER_CSS ?>">
<style>
<?= admin_css_base() ?>
/* Visual de ferramenta de trabalho: neutro, denso e sem enfeite. Azul da marca so no que
   e acao ou estado atual (botao principal, aba aberta, link). Sem sombra, sem pilula, sem
   icone repetido em toda aba. Inter em tudo, com numeros alinhados (tabular-nums). */
.defs-graficos{ position:absolute; width:0; height:0; overflow:hidden; }
body{ margin:0; font:13px/1.5 var(--f-texto); background:var(--fundo); color:var(--texto); font-feature-settings:"tnum" 1; }
a{ color:var(--marca); text-decoration:none; } a:hover{ text-decoration:underline; }
code, pre{ font-family:var(--f-mono); font-size:12px; }
/* Reboot do Tabler (TABLER_CSS): o paragrafo volta a margem de 1em e o code fica sem fundo, como era antes
   do Tabler (:where, especificidade baixa: as regras do painel continuam mandando) */
:where([data-bs-theme]) p{ margin:1em 0; }
:where([data-bs-theme]) code{ padding:0; border-radius:0; background:none; color:inherit; }
:where([data-bs-theme]) :is(ul, ol){ margin:1em 0; padding-left:40px; }
:where([data-bs-theme]) input:where([type=checkbox], [type=radio]){ margin:3px 3px 3px 4px; }
:where([data-bs-theme]) legend{ float:none; width:auto; margin-bottom:0; padding:0 2px; font-size:inherit; }
pre{ background:var(--cartao-2); border:1px solid var(--linha); padding:10px 12px; border-radius:var(--r-sm); overflow-x:auto; white-space:pre-wrap; word-break:break-all; }
select, input, textarea, button{ font:inherit; color:inherit; }
select, input, textarea{ background:var(--cartao); border:1px solid var(--linha-forte); border-radius:var(--r-sm); padding:6px 9px; min-width:160px; }
/* Botoes e campos numa altura so (--alt), o principal e o secundario do mesmo tamanho: muda a
   cor, nunca o tamanho. Botao pequeno (acao dentro de tabela): .pequeno */
select, input:not([type=checkbox]):not([type=radio]):not([type=color]):not([type=range]){ min-height:var(--alt); }
/* Caixa de marcar e opcao: sem a largura minima dos campos de texto */
input[type=checkbox], input[type=radio]{ min-width:0; width:auto; padding:0; accent-color:var(--marca); }
select:focus, input:focus, textarea:focus{ outline:2px solid rgba(29,111,242,.35); outline-offset:0; border-color:var(--marca); }
button, .botao{ display:inline-flex; align-items:center; justify-content:center; gap:6px; min-height:var(--alt); padding:0 14px; background:var(--marca-fundo); color:#fff; border:1px solid var(--marca-fundo); border-radius:var(--r-sm); font-size:13px; font-weight:500; line-height:1.2; cursor:pointer; text-decoration:none; }
button:hover, .botao:hover{ background:var(--marca-fundo-hover); text-decoration:none; }
button.discreto{ background:var(--cartao); color:var(--erro); border-color:var(--linha-forte); }
button.pequeno{ min-height:28px; padding:0 10px; font-size:12px; }
button.discreto:hover{ background:var(--cartao-2); }
button:disabled, button:disabled:hover{ background:var(--cartao-2); color:var(--suave); border-color:var(--linha-forte); cursor:not-allowed; }
button.discreto.neutro{ color:var(--texto); }
.ico{ flex:none; } button .ico{ vertical-align:-2px; }
.info{ display:inline-flex; flex:none; align-items:center; justify-content:center; width:15px; height:15px; margin-left:4px; color:var(--apagado); cursor:help; vertical-align:-3px; border-radius:50%; }
.info svg{ width:100%; height:100%; fill:none; stroke:currentColor; stroke-width:1.3; stroke-linecap:round; }
.info svg .ponto-i{ fill:currentColor; stroke:none; }
.nw{ white-space:nowrap; }
.info:hover, .info:focus-visible, .info[aria-describedby]{ color:var(--marca); outline:none; }
.info:focus-visible{ box-shadow:0 0 0 2px var(--realce); }
/* Toque (celular e tablet): area de toque maior sem mudar o desenho (QA UX-09). O (i) cresce
   8 px para cada lado, para nao roubar o toque do campo logo abaixo. */
@media (pointer:coarse){
  .info{ position:relative; } .info::after{ content:""; position:absolute; inset:-8px; }
  .chave{ overflow:visible; } .chave::after{ content:""; position:absolute; inset:-12px -6px; }
  .tcard-paginas .tcard-icone{ min-height:40px; width:40px; }
  input[type=checkbox], input[type=radio]{ width:20px; height:20px; }
  details > summary{ min-height:32px; }
}
.dica{ position:fixed; z-index:60; max-width:300px; background:#111827; color:#fff; font-size:12px; line-height:1.45; padding:8px 11px; border-radius:8px; pointer-events:none; box-shadow:0 8px 24px rgba(0,0,0,.25); }
.dica b{ display:block; font-size:12.5px; font-weight:600; margin:0 0 3px; }
.dica span{ display:block; white-space:pre-line; color:#E5E7EB; }
:root[data-tema=escuro] .dica{ background:color-mix(in srgb, var(--base, #1B2232), #fff 16%); border:1px solid var(--linha-forte); }

/* Seletores (painel.js): todo select do painel no mesmo padrao do Produto. O <select> fica
   escondido no formulario; a lista abre embaixo (ou em cima) e, no celular, como painel de baixo */
.sel{ position:relative; min-width:0; max-width:100%; }
.sel-nativo{ position:absolute !important; width:1px !important; height:1px !important; min-width:0 !important; padding:0 !important; border:0 !important; opacity:0; pointer-events:none; }
.sel-botao, .multi > summary{ display:flex; align-items:center; justify-content:space-between; gap:10px; width:100%; min-width:160px; max-width:300px; min-height:var(--alt); padding:0 10px; background:var(--cartao); color:var(--texto); border:1px solid var(--linha-forte); border-radius:var(--r-sm); font:inherit; font-weight:400; text-align:left; cursor:pointer; }
.sel-botao:hover, .multi > summary:hover{ background:var(--cartao); border-color:var(--apagado); }
.sel-botao[aria-expanded=true], .multi[open] > summary{ border-color:var(--marca); box-shadow:0 0 0 3px var(--realce); }
.sel-botao:disabled{ background:var(--cartao-2); color:var(--suave); cursor:not-allowed; }
.sel-texto{ overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.sel-seta{ flex:none; width:14px; height:14px; fill:none; stroke:var(--suave); stroke-width:1.8; stroke-linecap:round; stroke-linejoin:round; transition:transform .15s; }
.sel-botao[aria-expanded=true] .sel-seta{ transform:rotate(180deg); }
.sel-painel{ position:absolute; z-index:45; left:0; top:calc(100% + 4px); min-width:100%; width:max-content; max-width:min(380px, calc(100vw - 24px)); max-height:320px; overflow:auto; padding:5px; background:var(--cartao); border:1px solid var(--linha-forte); border-radius:10px; box-shadow:0 12px 32px var(--sombra); outline:none; }
.sel-painel.acima{ top:auto; bottom:calc(100% + 4px); }
.sel-painel[hidden], .sel-fundo[hidden]{ display:none !important; }
.sel-op{ display:flex; align-items:center; gap:8px; padding:7px 10px; border-radius:7px; color:var(--texto); font-size:13px; cursor:pointer; white-space:nowrap; }
.sel-op.ativo{ background:var(--hover); }
.sel-op[aria-selected=true]{ color:var(--marca); font-weight:600; }
.sel-op[aria-selected=true]::after{ content:""; margin-left:auto; width:6px; height:11px; border:solid var(--marca); border-width:0 2px 2px 0; transform:rotate(45deg) translate(-2px,-1px); }
.sel-op[aria-disabled=true]{ color:var(--apagado); cursor:default; }
.sel-fundo{ position:fixed; inset:0; z-index:44; background:rgba(0,0,0,.5); }
.sel-painel.folha, .periodo-painel.folha{ position:fixed; left:0; right:0; bottom:0; top:auto; width:auto; max-width:none; max-height:75vh; border-radius:16px 16px 0 0; padding:10px 10px calc(12px + env(safe-area-inset-bottom)); }
.sel-painel.folha .sel-op{ padding:13px 14px; font-size:15px; }
/* Periodo: prontos a esquerda e o calendario a direita (no celular, um embaixo do outro) */
.campo-periodo .sel-botao{ min-width:190px; }
.campo-periodo .sel-botao .ico{ flex:none; color:var(--suave); }
.periodo-painel{ display:flex; width:auto; max-width:calc(100vw - 24px); max-height:none; padding:0; overflow:visible; }
.periodo-prontos{ display:flex; flex-direction:column; gap:2px; min-width:150px; padding:8px; border-right:1px solid var(--linha); }
.periodo-prontos button{ justify-content:flex-start; min-height:0; background:none; border:0; color:var(--texto); text-align:left; padding:7px 10px; border-radius:7px; font-weight:400; }
.periodo-prontos button:hover{ background:var(--hover); }
.periodo-prontos button.atual{ background:var(--realce); color:var(--marca); font-weight:600; }
.periodo-cal{ padding:10px 12px 12px; }
.periodo-pe{ display:flex; align-items:center; gap:8px; margin-top:10px; padding-top:10px; border-top:1px solid var(--linha); }
.periodo-pe span{ margin-right:auto; color:var(--suave); font-size:12px; }
.cal{ width:252px; user-select:none; }
.cal-cab{ display:flex; align-items:center; justify-content:space-between; margin:0 0 6px; }
.cal-cab b{ font-size:13px; font-weight:600; }
.cal-cab button{ width:30px; height:30px; min-height:0; padding:0; background:none; border:0; color:var(--suave); border-radius:7px; font-size:18px; line-height:1; }
.cal-cab button:hover{ background:var(--hover); color:var(--texto); }
.cal-sem, .cal-dias{ display:grid; grid-template-columns:repeat(7,1fr); text-align:center; }
.cal-sem span{ font-size:11px; color:var(--apagado); padding:4px 0; }
.cal-dia{ height:34px; min-height:0; padding:0; margin:1px 0; background:none; border:0; border-radius:8px; color:var(--texto); font-weight:400; font-variant-numeric:tabular-nums; }
.cal-dia:hover:not(:disabled){ background:var(--hover); }
.cal-dia.fora{ color:var(--apagado); }
.cal-dia.hoje{ box-shadow:inset 0 0 0 1px var(--linha-forte); }
.cal-dia.no-intervalo{ background:var(--realce); border-radius:0; }
.cal-dia.inicio, .cal-dia.fim{ background:var(--marca-fundo); color:#fff; font-weight:600; }
.cal-dia.inicio{ border-radius:8px 0 0 8px; } .cal-dia.fim{ border-radius:0 8px 8px 0; } .cal-dia.inicio.fim{ border-radius:8px; }
.cal .cal-dia:disabled, .cal .cal-dia:disabled:hover{ background:none; color:var(--linha-forte); border:0; cursor:not-allowed; }
.campo-data .sel-botao{ min-width:150px; }
@media (max-width:640px){
  .periodo-painel.folha{ flex-direction:column; overflow:auto; }
  .periodo-prontos{ flex-direction:row; flex-wrap:wrap; border-right:0; border-bottom:1px solid var(--linha); }
  .periodo-prontos button{ padding:8px 12px; border:1px solid var(--linha); border-radius:999px; }
  .cal{ width:100%; } .cal-dia{ height:42px; }
  .multi[open] > summary::before{ content:""; position:fixed; inset:0; z-index:44; background:rgba(15,23,42,.45); }
  .multi-painel{ position:fixed; left:0; right:0; bottom:0; top:auto; z-index:45; width:auto; max-width:none; max-height:75vh; border-radius:16px 16px 0 0; padding:10px 10px calc(12px + env(safe-area-inset-bottom)); }
  .multi-painel label{ padding:12px 10px; font-size:15px; }
}
body.com-folha{ overflow:hidden; }
/* Topo: conta, foto e a seta que recolhe a barra de cima (lembrado num cookie) */
section[id], .cartao[id]{ scroll-margin-top:84px; }
/* A barra do polegar (.nav-celular, fixa embaixo a partir de 760 px, admin_tela.php) nao pode esconder o que recebe o foco ou e levado
   a vista: sem isto, o olho da ultima linha parava inteiro embaixo dela (WCAG 2.4.11, foco nao obscurecido). */
@media (max-width:760px){ html:has(.nav-celular){ scroll-padding-bottom:calc(76px + env(safe-area-inset-bottom)); } }
/* Usuarios: o que cada um pode abrir */
form.acessos, fieldset.acessos{ display:flex; flex-wrap:wrap; align-items:center; gap:6px 16px; margin:0; }
fieldset.acessos{ border:1px solid var(--linha); border-radius:var(--r-sm); padding:8px 12px; }
fieldset.acessos legend{ padding:0 4px; font-size:12px; color:var(--suave); }
label.acesso{ display:inline-flex !important; flex-direction:row !important; align-items:center; gap:6px; font-size:13px !important; color:var(--texto) !important; cursor:pointer; }
.usuario-nome{ white-space:nowrap; } .usuario-nome .avatar{ vertical-align:middle; margin-right:6px; }
/* Carregando: ao trocar de tela (navegacao suave ou pagina inteira, painel.js) uma barra com brilho
   corre no alto e o conteudo esmaece com um brilho passando por cima; a tela nova entra subindo de
   leve. Na mesma tela (filtro, ordenar: classe "fica") os numeros so trocam, sem a entrada. */
.navegando body::before{ content:""; position:fixed; z-index:101; top:0; left:0; right:0; height:3px; background:color-mix(in srgb, var(--marca) 16%, transparent); }
.navegando body::after{ content:""; position:fixed; z-index:102; top:0; left:0; width:42%; height:3px; border-radius:0 3px 3px 0; background:linear-gradient(90deg, transparent, var(--marca) 45%, color-mix(in srgb, var(--marca) 50%, #fff)); box-shadow:0 0 10px var(--marca); animation:navegando 1.1s cubic-bezier(.4,0,.2,1) infinite; }
.navegando main{ position:relative; opacity:.55; pointer-events:none; transition:opacity .15s .1s; }
.navegando main::after{ content:""; position:absolute; inset:0; background:linear-gradient(100deg, transparent 35%, color-mix(in srgb, var(--cartao) 75%, transparent) 50%, transparent 65%); background-size:250% 100%; animation:brilho 1.2s linear infinite; pointer-events:none; }
@keyframes navegando{ from{ transform:translateX(-100%); } to{ transform:translateX(250%); } }
@keyframes brilho{ from{ background-position:120% 0; } to{ background-position:-120% 0; } }
main{ animation:entrar .32s cubic-bezier(.2,.7,.2,1) backwards; } /* backwards: some ao terminar (com "both" o main prendia as folhas fixas) */
.fica main{ animation:none; }
@keyframes entrar{ from{ opacity:0; transform:translateY(6px); } to{ opacity:1; transform:none; } }
@media (prefers-reduced-motion:reduce){ .navegando body::after{ animation:none; width:100%; opacity:.6; } .navegando main::after, main{ animation:none; } }
/* Topo: filtros a esquerda, conta a direita */
.topo{ position:sticky; top:0; z-index:20; background:var(--cartao); border-bottom:1px solid var(--linha); padding:10px 24px; display:flex; flex-wrap:wrap; gap:12px; align-items:end; }
.topo label, .gestor-filtros label, .topo .campo{ display:flex; flex-direction:column; font-size:12px; color:var(--suave); gap:3px; }
.filtros{ display:flex; flex-wrap:wrap; gap:10px; align-items:end; }
.conta{ margin-left:auto; align-self:center; display:flex; align-items:center; gap:10px; color:var(--suave); }
.conta form{ margin:0; }
.conta-nome{ color:var(--texto); font-weight:500; }

/* Abas: o desenho do navbar do Tabler e do menu do CMS (admin/lib/cms_tela.php do site), para o admin
   ter uma navegacao so (10/11/2026): 48 px, texto, traco embaixo da aberta, o titulo separado por uma
   linha. O icone so aparece quando cabe, e apagado (a aberta, na cor da marca). */
.abas{ display:flex; align-items:stretch; gap:2px; min-height:48px; padding:0 24px; background:var(--cartao); border-bottom:1px solid var(--linha); overflow-x:auto; scrollbar-width:none; }
.abas::-webkit-scrollbar{ display:none; }
.abas-titulo{ align-self:center; margin-right:8px; padding:0 16px 0 0; border-right:1px solid var(--linha); font-weight:600; line-height:20px; white-space:nowrap; }
.abas a{ display:inline-flex; align-items:center; gap:8px; margin-bottom:-1px; padding:0 10px; border-bottom:2px solid transparent; color:var(--suave); font-weight:500; white-space:nowrap; }
.abas a:hover{ color:var(--texto); text-decoration:none; }
.abas a.atual{ color:var(--texto); border-bottom-color:var(--marca); }
.abas a:focus-visible{ outline:2px solid var(--marca); outline-offset:-2px; border-radius:var(--r-sm); }
.abas .ico{ display:none; flex:none; color:var(--apagado); }
.abas a:hover .ico{ color:var(--suave); } .abas a.atual .ico{ color:var(--marca); }
/* Icones como no menu do CMS a partir de 1280 px; o titulo das abas do UTM so na tela bem
   larga, onde cabe junto (a barra lateral ja diz UTM) */
@media (min-width:1280px){ .abas .ico{ display:inline-block; } }
@media (max-width:1599px){ .abas:not(.abas-nucleo) .abas-titulo{ display:none; } } /* DRE, BIO, Admin: poucas abas, o titulo cabe */
.abas-espaco{ margin-left:auto; }
/* Censura: no modo compartilhar e no print, o miolo do bloco marcado com o olho fica borrado (o titulo
   continua), sem clique nem dica (a dica do grafico mostraria o numero) */
html.compartilhando [data-censura] .pw-corpo, .print-tela [data-censura] .pw-corpo{ filter:blur(10px); pointer-events:none; user-select:none; }
/* Ligado, a tela so aparece depois que o painel.js troca os nomes dos produtos (no video nao pisca o nome
   de verdade); se o script falhar, aparece sozinha em 1,5 s */
html.compartilhando:not(.compartilhar-pronto) body{ visibility:hidden; animation:compartilhar-mostra 0s 1.5s forwards; }
@keyframes compartilhar-mostra{ to{ visibility:visible; } }
/* Ctrl+Shift+E (painel.js) esconde e mostra os (i) de informacao, com um aviso rapido embaixo */
html.sem-info .info{ display:none; }
.aviso-atalho{ position:fixed; left:50%; bottom:24px; z-index:60; transform:translateX(-50%); max-width:calc(100vw - 32px); padding:8px 14px; background:var(--cartao); color:var(--texto); border:1px solid var(--linha-forte); border-radius:var(--r-sm); box-shadow:0 6px 20px var(--sombra); font-size:12px; pointer-events:none; }

main{ padding:20px 24px 56px; }
h2{ font-size:14px; font-weight:600; margin:24px 0 8px; }
.suave{ color:var(--suave); }
.erro{ color:var(--erro); } .aviso-ok{ color:var(--ok); }

/* Numeros do topo: uma faixa so, dividida */
.numeros{ display:grid; grid-template-columns:repeat(auto-fit,minmax(112px,1fr)); margin-bottom:20px; background:var(--cartao); border:1px solid var(--linha); border-radius:var(--r-md); overflow:hidden; }
.numero{ display:flex; flex-direction:column-reverse; justify-content:flex-end; gap:2px; padding:12px 12px; min-width:0; border-right:1px solid var(--linha); border-bottom:1px solid var(--linha); margin:0 -1px -1px 0; }
.numero b{ font-size:18px; font-weight:600; white-space:nowrap; }
.numero span{ color:var(--suave); font-size:12px; }
.numero small{ color:var(--suave); font-size:12px; font-weight:400; }

/* Tabelas */
.tabela{ overflow-x:auto; background:var(--cartao); border:1px solid var(--linha); border-radius:var(--r-md); margin-bottom:20px; }
table{ border-collapse:collapse; width:100%; }
th, td{ text-align:left; padding:8px 12px; border-bottom:1px solid var(--linha); vertical-align:top; white-space:nowrap; }
th{ font-size:12px; font-weight:500; color:var(--suave); background:var(--cartao-2); }
tr:hover td{ background:var(--hover); }
tr:last-child td{ border-bottom:0; }
td.quebra{ white-space:normal; min-width:220px; }
/* Nas listas (Vendas, Eventos) o texto longo (conferencia, motivo) ganha mais largura: linhas mais baixas */
.tcard-corpo.lista td.quebra{ min-width:340px; }
.selo{ display:inline-block; padding:0 6px; border-radius:4px; font-size:12px; font-weight:500; line-height:20px; }
.selo.ok{ color:var(--ok); background:var(--fundo-ok); } .selo.alerta{ color:var(--alerta); background:var(--fundo-alerta); }
.selo.erro{ color:var(--erro); background:var(--fundo-erro); } .selo.neutro{ color:var(--suave); background:var(--cartao-2); }

/* Caixas de formulario */
.cartao{ background:var(--cartao); border:1px solid var(--linha); border-radius:var(--r-md); padding:16px 18px; margin-bottom:16px; max-width:600px; }
.cartao h2{ margin-top:0; }
.cartao label, .caixa-login label{ display:flex; flex-direction:column; gap:4px; margin-bottom:10px; color:var(--suave); font-size:12px; }
.cartao input, .caixa-login input, .caixa-login textarea{ width:100%; }
.caixa-login{ max-width:360px; margin:12vh auto; background:var(--cartao); border:1px solid var(--linha); border-radius:var(--r-md); padding:24px; }
.caixa-login.larga{ max-width:680px; margin-top:6vh; }
.caixa-login h1{ font-size:18px; font-weight:600; margin-top:0; }
.linha-botoes{ display:flex; gap:8px; flex-wrap:wrap; }
.linha-botoes button.discreto{ padding:6px 12px; }
/* GA4 (ga4.php): o arquivo da chave e os campos de propriedade lado a lado */
.ga4 .cartao textarea{ width:100%; font:12px/1.45 ui-monospace,SFMono-Regular,Consolas,monospace; }
.ga4 .linha-botoes > label{ flex:1 1 180px; }
.ga4 > h2{ margin:24px 0 10px; }
.ga4 .tabela td.ga4-explica{ white-space:normal; min-width:240px; }
.passos{ margin:0 0 14px; padding-left:18px; } .passos li{ margin-bottom:3px; }

/* Barra de atualizacao das vendas e do gasto */
.barra-vendas{ display:flex; flex-wrap:wrap; gap:8px 12px; align-items:center; margin:0 0 14px; color:var(--suave); }
.barra-vendas form{ margin:0; }

/* Barra lateral CMS | UTM */

/* Gestor de anuncios */
.gestor-niveis, .segmentos{ display:inline-flex; background:var(--cartao-2); border:1px solid var(--linha); border-radius:var(--r-sm); padding:2px; margin:0 0 14px; }
.gestor-niveis a, .segmentos a{ padding:5px 14px; border-radius:4px; color:var(--suave); font-weight:500; }
.gestor-niveis a:hover, .segmentos a:hover{ color:var(--texto); text-decoration:none; }
.gestor-niveis a.atual, .segmentos a.atual{ background:var(--cartao); color:var(--texto); box-shadow:0 0 0 1px var(--linha); }
.segmentos{ flex-wrap:wrap; margin:0; }
.segmentos a{ padding:4px 10px; }
/* Feed do Instagram (aba Organico) */
.feed-controles{ display:flex; flex-wrap:wrap; gap:8px 12px; margin:0 0 10px; }
.feed-legenda{ margin:0 0 12px; font-size:12px; color:var(--suave); }
.feed{ display:grid; grid-template-columns:repeat(auto-fill,minmax(240px,1fr)); gap:12px; }
.post{ display:flex; flex-direction:column; border:1px solid var(--linha); border-radius:var(--r-md); overflow:hidden; background:var(--cartao); }
.post-capa{ position:relative; display:block; aspect-ratio:4/5; overflow:hidden; background:var(--cartao-2); }
.post-capa img{ position:absolute; inset:0; width:100%; height:100%; object-fit:cover; }
.post-capa .sem-capa{ position:absolute; inset:0; display:flex; align-items:center; justify-content:center; color:var(--apagado); }
.post-tipo, .post-vendas{ position:absolute; left:8px; padding:2px 7px; border-radius:4px; font-size:11px; font-weight:600; }
.post-tipo{ top:8px; background:rgba(17,24,39,.78); color:#fff; }
.post-vendas{ bottom:8px; background:#DCFCE7; color:#166534; }
.post-corpo{ display:flex; flex-direction:column; gap:6px; padding:10px 12px 12px; }
.post-data{ margin:0; font-size:12px; color:var(--suave); }
.post-legenda{ margin:0; font-size:12px; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; }
.post-num{ display:grid; grid-template-columns:1fr 1fr; gap:8px 12px; margin:2px 0 0; }
.post-num div{ min-width:0; }
.post-num dt{ font-size:11px; color:var(--suave); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.post-num dd{ margin:0; font-size:14px; font-weight:600; font-variant-numeric:tabular-nums; }
/* Gestor no padrao da UTMify: os niveis com icone e a atualizacao na mesma linha; a barra da
   tabela numa linha so (nome, status, comparar e os botoes de icone); o menu Acoes das marcadas,
   o grafico comparativo e o modo foco */
.gestor-topo{ display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:8px 16px; margin:0 0 14px; }
.gestor-topo .gestor-niveis, .gestor-topo .barra-vendas{ margin:0; }
.gestor-niveis a{ display:inline-flex; align-items:center; gap:7px; }
.gestor-niveis .ico{ color:var(--apagado); } .gestor-niveis a.atual .ico{ color:var(--marca); }
.gestor-filtros{ display:flex; flex-wrap:wrap; gap:10px; align-items:end; margin:0 0 14px; }
.gestor-cab{ padding:10px 12px; gap:8px; }
.gestor-cab .gestor-filtros{ align-items:center; gap:8px; margin:0; }
.gestor-cab .tcard-busca input{ width:230px; }
.gestor-cab .tcard-busca{ flex-direction:row; gap:0; }
/* Tabela inteligente: o corpo encosta no cabecalho e no rodape do cartao (sem a margem da .tabela) */
.tabela.tcard-corpo{ margin:0; border:0; border-radius:0; }
.gestor-cab .gestor-campo{ display:inline-flex; flex-direction:row; align-items:center; gap:6px; margin:0; font-size:12px; color:var(--suave); white-space:nowrap; }
.gestor-ferr{ gap:6px; }
.gestor-ferr .colunas summary{ width:var(--alt); padding:0; justify-content:center; }
.gestor-ferr .colunas summary span{ position:absolute; width:1px; height:1px; overflow:hidden; clip-path:inset(50%); white-space:nowrap; } /* so o icone, mas com nome para o leitor de tela (QA UX-14) */
.gestor-menu > summary{ width:var(--alt); height:var(--alt); border:1px solid var(--linha-forte); background:var(--cartao); }
.gestor-menu > summary:hover, .gestor-menu[open] > summary{ color:var(--marca); border-color:var(--marca); background:var(--hover); }
.gestor-acoes .menu-linha-painel{ width:min(290px, calc(100vw - 16px)); }
.gestor-marcadas{ display:inline-flex; align-items:center; gap:4px; height:var(--alt); padding:0 3px 0 11px; border:1px solid var(--marca); border-radius:999px; background:var(--realce); color:var(--marca); font-size:12px; white-space:nowrap; }
.gestor-marcadas button{ min-height:26px; width:26px; padding:0; border-radius:999px; color:var(--marca); }
.botao-icone[aria-pressed=true]{ color:var(--marca); border-color:var(--marca); background:var(--realce); }
.menu-nota{ margin:0; padding:6px 10px 8px; color:var(--suave); font-size:12px; line-height:1.4; }
.menu-linha-painel hr{ margin:5px 0; border:0; border-top:1px solid var(--linha); }
.menu-linha-painel button:disabled, .menu-linha-painel [aria-disabled=true]{ opacity:.45; cursor:not-allowed; background:none; }
.menu-linha-painel a.atual{ font-weight:600; } .menu-linha-painel a.atual .ico{ color:var(--marca); }
/* Os itens dos menus do gestor: 44 px de alvo. As acoes das marcadas e o "..." da linha (com o "Abrir no Gerenciador")
   sempre; o Ordenar, que tem 14 itens, so no celular e no toque (no computador ficaria com 627 px de altura). A regra
   geral do menu (admin_tela.php) e de 34 px e serve as outras telas; aqui a especificidade maior vale so no gestor. */
.gestor-acoes .menu-linha-painel a, .gestor-acoes .menu-linha-painel button, .tabela.gestor .menu-linha-painel a, .tabela.gestor .menu-linha-painel button{ min-height:44px; }
@media (pointer:coarse), (max-width:767px){ .gestor-menu .menu-linha-painel a, .gestor-menu .menu-linha-painel button{ min-height:44px; } }
/* Com itens de 44 px o Ordenar tem 627 px: numa tela baixa o menu passa a rolar por dentro, sem item fora do alcance */
.gestor-menu .menu-linha-painel, .tabela.gestor .menu-linha-painel{ max-height:calc(100vh - 110px); overflow-y:auto; overscroll-behavior:contain; }
/* No toque e no celular, os botoes da barra do gestor (Colunas, Ordenar, grafico, Acoes, modo foco) e o "..." da linha tem a caixa
   de 44 x 44 (no computador seguem com 34 px, a altura --alt do painel) */
@media (pointer:coarse), (max-width:767px){
  .gestor-ferr{ --alt:44px; }
  .tabela.gestor .linha-acoes details.menu-linha > summary{ width:44px; height:44px; }
}
.orc-massa{ display:flex; flex-direction:column; gap:7px; padding:6px 10px 8px; }
.orc-massa-modo{ display:flex; gap:14px; }
.orc-massa-modo label{ display:inline-flex; align-items:center; gap:5px; margin:0; color:var(--texto); font-size:12px; }
.orc-massa-linha{ display:flex; gap:6px; } .orc-massa-linha input{ flex:1; min-width:0; }
.menu-linha-painel .orc-massa button{ width:auto; justify-content:center; padding:0 14px; background:var(--marca-fundo); color:#fff; font-weight:600; }
.menu-linha-painel .orc-massa button:hover{ background:var(--marca-fundo); filter:brightness(1.08); }
.orc-massa small{ font-size:11px; line-height:1.4; }
/* O "..." da linha aparece ao passar o mouse, ao lado da analise diaria (no toque, sempre) */
.tabela.gestor .linha-acoes{ display:inline-flex; align-items:center; gap:2px; margin-left:8px; vertical-align:-6px; }
.tabela.gestor .linha-acoes a.analise{ margin-left:0; }
.tabela.gestor .linha-acoes .menu-linha > summary{ width:24px; height:22px; }
.tabela.gestor .linha-acoes .menu-linha{ opacity:0; transition:opacity .12s; }
.tabela.gestor tr:hover .linha-acoes .menu-linha, .tabela.gestor .linha-acoes .menu-linha[open], .tabela.gestor .linha-acoes .menu-linha:focus-within{ opacity:1; }
@media (hover:none){ .tabela.gestor .linha-acoes .menu-linha{ opacity:1; } }
/* O "..." da linha (13/11/2026, Kenio: "olha essa complicacao de visualizacao"). O menu morava dentro da celula fixa do
   nome (sticky, z-index 1): as celulas do nome das linhas de baixo pintavam por cima dele, e a area que rola cortava o
   fim. Agora a celula da linha com o menu aberto sobe de camada (acima das outras celulas fixas, do cabecalho e da barra
   do painel) e, com o JavaScript, o menu vira position: fixed (sai do corte), posto pelo painel.js embaixo da linha, ou
   em cima se nao couber, sempre dentro da tela. */
.tabela.gestor tr > td.nome:has(.menu-linha[open]){ z-index:16; }
.menu-linha.flutua > .menu-linha-painel{ position:fixed; top:0; right:auto; left:0; z-index:60; }
/* "Ver o anuncio" e a miniatura do criativo (13/11/2026, pedidos do Kenio no Gestor, nivel Anuncios).
   O olho fica entre o grafico (analise diaria) e o "...", do mesmo jeito: aparece ao passar o mouse na linha e, no
   toque, fica sempre. No toque, o alvo tem 44 px (a area cresce em volta do desenho, e as acoes se afastam). */
/* Revisao de tela (14/11/2026, QA da Conferencia): o botao mede 44 x 44 de verdade (a auditoria mede o elemento, nao um
   ::after); o desenho de 24 x 22 (borda, fundo e olho) fica no centro, num ::before. */
.tabela.gestor .ver-anuncio{ position:relative; display:inline-grid; place-items:center; width:44px; height:44px; padding:0;
  border:0; background:none; color:var(--suave); opacity:0; transition:opacity .12s; }
.tabela.gestor .ver-anuncio::before{ content:""; position:absolute; top:50%; left:50%; box-sizing:border-box; width:24px; height:22px; margin:-11px 0 0 -12px;
  border:1px solid var(--linha-forte); border-radius:var(--r-sm); background:var(--cartao); }
.tabela.gestor .ver-anuncio .ico{ position:relative; }
.tabela.gestor .ver-anuncio:hover{ color:var(--marca); }
.tabela.gestor .ver-anuncio:hover::before{ border-color:var(--marca); }
.tabela.gestor tr:hover .ver-anuncio, .tabela.gestor .ver-anuncio:focus-visible{ opacity:1; }
@media (hover:none), (max-width:767px){ .tabela.gestor .ver-anuncio{ opacity:1; } } /* sem mouse, ou numa tela de celular: sempre a vista */
@media (pointer:coarse){
  .tabela.gestor .linha-acoes{ gap:12px; }
  .tabela.gestor .linha-acoes:has(.ver-anuncio){ gap:20px; } /* o "..." e a analise crescem 10 px para cada lado: 20 de vao, sem dividir o toque */
  /* O "..." da linha (14/11/2026, Maestro: e o menu de que o Kenio reclamou): a area do toque cresce para 44 x 44 em
     volta do desenho, que continua 24 x 22 */
  .tabela.gestor .linha-acoes .menu-linha > summary{ position:relative; }
  .tabela.gestor .linha-acoes .menu-linha > summary::after{ content:""; position:absolute; inset:-11px -10px; }
}
/* A miniatura: 40 px a esquerda do nome, cantos arredondados; com imagem, um botao (alvo de 44 px) que mostra a
   previa de 192 px; sem imagem, o quadrado neutro com o tipo */
.tabela.gestor .nome-mini{ display:flex; align-items:center; gap:10px; min-width:0; }
.tabela.gestor .nome-txt{ min-width:0; }
/* As acoes da linha do anuncio (grafico, olho e "..."): no computador, a direita do nome; no toque, numa linha propria
   embaixo do nome e do conjunto, na largura toda da celula. Cada uma tem 44 px de alvo e as areas nao se tocam: na
   linha do nome (84 px ao lado da miniatura) nao cabiam as tres, e elas passavam da borda da coluna fixa. */
.tabela.gestor .nome-mini > .linha-acoes{ flex:none; margin-left:auto; }
/* No computador, a celula do anuncio com a miniatura e as acoes do lado ganha largura para o nome (com 200 px, o texto
   ficava com uns 50 e quebrava em varias linhas) */
@media (min-width:768px){ .tabela.gestor td.quebra:has(.nome-mini){ min-width:260px; } }
@media (pointer:coarse), (max-width:767px){
  .tabela.gestor .nome-mini{ flex-wrap:wrap; row-gap:14px; }
  .tabela.gestor .nome-mini > .linha-acoes{ flex-basis:100%; margin:0 0 6px; padding:0 10px; }
  .tabela.gestor .nome-mini > .linha-acoes a.analise{ position:relative; }
  .tabela.gestor .nome-mini > .linha-acoes a.analise::after{ content:""; position:absolute; inset:-11px -10px; }
}
.criativo-mini{ position:relative; flex:none; display:grid; place-items:center; width:44px; height:44px; padding:0; border:1px solid var(--linha);
  border-radius:8px; background:var(--cartao-2); color:var(--suave); }
.criativo-mini img{ display:block; width:100%; height:100%; object-fit:cover; border-radius:7px; }
.criativo-mini small{ font-size:9.5px; font-weight:600; letter-spacing:.02em; text-transform:uppercase; }
button.criativo-mini{ cursor:zoom-in; }
button.criativo-mini::after{ content:""; position:absolute; inset:-3px; }
button.criativo-mini:focus-visible{ outline:2px solid var(--marca); outline-offset:2px; }
.criativo-previa{ position:fixed; left:0; top:0; z-index:60; padding:6px; border:1px solid var(--linha-forte); border-radius:12px; background:var(--cartao);
  box-shadow:0 12px 32px var(--sombra); pointer-events:none; }
.criativo-previa[hidden]{ display:none; }
.criativo-previa img{ display:block; width:192px; height:192px; object-fit:contain; border-radius:8px; background:var(--cartao-2); }
/* O popup do anuncio: um <dialog> modal. No celular, a tela inteira, com as setas e o fechar embaixo, no polegar. */
.anuncio-pop{ width:min(760px, calc(100vw - 32px)); max-width:none; max-height:calc(100vh - 32px); padding:0; overflow:hidden; color:var(--texto);
  background:var(--cartao); border:1px solid var(--linha-forte); border-radius:12px; box-shadow:0 24px 64px var(--sombra); }
.anuncio-pop::backdrop{ background:rgba(15,23,42,.55); }
.ap-caixa{ display:flex; flex-direction:column; max-height:calc(100vh - 34px); }
.ap-topo{ display:flex; flex-wrap:wrap; align-items:center; gap:8px 12px; padding:14px 14px 12px 18px; border-bottom:1px solid var(--linha); }
.ap-tit{ flex:1 1 240px; min-width:0; }
.ap-nome{ margin:0; font-size:16px; font-weight:600; line-height:1.35; overflow-wrap:anywhere; }
.ap-conj{ margin:2px 0 0; color:var(--suave); font-size:12.5px; overflow-wrap:anywhere; }
.ap-conj:empty{ display:none; }
.ap-nav{ display:flex; align-items:center; gap:4px; }
.ap-pos{ min-width:64px; color:var(--suave); font-size:12.5px; text-align:center; font-variant-numeric:tabular-nums; }
.ap-nav .botao-icone, .anuncio-pop .ap-fechar{ width:44px; height:44px; }
.ap-nav .botao-icone:disabled{ opacity:.4; cursor:default; }
.ap-formatos{ display:flex; flex-wrap:wrap; gap:6px; padding:12px 18px 0; }
.ap-formatos button{ min-height:44px; padding:0 14px; border:1px solid var(--linha-forte); border-radius:999px; background:var(--cartao); color:var(--texto); font-size:12.5px; font-weight:500; }
.ap-formatos button[aria-pressed="true"]{ border-color:var(--marca); background:var(--realce); color:var(--marca); }
/* QA do Prumo (14/11/2026): no escuro, o azul sobre o realce dava 4,43:1 a 12,5 px. 20% mais claro so no escuro,
   como o .jseg da C1: 5,4:1. No claro passa (4,73) e nao muda. */
:root[data-tema="escuro"] .ap-formatos button[aria-pressed="true"]{ color:color-mix(in srgb, var(--marca) 80%, #fff); }
.ap-corpo{ flex:1 1 auto; min-height:260px; overflow:auto; display:flex; flex-direction:column; align-items:center; gap:12px; padding:16px 18px; }
/* A previa da Meta tem tamanho fixo (540 de largura no Feed): numa tela estreita ela encolhe inteira, na proporcao,
   dentro de uma moldura do tamanho que sobra (o painel.js poe a escala), em vez de cortar o anuncio. */
.ap-moldura{ flex:none; overflow:hidden; border-radius:8px; background:#fff; }
.ap-moldura iframe{ display:block; max-width:none; border:0; transform-origin:0 0; }
.ap-carregando, .ap-erro{ margin:0; color:var(--suave); font-size:13px; text-align:center; }
.ap-aviso{ align-self:stretch; margin:0; padding:8px 12px; border-radius:8px; background:var(--fundo-alerta); color:var(--texto); font-size:12.5px; }
.ap-reserva{ display:grid; gap:8px; width:min(420px, 100%); }
.ap-mini-grande{ display:block; width:100%; max-width:420px; height:auto; border-radius:8px; background:var(--cartao-2); }
.ap-r-titulo{ margin:0; font-size:14px; font-weight:600; }
.ap-r-texto{ margin:0; font-size:13px; line-height:1.5; white-space:pre-line; overflow-wrap:anywhere; }
/* A previa da Meta e um iframe de outro dominio: a pagina de "previa expirada" do Facebook carrega normalmente e o painel nao a
   enxerga. A reserva (imagem maior, textos do criativo) fica aberta por padrao acima da previa, compacta: a imagem ao lado dos
   textos (embaixo, numa tela estreita). */
.ap-alt{ align-self:stretch; width:min(540px, 100%); margin:0 auto; border:1px solid var(--linha-forte); border-radius:10px; background:var(--cartao-2); }
.ap-alt > summary{ display:flex; align-items:center; justify-content:space-between; gap:10px; min-height:44px; padding:6px 14px; cursor:pointer; list-style:none; color:var(--texto); font-size:13px; font-weight:500; }
.ap-alt > summary::-webkit-details-marker{ display:none; }
.ap-alt > summary::after{ content:"▸"; color:var(--suave); }
.ap-alt[open] > summary::after{ content:"▾"; }
.ap-alt > summary:focus-visible{ outline:2px solid var(--marca); outline-offset:2px; }
.ap-alt .ap-reserva{ width:auto; padding:0 14px 14px; }
.ap-alt .ap-reserva:has(.ap-mini-grande){ grid-template-columns:minmax(0, 168px) minmax(0, 1fr); column-gap:14px; align-items:start; }
.ap-alt .ap-reserva:has(.ap-mini-grande) > *{ grid-column:2; }
.ap-alt .ap-reserva:has(.ap-mini-grande) > .ap-mini-grande{ grid-column:1; grid-row:1 / span 6; width:100%; max-width:168px; }
@media (max-width:640px){
  .ap-alt .ap-reserva:has(.ap-mini-grande){ grid-template-columns:minmax(0, 1fr); }
  .ap-alt .ap-reserva:has(.ap-mini-grande) > *, .ap-alt .ap-reserva:has(.ap-mini-grande) > .ap-mini-grande{ grid-column:1; grid-row:auto; }
  .ap-alt .ap-mini-grande{ max-width:200px; }
}
.ap-r-desc{ margin:0; color:var(--suave); font-size:12.5px; }
.ap-r-botao{ justify-self:start; padding:4px 12px; border:1px solid var(--linha-forte); border-radius:999px; font-size:12.5px; font-weight:500; }
.ap-ger{ display:inline-flex; align-items:center; min-height:44px; font-size:13px; font-weight:500; }
.ap-num{ display:flex; flex-wrap:wrap; gap:4px 16px; margin:0; padding:10px 18px 14px; border-top:1px solid var(--linha); color:var(--suave); font-size:12.5px; }
.ap-num:empty{ display:none; }
.ap-num b{ color:var(--texto); font-weight:600; font-variant-numeric:tabular-nums; }
@media (max-width:640px){
  .anuncio-pop{ width:100vw; height:100dvh; max-width:100vw; max-height:100dvh; margin:0; border:0; border-radius:0; }
  .ap-caixa{ height:100%; max-height:none; padding-bottom:calc(72px + env(safe-area-inset-bottom)); }
  .ap-topo{ padding:14px 16px 12px; }
  .ap-nav, .ap-fechar{ position:fixed; z-index:1; bottom:calc(12px + env(safe-area-inset-bottom)); }
  .ap-nav{ left:12px; right:68px; justify-content:space-between; padding:2px; border:1px solid var(--linha-forte); border-radius:999px; background:var(--cartao); box-shadow:0 8px 24px var(--sombra); }
  .ap-nav .botao-icone{ width:44px; height:44px; border:0; border-radius:50%; }
  .anuncio-pop .ap-fechar{ right:12px; width:48px; height:48px; border-radius:50%; box-shadow:0 8px 24px var(--sombra); }
  .ap-formatos{ padding:10px 16px 0; }
  .ap-formatos button{ min-height:44px; }
  .ap-corpo{ padding:14px 16px; }
  .ap-num{ padding:10px 16px 12px; }
}
.tabela.gestor tr.marcada > td{ background:var(--realce); }
.tabela.gestor tr.fixada > td.nome{ box-shadow:inset 3px 0 0 var(--marca); }
/* Gestor e analise diaria: o nome (ou o dia) fica parado ao rolar as colunas, e a borda direita
   ganha uma sombra enquanto houver colunas escondidas (QA UX-02 e UX-14) */
.tabela.gestor tr > th.nome, .tabela.gestor tr > td.nome{ position:sticky; left:0; z-index:1; background:var(--cartao); box-shadow:1px 0 0 var(--linha); }
.tabela.gestor tr > th.nome, .tabela.gestor tr.total > td.nome{ background:var(--cartao-2); }
.tabela.gestor tr:hover > td.nome{ background:var(--hover); }
.tabela.gestor tr.marcada > td.nome{ background:var(--realce); }
/* Linhas alternadas (todos os temas): uma no fundo do cartao, a seguinte um tom mais forte. Conta so as
   linhas a mostra (a paginacao e a busca escondem com hidden). O :where deixa a marcada e a ao vivo por
   cima; a coluna do nome, que e fixa, acompanha a listra. */
.tabela.gestor tbody tr:where(:nth-child(even of :not([hidden]))) > td{ background:var(--zebra); }
.tabela.gestor tbody tr:where(:nth-child(even of :not([hidden]))) > td.nome{ background:var(--zebra); }
.tabela.gestor tbody tr:not(.marcada, .ao-vivo-linha):hover > td{ background:var(--zebra-hover); }
.tabela.gestor{ background:linear-gradient(270deg, var(--cartao) 40%, transparent) right / 48px 100% no-repeat local,
  radial-gradient(farthest-side at 100% 50%, var(--sombra-rolagem), transparent) right / 14px 100% no-repeat scroll, var(--cartao); }
/* Sombra de "tem mais colunas", de novo (13/11/2026, Kenio: "uma sombra estranha quando scrollamos na horizontal").
   O truque acima e o FUNDO da area que rola: fica embaixo das celulas. Nas linhas sem fundo proprio a sombra aparecia
   por baixo dos valores; nas listradas, no hover e no total ela sumia, e no escuro a cobertura de 48 px virava uma faixa.
   Agora o painel.js poe a tabela numa caixa (.rolagem-gestor) e marca nela tem-mais-direita e tem-mais-esquerda, no
   scroll e quando o tamanho muda. A sombra da direita e um pseudo-elemento na borda da caixa: por cima de tudo, sem
   pegar clique e so enquanto houver colunas escondidas. A da esquerda sai da coluna fixa do nome, so depois de rolar.
   Sem o JavaScript, fica o truque antigo. */
.rolagem-gestor{ position:relative; }
.rolagem-gestor > .tabela.gestor{ background:var(--cartao); }
.rolagem-gestor::after{ content:""; position:absolute; top:0; right:0; bottom:0; z-index:4; width:16px; pointer-events:none;
  background:linear-gradient(270deg, var(--sombra-rolagem), transparent); opacity:0; transition:opacity .15s; }
.rolagem-gestor.tem-mais-direita::after{ opacity:1; }
.rolagem-gestor.tem-mais-esquerda .tabela.gestor tr > :is(th, td).nome{ box-shadow:1px 0 0 var(--linha), 12px 0 12px -12px var(--sombra-rolagem); }
.rolagem-gestor.tem-mais-esquerda .tabela.gestor tr.fixada > td.nome{ box-shadow:inset 3px 0 0 var(--marca), 1px 0 0 var(--linha), 12px 0 12px -12px var(--sombra-rolagem); }
@media (prefers-reduced-motion:reduce){ .rolagem-gestor::after{ transition:none; } }
.tcard-corpo tfoot td{ position:sticky; bottom:0; z-index:2; }
/* Grafico comparativo das marcadas */
.gestor-grafico{ padding:12px 16px 14px; border-bottom:1px solid var(--linha); }
.gg-cab{ display:flex; flex-wrap:wrap; align-items:center; gap:8px 12px; margin:0 0 8px; }
.gg-cab strong{ display:inline-flex; align-items:center; gap:6px; font-size:14px; }
.gg-cab [data-grafico-fecha]{ margin-left:auto; }
.gg-metricas button{ min-height:28px; padding:0 10px; border:0; border-radius:4px; background:none; color:var(--suave); font-size:12px; font-weight:500; }
.gg-metricas button:hover{ color:var(--texto); background:none; }
.gg-metricas button[aria-pressed=true]{ background:var(--cartao); color:var(--texto); box-shadow:0 0 0 1px var(--linha); }
.gg-acum{ display:inline-flex !important; flex-direction:row !important; align-items:center; gap:6px; margin:0; font-size:12px; color:var(--suave); }
.gg-svg{ display:block; width:100%; height:auto; max-height:300px; }
.gg-grade{ stroke:var(--linha); stroke-width:1; } .gg-zero{ stroke:var(--linha-forte); stroke-width:1; stroke-dasharray:4 3; }
.gg-eixo{ fill:var(--suave); font-size:11px; }
.gg-linha{ fill:none; stroke:var(--gg); stroke-width:2; stroke-linejoin:round; stroke-linecap:round; }
.gg-ponto{ fill:var(--cartao); stroke:var(--gg); stroke-width:2; }
.gg-legenda{ display:flex; flex-wrap:wrap; gap:6px 18px; margin:8px 0 0; padding:0; list-style:none; font-size:12px; }
.gg-legenda li{ display:inline-flex; align-items:center; gap:6px; }
.gg-legenda i{ width:10px; height:10px; border-radius:3px; background:var(--gg); }
.gg-legenda b{ font-weight:600; font-variant-numeric:tabular-nums; }
.gg-c0{ --gg:#2563EB; } .gg-c1{ --gg:#16A34A; } .gg-c2{ --gg:#EA580C; } .gg-c3{ --gg:#9333EA; } .gg-c4{ --gg:#DB2777; }
/* Telas montaveis (lib/grade.php). Ver: CSS Grid com a posicao de cada cartao (--c --r --w --h no
   computador, --mc --mr --mw --mh no celular). Editar: GridStack, a biblioteca do lado e a barra */
.painel-cab{ display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:8px 16px; margin-bottom:12px; }
.painel-cab h2{ margin:0; }
.painel-cab .barra-vendas{ margin:0; }
.painel-grade{ display:grid; grid-template-columns:repeat(12, minmax(0, 1fr)); grid-auto-rows:110px; gap:12px; }
/* DRE e fluxo: o cabecalho fica fora da grade e precisa do mesmo respiro dos cartoes. */
.resumo-cab + .painel-grade{ margin-top:12px; }
.painel-item{ grid-column:var(--c) / span var(--w); grid-row:var(--r) / span var(--h); min-width:0; min-height:0; }
.painel-item.so-celular{ display:none; }
@media (max-width:767px){
  /* Celular: a ordem e a largura que a pessoa montou, a altura pelo conteudo (sem espaco vazio) */
  .painel-grade{ grid-template-columns:repeat(2, minmax(0, 1fr)); grid-auto-rows:auto; gap:10px; }
  .resumo-cab + .painel-grade{ margin-top:10px; }
  .painel-item{ grid-column:var(--mc) / span var(--mw); grid-row:auto; order:var(--mo); }
  .painel-item.so-computador{ display:none; }
  .painel-item.so-celular{ display:block; }
  .painel-grade .pw-corpo{ overflow:visible; }
  .painel-grade .pw-graf{ height:230px; min-height:0; }
  .painel-grade .vel-caixa{ height:210px; }
}
.pw{ container-type:inline-size; container-name:pw; display:flex; flex-direction:column; gap:6px; height:100%; min-height:0; padding:14px 16px; background:var(--cartao); border:1px solid var(--linha); border-radius:var(--r-md); overflow:hidden; }
.pw-cab{ display:flex; justify-content:space-between; align-items:flex-start; gap:8px; color:var(--suave); font-size:13px; font-weight:500; flex:none; }
.pw-tit{ display:inline-flex; align-items:center; gap:6px; min-width:0; }
.pw-tit > span:first-child{ display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; line-height:1.3; }
.pw-corpo{ flex:1; min-height:0; overflow:auto; }
/* Numero embaixo quando sobra altura; quando falta, o excesso vai para baixo, nunca para cima. Com
   justify-content:flex-end o que passava da altura subia e o numero sumia por baixo do titulo (CPA no
   print do celular, 04/11/2026). margin-top:auto empurra igual e nao fica negativa. Vale para todo numero. */
.pw-numero .pw-corpo{ display:flex; flex-direction:column; justify-content:flex-start; overflow:hidden; }
.pw-numero .pw-corpo > :first-child{ margin-top:auto; }
.pw-num{ font-size:24px; font-weight:600; line-height:1.2; font-variant-numeric:tabular-nums; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.pw-corpo > small{ color:var(--suave); font-size:12px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
/* Cartao estreito (2 colunas): o numero diminui para caber inteiro */
@container (max-width:190px){ .pw-num{ font-size:19px; } }
.pw-numero{ padding:12px 14px; gap:4px; }
@container (max-width:210px){ .pw-numero .kpi-ico{ display:none; } }
.pw-corpo .grafico{ width:100%; height:auto; }
.pw-corpo .rosca-caixa{ margin:0; }
.barra-ok{ fill:var(--ok); } .barra-ruim{ fill:var(--erro); }
.painel-barra{ position:sticky; top:var(--topo-alt, 73px); z-index:15; display:flex; flex-wrap:wrap; align-items:center; gap:8px 14px; margin:0 0 10px; padding:10px 14px; background:var(--cartao); border:1px solid var(--marca); border-radius:var(--r-md); box-shadow:0 4px 14px var(--sombra); }
.painel-barra-txt{ display:inline-flex; align-items:center; gap:6px; font-weight:500; }
.painel-barra .segmentos a{ display:inline-flex; align-items:center; gap:6px; }
.painel-barra-acoes{ display:inline-flex; flex-wrap:wrap; gap:8px; margin-left:auto; }
.painel-barra-cel{ display:none; }
@media (max-width:640px){ .painel-barra .segmentos, .painel-barra-pc{ display:none; } .painel-barra-cel{ display:inline; } }
.painel-dica{ margin:0 0 12px; font-size:12px; }
.painel-edicao{ display:grid; grid-template-columns:260px minmax(0, 1fr); gap:16px; align-items:start; }
.painel-biblioteca{ position:sticky; top:calc(var(--topo-alt, 73px) + 60px); max-height:calc(100vh - var(--topo-alt, 73px) - 76px); overflow:auto; padding:12px; background:var(--cartao); border:1px solid var(--linha); border-radius:var(--r-md); }
.painel-biblioteca h2{ margin:0 0 10px; font-size:14px; }
.painel-biblioteca .tcard-busca{ margin:0 0 10px; }
.painel-biblioteca .tcard-busca input{ width:100%; }
.painel-biblioteca details{ margin:0 0 8px; }
.painel-biblioteca summary{ cursor:pointer; padding:6px 2px; color:var(--suave); font-size:12px; font-weight:600; text-transform:uppercase; letter-spacing:.03em; }
.painel-lista{ display:flex; flex-direction:column; gap:6px; }
.painel-novo{ position:static !important; width:auto !important; height:auto !important; cursor:grab; }
.painel-novo > .grid-stack-item-content{ position:static !important; display:flex; align-items:center; gap:8px; padding:8px 10px; border:1px dashed var(--linha-forte); border-radius:var(--r-sm); background:var(--cartao-2); font-size:13px; }
.painel-novo:hover > .grid-stack-item-content{ border-color:var(--marca); border-width:2px; padding:7px 9px; }
.painel-novo-ico{ display:inline-flex; color:var(--suave); }
.painel-novo.fora-da-busca{ display:none !important; }
.painel-novo.usado{ pointer-events:none; cursor:default; }
.painel-novo.usado > .grid-stack-item-content{ opacity:.45; border-style:solid; }
.painel-novo-usado{ margin-left:auto; color:var(--suave); font-size:11px; }
.pw-aviso{ display:flex; align-items:center; gap:5px; margin-top:auto; color:var(--suave); font-size:12px; white-space:normal !important; }
.pw-sem-fonte .pw-corpo{ display:flex; flex-direction:column; justify-content:flex-start; }
.pw-sem-fonte .pw-corpo > :first-child{ margin-top:auto; }
.painel-moldura{ min-width:0; }
.painel-moldura.celular{ width:390px; max-width:100%; margin:0 auto; padding:10px; border:1px solid var(--linha-forte); border-radius:24px; background:var(--fundo); }
.painel-moldura .grid-stack{ min-height:400px; border:1px dashed var(--linha); border-radius:var(--r-md); }
.painel-moldura .grid-stack-item-content{ overflow:hidden !important; }
.painel-moldura .grid-stack-item > .grid-stack-item-content{ cursor:move; }
/* Print (lib/grade.php): o quadro da imagem para rede social e WhatsApp, em px de tela (o PNG sai em
   2x ou 4x). Os mesmos cartoes do Resumo, sem o (i), que nao serve numa imagem. Montando, a grade do
   GridStack fica no lugar da .print-grade, com a margem negativa que tira o recuo dela. */
.print-tela{ box-sizing:border-box; display:flex; flex-direction:column; gap:10px; padding:22px; background:var(--fundo); color:var(--texto); font:13px/1.5 var(--f-texto); font-feature-settings:"tnum" 1; overflow:hidden; text-align:left; }
.print-cab{ flex:none; height:44px; display:flex; align-items:center; justify-content:space-between; gap:12px; min-width:0; }
.print-cab-txt{ display:flex; flex-direction:column; min-width:0; }
.print-cab-txt strong{ font-size:18px; font-weight:600; line-height:1.25; }
.print-cab-txt span{ color:var(--suave); font-size:12px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.print-marca{ flex:none; max-width:45%; font-size:13px; font-weight:600; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.print-grade{ flex:none; display:grid; grid-template-columns:repeat(4, minmax(0, 1fr)); grid-template-rows:repeat(var(--linhas), 96px); gap:8px; }
.print-item{ grid-column:var(--c) / span var(--w); grid-row:var(--r) / span var(--h); min-width:0; min-height:0; }
.print-tela .pw-corpo{ overflow:hidden; }
.print-tela .info{ display:none; }
/* O print e tirado logo que o quadro monta: nada de entrada animada (o mapa, o ponteiro e a regua sairiam no meio) */
.print-tela *, .print-tela *::before, .print-tela *::after{ animation:none !important; transition:none !important; }
/* Numero no print: o icone vai para o canto, sem ocupar a altura do titulo (a linha do print e menor que a da tela) */
.print-tela .pw-numero{ position:relative; }
.print-tela .pw-numero .pw-cab{ padding-right:34px; }
.print-tela .pw-numero .kpi-ico{ position:absolute; top:10px; right:12px; }
.print-rodape{ flex:none; height:24px; margin-top:auto; display:flex; align-items:flex-end; justify-content:space-between; gap:12px; color:var(--suave); font-size:11px; }
.print-rodape span:first-child{ min-width:0; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.print-rodape span:last-child, .print-marca{ text-align:right; }
.print-palco{ position:fixed; left:-30000px; top:0; z-index:-1; pointer-events:none; }
.painel-moldura.print{ display:flex; justify-content:center; max-width:100%; overflow-x:auto; padding:2px; }
.painel-moldura.print .print-tela{ flex:none; outline:1px dashed var(--linha-forte); border-radius:var(--r-md); }
.painel-moldura.print .grid-stack{ flex:none; min-height:0; margin:-4px; border:0; border-radius:0; }
/* Janela da camera (print): opcoes, depois a previa com Copiar, Compartilhar e Baixar */
.print-dialogo{ width:min(520px, calc(100vw - 32px)); max-height:calc(100vh - 32px); padding:16px 18px; background:var(--cartao); color:var(--texto); border:1px solid var(--linha-forte); border-radius:var(--r-md); box-shadow:0 10px 30px var(--sombra); }
.print-dialogo::backdrop{ background:rgba(15,23,42,.45); }
.print-dialogo-cab{ display:flex; align-items:center; justify-content:space-between; gap:12px; margin-bottom:12px; }
.print-dialogo-cab h2{ display:inline-flex; align-items:center; gap:8px; margin:0; font-size:15px; }
.print-fechar{ width:32px; min-height:32px; padding:0; background:none; border-color:transparent; color:var(--suave); }
.print-fechar:hover{ background:var(--hover); color:var(--texto); }
.print-opcoes fieldset{ margin:0 0 14px; padding:0; border:0; }
.print-opcoes legend{ margin-bottom:6px; padding:0; color:var(--suave); font-size:12px; font-weight:500; }
.print-ops{ display:grid; grid-template-columns:1fr 1fr; gap:8px; }
.print-op{ display:flex; align-items:flex-start; gap:8px; padding:10px 12px; border:1px solid var(--linha); border-radius:var(--r-sm); cursor:pointer; }
.print-op:has(input:checked){ border-color:var(--marca); background:var(--realce); }
.print-op span, .print-caixa span{ display:flex; flex-direction:column; min-width:0; }
.print-op small, .print-caixa small{ color:var(--suave); font-size:12px; }
.print-caixa{ display:flex; align-items:flex-start; gap:8px; padding:5px 0; cursor:pointer; }
.print-op input, .print-caixa input{ flex:none; margin-top:3px; }
.print-nota{ margin:0 0 12px; font-size:12px; }
.print-botoes{ display:flex; flex-wrap:wrap; gap:8px; }
.print-previa{ display:flex; justify-content:center; margin-bottom:8px; padding:10px; background:var(--fundo); border:1px solid var(--linha); border-radius:var(--r-sm); }
.print-previa img{ display:block; width:auto; height:auto; max-width:100%; max-height:min(52vh, 460px); border-radius:4px; }
.print-status{ min-height:18px; margin:10px 0 0; color:var(--suave); font-size:12px; }
.print-status.erro{ color:var(--erro); }
@media (max-width:640px){ .painel-barra .painel-formatos{ display:inline-flex; } .print-ops{ grid-template-columns:1fr; } }
.painel-tirar{ position:absolute; top:8px; right:8px; z-index:5; width:26px; min-height:26px; padding:0; border-radius:999px; background:var(--cartao); color:var(--suave); border:1px solid var(--linha-forte); opacity:0; transition:opacity .12s; }
.painel-tirar:hover{ background:var(--fundo-erro); color:var(--erro); border-color:var(--erro); }
/* O olho, ao lado do X: aberto (aparece ao compartilhar) ou fechado (censurado, fica sempre a vista) */
.painel-censura{ position:absolute; top:8px; right:40px; z-index:5; width:26px; min-height:26px; padding:0; border-radius:999px; background:var(--cartao); color:var(--suave); border:1px solid var(--linha-forte); opacity:0; transition:opacity .12s; }
.painel-censura:hover{ color:var(--texto); }
.painel-censura .ico + .ico, .painel-censura[aria-pressed="true"] .ico:first-child{ display:none; }
.painel-censura[aria-pressed="true"] .ico + .ico{ display:inline-block; }
.painel-censura[aria-pressed="true"]{ opacity:1; color:var(--alerta); border-color:var(--alerta); }
.painel-edicao .grid-stack-item[data-censura] .pw-corpo{ filter:blur(6px); }
.grid-stack-item:hover .painel-tirar, .painel-tirar:focus-visible, .grid-stack-item:hover .painel-censura, .painel-censura:focus-visible{ opacity:1; }
.grid-stack-item:hover .pw .kpi-ico, .grid-stack-item[data-censura] .pw .kpi-ico{ visibility:hidden; }
@media (hover:none){ .painel-tirar, .painel-censura{ opacity:1; } }
/* Print: o que nao cabe mais no quadro fica apagado na lista */
.painel-novo.nao-cabe > .grid-stack-item-content{ opacity:.45; }
.grid-stack-placeholder > .placeholder-content{ background:var(--realce) !important; border:2px dashed var(--marca); border-radius:var(--r-md); }
/* Cartoes de numero (cartoes_kpi) no celular: 2 colunas compactas, como os blocos do Resumo */
@media (max-width:767px){
  .kpis{ grid-template-columns:repeat(2, minmax(0, 1fr)); gap:10px; }
  .kpi{ padding:12px 14px; }
  .kpi-cab{ font-size:12.5px; }
  .kpi .kpi-ico{ display:none; }
  .kpi > b{ margin-top:2px; font-size:19px; }
}
/* Graficos da analise diaria (SVG largo): no celular, texto maior e menos datas no eixo */
@media (max-width:767px){
  .grafico.velas text, .grafico.compradores text{ font-size:24px; }
  .grafico .x-opc{ display:none; }
}
/* DRE do periodo (lib/financeiro.php): subtotais em negrito, o resultado com a linha em cima e a seta
   ao lado do valor (no celular, embaixo) */
.dre td, .dre th{ padding:7px 12px; }
.dre .dre-valor{ white-space:nowrap; font-variant-numeric:tabular-nums; }
.dre .dre-valor .delta{ margin-left:8px; }
.dre .dre-subtotal td, .dre .dre-resultado td{ font-weight:600; }
.tabela .dre tr.dre-subtotal > td, .tabela .dre tr.dre-subtotal > td.nome{ background:var(--cartao-2); }
.dre .dre-resultado td{ border-top:2px solid var(--linha-forte); }
.dre .dre-deducao td.nome{ padding-left:20px; }
.dre-margem{ display:flex; flex-wrap:wrap; align-items:center; gap:6px 14px; margin:10px 0 0; color:var(--suave); font-size:13px; }
.dre-margem b{ font-size:15px; }
.dre-pe{ display:inline-flex; flex-wrap:wrap; align-items:center; gap:6px; margin-left:auto; color:var(--texto); }
.tabela .dre tr.dre-grupo > td{ padding:12px 12px 4px; background:none; color:var(--suave); font-size:12px; font-weight:600; text-transform:uppercase; letter-spacing:.04em; }
.dre .dre-subtotal td.nome a, .dre td.nome a{ color:inherit; text-decoration:underline; text-decoration-color:var(--linha-forte); text-underline-offset:3px; }
.dre td.nome{ white-space:normal; }
.dre .dre-nota{ display:block; color:var(--suave); font-size:12px; font-weight:400; }
.fin-imposto{ margin:0 0 16px; }
.fin-imposto h2{ margin:0 0 12px; }
.fin-imposto .fin-campos{ grid-template-columns:repeat(3, minmax(160px, 1fr)) auto; margin:0; }
/* So o campo do jeito escolhido (% ou valor fixo) */
.fin-imposto:has(select[name=modo] option[value=fixo]:checked) [data-imposto=percentual],
.fin-imposto:has(select[name=modo] option[value=percentual]:checked) [data-imposto=fixo]{ display:none; }
.tabela td.acoes .botao-ico{ display:inline-flex; align-items:center; justify-content:center; width:30px; height:30px; margin-right:2px; border-radius:var(--r-sm); color:var(--suave); vertical-align:middle; }
.tabela td.acoes .botao-ico:hover{ background:var(--hover); color:var(--marca); }
.fin-imposto .linha-botoes{ margin:0; }
@media (max-width:767px){ .dre td, .dre th{ padding:6px 8px; } .dre .dre-deducao td.nome{ padding-left:12px; } .dre .dre-valor .delta{ display:block; margin:1px 0 0; } }
/* Lapis da barra lateral (lib/grade.php): aceso enquanto a tela esta sendo montada */
.lateral .lapis-tela.atual{ background:var(--marca-fundo); color:#fff; }
/* Numero do bloco: o valor, a seta contra o periodo anterior e a linhazinha do periodo */
.pw-valor{ display:flex; align-items:flex-end; justify-content:space-between; gap:10px; min-width:0; }
.pw-valor-txt{ display:flex; flex-direction:column; min-width:0; }
.pw-valor-txt > small{ color:var(--suave); font-size:12px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.pw-valor-txt .delta{ font-size:12px; font-weight:600; }
.pw-mini{ flex:none; width:min(44%, 130px); height:34px; overflow:visible; cursor:help; }
.pw-mini .mini-linha{ fill:none; stroke:var(--marca); stroke-width:2; stroke-linejoin:round; }
.pw-mini .mini-area{ fill:color-mix(in srgb, var(--marca) 14%, transparent); stroke:none; }
.pw-mini.ruim .mini-linha{ stroke:var(--erro); } .pw-mini.ruim .mini-area{ fill:color-mix(in srgb, var(--erro) 12%, transparent); }
.pw-mini:focus{ outline:none; }
@container (max-width:230px){ .pw-mini{ display:none; } }
/* Regua do CPA (grafico_regua_cpa), ao lado do "71% do ticket": a barra enche a trilha ate o CPA, verde
   ate a meta e vermelha no que passou; a meta e um corte na cor do cartao (como os do mostrador do ROI),
   com a escala embaixo e a meta em verde. Cabe no bloco estreito sem empurrar o numero. */
/* Bloco largo: numero e texto a esquerda e a regua a direita, alinhada embaixo (como a linha dos outros
   numeros). Estreito: a regua desce para a linha do texto, que fica so "72%". */
/* O gap:10px de .pw-valor nao cabe entre as linhas do CPA no cartao de 110px. */
.cpa-valor{ display:grid; grid-template-columns:auto minmax(0, 1fr); grid-template-areas:"num regua" "sub regua"; column-gap:24px; row-gap:0; align-items:end; }
.cpa-valor > .pw-num{ grid-area:num; }
.cpa-valor > small{ grid-area:sub; min-width:0; color:var(--suave); font-size:12px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.cpa-valor .delta{ font-size:12px; font-weight:600; }
.cpa-valor > .cpa-regua{ grid-area:regua; justify-self:end; width:100%; max-width:340px; }
@container (max-width:300px){
  .cpa-valor{ grid-template-areas:"num num" "sub regua"; column-gap:10px; align-items:start; }
  .cpa-sub-longo{ display:none; }
}
.cpa-regua{ container-type:inline-size; min-width:64px; display:flex; flex-direction:column; gap:3px; padding:0 6px; cursor:help; }
.cpa-regua:focus{ outline:none; }
.cpa-trilho{ position:relative; height:8px; margin-top:5px; overflow:hidden; border-radius:999px; background:var(--linha); }
.cpa-trilho::after{ content:""; position:absolute; top:0; bottom:0; left:var(--meta); width:3px; margin-left:-1.5px; background:var(--cartao); }
.cpa-cheio{ position:absolute; top:0; bottom:0; left:0; border-radius:999px;
  background:linear-gradient(90deg, var(--ok) var(--meta), var(--erro) var(--meta)) 0 0 / var(--trilho) 100% no-repeat;
  animation:cpa-cheio .9s cubic-bezier(.2,.8,.2,1) both; }
@keyframes cpa-cheio{ from{ clip-path:inset(0 100% 0 0); } to{ clip-path:inset(0 0 0 0); } }
@media (prefers-reduced-motion:reduce){ .cpa-cheio{ animation:none; } }
.cpa-escala{ position:relative; height:12px; color:var(--suave); font-size:10.5px; line-height:12px; }
.cpa-escala span{ position:absolute; top:0; }
.cpa-escala span:first-child{ left:0; } .cpa-escala span:last-child{ right:0; } /* as pontas por dentro do bloco */
.cpa-escala .cpa-escala-meta{ left:var(--meta); transform:translateX(-50%); color:var(--ok); font-weight:600; }
/* Depois das regras base para nao serem sobrescritas: no cartao estreito a regua
   fica na segunda linha e precisa caber junto do valor, inclusive no print. */
@container pw (max-width:300px){
  .cpa-valor{ row-gap:1px; }
  .cpa-regua{ gap:1px; }
  .cpa-trilho{ margin-top:3px; height:7px; }
  .cpa-escala{ height:11px; font-size:10px; line-height:11px; }
}
@container (max-width:110px){ .cpa-escala span:first-child, .cpa-escala span:last-child{ display:none; } } /* regua curta: so a meta */
.pw-sub{ display:flex; align-items:center; gap:6px; margin:12px 0 4px; font-size:13px; font-weight:600; }
.pw-sub:first-child{ margin-top:0; }
.pw-corpo .pw-tabela{ margin:0; }
/* Graficos dos blocos (lib/graficos.php): enchem o bloco; o desenho estica e os rotulos sao HTML */
.pw-graf{ display:flex; flex-direction:column; gap:6px; height:100%; min-height:120px; }
.graf-legenda{ display:flex; flex-wrap:wrap; gap:4px 14px; margin:0; color:var(--suave); font-size:12px; flex:none; }
.graf-legenda span{ display:inline-flex; align-items:center; gap:6px; }
.graf-legenda i{ display:inline-block; width:12px; height:3px; border-radius:2px; }
.graf-corpo{ flex:1; min-height:0; display:grid; grid-template-columns:auto minmax(0, 1fr); grid-template-rows:minmax(0, 1fr); padding-top:8px; }
.graf-y{ position:relative; min-width:50px; margin:0 8px 20px 0; }
.graf-y span{ position:absolute; right:0; transform:translateY(-50%); font-size:12px; color:var(--suave); white-space:nowrap; font-variant-numeric:tabular-nums; }
.graf-plot{ position:relative; min-width:0; min-height:0; }
.graf-plot svg{ position:absolute; top:0; left:0; display:block; width:100%; height:calc(100% - 20px); overflow:visible; }
.graf-x{ position:absolute; left:0; right:0; bottom:0; height:20px; overflow:visible; }
.graf-x span{ position:absolute; top:4px; transform:translateX(-50%); font-size:12px; line-height:14px; color:var(--suave); white-space:nowrap; }
.graf-x span.ini{ transform:none; } .graf-x span.fim{ transform:translateX(-100%); }
@container (max-width:420px){ .graf-x span.opc{ display:none; } }
/* Colunas em HTML (vendas por dia da semana e por hora): legiveis em qualquer largura */
.graf-colunas{ display:grid; grid-template-columns:repeat(var(--n), minmax(0, 1fr)); grid-template-rows:minmax(0, 1fr); gap:4px; padding-top:6px; }
.graf-colunas.muitas{ gap:2px; }
.graf-colunas .col{ display:flex; flex-direction:column; min-width:0; min-height:0; border-radius:6px; cursor:help; }
.graf-colunas .col:hover, .graf-colunas .col:focus{ background:var(--hover); outline:none; }
.graf-colunas .trilho{ flex:1; min-height:0; display:flex; flex-direction:column; justify-content:flex-end; align-items:center; gap:3px; }
/* Coluna no padrao do Tabler (ApexCharts): cor solida da marca, no maximo 24 px, ponta de 4 px redonda e
   base reta; cresce da base ao abrir a tela */
.graf-colunas i{ display:block; width:min(70%, 24px); height:calc((100% - 20px) * var(--p) / 100); min-height:2px; border-radius:4px 4px 0 0; background:var(--marca);
  transform-origin:50% 100%; animation:barra-cresce .5s cubic-bezier(.2,.8,.2,1) backwards; }
.graf-colunas .col:hover i, .graf-colunas .col:focus i{ background:var(--marca-hover); }
.graf-colunas b{ font-size:12px; font-weight:600; color:var(--suave); white-space:nowrap; font-variant-numeric:tabular-nums; }
.graf-colunas .rot{ flex:none; height:20px; padding-top:4px; font-size:12px; line-height:14px; color:var(--suave); text-align:center; white-space:nowrap; overflow:visible; }
.graf-plot polygon, .graf-plot polyline, .graf-plot .graf-area, .graf-plot .graf-linha{ pointer-events:none; }
/* Linha de 2 px em curva suave (lib/graficos.php, grafico_curva), area em degrade leve; entram suaves */
.graf-plot .graf-linha{ fill:none; stroke-width:2; stroke-linejoin:round; stroke-linecap:round; }
.graf-plot .graf-area, .graf-plot .graf-linha{ animation:graf-entra .5s ease-out backwards; }
.graf-plot .grade-l{ stroke:var(--linha); stroke-width:1; }
.graf-plot .grade-zero{ stroke:var(--linha-forte); stroke-width:1; }
.graf-plot .vela-alvo{ fill:transparent; cursor:help; }
.graf-plot .dia-graf:hover .vela-alvo, .graf-plot .dia-graf:focus .vela-alvo{ fill:var(--hover); }
.graf-plot .vela-alvo:focus, .graf-plot .dia-graf:focus{ outline:none; }
/* Mira do grafico de linhas (como no ApexCharts): ao passar o mouse ou no foco, a linha vertical do dia e
   o marcador de cada serie (8 px, com o anel da cor do cartao para destacar de cima da linha) */
.graf-plot .graf-mira, .graf-plot .graf-marca, .graf-plot .graf-marca-anel{ opacity:0; pointer-events:none; transition:opacity .12s; }
.graf-plot .graf-mira{ stroke:var(--linha-forte); stroke-width:1; }
.graf-plot .graf-marca-anel{ fill:none; stroke:var(--cartao); stroke-width:12; stroke-linecap:round; }
.graf-plot .graf-marca{ fill:none; stroke-width:8; stroke-linecap:round; }
.graf-plot .graf-ponto:hover > *, .graf-plot .graf-ponto:focus-within > *{ opacity:1; }
/* Barras do lucro por dia (grafico_barras): em HTML por cima da grade, para a ponta redonda sair certa */
.graf-barras{ position:absolute; top:0; left:0; right:0; height:calc(100% - 20px); pointer-events:none; }
.graf-barras i{ position:absolute; width:min(24px, var(--larg)); min-height:2px; transform:translateX(-50%); border-radius:4px 4px 0 0; background:var(--ok);
  transform-origin:50% 100%; animation:barra-sobe .5s cubic-bezier(.2,.8,.2,1) backwards; }
.graf-barras i.desce{ border-radius:0 0 4px 4px; background:var(--erro); transform-origin:50% 0; }
@keyframes graf-entra{ from{ opacity:0; } }
@keyframes barra-cresce{ from{ transform:scaleY(0); } }
@keyframes barra-sobe{ from{ transform:translateX(-50%) scaleY(0); } }
.fica .graf-plot .graf-area, .fica .graf-plot .graf-linha, .fica .graf-barras i, .fica .graf-colunas i{ animation:none; }
@media (prefers-reduced-motion:reduce){ .graf-plot .graf-area, .graf-plot .graf-linha, .graf-barras i, .graf-colunas i{ animation:none; } .graf-plot .graf-ponto > *{ transition:none; } }
/* Mapa de calor: dia da semana x hora em casas. Nada passa do bloco (sem barra de rolagem dentro): o
   rotulo das horas cabe na linha de 16 px e o destaque da casa e por dentro dela */
.mapa-calor{ display:grid; grid-template-columns:34px repeat(24, minmax(0, 1fr)); grid-template-rows:repeat(7, minmax(0, 1fr)) 16px; gap:3px; overflow:hidden; }
.mapa-calor i{ min-height:8px; border-radius:4px; background:var(--cartao-2); cursor:help; }
.mapa-calor i.calor{ background:var(--marca); opacity:var(--q); }
.mapa-calor i:hover, .mapa-calor i:focus{ outline:none; box-shadow:inset 0 0 0 2px var(--texto); opacity:1; }
/* Entrada: as casas vazias aparecem juntas e as com venda crescem em onda (--t, da madrugada de segunda
   para a noite de domingo), na curva do ponteiro do ROI. Na mesma tela (filtro, "fica") nao repete. */
.mapa-calor i{ animation:calor-base .3s ease-out backwards; }
.mapa-calor i.calor{ animation:calor-entra .55s cubic-bezier(.2,.8,.2,1) var(--t, 0ms) backwards; }
@keyframes calor-base{ from{ opacity:0; } }
@keyframes calor-entra{ from{ opacity:0; transform:scale(.35); } }
.fica .mapa-calor i{ animation:none; }
@media (prefers-reduced-motion:reduce){ .mapa-calor i{ animation:none; } }
.calor-dia{ align-self:center; font-size:12px; color:var(--suave); }
.calor-hora{ font-size:12px; line-height:16px; color:var(--suave); white-space:nowrap; }
/* Celular: o mapa fica em pe (dias nas colunas, horas nas linhas), porque 24 casas na largura ficam
   com 11 px. As horas vao para a primeira coluna; os dias seguem, cada um numa coluna. */
@media (max-width:767px){
  .painel-grade .mapa-calor{ height:auto; grid-auto-flow:column; grid-template-columns:30px repeat(7, minmax(0, 1fr)); grid-template-rows:18px repeat(24, 10px); }
  .painel-grade .mapa-calor > span:not(.calor-dia){ grid-column:1; }
  .painel-grade .calor-dia{ text-align:center; font-size:11px; }
  .painel-grade .calor-hora{ font-size:11px; line-height:10px; }
}
/* Mostrador do ROI: o ponteiro entra girando do zero */
.vel-caixa{ align-items:center; justify-content:center; gap:2px; }
.velocimetro{ display:block; flex:1; min-height:0; width:100%; height:100%; }
.velocimetro path{ fill:none; stroke-width:16; stroke-linecap:round; }
.vel-ruim{ stroke:var(--erro); } .vel-medio{ stroke:var(--laranja); } .vel-bom{ stroke:var(--ok); }
.vel-marca{ font:11px var(--f-texto); fill:var(--suave); }
.vel-ponteiro{ stroke:var(--texto); stroke-width:2.2; stroke-linecap:round; transform-box:view-box; transform-origin:120px 116px; animation:ponteiro .9s cubic-bezier(.2,.8,.2,1) both; }
@keyframes ponteiro{ from{ transform:rotate(var(--de, 0deg)); } to{ transform:none; } }
.vel-centro{ fill:var(--texto); }
.vel-valor{ font:600 22px var(--f-texto); fill:var(--texto); } .vel-valor.positivo{ fill:var(--ok); } .vel-valor.medio{ fill:var(--laranja); } .vel-valor.negativo{ fill:var(--erro); }
.vel-sub{ flex:none; color:var(--suave); font-size:12px; }
@media (prefers-reduced-motion:reduce){ .vel-ponteiro{ animation:none; } }
@media (max-width:900px){ .painel-edicao{ grid-template-columns:1fr; } .painel-biblioteca{ position:static; max-height:none; } }
/* Painel da Bio (bio.php) */
.bio-topo{ display:flex; flex-wrap:wrap; align-items:center; gap:8px 14px; margin:0 0 14px; }
.bio-ordem{ display:inline-flex; gap:4px; }
.bio-ordem .tcard-icone{ min-height:28px; width:28px; }
.bio-form{ display:grid; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:12px 16px; align-items:end; }
.bio-form label{ display:flex; flex-direction:column; gap:4px; margin:0; font-size:12px; color:var(--suave); }
.bio-form label.caixa{ flex-direction:row; align-items:center; gap:8px; color:var(--texto); font-size:13px; }
.bio-form .linha-botoes{ grid-column:1 / -1; margin:0; }

/* Integracoes (lib/integracoes.php): Estilo Shopify App Store */
.store-container{ max-width:1160px; margin:0 auto; padding:20px 24px 64px; }
.store-topbar{ display:flex; align-items:center; justify-content:space-between; gap:16px; margin-bottom:24px; flex-wrap:wrap; }
.store-search-wrap{ position:relative; flex:1 1 360px; max-width:540px; display:flex; align-items:center; }
.store-search-input{ width:100%; height:44px; padding:0 44px 0 42px; border-radius:22px; border:1px solid var(--linha-forte); background:var(--cartao); font-size:14px; color:var(--texto); box-shadow:0 2px 6px rgba(0,0,0,.03); transition:border-color .15s, box-shadow .15s; }
.store-search-input:focus{ outline:none; border-color:var(--marca); box-shadow:0 0 0 3px color-mix(in srgb, var(--marca) 20%, transparent); }
.store-search-icon{ position:absolute; left:14px; color:var(--suave); display:flex; align-items:center; pointer-events:none; }
.store-search-kbd{ position:absolute; right:14px; padding:2px 7px; border-radius:4px; border:1px solid var(--linha-forte); background:var(--cartao-2); color:var(--suave); font-size:11px; font-weight:600; pointer-events:none; }
.store-topbar-stats{ display:flex; align-items:center; gap:8px; }
.store-stat-pill{ display:inline-flex; align-items:center; gap:8px; padding:6px 14px; border-radius:20px; background:var(--cartao); border:1px solid var(--linha); font-size:12px; font-weight:500; color:var(--suave); }
.store-stat-dot{ width:7px; height:7px; border-radius:50%; background:var(--ok); }

/* Hero Banner Built for Track */
.store-hero{ display:grid; grid-template-columns:1.12fr 1fr; gap:28px; align-items:center; border-radius:18px; padding:32px 36px; margin-bottom:32px; background:radial-gradient(circle at 85% 25%, #1e293b 0%, #0f172a 75%), linear-gradient(135deg, #090d16 0%, #111827 100%); color:#fff; border:1px solid rgba(255,255,255,.09); box-shadow:0 16px 36px -12px rgba(0,0,0,.45); position:relative; overflow:hidden; }
.store-hero-left{ z-index:1; }
.store-hero-pill{ display:inline-flex; align-items:center; gap:6px; font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.06em; color:#38bdf8; background:rgba(56,189,248,.12); padding:4px 10px; border-radius:14px; border:1px solid rgba(56,189,248,.25); margin-bottom:12px; }
.store-hero-title{ font-size:30px; font-weight:800; line-height:1.18; margin:0 0 12px; letter-spacing:-.02em; color:#ffffff; }
.store-hero-desc{ font-size:13.5px; line-height:1.55; color:#94a3b8; margin:0 0 18px; max-width:440px; }
.store-hero-link{ display:inline-flex; align-items:center; gap:6px; font-size:13px; font-weight:600; color:#38bdf8; text-decoration:none; transition:color .15s, transform .15s; }
.store-hero-link:hover{ color:#7dd3fc; text-decoration:none; transform:translateX(3px); }
.store-hero-right{ z-index:1; }
.store-hero-grid{ display:grid; grid-template-columns:repeat(2, 1fr); gap:10px; background:rgba(15,23,42,.65); padding:14px; border-radius:14px; border:1px solid rgba(255,255,255,.1); backdrop-filter:blur(8px); }
.store-mini-card{ display:flex; gap:10px; align-items:flex-start; padding:10px; border-radius:10px; background:rgba(255,255,255,.04); border:1px solid rgba(255,255,255,.05); text-decoration:none; color:inherit; transition:background .15s, transform .15s; }
.store-mini-card:hover{ background:rgba(255,255,255,.09); text-decoration:none; transform:translateY(-1px); }
.store-mini-info{ display:flex; flex-direction:column; gap:2px; min-width:0; }
.store-mini-title{ font-size:12.5px; font-weight:600; color:#fff; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.store-mini-rating{ font-size:11px; color:#cbd5e1; display:flex; align-items:center; gap:3px; }
.store-mini-star{ color:#f59e0b; font-size:10px; }
.store-mini-desc{ font-size:10.5px; color:#94a3b8; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.store-mini-badge{ align-self:flex-start; margin-top:3px; font-size:9.5px; font-weight:600; color:#38bdf8; background:rgba(56,189,248,.15); padding:1px 6px; border-radius:8px; border:1px solid rgba(56,189,248,.3); }

/* Header da secao */
.store-section-header{ margin-bottom:16px; }
.store-section-title{ font-size:18px; font-weight:700; margin:0 0 4px; letter-spacing:-.01em; }
.store-section-sub{ font-size:13px; margin:0; }

/* Grid de Layout (Cards + Coluna Editorial) */
.store-layout-grid{ display:grid; grid-template-columns:minmax(0, 1fr) 320px; gap:22px; align-items:start; }
.store-apps-col{ min-width:0; }
.integ-lista{ list-style:none; margin:0; padding:0; display:grid; grid-template-columns:repeat(auto-fill, minmax(280px, 1fr)); gap:14px; }
.integ-item > a, .integ-item > div{ display:flex; flex-direction:column; justify-content:space-between; gap:12px; padding:16px 18px; background:var(--cartao); border:1px solid var(--linha); border-radius:var(--r-md); color:var(--texto); min-height:175px; text-decoration:none; transition:transform .15s, box-shadow .15s, border-color .15s; }
.integ-item > a:hover{ text-decoration:none; border-color:var(--marca); transform:translateY(-2px); box-shadow:0 8px 20px -6px rgba(0,0,0,.08); }
.integ-item.integ-breve > div{ opacity:.72; }
.store-card-top{ display:flex; align-items:center; justify-content:space-between; gap:10px; }
.store-card-actions{ display:flex; align-items:center; gap:8px; }
.store-card-action-btn{ font-size:11.5px; font-weight:600; color:var(--marca); background:var(--realce); padding:3px 9px; border-radius:12px; }
.integ-item.integ-breve .store-card-action-btn{ color:var(--suave); background:var(--cartao-2); }
.integ-logo{ flex:0 0 auto; display:block; border-radius:8px; }
.integ-texto{ flex:1 1 auto; min-width:0; display:flex; flex-direction:column; gap:3px; }
.store-card-name-row b{ font-size:15px; font-weight:700; letter-spacing:-.01em; }
.store-rating{ font-size:11.5px; display:flex; align-items:center; gap:4px; margin:1px 0; }
.store-star{ color:#f59e0b; font-size:11px; }
.integ-desc{ color:var(--suave); font-size:12px; line-height:1.4; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; }
.integ-texto small.integ-erro{ color:var(--erro); font-size:11.5px; }
.store-card-footer{ display:flex; align-items:center; justify-content:space-between; gap:8px; padding-top:10px; border-top:1px solid var(--linha); margin-top:auto; }
.store-badge-built{ font-size:10px; font-weight:600; color:#0284c7; background:rgba(2,132,199,.1); padding:2px 7px; border-radius:10px; border:1px solid rgba(2,132,199,.25); }
.integ-item .selo{ flex:0 0 auto; white-space:nowrap; font-size:11px; }
.integ-seta{ flex:0 0 auto; display:grid; place-items:center; width:28px; height:28px; border-radius:50%; background:var(--cartao-2); color:var(--suave); transition:color .15s, background .15s; }
.integ-item > a:hover .integ-seta{ color:var(--marca); background:var(--realce); }

/* Coluna Lateral Editorial (Card Coral + Status) */
.store-editorial-col{ display:flex; flex-direction:column; gap:16px; }
.store-editorial-card{ background:linear-gradient(140deg, #ff6b6b 0%, #ee5253 100%); color:#fff; border-radius:14px; padding:24px 22px; box-shadow:0 12px 28px -6px rgba(238,82,83,.35); position:relative; overflow:hidden; }
.store-editorial-kicker{ font-size:10.5px; font-weight:700; text-transform:uppercase; letter-spacing:.05em; color:rgba(255,255,255,.82); display:block; margin-bottom:8px; }
.store-editorial-title{ font-size:19px; font-weight:800; line-height:1.24; margin:0 0 10px; color:#fff; }
.store-editorial-text{ font-size:12.5px; line-height:1.5; color:rgba(255,255,255,.92); margin:0 0 16px; }
.store-editorial-text code{ font-size:11px; background:rgba(0,0,0,.2); padding:1px 5px; border-radius:4px; color:#fff; }
.store-editorial-btn{ display:inline-flex; align-items:center; gap:6px; font-size:12.5px; font-weight:600; color:#fff; background:rgba(0,0,0,.22); padding:7px 13px; border-radius:8px; text-decoration:none; transition:background .15s, transform .15s; }
.store-editorial-btn:hover{ background:rgba(0,0,0,.34); text-decoration:none; color:#fff; transform:translateX(2px); }

/* Card de Status das Conexoes */
.store-status-card{ padding:18px 20px; border-radius:var(--r-md); }
.store-status-title{ font-size:13.5px; font-weight:700; margin:0 0 14px; }
.store-status-list{ list-style:none; margin:0; padding:0; display:flex; flex-direction:column; gap:10px; }
.store-status-item{ display:flex; align-items:center; gap:10px; font-size:13px; }
.store-status-name{ font-weight:600; flex:1 1 auto; }
.store-status-val .selo.sm{ font-size:10.5px; padding:2px 7px; }
.store-status-foot{ margin-top:14px; padding-top:10px; border-top:1px solid var(--linha); font-size:11px; }

/* Aba Rastreio: Ferramentas do Desenvolvedor */
.store-dev-grid{ display:flex; flex-direction:column; gap:18px; }
.store-dev-card{ padding:20px 24px; border-radius:var(--r-md); }
.store-dev-card-head{ display:flex; align-items:flex-start; gap:14px; margin-bottom:14px; }
.store-dev-icon{ display:grid; place-items:center; width:38px; height:38px; border-radius:10px; background:var(--realce); color:var(--marca); flex:0 0 auto; }
.store-dev-card-head h2{ margin:0 0 4px; font-size:15px; }
.store-dev-card-head p{ margin:0; font-size:12.5px; }
.store-code-box{ position:relative; margin:10px 0; }
.store-copy-btn{ position:absolute; right:10px; top:10px; font-size:11px; padding:4px 10px; height:auto; min-height:auto; }
.store-copy-btn.btn-copiado{ background:var(--ok); color:#fff; border-color:var(--ok); }
.store-dev-origens{ font-size:12px; margin:8px 0 0; }
.store-dev-param-block{ margin-top:14px; }

/* Trilha e outros componentes */
.integ-trilha{ display:flex; align-items:center; gap:8px; margin:0; padding:12px 24px 0; font-size:13px; color:var(--suave); }
.integ-trilha a{ display:inline-flex; align-items:center; gap:2px; }
.integ-trilha b{ color:var(--texto); font-weight:600; }
.integ-sub{ display:flex; align-items:center; gap:8px; margin:14px 0 6px; font-size:13px; font-weight:600; flex-wrap:wrap; }
.integ-codigo{ display:block; width:100%; box-sizing:border-box; font:12px/1.5 var(--f-mono); background:var(--cartao-2); border:1px solid var(--linha); border-radius:var(--r-sm); padding:10px 12px; resize:vertical; }

@media (max-width:960px){
  .store-hero{ grid-template-columns:1fr; gap:24px; padding:24px; }
  .store-layout-grid{ grid-template-columns:1fr; }
  .store-editorial-col{ order:2; }
}
@media (max-width:640px){
  .store-container{ padding:14px 16px 48px; }
  .store-hero-title{ font-size:24px; }
  .store-hero-grid{ grid-template-columns:1fr; }
  .integ-lista{ grid-template-columns:1fr; }
  .integ-trilha{ padding:12px 16px 0; }
}
/* Modo foco: a tela fica so com o gestor (sem a barra lateral, as abas, o ranking e o historico) */
html.modo-foco .lateral, html.modo-foco .abas, html.modo-foco .nav-celular, html.modo-foco .gestor-pos{ display:none !important; }
html.modo-foco .gestor-card .tcard-corpo{ max-height:calc(100vh - 220px); }
.colunas{ position:relative; }
.colunas summary{ list-style:none; display:inline-flex; align-items:center; gap:6px; cursor:pointer; min-height:var(--alt); padding:0 14px; border:1px solid var(--linha-forte); border-radius:var(--r-sm); background:var(--cartao); color:var(--texto); font-size:13px; }
.colunas summary:hover{ border-color:var(--apagado); }
.colunas summary .ico{ color:var(--suave); }
.colunas summary::-webkit-details-marker{ display:none; }
.colunas[open] > summary::before{ content:""; position:fixed; inset:0; z-index:65; background:rgba(15,23,42,.45); cursor:default; }
.colunas-painel{ position:fixed; z-index:70; left:50%; top:50%; transform:translate(-50%,-50%); width:min(820px, calc(100vw - 32px)); max-height:min(82vh, 760px); display:grid; grid-template-columns:1fr 1fr; grid-template-rows:auto minmax(0,1fr) auto; gap:12px 18px; padding:16px 18px; background:var(--cartao); border:1px solid var(--linha-forte); border-radius:var(--r-md); box-shadow:0 10px 30px var(--sombra); }
.colunas-cab{ grid-column:1 / -1; display:flex; flex-direction:column; gap:2px; }
.colunas-cab strong{ font-size:15px; }
.colunas-modelos{ display:flex; flex-wrap:wrap; align-items:center; gap:6px; margin-top:8px; font-size:12px; }
button.chip{ min-height:28px; padding:0 12px; border:1px solid var(--linha-forte); border-radius:999px; background:var(--cartao-2); color:var(--texto); font-size:12px; font-weight:500; }
button.chip:hover{ border-color:var(--apagado); background:var(--cartao-2); }
button.chip[aria-pressed=true]{ border-color:var(--marca); background:var(--realce); color:var(--marca); }
.colunas-lista, .colunas-escolhidas{ min-height:0; overflow:auto; }
.colunas-lista input[type=search]{ width:100%; margin-bottom:8px; }
.colunas-lista label{ display:flex; align-items:flex-start; gap:8px; padding:6px 4px; border-radius:var(--r-sm); cursor:pointer; }
.colunas-lista label:hover{ background:var(--hover); }
.colunas-lista label input{ flex:none; margin-top:3px; }
.colunas-lista b{ display:block; font-weight:600; font-size:13px; }
.colunas-lista small{ display:block; color:var(--suave); font-size:11px; line-height:1.35; }
.colunas-fixa, .colunas-escolhidas li{ display:flex; align-items:center; gap:6px; padding:6px 8px; margin:0 0 6px; border:1px solid var(--linha); border-radius:var(--r-sm); background:var(--cartao-2); font-size:13px; }
.colunas-fixa{ color:var(--suave); padding-left:30px; }
.colunas-escolhidas ol{ list-style:none; margin:0; padding:0; }
.colunas-escolhidas li > span:nth-child(2){ flex:1; }
.colunas-escolhidas li.arrastando{ opacity:.45; }
.colunas-escolhidas .alca{ width:16px; color:var(--apagado); cursor:grab; }
.colunas-escolhidas li button{ min-height:26px; padding:0 8px; font-size:12px; }
.colunas-escolhidas li button.neutro{ color:var(--suave); }
.colunas-escolhidas li button.neutro:hover{ color:var(--texto); }
.colunas-pe{ grid-column:1 / -1; display:flex; align-items:center; gap:8px; justify-content:flex-end; border-top:1px solid var(--linha); padding-top:12px; }
.colunas-pe a{ margin-right:auto; font-size:13px; }
@media (max-width:640px){ .colunas-painel{ grid-template-columns:1fr; top:auto; bottom:0; left:0; transform:none; width:100%; max-height:85vh; border-radius:16px 16px 0 0; } }
.tabela.gestor td, .tabela.gestor th{ text-align:right; } .tabela.gestor .nome, .tabela.gestor .st{ text-align:left; }
/* Caixa de marcar e chave de status: colunas estreitas e fixas (sem arrastar a largura) */
.tabela.gestor .marca{ width:48px; min-width:48px; max-width:48px; padding-left:16px; padding-right:12px; text-align:center; }
.tabela.gestor .marca input{ margin:0; vertical-align:middle; }
.tabela.gestor .st{ width:1%; white-space:nowrap; padding-left:12px; padding-right:16px; }
/* Largura das colunas: a linha aparece na borda do titulo ao passar o mouse; arrastar muda */
.tabela.gestor th{ position:relative; }
.redim{ position:absolute; top:0; right:-4px; width:9px; height:100%; cursor:col-resize; z-index:2; touch-action:none; }
.redim::after{ content:""; position:absolute; left:4px; top:18%; bottom:18%; width:1px; background:transparent; }
.tabela.gestor th:hover .redim::after{ background:var(--linha-forte); }
.redim:hover::after, .redim.ativo::after{ background:var(--marca) !important; width:2px; left:3px; top:0; bottom:0; }
.tabela.gestor th.largura-fixa, .tabela.gestor td.largura-fixa{ overflow:hidden; text-overflow:ellipsis; }
.tabela.gestor td.quebra{ min-width:200px; }
.tabela.gestor tr.total td{ background:var(--cartao-2); font-weight:600; }
.positivo{ color:var(--ok); } .negativo{ color:var(--erro); } .medio{ color:var(--laranja); }
/* Gestor: botao da analise diaria, que aparece ao passar o mouse na campanha (no toque, sempre) */
/* Botao da analise diaria: so o icone do grafico (o nome vem na dica), na linha ao passar o mouse */
a.analise{ display:inline-flex; align-items:center; justify-content:center; width:24px; height:22px; margin-left:8px; border:1px solid var(--linha-forte); border-radius:var(--r-sm); background:var(--cartao); color:var(--suave); vertical-align:-5px; opacity:0; transition:opacity .12s, color .12s, border-color .12s; }
a.analise:hover{ color:var(--marca); border-color:var(--marca); text-decoration:none; }
.tabela.gestor tr:hover a.analise, a.analise:focus-visible{ opacity:1; }
@media (hover:none){ a.analise{ opacity:1; } }
/* Analise diaria da campanha: um dia por linha (como a planilha); hoje, ao vivo, por ultimo */
.campanha-cab{ margin:0 0 14px; }
.campanha-cab p{ margin:8px 0 0; }
.campanha-topo{ display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:8px 16px; }
.campanha-topo .barra-vendas{ margin:0; }
.campanha-nome{ display:flex; flex-wrap:wrap; align-items:center; gap:4px 10px; min-width:0; }
.campanha-nome h2{ margin:0; font-size:17px; }
/* Orcamento na linha do nome: o lapis aparece ao passar o mouse (no toque, sempre) */
.campanha-orc{ display:inline-flex; align-items:center; gap:5px; padding:3px 8px; border:1px solid transparent; border-radius:var(--r-sm); color:var(--suave); font-size:13px; white-space:nowrap; }
.campanha-orc b{ color:var(--texto); font-weight:600; }
.campanha-orc small{ font-size:12px; }
summary.campanha-orc{ list-style:none; cursor:pointer; }
summary.campanha-orc::-webkit-details-marker{ display:none; }
summary.campanha-orc .ico{ color:var(--suave); opacity:0; transition:opacity .12s; }
.campanha-cab:hover summary.campanha-orc .ico, summary.campanha-orc:focus-visible .ico{ opacity:1; }
summary.campanha-orc:hover{ border-color:var(--linha-forte); background:var(--cartao-2); }
summary.campanha-orc:hover .ico{ color:var(--marca); }
@media (hover:none){ summary.campanha-orc .ico{ opacity:1; } }
.orc-inline[open] > summary{ display:none; }
.orc-inline-form{ display:flex; flex-wrap:wrap; align-items:center; gap:6px; }
.orc-inline-form input[name=valor]{ width:110px; min-width:0; padding:0 8px; font-weight:600; }
.orc-inline-form .sel{ max-width:260px; }
.orc-inline-form button{ width:var(--alt); height:var(--alt); padding:0; }
.campanha-linha{ display:flex; flex-wrap:wrap; align-items:center; gap:6px 16px; margin-top:10px; font-size:13px; }
.campanha-linha code{ font-size:12px; }
.campanha-linha .colunas{ margin-left:auto; }
.tabela.gestor td.dia, .tabela.gestor th.dia{ text-align:left; }
.tabela.gestor tr.total td.dia{ font-weight:600; }
.tabela.gestor tr.ao-vivo-linha td{ background:var(--hover); }
/* Analise diaria, em cima: graficos (velas como as de bolsa, compradores e ROI) e a leitura */
.rgrade.analise .rc{ min-height:0; }
.grafico.velas, .grafico.compradores{ margin-top:6px; }
.grafico .vela-alvo{ fill:transparent; cursor:help; }
.grafico .vela:hover .vela-alvo, .grafico .dia-graf:hover .vela-alvo, .grafico .vela:focus .vela-alvo, .grafico .dia-graf:focus .vela-alvo{ fill:var(--hover); }
.grafico .vela:focus, .grafico .dia-graf:focus{ outline:none; }
.grafico .vela.sobe rect:not(.vela-alvo){ fill:var(--ok); } .grafico .vela.desce rect:not(.vela-alvo){ fill:var(--erro); }
.grafico .vela.sobe line{ stroke:var(--ok); } .grafico .vela.desce line{ stroke:var(--erro); }
.grafico .vela line{ stroke-width:1.2; }
.grafico .ref-1{ stroke:var(--erro); stroke-width:1; stroke-dasharray:3 3; opacity:.6; }
.grafico .ref-2{ stroke:var(--ok); stroke-width:1; stroke-dasharray:3 3; opacity:.6; }
.grafico .linha-roi{ fill:none; stroke:var(--suave); stroke-width:1.5; stroke-linejoin:round; pointer-events:none; }
.grafico .ponto{ fill:var(--apagado); pointer-events:none; } .grafico .ponto.positivo{ fill:var(--ok); } .grafico .ponto.medio{ fill:var(--laranja); } .grafico .ponto.negativo{ fill:var(--erro); }
.grafico .dia-graf .barra{ fill:url(#grad-azul-v); opacity:.9; }
.leitura{ list-style:none; margin:4px 0 0; padding:0; display:flex; flex-direction:column; gap:9px; font-size:13px; line-height:1.4; }
.leitura li{ position:relative; padding-left:16px; }
.leitura li::before{ content:""; position:absolute; left:0; top:6px; width:8px; height:8px; border-radius:50%; background:var(--apagado); }
.leitura li.ok::before{ background:var(--ok); } .leitura li.alerta::before{ background:var(--laranja); } .leitura li.erro::before{ background:var(--erro); } .leitura li.neutro::before{ background:var(--marca); }
.analise-sub{ margin:6px 0 0; font-size:12px; }
/* Retencao do video (analise do anuncio): barras com o gradiente, de quem deu play ate o fim */
.retencao{ list-style:none; margin:4px 0 8px; padding:0; display:flex; flex-direction:column; gap:9px; }
.retencao li{ display:grid; grid-template-columns:78px 1fr 44px; align-items:center; gap:10px; font-size:13px; cursor:default; }
.retencao li > span:first-child{ color:var(--suave); }
.retencao b{ text-align:right; font-weight:600; }
.ret-barra{ height:12px; border-radius:6px; background:var(--cartao-2); overflow:hidden; }
.ret-barra i{ display:block; height:100%; border-radius:6px; background:linear-gradient(90deg, var(--grad-a), var(--grad-b)); }
/* Orcamento na analise diaria: mudar agora e programar lado a lado */
.orcamento h3{ font-size:13px; margin:16px 0 8px; }
.orc-novo > summary{ list-style:none; display:inline-flex; align-items:center; gap:6px; min-height:var(--alt); padding:0 14px; border:1px solid var(--marca-fundo); border-radius:var(--r-sm); background:var(--marca-fundo); color:#fff; font-size:13px; font-weight:500; cursor:pointer; }
.orc-novo > summary::-webkit-details-marker{ display:none; }
.orc-novo > summary:hover{ background:var(--marca-fundo-hover); }
.orc-novo[open] > summary{ background:var(--cartao-2); color:var(--texto); border:1px solid var(--linha-forte); }
.orc-novo .orc-form{ max-width:620px; margin-top:10px; }
.orc-grade{ display:grid; grid-template-columns:repeat(auto-fit,minmax(300px,1fr)); gap:12px 24px; }
.orc-form{ display:flex; flex-direction:column; gap:8px; padding:12px 14px; border:1px solid var(--linha); border-radius:var(--r-md); background:var(--cartao-2); }
.orc-form h3{ margin:0 0 2px; }
.orc-form label{ display:flex; flex-direction:column; gap:3px; font-size:12px; color:var(--suave); }
.orc-form select, .orc-form input:not([type=checkbox]):not([type=radio]){ width:100%; min-width:0; }
.orc-form button{ align-self:flex-start; }
.orc-linha{ display:flex; flex-wrap:wrap; gap:8px 12px; }
.orc-linha > label:not(.orc-op){ flex:1 1 120px; }
.orc-dias{ display:flex; flex-wrap:wrap; gap:4px 12px; }
.orc-form label.orc-op{ flex-direction:row; align-items:center; gap:5px; color:var(--texto); font-size:13px; }
/* Analise diaria: justa, para as 17 colunas da planilha caberem na tela sem rolar para o lado */
.tabela.dias table{ font-size:12px; }
.tabela.dias th, .tabela.dias td{ padding:6px 5px; }
.tabela.dias th{ white-space:normal; line-height:1.25; vertical-align:bottom; }
.tabela.dias th:first-child, .tabela.dias td:first-child{ padding-left:12px; }
.tabela.dias th:last-child, .tabela.dias td:last-child{ padding-right:12px; }
.tabela.dias .info{ width:13px; height:13px; }
.tabela.dias th .info{ display:flex; margin:3px 0 0 auto; } .tabela.dias th:first-child .info{ margin-left:0; }
.tabela.dias td.dia{ white-space:nowrap; }
/* Titulo que ordena na tela: botao com cara de texto e a seta da ordem */
button.ordena{ display:inline; min-height:0; padding:0; border:0; background:none; color:inherit; font:inherit; font-weight:inherit; text-align:inherit; cursor:pointer; }
button.ordena:hover{ background:none; color:var(--texto); }
th[aria-sort] > button.ordena{ color:var(--texto); font-weight:600; }
th[aria-sort=ascending] > button.ordena::after{ content:" ↑"; }
th[aria-sort=descending] > button.ordena::after{ content:" ↓"; }
.tabela.dias .ao-vivo{ display:flex; margin:1px 0 0; font-size:11px; }
.ao-vivo{ display:inline-flex; align-items:center; gap:5px; margin-left:6px; color:var(--ok); font-size:12px; font-weight:600; }
.ao-vivo::before{ content:""; width:7px; height:7px; border-radius:50%; background:var(--ok); animation:pulsar 1.6s ease-in-out infinite; }
@keyframes pulsar{ 50%{ opacity:.35; } }
@media (prefers-reduced-motion:reduce){ .ao-vivo::before{ animation:none; } }
/* Financeiro: formulario da despesa na largura toda (como os outros blocos), campos numa grade */
.fin-form{ margin-top:16px; }
.fin-form h2{ margin:0 0 12px; }
.fin-campos{ display:grid; grid-template-columns:minmax(220px,2fr) repeat(5,minmax(130px,1fr)); gap:12px; align-items:end; margin:0 0 14px; }
.fin-campos label{ display:flex; flex-direction:column; gap:4px; min-width:0; font-size:12px; color:var(--suave); }
.fin-campos input, .fin-campos select{ width:100%; min-width:0; }
.fin-campos [hidden]{ display:none; }
@media (max-width:1100px){ .fin-campos{ grid-template-columns:repeat(auto-fit,minmax(170px,1fr)); } .fin-campos .fin-desc{ grid-column:1 / -1; } }
.form-linha{ display:inline; margin:0 0 0 8px; }
/* Filtro de periodo: as duas datas so aparecem no "De uma data a outra" */
.datas{ display:contents; } .datas[hidden]{ display:none; } [data-so][hidden]{ display:none !important; }
.topo input[type=date]{ min-width:0; }
/* Filtro de produto do topo: varios de uma vez, numa lista que abre como um select */
.multi{ position:relative; }
.multi > summary{ list-style:none; position:relative; padding-right:30px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.multi > summary::-webkit-details-marker{ display:none; }
.multi > summary::after{ content:""; position:absolute; right:12px; top:50%; width:6px; height:6px; border-right:1.8px solid var(--suave); border-bottom:1.8px solid var(--suave); transform:translateY(-70%) rotate(45deg); }

.multi-painel{ position:absolute; z-index:45; left:0; top:calc(100% + 4px); min-width:100%; width:max-content; max-width:min(380px, calc(100vw - 24px)); max-height:60vh; overflow:auto; padding:5px; background:var(--cartao); border:1px solid var(--linha-forte); border-radius:10px; box-shadow:0 12px 32px var(--sombra); color:var(--texto); font-size:13px; }
.multi-painel label{ display:flex; flex-direction:row; align-items:center; gap:8px; padding:6px 8px; border-radius:var(--r-sm); color:var(--texto); font-size:13px; cursor:pointer; }
.multi-painel label:hover{ background:var(--hover); }
/* A caixa ao lado do nome, alinhada a esquerda, em qualquer tela: o .resumo-filtros label (coluna)
   vinha depois e passava por cima (pedido do Kenio, 07/10) */
.sel-painel.multi-painel label, .resumo-filtros .multi-painel label, .multi-painel label{ flex-direction:row; align-items:center; justify-content:flex-start; text-align:left; min-width:0; flex:none; gap:10px; color:var(--texto); }
.multi-painel label input{ flex:none; margin:0; }
.multi-painel .multi-todos{ font-weight:600; border-bottom:1px solid var(--linha); border-radius:var(--r-sm) var(--r-sm) 0 0; margin-bottom:4px; padding-bottom:9px; }
.sel-multi .multi-painel{ max-height:60vh; }
.tabela.gestor a.ordena{ color:inherit; } .tabela.gestor a.ordena.atual{ color:var(--texto); font-weight:600; }
.tabela.gestor a.abre{ color:var(--texto); } .tabela.gestor a.abre:hover strong{ color:var(--marca); text-decoration:underline; }
.delta{ font-size:12px; color:var(--suave); white-space:nowrap; } .delta.bom{ color:var(--ok); } .delta.ruim{ color:var(--erro); } .delta.novo{ color:var(--marca); }
/* Gestor: comparar com (no alto) e o ranking (painel de bolsa) */
@media (max-width:640px){ .sel-botao, .multi > summary, .campo-periodo .sel-botao, .campo-data .sel-botao{ min-width:0; } }
.ranking-bloco{ margin:0 0 16px; }
.ranking-criterios{ margin:2px 0 6px; align-self:flex-start; }
.ranking{ list-style:none; margin:0; padding:0; }
.ranking li{ display:grid; grid-template-columns:36px 52px minmax(0,1fr) 116px 76px 110px; align-items:center; gap:10px; padding:8px 2px; border-bottom:1px solid var(--linha); font-size:13px; font-variant-numeric:tabular-nums; }
.ranking li:last-child{ border-bottom:0; }
.ranking .rk-cab{ padding-top:2px; font-size:12px; color:var(--suave); }
.ranking .rk-num{ text-align:right; }
.ranking b.rk-num{ font-size:14px; font-weight:600; }
.rk-pos{ font-weight:600; color:var(--suave); }
.ranking li:nth-child(2) .rk-pos{ color:var(--texto); }
.rk-nome{ display:flex; align-items:baseline; gap:6px; min-width:0; }
.rk-nome a, .rk-nome strong{ overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.rk-nome small{ overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.rk-st{ flex:none; width:7px; height:7px; border-radius:50%; background:var(--linha-forte); align-self:center; }
.rk-st.on{ background:var(--ok); }
.rk-curva{ display:block; width:100%; height:28px; overflow:visible; }
.rk-curva polyline{ fill:none; stroke:var(--apagado); stroke-width:1.5; stroke-linejoin:round; stroke-linecap:round; }
.rk-curva.bom polyline{ stroke:var(--ok); } .rk-curva.ruim polyline{ stroke:var(--erro); }
.rk-zero{ stroke:var(--linha-forte); stroke-width:1; stroke-dasharray:2 2; vector-effect:non-scaling-stroke; }
@media (max-width:760px){
  .ranking li{ grid-template-columns:30px minmax(0,1fr) auto; grid-template-areas:"pos nome val" "mov graf var"; row-gap:2px; }
  .ranking .rk-cab{ display:none; }
  .rk-pos{ grid-area:pos; } .rk-nome{ grid-area:nome; } .ranking b.rk-num{ grid-area:val; }
  .rk-mov{ grid-area:mov; } .rk-graf{ grid-area:graf; } .ranking span.rk-num{ grid-area:var; }
}
.trilha{ margin:0 0 12px; }
/* Botao so com icone (Atualizar): quadrado, gira enquanto busca */
.botao-icone{ display:inline-flex; align-items:center; justify-content:center; width:var(--alt); height:var(--alt); padding:0; background:var(--cartao); color:var(--suave); border:1px solid var(--linha-forte); border-radius:var(--r-sm); }
.botao-icone:hover{ background:var(--hover); color:var(--marca); border-color:var(--marca); }
.botao-icone.girando svg, .conta-icone.girando svg{ animation:girar .8s linear infinite; }
@keyframes girar{ to{ transform:rotate(360deg); } }
@media (prefers-reduced-motion:reduce){ .botao-icone.girando svg, .conta-icone.girando svg{ animation:none; } }
/* Aparencia: a paleta no topo abre os temas prontos e a cor livre (como na UTMify) */
.cartao .tema-form{ max-width:340px; }
/* Link do nome no topo: Configuracoes */
a.conta-nome{ display:inline-flex; align-items:center; gap:6px; color:var(--texto); text-decoration:none; padding:4px 8px; border-radius:var(--r-sm); }
a.conta-nome:hover{ background:var(--hover); text-decoration:none; }
a.conta-nome .conta-cfg{ color:var(--suave); font-size:12px; }
@media (max-width:640px){ a.conta-nome .conta-cfg{ display:none; } }
/* Configuracoes: perfil (foto) e o Sair */
.perfil-linha{ display:flex; align-items:center; gap:16px; margin:0 0 14px; }
.perfil-linha b{ display:block; font-size:15px; margin:0 0 4px; }
.perfil-linha form{ display:inline-flex; }
/* Foto do perfil: o lapis na borda da bolinha troca a foto */
.perfil-foto{ position:relative; display:inline-flex; flex:none; margin:0; }
.perfil-foto .avatar{ box-shadow:0 0 0 1px var(--linha); }
.perfil-lapis{ position:absolute; right:-2px; bottom:-2px; display:inline-flex !important; align-items:center; justify-content:center; width:28px; height:28px; margin:0 !important; border-radius:50%; background:var(--marca-fundo); color:#fff !important; border:2px solid var(--cartao); cursor:pointer; }
.perfil-lapis:hover{ background:var(--marca-fundo-hover); }
.perfil-lapis:focus-within{ outline:2px solid var(--marca); outline-offset:2px; }
.perfil-lapis input{ position:absolute; width:1px; height:1px; opacity:0; }
.perfil-info{ display:flex; flex-direction:column; align-items:flex-start; gap:4px; }
.perfil-info .discreto{ min-height:28px; padding:0 10px; font-size:12px; }
.botao-arquivo{ display:inline-flex !important; flex-direction:row !important; align-items:center; gap:6px; margin:0 !important; min-height:var(--alt); padding:0 14px; background:var(--marca-fundo); color:#fff !important; border-radius:var(--r-sm); font-weight:500; font-size:13px !important; cursor:pointer; }
.botao-arquivo:hover{ background:var(--marca-fundo-hover); }
.botao-arquivo input{ position:absolute; width:1px; height:1px; opacity:0; }
.perfil-sair{ border-top:1px solid var(--linha); padding-top:12px; }
/* Configuracoes */
.cfg-titulo{ font-size:20px; margin:0 0 14px; }
.cfg-grade{ display:grid; grid-template-columns:repeat(auto-fit,minmax(340px,1fr)); gap:16px; margin:0 0 16px; align-items:start; }
.cfg-grade .cartao{ max-width:none; margin:0; }
.cfg-grade h3{ font-size:14px; margin:18px 0 8px; }
.cfg-campo{ display:flex; flex-direction:column; gap:4px; margin:0 0 12px; font-size:13px; }
.cfg-campo select, .cfg-campo input{ max-width:340px; }
.cfg-horas{ display:flex; flex-direction:column; gap:10px; margin:0 0 14px; }
.cfg-chave{ display:flex; align-items:center; justify-content:space-between; gap:12px; max-width:340px; cursor:pointer; }
.cfg-chave input{ position:absolute; opacity:0; width:1px; height:1px; }
.cfg-chave i{ position:relative; flex:none; width:36px; height:20px; border-radius:10px; background:var(--linha-forte); transition:background .15s; }
.cfg-chave i::after{ content:""; position:absolute; top:2px; left:2px; width:16px; height:16px; border-radius:50%; background:#fff; box-shadow:0 1px 2px rgba(0,0,0,.2); transition:left .15s; }
.cfg-chave input:checked + i{ background:var(--marca); } .cfg-chave input:checked + i::after{ left:18px; }
.cfg-chave input:focus-visible + i{ outline:2px solid var(--marca); outline-offset:2px; }
.cfg-padroes{ display:flex; flex-direction:column; gap:8px; max-width:420px; margin:0 0 6px; }
.cfg-padroes label{ display:flex; flex-wrap:wrap; align-items:center; gap:6px; padding:10px 12px; border:1px solid var(--linha); border-radius:var(--r-sm); cursor:pointer; }
.cfg-padroes label:has(input:checked){ border-color:var(--marca); background:var(--realce); }
.cfg-previa{ display:flex; gap:10px; align-items:flex-start; max-width:380px; padding:10px 12px; border-radius:12px; background:#111827; color:#fff; }
.cfg-previa-icone{ flex:none; display:flex; align-items:center; justify-content:center; width:34px; height:34px; border-radius:8px; background:var(--marca-fundo); color:#fff; }
.cfg-previa b{ display:block; font-size:13px; } .cfg-previa span{ font-size:12px; color:#D1D5DB; }
.cfg-aparelhos{ margin-top:10px; }
/* Dentro de cartao, label e coluna e input ocupa a linha: aqui, interruptor e opcao ficam na linha do texto */
.cartao .cfg-chave, .cartao .cfg-padroes label{ flex-direction:row; margin-bottom:0; color:var(--texto); font-size:13px; }
.cartao .cfg-padroes label{ align-items:center; }
.cartao input[type=checkbox], .cartao input[type=radio]{ width:auto; }
.cfg-previa + .cfg-campo{ margin-top:16px; }
/* Gestor: chave liga/pausa e caixas de marcar */
.chave-form{ display:inline-block; margin:0 6px 0 0; vertical-align:middle; }
.chave{ position:relative; display:inline-block; width:34px; height:20px; min-height:0; padding:0; border-radius:10px; border:0; background:var(--linha-forte); cursor:pointer; }
.chave:hover{ background:var(--apagado); }
.chave span{ position:absolute; top:2px; left:2px; width:16px; height:16px; border-radius:50%; background:#fff; box-shadow:0 1px 2px rgba(0,0,0,.2); transition:left .15s; }
.chave.ligada{ background:var(--marca); } .chave.ligada:hover{ background:var(--marca-hover); }
.chave.ligada span{ left:16px; }
.chave:disabled, .chave:disabled:hover{ opacity:.55; cursor:not-allowed; background:var(--linha-forte); }
.chave.ligada:disabled{ background:var(--marca); }
.chave:focus-visible{ outline:2px solid var(--marca); outline-offset:2px; }
th.marca, td.marca{ width:34px; text-align:center; }
.status-meta{ display:inline-flex; align-items:center; gap:6px; color:var(--suave); }
.status-meta::before{ content:""; width:7px; height:7px; border-radius:50%; background:var(--apagado); }
.status-meta.ativo{ color:var(--texto); } .status-meta.ativo::before{ background:#16A34A; }
.status-meta.alerta{ color:var(--alerta); } .status-meta.alerta::before{ background:#F59E0B; }
.aviso-meta{ background:var(--cartao); border:1px solid var(--linha); border-left:3px solid var(--marca); border-radius:var(--r-sm); padding:8px 12px; }
.legenda{ font-size:12px; }
.ajuda-tabela{ margin:8px 0 14px; }
.ajuda-tabela > summary{ display:inline-flex; align-items:center; gap:6px; min-height:32px; color:var(--suave); font-size:12px; font-weight:500; cursor:pointer; list-style:none; }
.ajuda-tabela > summary::-webkit-details-marker{ display:none; }
.ajuda-tabela > summary:hover, .ajuda-tabela[open] > summary{ color:var(--texto); }
.ajuda-tabela > p{ margin:4px 0 0; max-width:900px; }
.grafico{ display:block; width:100%; height:auto; margin-top:4px; }
.grafico text{ font:11px var(--f-texto); fill:var(--suave); }
.grafico .grade-l{ stroke:var(--linha); stroke-width:1; }
.grafico .barra{ fill:url(#grad-azul-v); }
.grafico .barra-f{ fill:#C13584; } .grafico .barra-m{ fill:#1D6FF2; }
/* Organico: quem segue x quem interage */
.publico-comp{ list-style:none; margin:4px 0 0; padding:0; display:flex; flex-direction:column; gap:8px; font-size:13px; }
.publico-comp li{ display:grid; grid-template-columns:minmax(0,1fr) 58px 66px 80px; align-items:center; gap:8px; font-variant-numeric:tabular-nums; }
.publico-comp li > span:not(:first-child){ text-align:right; }
.publico-comp .pc-cab{ font-size:12px; color:var(--suave); }
.legenda-grafico{ display:flex; align-items:center; gap:6px; margin:0; color:var(--suave); font-size:12px; }
.legenda-grafico i{ display:inline-block; width:12px; height:3px; margin-left:10px; }
.legenda-grafico i:first-child{ margin-left:0; }

/* Resumo: blocos lado a lado, barras simples no lugar de grafico de rosca */
.grade{ display:grid; grid-template-columns:repeat(auto-fit,minmax(320px,1fr)); gap:16px; margin-bottom:16px; }
.bloco{ background:var(--cartao); border:1px solid var(--linha); border-radius:var(--r-md); padding:14px 16px; }
.bloco h2{ margin:0 0 10px; }
.barras{ display:grid; grid-template-columns:minmax(90px,max-content) 1fr auto; gap:6px 12px; align-items:center; }
.barras .rot{ color:var(--texto); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; max-width:240px; }
.barras .trilho{ height:8px; background:var(--cartao-2); border-radius:2px; overflow:hidden; }
.barras .trilho i{ display:block; height:100%; background:var(--marca); border-radius:2px; }
.barras .val{ text-align:right; white-space:nowrap; }
.barras .val span{ color:var(--suave); margin-left:8px; }
/* Resumo como o da UTMify: grade de 12 colunas, cartoes, rosca e aneis */
.resumo-aviso{ margin:0 0 12px; font-size:13px; }
.rgrade{ display:grid; grid-template-columns:repeat(12,minmax(0,1fr)); gap:12px; margin:0 0 12px; }
.rgrade > *{ min-width:0; margin:0 !important; }
.rgrade .c2{ grid-column:span 2; } .rgrade .c3{ grid-column:span 3; } .rgrade .c4{ grid-column:span 4; } .rgrade .c6{ grid-column:span 6; } .rgrade .c8{ grid-column:span 8; } .rgrade .c12{ grid-column:1 / -1; } .rgrade .r2{ grid-row:span 2; }
.rc{ display:flex; flex-direction:column; gap:6px; padding:14px 16px; background:var(--cartao); border:1px solid var(--linha); border-radius:var(--r-md); }
.rc-cab{ display:flex; justify-content:space-between; align-items:flex-start; gap:8px; color:var(--suave); font-size:13px; font-weight:500; }
.rc-tit{ display:inline-flex; align-items:center; gap:6px; min-width:0; }
.rc > b{ font-size:24px; font-weight:600; line-height:1.2; font-variant-numeric:tabular-nums; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.rc > small{ color:var(--suave); font-size:12px; }
.rc-link{ margin-top:auto; font-size:13px; }
.rosca-caixa{ display:flex; flex-direction:column; align-items:center; gap:14px; flex:1; justify-content:center; }
.rosca{ width:min(200px,70%); height:auto; }
.rosca-fundo{ fill:none; stroke:var(--cartao-2); stroke-width:6; }
.rosca circle[data-dica]{ cursor:help; transition:opacity .12s; }
.rosca:hover circle[data-dica]:not(:hover){ opacity:.55; } .rosca circle[data-dica]:focus{ outline:none; }
.rosca-rot{ font:4px var(--f-texto); fill:var(--suave); text-anchor:middle; }
.rosca-num{ font:600 7px var(--f-texto); fill:var(--texto); text-anchor:middle; }
.rosca-leg{ display:flex; flex-wrap:wrap; justify-content:center; gap:6px 14px; margin:0; padding:0; list-style:none; font-size:13px; }
.rosca-leg i{ display:inline-block; width:10px; height:10px; border-radius:50%; margin-right:5px; vertical-align:-1px; }
/* Rodape de um bloco do Resumo/Trafego (ex.: melhor conversao) */
.rc-rodape{ margin-top:auto; padding-top:10px; border-top:1px solid var(--linha); color:var(--suave); font-size:12px; }
.rc-rodape b{ color:var(--texto); font-weight:600; }
.ver-tabela{ margin:0 0 20px; } .ver-tabela > summary{ display:inline-block; cursor:pointer; color:var(--marca); font-weight:500; margin:0 0 10px; }
.lista-aneis{ list-style:none; margin:4px 0 0; padding:0; display:flex; flex-direction:column; gap:10px; }
.lista-aneis li{ display:grid; grid-template-columns:minmax(0,1fr) auto 24px 52px; align-items:center; gap:10px; font-size:13px; }
.lista-aneis .rot{ min-width:0; overflow:hidden; text-overflow:ellipsis; }
.lista-aneis .n{ color:var(--suave); font-variant-numeric:tabular-nums; }
.lista-aneis .pct{ text-align:right; font-weight:600; font-variant-numeric:tabular-nums; }
.anel{ width:24px; height:24px; }
.anel-fundo{ fill:none; stroke:var(--cartao-2); stroke-width:5; }
.anel-valor{ fill:none; stroke:var(--marca); stroke-width:5; }
@media (max-width:1100px){
  .rgrade{ grid-template-columns:repeat(6,minmax(0,1fr)); }
  .rgrade .c2{ grid-column:span 2; } .rgrade .c3, .rgrade .c4, .rgrade .c6{ grid-column:span 3; } .rgrade .c8{ grid-column:span 6; } .rgrade .r2{ grid-row:auto; }
  .rgrade > section.c4, .rgrade > section.c8{ grid-column:span 6; }
}
@media (max-width:640px){
  .rgrade{ grid-template-columns:repeat(2,minmax(0,1fr)); gap:8px; }
  .rgrade > *{ grid-column:1 / -1 !important; }
  .rgrade > .rc.c2, .rgrade > .rc.c3, .rgrade > .rc.c6{ grid-column:span 1 !important; }
  .rc > b{ font-size:19px; }
}
/* Funil em fluxo (resumo_funil) */
.fluxo-cab, .fluxo-pct, .fluxo-pe{ display:grid; grid-template-columns:repeat(var(--n),minmax(0,1fr)); text-align:center; }
.fluxo-cab > span{ display:flex; flex-wrap:wrap; justify-content:center; align-items:center; gap:0 2px; min-width:0; padding:0 6px 10px; font-size:13px; font-weight:600; color:var(--suave); overflow-wrap:anywhere; }
.fluxo-cab .nw{ display:inline-flex; align-items:center; white-space:nowrap; }
.fluxo-corpo{ position:relative; height:150px; --escala:1.5px; }
.fluxo-corpo svg{ position:absolute; inset:0; width:100%; height:100%; }
.fluxo-corpo line{ stroke:var(--linha-forte); stroke-width:1; }
.fluxo-pct{ position:absolute; inset:0; align-items:center; pointer-events:none; }
.fluxo-pct b{ font-size:20px; font-weight:700; font-variant-numeric:tabular-nums; }
.fluxo-pct b.dentro{ color:#fff; }
.fluxo-pct b.fora{ color:var(--texto); transform:translateY(calc(var(--h) * var(--escala) * -0.5 - 14px)); }
.fluxo-pe b{ padding-top:10px; font-size:16px; font-weight:600; font-variant-numeric:tabular-nums; }
@media (max-width:640px){ .fluxo-cab span{ font-size:11px; padding:0 2px 8px; } .fluxo-pct b{ font-size:13px; } .fluxo-pe b{ font-size:13px; } .fluxo-corpo{ height:110px; --escala:1.1px; } }
.bloco + .bloco, .grade + .bloco, .bloco + .grade{ margin-top:16px; }
.grade > .bloco{ margin-top:0; }

/* Filtro por tipo de evento */
.filtro-eventos{ display:flex; flex-wrap:wrap; gap:4px 18px; margin:0 0 4px; }
.filtro-eventos a{ color:var(--suave); padding:2px 0; border-bottom:2px solid transparent; }
.filtro-eventos a b{ color:var(--texto); font-weight:600; margin-left:4px; }
.filtro-eventos a:hover{ color:var(--texto); text-decoration:none; }
.filtro-eventos a.atual{ color:var(--texto); border-bottom-color:var(--marca); }
.filtro-eventos a.compra b{ color:var(--ok); }

/* Canal: icone pequeno, cor so no icone */
.canal{ display:inline-flex; align-items:center; gap:6px; white-space:nowrap; }
.canal .ico{ width:14px; height:14px; }
.canal-instagram .ico{ color:#C13584; } .canal-facebook .ico, .canal-meta .ico, .canal-compartilhado .ico{ color:#1877F2; }
.canal-google .ico{ color:#EA4335; } .canal-organico .ico{ color:#16A34A; } .canal-outros .ico, .canal-direto .ico{ color:var(--apagado); }

@media (max-width:640px){ .topo, .abas{ padding-left:16px; padding-right:16px; } main{ padding:16px; } select{ min-width:130px; }
  .grade{ grid-template-columns:1fr; } }
/* Casca nova (lib/casca.php, a partir de 1000 px): a lateral de 244 px tira largura do conteudo (a 1000 px sobram 676), entao as grades
   passam para o desenho estreito antes do que passavam. Resumo (.painel-grade): o desenho do celular, de 1000 a 1091 px (conteudo abaixo de
   768 px, como era). Blocos .rgrade: 6 colunas, de 1000 a 1343 px (conteudo abaixo de 1100 px, como era). Lateral recolhida: o conteudo e
   mais largo e vale o desenho de sempre. */
@media (min-width:1000px) and (max-width:1091px){
  .cas-pagina:not(.lat-recolhida) .painel-grade{ grid-template-columns:repeat(2, minmax(0, 1fr)); grid-auto-rows:auto; gap:10px; }
  .cas-pagina:not(.lat-recolhida) .resumo-cab + .painel-grade{ margin-top:10px; }
  .cas-pagina:not(.lat-recolhida) .painel-item{ grid-column:var(--mc) / span var(--mw); grid-row:auto; order:var(--mo); }
  .cas-pagina:not(.lat-recolhida) .painel-item.so-computador{ display:none; }
  .cas-pagina:not(.lat-recolhida) .painel-item.so-celular{ display:block; }
  .cas-pagina:not(.lat-recolhida) .painel-grade .pw-corpo{ overflow:visible; }
  .cas-pagina:not(.lat-recolhida) .painel-grade .pw-graf{ height:230px; min-height:0; }
  .cas-pagina:not(.lat-recolhida) .painel-grade .vel-caixa{ height:210px; }
  .cas-pagina:not(.lat-recolhida) .painel-grade .mapa-calor{ height:auto; grid-auto-flow:column; grid-template-columns:30px repeat(7, minmax(0, 1fr)); grid-template-rows:18px repeat(24, 10px); }
  .cas-pagina:not(.lat-recolhida) .painel-grade .mapa-calor > span:not(.calor-dia){ grid-column:1; }
  .cas-pagina:not(.lat-recolhida) .painel-grade .calor-dia{ text-align:center; font-size:11px; }
  .cas-pagina:not(.lat-recolhida) .painel-grade .calor-hora{ font-size:11px; line-height:10px; }
  .cas-pagina:not(.lat-recolhida) .kpis{ grid-template-columns:repeat(2, minmax(0, 1fr)); gap:10px; }
}
@media (min-width:1000px) and (max-width:1343px){
  .cas-pagina:not(.lat-recolhida) .rgrade{ grid-template-columns:repeat(6,minmax(0,1fr)); }
  .cas-pagina:not(.lat-recolhida) .rgrade .c2{ grid-column:span 2; } .cas-pagina:not(.lat-recolhida) .rgrade .c3, .cas-pagina:not(.lat-recolhida) .rgrade .c4, .cas-pagina:not(.lat-recolhida) .rgrade .c6{ grid-column:span 3; } .cas-pagina:not(.lat-recolhida) .rgrade .c8{ grid-column:span 6; } .cas-pagina:not(.lat-recolhida) .rgrade .r2{ grid-row:auto; }
  .cas-pagina:not(.lat-recolhida) .rgrade > section.c4, .cas-pagina:not(.lat-recolhida) .rgrade > section.c8{ grid-column:span 6; }
}
/* ---------------------------------------------------------------- celular
   Navegacao de app: barra fixa embaixo (Resumo, Trafego, Gestor, Vendas e Mais; o desenho e do nucleo,
   admin_css_base), topo compacto e sem grudar, listas em cartoes e a primeira coluna das tabelas fixa. */
@media (max-width:760px){
  .abas:not(.abas-nucleo){ display:none; }
  .topo{ position:static; padding:10px 16px; gap:8px; }
  .filtros{ display:grid; grid-template-columns:repeat(auto-fit,minmax(140px,1fr)); width:100%; gap:8px; }
  .filtros select{ width:100%; min-width:0; }
  .filtros .campo, .multi > summary{ width:100%; min-width:0; max-width:none; }
  /* Primeira coluna fixa ao rolar a tabela para o lado */
  .tabela:not(.lista) tr > :first-child{ position:sticky; left:0; z-index:1; }
  .tabela:not(.lista) td:first-child{ background:var(--cartao); box-shadow:1px 0 0 var(--linha); }
  .tabela:not(.lista) th:first-child{ background:var(--cartao-2); box-shadow:1px 0 0 var(--linha); }
  .tabela.gestor tr > :first-child{ position:static; box-shadow:none; }
  .tabela.gestor .nome{ position:sticky; left:0; z-index:1; background:var(--cartao); box-shadow:1px 0 0 var(--linha); }
  .tabela.gestor th.nome, .tabela.gestor tr.total td.nome{ background:var(--cartao-2); }
  .tabela.gestor td.quebra{ min-width:140px; max-width:180px; white-space:normal; }
  /* Listas (vendas, visitantes, eventos, conferencia): cada linha vira um cartao */
  .tabela.lista table, .tabela.lista tbody, .tabela.lista tr, .tabela.lista td{ display:block; width:100%; }
  .tabela.lista tr:first-child{ display:none; }
  .tabela.lista tr{ padding:10px 0; border-bottom:1px solid var(--linha); }
  .tabela.lista tr:last-child{ border-bottom:0; }
  .tabela.lista td{ display:flex; justify-content:space-between; align-items:baseline; gap:12px; border:0; padding:3px 14px; white-space:normal; text-align:right; }
  .tabela.lista td::before{ content:attr(data-rotulo); flex:none; max-width:45%; color:var(--suave); font-size:12px; text-align:left; }
  .tabela.lista td:first-child{ font-weight:600; }
  .tabela.lista td:empty, .tabela.lista td.secundaria{ display:none; }
  .tabela.lista td[colspan]{ display:block; text-align:left; } .tabela.lista td[colspan]::before{ content:none; }
  .rosca{ width:min(170px,60%); }
  /* Gestor: niveis numa linha (rola para o lado) e filtros compactos */
  .gestor-niveis{ display:flex; max-width:100%; overflow-x:auto; scrollbar-width:none; }
  /* As quatro abas cabem na largura: sem o icone e o (i), cada uma divide o espaco (QA UX-15) */
  .gestor-niveis a{ flex:1; justify-content:center; padding:6px; } .gestor-niveis .ico, .gestor-niveis .info{ display:none; }
  .gestor-niveis a{ white-space:nowrap; padding:6px 10px; }
  .gestor-filtros{ display:grid; grid-template-columns:minmax(0,1fr) minmax(0,120px) auto; gap:8px; width:100%; }
  .gestor-filtros input, .gestor-filtros select{ min-width:0; width:100%; }
  .gestor-cab .gestor-filtros{ grid-template-columns:minmax(0,1fr) minmax(0,1fr); }
  .gestor-cab .tcard-busca{ grid-column:1 / -1; }
  .gestor-cab .tcard-busca input{ width:100%; }
  .gestor-cab .gestor-campo{ flex-direction:column; align-items:stretch; gap:3px; min-width:0; }
  .gestor-ferr{ width:100%; margin-left:0; }
  .gestor-topo .barra-vendas{ width:100%; }
  /* Funil: titulo quebra em duas linhas e o (i) vai embaixo dele (palavra longa nao invade a vizinha) */
  .fluxo-cab span{ font-size:10.5px; line-height:1.3; padding:0 1px 8px; overflow-wrap:anywhere; hyphens:auto; }
  .fluxo-cab .nw{ white-space:normal; }
  .fluxo-cab .info{ display:flex; margin:3px auto 0; }
}
@media (max-width:640px){
  select, input, textarea{ font-size:16px; }
  input[type=checkbox], input[type=radio]{ font-size:inherit; }
}
/* Telas do nucleo (Minha conta, Usuarios): as abas do nucleo continuam a mostra no celular */
@media (max-width:760px){ .abas.abas-nucleo{ display:flex; padding-left:16px; padding-right:16px; } .abas.abas-nucleo .abas-titulo{ display:none; } } /* no celular a barra de cima ja diz o painel */
</style>
</head>
<body>
<?= graficos_defs() ?>
<?php
}

// Degrades dos graficos (url(#grad-azul-v) e url(#grad-azul-h)). O quadro do print leva uma copia:
// a imagem so enxerga o que esta dentro dele.
function graficos_defs(): string
{
    return '<svg class="defs-graficos" aria-hidden="true" focusable="false"><defs>'
        . '<linearGradient id="grad-azul-v" x1="0" y1="0" x2="0" y2="1"><stop offset="0" style="stop-color:var(--grad-b)"></stop><stop offset="1" style="stop-color:var(--grad-a)"></stop></linearGradient>'
        . '<linearGradient id="grad-azul-h" x1="0" y1="0" x2="1" y2="0"><stop offset="0" style="stop-color:var(--grad-a)"></stop><stop offset="1" style="stop-color:var(--grad-b)"></stop></linearGradient>'
        . '</defs></svg>';
}

function pagina_fim(): void
{
    // ?v= pela data do arquivo: dentro de um site cujo .htaccess manda cachear .js por
    // 1 ano (ex.: exemplo.com.br), sem isso a mudanca no painel.js nao chegaria.
    echo (!empty($GLOBALS['casca_nova']) || !empty($GLOBALS['casca_filtro_usado']) ? '<script src="' . e(admin_base()) . 'casca.js?v=' . (int)@filemtime(__DIR__ . '/../casca.js') . '"></script>' : '')
        . '<script src="' . e(admin_base()) . 'tabela.js?v=' . (int)@filemtime(__DIR__ . '/../tabela.js') . '"></script>'
        . '<script src="' . e(admin_base()) . 'painel.js?v=' . (int)@filemtime(__DIR__ . '/../painel.js') . '"></script></body></html>';
}


// $aqui: o painel (utm) ou a tela do nucleo (conta, usuarios) aberta, marcada na barra lateral
function casca_inicio(string $aqui = 'utm'): void
{
    // Painel UTM (so quem tem o acesso): a casca nova, com a lateral da secao e a barra de topo no lugar das abas (lib/casca.php).
    // As outras telas ganham a casca uma a uma; ate la ficam como estavam.
    // Configuracoes (Minha conta, Usuarios, Integracoes e configuracoes.php): a casca com a lateral propria de Configuracoes e o trilho so de icones
    $tela = basename((string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH));
    $config = in_array($aqui, ['conta', 'usuarios'], true) || $tela === 'configuracoes.php' || ($aqui === 'integracoes' && $tela !== 'ofertas.php');
    $nova = !$config && $aqui === 'utm' && usuario_pode('utm');
    $GLOBALS['casca_nova'] = $nova || $config;
    echo ($nova || $config ? '<style>' . casca_css() . '</style>' : '')
        . '<noscript><style>.lateral-itens{ display:flex !important; }</style></noscript><div class="casca' . ($config ? ' cas-config' : '') . '">' . admin_lateral($aqui, null, null, lateral_ferramentas())
        . '<div class="conteudo' . ($nova || $config ? ' cas-pagina' : '') . '">' . ($config ? casca_config() : ($nova ? casca_utm() : ''));
}

function casca_fim(): void
{
    echo '</div></div>';
}

// Icones de linha (mesmo traco dos icones do CMS). So SVG inline: a CSP nao carrega imagem de fora.
function icone(string $nome, int $tam = 16): string
{
    $p = [
        'trafego' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'guia' => '<path d="M4 5a2 2 0 0 1 2-2h13v16H6a2 2 0 0 0-2 2V5z"/><path d="M4 19a2 2 0 0 1 2-2h13"/><path d="M9 7h6M9 11h4"/>',
        'resumo' => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
        'mais' => '<circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/>',
        'config' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
        'conferencia' => '<path d="M9 11l3 3 8-8"/><path d="M20 12v7a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h9"/>',
        'vendas' => '<path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>',
        'visitantes' => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        'eventos' => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
        'chave' => '<circle cx="7.5" cy="15.5" r="4.5"/><path d="M10.7 12.3L21 2M16 7l3 3M14 9l2 2"/>',
        'usuario' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'sair' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
        'atualizar' => '<path d="M21 12a9 9 0 1 1-2.64-6.36L21 8"/><path d="M21 3v5h-5"/>',
        'instagram' => '<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><path d="M17.5 6.5h.01"/>',
        'facebook' => '<path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/>',
        'meta' => '<path d="M2 15c0-5 2.5-9 5-9 3 0 5 7 7.5 10.5 1.3 1.7 2.3 2.5 3.5 2.5 2 0 4-2 4-5.5S20 6 17 6c-3 0-5.5 5-7.5 8.5C8 17 6.5 19 5 19c-2 0-3-2-3-4z"/>',
        'anuncios' => '<path d="m3 11 18-5v12L3 14v-3z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/>', /* megafone: anuncios de qualquer plataforma (o icone meta fica so onde e coisa da Meta) */
        'google' => '<path d="M20.5 12H12M20.5 12a8.5 8.5 0 1 1-2.5-6"/>',
        'folha' => '<path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.5 19 2c1 2 2 4.2 2 8 0 5.5-4.8 10-10 10z"/><path d="M2 21c0-3 1.9-5.4 5.1-6C9.5 14.5 12 13 13 12"/>',
        'link' => '<path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/>',
        'direto' => '<path d="M7 17L17 7M8 7h9v9"/>',
        'conta' => '<rect x="3" y="4" width="18" height="5" rx="1"/><path d="M5 9v10a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V9M10 13h4"/>',
        'campanha' => '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M12 11v5M9.5 13.5h5"/>',
        'conjunto' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'anuncio' => '<rect x="6" y="2" width="12" height="20" rx="2"/><path d="M11 18h2"/>',
        'carteira' => '<path d="M19 7V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-3"/><path d="M21 9h-6a3 3 0 0 0 0 6h6z"/><path d="M15.5 12h.01"/>',
        'calendario' => '<rect x="3" y="4" width="18" height="17" rx="2"/><path d="M3 9h18M8 2v4M16 2v4"/>',
        'filtro' => '<path d="M3 5h18l-7 8v5l-4 2v-7z"/>',
        'seta-cima' => '<path d="M6 15l6-6 6 6"/>',
        'grafico' => '<path d="M4 19V9M10 19V5M16 19v-6M22 19H2"/><path d="M4 9l6-4 6 8 5-5"/>',
        'usuarios' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        'busca' => '<circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5.5"/><path d="M12 7.6v.2"/>',
        'olho' => '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8S1 12 1 12z"/><circle cx="12" cy="12" r="3"/>',
        'olho-fechado' => '<path d="M17.94 17.94A10 10 0 0 1 12 20C5 20 1 12 1 12a18.5 18.5 0 0 1 5.06-5.94M9.9 4.24A9 9 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/><path d="M14.12 14.12a3 3 0 1 1-4.24-4.24M1 1l22 22"/>',
        'restaurar' => '<path d="M3 12a9 9 0 1 0 2.64-6.36L3 8"/><path d="M3 3v5h5"/>',
        'lista' => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
        'infinito' => '<path d="M18.18 8a4 4 0 1 1 0 8c-2.18 0-3.72-2-6.18-4s-4-4-6.18-4a4 4 0 1 0 0 8c2.18 0 3.72-2 6.18-4s4-4 6.18-4z"/>',
        'reticencias' => '<circle cx="5" cy="12" r="1.2"/><circle cx="12" cy="12" r="1.2"/><circle cx="19" cy="12" r="1.2"/>',
        'atividade' => '<path d="M22 12h-4l-3 9L9 3l-3 9H2"/>',
        'repetir' => '<path d="M17 2l4 4-4 4"/><path d="M3 11V9a3 3 0 0 1 3-3h15M7 22l-4-4 4-4"/><path d="M21 13v2a3 3 0 0 1-3 3H3"/>',
        'externo' => '<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6M15 3h6v6M10 14L21 3"/>',
        'copiar' => '<rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
        'camera' => '<path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3z"/><circle cx="12" cy="13" r="3.5"/>',
        'quadrado' => '<rect x="4" y="4" width="16" height="16" rx="2"/>',
        'compartilhar' => '<circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="M8.6 13.5l6.8 4M15.4 6.5l-6.8 4"/>',
        'baixar' => '<path d="M12 3v12M7 10l5 5 5-5M5 21h14"/>',
        'fixar' => '<path d="M12 17v5M9 10.76V5h6v5.76l2 3.24H7z"/><path d="M8 2h8"/>',
        'foco' => '<path d="M8 3H5a2 2 0 0 0-2 2v3M21 8V5a2 2 0 0 0-2-2h-3M3 16v3a2 2 0 0 0 2 2h3M16 21h3a2 2 0 0 0 2-2v-3"/>',
        'ligar' => '<path d="M9 11l3 3 8-8"/><rect x="3" y="3" width="18" height="18" rx="2"/>',
        'pausar' => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M9 9l6 6M15 9l-6 6"/>',
        'lixo' => '<path d="M3 6h18M8 6V4h8v2M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/>',
        'lapis' => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
        'ok' => '<path d="M20 6L9 17l-5-5"/>',
        'fechar' => '<path d="M18 6L6 18M6 6l12 12"/>',
        'colunas' => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16M15 4v16"/>',
        'ordenar' => '<path d="M7 4v16M4 17l3 3 3-3M17 20V4M14 7l3-3 3 3"/>',
        'seta-baixo' => '<path d="M6 9l6 6 6-6"/>',
        'grade' => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 10h18M10 10v11"/>',
        'estrela' => '<path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21l1.2-6.8-5-4.9 6.9-1z"/>',
        'paleta' => '<path d="M12 22a10 10 0 1 1 10-10c0 2.2-1.8 3.5-4 3.5h-1.6a1.9 1.9 0 0 0-1.4 3.2A2 2 0 0 1 12 22z"/><circle cx="7.5" cy="10.5" r="1"/><circle cx="10.5" cy="6.5" r="1"/><circle cx="15.5" cy="6.5" r="1"/><circle cx="17.5" cy="10.5" r="1"/>',
        'clipe' => '<path d="M21.4 11.1l-9.2 9.2a6 6 0 0 1-8.5-8.5l9.2-9.2a4 4 0 0 1 5.7 5.7l-9.2 9.2a2 2 0 0 1-2.8-2.8l8.5-8.5"/>',
        'voltar' => '<path d="M15 18l-6-6 6-6"/>',
        'inicio' => '<path d="M3 10.5L12 4l9 6.5"/><path d="M5 9.5V20h14V9.5"/><path d="M10 20v-5h4v5"/>',
        'sino' => '<path d="M6 16V11a6 6 0 0 1 12 0v5l1.5 2h-15z"/><path d="M10 20a2 2 0 0 0 4 0"/>',
        'painel' => '<rect x="3.5" y="4.5" width="17" height="15" rx="2.5"/><path d="M9.5 4.5v15"/>',
        'avancar' => '<path d="M9 18l6-6-6-6"/>',
    ];
    return '<svg class="ico" width="' . $tam . '" height="' . $tam . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($p[$nome] ?? '') . '</svg>';
}

// Meio organico em portugues (etiquetas da limpeza da pagina: organico / <meio> / ...)
function rotulo_meio(string $m): string
{
    $nomes = ['instagram-bio' => 'Instagram (bio)', 'instagram-stories' => 'Instagram (stories)', 'instagram' => 'Instagram', 'google' => 'Google', 'whatsapp' => 'WhatsApp',
        'facebook' => 'Facebook', 'ia' => 'IA (ChatGPT e outros)', 'site' => 'outro site', 'direto' => 'direto', 'email' => 'e-mail', 'youtube' => 'YouTube'];
    return $nomes[$m] ?? $m;
}

// Canal de uma origem, para agrupar e mostrar com icone: [chave, rotulo, icone, detalhe].
// Anuncio da Meta vira Instagram ou Facebook pelo posicionamento (utm_term, ex.:
// Instagram_Reels); sem posicionamento, "Meta". Organico leva a folha. Sem etiqueta,
// o site de onde a pessoa veio (so para visitantes; venda nao tem referrer).
function canal(?string $source, ?string $medium = null, ?string $term = null, ?string $referrer = null, ?string $campaign = null): array
{
    $s = strtolower(trim((string)$source));
    $m = strtolower(trim((string)$medium));
    $t = strtolower(trim((string)$term));
    $pago = strpos($m, '|') !== false || in_array($m, ['cpc', 'ppc', 'paid', 'paid_social', 'ads'], true);
    // O Instagram troca utm_source e utm_medium do link por "ig" e "social" e mantem o resto:
    // com a campanha da Meta ("Nome|120..."), e anuncio, mesmo parecendo organico
    $anuncioTrocado = 'o Instagram trocou a origem para ig / social; a campanha é de anúncio';
    $idCampanha = (bool)preg_match('/\|\s*\d{6,25}\s*$/', (string)$campaign);
    if (in_array($s, ['organico', 'orgânico', 'organic'], true)) {
        return ['organico', 'Orgânico', 'folha', rotulo_meio($m)];
    }
    if ($s === 'ig') { // marca automatica do Instagram no link da bio
        return $idCampanha ? ['instagram', 'Instagram · anúncio', 'instagram', $anuncioTrocado] : ['organico', 'Orgânico', 'folha', 'Instagram (bio)'];
    }
    if ($idCampanha && in_array($s, ['facebook', 'instagram'], true) && !$pago) {
        return $s === 'instagram' ? ['instagram', 'Instagram · anúncio', 'instagram', $anuncioTrocado]
            : ['facebook', 'Facebook · anúncio', 'facebook', 'origem "facebook" sem marca de anúncio, mas a campanha é de anúncio'];
    }
    if (in_array($s, ['metaads', 'meta', 'fb', 'facebookads', 'instagramads'], true) || (in_array($s, ['facebook', 'instagram'], true) && $pago)) {
        if (strpos($t, 'instagram') === 0 || ($t === '' && in_array($s, ['instagram', 'instagramads'], true))) {
            return ['instagram', 'Instagram · anúncio', 'instagram', ''];
        }
        if (preg_match('/^(facebook|messenger|audience)/', $t) || ($t === '' && $s === 'facebook')) {
            return ['facebook', 'Facebook · anúncio', 'facebook', ''];
        }
        // Etiqueta com {{...}} escrito: o link do anuncio foi aberto fora da entrega paga
        // (post compartilhado, link copiado). A Meta nao preencheu nada, nem o posicionamento.
        if (strpos($m . $t, '{{') !== false) {
            return ['compartilhado', 'Anúncio compartilhado', 'link', 'link do anúncio aberto fora da entrega paga'];
        }
        // Anuncio pago, mas a etiqueta nao disse onde apareceu (Facebook ou Instagram): utm_term
        // vazio ou outro valor (ex.: "an", Audience Network). O detalhe mostra o que chegou.
        return ['meta', 'Anúncio sem posicionamento', 'meta', $t === '' ? 'utm_term vazio' : 'utm_term "' . texto((string)$term, 40) . '"'];
    }
    if (in_array($s, ['googleads', 'google-ads', 'adwords'], true) || ($s === 'google' && $pago)) {
        return ['google', 'Google · anúncio', 'google', ''];
    }
    if (in_array($s, ['facebook', 'instagram', 'google', 'whatsapp', 'youtube'], true)) {
        return ['organico', 'Orgânico', 'folha', rotulo_meio($s)];
    }
    if ($s !== '') {
        return ['outros', 'Outras origens', 'link', (string)$source];
    }
    $host = strtolower(explode('/', (string)$referrer)[0]);
    if ($host !== '') {
        $mapa = ['instagram' => 'Instagram', 'facebook' => 'Facebook', 'fb.' => 'Facebook', 'google' => 'Google', 'whatsapp' => 'WhatsApp',
            'wa.me' => 'WhatsApp', 'youtube' => 'YouTube', 'chatgpt' => 'IA (ChatGPT e outros)', 'openai' => 'IA (ChatGPT e outros)',
            'perplexity' => 'IA (ChatGPT e outros)', 'gemini' => 'IA (ChatGPT e outros)', 'claude' => 'IA (ChatGPT e outros)'];
        foreach ($mapa as $trecho => $nome) {
            if (strpos($host, $trecho) !== false) {
                return ['organico', 'Orgânico', 'folha', $nome];
            }
        }
        return ['organico', 'Orgânico', 'folha', preg_replace('/^www\./', '', $host)];
    }
    return ['direto', 'Direto / sem origem', 'direto', ''];
}

// Ordem dos canais nas tabelas agrupadas
const CANAIS_ORDEM = ['instagram', 'facebook', 'meta', 'compartilhado', 'google', 'organico', 'outros', 'direto'];

// O (i) ao lado de cada canal: de onde vem e em que condicao a visita ou venda cai nele
const CANAIS_DICA = [
    'instagram' => 'Veio de um anúncio pago que apareceu no Instagram (feed, stories, reels, explorar). Condição: o link traz a campanha do anúncio e o posicionamento Instagram (utm_term), ou o Instagram trocou a origem para ig / social mas a campanha tem o ID da Meta.',
    'facebook' => 'Veio de um anúncio pago que apareceu no Facebook, no Messenger ou na Audience Network. Condição: o link traz a campanha do anúncio e o posicionamento Facebook (utm_term).',
    'google' => 'Veio de um anúncio do Google Ads. Condição: o link traz utm_source=google (ou googleads) com meio pago, como cpc.',
    'organico' => 'Chegou sem anúncio: link da bio, post, story, Direct, WhatsApp, busca do Google, IA ou outro site. Condição: o link diz que é orgânico (ex.: organico / instagram-bio, organico / instagram-stories) ou a pessoa veio de um site sem etiqueta de anúncio. O detalhe ao lado diz de onde.',
    'outros' => 'O link tem etiqueta, mas não é de anúncio da Meta, do Google nem orgânica (ex.: e-mail marketing, parceiro, outra ferramenta). O detalhe mostra a origem escrita no link.',
    'meta' => 'Veio de anúncio da Meta (a etiqueta traz a campanha), mas o utm_term, que diz onde o anúncio apareceu, chegou vazio ou com um valor que não é Facebook nem Instagram (ex.: "an", da Audience Network). Por isso não entra em Facebook nem em Instagram. Campanha, conjunto e anúncio continuam valendo no Gestor de anúncios. Para diminuir: o link do anúncio precisa ter utm_term={{placement}}.',
    'compartilhado' => 'Link de anúncio aberto fora da entrega paga (post compartilhado, link copiado, prévia do anúncio): as etiquetas chegaram com {{...}} escrito, sem o que a Meta preencheria. Não dá para ligar a uma campanha.',
    'direto' => 'Chegou sem etiqueta e sem site de origem: link digitado ou salvo, app que esconde de onde veio, link direto do checkout ou troca de aparelho entre o clique e a compra.',
];

// Uma explicacao so por canal: o detalhe vai dentro do (i), nunca num title (a dica do
// navegador abria por cima da do (i) e as duas ficavam ilegiveis)
function selo_canal(array $c, bool $comDetalhe = true): string
{
    $dica = CANAIS_DICA[$c[0]] ?? '';
    if (!$comDetalhe && $c[3] !== '') {
        $dica = trim($dica . ' Neste caso: ' . $c[3] . '.');
    }
    return '<span class="canal canal-' . e($c[0]) . '">' . icone($c[2]) . '<span>' . e($c[1]) . '</span>'
        . ($dica !== '' ? info($dica) : '')
        . ($comDetalhe && $c[3] !== '' ? '<span class="suave">· ' . e($c[3]) . '</span>' : '') . '</span>';
}

// (i) com a explicacao de um numero ou bloco, o mesmo icone em SVG em todo o painel. A dica
// aparece ao passar o mouse ou no foco do teclado; clicar ou tocar fixa ate clicar fora ou Esc
// (painel.js desenha uma caixa so, por cima de tudo, sem ser cortada pela tabela)
function info(string $texto): string
{
    return '<span class="info" tabindex="0" role="button" aria-label="' . e($texto) . '" data-dica="' . e($texto) . '">'
        . '<svg viewBox="0 0 16 16" aria-hidden="true" focusable="false"><circle cx="8" cy="8" r="6.6"></circle><path d="M8 7.3v4"></path><circle cx="8" cy="4.9" r=".55" class="ponto-i"></circle></svg></span>';
}

// Atributos de uma dica com titulo (primeira linha em negrito) e linhas (graficos)
function dica_attr(string $titulo, array $linhas): string
{
    return ' data-dica-titulo="' . e($titulo) . '" data-dica="' . str_replace("\n", '&#10;', e(implode("\n", array_filter($linhas, fn($l) => $l !== '')))) . '" tabindex="0"';
}

// Rotulo com o (i) grudado na ultima palavra (nunca cai sozinho na linha de baixo)
function com_info(string $texto, string $dica): string
{
    $corte = strrpos($texto, ' ');
    $inicio = $corte === false ? '' : substr($texto, 0, $corte + 1);
    $fim = $corte === false ? $texto : substr($texto, $corte + 1);
    return e($inicio) . '<span class="nw">' . e($fim) . '&nbsp;' . info($dica) . '</span>';
}

// Titulo de bloco com o (i)
function titulo(string $texto, string $dica, string $tag = 'h2'): string
{
    return '<' . $tag . '>' . com_info($texto, $dica) . '</' . $tag . '>';
}

// Numero do topo com rotulo e (i). $valor ja vem pronto para a tela (texto)
function numero(string $valor, string $rotulo, string $dica, string $classe = ''): string
{
    return '<div class="numero"><b class="' . e($classe) . '">' . e($valor) . '</b><span>' . com_info($rotulo, $dica) . '</span></div>';
}

// Um texto qualquer (ex.: a origem detalhada) com o icone do canal na frente
function com_icone_canal(array $c, string $texto): string
{
    // Na tela vai so o nome; a etiqueta inteira, com os IDs, fica na dica (QA UX-04)
    $curto = sem_ids($texto);
    return '<span class="canal canal-' . e($c[0]) . '"' . ($curto !== $texto ? ' title="' . e($texto) . '"' : '') . '>' . icone($c[2]) . '<span>' . e($curto) . '</span></span>';
}

// Etiqueta sem os IDs do modelo "nome|id" ("TL 1 | Drive|120200000000001" vira "TL 1 | Drive")
function sem_ids(string $s): string
{
    return trim((string)preg_replace('/\|\d{6,}/', '', $s));
}

// Ajuda longa embaixo de uma tabela (como ler, siglas, formulas): recolhida, para nao virar uma
// parede de texto (QA UX-07). $html ja vem escapado.
function ajuda_tabela(string $html, string $titulo = 'Como ler esta tabela'): string
{
    return '<details class="ajuda-tabela"><summary>' . icone('guia', 14) . e($titulo) . '</summary><p class="suave legenda">' . $html . '</p></details>';
}

// Botao de atualizar (so o icone, com a dica): busca na hora e volta para $volta
// $foco: a busca que vai primeiro (kiwify, meta ou instagram), a da tela em que o botao esta
function botao_atualizar(string $volta, string $dica = 'Atualizar agora: busca as vendas na Kiwify, o gasto na Meta e o Instagram', string $foco = ''): string
{
    return '<form method="post" action="sincronizar.php" class="form-atualizar"><input type="hidden" name="csrf" value="' . e(token_csrf()) . '">'
        . ($foco !== '' ? '<input type="hidden" name="foco" value="' . e($foco) . '">' : '')
        . '<input type="hidden" name="volta" value="' . e($volta) . '"><button type="submit" class="botao-icone" title="' . e($dica) . '" aria-label="Atualizar">'
        . icone('atualizar', 16) . '</button></form>';
}

// Topo das telas sem filtro (Usuarios, Configuracoes): a conta mora na barra lateral, entao nada
function topo_pagina(): void
{
}

// Lista de varios (Produto, Fonte de trafego): caixas, com "Todos" no topo. O painel.js troca
// pelo seletor do painel e aplica ao fechar; sem JavaScript fica o <details> e o Filtrar.
// $opcoes: valor => rotulo; $nomes: [singular, plural] para o "3 produtos" do botao.
function filtro_multi(string $nome, array $opcoes, array $marcados, string $rotuloTodos, array $nomes = ['item', 'itens'], string $vazio = 'Nada ainda.'): string
{
    $m = array_values(array_filter($marcados, fn($v) => isset($opcoes[$v])));
    $rot = !$m ? $rotuloTodos : (count($m) === 1 ? $opcoes[$m[0]] : count($m) . ' ' . $nomes[1]);
    $h = '<details class="multi" data-multi data-um="' . e($nomes[0]) . '" data-varios="' . e($nomes[1]) . '"><summary>' . e($rot) . '</summary><div class="multi-painel">'
        . '<input type="hidden" name="' . e($nome) . '[]" value="">'
        . '<label class="multi-todos"><input type="checkbox" data-multi-todos' . (!$m ? ' checked' : '') . '>' . e($rotuloTodos) . '</label>';
    foreach ($opcoes as $v => $r) {
        $h .= '<label><input type="checkbox" name="' . e($nome) . '[]" value="' . e((string)$v) . '"' . (in_array((string)$v, $m, true) ? ' checked' : '') . '>' . e($r) . '</label>';
    }
    if (!$opcoes) {
        $h .= '<p class="suave">' . e($vazio) . '</p>';
    }
    return $h . '</div></details>';
}

// Cor do ROI, como na planilha de campanhas: abaixo de 1 vermelho, de 1 ate 2 laranja, 2 ou
// mais verde. Compara o numero como aparece na tela (2 casas): "2,00" e verde.
function cor_roi(?float $roi): string
{
    if ($roi === null) {
        return '';
    }
    $r = round($roi, 2);
    return $r < 1 ? 'negativo' : ($r < 2 ? 'medio' : 'positivo');
}

// Regua do CPA: ate 60% do ticket (o valor cobrado medio da venda, sem order bump) e saudavel.
// O resto do ticket paga imposto, taxas e o lucro. Mesma regra no gestor, na analise e no Resumo.
const CPA_PCT_TICKET = 60;

function cpa_limite(?float $ticket): ?float
{
    return $ticket ? $ticket * CPA_PCT_TICKET / 100 : null;
}

// Cor do CPA contra a regua: verde dentro dos 60% do ticket, vermelho acima. Compara em
// centavos, como aparece na tela. Sem venda (CPA N/A) ou sem ticket, sem cor.
function cor_cpa(?float $cpa, ?float $ticket): string
{
    $limite = cpa_limite($ticket);
    if ($cpa === null || $limite === null) {
        return '';
    }
    return round($cpa) <= round($limite) ? 'positivo' : 'negativo';
}

// Barra do topo, que vale para todas as telas e fica lembrada: site e pagina (onde fazem
// sentido), periodo (prontos ou de uma data a outra) e produto. A conta fica a direita.
function barra_topo(array $filtro, array $dominios, array $paginas, string $aba, array $produtos = []): void
{
    $soPeriodo = in_array($aba, ['gestor', 'campanha', 'geral', 'organico', 'financeiro'], true); // nessas telas, site e pagina nao se aplicam
    $comProduto = !in_array($aba, ['navegacao', 'visitantes', 'eventos', 'financeiro'], true); // telas sem venda (e o Financeiro, que e a empresa toda)
    $marcados = $filtro['produto'] ?? [];
    // A navegacao vem antes do filtro (10/11/2026, pedido do Kenio): as abas no alto, como o menu do CMS,
    // e os filtros logo abaixo, que continuam presos no alto ao rolar a tela
    abas_painel($aba, $filtro);
    // Casca nova (lib/casca.php): o filtro unico mora na barra de topo da casca; aqui fica so o que o JS do painel le
    if (!empty($GLOBALS['casca_filtro_topo'])) {
        echo '<span hidden data-produtos="' . e((string)json_encode(produtos_apelidos($produtos), JSON_UNESCAPED_UNICODE)) . '"></span>';
        return;
    }
    ?>
<header class="topo">
<span hidden data-produtos="<?= e((string)json_encode(produtos_apelidos($produtos), JSON_UNESCAPED_UNICODE)) ?>"></span>
<form class="filtros" method="get" action="./" id="filtros">
  <input type="hidden" name="aba" value="<?= e($aba) ?>">
  <?php if (!$soPeriodo): ?>
  <label><span><?= com_info('Site', 'O site em que a visita aconteceu (onde o t.js do painel está instalado). Todos os sites: soma tudo. Vale para tráfego, conferência, vendas, visitantes e eventos.') ?></span>
    <select name="dominio" data-reinicia="pagina">
      <option value="">Todos os sites</option>
      <?php foreach ($dominios as $d): ?>
        <option value="<?= e($d) ?>"<?= $filtro['dominio'] === $d ? ' selected' : '' ?>><?= e($d) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label><span><?= com_info('Página', 'Uma página do site escolhido (/oferta e /oferta/ são a mesma). Escolha um site para ver as páginas dele.') ?></span>
    <select name="pagina"<?= $filtro['dominio'] === '' ? ' disabled' : '' ?>>
      <option value=""><?= $filtro['dominio'] === '' ? 'Escolha um site antes' : 'Todas as páginas' ?></option>
      <?php foreach ($paginas as $p): ?>
        <option value="<?= e($p) ?>"<?= $filtro['pagina'] === $p ? ' selected' : '' ?>><?= e($p) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <?php elseif (is_string($_GET['nivel'] ?? null) && preg_match('/^[a-z]{5,10}$/', $_GET['nivel'])): ?>
  <input type="hidden" name="nivel" value="<?= e($_GET['nivel']) ?>">
  <?php endif; ?>
  <?php if ($aba === 'campanha' && is_string($_GET['id'] ?? null) && preg_match('/^\d{3,25}$/', $_GET['id'])): ?>
  <input type="hidden" name="id" value="<?= e($_GET['id']) ?>">
  <?php endif; ?>
  <?= campo_periodo($filtro['periodo']) ?>
  <?php if ($comProduto): ?>
  <div class="campo"><span><?= com_info('Produto', 'Vale para as vendas de todas as telas: faturamento, vendas, CPA, ROI e lucro. Marque o produto principal (ou mais de um, como o Drive antigo e o novo) para tirar os order bumps da conta: cada order bump é outro produto na Kiwify. O gasto da Meta continua o das campanhas.') ?></span>
    <?= filtro_multi('produto', array_combine($produtos, $produtos) ?: [], $marcados, 'Todos (com order bump)', ['produto', 'produtos'], 'Nenhuma venda ainda.') ?>
  </div>
  <?php endif; ?>
  <?php if ($aba === 'geral' && function_exists('resumo_canais')): // so no Resumo (lib/resumo.php) ?>
  <div class="campo"><span><?= com_info('Fonte de tráfego', 'Só no Resumo. Canal da venda, pela etiqueta que a Kiwify gravou: anúncio no Instagram ou no Facebook, orgânico, direto... Marque uma ou mais; Todas soma tudo. Aplica ao fechar a lista. O gasto e o funil da Meta continuam os da conta toda.') ?></span>
    <?= filtro_multi('canal', resumo_canais(), resumo_canais_marcados(), 'Todas as fontes', ['fonte', 'fontes']) ?>
  </div>
  <?php endif; ?>
  <noscript><button type="submit">Filtrar</button></noscript>
</form>
</header>
<?php
}

// O campo do periodo (prontos ou de uma data a outra), o mesmo em todas as telas: o painel.js troca
// o select por um botao com os prontos e o calendario. Fica dentro do form#filtros.
function campo_periodo(string $periodo): string
{
    $datas = periodo_datas($periodo);
    // As datas do personalizado comecam no periodo que esta na tela
    [$d1, $d2] = $datas ?? periodo_dias($periodo);
    $hoje = (new DateTime('today', fuso()))->format('Y-m-d');
    if ($periodo === 'tudo') {
        [$d1, $d2] = [(new DateTime('today', fuso()))->modify('-29 days')->format('Y-m-d'), $hoje];
    }
    $h = '<div class="campo campo-periodo" data-periodo-campo data-rotulo="' . e(periodo_rotulo($periodo)) . '" data-de="' . e($d1) . '" data-ate="' . e($d2) . '" data-hoje="' . e($hoje) . '">'
        . '<span>' . com_info('Período', 'Vale para todas as telas e fica lembrado. Escolha um dos prontos ou, no calendário, o primeiro e o último dia (os dois entram). Hoje e Tudo não comparam com o período anterior.') . '</span>'
        . '<select name="periodo" data-periodo data-nativo aria-label="Período">';
    foreach (PERIODOS as $v => $rotulo) {
        $h .= '<option value="' . e($v) . '"' . ($periodo === $v ? ' selected' : '') . '>' . e($rotulo) . '</option>';
    }
    $h .= '<option value="personalizado"' . ($datas ? ' selected' : '') . '>De uma data a outra…</option></select>'
        . '<span class="datas" data-datas' . ($datas ? '' : ' hidden') . '>'
        . '<label>De <input type="date" name="de" value="' . e($d1) . '" max="' . e($hoje) . '"' . ($datas ? '' : ' disabled') . '></label>'
        . '<label>Até <input type="date" name="ate" value="' . e($d2) . '" min="' . e($d1) . '" max="' . e($hoje) . '"' . ($datas ? '' : ' disabled') . '></label>'
        . '<noscript><button type="submit" class="discreto neutro">Filtrar</button></noscript></span></div>';
    return $h;
}

// Periodo de um modulo fora das abas do UTM (Financeiro, Bio): o do endereco (prontos ou de uma
// data a outra), senao o lembrado (o mesmo do UTM), senao o padrao do modulo. Fica lembrado.
function periodo_da_tela(string $padrao): string
{
    sessao_iniciar();
    $p = is_string($_GET['periodo'] ?? null) ? $_GET['periodo'] : (string)($_SESSION['track_filtro']['periodo'] ?? '');
    if ($p === 'personalizado') {
        $p = periodo_personalizado($_GET['de'] ?? null, $_GET['ate'] ?? null) ?? '';
    }
    $p = periodo_valido($p) ? $p : $padrao;
    $_SESSION['track_filtro'] = ['periodo' => $p] + (is_array($_SESSION['track_filtro'] ?? null) ? $_SESSION['track_filtro'] : []);
    return $p;
}

// Barra do topo so com o periodo, para os modulos fora das abas do UTM (o mesmo seletor do UTM).
// $ocultos: o que mais o endereco leva (ex.: a aba), porque o formulario GET troca o endereco inteiro
function barra_periodo(string $acao, string $periodo, array $ocultos = [], string $padrao = '7d'): void
{
    // O filtro unico (lib/casca.php) so com a secao Periodo: o mesmo botao e o mesmo painel das abas do UTM
    if (empty($GLOBALS['casca_nova'])) {
        echo '<style>' . casca_css() . '</style>'; // fora da casca (DRE, BIO, GA4) o filtro leva o proprio CSS
    }
    echo '<header class="topo">' . casca_filtro(['acao' => $acao, 'ocultos' => $ocultos, 'periodo' => $periodo, 'padrao' => $padrao, 'selects' => [], 'listas' => []]) . '</header>';
}

// Filtros que o link de cada aba leva: site e pagina so onde valem (no Resumo, Gestor, Financeiro e
// Organico eles nao entram na conta, e o endereco nao deve sugerir o contrario)
function abas_filtro(string $aba, array $filtro): array
{
    $leva = in_array($aba, ['gestor', 'campanha', 'geral', 'organico', 'financeiro'], true) ? ['periodo' => 1, 'produto' => 1] : ['dominio' => 1, 'pagina' => 1, 'periodo' => 1, 'produto' => 1];
    return array_intersect_key($filtro, $leva);
}

// Abas: titulo e as telas de dados a esquerda (com icone, como no CMS); as de
// configuracao (Configuracoes) no canto direito. $filtro vazio: links sem filtro.
function abas_painel(string $aba, array $filtro = []): void
{
    $abas = ['geral' => ['Resumo', 'resumo'], 'trafego' => ['Tráfego', 'trafego'], 'navegacao' => ['Navegação', 'trafego'], 'gestor' => ['Gestor de anúncios', 'anuncios'], 'organico' => ['Orgânico', 'folha'], 'resumo' => ['Conferência', 'conferencia'], 'vendas' => ['Vendas', 'vendas'],
        'visitantes' => ['Visitantes', 'visitantes'], 'eventos' => ['Eventos', 'eventos']];
    if (!usuario_pode('utm')) {
        return;
    }
    $aba = $aba === 'campanha' ? 'gestor' : $aba; // a analise diaria e parte do gestor
    echo '<nav class="abas" aria-label="Seções do painel UTM"><span class="abas-titulo">UTM · Rastreio de vendas</span>';
    foreach ($abas as $id => [$rotulo, $ico]) {
        $q = http_build_query(['aba' => $id] + abas_filtro($id, $filtro));
        echo '<a href="./?' . e($q) . '" class="' . ($aba === $id ? 'atual' : '') . '">' . icone($ico) . e($rotulo) . '</a>';
    }
    // So as secoes do painel (10/11/2026): o Guia e as Configuracoes do UTM ficam na barra lateral, um lugar so
    // (admin_lateral), em vez de repetidos aqui. As chaves da Kiwify, da Meta e do Instagram moram em Integracoes.
    echo '</nav>';

    // Celular: barra fixa embaixo com as 4 telas mais usadas; o resto em "Mais"
    $link = fn(string $id) => './?' . http_build_query(['aba' => $id] + abas_filtro($id, $filtro));
    $item = fn(string $href, string $id, string $ico, string $rotulo) => '<a href="' . e($href) . '"' . ($aba === $id ? ' class="atual" aria-current="page"' : '') . '>' . icone($ico, 20) . '<span>' . e($rotulo) . '</span></a>';
    // "Mais" so com as outras secoes: Configuracoes, Integracoes, Usuarios, Guia, Print, Compartilhar e os (i)
    // ficam no menu de cima (a barra lateral), sem repetir aqui
    $mais = [['navegacao', $link('navegacao'), 'trafego', 'Navegação'], ['organico', $link('organico'), 'folha', 'Orgânico'], ['resumo', $link('resumo'), 'conferencia', 'Conferência'],
        ['visitantes', $link('visitantes'), 'visitantes', 'Visitantes'], ['eventos', $link('eventos'), 'eventos', 'Eventos']];
    $noMais = in_array($aba, array_column($mais, 0), true);
    echo '<nav class="nav-celular" aria-label="Navegação do painel">' . $item($link('geral'), 'geral', 'resumo', 'Resumo') . $item($link('trafego'), 'trafego', 'trafego', 'Tráfego')
        . $item($link('gestor'), 'gestor', 'anuncios', 'Gestor') . $item($link('vendas'), 'vendas', 'vendas', 'Vendas')
        . '<details class="nav-mais' . ($noMais ? ' atual' : '') . '"><summary>' . icone('mais', 20) . '<span>Mais</span></summary><div class="nav-mais-painel">';
    foreach ($mais as [$id, $href, $ico, $rot]) {
        echo $item($href, $id, $ico, $rot);
    }
    echo '</div></details></nav>';
}

// As ferramentas da tela na barra lateral (admin_lateral), acima do lapis: Atualizar (busca agora
// na Kiwify, na Meta e no Instagram; a dica diz quando foi a ultima), a camera (o print do Resumo,
// PNG para rede social e WhatsApp), o olho (modo compartilhar, para gravar video ou mostrar a tela)
// e o (i) (esconde e mostra os icones de informacao). So o icone, com a dica.
function lateral_ferramentas(): string
{
    if (!usuario_pode('utm')) {
        return compartilhar_botao('conta-icone', 19, false) . info_botao('conta-icone', 19, false);
    }
    $datas = array_filter([ajuste('kiwify_sync_ok_em'), ajuste('meta_sync_ok_em')]);
    $quando = !$datas ? 'Ainda não atualizado.' : (function_exists('resumo_ha') ? ucfirst(resumo_ha(min($datas))) . '.' : 'Atualizado em ' . data_local(min($datas), 'd/m H:i') . '.');
    $atualizar = '<form method="post" action="' . e(admin_base()) . 'sincronizar.php" class="form-atualizar"><input type="hidden" name="csrf" value="' . e(token_csrf()) . '">'
        . '<input type="hidden" name="volta" value="' . e(destino_seguro((string)($_SERVER['REQUEST_URI'] ?? ''))) . '">'
        . '<button type="submit" class="conta-icone" data-atualizar-lateral aria-label="Atualizar agora" title="' . e($quando . ' Atualizar agora: busca as vendas na Kiwify, o gasto na Meta e o Instagram (no máximo uma vez por minuto).') . '">'
        . icone('atualizar', 19) . '</button></form>';
    $camera = '<button type="button" class="conta-icone" data-print-abrir aria-label="Print" title="Print: gera uma imagem (PNG) do Resumo para rede social ou WhatsApp">' . icone('camera', 19) . '</button>' . print_dialogo();
    return $atualizar . $camera . compartilhar_botao('conta-icone', 19, false) . info_botao('conta-icone', 19, false);
}

// O (i) da barra das abas: esconde e mostra os (i) de informacao de todas as telas (o mesmo que
// Ctrl+Shift+E, painel.js). Aceso (aria-pressed) quando os (i) estao a vista.
function info_botao(string $classe, int $tam, bool $rotulo): string
{
    $sem = ($_COOKIE['track_sem_info'] ?? '') === '1';
    return '<button type="button"' . ($classe !== '' ? ' class="' . $classe . '"' : '') . ' data-info-alternar aria-pressed="' . ($sem ? 'false' : 'true') . '" aria-label="Ícones de informação (i)"'
        . ' title="Mostrar ou esconder os ícones de informação (i) de todas as telas. Atalho: Ctrl+Shift+E">' . icone('info', $tam) . ($rotulo ? '<span>Informações (i)</span>' : '') . '</button>';
}

// O olho do modo compartilhar (o painel.js liga e desliga): esconde os blocos censurados (o olho de
// cada bloco no editor) e os nomes dos produtos; com "Valores em reais" marcado no print, os valores
function compartilhar_botao(string $classe, int $tam, bool $rotulo): string
{
    $c = compartilhando();
    $dica = $c ? 'Compartilhando: os blocos censurados e os nomes dos produtos estão escondidos. Clique para sair.'
        : 'Modo compartilhar: para gravar vídeo ou mostrar a tela. Esconde os blocos censurados (o olho de cada bloco ao montar a tela) e os nomes dos produtos.';
    return '<button type="button"' . ($classe !== '' ? ' class="' . $classe . '"' : '') . ' data-compartilhar aria-pressed="' . ($c ? 'true' : 'false') . '" aria-label="Modo compartilhar" title="' . e($dica) . '">'
        . icone($c ? 'olho-fechado' : 'olho', $tam) . ($rotulo ? '<span>' . ($c ? 'Parar de compartilhar' : 'Compartilhar') . '</span>' : '') . '</button>';
}

// A janela da camera: formato (post ou story), qualidade (Full HD ou 4K) e o que esconder; depois, a
// previa com Copiar, Compartilhar e Baixar. O painel.js pede o quadro (./?aba=geral&print=post), troca
// os nomes e os valores marcados e gera o PNG.
function print_dialogo(): string
{
    static $feito = false; // uma janela so por pagina (a barra lateral e o menu Mais do celular)
    if ($feito) {
        return '';
    }
    $feito = true;
    $op = fn(string $nome, string $valor, string $rotulo, string $sub, bool $marcado) => '<label class="print-op"><input type="radio" name="' . $nome . '" value="' . $valor . '"' . ($marcado ? ' checked' : '') . '>'
        . '<span><strong>' . e($rotulo) . '</strong><small>' . e($sub) . '</small></span></label>';
    $caixa = fn(string $nome, string $rotulo, string $sub, bool $marcado) => '<label class="print-caixa"><input type="checkbox" name="' . $nome . '"' . ($marcado ? ' checked' : '') . '>'
        . '<span>' . e($rotulo) . '<small>' . e($sub) . '</small></span></label>';
    $montar = fn(string $f) => './?' . http_build_query(['aba' => 'geral', 'montar' => 1, 'aparelho' => $f]);
    return '<dialog class="print-dialogo" data-print-dialogo aria-labelledby="print-titulo" data-lib="' . e(admin_base() . 'screenshot.js?v=' . (int)@filemtime(__DIR__ . '/../screenshot.js')) . '" data-fonte="' . e(admin_base() . 'fontes/inter-latin.woff2') . '">'
        . '<div class="print-dialogo-cab"><h2 id="print-titulo">' . icone('camera', 18) . 'Print do Resumo</h2>'
        . '<button type="button" class="print-fechar" data-print-fechar aria-label="Fechar" title="Fechar (Esc)">' . icone('fechar', 16) . '</button></div>'
        . '<form class="print-opcoes" data-print-opcoes>'
        . '<fieldset><legend>Formato</legend><div class="print-ops">' . $op('formato', 'post', 'Post 1:1', 'Feed do Instagram', true) . $op('formato', 'story', 'Story 9:16', 'Story e status do WhatsApp', false) . '</div></fieldset>'
        . '<fieldset><legend>Esconder</legend>'
        . $caixa('produtos', 'Nomes dos produtos', 'Viram Produto A, Produto B... também nos nomes das campanhas.', true)
        . $caixa('valores', 'Valores em reais', 'Ficam R$ •••. Porcentagens, ROI e quantidades continuam.', false)
        . '</fieldset>'
        . '<p class="suave print-nota">Sai em 4K o layout de print do Resumo, com o período e o produto escolhidos no topo; os blocos censurados (o olho) saem borrados. '
        . '<a href="' . e($montar('post')) . '" data-print-montar data-post="' . e($montar('post')) . '" data-story="' . e($montar('story')) . '" data-recarrega>Montar o print</a></p>'
        . '<div class="print-botoes"><button type="submit" data-print-gerar>' . icone('camera', 14) . 'Gerar imagem</button></div></form>'
        . '<div class="print-resultado" data-print-resultado hidden><div class="print-previa"><img data-print-imagem alt="Prévia do print"></div>'
        . '<p class="suave print-nota" data-print-tamanho></p>'
        . '<div class="print-botoes"><button type="button" data-print-copiar>' . icone('copiar', 14) . 'Copiar</button>'
        . '<button type="button" data-print-compartilhar>' . icone('compartilhar', 14) . 'Compartilhar</button>'
        . '<button type="button" class="discreto neutro" data-print-baixar>' . icone('baixar', 14) . 'Baixar</button>'
        . '<button type="button" class="discreto neutro" data-print-voltar>' . icone('voltar', 14) . 'Mudar opções</button></div></div>'
        . '<p class="print-status" data-print-status role="status" aria-live="polite"></p></dialog>';
}
