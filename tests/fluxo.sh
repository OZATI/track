#!/usr/bin/env bash
# Teste do fluxo completo, em localhost: instalacao, coleta, webhook da Kiwify, login,
# telas, filtros e protecoes. Nao toca em nenhum site real.
#
# Uso:  bash tests/fluxo.sh                 (php no PATH)
#       PHP=/caminho/php.exe PHP_FLAGS="-d extension_dir=ext -d extension=pdo_sqlite" bash tests/fluxo.sh

set -u
PHP="${PHP:-php}"
PHP_FLAGS="${PHP_FLAGS:-}"
RAIZ="$(cd "$(dirname "$0")/.." && pwd)"
DADOS="$(mktemp -d)"
PORTA="${PORTA:-8799}"
URL="http://127.0.0.1:$PORTA"
JAR="$DADOS/cookies.txt"
FALHAS=0

confere() { if [ "$1" = "0" ]; then echo "  ok     $2"; else echo "  FALHA  $2"; FALHAS=$((FALHAS + 1)); fi; }
# Texto vai por pipe, nao por <<<: no Git Bash do Windows, <<< com mais de 64 KB trava
tem() { printf '%s\n' "$2" | grep -q -- "$1"; echo $?; }
# Texto como aparece na tela (sem as tags e com espaco no lugar de &nbsp;)
sem_tags() { printf '%s\n' "$1" | sed -e 's/<[^>]*>//g' -e 's/&nbsp;/ /g'; }

# No Git Bash do Windows, o PHP nativo precisa do caminho no formato do Windows
export TRACK_DADOS="$(cygpath -w "$DADOS" 2>/dev/null || echo "$DADOS")"
# API da Kiwify falsa (tests/kiwify-falsa.php): o painel nunca fala com a Kiwify de verdade
PORTA_API=$((PORTA + 1))
export TRACK_KIWIFY_API="http://127.0.0.1:$PORTA_API/v1"
# shellcheck disable=SC2086
"$PHP" $PHP_FLAGS -S "127.0.0.1:$PORTA_API" "$RAIZ/tests/kiwify-falsa.php" >"$DADOS/api-falsa.log" 2>&1 &
API_FALSA=$!
# Graph API da Meta falsa (tests/meta-falsa.php)
PORTA_META=$((PORTA + 2))
export TRACK_META_API="http://127.0.0.1:$PORTA_META/graph"
# shellcheck disable=SC2086
"$PHP" $PHP_FLAGS -S "127.0.0.1:$PORTA_META" "$RAIZ/tests/meta-falsa.php" >"$DADOS/meta-falsa.log" 2>&1 &
META_FALSA=$!
# API do Instagram falsa (tests/instagram-falsa.php), com limite folgado para a busca inteira
PORTA_IG=$((PORTA + 3))
export TRACK_IG_API="http://127.0.0.1:$PORTA_IG/ig"
export TRACK_IG_LIMITE_MINUTO=200
# Limite folgado para a Meta falsa: a sequencia de testes passa das 30 consultas por minuto
export TRACK_META_LIMITE_MINUTO=200
export TRACK_IG_MIDIA_HOST="127.0.0.1:$PORTA_IG"
# shellcheck disable=SC2086
"$PHP" $PHP_FLAGS -S "127.0.0.1:$PORTA_IG" "$RAIZ/tests/instagram-falsa.php" >"$DADOS/instagram-falsa.log" 2>&1 &
IG_FALSA=$!
# O PHP portatil do Windows precisa do openssl.cnf para criar as chaves das notificacoes
if [ -z "${OPENSSL_CONF:-}" ]; then
  CNF="$(dirname "$(command -v "$PHP")")/extras/ssl/openssl.cnf"
  if [ -f "$CNF" ]; then export OPENSSL_CONF="$(cygpath -w "$CNF" 2>/dev/null || echo "$CNF")"; fi
fi
# Servico de push falso (tests/push-falso.php): as notificacoes nunca saem para o Google ou a Apple
PORTA_PUSH=$((PORTA + 4))
export TRACK_PUSH_HOST="127.0.0.1:$PORTA_PUSH"
export PUSH_FALSO_DIR="$TRACK_DADOS"
# shellcheck disable=SC2086
"$PHP" $PHP_FLAGS -S "127.0.0.1:$PORTA_PUSH" "$RAIZ/tests/push-falso.php" >"$DADOS/push-falso.log" 2>&1 &
PUSH_FALSO=$!
# Google falso (tests/ga4-falsa.php): token e Data API do GA4. A chave da conta de servico de
# teste e criada na secao GA4; o servidor le a chave publica no arquivo a cada pedido
PORTA_GA4=$((PORTA + 5))
export TRACK_GA4_API="http://127.0.0.1:$PORTA_GA4"
export TRACK_GA4_CHAVE_PUBLICA="$(cygpath -w "$DADOS/ga4-publica.pem" 2>/dev/null || echo "$DADOS/ga4-publica.pem")"
# shellcheck disable=SC2086
"$PHP" $PHP_FLAGS -S "127.0.0.1:$PORTA_GA4" "$RAIZ/tests/ga4-falsa.php" >"$DADOS/ga4-falsa.log" 2>&1 &
GA4_FALSA=$!
# API da Stripe falsa (tests/stripe-falsa.php): o painel nunca fala com a Stripe de verdade
PORTA_STRIPE=$((PORTA + 6))
export TRACK_STRIPE_API="http://127.0.0.1:$PORTA_STRIPE"
# shellcheck disable=SC2086
"$PHP" $PHP_FLAGS -S "127.0.0.1:$PORTA_STRIPE" "$RAIZ/tests/stripe-falsa.php" >"$DADOS/stripe-falsa.log" 2>&1 &
STRIPE_FALSA=$!
# shellcheck disable=SC2086
# Avisos do PHP vao para um arquivo (e nao para a tela): o fim do teste confere que nao sobrou nenhum
ERROS_PHP="$(cygpath -w "$DADOS/php-erros.log" 2>/dev/null || echo "$DADOS/php-erros.log")"
"$PHP" $PHP_FLAGS -d display_errors=0 -d log_errors=1 -d error_reporting=-1 -d "error_log=$ERROS_PHP" -S "127.0.0.1:$PORTA" -t "$RAIZ" >"$DADOS/servidor.log" 2>&1 &
SERVIDOR=$!
trap 'kill $SERVIDOR $API_FALSA $META_FALSA $IG_FALSA $PUSH_FALSO $GA4_FALSA $STRIPE_FALSA 2>/dev/null; rm -rf "$DADOS"' EXIT
sleep 1

echo "Instalação"
r=$(curl -s -c "$JAR" -b "$JAR" "$URL/instalar.php")
csrf=$(grep -o 'name="csrf" value="[a-f0-9]*"' < <(printf '%s\n' "$r") | head -1 | grep -o '[a-f0-9]\{32\}')
confere "$(tem 'Instalar o painel' "$r")" "tela de instalação abre enquanto não há configuração"
r=$(curl -s -c "$JAR" -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "usuario=Kenio" --data-urlencode "senha=senha-de-teste-123" \
    --data-urlencode "senha2=senha-de-teste-123" --data-urlencode $'origens=http://site.test\nhttps://site.test' \
    --data-urlencode "dias=30" --data-urlencode "menu_cms=../" "$URL/instalar.php")
confere "$(tem 'Painel instalado' "$r")" "instalação grava a configuração"
CHAVE=$(grep -o 'chave=[a-f0-9]*' < <(printf '%s\n' "$r") | head -1 | cut -d= -f2)
confere "$([ ${#CHAVE} -eq 48 ]; echo $?)" "chave do webhook gerada (48 caracteres)"
confere "$([ -f "$DADOS/config.php" ]; echo $?)" "config.php fora do projeto (na pasta de dados)"
code=$(curl -s -o /dev/null -w '%{http_code}' "$URL/instalar.php")
confere "$([ "$code" = "404" ]; echo $?)" "instalação fechada depois de instalado ($code)"

echo "Coleta de eventos"
ANUNCIO='"utms":{"utm_source":"MetaAds","utm_medium":"conjunto 5|111111","utm_campaign":"TL 1|120120","utm_content":"cv 05|222222","utm_term":"Instagram_Reels"}'
r=$(curl -s -c "$JAR" -b "$JAR" -H "Origin: http://site.test" -H "User-Agent: Mozilla/5.0 (iPhone; CPU iPhone OS 18_2 like Mac OS X) AppleWebKit/605.1.15 Instagram 350.0" \
    -H "X-Forwarded-For: 177.10.20.30" --data "{\"consentimento\":true,\"evento\":\"PageView\",\"url\":\"http://site.test/oferta/?utm_source=MetaAds\",\"referrer\":\"https://l.instagram.com/?u=x\",$ANUNCIO}" "$URL/coletar.php")
VID=$(grep -o '"vid":"[a-f0-9]*"' < <(printf '%s\n' "$r") | cut -d'"' -f4)
confere "$([ ${#VID} -eq 32 ]; echo $?)" "PageView aceito e visitante criado"
confere "$(grep -q 'trk_vid' "$JAR"; echo $?)" "cookie trk_vid gravado pelo servidor"
r=$(curl -s -c "$JAR" -b "$JAR" -H "Origin: http://site.test" --data "{\"consentimento\":true,\"evento\":\"CliqueCheckout\",\"detalhe\":\"<script>alert(1)</script>\",\"url\":\"http://site.test/oferta/\",$ANUNCIO}" "$URL/coletar.php")
VID2=$(grep -o '"vid":"[a-f0-9]*"' < <(printf '%s\n' "$r") | cut -d'"' -f4)
confere "$([ "$VID" = "$VID2" ]; echo $?)" "mesmo visitante no clique (cookie)"
r=$(curl -s -H "Origin: http://site.test" --data '{"consentimento":true,"evento":"Secao","detalhe":"recursos","url":"http://site.test/oferta/"}' "$URL/coletar.php")
confere "$(tem '"ok":true' "$r")" "coletar.php aceita evento 'Secao' com detalhe"
curl -s -H "Origin: http://site.test" --data '{"consentimento":true,"evento":"WhatsApp","url":"http://site.test/bio/"}' "$URL/coletar.php" >/dev/null
curl -s -H "Origin: http://site.test" --data '{"consentimento":true,"evento":"PageView","url":"http://site.test/oferta/","referrer":"https://www.google.com/search?q=drive"}' "$URL/coletar.php" >/dev/null
code=$(curl -s -o /dev/null -w '%{http_code}' -H "Origin: https://invasor.test" --data '{"consentimento":true,"evento":"PageView","url":"https://invasor.test/"}' "$URL/coletar.php")
confere "$([ "$code" = "403" ]; echo $?)" "site não autorizado é recusado ($code)"
code=$(curl -s -o /dev/null -w '%{http_code}' -H "Origin: http://site.test" --data '{"consentimento":true,"evento":"PageView","url":"https://outro.test/x"}' "$URL/coletar.php")
confere "$([ "$code" = "400" ]; echo $?)" "página de outro domínio é recusada ($code)"
code=$(curl -s -o /dev/null -w '%{http_code}' -H "Origin: http://site.test" --data '{"consentimento":true,"evento":"<b>x</b>","url":"http://site.test/"}' "$URL/coletar.php")
confere "$([ "$code" = "400" ]; echo $?)" "nome de evento inválido é recusado ($code)"

echo "Consentimento e lista de eventos"
conta_coleta() { RAIZ_PHP="$(cygpath -m "$RAIZ" 2>/dev/null || echo "$RAIZ")" "$PHP" $PHP_FLAGS -r 'require getenv("RAIZ_PHP") . "/lib/util.php"; echo track_db()->query("SELECT (SELECT COUNT(*) FROM visitantes) || \"-\" || (SELECT COUNT(*) FROM eventos)")->fetchColumn();'; }
antes=$(conta_coleta)
SEM="$DADOS/jar-sem-aceite"
r=$(curl -s -i -c "$SEM" -H "Origin: http://site.test" --data '{"evento":"PageView","url":"http://site.test/oferta/","vid":"0123456789abcdef0123456789abcdef"}' "$URL/coletar.php")
confere "$(tem '"gravado":false' "$r")" "sem aceite: o pedido é respondido sem gravar"
confere "$(! grep -qi '^set-cookie' < <(printf '%s\n' "$r"); echo $?)" "sem aceite: nenhum cookie"
for corpo in '{"consentimento":"true","evento":"PageView","url":"http://site.test/"}' '{"consentimento":1,"evento":"PageView","url":"http://site.test/"}' '{"consentimento":false,"evento":"PageView","url":"http://site.test/"}'; do
  curl -s -H "Origin: http://site.test" --data "$corpo" "$URL/coletar.php" >/dev/null
done
confere "$([ "$(conta_coleta)" = "$antes" ]; echo $?)" "sem aceite ou com recusa: nem visitante nem evento ($antes)"
r=$(curl -s -i -H "Origin: http://site.test" -b "trk_vid=0123456789abcdef0123456789abcdef" --data '{"consentimento":false}' "$URL/coletar.php")
confere "$(grep -qi '^set-cookie: trk_vid=.*1970' < <(printf '%s\n' "$r"); echo $?)" "recusa apaga o cookie trk_vid"
r=$(curl -s -i -H "Origin: http://site.test" --data '{"consentimento":false}' "$URL/coletar.php")
confere "$(! grep -qi '^set-cookie' < <(printf '%s\n' "$r"); echo $?)" "recusa sem cookie não grava cookie"
code=$(curl -s -o /dev/null -w '%{http_code}' -H "Origin: http://site.test" --data '{"consentimento":true,"evento":"Compra","url":"http://site.test/"}' "$URL/coletar.php")
confere "$([ "$code" = "400" ] && [ "$(conta_coleta)" = "$antes" ]; echo $?)" "evento fora da lista é recusado e não grava ($code)"
cp "$DADOS/config.php" "$DADOS/config.antes"
"$PHP" $PHP_FLAGS -r '$f = getenv("TRACK_DADOS") . "/config.php"; $c = require $f; $c["eventos_extras"] = ["Orcamento"]; file_put_contents($f, "<?php\nreturn " . var_export($c, true) . ";\n");'
code=$(curl -s -o /dev/null -w '%{http_code}' -H "Origin: http://outro-site.test" --data '{"consentimento":true,"evento":"Orcamento","url":"http://outro-site.test/"}' "$URL/coletar.php")
confere "$([ "$code" = "403" ]; echo $?)" "evento próprio não abre o painel a site não autorizado ($code)"
r=$(curl -s -H "Origin: https://site.test" --data '{"consentimento":true,"evento":"Orcamento","url":"https://site.test/orcamento/"}' "$URL/coletar.php")
confere "$(tem '"vid":"[a-f0-9]*"' "$r")" "evento próprio listado em eventos_extras é aceito"
mv "$DADOS/config.antes" "$DADOS/config.php"

echo "Aceite por site"
php_painel() { (cd "$RAIZ" && "$PHP" $PHP_FLAGS -r "require 'lib/util.php'; require 'lib/aceite.php'; $1"); }
modo_de() { curl -s -H "Origin: $1" --data '{"modo":true}' "$URL/coletar.php"; }
antes=$(conta_coleta)
r=$(curl -s -i -b "trk_vid=0123456789abcdef0123456789abcdef" -H "Origin: http://site.test" --data '{"modo":true}' "$URL/coletar.php")
confere "$(tem '"livre":false' "$r")" "painel novo: o site cadastrado na instalação espera o Aceitar"
confere "$(! grep -qi '^set-cookie' < <(printf '%s\n' "$r") && [ "$(conta_coleta)" = "$antes" ]; echo $?)" "a pergunta do modo não grava nada nem mexe em cookie"
# Um painel que já estava no ar, atualizado agora: sem o ajuste, com sites cadastrados de antes
cp "$DADOS/config.php" "$DADOS/config.antes"
MAPA_NOVO=$(php_painel 'echo ajuste("aceite_por_site");')
php_painel '$c = track_config(); $c["origens"] = array_merge($c["origens"], ["https://antigo.test", "https://ozati.co", "https://www.ozati.co", "https://nave.ozati.co"]); track_salvar_config($c); track_db()->exec("DELETE FROM ajustes WHERE chave = '"'"'aceite_por_site'"'"'");'
confere "$(tem '"livre":true' "$(modo_de https://antigo.test)")" "atualização: site que já estava cadastrado mede sem esperar"
confere "$(tem '"livre":false' "$(modo_de https://ozati.co)")" "atualização: ozati.co espera o Aceitar"
confere "$(tem '"livre":false' "$(modo_de https://www.ozati.co)")" "atualização: com www é o mesmo site"
confere "$(tem '"livre":false' "$(modo_de https://nave.ozati.co)")" "atualização: nave.ozati.co espera o Aceitar"
php_painel '$c = track_config(); $c["origens"][] = "https://depois.test"; track_salvar_config($c);'
confere "$(tem '"livre":false' "$(modo_de https://depois.test)")" "site cadastrado depois da atualização espera o Aceitar"
antes=$(conta_coleta)
for site in ozati.co nave.ozati.co depois.test; do
  r=$(curl -s -i -H "Origin: https://$site" --data "{\"evento\":\"PageView\",\"url\":\"https://$site/\"}" "$URL/coletar.php")
  confere "$(grep -q '"gravado":false' < <(printf '%s\n' "$r") && ! grep -qi '^set-cookie' < <(printf '%s\n' "$r"); echo $?)" "$site sem aceite: nem gravação nem cookie"
done
confere "$([ "$(conta_coleta)" = "$antes" ]; echo $?)" "nos sites que esperam, nada entrou no banco"
r=$(curl -s -i -H "Origin: https://antigo.test" --data '{"evento":"PageView","url":"https://antigo.test/oferta/","referrer":"","utms":{}}' "$URL/coletar.php")
confere "$(grep -q '"vid":"[a-f0-9]*"' < <(printf '%s\n' "$r") && grep -qi '^set-cookie: trk_vid=' < <(printf '%s\n' "$r"); echo $?)" "site antigo sem aviso de cookies: PageView gravado com o cookie, como antes"
r=$(curl -s -H "Origin: https://antigo.test" --data '{"evento":"EventoDoSite","url":"https://antigo.test/oferta/"}' "$URL/coletar.php")
confere "$(tem '"vid":"[a-f0-9]*"' "$r")" "site antigo: evento com nome próprio continua aceito"
code=$(curl -s -o /dev/null -w '%{http_code}' -H "Origin: https://antigo.test" --data '{"evento":"<b>x</b>","url":"https://antigo.test/"}' "$URL/coletar.php")
confere "$([ "$code" = "400" ]; echo $?)" "site antigo: nome inválido continua recusado ($code)"
antes=$(conta_coleta)
r=$(curl -s -H "Origin: https://antigo.test" --data '{"evento":"WebMCP","detalhe":"x","url":"https://antigo.test/"}' "$URL/coletar.php")
confere "$(grep -q '"gravado":false' < <(printf '%s\n' "$r") && [ "$(conta_coleta)" = "$antes" ]; echo $?)" "site antigo: evento novo (WebMCP) só com o Aceitar"
for corpo in '{"consentimento":false,"evento":"PageView","url":"https://antigo.test/"}' '{"consentimento":"true","evento":"PageView","url":"https://antigo.test/"}' '{"consentimento":null,"evento":"PageView","url":"https://antigo.test/"}'; do
  curl -s -H "Origin: https://antigo.test" --data "$corpo" "$URL/coletar.php" >/dev/null
done
confere "$([ "$(conta_coleta)" = "$antes" ]; echo $?)" "site antigo: recusa ou campo estranho não grava"
r=$(curl -s -i -H "Origin: https://antigo.test" -b "trk_vid=0123456789abcdef0123456789abcdef" --data '{"consentimento":false}' "$URL/coletar.php")
confere "$(grep -qi '^set-cookie: trk_vid=.*1970' < <(printf '%s\n' "$r"); echo $?)" "site antigo: recusa apaga o cookie"
r=$(curl -s -H "Origin: https://antigo.test" --data '{"consentimento":true,"evento":"PageView","url":"https://antigo.test/"}' "$URL/coletar.php")
confere "$(tem '"vid":"[a-f0-9]*"' "$r")" "site antigo: com o Aceitar também grava"
# Volta ao painel de antes destes testes, para os números das próximas seções
mv "$DADOS/config.antes" "$DADOS/config.php"
MAPA_NOVO="$MAPA_NOVO" php_painel '$db = track_db(); $db->exec("DELETE FROM eventos WHERE dominio = '"'"'antigo.test'"'"'"); $db->exec("DELETE FROM visitantes WHERE id NOT IN (SELECT visitante FROM eventos)"); definir_ajuste("aceite_por_site", getenv("MAPA_NOVO"));'

echo "Webhook da Kiwify"
code=$(curl -s -o /dev/null -w '%{http_code}' --data '{"order_id":"x"}' "$URL/kiwify.php")
confere "$([ "$code" = "401" ]; echo $?)" "sem a chave é recusado ($code)"
code=$(curl -s -o /dev/null -w '%{http_code}' --data '{"order_id":"x"}' "$URL/kiwify.php?chave=errada")
confere "$([ "$code" = "401" ]; echo $?)" "chave errada é recusada ($code)"
VENDA="{\"order_id\":\"pedido-1\",\"order_status\":\"paid\",\"webhook_event_type\":\"order_approved\",\"payment_method\":\"pix\",
  \"Product\":{\"product_id\":\"prod-drive\",\"product_offer_id\":\"offer-drive\",\"product_offer_name\":\"Oferta principal\",\"product_name\":\"Produto Exemplo 2.0\"},\"Customer\":{\"full_name\":\"Nome Real\",\"email\":\"real@exemplo.com\"},
  \"Commissions\":{\"charge_amount\":5949,\"product_base_price\":6700},
  \"TrackingParameters\":{\"sck\":\"trk_$VID\",\"utm_source\":\"MetaAds\",\"utm_medium\":\"conjunto 5|111111\",\"utm_campaign\":\"TL 1|120120\"}}"
code=$(curl -s -o /dev/null -w '%{http_code}' --data "$VENDA" "$URL/kiwify.php?chave=$CHAVE")
confere "$([ "$code" = "200" ]; echo $?)" "venda com o identificador gravada ($code)"
code=$(curl -s -o /dev/null -w '%{http_code}' --data "$VENDA" "$URL/kiwify.php?chave=$CHAVE")
confere "$([ "$code" = "200" ]; echo $?)" "reenvio da mesma venda não duplica ($code)"
curl -s --data '{"order_id":"pedido-2","order_status":"paid","Product":{"product_name":"Drive"},"Commissions":{"charge_amount":"67.00"},"TrackingParameters":{"utm_source":"organico","utm_medium":"whatsapp"}}' "$URL/kiwify.php?chave=$CHAVE" >/dev/null
confere "$(grep -rq 'real@exemplo.com' "$DADOS"/track.sqlite*; [ $? -ne 0 ]; echo $?)" "e-mail e nome do comprador não são gravados (LGPD)"

echo "Painel"
destino=$(curl -s -o /dev/null -w '%{redirect_url}' "$URL/index.php")
confere "$(tem 'entrar.php' "$destino")" "painel exige login (vai para $destino)"
r=$(curl -s -c "$JAR" -b "$JAR" "$URL/entrar.php")
csrf=$(grep -o 'name="csrf" value="[a-f0-9]*"' < <(printf '%s\n' "$r") | head -1 | grep -o '[a-f0-9]\{32\}')
r=$(curl -s -c "$JAR" -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "usuario=kenio" --data-urlencode "senha=errada-123456" "$URL/entrar.php")
confere "$(tem 'Usuário ou senha incorretos' "$r")" "senha errada não entra"
csrf=$(grep -o 'name="csrf" value="[a-f0-9]*"' < <(printf '%s\n' "$r") | head -1 | grep -o '[a-f0-9]\{32\}')
r=$(curl -s -c "$JAR" -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "usuario=ninguem" --data-urlencode "senha=senha-de-teste-123" "$URL/entrar.php")
confere "$(tem 'Usuário ou senha incorretos' "$r")" "usuário inexistente recebe a mesma mensagem"
csrf=$(grep -o 'name="csrf" value="[a-f0-9]*"' < <(printf '%s\n' "$r") | head -1 | grep -o '[a-f0-9]\{32\}')
destino=$(curl -s -o /dev/null -w '%{redirect_url}' -c "$JAR" -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "usuario=kenio" --data-urlencode "senha=senha-de-teste-123" --data-urlencode "volta=//invasor.test/" "$URL/entrar.php")
confere "$([ "${destino%/}" = "$URL" ]; echo $?)" "login certo; volta para outro site é ignorada (vai para $destino)"
r=$(curl -s -b "$JAR" "$URL/index.php?periodo=tudo")
confere "$(tem 'Funil do site' "$(sem_tags "$r")")" "tela inicial é o Resumo"
r=$(curl -s -b "$JAR" "$URL/ofertas.php")
confere "$(tem 'Catálogo de ofertas' "$r")" "catálogo de ofertas abre para usuário autenticado"
confere "$(tem 'Associar oferta à campanha' "$r")" "catálogo permite associar campanha e oferta principal"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=trafego&periodo=tudo")
confere "$(tem 'Tráfego por origem' "$r")" "aba Tráfego abre"
confere "$(tem 'title="MetaAds / conjunto 5|111111 / TL 1|120120">.\{0,400\}<span>MetaAds / conjunto 5 / TL 1</span></span></td><td>1</td>' "$r")" "tabela de tráfego mostra a origem do anúncio com 1 visitante (o nome na tela, os IDs na dica)"
confere "$(tem 'Tráfego por canal' "$r")" "tráfego agrupado por canal"
t=$(sem_tags "$r")
confere "$(tem 'Visitantes por canal' "$t")" "tráfego por canal no desenho do Resumo: rosca dos visitantes"
confere "$(tem 'Checkout por canal' "$t")" "bloco de checkout por canal"
confere "$(tem 'Vendas por canal' "$t")" "bloco de vendas (conversão) por canal"
confere "$(tem 'Faturamento por canal' "$t")" "bloco de faturamento por canal"
n=$(printf '%s\n' "$r" | grep -o '<ul class="lista-aneis">' | wc -l)
confere "$([ "$n" -ge 4 ]; echo $?)" "cada bloco com a lista de canais e o anel da % ($n blocos)"
confere "$(tem '<details class="ver-tabela"><summary>Ver em tabela</summary>' "$r")" "planilha do tráfego por canal continua em Ver em tabela"
confere "$(tem 'canal-instagram' "$r")" "anúncio com posicionamento Instagram_Reels vira canal Instagram"
confere "$(tem '<span>Orgânico</span>' "$r")" "visita vinda do Google sem etiqueta vira canal Orgânico (folha)"
confere "$(tem '<span>Direto / sem origem</span>' "$r")" "visita sem etiqueta nem site de origem vira Direto"
confere "$(tem '<span>Direto / sem origem</span><span class="info"' "$r")" "Direto / sem origem tem o (i) explicando"
confere "$(grep -q 'id="form-sair"' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "Sair saiu do topo (fica em Configurações)"
confere "$(tem 'id="csrf-painel"' "$r")" "token do painel num campo próprio no topo (busca em segundo plano e notificações)"
confere "$(tem 'class="conta-icone" href="configuracoes.php" title="Configurações do UTM' "$r")" "no UTM, a engrenagem leva às Configurações do UTM (um lugar só, 10/11/2026)"
confere "$(tem 'class="conta-perfil" href="conta.php" title="Minha conta' "$r")" "a foto leva a Minha conta (núcleo do admin)"
confere "$(tem '<title>Tráfego · UTM · ' "$r")" "o título da janela diz a aba aberta"
confere "$(tem 'class="conta-perfil"' "$r")" "bolinha do perfil"
confere "$(tem '<div class="lateral-conta">' "$r")" "a conta fica na barra lateral do admin (é do admin inteiro)"
confere "$(tem 'data-lateral-alterna' "$r")" "no celular, a barra do admin recolhe numa linha (a seta abre)"
confere "$(grep -q 'href="usuarios.php" title="Usuários' < <(printf '%s
' "$r"); [ $? -ne 0 ]; echo $?)" "Usuários saiu da barra lateral (fica nas Configurações, a engrenagem)"
confere "$(grep -q '<a href="configuracoes.php" class="">' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "Configurações do UTM saiu das abas (fica na engrenagem, sem repetir)"
confere "$(grep -q 'class="topo-resumo\|data-recolher' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "os filtros não recolhem mais: ficam sempre à mostra"
confere "$(tem 'data-cas-periodo' "$r")" "período no filtro único (presets e de uma data a outra)"
confere "$(tem '<label class="multi-todos"><input type="checkbox" data-multi-todos checked>Todos (com order bump)</label>' "$r")" "Produto com Todos como a primeira caixa"
confere "$(tem '<button type="submit" class="cas-filtro-aplicar" data-cas-aplicar>Aplicar</button>' "$r")" "filtro único: o Aplicar envia os filtros de uma vez"
confere "$(grep -q 'data-sair' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "Sair não é mais uma aba"
confere "$(tem 'orgânico · www.google.com' "$r")" "visita sem etiqueta vinda do Google aparece como orgânico · www.google.com"
confere "$(tem 'direto (sem origem)' "$r")" "visita sem etiqueta e sem site de origem aparece como direto"
confere "$(grep -q 'q=drive' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "parâmetros do site de origem não são guardados (LGPD)"
confere "$(tem 'Tráfego por página' "$(sem_tags "$r")")" "tabela por página aparece"
confere "$(tem 'Clicaram no WhatsApp' "$(sem_tags "$r")")" "coluna WhatsApp aparece quando o site já teve clique no WhatsApp"
r2=$(curl -s -b "$JAR" "$URL/index.php?periodo=tudo&dominio=site.test&pagina=/oferta")
confere "$(grep -q 'Clicaram no WhatsApp' < <(sem_tags "$r2"); [ $? -ne 0 ]; echo $?)" "página que só vende pelo checkout não mostra coluna de WhatsApp"
# Trocar de aba (link sem filtro) mantém site, página e período; "Todos os sites" limpa
r3=$(curl -s -b "$JAR" "$URL/index.php?aba=eventos")
confere "$(tem '<option value="site.test" selected>' "$r3")" "trocar de aba mantém o site escolhido"
confere "$(tem '<option value="/oferta" selected>' "$r3")" "trocar de aba mantém a página escolhida"
confere "$(tem '<option value="tudo" selected>' "$r3")" "trocar de aba mantém o período escolhido"
r3=$(curl -s -b "$JAR" "$URL/configuracoes.php")
r3=$(curl -s -b "$JAR" "$URL/index.php?aba=vendas")
confere "$(tem '<option value="tudo" selected>' "$r3")" "abrir Configurações e voltar mantém o período"
r3=$(curl -s -b "$JAR" "$URL/index.php?aba=trafego&periodo=tudo&dominio=&pagina=")
confere "$(grep -q '<option value="site.test" selected>' < <(printf '%s\n' "$r3"); [ $? -ne 0 ]; echo $?)" "Todos os sites limpa o site lembrado"
confere "$(tem 'class="lateral"' "$r")" "barra lateral CMS | UTM aparece quando há link do CMS"
confere "$(tem 'href="../" title="CMS: conteúdo do site"' "$r")" "ícone CMS aponta para o link configurado"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=resumo&periodo=tudo")
confere "$(tem 'Vendas em que os dados batem' "$(sem_tags "$r")")" "tela de conferência abre"
confere "$(tem '>1 (50%)<' "$r")" "uma venda bate e a outra fica sem visitante (50%)"
confere "$(tem 'Sem visitante' "$r")" "venda sem identificador aparece como 'Sem visitante'"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=vendas&periodo=tudo")
confere "$(tem 'R$ 59,49' "$r")" "valor em centavos exibido em reais"
confere "$(tem 'R$ 67,00' "$r")" "valor com ponto decimal exibido em reais"
confere "$(tem '<span>Anúncio sem posicionamento</span>' "$r")" "venda de anúncio sem posicionamento fica como tal, não como Facebook ou Instagram"
confere "$(tem '<span>Anúncio sem posicionamento</span><span class="info" tabindex="0" role="button" aria-label="Veio de anúncio da Meta' "$r")" "anúncio sem posicionamento tem o (i) explicando"
confere "$(tem '<span class="suave">· utm_term ' "$r")" "anúncio sem posicionamento mostra o utm_term que chegou"
confere "$(tem '<span>Orgânico</span><span class="info"[^>]*><svg[^>]*>.*</svg></span><span class="suave">· WhatsApp</span>' "$r")" "venda orgânica mostra o meio (WhatsApp)"
confere "$(tem 'data-dica="Chegou sem anúncio: link da bio' "$r")" "canal Orgânico tem o (i) dizendo de onde vem e em que condição"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=eventos&periodo=tudo")
confere "$(tem '&lt;script&gt;alert(1)&lt;/script&gt;' "$r")" "texto vindo da página é escapado (sem XSS)"
confere "$(tem 'data-dica="Página aberta: conta cada vez' "$r")" "filtro de eventos com o (i) de cada tipo"
confere "$(grep -q '<script>alert(1)' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "nenhum script injetado na tela"
confere "$(tem '177.10.20.0' "$r")" "IP guardado parcial (último número zerado)"
confere "$(tem 'iPhone · Instagram (app)' "$r")" "aparelho e navegador reconhecidos"
confere "$(tem 'TL 1 · cv 05 · Instagram Reels' "$r")" "evento mostra campanha, anúncio e posicionamento sem o ID"
confere "$(tem 'Clique no checkout <b>1</b>' "$r")" "resumo conta os eventos por tipo"
confere "$(tem '<span class="selo ok">Comprou</span>' "$r")" "visitante com venda aprovada aparece como Comprou"
confere "$(tem 'Compraram <b>1</b>' "$r")" "resumo mostra quantos compraram"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=eventos&periodo=tudo&evento=compraram")
confere "$(tem 'Eventos de quem comprou (1–2 de 2)' "$(sem_tags "$r")")" "Compraram mostra só o caminho de quem comprou"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=eventos&periodo=tudo&evento=CliqueCheckout")
confere "$(grep -q 'Visualização</strong>' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "filtro por tipo de evento mostra só os cliques no checkout"
confere "$(tem 'Clique no checkout</strong>' "$r")" "filtro por tipo de evento mantém o evento escolhido"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=eventos&periodo=tudo&dominio=site.test")
confere "$(tem '<option value="/oferta"' "$r")" "caixa de páginas lista as páginas do domínio escolhido"
confere "$(tem 'href="./?aba=visitantes&amp;dominio=site.test' "$r")" "aba que filtra por site leva o site no link"
confere "$(grep -q 'aba=geral&amp;dominio' < <(printf '%s
' "$r"); [ $? -ne 0 ]; echo $?)" "Resumo não leva o site no link (não filtra por site)"
confere "$(grep -q 'aba=gestor&amp;dominio' < <(printf '%s
' "$r"); [ $? -ne 0 ]; echo $?)" "Gestor não leva o site no link"
# Com e sem a barra do fim (e com /index.html) e a mesma pagina
curl -s -H "Origin: http://site.test" --data '{"consentimento":true,"evento":"PageView","url":"http://site.test/oferta"}' "$URL/coletar.php" >/dev/null
curl -s -H "Origin: http://site.test" --data '{"consentimento":true,"evento":"PageView","url":"http://site.test/oferta/index.html"}' "$URL/coletar.php" >/dev/null
r=$(curl -s -b "$JAR" "$URL/index.php?aba=eventos&periodo=tudo&dominio=site.test")
confere "$([ "$(grep -o '<option value="/oferta[^"]*"' < <(printf '%s\n' "$r") | sort -u | wc -l)" -eq 1 ]; echo $?)" "página com e sem a barra do fim (e com /index.html) aparece uma vez só, sem barra"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=eventos&periodo=tudo&dominio=site.test&pagina=/oferta/")
confere "$(tem '<option value="/oferta" selected>' "$r")" "endereço antigo com a barra cai na mesma página"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=eventos&periodo=tudo&dominio=site.test&pagina=/bio")
confere "$(tem 'WhatsApp' "$r")" "filtro por página mostra os eventos dela"
confere "$(grep -q 'Clique no checkout</strong>' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "filtro por página esconde os eventos das outras"
curl -s -o /dev/null -b "$JAR" "$URL/index.php?periodo=tudo&dominio=&pagina="
r=$(curl -s -b "$JAR" "$URL/index.php?aba=visitantes&periodo=tudo&v=$VID")
confere "$(tem 'Linha do tempo (2 eventos)' "$(sem_tags "$r")")" "detalhe do visitante com a linha do tempo"
confere "$(tem 'Bate' "$r")" "detalhe do visitante mostra a venda conferida"

echo "Usuários e login do admin"
r=$(curl -s -b "$JAR" "$URL/usuarios.php")
confere "$(tem 'kenio <span class="suave">(você)' "$r")" "tela de usuários lista quem entra"
confere "$(tem 'data-tabela="usuarios" data-por-pagina="25">' "$r")" "Usuários na tabela inteligente"
confere "$(tem 'Acesso a tudo</span><span class="kpi-ico"' "$r")" "Usuários: dois cartões (quantos entram e quantos têm acesso a tudo)"
csrf=$(grep -o 'name="csrf" value="[a-f0-9]*"' < <(printf '%s\n' "$r") | head -1 | grep -o '[a-f0-9]\{32\}')
r=$(curl -s -b "$JAR" --data-urlencode "acao=adicionar" --data-urlencode "usuario=allan" --data-urlencode "senha=outra-senha" --data-urlencode "senha2=outra-senha" "$URL/usuarios.php")
confere "$(tem 'Sessão expirada' "$r")" "criar acesso sem o token é recusado"
confere "$(tem 'name="acessos\[\]" value="cms" checked> CMS</label><label class="acesso"><input type="checkbox" name="acessos\[\]" value="utm" checked> UTM</label><label class="acesso"><input type="checkbox" name="acessos\[\]" value="usuarios" checked disabled> Usuários' "$r")" "cada usuário com CMS, UTM e Usuários (o próprio Usuários travado)"
r=$(curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=adicionar" --data-urlencode "usuario=allan" --data-urlencode "senha=curta" --data-urlencode "senha2=curta" "$URL/usuarios.php")
confere "$(tem 'A senha precisa ter pelo menos 10 caracteres.' "$r")" "senha curta é recusada"
r=$(curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=adicionar" --data-urlencode "usuario=allanallan" --data-urlencode "senha=AllanAllan" --data-urlencode "senha2=AllanAllan" "$URL/usuarios.php")
confere "$(tem 'A senha não pode ser igual ao usuário.' "$r")" "senha igual ao usuário é recusada"
confere "$(tem '<nav class="abas abas-nucleo" aria-label="Admin"><span class="abas-titulo">Admin</span>' "$r")" "Usuários é do núcleo do admin: cabeçalho Admin"
confere "$(grep -q 'UTM · Rastreio de vendas' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "Usuários sem as abas do UTM"
r=$(curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=adicionar" --data-urlencode "usuario=allan" --data-urlencode "senha=outra-senha" --data-urlencode "senha2=outra-senha" --data-urlencode "acessos[]=utm" --data-urlencode "acessos[]=usuarios" "$URL/usuarios.php")
confere "$(tem 'Acesso criado para allan (UTM, Usuários)' "$r")" "kenio dá acesso ao allan, só ao UTM e aos usuários"
J3="$DADOS/j3"
r=$(curl -s -c "$J3" -b "$J3" "$URL/entrar.php?volta=/admin/")
c=$(grep -o 'name="csrf" value="[a-f0-9]*"' < <(printf '%s\n' "$r") | head -1 | grep -o '[a-f0-9]\{32\}')
destino=$(curl -s -o /dev/null -w '%{redirect_url}' -c "$J3" -b "$J3" --data-urlencode "csrf=$c" --data-urlencode "usuario=allan" --data-urlencode "senha=outra-senha" --data "volta=%2Fadmin%2F" "$URL/entrar.php")
confere "$(tem '/admin/$' "$destino")" "allan entra e volta para a página que pediu (/admin/)"
r=$(curl -s -b "$J3" "$URL/usuarios.php")
c=$(grep -o 'name="csrf" value="[a-f0-9]*"' < <(printf '%s\n' "$r") | head -1 | grep -o '[a-f0-9]\{32\}')
r=$(curl -s -b "$J3" --data-urlencode "csrf=$c" --data-urlencode "acao=remover" --data-urlencode "usuario=allan" "$URL/usuarios.php")
confere "$(tem 'não pode tirar o seu próprio acesso' "$r")" "ninguém tira o próprio acesso"
r=$(curl -s -b "$J3" --data-urlencode "csrf=$c" --data-urlencode "acao=acessos" --data-urlencode "usuario=allan" --data-urlencode "acessos[]=utm" "$URL/usuarios.php")
confere "$(tem 'Acessos de allan salvos' "$r")" "salvar os próprios acessos"
confere "$(tem 'value="usuarios" checked disabled> Usuários' "$r")" "ninguém tira o próprio Usuários (continua na tela)"
code=$(curl -s -o /dev/null -w '%{http_code}' -b "$J3" "$URL/index.php")
confere "$([ "$code" = "200" ]; echo $?)" "allan abre o UTM ($code)"
r=$(curl -s -b "$J3" "$URL/index.php")
confere "$(grep -q 'title="CMS"' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "sem acesso ao CMS, a barra lateral não mostra o CMS"
r=$(curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=acessos" --data-urlencode "usuario=allan" --data-urlencode "acessos[]=cms" "$URL/usuarios.php")
destino=$(curl -s -D - -o /dev/null -b "$J3" "$URL/index.php" | grep -i '^location:' | tr -d '
')
confere "$(tem 'ocation: \.\./$' "$destino")" "usuário só do CMS que abre o UTM vai para o CMS ($destino)"
code=$(curl -s -o /dev/null -w '%{http_code}' -b "$J3" "$URL/usuarios.php")
confere "$([ "$code" = "403" ]; echo $?)" "sem Usuários, a tela de usuários fica fechada ($code)"
code=$(curl -s -o /dev/null -w '%{http_code}' -b "$J3" "$URL/conta.php")
r=$(curl -s -b "$J3" "$URL/conta.php")
confere "$([ "$code" = "200" ]; echo $?)" "Minha conta (foto, senha, aparência e sair) abre para todo usuário"
confere "$(grep -q 'data-push\|Rastreio de vendas' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "Minha conta é do núcleo: sem notificações nem abas do UTM"
destino=$(curl -s -D - -o /dev/null -b "$J3" "$URL/configuracoes.php" | grep -i '^location:' | tr -d '\r')
confere "$(tem 'ocation: \.\./$' "$destino")" "Configurações do UTM ficam com o UTM (usuário só do CMS vai para o CMS)"
code=$(curl -s -o /dev/null -w '%{http_code}' -b "$J3" "$URL/financeiro.php")
confere "$([ "$code" = "403" ]; echo $?)" "Financeiro fechado para quem não tem o acesso Financeiro ($code)"
code=$(curl -s -o /dev/null -w '%{http_code}' -b "$J3" "$URL/bio.php")
confere "$([ "$code" = "403" ]; echo $?)" "Bio fechada para quem não tem o acesso Bio ($code)"
code=$(curl -s -o /dev/null -w '%{http_code}' -b "$J3" "$URL/integracoes.php")
confere "$([ "$code" = "403" ]; echo $?)" "Integrações fechadas para quem não tem o acesso Integrações ($code)"
code=$(curl -s -o /dev/null -w '%{http_code}' -b "$J3" "$URL/meta-api.php")
confere "$([ "$code" = "403" ]; echo $?)" "o token da Meta (dentro de Integrações) fica fechado sem o acesso ($code)"
r=$(curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=acessos" --data-urlencode "usuario=allan" "$URL/usuarios.php")
code=$(curl -s -o /dev/null -w '%{http_code}' -b "$J3" "$URL/index.php")
confere "$([ "$code" = "403" ]; echo $?)" "usuário sem nenhum painel não abre o UTM ($code)"
r=$(curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=remover" --data-urlencode "usuario=allan" "$URL/usuarios.php")
confere "$(tem 'Acesso de allan removido' "$r")" "kenio tira o acesso do allan"
destino=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$J3" "$URL/index.php")
confere "$(tem 'entrar.php' "$destino")" "sessão de quem perdeu o acesso cai na hora"
r=$(curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=trocar_senha" --data-urlencode "atual=errada" --data-urlencode "nova=x" --data-urlencode "nova2=x" "$URL/conta.php")
confere "$(tem 'senha atual não confere' "$r")" "trocar a senha (Minha conta) exige a senha atual"
r=$(curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=trocar_senha" --data-urlencode "atual=senha-de-teste-123" --data-urlencode "nova=curta" --data-urlencode "nova2=curta" "$URL/conta.php")
confere "$(tem 'A senha precisa ter pelo menos 10 caracteres.' "$r")" "nova senha curta é recusada"
for i in 1 2 3; do curl -s -o /dev/null -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=trocar_senha" --data-urlencode "atual=errada" --data-urlencode "nova=x" --data-urlencode "nova2=x" "$URL/conta.php"; done
r=$(curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=trocar_senha" --data-urlencode "atual=senha-de-teste-123" --data-urlencode "nova=outra-senha-boa" --data-urlencode "nova2=outra-senha-boa" "$URL/conta.php")
confere "$(tem 'Muitas tentativas de trocar a senha' "$r")" "troca de senha com limite de tentativas"
# shellcheck disable=SC2086
(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r 'require "lib/util.php"; track_db()->exec("DELETE FROM limites WHERE chave LIKE '"'"'senha:%'"'"'");')
# shellcheck disable=SC2086
ac=$(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r 'require "lib/util.php"; echo admin_caminho("", "conta", false), "|", admin_caminho("", "conta", true), "|", admin_caminho("utm/", "usuarios", true), "|", admin_caminho("../utm/", "conta", true);')
confere "$([ "$ac" = "conta.php|../conta/|usuarios/|../conta/" ]; echo $?)" "endereço do núcleo: no painel avulso, na raiz do admin, do CMS e das telas do núcleo ($ac)"

echo "API da Kiwify"
CID="a1b2c3d4-0000-4000-8000-000000000001"
# Vendas que a API falsa devolve: pedido-1 (o webhook ja trouxe), api-2 (so a API tem),
# api-3 (order bump do api-2) e api-4 (Pix nao pago). O comprador vem junto, como na Kiwify.
AGORA=$(date -u +%Y-%m-%dT%H:%M:%S.000Z)
RASTREIO="\"sck\":\"trk_$VID\",\"utm_source\":\"MetaAds\",\"utm_medium\":\"conjunto 5|111111\",\"utm_campaign\":\"TL 1|120120\",\"utm_content\":\"cv 05|222222\""
COMPRADOR='"customer":{"name":"Nome Da API","email":"cliente-api@exemplo.com","cpf":"99999999999","mobile":"+5511999999999"}'
cat >"$DADOS/kiwify-falsa-vendas.json" <<EOF
[
 {"id":"pedido-1","reference":"RefUm01","type":"product","parent_order_id":null,"status":"paid","payment_method":"pix","created_at":"$AGORA","updated_at":"$AGORA","approved_date":"$AGORA",
  "product":{"name":"Produto Exemplo 2.0","product_id":"prod-drive","product_offer_id":"offer-drive","product_offer_name":"Oferta principal","product_base_price":6700},"payment":{"charge_amount":5949,"net_amount":5000},"tracking":{$RASTREIO},$COMPRADOR},
 {"id":"api-2","reference":"RefDois2","type":"product","parent_order_id":null,"status":"paid","payment_method":"credit_card","created_at":"$AGORA","updated_at":"$AGORA","approved_date":"$AGORA",
  "product":{"name":"Produto Exemplo 2.0","product_id":"prod-drive","product_offer_id":"offer-drive","product_offer_name":"Oferta principal","product_base_price":6700},"payment":{"charge_amount":6700,"net_amount":6000},"tracking":{$RASTREIO},$COMPRADOR},
 {"id":"api-3","reference":"RefBump3","type":"bump","parent_order_id":"api-2","status":"paid","payment_method":"credit_card","created_at":"$AGORA","updated_at":"$AGORA","approved_date":"$AGORA",
  "product":{"name":"Memorial Descritivo"},"payment":{"charge_amount":2990,"net_amount":2500},"tracking":{$RASTREIO},$COMPRADOR},
 {"id":"api-4","reference":"RefPix04","type":"product","parent_order_id":null,"status":"waiting_payment","payment_method":"pix","created_at":"$AGORA","updated_at":"$AGORA","approved_date":null,
  "product":{"name":"Produto Exemplo"},"payment":{"charge_amount":6700},"tracking":{"utm_source":"FB","utm_medium":"{{adset.name}}|{{adset.id}}","utm_term":"{{placement}}"},$COMPRADOR}
]
EOF
destino=$(curl -s -o /dev/null -w '%{redirect_url}' "$URL/kiwify-api.php")
confere "$(tem 'entrar.php' "$destino")" "tela da API exige login"
r=$(curl -s -b "$JAR" "$URL/kiwify-api.php")
confere "$(tem 'Colar a chave da API' "$r")" "tela da API abre com o formulário"
confere "$(tem 'href="integracoes.php?aba=vendas" class="atual"' "$r")" "a Kiwify abre dentro de Integrações, na aba Vendas"
confere "$(tem '<span aria-hidden="true">/</span><b>Kiwify</b>' "$r")" "a trilha mostra Integrações / Vendas / Kiwify"
csrf=$(grep -o 'name="csrf" value="[a-f0-9]*"' < <(printf '%s\n' "$r") | head -1 | grep -o '[a-f0-9]\{32\}')
salvar() { curl -s -b "$JAR" --data-urlencode "csrf=$1" --data-urlencode "acao=salvar" --data-urlencode "client_id=$2" \
    --data-urlencode "client_secret=$3" --data-urlencode "account_id=$4" "$URL/kiwify-api.php"; }
r=$(salvar "" "$CID" SegredoLeitura0000000000000000 ContaCerta123)
confere "$(tem 'Sessão expirada' "$r")" "salvar sem o token é recusado"
r=$(salvar "$csrf" "nao-e-uuid" SegredoLeitura0000000000000000 ContaCerta123)
confere "$(tem 'Confira os três campos' "$r")" "client_id fora do formato é recusado"
r=$(salvar "$csrf" "$CID" SegredoErrado00000000000000000 ContaCerta123)
confere "$(tem 'A Kiwify recusou a chave' "$r")" "chave que a Kiwify recusa não é salva"
r=$(salvar "$csrf" "$CID" SegredoPerigoso000000000000000 ContaCerta123)
confere "$(tem 'permissões demais: Reembolsar vendas, Financeiro' "$r")" "chave com reembolso e financeiro é recusada"
r=$(salvar "$csrf" "$CID" SegredoLeitura0000000000000000 ContaErrada999)
confere "$(tem 'Confira o account_id' "$r")" "account_id errado é recusado"
confere "$(grep -q 'client_secret' "$DADOS/config.php"; [ $? -ne 0 ]; echo $?)" "nenhuma chave recusada foi gravada"
r=$(salvar "$csrf" "$CID" SegredoLeitura0000000000000000 ContaCerta123)
confere "$(tem 'Chave conferida e salva. A API encontrou 4 venda' "$r")" "chave só de vendas é conferida e salva"
confere "$(grep -q 'SegredoLeitura' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "client_secret não volta para a tela"
confere "$(tem 'a1b2…0001' "$r")" "client_id aparece mascarado"
confere "$(grep -q 'SegredoLeitura' "$DADOS/config.php"; echo $?)" "chave gravada na configuração, fora do projeto"
r=$(curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=testar" "$URL/kiwify-api.php")
confere "$(tem 'Conexão OK' "$r")" "testar conexão com a chave salva"

echo "Vendas pela API"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=vendas&periodo=tudo")
confere "$(tem 'id="sync" data-sync="1"' "$r")" "com a chave nova, o painel pede a busca em segundo plano"
code=$(curl -s -o /dev/null -w '%{http_code}' -X POST -H "X-CSRF: x" "$URL/sincronizar.php")
confere "$([ "$code" = "401" ]; echo $?)" "busca sem login é recusada ($code)"
code=$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR" -X POST -H "X-CSRF: errado" "$URL/sincronizar.php")
confere "$([ "$code" = "403" ]; echo $?)" "busca sem o token certo é recusada ($code)"
r=$(curl -s -b "$JAR" -X POST -H "X-CSRF: $csrf" "$URL/sincronizar.php")
confere "$(tem '"buscou":true,"novas":3,"atualizadas":1' "$r")" "busca em segundo plano: 3 novas e pedido-1 atualizado, em 2 páginas ($r)"
r=$(curl -s -b "$JAR" -X POST -H "X-CSRF: $csrf" "$URL/sincronizar.php")
confere "$(tem '"buscou":false' "$r")" "nova busca automática espera 10 minutos"
confere "$(grep -rq 'cliente-api@exemplo.com\|Nome Da API\|99999999999' "$DADOS"/track.sqlite*; [ $? -ne 0 ]; echo $?)" "dados do comprador vindos da API não são gravados (LGPD)"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=vendas&periodo=tudo")
confere "$(tem 'data-tabela="vendas" data-por-pagina="25">.*data-tabela-conta>5</span>' "$r")" "vendas da API somam com as do webhook, sem duplicar"
confere "$(tem 'RefDois2' "$r")" "pedido aparece pela referência curta da Kiwify"
confere "$(tem 'Só pela API' "$r")" "venda que só a API trouxe fica marcada"
confere "$(tem 'Webhook + API' "$r")" "venda que chegou pelos dois caminhos fica marcada"
confere "$(tem 'order bump</span>' "$r")" "order bump aparece marcado"
echo "Tickets por oferta"
ticket_mix=$(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r '
require "lib/util.php"; require "lib/layout.php"; require "lib/vendas.php"; require "lib/ofertas.php"; require "lib/gestor.php";
$db=track_db(); $a=oferta_registrar($db,"test-drive","principal","Drive teste",6700); $b=oferta_registrar($db,"test-vsl","principal","VSL teste",9700);
$st=$db->prepare("INSERT INTO vendas (pedido,status,produto,valor,recebida_em,atualizada_em,utm_campaign,produto_id,oferta_id,preco_base) VALUES (?,?,?,?,?,?,?,?,?,?)");
for($i=0;$i<10;$i++){ $of=$i<7?$a:$b; $base=$i<7?6700:9700; $st->execute(["ticket-mix-".$i,"paid",$i<7?"Drive teste":"VSL teste",$i===1?8316:$base,agora_utc(),agora_utc(),"Teste|777777",$i<7?"test-drive":"test-vsl",$of,$base]); }
$db->prepare("INSERT INTO campanha_ofertas (campanha_id,oferta_id,atualizado_em) VALUES (?,?,?)")->execute(["777778",$b,agora_utc()]);
$dia=(new DateTime("today",fuso()))->format("Y-m-d"); $r=ticket_objeto($db,"campanha","777777",$dia,$dia); $fallback=ticket_objeto($db,"campanha","777778",$dia,$dia); echo (int)round($r["ticket"]),"|",$r["rotulo"],"|",(int)round($fallback["ticket"]); $db->prepare("DELETE FROM vendas WHERE pedido LIKE ?")->execute(["ticket-mix-%"]); $db->prepare("DELETE FROM campanha_ofertas WHERE campanha_id = ?")->execute(["777778"]); $db->prepare("DELETE FROM ofertas WHERE id LIKE ? OR id LIKE ?")->execute(["test-drive:%","test-vsl:%"]);
')
confere "$(tem '7600|mix: 70% R\$ 67,00 · 30% R\$ 97,00|9700' "$ticket_mix")" "ticket por campanha usa preço-base, pondera o mix e usa a oferta associada sem vendas ($ticket_mix)"
confere "$(tem 'Vendas da Kiwify atualizadas em' "$r")" "barra mostra a última busca"
confere "$(grep -q 'data-sync="1"' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "sem busca pendente, a tela não pede outra"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=trafego&periodo=tudo")
confere "$(tem '<span class="selo ok">2</span></td><td>R$ 156,39' "$r")" "tráfego: 2 vendas do anúncio (bump fora da contagem) e faturamento com bump"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=resumo&periodo=tudo")
confere "$(tem 'R$ 223,39' "$r")" "conferência: faturamento aprovado com order bump"
confere "$(tem 'Só pela API</td><td>1 (33%)' "$r")" "conferência mostra a venda que o webhook não entregou"
r=$(curl -s -b "$JAR" -o /dev/null -w '%{redirect_url}' --data-urlencode "csrf=$csrf" --data-urlencode "completa=1" \
    --data-urlencode "volta=./?aba=vendas&periodo=tudo" "$URL/sincronizar.php")
confere "$(tem '/?aba=vendas&periodo=tudo' "$r")" "botão Atualizar vendas volta para a mesma tela"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=vendas&periodo=tudo")
confere "$(grep -q 'Última busca na API falhou\|Muitas buscas' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "clique repetido no botão não vira erro (espera 1 minuto em silêncio)"
r=$(curl -s -b "$JAR" "$URL/kiwify-api.php")
confere "$(tem 'chamada(s) no último minuto' "$r")" "aba API Kiwify mostra o uso da API"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=vendas&periodo=tudo")
confere "$(tem 'data-tabela="vendas" data-por-pagina="25">.*data-tabela-conta>5</span>' "$r")" "busca completa de novo não duplica"
confere "$(tem 'Aprovadas</span><span class="kpi-ico"' "$r")" "Vendas: cartões com ícone (pedidos, aprovadas, faturamento e aguardando)"
confere "$(tem '<th data-filtro data-col="situacao">' "$r")" "Vendas: filtro por situação na tabela inteligente"
confere "$(tem '<div class="tabela tcard-corpo lista">' "$r")" "Vendas: no celular, cada pedido vira um cartão"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=visitantes&periodo=tudo")
confere "$(tem 'data-tabela="visitantes" data-por-pagina="25">' "$r")" "Visitantes na tabela inteligente"
confere "$(tem '<th data-filtro data-col="venda">' "$r")" "Visitantes: filtro por quem comprou"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=eventos&periodo=tudo")
confere "$(tem 'data-tabela="eventos" data-por-pagina="0">' "$r")" "Eventos na tabela inteligente (os 200 da página, todos à mostra)"
confere "$(tem '<th data-filtro data-col="evento">' "$r")" "Eventos: filtro por tipo de evento na tabela"
curl -s --data '{"order_id":"api-2","order_ref":"RefDois2","order_status":"paid","webhook_event_type":"order_approved"}' "$URL/kiwify.php?chave=$CHAVE" >/dev/null
r=$(curl -s -b "$JAR" "$URL/index.php?aba=resumo&periodo=tudo")
confere "$(tem 'Só pela API</td><td>0 (0%)' "$r")" "webhook atrasado junta com a venda da API (Webhook + API)"
confere "$(tem 'Webhook + API</td><td>2 (67%)' "$r")" "duas vendas pelos dois caminhos"

r=$(curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=remover" "$URL/kiwify-api.php")
confere "$(tem 'Chave removida do painel' "$r")" "remover a chave"
confere "$(grep -q 'SegredoLeitura' "$DADOS/config.php"; [ $? -ne 0 ]; echo $?)" "chave removida sai da configuração"

echo "API da Meta"
destino=$(curl -s -o /dev/null -w '%{redirect_url}' "$URL/meta-api.php")
confere "$(tem 'entrar.php' "$destino")" "tela da API Meta exige login"
r=$(curl -s -b "$JAR" "$URL/meta-api.php")
confere "$(tem 'Conectar a conta de anúncios da Meta' "$r")" "tela da API Meta abre com o passo a passo"
confere "$(tem 'href="integracoes.php?aba=anuncios" class="atual"' "$r")" "a Meta Ads abre dentro de Integrações, na aba Anúncios"
confere "$(grep -q 'href="meta-api.php"' < <(printf '%s\n' "$(curl -s -b "$JAR" "$URL/index.php?aba=vendas")"); [ $? -ne 0 ]; echo $?)" "a barra de cima do UTM não tem mais as abas de API"
meta() { curl -s -b "$JAR" --data-urlencode "csrf=$1" --data-urlencode "acao=salvar" --data-urlencode "token=$2" --data-urlencode "conta=$3" "$URL/meta-api.php"; }
LEITURA="TokenLeitura0000000000000000000000000000000000"
r=$(meta "" "$LEITURA" 587364236934346)
confere "$(tem 'Sessão expirada' "$r")" "salvar token sem o token do formulário é recusado"
r=$(meta "$csrf" "TokenFalso000000000000000000000000000000000000" 587364236934346)
confere "$(tem 'A Meta recusou o token' "$r")" "token que a Meta recusa não é salvo"
confere "$(tem 'O texto colado tem 46 caracteres e começa com &quot;Tok&quot;' "$r")" "erro de token ilegível diz o tamanho e o começo do que foi colado"
r=$(meta "$csrf" "$LEITURA" 111222333444)
confere "$(tem 'não enxerga a conta de anúncios 111222333444' "$r")" "conta de anúncios sem acesso é recusada"
confere "$(grep -q 'TokenLeitura\|TokenFalso' "$DADOS/config.php"; [ $? -ne 0 ]; echo $?)" "nenhum token recusado foi gravado"
r=$(meta "$csrf" "TokenGerencia00000000000000000000000000000000" 587364236934346)
confere "$(tem 'Token conferido e salvo.*Atenção: este token também pode gerenciar anúncios' "$r")" "token que pode editar é aceito, com aviso"
confere "$(tem 'Pode editar</span>' "$r")" "aba API Meta marca que o token pode editar"
r=$(meta "$csrf" "$LEITURA" act_587364236934346)
confere "$(tem 'Token conferido e salvo. Conta PRODUTO EXEMPLO: R$ 1.539,22 investidos nos últimos 7 dias' "$r")" "token só de leitura é conferido e salvo, com o gasto de 7 dias"
confere "$(grep -q "$LEITURA" < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "token da Meta não volta para a tela"
confere "$(tem 'consulta(s) no último minuto' "$r")" "aba API Meta mostra o uso da API"

echo "Integrações"
destino=$(curl -s -o /dev/null -w '%{redirect_url}' "$URL/integracoes.php")
confere "$(tem 'entrar.php' "$destino")" "Integrações exige login"
r=$(curl -s -b "$JAR" "$URL/integracoes.php")
confere "$(tem 'title="Integrações: contas de anúncio, de vendas e do Instagram"><svg' "$r")" "Integrações aparece na barra lateral, com a dica por extenso"
confere "$(tem '<a href="integracoes.php?aba=anuncios" class="atual" aria-current="page">' "$r")" "Integrações abre na aba Anúncios"
confere "$(tem 'data-integracao="meta"><a href="meta-api.php">' "$r")" "o cartão da Meta Ads leva à tela dela"
confere "$(tem 'PRODUTO EXEMPLO · 587364236934346' "$r")" "o cartão da Meta Ads mostra a conta conectada"
confere "$(tem '<span class="selo ok">Conectado</span>' "$r")" "Meta Ads aparece como conectada"
confere "$(tem 'data-integracao="google"><div>' "$r")" "Google Ads aparece, ainda sem tela"
confere "$(tem '<span class="selo neutro">Em construção</span>' "$r")" "Google Ads em construção"
confere "$(tem 'data-integracao="tiktok"' "$r")" "TikTok Ads aparece como em breve"
r=$(curl -s -b "$JAR" "$URL/integracoes.php?aba=vendas")
confere "$(tem 'data-integracao="kiwify"><a href="kiwify-api.php">' "$r")" "aba Vendas mostra a Kiwify"
confere "$(tem 'data-integracao="mercadopago"' "$r")" "aba Vendas mostra o Mercado Pago (em breve)"
r=$(curl -s -b "$JAR" "$URL/integracoes.php?aba=rastreio")
confere "$(tem '/t.js&quot; defer&gt;&lt;/script&gt;' "$r")" "aba Rastreio mostra o código do t.js"
confere "$(tem 'utm_source=MetaAds&amp;utm_campaign={{campaign.name}}|{{campaign.id}}' "$r")" "aba Rastreio mostra os parâmetros da Meta"
confere "$(tem 'utm_campaign=GoogleAds|{campaignid}' "$r")" "aba Rastreio mostra os parâmetros do Google"
r=$(curl -s -b "$JAR" "$URL/integracoes.php?aba=xyz")
confere "$(tem '<a href="integracoes.php?aba=anuncios" class="atual"' "$r")" "aba desconhecida volta para Anúncios"

echo "Gestor de anúncios"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo")
confere "$(tem 'id="sync" data-sync="1"' "$r")" "gestor pede a busca na Meta em segundo plano"
curl -s -o /dev/null -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "volta=./?aba=gestor&periodo=tudo" "$URL/sincronizar.php"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo")
confere "$(tem 'gasto da Meta atualizado em' "$r")" "botão Atualizar busca o gasto na Meta"
confere "$(tem '<strong>TL 1</strong>' "$r")" "campanha aparece com o nome da Meta"
tab=${r#*'<div class="tabela gestor tcard-corpo">'}
linha=$(grep -o '<strong>TL 1</strong>.*</tr>' < <(printf '%s\n' "$tab") | head -1 | sed 's#</tr>.*##')
confere "$(tem 'R$ 40,00<br><span class="suave">Diário' "$linha")" "orçamento diário da campanha"
confere "$(tem '<td>R$ 50,00</td><td>2</td><td>R$ 135,00</td>' "$linha")" "gasto, 2 vendas (bump fora) e faturamento líquido com bump"
confere "$(tem 'positivo">R$ 78,92' "$linha")" "lucro desconta gasto e imposto de 12,15% (igual à UTMify)"
confere "$(tem '<span class="positivo">R$ 25,00</span></td><td><span class="positivo">2,58</span></td><td>R$ 16,67</td><td>3</td><td>R$ 0,83</td><td>1,50%</td><td><span class="positivo">61,2%</span>' "$linha")" "CPA (verde até 60% do ticket), ROI (UTMify: (fat − imposto) ÷ gasto, verde de 2 para cima), CPI, IC, CPC, CTR e margem"
confere "$(tem 'aria-checked="true"[^<]*><span></span></button></form></td><td class="quebra nome"><a class="abre" href="./?aba=gestor&amp;periodo=tudo&amp;nivel=conjuntos&amp;campanha=120120"' "$r")" "campanha ativa na Meta, com o nome abrindo os conjuntos dela"
confere "$(tem 'negativo">R$ -11,22' "$r")" "campanha pausada com gasto e sem venda aparece no prejuízo"
confere "$(tem '1 venda(s) fora de anúncio' "$r")" "venda orgânica conta como fora de anúncio"
confere "$(tem 'data-dica="Vendas aprovadas sem o ID de uma campanha da Meta (a UTMify chama de &quot;não trackeadas&quot;): 1 orgânico' "$r")" "(i) do aviso diz o motivo de cada uma"
confere "$(tem 'data-dica="Faturamento − gasto − imposto da Meta (12,15%).' "$r")" "coluna Lucro tem o (i) com a conta"
confere "$(grep -q 'name="dominio"' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "no gestor o topo só tem o período"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo&nivel=conjuntos")
confere "$(tem '<strong>conjunto 5</strong></a><span class="linha-acoes"><a class="analise"[^>]*><svg.*</details></span><br><span class="suave">TL 1</span>' "$r")" "conjunto mostra a campanha dele"
confere "$(tem 'class="analise" href="./?aba=campanha&amp;nivel=conjunto&amp;id=111111&amp;periodo=tudo"' "$r")" "conjunto tem o botão da análise diária (público)"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo&nivel=anuncios")
confere "$(tem '<strong>cv 05</strong><br><span class="suave">conjunto 5</span></div><span class="linha-acoes"><a class="analise"[^>]*><svg.*</details></span></div></td><td><span class="suave">—</span></td><td>R$ 50,00</td><td>2</td><td>R$ 135,00</td>' "$r")" "anúncio com as vendas que têm o ID dele (a API completou a do webhook)"
confere "$(tem 'class="analise" href="./?aba=campanha&amp;nivel=anuncio&amp;id=222222&amp;periodo=tudo"' "$r")" "anúncio tem o botão da análise diária (criativo)"
confere "$(tem '<td class="quebra nome"><div class="nome-mini"><span class="criativo-mini vazio" role="img" aria-label="[^"]*">.*<div class="nome-txt"><strong>cv 05</strong>' "$r")" "anúncio sem a imagem do criativo mostra o quadrado neutro à esquerda do nome"
confere "$(tem '<a class="analise"[^>]*><svg[^<]*<[^>]*>.*</a><button type="button" class="ver-anuncio" data-ver-anuncio data-anuncio="{&quot;id&quot;:&quot;222222&quot;' "$r")" "anúncio tem o olho Ver o anúncio entre o gráfico e o ..."
confere "$(tem '<dialog class="anuncio-pop" id="anuncio-pop" aria-labelledby="ap-nome">' "$r")" "nível Anúncios tem o popup do anúncio (um só, embaixo da tabela)"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo&nivel=anuncios&cols[]=gasto&cols[]=hook&cols[]=hold&cols[]=ret25&cols[]=ret100")
confere "$(tem '<td>R$ 50,00</td><td>25,0%</td><td>25,0%</td><td>60,0%</td><td>15,0%</td>' "$r")" "colunas do vídeo no gestor: hook rate (3 s ÷ impressões), hold rate (ThruPlay ÷ 3 s) e retenção (÷ play)"
confere "$(tem '<td>R$ 10,00</td><td>N/A</td><td>N/A</td><td>N/A</td><td>N/A</td>' "$r")" "anúncio sem vídeo fica N/A, não 0%"
confere "$(grep -q 'data-coluna="alcance"' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "alcance e frequência só na análise diária (no período, o alcance não soma)"
curl -s -o /dev/null -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo&cols[]=orcamento&cols[]=gasto&cols[]=vendas&cols[]=fat&cols[]=lucro&cols[]=cpa&cols[]=roi"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo&nivel=contas")
confere "$(tem '<strong>PRODUTO EXEMPLO</strong>' "$r")" "nível conta com o nome da conta de anúncios"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo&st=pausados")
confere "$(tem '<strong>FREE</strong>' "$r")" "filtro de pausados mostra a FREE"
confere "$(grep -q '<strong>TL 1</strong>' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "filtro de pausados esconde a TL 1"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo&q=free")
confere "$(grep -q '<strong>TL 1</strong>' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "busca por nome filtra as campanhas"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo&nivel=conjuntos&campanha=555555")
confere "$(tem '<strong>conjunto free</strong>' "$r")" "abrir a campanha mostra só os conjuntos dela"
confere "$(grep -q '<strong>conjunto 5</strong>' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "conjuntos de outra campanha ficam de fora"
confere "$(tem 'Todas as campanhas</a> <span class="suave">›</span> <a' "$r")" "caminho aberto: Todas as campanhas › FREE"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo&nivel=anuncios&campanha=120120&conjunto=111111")
confere "$(tem '<strong>cv 05</strong>' "$r")" "abrir o conjunto mostra só os anúncios dele"
confere "$(grep -q '<strong>cv free</strong>' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "anúncios de outro conjunto ficam de fora"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo")
tab=${r#*'<div class="tabela gestor tcard-corpo">'}
confere "$([ "$(grep -o '<strong>\(TL 1\|FREE\)</strong>' < <(printf '%s\n' "$tab") | head -1)" = '<strong>TL 1</strong>' ]; echo $?)" "ordem padrão: maior gasto primeiro"
confere "$(tem '>Gasto ↓</a>' "$r")" "coluna ordenada marcada com a seta"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo&ordem=gasto&dir=asc")
tab=${r#*'<div class="tabela gestor tcard-corpo">'}
confere "$([ "$(grep -o '<strong>\(TL 1\|FREE\)</strong>' < <(printf '%s\n' "$tab") | head -1)" = '<strong>FREE</strong>' ]; echo $?)" "clicar no título inverte a ordem"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=7d")
confere "$(tem 'Sem setas de comparação: não há dados para o período anterior' "$r")" "com 7 dias, o gestor compara com os 7 dias anteriores (sem dados antes: avisa, sem setas)"
confere "$(grep -q 'de 0</small>\|class="delta novo"' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "sem dados no período anterior, nada de \"de 0\" nem \"novo\" nas células"
confere "$(tem '<select name="comparar"><option value="anterior" selected>Período anterior</option>' "$r")" "no alto do gestor, escolher com o que comparar"
confere "$(tem 'Comparar <span class="nw">com&nbsp;<span class="info"' "$r")" "Comparar com tem o (i) explicando as setas"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=7d&comparar=semana")
confere "$(tem 'não há dados para os mesmos dias da semana passada' "$r")" "comparar com a semana passada"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=7d")
confere "$(tem '<option value="semana" selected>' "$r")" "a comparação escolhida fica lembrada"
curl -s -o /dev/null -b "$JAR" "$URL/index.php?aba=gestor&periodo=7d&comparar=anterior"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=hoje")
confere "$(tem 'Sem comparação' "$(sem_tags "$r")")" "hoje não compara (o dia ainda não terminou)"
# Ranking (painel de bolsa): da melhor para a pior, embaixo da tabela (pedido da reunião de 30/09)
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo")
rk=${r#*'<div class="tabela gestor tcard-corpo">'}
rk=${rk#*'</table>'}
confere "$(tem 'Ranking das campanhas' "$(sem_tags "$rk")")" "ranking das campanhas embaixo da tabela"
cima=${r%%'<div class="tabela gestor tcard-corpo">'*}
confere "$(grep -q 'Ranking das campanhas' < <(sem_tags "$cima"); [ $? -ne 0 ]; echo $?)" "ranking não fica mais em cima da tabela"
confere "$([ "$(grep -o '<ol class="ranking">.*' < <(printf '%s\n' "$rk") | grep -o '<strong>[^<]*</strong>' | head -1)" = '<strong>TL 1</strong>' ]; echo $?)" "ranking por lucro: TL 1 (lucro) na frente da FREE (prejuízo)"
confere "$(tem 'rk-pos">1º' "$rk")" "ranking com a posição"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo&rank=cpa")
confere "$(tem 'class="atual">CPA</a>' "$r")" "critério do ranking escolhido (CPA)"
curl -s -o /dev/null -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo&rank=lucro"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=vendas&periodo=tudo")
confere "$(tem '<span>Anúncio compartilhado</span>' "$r")" "etiqueta com {{placement}} vira anúncio compartilhado"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=vendas&periodo=tudo&filtro=fora")
confere "$(tem 'data-tabela="vendas-fora" data-por-pagina="25">.*data-tabela-conta>1</span>' "$r")" "link do aviso lista só as vendas fora de anúncio"
confere "$(tem 'Venda orgânica (WhatsApp): não veio de anúncio' "$r")" "cada venda fora de anúncio mostra o motivo"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo&cols[]=gasto&cols[]=cpm&cols[]=impressoes")
confere "$(tem '>CPM</a>' "$r")" "escolher colunas mostra a coluna pedida"
tab=${r#*'<div class="tabela gestor tcard-corpo">'}
tab=${tab%%'</table>'*}
confere "$(grep -q '>Lucro</a>' < <(printf '%s\n' "$tab"); [ $? -ne 0 ]; echo $?)" "escolher colunas esconde as outras"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo")
confere "$(tem '>CPM</a>' "$r")" "escolha de colunas fica salva"
confere "$(tem '<td>R$ 50,00</td><td>R$ 12,50</td><td>4.000</td>' "$r")" "colunas na ordem escolhida (gasto, CPM, impressões), com CPM e impressões calculados"
confere "$(tem 'Personalize as colunas' "$r")" "seletor de colunas como o da UTMify"
confere "$(tem '<li draggable="true" data-coluna="gasto">.*<li draggable="true" data-coluna="cpm">.*<li draggable="true" data-coluna="impressoes">' "$(tr -d '\n' < <(printf '%s\n' "$r"))")" "lista da direita na ordem da tabela"
confere "$(tem '<th data-col="cpm">' "$r")" "títulos com a coluna marcada para mudar a largura"
confere "$(grep -q 'data-col="marca"\|data-col="st"' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "caixa de marcar e status com largura fixa (sem arrastar)"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo&cols=padrao")
confere "$(tem '>Lucro</a>' "$r")" "voltar ao padrão traz as colunas de sempre"
curl -s -o /dev/null -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo&cols[]=orcamento&cols[]=gasto&cols[]=vendas&cols[]=fat&cols[]=lucro&cols[]=cpa&cols[]=roi"

echo "Gestor: ligar, pausar e selecionar"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo")
confere "$(tem 'Campanhas<span class="info"[^>]*data-dica="Cada campanha' "$r")" "níveis do gestor com o (i)"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo")
confere "$(tem 'class="chave ligada" role="switch" aria-checked="true" aria-label="Pausar" title="O token da API Meta só lê' "$r")" "token só de leitura: chave aparece, sem clique"
confere "$(tem 'Ativar, desativar e mudar o orçamento por aqui pedem um token da API Meta com ads_management' "$r")" "token só de leitura: o menu Ações explica por que não ativa nem pausa"
status() { curl -s -o /dev/null -b "$JAR" --data-urlencode "csrf=$1" --data-urlencode "id=$2" --data-urlencode "status=$3" --data-urlencode "volta=./?aba=gestor&periodo=tudo" "$URL/meta-status.php"; curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo"; }
r=$(status "$csrf" 120120 PAUSED)
confere "$(tem 'O token da API Meta só lê' "$(sem_tags "$r")")" "sem ads_management, a Meta nem é chamada"
meta "$csrf" "TokenGerencia00000000000000000000000000000000" 587364236934346 >/dev/null
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo")
confere "$(tem 'class="chave ligada" role="switch" aria-checked="true" aria-label="Pausar" title="Ligado na Meta. Clique para pausar."' "$r")" "token que edita: chave clicável"
confere "$(tem 'data-confirma="Pausar a campanha &quot;TL 1&quot; na Meta?"' "$r")" "pausar pede confirmação na tela"
r=$(status "" 120120 PAUSED)
confere "$(tem 'Sessão expirada' "$r")" "sem o token do formulário não muda nada"
r=$(status "$csrf" 999999 PAUSED)
confere "$(tem 'Não encontrei esse item' "$(sem_tags "$r")")" "item que não é da conta é recusado"
r=$(status "$csrf" 120120 DELETED)
confere "$(tem 'Não encontrei esse item' "$(sem_tags "$r")")" "só ligar ou pausar (nada de apagar)"
r=$(status "$csrf" 120120 PAUSED)
confere "$(tem 'A campanha &quot;TL 1&quot; foi pausada na Meta.' "$r")" "pausar a campanha na Meta"
confere "$(tem 'class="chave" role="switch" aria-checked="false" aria-label="Ligar"' "$r")" "chave da campanha fica desligada"
confere "$(tem 'Alterações feitas pelo painel' "$(sem_tags "$r")")" "histórico das alterações"
confere "$(tem 'A campanha.*TL 1.*ligado → pausado.*Feito' "$(sem_tags "$r" | tr -d '\n')")" "histórico diz quem, o quê, de/para e o resultado"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo&nivel=conjuntos&campanha=120120")
confere "$(tem 'title="CAMPAIGN_PAUSED">Pausado</span>' "$r")" "conjunto da campanha pausada fica pausado pela campanha"
r=$(status "$csrf" 120120 ACTIVE)
confere "$(tem 'A campanha &quot;TL 1&quot; foi ligada na Meta.' "$r")" "ligar de novo"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo&nivel=conjuntos&campanha=120120")
confere "$(grep -q 'title="CAMPAIGN_PAUSED"' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "conjunto volta com a campanha"
# Gestor no padrão da UTMify (pedido de 06/10): barra numa linha só, Ações das marcadas, foco
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo")
confere "$(tem '<header class="tcard-cab gestor-cab"><form class="gestor-filtros"' "$r")" "barra do gestor numa linha só, em cima da tabela"
confere "$(tem 'placeholder="Nome da campanha"' "$r")" "busca com o nome do nível (Nome da campanha)"
confere "$(tem '<span>Status da campanha</span>' "$r")" "status com o nome do nível"
confere "$(tem 'class="atual"><svg class="ico"' "$r")" "níveis do gestor com ícone"
confere "$(grep -q 'class="gestor-sel"' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "sem a linha de marcados embaixo da barra"
confere "$(tem 'data-gerenciador="https://adsmanager.facebook.com/adsmanager/manage/campaigns?act=587364236934346" data-gerenciador-campo="selected_campaign_ids"' "$r")" "Ações: abrir as marcadas no Gerenciador da Meta"
confere "$(tem 'href="https://adsmanager.facebook.com/adsmanager/manage/campaigns?act=587364236934346&amp;selected_campaign_ids=120120" target="_blank" rel="noopener"' "$r")" "o ... da linha abre a campanha no Gerenciador"
confere "$(tem '<button type="submit" form="form-sel" name="nivel" value="conjuntos" data-precisa-sel>' "$r")" "Ações: ver os conjuntos das marcadas"
confere "$(tem 'data-massa="Pausar"' "$r")" "Ações: desativar as marcadas"
confere "$(tem 'name="acao" value="mudar_varios"' "$r")" "Ações: alterar o orçamento das marcadas"
confere "$(tem 'data-foco aria-pressed="false"' "$r")" "botão do modo foco"
confere "$(tem 'data-tabela="gestor-campanhas" data-por-pagina="25"' "$r")" "linhas por página no gestor, com rolagem por dentro"
confere "$(tem '<tfoot><tr class="total">' "$r")" "total fixo embaixo da tabela"
confere "$(tem '<tr data-id="120120">' "$r")" "linha com o ID (fixar no topo)"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo&nivel=conjuntos")
confere "$(tem 'manage/adsets?act=587364236934346&amp;selected_adset_ids=111111' "$r")" "conjunto abre no Gerenciador na tela de conjuntos"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=7d")
confere "$(tem 'data-grafico hidden data-serie="{&quot;dias&quot;:' "$r")" "gráfico comparativo com a série dia a dia (7 dias)"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo")
confere "$(grep -q 'data-serie=' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "em Tudo, sem série (o gráfico pede um período de 2 a 92 dias)"
massa() { curl -s -o /dev/null -b "$JAR" --data-urlencode "csrf=$1" --data-urlencode "status=$2" "${@:3}" --data-urlencode "volta=./?aba=gestor&periodo=tudo" "$URL/meta-status.php"; curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo"; }
r=$(massa "$csrf" PAUSED --data-urlencode "ids[]=120120" --data-urlencode "ids[]=222222")
confere "$(tem 'Pausados na Meta: 2 de 2.' "$r")" "desativar as marcadas de uma vez"
confere "$(tem 'class="chave" role="switch" aria-checked="false" aria-label="Ligar"' "$r")" "campanha marcada fica desligada"
r=$(massa "$csrf" ACTIVE --data-urlencode "ids[]=120120" --data-urlencode "ids[]=222222" --data-urlencode "ids[]=999999")
confere "$(tem 'Ligados na Meta: 2 de 3. Não encontrei esse item' "$(sem_tags "$r")")" "ativar as marcadas: conta as feitas e diz o que não deu"
confere "$(tem 'class="chave ligada" role="switch" aria-checked="true" aria-label="Pausar" title="Ligado na Meta' "$r")" "campanha volta a ficar ligada"
r=$(massa "$csrf" PAUSED --data-urlencode "ids[]=abc")
confere "$(tem 'Marque ao menos uma na tabela.' "$r")" "sem marcadas válidas não muda nada"
muitos=()
for i in $(seq 100 125); do muitos+=(--data-urlencode "ids[]=${i}0000"); done
r=$(massa "$csrf" PAUSED "${muitos[@]}")
confere "$(tem 'Marque até 25 de uma vez.' "$r")" "no máximo 25 de uma vez"
r=$(massa "" PAUSED --data-urlencode "ids[]=120120")
confere "$(tem 'Sessão expirada' "$r")" "desativar as marcadas sem o token do formulário é recusado"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo&campanhas[]=555555")
confere "$(tem 'name="campanhas\[\]" value="555555" data-sel checked' "$r")" "campanha marcada continua marcada"
confere "$(tem 'href="./?aba=gestor&amp;periodo=tudo&amp;nivel=conjuntos&amp;campanhas%5B0%5D=555555"' "$r")" "aba Conjuntos leva a seleção"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo&nivel=conjuntos&campanhas[]=555555")
confere "$(tem '<strong>conjunto free</strong>' "$r")" "conjuntos só das campanhas marcadas"
confere "$(grep -q '<strong>conjunto 5</strong>' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "conjunto de campanha não marcada fica de fora"
confere "$(tem 'Mostrando só 1 campanha(s) marcada(s): FREE' "$(sem_tags "$r")")" "tela diz qual seleção está filtrando"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo&nivel=anuncios&campanhas[]=120120")
confere "$(tem '<strong>cv 05</strong>' "$r")" "anúncios só das campanhas marcadas"
confere "$(grep -q '<strong>cv free</strong>' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "anúncio de campanha não marcada fica de fora"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo&nivel=anuncios&conjuntos[]=444444")
confere "$(tem '<strong>cv free</strong>' "$r")" "anúncios só dos conjuntos marcados"

echo "Orçamento pelo painel (mudar agora e programar)"
# shellcheck disable=SC2086
HOJE=$("$PHP" $PHP_FLAGS -r 'date_default_timezone_set("America/Sao_Paulo"); echo date("Y-m-d");')
# shellcheck disable=SC2086
AMANHA=$("$PHP" $PHP_FLAGS -r 'date_default_timezone_set("America/Sao_Paulo"); echo date("Y-m-d", strtotime("+1 day"));')
# shellcheck disable=SC2086
HM=$("$PHP" $PHP_FLAGS -r 'date_default_timezone_set("America/Sao_Paulo"); echo date("H:i");')
orc() { curl -s -o /dev/null -b "$JAR" --data-urlencode "csrf=$1" --data-urlencode "acao=$2" "${@:3}" --data-urlencode "volta=./?aba=campanha&id=120120&periodo=tudo" "$URL/meta-orcamento.php"; curl -s -b "$JAR" "$URL/index.php?aba=campanha&id=120120&periodo=tudo"; }
meta "$csrf" "$LEITURA" 587364236934346 >/dev/null
r=$(orc "$csrf" mudar --data-urlencode "objeto=120120" --data-urlencode "valor=48,00")
confere "$(tem 'O token da API Meta só lê. Para mudar o orçamento pelo painel' "$r")" "token só de leitura: o orçamento não muda"
confere "$(grep -q 'class="orc-inline"' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "token só de leitura: sem o lápis do orçamento no cabeçalho"
confere "$(tem 'class="campanha-orc" tabindex="0" data-dica="Para mudar o orçamento por aqui, o token da API Meta precisa de ads_management' "$r")" "token só de leitura: o orçamento aparece, com a dica do porquê"
confere "$(tem '<button type="submit" disabled>Programar</button>' "$r")" "token só de leitura: o programar aparece desligado"
meta "$csrf" "TokenGerencia00000000000000000000000000000000" 587364236934346 >/dev/null
r=$(orc "" mudar --data-urlencode "objeto=120120" --data-urlencode "valor=48,00")
confere "$(tem 'Sessão expirada' "$r")" "mudar orçamento sem o token do formulário é recusado"
r=$(orc "$csrf" mudar --data-urlencode "objeto=120120" --data-urlencode "valor=48,00")
confere "$(tem 'Orçamento de &quot;TL 1&quot; mudou de R$ 40,00 para R$ 48,00 por dia na Meta.' "$r")" "mudar o orçamento da campanha na Meta, na hora"
confere "$(tem 'data-atual="4800"' "$r")" "o orçamento novo já aparece no painel"
confere "$(tem 'data-orcamento' "$r")" "mudar o orçamento pede confirmação na tela (com a variação e o aviso de 20%)"
confere "$(tem '<details class="orc-inline"><summary class="campanha-orc"[^>]*><b>R\$ 48,00</b> <small>por dia</small><svg' "$r")" "orçamento no cabeçalho, na linha do nome, com o lápis"
confere "$(tem 'class="orc-inline-form" data-orcamento>.*name="objeto" value="120120" data-atual="4800">.*name="valor"[^>]*value="48,00"' "$r")" "o lápis abre o campo na linha, com o valor de agora"
confere "$(grep -q '<h3>Mudar agora</h3>' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "sem o \"Mudar agora\" embaixo (fica o lápis)"
confere "$(tem '<details class="orc-novo"><summary>.*Nova programação</span></summary>' "$r")" "programar abre num botão, embaixo"
orcm() { curl -s -o /dev/null -b "$JAR" --data-urlencode "csrf=$1" --data-urlencode "acao=mudar_varios" "${@:2}" --data-urlencode "volta=./?aba=gestor&periodo=tudo" "$URL/meta-orcamento.php"; curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo"; }
r=$(orcm "$csrf" --data-urlencode "ids[]=120120" --data-urlencode "ids[]=222222" --data-urlencode "modo=pct" --data-urlencode "valor=10")
confere "$(tem 'Orçamento mudado na Meta: 1 de 1. 1 sem orçamento diário próprio ficaram como estavam.' "$r")" "orçamento das marcadas em %: +10% (o anúncio, sem orçamento próprio, fica como está)"
confere "$(tem 'R$ 52,80<br><span class="suave">Diário' "$r")" "R$ 48,00 + 10% = R$ 52,80"
r=$(orcm "$csrf" --data-urlencode "ids[]=120120" --data-urlencode "modo=valor" --data-urlencode "valor=48,00")
confere "$(tem 'R$ 48,00<br><span class="suave">Diário' "$r")" "orçamento das marcadas pelo valor"
r=$(orcm "$csrf" --data-urlencode "ids[]=222222" --data-urlencode "modo=valor" --data-urlencode "valor=48,00")
confere "$(tem 'Nenhuma das marcadas tem orçamento diário próprio' "$r")" "só anúncio marcado: nada a mudar"
r=$(orcm "$csrf" --data-urlencode "ids[]=120120" --data-urlencode "modo=pct" --data-urlencode "valor=-95")
confere "$(tem 'Confira o percentual' "$r")" "percentual fora do razoável é recusado"
r=$(orc "$csrf" mudar --data-urlencode "objeto=120120" --data-urlencode "valor=500")
confere "$(tem 'o teto de R$ 300,00 por dia' "$r")" "acima do teto (R$ 300,00 por dia) é recusado"
r=$(orc "$csrf" mudar --data-urlencode "objeto=999999" --data-urlencode "valor=50")
confere "$(tem 'Não encontrei essa campanha ou conjunto' "$r")" "campanha que não é da conta não muda"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo")
confere "$(tem 'orçamento R$ 40,00 → R$ 48,00' "$(sem_tags "$r")")" "histórico do gestor mostra a mudança de orçamento em reais"
r=$(orc "$csrf" programar --data-urlencode "objeto=120120" --data-urlencode "tipo=diaria" --data-urlencode "hora=08:00" --data-urlencode "valor=55")
confere "$(tem 'Marque pelo menos um dia da semana' "$r")" "programação que repete precisa de um dia da semana"
r=$(orc "$csrf" programar --data-urlencode "objeto=120120" --data-urlencode "tipo=unica" --data-urlencode "data=2020-01-01" --data-urlencode "hora=08:00" --data-urlencode "valor=55")
confere "$(tem 'Essa data e hora já passou' "$r")" "programação para o passado é recusada"
dias=(); for d in 1 2 3 4 5 6 7; do dias+=(--data-urlencode "dias[]=$d"); done
r=$(orc "$csrf" programar --data-urlencode "objeto=120120" --data-urlencode "tipo=diaria" --data-urlencode "hora=$HM" "${dias[@]}" --data-urlencode "valor=55")
confere "$(tem "Programado: todo dia às $HM, R\$ 55,00 em &quot;TL 1&quot;." "$r")" "programar o orçamento todo dia num horário"
confere "$(tem 'ainda não rodou' "$r")" "programação aparece na lista, ainda sem rodar"
# shellcheck disable=SC2086
saida=$(cd "$RAIZ" && "$PHP" $PHP_FLAGS cron.php --hora=3 "--agora=$HOJE $HM")
confere "$(tem 'orcamento: 1' "$saida")" "tarefa agendada aplica a programação no horário ($saida)"
# shellcheck disable=SC2086
saida=$(cd "$RAIZ" && "$PHP" $PHP_FLAGS cron.php --hora=3 "--agora=$HOJE $HM")
confere "$(tem 'orcamento: 0' "$saida")" "programação que repete roda uma vez por dia"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=campanha&id=120120&periodo=tudo")
confere "$(tem 'programação (kenio)' "$r")" "mudança da programação fica no histórico com quem programou"
confere "$(tem 'R$ 48,00 → R$ 55,00' "$r")" "programação levou o orçamento de R$ 48,00 para R$ 55,00"
ids=$(grep -o 'name="acao" value="apagar"><input type="hidden" name="id" value="[0-9]*"' < <(printf '%s\n' "$r") | grep -o '[0-9]*"$' | tr -d '"')
for i in $ids; do orc "$csrf" apagar --data-urlencode "id=$i" >/dev/null; done
r=$(curl -s -b "$JAR" "$URL/index.php?aba=campanha&id=120120&periodo=tudo")
confere "$(tem 'Nenhuma programação' "$r")" "apagar a programação"
r=$(orc "$csrf" programar --data-urlencode "objeto=120120" --data-urlencode "tipo=diaria" --data-urlencode "hora=00:00" "${dias[@]}" --data-urlencode "valor=60")
# shellcheck disable=SC2086
saida=$(cd "$RAIZ" && "$PHP" $PHP_FLAGS cron.php --hora=3 "--agora=$AMANHA 00:45")
confere "$(tem 'orcamento: 0' "$saida")" "tarefa parada: mais de 30 minutos depois do horário, não muda fora de hora"
ids=$(grep -o 'name="acao" value="apagar"><input type="hidden" name="id" value="[0-9]*"' < <(printf '%s\n' "$r") | grep -o '[0-9]*"$' | tr -d '"')
for i in $ids; do orc "$csrf" apagar --data-urlencode "id=$i" >/dev/null; done
r=$(orc "$csrf" programar --data-urlencode "objeto=120120" --data-urlencode "tipo=unica" --data-urlencode "data=$AMANHA" --data-urlencode "hora=09:00" --data-urlencode "valor=40")
confere "$(tem 'Programado: em [0-9/]* às 09:00, R\$ 40,00' "$r")" "programar uma vez, numa data e hora"
# shellcheck disable=SC2086
saida=$(cd "$RAIZ" && "$PHP" $PHP_FLAGS cron.php --hora=3 "--agora=$AMANHA 09:02")
confere "$(tem 'orcamento: 1' "$saida")" "programação de uma vez roda na data e hora ($saida)"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=campanha&id=120120&periodo=tudo")
confere "$(tem 'encerrada' "$r")" "programação de uma vez fica encerrada depois de rodar"
ids=$(grep -o 'name="acao" value="apagar"><input type="hidden" name="id" value="[0-9]*"' < <(printf '%s\n' "$r") | grep -o '[0-9]*"$' | tr -d '"')
for i in $ids; do orc "$csrf" apagar --data-urlencode "id=$i" >/dev/null; done
r=$(curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=teto" --data-urlencode "teto=600,00" "$URL/configuracoes.php")
confere "$(tem 'Teto do orçamento salvo: R$ 600,00 por dia.' "$r")" "teto do orçamento muda em Configurações"
r=$(orc "$csrf" mudar --data-urlencode "objeto=120120" --data-urlencode "valor=500")
confere "$(tem 'mudou de R$ 40,00 para R$ 500,00' "$r")" "com o teto maior, o valor passa"
curl -s -o /dev/null -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=teto" --data-urlencode "teto=300" "$URL/configuracoes.php"
# A tarefa agendada rodou aqui so para o teste: as Configuracoes, mais adiante, conferem o aviso de tarefa parada
# shellcheck disable=SC2086
(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r 'require "lib/util.php"; definir_ajuste("cron_ultimo", null);')
meta "$csrf" "$LEITURA" 587364236934346 >/dev/null

echo "Filtros do topo, análise diária e Financeiro"
# shellcheck disable=SC2086
HOJE=$("$PHP" $PHP_FLAGS -r 'date_default_timezone_set("America/Sao_Paulo"); echo date("Y-m-d");')
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=mes")
confere "$(tem '<option value="mes" selected>Este mês</option>' "$r")" "período Este mês no topo"
confere "$(tem '<option value="mes_passado">Mês passado</option>' "$r")" "período Mês passado no topo"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=personalizado&de=$HOJE&ate=$HOJE")
confere "$(tem '<option value="personalizado" selected>' "$r")" "de uma data a outra: o período personalizado fica escolhido"
confere "$(tem "name=\"de\" value=\"$HOJE\"" "$r")" "as datas do período personalizado voltam preenchidas"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=geral")
confere "$(tem '<option value="personalizado" selected>' "$r")" "período personalizado fica lembrado ao trocar de aba"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=2026-13-40_2026-01-01")
confere "$(tem '<option value="7d" selected>' "$r")" "data inválida no endereço cai nos 7 dias"
P2='produto[]=Produto%20Exemplo%202.0'
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo&$P2")
tab=${r#*'<div class="tabela gestor tcard-corpo">'}
linha=$(grep -o '<strong>TL 1</strong>.*</tr>' < <(printf '%s\n' "$tab") | head -1 | sed 's#</tr>.*##')
confere "$(tem '<td>R$ 50,00</td><td>2</td><td>R$ 110,00</td>' "$linha")" "filtro de produto: só o Drive 2.0, sem o order bump no faturamento"
confere "$(tem '<span class="positivo">2,08</span>' "$linha")" "ROI só do produto principal (como o Allan filtra na UTMify)"
confere "$(tem 'title="Tudo · Produto Exemplo 2.0"' "$r")" "lista de produtos mostra o escolhido (o resumo do botão fica no title e no aria-label)"
# Barra de topo de uma linha: etiquetas dos filtros ativos dentro da barra, antes do botão curto "Filtros"
confere "$(tem 'title="Tirar este filtro">Produto Exemplo 2.0<span' "$r")" "barra de uma linha: o produto escolhido vira etiqueta com x"
confere "$(tem 'class="cas-topo-acao"><div class="cas-filtro-chips"' "$r")" "barra de uma linha: as etiquetas ficam dentro da barra de topo, antes do botão"
confere "$(tem 'class="cas-filtro-resumo">Filtros</span>' "$r")" "barra de uma linha: o botão só diz Filtros (e o contador)"
confere "$([ "$(printf '%s\n' "$r" | grep -o 'class="cas-filtro-chips"' | wc -l)" -eq 1 ]; echo $?)" "barra de uma linha: não sobra uma segunda faixa de etiquetas abaixo da barra"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=geral&periodo=tudo")
confere "$(tem 'Faturamento líquidoR$ 110,00' "$(sem_tags "$r")")" "produto escolhido fica lembrado e vale no Resumo"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo&$P2&produto[]=Memorial%20Descritivo")
confere "$(tem 'title="Tudo · 2 produtos"' "$r")" "dá para marcar mais de um produto"
confere "$(tem '<td>R$ 50,00</td><td>2</td><td>R$ 135,00</td>' "$r")" "com o order bump marcado, ele volta ao faturamento"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo&produto[]=")
confere "$(tem 'title="Tudo · Todos os produtos"' "$r")" "desmarcar todos volta a contar tudo"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo&cols[]=fat_bruto&cols[]=taxas&cols[]=fat")
confere "$(tem '<td>R$ 156,39</td><td>R$ 21,39</td><td>R$ 135,00</td>' "$r")" "colunas de faturamento bruto e taxas da Kiwify"
curl -s -o /dev/null -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo&cols[]=orcamento&cols[]=gasto&cols[]=vendas&cols[]=fat&cols[]=lucro&cols[]=cpa&cols[]=roi"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo")
confere "$(tem 'class="analise" href="./?aba=campanha&amp;id=120120&amp;periodo=tudo"' "$r")" "campanha tem o botão de análise diária"
confere "$(tem '<span class="negativo">-0,12</span>' "$r")" "ROI abaixo de 1 em vermelho (FREE, sem venda)"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=campanha&id=120120&periodo=tudo")
confere "$(tem '<h2>TL 1</h2>' "$r")" "análise diária abre com o nome da campanha"
confere "$(tem 'Período <span class="suave">(1 dia)</span>' "$r")" "análise diária: total do período em cima"
confere "$(tem 'class="ao-vivo"' "$r")" "análise diária: hoje aparece ao vivo"
confere "$(tem '<td data-v="5000">R$ 50,00</td><td data-v="2">2</td><td data-v="13500">R$ 135,00</td>' "$r")" "análise diária: gasto, vendas e faturamento do dia (com o número para ordenar)"
confere "$(tem "<td class=\"nome dia\" data-v=\"$HOJE\">" "$r")" "análise diária: a data do dia para ordenar"
confere "$(tem '<table data-ordenar="dias-campaign"><thead><tr><th class="nome dia" data-col="dia" data-tipo="data" data-inicial="asc"><button type="button" class="ordena">Data</button>' "$r")" "análise diária: clicar no título ordena (data, do mais recente ao mais antigo)"
pt=$(printf '%s\n' "$r" | grep -bo 'data-ordenar="dias-campaign"' | head -1 | cut -d: -f1)
pc=$(printf '%s\n' "$r" | grep -bo '<div class="rgrade analise">' | head -1 | cut -d: -f1)
confere "$([ -n "$pt" ] && [ -n "$pc" ] && [ "$pt" -lt "$pc" ]; echo $?)" "análise diária: a tabela vem logo embaixo do cabeçalho, antes dos cartões"
confere "$(tem 'ID <code>120120</code>' "$r")" "análise diária: o ID da campanha no cabeçalho"
confere "$(tem '<input type="hidden" name="aba" value="campanha"><input type="hidden" name="id" value="120120"><input type="hidden" name="periodo" value="tudo"><div class="colunas-cab">' "$r")" "análise diária: botão Colunas no cabeçalho, como no gestor"
confere "$(tem 'class="chip" data-modelo="[^"]*" aria-pressed="true">Campanha</button>' "$r")" "análise diária: modelo Campanha (as 17 colunas da planilha) marcado por padrão"
confere "$(tem '>Conjunto</button><button type="button" class="chip" data-modelo="[^"]*" aria-pressed="false">Criativo</button>' "$r")" "modelos Conjunto e Criativo no seletor de colunas"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=campanha&id=120120&periodo=tudo&cols[]=gasto&cols[]=roi")
confere "$(tem '<th data-col="gasto" data-tipo="num">.*<th data-col="roi" data-tipo="num">' "$r")" "análise diária: escolher as colunas"
confere "$(grep -q '<th data-col="lucro"' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "análise diária: coluna desmarcada sai"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=campanha&id=120120&periodo=tudo")
confere "$(grep -q '<th data-col="lucro"' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "análise diária: a escolha fica guardada"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo")
confere "$(tem 'Catálogo de ofertas e associação de campanhas' "$r")" "Gestor oferece acesso ao catálogo de tickets e associações"
confere "$(tem '>Lucro</a>' "$r")" "a escolha da análise diária não mexe nas colunas do gestor"
confere "$(tem 'class="analise" href="[^"]*" aria-label="Análise diária" data-dica-titulo="Análise diária" data-dica="[^"]*" data-dica-botao><svg' "$r")" "botão da análise diária só com o ícone, e o nome na dica"
confere "$(tem 'data-modelo=' "$r")" "gestor também tem os modelos de colunas"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=campanha&id=120120&periodo=tudo&cols=padrao")
confere "$(tem '<th data-col="lucro" data-tipo="num">' "$r")" "análise diária: voltar ao padrão traz as 17 colunas"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=campanha&id=120120&periodo=tudo")
confere "$(tem 'href="./?aba=gestor[^"]*" class="atual"' "$r")" "análise diária deixa a aba Gestor marcada"
confere "$(tem '<input type="hidden" name="id" value="120120">' "$r")" "trocar o período no topo continua na mesma campanha"
# Analise diaria, em cima: numeros, graficos, leitura da campanha e quem compra (Meta)
confere "$(tem 'Compradores2' "$(sem_tags "$r")")" "análise: compradores da campanha no período"
confere "$(tem 'ROI</span><span class="info"[^>]*><svg[^>]*>.*</svg></span></div><b class="positivo">2,58</b>' "$r")" "análise: ROI da campanha com a cor"
confere "$(tem 'aria-label="Compradores e ROI por dia"' "$r")" "análise: gráfico de compradores e ROI por dia"
confere "$(tem 'class="vela sobe" data-dica-titulo="[a-záé]* [0-9/]*" data-dica="ROI do dia 2,58&#10;Acumulado 2,58 (primeiro dia)&#10;Gasto R\$ 50,00 · 2 vendas&#10;Lucro R\$ 78,92"' "$r")" "análise: gráfico de bolsa com uma vela por dia e o ROI no mouse (dica com título)"
confere "$(tem 'CTR 1,50%: abaixo dos 2% de referência' "$r")" "leitura: CTR abaixo dos 2% (regra do Allan)"
confere "$(tem 'Custo por IC R\$ 16,67: acima dos 10% do ticket (R\$ 6,70)' "$r")" "leitura: custo por IC contra 10% do ticket-base do produto principal"
confere "$(tem 'CPA R\$ 25,00: dentro dos 60% do ticket (R\$ 40,20), cada venda deixa margem.' "$r")" "leitura: CPA contra 60% do ticket-base do produto principal"
confere "$(tem 'CPA</span><span class="info"[^>]*><svg[^>]*>.*</svg></span></div><b class="positivo">R\$ 25,00</b><small>60% do ticket: R\$ 40,20</small>' "$r")" "análise: cartão do CPA verde, com 60% do ticket-base embaixo"
rcpa=$(curl -s -b "$JAR" "$URL/index.php?aba=geral&periodo=tudo")
confere "$(tem 'class="pw-valor cpa-valor"><b class="pw-num[^"]*">R\$ [0-9.,]*</b><small>[^<]*%<span class="cpa-sub-longo"> do ticket</span></small><div class="cpa-regua[^"]*" style="--meta:60%"' "$rcpa")" "Resumo: CPA com a régua de 0 ao ticket (meta em 60%) ao lado do % do ticket"
confere "$(tem '<span class="cpa-trilho"><i class="cpa-cheio" style="width:[0-9.]*%;--trilho:[0-9.]*%"></i></span><span class="cpa-escala"><span>0%</span><span class="cpa-escala-meta">60%</span><span>100%</span>' "$rcpa")" "régua do CPA: a barra enche até o CPA e a escala 0%, meta 60%, 100%"
confere "$(tem 'data-dica-titulo="CPA × ticket" data-dica="CPA: R\$ [0-9.,]* ([0-9]*% do ticket)&#10;Meta: até R\$' "$rcpa")" "régua do CPA com o CPA, a meta e o ticket na dica"
confere "$(tem 'Mulheres <b>2</b>' "$r")" "quem compra: pizza por sexo com as compras da Meta"
confere "$(tem 'Homens <b>1</b>' "$r")" "quem compra: homens"
confere "$(tem '25-34 anos' "$r")" "quem compra: por idade"
echo "Análise diária do conjunto (público) e do anúncio (criativo)"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=campanha&nivel=conjunto&id=111111&periodo=tudo")
confere "$(tem '<h2>conjunto 5</h2>' "$r")" "análise do conjunto abre com o nome dele"
confere "$(tem '<span class="selo neutro">Público</span>' "$r")" "conjunto marcado como público"
confere "$(tem 'Gestor de anúncios</a> <span class="suave">›</span> <a href="./?aba=campanha&amp;id=120120&amp;periodo=tudo">TL 1</a>' "$r")" "trilha leva à análise da campanha do conjunto"
confere "$(tem 'orçamento na campanha' "$r")" "conjunto sem orçamento próprio mostra que o orçamento é o da campanha"
confere "$(tem '<input type="hidden" name="nivel" value="conjunto">' "$r")" "trocar o período no topo continua no mesmo conjunto"
confere "$(tem 'class="chip" data-modelo="[^"]*" aria-pressed="true">Conjunto</button>' "$r")" "conjunto abre com o modelo de colunas Conjunto"
confere "$(tem '<th data-col="alcance" data-tipo="num"><button type="button" class="ordena">Alcance</button>.*<th data-col="frequencia" data-tipo="num"><button type="button" class="ordena">Freq.</button>' "$r")" "colunas de alcance e frequência no conjunto"
confere "$(tem '<td data-v="2500">2.500</td><td data-v="1.6"><span class="">1,60</span></td>' "$r")" "alcance e frequência do dia (impressões ÷ alcance)"
confere "$(tem '<td>2.000</td><td><span class="">2,00</span></td>' "$r")" "linha do período com o alcance do período inteiro, da Meta (não a soma dos dias)"
confere "$(tem 'Alcance</span><span class="info"[^>]*><svg[^>]*>.*</svg></span></div><b class="">2.000</b>' "$r")" "cartão do alcance do período"
confere "$(tem 'Frequência 2,00 (alcance de 2.000 pessoas): o público ainda não cansou.' "$r")" "leitura do público: frequência"
confere "$(tem 'Leitura do conjunto' "$r")" "leitura com o nome do nível"
confere "$(tem 'Mulheres <b>' "$r")" "quem compra do conjunto (Meta)"
confere "$(tem 'Este conjunto não tem orçamento próprio' "$r")" "programar fica na campanha quando o conjunto não tem orçamento"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=campanha&nivel=anuncio&id=222222&periodo=tudo")
confere "$(tem '<h2>cv 05</h2>' "$r")" "análise do anúncio abre com o nome dele"
confere "$(tem '<span class="selo neutro">Criativo</span>' "$r")" "anúncio marcado como criativo"
confere "$(tem '<a href="./?aba=campanha&amp;id=120120&amp;periodo=tudo">TL 1</a> <span class="suave">›</span> <a href="./?aba=campanha&amp;nivel=conjunto&amp;id=111111&amp;periodo=tudo">conjunto 5</a>' "$r")" "trilha com a campanha e o conjunto do anúncio"
confere "$(tem 'class="chip" data-modelo="[^"]*" aria-pressed="true">Criativo</button>' "$r")" "anúncio abre com o modelo de colunas Criativo"
confere "$(tem '<th data-col="hook" data-tipo="num"><button type="button" class="ordena">Hook</button>.*<th data-col="hold" data-tipo="num"><button type="button" class="ordena">Hold</button>' "$r")" "colunas de hook e hold rate no anúncio"
confere "$(grep -q 'data-col="alcance"' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "anúncio sem alcance (só conjunto e campanha)"
confere "$(tem 'Hook rate</span><span class="info"[^>]*><svg[^>]*>.*</svg></span></div><b class="medio">25,0%</b>' "$r")" "cartão do hook rate (laranja abaixo de 30%)"
confere "$(tem 'Hook rate 25,0%: abaixo de 30%, pouca gente para no vídeo' "$r")" "leitura do criativo: gancho fraco abaixo de 30%"
confere "$(tem 'Retenção do vídeo' "$r")" "anúncio mostra a retenção do vídeo no lugar de quem compra"
confere "$(tem 'data-dica-titulo="50%" data-dica="800 pessoas&#10;40,0% de quem deu play"' "$r")" "retenção: 50% do vídeo, com a dica"
confere "$(tem 'ThruPlay: 250 (hold rate 25,0%)' "$r")" "retenção: ThruPlay e hold rate"
confere "$(grep -q 'class="orc-inline"\|id="orcamento"' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "anúncio não tem orçamento"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=campanha&nivel=anuncio&id=987654321&periodo=tudo")
confere "$(tem 'Anúncio não encontrado' "$r")" "anúncio que não é da conta não abre"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=campanha&id=555555&periodo=tudo")
confere "$(tem 'A Meta não registrou compras desta campanha' "$r")" "quem compra: campanha sem compra na Meta avisa em vez de pizza vazia"
confere "$(tem 'class="vela desce"' "$r")" "vela vermelha quando o ROI cai (FREE, sem venda)"
confere "$(tem 'Defina a oferta principal; sem vendas aprovadas ou uma associação, o painel não inventa o ticket.' "$r")" "campanha sem vendas pede para definir oferta, sem estimar um ticket global"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=campanha&id=987654321&periodo=tudo")
confere "$(tem 'Campanha não encontrada' "$r")" "campanha que não é da conta não abre"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=vendas&periodo=tudo")
confere "$(grep -q 'class="canal canal-[a-z]*" title=' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "canal sem dica dupla (title do navegador por cima do (i))"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=geral&periodo=tudo")
confere "$(tem 'Faturamento brutoR$ 223,39' "$(sem_tags "$r")")" "Resumo: faturamento bruto"
confere "$(tem 'Taxas da KiwifyR$ 21,39' "$(sem_tags "$r")")" "Resumo: taxas da Kiwify à parte"
confere "$(tem 'Orgânico <b>1</b>' "$r")" "Resumo: gráfico das vendas fora de anúncio por tipo"
destino=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$JAR" "$URL/index.php?aba=financeiro&periodo=tudo")
confere "$(tem 'financeiro.php?periodo=tudo$' "$destino")" "endereço antigo do Financeiro leva para o módulo ($destino)"
r=$(curl -s -b "$JAR" "$URL/financeiro.php?periodo=tudo")
confere "$(tem 'href="financeiro.php" class="atual" aria-current="page" title="DRE: resultado da empresa (receita, anúncios, despesas e lucro)">' "$r")" "DRE (o antigo Financeiro) na barra lateral, como módulo próprio"
confere "$(tem '<span>DRE</span></a>' "$r")" "barra lateral com a sigla DRE"
confere "$(grep -q 'href="./?aba=financeiro' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "Financeiro fora das abas do UTM"
confere "$(tem '>DRE</a><a href="financeiro.php?aba=fluxo">.*Fluxo de caixa</a><a href="financeiro.php?aba=despesas">.*Despesas</a>' "$r")" "DRE em três abas: DRE, Fluxo de caixa e Despesas"
fluxo() { curl -s -b "$JAR" "$URL/financeiro.php?aba=fluxo&periodo=tudo"; }
confere "$(tem 'EntradasR$ 202,00' "$(sem_tags "$(fluxo)")")" "Fluxo de caixa: entradas (todas as vendas aprovadas, líquido)"
confere "$(tem 'AnúnciosR$ 67,29' "$(sem_tags "$(fluxo)")")" "Fluxo de caixa: anúncios com o imposto da Meta"
confere "$(tem 'Nenhuma despesa cadastrada' "$(curl -s -b "$JAR" "$URL/financeiro.php?aba=despesas&periodo=tudo")")" "Financeiro começa sem despesas"
confere "$(grep -q 'name="produto\[\]"' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "Financeiro é a empresa toda (sem filtro de produto)"
gasto() { curl -s -o /dev/null -b "$JAR" --data-urlencode "csrf=$1" --data-urlencode "acao=$2" "${@:3}" --data-urlencode "volta=financeiro.php?aba=despesas&periodo=tudo" "$URL/gastos.php"; curl -s -b "$JAR" "$URL/financeiro.php?aba=despesas&periodo=tudo"; }
r=$(gasto "" salvar --data-urlencode "descricao=Hospedagem" --data-urlencode "valor=40" --data-urlencode "repete=mensal" --data-urlencode "inicio=$HOJE")
confere "$(tem 'Sessão expirada' "$r")" "despesa sem o token do formulário é recusada"
r=$(gasto "$csrf" salvar --data-urlencode "descricao=Hospedagem" --data-urlencode "valor=abc" --data-urlencode "repete=mensal" --data-urlencode "inicio=$HOJE")
confere "$(tem 'Confira a despesa' "$r")" "valor inválido é recusado"
r=$(gasto "$csrf" salvar --data-urlencode "descricao=Hospedagem" --data-urlencode "categoria=Hospedagem" --data-urlencode "valor=R\$ 40,00" --data-urlencode "repete=mensal" --data-urlencode "inicio=$HOJE")
confere "$(tem 'Despesa cadastrada.' "$r")" "cadastrar despesa que se repete todo mês"
confere "$(tem 'Outras despesasR$ 40,00' "$(sem_tags "$(fluxo)")")" "despesa entra nas saídas do período"
confere "$(tem '<span>ROI geral</span><span class="info".*<b class="pw-num medio">1,88</b>' "$(curl -s -b "$JAR" "$URL/financeiro.php?aba=dre&periodo=tudo")")" "ROI geral com as despesas (entradas ÷ saídas), em laranja entre 1 e 2"
confere "$(tem 'SaldoR$ 94,71' "$(sem_tags "$(fluxo)")")" "saldo: entradas − anúncios − despesas"
confere "$(tem 'Despesas fixas(−) Hospedagem− R\$ 40,00' "$(sem_tags "$(curl -s -b "$JAR" "$URL/financeiro.php?aba=dre&periodo=tudo")" | tr -d '\n')")" "despesa que se repete todo mês é despesa fixa na DRE"
confere "$(tem 'data-confirma="Apagar a despesa &quot;Hospedagem&quot;?"' "$r")" "apagar pede confirmação"
ID=$(grep -o 'name="id" value="[0-9]*"' < <(printf '%s\n' "$r") | head -1 | grep -o '[0-9]*')
r=$(gasto "$csrf" salvar --data-urlencode "id=$ID" --data-urlencode "descricao=Hospedagem" --data-urlencode "valor=50" --data-urlencode "repete=unico" --data-urlencode "inicio=$HOJE")
confere "$(tem 'Outras despesasR$ 50,00' "$(sem_tags "$(fluxo)")")" "editar a despesa"
confere "$(tem 'Custos variáveis.*(−) Sem categoria− R\$ 50,00.*(=) Margem de contribuição' "$(sem_tags "$(curl -s -b "$JAR" "$URL/financeiro.php?aba=dre&periodo=tudo")" | tr -d '\n')")" "despesa de uma vez só é custo variável na DRE (antes da margem de contribuição)"
confere "$(tem 'Custos cadastrados</span><span class="kpi-ico"' "$r")" "Financeiro: cartões com ícone (custos cadastrados, ativos, total e fixo do mês)"
confere "$(tem '<section class="tcard" data-tabela="despesas" data-por-pagina="10">' "$r")" "despesas na tabela inteligente (busca, filtros, ocultos e por página)"
confere "$(tem '<th data-filtro data-col="tipo">Tipo</th>' "$r")" "tabela de despesas filtra por tipo"
confere "$(tem 'class="selo-p selo-laranja"><i aria-hidden="true"></i>Variável' "$r")" "despesa única aparece como Variável"
confere "$(tem 'class="ponto ok" role="img" aria-label="Ativa"' "$r")" "ponto verde da despesa ativa"
confere "$(tem 'class="menu-linha"' "$r")" "menu ... da linha (editar e apagar)"
r=$(gasto "$csrf" ativo --data-urlencode "id=$ID" --data-urlencode "ativo=0")
confere "$(tem 'Despesa pausada: para de contar' "$r")" "pausar a despesa sem apagar"
confere "$(tem 'Outras despesasR$ 0,00' "$(sem_tags "$(fluxo)")")" "despesa pausada sai das saídas"
confere "$(tem 'aria-label="Pausada"' "$r")" "despesa pausada fica cinza na lista"
r=$(gasto "$csrf" ativo --data-urlencode "id=$ID" --data-urlencode "ativo=1")
confere "$(tem 'Outras despesasR$ 50,00' "$(sem_tags "$(fluxo)")")" "ativar de novo volta a contar"
code=$(curl -s -o /dev/null -w '%{http_code}' "$URL/tabela.js")
confere "$([ "$code" = "200" ]; echo $?)" "tabela.js servido ($code)"
r=$(gasto "$csrf" imposto --data-urlencode "regime=simples" --data-urlencode "modo=percentual" --data-urlencode "aliquota=abc")
confere "$(tem 'Confira o imposto' "$r")" "alíquota inválida é recusada"
r=$(gasto "$csrf" imposto --data-urlencode "regime=simples" --data-urlencode "modo=percentual" --data-urlencode "aliquota=6")
confere "$(tem 'Imposto sobre o faturamento salvo: Simples Nacional · 6,00% do faturamento.' "$r")" "imposto sobre o faturamento: % sobre o faturamento (Simples)"
dre=$(sem_tags "$(curl -s -b "$JAR" "$URL/financeiro.php?aba=dre&periodo=tudo")" | tr -d '\n')
confere "$(tem '(−) Impostos sobre o faturamentoSimples Nacional · 6,00% do faturamento− R\$ [1-9][0-9]*,[0-9][0-9]' "$dre")" "DRE desconta o imposto sobre o faturamento (Simples Nacional, 6%)"
r=$(gasto "$csrf" imposto --data-urlencode "regime=mei" --data-urlencode "modo=fixo" --data-urlencode "fixo=")
confere "$(tem 'Confira o imposto' "$r")" "MEI sem o valor do DAS é recusado"
r=$(gasto "$csrf" imposto --data-urlencode "regime=mei" --data-urlencode "modo=fixo" --data-urlencode "fixo=81,05")
confere "$(tem 'Imposto sobre o faturamento salvo: MEI · R\$ 81,05 por mês.' "$r")" "imposto sobre o faturamento: valor fixo por mês (DAS do MEI)"
dre=$(sem_tags "$(curl -s -b "$JAR" "$URL/financeiro.php?aba=dre&periodo=tudo")" | tr -d '\n')
confere "$(tem '(−) Impostos sobre o faturamentoMEI · R\$ 81,05 por mês− R\$ [1-9]' "$dre")" "DRE desconta o DAS do MEI, dividido pelos dias do período"
r=$(gasto "$csrf" imposto --data-urlencode "regime=nenhum" --data-urlencode "aliquota=")
confere "$(tem 'Imposto sobre o faturamento salvo: Não calcular.' "$r")" "desligar o cálculo do imposto"
r=$(gasto "$csrf" apagar --data-urlencode "id=$ID")
confere "$(tem 'Despesa apagada.' "$r")" "apagar a despesa"
confere "$(tem 'Nenhuma despesa cadastrada' "$r")" "despesa apagada some da lista"
# shellcheck disable=SC2086
oc=$(RAIZ_PHP="$(cygpath -m "$RAIZ" 2>/dev/null || echo "$RAIZ")" "$PHP" $PHP_FLAGS -r 'require getenv("RAIZ_PHP") . "/lib/financeiro.php"; echo implode(",", fin_ocorrencias(["inicio" => "2026-01-31", "fim" => null, "repete" => "mensal"], "2026-01-01", "2026-04-30")), "|", fin_centavos("R$ 1.234,56"), "|", fin_centavos("40");')
confere "$([ "$oc" = "2026-01-31,2026-02-28,2026-03-31,2026-04-30|123456|4000" ]; echo $?)" "despesa do dia 31 cai no último dia dos meses curtos; valores em reais ($oc)"

# Rastreio da VSL (veio da copia de um site, commit 65b7a78): a pagina manda os eventos pelo window.trk
confere "$(grep -q 'window.trk = function' "$RAIZ/t.js"; echo $?)" "t.js aceita os eventos da VSL (window.trk e a fila trkQueue)"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=campanha&id=120120&periodo=tudo")
confere "$(tem '<th data-col="orcamento" data-tipo="num"><button type="button" class="ordena">Orçamento</button>.*<th data-col="gasto" data-tipo="num"><button type="button" class="ordena">Gasto</button>.*<th data-col="visualizacoes" data-tipo="num"><button type="button" class="ordena">Vis. de página</button>.*<th data-col="margem" data-tipo="num"><button type="button" class="ordena">Margem</button>' "$(tr -d '
' < <(printf '%s
' "$r"))")" "análise diária com as colunas da planilha, na ordem dela"

echo "Resumo"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=geral&periodo=tudo")
confere "$(tem 'Faturamento líquidoR$ 202,00' "$(sem_tags "$r")")" "faturamento líquido do período (com order bump)"
confere "$(tem 'Gasto com anúnciosR$ 60,00' "$(sem_tags "$r")")" "gasto com anúncios"
confere "$(tem '<span>Lucro</span><span class="info".*<b class="pw-num positivo">R$ 134,71</b>' "$r")" "lucro com imposto da Meta"
confere "$(tem '<span>ROI geral</span><span class="info".*<b class="pw-num positivo">3,25</b>' "$r")" "ROI geral: (todo o faturamento − imposto) ÷ gasto, como no gestor e na UTMify"
confere "$(tem 'ROI rastreado' "$(sem_tags "$r")")" "ROI rastreado ao lado, para comparar"
confere "$(tem '<span>Margem</span><span class="info".*<b class="pw-num positivo">69,2%</b>' "$r")" "margem: lucro ÷ (faturamento − imposto)"
confere "$(tem '<span>Vendas pendentes</span><span class="info".*<b class="pw-num">R$ 67,00</b>' "$r")" "pendentes no valor cobrado"
confere "$(tem 'class="rosca"' "$r")" "vendas por pagamento em rosca, como na UTMify"
confere "$(tem 'aria-label="Vendas por dia da semana"' "$r")" "vendas por dia da semana"
confere "$(tem 'Qualidade do rastreio' "$(sem_tags "$r")")" "qualidade do rastreio: quanto das vendas o painel explica"
confere "$(tem 'Taxa de aprovação' "$(sem_tags "$r")")" "taxa de aprovação com anéis"
confere "$(tem 'name="produto\[\]"' "$r")" "filtro de produto (no topo, vários de uma vez)"
confere "$(tem 'name="canal\[\]" value="organico"' "$r")" "filtro de fonte de tráfego com várias de uma vez"
confere "$(tem 'data-multi-todos checked>Todas as fontes' "$r")" "fonte de tráfego com Todas como a primeira caixa"
confere "$(tem 'class="conta-icone" data-atualizar-lateral aria-label="Atualizar agora"' "$r")" "Atualizar na barra lateral, com a última busca na dica"
confere "$(grep -q 'class="bloco resumo-cab"\|class="resumo-filtros"' < <(printf '%s
' "$r"); [ $? -ne 0 ]; echo $?)" "Resumo sem o cartão do topo: a fonte de tráfego foi para o filtro de cima"
confere "$(grep -q 'name="canal\[\]"' < <(curl -s -b "$JAR" "$URL/index.php?aba=trafego&periodo=tudo"); [ $? -ne 0 ]; echo $?)" "fonte de tráfego só no filtro de cima do Resumo"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=geral&periodo=tudo&canal[]=organico&canal[]=direto")
confere "$(tem 'contam só Orgânico, Direto / sem origem' "$(sem_tags "$r")")" "duas fontes de tráfego de uma vez"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=geral&periodo=tudo&canal=organico")
confere "$(tem 'Filtro ligado' "$(sem_tags "$r")")" "filtro de canal avisa que o gasto continua o da conta toda"
confere "$(grep -q 'Faturamento líquidoR$ 202,00' < <(sem_tags "$r"); [ $? -ne 0 ]; echo $?)" "filtro de canal muda o faturamento"
confere "$(tem 'Funil da Meta' "$(sem_tags "$r")")" "funil da Meta"
confere "$(tem '<span class="nw">Visuali.*zações&nbsp;' "$r")" "funil com visualizações da página (com hífen invisível para o celular)"
confere "$(tem 'Funil do site' "$(sem_tags "$r")")" "funil do site"
confere "$(tem '<div class="fluxo" style="--n:5">' "$r")" "funil da Meta em fluxo, com os 5 passos"
confere "$(tem '<b class="dentro">100,0%</b>' "$r")" "primeiro passo do funil com 100% dentro da faixa"
confere "$(tem 'class="pw-graf graf-colunas muitas" role="img" aria-label="Vendas por horário"' "$r")" "vendas por horário em colunas (legíveis no celular)"
confere "$(grep -q 'rosca-leg.*</i>[^<]* <b>0</b>' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "legenda da rosca sem a categoria zerada (Outros 0 0%)"
confere "$(tem 'data-dica="(Faturamento líquido − imposto da Meta) ÷ gasto, a conta da UTMify' "$r")" "número do Resumo tem o (i) com a conta"
confere "$(tem 'class="info" tabindex="0" role="button" aria-label="(Faturamento líquido − imposto da Meta)' "$r")" "(i) é um botão acessível com a explicação"
confere "$(grep -q '<title>' < <(printf '%s\n' "${r#*</head>}"); [ $? -ne 0 ]; echo $?)" "gráficos sem dica nativa (title) por cima da nossa"
confere "$(tem 'data-dica-titulo="[0-9][0-9]h às [0-9][0-9]h" data-dica="[0-9]* venda' "$r")" "vendas por horário: dica com o horário, as vendas e a parte do período"
confere "$(tem 'Funil de rolagem' "$r")" "o painel renderiza Funil de rolagem"
confere "$(tem 'recursos' "$r")" "Funil de rolagem mostra a seção recebida"
confere "$(tem 'Defina a data da mudança em Configurações' "$r")" "Antes × depois sem data configurada avisa para definir"
rcfg=$(curl -s -b "$JAR" "$URL/configuracoes.php")
csrf_cfg=$(grep -o 'name="csrf" value="[a-f0-9]*"' < <(printf '%s\n' "$rcfg") | head -1 | grep -o '[a-f0-9]\{32\}')

D_MUDANCA=$( (cd "$RAIZ" && "$PHP" $PHP_FLAGS -r '$tz = new DateTimeZone("America/Sao_Paulo"); echo (new DateTime("-30 days", $tz))->format("Y-m-d");') )
D_AMANHA=$( (cd "$RAIZ" && "$PHP" $PHP_FLAGS -r '$tz = new DateTimeZone("America/Sao_Paulo"); echo (new DateTime("+1 day", $tz))->format("Y-m-d");') )

(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r '
require "lib/config.php";
require "lib/db.php";
$db = track_db();
$tz = new DateTimeZone("America/Sao_Paulo");
$utc = new DateTimeZone("UTC");
$d35 = (new DateTime("-35 days", $tz))->setTime(12, 0, 0)->setTimezone($utc)->format("Y-m-d H:i:s");
$d25 = (new DateTime("-25 days", $tz))->setTime(12, 0, 0)->setTimezone($utc)->format("Y-m-d H:i:s");
$d0 = (new DateTime("now", $tz))->setTimezone($utc)->format("Y-m-d H:i:s");
$ins = $db->prepare("INSERT INTO eventos (visitante, nome, dominio, pagina, em) VALUES (?, ?, ?, ?, ?)");
$ins->execute(["v-ad-35", "PageView", "site.test", "/teste-marco", $d35]);
$ins->execute(["v-ad-25", "PageView", "site.test", "/teste-marco", $d25]);
$ins->execute(["v-ad-hoje", "PageView", "site.test", "/teste-marco", $d0]);
')

curl -s -o /dev/null -b "$JAR" --data-urlencode "csrf=$csrf_cfg" --data-urlencode "acao=marco" --data-urlencode "data_mudanca=$D_MUDANCA" --data-urlencode "o_que_mudou=VSL removida da /oferta/" "$URL/configuracoes.php"
r_marco=$(curl -s -b "$JAR" "$URL/index.php?aba=geral&periodo=tudo")
confere "$(tem 'Antes × depois' "$r_marco")" "com a data configurada, Antes × depois aparece"
confere "$(tem 'VSL removida' "$r_marco")" "Antes × depois mostra o que mudou"
confere "$(tem 'Variação' "$r_marco")" "Antes × depois mostra a coluna Variação"
confere "$(tem '<th>Antes (14 dias)</th><th>Depois (14 dias)</th>' "$r_marco")" "o cabeçalho mostra 14 dias nas duas colunas"
confere "$(tem '/teste-marco.*<tr><td class="nome">Visitantes</td><td>1</td>' "$r_marco")" "PageView 35 dias atrás (5 antes da mudança) conta na coluna Antes"
confere "$(tem '/teste-marco.*<tr><td class="nome">Visitantes</td><td>1</td><td>1</td>' "$r_marco")" "PageView 25 dias atrás conta na coluna Depois e o de hoje não conta"

curl -s -o /dev/null -b "$JAR" --data-urlencode "csrf=$csrf_cfg" --data-urlencode "acao=marco" --data-urlencode "data_mudanca=$D_AMANHA" --data-urlencode "o_que_mudou=" "$URL/configuracoes.php"
r_futuro=$(curl -s -b "$JAR" "$URL/index.php?aba=geral&periodo=tudo")
confere "$(tem 'A data da mudança ainda não chegou' "$r_futuro")" "data da mudança no futuro avisa que ainda não chegou"

(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r 'require "lib/config.php"; require "lib/db.php"; track_db()->exec("DELETE FROM eventos WHERE pagina = \"/teste-marco\"");')
curl -s -o /dev/null -b "$JAR" --data-urlencode "csrf=$csrf_cfg" --data-urlencode "acao=marco" --data-urlencode "data_mudanca=" --data-urlencode "o_que_mudou=" "$URL/configuracoes.php"

echo "Orgânico"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=organico&periodo=tudo")
confere "$(tem '1Vendas orgânicas' "$(sem_tags "$r")")" "vendas orgânicas do período"
confere "$(tem 'R$ 67,00Faturamento orgânico' "$(sem_tags "$r")")" "faturamento orgânico"
confere "$(tem '<span>WhatsApp</span></span></td><td>0</td><td>0</td><td><span class="selo ok">1</span></td><td>R$ 67,00</td>' "$r")" "venda orgânica pelo WhatsApp no canal certo"
confere "$(tem '<span>Google</span></span></td><td>1</td>' "$r")" "visita orgânica vinda do Google"
confere "$(tem '<span>Direto / sem origem</span>' "$r")" "visita sem origem aparece à parte"
confere "$(tem 'Perfil do Instagram' "$(sem_tags "$r")")" "bloco do perfil do Instagram explica o que falta"
r=$(curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=remover" "$URL/meta-api.php")
confere "$(tem 'Token removido do painel' "$r")" "remover o token da Meta"
confere "$(grep -q "$LEITURA" "$DADOS/config.php"; [ $? -ne 0 ]; echo $?)" "token removido sai da configuração"

echo "API do Instagram"
destino=$(curl -s -o /dev/null -w '%{redirect_url}' "$URL/instagram-api.php")
confere "$(tem 'entrar.php' "$destino")" "tela da API Instagram exige login"
r=$(curl -s -b "$JAR" "$URL/instagram-api.php")
confere "$(tem 'Conectar o perfil do Instagram' "$r")" "tela da API Instagram abre com o passo a passo"
confere "$(tem 'href="integracoes.php?aba=organico" class="atual"' "$r")" "o Instagram abre dentro de Integrações, na aba Orgânico"
ig() { curl -s -b "$JAR" --data-urlencode "csrf=$1" --data-urlencode "acao=salvar" --data-urlencode "token=$2" "$URL/instagram-api.php"; }
ZEROS=$(printf '0%.0s' $(seq 60))
IGTOKEN="IGAATeste$ZEROS"
r=$(ig "" "$IGTOKEN")
confere "$(tem 'Sessão expirada' "$r")" "salvar token do Instagram sem o token do formulário é recusado"
r=$(ig "$csrf" "0123456789abcdef0123456789abcdef")
confere "$(tem 'Isso é a chave secreta do app (32 caracteres), não o token' "$r")" "chave secreta do app no lugar do token é reconhecida e recusada"
r=$(ig "$csrf" "1713000000000000")
confere "$(tem 'Isso é um número de ID (16 dígitos)' "$r")" "ID do app no lugar do token é reconhecido e recusado"
r=$(ig "$csrf" "EAAB$ZEROS")
confere "$(tem 'Esse é um token da Meta (começa com &quot;EAA&quot;)' "$r")" "token da Meta colado na opção do Instagram aponta a opção 1"
r=$(ig "$csrf" "texto qualquer")
confere "$(tem 'O texto colado tem 13 caracteres e começa com &quot;text&quot;' "$r")" "texto que não é token diz o tamanho e o começo"
r=$(ig "$csrf" "IGAAFalso$ZEROS")
confere "$(tem 'O Instagram recusou o token' "$r")" "token que o Instagram recusa não é salvo"
confere "$(grep -q 'IGAA' "$DADOS/config.php"; [ $? -ne 0 ]; echo $?)" "nenhum token do Instagram recusado foi gravado"
r=$(ig "$csrf" "IGAASemInsights$ZEROS")
confere "$(tem 'Conta @lojaexemplo conectada pelo token do Instagram: 1.234 seguidores e 2 posts. Atenção: sem a permissão' "$r")" "token sem insights é aceito, com aviso"
confere "$(tem 'Sem insights</span>' "$r")" "aba API Instagram marca que faltam os insights"
r=$(ig "$csrf" "{\"access_token\": \"$IGTOKEN\", \"user_id\": 17841400000000000}")
confere "$(tem 'Conta @lojaexemplo conectada pelo token do Instagram: 1.234 seguidores e 2 posts. Os números aparecem' "$r")" "token do Instagram colado com o JSON em volta é achado, conferido e salvo"
confere "$(grep -q "'token' => '$IGTOKEN'" "$DADOS/config.php"; echo $?)" "só o token vai para a configuração, sem o JSON"
confere "$(grep -q "$IGTOKEN" < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "token do Instagram não volta para a tela"
confere "$(tem 'Liberados</span>' "$r")" "insights liberados"
r=$(curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=testar" "$URL/instagram-api.php")
confere "$(tem 'Conexão OK. @lojaexemplo: 1.234 seguidores. Insights liberados.' "$r")" "testar a conexão com o Instagram"

echo "Orgânico com o Instagram"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=organico&periodo=7d")
confere "$(tem 'id="sync" data-sync="1"' "$r")" "aba Orgânico pede a busca no Instagram em segundo plano"
curl -s -o /dev/null -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "volta=./?aba=organico&periodo=7d" "$URL/sincronizar.php"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=organico&periodo=7d")
t=$(sem_tags "$r")
confere "$(tem 'Instagram em ' "$t")" "barra mostra a hora da busca no Instagram"
confere "$(tem 'Perfil do Instagram · @lojaexemplo' "$t")" "bloco do perfil com o @ da conta"
confere "$(tem '1.234Seguidores' "$t")" "seguidores do perfil"
confere "$(tem '+21Saldo de seguidores' "$t")" "saldo de seguidores do período (5 − 2 por dia, 7 dias)"
confere "$(tem '700Alcance' "$t")" "alcance somado dos 7 dias"
confere "$(tem '49Toques nos botões de contato' "$t")" "toques nos botões de contato (o Instagram não conta o link da bio)"
confere "$(tem '2Posts no período' "$t")" "posts publicados no período"
confere "$(tem 'Do perfil à venda' "$t")" "funil do perfil até a venda"
confere "$([ "$(grep -o 'Toques nos botões de contato' < <(printf '%s\n' "$t") | wc -l)" -eq 1 ]; echo $?)" "funil vai do alcance direto aos visitantes (os toques nos botões ficam só nos números)"
confere "$(tem 'aria-label="Alcance por dia"' "$r")" "gráfico de alcance por dia"
confere "$(tem 'href="https://www.instagram.com/reel/abc/" target="_blank" rel="noopener noreferrer"' "$r")" "post abre no Instagram em outra aba"
confere "$(tem 'id="feed"' "$r")" "feed com os posts"
confere "$(tem '<img src="midia.php?id=17900000000000001" alt="" loading="lazy">' "$r")" "capa do reel baixada e mostrada pelo painel"
confere "$(tem '<img src="midia.php?id=17900000000000002"' "$r")" "capa do post de feed baixada e mostrada pelo painel"
confere "$(tem 'Qual formato funciona melhor' "$t")" "comparação entre formatos"
confere "$(tem '<td><strong>Reels</strong></td><td>1</td><td>1.000</td><td>2.500</td><td>9,7%</td><td>30</td><td>12</td>' "$r")" "reels: alcance, visualizações, engajamento, salvos e compartilhamentos médios"
code=$(curl -s -o "$DADOS/capa.jpg" -w '%{http_code} %{content_type}' -b "$JAR" "$URL/midia.php?id=17900000000000001")
confere "$([ "$code" = "200 image/jpeg" ]; echo $?)" "capa entregue pelo painel ($code)"
# shellcheck disable=SC2086
largura=$("$PHP" $PHP_FLAGS -r 'echo getimagesize($argv[1])[0] ?? 0;' "$(cygpath -w "$DADOS/capa.jpg" 2>/dev/null || echo "$DADOS/capa.jpg")")
confere "$([ "$largura" = "480" ] || [ "$largura" = "1" ]; echo $?)" "capa reduzida para 480 px de largura ($largura)"
code=$(curl -s -o /dev/null -w '%{http_code}' "$URL/midia.php?id=17900000000000001")
confere "$([ "$code" = "403" ]; echo $?)" "capa não sai sem login ($code)"
code=$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR" "$URL/midia.php?id=../config")
confere "$([ "$code" = "404" ]; echo $?)" "capa só por número de post, sem caminho ($code)"
code=$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR" "$URL/midia.php?id=17999999999999999")
confere "$([ "$code" = "404" ]; echo $?)" "post sem capa baixada dá 404 ($code)"
# shellcheck disable=SC2086
saida=$(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r '
  require "lib/util.php"; require "lib/instagram_sync.php"; putenv("TRACK_IG_MIDIA_HOST");
  foreach (["https://scontent.cdninstagram.com/v/a.jpg", "https://x.fbcdn.net/a.jpg", "http://scontent.cdninstagram.com/a.jpg", "https://cdninstagram.com.evil.test/a.jpg", "https://evil.test/a.jpg", "file:///etc/passwd"] as $u) { echo ig_url_midia_ok($u) ? "s" : "n"; }')
confere "$([ "$saida" = "ssnnnn" ]; echo $?)" "capa só vem do CDN do Instagram e do Facebook, em HTTPS ($saida)"
# Publico do Instagram: sexo, idade, cidades e paises (seguidores, alcancadas, engajadas)
r=$(curl -s -b "$JAR" "$URL/index.php?aba=organico&periodo=7d")
t=$(sem_tags "$r")
confere "$(tem 'Público do Instagram' "$t")" "orgânico com o público do Instagram"
confere "$(tem '<input type="hidden" name="foco" value="instagram">' "$r")" "no Orgânico, o Atualizar busca o Instagram primeiro"
confere "$(tem 'Mulheres56,7%' "$(tr -d ' ' <<<"$t" | tr -d '\n')")" "seguidores: 56,7% mulheres (700 de 1.234)"
confere "$(tem '25-34 anos' "$t")" "faixa de idade principal: 25-34"
confere "$(tem 'class="barra barra-f"' "$r")" "idade por sexo, com barras de mulheres e homens"
confere "$(tem 'São Paulo' "$t")" "cidades sem o estado no nome"
confere "$(tem 'Brasil' "$t")" "países com o nome em português"
confere "$(tem 'Quem segue × quem interage' "$t")" "comparação entre quem segue e quem interage"
confere "$(tem '▲ +8,1 p.p.' "$t")" "mulheres interagem mais (64,9%) do que o peso nos seguidores (56,7%)"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=organico&periodo=7d&publico=engajadas")
confere "$(tem 'class="atual">Contas engajadas</a>' "$r")" "trocar para as contas engajadas"
confere "$(tem 'Curitiba' "$(sem_tags "$r")")" "contas engajadas com as cidades delas"
# shellcheck disable=SC2086
n=$(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r 'require "lib/util.php"; $p = json_decode((string)ajuste("ig_publico"), true); echo count($p["publicos"] ?? []), ":", isset($p["publicos"]["alcancadas"]["erro"]) ? "erro" : "ok";')
confere "$([ "$n" = "3:ok" ]; echo $?)" "os três públicos guardados, alcançadas e engajadas com o mês (timeframe) ($n)"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=organico&periodo=7d&publico=alcancadas")
confere "$(tem 'Quem viu algum conteúdo do perfil nos últimos 30 dias' "$(sem_tags "$r")")" "mês vazio: alcançadas vêm dos últimos 30 dias, escrito na tela"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=organico&periodo=7d&feed_formato=foto")
confere "$(grep -q 'midia.php?id=17900000000000001' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "filtro de formato: só fotos, sem o reel"
confere "$(tem 'midia.php?id=17900000000000002' "$r")" "filtro de formato mostra a foto"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=organico&periodo=7d&feed_ver=tabela&feed_ordem=alcance")
t=$(sem_tags "$r")
confere "$(tem 'Vendas em 48 h' "$t")" "feed em tabela, com as vendas em 48 h"
confere "$([ "$(grep -o 'Reel do Produto Exemplo\|Post da planta' < <(printf '%s\n' "$t") | head -1)" = 'Reel do Produto Exemplo' ]; echo $?)" "ordenar por alcance: do maior para o menor"
r2=$(curl -s -b "$JAR" "$URL/index.php?aba=organico&periodo=7d&feed_ver=tabela&feed_ordem=salvos")
confere "$([ "$(grep -o 'Reel do Produto Exemplo\|Post da planta' < <(sem_tags "$r2") | head -1)" = 'Reel do Produto Exemplo' ]; echo $?)" "ordenar por salvos"
confere "$(tem '<td>1.000</td><td>2.500</td><td>50</td><td>5</td><td>30</td><td>12</td>' "$r")" "números do reel (alcance, visualizações, curtidas, comentários, salvos, compartilhamentos)"
confere "$(tem '9,7%' "$t")" "engajamento do reel = interações ÷ alcance"
confere "$(tem '8,5 s' "$t")" "tempo médio assistido do reel"
confere "$(tem '<td>15</td><td>4</td><td>8,8%</td>' "$r")" "post de feed com visitas ao perfil, quem seguiu e engajamento"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=organico&periodo=hoje")
confere "$(tem 'Escolha um período de mais de um dia' "$(sem_tags "$r")")" "hoje não desenha o gráfico por dia"
# Token renovado sozinho quando a última renovação tem mais de 7 dias
# shellcheck disable=SC2086
saida=$(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r '
  require "lib/util.php"; require "lib/instagram_sync.php";
  $c = track_config(); $c["instagram_api"]["renovado_em"] = "2026-01-01 00:00:00"; track_salvar_config($c);
  $k = ig_api_renovar(ig_api_chave()); echo substr($k["token"], 0, 12), " ", $k["vence_em"] > gmdate("Y-m-d", time() + 50 * 86400) ? "60d" : "curto";')
confere "$(tem 'IGAARenovado 60d' "$saida")" "token com mais de 7 dias é renovado sozinho, por mais 60 dias ($saida)"
# Métrica que a conta não aceita: descobre as que valem e segue sem ela
r=$(ig "$csrf" "IGAASemViews$ZEROS")
curl -s -o /dev/null -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "volta=./?aba=organico&periodo=7d" "$URL/sincronizar.php"
# shellcheck disable=SC2086
saida=$(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r 'require "lib/util.php"; echo ajuste("ig_metricas");')
confere "$(tem '\["reach","accounts_engaged","total_interactions","profile_links_taps"\]' "$saida")" "métrica recusada fica de fora e as outras seguem ($saida)"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=organico&periodo=7d")
confere "$(tem '700Alcance' "$(sem_tags "$r")")" "alcance continua depois da métrica recusada"
r=$(curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=remover" "$URL/instagram-api.php")
confere "$(tem 'Instagram desconectado do painel' "$r")" "desconectar o Instagram"
confere "$(grep -q 'IGAA' "$DADOS/config.php"; [ $? -ne 0 ]; echo $?)" "token do Instagram removido sai da configuração"

echo "Instagram pelo token da API Meta"
usar_meta() { curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=usar_meta" "$URL/instagram-api.php"; }
r=$(usar_meta)
confere "$(tem 'Salve primeiro o token em Integrações → Meta Ads' "$r")" "sem token na API Meta, o botão diz o que falta"
meta "$csrf" "$LEITURA" 587364236934346 >/dev/null
r=$(usar_meta)
confere "$(tem 'não enxerga nenhuma conta do Instagram. Faltam as permissões: instagram_basic, instagram_manage_insights, pages_show_list.' "$r")" "token da API Meta sem Instagram lista as permissões que faltam"
# Banco do Instagram vazio: os números a seguir só podem vir pelo caminho da Meta
# shellcheck disable=SC2086
(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r 'require "lib/util.php"; track_db()->exec("DELETE FROM ig_dia; DELETE FROM ig_media"); definir_ajuste("ig_perfil", null); definir_ajuste("ig_sync_ok_em", null);')
IGMETA="TokenInstagram000000000000000000000000000000"
r=$(meta "$csrf" "$IGMETA" 587364236934346)
confere "$(tem 'Token conferido e salvo' "$r")" "token da API Meta com as permissões do Instagram é salvo"
r=$(usar_meta)
confere "$(tem 'Conta @lojaexemplo conectada pelo token da API Meta: 1.234 seguidores e 2 posts. Os números aparecem' "$r")" "Instagram conectado pelo token da API Meta"
confere "$(tem 'pela página Exemplo' "$r")" "tela mostra que o acesso é pelo token da API Meta e por qual página"
confere "$([ "$(grep -c "$IGMETA" "$DADOS/config.php")" = "1" ]; echo $?)" "o token da Meta não é copiado para a configuração do Instagram"
curl -s -o /dev/null -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "volta=./?aba=organico&periodo=7d" "$URL/sincronizar.php"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=organico&periodo=7d")
t=$(sem_tags "$r")
confere "$(tem 'Perfil do Instagram · @lojaexemplo' "$t")" "perfil buscado pelo token da API Meta"
confere "$(tem '700Alcance' "$t")" "alcance buscado pelo token da API Meta"
confere "$(tem 'Reel do Produto Exemplo' "$t")" "posts buscados pelo token da API Meta"
confere "$(grep -q 'Última busca no Instagram falhou' < <(printf '%s\n' "$t"); [ $? -ne 0 ]; echo $?)" "busca pela Meta sem erro"
curl -s -o /dev/null -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=remover" "$URL/meta-api.php"
r=$(curl -s -b "$JAR" "$URL/instagram-api.php")
confere "$(tem 'O token da Meta Ads (em Integrações) foi removido' "$r")" "sem o token da API Meta, a aba Instagram avisa"
r=$(curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=remover" "$URL/instagram-api.php")
confere "$(tem 'Instagram desconectado do painel' "$r")" "desconectar o Instagram ligado pela Meta"

echo "Proteção contra bloqueio da API"
# Limite interno, num banco separado: com limite 3 por minuto, a 4ª chamada nem sai
D2="$DADOS/limite"; mkdir -p "$D2"
# shellcheck disable=SC2086
saida=$(cd "$RAIZ" && TRACK_DADOS="$(cygpath -w "$D2" 2>/dev/null || echo "$D2")" TRACK_KIWIFY_LIMITE_MINUTO=3 "$PHP" $PHP_FLAGS -r '
  require "lib/util.php"; require "lib/kiwify_api.php";
  for ($i = 1; $i <= 4; $i++) { $t = kiwify_api_token("a1b2c3d4-0000-4000-8000-000000000001", "SegredoLeitura0000000000000000");
    echo $i, ":", $t["ok"] ? "ok" : (empty($t["adiada"]) ? "erro" : "adiada"), " "; }')
confere "$(tem '1:ok 2:ok 3:ok 4:adiada' "$saida")" "limite interno segura a chamada acima do limite por minuto ($saida)"
# Kiwify responde 429: o painel para sozinho e nem tenta a chamada seguinte
r=$(salvar "$csrf" "$CID" SegredoLeitura0000000000000000 ContaLimite123)
confere "$(tem 'A Kiwify pediu uma pausa' "$r")" "429 da Kiwify vira pausa, sem salvar nada"
r=$(salvar "$csrf" "$CID" SegredoLeitura0000000000000000 ContaCerta123)
confere "$(tem 'volta a buscar sozinho às' "$r")" "durante a pausa o painel não chama a Kiwify"

echo "Configurações, app e notificações"
destino=$(curl -s -o /dev/null -w '%{redirect_url}' "$URL/configuracoes.php")
confere "$(tem 'entrar.php' "$destino")" "Configurações exige login"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=trafego&periodo=tudo")
confere "$(tem 'class="conta-perfil" href="conta.php"' "$r")" "a foto leva a Minha conta (a engrenagem, no UTM, leva às Configurações do UTM)"
confere "$(tem '<link rel="manifest" href="manifest.php">' "$r")" "painel aponta o manifesto do app"
r=$(curl -s -b "$JAR" "$URL/configuracoes.php")
t=$(sem_tags "$r")
csrf=$(grep -o 'name="csrf" value="[a-f0-9]*"' < <(printf '%s\n' "$r") | head -1 | grep -o '[a-f0-9]\{32\}')
confere "$(tem 'data-instalar hidden>Instalar o app' "$r")" "Configurações tem o botão de instalar o app"
confere "$(tem 'Notificações de venda' "$t")" "Configurações tem as notificações de venda e de relatório"
confere "$(tem 'Venda aprovada! | Produto Exemplo 2.0' "$t")" "prévia da notificação de venda"
confere "$(tem 'A tarefa agendada ainda não está rodando' "$t")" "avisa enquanto a tarefa agendada não roda"
n=$(grep -o 'data-dica' < <(printf '%s\n' "$r") | wc -l)
confere "$([ "$n" -ge 10 ]; echo $?)" "cada opção tem o (i) ($n)"
r=$(curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data 'acao=salvar&aprovadas=1&pendentes=1&valor=1&produto=1&canal=1&campanha=1&horas[]=12&horas[]=99&padrao=detalhado' \
    --data-urlencode "app_nome=Painel Exemplo" "$URL/configuracoes.php")
confere "$(tem 'Configurações salvas' "$r")" "preferências de notificação salvas"
confere "$(tem 'value="12" checked' "$r")" "horário das 12h marcado"
confere "$(grep -q 'value="18" checked' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "horário desmarcado sai da lista"
confere "$(tem 'value="detalhado" checked' "$r")" "padrão Resumo detalhado escolhido"
confere "$(tem 'value="criativo"' "$r")" "padrão Notificações criativas disponível"
h=$(curl -s -D - -o "$DADOS/manifesto.json" "$URL/manifest.php")
m=$(cat "$DADOS/manifesto.json")
confere "$(tem 'application/manifest+json' "$h")" "manifesto do app com o tipo certo"
confere "$(grep -q '"name": "Painel Exemplo"' < <(printf '%s\n' "$m") && grep -q '"display": "standalone"' < <(printf '%s\n' "$m"); echo $?)" "manifesto com o nome escolhido, em tela cheia"
h=$(curl -s -D - -o "$DADOS/sw.js" "$URL/sw.php")
confere "$(tem 'application/javascript' "$h")" "service worker servido como JavaScript"
confere "$(tem 'Cache-Control: no-cache' "$h")" "service worker sem cache (atualiza sozinho)"
confere "$(tem 'showNotification' "$(cat "$DADOS/sw.js")")" "service worker mostra a notificação"

notif() { local corpo="${2:-}"; [ -n "$corpo" ] || corpo='{}'; curl -s -b "$JAR" -H "X-CSRF: $csrf" -H 'Content-Type: application/json' --data "$corpo" "$URL/notificacoes.php?acao=$1"; }
code=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$URL/notificacoes.php?acao=chave")
confere "$([ "$code" = "401" ]; echo $?)" "notificações sem login são recusadas ($code)"
code=$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR" -X POST "$URL/notificacoes.php?acao=chave")
confere "$([ "$code" = "403" ]; echo $?)" "notificações sem o token CSRF são recusadas ($code)"
r=$(notif chave)
CHAVE_PUSH=$(grep -o '"chave":"[A-Za-z0-9_-]*"' < <(printf '%s\n' "$r") | cut -d'"' -f4)
confere "$([ ${#CHAVE_PUSH} -eq 87 ]; echo $?)" "chave pública do painel (VAPID) com 65 bytes"
confere "$(grep -q 'BEGIN' "$DADOS/config.php"; echo $?)" "chave privada do VAPID guardada fora do site"
# Aparelho de teste: par de chaves e segredo como o navegador criaria
# shellcheck disable=SC2086
ap=$(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r 'require "lib/util.php"; require "lib/push.php"; [$pem, $pub] = push_novo_par();
  echo json_encode(["pem" => $pem, "p256dh" => b64u($pub), "auth" => b64u(random_bytes(16))]);')
echo "$ap" > "$DADOS/aparelho.json"
P256=$(grep -o '"p256dh":"[^"]*"' < <(printf '%s\n' "$ap") | cut -d'"' -f4)
AUTH=$(grep -o '"auth":"[^"]*"' < <(printf '%s\n' "$ap") | cut -d'"' -f4)
# Nome do aparelho so em ASCII: no Windows, o curl nao manda acento em UTF-8
insc() { printf '{"endpoint":"%s","keys":{"p256dh":"%s","auth":"%s"},"aparelho":"%s"}' "$1" "$P256" "$AUTH" "$2"; }
code=$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR" -H "X-CSRF: $csrf" --data "$(insc https://invasor.test/push Teste)" "$URL/notificacoes.php?acao=inscrever")
confere "$([ "$code" = "400" ]; echo $?)" "endereço de push de fora dos navegadores é recusado ($code)"
r=$(notif inscrever "$(insc "http://127.0.0.1:$PORTA_PUSH/push/aparelho-1" 'Android - Chrome')")
confere "$(tem '"ok":true' "$r")" "aparelho inscrito nas notificações"
r=$(notif testar)
confere "$(tem '"enviadas":1' "$r")" "notificação de teste enviada"
L=$(cat "$DADOS/push.log" 2>/dev/null)
confere "$(tem '"caminho":"/push/aparelho-1","vapid":true,"cifra":"aes128gcm"' "$L")" "envio com a assinatura VAPID e a cifra aes128gcm"
confere "$(tem '"titulo":"Notificações ligadas"' "$L")" "o aparelho decifra a notificação de teste"

: > "$DADOS/push.log"
PIX='{"order_id":"pedido-push","order_status":"waiting_payment","webhook_event_type":"pix_created","payment_method":"pix","Product":{"product_name":"Produto Exemplo 2.0"},"Commissions":{"charge_amount":6700},"TrackingParameters":{"utm_source":"MetaAds","utm_medium":"conjunto 5|111111","utm_campaign":"TL 1|120120","utm_term":"Instagram_Reels"}}'
PAGO=${PIX/waiting_payment/paid}
PAGO=${PAGO/pix_created/order_approved}
for corpo in "$PIX" "$PIX" "$PAGO" "$PAGO"; do curl -s -o /dev/null --data "$corpo" "$URL/kiwify.php?chave=$CHAVE"; done
L=$(cat "$DADOS/push.log")
confere "$(tem '"titulo":"Pix gerado | Produto Exemplo 2.0","corpo":"R$ 67,00 · Instagram · anúncio · TL 1"' "$L")" "Pix gerado avisa com valor, canal e campanha"
confere "$(tem '"titulo":"Venda aprovada! | Produto Exemplo 2.0"' "$L")" "venda aprovada avisa na hora do webhook"
confere "$([ "$(wc -l < "$DADOS/push.log")" -eq 2 ]; echo $?)" "reenvio do webhook não repete o aviso ($(wc -l < "$DADOS/push.log") avisos em 4 webhooks)"
# shellcheck disable=SC2086
saida=$(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r 'require "lib/util.php"; require "lib/push.php"; $db = track_db();
  $db->prepare("UPDATE vendas SET notificado = NULL, pedido_pai = ? WHERE pedido = ?")->execute(["pedido-1", "pedido-push"]);
  echo push_avisar_venda("pedido-push"), ";";
  $db->prepare("UPDATE vendas SET notificado = NULL, pedido_pai = NULL, recebida_em = ? WHERE pedido = ?")->execute([gmdate("Y-m-d H:i:s", time() - 86400), "pedido-push"]);
  echo push_avisar_venda("pedido-push"), ";", push_avisar_venda("pedido-push", true);')
confere "$(tem '0;0;1' "$saida")" "order bump não avisa; venda antiga pela API não avisa; pelo webhook avisa ($saida)"

: > "$DADOS/push.log"
# shellcheck disable=SC2086
saida=$(cd "$RAIZ" && "$PHP" $PHP_FLAGS cron.php --hora=12)
confere "$(tem 'relatorio: 1' "$saida")" "tarefa agendada manda o relatório das 12h ($saida)"
# shellcheck disable=SC2086
saida=$(cd "$RAIZ" && "$PHP" $PHP_FLAGS cron.php --hora=12)
confere "$(tem 'relatorio: 0' "$saida")" "relatório das 12h sai uma vez por dia"
# shellcheck disable=SC2086
saida=$(cd "$RAIZ" && "$PHP" $PHP_FLAGS cron.php --hora=18)
confere "$(tem 'relatorio: 0' "$saida")" "horário não escolhido não manda relatório"
confere "$(tem '"titulo":"Parcial das 12h","corpo":"Faturamento R$ ' "$(cat "$DADOS/push.log")")" "relatório detalhado chega decifrado"
# shellcheck disable=SC2086
saida=$(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r 'require "lib/util.php"; require "lib/push.php";
  $t = ["fat" => 20000, "vendas" => 3, "gasto" => 6000, "imposto" => 729, "lucro" => 13271, "roi" => 2.97];
  $v = ["pedido" => "x", "produto" => "Drive", "valor" => 6700, "pagamento" => "pix", "utm_source" => null, "utm_medium" => null, "utm_term" => null, "utm_campaign" => null];
  echo relatorio_msg($t, "criativo", 23)["titulo"], ";", relatorio_msg(["lucro" => -500] + $t, "criativo", 12)["corpo"], ";",
    push_msg_venda($v, "aprovada", ["nome" => true] + PUSH_PREFS_PADRAO)["titulo"];')
confere "$(tem 'Mandou bem!;Meio-dia com R$ 5,00 no vermelho. A tarde decide.;Painel Exemplo - Venda aprovada! | Drive' "$saida")" "padrão criativo e nome do painel no título ($saida)"
code=$(curl -s -o /dev/null -w '%{http_code}' "$URL/cron.php")
confere "$([ "$code" = "404" ]; echo $?)" "tarefa agendada não abre pelo navegador ($code)"
r=$(curl -s -b "$JAR" "$URL/configuracoes.php")
confere "$(grep -q 'A tarefa agendada ainda não está rodando' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "com a tarefa rodando, o aviso some"

notif inscrever "$(insc "http://127.0.0.1:$PORTA_PUSH/push/410" 'iPhone - Safari (app)')" >/dev/null
r=$(notif testar)
confere "$(tem '"enviadas":1,"aparelhos":2' "$r")" "teste vai para os 2 aparelhos; um foi cancelado pelo navegador"
r=$(curl -s -b "$JAR" "$URL/configuracoes.php")
confere "$(tem '1 aparelho(s) seu(s)' "$(sem_tags "$r")")" "inscrição cancelada pelo navegador (410) é apagada"
notif cancelar "{\"endpoint\":\"http://127.0.0.1:$PORTA_PUSH/push/aparelho-1\"}" >/dev/null
r=$(notif testar)
confere "$(tem 'Nenhum aparelho seu' "$r")" "desligar apaga a inscrição do aparelho"
# shellcheck disable=SC2086
saida=$(cd "$RAIZ" && "$PHP" $PHP_FLAGS tests/push-cripto.php)
n=$(grep -c '^ok' < <(printf '%s\n' "$saida"))
confere "$(grep -q FALHA < <(printf '%s\n' "$saida"); [ $? -ne 0 ] && [ "$n" -eq 7 ]; echo $?)" "cifra do push (RFC 8291) e assinatura do VAPID ($n/7)"

echo "Proteções"
for i in 1 2 3 4 5 6; do r=$(curl -s -c "$DADOS/j2" -b "$DADOS/j2" "$URL/entrar.php"); c=$(grep -o '[a-f0-9]\{32\}' < <(printf '%s\n' "$r") | head -1); r=$(curl -s -c "$DADOS/j2" -b "$DADOS/j2" --data "csrf=$c&senha=errada" "$URL/entrar.php"); done
confere "$(tem 'Muitas tentativas' "$r")" "login bloqueia depois de 5 senhas erradas"
# Quem faz o pedido escreve o X-Forwarded-For: trocar o valor a cada tentativa nao
# pode virar outro "IP" e furar o limite (auditoria de 30/09/2026).
for i in 1 2 3; do r=$(curl -s -c "$DADOS/j3" -b "$DADOS/j3" "$URL/entrar.php"); c=$(grep -o '[a-f0-9]\{32\}' < <(printf '%s\n' "$r") | head -1); r=$(curl -s -c "$DADOS/j3" -b "$DADOS/j3" -H "X-Forwarded-For: 203.0.113.$i" --data "csrf=$c&senha=errada" "$URL/entrar.php"); done
confere "$(tem 'Muitas tentativas' "$r")" "trocar o X-Forwarded-For não fura o limite do login"

echo "Classificação e webhook"
# shellcheck disable=SC2086
saida=$(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r '
  require "lib/util.php"; require "lib/layout.php";
  echo canal("ig", "social", null, null, "ID MID|120249173963740442")[1], ";", canal("ig", "social")[3], ";", canal("instagram", "social", null, null, "TL 1|120120")[1], ";", canal("organico", "instagram-bio", null, null, "bio")[3], ";", canal("organico", "instagram-stories", null, null, "stories")[3];')
confere "$(tem 'Instagram · anúncio;Instagram (bio);Instagram · anúncio;Instagram (bio);Instagram (stories)' "$saida")" "ig / social com ID de campanha é anúncio; sem ID, bio; link do Story ($saida)"
r=$(curl -s -b "$JAR" "$URL/kiwify-api.php")
confere "$(tem 'Mostrar a URL do webhook' "$r")" "aba API Kiwify mostra a URL do webhook"
confere "$(tem "kiwify.php?chave=$CHAVE" "$r")" "URL do webhook com a chave certa"
confere "$(grep -q 'O webhook não está chegando' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "webhook chegando: sem aviso"
# shellcheck disable=SC2086
(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r 'require "lib/util.php"; track_db()->exec("UPDATE vendas SET fonte = '"'"'api'"'"', recebida_em = datetime('"'"'now'"'"')");')
r=$(curl -s -b "$JAR" "$URL/kiwify-api.php")
confere "$(tem 'O webhook não está chegando' "$r")" "vendas recentes só pela API: aviso de webhook parado"

echo "Aparência (claro, escuro, pretão ou outra cor)"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=geral&periodo=tudo")
confere "$(tem '<html lang="pt-BR" data-tema="claro" data-bs-theme="light">' "$r")" "começa no tema claro de sempre"
# Sem o --base, o escuro continua escuro (cor de reserva do tema Escuro) e o claro nao e repintado pelo escuro automatico do navegador
confere "$(tem '--fundo:var(--base, #1B2232)' "$r")" "tema escuro com cor de reserva, se faltar o --base"
confere "$(tem 'color-scheme:only light' "$r")" "tema claro não deixa o navegador repintar de escuro"
# Tabler (lib/admin_tela.php, TABLER_CSS): o CSS carrega antes do do painel e o arquivo existe
confere "$(tem 'vendor/tabler/1.7.4/dist/css/tabler.min.css' "$r")" "o Tabler carrega em toda tela do painel"
confere "$([ "$(curl -s -o /dev/null -w '%{http_code}' "$URL/vendor/tabler/1.7.4/dist/css/tabler.min.css")" = "200" ]; echo $?)" "o CSS do Tabler é servido"
confere "$(tem 'class="tema-menu"' "$r")" "paleta da aparência no topo"
tema() { curl -s -o /dev/null -b "$JAR" --data-urlencode "csrf=$1" "${@:2}" --data-urlencode "volta=./?aba=geral" "$URL/tema.php"; curl -s -b "$JAR" "$URL/index.php?aba=geral&periodo=tudo"; }
r=$(tema "" --data-urlencode "pronto=pretao")
confere "$(tem 'data-tema="claro" data-bs-theme="light">' "$r")" "trocar a aparência sem o token do formulário não muda nada"
r=$(tema "$csrf" --data-urlencode "pronto=pretao")
confere "$(tem '<html lang="pt-BR" data-tema="escuro" data-base style="--base:#000000" data-bs-theme="dark">' "$r")" "Pretão: painel todo em #000000, com texto claro"
confere "$(tem 'class="tema-pronto atual" aria-pressed="true"><span class="tema-previa" style="--p:#000000"' "$r")" "o tema escolhido aparece marcado"
r=$(tema "$csrf" --data-urlencode "cor=#ffe9c7")
confere "$(tem 'data-tema="claro" data-base style="--base:#FFE9C7"' "$r")" "outra cor clara: fundo nela e texto escuro"
r=$(tema "$csrf" --data-urlencode "cor=#123456")
confere "$(tem 'data-tema="escuro" data-base style="--base:#123456"' "$r")" "outra cor escura: o texto fica claro sozinho"
r=$(tema "$csrf" --data-urlencode "cor=vermelho")
confere "$(tem 'Cor inválida' "$r")" "cor que não é #RRGGBB é recusada"
r=$(curl -s -b "$JAR" "$URL/conta.php")
confere "$(tem 'Aparência' "$(sem_tags "$r")")" "aparência também em Minha conta"
r=$(tema "$csrf" --data-urlencode "pronto=claro")
confere "$(tem '<html lang="pt-BR" data-tema="claro" data-bs-theme="light">' "$r")" "voltar ao claro"

echo "Minha conta: foto, senha e Sair (núcleo do admin)"
r=$(curl -s -b "$JAR" "$URL/conta.php")
confere "$(tem 'id="form-sair"' "$r")" "Sair fica em Minha conta"
confere "$(tem 'id="perfil"' "$r")" "Minha conta tem o perfil"
confere "$(tem 'class="perfil-lapis"' "$r")" "o lápis na borda da foto troca a foto"
confere "$(tem '<nav class="abas abas-nucleo" aria-label="Admin">' "$r")" "Minha conta com o cabeçalho Admin"
# shellcheck disable=SC2086
if "$PHP" $PHP_FLAGS -r 'exit(function_exists("imagecreatetruecolor") ? 0 : 1);'; then
  FOTO="$(cygpath -m "$DADOS/foto.png" 2>/dev/null || echo "$DADOS/foto.png")"
  # shellcheck disable=SC2086
  FOTO="$FOTO" "$PHP" $PHP_FLAGS -r '$i = imagecreatetruecolor(400, 300); imagefill($i, 0, 0, imagecolorallocate($i, 30, 120, 240)); imagepng($i, getenv("FOTO"));'
  c=$(grep -o 'name="csrf" value="[a-f0-9]*"' < <(printf '%s\n' "$r") | head -1 | grep -o '[a-f0-9]\{32\}')
  r=$(curl -s -b "$JAR" -F "csrf=$c" -F "acao=foto" -F "foto=@$FOTO;type=image/png" "$URL/conta.php")
  confere "$(tem 'Foto do perfil salva.' "$r")" "enviar a foto do perfil"
  r=$(curl -s -b "$JAR" "$URL/index.php")
  confere "$(tem '<img class="avatar" src="avatar.php?u=kenio' "$r")" "foto aparece na bolinha do topo"
  tipo=$(curl -s -o /dev/null -w '%{content_type}' -b "$JAR" "$URL/avatar.php?u=kenio")
  confere "$([ "$tipo" = "image/jpeg" ]; echo $?)" "foto sai reduzida em JPEG para quem entrou ($tipo)"
  code=$(curl -s -o /dev/null -w '%{http_code}' "$URL/avatar.php?u=kenio")
  confere "$([ "$code" = "403" ]; echo $?)" "foto não sai para quem não entrou ($code)"
  r=$(curl -s -b "$JAR" -F "csrf=$c" -F "acao=tirar_foto" "$URL/conta.php")
  confere "$(tem 'Foto do perfil tirada.' "$r")" "tirar a foto do perfil"
  printf 'isto nao e imagem' > "$DADOS/falsa.png"
  # No Git Bash do Windows, o curl so acha o arquivo pelo caminho do Windows (cygpath -m)
  FALSA="$(cygpath -m "$DADOS/falsa.png" 2>/dev/null || echo "$DADOS/falsa.png")"
  r=$(curl -s -b "$JAR" -F "csrf=$c" -F "acao=foto" -F "foto=@$FALSA;type=image/png" "$URL/conta.php")
  confere "$(tem 'A foto não foi salva: a foto precisa ser JPEG, PNG ou WebP.' "$r")" "arquivo que não é imagem é recusado"
fi
r=$(curl -s -b "$JAR" "$URL/index.php")
confere "$(tem 'class="avatar avatar-letra"' "$r")" "sem foto, a bolinha mostra a inicial"

echo "Telas montáveis (Resumo e Financeiro)"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=geral&periodo=tudo")
confere "$(tem 'class="painel-grade" data-grade="resumo"' "$r")" "Resumo montado na grade"
confere "$(grep -q 'aba=painel' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "sem a aba Painel (virou o Resumo)"
confere "$(grep -q 'Editar painel' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "sem o botão Editar painel no cabeçalho"
confere "$(tem 'class="conta-icone lapis-tela" href="[^"]*aba=geral&amp;periodo=tudo&amp;montar=1" data-recarrega' "$r")" "lápis na barra lateral monta o Resumo"
confere "$(tem 'data-tipo="NetRevenue"' "$r")" "Resumo padrão com o faturamento líquido"
confere "$(tem 'data-tipo="RevenueInvestmentProfitByHour"' "$r")" "Resumo padrão com faturamento, investimento e lucro por hora"
confere "$(tem 'style="--c:1;--r:1;--w:3;--h:1;--mc:1;--mr:1;--mw:1;--mh:1;--mo:0;"' "$r")" "cada bloco com a posição no computador e no celular (e a ordem no celular)"
confere "$(tem 'data-tipo="RevenueByDay".*class="graf-legenda"' "$r")" "gráfico novo: faturamento × investimento por dia"
confere "$(tem 'data-tipo="ProfitByDay".*class="graf-barras".*class="sobe"' "$r")" "gráfico novo: lucro por dia, em barras (ponta redonda, em HTML)"
confere "$(tem 'data-tipo="RevenueByDay".*class="graf-linha"[^>]* d="M[0-9.]*,[0-9.]* C' "$r")" "linhas do gráfico em curva suave (grafico_curva)"
confere "$(tem 'data-tipo="RevenueByDay".*class="graf-ponto"><line class="graf-mira"' "$r")" "mira com marcadores ao passar o mouse no gráfico de linhas"
confere "$(tem 'class="pw-graf mapa-calor"' "$r")" "gráfico novo: mapa de calor das vendas (dia da semana × hora)"
confere "$(tem 'class="velocimetro".*class="vel-valor [a-z]*">[0-9],[0-9][0-9]<' "$r")" "gráfico novo: ROI no mostrador"
confere "$(tem 'data-tipo="NetRevenue".*class="pw-mini"' "$r")" "linhazinha do período no cartão do faturamento"
confere "$(grep -q 'gridstack.js' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "sem montar, a tela não carrega o GridStack"
r7=$(curl -s -b "$JAR" "$URL/index.php?aba=geral&periodo=${AMANHA}_${AMANHA}")
confere "$(tem 'class="delta ruim" title="Antes: R\$ [0-9.,]* ([0-9/]*)">▼ 100%<' "$r7")" "seta contra o período anterior do mesmo tamanho (amanhã contra hoje)"
r7=$(curl -s -b "$JAR" "$URL/index.php?aba=geral&periodo=2001-01-02_2001-01-02")
confere "$(grep -q 'class="delta' < <(printf '%s\n' "$r7"); [ $? -ne 0 ]; echo $?)" "período anterior sem dado nenhum: sem comparação (nada de \"▲ de 0\")"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo")
confere "$(grep -q 'class="conta-icone lapis-tela' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "tela que não é montável não mostra o lápis"
destino=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$JAR" "$URL/index.php?aba=painel&periodo=tudo&editar=1")
confere "$(tem 'aba=geral&periodo=tudo&montar=1$' "$destino")" "endereço antigo do Painel abre o Resumo para montar ($destino)"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=geral&periodo=tudo&montar=1")
confere "$(tem 'data-painel-editar data-painel-colunas="12"' "$r")" "montar o Resumo numa grade de 12 colunas"
confere "$(tem 'class="conta-icone lapis-tela atual"' "$r")" "lápis aceso enquanto monta (sair da edição)"
confere "$(tem 'Você está montando o Resumo<span class="painel-barra-pc">para:</span><span class="painel-barra-cel">no celular</span>' "$r")" "barra de edição diz qual tela (no celular, só o celular)"
confere "$(tem 'Blocos disponíveis' "$r")" "biblioteca de blocos no modo de montar"
confere "$(tem 'gridstack.js?v=' "$r")" "montar carrega o GridStack"
confere "$(tem '<template data-painel-modelo="Visitors">' "$r")" "modelo de cada bloco para arrastar"
confere "$(tem 'class="grid-stack-item painel-novo usado" data-tipo="NetRevenue"[^>]* aria-disabled="true"' "$r")" "bloco que já está na tela fica apagado na lista"
confere "$(tem 'data-tipo="GrossRevenue"[^>]*data-dica-titulo="Faturamento bruto" data-dica="Valor cobrado do comprador' "$r")" "cada bloco da lista mostra a conta ao passar o mouse"
confere "$(tem 'data-dica-titulo="ROAS" data-dica="[^"]*Precisa: API Meta.' "$r")" "a lista diz de que integração o bloco depende"
confere "$(tem 'class="grid-stack-item painel-novo" data-tipo="ApprovedSales"[^>]*gs-w="3" gs-h="1"' "$r")" "bloco da lista com o tamanho padrão"
code=$(curl -s -o /dev/null -w '%{http_code}' "$URL/gridstack.js")
confere "$([ "$code" = "200" ]; echo $?)" "gridstack.js servido ($code)"
cp=$(grep -o 'name="csrf" value="[a-f0-9]*"' < <(printf '%s\n' "$r") | head -1 | grep -o '[a-f0-9]\{32\}')
salvar() { curl -s -o /dev/null -b "$JAR" --data-urlencode "csrf=$1" --data-urlencode "tela=$2" --data-urlencode "aparelho=$3" --data-urlencode "volta=$4" --data-urlencode "layout=$5" "$URL/painel-salvar.php"; curl -s -b "$JAR" "$URL/$6"; }
r=$(salvar "$cp" resumo computador './?aba=geral&periodo=tudo' '[{"tipo":"Profit","x":0,"y":0,"w":12,"h":1},{"tipo":"Inexistente","x":0,"y":1,"w":3,"h":1},{"tipo":"SalesByHour","x":0,"y":1,"w":12,"h":3},{"tipo":"Profit","x":0,"y":5,"w":3,"h":1}]' 'index.php?aba=geral&periodo=tudo')
confere "$(tem 'O Resumo salvo (computador, 2 blocos)' "$r")" "salvar o Resumo: bloco desconhecido e repetido ficam de fora"
confere "$(tem 'data-tipo="Profit"' "$r")" "o Resumo salvo mostra o lucro"
confere "$(tem 'style="--c:1;--r:1;--w:6;--h:1;' "$r")" "largura limitada ao máximo do bloco (lucro até 6 colunas)"
confere "$(grep -q 'data-tipo="NetRevenue"' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "bloco que saiu some da tela"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=geral&periodo=tudo&montar=1&aparelho=celular")
confere "$(tem 'data-painel-editar data-painel-colunas="2"' "$r")" "celular numa grade de 2 colunas"
confere "$(tem 'gs-id="Profit"[^>]*gs-x="0" gs-y="0" gs-w="1" gs-h="1"' "$r")" "celular sai do computador: número na metade da largura"
r=$(salvar "$cp" resumo celular './?aba=geral&periodo=tudo' '[{"tipo":"SalesByHour","x":0,"y":0,"w":2,"h":3}]' 'index.php?aba=geral&periodo=tudo')
confere "$(tem 'O Resumo salvo (celular, 1 bloco)' "$r")" "salvar o Resumo do celular"
confere "$(tem 'class="painel-item so-computador"' "$r")" "computador e celular com layouts separados (lucro só no computador)"
# Print (a camera da barra de cima): post e story montam como aparelhos, num quadro de altura fixa
r=$(curl -s -b "$JAR" "$URL/index.php?aba=geral&periodo=tudo")
confere "$(tem 'class="conta-icone" data-print-abrir aria-label="Print"' "$r")" "câmera do print na barra lateral, só o ícone"
confere "$(tem 'class="conta-icone" data-compartilhar aria-pressed="false" aria-label="Modo compartilhar"' "$r")" "olho do modo compartilhar na barra lateral, desligado"
confere "$(tem 'class="conta-icone" data-info-alternar aria-pressed="true"' "$r")" "(i) na barra lateral liga e desliga os ícones de informação"
confere "$(grep -q 'class="abas-botao"' < <(printf '%s
' "$r"); [ $? -ne 0 ]; echo $?)" "a barra das abas não tem mais botão de ferramenta"
confere "$(grep -q 'name="escala"\|name="tela"' < <(printf '%s
' "$r"); [ $? -ne 0 ]; echo $?)" "print sempre em 4K: sem escolher a qualidade nem o modo compartilhar na janela"
confere "$(tem '<dialog class="print-dialogo" data-print-dialogo[^>]*data-lib="screenshot.js?v=' "$r")" "janela do print com o gerador de imagem"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=geral&periodo=tudo&montar=1&aparelho=post")
confere "$(tem 'data-painel-editar data-painel-colunas="4" data-linha="104" data-margem="4" data-linhas-max="4"' "$r")" "print post numa grade de 4 colunas e 4 linhas"
confere "$(tem 'Você está montando o Resumo<span>para o print:</span>' "$r")" "barra de edição diz que é o print"
confere "$(tem 'class="painel-moldura print"><div class="print-tela" style="width:540px;height:540px">' "$r")" "quadro do post em 540 x 540 (PNG em 4K, 2160)"
confere "$(tem '<div class="grid-stack-item" gs-id="RevenueByDay"[^>]*gs-x="0" gs-y="2" gs-w="4" gs-h="2"' "$r")" "post padrão: 4 números e o faturamento × investimento por dia embaixo"
confere "$(grep -q '<div class="grid-stack-item" gs-id="\(SalesByProduct\|RevenueByProduct\)"' < <(printf '%s
' "$r"); [ $? -ne 0 ]; echo $?)" "post padrão sem bloco com nome de produto"
confere "$(tem 'class="painel-censura" data-painel-censura aria-pressed="false"' "$r")" "olho de censurar ao lado do X de cada bloco"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=geral&periodo=tudo&montar=1&aparelho=story")
confere "$(tem '<div class="grid-stack-item" gs-id="SalesByPayment"[^>]*gs-x="2" gs-y="5" gs-w="2" gs-h="3"' "$r")" "story padrão: vendas por pagamento no canto de baixo"
confere "$(tem '<div class="grid-stack-item" gs-id="\(RoiGauge\|SalesByDayOfWeek\)"[^>]*gs-x="0" gs-y="5"' "$r")" "story padrão: mostrador do ROI (sem a Meta, vendas por dia da semana) ao lado"
r=$(salvar "$cp" resumo story './?aba=geral&periodo=tudo' '[{"tipo":"Profit","x":0,"y":0,"w":1,"h":1},{"tipo":"SalesByHour","x":0,"y":7,"w":4,"h":3}]' 'index.php?aba=geral&periodo=tudo')
confere "$(tem 'O Resumo salvo (print story, 1 bloco)' "$r")" "salvar o story: o que passa da altura do quadro fica de fora"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=geral&periodo=tudo&print=story")
confere "$(tem '<div class="print-tela" data-print-tela data-formato="story"' "$r")" "a câmera pede só o quadro do story"
confere "$(tem 'class="print-item" style="--c:1;--r:1;--w:2;--h:1"' "$r")" "número do print com no mínimo meia largura"
confere "$(grep -q '<html' < <(printf '%s
' "$r"); [ $? -ne 0 ]; echo $?)" "quadro do print sem a página em volta"
confere "$(tem 'data-produtos="{&quot;[^"]*&quot;:&quot;Produto A&quot;' "$r")" "quadro leva o apelido de cada produto (esconder nomes)"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=geral&periodo=tudo&print=outro")
confere "$(tem '<!doctype html>' "$r")" "formato de print desconhecido abre a página normal"
# Olho (censurar ao compartilhar): vale para a tela toda; o modo compartilhar e um cookie que o servidor le
curl -s -o /dev/null -b "$JAR" --data-urlencode "csrf=$cp" --data-urlencode "tela=resumo" --data-urlencode "aparelho=post" --data-urlencode "volta=./?aba=geral" \
    --data-urlencode 'layout=[{"tipo":"Profit","x":0,"y":0,"w":2,"h":1}]' --data-urlencode 'censura={"presentes":["Profit"],"marcados":["Profit","SalesByProduct"]}' "$URL/painel-salvar.php"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=geral&periodo=tudo")
confere "$(tem '" data-censura><div class="pw pw-numero[^"]*" data-tipo="Profit"' "$r")" "olho marcado no print censura o bloco no computador também"
confere "$(grep -q 'data-censura><div class="pw[^"]*" data-tipo="SalesByProduct"' < <(printf '%s
' "$r"); [ $? -ne 0 ]; echo $?)" "bloco que não estava na grade não é marcado pelo Salvar"
confere "$(grep -q '<html[^>]*class="compartilhando"' < <(printf '%s
' "$r"); [ $? -ne 0 ]; echo $?)" "sem o cookie, a tela não está compartilhando"
JAR2="$DADOS/cookies-compartilhar.txt"
cp "$JAR" "$JAR2"
printf '127.0.0.1\tFALSE\t/\tFALSE\t0\ttrack_compartilhar\t1\n' >> "$JAR2"
r=$(curl -s -b "$JAR2" "$URL/index.php?aba=geral&periodo=tudo")
confere "$(tem '<html lang="pt-BR"[^>]*class="compartilhando" data-bs-theme="[a-z]*">' "$r")" "modo compartilhar ligado sai do servidor (bloco censurado chega borrado)"
confere "$(tem 'data-compartilhar aria-pressed="true"' "$r")" "olho da barra aceso no modo compartilhar"
JAR3="$DADOS/cookies-sem-info.txt"
cp "$JAR" "$JAR3"
printf '127.0.0.1	FALSE	/	FALSE	0	track_sem_info	1
' >> "$JAR3"
confere "$(tem '<html lang="pt-BR"[^>]*class="sem-info" data-bs-theme="[a-z]*">' "$(curl -s -b "$JAR3" "$URL/index.php?aba=geral&periodo=tudo")")" "Ctrl+Shift+E: os (i) escondidos já saem do servidor"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=geral&periodo=tudo&print=post")
confere "$(tem 'class="print-item" style="[^"]*" data-censura><div class="pw pw-numero[^"]*" data-tipo="Profit"' "$r")" "bloco censurado sai borrado no print"
curl -s -o /dev/null -b "$JAR" --data-urlencode "csrf=$cp" --data-urlencode "tela=resumo" --data-urlencode "aparelho=post" --data-urlencode "volta=./?aba=geral" \
    --data-urlencode 'layout=[{"tipo":"Profit","x":0,"y":0,"w":2,"h":1}]' --data-urlencode 'censura={"presentes":["Profit"],"marcados":[]}' "$URL/painel-salvar.php"
confere "$(grep -q '" data-censura>' < <(curl -s -b "$JAR" "$URL/index.php?aba=geral&periodo=tudo"); [ $? -ne 0 ]; echo $?)" "abrir o olho tira a censura"
for arq in screenshot.js fontes/inter-latin.woff2; do
  code=$(curl -s -o /dev/null -w '%{http_code}' "$URL/$arq")
  confere "$([ "$code" = "200" ]; echo $?)" "$arq servido ($code)"
done
r=$(salvar "" resumo computador './?aba=geral&periodo=tudo' '[]' 'index.php?aba=geral&periodo=tudo')
confere "$(tem 'Sessão expirada' "$r")" "salvar sem o token do formulário é recusado"
destino=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$JAR" --data-urlencode "csrf=$cp" --data-urlencode "tela=resumo" --data-urlencode "volta=https://outro.site/" --data-urlencode "layout=[]" "$URL/painel-salvar.php")
confere "$([ -n "$destino" ] && ! printf '%s' "$destino" | grep -q 'outro.site'; echo $?)" "volta para fora do painel é recusada ($destino)"
for ap in computador celular post story; do curl -s -o /dev/null -b "$JAR" --data-urlencode "csrf=$cp" --data-urlencode "tela=resumo" --data-urlencode "aparelho=$ap" --data-urlencode "acao=padrao" "$URL/painel-salvar.php"; done
r=$(curl -s -b "$JAR" "$URL/index.php?aba=geral&periodo=tudo")
confere "$(tem 'data-tipo="NetRevenue"' "$r")" "voltar ao padrão"
# Financeiro: a mesma grade, com os blocos do caixa
r=$(curl -s -b "$JAR" "$URL/financeiro.php?periodo=tudo")
confere "$(tem 'class="painel-grade" data-grade="financeiro"' "$r")" "Financeiro montado na grade"
confere "$(tem 'data-tipo="CashFlowTable"' "$(curl -s -b "$JAR" "$URL/financeiro.php?aba=fluxo&periodo=tudo")")" "fluxo de caixa num bloco, na aba Fluxo de caixa"
confere "$(tem 'class="painel-grade" data-grade="fluxo"' "$(curl -s -b "$JAR" "$URL/financeiro.php?aba=fluxo&periodo=tudo")")" "a aba Fluxo de caixa também é montável"
confere "$(tem 'DRE · Resultado da empresa' "$r")" "o módulo financeiro se chama DRE na tela"
confere "$(tem 'class="painel-item" style="--c:1;--r:1;--w:6;--h:6;[^"]*"><div class="pw pw-grafico" data-tipo="IncomeStatement"' "$r")" "DRE do período é o primeiro bloco do padrão"
dre=$(sem_tags "$r")
confere "$(tem 'Receita brutaR\$ 290,39.*(−) Reembolsos e chargebacksR\$ 0,00.*(=) Receita líquidaR\$ 290,39100,0%.*Custos variáveis(−) Taxas da plataforma− R\$ 21,39.*(−) Anúncios− R\$ 60,00.*(−) Imposto sobre os anúncios− R\$ 7,29.*(=) Margem de contribuiçãoR\$ 201,71.*Despesas fixas.*(=) Resultado do períodoR\$ 201,71' "$(printf '%s' "$dre" | tr -d '\n')")" "DRE: receita bruta − reembolsos − imposto = líquida − custos variáveis = margem de contribuição − fixas = resultado"
confere "$(tem 'Margem do resultado.*69,5%' "$(printf '%s' "$dre" | tr -d '\n')")" "DRE: margem do resultado sobre a receita líquida"
confere "$(tem 'data-tipo="CashRoiGauge"' "$r")" "ROI do caixa no mostrador"
confere "$(tem 'class="conta-icone lapis-tela" href="financeiro.php?periodo=tudo&amp;montar=1"' "$r")" "lápis na barra lateral monta o DRE"
confere "$(tem 'class="conta-icone lapis-tela" href="financeiro.php?aba=fluxo&amp;periodo=tudo&amp;montar=1"' "$(curl -s -b "$JAR" "$URL/financeiro.php?aba=fluxo&periodo=tudo")")" "lápis na aba Fluxo de caixa monta o fluxo"
confere "$(grep -q 'class="conta-icone lapis-tela' < <(curl -s -b "$JAR" "$URL/financeiro.php?aba=despesas&periodo=tudo"); [ $? -ne 0 ]; echo $?)" "a aba Despesas (cadastro) não é montável"
confere "$(tem '<form class="filtros cas-filtro-form" method="get" action="financeiro.php" id="filtros"><input type="hidden" name="aba" value="dre"><details class="cas-filtro' "$r")" "DRE com o filtro único, só o período (e a aba no formulário)"
r=$(curl -s -b "$JAR" "$URL/financeiro.php?periodo=mes_passado")
r=$(curl -s -b "$JAR" "$URL/bio.php")
confere "$(tem '<option value="mes_passado" selected>' "$r")" "Bio com o mesmo seletor e o período lembrado do Financeiro"
confere "$(grep -q 'class="segmentos" role="group" aria-label="Período"' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "Bio sem as pílulas de período"
r=$(curl -s -b "$JAR" "$URL/financeiro.php?periodo=tudo&montar=1")
confere "$(tem 'name="tela" value="financeiro"' "$r")" "montar o Financeiro grava a tela do Financeiro"
confere "$(grep -q 'data-tabela="despesas"' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "montando, o cadastro de despesas sai da frente"
r=$(salvar "$cp" financeiro computador 'financeiro.php?periodo=tudo' '[{"tipo":"DreResult","x":0,"y":0,"w":3,"h":1}]' 'financeiro.php?periodo=tudo')
confere "$(tem 'O DRE salvo (computador, 1 bloco)' "$r")" "salvar o DRE (o módulo financeiro)"
confere "$(grep -q 'data-tipo="IncomeStatement"' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "DRE salvo só com o resultado"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=geral&periodo=tudo")
confere "$(tem 'data-tipo="NetRevenue"' "$r")" "cada tela com o seu layout (o Resumo não mudou)"
curl -s -o /dev/null -b "$JAR" --data-urlencode "csrf=$cp" --data-urlencode "tela=financeiro" --data-urlencode "aparelho=computador" --data-urlencode "acao=padrao" "$URL/painel-salvar.php"
r=$(curl -s -b "$JAR" "$URL/financeiro.php?periodo=tudo")
confere "$(tem 'data-tipo="IncomeStatement"' "$r")" "DRE de volta ao padrão"

echo "Painel da Bio"
r=$(curl -s -b "$JAR" "$URL/bio.php?periodo=tudo")
confere "$(tem 'BIO · Página de links' "$r")" "tela da Bio abre (com a sigla BIO)"
confere "$(tem 'href="bio.php"[^>]*title="BIO: a página de links do Instagram"' "$r")" "BIO na barra lateral"
confere "$(tem 'Visitas da Bio' "$(sem_tags "$r")")" "Bio: cartões de visitas, cliques, taxa e link campeão"
cb=$(grep -o 'name="csrf" value="[a-f0-9]*"' < <(printf '%s\n' "$r") | head -1 | grep -o '[a-f0-9]\{32\}')
bio() { curl -s -o /dev/null -b "$JAR" --data-urlencode "csrf=$cb" "$@" "$URL/bio.php?periodo=tudo"; curl -s -b "$JAR" "$URL/bio.php?periodo=tudo"; }
dados() { (cd "$RAIZ" && "$PHP" $PHP_FLAGS -r 'require "lib/bio.php"; echo json_encode(bio_dados("site.test"), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);'); }
# (url ja codificada: no Git Bash do Windows, "url=/app/" viraria um caminho do Windows)
r=$(bio --data-urlencode "acao=salvar" --data-urlencode "titulo=Catalogo de projetos" --data "url=%2Fapp%2F" --data-urlencode "slug=catalogo" --data-urlencode "destaque=Acesso imediato")
confere "$(tem 'Link &quot;Catalogo de projetos&quot; criado' "$r")" "criar link da Bio"
r=$(bio --data-urlencode "acao=salvar" --data-urlencode "titulo=Ruim" --data-urlencode "url=javascript:alert(1)")
confere "$(tem 'Endereço inválido' "$r")" "link javascript: é recusado"
r=$(bio --data-urlencode "acao=salvar" --data-urlencode "titulo=Ruim" --data-urlencode "url=//invasor.test/")
confere "$(tem 'Endereço inválido' "$r")" "link //outro-site é recusado"
r=$(bio --data-urlencode "acao=salvar" --data-urlencode "titulo=Ruim" --data-urlencode "url=https://x.test/\"><script>")
confere "$(tem 'Endereço inválido' "$r")" "link com aspas ou < é recusado"
bio --data-urlencode "acao=salvar" --data-urlencode "titulo=Blog externo" --data-urlencode "url=https://exemplo.test/blog" >/dev/null
bio --data-urlencode "acao=salvar" --data-urlencode "titulo=Fale comigo" --data-urlencode "icone=whatsapp" >/dev/null
d=$(dados)
confere "$(tem '"url":"/app/?utm_source=organico&utm_medium=instagram-bio&utm_campaign=bio&utm_content=catalogo"' "$d")" "link do próprio site ganha as etiquetas da bio (organico / instagram-bio / bio / nome do link)"
confere "$(tem '"url":"https://exemplo.test/blog","externo":true' "$d")" "link de outro site fica como está e abre em outra aba"
confere "$(grep -q 'Fale comigo' < <(printf '%s\n' "$d"); [ $? -ne 0 ]; echo $?)" "WhatsApp sem número cadastrado não aparece na página"
r=$(bio --data-urlencode "acao=config" --data-urlencode "whatsapp=123")
confere "$(tem 'WhatsApp: o número' "$r")" "número de WhatsApp curto é recusado"
r=$(bio --data-urlencode "acao=config" --data-urlencode "instagram=javascript:alert(1)")
confere "$(tem 'Instagram: use um endereço https' "$r")" "rede social só com https"
r=$(bio --data-urlencode "acao=config" --data-urlencode "nome=Allan" --data-urlencode "whatsapp=+55 (81) 98765-4321" --data-urlencode "whatsapp_msg=Oi Allan" --data-urlencode "endereco=https://site.test/bio/")
confere "$(tem 'Textos e redes da página salvos' "$r")" "salvar os textos, o WhatsApp e o endereço da página"
d=$(dados)
confere "$(tem '"url":"https://wa.me/5581987654321?text=Oi%20Allan","externo":true' "$d")" "link do WhatsApp usa o número do painel, com a mensagem"
bio --data-urlencode "acao=mover" --data-urlencode "id=3" --data-urlencode "dir=-1" >/dev/null
d=$(dados)
confere "$([ "$(grep -o '"slug":"[^"]*"' < <(printf '%s\n' "$d") | tr -d '\n')" = '"slug":"catalogo""slug":"fale-comigo""slug":"blog-externo"' ]; echo $?)" "subir um link muda a ordem na página"
r=$(bio --data-urlencode "acao=ativo" --data-urlencode "id=2" --data-urlencode "ativo=0")
confere "$(tem 'Link desligado' "$r")" "desligar um link"
d=$(dados)
confere "$(grep -q 'blog-externo' < <(printf '%s\n' "$d"); [ $? -ne 0 ]; echo $?)" "link desligado sai da página sem ser apagado"
curl -s -H "Origin: http://site.test" --data '{"consentimento":true,"evento":"PageView","url":"http://site.test/bio/"}' "$URL/coletar.php" >/dev/null
curl -s -H "Origin: http://site.test" --data '{"consentimento":true,"evento":"BioClique","detalhe":"catalogo","url":"http://site.test/bio/"}' "$URL/coletar.php" >/dev/null
r=$(curl -s -b "$JAR" "$URL/bio.php?periodo=tudo")
confere "$(tem 'Cliques nos links 11 pessoa clicou' "$(sem_tags "$r")")" "cliques nos links contados pelo evento BioClique"
confere "$(tem 'Link campeãoCatalogo de projetos1 clique' "$(sem_tags "$r")")" "link campeão"
confere "$(tem 'data-tabela="bio-links" data-por-pagina="25">' "$r")" "links na tabela inteligente"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=eventos&periodo=tudo")
confere "$(tem 'Clique na Bio' "$r")" "Eventos mostra o clique na Bio"
r=$(bio --data-urlencode "acao=apagar" --data-urlencode "id=2")
confere "$(tem 'Link apagado' "$r")" "apagar um link"

echo "QA de interface (07/10)"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=trafego&periodo=tudo")
confere "$(tem '<meta name="mobile-web-app-capable" content="yes">' "$r")" "meta mobile-web-app-capable (o apple-... sozinho está obsoleto)"
confere "$(tem '<link rel="icon" href="' "$r")" "telas com ícone na aba (sem /favicon.ico 404 no painel avulso)"
confere "$(tem '<option value="" selected>Escolha um site antes</option>' "$r")" "filtro Página sem site diz o que fazer"
confere "$(tem '<p class="suave barra-vendas"><span>Vendas só pelo webhook' "$r")" "aviso da Kiwify num bloco só (sem o ponto solto depois do link)"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=gestor&periodo=tudo")
confere "$(tem '<details class="ajuda-tabela"><summary>' "$r")" "ajuda do gestor recolhida em Como ler esta tabela"
confere "$(tem '<summary title="Colunas: escolher o que aparece na tabela">' "$r")" "Colunas com nome na dica"
r=$(curl -s -b "$JAR" "$URL/configuracoes.php")
confere "$(tem '\-\-marca-fundo:#1A66E0' "$r")" "botão com cor de fundo que passa no contraste (token --marca-fundo)"

r=$(curl -s -b "$JAR" "$URL/index.php?aba=geral&periodo=tudo")
confere "$(tem '<span>BIO</span></a>' "$r")" "barra lateral: BIO em maiúsculas (como CMS e UTM)"
confere "$(tem '.sel-painel.multi-painel label, .resumo-filtros .multi-painel label, .multi-painel label{ flex-direction:row;' "$r")" "lista de várias opções com a caixa ao lado do nome"
r=$(curl -s -b "$JAR" "$URL/usuarios.php")
confere "$(tem 'value="financeiro"[^>]*> DRE</label>' "$r")" "em Usuários, o acesso do antigo Financeiro aparece como DRE"

echo "App da Meta e Conectar com Facebook"
# App ficticio da tests/meta-falsa.php: nada vai para a Meta de verdade
APP_ID=1234567890
APP_SEGREDO=0123456789abcdef0123456789abcdef
r=$(curl -s -b "$JAR" "$URL/meta-api.php")
csrf=$(grep -o 'name="csrf" value="[a-f0-9]*"' < <(printf '%s\n' "$r") | head -1 | grep -o '[a-f0-9]\{32\}')
confere "$(tem 'Para usar o botão <strong>Conectar com Facebook</strong>, cadastre antes o app da Meta' "$r")" "sem o app da Meta, a tela diz o que falta para o Conectar com Facebook"
confere "$(tem "<code>$URL/meta-conectar.php</code>" "$r")" "tela mostra o endereço de volta do login para cadastrar no app"
app() { curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=app_salvar" --data-urlencode "app_id=$1" --data-urlencode "app_segredo=$2" "$URL/meta-api.php"; }
r=$(app "$APP_ID" "segredo-curto")
confere "$(tem 'A chave secreta do app tem 32 letras e números' "$r")" "chave secreta com formato errado é recusada"
r=$(app "$APP_ID" "$APP_SEGREDO")
confere "$(tem 'App da Meta salvo' "$r")" "salvar o app da Meta"
confere "$(grep -q "$APP_SEGREDO" < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "a chave secreta do app não volta para a tela"
confere "$(tem '<button type="submit">Conectar com Facebook</button>' "$r")" "com o app, aparece o botão Conectar com Facebook"
r=$(app "$APP_ID" "")
confere "$(tem 'App da Meta salvo' "$r")" "salvar o app de novo com a chave em branco mantém a chave"
confere "$(grep -q "$APP_SEGREDO" "$DADOS/config.php"; echo $?)" "a chave secreta continua na configuração (fora da pasta pública)"
r=$(curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=remover" "$URL/meta-api.php")

destino=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$JAR" --data-urlencode "csrf=errado" "$URL/meta-conectar.php")
confere "$(tem 'meta-api.php$' "$destino")" "Conectar com Facebook sem o token do formulário volta para a tela"
destino=$(curl -s -o /dev/null -w '%{redirect_url}' "$URL/meta-conectar.php?concluir=1&code=codigo-bom&state=x")
confere "$(tem 'entrar.php' "$destino")" "concluir o login do Facebook exige login no painel"
conectar() { curl -s -o /dev/null -w '%{redirect_url}' -b "$JAR" --data-urlencode "csrf=$csrf" "$URL/meta-conectar.php"; }
destino=$(conectar)
confere "$(tem "^https://www.facebook.com/v23.0/dialog/oauth?client_id=$APP_ID&redirect_uri=" "$destino")" "Conectar com Facebook manda para o login da Meta com o ID do app"
confere "$(tem 'scope=email%2Cads_read%2Cads_management' "$destino")" "o login pede o e-mail e as permissões de anúncios"
estado=$(printf '%s' "$destino" | grep -o 'state=[a-f0-9]*' | cut -d= -f2)
confere "$([ ${#estado} -eq 32 ]; echo $?)" "o login leva um estado aleatório"
volta=$(curl -s -D "$DADOS/volta.txt" "$URL/meta-conectar.php?code=codigo-bom&state=$estado")
confere "$(tem "http-equiv=\"refresh\" content=\"0;url=meta-conectar.php?concluir=1&amp;code=codigo-bom&amp;state=$estado\"" "$volta")" "a volta da Meta (sem o cookie Strict) repassa para o painel"
confere "$(grep -qi '^set-cookie' "$DADOS/volta.txt"; [ $? -ne 0 ]; echo $?)" "a volta da Meta não abre sessão (não derruba o login)"
volta=$(curl -s "$URL/meta-conectar.php?code=%3Cscript%3E&state=$estado")
confere "$(grep -q 'script' < <(printf '%s\n' "$volta"); [ $? -ne 0 ]; echo $?)" "a volta só repassa código com cara de código"
concluir() { curl -s -o /dev/null -b "$JAR" "$URL/meta-conectar.php?concluir=1&$1"; curl -s -b "$JAR" "$URL/meta-api.php"; }
r=$(concluir "code=codigo-bom&state=outro")
confere "$(tem 'O login do Facebook expirou ou não começou neste painel' "$r")" "estado diferente do guardado é recusado"
confere "$(grep -q 'TokenGerenciaLongo' "$DADOS/config.php"; [ $? -ne 0 ]; echo $?)" "nada é salvo com o estado errado"
estado=$(conectar | grep -o 'state=[a-f0-9]*' | cut -d= -f2)
r=$(concluir "error=access_denied&state=$estado")
confere "$(tem 'A conexão com o Facebook foi cancelada' "$r")" "login cancelado na Meta não muda nada"
estado=$(conectar | grep -o 'state=[a-f0-9]*' | cut -d= -f2)
r=$(concluir "code=codigo-ruim&state=$estado")
confere "$(tem 'A Meta não trocou o código do login pelo token' "$r")" "código que a Meta recusa não salva nada"
estado=$(conectar | grep -o 'state=[a-f0-9]*' | cut -d= -f2)
r=$(concluir "code=codigo-bom&state=$estado")
confere "$(tem 'Login feito como pessoa.teste@example.com' "$r")" "login com o Facebook traz o e-mail de quem conectou"
confere "$(tem '<option value="999888777666">OUTRA CONTA · 999888777666</option>' "$r")" "com mais de uma conta de anúncios, a tela pede para escolher"
confere "$(grep -q 'TokenGerenciaLongo' "$DADOS/config.php"; [ $? -ne 0 ]; echo $?)" "antes da escolha, o token fica só na sessão"
confere "$(grep -q 'TokenGerencia' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "o token do login não aparece na tela"
r=$(concluir "code=codigo-bom&state=$estado")
confere "$(tem 'O login do Facebook expirou ou não começou neste painel' "$r")" "o mesmo estado não serve duas vezes"
estado=$(conectar | grep -o 'state=[a-f0-9]*' | cut -d= -f2)
r=$(concluir "code=codigo-bom&state=$estado")
escolher() { curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=escolher_conta" --data-urlencode "conta=$1" "$URL/meta-api.php"; }
r=$(escolher 111222333444)
confere "$(tem 'Escolha uma das contas de anúncios da lista' "$r")" "conta fora da lista do login é recusada"
r=$(escolher 587364236934346)
confere "$(tem 'Conectado com o Facebook. Conta PRODUTO EXEMPLO conferida e salva. Este token também pode gerenciar anúncios' "$r")" "escolher a conta confere e salva o token do login"
confere "$(tem 'Pessoa Teste · pessoa.teste@example.com' "$r")" "a tela mostra quem conectou (nome e e-mail)"
confere "$(tem 'Vence em [0-9/]*: conecte de novo antes disso' "$r")" "token de usuário mostra quando vence"
confere "$(grep -q 'TokenGerenciaLongo' "$DADOS/config.php"; echo $?)" "o token longo (não o curto) fica na configuração"
estado=$(conectar | grep -o 'state=[a-f0-9]*' | cut -d= -f2)
r=$(concluir "code=codigo-bom&state=$estado")
confere "$(tem 'Conectado com o Facebook. Conta PRODUTO EXEMPLO conferida e salva' "$r")" "conectar de novo usa a conta já salva, sem perguntar"

echo "Webhook da Meta (comentários e mensagens)"
r=$(curl -s -b "$JAR" "$URL/meta-api.php")
confere "$(tem "<code>$URL/meta-webhook.php</code>" "$r")" "tela mostra a URL de callback do webhook"
code=$(curl -s -o /dev/null -w '%{http_code}' "$URL/meta-webhook.php?hub.mode=subscribe&hub.verify_token=&hub.challenge=123")
confere "$([ "$code" = "403" ]; echo $?)" "sem token de verificação gerado, a Meta não confirma a URL ($code)"
r=$(curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=webhook_token" "$URL/meta-api.php")
confere "$(tem 'Token de verificação gerado' "$r")" "gerar o token de verificação"
VERIFICAR=$(grep -o '<code>[a-f0-9]\{40\}</code>' < <(printf '%s\n' "$r") | head -1 | grep -o '[a-f0-9]\{40\}')
code=$(curl -s -o /dev/null -w '%{http_code}' "$URL/meta-webhook.php?hub.mode=subscribe&hub.verify_token=errado&hub.challenge=123")
confere "$([ "$code" = "403" ]; echo $?)" "token de verificação errado é recusado ($code)"
r=$(curl -s "$URL/meta-webhook.php?hub.mode=subscribe&hub.verify_token=$VERIFICAR&hub.challenge=1158201444")
confere "$([ "$r" = "1158201444" ]; echo $?)" "token certo: o painel devolve o hub.challenge"
r=$(curl -s "$URL/meta-webhook.php?hub.mode=subscribe&hub.verify_token=$VERIFICAR&hub.challenge=%3Cb%3E")
confere "$(grep -q '<b>' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "o hub.challenge só volta se for número ou texto simples"
assina() { printf '%s' "$1" | "$PHP" $PHP_FLAGS -r 'echo hash_hmac("sha256", stream_get_contents(STDIN), $argv[1]);' "$APP_SEGREDO"; }
aviso() { curl -s -w ' %{http_code}' -H 'Content-Type: application/json' -H "X-Hub-Signature-256: sha256=$2" --data-binary "$1" "$URL/meta-webhook.php"; }
AGORA=$(date +%s)
IG='{"object":"instagram","entry":[{"id":"17841400000000000","time":'$AGORA',"changes":[{"field":"comments","value":{"id":"18000000000000001","text":"Quanto custa? <script>alert(1)</script>","from":{"id":"6000000000000001","username":"cliente.teste"},"media":{"id":"17900000000000001","media_product_type":"FEED"}}}],"messaging":[{"sender":{"id":"6000000000000002"},"recipient":{"id":"17841400000000000"},"timestamp":'$AGORA'000,"message":{"mid":"aWdfZAG1faWRfdGVzdGU","text":"texto-privado-xyz"},"referral":{"source":"ADS","type":"OPEN_THREAD","ad_id":"222222"}},{"sender":{"id":"17841400000000000"},"recipient":{"id":"6000000000000002"},"timestamp":'$AGORA'000,"message":{"mid":"eco1","text":"resposta da marca","is_echo":true}}]}]}'
FB='{"object":"page","entry":[{"id":"300300","time":'$AGORA',"changes":[{"field":"feed","value":{"item":"comment","verb":"add","comment_id":"300300_400400","post_id":"300300_500500","message":"Tem em PDF?","created_time":'$AGORA',"from":{"id":"7000000000000003","name":"Pessoa Comentario"}}}],"messaging":[{"sender":{"id":"7000000000000001"},"recipient":{"id":"300300"},"timestamp":'$AGORA'000,"message":{"mid":"m_teste1","text":"texto-privado-xyz"}},{"sender":{"id":"7000000000000002"},"recipient":{"id":"300300"},"timestamp":'$AGORA'000,"message":{"mid":"m_teste2","text":"oi"}},{"sender":{"id":"7000000000000001"},"recipient":{"id":"300300"},"timestamp":'$AGORA'000,"read":{"watermark":1}}]}]}'
r=$(aviso "$IG" "")
confere "$(tem ' 403$' "$r")" "aviso sem assinatura é recusado"
r=$(aviso "$IG" "$(printf '0%.0s' $(seq 64))")
confere "$(tem ' 403$' "$r")" "aviso com assinatura errada é recusado"
r=$(aviso "$IG" "$(assina "$IG")")
confere "$(tem '"gravadas":2} 200$' "$r")" "aviso assinado do Instagram grava o comentário e a mensagem (o eco da marca não)"
r=$(aviso "$IG" "$(assina "$IG")")
confere "$(tem '"gravadas":0} 200$' "$r")" "o mesmo aviso de novo não duplica"
r=$(aviso "$FB" "$(assina "$FB")")
confere "$(tem '"gravadas":3} 200$' "$r")" "aviso da página grava o comentário e as mensagens (a leitura não)"
confere "$(cat "$DADOS"/track.sqlite* | grep -c 'texto-privado-xyz' | grep -qx 0; echo $?)" "o texto das mensagens privadas não é gravado"
r=$(curl -s -b "$JAR" "$URL/meta-interacoes.php")
confere "$(tem '<h1>Comentários e mensagens</h1>' "$r")" "tela Comentários e mensagens abre"
confere "$(tem '<b>@cliente.teste</b>' "$r")" "comentário do Instagram com o @ de quem comentou"
confere "$(tem 'Quanto custa? &lt;script&gt;alert(1)&lt;/script&gt;' "$r")" "texto do comentário escapado (sem XSS)"
confere "$(tem '<b>Pessoa Comentario</b>' "$r")" "comentário da página com o nome que veio no aviso"
confere "$(tem 'campanha=120120">TL 1</a><small class="suave">cv 05</small>' "$r")" "mensagem vinda de anúncio mostra a campanha e o anúncio de origem"
confere "$(tem 'mensagem (o texto não é guardado)' "$r")" "a tela diz que o texto da mensagem não é guardado"
r=$(curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=perfis" "$URL/meta-interacoes.php")
confere "$(tem 'Nome e foto de 1 de [0-9] pessoa(s) atualizados' "$r")" "buscar nome e foto de quem mandou mensagem (pelo token da página)"
confere "$(tem '<b>Cliente Teste</b>' "$r")" "a pessoa aparece com o nome da Meta"
confere "$(tem 'src="meta-foto.php?p=7000000000000001"' "$r")" "e com a foto, pelo próprio painel"
code=$(curl -s -o "$DADOS/foto.bin" -w '%{http_code} %{content_type}' -b "$JAR" "$URL/meta-foto.php?p=7000000000000001")
confere "$([ "$code" = "200 image/jpeg" ]; echo $?)" "a foto passa pelo painel sem ser gravada ($code)"
code=$(curl -s -o /dev/null -w '%{http_code}' "$URL/meta-foto.php?p=7000000000000001")
confere "$([ "$code" = "403" ]; echo $?)" "a foto exige login ($code)"
code=$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR" "$URL/meta-foto.php?p=7000000000000002")
confere "$([ "$code" = "404" ]; echo $?)" "sem foto da Meta, nada ($code)"
r=$(curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=perfis" "$URL/meta-interacoes.php")
confere "$(tem 'Nada para buscar' "$r")" "nome e foto não são buscados de novo antes de 2 dias"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=organico&periodo=tudo")
confere "$(tem '<a href="meta-interacoes.php">Comentários e mensagens</a>: 5 recebido(s)' "$r")" "aba Orgânico leva aos comentários e mensagens"
r=$(curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=app_remover" "$URL/meta-api.php")
confere "$(tem 'App da Meta removido do painel' "$r")" "remover o app da Meta"
r=$(aviso "$FB" "$(assina "$FB")")
confere "$(tem ' 403$' "$r")" "sem o app (sem a chave secreta), nenhum aviso é gravado"
code=$(curl -s -o /dev/null -w '%{http_code}' "$URL/meta-interacoes.php")
confere "$([ "$code" = "302" ]; echo $?)" "tela Comentários e mensagens exige login ($code)"

echo "Histórico (vendas e gasto de antes dos 89 dias)"
# A retencao (LGPD) apaga visitas e eventos; as vendas ficam (sao o historico do faturamento)
# shellcheck disable=SC2086
ret=$(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r 'require "lib/util.php"; $db = track_db(); $velha = gmdate("Y-m-d H:i:s", time() - 500 * 86400);
$db->prepare("INSERT INTO vendas (pedido, status, produto, valor, recebida_em, atualizada_em) VALUES (?, ?, ?, ?, ?, ?)")->execute(["retencao-1", "paid", "Drive", 6700, $velha, $velha]);
limpar_antigos(); echo (int)$db->query("SELECT COUNT(*) FROM vendas WHERE pedido = \"retencao-1\"")->fetchColumn();')
confere "$([ "$ret" = "1" ]; echo $?)" "a retenção (LGPD) não apaga vendas: são o histórico do faturamento ($ret)"
# Venda de 200 dias atras na Kiwify falsa (a busca normal le 89 dias) e o historico zerado; a Meta
# falsa tem um gasto de 150 dias atras (tests/meta-falsa.php)
# shellcheck disable=SC2086
(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r '$arq = getenv("TRACK_DADOS") . DIRECTORY_SEPARATOR . "kiwify-falsa-vendas.json";
$v = json_decode(file_get_contents($arq), true); $antiga = gmdate("Y-m-d\TH:i:s.000\Z", time() - 200 * 86400);
$v[] = ["id" => "historico-1", "reference" => "RefHist1", "type" => "product", "parent_order_id" => null, "status" => "paid", "payment_method" => "pix",
    "created_at" => $antiga, "updated_at" => $antiga, "approved_date" => $antiga, "product" => ["name" => "Produto Exemplo"], "payment" => ["charge_amount" => 6700, "net_amount" => 6000]];
file_put_contents($arq, json_encode($v));
require "lib/util.php"; require "lib/kiwify_api.php"; require "lib/meta_api.php";
kiwify_historico_zerar(); meta_historico_zerar(); definir_ajuste("historico_tentativa", null);
definir_ajuste("kiwify_api_pausa_ate", null); // a pausa que o teste do 429 deixou
track_db()->exec("DELETE FROM limites WHERE chave LIKE \"kiwify-api:%\"");')
# A chave da Kiwify saiu la em cima (API da Kiwify): volta para o historico ter de onde buscar
r=$(curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=salvar" --data-urlencode "client_id=$CID" \
    --data-urlencode "client_secret=SegredoLeitura0000000000000000" --data-urlencode "account_id=ContaCerta123" "$URL/kiwify-api.php")
confere "$(tem 'em segundo plano, o histórico inteiro' "$r")" "chave da Kiwify de volta: o aviso conta do histórico"
r=$(curl -s -b "$JAR" "$URL/kiwify-api.php")
confere "$(tem 'Histórico de vendas: começa na próxima busca' "$r")" "tela da API Kiwify mostra o histórico ainda por buscar"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=vendas&periodo=tudo")
confere "$(tem 'id="sync" data-sync="1"' "$r")" "histórico pendente: o painel pede a busca em segundo plano"
r=$(curl -s -b "$JAR" -X POST -H "X-CSRF: $csrf" "$URL/sincronizar.php")
confere "$(tem '"buscou":true' "$r")" "histórico roda na busca em segundo plano ($r)"
# shellcheck disable=SC2086
hist=$(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r 'require "lib/util.php"; $db = track_db();
echo $db->query("SELECT fonte FROM vendas WHERE pedido = \"historico-1\"")->fetchColumn(), "|",
    (int)$db->query("SELECT COUNT(*) FROM meta_gasto WHERE anuncio_id = \"222222\" AND gasto = 3000 AND dia < date(\"now\", \"-100 days\")")->fetchColumn(), "|",
    ajuste("kiwify_hist_fim") ? "fim" : "pendente", "|", ajuste("meta_hist_fim") ? "fim" : "pendente";')
confere "$([ "$hist" = "api|1|fim|fim" ]; echo $?)" "histórico: venda de 200 dias atrás pela Kiwify e gasto de 150 dias atrás pela Meta, até o começo ($hist)"
r=$(curl -s -b "$JAR" "$URL/index.php?aba=vendas&periodo=tudo")
confere "$(tem 'RefHist1' "$r")" "venda antiga do histórico aparece em Tudo"
confere "$(grep -q 'data-sync="1"' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "histórico completo: a tela não pede outra busca"
confere "$(tem 'Histórico completo: vendas desde' "$(curl -s -b "$JAR" "$URL/kiwify-api.php")")" "tela da API Kiwify: histórico completo, com a venda mais antiga"
confere "$(tem 'Histórico completo: gasto desde' "$(curl -s -b "$JAR" "$URL/meta-api.php")")" "tela da API Meta: histórico de gasto completo"
# shellcheck disable=SC2086
pend=$(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r 'require "lib/util.php"; require "lib/historico.php"; echo historico_pendente() ? "sim" : "nao";')
confere "$([ "$pend" = "nao" ]; echo $?)" "histórico completo não roda de novo ($pend)"

echo "GA4 (conta de serviço e conferência)"
destino=$(curl -s -o /dev/null -w '%{redirect_url}' "$URL/ga4.php")
confere "$(tem 'entrar.php' "$destino")" "tela do GA4 exige login"
r=$(curl -s -b "$JAR" "$URL/ga4.php")
confere "$(tem 'Conectar o Google Analytics 4' "$r")" "tela do GA4 abre com o passo a passo e o formulário"
confere "$(tem '<span aria-hidden="true">/</span><b>Google Analytics 4</b>' "$r")" "o GA4 abre dentro de Integrações, na aba Rastreio"
csrf=$(grep -o 'name="csrf" value="[a-f0-9]*"' < <(printf '%s\n' "$r") | head -1 | grep -o '[a-f0-9]\{32\}')
# Chave de teste (RSA 2048) e o arquivo JSON no formato do Google Cloud
openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:2048 -out "$DADOS/ga4-chave.pem" 2>/dev/null
openssl pkey -in "$DADOS/ga4-chave.pem" -pubout -out "$DADOS/ga4-publica.pem" 2>/dev/null
# shellcheck disable=SC2086
conta_ga4() { "$PHP" $PHP_FLAGS -r 'echo json_encode(["type" => "service_account", "project_id" => "projeto-teste", "private_key_id" => "abc",
    "private_key" => file_get_contents($argv[1]), "client_email" => $argv[2], "token_uri" => "https://oauth2.googleapis.com/token"]);' \
    "$(cygpath -w "$DADOS/ga4-chave.pem" 2>/dev/null || echo "$DADOS/ga4-chave.pem")" "$1"; }
CONTA_GA4=$(conta_ga4 painel-ga4@projeto-teste.iam.gserviceaccount.com)
salvar_ga4() { curl -s -b "$JAR" --data-urlencode "csrf=$1" --data-urlencode "acao=salvar" --data-urlencode "conta=$2" \
    --data-urlencode "prop1_nome=Site" --data-urlencode "prop1_id=$3" --data-urlencode "prop2_nome=App" --data-urlencode "prop2_id=${4:-}" "$URL/ga4.php"; }
confere "$(tem 'Sessão expirada' "$(salvar_ga4 "" "$CONTA_GA4" 111111111)")" "salvar sem o token é recusado"
confere "$(tem 'Cole o conteúdo inteiro do arquivo' "$(salvar_ga4 "$csrf" '{nao e json' 111111111)")" "texto que não é o JSON da chave é recusado"
confere "$(tem 'não é de conta de serviço' "$(salvar_ga4 "$csrf" '{"type":"authorized_user"}' 111111111)")" "JSON de outro tipo de credencial é recusado"
confere "$(tem 'é o ID da métrica do fluxo de dados' "$(salvar_ga4 "$csrf" "$CONTA_GA4" G-Z3QNRRZJES)")" "ID da métrica (G-...) no lugar do ID da propriedade é explicado"
r=$(salvar_ga4 "$csrf" "$CONTA_GA4" 999999999)
confere "$(tem 'não tem acesso à propriedade 999999999' "$r")" "propriedade sem acesso: explica como dar o papel Leitor"
confere "$(tem 'Nada foi salvo' "$r")" "propriedade sem acesso não salva nada"
confere "$(tem 'Google Analytics Data API está desligada' "$(salvar_ga4 "$csrf" "$CONTA_GA4" 888888888)")" "API desligada no projeto: explica onde ativar"
confere "$(tem 'O Google recusou a chave' "$(salvar_ga4 "$csrf" "$(conta_ga4 recusada@projeto-teste.iam.gserviceaccount.com)" 111111111)")" "chave apagada no Google Cloud é recusada"
r=$(salvar_ga4 "$csrf" "$CONTA_GA4" 111111111 222222222)
confere "$(tem 'Conta de serviço conferida e salva' "$r")" "conta de serviço com acesso é conferida e salva"
confere "$(tem 'Site: 1.234 eventos' "$r")" "o teste mostra os eventos dos últimos 7 dias de cada propriedade"
confere "$(grep -q 'PRIVATE KEY' < <(printf '%s\n' "$r"); [ $? -ne 0 ]; echo $?)" "a chave privada não volta para a tela"
confere "$(tem 'painel-ga4@projeto-teste.iam.gserviceaccount.com' "$r")" "a tela mostra o e-mail da conta de serviço (para dar acesso no GA4)"
r=$(curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=atualizar" "$URL/ga4.php?periodo=7d")
confere "$(tem 'Números do GA4 atualizados' "$r")" "Atualizar agora busca os três relatórios das duas propriedades"
# shellcheck disable=SC2086
ga4=$(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r 'require "lib/util.php"; $db = track_db();
echo valor($db, "SELECT SUM(n) FROM ga4_eventos WHERE host = \"site.test\" AND evento = \"page_view\""), "|",
    valor($db, "SELECT visualizacoes FROM ga4_paginas WHERE host = \"site.test\" AND pagina = \"/\""), "|",
    valor($db, "SELECT valor FROM ga4_eventos WHERE host = \"app.site.test\" AND evento = \"purchase\""), "|",
    valor($db, "SELECT sessoes FROM ga4_origens WHERE origem = \"metaads\""), "|", ajuste("ga4_api_token") ? "token" : "sem";')
confere "$([ "$ga4" = "140|90|134|70|token" ]; echo $?)" "GA4 gravado: www. e /index.html juntam como no painel, valor da compra e origem em minúsculas ($ga4)"
confere "$(tem '<th>site.test</th>' "$r")" "conferência por endereço mostra o site"
confere "$(tem '<code>begin_checkout</code> × <code>CliqueCheckout</code>' "$r")" "conferência compara begin_checkout com o CliqueCheckout do painel"
confere "$(tem '<code>baixar_arquivo</code></td><td><span class="selo alerta">Personalizado' "$r")" "mapa de eventos marca evento próprio do site como personalizado"
confere "$(tem '<code>purchase</code></td><td><span class="selo neutro">Recomendado' "$r")" "mapa de eventos reconhece o purchase como recomendado"
confere "$(tem 'R$ 134,00' "$r")" "compras do GA4 com o valor"
confere "$(tem 'customEvent:formato' "$r")" "dimensões personalizadas da propriedade aparecem"
confere "$(tem '<span class="selo alerta">sim</span>' "$r")" "limiar do Google (thresholding) aparece na propriedade do app"
confere "$(tem 'Os números acabaram de ser buscados' "$(curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=atualizar" "$URL/ga4.php")")" "segundo Atualizar no mesmo minuto não chama o Google de novo"
# M1: a busca em segundo plano (sincronizar.php) usa as chaves de Integrações (GA4, Kiwify, Meta, Instagram).
# Quem só tem o UTM não pode disparar essas chamadas; quem tem Integrações pode.
rr=$(curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=adicionar" --data-urlencode "usuario=restrito" --data-urlencode "senha=senha-restrita-1" --data-urlencode "senha2=senha-restrita-1" --data-urlencode "acessos[]=utm" "$URL/usuarios.php")
confere "$(tem 'Acesso criado para restrito' "$rr")" "M1: conta de teste só com o acesso UTM criada"
JR="$DADOS/jr"
# Os testes de login errado acima esgotaram o limite de erros desta conexão: zera para a conta de teste entrar
# shellcheck disable=SC2086
(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r 'require "lib/util.php"; track_db()->exec("DELETE FROM limites WHERE chave LIKE \"login%\"");')
rr=$(curl -s -c "$JR" -b "$JR" "$URL/entrar.php")
cr=$(grep -o 'name="csrf" value="[a-f0-9]*"' < <(printf '%s\n' "$rr") | head -1 | grep -o '[a-f0-9]\{32\}')
curl -s -o /dev/null -c "$JR" -b "$JR" --data-urlencode "csrf=$cr" --data-urlencode "usuario=restrito" --data-urlencode "senha=senha-restrita-1" "$URL/entrar.php"
cr=$(curl -s -b "$JR" "$URL/conta.php" | grep -o 'name="csrf" value="[a-f0-9]*"' | head -1 | grep -o '[a-f0-9]\{32\}')
confere "$([ -n "$cr" ]; echo $?)" "M1: a conta restrita entrou e tem o token do formulário"
# shellcheck disable=SC2086
(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r 'require "lib/util.php"; definir_ajuste("ga4_sync_tentativa", null); definir_ajuste("ga4_sync_rodando", null); definir_ajuste("kiwify_sync_tentativa", null);')
pa=$(curl -s -b "$JAR" "$URL/index.php?aba=vendas&periodo=tudo")
pr=$(curl -s -b "$JR" "$URL/index.php?aba=vendas&periodo=tudo")
confere "$(tem 'data-sync="1"' "$pa")" "M1: com a busca vencida, a tela de quem tem Integrações pede a busca em segundo plano"
confere "$(grep -q 'data-sync="1"' < <(printf '%s\n' "$pr"); [ $? -ne 0 ]; echo $?)" "M1: a tela de quem não tem Integrações não pede a busca (sem 403 a cada carga)"
cod=$(curl -s -o /dev/null -w '%{http_code}' -b "$JR" -X POST -H "X-CSRF: $cr" "$URL/sincronizar.php")
confere "$([ "$cod" = "403" ]; echo $?)" "M1: a busca em segundo plano é recusada para quem não tem Integrações ($cod)"
cod=$(curl -s -o /dev/null -w '%{http_code}' -b "$JR" --data-urlencode "csrf=$cr" --data-urlencode "volta=./" "$URL/sincronizar.php")
# shellcheck disable=SC2086
kw=$(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r 'require "lib/util.php"; echo ajuste("kiwify_sync_tentativa") ? "buscou" : "nao-buscou";')
confere "$([ "$cod" = "302" ] && [ "$kw" = "nao-buscou" ]; echo $?)" "M1: o botão Atualizar vendas volta sem buscar na Kiwify para quem não tem Integrações ($cod, $kw)"
# shellcheck disable=SC2086
m1=$(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r 'require "lib/util.php"; echo ajuste("ga4_sync_tentativa") ? "chamou" : "nao-chamou";')
confere "$([ "$m1" = "nao-chamou" ]; echo $?)" "M1: a conta restrita não chamou o GA4 ($m1)"
rr=$(curl -s -b "$JAR" -X POST -H "X-CSRF: $csrf" "$URL/sincronizar.php")
confere "$(tem '"buscou":true' "$rr")" "M1: a conta com Integrações busca ($rr)"
# shellcheck disable=SC2086
m1=$(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r 'require "lib/util.php"; echo ajuste("ga4_sync_tentativa") ? "chamou" : "nao-chamou";')
confere "$([ "$m1" = "chamou" ]; echo $?)" "M1: a conta autorizada chamou o GA4 ($m1)"
rr=$(curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=remover" --data-urlencode "usuario=restrito" "$URL/usuarios.php")
confere "$(tem 'Acesso de restrito removido' "$rr")" "M1: conta de teste removida"
r=$(curl -s -b "$JAR" "$URL/integracoes.php?aba=rastreio")
confere "$(tem 'data-integracao="ga4"><a href="ga4.php">' "$r")" "aba Rastreio de Integrações mostra o GA4"
confere "$(tem 'Site 111111111 · App 222222222' "$r")" "cartão do GA4 conectado mostra as propriedades"
r=$(curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=remover" "$URL/ga4.php")
confere "$(tem 'Conexão removida e números do GA4 apagados' "$r")" "remover desliga o GA4"
# shellcheck disable=SC2086
ga4=$(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r 'require "lib/util.php"; $db = track_db();
echo (int)valor($db, "SELECT COUNT(*) FROM ga4_eventos") + (int)valor($db, "SELECT COUNT(*) FROM ga4_paginas"), "|", isset(track_config()["ga4"]) ? "chave" : "sem", "|", ajuste("ga4_api_token") ? "token" : "sem";')
confere "$([ "$ga4" = "0|sem|sem" ]; echo $?)" "remover apaga a chave, o token e os números do GA4 ($ga4)"

echo "Navegação"
# Origem da visita, pelo utm_source e pelo site de onde veio
caso() { # source medium campaign referrer esperado
  # shellcheck disable=SC2086
  local v=$(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r 'require "lib/util.php"; require "lib/layout.php"; require "lib/navegacao.php"; echo implode("|", navegacao_origem($argv[1], $argv[2], $argv[3], $argv[4], "site.test"));' -- "$1" "$2" "$3" "$4")
  confere "$([ "$v" = "$5" ]; echo $?)" "origem [$1|$2|$3|$4] é $5 ($v)"
}
caso "chatgpt.com" "" "" "" "ia|ChatGPT"
caso "" "" "" "chatgpt.com/" "ia|ChatGPT"
caso "" "" "" "www.perplexity.ai/search" "ia|Perplexity"
caso "" "" "" "gemini.google.com/app" "ia|Gemini"
caso "" "" "" "copilot.microsoft.com/" "ia|Copilot"
caso "" "" "" "claude.ai/" "ia|Claude"
caso "" "" "" "notchatgpt.com/" "outros|notchatgpt.com"
caso "" "" "" "www.google.com.br/" "busca|Google"
caso "" "" "" "com.google.android.googlequicksearchbox" "busca|Google"
caso "" "" "" "mail.google.com/" "outros|mail.google.com"
caso "" "" "" "google.com.golpe.example/" "outros|google.com.golpe.example"
caso "" "" "" "www.bing.com/search" "busca|Bing"
caso "" "" "" "duckduckgo.com/" "busca|DuckDuckGo"
caso "" "" "" "l.instagram.com/" "redes|Instagram"
caso "ig" "bio" "" "" "redes|Instagram"
caso "MetaAds" "conjunto" "TL 1" "l.instagram.com/" "campanha|metaads"
caso "google" "cpc" "" "" "campanha|google"
caso "newsletter" "email" "" "" "campanha|newsletter"
caso "" "" "" "" "direto|Sem origem"
caso "" "" "" "www.site.test/precos" "direto|Do próprio site"
caso "" "" "" "blog.exemplo.org/post" "outros|blog.exemplo.org"

# Visitas num dia só delas: A entra pelo ChatGPT e vê 3 páginas, volta 2 h depois direto;
# B vem do Google e vê 1 página. 3 visitas, 2 visitantes, 5 páginas.
# shellcheck disable=SC2086
(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r 'require "lib/util.php"; $db = track_db();
$i = $db->prepare("INSERT INTO eventos (visitante, em, dominio, pagina, nome, detalhe, referrer) VALUES (?, ?, ?, ?, ?, ?, ?)");
$a = str_repeat("a1", 16); $b = str_repeat("b2", 16);
foreach ([
  [$a, "2020-03-10 15:00:00", "site.test", "/nav-entrada", "PageView", null, "chatgpt.com/"],
  [$a, "2020-03-10 15:10:00", "site.test", "/nav-meio", "PageView", null, "site.test/nav-entrada"],
  [$a, "2020-03-10 15:35:00", "site.test", "/nav-fim", "PageView", null, "site.test/nav-meio"],
  [$a, "2020-03-10 15:36:00", "site.test", "/nav-fim", "Secao", "secao-nav-teste", null],
  [$a, "2020-03-10 15:37:00", "site.test", "/nav-fim", "WebMCP", "listCrew", null],
  [$a, "2020-03-10 17:40:00", "site.test", "/nav-volta", "PageView", null, null],
  [$b, "2020-03-10 16:00:00", "site.test", "/nav-busca", "PageView", null, "www.google.com/"],
] as $l) { $i->execute($l); }')
# shellcheck disable=SC2086
nv=$(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r 'require "lib/util.php"; require "lib/layout.php"; require "lib/navegacao.php";
$r = navegacao_visitas(track_db(), "2020-03-10 00:00:00", "2020-03-11 00:00:00", "site.test", "");
echo $r["visitas"], "|", $r["visitantes"], "|", $r["paginas"], "|", $r["uma"], "|", $r["tipos"]["ia"] ?? 0, "|", $r["tipos"]["busca"] ?? 0, "|", $r["tipos"]["direto"] ?? 0, "|", $r["entradas"]["site.test/nav-entrada"]["paginas"] ?? 0;')
confere "$([ "$nv" = "3|2|5|2|1|1|1|3" ]; echo $?)" "visitas, visitantes, páginas, visitas de uma página, origens e entrada ($nv)"
# shellcheck disable=SC2086
nv=$(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r 'require "lib/util.php"; require "lib/layout.php"; require "lib/navegacao.php";
$r = navegacao_visitas(track_db(), "2020-03-10 00:00:00", "2020-03-11 00:00:00", "site.test", "/nav-meio");
echo $r["visitas"], "|", $r["paginas"];')
confere "$([ "$nv" = "1|3" ]; echo $?)" "com uma página no filtro, contam as visitas que passaram por ela ($nv)"
JN="$DADOS/cookies-navegacao.txt"
r=$(curl -s -c "$JN" -b "$JN" "$URL/entrar.php")
cn=$(grep -o 'name="csrf" value="[a-f0-9]*"' < <(printf '%s\n' "$r") | head -1 | grep -o '[a-f0-9]\{32\}')
curl -s -o /dev/null -c "$JN" -b "$JN" --data-urlencode "csrf=$cn" --data-urlencode "usuario=kenio" --data-urlencode "senha=senha-de-teste-123" "$URL/entrar.php"
r=$(curl -s -b "$JN" "$URL/index.php?aba=navegacao&periodo=2020-03-10_2020-03-10&dominio=&pagina=")
confere "$(tem 'Páginas por visita' "$r")" "aba Navegação abre"
confere "$(tem 'site.test/nav-entrada' "$r")" "aba Navegação mostra a página de entrada"
confere "$(tem 'ChatGPT' "$r")" "aba Navegação mostra a fonte de IA"
confere "$(tem 'secao-nav-teste' "$r")" "aba Navegação mostra a seção alcançada"
confere "$(tem '<td>listCrew</td>' "$r")" "aba Navegação mostra a ferramenta WebMCP"
code=$(curl -s -o /dev/null -w '%{http_code}' "$URL/index.php?aba=navegacao")
confere "$([ "$code" = "302" ]; echo $?)" "aba Navegação exige login ($code)"

# WebMCP pelo coletor: só ferramenta da lista do config, e só com aceite
mcp() { curl -s -H "Origin: http://site.test" -H "X-Forwarded-For: 177.10.20.30" --data "{\"consentimento\":$1,\"evento\":\"WebMCP\",\"detalhe\":$2,\"url\":\"http://site.test/nav-mcp/\"}" "$URL/coletar.php"; }
confere "$(tem 'ferramenta invalida' "$(mcp true '"searchSite"')")" "WebMCP sem lista no config é recusado"
# shellcheck disable=SC2086
"$PHP" $PHP_FLAGS -r '$f = getenv("TRACK_DADOS") . "/config.php"; $c = require $f; $c["webmcp_ferramentas"] = ["searchSite", "listCrew"]; file_put_contents($f, "<?php\nreturn " . var_export($c, true) . ";\n");'
sleep 3
confere "$(tem '"vid":"[a-f0-9]*"' "$(mcp true '"searchSite"')")" "WebMCP com ferramenta da lista é aceito"
confere "$(tem 'ferramenta invalida' "$(mcp true '"MariaSouza"')")" "WebMCP com nome fora da lista é recusado"
confere "$(tem 'ferramenta invalida' "$(mcp true '"searchSite joao@exemplo.com"')")" "WebMCP com texto além do nome é recusado"
confere "$(tem 'ferramenta invalida' "$(mcp true '{"q":"texto digitado"}')")" "WebMCP com argumentos é recusado"
confere "$(tem 'ferramenta invalida' "$(mcp true '"joao@exemplo.com"')")" "WebMCP com e-mail é recusado"
confere "$(tem '"gravado":false' "$(mcp false '"listCrew"')")" "WebMCP sem aceite não grava"

# Secao, referrer e UTM: sem e-mail, documento ou token
sec() { curl -s -H "Origin: http://site.test" --data "{\"consentimento\":true,\"evento\":\"Secao\",\"detalhe\":\"$1\",\"url\":\"http://site.test/nav-secao/\"}" "$URL/coletar.php"; }
confere "$(tem '"ok":true' "$(sec 'preço-2')")" "Secao com nome curto é aceita"
confere "$(tem 'secao invalida' "$(sec 'joao@exemplo.com')")" "Secao com e-mail é recusada"
confere "$(tem 'secao invalida' "$(sec 'Maria Souza')")" "Secao com frase é recusada"
confere "$(tem 'secao invalida' "$(sec 'cpf-12345678909')")" "Secao com número de documento é recusada"
limpo() { # pagina referrer utm_content
  curl -s -o /dev/null -H "Origin: http://site.test" --data "{\"consentimento\":true,\"evento\":\"PageView\",\"url\":\"http://site.test/$1/\",\"referrer\":\"$2\",\"utms\":{\"utm_content\":\"$3\"}}" "$URL/coletar.php"
  # shellcheck disable=SC2086
  (cd "$RAIZ" && "$PHP" $PHP_FLAGS -r 'require "lib/util.php"; $s = track_db()->prepare("SELECT COALESCE(referrer, \"\") || \"|\" || COALESCE(utm_content, \"\") FROM eventos WHERE pagina = ? ORDER BY id DESC LIMIT 1"); $s->execute(["/" . $argv[1]]); echo $s->fetchColumn();' -- "$1")
}
nv=$(limpo nav-ref-fora "https://outro.example/u/joao@exemplo.com/reset/abc123?t=1" "lista joao@exemplo.com")
confere "$([ "$nv" = "outro.example|lista [email]" ]; echo $?)" "referrer de outro site fica só com o domínio, e e-mail na UTM é mascarado ($nv)"
nv=$(limpo nav-ref-dentro "http://site.test/precos?x=1" "bio")
confere "$([ "$nv" = "site.test/precos|bio" ]; echo $?)" "referrer do próprio site mantém o caminho, sem parâmetros ($nv)"
# shellcheck disable=SC2086
nv=$(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r 'require "lib/util.php"; $db = track_db();
echo valor($db, "SELECT COUNT(*) FROM limites WHERE chave LIKE \"coleta:%\" AND (chave LIKE \"%.%\" OR chave LIKE \"coleta:%:%\")"), "|", valor($db, "SELECT COUNT(*) > 0 FROM limites WHERE chave LIKE \"coleta:%\"");')
confere "$([ "$nv" = "0|1" ]; echo $?)" "o limite de pedidos não guarda o IP, só o HMAC ($nv)"

# 'guardar_ip' => false: visitante e evento sem IP
# shellcheck disable=SC2086
"$PHP" $PHP_FLAGS -r '$f = getenv("TRACK_DADOS") . "/config.php"; $c = require $f; $c["guardar_ip"] = false; file_put_contents($f, "<?php\nreturn " . var_export($c, true) . ";\n");'
sleep 3 # o opcache do servidor de teste confere o config.php a cada 2 s
rr=$(curl -s -H "Origin: http://site.test" -H "X-Forwarded-For: 177.10.20.30" --data '{"consentimento":true,"evento":"PageView","url":"http://site.test/nav-sem-ip/"}' "$URL/coletar.php")
# shellcheck disable=SC2086
nv=$(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r 'require "lib/util.php"; $db = track_db();
echo valor($db, "SELECT COUNT(*) FROM eventos WHERE pagina = \"/nav-sem-ip\" AND ip IS NULL"), "|", valor($db, "SELECT COUNT(*) FROM visitantes v JOIN eventos e ON e.visitante = v.id WHERE e.pagina = \"/nav-sem-ip\" AND v.ip IS NULL");')
confere "$([ "$nv" = "1|1" ]; echo $?)" "com guardar_ip desligado, o evento e o visitante ficam sem IP ($nv)"
# shellcheck disable=SC2086
"$PHP" $PHP_FLAGS -r '$f = getenv("TRACK_DADOS") . "/config.php"; $c = require $f; unset($c["guardar_ip"]); file_put_contents($f, "<?php\nreturn " . var_export($c, true) . ";\n");'

echo "Vendas da Stripe (webhook, moedas, negócios, leitura pela API)"
WH_REAL="whsec_TesteContaReal000000"
WH_TESTE="whsec_TesteContaSandbox000"
tela_stripe() { curl -s -b "$JAR" "$URL/stripe-api.php"; }
salvar_stripe() { # apelido modo whsec rk
  curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=salvar" --data-urlencode "apelido=$1" --data-urlencode "modo=$2" \
    --data-urlencode "whsec=$3" --data-urlencode "rk=$4" "$URL/stripe-api.php"
}
destino=$(curl -s -o /dev/null -w '%{redirect_url}' "$URL/stripe-api.php")
confere "$(tem 'entrar.php' "$destino")" "tela da Stripe exige login"
r=$(tela_stripe)
csrf=$(grep -o 'name="csrf" value="[a-f0-9]*"' < <(printf '%s\n' "$r") | head -1 | grep -o '[a-f0-9]\{32\}')
confere "$(tem 'Ligar uma conta da Stripe' "$r")" "tela da Stripe abre sem conta nenhuma"
r=$(curl -s -b "$JAR" --data-urlencode "acao=salvar" --data-urlencode "apelido=brasil" --data-urlencode "modo=real" --data-urlencode "whsec=$WH_REAL" "$URL/stripe-api.php")
confere "$(tem 'Sessão expirada' "$r")" "salvar conta sem CSRF é recusado"
r=$(salvar_stripe brasil real "$WH_REAL" "sk_live_NaoPodeEntrar000000")
confere "$(tem 'Essa é a chave secreta' "$r")" "chave secreta (sk_) é recusada"
confere "$(! grep -q 'NaoPodeEntrar' "$DADOS/config.php"; echo $?)" "a chave secreta não foi gravada"
r=$(salvar_stripe sandbox real "$WH_TESTE" "rk_test_Leitura0000000000")
confere "$(tem 'A chave é do modo de teste' "$r")" "chave de teste em conta marcada como real é recusada"
r=$(salvar_stripe sandbox teste "$WH_TESTE" "rk_test_SemFaturas00000000")
confere "$(tem 'não tem permissão de leitura para invoices' "$r")" "chave sem uma das leituras é recusada, com o motivo"
r=$(salvar_stripe brasil real "$WH_REAL" "")
confere "$(tem 'Conta salva' "$r")" "conta real salva só com o segredo do webhook"
r=$(salvar_stripe sandbox teste "$WH_TESTE" "rk_test_Leitura0000000000")
confere "$(tem 'Conta salva' "$r")" "conta de teste salva, com a chave de leitura conferida"
r=$(salvar_stripe sandbox real "" "rk_live_OutraChave0000000")
confere "$(tem 'já existe no outro modo' "$r")" "a mesma conta não troca de teste para real"
r=$(tela_stripe)
confere "$([ "$(tem "$WH_REAL" "$r")" != "0" ] && [ "$(tem 'rk_test_Leitura0000000000' "$r")" != "0" ]; echo $?)" "segredo e chave não voltam para a tela"
confere "$(tem 'stripe.php?conta=brasil' "$r")" "a tela mostra o endereço do webhook de cada conta"
confere "$(tem 'data-integracao="stripe"><a href="stripe-api.php">' "$(curl -s -b "$JAR" "$URL/integracoes.php?aba=vendas")")" "Integrações > Vendas mostra a Stripe"
confere "$(tem 'data-integracao="kiwify"><a href="kiwify-api.php">' "$(curl -s -b "$JAR" "$URL/integracoes.php?aba=vendas")")" "a Kiwify continua em Integrações > Vendas"
sleep 3 # o opcache do servidor de teste confere o config.php a cada 2 s

# enviar_stripe <conta> <segredo> <id> <tipo> <created> <livemode> <objeto JSON> [atraso em s]
enviar_stripe() {
  local corpo cab
  corpo="{\"id\":\"$3\",\"type\":\"$4\",\"created\":$5,\"livemode\":$6,\"data\":{\"object\":$7}}"
  # shellcheck disable=SC2086
  cab=$("$PHP" $PHP_FLAGS -r '$t = time() - (int)$argv[3]; echo "t=$t,v1=" . hash_hmac("sha256", $t . "." . $argv[1], $argv[2]);' -- "$corpo" "$2" "${8:-0}")
  curl -s -w ' %{http_code}' -H "Stripe-Signature: $cab" -H 'Content-Type: application/json' --data-binary "$corpo" "$URL/stripe.php?conta=$1"
}
sql() { # consulta no banco de teste
  # shellcheck disable=SC2086
  (cd "$RAIZ" && "$PHP" $PHP_FLAGS -r 'require "lib/util.php"; $st = track_db()->query($argv[1]); echo implode(";", array_map(fn($l) => implode("|", $l), $st->fetchAll(PDO::FETCH_NUM)));' -- "$1")
}
AGORA=$(date +%s)
sessao() { # id_cs pi valor moeda payment_status ref
  printf '{"id":"%s","object":"checkout.session","mode":"payment","payment_intent":"%s","amount_total":%s,"currency":"%s","payment_status":"%s","client_reference_id":"%s","created":%s,"payment_method_types":["card"],"metadata":{"negocio":"ozati"},"customer_details":{"email":"comprador@exemplo.test","name":"Fulana Compradora","phone":"+5511999990000","tax_ids":[{"type":"br_cpf","value":"123.456.789-09"}]}}' "$1" "$2" "$3" "$4" "$5" "$6" "$AGORA"
}
r=$(curl -s -H "Origin: http://site.test" --data '{"consentimento":true,"evento":"CliqueCheckout","url":"http://site.test/oferta/","utms":{"utm_source":"MetaAds","utm_campaign":"campanha-stripe|9988"}}' "$URL/coletar.php")
VS=$(grep -o '"vid":"[a-f0-9]*"' < <(printf '%s\n' "$r") | cut -d'"' -f4)
BR1=$(sessao cs_br1 pi_br1 9900 brl paid "trk_$VS")

code=$(curl -s -o /dev/null -w '%{http_code}' --data '{"id":"evt_x"}' "$URL/stripe.php?conta=brasil")
confere "$([ "$code" = "401" ]; echo $?)" "aviso sem assinatura é recusado ($code)"
r=$(enviar_stripe brasil "$WH_TESTE" evt_a checkout.session.completed "$AGORA" true "$BR1")
confere "$(tem ' 401$' "$r")" "assinatura com o segredo de outra conta é recusada"
r=$(enviar_stripe brasil "$WH_REAL" evt_a checkout.session.completed "$AGORA" true "$BR1" 900)
confere "$(tem ' 401$' "$r")" "assinatura certa, mas de 15 minutos atrás, é recusada"
r=$(enviar_stripe naoexiste "$WH_REAL" evt_a checkout.session.completed "$AGORA" true "$BR1")
confere "$(tem ' 401$' "$r")" "conta que não está no painel é recusada"
confere "$([ "$(sql 'SELECT COUNT(*) FROM stripe_vendas')" = "0" ]; echo $?)" "nenhum aviso recusado gravou venda"

r=$(enviar_stripe brasil "$WH_REAL" evt_a checkout.session.completed "$AGORA" true "$BR1")
confere "$(tem '"ok":true} 200$' "$r")" "venda paga no cartão é aceita"
nv=$(sql "SELECT status, valor, moeda, conta, negocio, fonte, visitante, utm_campaign FROM vendas WHERE pedido = 'stripe:brasil:pi_br1'")
confere "$([ "$nv" = "paid|9900|BRL|brasil|ozati|stripe|$VS|campanha-stripe|9988" ]; echo $?)" "entra em Vendas com moeda, negócio, conta, visitante e a campanha do clique ($nv)"
r=$(enviar_stripe brasil "$WH_REAL" evt_a checkout.session.completed "$AGORA" true "$BR1")
confere "$(tem '"ignorado":"repetido"} 200$' "$r")" "o mesmo evento reenviado é ignorado"
r=$(enviar_stripe brasil "$WH_REAL" evt_modo checkout.session.completed "$AGORA" false "$(sessao cs_m pi_modo 100 brl paid x)")
confere "$(tem '"ignorado":"modo"} 200$' "$r")" "evento de teste no endereço da conta real não entra"
r=$(enviar_stripe brasil "$WH_REAL" evt_outro customer.created "$AGORA" true '{"id":"cus_1","email":"comprador@exemplo.test"}')
confere "$(tem '"ignorado":"evento"} 200$' "$r")" "evento fora da lista é ignorado"

# Pix ou boleto: gerado nao conta; so conta pago
enviar_stripe brasil "$WH_REAL" evt_p1 checkout.session.completed "$AGORA" true "$(sessao cs_pix1 pi_pix1 5000 brl unpaid x)" >/dev/null
confere "$([ "$(sql "SELECT status FROM vendas WHERE pedido = 'stripe:brasil:pi_pix1'")" = "waiting_payment" ]; echo $?)" "Pix gerado fica aguardando pagamento"
enviar_stripe brasil "$WH_REAL" evt_p2 checkout.session.async_payment_succeeded "$AGORA" true "$(sessao cs_pix1 pi_pix1 5000 brl paid x)" >/dev/null
confere "$([ "$(sql "SELECT status FROM vendas WHERE pedido = 'stripe:brasil:pi_pix1'")" = "paid" ]; echo $?)" "Pix pago vira aprovada"
enviar_stripe brasil "$WH_REAL" evt_p3 checkout.session.completed "$AGORA" true "$(sessao cs_pix1 pi_pix1 5000 brl unpaid x)" >/dev/null
confere "$([ "$(sql "SELECT status FROM vendas WHERE pedido = 'stripe:brasil:pi_pix1'")" = "paid" ]; echo $?)" "aviso atrasado de Pix gerado não desfaz o pagamento"
enviar_stripe brasil "$WH_REAL" evt_b1 checkout.session.completed "$AGORA" true "$(sessao cs_bol pi_bol 7000 brl unpaid x)" >/dev/null
enviar_stripe brasil "$WH_REAL" evt_b2 checkout.session.async_payment_failed "$AGORA" true "$(sessao cs_bol pi_bol 7000 brl unpaid x)" >/dev/null
confere "$([ "$(sql "SELECT status FROM vendas WHERE pedido = 'stripe:brasil:pi_bol'")" = "refused" ]; echo $?)" "boleto que não foi pago vira recusada"

# Reembolso: parcial reduz o liquido; total tira da aprovada
enviar_stripe brasil "$WH_REAL" evt_r1 charge.refunded "$AGORA" true '{"id":"ch_br1","payment_intent":"pi_br1","amount_refunded":1000}' >/dev/null
nv=$(sql "SELECT status, valor, valor_liquido FROM vendas WHERE pedido = 'stripe:brasil:pi_br1'")
confere "$([ "$nv" = "paid|9900|8900" ]; echo $?)" "reembolso parcial mantém a venda e desconta do líquido ($nv)"
enviar_stripe brasil "$WH_REAL" evt_r2 charge.refunded "$AGORA" true '{"id":"ch_br1","payment_intent":"pi_br1","amount_refunded":9900}' >/dev/null
enviar_stripe brasil "$WH_REAL" evt_r3 charge.refunded "$AGORA" true '{"id":"ch_br1","payment_intent":"pi_br1","amount_refunded":1000}' >/dev/null
confere "$([ "$(sql "SELECT status FROM vendas WHERE pedido = 'stripe:brasil:pi_br1'")" = "refunded" ]; echo $?)" "reembolso total vira reembolsada, mesmo com o aviso parcial chegando depois"

# Contestacao antes da venda, ganha, e um aviso antigo atrasado
enviar_stripe brasil "$WH_REAL" evt_d1 charge.dispute.created $((AGORA - 300)) true '{"id":"dp_1","charge":"ch_dis","payment_intent":"pi_dis","status":"needs_response"}' >/dev/null
enviar_stripe brasil "$WH_REAL" evt_d2 checkout.session.completed "$AGORA" true "$(sessao cs_dis pi_dis 4000 brl paid x)" >/dev/null
confere "$([ "$(sql "SELECT status FROM vendas WHERE pedido = 'stripe:brasil:pi_dis'")" = "chargedback" ]; echo $?)" "contestação que chegou antes da venda vale quando a venda chega"
enviar_stripe brasil "$WH_REAL" evt_d3 charge.dispute.closed "$AGORA" true '{"id":"dp_1","charge":"ch_dis","payment_intent":"pi_dis","status":"won"}' >/dev/null
confere "$([ "$(sql "SELECT status FROM vendas WHERE pedido = 'stripe:brasil:pi_dis'")" = "paid" ]; echo $?)" "contestação ganha volta a ser aprovada"
enviar_stripe brasil "$WH_REAL" evt_d4 charge.dispute.updated $((AGORA - 200)) true '{"id":"dp_1","charge":"ch_dis","payment_intent":"pi_dis","status":"under_review"}' >/dev/null
confere "$([ "$(sql "SELECT status FROM vendas WHERE pedido = 'stripe:brasil:pi_dis'")" = "paid" ]; echo $?)" "aviso mais antigo da contestação não desfaz o resultado"
enviar_stripe brasil "$WH_REAL" evt_d5 charge.dispute.closed $((AGORA + 1)) true '{"id":"dp_1","charge":"ch_dis","payment_intent":"pi_dis","status":"lost"}' >/dev/null
confere "$([ "$(sql "SELECT status FROM vendas WHERE pedido = 'stripe:brasil:pi_dis'")" = "chargedback" ]; echo $?)" "contestação perdida vira chargeback"

# Outra moeda: fica fora de vendas (e dos totais em R$)
antes=$(sql "SELECT COUNT(*) FROM vendas")
enviar_stripe brasil "$WH_REAL" evt_u1 checkout.session.completed "$AGORA" true "$(sessao cs_usd pi_usd 1200 usd paid "trk_$VS")" >/dev/null
nv=$(sql "SELECT status, moeda, valor, livemode FROM stripe_vendas WHERE pedido = 'stripe:brasil:pi_usd'")
confere "$([ "$nv" = "paid|USD|1200|1" ]; echo $?)" "venda em dólar é guardada na moeda original ($nv)"
confere "$([ "$(sql 'SELECT COUNT(*) FROM vendas')" = "$antes" ]; echo $?)" "venda em dólar não entra nos totais em R$"

# Venda de teste: nunca em vendas
enviar_stripe sandbox "$WH_TESTE" evt_t1 checkout.session.completed "$AGORA" false "$(sessao cs_t1 pi_t1 3300 brl paid x | sed 's/"negocio":"ozati"/"negocio":"nave"/')" >/dev/null
confere "$([ "$(sql "SELECT COUNT(*) FROM stripe_vendas WHERE conta = 'sandbox' AND livemode = 0")|$(sql "SELECT COUNT(*) FROM vendas WHERE conta = 'sandbox'")" = "1|0" ]; echo $?)" "venda de teste é guardada à parte e não entra em Vendas"

# Assinatura: sessao e primeira fatura sao uma venda so; a renovacao herda visitante e negocio
SUB1="{\"id\":\"cs_sub\",\"mode\":\"subscription\",\"invoice\":\"in_sub1\",\"subscription\":\"sub_1\",\"amount_total\":2900,\"currency\":\"brl\",\"payment_status\":\"paid\",\"client_reference_id\":\"trk_$VS\",\"created\":$AGORA,\"metadata\":{\"negocio\":\"fitnessflag\"}}"
enviar_stripe brasil "$WH_REAL" evt_s1 checkout.session.completed "$AGORA" true "$SUB1" >/dev/null
enviar_stripe brasil "$WH_REAL" evt_s2 invoice.paid "$AGORA" true "{\"id\":\"in_sub1\",\"subscription\":\"sub_1\",\"amount_paid\":2900,\"currency\":\"brl\",\"billing_reason\":\"subscription_create\",\"created\":$AGORA,\"customer_email\":\"comprador@exemplo.test\"}" >/dev/null
confere "$([ "$(sql "SELECT COUNT(*) FROM stripe_vendas WHERE assinatura = 'sub_1'")" = "1" ]; echo $?)" "sessão e primeira fatura da assinatura são uma venda só"
enviar_stripe brasil "$WH_REAL" evt_s3 invoice.paid "$AGORA" true "{\"id\":\"in_sub2\",\"amount_paid\":2900,\"currency\":\"brl\",\"billing_reason\":\"subscription_cycle\",\"created\":$AGORA,\"parent\":{\"subscription_details\":{\"subscription\":\"sub_1\"}}}" >/dev/null
nv=$(sql "SELECT status, tipo, negocio, visitante FROM vendas WHERE pedido = 'stripe:brasil:in_sub2'")
confere "$([ "$nv" = "paid|renovacao|fitnessflag|$VS" ]; echo $?)" "renovação (API nova) entra paga, com o visitante e o negócio da assinatura ($nv)"
enviar_stripe brasil "$WH_REAL" evt_s4 invoice_payment.paid "$AGORA" true '{"invoice":"in_sub2","payment":{"type":"payment_intent","payment_intent":"pi_sub2"}}' >/dev/null
enviar_stripe brasil "$WH_REAL" evt_s5 charge.refunded "$AGORA" true '{"id":"ch_sub2","payment_intent":"pi_sub2","amount_refunded":2900}' >/dev/null
confere "$([ "$(sql "SELECT status FROM vendas WHERE pedido = 'stripe:brasil:in_sub2'")" = "refunded" ]; echo $?)" "reembolso de renovação acha a venda pelo pagamento da fatura"
enviar_stripe brasil "$WH_REAL" evt_s6 invoice.paid "$AGORA" true '{"id":"in_zero","subscription":"sub_1","amount_paid":0,"currency":"brl"}' >/dev/null
confere "$([ "$(sql "SELECT COUNT(*) FROM stripe_vendas WHERE pedido LIKE '%in_zero'")" = "0" ]; echo $?)" "fatura de valor zero (teste grátis) não é venda"

# Leitura pela API, com a chave restrita da conta de teste
# shellcheck disable=SC2086
nv=$(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r 'require "lib/util.php"; require "lib/stripe_sync.php"; require "lib/push.php"; echo json_encode(stripe_sincronizar());')
confere "$(tem '"ok":true' "$nv")" "busca na Stripe com a chave de leitura ($nv) $(sql "SELECT valor FROM ajustes WHERE chave LIKE 'stripe_sync_erro%'")"
nv=$(sql "SELECT moeda, valor, negocio, produto, bt_moeda, bt_liquido, bt_taxa, pagamento FROM stripe_vendas WHERE pedido = 'stripe:sandbox:pi_hist1'")
confere "$([ "$nv" = "USD|1500|saas|Plano Teste EUA|BRL|7800|500|card" ]; echo $?)" "histórico em dólar com taxa, líquido da Stripe, negócio e produto ($nv)"
nv=$(sql "SELECT tipo, moeda, negocio, produto, bt_liquido FROM stripe_vendas WHERE pedido = 'stripe:sandbox:in_hist2'")
confere "$([ "$nv" = "renovacao|EUR|fitnessflag|Fitness Flag Teste|17000" ]; echo $?)" "renovação em euro pelo histórico ($nv)"
confere "$([ "$(sql "SELECT COUNT(*) FROM stripe_vendas WHERE pi = 'pi_falhou'")" = "0" ]; echo $?)" "cobrança que falhou não vira venda"
confere "$([ -n "$(sql "SELECT valor FROM ajustes WHERE chave = 'stripe_sync_historico:sandbox'")" ]; echo $?)" "histórico marcado como completo"
confere "$([ ! -f "$DADOS/stripe-falsa-escrita.txt" ]; echo $?)" "o painel só leu da Stripe (nenhum pedido de escrita)"
nv=$(sql "SELECT COUNT(*) FROM stripe_vendas")
# shellcheck disable=SC2086
(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r 'require "lib/util.php"; require "lib/stripe_sync.php"; require "lib/push.php"; stripe_sincronizar();')
confere "$([ "$(sql "SELECT COUNT(*) FROM stripe_vendas")" = "$nv" ]; echo $?)" "buscar de novo não duplica venda"

# Nada do comprador no banco, nem na tela
# shellcheck disable=SC2086
nv=$(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r 'require "lib/util.php"; $db = track_db(); $tudo = "";
foreach ($db->query("SELECT name FROM sqlite_master WHERE type = \"table\"")->fetchAll(PDO::FETCH_COLUMN) as $t) { $tudo .= json_encode($db->query("SELECT * FROM \"$t\"")->fetchAll(PDO::FETCH_NUM)); }
foreach (["comprador@exemplo.test", "Fulana Compradora", "5511999990000", "123.456.789", "comprador-api@exemplo.test", "Compradora Da Api"] as $s) { if (str_contains($tudo, $s)) echo "achou:$s "; }')
confere "$([ -z "$nv" ]; echo $?)" "nome, e-mail, telefone e CPF do comprador não ficam no banco ($nv)"

# Tela: total por moeda, estimativa marcada, filtro por negocio e por modo
r=$(curl -s -b "$JAR" "$URL/?aba=vendas&periodo=tudo&modo=teste")
txt=$(sem_tags "$r")
confere "$(tem 'Pago em USD' "$txt")" "aba Vendas mostra o total em dólar"
confere "$(tem 'Pago em EUR' "$txt")" "aba Vendas mostra o total em euro"
confere "$(tem 'Líquido em R\$ (estimativa)' "$txt")" "a conversão para R\$ aparece marcada como estimativa"
confere "$(tem 'Vendas do modo de teste' "$txt")" "vendas de teste aparecem com o aviso de teste"
r=$(curl -s -b "$JAR" "$URL/?aba=vendas&periodo=tudo&modo=teste&negocio=saas")
txt=$(sem_tags "$r")
confere "$([ "$(tem 'Pago em USD' "$txt")" = "0" ] && [ "$(tem 'Pago em EUR' "$txt")" != "0" ]; echo $?)" "filtro por negócio deixa só as vendas dele"
r=$(curl -s -b "$JAR" "$URL/?aba=vendas&periodo=tudo")
txt=$(sem_tags "$r")
confere "$(tem 'US\$ 12,00' "$txt")" "sem escolher modo, aparecem as vendas reais"
confere "$([ "$(tem 'Plano Teste EUA' "$txt")" != "0" ]; echo $?)" "venda de teste não se mistura com as reais"
confere "$(tem 'Pelo identificador' "$txt")" "venda da Stripe em real é conferida pelo identificador"
# Reembolsos e contestacoes alem da primeira pagina
nv=$(sql "SELECT reembolsado, disputa FROM stripe_reversoes WHERE conta = 'sandbox' AND pi = 'pi_hist2'")
confere "$([ "$nv" = "500|won" ]; echo $?)" "reembolso e contestação da segunda página da Stripe entram ($nv)"

# A mesma conta nao entra por dois apelidos
r=$(salvar_stripe brasil2 real "$WH_REAL" "")
confere "$(tem 'já está em outra conta do painel' "$r")" "segredo de webhook de outra conta é recusado"
r=$(salvar_stripe sandbox2 teste "whsec_OutroSegredo0000000000" "rk_test_Leitura0000000000")
confere "$(tem 'já está em outra conta do painel' "$r")" "chave de leitura de outra conta é recusada"
r=$(salvar_stripe brasil2 real "whsec_SegundoApelido00000000" "")
confere "$(tem 'Conta salva' "$r")" "segunda conta, com segredo próprio, é aceita"
sleep 3
antes=$(sql "SELECT COUNT(*) FROM stripe_vendas")
enviar_stripe brasil2 "whsec_SegundoApelido00000000" evt_dup1 invoice.paid "$AGORA" true "{\"id\":\"in_sub2\",\"amount_paid\":2900,\"currency\":\"brl\",\"billing_reason\":\"subscription_cycle\",\"created\":$AGORA,\"subscription\":\"sub_1\"}" >/dev/null
confere "$([ "$(sql "SELECT COUNT(*) FROM stripe_vendas")|$(sql "SELECT COUNT(*) FROM vendas WHERE conta = 'brasil2'")" = "$antes|0" ]; echo $?)" "o mesmo pagamento por outro apelido não conta duas vezes"
curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=remover" --data-urlencode "apelido=brasil2" "$URL/stripe-api.php" >/dev/null
sleep 3

# Config mudada por outra pessoa enquanto a chave e testada: salvar a conta nao pode desfazer
r=$(salvar_stripe corrida teste "whsec_ContaCorrida0000000000" "rk_test_Concorrente00000000")
confere "$(tem 'Conta salva' "$r")" "conta com chave nova é salva depois do teste da chave"
# shellcheck disable=SC2086
nv=$(cd "$RAIZ" && "$PHP" $PHP_FLAGS -r 'require "lib/util.php"; $c = track_config(); echo ($c["mudou_no_meio"] ?? "desfeito"), "|", isset($c["stripe_contas"]["corrida"]) ? "tem" : "falta";')
confere "$([ "$nv" = "sim|tem" ]; echo $?)" "mudança na configuração feita durante o teste da chave não é desfeita ($nv)"
curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=remover" --data-urlencode "apelido=corrida" "$URL/stripe-api.php" >/dev/null
sleep 3

r=$(curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=remover" --data-urlencode "apelido=sandbox" "$URL/stripe-api.php")
confere "$(tem 'as vendas já guardadas ficam' "$r")" "remover a conta não apaga as vendas"
sleep 3
r=$(enviar_stripe sandbox "$WH_TESTE" evt_t9 checkout.session.completed "$AGORA" false "$(sessao cs_t9 pi_t9 100 brl paid x)")
confere "$(tem ' 401$' "$r")" "webhook da conta removida deixa de ser aceito"

echo "Aceite por site: o interruptor"
r=$(curl -s -b "$JAR" "$URL/configuracoes.php?s=aceite")
confere "$(grep -q '<option value="1" selected>Espera o Aceitar</option>' < <(printf '%s\n' "$r"); echo $?)" "Configurações mostra o site esperando o Aceitar"
r=$(curl -s -b "$JAR" --data-urlencode "acao=aceite" --data-urlencode "exige[site.test]=0" "$URL/configuracoes.php?s=aceite")
confere "$(tem '"livre":false' "$(modo_de http://site.test)")" "sem o token do formulário, o modo não muda"
r=$(curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=aceite" --data-urlencode "exige[site.test]=0" --data-urlencode "exige[invasor.test]=0" "$URL/configuracoes.php?s=aceite")
confere "$(tem 'Aceite dos sites salvo' "$r")" "salvar o modo de um site"
confere "$(tem '"livre":true' "$(modo_de http://site.test)")" "site trocado para medir sem esperar"
confere "$([ "$(php_painel 'echo array_key_exists("invasor.test", aceite_mapa()) ? "entrou" : "fora";')" = "fora" ]; echo $?)" "site que não está cadastrado não entra no mapa"
rr=$(curl -s -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=adicionar" --data-urlencode "usuario=soutm" --data-urlencode "senha=senha-restrita-2" --data-urlencode "senha2=senha-restrita-2" --data-urlencode "acessos[]=utm" "$URL/usuarios.php")
JU="$DADOS/ju"
php_painel 'track_db()->exec("DELETE FROM limites WHERE chave LIKE '"'"'login%'"'"'");'
rr=$(curl -s -c "$JU" -b "$JU" "$URL/entrar.php")
cu=$(grep -o 'name="csrf" value="[a-f0-9]*"' < <(printf '%s\n' "$rr") | head -1 | grep -o '[a-f0-9]\{32\}')
curl -s -o /dev/null -c "$JU" -b "$JU" --data-urlencode "csrf=$cu" --data-urlencode "usuario=soutm" --data-urlencode "senha=senha-restrita-2" "$URL/entrar.php"
cu=$(curl -s -b "$JU" "$URL/conta.php" | grep -o 'name="csrf" value="[a-f0-9]*"' | head -1 | grep -o '[a-f0-9]\{32\}')
confere "$([ -n "$cu" ]; echo $?)" "conta só com o UTM entrou"
rr=$(curl -s -b "$JU" "$URL/configuracoes.php?s=aceite")
confere "$(! grep -q 'name="acao" value="aceite"' < <(printf '%s\n' "$rr"); echo $?)" "quem não tem Integrações não vê o interruptor"
cod=$(curl -s -o /dev/null -w '%{http_code}' -b "$JU" --data-urlencode "csrf=$cu" --data-urlencode "acao=aceite" --data-urlencode "exige[site.test]=1" "$URL/configuracoes.php")
confere "$([ "$cod" = "403" ] && grep -q '"livre":true' < <(modo_de http://site.test); echo $?)" "quem não tem Integrações não muda o modo ($cod)"
curl -s -o /dev/null -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=remover" --data-urlencode "usuario=soutm" "$URL/usuarios.php"
curl -s -o /dev/null -b "$JAR" --data-urlencode "csrf=$csrf" --data-urlencode "acao=aceite" --data-urlencode "exige[site.test]=1" "$URL/configuracoes.php?s=aceite"
confere "$(tem '"livre":false' "$(modo_de http://site.test)")" "e de volta para esperar o Aceitar"

echo "Avisos do PHP"
# Aviso escondido (variavel que nao existe, indice faltando) nao quebra a tela, mas na
# hospedagem pode aparecer para quem usa: nenhum pode sobrar depois de passar por todas as telas
avisos=$(grep -E 'PHP (Warning|Notice|Deprecated|Fatal)' "$DADOS/php-erros.log" 2>/dev/null | sed 's/^\[[^]]*\] //' | sort -u | head -5)
confere "$([ -z "$avisos" ]; echo $?)" "nenhum aviso do PHP no servidor${avisos:+: $avisos}"

echo
if [ "$FALHAS" -eq 0 ]; then echo "TUDO OK"; else echo "$FALHAS FALHA(S)"; echo "--- log do servidor:"; tail -20 "$DADOS/servidor.log"; fi
exit "$FALHAS"
