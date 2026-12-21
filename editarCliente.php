<?php
include("config.php");
include("funcoes.php");
require_once 'auth.php';
verificarSessao();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id'])) {
    $id              = (int)$_POST['id'];
    $nome            = trim((string)($_POST['nome'] ?? ''));
    $data_nascimento = trim((string)($_POST['data_nascimento'] ?? ''));
    $telefone        = trim((string)($_POST['telefone'] ?? ''));

    try {
        if ($nome === '') {
            throw new Exception("O nome do cliente é obrigatório.");
        }

        $data_nascimento_formatada = null;
        if ($data_nascimento !== '') {
            $ts = strtotime($data_nascimento);
            if ($ts === false) {
                throw new Exception("Data de nascimento inválida!");
            }
            $data_nascimento_formatada = date('Y-m-d', $ts);
        }

        $telefoneLimpo = $telefone !== '' ? preg_replace('/[^\d\(\)\-\s\+]/', '', $telefone) : null;

        $query = "UPDATE clientes
                  SET nome = :nome, data_nascimento = :data_nascimento, telefone = :telefone
                  WHERE id = :id";
        $stmt = $pdo->prepare($query);
        $stmt->execute([
            ':nome'            => $nome,
            ':data_nascimento' => $data_nascimento_formatada,
            ':telefone'        => $telefoneLimpo,
            ':id'              => $id,
        ]);

        registrarAuditoria(
            $_SESSION['user_id'],
            'Editou um cliente',
            $_SERVER['REMOTE_ADDR'],
            ['idCliente' => $id]
        );

        header("Location: index.php?page=ListarClientes&msg=editado");
    } catch (Throwable $e) {
        header("Location: index.php?page=ListarClientes&error=" . urlencode("Erro ao atualizar cliente: " . $e->getMessage()));
    }
    exit();
}
