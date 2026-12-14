<?php
/**
 * mensalidade_helper.php
 * Funções de negócio para assinatura, vencimento, bloqueio automático e pagamentos via Efí Bank.
 * Não exige sessão autenticada, podendo ser usado tanto nas telas internas quanto no webhook_efi.php.
 */

if (file_exists(__DIR__ . '/config_efi.php')) {
    require_once __DIR__ . '/config_efi.php';
}
require_once __DIR__ . '/EfiPixClient.php';

/**
 * Retorna array normalizado com a configuração atual da Efí Bank.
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
 * Instancia o cliente Efí Pix pronto para uso.
 */
function criarClienteEfi(): EfiPixClient
{
    return new EfiPixClient(obterConfigEfi());
}

/**
 * Verifica se as tabelas de mensalidade já foram criadas no PostgreSQL.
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
        $cfg = obterConfigEfi();
        $proxVenc = date('Y-m-d', strtotime('+30 days'));
        $ins = $pdo->prepare("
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
 * Calcula o status completo da assinatura, incluindo dias restantes, tolerância e bloqueio.
 */
function obterStatusAssinatura(PDO $pdo): array
{
    $cfg        = obterConfigEfi();
    $pendencias = verificarPendenciasEfi();

    if (!mensalidadeTabelasExistem($pdo)) {
        return [
            'migrado'            => false,
            'plano_nome'         => $cfg['plano_padrao'],
            'valor_mensal'       => $cfg['valor_padrao'],
            'proximo_vencimento' => date('Y-m-d', strtotime('+30 days')),
            'dias_tolerancia'    => $cfg['dias_tolerancia'],
            'dias_restantes'     => 30,
            'dias_atraso'        => 0,
            'dias_ate_bloqueio'  => $cfg['dias_tolerancia'],
            'situacao'           => 'NAO_MIGRADO',
            'status_db'          => 'ATIVA',
            'bloqueado'          => false,
            'ambiente'           => $cfg['ambiente'],
            'efi_configurado'    => empty($pendencias),
            'efi_pendencias'     => $pendencias,
        ];
    }

    $row = obterOuCriarConfigAssinatura($pdo);
    $hoje = new DateTimeImmutable('today');
    $venc = new DateTimeImmutable($row['proximo_vencimento']);
    $diffDays = (int)$hoje->diff($venc)->format('%r%a'); // >0 futuro, 0 hoje, <0 vencido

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
        'migrado'            => true,
        'id'                 => (int)$row['id'],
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
 * Busca uma cobrança Pix pendente e ainda válida (não expirada) no mesmo ambiente e valor.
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
 * Lista o histórico de mensalidades (mais recentes primeiro).
 */
function listarHistoricoMensalidades(PDO $pdo, int $limite = 50): array
{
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
 * Confirma um pagamento de mensalidade de forma IDEMPOTENTE (com lock transacional)
 * e renova automaticamente o próximo vencimento em +30 dias, desbloqueando o sistema.
 *
 * @return array ['ja_pago' => bool, 'novo_vencimento' => string]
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

        // Idempotência: se já foi confirmada antes (ex: webhook + polling), não renova duas vezes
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

        // Travar e atualizar a assinatura (+30 dias a partir do maior entre vencimento atual e hoje)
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
