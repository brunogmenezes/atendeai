<?php

require_once 'auth.php';
verificarSessao();
header('Content-Type: application/json');

// Evita que avisos PHP corrompam a saída JSON
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);

$response = ['success' => false, 'message' => ''];

try {
    require 'config.php';

    if (!$pdo) {
        throw new Exception("Erro: Conexão com o banco de dados não estabelecida");
    }

    $query = "
        SELECT 
            DATE(data_venda) AS dia,
            COUNT(*) AS quantidade_vendas,
            SUM(total * (1 - COALESCE(desconto, 0) / 100.0)) AS valor_total_vendas
        FROM 
            vendas
        WHERE 
            data_venda >= CURRENT_DATE - INTERVAL '7 days'
        AND
            data_venda < CURRENT_DATE + INTERVAL '1 day'
        AND
            estornado = 'f'
        GROUP BY 
            DATE(data_venda)
        ORDER BY 
            dia ASC;";

    $stmt = $pdo->prepare($query);
    $stmt->execute();
    $resultados = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $labels = [];
    $data = [];
    $quantidades = [];
    $backgroundColors = [
        'rgba(37, 99, 235, 0.85)',
        'rgba(59, 130, 246, 0.85)',
        'rgba(16, 185, 129, 0.85)',
        'rgba(245, 158, 11, 0.85)',
        'rgba(124, 58, 237, 0.85)',
        'rgba(6, 182, 212, 0.85)',
        'rgba(99, 102, 241, 0.85)'
    ];

    foreach ($resultados as $row) {
        $labels[] = $row['dia'];
        $data[] = (float)$row['valor_total_vendas'];
        $quantidades[] = (int)$row['quantidade_vendas'];
    }

    $response = [
        'success' => true,
        'labels' => $labels,
        'data' => $data,
        'quantidades' => $quantidades,
        'backgroundColor' => array_slice($backgroundColors, 0, count($labels))
    ];
} catch (PDOException $e) {
    $response['message'] = "Erro no banco de dados: " . $e->getMessage();
} catch (Exception $e) {
    $response['message'] = $e->getMessage();
}

if (ob_get_length()) ob_clean();

echo json_encode($response);
exit;
