<?php
/**
 * endpoint_mensalidade.php
 * API JSON interna para:
 * - Ativação / troca / validação de Chave de Licença do Portal Manager
 * - Geração e consulta de Pix (centralizado no Portal Manager ou local Efí Bank)
 * - Histórico de pagamentos e sincronização em tempo real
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
    echo json_encode(['ok' => false, 'erro' => 'Você não tem permissão para gerenciar a assinatura.']);
    exit;
}

$usuarioIdSessao = (int)$_SESSION['user_id'];
// Libera lock da sessão antes das chamadas externas (Portal Manager / Efí)
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

$acao     = $_POST['acao'] ?? $_GET['acao'] ?? '';
$pmClient = criarClientePortalManager($pdo);
$usandoPm = ($pmClient !== null && $pmClient->estaConfigurado());

try {
    switch ($acao) {
        case 'ativar_chave': {
            $apiKey = trim((string)($_POST['api_key'] ?? ''));
            $apiUrl = trim((string)($_POST['api_url'] ?? ''));
            if ($apiUrl === '') {
                $pmAtual = obterConfigPortalManager($pdo);
                $apiUrl  = $pmAtual['api_url'] ?: PORTAL_MANAGER_DEFAULT_URL;
            }
            $apiUrl = rtrim($apiUrl, '/');

            if ($apiKey === '') {
                throw new RuntimeException('Informe a Chave da Assinatura gerada no Portal Manager.');
            }
            if (!preg_match('#^https?://[a-zA-Z0-9\.\-:_]+#', $apiUrl)) {
                throw new RuntimeException('URL do Portal Manager inválida. Use o formato https://...');
            }

            // Valida a chave em tempo real no Portal Manager antes de salvar
            $testClient = new PortalManagerClient($apiUrl, $apiKey, 0);
            $validacao  = $testClient->consultarLicenca(true);

            if (empty($validacao['ok']) || empty($validacao['licenca'])) {
                $msgErro = !empty($validacao['chave_invalida'])
                    ? 'Chave inválida ou revogada no Portal Manager. Verifique se copiou a chave completa.'
                    : (string)($validacao['erro'] ?? 'Não foi possível validar a chave no Portal Manager.');
                throw new RuntimeException($msgErro);
            }

            $sistemaNome = (string)($validacao['licenca']['sistema_nome'] ?? '');
            salvarConfigPortalManager($pdo, $apiUrl, $apiKey, $sistemaNome);

            // Salva o cache imediatamente para evitar segunda consulta na sequência
            $novoClient = new PortalManagerClient($apiUrl, $apiKey, 120);
            $status     = obterStatusAssinatura($pdo, true);

            registrarLogEfi('PORTAL_MANAGER_ATIVADO', [
                'sistema_nome' => $sistemaNome,
                'url'          => $apiUrl,
                'usuario_id'   => $_SESSION['user_id'],
            ]);

            echo json_encode([
                'ok'         => true,
                'mensagem'   => 'Chave validada e ativada com sucesso!',
                'assinatura' => $status,
            ]);
            exit;
        }

        case 'sincronizar_licenca': {
            $status = obterStatusAssinatura($pdo, true);
            echo json_encode([
                'ok'         => true,
                'assinatura' => $status,
            ]);
            exit;
        }

        case 'remover_chave': {
            removerConfigPortalManager($pdo);
            registrarLogEfi('PORTAL_MANAGER_DESCONECTADO', [
                'usuario_id' => $_SESSION['user_id'],
            ]);
            echo json_encode([
                'ok'         => true,
                'mensagem'   => 'Chave desconectada com sucesso.',
                'assinatura' => obterStatusAssinatura($pdo, true),
            ]);
            exit;
        }

        case 'gerar_pix': {
            $forcarNovo = !empty($_POST['forcar_novo']);

            if ($usandoPm) {
                $res = $pmClient->gerarPix($forcarNovo);
                if (empty($res['ok']) || empty($res['cobranca'])) {
                    throw new RuntimeException((string)($res['erro'] ?? 'Não foi possível gerar o Pix pelo Portal Manager.'));
                }
                echo json_encode([
                    'ok'          => true,
                    'reutilizado' => !empty($res['reutilizado']),
                    'cobranca'    => formatarCobrancaJson($res['cobranca']),
                ]);
                exit;
            }

            // Modo local (Efí direto)
            if (!mensalidadeTabelasExistem($pdo)) {
                throw new RuntimeException('Vincule a chave do Portal Manager ou execute run_migration_mensalidades.php.');
            }

            $assinatura = obterStatusAssinatura($pdo);
            $cfg        = obterConfigEfi();
            $valor      = (float)$assinatura['valor_mensal'];
            $ambiente   = (string)$assinatura['ambiente'];

            if ($valor <= 0) {
                throw new RuntimeException('O valor da mensalidade deve ser maior que zero.');
            }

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

            $stmtEmp    = $pdo->query("SELECT nome, cnpj FROM empresa LIMIT 1");
            $empresa    = $stmtEmp->fetch(PDO::FETCH_ASSOC) ?: [];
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

            if ($usandoPm) {
                $lista = listarHistoricoMensalidades($pdo, 50);
                foreach ($lista as $item) {
                    if ((string)$item['txid'] === $txid) {
                        echo json_encode([
                            'ok'       => true,
                            'cobranca' => formatarCobrancaJson($item),
                        ]);
                        exit;
                    }
                }
                throw new RuntimeException('Cobrança não encontrada no Portal Manager.');
            }

            if (!mensalidadeTabelasExistem($pdo)) {
                throw new RuntimeException('Tabelas de mensalidade não encontradas.');
            }

            expirarCobrancasVencidas($pdo);

            $stmt = $pdo->prepare("SELECT * FROM mensalidades_pagamentos WHERE txid = :txid LIMIT 1");
            $stmt->execute([':txid' => $txid]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row) {
                throw new RuntimeException('Cobrança não encontrada.');
            }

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

            if ($usandoPm) {
                $res = $pmClient->consultarPix($txid);
                if (empty($res['ok'])) {
                    throw new RuntimeException((string)($res['erro'] ?? 'Erro ao consultar cobrança no Portal Manager.'));
                }

                $pago = !empty($res['pago']);
                if ($pago) {
                    $pmClient->limparCacheLicenca();
                }

                $cob = $res['cobranca'] ?? [];
                echo json_encode([
                    'ok'         => true,
                    'pago'       => $pago,
                    'status'     => strtoupper((string)($cob['status'] ?? ($pago ? 'PAGO' : 'PENDENTE'))),
                    'status_efi' => strtoupper((string)($cob['status'] ?? '')),
                    'cobranca'   => !empty($cob) ? formatarCobrancaJson($cob) : null,
                    'assinatura' => $pago ? obterStatusAssinatura($pdo, true) : null,
                ]);
                exit;
            }

            if (!mensalidadeTabelasExistem($pdo)) {
                throw new RuntimeException('Tabelas de mensalidade não encontradas.');
            }

            $stmt = $pdo->prepare("SELECT * FROM mensalidades_pagamentos WHERE txid = :txid LIMIT 1");
            $stmt->execute([':txid' => $txid]);
            $local = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$local) {
                throw new RuntimeException('Cobrança não encontrada.');
            }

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
    if (isset($row['segundos_restantes']) && $row['segundos_restantes'] !== null && $row['segundos_restantes'] !== '') {
        $segundosRestantes = max(0, (int)$row['segundos_restantes']);
    } else {
        $expiraTs          = !empty($row['expira_em']) ? strtotime((string)$row['expira_em']) : null;
        $segundosRestantes = ($expiraTs !== null && $expiraTs !== false) ? max(0, $expiraTs - time()) : 0;
    }

    return [
        'id'                 => (int)($row['id'] ?? 0),
        'txid'               => (string)($row['txid'] ?? ''),
        'e2eid'              => $row['e2eid'] ?? null,
        'referencia'         => (string)($row['referencia'] ?? '-'),
        'valor'              => (float)($row['valor'] ?? 0),
        'valor_formatado'    => 'R$ ' . number_format((float)($row['valor'] ?? 0), 2, ',', '.'),
        'status'             => strtoupper((string)($row['status'] ?? 'PENDENTE')),
        'ambiente'           => (string)($row['ambiente'] ?? 'producao'),
        'pix_copia_cola'     => (string)($row['pix_copia_cola'] ?? ''),
        'qrcode_base64'      => (string)($row['qrcode_base64'] ?? ''),
        'link_visualizacao'  => (string)($row['link_visualizacao'] ?? ''),
        'expira_em'          => $row['expira_em'] ?? null,
        'segundos_restantes' => $segundosRestantes,
        'criado_em'          => !empty($row['criado_em']) ? date('d/m/Y H:i', strtotime((string)$row['criado_em'])) : '-',
        'pago_em'            => !empty($row['pago_em']) ? date('d/m/Y H:i', strtotime((string)$row['pago_em'])) : '-',
    ];
}
