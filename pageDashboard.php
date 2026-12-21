<?php
    require_once 'config.php';
    require_once 'funcoes.php';
    require_once 'auth.php';
    verificarSessao();

    global $pdo;

function fetchDashboardData($pdo)
{
    $anoHoje = date('Y');
    $mesHoje = date('m');
    $mesSeguinte = ($mesHoje == 12) ? 1 : $mesHoje + 1;
    $anoSeguinte = ($mesHoje == 12) ? $anoHoje + 1 : $anoHoje;
    $mesSeguinteFormatado = str_pad($mesSeguinte, 2, '0', STR_PAD_LEFT);

    $query = "
    SELECT 
        (SELECT COUNT(*) 
         FROM vendas 
         WHERE estornado = 'f' 
           AND data_venda >= :inicio_mes 
           AND data_venda < :inicio_mes_seguinte) AS total_vendas,

        (SELECT SUM(total * (1 - COALESCE(desconto, 0) / 100.0)) 
         FROM vendas 
         WHERE estornado = 'f' 
           AND data_venda >= :inicio_mes 
           AND data_venda < :inicio_mes_seguinte) AS total_valor_vendas,

        (SELECT SUM(itmvnd.quantidade) 
         FROM vendas vnd 
         LEFT JOIN itens_venda itmvnd ON vnd.id = itmvnd.venda_id 
         WHERE vnd.estornado = 'f' 
           AND vnd.data_venda >= :inicio_mes 
           AND vnd.data_venda < :inicio_mes_seguinte) AS total_itens_vendidos,

        (SELECT SUM(itmvnd.quantidade * COALESCE(prd.preco_custo, 0))
         FROM vendas vnd
         JOIN itens_venda itmvnd ON vnd.id = itmvnd.venda_id
         JOIN produtos prd ON itmvnd.produto_id = prd.id
         WHERE vnd.estornado = 'f'
           AND vnd.data_venda >= :inicio_mes
           AND vnd.data_venda < :inicio_mes_seguinte) AS total_cmv_mes,

        (SELECT COUNT(*) FROM clientes) AS total_clientes,

        (SELECT SUM(quantidade) FROM produtos) AS total_produtos,

        (SELECT SUM(preco_custo * quantidade) FROM produtos) AS capital_imobilizado_estoque,

        (SELECT SUM(preco_venda * quantidade) / NULLIF(SUM(quantidade), 0) 
         FROM produtos) AS media_preco_venda,

        (SELECT COUNT(*) 
         FROM produtos 
         WHERE quantidade <= quantidade_critico) AS total_critico,

        (SELECT SUM(valor) FROM despesasfixas) AS total_despesasfixas,

        (SELECT SUM(saldo) FROM contas) AS total_saldo_contas;
    ";

    $stmt = $pdo->prepare($query);
    $stmt->execute([
        ':inicio_mes' => "$anoHoje-$mesHoje-01",
        ':inicio_mes_seguinte' => "$anoSeguinte-$mesSeguinteFormatado-01"
    ]);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}

    $totalVendas = 0;
    $totalValorVendas = 0.0;
    $totalItensVendidos = 0;
    $totalCmvMes = 0.0;
    $totalClientes = 0;
    $totalProdutos = 0;
    $capitalImobilizado = 0.0;
    $totalMediaPrecoVenda = 0.0;
    $totalCritico = 0;
    $totalDespesasFixas = 0.0;
    $totalSaldoContas = 0.0;

    try {
        $results = fetchDashboardData($pdo);

        $totalVendas = (int)($results['total_vendas'] ?? 0);
        $totalValorVendas = (float)($results['total_valor_vendas'] ?? 0);
        $totalItensVendidos = (int)($results['total_itens_vendidos'] ?? 0);
        $totalCmvMes = (float)($results['total_cmv_mes'] ?? 0);
        $totalClientes = (int)($results['total_clientes'] ?? 0);
        $totalProdutos = (int)($results['total_produtos'] ?? 0);
        $capitalImobilizado = (float)($results['capital_imobilizado_estoque'] ?? 0);
        $totalMediaPrecoVenda = (float)($results['media_preco_venda'] ?? 0);
        $totalCritico = (int)($results['total_critico'] ?? 0);
        $totalDespesasFixas = (float)($results['total_despesasfixas'] ?? 0);
        $totalSaldoContas = (float)($results['total_saldo_contas'] ?? 0);
    } catch (PDOException $e) {
        error_log("Erro ao buscar dados do dashboard: " . $e->getMessage());
        echo '<div class="alert alert-danger">Erro ao carregar dados. Por favor, tente novamente mais tarde.</div>';
    }

    $somaSalarioColaboradores = (float)BuscarSomaPorTabela('colaboradores', 'salario');
    $somaDespesasFixas = (float)BuscarSomaPorTabela('despesasfixas', 'valor');
    $totalCustoMensal = $somaSalarioColaboradores + $somaDespesasFixas;

    $custoMedioProduto = (float)(BuscarCustoMedioProdutos('produtos') ?? 0);
    $lucroMedio = (float)(BuscarLucroMedioProdutos('produtos', 'salario') ?? 0);

    $pecasAVender = ($lucroMedio > 0) ? (int)ceil($totalCustoMensal / $lucroMedio) : 0;
    $MetaMensalDesejada = $pecasAVender * $totalMediaPrecoVenda;

    // 1. Métricas Comerciais
    $ticketMedio = ($totalVendas > 0) ? ($totalValorVendas / $totalVendas) : 0;
    $itensPorVenda = ($totalVendas > 0) ? ($totalItensVendidos / $totalVendas) : 0;

    // 2. Rentabilidade Real do Mês
    $lucroBrutoMes = $totalValorVendas - $totalCmvMes;
    $margemBrutaPercentual = ($totalValorVendas > 0) ? (($lucroBrutoMes / $totalValorVendas) * 100) : 0;
    $cmvPercentual = ($totalValorVendas > 0) ? (($totalCmvMes / $totalValorVendas) * 100) : 0;
    $lucroLiquidoMes = $lucroBrutoMes - $totalCustoMensal;
    $margemLiquidaPercentual = ($totalValorVendas > 0) ? (($lucroLiquidoMes / $totalValorVendas) * 100) : 0;

    // 3. Projeção, Ritmo & Giro
    $diaHoje = (int)date('j');
    $diasNoMes = (int)date('t');
    $projecaoFaturamento = ($diaHoje > 0) ? (($totalValorVendas / $diaHoje) * $diasNoMes) : 0;
    $mediaItensPorDia = ($diaHoje > 0) ? ($totalItensVendidos / $diaHoje) : 0;
    $diasCoberturaEstoque = ($mediaItensPorDia > 0) ? (int)round($totalProdutos / $mediaItensPorDia) : ($totalProdutos > 0 ? 999 : 0);

    $percentualMeta = ($MetaMensalDesejada > 0) ? (($totalValorVendas / $MetaMensalDesejada) * 100) : 0;
    $percentualMetaClamped = min(100, max(0, $percentualMeta));
    $percentualMesDecorrido = ($diasNoMes > 0) ? (($diaHoje / $diasNoMes) * 100) : 0;
    $diferencaRitmo = $percentualMeta - $percentualMesDecorrido;

    if ($MetaMensalDesejada <= 0) {
        $metaBadgeClass = 'kpi-pill--info';
        $metaBadgeText = 'Sem meta definida';
        $metaBarClass = 'meta-progress-fill--primary';
    } elseif ($percentualMeta >= 100) {
        $metaBadgeClass = 'kpi-pill--success';
        $metaBadgeText = 'Meta alcançada';
        $metaBarClass = 'meta-progress-fill--success';
    } elseif ($diferencaRitmo >= -5) {
        $metaBadgeClass = 'kpi-pill--info';
        $metaBadgeText = 'No ritmo do mês';
        $metaBarClass = 'meta-progress-fill--primary';
    } else {
        $metaBadgeClass = 'kpi-pill--warning';
        $metaBadgeText = 'Abaixo do ritmo';
        $metaBarClass = 'meta-progress-fill--warning';
    }

    $mesesPt = [
        1 => 'Janeiro', 2 => 'Fevereiro', 3 => 'Março', 4 => 'Abril',
        5 => 'Maio', 6 => 'Junho', 7 => 'Julho', 8 => 'Agosto',
        9 => 'Setembro', 10 => 'Outubro', 11 => 'Novembro', 12 => 'Dezembro'
    ];
    $mesAtualNome = $mesesPt[(int)date('n')] ?? date('m');
    $anoAtual = date('Y');
?>
<?php
if ($user['isAdmin'] == true) {
?>
    <div class="exec-dashboard">
        <!-- Cabeçalho Executivo -->
        <div class="exec-header">
            <div>
                <h2 class="exec-header-title">Dashboard Executivo</h2>
                <p class="exec-header-subtitle">Visão consolidada de vendas, rentabilidade, metas e saúde patrimonial</p>
            </div>
            <div class="exec-period-pill">
                <i class="fas fa-calendar-alt"></i>
                <span><?= $mesAtualNome ?> <?= $anoAtual ?></span>
                <span class="exec-period-dot"></span>
                <span>Dia <?= $diaHoje ?> de <?= $diasNoMes ?></span>
            </div>
        </div>

        <!-- Seção 1: Resumo Comercial -->
        <div class="dash-section-label">Resumo Comercial</div>
        <div class="row g-3 mb-2">
            <!-- Faturamento (Card Hero) -->
            <div class="col-sm-6 col-xl-3">
                <div class="card kpi-card kpi-card--hero">
                    <div class="card-body">
                        <div class="kpi-top">
                            <span class="kpi-label">Faturamento Líquido</span>
                            <span class="kpi-icon-badge"><i class="fas fa-dollar-sign"></i></span>
                        </div>
                        <div class="kpi-value">R$ <?= number_format($totalValorVendas, 2, ',', '.'); ?></div>
                        <p class="kpi-meta">
                            <span class="kpi-pill kpi-pill--hero"><?= number_format($percentualMeta, 0, ',', '.'); ?>% da meta</span>
                            <span>no mês atual</span>
                        </p>
                    </div>
                </div>
            </div>

            <!-- Total de Vendas -->
            <div class="col-sm-6 col-xl-3">
                <div class="card kpi-card kpi-card--accent-blue">
                    <div class="card-body">
                        <div class="kpi-top">
                            <span class="kpi-label">Total de Vendas</span>
                            <span class="kpi-icon-badge kpi-icon--blue"><i class="fas fa-receipt"></i></span>
                        </div>
                        <div class="kpi-value"><?= number_format($totalVendas, 0, ',', '.'); ?></div>
                        <p class="kpi-meta">
                            <span><?= number_format($totalItensVendidos, 0, ',', '.'); ?> itens vendidos no mês</span>
                        </p>
                    </div>
                </div>
            </div>

            <!-- Ticket Médio -->
            <div class="col-sm-6 col-xl-3">
                <div class="card kpi-card kpi-card--accent-amber">
                    <div class="card-body">
                        <div class="kpi-top">
                            <span class="kpi-label">
                                Ticket Médio
                                <i class="fas fa-info-circle kpi-hint" title="Faturamento Líquido ÷ Total de Vendas"></i>
                            </span>
                            <span class="kpi-icon-badge kpi-icon--amber"><i class="fas fa-shopping-basket"></i></span>
                        </div>
                        <div class="kpi-value">R$ <?= number_format($ticketMedio, 2, ',', '.'); ?></div>
                        <p class="kpi-meta"><span>Valor médio por pedido</span></p>
                    </div>
                </div>
            </div>

            <!-- Peças por Venda (PA) -->
            <div class="col-sm-6 col-xl-3">
                <div class="card kpi-card kpi-card--accent-purple">
                    <div class="card-body">
                        <div class="kpi-top">
                            <span class="kpi-label">
                                Peças / Venda (PA)
                                <i class="fas fa-info-circle kpi-hint" title="Total de Itens Vendidos ÷ Total de Vendas"></i>
                            </span>
                            <span class="kpi-icon-badge kpi-icon--purple"><i class="fas fa-layer-group"></i></span>
                        </div>
                        <div class="kpi-value"><?= number_format($itensPorVenda, 1, ',', '.'); ?> <small>un</small></div>
                        <p class="kpi-meta"><span>Média de itens por atendimento</span></p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Seção 2: Rentabilidade do Mês -->
        <div class="dash-section-label">Rentabilidade do Mês</div>
        <div class="row g-3 mb-2">
            <!-- CMV -->
            <div class="col-sm-6 col-xl-3">
                <div class="card kpi-card">
                    <div class="card-body">
                        <div class="kpi-top">
                            <span class="kpi-label">
                                Custo das Vendas (CMV)
                                <i class="fas fa-info-circle kpi-hint" title="Soma(Preço de Custo × Quantidade Vendida no Mês)"></i>
                            </span>
                            <span class="kpi-icon-badge kpi-icon--amber"><i class="fas fa-truck-loading"></i></span>
                        </div>
                        <div class="kpi-value">R$ <?= number_format($totalCmvMes, 2, ',', '.'); ?></div>
                        <p class="kpi-meta">
                            <span><?= number_format($cmvPercentual, 1, ',', '.'); ?>% do faturamento</span>
                        </p>
                    </div>
                </div>
            </div>

            <!-- Lucro Bruto -->
            <div class="col-sm-6 col-xl-3">
                <div class="card kpi-card">
                    <div class="card-body">
                        <div class="kpi-top">
                            <span class="kpi-label">
                                Lucro Bruto
                                <i class="fas fa-info-circle kpi-hint" title="Faturamento Líquido - CMV"></i>
                            </span>
                            <span class="kpi-icon-badge kpi-icon--blue"><i class="fas fa-coins"></i></span>
                        </div>
                        <div class="kpi-value">R$ <?= number_format($lucroBrutoMes, 2, ',', '.'); ?></div>
                        <p class="kpi-meta"><span>Resultado antes das despesas fixas</span></p>
                    </div>
                </div>
            </div>

            <!-- Margem Bruta -->
            <div class="col-sm-6 col-xl-3">
                <div class="card kpi-card">
                    <div class="card-body">
                        <div class="kpi-top">
                            <span class="kpi-label">
                                Margem Bruta
                                <i class="fas fa-info-circle kpi-hint" title="(Lucro Bruto ÷ Faturamento) × 100"></i>
                            </span>
                            <span class="kpi-icon-badge kpi-icon--cyan"><i class="fas fa-percentage"></i></span>
                        </div>
                        <div class="kpi-value"><?= number_format($margemBrutaPercentual, 1, ',', '.'); ?>%</div>
                        <p class="kpi-meta"><span>Eficiência sobre o custo direto</span></p>
                    </div>
                </div>
            </div>

            <!-- Lucro Líquido -->
            <div class="col-sm-6 col-xl-3">
                <div class="card kpi-card <?= $lucroLiquidoMes >= 0 ? 'kpi-card--accent-green' : 'kpi-card--accent-danger'; ?>">
                    <div class="card-body">
                        <div class="kpi-top">
                            <span class="kpi-label">
                                Lucro Líquido Real
                                <i class="fas fa-info-circle kpi-hint" title="Lucro Bruto - (Salários + Despesas Fixas)"></i>
                            </span>
                            <span class="kpi-icon-badge <?= $lucroLiquidoMes >= 0 ? 'kpi-icon--green' : 'kpi-icon--danger'; ?>">
                                <i class="fas fa-balance-scale"></i>
                            </span>
                        </div>
                        <div class="kpi-value <?= $lucroLiquidoMes >= 0 ? 'text-success' : 'text-danger'; ?>">
                            R$ <?= number_format($lucroLiquidoMes, 2, ',', '.'); ?>
                        </div>
                        <p class="kpi-meta">
                            <span class="kpi-pill <?= $lucroLiquidoMes >= 0 ? 'kpi-pill--success' : 'kpi-pill--danger'; ?>">
                                <?= $lucroLiquidoMes >= 0 ? 'Positivo' : 'Negativo'; ?> (<?= number_format($margemLiquidaPercentual, 1, ',', '.'); ?>%)
                            </span>
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Seção 3: Metas & Planejamento Financeiro -->
        <div class="dash-section-label">Metas & Planejamento Financeiro</div>
        <div class="row g-3 mb-2">
            <!-- Meta Mensal -->
            <div class="col-lg-6">
                <div class="card meta-card h-100">
                    <div class="card-header">
                        <div class="chart-title-group">
                            <span class="chart-title-icon kpi-icon--blue"><i class="fas fa-bullseye"></i></span>
                            <div>
                                <h5 class="chart-title-text">Meta Mensal de Vendas</h5>
                                <p class="chart-subtitle-text">Baseada no ponto de equilíbrio do mês</p>
                            </div>
                        </div>
                        <span class="kpi-pill <?= $metaBadgeClass; ?>"><?= $metaBadgeText; ?></span>
                    </div>
                    <div class="card-body d-flex flex-column justify-content-between">
                        <div>
                            <div class="meta-progress-head">
                                <span class="meta-progress-pct"><?= number_format($percentualMeta, 1, ',', '.'); ?>%</span>
                                <span class="meta-progress-pace" title="Marcador vertical indica o percentual de dias decorridos no mês">
                                    Ritmo esperado: <strong><?= number_format($percentualMesDecorrido, 0, ',', '.'); ?>%</strong> (dia <?= $diaHoje ?>/<?= $diasNoMes ?>)
                                </span>
                            </div>
                            <div class="meta-progress-track">
                                <div class="meta-progress-fill <?= $metaBarClass; ?>"
                                     role="progressbar"
                                     style="width: <?= $percentualMetaClamped; ?>%;"
                                     aria-valuenow="<?= round($percentualMetaClamped, 1); ?>"
                                     aria-valuemin="0"
                                     aria-valuemax="100"></div>
                                <div class="meta-pace-marker"
                                     style="left: <?= min(100, max(0, $percentualMesDecorrido)); ?>%;"
                                     title="Ritmo do mês: <?= number_format($percentualMesDecorrido, 0, ',', '.'); ?>% decorrido"></div>
                            </div>
                        </div>

                        <div class="meta-summary-grid">
                            <div class="meta-summary-tile">
                                <span class="meta-summary-tile-label">Meta Desejada</span>
                                <span class="meta-summary-tile-value">R$ <?= number_format($MetaMensalDesejada, 2, ',', '.'); ?></span>
                            </div>
                            <div class="meta-summary-tile">
                                <span class="meta-summary-tile-label">Alcançado</span>
                                <span class="meta-summary-tile-value text-success">R$ <?= number_format($totalValorVendas, 2, ',', '.'); ?></span>
                            </div>
                            <div class="meta-summary-tile">
                                <span class="meta-summary-tile-label"><?= $totalValorVendas >= $MetaMensalDesejada ? 'Excedido' : 'Faltam'; ?></span>
                                <span class="meta-summary-tile-value <?= $totalValorVendas >= $MetaMensalDesejada ? 'text-success' : 'text-danger'; ?>">
                                    R$ <?= number_format(abs($MetaMensalDesejada - $totalValorVendas), 2, ',', '.'); ?>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 4 Mini-KPIs Financeiros -->
            <div class="col-lg-6">
                <div class="row g-3 h-100">
                    <div class="col-sm-6">
                        <div class="card kpi-card">
                            <div class="card-body">
                                <div class="kpi-top">
                                    <span class="kpi-label">
                                        Projeção do Mês
                                        <i class="fas fa-info-circle kpi-hint" title="Run Rate: (Faturamento Atual ÷ Dias Decorridos) × Dias do Mês"></i>
                                    </span>
                                    <span class="kpi-icon-badge kpi-icon--blue"><i class="fas fa-chart-line"></i></span>
                                </div>
                                <div class="kpi-value">R$ <?= number_format($projecaoFaturamento, 2, ',', '.'); ?></div>
                                <p class="kpi-meta"><span>Estimativa no ritmo atual</span></p>
                            </div>
                        </div>
                    </div>

                    <div class="col-sm-6">
                        <div class="card kpi-card">
                            <div class="card-body">
                                <div class="kpi-top">
                                    <span class="kpi-label">
                                        Despesas Fixas
                                        <i class="fas fa-info-circle kpi-hint" title="Salários dos Colaboradores + Despesas Fixas Cadastradas"></i>
                                    </span>
                                    <span class="kpi-icon-badge kpi-icon--amber"><i class="fas fa-file-invoice-dollar"></i></span>
                                </div>
                                <div class="kpi-value">R$ <?= number_format($totalCustoMensal, 2, ',', '.'); ?></div>
                                <p class="kpi-meta"><span>Salários + custos fixos</span></p>
                            </div>
                        </div>
                    </div>

                    <div class="col-sm-6">
                        <div class="card kpi-card">
                            <div class="card-body">
                                <div class="kpi-top">
                                    <span class="kpi-label">
                                        Break-Even
                                        <i class="fas fa-info-circle kpi-hint" title="Total Despesas Fixas ÷ Lucro Médio por Peça"></i>
                                    </span>
                                    <span class="kpi-icon-badge kpi-icon--danger"><i class="fas fa-shopping-cart"></i></span>
                                </div>
                                <div class="kpi-value"><?= number_format($pecasAVender, 0, ',', '.'); ?> <small>un</small></div>
                                <p class="kpi-meta"><span>Peças para cobrir custos fixos</span></p>
                            </div>
                        </div>
                    </div>

                    <div class="col-sm-6">
                        <div class="card kpi-card">
                            <div class="card-body">
                                <div class="kpi-top">
                                    <span class="kpi-label">Saldo em Contas</span>
                                    <span class="kpi-icon-badge kpi-icon--cyan"><i class="fas fa-wallet"></i></span>
                                </div>
                                <div class="kpi-value">R$ <?= number_format($totalSaldoContas, 2, ',', '.'); ?></div>
                                <p class="kpi-meta"><span>Disponível em bancos e caixa</span></p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Seção 4: Estoque & Patrimônio -->
        <div class="dash-section-label">Estoque & Patrimônio</div>
        <div class="row g-3 mb-2">
            <div class="col-sm-6 col-xl-3">
                <div class="card kpi-card">
                    <div class="card-body">
                        <div class="kpi-top">
                            <span class="kpi-label">Estoque Total</span>
                            <span class="kpi-icon-badge kpi-icon--blue"><i class="fas fa-boxes"></i></span>
                        </div>
                        <div class="kpi-value"><?= number_format($totalProdutos, 0, ',', '.'); ?> <small>un</small></div>
                        <p class="kpi-meta"><span>Unidades físicas disponíveis</span></p>
                    </div>
                </div>
            </div>

            <div class="col-sm-6 col-xl-3">
                <div class="card kpi-card">
                    <div class="card-body">
                        <div class="kpi-top">
                            <span class="kpi-label">
                                Capital em Estoque
                                <i class="fas fa-info-circle kpi-hint" title="Soma(Preço de Custo × Quantidade em Estoque)"></i>
                            </span>
                            <span class="kpi-icon-badge kpi-icon--amber"><i class="fas fa-vault"></i></span>
                        </div>
                        <div class="kpi-value">R$ <?= number_format($capitalImobilizado, 2, ',', '.'); ?></div>
                        <p class="kpi-meta"><span>Valor investido a preço de custo</span></p>
                    </div>
                </div>
            </div>

            <div class="col-sm-6 col-xl-3">
                <div class="card kpi-card">
                    <div class="card-body">
                        <div class="kpi-top">
                            <span class="kpi-label">
                                Cobertura de Estoque
                                <i class="fas fa-info-circle kpi-hint" title="Estoque Total ÷ Média de Itens Vendidos por Dia"></i>
                            </span>
                            <span class="kpi-icon-badge kpi-icon--cyan"><i class="fas fa-hourglass-half"></i></span>
                        </div>
                        <div class="kpi-value"><?= ($diasCoberturaEstoque > 365 ? '> 365' : $diasCoberturaEstoque); ?> <small>dias</small></div>
                        <p class="kpi-meta"><span>Giro estimado no ritmo atual</span></p>
                    </div>
                </div>
            </div>

            <div class="col-sm-6 col-xl-3">
                <div class="card kpi-card <?= $totalCritico > 0 ? 'kpi-card--accent-danger' : 'kpi-card--accent-green'; ?>">
                    <div class="card-body">
                        <div class="kpi-top">
                            <span class="kpi-label">Estoque Crítico</span>
                            <span class="kpi-icon-badge <?= $totalCritico > 0 ? 'kpi-icon--danger' : 'kpi-icon--green'; ?>">
                                <i class="fas fa-exclamation-triangle"></i>
                            </span>
                        </div>
                        <div class="kpi-value <?= $totalCritico > 0 ? 'text-danger' : 'text-success'; ?>">
                            <?= number_format($totalCritico, 0, ',', '.'); ?> <small>itens</small>
                        </div>
                        <p class="kpi-meta">
                            <?php if ($totalCritico > 0): ?>
                                <span class="kpi-pill kpi-pill--danger">Reposição necessária</span>
                            <?php else: ?>
                                <span class="kpi-pill kpi-pill--success">Estoque saudável</span>
                            <?php endif; ?>
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Seção 5: Análise de Vendas -->
        <div class="dash-section-label">Análise de Vendas & Comportamento</div>
        <div class="row g-3 mb-3">
            <div class="col-lg-4">
                <div class="card chart-card">
                    <div class="card-header">
                        <div class="chart-title-group">
                            <span class="chart-title-icon kpi-icon--blue"><i class="fas fa-award"></i></span>
                            <div>
                                <h5 class="chart-title-text">Top 5 Produtos</h5>
                                <p class="chart-subtitle-text">Mais vendidos em unidades</p>
                            </div>
                        </div>
                        <span class="chart-period-tag">Mês Atual</span>
                    </div>
                    <div class="card-body">
                        <div class="chart-container" style="height: 310px;">
                            <canvas id="donutChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card chart-card">
                    <div class="card-header">
                        <div class="chart-title-group">
                            <span class="chart-title-icon kpi-icon--green"><i class="fas fa-credit-card"></i></span>
                            <div>
                                <h5 class="chart-title-text">Formas de Pagamento</h5>
                                <p class="chart-subtitle-text">Distribuição por quantidade de vendas</p>
                            </div>
                        </div>
                        <span class="chart-period-tag">Mês Atual</span>
                    </div>
                    <div class="card-body">
                        <div class="chart-container" style="height: 310px;">
                            <canvas id="donutChartTiposdePagamentos"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card chart-card">
                    <div class="card-header">
                        <div class="chart-title-group">
                            <span class="chart-title-icon kpi-icon--cyan"><i class="fas fa-store"></i></span>
                            <div>
                                <h5 class="chart-title-text">Tipo de Atendimento</h5>
                                <p class="chart-subtitle-text">Presencial vs. Online (qtd. e valor)</p>
                            </div>
                        </div>
                        <span class="chart-period-tag">Mês Atual</span>
                    </div>
                    <div class="card-body">
                        <div class="chart-container" style="height: 310px;">
                            <canvas id="pieChartAtendimento"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Padrões de Vendas: Últimos 7 dias & Mapa de Calor -->
        <div class="row g-3 mb-3">
            <div class="col-lg-6">
                <div class="card chart-card">
                    <div class="card-header">
                        <div class="chart-title-group">
                            <span class="chart-title-icon kpi-icon--amber"><i class="fas fa-chart-bar"></i></span>
                            <div>
                                <h5 class="chart-title-text">Faturamento Diário</h5>
                                <p class="chart-subtitle-text">Desempenho dos últimos 7 dias</p>
                            </div>
                        </div>
                        <span class="chart-period-tag">7 dias</span>
                    </div>
                    <div class="card-body">
                        <div class="chart-container" style="height: 340px;">
                            <canvas id="BarDiaSemanaVendas"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="card chart-card">
                    <div class="card-header">
                        <div class="chart-title-group">
                            <span class="chart-title-icon kpi-icon--danger"><i class="fas fa-fire"></i></span>
                            <div>
                                <h5 class="chart-title-text">Mapa de Calor por Horário</h5>
                                <p class="chart-subtitle-text" id="heatmap-period-subtitle">Concentração de vendas das 08h às 20h</p>
                            </div>
                        </div>
                        <div class="heatmap-scale-legend" aria-label="Escala de intensidade">
                            <span>Menos</span>
                            <span class="heatmap-scale-swatch" style="background:#f1f5f9;"></span>
                            <span class="heatmap-scale-swatch" style="background:#fde68a;"></span>
                            <span class="heatmap-scale-swatch" style="background:#fb923c;"></span>
                            <span class="heatmap-scale-swatch" style="background:#f43f5e;"></span>
                            <span class="heatmap-scale-swatch" style="background:#be123c;"></span>
                            <span>Mais</span>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="chart-container" style="height: 340px;">
                            <canvas id="heatmapVendasHorario"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Seção 6: Fluxo de Caixa Anual -->
        <div class="dash-section-label">Fluxo de Caixa</div>
        <div class="row g-3">
            <div class="col-12">
                <div class="card chart-card">
                    <div class="card-header">
                        <div class="chart-title-group">
                            <span class="chart-title-icon kpi-icon--blue"><i class="fas fa-chart-line"></i></span>
                            <div>
                                <h5 class="chart-title-text">Fluxo de Caixa Anual — Entradas, Saídas e Saldo</h5>
                                <p class="chart-subtitle-text">Compare períodos clicando nos anos ao lado; sombreamento indica saldo mensal positivo/negativo</p>
                            </div>
                        </div>
                        <div class="cashflow-controls">
                            <div id="cashflow-year-pills" class="cashflow-year-pills" role="group" aria-label="Selecionar anos para comparação"></div>
                            <span id="cashflow-year-helper" class="cashflow-year-helper">Carregando anos...</span>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="chart-container" style="height: 390px;">
                            <canvas id="statisticsChart"></canvas>
                        </div>
                        <div id="myChartLegend"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php
} else {
?>
    <div class="alert alert-danger" role="alert">
        Você não tem permissão para acessar essa área.
    </div>
<?php
}
?>

        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const MODERN_PALETTE = ['#2563eb', '#10b981', '#f59e0b', '#7c3aed', '#06b6d4'];
                const TOOLTIP_STYLE = {
                    backgroundColor: 'rgba(15, 23, 42, 0.94)',
                    titleColor: '#f8fafc',
                    bodyColor: '#e2e8f0',
                    borderColor: 'rgba(148, 163, 184, 0.2)',
                    borderWidth: 1,
                    padding: 12,
                    cornerRadius: 10,
                    titleFont: { family: 'Public Sans, sans-serif', size: 12, weight: '600' },
                    bodyFont: { family: 'Public Sans, sans-serif', size: 12 },
                    boxPadding: 5
                };

                if (window.Chart) {
                    Chart.defaults.font.family = "'Public Sans', -apple-system, BlinkMacSystemFont, sans-serif";
                    Chart.defaults.color = '#64748b';
                }

                function formatBRL(value) {
                    return Number(value || 0).toLocaleString('pt-BR', {
                        style: 'currency',
                        currency: 'BRL'
                    });
                }

                function formatBRLCompact(value) {
                    const num = Number(value || 0);
                    const abs = Math.abs(num);
                    if (abs >= 1000000) {
                        return 'R$ ' + (num / 1000000).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + ' mi';
                    }
                    if (abs >= 1000) {
                        return 'R$ ' + (num / 1000).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + ' mil';
                    }
                    return 'R$ ' + num.toLocaleString('pt-BR', { maximumFractionDigits: 0 });
                }

                function renderEmptyState(canvas, iconClass, message) {
                    if (!canvas || !canvas.parentElement) return;
                    canvas.parentElement.innerHTML =
                        '<div class="chart-empty-state">' +
                        '<i class="' + iconClass + '"></i>' +
                        '<span>' + message + '</span>' +
                        '</div>';
                }

                function createCenterTextPlugin(valueText, labelText) {
                    return {
                        id: 'doughnutCenterText',
                        afterDraw(chart) {
                            const meta = chart.getDatasetMeta(0);
                            if (!meta || !meta.data || !meta.data.length) return;
                            const { x, y } = meta.data[0];
                            const ctx = chart.ctx;
                            ctx.save();
                            ctx.textAlign = 'center';
                            ctx.textBaseline = 'middle';

                            ctx.font = '700 22px "Public Sans", sans-serif';
                            ctx.fillStyle = '#0f172a';
                            ctx.fillText(valueText, x, y - 8);

                            ctx.font = '500 11px "Public Sans", sans-serif';
                            ctx.fillStyle = '#64748b';
                            ctx.fillText(labelText, x, y + 12);
                            ctx.restore();
                        }
                    };
                }

                // =========================================================
                // 1. Top 5 Produtos Mais Vendidos (Mês Atual)
                // =========================================================
                fetch('endpointProdutosMaisVendidos.php')
                    .then(response => response.json())
                    .then(data => {
                        const canvas = document.getElementById('donutChart');
                        if (!canvas) return;

                        if (!data.success || !data.data || data.data.length === 0) {
                            renderEmptyState(canvas, 'fas fa-box-open', 'Nenhum produto vendido no mês atual');
                            return;
                        }

                        const totalUnidades = data.data.reduce((sum, v) => sum + Number(v || 0), 0);
                        const colors = data.labels.map((_, idx) => MODERN_PALETTE[idx % MODERN_PALETTE.length]);

                        new Chart(canvas.getContext('2d'), {
                            type: 'doughnut',
                            plugins: [createCenterTextPlugin(totalUnidades.toLocaleString('pt-BR'), 'unidades')],
                            data: {
                                labels: data.labels,
                                datasets: [{
                                    data: data.data,
                                    backgroundColor: colors,
                                    hoverOffset: 6,
                                    borderColor: '#ffffff',
                                    borderWidth: 3
                                }]
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: false,
                                cutout: '68%',
                                plugins: {
                                    legend: {
                                        position: 'bottom',
                                        labels: {
                                            font: { size: 12, weight: '500' },
                                            padding: 14,
                                            usePointStyle: true,
                                            pointStyle: 'circle',
                                            boxWidth: 8,
                                            color: '#475569'
                                        }
                                    },
                                    tooltip: {
                                        ...TOOLTIP_STYLE,
                                        callbacks: {
                                            label: function (context) {
                                                const val = Number(context.parsed || 0);
                                                const pct = totalUnidades > 0 ? ((val / totalUnidades) * 100).toFixed(1) : '0.0';
                                                return ` ${context.label}: ${val} unid. (${pct}%)`;
                                            }
                                        }
                                    }
                                }
                            }
                        });
                    })
                    .catch(error => console.error('Erro ao carregar Top 5 Produtos:', error));

                // =========================================================
                // 2. Formas de Pagamento (Mês Atual)
                // =========================================================
                fetch('endpointTiposdePagamentos.php')
                    .then(response => response.json())
                    .then(data => {
                        const canvas = document.getElementById('donutChartTiposdePagamentos');
                        if (!canvas) return;

                        if (!data.success || !data.data || data.data.length === 0) {
                            renderEmptyState(canvas, 'fas fa-credit-card', 'Nenhum pagamento registrado no mês atual');
                            return;
                        }

                        const totalPagamentos = data.data.reduce((sum, v) => sum + Number(v || 0), 0);
                        const colors = data.labels.map((_, idx) => MODERN_PALETTE[idx % MODERN_PALETTE.length]);

                        new Chart(canvas.getContext('2d'), {
                            type: 'doughnut',
                            plugins: [createCenterTextPlugin(totalPagamentos.toLocaleString('pt-BR'), 'pagamentos')],
                            data: {
                                labels: data.labels,
                                datasets: [{
                                    data: data.data,
                                    backgroundColor: colors,
                                    hoverOffset: 6,
                                    borderColor: '#ffffff',
                                    borderWidth: 3
                                }]
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: false,
                                cutout: '68%',
                                plugins: {
                                    legend: {
                                        position: 'bottom',
                                        labels: {
                                            font: { size: 12, weight: '500' },
                                            padding: 14,
                                            usePointStyle: true,
                                            pointStyle: 'circle',
                                            boxWidth: 8,
                                            color: '#475569'
                                        }
                                    },
                                    tooltip: {
                                        ...TOOLTIP_STYLE,
                                        callbacks: {
                                            label: function (context) {
                                                const val = Number(context.parsed || 0);
                                                const pct = totalPagamentos > 0 ? ((val / totalPagamentos) * 100).toFixed(1) : '0.0';
                                                return ` ${context.label}: ${val} vendas (${pct}%)`;
                                            }
                                        }
                                    }
                                }
                            }
                        });
                    })
                    .catch(error => console.error('Erro ao carregar Formas de Pagamento:', error));

                // =========================================================
                // 3. Tipo de Atendimento (Mês Atual) — Doughnut + Valor R$
                // =========================================================
                fetch('endpointTipoAtendimento.php')
                    .then(response => response.json())
                    .then(data => {
                        const canvas = document.getElementById('pieChartAtendimento');
                        if (!canvas) return;

                        const counts = Array.isArray(data.data) ? data.data : [];
                        const valores = Array.isArray(data.valores) ? data.valores : [];
                        const totalVendas = counts.reduce((sum, v) => sum + Number(v || 0), 0);

                        if (!data.success || totalVendas === 0) {
                            renderEmptyState(canvas, 'fas fa-store', 'Nenhum atendimento registrado no mês atual');
                            return;
                        }

                        new Chart(canvas.getContext('2d'), {
                            type: 'doughnut',
                            plugins: [createCenterTextPlugin(totalVendas.toLocaleString('pt-BR'), 'vendas')],
                            data: {
                                labels: data.labels,
                                datasets: [{
                                    data: counts,
                                    backgroundColor: ['#2563eb', '#10b981'],
                                    hoverOffset: 6,
                                    borderColor: '#ffffff',
                                    borderWidth: 3
                                }]
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: false,
                                cutout: '68%',
                                plugins: {
                                    legend: {
                                        position: 'bottom',
                                        labels: {
                                            font: { size: 12, weight: '500' },
                                            padding: 14,
                                            usePointStyle: true,
                                            pointStyle: 'circle',
                                            boxWidth: 8,
                                            color: '#475569'
                                        }
                                    },
                                    tooltip: {
                                        ...TOOLTIP_STYLE,
                                        callbacks: {
                                            label: function (context) {
                                                const value = Number(context.parsed || 0);
                                                const pct = totalVendas > 0 ? ((value / totalVendas) * 100).toFixed(1) : '0.0';
                                                const valorReais = valores[context.dataIndex];
                                                const extra = (typeof valorReais === 'number') ? ` • ${formatBRL(valorReais)}` : '';
                                                return ` ${context.label}: ${value} vendas (${pct}%)${extra}`;
                                            }
                                        }
                                    }
                                }
                            }
                        });
                    })
                    .catch(error => console.error('Erro ao carregar Tipo de Atendimento:', error));

                // =========================================================
                // 4. Faturamento Diário — Últimos 7 Dias
                // =========================================================
                fetch('endpointDiasVendas.php')
                    .then(response => response.json())
                    .then(data => {
                        const canvas = document.getElementById('BarDiaSemanaVendas');
                        if (!canvas) return;

                        if (!data.success || !data.data || data.data.length === 0) {
                            renderEmptyState(canvas, 'fas fa-chart-bar', 'Nenhuma venda registrada nos últimos 7 dias');
                            return;
                        }

                        const diasCurtos = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];
                        const formattedLabels = data.labels.map(isoDate => {
                            const parts = String(isoDate).split('-');
                            if (parts.length !== 3) return isoDate;
                            const d = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
                            return `${diasCurtos[d.getDay()]} ${parts[2]}/${parts[1]}`;
                        });

                        const maxVal = Math.max(...data.data.map(Number));
                        const quantidades = Array.isArray(data.quantidades) ? data.quantidades : [];
                        const barColors = data.data.map(val =>
                            Number(val) === maxVal && maxVal > 0 ? '#1d4ed8' : 'rgba(59, 130, 246, 0.72)'
                        );

                        new Chart(canvas.getContext('2d'), {
                            type: 'bar',
                            data: {
                                labels: formattedLabels,
                                datasets: [{
                                    label: 'Faturamento',
                                    data: data.data,
                                    backgroundColor: barColors,
                                    hoverBackgroundColor: '#1e40af',
                                    borderRadius: 8,
                                    borderSkipped: false,
                                    maxBarThickness: 42
                                }]
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: false,
                                plugins: {
                                    legend: { display: false },
                                    tooltip: {
                                        ...TOOLTIP_STYLE,
                                        callbacks: {
                                            label: function (context) {
                                                const qtd = quantidades[context.dataIndex];
                                                const qtdText = (typeof qtd === 'number') ? ` (${qtd} ${qtd === 1 ? 'venda' : 'vendas'})` : '';
                                                return ` ${formatBRL(context.parsed.y)}${qtdText}`;
                                            }
                                        }
                                    }
                                },
                                scales: {
                                    x: {
                                        grid: { display: false },
                                        border: { display: false },
                                        ticks: { font: { size: 11, weight: '600' }, color: '#475569' }
                                    },
                                    y: {
                                        beginAtZero: true,
                                        border: { display: false },
                                        grid: { color: '#f1f5f9' },
                                        ticks: {
                                            font: { size: 11 },
                                            color: '#64748b',
                                            callback: value => formatBRLCompact(value)
                                        }
                                    }
                                }
                            }
                        });
                    })
                    .catch(error => console.error('Erro ao carregar Faturamento Diário:', error));

                // =========================================================
                // 5. Mapa de Calor — Vendas por Hora (Corrigido e Refinado)
                // =========================================================
                fetch('endpointVendasPorHora.php')
                    .then(response => response.json())
                    .then(data => {
                        const canvas = document.getElementById('heatmapVendasHorario');
                        if (!canvas) return;

                        if (!data.success || !Array.isArray(data.data) || data.data.length === 0) {
                            renderEmptyState(canvas, 'fas fa-fire', 'Sem dados de vendas por horário nesta semana');
                            return;
                        }

                        const subtitleEl = document.getElementById('heatmap-period-subtitle');
                        if (subtitleEl && data.semana_atual) {
                            subtitleEl.textContent = data.semana_atual + ' • 08h às 20h';
                        }

                        const diasCount = (data.diasSemana && data.diasSemana.length) ? data.diasSemana.length : 7;
                        const horasCount = (data.horas && data.horas.length) ? data.horas.length : 13;
                        const maxVal = data.maxValue > 0 ? data.maxValue : 1;

                        function heatColor(value) {
                            if (!value || value <= 0) return '#f1f5f9';
                            const ratio = value / maxVal;
                            if (ratio <= 0.25) return '#fde68a';
                            if (ratio <= 0.5)  return '#fb923c';
                            if (ratio <= 0.75) return '#f43f5e';
                            return '#be123c';
                        }

                        new Chart(canvas.getContext('2d'), {
                            type: 'matrix',
                            data: {
                                datasets: [{
                                    label: 'Vendas por Hora',
                                    data: data.data,
                                    backgroundColor: function (context) {
                                        const item = context.dataset.data[context.dataIndex];
                                        return heatColor(item ? item.v : 0);
                                    },
                                    hoverBackgroundColor: '#0f172a',
                                    borderWidth: 2,
                                    borderColor: '#ffffff',
                                    borderRadius: 5,
                                    width: function (context) {
                                        const { chartArea } = context.chart;
                                        if (!chartArea) return 0;
                                        return Math.max(4, (chartArea.right - chartArea.left) / diasCount - 3);
                                    },
                                    height: function (context) {
                                        const { chartArea } = context.chart;
                                        if (!chartArea) return 0;
                                        return Math.max(4, (chartArea.bottom - chartArea.top) / horasCount - 2);
                                    }
                                }]
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: false,
                                plugins: {
                                    legend: { display: false },
                                    tooltip: {
                                        ...TOOLTIP_STYLE,
                                        callbacks: {
                                            title: function (items) {
                                                const raw = items[0] && items[0].raw ? items[0].raw : {};
                                                const horaFmt = String(raw.y ?? '').padStart(2, '0');
                                                return `${raw.x || ''} • ${horaFmt}:00h`;
                                            },
                                            label: function (context) {
                                                const v = Number(context.raw ? context.raw.v : 0);
                                                return ` ${v} ${v === 1 ? 'venda registrada' : 'vendas registradas'}`;
                                            }
                                        }
                                    }
                                },
                                scales: {
                                    x: {
                                        type: 'category',
                                        labels: data.diasSemana,
                                        offset: true,
                                        border: { display: false },
                                        grid: { display: false },
                                        ticks: {
                                            font: { size: 11, weight: '600' },
                                            color: '#475569',
                                            callback: function (value) {
                                                const label = this.getLabelForValue(value);
                                                return label ? String(label).slice(0, 3) : '';
                                            }
                                        }
                                    },
                                    y: {
                                        type: 'category',
                                        labels: data.horas,
                                        offset: true,
                                        reverse: true,
                                        border: { display: false },
                                        grid: { display: false },
                                        ticks: {
                                            font: { size: 11 },
                                            color: '#64748b',
                                            callback: function (value) {
                                                const label = this.getLabelForValue(value);
                                                return String(label).padStart(2, '0') + 'h';
                                            }
                                        }
                                    }
                                }
                            }
                        });
                    })
                    .catch(error => console.error('Erro ao carregar Mapa de Calor:', error));

                // =========================================================
                // 6. Fluxo de Caixa Anual — Year Pills + Visual Executivo
                // =========================================================
                (function initCashflowChart() {
                    const monthsLabels = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];
                    const yearPillsEl = document.getElementById('cashflow-year-pills');
                    const yearHelper = document.getElementById('cashflow-year-helper');
                    const legendContainer = document.getElementById('myChartLegend');
                    const canvas = document.getElementById('statisticsChart');
                    if (!canvas) return;
                    const ctx = canvas.getContext('2d');

                    let statisticsChart = null;
                    let availableYears = [];
                    let selectedYears = new Set();

                    const entradaColors = ['#10b981', '#059669', '#14b8a6', '#22c55e', '#0d9488'];
                    const saidaColors   = ['#ef4444', '#f97316', '#e11d48', '#fb7185', '#dc2626'];
                    const saldoColors   = ['#2563eb', '#7c3aed', '#0284c7', '#4f46e5', '#0891b2'];

                    function rgbaFromHex(hexColor, alpha) {
                        const hex = hexColor.replace('#', '');
                        const bigint = parseInt(hex, 16);
                        const r = (bigint >> 16) & 255;
                        const g = (bigint >> 8) & 255;
                        const b = bigint & 255;
                        return `rgba(${r}, ${g}, ${b}, ${alpha})`;
                    }

                    function makeVerticalGradient(hexColor, topAlpha) {
                        const grad = ctx.createLinearGradient(0, 0, 0, 360);
                        grad.addColorStop(0, rgbaFromHex(hexColor, topAlpha));
                        grad.addColorStop(1, rgbaFromHex(hexColor, 0.0));
                        return grad;
                    }

                    function renderLegend(chart) {
                        if (!legendContainer || !chart) return;

                        let items = [];
                        if (chart.legend && chart.legend.legendItems) {
                            items = chart.legend.legendItems;
                        } else if (chart.options.plugins.legend && chart.options.plugins.legend.labels && chart.options.plugins.legend.labels.generateLabels) {
                            items = chart.options.plugins.legend.labels.generateLabels(chart);
                        }
                        if (!items || items.length === 0) return;

                        const html = items.map(item => {
                            const ds = chart.data.datasets[item.datasetIndex];
                            const isDashed = ds && Array.isArray(ds.borderDash) && ds.borderDash.length > 0;
                            const color = item.strokeStyle || item.fillStyle || '#94a3b8';
                            const hiddenClass = item.hidden ? ' is-hidden' : '';
                            const swatchStyle = isDashed
                                ? `border-top: 3px dashed ${color}; background: transparent;`
                                : `background: ${color};`;
                            const swatchClass = isDashed ? 'cashflow-legend-swatch cashflow-legend-swatch--dashed' : 'cashflow-legend-swatch';
                            return `<button type="button" class="cashflow-legend-chip${hiddenClass}" data-ds-index="${item.datasetIndex}">` +
                                   `<span class="${swatchClass}" style="${swatchStyle}"></span>` +
                                   `<span>${item.text}</span>` +
                                   `</button>`;
                        }).join('');

                        legendContainer.innerHTML = `<div class="cashflow-legend-list">${html}</div>`;
                        legendContainer.querySelectorAll('.cashflow-legend-chip').forEach(btn => {
                            btn.addEventListener('click', function () {
                                const idx = Number(this.getAttribute('data-ds-index'));
                                if (!statisticsChart) return;
                                if (statisticsChart.isDatasetVisible(idx)) {
                                    statisticsChart.hide(idx);
                                } else {
                                    statisticsChart.show(idx);
                                }
                                renderLegend(statisticsChart);
                            });
                        });
                    }

                    function buildDatasets(series) {
                        const datasets = [];
                        const isSingleYear = series.length === 1;

                        series.forEach((item, index) => {
                            const entradaColor = entradaColors[index % entradaColors.length];
                            const saidaColor = saidaColors[index % saidaColors.length];
                            const saldoColor = saldoColors[index % saldoColors.length];
                            const ano = item.ano;

                            datasets.push({
                                label: `Entradas ${ano}`,
                                borderColor: entradaColor,
                                pointBackgroundColor: entradaColor,
                                pointBorderColor: '#ffffff',
                                pointBorderWidth: 2,
                                pointRadius: 3.5,
                                pointHoverRadius: 6,
                                backgroundColor: isSingleYear ? makeVerticalGradient(entradaColor, 0.16) : 'transparent',
                                fill: isSingleYear,
                                borderWidth: 2.5,
                                tension: 0.35,
                                data: item.entradas
                            });

                            datasets.push({
                                label: `Saídas ${ano}`,
                                borderColor: saidaColor,
                                pointBackgroundColor: saidaColor,
                                pointBorderColor: '#ffffff',
                                pointBorderWidth: 2,
                                pointRadius: 3.5,
                                pointHoverRadius: 6,
                                backgroundColor: isSingleYear ? makeVerticalGradient(saidaColor, 0.1) : 'transparent',
                                fill: isSingleYear,
                                borderWidth: 2.5,
                                tension: 0.35,
                                data: item.saidas
                            });

                            datasets.push({
                                label: `Saldo ${ano}`,
                                borderColor: saldoColor,
                                pointBackgroundColor: saldoColor,
                                pointBorderColor: '#ffffff',
                                pointBorderWidth: 2,
                                pointRadius: 2.5,
                                pointHoverRadius: 5,
                                backgroundColor: 'transparent',
                                fill: false,
                                borderWidth: 2,
                                borderDash: [6, 4],
                                tension: 0.35,
                                data: item.saldoAcumulado,
                                yAxisID: 'y-axis-saldo'
                            });
                        });

                        return datasets;
                    }

                    function renderChart(payload) {
                        const datasets = buildDatasets(payload.series || []);
                        if (statisticsChart) {
                            statisticsChart.destroy();
                        }

                        const monthlyBalanceShadingPlugin = {
                            id: 'monthlyBalanceShading',
                            beforeDatasetsDraw(chart) {
                                const { ctx: chartCtx, chartArea, scales, data } = chart;
                                if (!chartArea || !scales.x) return;

                                const xScale = scales.x;
                                const saldoDatasets = data.datasets
                                    .map((ds, idx) => ({ ds, idx }))
                                    .filter(({ ds, idx }) => ds.yAxisID === 'y-axis-saldo' && chart.isDatasetVisible(idx));

                                const activeSaldoDs = saldoDatasets.length > 0
                                    ? saldoDatasets[0].ds
                                    : data.datasets.find(ds => ds.yAxisID === 'y-axis-saldo');

                                if (!activeSaldoDs || !Array.isArray(activeSaldoDs.data)) return;

                                const totalMonths = monthsLabels.length;
                                chartCtx.save();

                                for (let i = 0; i < totalMonths; i++) {
                                    const val = Number(activeSaldoDs.data[i] || 0);
                                    if (val === 0) continue;

                                    const center = xScale.getPixelForValue(i);
                                    const left = i === 0
                                        ? chartArea.left
                                        : (xScale.getPixelForValue(i - 1) + center) / 2;
                                    const right = i === totalMonths - 1
                                        ? chartArea.right
                                        : (center + xScale.getPixelForValue(i + 1)) / 2;

                                    chartCtx.fillStyle = val > 0
                                        ? 'rgba(16, 185, 129, 0.08)'
                                        : 'rgba(239, 68, 68, 0.08)';

                                    const colLeft = Math.max(chartArea.left, left + 2);
                                    const colWidth = Math.max(0, Math.min(chartArea.right, right - 2) - colLeft);
                                    chartCtx.fillRect(
                                        colLeft,
                                        chartArea.top,
                                        colWidth,
                                        chartArea.bottom - chartArea.top
                                    );
                                }

                                chartCtx.restore();
                            }
                        };

                        statisticsChart = new Chart(ctx, {
                            plugins: [monthlyBalanceShadingPlugin],
                            type: 'line',
                            data: {
                                labels: monthsLabels,
                                datasets: datasets
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: false,
                                interaction: {
                                    mode: 'index',
                                    intersect: false
                                },
                                plugins: {
                                    legend: { display: false },
                                    tooltip: {
                                        ...TOOLTIP_STYLE,
                                        callbacks: {
                                            label: function (context) {
                                                return ` ${context.dataset.label}: ${formatBRL(context.parsed.y)}`;
                                            }
                                        }
                                    }
                                },
                                scales: {
                                    y: {
                                        position: 'left',
                                        border: { display: false },
                                        ticks: {
                                            font: { size: 11 },
                                            color: '#64748b',
                                            callback: value => formatBRLCompact(value)
                                        },
                                        grid: { color: '#f1f5f9' }
                                    },
                                    'y-axis-saldo': {
                                        position: 'right',
                                        border: { display: false },
                                        ticks: {
                                            font: { size: 11 },
                                            color: '#2563eb',
                                            callback: value => formatBRLCompact(value)
                                        },
                                        grid: { drawOnChartArea: false }
                                    },
                                    x: {
                                        offset: true,
                                        border: { display: false },
                                        ticks: { font: { size: 11, weight: '600' }, color: '#475569' },
                                        grid: { display: false }
                                    }
                                }
                            }
                        });

                        renderLegend(statisticsChart);
                    }

                    function updateYearHelper() {
                        if (!yearHelper) return;
                        const years = Array.from(selectedYears).sort((a, b) => Number(b) - Number(a));
                        if (years.length === 1) {
                            yearHelper.textContent = `Exibindo ${years[0]} • clique em outro ano para comparar`;
                        } else {
                            yearHelper.textContent = `Comparando ${years.length} anos: ${years.join(', ')}`;
                        }
                    }

                    function renderYearPills() {
                        if (!yearPillsEl) return;
                        yearPillsEl.innerHTML = '';
                        availableYears.forEach(ano => {
                            const yearStr = String(ano);
                            const btn = document.createElement('button');
                            btn.type = 'button';
                            btn.className = 'cashflow-year-pill' + (selectedYears.has(yearStr) ? ' is-active' : '');
                            btn.setAttribute('aria-pressed', selectedYears.has(yearStr) ? 'true' : 'false');
                            btn.textContent = yearStr;
                            btn.addEventListener('click', function () {
                                if (selectedYears.has(yearStr)) {
                                    if (selectedYears.size <= 1) return; // Mantém ao menos 1 ano ativo
                                    selectedYears.delete(yearStr);
                                } else {
                                    selectedYears.add(yearStr);
                                }
                                renderYearPills();
                                updateYearHelper();
                                loadChartBySelectedYears();
                            });
                            yearPillsEl.appendChild(btn);
                        });
                    }

                    function loadChartBySelectedYears() {
                        const years = Array.from(selectedYears);
                        const query = years.length ? `?years=${encodeURIComponent(years.join(','))}` : '';
                        fetch(`endpoint.php${query}`)
                            .then(response => response.json())
                            .then(payload => renderChart(payload))
                            .catch(error => console.error('Erro ao carregar Fluxo de Caixa:', error));
                    }

                    fetch('endpoint.php')
                        .then(response => response.json())
                        .then(payload => {
                            availableYears = payload.yearsAvailable || [];
                            selectedYears = new Set((payload.selectedYears || []).map(String));
                            if (selectedYears.size === 0 && availableYears.length > 0) {
                                selectedYears.add(String(availableYears[0]));
                            }
                            renderYearPills();
                            updateYearHelper();
                            renderChart(payload);
                        })
                        .catch(error => console.error('Erro ao carregar anos do Fluxo de Caixa:', error));
                })();
            });
        </script>
