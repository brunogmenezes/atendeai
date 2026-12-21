<?php
include 'config.php';
include("funcoes.php");

require_once 'auth.php';
verificarSessao();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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

        $query = "INSERT INTO clientes (nome, data_nascimento, telefone)
                  VALUES (:nome, :data_nascimento, :telefone)";
        $stmt = $pdo->prepare($query);
        $stmt->execute([
            ':nome'            => $nome,
            ':data_nascimento' => $data_nascimento_formatada,
            ':telefone'        => $telefoneLimpo,
        ]);

        $clienteId = $pdo->lastInsertId();

        registrarAuditoria(
            $_SESSION['user_id'],
            'Cadastrou um cliente',
            $_SERVER['REMOTE_ADDR'],
            ['idCliente' => $clienteId]
        );

        header('Location: index.php?page=ListarClientes&msg=cadastrado');
        exit;
    } catch (Exception $e) {
        header('Location: index.php?page=ListarClientes&error=' . urlencode('Erro ao cadastrar cliente: ' . $e->getMessage()));
        exit;
    }
}
