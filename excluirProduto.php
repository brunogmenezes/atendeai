<?php
include("config.php");
include("funcoes.php");

require_once 'auth.php';
require_once 'catalogo_helper.php';
verificarSessao();

// Verificando se o ID foi passado via POST
if (isset($_POST['id'])) {
    $idProduto = (int)$_POST['id'];

    // Remove arquivos físicos de modelos do catálogo vinculados ao produto (se houver)
    try {
        garantirTabelaProdutoModelos($pdo);
        $stmtFotos = $pdo->prepare("SELECT imagem FROM produto_modelos WHERE produto_id = :id");
        $stmtFotos->execute([':id' => $idProduto]);
        foreach ($stmtFotos->fetchAll(PDO::FETCH_COLUMN) as $imgRel) {
            removerArquivoModelo($imgRel);
        }
    } catch (Throwable $e) {
        // Segue com a exclusão mesmo se a tabela não existir ainda
    }

    // Excluindo o produto
    $query = "DELETE FROM produtos WHERE id = :id";
    $stmt = $pdo->prepare($query);
    $stmt->execute([':id' => $idProduto]);

    // Registra a auditoria
            registrarAuditoria(
                $_SESSION['user_id'],
                'Excluiu um produto',
                $_SERVER['REMOTE_ADDR'],
                ['idProduto' => $_POST['id'], 'username' => $_SESSION['username']]
            );

    // Redirecionando ap�s a exclus�o
    header('Location: index.php?page=ListarProdutos');
    exit;
}
?>
