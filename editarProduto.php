<?php
include("config.php");

require_once 'auth.php';
verificarSessao();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id'])) {
    $id = (int) $_POST['id'];
    $nome = trim($_POST['nome']);
    $descricao = trim($_POST['descricao']);
    $preco_custo = trim($_POST['preco_custo']);
    $preco_venda = trim($_POST['preco_venda']);
    $quantidade = trim($_POST['quantidade']);
    $quantidade_critico = trim($_POST['quantidade_critico']);

    try {
        // Atualiza apenas os dados do produto (fotos de modelos ficam no catálogo de modelos)
        $query = "UPDATE produtos SET nome = :nome, descricao = :descricao, preco_custo = :preco_custo, preco_venda = :preco_venda, quantidade = :quantidade, quantidade_critico = :quantidade_critico WHERE id = :id";
        $stmt = $pdo->prepare($query);

        $stmt->execute([
            ':nome' => $nome,
            ':descricao' => $descricao,
            ':preco_custo' => $preco_custo,
            ':preco_venda' => $preco_venda,
            ':quantidade' => $quantidade,
            ':quantidade_critico' => $quantidade_critico,
            ':id' => $id
        ]);

        header("Location: index.php?page=ListarProdutos");
    } catch (PDOException $e) {
        // Erro na execução
        header("Location: index.php?page=ListarProdutos&error=" . urlencode("Erro ao atualizar o produto: " . $e->getMessage()));
    }
    exit();
}
?>
