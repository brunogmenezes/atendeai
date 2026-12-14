<?php
/**
 * endpoint_mensalidade.php
 * API JSON interna para geração de QR Code Pix (Efí Bank), verificação de pagamento em tempo real
 * e consulta do histórico de mensalidades.
 */

header('Content-Type: application/json; charset=utf-8');

require_once 'config.php';
require_once 'auth.php';
require_once 'mensalidade_helper.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['loggedin']) || empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'erro' => 'Sessão expirada. Faça login novamente.']);
    exit;
}

if (!temPermissao('gerenciar_mensalidade')) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'erro' => 'Você não tem permissão para gerenciar mensalidades.']);
    exit;
}

if (!mensalidadeTabelasExistem($pdo)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'erro' => 'As tabelas de mensalidade ainda não foram criadas. Execute run_migration_mensalidades.php primeiro.']);
    exit;
}

$acao = $_POST['acao'] ?? $_GET['acao'] ?? '';

try {
    switch ($acao) {
        case 'gerar_pix': {
            $forcarNovo = !empty($_POST['forcar_novo']);
            $assinatura = obterStatusAssinatura($pdo);
            $cfg        = obterConfigEfi();
            $valor      = (float)$assinatura['valor_mensal'];
            $ambiente   = (string)$assinatura['ambiente'];

            if ($valor <= 0) {
                throw new RuntimeException('O valor da mensalidade deve ser maior que zero.');
            }

            // Reaproveitar cobrança Pix ativa (ainda não expirada) para evitar duplicidade
            if (!$forcarNovo) {
                $ativa = buscarCobrancaPendenteAtiva($pdo, $valor, $ambiente);
                if ($ativa && !empty($ativa['pix_copia_cola'])) {
                    echo json_encode([
                        'ok'          => true,
                        'reutilizado' => true,
                        'cobranca'    => formatarCobrancaJson($ativa),
                    ]);
                    exit;
                }
            }

            // Buscar dados da empresa para identificação na cobrança
            $stmtEmp = $pdo->query("SELECT nome, cnpj FROM empresa LIMIT 1");
            $empresa = $stmtEmp->fetch(PDO::FETCH_ASSOC) ?: [];

            $referencia = calcularReferenciaMensalidade($assinatura['proximo_vencimento']);
            $nomeLoja   = trim((string)($empresa['nome'] ?? 'Cliente AtendeAí'));
            $descricao  = "Mensalidade AtendeAi ({$referencia}) - {$nomeLoja}";

            $devedor = null;
            if (!empty($empresa['nome']) && !empty($empresa['cnpj'])) {
                $devedor = [
                    'nome'      => $empresa['nome'],
                    'documento' => $empresa['cnpj'],
                ];
            }

            $efi = criarClienteEfi();
            $res = $efi->criarCobrancaPix($valor, $descricao, (int)$cfg['expiracao_pix'], $devedor);

            $ins = $pdo->prepare("
                INSERT INTO mensalidades_pagamentos
                    (txid, loc_id, referencia, valor, status, ambiente, pix_copia_cola, qrcode_base64, link_visualizacao, expira_em, usuario_id, payload_retorno)
                VALUES
                    (:txid, :loc_id, :referencia, :valor, 'PENDENTE', :ambiente, :copia_cola, :qrcode, :link, :expira_em, :usuario_id, :payload)
                RETURNING *
            ");
            $ins->execute([
                ':txid'       => $res['txid'],
                ':loc_id'     => $res['loc_id'],
                ':referencia' => $referencia,
                ':valor'      => number_format($valor, 2, '.', ''),
                ':ambiente'   => $ambiente,
                ':copia_cola' => $res['pix_copia_cola'],
                ':qrcode'     => $res['qrcode_base64'],
                ':link'       => $res['link_visualizacao'],
                ':expira_em'  => $res['expira_em'],
                ':usuario_id' => (int)$_SESSION['user_id'],
                ':payload'    => json_encode($res['raw'], JSON_UNESCAPED_UNICODE),
            ]);
            $nova = $ins->fetch(PDO::FETCH_ASSOC);

            registrarLogEfi('COBRANCA_CRIADA', [
                'txid'       => $res['txid'],
                'valor'      => $valor,
                'referencia' => $referencia,
                'ambiente'   => $ambiente,
                'usuario_id' => $_SESSION['user_id'],
            ]);

            echo json_encode([
                'ok'          => true,
                'reutilizado' => false,
                'cobranca'    => formatarCobrancaJson($nova),
            ]);
            exit;
        }

        case 'obter_qrcode': {
            $txid = trim((string)($_POST['txid'] ?? $_GET['txid'] ?? ''));
            if ($txid === '') {
                throw new RuntimeException('Identificador da cobrança (txid) não informado.');
            }

            expirarCobrancasVencidas($pdo);

            $stmt = $pdo->prepare("SELECT * FROM mensalidades_pagamentos WHERE txid = :txid LIMIT 1");
            $stmt->execute([':txid' => $txid]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row) {
                throw new RuntimeException('Cobrança não encontrada.');
            }

            // Se por algum motivo o QR Code base64 não estiver salvo mas houver loc_id, busca na Efí
            if (empty($row['qrcode_base64']) && !empty($row['loc_id']) && $row['status'] === 'PENDENTE') {
                $efi = criarClienteEfi();
                $qr  = $efi->obterQrCode((string)$row['loc_id']);
                $row['qrcode_base64']     = $qr['imagemQrcode'] ?? '';
                $row['pix_copia_cola']    = $qr['qrcode'] ?? $row['pix_copia_cola'];
                $row['link_visualizacao'] = $qr['linkVisualizacao'] ?? $row['link_visualizacao'];

                $upd = $pdo->prepare("
                    UPDATE mensalidades_pagamentos
                    SET qrcode_base64 = :qr, pix_copia_cola = :cc, link_visualizacao = :lk, atualizado_em = CURRENT_TIMESTAMP
                    WHERE id = :id
                ");
                $upd->execute([
                    ':qr' => $row['qrcode_base64'],
                    ':cc' => $row['pix_copia_cola'],
                    ':lk' => $row['link_visualizacao'],
                    ':id' => $row['id'],
                ]);
            }

            echo json_encode([
                'ok'       => true,
                'cobranca' => formatarCobrancaJson($row),
            ]);
            exit;
        }

        case 'verificar_status': {
            $txid = trim((string)($_POST['txid'] ?? $_GET['txid'] ?? ''));
            if ($txid === '') {
                throw new RuntimeException('Identificador da cobrança (txid) não informado.');
            }

            $stmt = $pdo->prepare("SELECT * FROM mensalidades_pagamentos WHERE txid = :txid LIMIT 1");
            $stmt->execute([':txid' => $txid]);
            $local = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$local) {
                throw new RuntimeException('Cobrança não encontrada.');
            }

            // Se já está pago localmente, retorna sucesso imediato sem consultar API novamente
            if (strtoupper((string)$local['status']) === 'PAGO') {
                echo json_encode([
                    'ok'         => true,
                    'pago'       => true,
                    'status'     => 'PAGO',
                    'cobranca'   => formatarCobrancaJson($local),
                    'assinatura' => obterStatusAssinatura($pdo),
                ]);
                exit;
            }

            $efi      = criarClienteEfi();
            $consulta = $efi->consultarCobranca($txid);

            if ($consulta['pago']) {
                $resConfirm = confirmarPagamentoMensalidade($pdo, $txid, $consulta);
                registrarLogEfi('PAGAMENTO_CONFIRMADO_POLLING', [
                    'txid'            => $txid,
                    'e2eid'           => $consulta['e2eid'],
                    'novo_vencimento' => $resConfirm['novo_vencimento'],
                ]);

                $stmt->execute([':txid' => $txid]);
                $atualizada = $stmt->fetch(PDO::FETCH_ASSOC);

                echo json_encode([
                    'ok'         => true,
                    'pago'       => true,
                    'status'     => 'PAGO',
                    'cobranca'   => formatarCobrancaJson($atualizada),
                    'assinatura' => obterStatusAssinatura($pdo),
                ]);
                exit;
            }

            // Se foi removida na Efí, reflete como CANCELADO
            if (in_array($consulta['status_efi'], ['REMOVIDA_PELO_USUARIO_RECEBEDOR', 'REMOVIDA_PELO_PSP'], true)) {
                $upd = $pdo->prepare("UPDATE mensalidades_pagamentos SET status = 'CANCELADO', atualizado_em = CURRENT_TIMESTAMP WHERE txid = :txid");
                $upd->execute([':txid' => $txid]);
                $local['status'] = 'CANCELADO';
            } else {
                expirarCobrancasVencidas($pdo);
                $stmt->execute([':txid' => $txid]);
                $local = $stmt->fetch(PDO::FETCH_ASSOC);
            }

            echo json_encode([
                'ok'         => true,
                'pago'       => false,
                'status'     => $local['status'],
                'status_efi' => $consulta['status_efi'],
                'cobranca'   => formatarCobrancaJson($local),
            ]);
            exit;
        }

        case 'listar_historico': {
            $historico  = listarHistoricoMensalidades($pdo, 50);
            $assinatura = obterStatusAssinatura($pdo);
            echo json_encode([
                'ok'         => true,
                'assinatura' => $assinatura,
                'historico'  => array_map('formatarCobrancaJson', $historico),
            ]);
            exit;
        }

        default:
            http_response_code(400);
            echo json_encode(['ok' => false, 'erro' => 'Ação inválida.']);
            exit;
    }
} catch (Throwable $e) {
    registrarLogEfi('ERRO_ENDPOINT', [
        'acao' => $acao,
        'erro' => $e->getMessage(),
    ]);
    http_response_code(400);
    echo json_encode([
        'ok'   => false,
        'erro' => $e->getMessage(),
    ]);
}

function formatarCobrancaJson(array $row): array
{
    $expiraTs = !empty($row['expira_em']) ? strtotime((string)$row['expira_em']) : null;
    $segundosRestantes = ($expiraTs !== null) ? max(0, $expiraTs - time()) : 0;

    return [
        'id'                 => (int)$row['id'],
        'txid'               => (string)$row['txid'],
        'e2eid'              => $row['e2eid'] ?? null,
        'referencia'         => (string)$row['referencia'],
        'valor'              => (float)$row['valor'],
        'valor_formatado'    => 'R$ ' . number_format((float)$row['valor'], 2, ',', '.'),
        'status'             => (string)$row['status'],
        'ambiente'           => (string)$row['ambiente'],
        'pix_copia_cola'     => (string)($row['pix_copia_cola'] ?? ''),
        'qrcode_base64'      => (string)($row['qrcode_base64'] ?? ''),
        'link_visualizacao'  => (string)($row['link_visualizacao'] ?? ''),
        'expira_em'          => $row['expira_em'] ?? null,
        'segundos_restantes' => $segundosRestantes,
        'criado_em'          => $row['criado_em'] ? date('d/m/Y H:i', strtotime((string)$row['criado_em'])) : '-',
        'pago_em'            => $row['pago_em'] ? date('d/m/Y H:i', strtotime((string)$row['pago_em'])) : '-',
    ];
}
