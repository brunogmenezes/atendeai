<?php
/**
 * endpoint_suporte_manager.php
 * Proxy PHP interno para o widget de Chat de Suporte (mantém a API Key protegida no backend).
 * Utiliza automaticamente a chave configurada na tela Minha Assinatura (banco) ou em config_manager.php.
 */

header('Content-Type: application/json; charset=utf-8');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['loggedin'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'erro' => 'Sessão expirada. Faça login novamente.']);
    exit;
}

$acao         = $_POST['acao'] ?? $_GET['acao'] ?? '';
$usuarioId    = isset($_SESSION['user_id']) ? (string)$_SESSION['user_id'] : '';
$usuarioNome  = (string)($_SESSION['user_name'] ?? $_SESSION['username'] ?? $_SESSION['nome'] ?? 'Usuário');
$usuarioEmail = isset($_SESSION['user_email']) ? (string)$_SESSION['user_email'] : null;

// Libera o lock da sessão antes da chamada cURL ao Portal Manager para nunca travar cliques em outras páginas
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/mensalidade_helper.php';

$client = criarClientePortalManager($pdo);
if (!$client || !$client->estaConfigurado()) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'erro' => 'Integração com o Portal Manager não configurada.']);
    exit;
}

try {
    switch ($acao) {
        case 'listar_conversas': {
            $res = $client->listarConversasSuporte($usuarioId, $usuarioNome);
            unset($res['_http_code']);
            echo json_encode($res);
            exit;
        }

        case 'criar_conversa': {
            $assunto  = trim((string)($_POST['assunto'] ?? 'Suporte'));
            $mensagem = trim((string)($_POST['mensagem'] ?? ''));
            $res      = $client->criarConversaSuporte($assunto, $mensagem, $usuarioNome, $usuarioEmail, $usuarioId);
            unset($res['_http_code']);
            echo json_encode($res);
            exit;
        }

        case 'listar_mensagens': {
            $conversaId = (int)($_GET['conversa_id'] ?? 0);
            $res        = $client->listarMensagensSuporte($conversaId, $usuarioId, $usuarioNome);
            unset($res['_http_code']);
            echo json_encode($res);
            exit;
        }

        case 'enviar_mensagem': {
            $conversaId = (int)($_POST['conversa_id'] ?? 0);
            $conteudo   = trim((string)($_POST['conteudo'] ?? ''));
            $arquivo    = isset($_FILES['anexo']) && ($_FILES['anexo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK
                ? $_FILES['anexo']
                : null;
            $res = $client->enviarMensagemSuporte($conversaId, $conteudo, $usuarioNome, $arquivo, $usuarioId);
            unset($res['_http_code']);
            echo json_encode($res);
            exit;
        }

        default:
            http_response_code(400);
            echo json_encode(['ok' => false, 'erro' => 'Ação inválida.']);
            exit;
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'erro' => $e->getMessage()]);
}
