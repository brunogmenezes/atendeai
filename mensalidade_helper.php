<?php
/**
 * mensalidade_helper.php
 * Funções de negócio para assinatura, validação de licença no Portal Manager,
 * vencimento, bloqueio automático e pagamentos via Pix (centralizado no Portal Manager ou local Efí Bank).
 */

if (!defined('PORTAL_MANAGER_DEFAULT_URL')) {
    define('PORTAL_MANAGER_DEFAULT_URL', 'https://portalatendeai.netsolutions.com.br');
}

if (file_exists(__DIR__ . '/config_manager.php')) {
    require_once __DIR__ . '/config_manager.php';
}
if (file_exists(__DIR__ . '/manager_client.php')) {
    require_once __DIR__ . '/manager_client.php';
}
if (file_exists(__DIR__ . '/config_efi.php')) {
    require_once __DIR__ . '/config_efi.php';
}
require_once __DIR__ . '/EfiPixClient.php';

/**
 * Garante a criação automática da tabela portal_manager_config no PostgreSQL.
 */
function garantirTabelaPortalManager(PDO $pdo): bool
{
    static $criada = null;
    if ($criada !== null) {
        return $criada;
    }

    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS portal_manager_config (
                id SERIAL PRIMARY KEY,
                api_url VARCHAR(255) NOT NULL,
                api_key VARCHAR(255) NOT NULL,
                sistema_nome VARCHAR(255),
                atualizado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $criada = true;
    } catch (Throwable $e) {
        $criada = false;
    }

    return $criada;
}

/**
 * Resolve a configuração do Portal Manager:
 * Prioridade 1: chave salva pela tela "Minha Assinatura" (tabela portal_manager_config)
 * Prioridade 2: arquivo config_manager.php (provisionamento automático ou manual)
 */
function obterConfigPortalManager(PDO $pdo): array
{
    $urlPadrao = (defined('MANAGER_API_URL') && trim((string)MANAGER_API_URL) !== '')
        ? rtrim(trim((string)MANAGER_API_URL), '/')
        : PORTAL_MANAGER_DEFAULT_URL;

    $keyArquivo = (defined('MANAGER_API_KEY') && trim((string)MANAGER_API_KEY) !== '' && stripos((string)MANAGER_API_KEY, 'COLE_AQUI') === false)
        ? trim((string)MANAGER_API_KEY)
        : '';

    // Prioridade 1: Banco de dados
    if (garantirTabelaPortalManager($pdo)) {
        try {
            $stmt = $pdo->query("SELECT api_url, api_key, sistema_nome, atualizado_em FROM portal_manager_config ORDER BY id DESC LIMIT 1");
            $row  = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row && trim((string)$row['api_key']) !== '') {
                return [
                    'configurado'   => true,
                    'origem'        => 'banco',
                    'api_url'       => rtrim(trim((string)($row['api_url'] ?: $urlPadrao)), '/'),
                    'api_key'       => trim((string)$row['api_key']),
                    'sistema_nome'  => $row['sistema_nome'] ?? null,
                    'atualizado_em' => $row['atualizado_em'] ?? null,
                    'tem_arquivo'   => $keyArquivo !== '',
                ];
            }
        } catch (Throwable $e) {
            // Segue para fallback de arquivo
        }
    }

    // Prioridade 2: config_manager.php
    if ($keyArquivo !== '') {
        return [
            'configurado'   => true,
            'origem'        => 'arquivo',
            'api_url'       => $urlPadrao,
            'api_key'       => $keyArquivo,
            'sistema_nome'  => null,
            'atualizado_em' => null,
            'tem_arquivo'   => true,
        ];
    }

    return [
        'configurado'   => false,
        'origem'        => 'nenhuma',
        'api_url'       => $urlPadrao,
        'api_key'       => '',
        'sistema_nome'  => null,
        'atualizado_em' => null,
        'tem_arquivo'   => false,
    ];
}

/**
 * Define o TTL do cache de licença: 5s para conexão local (127.0.0.1/localhost) e 15s para remota.
 */
function resolverTtlCachePortalManager(string $apiUrl): int
{
    $host = strtolower((string)(parse_url($apiUrl, PHP_URL_HOST) ?? ''));
    if ($host === '127.0.0.1' || $host === 'localhost' || $host === '::1') {
        return 5;
    }
    return 15;
}

/**
 * Instancia o cliente do Portal Manager se houver chave configurada.
 */
function criarClientePortalManager(PDO $pdo, ?int $cacheTtl = null): ?PortalManagerClient
{
    if (!class_exists('PortalManagerClient')) {
        return null;
    }
    $cfg = obterConfigPortalManager($pdo);
    if (!$cfg['configurado']) {
        return null;
    }
    $ttl = $cacheTtl ?? resolverTtlCachePortalManager($cfg['api_url']);
    return new PortalManagerClient($cfg['api_url'], $cfg['api_key'], $ttl);
}

/**
 * Salva ou substitui a chave do Portal Manager no PostgreSQL.
 */
function salvarConfigPortalManager(PDO $pdo, string $apiUrl, string $apiKey, ?string $sistemaNome = null): void
{
    if (!garantirTabelaPortalManager($pdo)) {
        throw new RuntimeException('Não foi possível criar/acessar a tabela portal_manager_config no banco de dados.');
    }

    // Limpa cache da configuração anterior, se existir
    $anterior = criarClientePortalManager($pdo);
    if ($anterior) {
        $anterior->limparCacheLicenca();
    }

    $urlLimpa = rtrim(trim($apiUrl), '/');
    $keyLimpa = trim($apiKey);

    $pdo->beginTransaction();
    try {
        $pdo->exec("DELETE FROM portal_manager_config");
        $ins = $pdo->prepare("
            INSERT INTO portal_manager_config (api_url, api_key, sistema_nome, atualizado_em)
            VALUES (:url, :key, :nome, CURRENT_TIMESTAMP)
        ");
        $ins->execute([
            ':url'  => $urlLimpa,
            ':key'  => $keyLimpa,
            ':nome' => $sistemaNome,
        ]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Remove a chave salva no banco de dados (caso exista config_manager.php, volta a usá-lo).
 */
function removerConfigPortalManager(PDO $pdo): void
{
    $atual = criarClientePortalManager($pdo);
    if ($atual) {
        $atual->limparCacheLicenca();
    }
    if (garantirTabelaPortalManager($pdo)) {
        $pdo->exec("DELETE FROM portal_manager_config");
    }
}

/**
 * Retorna array normalizado com a configuração atual da Efí Bank (modo legado/local).
 */
function obterConfigEfi(): array
{
    return [
        'ambiente'          => defined('EFI_AMBIENTE') ? EFI_AMBIENTE : 'homologacao',
        'client_id'         => defined('EFI_CLIENT_ID') ? EFI_CLIENT_ID : '',
        'client_secret'     => defined('EFI_CLIENT_SECRET') ? EFI_CLIENT_SECRET : '',
        'certificado'       => defined('EFI_CERTIFICADO') ? EFI_CERTIFICADO : (__DIR__ . '/certs/efi_homologacao.pem'),
        'certificado_senha' => defined('EFI_CERTIFICADO_SENHA') ? EFI_CERTIFICADO_SENHA : '',
        'chave_pix'         => defined('EFI_CHAVE_PIX') ? EFI_CHAVE_PIX : '',
        'webhook_token'     => defined('EFI_WEBHOOK_TOKEN') ? EFI_WEBHOOK_TOKEN : '',
        'plano_padrao'      => defined('MENSALIDADE_PLANO_PADRAO') ? MENSALIDADE_PLANO_PADRAO : 'Plano Mensal AtendeAí',
        'valor_padrao'      => defined('MENSALIDADE_VALOR_PADRAO') ? (float)MENSALIDADE_VALOR_PADRAO : 99.90,
        'dias_aviso'        => defined('MENSALIDADE_DIAS_AVISO') ? (int)MENSALIDADE_DIAS_AVISO : 5,
        'dias_tolerancia'   => defined('MENSALIDADE_DIAS_TOLERANCIA') ? (int)MENSALIDADE_DIAS_TOLERANCIA : 5,
        'expiracao_pix'     => defined('MENSALIDADE_EXPIRACAO_PIX') ? (int)MENSALIDADE_EXPIRACAO_PIX : 3600,
    ];
}

/**
 * Verifica pendências de configuração da Efí para exibir diagnóstico amigável ao administrador.
 */
function verificarPendenciasEfi(): array
{
    $cfg        = obterConfigEfi();
    $pendencias = [];

    if (!file_exists(__DIR__ . '/config_efi.php')) {
        $pendencias[] = 'Arquivo config_efi.php não encontrado (copie de config_efi.php.example).';
    }
    if ($cfg['client_id'] === '' || $cfg['client_secret'] === '') {
        $pendencias[] = 'Credenciais EFI_CLIENT_ID / EFI_CLIENT_SECRET não preenchidas em config_efi.php.';
    }

    $client = new EfiPixClient($cfg);
    if ($client->resolverCaminhoCertificado() === null) {
        $pendencias[] = 'Certificado mTLS não encontrado em ' . basename($cfg['certificado']) . ' (pasta certs/). Baixe no painel Efí em API > Meus Certificados.';
    }

    if ($cfg['chave_pix'] === '') {
        $pendencias[] = 'Chave Pix (EFI_CHAVE_PIX) ainda não preenchida em config_efi.php.';
    }

    return $pendencias;
}

/**
 * Instancia o cliente Efí Pix pronto para uso (modo local).
 */
function criarClienteEfi(): EfiPixClient
{
    return new EfiPixClient(obterConfigEfi());
}

/**
 * Verifica se as tabelas locais de mensalidade já foram criadas no PostgreSQL.
 */
function mensalidadeTabelasExistem(PDO $pdo): bool
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    try {
        $stmt = $pdo->query("
            SELECT COUNT(*)
            FROM information_schema.tables
            WHERE table_schema = 'public'
              AND table_name IN ('assinatura_config', 'mensalidades_pagamentos')
        ");
        $cache = ((int)$stmt->fetchColumn() === 2);
    } catch (Throwable $e) {
        $cache = false;
    }

    return $cache;
}

/**
 * Garante que exista ao menos 1 registro em assinatura_config e retorna a linha.
 */
function obterOuCriarConfigAssinatura(PDO $pdo): ?array
{
    if (!mensalidadeTabelasExistem($pdo)) {
        return null;
    }

    $stmt = $pdo->query("SELECT * FROM assinatura_config ORDER BY id ASC LIMIT 1");
    $row  = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        $cfg      = obterConfigEfi();
        $proxVenc = date('Y-m-d', strtotime('+30 days'));
        $ins      = $pdo->prepare("
            INSERT INTO assinatura_config (plano_nome, valor_mensal, dia_vencimento, proximo_vencimento, dias_tolerancia, status)
            VALUES (:plano, :valor, :dia, :prox, :tol, 'ATIVA')
            RETURNING *
        ");
        $ins->execute([
            ':plano' => $cfg['plano_padrao'],
            ':valor' => $cfg['valor_padrao'],
            ':dia'   => (int)date('d'),
            ':prox'  => $proxVenc,
            ':tol'   => $cfg['dias_tolerancia'],
        ]);
        $row = $ins->fetch(PDO::FETCH_ASSOC);
    }

    return $row ?: null;
}

/**
 * Converte a resposta /api/v1/licenca do Portal Manager para o formato unificado da assinatura.
 */
function mapearLicencaPortalManager(array $res, array $pmCfg, PortalManagerClient $client): array
{
    $lic            = $res['licenca'] ?? [];
    $situacaoPm     = strtoupper((string)($lic['situacao'] ?? 'EM_DIA'));
    $mapaSituacao   = [
        'EM_DIA'           => 'ATIVA',
        'AVISO_VENCIMENTO' => 'AVISO_VENCIMENTO',
        'TOLERANCIA'       => 'TOLERANCIA',
        'BLOQUEADO'        => 'BLOQUEADA',
        'ISENTA'           => 'ISENTA',
    ];
    $situacao        = $mapaSituacao[$situacaoPm] ?? 'ATIVA';
    $diasTolerancia  = max(0, (int)($lic['dias_tolerancia'] ?? 5));
    $diasAtraso      = max(0, (int)($lic['dias_atraso'] ?? 0));
    $diasAteBloqueio = max(0, $diasTolerancia - $diasAtraso);

    return [
        'modo'               => 'portal_manager',
        'pm_configurado'     => true,
        'pm_origem'          => $pmCfg['origem'],
        'pm_url'             => $pmCfg['api_url'],
        'pm_key_mascarada'   => $client->getApiKeyMascarada(),
        'pm_tem_arquivo'     => !empty($pmCfg['tem_arquivo']),
        'pm_cache_fallback'  => !empty($res['cache_fallback']),
        'pm_erro_conexao'    => false,
        'migrado'            => true,
        'id'                 => (int)($lic['sistema_id'] ?? 0),
        'sistema_nome'       => (string)($lic['sistema_nome'] ?? ($pmCfg['sistema_nome'] ?? '')),
        'plano_nome'         => (string)($lic['plano_nome'] ?? 'Plano Mensal AtendeAí'),
        'valor_mensal'       => (float)($lic['valor_mensal'] ?? 0),
        'dia_vencimento'     => (int)($lic['dia_vencimento'] ?? 10),
        'proximo_vencimento' => (string)($lic['proximo_vencimento'] ?? date('Y-m-d')),
        'dias_tolerancia'    => $diasTolerancia,
        'dias_restantes'     => (int)($lic['dias_restantes'] ?? 0),
        'dias_atraso'        => $diasAtraso,
        'dias_ate_bloqueio'  => $diasAteBloqueio,
        'situacao'           => $situacao,
        'status_db'          => strtoupper((string)($lic['status'] ?? 'ATIVA')),
        'bloqueado'          => !empty($lic['bloqueado']),
        'mensagem'           => (string)($lic['mensagem'] ?? ''),
        'suporte_nao_lidas'  => (int)($res['suporte_nao_lidas'] ?? 0),
        'ambiente'           => 'producao',
        'efi_configurado'    => true,
        'efi_pendencias'     => [],
    ];
}

/**
 * Calcula o status completo da assinatura.
 * Quando conectado ao Portal Manager, valida a licença diretamente contra a API /api/v1/licenca.
 */
function obterStatusAssinatura(PDO $pdo, bool $ignorarCache = false): array
{
    $pmCfg = obterConfigPortalManager($pdo);

    if ($pmCfg['configurado'] && class_exists('PortalManagerClient')) {
        $ttl    = resolverTtlCachePortalManager($pmCfg['api_url']);
        $client = new PortalManagerClient($pmCfg['api_url'], $pmCfg['api_key'], $ttl);
        $res    = $client->consultarLicenca($ignorarCache);

        if (!empty($res['ok']) && !empty($res['licenca'])) {
            return mapearLicencaPortalManager($res, $pmCfg, $client);
        }

        // Chave revogada ou inválida (HTTP 401/403) -> bloqueia até informar uma chave válida
        if (!empty($res['chave_invalida'])) {
            return [
                'modo'               => 'portal_manager',
                'pm_configurado'     => true,
                'pm_origem'          => $pmCfg['origem'],
                'pm_url'             => $pmCfg['api_url'],
                'pm_key_mascarada'   => $client->getApiKeyMascarada(),
                'pm_tem_arquivo'     => !empty($pmCfg['tem_arquivo']),
                'pm_cache_fallback'  => false,
                'pm_erro_conexao'    => false,
                'migrado'            => true,
                'id'                 => 0,
                'sistema_nome'       => (string)($pmCfg['sistema_nome'] ?? ''),
                'plano_nome'         => 'Licença Inválida / Revogada',
                'valor_mensal'       => 0.0,
                'dia_vencimento'     => 10,
                'proximo_vencimento' => date('Y-m-d'),
                'dias_tolerancia'    => 0,
                'dias_restantes'     => 0,
                'dias_atraso'        => 0,
                'dias_ate_bloqueio'  => 0,
                'situacao'           => 'CHAVE_INVALIDA',
                'status_db'          => 'REVOGADA',
                'bloqueado'          => true,
                'mensagem'           => (string)($res['erro'] ?? 'Chave de licença inválida ou revogada no Portal Manager. Informe uma nova chave para liberar o sistema.'),
                'suporte_nao_lidas'  => 0,
                'ambiente'           => 'producao',
                'efi_configurado'    => false,
                'efi_pendencias'     => [],
            ];
        }

        // Falha temporária de rede sem cache válido -> não trava vendas, mas exibe aviso na tela de assinatura
        return [
            'modo'               => 'portal_manager',
            'pm_configurado'     => true,
            'pm_origem'          => $pmCfg['origem'],
            'pm_url'             => $pmCfg['api_url'],
            'pm_key_mascarada'   => $client->getApiKeyMascarada(),
            'pm_tem_arquivo'     => !empty($pmCfg['tem_arquivo']),
            'pm_cache_fallback'  => false,
            'pm_erro_conexao'    => true,
            'migrado'            => true,
            'id'                 => 0,
            'sistema_nome'       => (string)($pmCfg['sistema_nome'] ?? ''),
            'plano_nome'         => 'Plano AtendeAí',
            'valor_mensal'       => 0.0,
            'dia_vencimento'     => 10,
            'proximo_vencimento' => date('Y-m-d'),
            'dias_tolerancia'    => 5,
            'dias_restantes'     => 0,
            'dias_atraso'        => 0,
            'dias_ate_bloqueio'  => 5,
            'situacao'           => 'ERRO_CONEXAO',
            'status_db'          => 'INDEFINIDO',
            'bloqueado'          => false,
            'mensagem'           => 'Não foi possível comunicar com o Portal Manager agora: ' . (string)($res['erro'] ?? 'falha de conexão.'),
            'suporte_nao_lidas'  => 0,
            'ambiente'           => 'producao',
            'efi_configurado'    => false,
            'efi_pendencias'     => [],
        ];
    }

    // Modo legado/local (quando Portal Manager ainda não foi vinculado)
    $cfg        = obterConfigEfi();
    $pendencias = verificarPendenciasEfi();

    if (!mensalidadeTabelasExistem($pdo)) {
        return [
            'modo'               => 'local',
            'pm_configurado'     => false,
            'pm_origem'          => 'nenhuma',
            'pm_url'             => $pmCfg['api_url'],
            'pm_key_mascarada'   => '',
            'pm_tem_arquivo'     => false,
            'pm_cache_fallback'  => false,
            'pm_erro_conexao'    => false,
            'migrado'            => false,
            'sistema_nome'       => '',
            'plano_nome'         => $cfg['plano_padrao'],
            'valor_mensal'       => $cfg['valor_padrao'],
            'dia_vencimento'     => (int)date('d'),
            'proximo_vencimento' => date('Y-m-d', strtotime('+30 days')),
            'dias_tolerancia'    => $cfg['dias_tolerancia'],
            'dias_restantes'     => 30,
            'dias_atraso'        => 0,
            'dias_ate_bloqueio'  => $cfg['dias_tolerancia'],
            'situacao'           => 'NAO_VINCULADO',
            'status_db'          => 'PENDENTE',
            'bloqueado'          => false,
            'mensagem'           => 'Informe a chave da assinatura gerada no Portal Manager para vincular e validar sua licença.',
            'suporte_nao_lidas'  => 0,
            'ambiente'           => $cfg['ambiente'],
            'efi_configurado'    => empty($pendencias),
            'efi_pendencias'     => $pendencias,
        ];
    }

    $row      = obterOuCriarConfigAssinatura($pdo);
    $hoje     = new DateTimeImmutable('today');
    $venc     = new DateTimeImmutable($row['proximo_vencimento']);
    $diffDays = (int)$hoje->diff($venc)->format('%r%a');

    $diasTolerancia = max(0, (int)($row['dias_tolerancia'] ?? $cfg['dias_tolerancia']));
    $diasAviso      = max(1, (int)$cfg['dias_aviso']);
    $statusDb       = strtoupper((string)($row['status'] ?? 'ATIVA'));

    $diasAtraso      = $diffDays < 0 ? abs($diffDays) : 0;
    $diasAteBloqueio = max(0, $diasTolerancia - $diasAtraso);
    $bloqueado       = false;
    $situacao        = 'ATIVA';

    if ($statusDb === 'ISENTA') {
        $situacao  = 'ISENTA';
        $bloqueado = false;
    } elseif ($statusDb === 'SUSPENSA') {
        $situacao  = 'BLOQUEADA';
        $bloqueado = true;
    } elseif ($diffDays < 0) {
        if ($diasAtraso > $diasTolerancia) {
            $situacao  = 'BLOQUEADA';
            $bloqueado = true;
        } else {
            $situacao  = 'TOLERANCIA';
            $bloqueado = false;
        }
    } elseif ($diffDays <= $diasAviso) {
        $situacao  = 'AVISO_VENCIMENTO';
        $bloqueado = false;
    } else {
        $situacao  = 'ATIVA';
        $bloqueado = false;
    }

    return [
        'modo'               => 'local',
        'pm_configurado'     => false,
        'pm_origem'          => 'nenhuma',
        'pm_url'             => $pmCfg['api_url'],
        'pm_key_mascarada'   => '',
        'pm_tem_arquivo'     => false,
        'pm_cache_fallback'  => false,
        'pm_erro_conexao'    => false,
        'migrado'            => true,
        'id'                 => (int)$row['id'],
        'sistema_nome'       => '',
        'plano_nome'         => (string)$row['plano_nome'],
        'valor_mensal'       => (float)$row['valor_mensal'],
        'dia_vencimento'     => (int)$row['dia_vencimento'],
        'proximo_vencimento' => (string)$row['proximo_vencimento'],
        'dias_tolerancia'    => $diasTolerancia,
        'dias_restantes'     => $diffDays,
        'dias_atraso'        => $diasAtraso,
        'dias_ate_bloqueio'  => $diasAteBloqueio,
        'situacao'           => $situacao,
        'status_db'          => $statusDb,
        'bloqueado'          => $bloqueado,
        'mensagem'           => '',
        'suporte_nao_lidas'  => 0,
        'ambiente'           => $cfg['ambiente'],
        'efi_configurado'    => empty($pendencias),
        'efi_pendencias'     => $pendencias,
    ];
}

/**
 * Marca cobranças pendentes expiradas no banco local.
 */
function expirarCobrancasVencidas(PDO $pdo): void
{
    if (!mensalidadeTabelasExistem($pdo)) {
        return;
    }
    $pdo->exec("
        UPDATE mensalidades_pagamentos
        SET status = 'EXPIRADO', atualizado_em = CURRENT_TIMESTAMP
        WHERE status = 'PENDENTE'
          AND expira_em IS NOT NULL
          AND expira_em < CURRENT_TIMESTAMP
    ");
}

/**
 * Busca uma cobrança Pix pendente e ainda válida (não expirada) no mesmo ambiente e valor (modo local).
 */
function buscarCobrancaPendenteAtiva(PDO $pdo, float $valor, string $ambiente): ?array
{
    expirarCobrancasVencidas($pdo);

    $stmt = $pdo->prepare("
        SELECT *
        FROM mensalidades_pagamentos
        WHERE status = 'PENDENTE'
          AND ambiente = :ambiente
          AND valor = :valor
          AND (expira_em IS NULL OR expira_em > CURRENT_TIMESTAMP + INTERVAL '2 minutes')
        ORDER BY id DESC
        LIMIT 1
    ");
    $stmt->execute([
        ':ambiente' => $ambiente,
        ':valor'    => number_format($valor, 2, '.', ''),
    ]);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

/**
 * Lista o histórico de mensalidades (Portal Manager quando conectado, ou banco local).
 */
function listarHistoricoMensalidades(PDO $pdo, int $limite = 50): array
{
    $client = criarClientePortalManager($pdo);
    if ($client && $client->estaConfigurado()) {
        try {
            $res = $client->listarPagamentos();
            if (!empty($res['ok']) && isset($res['pagamentos']) && is_array($res['pagamentos'])) {
                $lista = array_slice($res['pagamentos'], 0, max(1, $limite));
                return array_map(static function (array $p): array {
                    return [
                        'id'                => (int)($p['id'] ?? 0),
                        'txid'              => (string)($p['txid'] ?? ''),
                        'loc_id'            => $p['loc_id'] ?? null,
                        'e2eid'             => $p['e2eid'] ?? null,
                        'referencia'        => (string)($p['referencia'] ?? '-'),
                        'valor'             => (float)($p['valor'] ?? 0),
                        'metodo'            => (string)($p['metodo'] ?? 'PIX'),
                        'status'            => strtoupper((string)($p['status'] ?? 'PENDENTE')),
                        'ambiente'          => (string)($p['ambiente'] ?? 'producao'),
                        'pix_copia_cola'    => (string)($p['pix_copia_cola'] ?? ''),
                        'qrcode_base64'     => (string)($p['qrcode_base64'] ?? ''),
                        'link_visualizacao' => (string)($p['link_visualizacao'] ?? ''),
                        'expira_em'          => $p['expira_em'] ?? null,
                        'segundos_restantes' => isset($p['segundos_restantes']) ? max(0, (int)$p['segundos_restantes']) : null,
                        'pago_em'            => $p['pago_em'] ?? null,
                        'criado_em'         => $p['criado_em'] ?? null,
                    ];
                }, $lista);
            }
        } catch (Throwable $e) {
            return [];
        }
        return [];
    }

    if (!mensalidadeTabelasExistem($pdo)) {
        return [];
    }

    expirarCobrancasVencidas($pdo);

    $stmt = $pdo->prepare("
        SELECT id, txid, loc_id, e2eid, referencia, valor, status, ambiente,
               pix_copia_cola, qrcode_base64, link_visualizacao,
               expira_em, pago_em, criado_em, atualizado_em
        FROM mensalidades_pagamentos
        ORDER BY id DESC
        LIMIT :limite
    ");
    $stmt->bindValue(':limite', max(1, $limite), PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Calcula o rótulo de referência da mensalidade (ex: 12/2026) baseado no próximo vencimento.
 */
function calcularReferenciaMensalidade(string $proximoVencimento): string
{
    $ts = strtotime($proximoVencimento);
    if ($ts === false) {
        return date('m/Y');
    }
    return date('m/Y', $ts);
}

/**
 * Confirma um pagamento de mensalidade de forma IDEMPOTENTE (modo local).
 */
function confirmarPagamentoMensalidade(PDO $pdo, string $txid, array $dadosEfi): array
{
    $iniciouTransacao = !$pdo->inTransaction();
    if ($iniciouTransacao) {
        $pdo->beginTransaction();
    }

    try {
        $stmt = $pdo->prepare("
            SELECT * FROM mensalidades_pagamentos
            WHERE txid = :txid
            FOR UPDATE
        ");
        $stmt->execute([':txid' => $txid]);
        $cobranca = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$cobranca) {
            if ($iniciouTransacao) {
                $pdo->rollBack();
            }
            throw new RuntimeException('Cobrança não encontrada no histórico local (txid: ' . $txid . ').');
        }

        if (strtoupper((string)$cobranca['status']) === 'PAGO') {
            $cfgRow = obterOuCriarConfigAssinatura($pdo);
            if ($iniciouTransacao) {
                $pdo->commit();
            }
            return [
                'ja_pago'         => true,
                'novo_vencimento' => $cfgRow['proximo_vencimento'] ?? date('Y-m-d'),
            ];
        }

        $pagoEm = $dadosEfi['pago_em'] ?? date('Y-m-d H:i:s');
        $e2eid  = $dadosEfi['e2eid'] ?? null;

        $updPag = $pdo->prepare("
            UPDATE mensalidades_pagamentos
            SET status = 'PAGO',
                e2eid = COALESCE(:e2eid, e2eid),
                pago_em = :pago_em,
                payload_retorno = :payload,
                atualizado_em = CURRENT_TIMESTAMP
            WHERE id = :id
        ");
        $updPag->execute([
            ':e2eid'   => $e2eid,
            ':pago_em' => $pagoEm,
            ':payload' => json_encode($dadosEfi['raw'] ?? $dadosEfi, JSON_UNESCAPED_UNICODE),
            ':id'      => $cobranca['id'],
        ]);

        $stmtAss = $pdo->query("SELECT * FROM assinatura_config ORDER BY id ASC LIMIT 1 FOR UPDATE");
        $ass     = $stmtAss->fetch(PDO::FETCH_ASSOC);

        $hojeStr = date('Y-m-d');
        $baseStr = (!empty($ass['proximo_vencimento']) && $ass['proximo_vencimento'] > $hojeStr)
            ? $ass['proximo_vencimento']
            : $hojeStr;

        $novoVencimento = date('Y-m-d', strtotime($baseStr . ' +30 days'));

        if ($ass) {
            $updAss = $pdo->prepare("
                UPDATE assinatura_config
                SET proximo_vencimento = :novo_venc,
                    status = 'ATIVA',
                    atualizado_em = CURRENT_TIMESTAMP
                WHERE id = :id
            ");
            $updAss->execute([
                ':novo_venc' => $novoVencimento,
                ':id'        => $ass['id'],
            ]);
        }

        if ($iniciouTransacao) {
            $pdo->commit();
        }

        return [
            'ja_pago'         => false,
            'novo_vencimento' => $novoVencimento,
        ];
    } catch (Throwable $e) {
        if ($iniciouTransacao && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Registra log técnico em backups/efi_webhook.log (pasta protegida por .htaccess).
 */
function registrarLogEfi(string $evento, array $contexto = []): void
{
    $logDir = __DIR__ . '/backups';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0750, true);
    }
    $linha = sprintf(
        "[%s] %s | %s\n",
        date('Y-m-d H:i:s'),
        $evento,
        json_encode($contexto, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
    );
    @file_put_contents($logDir . '/efi_webhook.log', $linha, FILE_APPEND | LOCK_EX);
}
