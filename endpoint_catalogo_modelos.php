<?php
/**
 * API Administrativa do Catálogo de Modelos (Fotos por Produto)
 * Ações: listar (GET), upload (POST), toggle (POST), renomear (POST), excluir (POST)
 */

require_once 'auth.php';
verificarSessao();

header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', 0);
error_reporting(E_ALL);

if (!temPermissao('listar_produtos')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Sem permissão para gerenciar o catálogo de produtos.']);
    exit;
}

require_once 'config.php';
require_once 'catalogo_helper.php';

try {
    garantirTabelaProdutoModelos($pdo);

    $action = $_REQUEST['action'] ?? 'listar';

    // Helper para retornar os dados atualizados de um produto + seus modelos
    $carregarProdutoEModelos = function (int $produtoId) use ($pdo): array {
        $stmtProd = $pdo->prepare("SELECT id, nome, descricao, preco_venda, quantidade FROM produtos WHERE id = :id");
        $stmtProd->execute([':id' => $produtoId]);
        $produto = $stmtProd->fetch(PDO::FETCH_ASSOC);

        if (!$produto) {
            throw new Exception('Produto não encontrado.');
        }

        $stmtMod = $pdo->prepare("
            SELECT id, produto_id, titulo, imagem, disponivel, criado_em
            FROM produto_modelos
            WHERE produto_id = :produto_id
            ORDER BY disponivel DESC, id DESC
        ");
        $stmtMod->execute([':produto_id' => $produtoId]);
        $modelos = $stmtMod->fetchAll(PDO::FETCH_ASSOC);

        $baseUrl = obterUrlBaseCatalogo();
        $linkPublico = $baseUrl . '/catalogo.php?p=' . $produtoId;

        $disponiveisCount = 0;
        foreach ($modelos as &$m) {
            $m['id'] = (int)$m['id'];
            $m['produto_id'] = (int)$m['produto_id'];
            $m['disponivel'] = ($m['disponivel'] === true || $m['disponivel'] === 't' || $m['disponivel'] === 1 || $m['disponivel'] === '1');
            $m['titulo_exibicao'] = formatarTituloModelo($m);
            $m['url_imagem'] = 'uploads/' . $m['imagem'];
            $m['link_modelo'] = $baseUrl . '/catalogo.php?m=' . $m['id'];
            if ($m['disponivel']) {
                $disponiveisCount++;
            }
        }
        unset($m);

        return [
            'produto' => [
                'id' => (int)$produto['id'],
                'nome' => $produto['nome'],
                'preco_venda' => (float)$produto['preco_venda'],
                'quantidade' => (int)$produto['quantidade'],
                'link_publico' => $linkPublico
            ],
            'total' => count($modelos),
            'disponiveis' => $disponiveisCount,
            'modelos' => $modelos
        ];
    };

    if ($action === 'listar') {
        $produtoId = (int)($_GET['produto_id'] ?? 0);
        if ($produtoId <= 0) {
            throw new Exception('ID do produto inválido.');
        }
        $payload = $carregarProdutoEModelos($produtoId);
        echo json_encode(array_merge(['success' => true], $payload));
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Método não permitido.']);
        exit;
    }

    if ($action === 'upload') {
        $produtoId = (int)($_POST['produto_id'] ?? 0);
        $tituloBase = trim((string)($_POST['titulo'] ?? ''));

        if ($produtoId <= 0) {
            throw new Exception('Produto inválido.');
        }

        // Confirma existência do produto
        $stmtCheck = $pdo->prepare("SELECT id FROM produtos WHERE id = :id");
        $stmtCheck->execute([':id' => $produtoId]);
        if (!$stmtCheck->fetchColumn()) {
            throw new Exception('Produto não encontrado.');
        }

        if (empty($_FILES['imagens'])) {
            throw new Exception('Selecione pelo menos uma foto para enviar.');
        }

        // Normaliza array de $_FILES para upload único ou múltiplo
        $arquivos = [];
        if (is_array($_FILES['imagens']['name'])) {
            $totalArq = count($_FILES['imagens']['name']);
            for ($i = 0; $i < $totalArq; $i++) {
                if ($_FILES['imagens']['error'][$i] === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                $arquivos[] = [
                    'name'     => $_FILES['imagens']['name'][$i],
                    'type'     => $_FILES['imagens']['type'][$i],
                    'tmp_name' => $_FILES['imagens']['tmp_name'][$i],
                    'error'    => $_FILES['imagens']['error'][$i],
                    'size'     => $_FILES['imagens']['size'][$i]
                ];
            }
        } else {
            if ($_FILES['imagens']['error'] !== UPLOAD_ERR_NO_FILE) {
                $arquivos[] = $_FILES['imagens'];
            }
        }

        if (empty($arquivos)) {
            throw new Exception('Nenhuma imagem válida foi selecionada.');
        }

        $enviados = 0;
        $erros = [];
        $stmtIns = $pdo->prepare("
            INSERT INTO produto_modelos (produto_id, titulo, imagem, disponivel)
            VALUES (:produto_id, :titulo, :imagem, TRUE)
        ");

        foreach ($arquivos as $idx => $arq) {
            try {
                $caminhoRelativo = salvarFotoModelo($arq, $produtoId);
                $tituloFinal = null;
                if ($tituloBase !== '') {
                    $tituloFinal = (count($arquivos) > 1)
                        ? mb_substr($tituloBase, 0, 110) . ' #' . ($idx + 1)
                        : mb_substr($tituloBase, 0, 120);
                }

                $stmtIns->execute([
                    ':produto_id' => $produtoId,
                    ':titulo'     => $tituloFinal,
                    ':imagem'     => $caminhoRelativo
                ]);
                $enviados++;
            } catch (Exception $e) {
                $erros[] = ($arq['name'] ?? 'Arquivo') . ': ' . $e->getMessage();
            }
        }

        if ($enviados === 0) {
            throw new Exception('Não foi possível salvar nenhuma imagem. ' . implode(' | ', $erros));
        }

        $payload = $carregarProdutoEModelos($produtoId);
        echo json_encode(array_merge([
            'success' => true,
            'enviados' => $enviados,
            'avisos' => $erros,
            'message' => $enviados === 1 ? '1 foto adicionada ao catálogo!' : "$enviados fotos adicionadas ao catálogo!"
        ], $payload));
        exit;
    }

    if ($action === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            throw new Exception('Modelo inválido.');
        }

        $stmt = $pdo->prepare("UPDATE produto_modelos SET disponivel = NOT disponivel WHERE id = :id RETURNING produto_id, disponivel");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            throw new Exception('Modelo não encontrado.');
        }

        $payload = $carregarProdutoEModelos((int)$row['produto_id']);
        $disp = ($row['disponivel'] === true || $row['disponivel'] === 't' || $row['disponivel'] === 1 || $row['disponivel'] === '1');
        echo json_encode(array_merge([
            'success' => true,
            'message' => $disp ? 'Modelo marcado como disponível.' : 'Modelo marcado como esgotado.'
        ], $payload));
        exit;
    }

    if ($action === 'renomear') {
        $id = (int)($_POST['id'] ?? 0);
        $titulo = trim((string)($_POST['titulo'] ?? ''));
        if ($id <= 0) {
            throw new Exception('Modelo inválido.');
        }

        $tituloDb = $titulo === '' ? null : mb_substr($titulo, 0, 120);
        $stmt = $pdo->prepare("UPDATE produto_modelos SET titulo = :titulo WHERE id = :id RETURNING produto_id");
        $stmt->execute([':titulo' => $tituloDb, ':id' => $id]);
        $produtoId = $stmt->fetchColumn();

        if (!$produtoId) {
            throw new Exception('Modelo não encontrado.');
        }

        $payload = $carregarProdutoEModelos((int)$produtoId);
        echo json_encode(array_merge([
            'success' => true,
            'message' => 'Nome do modelo atualizado.'
        ], $payload));
        exit;
    }

    if ($action === 'excluir') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            throw new Exception('Modelo inválido.');
        }

        $stmt = $pdo->prepare("DELETE FROM produto_modelos WHERE id = :id RETURNING produto_id, imagem");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            throw new Exception('Modelo não encontrado.');
        }

        removerArquivoModelo($row['imagem'] ?? null);

        $payload = $carregarProdutoEModelos((int)$row['produto_id']);
        echo json_encode(array_merge([
            'success' => true,
            'message' => 'Foto removida do catálogo.'
        ], $payload));
        exit;
    }

    throw new Exception('Ação desconhecida.');
} catch (Throwable $e) {
    if (ob_get_length()) {
        ob_clean();
    }
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    exit;
}
