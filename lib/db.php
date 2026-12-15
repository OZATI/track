<?php
// Banco SQLite em arquivo unico, na pasta de dados (fora da pasta publica).

function track_db(): PDO
{
    static $pdo = null;
    if ($pdo) {
        return $pdo;
    }
    $dir = track_pasta_dados();
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    $pdo = new PDO('sqlite:' . $dir . DIRECTORY_SEPARATOR . 'track.sqlite');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA busy_timeout = 5000');
    track_migrar($pdo);
    return $pdo;
}

function track_migrar(PDO $pdo): void
{
    $versao = (int)$pdo->query('PRAGMA user_version')->fetchColumn();
    if ($versao < 1) {
        track_migrar_v1($pdo);
    }
    if ($versao < 2) {
        // Vendas tambem pela API da Kiwify: de onde chegaram, order bump e referencia curta
        track_migrar_para($pdo, 2, <<<'SQL'
            ALTER TABLE vendas ADD COLUMN referencia TEXT;
            ALTER TABLE vendas ADD COLUMN tipo TEXT;
            ALTER TABLE vendas ADD COLUMN pedido_pai TEXT;
            ALTER TABLE vendas ADD COLUMN fonte TEXT;
            ALTER TABLE vendas ADD COLUMN aprovada_em TEXT;
            UPDATE vendas SET fonte = 'webhook' WHERE fonte IS NULL;
            CREATE INDEX IF NOT EXISTS idx_vendas_recebida ON vendas (recebida_em);
            CREATE TABLE IF NOT EXISTS ajustes (
                chave TEXT PRIMARY KEY,
                valor TEXT
            );
            PRAGMA user_version = 2;
            SQL);
    }
    if ($versao < 3) {
        // Gestor de anuncios: gasto da Meta por anuncio e por dia, campanhas/conjuntos/anuncios
        // com status e orcamento, e o valor liquido de cada venda (o que cai na conta).
        // Apagar a ultima busca completa faz a proxima reler as vendas e trazer o liquido.
        track_migrar_para($pdo, 3, <<<'SQL'
            ALTER TABLE vendas ADD COLUMN valor_liquido INTEGER;
            CREATE TABLE IF NOT EXISTS meta_objetos (
                id               TEXT PRIMARY KEY,
                nivel            TEXT NOT NULL,
                nome             TEXT,
                status           TEXT,
                status_efetivo   TEXT,
                campanha_id      TEXT,
                conjunto_id      TEXT,
                orcamento_diario INTEGER,
                orcamento_total  INTEGER,
                atualizado_em    TEXT
            );
            CREATE TABLE IF NOT EXISTS meta_gasto (
                dia         TEXT NOT NULL,
                anuncio_id  TEXT NOT NULL,
                conjunto_id TEXT,
                campanha_id TEXT,
                gasto       INTEGER NOT NULL DEFAULT 0,
                impressoes  INTEGER NOT NULL DEFAULT 0,
                cliques     INTEGER NOT NULL DEFAULT 0,
                checkouts   INTEGER NOT NULL DEFAULT 0,
                PRIMARY KEY (dia, anuncio_id)
            );
            DELETE FROM ajustes WHERE chave = 'kiwify_sync_completa_em';
            PRAGMA user_version = 3;
            SQL);
    }
    if ($versao < 4) {
        // Resumo: visualizacoes da pagina (funil da Meta) e gasto por hora (grafico acumulado).
        // Apagar a ultima busca completa da Meta faz a proxima trazer os 89 dias com isso.
        track_migrar_para($pdo, 4, <<<'SQL'
            ALTER TABLE meta_gasto ADD COLUMN visualizacoes INTEGER NOT NULL DEFAULT 0;
            CREATE TABLE IF NOT EXISTS meta_gasto_hora (
                dia   TEXT NOT NULL,
                hora  INTEGER NOT NULL,
                gasto INTEGER NOT NULL DEFAULT 0,
                PRIMARY KEY (dia, hora)
            );
            DELETE FROM ajustes WHERE chave = 'meta_sync_completa_em';
            PRAGMA user_version = 4;
            SQL);
    }
    if ($versao < 5) {
        // Perfil do Instagram (aba Organico): numeros da conta por dia e cada post ou reel.
        // Nada de seguidores um a um: so contagens.
        track_migrar_para($pdo, 5, <<<'SQL'
            CREATE TABLE IF NOT EXISTS ig_dia (
                dia              TEXT PRIMARY KEY,
                seguidores       INTEGER,
                alcance          INTEGER,
                visualizacoes    INTEGER,
                contas_engajadas INTEGER,
                interacoes       INTEGER,
                toques_links     INTEGER,
                seguiram         INTEGER,
                deixaram         INTEGER,
                buscado_em       TEXT
            );
            CREATE TABLE IF NOT EXISTS ig_media (
                id                TEXT PRIMARY KEY,
                tipo              TEXT,
                produto           TEXT,
                legenda           TEXT,
                link              TEXT,
                publicado_em      TEXT,
                curtidas          INTEGER,
                comentarios       INTEGER,
                alcance           INTEGER,
                visualizacoes     INTEGER,
                salvos            INTEGER,
                compartilhamentos INTEGER,
                interacoes        INTEGER,
                visitas_perfil    INTEGER,
                seguiram          INTEGER,
                tempo_medio_ms    INTEGER,
                atualizado_em     TEXT,
                insights_em       TEXT
            );
            CREATE INDEX IF NOT EXISTS ig_media_publicado ON ig_media (publicado_em);
            PRAGMA user_version = 5;
            SQL);
    }
    if ($versao < 6) {
        // Gestor de anuncios: cada vez que alguem liga ou pausa algo na Meta pelo painel
        track_migrar_para($pdo, 6, <<<'SQL'
            CREATE TABLE IF NOT EXISTS meta_alteracoes (
                id        INTEGER PRIMARY KEY AUTOINCREMENT,
                em        TEXT NOT NULL,
                usuario   TEXT NOT NULL,
                nivel     TEXT NOT NULL,
                objeto_id TEXT NOT NULL,
                nome      TEXT,
                de        TEXT,
                para      TEXT NOT NULL,
                ok        INTEGER NOT NULL,
                erro      TEXT
            );
            PRAGMA user_version = 6;
            SQL);
    }
    if ($versao < 7) {
        // Notificacoes: cada aparelho inscrito (servico de push do navegador e as chaves dele)
        // e, na venda, a ultima situacao ja avisada (para nao avisar duas vezes)
        track_migrar_para($pdo, 7, <<<'SQL'
            CREATE TABLE IF NOT EXISTS push_inscricoes (
                id        INTEGER PRIMARY KEY AUTOINCREMENT,
                usuario   TEXT NOT NULL,
                endpoint  TEXT NOT NULL UNIQUE,
                p256dh    TEXT NOT NULL,
                auth      TEXT NOT NULL,
                aparelho  TEXT,
                criado_em TEXT NOT NULL,
                ultimo_ok TEXT,
                falhas    INTEGER NOT NULL DEFAULT 0
            );
            ALTER TABLE vendas ADD COLUMN notificado TEXT;
            PRAGMA user_version = 7;
            SQL);
    }
    if ($versao < 8) {
        // Gestor dia a dia: o orcamento de cada campanha e conjunto em cada dia (a Meta so da
        // o de agora; o painel guarda a cada busca). Financeiro: os gastos da empresa fora
        // dos anuncios, unicos (com data) ou que se repetem todo mes ou todo ano.
        track_migrar_para($pdo, 8, <<<'SQL'
            CREATE TABLE IF NOT EXISTS meta_orcamento_dia (
                dia              TEXT NOT NULL,
                objeto_id        TEXT NOT NULL,
                orcamento_diario INTEGER,
                orcamento_total  INTEGER,
                PRIMARY KEY (dia, objeto_id)
            );
            CREATE TABLE IF NOT EXISTS gastos (
                id            INTEGER PRIMARY KEY AUTOINCREMENT,
                descricao     TEXT NOT NULL,
                categoria     TEXT,
                valor         INTEGER NOT NULL,
                repete        TEXT NOT NULL,
                inicio        TEXT NOT NULL,
                fim           TEXT,
                criado_por    TEXT,
                criado_em     TEXT NOT NULL,
                atualizado_em TEXT
            );
            PRAGMA user_version = 8;
            SQL);
    }
    if ($versao < 9) {
        // Analise diaria: quem compra pela Meta (sexo e idade) de cada campanha e periodo,
        // guardado por algumas horas para nao consultar a Meta a cada vez que a tela abre.
        // So totais por grupo, sem dado de pessoa.
        track_migrar_para($pdo, 9, <<<'SQL'
            CREATE TABLE IF NOT EXISTS meta_publico (
                chave      TEXT PRIMARY KEY,
                dados      TEXT NOT NULL,
                buscado_em TEXT NOT NULL
            );
            PRAGMA user_version = 9;
            SQL);
    }
    if ($versao < 10) {
        // Orcamento pelo painel: programacoes de mudar o orcamento diario de uma campanha ou
        // conjunto, todo dia num horario (nos dias da semana marcados) ou uma vez numa data e
        // hora. A tarefa agendada (cron.php) executa; cada mudanca fica em meta_alteracoes.
        track_migrar_para($pdo, 10, <<<'SQL'
            CREATE TABLE IF NOT EXISTS meta_programacoes (
                id          INTEGER PRIMARY KEY AUTOINCREMENT,
                objeto_id   TEXT NOT NULL,
                tipo        TEXT NOT NULL,
                hora        TEXT,
                dias        TEXT,
                quando      TEXT,
                valor       INTEGER NOT NULL,
                ativo       INTEGER NOT NULL DEFAULT 1,
                criado_por  TEXT,
                criado_em   TEXT NOT NULL,
                executada_em TEXT,
                resultado   TEXT
            );
            CREATE INDEX IF NOT EXISTS idx_prog_objeto ON meta_programacoes (objeto_id);
            PRAGMA user_version = 10;
            SQL);
    }
    if ($versao < 11) {
        // Pagina com e sem a barra do fim era contada como duas ("/oferta/" e
        // "/oferta"): os eventos ja gravados passam para o caminho sem barra, como o
        // coletar.php grava agora (pagina_normal)
        track_migrar_para($pdo, 11, <<<'SQL'
            UPDATE eventos SET pagina = substr(pagina, 1, length(pagina) - 10) WHERE pagina LIKE '%/index.html';
            UPDATE eventos SET pagina = rtrim(pagina, '/') WHERE pagina <> '/' AND pagina LIKE '%/';
            UPDATE eventos SET pagina = '/' WHERE pagina = '';
            PRAGMA user_version = 11;
            SQL);
    }
    if ($versao < 12) {
        // Analise diaria de conjunto (publico) e de anuncio (criativo): o video de cada anuncio
        // por dia (play, 3 s, ThruPlay e retencao 25/50/75/100%) e o alcance de cada conjunto e
        // campanha por dia (o alcance nao soma de um dia para o outro). A proxima busca na Meta
        // e a completa (88 dias), para o historico encher sozinho.
        track_migrar_para($pdo, 12, <<<'SQL'
            ALTER TABLE meta_gasto ADD COLUMN plays INTEGER NOT NULL DEFAULT 0;
            ALTER TABLE meta_gasto ADD COLUMN video_3s INTEGER NOT NULL DEFAULT 0;
            ALTER TABLE meta_gasto ADD COLUMN thruplay INTEGER NOT NULL DEFAULT 0;
            ALTER TABLE meta_gasto ADD COLUMN p25 INTEGER NOT NULL DEFAULT 0;
            ALTER TABLE meta_gasto ADD COLUMN p50 INTEGER NOT NULL DEFAULT 0;
            ALTER TABLE meta_gasto ADD COLUMN p75 INTEGER NOT NULL DEFAULT 0;
            ALTER TABLE meta_gasto ADD COLUMN p100 INTEGER NOT NULL DEFAULT 0;
            CREATE TABLE IF NOT EXISTS meta_alcance (
                dia        TEXT NOT NULL,
                objeto_id  TEXT NOT NULL,
                alcance    INTEGER NOT NULL DEFAULT 0,
                impressoes INTEGER NOT NULL DEFAULT 0,
                PRIMARY KEY (dia, objeto_id)
            );
            DELETE FROM ajustes WHERE chave = 'meta_sync_completa_em';
            PRAGMA user_version = 12;
            SQL);
    }
    if ($versao < 13) {
        // Financeiro: despesa pausada (ativo = 0) para de contar sem ser apagada
        track_migrar_para($pdo, 13, <<<'SQL'
            ALTER TABLE gastos ADD COLUMN ativo INTEGER NOT NULL DEFAULT 1;
            PRAGMA user_version = 13;
            SQL);
    }
    if ($versao < 14) {
        // Painel da Bio (lib/bio.php): os links da pagina de links do Instagram, na ordem
        track_migrar_para($pdo, 14, <<<'SQL'
            CREATE TABLE IF NOT EXISTS bio_links (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                slug TEXT NOT NULL UNIQUE,
                titulo TEXT NOT NULL,
                subtitulo TEXT,
                icone TEXT NOT NULL DEFAULT 'link',
                cor TEXT NOT NULL DEFAULT 'azul',
                url TEXT NOT NULL DEFAULT '',
                destaque TEXT,
                principal INTEGER NOT NULL DEFAULT 0,
                ativo INTEGER NOT NULL DEFAULT 1,
                ordem INTEGER NOT NULL DEFAULT 0,
                criado_em TEXT NOT NULL,
                atualizado_em TEXT
            );
            PRAGMA user_version = 14;
            SQL);
    }
    if ($versao < 15) {
        // Painel editavel (lib/painel.php): o layout de cada pessoa em cada aparelho
        track_migrar_para($pdo, 15, <<<'SQL'
            CREATE TABLE IF NOT EXISTS painel_layouts (
                usuario TEXT NOT NULL,
                aparelho TEXT NOT NULL,
                layout TEXT NOT NULL,
                atualizado_em TEXT NOT NULL,
                PRIMARY KEY (usuario, aparelho)
            );
            PRAGMA user_version = 15;
            SQL);
    }
    if ($versao < 16) {
        // Catalogo Kiwify: guarda o preco base sem juros na venda e no objeto produto/oferta.
        track_migrar_para($pdo, 16, <<<'SQL'
            ALTER TABLE vendas ADD COLUMN produto_id TEXT;
            ALTER TABLE vendas ADD COLUMN oferta_id TEXT;
            ALTER TABLE vendas ADD COLUMN oferta_nome TEXT;
            ALTER TABLE vendas ADD COLUMN preco_base INTEGER;
            CREATE TABLE IF NOT EXISTS ofertas (
                id TEXT PRIMARY KEY,
                produto_id TEXT,
                oferta_kiwify_id TEXT,
                nome TEXT NOT NULL,
                preco_base INTEGER,
                tipo TEXT NOT NULL DEFAULT 'principal',
                ativo INTEGER NOT NULL DEFAULT 1,
                atualizado_em TEXT NOT NULL
            );
            CREATE TABLE IF NOT EXISTS campanha_ofertas (
                campanha_id TEXT PRIMARY KEY,
                oferta_id TEXT NOT NULL,
                atualizado_em TEXT NOT NULL
            );
            CREATE INDEX IF NOT EXISTS idx_vendas_oferta_periodo ON vendas (oferta_id, recebida_em);
            PRAGMA user_version = 16;
            SQL);
    }
    if ($versao < 17) {
        // Webhook da Meta (lib/meta_interacoes.php): quem comentou ou mandou mensagem na pagina e
        // no Instagram, com o anuncio de origem. So o minimo: id, @, nome e o endereco da foto na
        // Meta (que vence em dias; a foto nao e baixada). Texto so de comentario (publico); o da
        // mensagem privada nao e gravado. Apagado depois de dias_retencao, como os eventos.
        track_migrar_para($pdo, 17, <<<'SQL'
            CREATE TABLE IF NOT EXISTS meta_interacoes (
                id             TEXT PRIMARY KEY,
                canal          TEXT NOT NULL,
                tipo           TEXT NOT NULL,
                em             TEXT NOT NULL,
                recebida_em    TEXT NOT NULL,
                conta_id       TEXT,
                pessoa_id      TEXT,
                pessoa_usuario TEXT,
                pessoa_nome    TEXT,
                pessoa_foto    TEXT,
                perfil_em      TEXT,
                midia_id       TEXT,
                texto          TEXT,
                anuncio_id     TEXT
            );
            CREATE INDEX IF NOT EXISTS idx_meta_interacoes_em ON meta_interacoes (em);
            CREATE INDEX IF NOT EXISTS idx_meta_interacoes_pessoa ON meta_interacoes (pessoa_id);
            PRAGMA user_version = 17;
            SQL);
    }
    if ($versao < 18) {
        // GA4 (lib/ga4_sync.php): so contagens por dia, para conferir com os eventos do painel.
        // host sem "www." e pagina no formato de pagina_normal(), como os eventos.
        track_migrar_para($pdo, 18, <<<'SQL'
            CREATE TABLE IF NOT EXISTS ga4_eventos (
                propriedade TEXT NOT NULL,
                dia         TEXT NOT NULL,
                host        TEXT NOT NULL,
                evento      TEXT NOT NULL,
                n           INTEGER NOT NULL,
                usuarios    INTEGER NOT NULL,
                valor       REAL NOT NULL DEFAULT 0,
                chave       INTEGER NOT NULL DEFAULT 0,
                PRIMARY KEY (propriedade, dia, host, evento)
            );
            CREATE TABLE IF NOT EXISTS ga4_paginas (
                propriedade   TEXT NOT NULL,
                dia           TEXT NOT NULL,
                host          TEXT NOT NULL,
                pagina        TEXT NOT NULL,
                visualizacoes INTEGER NOT NULL,
                usuarios      INTEGER NOT NULL,
                PRIMARY KEY (propriedade, dia, host, pagina)
            );
            CREATE TABLE IF NOT EXISTS ga4_origens (
                propriedade TEXT NOT NULL,
                dia         TEXT NOT NULL,
                host        TEXT NOT NULL,
                origem      TEXT NOT NULL,
                midia       TEXT NOT NULL,
                campanha    TEXT NOT NULL,
                sessoes     INTEGER NOT NULL,
                usuarios    INTEGER NOT NULL,
                chave       INTEGER NOT NULL DEFAULT 0,
                PRIMARY KEY (propriedade, dia, host, origem, midia, campanha)
            );
            PRAGMA user_version = 18;
            SQL);
    }
    if ($versao < 19) {
        // Gestor: o criativo de cada anuncio (lib/meta_criativo.php). As imagens ficam na pasta de dados
        // (meta-criativo/<id do anuncio>.jpg e -g.jpg, a maior); criativo_baixado e criativo_grande dizem de
        // qual criativo elas sao, para baixar de novo so quando o anuncio troca de criativo. meta_previas
        // guarda por 10 minutos o que a Meta respondeu ao abrir a previa, para as setas nao repetirem chamadas.
        track_migrar_para($pdo, 19, <<<'SQL'
            ALTER TABLE meta_objetos ADD COLUMN criativo_id TEXT;
            ALTER TABLE meta_objetos ADD COLUMN criativo_tipo TEXT;
            ALTER TABLE meta_objetos ADD COLUMN criativo_baixado TEXT;
            ALTER TABLE meta_objetos ADD COLUMN criativo_grande TEXT;
            ALTER TABLE meta_objetos ADD COLUMN criativo_falhas INTEGER NOT NULL DEFAULT 0;
            CREATE TABLE IF NOT EXISTS meta_previas (
                anuncio_id TEXT NOT NULL,
                chave      TEXT NOT NULL,
                dados      TEXT NOT NULL,
                em         INTEGER NOT NULL,
                PRIMARY KEY (anuncio_id, chave)
            );
            PRAGMA user_version = 19;
            SQL);
    }
    if ($versao < 20) {
        // Vendas da Stripe (lib/stripe.php). stripe_vendas guarda todas, em qualquer moeda e modo; so as
        // vendas em real e ao vivo sao espelhadas em vendas, para os totais em R$ nao misturarem moeda
        // nem venda de teste. stripe_reversoes guarda reembolso e contestacao pelo pagamento, porque o
        // aviso deles pode chegar antes do da venda. Nada do comprador e guardado.
        track_migrar_para($pdo, 20, <<<'SQL'
            ALTER TABLE vendas ADD COLUMN moeda TEXT NOT NULL DEFAULT 'BRL';
            ALTER TABLE vendas ADD COLUMN negocio TEXT;
            ALTER TABLE vendas ADD COLUMN conta TEXT;
            CREATE TABLE IF NOT EXISTS stripe_vendas (
                pedido        TEXT PRIMARY KEY,
                conta         TEXT NOT NULL,
                livemode      INTEGER NOT NULL,
                tipo          TEXT NOT NULL,
                base          TEXT NOT NULL,
                status        TEXT NOT NULL,
                moeda         TEXT NOT NULL,
                valor         INTEGER NOT NULL,
                reembolsado   INTEGER NOT NULL DEFAULT 0,
                produto       TEXT,
                negocio       TEXT,
                preco         TEXT,
                pagamento     TEXT,
                visitante     TEXT,
                assinatura    TEXT,
                pi            TEXT,
                sessao        TEXT,
                bt_moeda      TEXT,
                bt_liquido    INTEGER,
                bt_taxa       INTEGER,
                criada_em     TEXT NOT NULL,
                aprovada_em   TEXT,
                atualizada_em TEXT NOT NULL
            );
            CREATE INDEX IF NOT EXISTS idx_stripe_vendas_pi ON stripe_vendas (conta, pi);
            CREATE INDEX IF NOT EXISTS idx_stripe_vendas_assinatura ON stripe_vendas (conta, assinatura);
            CREATE INDEX IF NOT EXISTS idx_stripe_vendas_criada ON stripe_vendas (criada_em);
            CREATE TABLE IF NOT EXISTS stripe_reversoes (
                conta       TEXT NOT NULL,
                pi          TEXT NOT NULL,
                reembolsado INTEGER NOT NULL DEFAULT 0,
                disputa     TEXT,
                disputa_em  INTEGER NOT NULL DEFAULT 0,
                PRIMARY KEY (conta, pi)
            );
            CREATE TABLE IF NOT EXISTS stripe_eventos (
                conta TEXT NOT NULL,
                id    TEXT NOT NULL,
                em    TEXT NOT NULL,
                PRIMARY KEY (conta, id)
            );
            PRAGMA user_version = 20;
            SQL);
    }
}

// Aplica uma versao do banco em transacao, conferindo de novo a versao la dentro: duas
// requisicoes ao mesmo tempo nao tentam criar a mesma coluna.
function track_migrar_para(PDO $pdo, int $alvo, string $sql): void
{
    $pdo->exec('BEGIN IMMEDIATE');
    if ((int)$pdo->query('PRAGMA user_version')->fetchColumn() >= $alvo) {
        $pdo->exec('COMMIT');
        return;
    }
    $pdo->exec($sql);
    $pdo->exec('COMMIT');
}

// Valores pequenos do painel que mudam sozinhos (ex.: ultima busca na API)
// Consultas com parametros (todas as linhas, ou o primeiro valor)
function consulta(PDO $db, string $sql, array $par = []): array
{
    $st = $db->prepare($sql);
    $st->execute($par);
    return $st->fetchAll();
}

function valor(PDO $db, string $sql, array $par = [])
{
    $st = $db->prepare($sql);
    $st->execute($par);
    return $st->fetchColumn();
}

function ajuste(string $chave): ?string
{
    $st = track_db()->prepare('SELECT valor FROM ajustes WHERE chave = ?');
    $st->execute([$chave]);
    $v = $st->fetchColumn();
    return $v === false ? null : (string)$v;
}

function definir_ajuste(string $chave, ?string $valor): void
{
    track_db()->prepare('INSERT INTO ajustes (chave, valor) VALUES (?, ?) ON CONFLICT (chave) DO UPDATE SET valor = excluded.valor')
        ->execute([$chave, $valor]);
}

function track_migrar_v1(PDO $pdo): void
{
    $pdo->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS visitantes (
            id          TEXT PRIMARY KEY,
            criado_em   TEXT NOT NULL,
            visto_em    TEXT NOT NULL,
            dispositivo TEXT,
            sistema     TEXT,
            navegador   TEXT,
            ip          TEXT
        );
        CREATE TABLE IF NOT EXISTS eventos (
            id           INTEGER PRIMARY KEY AUTOINCREMENT,
            visitante    TEXT NOT NULL,
            em           TEXT NOT NULL,
            dominio      TEXT NOT NULL,
            pagina       TEXT NOT NULL,
            nome         TEXT NOT NULL,
            detalhe      TEXT,
            utm_source   TEXT,
            utm_medium   TEXT,
            utm_campaign TEXT,
            utm_content  TEXT,
            utm_term     TEXT,
            referrer     TEXT,
            ip           TEXT,
            dispositivo  TEXT
        );
        CREATE INDEX IF NOT EXISTS idx_eventos_visitante ON eventos (visitante, em);
        CREATE INDEX IF NOT EXISTS idx_eventos_pagina ON eventos (dominio, pagina, em);
        CREATE TABLE IF NOT EXISTS vendas (
            id            INTEGER PRIMARY KEY AUTOINCREMENT,
            pedido        TEXT NOT NULL UNIQUE,
            evento        TEXT,
            status        TEXT,
            produto       TEXT,
            valor         INTEGER,
            pagamento     TEXT,
            recebida_em   TEXT NOT NULL,
            atualizada_em TEXT NOT NULL,
            visitante     TEXT,
            sck           TEXT,
            src           TEXT,
            utm_source    TEXT,
            utm_medium    TEXT,
            utm_campaign  TEXT,
            utm_content   TEXT,
            utm_term      TEXT
        );
        CREATE INDEX IF NOT EXISTS idx_vendas_visitante ON vendas (visitante);
        CREATE TABLE IF NOT EXISTS limites (
            chave TEXT NOT NULL,
            em    INTEGER NOT NULL
        );
        CREATE INDEX IF NOT EXISTS idx_limites ON limites (chave, em);
        PRAGMA user_version = 1;
        SQL);
}
