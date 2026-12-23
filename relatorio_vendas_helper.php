<?php
/**
 * relatorio_vendas_helper.php
 * Motor otimizado e compartilhado de dados e layout executivo para os relatórios PDF:
 * - Vendas por Período (relatorios.php?tipo=financeiro-mensal e gerar_pdf_vendas.php)
 * - Fluxo de Caixa (relatorios.php?tipo=fluxo-caixa)
 * - Posição de Estoque Atual (relatorios.php?tipo=estoque)
 */

function obterEmpresaRelatorio(PDO $pdo): array
{
    $empresa = ['nome' => 'Minha Empresa', 'cnpj' => ''];
    try {
        $stEmp  = $pdo->query("SELECT nome, cnpj FROM empresa LIMIT 1");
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
    return $empresa;
}

function normalizarPeriodoRelatorio(?string $startData, ?string $endData): array
{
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

    $antStartYmd  = date('Y-m-d', strtotime($startYmd . ' -' . $diasPeriodo . ' days'));
    $antEndYmd    = date('Y-m-d', strtotime($startYmd . ' -1 day'));
    $antInicioSql = $antStartYmd . ' 00:00:00';

    return [
        'start_ymd'         => $startYmd,
        'end_ymd'           => $endYmd,
        'start_br'          => date('d/m/Y', $startTs),
        'end_br'            => date('d/m/Y', $endTs),
        'inicio_sql'        => $inicioSql,
        'fim_exclusivo_sql' => $fimExclusivoSql,
        'dias'              => $diasPeriodo,
        'ant_start_ymd'     => $antStartYmd,
        'ant_end_ymd'       => $antEndYmd,
        'ant_start_br'      => date('d/m/Y', strtotime($antStartYmd)),
        'ant_end_br'        => date('d/m/Y', strtotime($antEndYmd)),
        'ant_inicio_sql'    => $antInicioSql,
    ];
}

function obterDadosRelatorioVendasPeriodo(PDO $pdo, ?string $startData, ?string $endData, int $limiteVendas = 500): array
{
    $limiteVendas = max(50, min(1500, $limiteVendas));
    $per          = normalizarPeriodoRelatorio($startData, $endData);
    $empresa      = obterEmpresaRelatorio($pdo);

    $inicioSql       = $per['inicio_sql'];
    $fimExclusivoSql = $per['fim_exclusivo_sql'];
    $antInicioSql    = $per['ant_inicio_sql'];

    // 1. Resumo consolidado do período + período anterior equivalente em UMA única consulta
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

    // 2. Itens vendidos e custo estimado real do período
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

    // 3. Distribuição por forma de pagamento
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
    $pagRaw    = $stmtPag->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $somaPag   = 0.0;
    $maxPagVal = 0.0;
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

    // 4. Desempenho por vendedor (Top 8)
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

    // 5. Top 5 produtos mais vendidos no período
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

    // 6. Listagem detalhada de vendas (LIMIT aplicado DENTRO da CTE antes de agregar pagamentos/usuários)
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
            'start_ymd'    => $per['start_ymd'],
            'end_ymd'      => $per['end_ymd'],
            'start_br'     => $per['start_br'],
            'end_br'       => $per['end_br'],
            'dias'         => $per['dias'],
            'ant_start_br' => $per['ant_start_br'],
            'ant_end_br'   => $per['ant_end_br'],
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
        'pagamentos'     => $pagamentos,
        'vendedores'     => $vendedores,
        'top_produtos'   => $topProdutos,
        'vendas'         => $vendas,
        'limite_lista'   => $limiteVendas,
        'lista_truncada' => $totalVendas > $limiteVendas,
    ];
}

function obterCssBasePdfExecutivo(string $accentColor = '#2563eb'): string
{
    return '
    @page { margin: 22px 24px 30px 24px; }
    * { box-sizing: border-box; }
    body { font-family: Helvetica, Arial, sans-serif; color: #1e293b; font-size: 9.5px; line-height: 1.4; margin: 0; }
    .hero { background: #0f172a; color: #ffffff; padding: 16px 20px; border-radius: 8px; margin-bottom: 12px; border-bottom: 4px solid ' . $accentColor . '; }
    table.hero-tbl { width: 100%; border-collapse: collapse; }
    table.hero-tbl td { vertical-align: middle; padding: 0; }
    .hero-eyebrow { font-size: 8.5px; text-transform: uppercase; letter-spacing: 0.9px; color: #93c5fd; font-weight: bold; }
    .hero-title { font-size: 18px; font-weight: bold; margin: 2px 0 2px; color: #ffffff; }
    .hero-sub { font-size: 9px; color: #cbd5e1; }
    .hero-total-lbl { font-size: 8px; text-transform: uppercase; letter-spacing: 0.7px; color: #94a3b8; font-weight: bold; text-align: right; }
    .hero-total { font-size: 20px; font-weight: bold; color: #6ee7b7; text-align: right; margin-top: 2px; }
    .hero-total-neg { color: #fca5a5; }
    .hero-total-sub { font-size: 8.5px; color: #cbd5e1; text-align: right; margin-top: 2px; }

    table.kpi-grid { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 0 -6px 12px; }
    table.kpi-grid td { width: 25%; background: #f8fafc; border: 1px solid #dbe4f0; border-top: 3px solid #2563eb; border-radius: 6px; padding: 8px 9px; vertical-align: top; }
    .kpi-lbl { font-size: 7.5px; text-transform: uppercase; color: #64748b; font-weight: bold; letter-spacing: 0.4px; }
    .kpi-val { font-size: 13px; font-weight: bold; color: #0f172a; margin: 3px 0 2px; }
    .kpi-sub { font-size: 7.5px; color: #64748b; }

    .sec-title { font-size: 9.5px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.6px; color: #0f172a; border-bottom: 2px solid ' . $accentColor . '; padding-bottom: 3px; margin: 12px 0 6px; }
    table.two-col { width: 100%; border-collapse: separate; border-spacing: 10px 0; margin: 0 -10px 6px; }
    table.two-col > tbody > tr > td { width: 50%; vertical-align: top; }

    table.data { width: 100%; border-collapse: collapse; margin-bottom: 8px; font-size: 8.5px; }
    table.data thead { display: table-header-group; }
    table.data th { background: #1e293b; color: #ffffff; text-align: left; padding: 5px 6px; font-size: 7.8px; text-transform: uppercase; letter-spacing: 0.3px; }
    table.data td { padding: 4.5px 6px; border-bottom: 1px solid #e2e8f0; vertical-align: middle; }
    table.data tr:nth-child(even) td { background: #f8fafc; }
    table.data tr { page-break-inside: avoid; }

    table.list-fixed { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 8.2px; }
    table.list-fixed thead { display: table-header-group; }
    table.list-fixed th { background: #0f172a; color: #ffffff; text-align: left; padding: 5.5px 5px; font-size: 7.5px; text-transform: uppercase; letter-spacing: 0.3px; }
    table.list-fixed td { padding: 4px 5px; border-bottom: 1px solid #e2e8f0; word-wrap: break-word; }
    table.list-fixed tr:nth-child(even) td { background: #f8fafc; }
    table.list-fixed tr { page-break-inside: avoid; }
    table.list-fixed tr.row-total td { background: #eff6ff !important; font-weight: bold; border-top: 1.5px solid #2563eb; color: #0f172a; }

    .bar-bg { width: 100%; height: 6px; background: #e2e8f0; border-radius: 3px; overflow: hidden; }
    .bar-fg { height: 6px; background: #2563eb; border-radius: 3px; }
    .bar-fg-green { height: 6px; background: #10b981; border-radius: 3px; }
    .bar-fg-amber { height: 6px; background: #f59e0b; border-radius: 3px; }
    .bar-fg-red { height: 6px; background: #dc2626; border-radius: 3px; }
    .bar-fg-purple { height: 6px; background: #7c3aed; border-radius: 3px; }

    .pill { display: inline-block; padding: 1.5px 5px; border-radius: 8px; font-size: 7px; font-weight: bold; text-transform: uppercase; }
    .pill-ok { background: #dcfce7; color: #166534; }
    .pill-warn { background: #fef3c7; color: #92400e; }
    .pill-danger { background: #fee2e2; color: #991b1b; }

    .text-right { text-align: right; }
    .text-center { text-align: center; }
    .fw-bold { font-weight: bold; }
    .text-muted { color: #64748b; }
    .text-green { color: #059669; }
    .text-red { color: #dc2626; }
    .text-amber { color: #d97706; }
    .badge-info { display: inline-block; background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; padding: 5px 8px; border-radius: 5px; font-size: 8px; margin-bottom: 7px; width: 100%; }
    .conc-row td { padding: 4.5px 6px; border-bottom: 1px solid #e2e8f0; }
    .conc-total td { background: #eff6ff !important; font-weight: bold; border-top: 1.5px solid ' . $accentColor . '; color: #0f172a; }
    .footer-note { margin-top: 12px; padding-top: 6px; border-top: 1px solid #cbd5e1; text-align: center; font-size: 8px; color: #64748b; }
    ';
}

function renderizarHtmlRelatorioVendasPeriodo(array $dados, string $eyebrow = 'Relatório de Vendas por Período', ?string $periodoSubtitulo = null): string
{
    $emp    = $dados['empresa'];
    $per    = $dados['periodo'];
    $res    = $dados['resumo'];
    $comp   = $dados['comparativo'];
    $pags   = $dados['pagamentos'];
    $vends  = $dados['vendedores'];
    $top5   = $dados['top_produtos'];
    $vendas = $dados['vendas'];

    $empNome = htmlspecialchars($emp['nome']);
    $empCnpj = !empty($emp['cnpj']) ? (' &bull; CNPJ: ' . htmlspecialchars($emp['cnpj'])) : '';

    $compBadge = '';
    if ($comp['variacao_pct'] !== null) {
        $sinal = $comp['variacao_pct'] >= 0 ? '+' : '';
        $corC  = $comp['variacao_pct'] >= 0 ? '#059669' : '#dc2626';
        $compBadge = ' <span style="display:inline-block;padding:2px 7px;border-radius:10px;background:' . $corC . ';color:#ffffff;font-size:8.5px;font-weight:bold;">'
            . $sinal . number_format($comp['variacao_pct'], 1, ',', '.') . '% vs período ant.</span>';
    }

    $periodoTexto = $periodoSubtitulo !== null
        ? htmlspecialchars($periodoSubtitulo)
        : (htmlspecialchars($per['start_br']) . ' a ' . htmlspecialchars($per['end_br']) . ' (' . (int)$per['dias'] . ' dia' . ($per['dias'] > 1 ? 's' : '') . ')');

    $subEstornos = number_format($res['total_estornos'], 0, ',', '.') . ' estorno(s)'
        . ($res['total_descontos'] > 0 ? ' (R$ ' . number_format($res['valor_estornos'], 2, ',', '.') . ')' : '')
        . ' &bull; Desc.: R$ ' . number_format($res['total_descontos'], 2, ',', '.');

    $pdfHtml = '<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<title>' . htmlspecialchars($eyebrow) . ' - ' . htmlspecialchars($per['start_br']) . ' a ' . htmlspecialchars($per['end_br']) . '</title>
<style>' . obterCssBasePdfExecutivo('#2563eb') . '</style>
</head>
<body>
    <div class="hero">
        <table class="hero-tbl">
            <tr>
                <td style="width:62%;">
                    <div class="hero-eyebrow">' . htmlspecialchars($eyebrow) . $compBadge . '</div>
                    <div class="hero-title">' . $empNome . '</div>
                    <div class="hero-sub">Período: ' . $periodoTexto . $empCnpj . '</div>
                    <div class="hero-sub">Emitido em ' . date('d/m/Y H:i') . '</div>
                </td>
                <td style="width:38%;">
                    <div class="hero-total-lbl">Faturamento Líquido</div>
                    <div class="hero-total">R$ ' . number_format($res['faturamento_liquido'], 2, ',', '.') . '</div>
                    <div class="hero-total-sub">Bruto: R$ ' . number_format($res['faturamento_bruto'], 2, ',', '.') . '</div>
                </td>
            </tr>
        </table>
    </div>

    <table class="kpi-grid">
        <tr>
            <td>
                <div class="kpi-lbl">Vendas Concluídas</div>
                <div class="kpi-val">' . number_format($res['total_vendas'], 0, ',', '.') . '</div>
                <div class="kpi-sub">' . number_format($res['total_itens'], 0, ',', '.') . ' itens (' . number_format($res['itens_por_venda'], 1, ',', '.') . '/venda)</div>
            </td>
            <td style="border-top-color:#10b981;">
                <div class="kpi-lbl">Ticket Médio</div>
                <div class="kpi-val">R$ ' . number_format($res['ticket_medio'], 2, ',', '.') . '</div>
                <div class="kpi-sub">Média/dia ativo: R$ ' . number_format($res['media_diaria'], 2, ',', '.') . ' (' . (int)$res['dias_ativos'] . 'd)</div>
            </td>
            <td style="border-top-color:#7c3aed;">
                <div class="kpi-lbl">Lucro Bruto Est.</div>
                <div class="kpi-val">R$ ' . number_format($res['lucro_estimado'], 2, ',', '.') . '</div>
                <div class="kpi-sub">Margem estimada: ' . number_format($res['margem_estimada'], 1, ',', '.') . '%</div>
            </td>
            <td style="border-top-color:#f59e0b;">
                <div class="kpi-lbl">Estornos &amp; Descontos</div>
                <div class="kpi-val">R$ ' . number_format($res['estornos_e_descontos'], 2, ',', '.') . '</div>
                <div class="kpi-sub">' . $subEstornos . '</div>
            </td>
        </tr>
    </table>

    <table class="two-col">
        <tr>
            <td>
                <div class="sec-title">Formas de Pagamento</div>
                <table class="data">
                    <thead>
                        <tr>
                            <th>Forma</th>
                            <th class="text-center" style="width:16%;">Vendas</th>
                            <th class="text-right" style="width:28%;">Total</th>
                            <th class="text-right" style="width:14%;">%</th>
                        </tr>
                    </thead>
                    <tbody>';

    if (empty($pags)) {
        $pdfHtml .= '<tr><td colspan="4" class="text-center text-muted">Sem pagamentos no período.</td></tr>';
    } else {
        foreach ($pags as $pg) {
            $pdfHtml .= '<tr>
                <td>
                    <div class="fw-bold">' . htmlspecialchars($pg['forma']) . '</div>
                    <div class="bar-bg" style="margin-top:2px;"><div class="bar-fg" style="width:' . $pg['pct_barra'] . '%;"></div></div>
                </td>
                <td class="text-center">' . number_format($pg['qtd_vendas'], 0, ',', '.') . '</td>
                <td class="text-right fw-bold">R$ ' . number_format($pg['total_valor'], 2, ',', '.') . '</td>
                <td class="text-right text-muted">' . number_format($pg['pct'], 1, ',', '.') . '%</td>
            </tr>';
        }
    }

    $pdfHtml .= '</tbody>
                </table>
            </td>
            <td>
                <div class="sec-title">Desempenho por Vendedor</div>
                <table class="data">
                    <thead>
                        <tr>
                            <th>Vendedor</th>
                            <th class="text-center" style="width:16%;">Vendas</th>
                            <th class="text-right" style="width:28%;">Faturamento</th>
                            <th class="text-right" style="width:14%;">%</th>
                        </tr>
                    </thead>
                    <tbody>';

    if (empty($vends)) {
        $pdfHtml .= '<tr><td colspan="4" class="text-center text-muted">Sem vendas no período.</td></tr>';
    } else {
        foreach ($vends as $vd) {
            $pdfHtml .= '<tr>
                <td class="fw-bold">' . htmlspecialchars($vd['vendedor']) . '</td>
                <td class="text-center">' . number_format($vd['qtd_vendas'], 0, ',', '.') . '</td>
                <td class="text-right fw-bold">R$ ' . number_format($vd['total_liquido'], 2, ',', '.') . '</td>
                <td class="text-right text-muted">' . number_format($vd['pct'], 1, ',', '.') . '%</td>
            </tr>';
        }
    }

    $pdfHtml .= '</tbody>
                </table>
            </td>
        </tr>
    </table>

    <table class="two-col">
        <tr>
            <td>
                <div class="sec-title">Top 5 Produtos do Período</div>
                <table class="data">
                    <thead>
                        <tr>
                            <th style="width:10%;">#</th>
                            <th>Produto</th>
                            <th class="text-center" style="width:15%;">Qtd</th>
                            <th class="text-right" style="width:26%;">Receita</th>
                        </tr>
                    </thead>
                    <tbody>';

    if (empty($top5)) {
        $pdfHtml .= '<tr><td colspan="4" class="text-center text-muted">Sem itens vendidos no período.</td></tr>';
    } else {
        foreach ($top5 as $idx => $tp) {
            $pdfHtml .= '<tr>
                <td class="fw-bold">' . ($idx + 1) . 'º</td>
                <td>' . htmlspecialchars($tp['nome']) . '</td>
                <td class="text-center fw-bold">' . number_format($tp['qtd_vendida'], 0, ',', '.') . '</td>
                <td class="text-right">R$ ' . number_format($tp['receita'], 2, ',', '.') . '</td>
            </tr>';
        }
    }

    $pdfHtml .= '</tbody>
                </table>
            </td>
            <td>
                <div class="sec-title">Conciliação Financeira</div>
                <table class="data">
                    <tbody>
                        <tr class="conc-row">
                            <td>Faturamento Bruto (Vendas Concluídas)</td>
                            <td class="text-right fw-bold">R$ ' . number_format($res['faturamento_bruto'], 2, ',', '.') . '</td>
                        </tr>
                        <tr class="conc-row">
                            <td>(-) Descontos Concedidos</td>
                            <td class="text-right text-red">R$ ' . number_format($res['total_descontos'], 2, ',', '.') . '</td>
                        </tr>
                        <tr class="conc-row conc-total">
                            <td>(=) Faturamento Líquido</td>
                            <td class="text-right text-green">R$ ' . number_format($res['faturamento_liquido'], 2, ',', '.') . '</td>
                        </tr>
                        <tr class="conc-row">
                            <td>(-) Custo Estimado dos Itens</td>
                            <td class="text-right text-muted">R$ ' . number_format($res['custo_estimado'], 2, ',', '.') . '</td>
                        </tr>
                        <tr class="conc-row">
                            <td>(=) Lucro Bruto Estimado (' . number_format($res['margem_estimada'], 1, ',', '.') . '%)</td>
                            <td class="text-right fw-bold text-green">R$ ' . number_format($res['lucro_estimado'], 2, ',', '.') . '</td>
                        </tr>
                        <tr class="conc-row">
                            <td>Estornos no Período (' . number_format($res['total_estornos'], 0, ',', '.') . ' venda' . ($res['total_estornos'] === 1 ? '' : 's') . ')</td>
                            <td class="text-right text-red">R$ ' . number_format($res['valor_estornos'], 2, ',', '.') . '</td>
                        </tr>
                    </tbody>
                </table>
            </td>
        </tr>
    </table>

    <div class="sec-title">Detalhamento das Vendas Concluídas (' . number_format(count($vendas), 0, ',', '.') . ' de ' . number_format($res['total_vendas'], 0, ',', '.') . ')</div>';

    if ($dados['lista_truncada']) {
        $pdfHtml .= '<div class="badge-info"><strong>Nota de desempenho:</strong> O período possui <strong>' . number_format($res['total_vendas'], 0, ',', '.') . ' vendas</strong>. Todos os indicadores, totais, formas de pagamento, vendedores e Top 5 acima consideram <strong>100% do período</strong>; a tabela abaixo exibe as <strong>' . number_format($dados['limite_lista'], 0, ',', '.') . ' vendas mais recentes</strong> para manter a geração do PDF rápida.</div>';
    }

    $pdfHtml .= '<table class="list-fixed">
        <thead>
            <tr>
                <th class="text-center" style="width:9%;">ID</th>
                <th class="text-center" style="width:16%;">Data / Hora</th>
                <th style="width:18%;">Vendedor</th>
                <th style="width:23%;">Pagamento</th>
                <th class="text-right" style="width:12%;">Bruto</th>
                <th class="text-center" style="width:9%;">Desc.</th>
                <th class="text-right" style="width:13%;">Líquido</th>
            </tr>
        </thead>
        <tbody>';

    if (empty($vendas)) {
        $pdfHtml .= '<tr><td colspan="7" class="text-center text-muted" style="padding:12px;">Nenhuma venda concluída encontrada para o período informado.</td></tr>';
    } else {
        $rowsBuf = [];
        foreach ($vendas as $v) {
            $descNum = (float)($v['desconto'] ?? 0);
            $descTxt = $descNum > 0 ? (number_format($descNum, 1, ',', '.') . '%') : '—';
            $rowsBuf[] = '<tr>'
                . '<td class="text-center fw-bold">#' . (int)$v['id'] . '</td>'
                . '<td class="text-center">' . date('d/m/Y H:i', strtotime((string)$v['data_venda'])) . '</td>'
                . '<td>' . htmlspecialchars((string)$v['usuariovendedor']) . '</td>'
                . '<td>' . htmlspecialchars((string)$v['tipos_pagamento']) . '</td>'
                . '<td class="text-right">R$ ' . number_format((float)$v['total'], 2, ',', '.') . '</td>'
                . '<td class="text-center text-muted">' . $descTxt . '</td>'
                . '<td class="text-right fw-bold">R$ ' . number_format((float)$v['total_liquido'], 2, ',', '.') . '</td>'
                . '</tr>';
        }
        $pdfHtml .= implode('', $rowsBuf);
    }

    $pdfHtml .= '</tbody>
    </table>

    <div class="footer-note">
        AtendeAí &bull; ' . htmlspecialchars($eyebrow) . ' (' . htmlspecialchars($per['start_br']) . ($per['start_br'] !== $per['end_br'] ? ' a ' . htmlspecialchars($per['end_br']) : '') . ') &bull; Emitido em ' . date('d/m/Y H:i:s') . '
    </div>
</body>
</html>';

    return $pdfHtml;
}

/**
 * Motor otimizado de dados para o Relatório de Fluxo de Caixa.
 */
function obterDadosRelatorioFluxoCaixa(PDO $pdo, ?string $startData, ?string $endData): array
{
    $per     = normalizarPeriodoRelatorio($startData, $endData);
    $empresa = obterEmpresaRelatorio($pdo);

    // 1. Fluxo diário consolidado (vendas + entradas/saídas financeiras)
    $stmtFluxo = $pdo->prepare("
        SELECT
            d.data,
            COALESCE(v.qtd_vendas, 0)::int AS qtd_vendas,
            COALESCE(v.total_vendas, 0)::numeric(14,2) AS vendas,
            COALESCE(f.entradas, 0)::numeric(14,2) AS outras_entradas,
            COALESCE(f.saidas, 0)::numeric(14,2) AS saidas
        FROM (
            SELECT generate_series(:start_d::date, :end_d::date, '1 day'::interval)::date AS data
        ) d
        LEFT JOIN (
            SELECT
                data_venda::date AS data,
                COUNT(*)::int AS qtd_vendas,
                SUM(total * (1 - COALESCE(desconto, 0) / 100.0)) AS total_vendas
            FROM vendas
            WHERE COALESCE(estornado, false) = false
              AND data_venda >= :inicio AND data_venda < :fim_exclusivo
            GROUP BY 1
        ) v ON v.data = d.data
        LEFT JOIN (
            SELECT
                data_lancamento::date AS data,
                SUM(CASE WHEN tipo = 1 AND COALESCE(descricao, '') NOT ILIKE 'Venda id:%' THEN valor ELSE 0 END) AS entradas,
                SUM(CASE WHEN tipo = 2 THEN valor ELSE 0 END) AS saidas
            FROM financeiro
            WHERE data_lancamento >= :inicio AND data_lancamento < :fim_exclusivo
            GROUP BY 1
        ) f ON f.data = d.data
        ORDER BY d.data ASC
    ");
    $stmtFluxo->execute([
        ':start_d'       => $per['start_ymd'],
        ':end_d'         => $per['end_ymd'],
        ':inicio'        => $per['inicio_sql'],
        ':fim_exclusivo' => $per['fim_exclusivo_sql'],
    ]);
    $rawDias = $stmtFluxo->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $totalVendas       = 0.0;
    $qtdVendasTotal    = 0;
    $totalOutrasEntr   = 0.0;
    $totalSaidas       = 0.0;
    $diasComMovimento  = 0;
    $diasPositivos     = 0;
    $diasNegativos     = 0;
    $saldoAcumulado    = 0.0;
    $melhorDia         = null;
    $piorDia           = null;
    $diasMovimentados  = [];

    foreach ($rawDias as $row) {
        $v    = (float)$row['vendas'];
        $qv   = (int)$row['qtd_vendas'];
        $oe   = (float)$row['outras_entradas'];
        $s    = (float)$row['saidas'];
        $entr = $v + $oe;
        $sd   = $entr - $s;

        if ($entr == 0.0 && $s == 0.0) {
            continue;
        }

        $diasComMovimento++;
        $totalVendas     += $v;
        $qtdVendasTotal  += $qv;
        $totalOutrasEntr += $oe;
        $totalSaidas     += $s;
        $saldoAcumulado  += $sd;

        if ($sd >= 0) {
            $diasPositivos++;
        } else {
            $diasNegativos++;
        }

        $itemDia = [
            'data'            => (string)$row['data'],
            'data_br'         => date('d/m/Y', strtotime((string)$row['data'])),
            'qtd_vendas'      => $qv,
            'vendas'          => $v,
            'outras_entradas' => $oe,
            'total_entradas'  => $entr,
            'total_saidas'    => $s,
            'saldo_dia'       => $sd,
            'saldo_acumulado' => $saldoAcumulado,
        ];
        $diasMovimentados[] = $itemDia;

        if ($melhorDia === null || $sd > $melhorDia['saldo_dia']) {
            $melhorDia = $itemDia;
        }
        if ($piorDia === null || $sd < $piorDia['saldo_dia']) {
            $piorDia = $itemDia;
        }
    }

    $totalEntradas = $totalVendas + $totalOutrasEntr;
    $saldoFinal    = $totalEntradas - $totalSaidas;
    $mediaEntrDia  = $diasComMovimento > 0 ? ($totalEntradas / $diasComMovimento) : 0.0;
    $mediaSaidaDia = $diasComMovimento > 0 ? ($totalSaidas / $diasComMovimento) : 0.0;
    $pctVendasEntr = $totalEntradas > 0 ? (($totalVendas / $totalEntradas) * 100.0) : 0.0;
    $pctOutrasEntr = $totalEntradas > 0 ? (($totalOutrasEntr / $totalEntradas) * 100.0) : 0.0;
    $taxaSobra     = $totalEntradas > 0 ? (($saldoFinal / $totalEntradas) * 100.0) : 0.0;

    // 2. Top 6 maiores saídas (despesas) do período
    $stmtDesp = $pdo->prepare("
        SELECT
            COALESCE(NULLIF(TRIM(descricao), ''), 'Despesa sem descrição') AS descricao,
            data_lancamento,
            COALESCE(valor, 0)::numeric(14,2) AS valor
        FROM financeiro
        WHERE tipo = 2
          AND data_lancamento >= :inicio AND data_lancamento < :fim_exclusivo
        ORDER BY valor DESC, data_lancamento DESC
        LIMIT 6
    ");
    $stmtDesp->execute([
        ':inicio'        => $per['inicio_sql'],
        ':fim_exclusivo' => $per['fim_exclusivo_sql'],
    ]);
    $maioresSaidas = [];
    foreach ($stmtDesp->fetchAll(PDO::FETCH_ASSOC) ?: [] as $dr) {
        $maioresSaidas[] = [
            'descricao' => (string)$dr['descricao'],
            'data_br'   => $dr['data_lancamento'] ? date('d/m/Y', strtotime((string)$dr['data_lancamento'])) : '—',
            'valor'     => (float)$dr['valor'],
        ];
    }

    // 3. Saldo do período anterior equivalente (para badge comparativo)
    $stmtAnt = $pdo->prepare("
        SELECT
            COALESCE((
                SELECT SUM(total * (1 - COALESCE(desconto, 0) / 100.0))
                FROM vendas
                WHERE COALESCE(estornado, false) = false
                  AND data_venda >= :ant_inicio AND data_venda < :inicio
            ), 0)::numeric(14,2) AS vendas_ant,
            COALESCE((
                SELECT SUM(CASE WHEN tipo = 1 AND COALESCE(descricao, '') NOT ILIKE 'Venda id:%' THEN valor ELSE 0 END)
                FROM financeiro
                WHERE data_lancamento >= :ant_inicio AND data_lancamento < :inicio
            ), 0)::numeric(14,2) AS entradas_ant,
            COALESCE((
                SELECT SUM(CASE WHEN tipo = 2 THEN valor ELSE 0 END)
                FROM financeiro
                WHERE data_lancamento >= :ant_inicio AND data_lancamento < :inicio
            ), 0)::numeric(14,2) AS saidas_ant
    ");
    $stmtAnt->execute([
        ':ant_inicio' => $per['ant_inicio_sql'],
        ':inicio'     => $per['inicio_sql'],
    ]);
    $antRow      = $stmtAnt->fetch(PDO::FETCH_ASSOC) ?: [];
    $antEntradas = (float)($antRow['vendas_ant'] ?? 0) + (float)($antRow['entradas_ant'] ?? 0);
    $antSaidas   = (float)($antRow['saidas_ant'] ?? 0);
    $antSaldo    = $antEntradas - $antSaidas;
    $variacaoPct = abs($antSaldo) > 0.01
        ? (($saldoFinal - $antSaldo) / abs($antSaldo)) * 100.0
        : null;

    return [
        'empresa' => $empresa,
        'periodo' => $per,
        'resumo'  => [
            'total_entradas'     => $totalEntradas,
            'total_saidas'       => $totalSaidas,
            'saldo_final'        => $saldoFinal,
            'total_vendas'       => $totalVendas,
            'qtd_vendas'         => $qtdVendasTotal,
            'outras_entradas'    => $totalOutrasEntr,
            'dias_com_movimento' => $diasComMovimento,
            'dias_positivos'     => $diasPositivos,
            'dias_negativos'     => $diasNegativos,
            'media_entradas_dia' => $mediaEntrDia,
            'media_saidas_dia'   => $mediaSaidaDia,
            'pct_vendas_entr'    => $pctVendasEntr,
            'pct_outras_entr'    => $pctOutrasEntr,
            'taxa_sobra'         => $taxaSobra,
            'melhor_dia'         => $melhorDia,
            'pior_dia'           => $piorDia,
        ],
        'comparativo' => [
            'saldo_anterior' => $antSaldo,
            'variacao_pct'   => $variacaoPct,
        ],
        'maiores_saidas' => $maioresSaidas,
        'dias'           => $diasMovimentados,
    ];
}

/**
 * Motor otimizado de dados para o Relatório de Posição de Estoque Atual (1 única query em produtos).
 */
function obterDadosRelatorioEstoque(PDO $pdo): array
{
    $empresa = obterEmpresaRelatorio($pdo);

    $stmt = $pdo->query("
        SELECT
            id,
            nome,
            COALESCE(quantidade, 0)::int AS quantidade,
            COALESCE(preco_custo, 0)::numeric(14,2) AS preco_custo,
            COALESCE(preco_venda, 0)::numeric(14,2) AS preco_venda,
            COALESCE(quantidade_critico, 0)::int AS quantidade_critico
        FROM produtos
        ORDER BY id ASC
    ");
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $totalProdutos     = count($rows);
    $totalItens        = 0;
    $totalCusto        = 0.0;
    $totalVenda        = 0.0;
    $qtdNormal         = 0;
    $qtdCritico        = 0;
    $qtdEsgotado       = 0;
    $produtos          = [];
    $produtosAtencao   = [];

    foreach ($rows as $r) {
        $qtd    = (int)$r['quantidade'];
        $qtdPos = max(0, $qtd);
        $custo  = (float)$r['preco_custo'];
        $venda  = (float)$r['preco_venda'];
        $crit   = (int)$r['quantidade_critico'];

        $totalItens += $qtdPos;
        $totalCusto += $custo * $qtdPos;
        $totalVenda += $venda * $qtdPos;

        $margemUnit = $venda > 0 ? ((($venda - $custo) / $venda) * 100.0) : 0.0;

        if ($qtd <= 0) {
            $status = 'esgotado';
            $qtdEsgotado++;
        } elseif ($crit > 0 && $qtd <= $crit) {
            $status = 'critico';
            $qtdCritico++;
        } else {
            $status = 'normal';
            $qtdNormal++;
        }

        $item = [
            'id'                 => (int)$r['id'],
            'nome'               => (string)$r['nome'],
            'quantidade'         => $qtd,
            'quantidade_critico' => $crit,
            'preco_custo'        => $custo,
            'preco_venda'        => $venda,
            'valor_custo_total'  => $custo * $qtdPos,
            'valor_venda_total'  => $venda * $qtdPos,
            'margem_pct'         => $margemUnit,
            'status'             => $status,
        ];
        $produtos[] = $item;

        if ($status !== 'normal') {
            $produtosAtencao[] = $item;
        }
    }

    // Ordena produtos em atenção: esgotados primeiro, depois menor quantidade
    usort($produtosAtencao, static function (array $a, array $b): int {
        if ($a['quantidade'] !== $b['quantidade']) {
            return $a['quantidade'] <=> $b['quantidade'];
        }
        return strcmp($a['nome'], $b['nome']);
    });

    $lucroPotencial = $totalVenda - $totalCusto;
    $margemSobreCusto = $totalCusto > 0 ? (($lucroPotencial / $totalCusto) * 100.0) : 0.0;
    $margemSobreVenda = $totalVenda > 0 ? (($lucroPotencial / $totalVenda) * 100.0) : 0.0;
    $mediaCusto       = $totalItens > 0 ? ($totalCusto / $totalItens) : 0.0;
    $mediaVenda       = $totalItens > 0 ? ($totalVenda / $totalItens) : 0.0;
    $lucroMedioUnit   = $mediaVenda - $mediaCusto;

    return [
        'empresa' => $empresa,
        'resumo'  => [
            'total_produtos'     => $totalProdutos,
            'total_itens'        => $totalItens,
            'total_custo'        => $totalCusto,
            'total_venda'        => $totalVenda,
            'lucro_potencial'    => $lucroPotencial,
            'margem_sobre_custo' => $margemSobreCusto,
            'margem_sobre_venda' => $margemSobreVenda,
            'media_custo'        => $mediaCusto,
            'media_venda'        => $mediaVenda,
            'lucro_medio_unit'   => $lucroMedioUnit,
            'qtd_normal'         => $qtdNormal,
            'qtd_critico'        => $qtdCritico,
            'qtd_esgotado'       => $qtdEsgotado,
            'pct_normal'         => $totalProdutos > 0 ? (($qtdNormal / $totalProdutos) * 100.0) : 0.0,
            'pct_critico'        => $totalProdutos > 0 ? (($qtdCritico / $totalProdutos) * 100.0) : 0.0,
            'pct_esgotado'       => $totalProdutos > 0 ? (($qtdEsgotado / $totalProdutos) * 100.0) : 0.0,
        ],
        'produtos_atencao' => array_slice($produtosAtencao, 0, 6),
        'produtos'         => $produtos,
    ];
}
