<?php
/**
 * webhook_efi.php
 * Endpoint para recebimento automático de notificações Pix da Efí Bank.
 *
 * URL para cadastrar na Efí:
 *   https://seudominio.com/webhook_efi.php?token=SEU_EFI_WEBHOOK_TOKEN
 *
 * Segurança:
 *   1. Valida o token secreto via query string (?token=...).
 *   2. Para cada Pix recebido, confirma diretamente na API Efí (GET /v2/cob/{txid})
 *      antes de dar baixa e liberar a mensalidade.
 */

header('Content-Type: application/json; charset=utf-8');

require_once 'config.php';
require_once 'mensalidade_helper.php';

$cfg = obterConfigEfi();

// 1. Validar token secreto na URL
$tokenEsperado = (string)($cfg['webhook_token'] ?? '');
$tokenRecebido = (string)($_GET['token'] ?? '');

if ($tokenEsperado === '' || !hash_equals($tokenEsperado, $tokenRecebido)) {
    registrarLogEfi('WEBHOOK_TOKEN_INVALIDO', ['ip' => $_SERVER['REMOTE_ADDR'] ?? '']);
    http_response_code(403);
    echo json_encode(['ok' => false, 'erro' => 'Token inválido.']);
    exit;
}

// 2. Ler corpo da requisição
$rawBody = file_get_contents('php://input');
$payload = json_decode((string)$rawBody, true);

// A Efí envia uma chamada de validação inicial ao cadastrar o webhook (pode vir vazia ou sem chave 'pix')
if (!is_array($payload) || empty($payload['pix']) || !is_array($payload['pix'])) {
    registrarLogEfi('WEBHOOK_PING_VALIDACAO', ['method' => $_SERVER['REQUEST_METHOD'] ?? '']);
    http_response_code(200);
    echo json_encode(['ok' => true, 'mensagem' => 'Webhook ativo.']);
    exit;
}

if (!mensalidadeTabelasExistem($pdo)) {
    registrarLogEfi('WEBHOOK_SEM_TABELAS', []);
    http_response_code(500);
    echo json_encode(['ok' => false, 'erro' => 'Tabelas de mensalidade não migradas.']);
    exit;
}

$processados = 0;
$erros       = [];

try {
    $efi = criarClienteEfi();

    foreach ($payload['pix'] as $item) {
        $txid = trim((string)($item['txid'] ?? ''));
        if ($txid === '') {
            continue;
        }

        // Verifica se esse txid pertence às mensalidades deste sistema
        $stmt = $pdo->prepare("SELECT id, status FROM mensalidades_pagamentos WHERE txid = :txid LIMIT 1");
        $stmt->execute([':txid' => $txid]);
        $local = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$local) {
            registrarLogEfi('WEBHOOK_TXID_IGNORADO', ['txid' => $txid]);
            continue;
        }

        if (strtoupper((string)$local['status']) === 'PAGO') {
            $processados++;
            continue;
        }

        // Confirmação ativa junto à Efí Bank (evita falsificação de webhook)
        try {
            $consulta = $efi->consultarCobranca($txid);
            if ($consulta['pago']) {
                $res = confirmarPagamentoMensalidade($pdo, $txid, $consulta);
                $processados++;
                registrarLogEfi('WEBHOOK_PAGAMENTO_CONFIRMADO', [
                    'txid'            => $txid,
                    'e2eid'           => $consulta['e2eid'],
                    'novo_vencimento' => $res['novo_vencimento'],
                ]);
            }
        } catch (Throwable $ex) {
            $erros[] = $txid . ': ' . $ex->getMessage();
            registrarLogEfi('WEBHOOK_ERRO_TXID', ['txid' => $txid, 'erro' => $ex->getMessage()]);
        }
    }

    http_response_code(200);
    echo json_encode([
        'ok'          => true,
        'processados' => $processados,
        'erros'       => $erros,
    ]);
} catch (Throwable $e) {
    registrarLogEfi('WEBHOOK_ERRO_GERAL', ['erro' => $e->getMessage()]);
    http_response_code(500);
    echo json_encode(['ok' => false, 'erro' => $e->getMessage()]);
}
