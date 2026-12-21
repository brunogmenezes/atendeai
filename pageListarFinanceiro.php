<?php
/**
 * pageListarFinanceiro.php
 * Tela de listagem e controle de lançamentos financeiros (Fluxo de Caixa).
 */
require_once 'config.php';
require_once 'funcoes.php';
require_once 'auth.php';
verificarSessao();

// Coleta de parâmetros dos filtros
$tipo_lancamento = trim((string)($_GET['tipo_lancamento'] ?? ''));
$conta           = trim((string)($_GET['conta'] ?? ''));
$categoria_id    = trim((string)($_GET['categoria_id'] ?? ''));
$data_inicio     = trim((string)($_GET['data_inicio'] ?? date('Y-m-01')));
$data_fim        = trim((string)($_GET['data_fim'] ?? date('Y-m-d')));
$busca           = trim((string)($_GET['busca'] ?? ''));

$limite = 10;
$totalFinanceiro = (int)(contarFinanceiro($tipo_lancamento, $conta, '', $data_inicio, $data_fim, $busca, $categoria_id) ?? 0);
$totalPaginas = max(1, (int)ceil($totalFinanceiro / $limite));
$pagina = max(1, min($totalPaginas, (int)($_GET['pagina'] ?? 1)));
$offset = ($pagina - 1) * $limite;

// Buscar os dados com paginação
$financeiros = buscarFinanceiro($limite, $offset, $tipo_lancamento, $conta, '', $data_inicio, $data_fim, $busca, $categoria_id) ?: [];
$registroInicio = $totalFinanceiro > 0 ? ($offset + 1) : 0;
$registroFim = min($offset + $limite, $totalFinanceiro);

// Totalizadores do período
$totais = totalizarFinanceiro($tipo_lancamento, $conta, $categoria_id, $data_inicio, $data_fim) ?: [];
$totalEntradas = (float)($totais['total_entradas'] ?? 0);
$totalSaidasPeriodo = (float)($totais['total_saidas'] ?? 0);
$saldoPeriodo = (float)($totais['saldo'] ?? 0);
$pctSaidasSobreEntradas = $totalEntradas > 0 ? (($totalSaidasPeriodo / $totalEntradas) * 100) : 0;

// Contas e categorias (consultadas uma única vez)
$contasLista       = buscarTodasContasFinanceiro() ?: [];
$categoriasEntrada = buscarCategoriasFinanceiro(1) ?: [];
$categoriasSaida   = buscarCategoriasFinanceiro(2) ?: [];

// Dados para o gráfico de categoria — respeitando todos os filtros ativos
$tipoGrafico = $tipo_lancamento === '1' ? '1' : '2';
$tituloGraficoCategoria = $tipoGrafico === '1' ? 'Entradas por Categoria' : 'Saídas por Categoria';
$subtituloGraficoCategoria = $tipoGrafico === '1' ? 'Distribuição das receitas no período' : 'Distribuição dos gastos no período';

$dadosPorCategoria = buscarSaidasPorCategoria($data_inicio, $data_fim, $conta, $tipo_lancamento ?: '2', $categoria_id) ?: [];
$totalCategoriasValor = array_sum(array_map(fn($r) => (float)$r['total'], $dadosPorCategoria));
$chartLabels = json_encode(array_column($dadosPorCategoria, 'categoria'), JSON_UNESCAPED_UNICODE);
$chartValues = json_encode(array_map(fn($r) => (float)$r['total'], $dadosPorCategoria));

$coresPaleta = [
    '#2563eb', '#10b981', '#f59e0b', '#7c3aed', '#06b6d4',
    '#ef4444', '#ec4899', '#14b8a6', '#f97316', '#64748b'
];

// Atalhos rápidos de período
$hojeStr = date('Y-m-d');
$seteDiasStr = date('Y-m-d', strtotime('-6 days'));
$mesAtualIni = date('Y-m-01');
$mesAntIni = date('Y-m-01', strtotime('first day of last month'));
$mesAntFim = date('Y-m-t', strtotime('last day of last month'));

$isHoje = ($data_inicio === $hojeStr && $data_fim === $hojeStr);
$is7Dias = ($data_inicio === $seteDiasStr && $data_fim === $hojeStr);
$isMesAtual = ($data_inicio === $mesAtualIni && $data_fim === $hojeStr);
$isMesAnt = ($data_inicio === $mesAntIni && $data_fim === $mesAntFim);

$periodoFormatado = (!empty($data_inicio) && !empty($data_fim))
    ? date('d/m/Y', strtotime($data_inicio)) . ' até ' . date('d/m/Y', strtotime($data_fim))
    : 'Período completo';

$qsFiltrosSemData = '&busca=' . urlencode($busca)
    . '&tipo_lancamento=' . urlencode($tipo_lancamento)
    . '&conta=' . urlencode($conta)
    . '&categoria_id=' . urlencode($categoria_id);

$qsFiltros = $qsFiltrosSemData
    . '&data_inicio=' . urlencode($data_inicio)
    . '&data_fim=' . urlencode($data_fim);

$temFiltroAtivo = ($busca !== '' || $tipo_lancamento !== '' || $conta !== '' || $categoria_id !== '' || !$isMesAtual);
?>

<div class="exec-dashboard fin-page">
    <!-- Cabeçalho Executivo -->
    <div class="exec-header">
        <div>
            <h2 class="exec-header-title">Fluxo de Caixa</h2>
            <p class="exec-header-subtitle">Controle entradas, saídas, categorias e acompanhe o resultado do período</p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2 fin-header-actions">
            <div class="exec-period-pill">
                <i class="fas fa-calendar-alt"></i>
                <span><?= htmlspecialchars($periodoFormatado) ?></span>
            </div>
            <button type="button" class="btn btn-primary btn-round btn-sm px-3 fw-semibold" data-bs-toggle="modal" data-bs-target="#addRowModal">
                <i class="fa fa-plus me-1"></i> Novo Lançamento
            </button>
        </div>
    </div>

    <!-- KPIs do Período -->
    <div class="dash-section-label">Resumo do Período</div>
    <div class="row g-3 mb-2">
        <!-- Saldo Período (Card Hero) -->
        <div class="col-sm-12 col-lg-4">
            <div class="card kpi-card kpi-card--hero">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Saldo do Período</span>
                        <span class="kpi-icon-badge"><i class="fas fa-balance-scale"></i></span>
                    </div>
                    <div class="kpi-value">R$ <?= number_format($saldoPeriodo, 2, ',', '.') ?></div>
                    <p class="kpi-meta">
                        <span class="kpi-pill <?= $saldoPeriodo >= 0 ? 'kpi-pill--hero' : 'kpi-pill--danger' ?>">
                            <?= $saldoPeriodo >= 0 ? 'Saldo positivo' : 'Saldo negativo' ?>
                        </span>
                        <span>Entradas &minus; Saídas</span>
                    </p>
                </div>
            </div>
        </div>

        <!-- Entradas -->
        <div class="col-sm-6 col-lg-4">
            <div class="card kpi-card kpi-card--accent-green">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Total de Entradas</span>
                        <span class="kpi-icon-badge kpi-icon--green"><i class="fas fa-arrow-up"></i></span>
                    </div>
                    <div class="kpi-value text-success">R$ <?= number_format($totalEntradas, 2, ',', '.') ?></div>
                    <p class="kpi-meta"><span>Receitas registradas no período</span></p>
                </div>
            </div>
        </div>

        <!-- Saídas -->
        <div class="col-sm-6 col-lg-4">
            <div class="card kpi-card kpi-card--accent-danger">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Total de Saídas</span>
                        <span class="kpi-icon-badge kpi-icon--danger"><i class="fas fa-arrow-down"></i></span>
                    </div>
                    <div class="kpi-value text-danger">R$ <?= number_format($totalSaidasPeriodo, 2, ',', '.') ?></div>
                    <p class="kpi-meta">
                        <?php if ($totalEntradas > 0): ?>
                            <span><?= number_format($pctSaidasSobreEntradas, 1, ',', '.') ?>% das entradas</span>
                        <?php else: ?>
                            <span>Despesas registradas no período</span>
                        <?php endif; ?>
                    </p>
                </div>
            </div>
        </div>
    </div>

    <!-- Filtros -->
    <div class="dash-section-label">Filtros</div>
    <div class="card chart-card mb-3">
        <div class="card-header">
            <div class="chart-title-group">
                <span class="chart-title-icon kpi-icon--blue"><i class="fas fa-filter"></i></span>
                <div>
                    <h5 class="chart-title-text">Filtrar Lançamentos</h5>
                    <p class="chart-subtitle-text">Atalhos rápidos ou busca detalhada por conta, tipo e categoria</p>
                </div>
            </div>
            <div class="fin-quick-pills">
                <a href="index.php?page=ListarFinanceiro&data_inicio=<?= $hojeStr ?>&data_fim=<?= $hojeStr . $qsFiltrosSemData ?>"
                   class="cashflow-year-pill <?= $isHoje ? 'is-active' : '' ?>" style="text-decoration:none;">Hoje</a>
                <a href="index.php?page=ListarFinanceiro&data_inicio=<?= $seteDiasStr ?>&data_fim=<?= $hojeStr . $qsFiltrosSemData ?>"
                   class="cashflow-year-pill <?= $is7Dias ? 'is-active' : '' ?>" style="text-decoration:none;">7 dias</a>
                <a href="index.php?page=ListarFinanceiro&data_inicio=<?= $mesAtualIni ?>&data_fim=<?= $hojeStr . $qsFiltrosSemData ?>"
                   class="cashflow-year-pill <?= $isMesAtual ? 'is-active' : '' ?>" style="text-decoration:none;">Mês Atual</a>
                <a href="index.php?page=ListarFinanceiro&data_inicio=<?= $mesAntIni ?>&data_fim=<?= $mesAntFim . $qsFiltrosSemData ?>"
                   class="cashflow-year-pill <?= $isMesAnt ? 'is-active' : '' ?>" style="text-decoration:none;">Mês Anterior</a>
            </div>
        </div>
        <div class="card-body">
            <form method="GET" action="index.php">
                <input type="hidden" name="page" value="ListarFinanceiro">
                <input type="hidden" name="pagina" value="1">
                <div class="row g-2 align-items-end">
                    <div class="col-12 col-md-4 col-lg-3">
                        <label class="form-label small fw-semibold text-muted mb-1">Buscar</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white border-end-0 text-muted"><i class="fas fa-search"></i></span>
                            <input type="search" name="busca" class="form-control border-start-0" placeholder="Descrição, valor ou ID..." value="<?= htmlspecialchars($busca) ?>">
                        </div>
                    </div>
                    <div class="col-6 col-md-4 col-lg-2">
                        <label class="form-label small fw-semibold text-muted mb-1">Tipo</label>
                        <select name="tipo_lancamento" class="form-select form-select-sm">
                            <option value="">Todos</option>
                            <option value="1" <?= ($tipo_lancamento === '1' ? 'selected' : '') ?>>Entrada</option>
                            <option value="2" <?= ($tipo_lancamento === '2' ? 'selected' : '') ?>>Saída</option>
                            <option value="3" <?= ($tipo_lancamento === '3' ? 'selected' : '') ?>>Estorno</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-4 col-lg-2">
                        <label class="form-label small fw-semibold text-muted mb-1">Conta</label>
                        <select name="conta" class="form-select form-select-sm">
                            <option value="">Todas</option>
                            <?php foreach ($contasLista as $c): ?>
                                <option value="<?= (int)$c['id'] ?>" <?= ((string)$conta === (string)$c['id'] ? 'selected' : '') ?>>
                                    <?= htmlspecialchars($c['nome']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-5 col-lg-3">
                        <label class="form-label small fw-semibold text-muted mb-1">Categoria</label>
                        <select name="categoria_id" class="form-select form-select-sm">
                            <option value="">Todas as categorias</option>
                            <optgroup label="── Entrada">
                                <?php foreach ($categoriasEntrada as $cat): ?>
                                    <option value="<?= (int)$cat['id'] ?>" <?= ((string)$categoria_id === (string)$cat['id'] ? 'selected' : '') ?>>
                                        <?= htmlspecialchars($cat['nome']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </optgroup>
                            <optgroup label="── Saída">
                                <?php foreach ($categoriasSaida as $cat): ?>
                                    <option value="<?= (int)$cat['id'] ?>" <?= ((string)$categoria_id === (string)$cat['id'] ? 'selected' : '') ?>>
                                        <?= htmlspecialchars($cat['nome']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </optgroup>
                        </select>
                    </div>
                    <div class="col-6 col-md-3 col-lg-2">
                        <label class="form-label small fw-semibold text-muted mb-1">Data Início</label>
                        <input type="date" name="data_inicio" class="form-control form-control-sm" value="<?= htmlspecialchars($data_inicio) ?>">
                    </div>
                    <div class="col-6 col-md-3 col-lg-2">
                        <label class="form-label small fw-semibold text-muted mb-1">Data Fim</label>
                        <input type="date" name="data_fim" class="form-control form-control-sm" value="<?= htmlspecialchars($data_fim) ?>">
                    </div>
                    <div class="col-12 col-md-6 col-lg-3 d-flex gap-2">
                        <button type="submit" class="btn btn-primary btn-sm flex-grow-1 fw-semibold">
                            <i class="fas fa-filter me-1"></i> Aplicar Filtros
                        </button>
                        <?php if ($temFiltroAtivo): ?>
                            <a href="index.php?page=ListarFinanceiro" class="btn btn-outline-secondary btn-sm px-3" title="Voltar ao mês atual sem filtros">
                                <i class="fas fa-eraser me-1"></i> Limpar
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Análise por Categoria -->
    <div class="dash-section-label">Análise por Categoria</div>
    <div class="row g-3 mb-3">
        <div class="col-lg-5">
            <div class="card chart-card">
                <div class="card-header">
                    <div class="chart-title-group">
                        <span class="chart-title-icon <?= $tipoGrafico === '1' ? 'kpi-icon--green' : 'kpi-icon--danger' ?>">
                            <i class="fas fa-chart-pie"></i>
                        </span>
                        <div>
                            <h5 class="chart-title-text"><?= htmlspecialchars($tituloGraficoCategoria) ?></h5>
                            <p class="chart-subtitle-text"><?= htmlspecialchars($subtituloGraficoCategoria) ?></p>
                        </div>
                    </div>
                </div>
                <div class="card-body d-flex align-items-center justify-content-center">
                    <?php if (!empty($dadosPorCategoria)): ?>
                        <div class="chart-container" style="height: 270px; max-width: 310px;">
                            <canvas id="chartSaidasCategoria"></canvas>
                        </div>
                    <?php else: ?>
                        <div class="chart-empty-state" style="min-height: 220px;">
                            <i class="fas fa-chart-pie"></i>
                            <span>Nenhum lançamento com categoria neste período</span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card chart-card">
                <div class="card-header">
                    <div class="chart-title-group">
                        <span class="chart-title-icon kpi-icon--purple"><i class="fas fa-layer-group"></i></span>
                        <div>
                            <h5 class="chart-title-text">Detalhamento por Categoria</h5>
                            <p class="chart-subtitle-text">Participação proporcional no período filtrado</p>
                        </div>
                    </div>
                    <?php if (!empty($dadosPorCategoria)): ?>
                        <span class="chart-period-tag">Total: R$ <?= number_format($totalCategoriasValor, 2, ',', '.') ?></span>
                    <?php endif; ?>
                </div>
                <div class="card-body">
                    <?php if (!empty($dadosPorCategoria)): ?>
                        <div class="fin-cat-list">
                            <?php foreach ($dadosPorCategoria as $idx => $catRow):
                                $valorCat = (float)$catRow['total'];
                                $pctCat = $totalCategoriasValor > 0 ? (($valorCat / $totalCategoriasValor) * 100) : 0;
                                $corCat = $coresPaleta[$idx % count($coresPaleta)];
                            ?>
                                <div class="fin-cat-row">
                                    <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                                        <div class="d-flex align-items-center gap-2" style="min-width:0;">
                                            <span class="fin-cat-dot" style="background: <?= $corCat ?>;"></span>
                                            <span class="fin-cat-name"><?= htmlspecialchars($catRow['categoria']) ?></span>
                                        </div>
                                        <div class="d-flex align-items-center gap-2 flex-shrink-0">
                                            <span class="fw-bold small <?= $tipoGrafico === '1' ? 'text-success' : 'text-danger' ?>" style="font-variant-numeric: tabular-nums;">
                                                R$ <?= number_format($valorCat, 2, ',', '.') ?>
                                            </span>
                                            <span class="fin-cat-pct"><?= number_format($pctCat, 1, ',', '.') ?>%</span>
                                        </div>
                                    </div>
                                    <div class="fin-cat-bar-track">
                                        <div class="fin-cat-bar-fill" style="width: <?= min(100, round($pctCat, 1)) ?>%; background: <?= $corCat ?>;"></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="chart-empty-state" style="min-height: 220px;">
                            <i class="fas fa-tags"></i>
                            <span>Nenhum dado disponível para detalhamento</span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Lista de Lançamentos -->
    <div class="dash-section-label">Lançamentos</div>
    <div class="card chart-card">
        <div class="card-header">
            <div class="chart-title-group">
                <span class="chart-title-icon kpi-icon--blue"><i class="fas fa-list-ul"></i></span>
                <div>
                    <h5 class="chart-title-text">Lançamentos Financeiros</h5>
                    <p class="chart-subtitle-text">
                        <?= $totalFinanceiro ?> <?= $totalFinanceiro === 1 ? 'registro encontrado' : 'registros encontrados' ?>
                    </p>
                </div>
            </div>
            <button type="button" class="btn btn-primary btn-round btn-sm px-3 fw-semibold d-none d-md-inline-flex align-items-center" data-bs-toggle="modal" data-bs-target="#addRowModal">
                <i class="fa fa-plus me-1"></i> Cadastrar Lançamento
            </button>
        </div>

        <div class="card-body p-0">
            <!-- Visualização Mobile (Cards) -->
            <div class="d-md-none p-3 fin-mobile-list">
                <?php if ($financeiros): ?>
                    <?php foreach ($financeiros as $financeiro):
                        $tipoFin = (string)$financeiro['tipo'];
                        $isManual = ($financeiro['criado_manual'] === true || $financeiro['criado_manual'] === 't' || $financeiro['criado_manual'] === 1 || $financeiro['criado_manual'] === '1');
                        $valorClass = $tipoFin === '1' ? 'text-success' : ($tipoFin === '2' ? 'text-danger' : 'text-warning');
                        $valorPrefix = $tipoFin === '1' ? '+' : ($tipoFin === '2' ? '-' : '');
                        $usuarioFin = $financeiro['nome_usuario'] ?: ($financeiro['username_usuario'] ?? '');
                    ?>
                        <div class="fin-mobile-card">
                            <div class="d-flex align-items-center justify-content-between gap-2">
                                <div class="d-flex flex-wrap align-items-center gap-1">
                                    <span class="fin-id-chip">#<?= (int)$financeiro['id'] ?></span>
                                    <?php if ($tipoFin === '1'): ?>
                                        <span class="kpi-pill kpi-pill--success"><i class="fas fa-arrow-up"></i> Entrada</span>
                                    <?php elseif ($tipoFin === '2'): ?>
                                        <span class="kpi-pill kpi-pill--danger"><i class="fas fa-arrow-down"></i> Saída</span>
                                    <?php else: ?>
                                        <span class="kpi-pill kpi-pill--warning"><i class="fas fa-undo"></i> Estorno</span>
                                    <?php endif; ?>
                                </div>
                                <span class="small text-muted">
                                    <?= date('d/m/Y H:i', strtotime($financeiro['data_lancamento'])) ?>
                                </span>
                            </div>

                            <div>
                                <div class="fin-mobile-desc"><?= htmlspecialchars($financeiro['descricao']) ?></div>
                                <?php if (!empty($financeiro['nome_categoria'])): ?>
                                    <span class="fin-cat-badge mt-1">
                                        <i class="fas fa-tag me-1"></i><?= htmlspecialchars($financeiro['nome_categoria']) ?>
                                    </span>
                                <?php endif; ?>
                            </div>

                            <div class="d-flex align-items-center justify-content-between gap-2 fin-mobile-meta">
                                <div class="small text-muted">
                                    <div><i class="fas fa-university me-1"></i><?= htmlspecialchars($financeiro['nome_conta'] ?? 'N/A') ?></div>
                                    <?php if ($usuarioFin !== ''): ?>
                                        <div><i class="far fa-user me-1"></i><?= htmlspecialchars($usuarioFin) ?></div>
                                    <?php endif; ?>
                                </div>
                                <div class="fin-mobile-val <?= $valorClass ?>">
                                    <?= $valorPrefix ?> R$ <?= number_format((float)$financeiro['valor'], 2, ',', '.') ?>
                                </div>
                            </div>

                            <div class="d-flex align-items-center justify-content-end gap-2 pt-2 border-top">
                                <?php if ($isManual): ?>
                                    <button type="button" class="btn btn-outline-primary btn-sm flex-grow-1 fw-semibold open-edit-modal"
                                            data-id="<?= (int)$financeiro['id'] ?>"
                                            data-nome="<?= htmlspecialchars($financeiro['descricao']) ?>"
                                            data-tipo="<?= htmlspecialchars($tipoFin) ?>"
                                            data-valor="<?= htmlspecialchars((string)$financeiro['valor']) ?>"
                                            data-conta="<?= htmlspecialchars((string)$financeiro['conta']) ?>"
                                            data-categoria="<?= htmlspecialchars((string)($financeiro['categoria_id'] ?? '')) ?>"
                                            data-vencimento="<?= htmlspecialchars(substr((string)($financeiro['data_vencimento'] ?? ''), 0, 10)) ?>"
                                            data-bs-toggle="modal"
                                            data-bs-target="#editRowModal">
                                        <i class="fa fa-edit me-1"></i> Editar
                                    </button>
                                    <button type="button" class="btn btn-outline-danger btn-sm flex-grow-1 fw-semibold open-delete-modal"
                                            data-id="<?= (int)$financeiro['id'] ?>"
                                            data-tipo="<?= htmlspecialchars($tipoFin) ?>"
                                            data-conta="<?= htmlspecialchars((string)$financeiro['conta']) ?>"
                                            data-valor="<?= htmlspecialchars((string)$financeiro['valor']) ?>"
                                            data-descricao="<?= htmlspecialchars($financeiro['descricao']) ?>"
                                            data-bs-toggle="modal"
                                            data-bs-target="#confirmDeleteModal">
                                        <i class="fas fa-trash-alt me-1"></i> Excluir
                                    </button>
                                <?php else: ?>
                                    <span class="small text-muted fst-italic"><i class="fas fa-robot me-1"></i>Lançamento automático</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="text-center py-5 text-muted">
                        <i class="fas fa-wallet fa-2x mb-2 opacity-50 d-block"></i>
                        Nenhum lançamento encontrado com os filtros aplicados.
                    </div>
                <?php endif; ?>
            </div>

            <!-- Visualização Desktop / Tablet (Tabela) -->
            <div class="table-responsive d-none d-md-block">
                <table class="table table-hover align-middle mb-0 fin-table">
                    <thead>
                        <tr>
                            <th style="width: 80px">ID</th>
                            <th style="width: 115px" class="text-center">Tipo</th>
                            <th>Descrição & Categoria</th>
                            <th class="text-end" style="width: 150px">Valor</th>
                            <th style="width: 160px">Conta</th>
                            <th style="width: 160px">Lançamento</th>
                            <th style="width: 105px" class="text-center">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($financeiros): ?>
                            <?php foreach ($financeiros as $financeiro):
                                $tipoFin = (string)$financeiro['tipo'];
                                $isManual = ($financeiro['criado_manual'] === true || $financeiro['criado_manual'] === 't' || $financeiro['criado_manual'] === 1 || $financeiro['criado_manual'] === '1');
                                $valorClass = $tipoFin === '1' ? 'text-success' : ($tipoFin === '2' ? 'text-danger' : 'text-warning');
                                $valorPrefix = $tipoFin === '1' ? '+' : ($tipoFin === '2' ? '-' : '');
                                $usuarioFin = $financeiro['nome_usuario'] ?: ($financeiro['username_usuario'] ?? '');
                            ?>
                                <tr>
                                    <td><span class="fin-id-chip">#<?= (int)$financeiro['id'] ?></span></td>
                                    <td class="text-center">
                                        <?php if ($tipoFin === '1'): ?>
                                            <span class="kpi-pill kpi-pill--success"><i class="fas fa-arrow-up"></i> Entrada</span>
                                        <?php elseif ($tipoFin === '2'): ?>
                                            <span class="kpi-pill kpi-pill--danger"><i class="fas fa-arrow-down"></i> Saída</span>
                                        <?php else: ?>
                                            <span class="kpi-pill kpi-pill--warning"><i class="fas fa-undo"></i> Estorno</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="fw-semibold text-dark"><?= htmlspecialchars($financeiro['descricao']) ?></div>
                                        <?php if (!empty($financeiro['nome_categoria'])): ?>
                                            <span class="fin-cat-badge mt-1">
                                                <i class="fas fa-tag me-1"></i><?= htmlspecialchars($financeiro['nome_categoria']) ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end fw-bold <?= $valorClass ?>" style="font-variant-numeric: tabular-nums;">
                                        <?= $valorPrefix ?> R$ <?= number_format((float)$financeiro['valor'], 2, ',', '.') ?>
                                    </td>
                                    <td class="small fw-medium text-dark">
                                        <i class="fas fa-university text-muted me-1"></i><?= htmlspecialchars($financeiro['nome_conta'] ?? 'N/A') ?>
                                    </td>
                                    <td class="small text-muted" style="font-variant-numeric: tabular-nums;">
                                        <div><?= date('d/m/Y', strtotime($financeiro['data_lancamento'])) ?> <span class="opacity-75"><?= date('H:i', strtotime($financeiro['data_lancamento'])) ?></span></div>
                                        <?php if ($usuarioFin !== ''): ?>
                                            <div style="font-size: 0.74rem;"><i class="far fa-user me-1"></i><?= htmlspecialchars($usuarioFin) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($isManual): ?>
                                            <div class="d-inline-flex align-items-center gap-1">
                                                <button type="button" class="btn btn-sm btn-outline-primary fin-action-btn open-edit-modal"
                                                        data-id="<?= (int)$financeiro['id'] ?>"
                                                        data-nome="<?= htmlspecialchars($financeiro['descricao']) ?>"
                                                        data-tipo="<?= htmlspecialchars($tipoFin) ?>"
                                                        data-valor="<?= htmlspecialchars((string)$financeiro['valor']) ?>"
                                                        data-conta="<?= htmlspecialchars((string)$financeiro['conta']) ?>"
                                                        data-categoria="<?= htmlspecialchars((string)($financeiro['categoria_id'] ?? '')) ?>"
                                                        data-vencimento="<?= htmlspecialchars(substr((string)($financeiro['data_vencimento'] ?? ''), 0, 10)) ?>"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#editRowModal"
                                                        title="Editar lançamento">
                                                    <i class="fa fa-edit"></i>
                                                </button>
                                                <button type="button" class="btn btn-sm btn-outline-danger fin-action-btn open-delete-modal"
                                                        data-id="<?= (int)$financeiro['id'] ?>"
                                                        data-tipo="<?= htmlspecialchars($tipoFin) ?>"
                                                        data-conta="<?= htmlspecialchars((string)$financeiro['conta']) ?>"
                                                        data-valor="<?= htmlspecialchars((string)$financeiro['valor']) ?>"
                                                        data-descricao="<?= htmlspecialchars($financeiro['descricao']) ?>"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#confirmDeleteModal"
                                                        title="Excluir lançamento">
                                                    <i class="fas fa-trash-alt"></i>
                                                </button>
                                            </div>
                                        <?php else: ?>
                                            <span class="small text-muted fst-italic">Automático</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="text-center py-5 text-muted">
                                    <i class="fas fa-wallet fa-2x mb-2 opacity-50 d-block"></i>
                                    Nenhum lançamento financeiro encontrado com os filtros aplicados.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Paginação Compacta -->
        <?php if ($totalPaginas > 1): ?>
            <?php
                $janela = 2;
                $inicioPag = max(2, $pagina - $janela);
                $fimPag = min($totalPaginas - 1, $pagina + $janela);
                if ($pagina <= 3) {
                    $fimPag = min($totalPaginas - 1, 5);
                } elseif ($pagina >= $totalPaginas - 2) {
                    $inicioPag = max(2, $totalPaginas - 4);
                }
            ?>
            <div class="card-footer d-flex flex-column flex-md-row align-items-center justify-content-between gap-2">
                <div class="text-muted small text-center text-md-start">
                    Mostrando <strong><?= $registroInicio ?>–<?= $registroFim ?></strong> de <strong><?= $totalFinanceiro ?></strong> lançamentos
                    <span class="ms-1">(Página <?= $pagina ?> de <?= $totalPaginas ?>)</span>
                </div>
                <nav aria-label="Paginação financeira">
                    <ul class="pagination pg-primary mb-0 flex-wrap justify-content-center justify-content-md-end">
                        <li class="page-item <?= ($pagina <= 1) ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=ListarFinanceiro&pagina=<?= max(1, $pagina - 1) . $qsFiltros ?>" aria-label="Anterior">
                                <span aria-hidden="true">&lsaquo;</span>
                            </a>
                        </li>
                        <li class="page-item <?= ($pagina === 1) ? 'active' : '' ?>">
                            <a class="page-link" href="?page=ListarFinanceiro&pagina=1<?= $qsFiltros ?>">1</a>
                        </li>
                        <?php if ($inicioPag > 2): ?>
                            <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                        <?php endif; ?>
                        <?php for ($i = $inicioPag; $i <= $fimPag; $i++): ?>
                            <li class="page-item <?= ($pagina === $i) ? 'active' : '' ?>">
                                <a class="page-link" href="?page=ListarFinanceiro&pagina=<?= $i . $qsFiltros ?>"><?= $i ?></a>
                            </li>
                        <?php endfor; ?>
                        <?php if ($fimPag < $totalPaginas - 1): ?>
                            <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                        <?php endif; ?>
                        <li class="page-item <?= ($pagina === $totalPaginas) ? 'active' : '' ?>">
                            <a class="page-link" href="?page=ListarFinanceiro&pagina=<?= $totalPaginas . $qsFiltros ?>"><?= $totalPaginas ?></a>
                        </li>
                        <li class="page-item <?= ($pagina >= $totalPaginas) ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=ListarFinanceiro&pagina=<?= min($totalPaginas, $pagina + 1) . $qsFiltros ?>" aria-label="Próxima">
                                <span aria-hidden="true">&rsaquo;</span>
                            </a>
                        </li>
                    </ul>
                </nav>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal de Confirmação de Exclusão -->
<div class="modal fade" id="confirmDeleteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-danger"><i class="fas fa-exclamation-triangle me-2"></i>Excluir Lançamento?</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2">Esta operação removerá o lançamento e ajustará o saldo da conta associada.</p>
                <div id="deleteResumoFin" class="p-2 rounded bg-light border small fw-semibold text-dark"></div>
            </div>
            <div class="modal-footer border-0">
                <form id="deleteForm" action="formExcluir.php" method="POST">
                    <input type="hidden" name="id" id="productIdToDelete">
                    <input type="hidden" name="funcao" value="ExcluirFinanceiro">
                    <input type="hidden" name="tabela" value="financeiro">
                    <input type="hidden" name="page" value="ListarFinanceiro">
                    <input type="hidden" name="tipo" id="tipoLancamento">
                    <input type="hidden" name="conta" id="contaLancamento">
                    <input type="hidden" name="valor" id="valorLancamento">
                    <button type="submit" class="btn btn-danger btn-round btn-sm px-3">Sim, Excluir</button>
                </form>
                <button type="button" class="btn btn-light btn-round btn-sm px-3" data-bs-dismiss="modal">Cancelar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal de Edição -->
<div class="modal fade" id="editRowModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="fas fa-edit text-primary me-2"></i>Editar Lançamento Financeiro
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <form action="editarFinanceiro.php" method="POST">
                <input type="hidden" name="id" id="edit_id">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="edit_nome" class="form-label small fw-semibold text-muted mb-1">Descrição / Nome</label>
                            <input id="edit_nome" name="nome" type="text" class="form-control" placeholder="Descrição..." required />
                        </div>
                        <div class="col-md-6">
                            <label for="edit_tipo" class="form-label small fw-semibold text-muted mb-1">Tipo</label>
                            <select class="form-select" id="edit_tipo" name="tipo" required>
                                <option value="1">Entrada</option>
                                <option value="2">Saída</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="edit_categoria_id" class="form-label small fw-semibold text-muted mb-1">Categoria</label>
                            <select class="form-select" id="edit_categoria_id" name="categoria_id">
                                <option value="">Sem categoria</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="edit_valor" class="form-label small fw-semibold text-muted mb-1">Valor (R$)</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light fw-bold text-muted">R$</span>
                                <input id="edit_valor" type="number" step="0.01" class="form-control fw-bold" name="valor" placeholder="0,00" required />
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label for="edit_conta" class="form-label small fw-semibold text-muted mb-1">Conta</label>
                            <select class="form-select" id="edit_conta" name="conta" required>
                                <?php foreach ($contasLista as $ce): ?>
                                    <option value="<?= (int)$ce['id'] ?>"><?= htmlspecialchars($ce['nome']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="edit_vencimento" class="form-label small fw-semibold text-muted mb-1">Data Vencimento</label>
                            <input id="edit_vencimento" type="date" class="form-control" name="data_vencimento" required />
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light btn-round px-3" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary btn-round px-4 fw-semibold">
                        <i class="fas fa-check me-1"></i> Salvar Alterações
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal de Cadastro -->
<div class="modal fade" id="addRowModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="fas fa-plus-circle text-primary me-2"></i>Novo Lançamento Financeiro
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <form action="cadastrarFinanceiro.php" method="POST" enctype="multipart/form-data">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="nome" class="form-label small fw-semibold text-muted mb-1">Descrição / Nome</label>
                            <input id="nome" name="nome" type="text" class="form-control" placeholder="Ex: Pagamento fornecedor, Venda de balcão..." required />
                        </div>
                        <div class="col-md-6">
                            <label for="tipo" class="form-label small fw-semibold text-muted mb-1">Tipo</label>
                            <select class="form-select" id="tipo" name="tipo" required>
                                <option value="">Selecione</option>
                                <option value="1">Entrada</option>
                                <option value="2">Saída</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="categoria_id" class="form-label small fw-semibold text-muted mb-1">Categoria</label>
                            <select class="form-select" id="categoria_id" name="categoria_id">
                                <option value="">Selecione o tipo primeiro</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="valor" class="form-label small fw-semibold text-muted mb-1">Valor (R$)</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light fw-bold text-muted">R$</span>
                                <input id="valor" type="number" step="0.01" class="form-control fw-bold" name="valor" placeholder="0,00" required />
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label for="conta" class="form-label small fw-semibold text-muted mb-1">Conta</label>
                            <select class="form-select" id="conta" name="conta" required>
                                <option value="">Selecione</option>
                                <?php foreach ($contasLista as $contaObj): ?>
                                    <option value="<?= (int)$contaObj['id'] ?>">
                                        <?= htmlspecialchars($contaObj['nome']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="data_vencimento" class="form-label small fw-semibold text-muted mb-1">Data Vencimento</label>
                            <input id="data_vencimento" type="date" class="form-control" name="data_vencimento" value="<?= date('Y-m-d') ?>" required />
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light btn-round px-3" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary btn-round px-4 fw-semibold">
                        <i class="fas fa-check me-1"></i> Salvar Lançamento
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
    .fin-quick-pills {
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem;
    }

    .fin-cat-list {
        display: flex;
        flex-direction: column;
        gap: 0.85rem;
    }
    .fin-cat-dot {
        width: 10px;
        height: 10px;
        border-radius: 50%;
        flex-shrink: 0;
    }
    .fin-cat-name {
        font-size: 0.84rem;
        font-weight: 600;
        color: #1e293b;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .fin-cat-pct {
        font-size: 0.72rem;
        font-weight: 700;
        color: #475569;
        background: #f1f5f9;
        padding: 2px 7px;
        border-radius: 999px;
        min-width: 44px;
        text-align: center;
        font-variant-numeric: tabular-nums;
    }
    .fin-cat-bar-track {
        height: 6px;
        border-radius: 999px;
        background: #eef2f7;
        overflow: hidden;
    }
    .fin-cat-bar-fill {
        height: 100%;
        border-radius: 999px;
        transition: width 0.4s ease;
    }

    .fin-table thead th {
        font-size: 0.72rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #64748b;
        background: #f8fafc;
        border-bottom: 1px solid #e6ecf5;
        padding: 0.8rem 0.9rem;
    }
    .fin-table tbody td {
        padding: 0.85rem 0.9rem;
        border-bottom: 1px solid #f1f5f9;
    }
    .fin-id-chip {
        display: inline-block;
        font-size: 0.78rem;
        font-weight: 700;
        color: #334155;
        background: #f1f5f9;
        padding: 3px 8px;
        border-radius: 999px;
    }
    .fin-cat-badge {
        display: inline-flex;
        align-items: center;
        padding: 2px 8px;
        border-radius: 999px;
        background: rgba(124, 58, 237, 0.1);
        color: #6d28d9;
        font-size: 0.72rem;
        font-weight: 600;
    }
    .fin-action-btn {
        width: 32px;
        height: 32px;
        padding: 0;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    /* Mobile Cards */
    .fin-mobile-list {
        display: flex;
        flex-direction: column;
        gap: 0.8rem;
        background: #f8fafc;
    }
    .fin-mobile-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 0.9rem;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
        display: flex;
        flex-direction: column;
        gap: 0.6rem;
    }
    .fin-mobile-desc {
        font-size: 0.92rem;
        font-weight: 700;
        color: #0f172a;
        line-height: 1.3;
        word-break: break-word;
    }
    .fin-mobile-meta {
        background: #f8fafc;
        border-radius: 10px;
        padding: 0.55rem 0.7rem;
    }
    .fin-mobile-val {
        font-size: 1.08rem;
        font-weight: 800;
        white-space: nowrap;
        font-variant-numeric: tabular-nums;
    }

    @media (max-width: 767.98px) {
        .fin-header-actions {
            width: 100%;
            justify-content: space-between;
        }
        .fin-header-actions .btn {
            flex-grow: 1;
        }
    }
</style>

<script>
const categoriasEntrada = <?= json_encode(array_map(fn($c) => ['id' => $c['id'], 'nome' => $c['nome']], $categoriasEntrada), JSON_UNESCAPED_UNICODE) ?>;
const categoriasSaida   = <?= json_encode(array_map(fn($c) => ['id' => $c['id'], 'nome' => $c['nome']], $categoriasSaida), JSON_UNESCAPED_UNICODE) ?>;

document.addEventListener('DOMContentLoaded', function () {
    // --- Modal de exclusão ---
    const deleteButtons = document.querySelectorAll('.open-delete-modal');
    const productIdInput = document.getElementById('productIdToDelete');
    const tipoLancamentoInput = document.getElementById('tipoLancamento');
    const contaLancamentoInput = document.getElementById('contaLancamento');
    const valorLancamentoInput = document.getElementById('valorLancamento');
    const resumoDeleteEl = document.getElementById('deleteResumoFin');

    deleteButtons.forEach(button => {
        button.addEventListener('click', function () {
            const id = this.getAttribute('data-id');
            const val = this.getAttribute('data-valor');
            const desc = this.getAttribute('data-descricao') || '';

            productIdInput.value = id;
            tipoLancamentoInput.value = this.getAttribute('data-tipo');
            contaLancamentoInput.value = this.getAttribute('data-conta');
            valorLancamentoInput.value = val;

            if (resumoDeleteEl) {
                const valFmt = Number(val || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
                resumoDeleteEl.textContent = `#${id}: ${desc} (${valFmt})`;
            }
        });
    });

    // --- Modal de edição ---
    const editButtons = document.querySelectorAll('.open-edit-modal');
    editButtons.forEach(btn => {
        btn.addEventListener('click', function () {
            document.getElementById('edit_id').value         = this.dataset.id;
            document.getElementById('edit_nome').value       = this.dataset.nome;
            document.getElementById('edit_valor').value      = this.dataset.valor;
            document.getElementById('edit_vencimento').value = this.dataset.vencimento;

            const editTipo = document.getElementById('edit_tipo');
            editTipo.value = this.dataset.tipo;

            const editConta = document.getElementById('edit_conta');
            editConta.value = this.dataset.conta;

            atualizarCategoriasEdit(editTipo.value, this.dataset.categoria);
        });
    });

    const editTipoSelect = document.getElementById('edit_tipo');
    if (editTipoSelect) {
        editTipoSelect.addEventListener('change', function () {
            atualizarCategoriasEdit(this.value, '');
        });
    }

    function atualizarCategoriasEdit(tipo, selectedId) {
        const sel = document.getElementById('edit_categoria_id');
        if (!sel) return;
        sel.innerHTML = '<option value="">Sem categoria</option>';
        const lista = tipo === '1' ? categoriasEntrada : (tipo === '2' ? categoriasSaida : []);
        lista.forEach(cat => {
            const opt = document.createElement('option');
            opt.value = cat.id;
            opt.textContent = cat.nome;
            if (String(cat.id) === String(selectedId)) opt.selected = true;
            sel.appendChild(opt);
        });
    }

    // --- Seleção dinâmica de categoria por tipo (Cadastro) ---
    const tipoSelect = document.getElementById('tipo');
    const categoriaSelect = document.getElementById('categoria_id');

    function atualizarCategorias() {
        const tipo = tipoSelect ? tipoSelect.value : '';
        if (!categoriaSelect) return;
        categoriaSelect.innerHTML = '<option value="">Selecione a categoria</option>';
        const lista = tipo === '1' ? categoriasEntrada : (tipo === '2' ? categoriasSaida : []);

        lista.forEach(cat => {
            const opt = document.createElement('option');
            opt.value = cat.id;
            opt.textContent = cat.nome;
            categoriaSelect.appendChild(opt);
        });

        categoriaSelect.disabled = lista.length === 0;
        if (lista.length === 0) {
            categoriaSelect.innerHTML = '<option value="">Selecione o tipo primeiro</option>';
        }
    }

    if (tipoSelect) tipoSelect.addEventListener('change', atualizarCategorias);
    atualizarCategorias();

    // --- Gráfico de Rosca (Categorias) ---
    <?php if (!empty($dadosPorCategoria)): ?>
    const ctx = document.getElementById('chartSaidasCategoria');
    if (ctx && window.Chart) {
        const valores = <?= $chartValues ?>;
        const total = valores.reduce((acc, v) => acc + Number(v || 0), 0);
        const coresChart = <?= json_encode(array_slice($coresPaleta, 0, count($dadosPorCategoria))) ?>;

        const centerTextPlugin = {
            id: 'finCenterText',
            afterDraw(chart) {
                const meta = chart.getDatasetMeta(0);
                if (!meta || !meta.data || !meta.data.length) return;
                const { x, y } = meta.data[0];
                const c = chart.ctx;
                c.save();
                c.textAlign = 'center';
                c.textBaseline = 'middle';

                c.font = '700 15px "Public Sans", sans-serif';
                c.fillStyle = '#0f172a';
                c.fillText('R$ ' + total.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }), x, y - 7);

                c.font = '500 11px "Public Sans", sans-serif';
                c.fillStyle = '#64748b';
                c.fillText('<?= $tipoGrafico === '1' ? 'entradas' : 'saídas' ?>', x, y + 12);
                c.restore();
            }
        };

        new Chart(ctx, {
            type: 'doughnut',
            plugins: [centerTextPlugin],
            data: {
                labels: <?= $chartLabels ?>,
                datasets: [{
                    data: valores,
                    backgroundColor: coresChart,
                    borderWidth: 3,
                    borderColor: '#ffffff',
                    hoverOffset: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '68%',
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: 'rgba(15, 23, 42, 0.94)',
                        titleColor: '#f8fafc',
                        bodyColor: '#e2e8f0',
                        padding: 12,
                        cornerRadius: 10,
                        callbacks: {
                            label: function (context) {
                                const val = Number(context.parsed || 0);
                                const pct = total > 0 ? ((val / total) * 100).toFixed(1) : '0.0';
                                return ` ${context.label}: R$ ${val.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} (${pct}%)`;
                            }
                        }
                    }
                }
            }
        });
    }
    <?php endif; ?>
});
</script>
