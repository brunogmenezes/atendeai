<?php
/**
 * relatorio_vendas_helper.php
 * Motor otimizado de dados para o Relatório de Vendas por Período (financeiro-mensal).
 */

function obterDadosRelatorioVendasPeriodo(PDO $pdo, ?string $startData, ?string $endData, int $limiteVendas = 500): array
{
    $limiteVendas = max(50, min(1500, $limiteVendas));

    // Normalização e fallback seguro das datas
    $endTs   = ($endData && strtotime($endData)) ? strtotime($endData) : strtotime(date('Y-m-d'));
    $startTs = ($startData && strtotime($startData)) ? strtotime($startData) : strtotime('-29 days', $endTs);

    if ($startTs > $endTs) {
        $tmp     = $startTs;
        $startTs = $endTs;
        $endTs   = $tmp;
    }

    $startYmd        = date('Y-m-d', $startTs);
    $endYmd          = date('Y-m-d', $endTs);
    $inicioSql       = $startYmd . ' 00:00:00';
    $fimExclusivoSql = date('Y-m-d 00:00:00', strtotime($endYmd . ' +1 day'));

    $diasPeriodo = (int)round((strtotime($endYmd) - strtotime($startYmd)) / 86400) + 1;
    if ($diasPeriodo < 1) {
        $diasPeriodo = 1;
    }

    $antStartYmd     = date('Y-m-d', strtotime($startYmd . ' -' . $diasPeriodo . ' days'));
    $antEndYmd       = date('Y-m-d', strtotime($startYmd . ' -1 day'));
    $antInicioSql    = $antStartYmd . ' 00:00:00';

    // 1. Dados da empresa
    $empresa = ['nome' => 'Minha Empresa', 'cnpj' => ''];
    try {
        $stEmp = $pdo->query("SELECT nome, cnpj FROM empresa LIMIT 1");
        $rowEmp = $stEmp->fetch(PDO::FETCH_ASSOC);
        if ($rowEmp) {
            $empresa = [
                'nome' => (string)($rowEmp['nome'] ?? 'Minha Empresa'),
                'cnpj' => (string)($rowEmp['cnpj'] ?? ''),
            ];
        }
    } catch (Throwable $e) {
        // mantém padrão
    }

    // 2. Resumo consolidado do período + período anterior equivalente em UMA única consulta
    $stmtResumo = $pdo->prepare("
        SELECT
            COUNT(*) FILTER (WHERE data_venda >= :inicio AND COALESCE(estornado, false) = false)::int AS total_vendas,
            COUNT(*) FILTER (WHERE data_venda >= :inicio AND COALESCE(estornado, false) = true)::int AS total_estornos,
            COALESCE(SUM(total) FILTER (WHERE data_venda >= :inicio AND COALESCE(estornado, false) = false), 0)::numeric(14,2) AS faturamento_bruto,
            COALESCE(SUM(total * (1 - COALESCE(desconto, 0) / 100.0)) FILTER (WHERE data_venda >= :inicio AND COALESCE(estornado, false) = false), 0)::numeric(14,2) AS faturamento_liquido,
            COALESCE(SUM(total * (COALESCE(desconto, 0) / 100.0)) FILTER (WHERE data_venda >= :inicio AND COALESCE(estornado, false) = false), 0)::numeric(14,2) AS total_descontos,
            COALESCE(SUM(total * (1 - COALESCE(desconto, 0) / 100.0)) FILTER (WHERE data_venda >= :inicio AND COALESCE(estornado, false) = true), 0)::numeric(14,2) AS valor_estornos,
            COUNT(DISTINCT DATE(data_venda)) FILTER (WHERE data_venda >= :inicio AND COALESCE(estornado, false) = false)::int AS dias_ativos,
            COUNT(*) FILTER (WHERE data_venda < :inicio AND COALESCE(estornado, false) = false)::int AS vendas_anterior,
            COALESCE(SUM(total * (1 - COALESCE(desconto, 0) / 100.0)) FILTER (WHERE data_venda < :inicio AND COALESCE(estornado, false) = false), 0)::numeric(14,2) AS faturamento_anterior
        FROM vendas
        WHERE data_venda >= :ant_inicio AND data_venda < :fim_exclusivo
    ");
    $stmtResumo->execute([
        ':ant_inicio'    => $antInicioSql,
        ':inicio'        => $inicioSql,
        ':fim_exclusivo' => $fimExclusivoSql,
    ]);
    $resumoRow = $stmtResumo->fetch(PDO::FETCH_ASSOC) ?: [];

    $totalVendas         = (int)($resumoRow['total_vendas'] ?? 0);
    $totalEstornos       = (int)($resumoRow['total_estornos'] ?? 0);
    $faturamentoBruto    = (float)($resumoRow['faturamento_bruto'] ?? 0);
    $faturamentoLiquido  = (float)($resumoRow['faturamento_liquido'] ?? 0);
    $totalDescontos      = (float)($resumoRow['total_descontos'] ?? 0);
    $valorEstornos       = (float)($resumoRow['valor_estornos'] ?? 0);
    $diasAtivos          = (int)($resumoRow['dias_ativos'] ?? 0);
    $vendasAnterior      = (int)($resumoRow['vendas_anterior'] ?? 0);
    $faturamentoAnterior = (float)($resumoRow['faturamento_anterior'] ?? 0);

    $ticketMedio = $totalVendas > 0 ? ($faturamentoLiquido / $totalVendas) : 0.0;
    $mediaDiaria = $diasAtivos > 0 ? ($faturamentoLiquido / $diasAtivos) : 0.0;
    $variacaoPct = $faturamentoAnterior > 0
        ? (($faturamentoLiquido - $faturamentoAnterior) / $faturamentoAnterior) * 100.0
        : null;

    // 3. Itens vendidos e custo estimado real do período
    $stmtItens = $pdo->prepare("
        SELECT
            COALESCE(SUM(iv.quantidade), 0)::int AS total_itens,
            COUNT(DISTINCT iv.produto_id)::int AS produtos_distintos,
            COALESCE(SUM(iv.quantidade * COALESCE(p.preco_custo, 0)), 0)::numeric(14,2) AS custo_estimado
        FROM itens_venda iv
        INNER JOIN vendas v ON v.id = iv.venda_id
        LEFT JOIN produtos p ON p.id = iv.produto_id
        WHERE COALESCE(v.estornado, false) = false
          AND v.data_venda >= :inicio AND v.data_venda < :fim_exclusivo
    ");
    $stmtItens->execute([
        ':inicio'        => $inicioSql,
        ':fim_exclusivo' => $fimExclusivoSql,
    ]);
    $itensRow = $stmtItens->fetch(PDO::FETCH_ASSOC) ?: [];

    $totalItens        = (int)($itensRow['total_itens'] ?? 0);
    $produtosDistintos = (int)($itensRow['produtos_distintos'] ?? 0);
    $custoEstimado     = (float)($itensRow['custo_estimado'] ?? 0);
    $lucroEstimado     = max(0.0, $faturamentoLiquido - $custoEstimado);
    $margemEstimada    = $faturamentoLiquido > 0 ? (($lucroEstimado / $faturamentoLiquido) * 100.0) : 0.0;
    $itensPorVenda     = $totalVendas > 0 ? ($totalItens / $totalVendas) : 0.0;

    // 4. Distribuição por forma de pagamento
    $stmtPag = $pdo->prepare("
        SELECT
            COALESCE(tp.nome, 'Não informado') AS tipo_pagamento,
            COUNT(DISTINCT pv.venda_id)::int AS qtd_vendas,
            COALESCE(SUM(pv.valor), 0)::numeric(14,2) AS total_valor
        FROM pagamentos_venda pv
        INNER JOIN vendas v ON v.id = pv.venda_id
        LEFT JOIN tipopagamento tp ON tp.id = pv.forma_pagamento_id
        WHERE COALESCE(v.estornado, false) = false
          AND v.data_venda >= :inicio AND v.data_venda < :fim_exclusivo
        GROUP BY tp.nome
        ORDER BY total_valor DESC, qtd_vendas DESC
    ");
    $stmtPag->execute([
        ':inicio'        => $inicioSql,
        ':fim_exclusivo' => $fimExclusivoSql,
    ]);
    $pagRaw     = $stmtPag->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $somaPag    = 0.0;
    $maxPagVal  = 0.0;
    foreach ($pagRaw as $pr) {
        $v = (float)$pr['total_valor'];
        $somaPag += $v;
        if ($v > $maxPagVal) $maxPagVal = $v;
    }
    $pagamentos = [];
    foreach ($pagRaw as $pr) {
        $v = (float)$pr['total_valor'];
        $pagamentos[] = [
            'forma'       => (string)$pr['tipo_pagamento'],
            'qtd_vendas'  => (int)$pr['qtd_vendas'],
            'total_valor' => $v,
            'pct'         => $somaPag > 0 ? (($v / $somaPag) * 100.0) : 0.0,
            'pct_barra'   => $maxPagVal > 0 ? round(($v / $maxPagVal) * 100, 1) : 0.0,
        ];
    }

    // 5. Desempenho por vendedor (Top 8)
    $stmtVend = $pdo->prepare("
        SELECT
            COALESCE(u.username, 'Sem vendedor') AS vendedor,
            COUNT(*)::int AS qtd_vendas,
            COALESCE(SUM(v.total * (1 - COALESCE(v.desconto, 0) / 100.0)), 0)::numeric(14,2) AS total_liquido
        FROM vendas v
        LEFT JOIN usuarios u ON u.id = v.vendedor
        WHERE COALESCE(v.estornado, false) = false
          AND v.data_venda >= :inicio AND v.data_venda < :fim_exclusivo
        GROUP BY COALESCE(u.username, 'Sem vendedor')
        ORDER BY total_liquido DESC, qtd_vendas DESC
        LIMIT 8
    ");
    $stmtVend->execute([
        ':inicio'        => $inicioSql,
        ':fim_exclusivo' => $fimExclusivoSql,
    ]);
    $vendedores = [];
    foreach ($stmtVend->fetchAll(PDO::FETCH_ASSOC) ?: [] as $vr) {
        $val = (float)$vr['total_liquido'];
        $qtd = (int)$vr['qtd_vendas'];
        $vendedores[] = [
            'vendedor'      => (string)$vr['vendedor'],
            'qtd_vendas'    => $qtd,
            'total_liquido' => $val,
            'ticket_medio'  => $qtd > 0 ? ($val / $qtd) : 0.0,
            'pct'           => $faturamentoLiquido > 0 ? (($val / $faturamentoLiquido) * 100.0) : 0.0,
        ];
    }

    // 6. Top 5 produtos mais vendidos no período
    $stmtTop5 = $pdo->prepare("
        SELECT
            iv.produto_id,
            COALESCE(p.nome, 'Produto #' || iv.produto_id) AS nome,
            COALESCE(SUM(iv.quantidade), 0)::int AS qtd_vendida,
            COALESCE(SUM(iv.quantidade * iv.preco_unitario * (1 - COALESCE(v.desconto, 0) / 100.0)), 0)::numeric(14,2) AS receita
        FROM itens_venda iv
        INNER JOIN vendas v ON v.id = iv.venda_id
        LEFT JOIN produtos p ON p.id = iv.produto_id
        WHERE COALESCE(v.estornado, false) = false
          AND v.data_venda >= :inicio AND v.data_venda < :fim_exclusivo
        GROUP BY iv.produto_id, p.nome
        ORDER BY qtd_vendida DESC, receita DESC
        LIMIT 5
    ");
    $stmtTop5->execute([
        ':inicio'        => $inicioSql,
        ':fim_exclusivo' => $fimExclusivoSql,
    ]);
    $topProdutos = [];
    foreach ($stmtTop5->fetchAll(PDO::FETCH_ASSOC) ?: [] as $tp) {
        $topProdutos[] = [
            'produto_id'  => (int)$tp['produto_id'],
            'nome'        => (string)$tp['nome'],
            'qtd_vendida' => (int)$tp['qtd_vendida'],
            'receita'     => (float)$tp['receita'],
        ];
    }

    // 7. Listagem detalhada de vendas (LIMIT aplicado DENTRO da CTE antes de agregar pagamentos/usuários)
    $stmtLista = $pdo->prepare("
        WITH vendas_pagina AS (
            SELECT
                v.id,
                v.total,
                COALESCE(v.desconto, 0)::numeric(10,2) AS desconto,
                (v.total * (1 - COALESCE(v.desconto, 0) / 100.0))::numeric(14,2) AS total_liquido,
                v.data_venda,
                v.vendedor
            FROM vendas v
            WHERE COALESCE(v.estornado, false) = false
              AND v.data_venda >= :inicio AND v.data_venda < :fim_exclusivo
            ORDER BY v.data_venda DESC, v.id DESC
            LIMIT :limite
        ),
        pg_agg AS (
            SELECT
                pv.venda_id,
                STRING_AGG(DISTINCT tp.nome, ', ' ORDER BY tp.nome) AS tipos_pagamento
            FROM pagamentos_venda pv
            INNER JOIN vendas_pagina vp ON vp.id = pv.venda_id
            LEFT JOIN tipopagamento tp ON tp.id = pv.forma_pagamento_id
            GROUP BY pv.venda_id
        )
        SELECT
            vp.id,
            vp.total,
            vp.desconto,
            vp.total_liquido,
            vp.data_venda,
            COALESCE(u.username, 'Usuário removido') AS usuariovendedor,
            COALESCE(pg.tipos_pagamento, 'Não informado') AS tipos_pagamento
        FROM vendas_pagina vp
        LEFT JOIN usuarios u ON u.id = vp.vendedor
        LEFT JOIN pg_agg pg ON pg.venda_id = vp.id
        ORDER BY vp.data_venda DESC, vp.id DESC
    ");
    $stmtLista->bindValue(':inicio', $inicioSql, PDO::PARAM_STR);
    $stmtLista->bindValue(':fim_exclusivo', $fimExclusivoSql, PDO::PARAM_STR);
    $stmtLista->bindValue(':limite', $limiteVendas, PDO::PARAM_INT);
    $stmtLista->execute();
    $vendas = $stmtLista->fetchAll(PDO::FETCH_ASSOC) ?: [];

    return [
        'empresa' => $empresa,
        'periodo' => [
            'start_ymd'    => $startYmd,
            'end_ymd'      => $endYmd,
            'start_br'     => date('d/m/Y', $startTs),
            'end_br'       => date('d/m/Y', $endTs),
            'dias'         => $diasPeriodo,
            'ant_start_br' => date('d/m/Y', strtotime($antStartYmd)),
            'ant_end_br'   => date('d/m/Y', strtotime($antEndYmd)),
        ],
        'resumo' => [
            'total_vendas'         => $totalVendas,
            'total_estornos'       => $totalEstornos,
            'faturamento_bruto'    => $faturamentoBruto,
            'faturamento_liquido'  => $faturamentoLiquido,
            'total_descontos'      => $totalDescontos,
            'valor_estornos'       => $valorEstornos,
            'estornos_e_descontos' => $valorEstornos + $totalDescontos,
            'dias_ativos'          => $diasAtivos,
            'ticket_medio'         => $ticketMedio,
            'media_diaria'         => $mediaDiaria,
            'total_itens'          => $totalItens,
            'produtos_distintos'   => $produtosDistintos,
            'itens_por_venda'      => $itensPorVenda,
            'custo_estimado'       => $custoEstimado,
            'lucro_estimado'       => $lucroEstimado,
            'margem_estimada'      => $margemEstimada,
        ],
        'comparativo' => [
            'vendas_anterior'      => $vendasAnterior,
            'faturamento_anterior' => $faturamentoAnterior,
            'variacao_pct'         => $variacaoPct,
        ],
        'pagamentos'   => $pagamentos,
        'vendedores'   => $vendedores,
        'top_produtos' => $topProdutos,
        'vendas'       => $vendas,
        'limite_lista' => $limiteVendas,
        'lista_truncada' => $totalVendas > $limiteVendas,
    ];
}
