<?php
// Nucleo do admin, a parte visual: o CSS comum (cores do tema, botoes e campos, rolagem, barra
// lateral, aparencia, foto), a barra lateral com os paineis e a conta, e o cabecalho das telas do
// nucleo. O painel UTM (lib/layout.php), o CMS do site e os outros modulos usam os mesmos.
// A parte logica (acessos, senha, enderecos) fica em lib/admin.php.

require_once __DIR__ . '/tema.php';
require_once __DIR__ . '/perfil.php';

// Tabler (tabler.io, MIT), a base de componentes do admin desde 10/11/2026 (pedido do Kenio: "instale
// tambem no painel UTM e demais em todo o nosso painel"). Caminho a partir da pasta do painel
// (admin_base()); a copia leva a pasta vendor/ (scripts/copiar-para.sh). Versao fixa: atualizar e
// outra pasta, nunca sobrescrever. So o CSS: o painel nao usa o JavaScript do Tabler.
const TABLER_CSS = 'vendor/tabler/1.7.4/dist/css/tabler.min.css?v=1.7.4';

// CSS do admin inteiro, que o painel UTM e o CMS usam iguais: as cores do tema (claro, escuro,
// pretao ou a cor escolhida, lib/tema.php), a altura dos botoes e campos, as barras de rolagem,
// a barra lateral (paineis e conta), a aparencia e a foto. O CMS (admin/index.php do site)
// imprime este CSS antes do proprio, que usa estas variaveis.
function admin_css_base(): string
{
    return <<<'CSS'
/* hidden sempre esconde: o display:inline-flex dos botoes e o flex dos rotulos passavam por cima */
[hidden]{ display:none !important; }
/* Tabler (TABLER_CSS, carregado antes deste CSS): as cores, fontes e raios dele saem do tema escolhido
   (claro, escuro, pretao ou outra cor), entao card, form-control, btn, table, badge do Tabler ja nascem
   com a cara do painel. data-bs-theme no <html> acompanha o tema. */
:root[data-bs-theme]{
  --tblr-font-sans-serif:var(--f-texto); --tblr-font-monospace:var(--f-mono); --tblr-body-font-family:var(--f-texto);
  --tblr-body-font-size:.8125rem; --tblr-body-bg:var(--fundo); --tblr-body-color:var(--texto);
  --tblr-btn-input-bg:var(--cartao); --tblr-btn-input-fg:var(--texto); --tblr-heading-color:var(--texto);
  --tblr-secondary-color:var(--suave); --tblr-tertiary-color:var(--apagado); --tblr-secondary:var(--suave);
  --tblr-bg-surface:var(--cartao); --tblr-bg-surface-secondary:var(--cartao-2); --tblr-bg-surface-tertiary:var(--hover);
  --tblr-secondary-bg:var(--cartao-2); --tblr-tertiary-bg:var(--hover);
  --tblr-border-color:var(--linha); --tblr-border-color-translucent:var(--linha); --tblr-border-active-color:var(--marca);
  --tblr-primary:var(--marca-fundo); --tblr-primary-darken:var(--marca-fundo-hover); --tblr-primary-text-emphasis:var(--marca);
  --tblr-primary-bg-subtle:var(--realce); --tblr-link-color:var(--marca); --tblr-link-hover-color:var(--marca-hover);
  --tblr-success:var(--ok); --tblr-warning:var(--alerta); --tblr-danger:var(--erro);
  --tblr-border-radius:var(--r-sm); --tblr-border-radius-lg:var(--r-md);
}
/* O reboot do Tabler mudou o que o painel herdava do navegador (medido em 10/11/2026 com o Tabler
   ligado e desligado): titulos com a altura de linha dele, campos sem classe com a fonte do pai, o
   code com fundo e a borda interna no avatar. Volta ao que era, com especificidade baixa (:where):
   qualquer regra do painel, que vem depois, continua mandando. */
:where([data-bs-theme]) :is(h1, h2, h3, h4, h5, h6){ line-height:1.5; font-weight:700; }
:where([data-bs-theme]) :is(input, select, textarea, button){ font-size:13px; }
:where([data-bs-theme]) :is(b, strong){ font-weight:700; }
.avatar{ box-shadow:none; }
/* Cartao de numero com o icone no canto (lib/componentes.php, cartao_kpi) */
.kpis{ display:grid; grid-template-columns:repeat(auto-fit,minmax(200px,1fr)); gap:12px; margin:0 0 16px; }
.kpi{ display:flex; flex-direction:column; gap:4px; min-width:0; padding:14px 16px; background:var(--cartao); border:1px solid var(--linha); border-radius:var(--r-md); }
.kpi-cab{ display:flex; justify-content:space-between; align-items:flex-start; gap:8px; color:var(--texto); font-size:13px; font-weight:500; }
.kpi-ico{ display:inline-flex; flex:none; align-items:center; justify-content:center; width:28px; height:28px; border:1px solid var(--linha); border-radius:var(--r-sm); background:var(--cartao-2); color:var(--suave); }
.kpi > b{ margin-top:6px; font-size:26px; font-weight:600; line-height:1.2; font-variant-numeric:tabular-nums; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.kpi > small{ color:var(--suave); font-size:12px; }
/* Tabela inteligente (lib/componentes.php e tabela.js): cabecalho com busca, Filtros e Ocultos;
   a tabela rola por dentro com o titulo fixo; embaixo, Mostrando e Por pagina */
.tcard{ background:var(--cartao); border:1px solid var(--linha); border-radius:var(--r-md); margin:0 0 20px; }
.tcard-cab{ display:flex; flex-wrap:wrap; align-items:center; gap:10px 12px; padding:12px 16px; border-bottom:1px solid var(--linha); }
.tcard-ico{ display:inline-flex; flex:none; align-items:center; justify-content:center; width:32px; height:32px; border:1px solid var(--linha); border-radius:var(--r-sm); background:var(--cartao-2); color:var(--suave); }
.tcard-cab h2{ margin:0; font-size:15px; font-weight:600; }
.tcard-conta{ min-width:22px; padding:0 7px; border-radius:6px; background:var(--cartao-2); color:var(--suave); font-size:12px; line-height:22px; text-align:center; font-variant-numeric:tabular-nums; }
.tcard-ferr{ position:relative; margin-left:auto; display:flex; flex-wrap:wrap; align-items:center; gap:8px; }
.tcard-busca{ position:relative; display:flex; align-items:center; margin:0; color:var(--suave); }
.tcard-busca .ico{ position:absolute; left:10px; pointer-events:none; }
.tcard-busca input{ width:260px; min-width:0; padding-left:32px; }
.tcard-n{ min-width:18px; padding:0 5px; border-radius:5px; background:var(--cartao-2); color:var(--suave); font-size:11px; line-height:18px; text-align:center; }
.tcard-icone{ width:var(--alt); padding:0 !important; }
.tcard-corpo{ margin:0; border:0; border-radius:0; max-height:min(72vh, 780px); overflow:auto; }
.tcard-corpo thead th, .tcard-corpo tr:first-child > th{ position:sticky; top:0; z-index:3; }
.tcard-pe{ display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px; padding:10px 16px; border-top:1px solid var(--linha); color:var(--suave); font-size:12px; }
.tcard-paginas{ display:inline-flex; align-items:center; gap:8px; }
.tcard-paginas .tcard-icone{ min-height:28px; width:28px; }
.tcard-por{ display:inline-flex !important; flex-direction:row !important; align-items:center; gap:8px; margin:0; font-size:12px; color:var(--suave); }
.tcard-por .sel-botao{ min-width:84px; }
.tcard-pop{ position:absolute; right:0; top:calc(100% + 6px); z-index:30; min-width:240px; max-width:min(340px, calc(100vw - 24px)); max-height:60vh; overflow:auto; padding:8px; background:var(--cartao); border:1px solid var(--linha-forte); border-radius:10px; box-shadow:0 12px 32px var(--sombra); }
.tcard-pop b{ display:block; padding:6px 8px 4px; font-size:12px; font-weight:600; color:var(--suave); }
.tcard-pop label{ display:flex; align-items:center; gap:8px; margin:0; padding:6px 8px; border-radius:var(--r-sm); color:var(--texto); font-size:13px; cursor:pointer; }
.tcard-pop label:hover{ background:var(--hover); }
.tcard-pop .tcard-todos{ font-weight:600; }
.col-oculta{ display:none !important; }
@media (max-width:640px){ .tcard-ferr{ width:100%; margin-left:0; } .tcard-busca{ flex:1 1 100%; } .tcard-busca input{ width:100%; } }
/* Celulas prontas da tabela inteligente */
.selo-p{ display:inline-flex; align-items:center; gap:6px; padding:1px 8px; border:1px solid var(--linha); border-radius:6px; background:var(--cartao-2); color:var(--texto); font-size:12px; line-height:20px; white-space:nowrap; }
.selo-p i{ width:6px; height:6px; border-radius:50%; background:var(--marca); }
.selo-verde i{ background:var(--ok); } .selo-laranja i{ background:var(--alerta); } .selo-vermelho i{ background:var(--erro); } .selo-roxo i{ background:#8B5CF6; } .selo-cinza i{ background:var(--apagado); }
.ponto{ display:inline-block; width:8px; height:8px; margin-left:6px; border-radius:50%; vertical-align:1px; }
.ponto.ok{ background:var(--ok); box-shadow:0 0 0 3px color-mix(in srgb, var(--ok) 22%, transparent); } .ponto.off{ background:var(--apagado); }
.anel-p{ display:inline-flex; align-items:center; gap:6px; padding:1px 8px; border:1px solid var(--linha); border-radius:6px; font-variant-numeric:tabular-nums; white-space:nowrap; }
.anel-p svg{ width:16px; height:16px; }
.anel-p .anel-fundo{ fill:none; stroke:var(--linha-forte); stroke-width:5; }
.anel-p .anel-valor{ fill:none; stroke:var(--erro); stroke-width:5; stroke-linecap:round; }
.mini-graf{ display:block; width:120px; height:28px; }
.mini-graf .mini-linha{ fill:none; stroke:var(--ok); stroke-width:1.6; vector-effect:non-scaling-stroke; }
.mini-graf .mini-area{ fill:color-mix(in srgb, var(--ok) 16%, transparent); stroke:none; }
.data-c{ display:inline-flex; align-items:center; gap:6px; white-space:nowrap; } .data-c .ico{ color:var(--suave); }
.prazo{ display:inline-flex; align-items:center; gap:6px; padding:1px 8px; border:1px solid color-mix(in srgb, var(--marca) 45%, transparent); border-radius:6px; background:var(--realce); color:var(--marca); font-size:12px; line-height:20px; white-space:nowrap; }
.menu-linha{ position:relative; display:inline-block; }
.menu-linha > summary{ list-style:none; display:inline-flex; align-items:center; justify-content:center; width:30px; height:30px; border-radius:var(--r-sm); color:var(--suave); cursor:pointer; }
.menu-linha > summary::-webkit-details-marker{ display:none; }
.menu-linha > summary:hover, .menu-linha[open] > summary{ background:var(--hover); color:var(--texto); }
.menu-linha-painel{ position:absolute; right:0; top:calc(100% + 4px); z-index:20; min-width:180px; padding:5px; background:var(--cartao); border:1px solid var(--linha-forte); border-radius:10px; box-shadow:0 12px 32px var(--sombra); }
.menu-linha-painel a, .menu-linha-painel button{ display:flex; width:100%; justify-content:flex-start; align-items:center; gap:8px; min-height:34px; padding:0 10px; border:0; border-radius:var(--r-sm); background:none; color:var(--texto); font-size:13px; font-weight:400; text-align:left; text-decoration:none; }
.menu-linha-painel a:hover, .menu-linha-painel button:hover{ background:var(--hover); text-decoration:none; }
.menu-linha-painel .perigo{ color:var(--erro); }
.menu-linha-painel form{ margin:0; }
.menu-linha-painel .ico{ color:var(--suave); } .menu-linha-painel .perigo .ico{ color:var(--erro); }
:root{
  --fundo:#F7F8FA; --cartao:#FFFFFF; --cartao-2:#F3F4F6; --hover:#F7F9FC;
  --texto:#111827; --suave:#636B78; --apagado:#9CA3AF; --linha:#E5E7EB; --linha-forte:#D1D5DB;
  /* --marca: texto e destaque; --marca-fundo: fundo com texto branco em cima (botao). Os dois passam
     no AA (4,5:1) nos fundos do tema; no escuro o texto e mais claro e o fundo do botao mais escuro. */
  --marca:#1A66E0; --marca-hover:#1557C2; --marca-fundo:#1A66E0; --marca-fundo-hover:#1557C2;
  --ok:#15803D; --alerta:#B45309; --erro:#B91C1C; --laranja:#C2410C;
  --lateral:#0B1B2E; --realce:#EEF4FF; --fundo-ok:#ECFDF3; --fundo-alerta:#FFF7ED; --fundo-erro:#FEF2F2; --sombra:rgba(17,24,39,.12);
  /* a borda da tabela que continua para o lado (gestor): no escuro, um tom mais fundo do proprio fundo, nao preto */
  --sombra-rolagem:rgba(17,24,39,.12);
  /* Linhas alternadas das tabelas (gestor) e o hover delas: saem do cartao e do texto de cada tema, entao
     o contraste vale no claro, no escuro, no Pretao e nas cores livres */
  --zebra:color-mix(in srgb, var(--cartao), var(--texto) 6%); --zebra-hover:color-mix(in srgb, var(--cartao), var(--texto) 11%);
  --grad-a:#1D6FF2; --grad-b:#60A5FA; --rolagem:#C9CED6; --rolagem-hover:#9CA3AF;
  --f-texto:"Inter",system-ui,-apple-system,"Segoe UI",sans-serif; --f-titulo:var(--f-texto); --f-mono:"JetBrains Mono",ui-monospace,Consolas,monospace;
  --r-sm:6px; --r-md:8px; --r-lg:8px; --topo-alt:73px;
  /* O tema claro nao deixa o modo escuro automatico do navegador repintar a tela (o escuro do painel diz dark) */
  color-scheme:only light;
}
/* Aparencia (lib/tema.php): a cor base escolhida vira o fundo e o resto sai dela. Base escura:
   texto claro, cartoes e linhas um pouco mais claros que o fundo, cores de estado mais vivas
   (no escuro, o verde e o vermelho da planilha precisam de mais brilho para contrastar). */
:root[data-tema=claro][data-base]{
  --fundo:var(--base, #F7F8FA); --cartao:color-mix(in srgb, var(--base, #F7F8FA), #fff 75%); --cartao-2:color-mix(in srgb, var(--base, #F7F8FA), #000 3%);
  --hover:color-mix(in srgb, var(--base, #F7F8FA), #fff 45%); --linha:color-mix(in srgb, var(--base, #F7F8FA), #000 9%); --linha-forte:color-mix(in srgb, var(--base, #F7F8FA), #000 16%);
}
:root[data-tema=escuro]{
  /* var(--base, #1B2232): sem o --base (data-tema trocado sem a cor), o fundo continua escuro, nao transparente */
  color-scheme:dark;
  --fundo:var(--base, #1B2232); --cartao:color-mix(in srgb, var(--base, #1B2232), #fff 5%); --cartao-2:color-mix(in srgb, var(--base, #1B2232), #fff 9%);
  --hover:color-mix(in srgb, var(--base, #1B2232), #fff 7%); --linha:color-mix(in srgb, var(--base, #1B2232), #fff 13%); --linha-forte:color-mix(in srgb, var(--base, #1B2232), #fff 22%);
  --texto:#E5E7EB; --suave:#A3AAB6; --apagado:#6B7280;
  --marca:#60A5FA; --marca-hover:#93C5FD; --marca-fundo:#2563EB; --marca-fundo-hover:#1D4ED8;
  --ok:#22C55E; --alerta:#F59E0B; --erro:#F05252; --laranja:#FB923C;
  --lateral:color-mix(in srgb, var(--base, #1B2232), #000 35%); --realce:rgba(59,130,246,.16);
  --fundo-ok:rgba(34,197,94,.14); --fundo-alerta:rgba(245,158,11,.14); --fundo-erro:rgba(240,82,82,.14); --sombra:rgba(0,0,0,.55); --sombra-rolagem:color-mix(in srgb, var(--base, #1B2232), #000 28%);
  --grad-a:#2563EB; --grad-b:#93C5FD; --rolagem:color-mix(in srgb, var(--base, #1B2232), #fff 22%); --rolagem-hover:color-mix(in srgb, var(--base, #1B2232), #fff 38%);
}
:root[data-tema=escuro] .lateral{ border-right:1px solid var(--linha); }
*{ box-sizing:border-box; }
/* Barras de rolagem finas e suaves, nas cores do tema (no lugar das nativas) */
*{ scrollbar-width:thin; scrollbar-color:var(--rolagem) transparent; }
::-webkit-scrollbar{ width:8px; height:8px; }
::-webkit-scrollbar-track{ background:transparent; }
::-webkit-scrollbar-thumb{ background:var(--rolagem); border-radius:8px; border:2px solid transparent; background-clip:padding-box; }
::-webkit-scrollbar-thumb:hover{ background:var(--rolagem-hover); background-clip:padding-box; }
::-webkit-scrollbar-corner{ background:transparent; }
:root{ --alt:34px; }
@media (pointer:coarse){ :root{ --alt:40px; } }
.avatar{ display:inline-flex; flex:none; align-items:center; justify-content:center; border-radius:50%; object-fit:cover; }
.avatar-letra{ background:var(--av); color:#fff; font-weight:600; line-height:1; }
.casca{ display:flex; min-height:100vh; }
.conteudo{ flex:1; min-width:0; }
/* Barra lateral do admin: os paineis em cima e a conta embaixo (no celular, uma linha no alto) */
.lateral{ width:80px; flex:none; z-index:20; background:var(--lateral); display:flex; flex-direction:column; align-items:center; padding:12px 0; position:sticky; top:0; height:100vh; color:#9CA3AF; }
.lateral-alterna{ display:none; }
.lateral-itens{ flex:1; min-height:0; width:100%; display:flex; flex-direction:column; align-items:center; justify-content:space-between; }
.lateral-paineis, .lateral-conta{ display:flex; flex-direction:column; align-items:center; gap:4px; }
.lateral-paineis a{ width:72px; padding:8px 0 6px; border-radius:var(--r-sm); display:flex; flex-direction:column; align-items:center; gap:3px; color:#AEB4BF; font-size:10.5px; font-weight:600; letter-spacing:.02em; text-transform:uppercase; }
.lateral-paineis a:hover{ background:rgba(255,255,255,.06); color:#fff; text-decoration:none; }
.lateral-paineis a.atual{ background:rgba(255,255,255,.1); color:#fff; }
.lateral-paineis svg{ width:20px; height:20px; }
.lateral-conta{ gap:6px; }
.lateral .conta-icone, .lateral .tema-menu > summary{ display:inline-flex; align-items:center; justify-content:center; width:40px; height:40px; border-radius:var(--r-sm); color:#9CA3AF; }
.lateral .conta-icone:hover, .lateral .tema-menu > summary:hover, .lateral .tema-menu[open] > summary{ background:rgba(255,255,255,.08); color:#fff; text-decoration:none; }
.lateral .conta-icone.atual{ background:rgba(255,255,255,.1); color:#fff; }
.lateral button.conta-icone{ min-height:0; padding:0; background:none; border:0; cursor:pointer; }
.lateral .conta-icone[data-compartilhar][aria-pressed="true"]{ background:rgba(245,158,11,.16); color:#FBBF24; }
.lateral .conta-icone[data-info-alternar][aria-pressed="false"]{ opacity:.5; }
.lateral .conta-perfil{ display:inline-flex; align-items:center; gap:8px; padding:3px; margin-top:4px; border-radius:999px; color:#fff; font-weight:500; }
.lateral .conta-perfil:hover{ background:rgba(255,255,255,.08); text-decoration:none; }
.lateral .conta-perfil.atual{ background:rgba(255,255,255,.1); }
.lateral .conta-perfil > span:not(.avatar){ display:none; }
.lateral .tema-painel{ left:calc(100% + 10px); right:auto; top:auto; bottom:0; color:var(--texto); }
.tema-menu{ position:relative; }
.tema-menu > summary{ list-style:none; cursor:pointer; display:inline-flex; align-items:center; justify-content:center; width:32px; height:32px; border-radius:var(--r-sm); color:var(--suave); }
.tema-menu > summary::-webkit-details-marker{ display:none; }
.tema-menu > summary:hover, .tema-menu[open] > summary{ background:var(--hover); color:var(--marca); }
.tema-painel{ position:absolute; z-index:40; right:0; top:calc(100% + 6px); width:300px; padding:14px; background:var(--cartao); border:1px solid var(--linha-forte); border-radius:var(--r-md); box-shadow:0 10px 30px var(--sombra); }
.tema-painel h3{ margin:0 0 10px; font-size:11px; font-weight:600; letter-spacing:.08em; text-transform:uppercase; color:var(--suave); }
.tema-prontos{ display:grid; grid-template-columns:repeat(3,1fr); gap:8px; margin:0 0 12px; }
.tema-pronto{ display:flex; flex-direction:column; align-items:center; gap:6px; min-height:0; padding:8px 6px; background:var(--cartao); color:var(--texto); border:1px solid var(--linha-forte); border-radius:var(--r-md); font-weight:500; }
.tema-pronto:hover{ background:var(--hover); border-color:var(--marca); }
.tema-pronto.atual{ border:2px solid var(--marca); padding:7px 5px; }
.tema-previa{ display:grid; grid-template-columns:30% 1fr; grid-template-rows:repeat(3,1fr); gap:3px; width:64px; height:42px; padding:5px; border-radius:6px; background:var(--p); border:1px solid rgba(127,127,127,.3); }
.tema-previa i{ grid-column:2; border-radius:2px; background:color-mix(in srgb, var(--p), #000 12%); }
.tema-previa[data-escuro="1"] i{ background:color-mix(in srgb, var(--p), #fff 22%); }
.tema-previa i:first-child{ grid-row:1 / -1; grid-column:1; }
.tema-livre{ display:flex; flex-direction:column; gap:6px; font-size:12px; color:var(--suave); }
.tema-livre > span:last-child{ display:flex; align-items:center; gap:8px; }
.tema-livre input[type=color]{ width:44px; min-width:0; height:32px; padding:2px; cursor:pointer; }
/* Celular (10/11/2026, pedido do Kenio: "isso fica muito confuso", o menu aberto com tres fileiras de
   icones e nomes cortados). O padrao do admin no celular, para qualquer projeto:
   - em cima, uma barra fixa so com o painel aberto (icone e nome) e a foto; tocar abre o menu;
   - o menu aberto e uma lista em duas partes, "Painéis" e "Conta e ferramentas", cada item com o icone
     e o NOME escrito (o aria-label do botao), por cima da tela escurecida (tocar fora fecha);
   - as secoes do painel aberto ficam embaixo, na barra do polegar (.nav-celular, abaixo). */
@media (max-width:760px){
  .casca{ flex-direction:column; }
  .lateral{ width:auto; height:auto; position:sticky; top:0; z-index:45; flex-direction:column; align-items:stretch; padding:0; }
  .lateral-alterna{ display:flex; align-items:center; gap:10px; width:100%; min-height:calc(max(6px, env(safe-area-inset-top)) + 46px); padding:max(6px, env(safe-area-inset-top)) 12px 6px 16px; background:none; border:0; border-radius:0; color:#F3F4F6; font-size:15px; }
  .lateral-alterna:hover{ background:rgba(255,255,255,.04); }
  .lateral-alterna > svg:first-child{ width:20px; height:20px; color:#9CA3AF; }
  .lateral-alterna .avatar{ margin-left:auto; }
  .lateral-alterna .seta{ width:14px; height:14px; fill:none; stroke:currentColor; stroke-width:1.8; stroke-linecap:round; transition:transform .2s; }
  .lateral.aberta .lateral-alterna .seta{ transform:rotate(180deg); }
  .lateral-itens{ display:none; }
  /* A tela por baixo escurece; o toque nela fecha o menu (lateral.js e painel.js: alvo = a propria .lateral) */
  .lateral.aberta::after{ content:""; position:fixed; inset:0; z-index:-1; background:rgba(0,0,0,.45); }
  .lateral.aberta .lateral-itens{ position:absolute; top:100%; left:0; right:0; display:flex; flex-direction:column; align-items:stretch; justify-content:flex-start; gap:6px;
    max-height:calc(100vh - 64px); max-height:calc(100dvh - 64px); overflow:auto; padding:6px 12px 16px; background:var(--lateral); border-top:1px solid rgba(255,255,255,.08);
    border-radius:0 0 16px 16px; box-shadow:0 18px 40px rgba(0,0,0,.35); }
  .lateral-paineis, .lateral-conta{ flex-direction:column; align-items:stretch; gap:2px; }
  .lateral-paineis::before, .lateral-conta::before{ content:"Painéis"; order:-2; padding:10px 12px 4px; color:#8B93A1; font-size:11px; font-weight:600; letter-spacing:.06em; text-transform:uppercase; }
  .lateral-conta::before{ content:"Conta e ferramentas"; }
  .lateral-conta{ margin-top:4px; padding-top:4px; border-top:1px solid rgba(255,255,255,.08); }
  .lateral-paineis a, .lateral .lateral-conta .conta-icone, .lateral .tema-menu > summary{ flex-direction:row; justify-content:flex-start; width:auto; height:auto; min-height:48px; padding:0 12px; gap:14px;
    border-radius:10px; color:#E5E7EB; font-size:15px; font-weight:500; letter-spacing:0; text-transform:none; text-decoration:none; }
  .lateral-paineis a.atual{ background:rgba(255,255,255,.12); color:#fff; }
  .lateral-paineis svg, .lateral .conta-icone svg, .lateral .tema-menu > summary svg{ flex:none; width:20px; height:20px; color:#9CA3AF; }
  .lateral-paineis a.atual svg{ color:#fff; }
  /* O nome de cada ferramenta: o mesmo aria-label que o leitor de tela le */
  .lateral .conta-icone::after, .lateral .tema-menu > summary::after{ content:attr(aria-label); }
  .lateral .form-atualizar{ display:flex; flex-direction:column; margin:0; }
  .lateral .conta-icone[data-info-alternar][aria-pressed="false"]{ opacity:1; }
  .lateral .conta-icone[data-info-alternar][aria-pressed="false"]::after{ content:"Mostrar os ícones (i)"; }
  .lateral .conta-icone[data-info-alternar][aria-pressed="true"]::after{ content:"Esconder os ícones (i)"; }
  .lateral .conta-icone[data-compartilhar][aria-pressed="true"]::after{ content:"Parar de compartilhar"; }
  /* Quem entrou, no alto da parte da conta */
  .lateral .conta-perfil{ order:-1; align-self:stretch; gap:12px; margin:0; padding:8px 12px; border-radius:10px; font-size:15px; }
  .lateral .conta-perfil::after{ content:"Minha conta"; margin-left:auto; color:#8B93A1; font-size:13px; font-weight:400; }
  .lateral .conta-perfil > span:not(.avatar){ display:inline; }
  .lateral .tema-painel{ position:fixed; left:12px; right:12px; top:auto; bottom:calc(12px + env(safe-area-inset-bottom)); width:auto; z-index:60; }
}
@media (max-width:760px) and (pointer:coarse){ .lateral-paineis a, .lateral .lateral-conta .conta-icone, .lateral .tema-menu > summary{ min-height:52px; } }
/* Barra do polegar no celular (componente do nucleo desde 10/11/2026): as secoes do painel aberto, 4 e
   "Mais". O UTM (abas_painel) e o CMS do site (cms_nav no CMS do site) usam a mesma. */
.nav-celular{ display:none; }
@media (max-width:760px){
  body:has(.nav-celular){ padding-bottom:calc(66px + env(safe-area-inset-bottom)); }
  .nav-celular{ display:flex; position:fixed; left:0; right:0; bottom:0; z-index:30; background:var(--cartao); border-top:1px solid var(--linha);
    padding:4px 4px env(safe-area-inset-bottom); box-shadow:0 -4px 16px rgba(17,24,39,.06); }
  .nav-celular > a, .nav-mais > summary{ flex:1; display:flex; flex-direction:column; align-items:center; justify-content:center; gap:3px; min-height:56px;
    color:var(--suave); font-size:11.5px; font-weight:500; text-decoration:none; border-radius:var(--r-md); list-style:none; cursor:pointer; -webkit-tap-highlight-color:transparent; }
  .nav-celular > a > span, .nav-mais > summary > span{ max-width:100%; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
  .nav-mais{ flex:1; display:flex; min-width:0; }
  .nav-mais > summary::-webkit-details-marker{ display:none; }
  .nav-celular > a.atual, .nav-celular > a.ativo, .nav-mais.atual > summary, .nav-mais[open] > summary{ color:var(--marca); }
  .nav-celular > a.atual .ico, .nav-celular > a.ativo svg, .nav-mais.atual > summary .ico{ stroke-width:2.2; }
  .nav-mais-painel{ position:fixed; left:8px; right:8px; bottom:calc(70px + env(safe-area-inset-bottom)); background:var(--cartao); border:1px solid var(--linha);
    border-radius:14px; box-shadow:0 12px 32px var(--sombra); padding:6px; display:grid; grid-template-columns:1fr 1fr; gap:2px; max-height:70vh; overflow:auto; }
  .nav-mais-painel a{ display:flex; align-items:center; gap:10px; min-height:48px; padding:0 12px; border-radius:var(--r-md); color:var(--texto); font-weight:500; text-decoration:none; }
  .nav-mais-painel a:hover, .nav-mais-painel a:active{ background:var(--hover); }
  .nav-mais-painel a.atual, .nav-mais-painel a.ativo{ color:var(--marca); background:var(--realce); }
  .nav-mais-painel button{ display:flex; align-items:center; justify-content:flex-start; gap:10px; min-height:48px; padding:0 12px; border:0; border-radius:var(--r-md); background:none; color:var(--texto); font-size:inherit; font-weight:500; }
  .nav-mais-painel button:hover, .nav-mais-painel button:active{ background:var(--hover); }
  .nav-mais-painel .ico, .nav-mais-painel svg{ flex:none; color:var(--suave); } .nav-mais-painel a.atual .ico, .nav-mais-painel a.ativo svg{ color:var(--marca); }
  .nav-mais-painel hr{ grid-column:1 / -1; border:0; border-top:1px solid var(--linha); margin:4px 0; }
}
@media (display-mode:standalone) and (min-width:761px){ .lateral{ padding-top:max(12px, env(safe-area-inset-top)); } }
CSS;
}

// Barra lateral do admin inteiro: em cima os paineis que o usuario pode abrir (CMS, quando o
// painel mora num admin com CMS, config "menu_cms", e UTM); embaixo a conta, que e do admin
// todo: as ferramentas da tela ($ferramentas: no painel, o print, o modo compartilhar e os (i)), o
// lapis, a aparencia, as Configuracoes (Minha conta, com a aba Usuarios para quem pode) e a foto de
// quem entrou. No celular vira uma linha no alto, recolhida (a seta abre); os filtros do topo ficam
// sempre a mostra.
// $aqui: o painel aberto (utm, cms) ou a tela do nucleo (conta, usuarios); $utm: caminho ate a
// pasta do painel UTM (padrao: admin_base(); 'utm/' no CMS); $cms: o link do CMS.
function admin_lateral(string $aqui = 'utm', ?string $utm = null, ?string $cms = null, string $ferramentas = ''): string
{
    $utm = $utm ?? admin_base();
    $cms = $cms ?? (string)((track_config() ?? [])['menu_cms'] ?? '');
    $u = (string)usuario_atual();
    $paineis = [];
    if ($cms !== '' && usuario_pode('cms')) {
        $paineis['cms'] = ['CMS', $cms, '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>'];
    }
    if (usuario_pode('utm')) {
        $paineis['utm'] = ['UTM', $utm === '' ? './' : $utm, '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/></svg>'];
    }
    // DRE (acesso "financeiro"): o resultado da empresa no periodo (financeiro.php, dentro da pasta do painel)
    if (usuario_pode('financeiro')) {
        $paineis['financeiro'] = ['DRE', $utm . 'financeiro.php', '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="6" width="20" height="13" rx="2"/><path d="M16 12.5h2"/><path d="M2 10h20"/></svg>'];
    }
    // Bio: a pagina de links do Instagram (bio.php, dentro da pasta do painel)
    if (usuario_pode('bio')) {
        $paineis['bio'] = ['BIO', $utm . 'bio.php', '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/></svg>'];
    }
    // Integracoes: as contas de fora (anuncios, vendas, organico), com o clipe (integracoes.php)
    if (usuario_pode('integracoes')) {
        $paineis['integracoes'] = ['Integrações', $utm . 'integracoes.php', '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21.4 11.1l-9.2 9.2a6 6 0 0 1-8.5-8.5l9.2-9.2a4 4 0 0 1 5.7 5.7l-9.2 9.2a2 2 0 0 1-2.8-2.8l8.5-8.5"/></svg>'];
    }
    // A barra de cima do celular diz onde voce esta: o painel, ou a tela do admin inteiro (Guia, Minha conta, Usuarios)
    $telasNucleo = ['guia' => ['Guia', 'guia'], 'conta' => ['Minha conta', 'usuario'], 'usuarios' => ['Usuários', 'usuarios']];
    $atual = $paineis[$aqui] ?? [($telasNucleo[$aqui] ?? ['Admin'])[0], './', icone(($telasNucleo[$aqui] ?? [null, 'usuario'])[1], 20)];
    $marca = fn(string $tela) => $aqui === $tela ? ' atual" aria-current="page' : '';
    $h = '<nav class="lateral" aria-label="Admin" data-lateral><input type="hidden" id="csrf-painel" value="' . e(token_csrf()) . '">'
        . '<button type="button" class="lateral-alterna" data-lateral-alterna aria-expanded="false" aria-controls="lateral-itens" aria-label="Abrir o menu do admin">'
        . $atual[2] . '<b>' . e($atual[0]) . '</b>' . avatar_html($u, 26, $utm) . '<svg class="seta" viewBox="0 0 16 16" aria-hidden="true"><path d="M4 6l4 4 4-4"/></svg></button>'
        . '<div class="lateral-itens" id="lateral-itens"><div class="lateral-paineis">';
    // Dica com o nome por extenso (os rotulos sao siglas em maiusculas)
    $dicas = ['cms' => 'CMS: conteúdo do site', 'utm' => 'UTM: rastreio de vendas e anúncios', 'financeiro' => 'DRE: resultado da empresa (receita, anúncios, despesas e lucro)',
        'bio' => 'BIO: a página de links do Instagram', 'integracoes' => 'Integrações: contas de anúncio, de vendas e do Instagram'];
    foreach ($paineis as $k => [$rot, $href, $ico]) {
        $h .= '<a href="' . e($href) . '"' . ($k === $aqui ? ' class="atual" aria-current="page"' : '') . ' title="' . e($dicas[$k] ?? $rot) . '">' . $ico . '<span>' . e($rot) . '</span></a>';
    }
    $aquiUrl = destino_seguro((string)($_SERVER['REQUEST_URI'] ?? ''));
    $h .= '</div><div class="lateral-conta">' . $ferramentas;
    // Lapis: monta a tela aberta, quando ela e montavel (lib/grade.php)
    $h .= function_exists('grade_lapis_html') ? grade_lapis_html() : '';
    // Um lugar e um sentido para cada coisa (10/11/2026, pedido do Kenio: o botao repetido e o Guia que levava
    // "para outro local ruim"):
    // - Guia (quando o site tem um, ex.: admin.exemplo.com.br/guia): abre o guia NA PARTE desta tela (?de=painel:aba)
    //   e o guia mostra o Voltar para ela (?volta=). Saiu das abas do UTM e do menu do CMS;
    // - a engrenagem so aparece no painel que tem configuracoes proprias (o UTM) e leva a elas;
    // - a foto e sempre Minha conta (foto, senha, usuarios e sair).
    if (is_file(dirname(__DIR__, 2) . '/guia/index.php')) {
        $abaGuia = is_string($_GET['aba'] ?? null) && preg_match('/^[a-z_]{2,20}$/', $_GET['aba']) ? $_GET['aba'] : '';
        $hrefGuia = admin_caminho($utm, 'guia', true) . '?' . http_build_query(['de' => $aqui . ($abaGuia !== '' ? ':' . $abaGuia : ''), 'volta' => $aquiUrl]);
        $h .= '<a class="conta-icone' . $marca('guia') . '" href="' . e($hrefGuia) . '" data-guia-link title="Guia: como usar esta tela (abre na parte do guia sobre ela)" aria-label="Guia">' . icone('guia', 19) . '</a>';
    }
    $h .= '<details class="tema-menu"><summary title="Aparência: claro, escuro ou outra cor de fundo" aria-label="Aparência">' . icone('paleta', 19) . '</summary>'
        . '<div class="tema-painel"><h3>Aparência</h3>' . tema_form($aquiUrl === './' ? './' : $aquiUrl, $utm) . '</div></details>';
    if ($aqui === 'utm' && usuario_pode('utm')) {
        $naCfg = basename((string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH)) === 'configuracoes.php';
        $h .= '<a class="conta-icone' . ($naCfg ? ' atual" aria-current="page' : '') . '" href="' . e($utm . 'configuracoes.php') . '" title="Configurações do UTM: sites, produtos, metas, notificações e o app" aria-label="Configurações do UTM">' . icone('config', 19) . '</a>';
    }
    $h .= '<a class="conta-perfil' . (in_array($aqui, ['conta', 'usuarios'], true) ? ' atual" aria-current="page' : '') . '" href="' . e(admin_url('conta', $utm)) . '" title="Minha conta: foto, senha' . (usuario_pode('usuarios') ? ', usuários' : '') . ' e sair" aria-label="Minha conta">' . avatar_html($u, 32, $utm) . '<span>' . e($u) . '</span></a>'
        . '</div></div></nav>';
    return $h;
}

// Cabecalho das telas do nucleo (Minha conta, Usuarios): "Admin" e as abas do nucleo, no lugar
// das abas do painel UTM (essas telas sao do admin inteiro). No celular continua a mostra.
function admin_cabecalho(string $atual): void
{
    $abas = ['conta' => ['Minha conta', 'usuario']];
    if (usuario_pode('usuarios')) {
        $abas['usuarios'] = ['Usuários', 'usuarios'];
    }
    echo '<nav class="abas abas-nucleo" aria-label="Admin"><span class="abas-titulo">Admin</span>';
    foreach ($abas as $tela => [$rot, $ico]) {
        echo '<a href="' . e(admin_url($tela)) . '"' . ($tela === $atual ? ' class="atual" aria-current="page"' : '') . '>' . icone($ico) . e($rot) . '</a>';
    }
    echo '</nav>';
}
