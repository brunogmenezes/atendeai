<?php
/**
 * retrospectiva_helper.php
 * Motor único de dados para o Relatório de Retrospectiva do Ano (tela interativa + PDF A4).
 */

function listarAnosRetrospectiva(PDO $pdo): array
{
    $anoAtual = (int)date('Y');
    $anos     = [$anoAtual];

    try {
        $stmt = $pdo->query("
            SELECT DISTINCT EXTRACT(YEAR FROM data_venda)::int AS ano
            FROM vendas
            WHERE data_venda IS NOT NULL
            ORDER BY ano DESC
        ");
        $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);
        foreach ($rows as $a) {
            $aInt = (int)$a;
            if ($aInt >= 2000 && $aInt <= $anoAtual + 1 && !in_array($aInt, $anos, true)) {
                $anos[] = $aInt;
            }
        }
    } catch (Throwable $e) {
        // mantém apenas o ano atual
    }

    rsort($anos);
    return $anos;
}

function obterDadosRetrospectivaAnual(PDO $pdo, int $ano): array
{
    $anoAtual = (int)date('Y');
    if ($ano < 2000 || $ano > $anoAtual + 1) {
        $ano = $anoAtual;
    }

    $inicioAno = sprintf('%04d-01-01 00:00:00', $ano);
    $ehAnoAtual = ($ano === $anoAtual);
    $fimAno    = $ehAnoAtual
        ? date('Y-m-d 23:59:59')
        : sprintf('%04d-12-31 23:59:59', $ano);

    $mesesNomes = [
        1 => 'Janeiro', 2 => 'Fevereiro', 3 => 'Março', 4 => 'Abril',
        5 => 'Maio', 6 => 'Junho', 7 => 'Julho', 8 => 'Agosto',
        9 => 'Setembro', 10 => 'Outubro', 11 => 'Novembro', 12 => 'Dezembro',
    ];
    $mesesCurtos = [
        1 => 'Jan', 2 => 'Fev', 3 => 'Mar', 4 => 'Abr',
        5 => 'Mai', 6 => 'Jun', 7 => 'Jul', 8 => 'Ago',
        9 => 'Set', 10 => 'Out', 11 => 'Nov', 12 => 'Dez',
    ];
    $diasSemanaNomes = [
        0 => 'Domingo', 1 => 'Segunda-feira', 2 => 'Terça-feira', 3 => 'Quarta-feira',
        4 => 'Quinta-feira', 5 => 'Sexta-feira', 6 => 'Sábado',
    ];

    // 1. Dados da empresa
    $empresa = ['nome' => 'Minha Empresa', 'cnpj' => ''];
    try {
        $stEmp = $pdo->query("SELECT nome, cnpj FROM empresa LIMIT 1");
        $rowEmp = $stEmp->fetch(PDO::FETCH_ASSOC);
        if ($rowEmp) {
            $empresa = $rowEmp;
        }
    } catch (Throwable $e) {
        // padrão
    }

    // 2. Resumo Geral do Ano (faturamento líquido, bruto, descontos, estornos, vendas, dias ativos)
    $stmtResumo = $pdo->prepare("
        SELECT
            COUNT(*) FILTER (WHERE COALESCE(estornado, false) = false)::int AS total_vendas,
            COUNT(*) FILTER (WHERE COALESCE(estornado, false) = true)::int AS total_estornos,
            COALESCE(SUM(total * (1 - COALESCE(desconto, 0) / 100.0)) FILTER (WHERE COALESCE(estornado, false) = false), 0)::numeric(14,2) AS faturamento_liquido,
            COALESCE(SUM(total) FILTER (WHERE COALESCE(estornado, false) = false), 0)::numeric(14,2) AS faturamento_bruto,
            COALESCE(SUM(total * (COALESCE(desconto, 0) / 100.0)) FILTER (WHERE COALESCE(estornado, false) = false), 0)::numeric(14,2) AS total_descontos,
            COALESCE(SUM(total * (1 - COALESCE(desconto, 0) / 100.0)) FILTER (WHERE COALESCE(estornado, false) = true), 0)::numeric(14,2) AS valor_estornos,
            COUNT(DISTINCT DATE(data_venda)) FILTER (WHERE COALESCE(estornado, false) = false)::int AS dias_com_vendas
        FROM vendas
        WHERE data_venda >= :inicio AND data_venda <= :fim
    ");
    $stmtResumo->execute([':inicio' => $inicioAno, ':fim' => $fimAno]);
    $resumoRow = $stmtResumo->fetch(PDO::FETCH_ASSOC) ?: [];

    $totalVendas        = (int)($resumoRow['total_vendas'] ?? 0);
    $totalEstornos      = (int)($resumoRow['total_estornos'] ?? 0);
    $faturamentoLiquido = (float)($resumoRow['faturamento_liquido'] ?? 0);
    $faturamentoBruto   = (float)($resumoRow['faturamento_bruto'] ?? 0);
    $totalDescontos     = (float)($resumoRow['total_descontos'] ?? 0);
    $valorEstornos      = (float)($resumoRow['valor_estornos'] ?? 0);
    $diasComVendas      = (int)($resumoRow['dias_com_vendas'] ?? 0);
    $ticketMedio        = $totalVendas > 0 ? ($faturamentoLiquido / $totalVendas) : 0.0;
    $mediaDiaria        = $diasComVendas > 0 ? ($faturamentoLiquido / $diasComVendas) : 0.0;

    // 3. Total de itens vendidos e lucro bruto estimado (sobre custo atual cadastrado)
    $stmtItens = $pdo->prepare("
        SELECT
            COALESCE(SUM(iv.quantidade), 0)::int AS total_itens,
            COUNT(DISTINCT iv.produto_id)::int AS produtos_distintos,
            COALESCE(SUM(iv.quantidade * COALESCE(p.preco_custo, 0)), 0)::numeric(14,2) AS custo_estimado
        FROM itens_venda iv
        INNER JOIN vendas v ON v.id = iv.venda_id
        LEFT JOIN produtos p ON p.id = iv.produto_id
        WHERE COALESCE(v.estornado, false) = false
          AND v.data_venda >= :inicio AND v.data_venda <= :fim
    ");
    $stmtItens->execute([':inicio' => $inicioAno, ':fim' => $fimAno]);
    $itensRow = $stmtItens->fetch(PDO::FETCH_ASSOC) ?: [];
    $totalItens        = (int)($itensRow['total_itens'] ?? 0);
    $produtosDistintos = (int)($itensRow['produtos_distintos'] ?? 0);
    $custoEstimado     = (float)($itensRow['custo_estimado'] ?? 0);
    $lucroEstimado     = max(0, $faturamentoLiquido - $custoEstimado);
    $margemEstimada    = $faturamentoLiquido > 0 ? (($lucroEstimado / $faturamentoLiquido) * 100.0) : 0.0;
    $itensPorVenda     = $totalVendas > 0 ? ($totalItens / $totalVendas) : 0.0;

    // 4. Comparativo com o mesmo período do ano anterior (YoY)
    $anoAnterior     = $ano - 1;
    $inicioAnterior  = sprintf('%04d-01-01 00:00:00', $anoAnterior);
    $fimAnterior     = $ehAnoAtual
        ? sprintf('%04d-%s 23:59:59', $anoAnterior, date('m-d'))
        : sprintf('%04d-12-31 23:59:59', $anoAnterior);

    $stmtAnt = $pdo->prepare("
        SELECT
            COUNT(*)::int AS total_vendas,
            COALESCE(SUM(total * (1 - COALESCE(desconto, 0) / 100.0)), 0)::numeric(14,2) AS faturamento
        FROM vendas
        WHERE COALESCE(estornado, false) = false
          AND data_venda >= :inicio AND data_venda <= :fim
    ");
    $stmtAnt->execute([':inicio' => $inicioAnterior, ':fim' => $fimAnterior]);
    $antRow = $stmtAnt->fetch(PDO::FETCH_ASSOC) ?: [];
    $faturamentoAnterior = (float)($antRow['faturamento'] ?? 0);
    $vendasAnterior      = (int)($antRow['total_vendas'] ?? 0);
    $variacaoYoY         = $faturamentoAnterior > 0
        ? (($faturamentoLiquido - $faturamentoAnterior) / $faturamentoAnterior) * 100.0
        : null;

    // 5. Faturamento Mês a Mês + Mês Campeão
    $stmtMeses = $pdo->prepare("
        SELECT
            EXTRACT(MONTH FROM data_venda)::int AS mes,
            COUNT(*)::int AS qtd_vendas,
            COALESCE(SUM(total * (1 - COALESCE(desconto, 0) / 100.0)), 0)::numeric(14,2) AS faturamento
        FROM vendas
        WHERE COALESCE(estornado, false) = false
          AND data_venda >= :inicio AND data_venda <= :fim
        GROUP BY EXTRACT(MONTH FROM data_venda)
        ORDER BY mes ASC
    ");
    $stmtMeses->execute([':inicio' => $inicioAno, ':fim' => $fimAno]);
    $mesesRaw = [];
    foreach ($stmtMeses->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $mesesRaw[(int)$r['mes']] = [
            'qtd_vendas'  => (int)$r['qtd_vendas'],
            'faturamento' => (float)$r['faturamento'],
        ];
    }

    $ultimoMesExibir = $ehAnoAtual ? (int)date('n') : 12;
    $mensal          = [];
    $melhorMes       = null;
    $maxFatMes       = 0.0;

    for ($m = 1; $m <= $ultimoMesExibir; $m++) {
        $qtd = $mesesRaw[$m]['qtd_vendas'] ?? 0;
        $fat = $mesesRaw[$m]['faturamento'] ?? 0.0;
        $tk  = $qtd > 0 ? ($fat / $qtd) : 0.0;
        $pctTotal = $faturamentoLiquido > 0 ? (($fat / $faturamentoLiquido) * 100.0) : 0.0;

        $entry = [
            'mes'         => $m,
            'nome'        => $mesesNomes[$m],
            'curto'       => $mesesCurtos[$m],
            'qtd_vendas'  => $qtd,
            'faturamento' => $fat,
            'ticket_medio'=> $tk,
            'pct_total'   => $pctTotal,
            'pct_barra'   => 0.0,
            'eh_campeao'  => false,
        ];
        if ($fat > $maxFatMes) {
            $maxFatMes = $fat;
            $melhorMes = $m;
        }
        $mensal[] = $entry;
    }

    foreach ($mensal as &$itemMes) {
        $itemMes['pct_barra']  = $maxFatMes > 0 ? round(($itemMes['faturamento'] / $maxFatMes) * 100, 1) : 0.0;
        $itemMes['eh_campeao'] = ($melhorMes !== null && $itemMes['mes'] === $melhorMes && $maxFatMes > 0);
    }
    unset($itemMes);

    $melhorMesInfo = null;
    if ($melhorMes !== null && $maxFatMes > 0) {
        foreach ($mensal as $im) {
            if ($im['mes'] === $melhorMes) {
                $melhorMesInfo = $im;
                break;
            }
        }
    }

    // 6. Top 5 Produtos Mais Vendidos (quantidade + faturamento)
    $stmtTop5 = $pdo->prepare("
        SELECT
            iv.produto_id,
            COALESCE(p.nome, 'Produto #' || iv.produto_id) AS nome,
            COALESCE(SUM(iv.quantidade), 0)::int AS qtd_vendida,
            COUNT(DISTINCT iv.venda_id)::int AS qtd_pedidos,
            COALESCE(SUM(iv.quantidade * iv.preco_unitario * (1 - COALESCE(v.desconto, 0) / 100.0)), 0)::numeric(14,2) AS receita_gerada
        FROM itens_venda iv
        INNER JOIN vendas v ON v.id = iv.venda_id
        LEFT JOIN produtos p ON p.id = iv.produto_id
        WHERE COALESCE(v.estornado, false) = false
          AND v.data_venda >= :inicio AND v.data_venda <= :fim
        GROUP BY iv.produto_id, p.nome
        ORDER BY qtd_vendida DESC, receita_gerada DESC
        LIMIT 5
    ");
    $stmtTop5->execute([':inicio' => $inicioAno, ':fim' => $fimAno]);
    $topProdutos = [];
    $maxQtdProd  = 0;
    foreach ($stmtTop5->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $q = (int)$p['qtd_vendida'];
        if ($q > $maxQtdProd) $maxQtdProd = $q;
        $topProdutos[] = [
            'produto_id'     => (int)$p['produto_id'],
            'nome'           => (string)$p['nome'],
            'qtd_vendida'    => $q,
            'qtd_pedidos'    => (int)$p['qtd_pedidos'],
            'receita_gerada' => (float)$p['receita_gerada'],
            'pct_barra'      => 0.0,
        ];
    }
    foreach ($topProdutos as &$tp) {
        $tp['pct_barra'] = $maxQtdProd > 0 ? round(($tp['qtd_vendida'] / $maxQtdProd) * 100, 1) : 0.0;
    }
    unset($tp);

    // 7. Formas de Pagamento (ranking + mais aceita)
    $stmtPag = $pdo->prepare("
        SELECT
            COALESCE(tp.nome, 'Não informado') AS forma,
            COUNT(pv.id)::int AS qtd_usos,
            COUNT(DISTINCT pv.venda_id)::int AS qtd_vendas,
            COALESCE(SUM(pv.valor), 0)::numeric(14,2) AS total_valor
        FROM pagamentos_venda pv
        INNER JOIN vendas v ON v.id = pv.venda_id
        LEFT JOIN tipopagamento tp ON tp.id = pv.forma_pagamento_id
        WHERE COALESCE(v.estornado, false) = false
          AND v.data_venda >= :inicio AND v.data_venda <= :fim
        GROUP BY tp.nome
        ORDER BY total_valor DESC, qtd_usos DESC
    ");
    $stmtPag->execute([':inicio' => $inicioAno, ':fim' => $fimAno]);
    $pagamentosRaw  = $stmtPag->fetchAll(PDO::FETCH_ASSOC);
    $somaPagamentos = 0.0;
    $somaUsosPag    = 0;
    foreach ($pagamentosRaw as $pr) {
        $somaPagamentos += (float)$pr['total_valor'];
        $somaUsosPag    += (int)$pr['qtd_usos'];
    }
    $formasPagamento = [];
    foreach ($pagamentosRaw as $pr) {
        $val = (float)$pr['total_valor'];
        $usos = (int)$pr['qtd_usos'];
        $formasPagamento[] = [
            'forma'       => (string)$pr['forma'],
            'qtd_usos'    => $usos,
            'qtd_vendas'  => (int)$pr['qtd_vendas'],
            'total_valor' => $val,
            'pct_valor'   => $somaPagamentos > 0 ? (($val / $somaPagamentos) * 100.0) : 0.0,
            'pct_usos'    => $somaUsosPag > 0 ? (($usos / $somaUsosPag) * 100.0) : 0.0,
        ];
    }
    $formaMaisAceita = $formasPagamento[0] ?? null;

    // 8. Dia Recorde do Ano
    $stmtRecorde = $pdo->prepare("
        SELECT
            DATE(data_venda) AS dia,
            COUNT(*)::int AS qtd_vendas,
            COALESCE(SUM(total * (1 - COALESCE(desconto, 0) / 100.0)), 0)::numeric(14,2) AS faturamento
        FROM vendas
        WHERE COALESCE(estornado, false) = false
          AND data_venda >= :inicio AND data_venda <= :fim
        GROUP BY DATE(data_venda)
        ORDER BY faturamento DESC, qtd_vendas DESC
        LIMIT 1
    ");
    $stmtRecorde->execute([':inicio' => $inicioAno, ':fim' => $fimAno]);
    $recRow = $stmtRecorde->fetch(PDO::FETCH_ASSOC);
    $diaRecorde = $recRow ? [
        'dia'         => (string)$recRow['dia'],
        'dia_fmt'     => date('d/m/Y', strtotime((string)$recRow['dia'])),
        'qtd_vendas'  => (int)$recRow['qtd_vendas'],
        'faturamento' => (float)$recRow['faturamento'],
    ] : null;

    // 9. Melhor Dia da Semana
    $stmtDow = $pdo->prepare("
        SELECT
            EXTRACT(DOW FROM data_venda)::int AS dow,
            COUNT(*)::int AS qtd_vendas,
            COALESCE(SUM(total * (1 - COALESCE(desconto, 0) / 100.0)), 0)::numeric(14,2) AS faturamento
        FROM vendas
        WHERE COALESCE(estornado, false) = false
          AND data_venda >= :inicio AND data_venda <= :fim
        GROUP BY EXTRACT(DOW FROM data_venda)
        ORDER BY faturamento DESC
        LIMIT 1
    ");
    $stmtDow->execute([':inicio' => $inicioAno, ':fim' => $fimAno]);
    $dowRow = $stmtDow->fetch(PDO::FETCH_ASSOC);
    $melhorDiaSemana = $dowRow ? [
        'dow'         => (int)$dowRow['dow'],
        'nome'        => $diasSemanaNomes[(int)$dowRow['dow']] ?? '—',
        'qtd_vendas'  => (int)$dowRow['qtd_vendas'],
        'faturamento' => (float)$dowRow['faturamento'],
    ] : null;

    // 10. Canal de Atendimento: Presencial vs Online (com fallback se coluna não existir)
    $canais = [];
    try {
        $stmtCanais = $pdo->prepare("
            SELECT
                LOWER(COALESCE(NULLIF(TRIM(tipo_atendimento), ''), 'nao_informado')) AS canal,
                COUNT(*)::int AS qtd_vendas,
                COALESCE(SUM(total * (1 - COALESCE(desconto, 0) / 100.0)), 0)::numeric(14,2) AS faturamento
            FROM vendas
            WHERE COALESCE(estornado, false) = false
              AND data_venda >= :inicio AND data_venda <= :fim
            GROUP BY LOWER(COALESCE(NULLIF(TRIM(tipo_atendimento), ''), 'nao_informado'))
            ORDER BY faturamento DESC
        ");
        $stmtCanais->execute([':inicio' => $inicioAno, ':fim' => $fimAno]);
        $labelsCanal = [
            'presencial'    => 'Presencial (Loja)',
            'online'        => 'Online (WhatsApp / Digital)',
            'nao_informado' => 'Não classificado',
        ];
        foreach ($stmtCanais->fetchAll(PDO::FETCH_ASSOC) as $c) {
            $fatC = (float)$c['faturamento'];
            $canais[] = [
                'codigo'      => (string)$c['canal'],
                'nome'        => $labelsCanal[$c['canal']] ?? ucfirst((string)$c['canal']),
                'qtd_vendas'  => (int)$c['qtd_vendas'],
                'faturamento' => $fatC,
                'pct'         => $faturamentoLiquido > 0 ? (($fatC / $faturamentoLiquido) * 100.0) : 0.0,
            ];
        }
    } catch (Throwable $e) {
        $canais = [];
    }

    // 11. Ranking de Vendedores do Ano
    $vendedores = [];
    try {
        $stmtVend = $pdo->prepare("
            SELECT
                COALESCE(NULLIF(TRIM(u.nome), ''), u.username, 'Sem vendedor') AS vendedor_nome,
                COUNT(v.id)::int AS qtd_vendas,
                COALESCE(SUM(v.total * (1 - COALESCE(v.desconto, 0) / 100.0)), 0)::numeric(14,2) AS faturamento
            FROM vendas v
            LEFT JOIN usuarios u ON u.id = v.vendedor
            WHERE COALESCE(v.estornado, false) = false
              AND v.data_venda >= :inicio AND v.data_venda <= :fim
            GROUP BY COALESCE(NULLIF(TRIM(u.nome), ''), u.username, 'Sem vendedor')
            ORDER BY faturamento DESC, qtd_vendas DESC
            LIMIT 8
        ");
        $stmtVend->execute([':inicio' => $inicioAno, ':fim' => $fimAno]);
        foreach ($stmtVend->fetchAll(PDO::FETCH_ASSOC) as $vr) {
            $fatV = (float)$vr['faturamento'];
            $qtdV = (int)$vr['qtd_vendas'];
            $vendedores[] = [
                'nome'         => (string)$vr['vendedor_nome'],
                'qtd_vendas'   => $qtdV,
                'faturamento'  => $fatV,
                'ticket_medio' => $qtdV > 0 ? ($fatV / $qtdV) : 0.0,
                'pct'          => $faturamentoLiquido > 0 ? (($fatV / $faturamentoLiquido) * 100.0) : 0.0,
            ];
        }
    } catch (Throwable $e) {
        $vendedores = [];
    }

    return [
        'ano'            => $ano,
        'eh_ano_atual'   => $ehAnoAtual,
        'periodo_label'  => $ehAnoAtual
            ? ('01/01/' . $ano . ' até ' . date('d/m/Y'))
            : ('01/01/' . $ano . ' até 31/12/' . $ano),
        'empresa'        => $empresa,
        'resumo'         => [
            'faturamento_liquido' => $faturamentoLiquido,
            'faturamento_bruto'   => $faturamentoBruto,
            'total_descontos'     => $totalDescontos,
            'total_vendas'        => $totalVendas,
            'total_itens'         => $totalItens,
            'produtos_distintos'  => $produtosDistintos,
            'itens_por_venda'     => $itensPorVenda,
            'ticket_medio'        => $ticketMedio,
            'dias_com_vendas'     => $diasComVendas,
            'media_diaria'        => $mediaDiaria,
            'total_estornos'      => $totalEstornos,
            'valor_estornos'      => $valorEstornos,
            'custo_estimado'      => $custoEstimado,
            'lucro_estimado'      => $lucroEstimado,
            'margem_estimada'     => $margemEstimada,
        ],
        'comparativo'    => [
            'ano_anterior'         => $anoAnterior,
            'faturamento_anterior' => $faturamentoAnterior,
            'vendas_anterior'      => $vendasAnterior,
            'variacao_pct'         => $variacaoYoY,
        ],
        'melhor_mes'       => $melhorMesInfo,
        'mensal'           => $mensal,
        'top_produtos'     => $topProdutos,
        'formas_pagamento' => $formasPagamento,
        'forma_mais_aceita'=> $formaMaisAceita,
        'dia_recorde'      => $diaRecorde,
        'melhor_dia_semana'=> $melhorDiaSemana,
        'canais'           => $canais,
        'vendedores'       => $vendedores,
    ];
}
