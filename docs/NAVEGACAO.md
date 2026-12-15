# Métricas de navegação

A aba **Navegação** responde: de onde vêm as visitas (busca, IA, redes, campanha, direto), por qual página entram, quantas páginas veem, até onde rolam e quais ferramentas WebMCP do site os agentes de IA chamam.

## Como conta

- Só entra o que o `t.js` mandou **depois do aceite**. Quem não respondeu ou recusou não aparece.
- **Visita**: páginas vistas pelo mesmo visitante, no mesmo site, sem parar por mais de 30 minutos.
- **Origem**: calculada no servidor, na hora de abrir a aba (`lib/navegacao.php`), pelo `utm_source` e pelo site de onde a pessoa veio, na primeira página da visita. Não há coluna nova nem migração: os eventos antigos já entram classificados.
- **Rolagem**: marque a seção com `data-trk-secao="nome"`. O `t.js` manda o evento `Secao` uma vez por carregamento, quando ela chega aos 60% de cima da tela.
- **WebMCP**: evento `WebMCP` com o **nome da ferramenta**. O `coletar.php` recusa qualquer detalhe que não seja um nome (letras, números, `_`, `.`, `-`, até 64 caracteres), então argumento, frase ou e-mail não passam.
- **IP**: com `'guardar_ip' => false` no `config.php`, visitante e evento são gravados sem IP. O contador contra abuso continua guardando o IP da conexão por até 24h, fora dos eventos.

## O que não dá para saber

- Quem aceita só na segunda página entra como "Do próprio site": a origem real ficou na página anterior, antes do aceite.
- Os resumos de IA dentro do Google (AI Overviews, Modo IA) chegam com referrer `google.com` e contam como Busca.
- Muitos apps de IA não mandam referrer. Sem referrer e sem `utm_source`, a visita conta como Direto.

## Ligar num site com aviso de cookies próprio

O `t.js` só escuta `window.trkConsent` e o evento `trk:consentimento`. Se o site já tem o próprio aviso, uma ponte repassa a escolha. Exemplo para um aviso que dispara `nave:consentimento` com `detail.escolha` igual a `aceitou` ou `recusou`:

```html
<script>
(function () {
  function avisar(escolha) {
    var v = escolha === 'aceitou' ? true : escolha === 'recusou' ? false : null;
    if (v === null) return;
    window.trkConsent = v;
    document.dispatchEvent(new CustomEvent('trk:consentimento', { detail: v }));
  }
  document.addEventListener('nave:consentimento', function (e) { avisar(e.detail.escolha); });
  avisar(window.naveConsentimento && window.naveConsentimento.escolha());
})();
</script>
<script src="https://track.SEU-DOMINIO/t.js" defer></script>
```

E, onde o site registra as ferramentas WebMCP, antes do `registerTool(f)`:

```js
const executar = f.execute;
f.execute = function (...args) {
  window.trk?.('WebMCP', f.name); // só o nome; os argumentos não saem da página
  return executar.apply(this, args);
};
```

## Robôs de IA: como contar (proposta, nada implementado)

Robô não roda JavaScript, então o `t.js` nunca o vê. Só o servidor do site sabe que ele passou. Vale separar três tipos, porque querem dizer coisas diferentes:

| Tipo | User-agent no log | O que significa |
|---|---|---|
| Treino | `GPTBot`, `ClaudeBot`, `CCBot` | leu o site para treinar modelo |
| Índice de busca com IA | `OAI-SearchBot`, `Claude-SearchBot`, `PerplexityBot` | leu para poder citar o site em respostas |
| Pedido de uma pessoa | `ChatGPT-User`, `Claude-User`, `Perplexity-User` | alguém perguntou algo e a IA abriu a página na hora |

`Google-Extended` **não aparece em log nenhum**: é só um nome para o `robots.txt`. O Google rastreia com `Googlebot`.

Dois caminhos:

1. **Log de acesso da hospedagem (recomendado).** Um script no cron, uma vez por dia, lê o log do dia anterior, filtra os user-agents acima e grava só `dia, robô, caminho, quantidade`. Pega todas as páginas e não põe nada no caminho do visitante. Antes, conferir se o plano entrega o log com user-agent e por quantos dias.
2. **`llms.txt` e arquivos parecidos servidos por PHP.** Uma regra no `.htaccess` manda esses arquivos para um PHP que soma `dia, robô, arquivo` e devolve o arquivo. Mais simples, mas só conta quem pede esses arquivos, e hoje poucos robôs pedem o `llms.txt`.

Nos dois: sem IP, sem query string, e com a ressalva de que user-agent se falsifica (para confirmar, só conferindo o IP nas faixas que cada empresa publica) e de que um cache ou CDN na frente esconde visitas.
