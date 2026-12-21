<?php
include("config.php");
include("funcoes.php");
require_once 'auth.php';
verificarSessao();

// Validação de parâmetros GET
$dia = isset($_GET['dia']) && is_numeric($_GET['dia']) && (int)$_GET['dia'] >= 1 && (int)$_GET['dia'] <= 31 ? (int)$_GET['dia'] : null;
$mes = isset($_GET['mes']) && is_numeric($_GET['mes']) && (int)$_GET['mes'] >= 1 && (int)$_GET['mes'] <= 12 ? (int)$_GET['mes'] : null;
$ano = isset($_GET['ano']) && is_numeric($_GET['ano']) ? (int)$_GET['ano'] : null;

$tabela = 'vendas';
$limite = 10;
$totalQuery = (int)(contarNumeroPorVendas($dia, $mes, $ano) ?? 0);
$totalPaginas = max(1, (int)ceil($totalQuery / $limite));
$pagina = max(1, min($totalPaginas, (int)($_GET['pagina'] ?? 1)));
$offset = ($pagina - 1) * $limite;

$vendas = buscarTabelaVendas($tabela, '', '', $limite, $offset, 'DESC', $dia, $mes, $ano);
$registroInicio = $totalQuery > 0 ? ($offset + 1) : 0;
$registroFim = min($offset + $limite, $totalQuery);

$resumoPeriodo = $totalQuery;
$totalVendasPeriodo = (float)(buscarTotalVendasnoPeriodo($dia, $mes, $ano) ?? 0);
$ticketMedioPeriodo = $resumoPeriodo > 0 ? ($totalVendasPeriodo / $resumoPeriodo) : 0;

$mostrarTotalMes = ($user['isAdmin'] == true || temPermissao('gerenciar_sistema'));
$totalVendasMes = $mostrarTotalMes ? (float)(buscarTotalVendasnoMes($mes, $ano) ?? 0) : 0;

$resumoPagamentos = buscarResumoPagamentosVendas($dia, $mes, $ano) ?: [];
$somaPagamentos = 0.0;
foreach ($resumoPagamentos as $pg) {
    $somaPagamentos += (float)($pg['total_valor'] ?? 0);
}

$meses = [
    1 => 'Janeiro', 2 => 'Fevereiro', 3 => 'Março', 4 => 'Abril',
    5 => 'Maio', 6 => 'Junho', 7 => 'Julho', 8 => 'Agosto',
    9 => 'Setembro', 10 => 'Outubro', 11 => 'Novembro', 12 => 'Dezembro'
];

// Rótulo amigável do período filtrado
if ($dia && $mes && $ano) {
    $periodoLabel = str_pad($dia, 2, '0', STR_PAD_LEFT) . ' de ' . $meses[$mes] . ' de ' . $ano;
    $escopoTexto = 'do Dia';
} elseif ($mes && $ano) {
    $periodoLabel = $meses[$mes] . ' de ' . $ano;
    $escopoTexto = 'do Mês';
} elseif ($ano) {
    $periodoLabel = 'Ano de ' . $ano;
    $escopoTexto = 'do Ano';
} else {
    $periodoLabel = 'Todo o Histórico';
    $escopoTexto = 'do Período';
}

// Atalhos rápidos (Hoje, Ontem, Mês Atual)
$hojeD = (int)date('d');
$hojeM = (int)date('m');
$hojeY = (int)date('Y');
$ontemTs = strtotime('-1 day');
$ontemD = (int)date('d', $ontemTs);
$ontemM = (int)date('m', $ontemTs);
$ontemY = (int)date('Y', $ontemTs);

$isHoje = ($dia === $hojeD && $mes === $hojeM && $ano === $hojeY);
$isOntem = ($dia === $ontemD && $mes === $ontemM && $ano === $ontemY);
$isMesAtual = ($dia === null && $mes === $hojeM && $ano === $hojeY);

$colKpiClass = $mostrarTotalMes ? 'col-sm-6 col-xl-3' : 'col-sm-6 col-lg-4';
$anoMin = min(2024, $hojeY - 1);
$anoMax = max(2030, $hojeY + 1);
$pdfUrl = 'gerar_pdf_vendas.php?dia=' . ($dia ?? '') . '&mes=' . ($mes ?? '') . '&ano=' . ($ano ?? '');
?>

<div class="exec-dashboard vendas-page">
    <!-- Cabeçalho Executivo -->
    <div class="exec-header">
        <div>
            <h2 class="exec-header-title">Relatório de Vendas</h2>
            <p class="exec-header-subtitle">Acompanhe faturamento, formas de pagamento e histórico detalhado de pedidos</p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2 vendas-header-actions">
            <div class="exec-period-pill">
                <i class="fas fa-calendar-alt"></i>
                <span><?= htmlspecialchars($periodoLabel) ?></span>
            </div>
            <a href="<?= htmlspecialchars($pdfUrl) ?>" class="btn btn-primary btn-round btn-sm px-3 fw-semibold" target="_blank">
                <i class="fas fa-file-pdf me-1"></i> Exportar PDF
            </a>
        </div>
    </div>

    <!-- Resumo do Período (KPIs Executivos) -->
    <div class="dash-section-label">Resumo <?= htmlspecialchars($escopoTexto) ?></div>
    <div class="row g-3 mb-2">
        <!-- Faturamento do Período (Card Hero) -->
        <div class="<?= $colKpiClass ?>">
            <div class="card kpi-card kpi-card--hero">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Faturamento <?= htmlspecialchars($escopoTexto) ?></span>
                        <span class="kpi-icon-badge"><i class="fas fa-dollar-sign"></i></span>
                    </div>
                    <div class="kpi-value">R$ <?= number_format($totalVendasPeriodo, 2, ',', '.') ?></div>
                    <p class="kpi-meta">
                        <span>Total líquido no período filtrado</span>
                    </p>
                </div>
            </div>
        </div>

        <!-- Quantidade de Vendas -->
        <div class="<?= $colKpiClass ?>">
            <div class="card kpi-card kpi-card--accent-blue">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Vendas <?= htmlspecialchars($escopoTexto) ?></span>
                        <span class="kpi-icon-badge kpi-icon--blue"><i class="fas fa-shopping-bag"></i></span>
                    </div>
                    <div class="kpi-value"><?= number_format($resumoPeriodo, 0, ',', '.') ?></div>
                    <p class="kpi-meta">
                        <span><?= $resumoPeriodo === 1 ? 'pedido registrado' : 'pedidos registrados' ?></span>
                    </p>
                </div>
            </div>
        </div>

        <!-- Ticket Médio -->
        <div class="<?= $colKpiClass ?>">
            <div class="card kpi-card kpi-card--accent-amber">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">
                            Ticket Médio
                            <i class="fas fa-info-circle kpi-hint" title="Faturamento do Período ÷ Quantidade de Vendas"></i>
                        </span>
                        <span class="kpi-icon-badge kpi-icon--amber"><i class="fas fa-receipt"></i></span>
                    </div>
                    <div class="kpi-value">R$ <?= number_format($ticketMedioPeriodo, 2, ',', '.') ?></div>
                    <p class="kpi-meta"><span>Valor médio por venda</span></p>
                </div>
            </div>
        </div>

        <!-- Total do Mês (Admin) -->
        <?php if ($mostrarTotalMes): ?>
        <div class="<?= $colKpiClass ?>">
            <div class="card kpi-card kpi-card--accent-green">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Acumulado do Mês</span>
                        <span class="kpi-icon-badge kpi-icon--green"><i class="fas fa-chart-line"></i></span>
                    </div>
                    <div class="kpi-value text-success">R$ <?= number_format($totalVendasMes, 2, ',', '.') ?></div>
                    <p class="kpi-meta">
                        <span><?= $mes ? htmlspecialchars($meses[$mes]) : 'Mês atual' ?> <?= $ano ?: $hojeY ?></span>
                    </p>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Resumo por Forma de Pagamento -->
    <?php if (!empty($resumoPagamentos)): ?>
    <div class="dash-section-label">Distribuição por Pagamento</div>
    <div class="row g-3 mb-2">
        <?php foreach ($resumoPagamentos as $pagamento):
            $nomePg = (string)($pagamento['tipo_pagamento'] ?? 'Outros');
            $valorPg = (float)($pagamento['total_valor'] ?? 0);
            $qtdPg = (int)($pagamento['qtd_vendas'] ?? 0);
            $pctPg = $somaPagamentos > 0 ? (($valorPg / $somaPagamentos) * 100) : 0;

            $nomeLower = mb_strtolower($nomePg);
            if (strpos($nomeLower, 'pix') !== false) {
                $pgIcon = 'fas fa-qrcode';
                $pgColorClass = 'kpi-icon--cyan';
            } elseif (strpos($nomeLower, 'dinheiro') !== false || strpos($nomeLower, 'espécie') !== false) {
                $pgIcon = 'fas fa-money-bill-wave';
                $pgColorClass = 'kpi-icon--green';
            } elseif (strpos($nomeLower, 'crédito') !== false || strpos($nomeLower, 'credito') !== false) {
                $pgIcon = 'fas fa-credit-card';
                $pgColorClass = 'kpi-icon--purple';
            } elseif (strpos($nomeLower, 'débito') !== false || strpos($nomeLower, 'debito') !== false) {
                $pgIcon = 'far fa-credit-card';
                $pgColorClass = 'kpi-icon--blue';
            } else {
                $pgIcon = 'fas fa-wallet';
                $pgColorClass = 'kpi-icon--amber';
            }
        ?>
            <div class="col-6 col-lg-3">
                <div class="card vendas-pg-card h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                            <span class="vendas-pg-name"><?= htmlspecialchars($nomePg) ?></span>
                            <span class="vendas-pg-icon <?= $pgColorClass ?>"><i class="<?= $pgIcon ?>"></i></span>
                        </div>
                        <div class="vendas-pg-val">R$ <?= number_format($valorPg, 2, ',', '.') ?></div>
                        <div class="vendas-pg-bar-track my-2">
                            <div class="vendas-pg-bar-fill" style="width: <?= min(100, round($pctPg, 1)) ?>%;"></div>
                        </div>
                        <div class="d-flex align-items-center justify-content-between small text-muted">
                            <span><?= $qtdPg ?> <?= $qtdPg === 1 ? 'venda' : 'vendas' ?></span>
                            <strong style="color:#334155;"><?= number_format($pctPg, 1, ',', '.') ?>%</strong>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Filtros de Período -->
    <div class="dash-section-label">Filtros & Histórico</div>
    <div class="card chart-card mb-3">
        <div class="card-header">
            <div class="chart-title-group">
                <span class="chart-title-icon kpi-icon--blue"><i class="fas fa-filter"></i></span>
                <div>
                    <h5 class="chart-title-text">Filtrar Período</h5>
                    <p class="chart-subtitle-text">Escolha um atalho rápido ou selecione dia, mês e ano</p>
                </div>
            </div>
            <div class="vendas-quick-pills">
                <a href="index.php?page=ListarVendas&dia=<?= $hojeD ?>&mes=<?= $hojeM ?>&ano=<?= $hojeY ?>"
                   class="cashflow-year-pill <?= $isHoje ? 'is-active' : '' ?>" style="text-decoration:none;">
                    Hoje
                </a>
                <a href="index.php?page=ListarVendas&dia=<?= $ontemD ?>&mes=<?= $ontemM ?>&ano=<?= $ontemY ?>"
                   class="cashflow-year-pill <?= $isOntem ? 'is-active' : '' ?>" style="text-decoration:none;">
                    Ontem
                </a>
                <a href="index.php?page=ListarVendas&dia=&mes=<?= $hojeM ?>&ano=<?= $hojeY ?>"
                   class="cashflow-year-pill <?= $isMesAtual ? 'is-active' : '' ?>" style="text-decoration:none;">
                    Mês Atual
                </a>
            </div>
        </div>
        <div class="card-body">
            <form action="index.php" method="GET" class="row g-2 align-items-end">
                <input type="hidden" name="page" value="ListarVendas">
                <input type="hidden" name="pagina" value="1">
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold text-muted mb-1">Dia</label>
                    <select name="dia" class="form-select">
                        <option value="">Todos os dias</option>
                        <?php for ($i = 1; $i <= 31; $i++): ?>
                            <option value="<?= $i ?>" <?= ($i === $dia) ? 'selected' : '' ?>><?= str_pad($i, 2, '0', STR_PAD_LEFT) ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold text-muted mb-1">Mês</label>
                    <select name="mes" class="form-select">
                        <option value="">Todos os meses</option>
                        <?php foreach ($meses as $num => $nome): ?>
                            <option value="<?= $num ?>" <?= ($num === $mes) ? 'selected' : '' ?>><?= $nome ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold text-muted mb-1">Ano</label>
                    <select name="ano" class="form-select">
                        <?php for ($i = $anoMin; $i <= $anoMax; $i++): ?>
                            <option value="<?= $i ?>" <?= ($i === $ano || ($ano === null && $i === $hojeY)) ? 'selected' : '' ?>><?= $i ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <button type="submit" class="btn btn-primary w-100 fw-semibold">
                        <i class="fas fa-search me-1"></i> Filtrar
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Lista de Vendas Realizadas -->
    <div class="card chart-card">
        <div class="card-header">
            <div class="chart-title-group">
                <span class="chart-title-icon kpi-icon--green"><i class="fas fa-list-ul"></i></span>
                <div>
                    <h5 class="chart-title-text">Vendas Realizadas</h5>
                    <p class="chart-subtitle-text">
                        <?= $totalQuery ?> <?= $totalQuery === 1 ? 'registro encontrado' : 'registros encontrados' ?> em <?= htmlspecialchars($periodoLabel) ?>
                    </p>
                </div>
            </div>
        </div>

        <div class="card-body p-0">
            <!-- Visualização Mobile (Cards) -->
            <div class="d-md-none p-3 vendas-mobile-list">
                <?php if ($vendas): ?>
                    <?php foreach ($vendas as $retorno):
                        $descontoVenda = (float)($retorno['desconto'] ?? 0);
                        $totalLiquidoVenda = (float)$retorno['total'] * (1 - ($descontoVenda / 100));
                        $estornado = ($retorno['estornado'] === true || $retorno['estornado'] === 't' || $retorno['estornado'] === 1 || $retorno['estornado'] === '1');
                        $tipoAtend = strtolower((string)($retorno['tipo_atendimento'] ?? 'presencial'));
                    ?>
                        <div class="vendas-mobile-card <?= $estornado ? 'is-estornada' : '' ?>">
                            <div class="d-flex align-items-center justify-content-between gap-2">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="vendas-id-chip">#<?= (int)$retorno['id'] ?></span>
                                    <span class="small text-muted">
                                        <i class="far fa-clock me-1"></i><?= date('d/m/Y H:i', strtotime($retorno['data_venda'])) ?>
                                    </span>
                                </div>
                                <?php if ($estornado): ?>
                                    <span class="kpi-pill kpi-pill--danger">Estornada</span>
                                <?php else: ?>
                                    <span class="kpi-pill kpi-pill--success">Concluída</span>
                                <?php endif; ?>
                            </div>

                            <div class="d-flex align-items-center justify-content-between gap-2 my-1">
                                <div>
                                    <div class="vendas-mobile-total <?= $estornado ? 'text-muted text-decoration-line-through' : 'text-success' ?>">
                                        R$ <?= number_format($totalLiquidoVenda, 2, ',', '.') ?>
                                    </div>
                                    <?php if ($descontoVenda > 0): ?>
                                        <span class="small text-warning fw-semibold">Desconto de <?= number_format($descontoVenda, 1, ',', '.') ?>%</span>
                                    <?php endif; ?>
                                </div>
                                <?php if ($tipoAtend === 'online'): ?>
                                    <span class="kpi-pill kpi-pill--success"><i class="fas fa-wifi"></i> Online</span>
                                <?php else: ?>
                                    <span class="kpi-pill kpi-pill--info"><i class="fas fa-store"></i> Presencial</span>
                                <?php endif; ?>
                            </div>

                            <div class="vendas-mobile-meta">
                                <div><i class="fas fa-credit-card me-1 text-muted"></i> <?= htmlspecialchars($retorno['tipos_pagamento']) ?></div>
                                <div><i class="fas fa-user me-1 text-muted"></i> <?= htmlspecialchars($retorno['usuariovendedor']) ?></div>
                            </div>

                            <div class="vendas-mobile-actions">
                                <button type="button" class="btn btn-outline-primary btn-sm flex-grow-1 fw-semibold" onclick="imprimir(<?= (int)$retorno['id'] ?>)">
                                    <i class="fa fa-print me-1"></i> Imprimir
                                </button>
                                <?php if ($user['isAdmin'] == true && !$estornado): ?>
                                    <button type="button" class="btn btn-outline-danger btn-sm flex-grow-1 fw-semibold open-delete-modal"
                                            data-id="<?= (int)$retorno['id'] ?>"
                                            data-bs-toggle="modal"
                                            data-bs-target="#confirmDeleteModal">
                                        <i class="fa fa-retweet me-1"></i> Estornar
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="text-center py-5 text-muted">
                        <i class="fas fa-receipt fa-2x mb-2 opacity-50 d-block"></i>
                        Nenhuma venda encontrada para este período.
                    </div>
                <?php endif; ?>
            </div>

            <!-- Visualização Desktop / Tablet (Tabela) -->
            <div class="table-responsive d-none d-md-block">
                <table class="table table-hover align-middle mb-0 vendas-table">
                    <thead>
                        <tr>
                            <th style="width: 85px">ID</th>
                            <th class="text-start">Total Líquido</th>
                            <th class="text-start">Pagamento</th>
                            <th class="text-start">Vendedor</th>
                            <th class="text-center">Atendimento</th>
                            <th class="text-center">Data / Hora</th>
                            <th class="text-center">Status</th>
                            <th class="text-center" style="width: 110px">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($vendas): ?>
                            <?php foreach ($vendas as $retorno):
                                $descontoVenda = (float)($retorno['desconto'] ?? 0);
                                $totalLiquidoVenda = (float)$retorno['total'] * (1 - ($descontoVenda / 100));
                                $estornado = ($retorno['estornado'] === true || $retorno['estornado'] === 't' || $retorno['estornado'] === 1 || $retorno['estornado'] === '1');
                                $tipoAtend = strtolower((string)($retorno['tipo_atendimento'] ?? 'presencial'));
                                $vendedorNome = (string)($retorno['usuariovendedor'] ?? 'Usuário');
                            ?>
                                <tr class="<?= $estornado ? 'vendas-row-estornada' : '' ?>">
                                    <td><span class="vendas-id-chip">#<?= (int)$retorno['id'] ?></span></td>
                                    <td class="text-start">
                                        <div class="fw-bold <?= $estornado ? 'text-muted text-decoration-line-through' : 'text-success' ?>" style="font-variant-numeric: tabular-nums;">
                                            R$ <?= number_format($totalLiquidoVenda, 2, ',', '.') ?>
                                        </div>
                                        <?php if ($descontoVenda > 0): ?>
                                            <span class="small text-warning fw-semibold">-<?= number_format($descontoVenda, 1, ',', '.') ?>% desc.</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-start small fw-medium text-dark"><?= htmlspecialchars($retorno['tipos_pagamento']) ?></td>
                                    <td class="text-start">
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="vendas-seller-dot"><?= htmlspecialchars(mb_strtoupper(mb_substr($vendedorNome, 0, 1))) ?></span>
                                            <span class="small fw-medium"><?= htmlspecialchars($vendedorNome) ?></span>
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($tipoAtend === 'online'): ?>
                                            <span class="kpi-pill kpi-pill--success"><i class="fas fa-wifi"></i> Online</span>
                                        <?php else: ?>
                                            <span class="kpi-pill kpi-pill--info"><i class="fas fa-store"></i> Presencial</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center small text-muted" style="font-variant-numeric: tabular-nums;">
                                        <?= date('d/m/Y H:i', strtotime($retorno['data_venda'])) ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($estornado): ?>
                                            <span class="kpi-pill kpi-pill--danger">Estornada</span>
                                        <?php else: ?>
                                            <span class="kpi-pill kpi-pill--success">Concluída</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <div class="d-inline-flex align-items-center gap-1">
                                            <button type="button" class="btn btn-sm btn-outline-primary vendas-action-btn" onclick="imprimir(<?= (int)$retorno['id'] ?>)" title="Imprimir comprovante">
                                                <i class="fa fa-print"></i>
                                            </button>
                                            <?php if ($user['isAdmin'] == true && !$estornado): ?>
                                                <button type="button" class="btn btn-sm btn-outline-danger vendas-action-btn open-delete-modal"
                                                        data-id="<?= (int)$retorno['id'] ?>"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#confirmDeleteModal"
                                                        title="Estornar venda">
                                                    <i class="fa fa-retweet"></i>
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" class="text-center py-5 text-muted">
                                    <i class="fas fa-receipt fa-2x mb-2 opacity-50 d-block"></i>
                                    Nenhuma venda encontrada para este período.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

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
                $qsPeriodo = '&dia=' . ($dia ?? '') . '&mes=' . ($mes ?? '') . '&ano=' . ($ano ?? '');
            ?>
            <div class="card-footer d-flex flex-column flex-md-row align-items-center justify-content-between gap-2">
                <div class="text-muted small text-center text-md-start">
                    Mostrando <strong><?= $registroInicio ?>–<?= $registroFim ?></strong> de <strong><?= $totalQuery ?></strong> vendas
                    <span class="ms-1">(Página <?= $pagina ?> de <?= $totalPaginas ?>)</span>
                </div>
                <nav aria-label="Paginação de vendas">
                    <ul class="pagination pg-primary mb-0 flex-wrap justify-content-center justify-content-md-end">
                        <li class="page-item <?= ($pagina <= 1) ? 'disabled' : '' ?>">
                            <a class="page-link" href="index.php?page=ListarVendas&pagina=<?= max(1, $pagina - 1) . $qsPeriodo ?>" aria-label="Anterior">
                                <span aria-hidden="true">&lsaquo;</span>
                            </a>
                        </li>
                        <li class="page-item <?= ($pagina === 1) ? 'active' : '' ?>">
                            <a class="page-link" href="index.php?page=ListarVendas&pagina=1<?= $qsPeriodo ?>">1</a>
                        </li>
                        <?php if ($inicioPag > 2): ?>
                            <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                        <?php endif; ?>
                        <?php for ($i = $inicioPag; $i <= $fimPag; $i++): ?>
                            <li class="page-item <?= ($pagina === $i) ? 'active' : '' ?>">
                                <a class="page-link" href="index.php?page=ListarVendas&pagina=<?= $i . $qsPeriodo ?>"><?= $i ?></a>
                            </li>
                        <?php endfor; ?>
                        <?php if ($fimPag < $totalPaginas - 1): ?>
                            <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                        <?php endif; ?>
                        <li class="page-item <?= ($pagina === $totalPaginas) ? 'active' : '' ?>">
                            <a class="page-link" href="index.php?page=ListarVendas&pagina=<?= $totalPaginas . $qsPeriodo ?>"><?= $totalPaginas ?></a>
                        </li>
                        <li class="page-item <?= ($pagina >= $totalPaginas) ? 'disabled' : '' ?>">
                            <a class="page-link" href="index.php?page=ListarVendas&pagina=<?= min($totalPaginas, $pagina + 1) . $qsPeriodo ?>" aria-label="Próxima">
                                <span aria-hidden="true">&rsaquo;</span>
                            </a>
                        </li>
                    </ul>
                </nav>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal de Confirmação de Estorno -->
<div class="modal fade" id="confirmDeleteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title text-danger fw-bold"><i class="fas fa-exclamation-triangle me-2"></i>Estornar Venda?</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <p class="mb-0 small text-muted">Tem certeza de que deseja estornar esta venda? O estoque será devolvido e o financeiro ajustado.</p>
            </div>
            <div class="modal-footer border-0">
                <form id="deleteForm" action="formExcluir.php" method="POST">
                    <input type="hidden" name="tabela" value="vendas">
                    <input type="hidden" name="funcao" value="EstornarVenda">
                    <input type="hidden" name="page" value="ListarVendas">
                    <input type="hidden" name="id" id="productIdToDelete">
                    <button type="submit" class="btn btn-danger btn-round btn-sm px-3">Sim, Estornar</button>
                </form>
                <button type="button" class="btn btn-light btn-round btn-sm px-3" data-bs-dismiss="modal">Cancelar</button>
            </div>
        </div>
    </div>
</div>

<style>
    .vendas-pg-card {
        border-radius: 12px;
        border: 1px solid #e6ecf5;
    }
    .vendas-pg-card .card-body {
        padding: 0.95rem 1rem;
    }
    .vendas-pg-name {
        font-size: 0.78rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #475569;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .vendas-pg-icon {
        width: 32px;
        height: 32px;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.85rem;
        flex-shrink: 0;
    }
    .vendas-pg-val {
        font-size: 1.2rem;
        font-weight: 700;
        color: #0f172a;
        font-variant-numeric: tabular-nums;
    }
    .vendas-pg-bar-track {
        height: 6px;
        border-radius: 999px;
        background: #eef2f7;
        overflow: hidden;
    }
    .vendas-pg-bar-fill {
        height: 100%;
        border-radius: 999px;
        background: linear-gradient(90deg, #2563eb 0%, #10b981 100%);
    }

    .vendas-quick-pills {
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem;
    }

    .vendas-table thead th {
        font-size: 0.72rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #64748b;
        background: #f8fafc;
        border-bottom: 1px solid #e6ecf5;
        padding: 0.8rem 0.9rem;
    }
    .vendas-table tbody td {
        padding: 0.85rem 0.9rem;
        border-bottom: 1px solid #f1f5f9;
    }
    .vendas-row-estornada {
        opacity: 0.65;
        background: #fcfcfd;
    }
    .vendas-id-chip {
        display: inline-block;
        font-size: 0.78rem;
        font-weight: 700;
        color: #334155;
        background: #f1f5f9;
        padding: 3px 8px;
        border-radius: 999px;
    }
    .vendas-seller-dot {
        width: 26px;
        height: 26px;
        border-radius: 999px;
        background: rgba(37, 99, 235, 0.1);
        color: #1d4ed8;
        font-size: 0.74rem;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .vendas-action-btn {
        width: 32px;
        height: 32px;
        padding: 0;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    /* Mobile Cards de Vendas */
    .vendas-mobile-list {
        display: flex;
        flex-direction: column;
        gap: 0.8rem;
        background: #f8fafc;
    }
    .vendas-mobile-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 0.9rem;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
        display: flex;
        flex-direction: column;
        gap: 0.55rem;
    }
    .vendas-mobile-card.is-estornada {
        opacity: 0.7;
    }
    .vendas-mobile-total {
        font-size: 1.2rem;
        font-weight: 800;
        font-variant-numeric: tabular-nums;
        line-height: 1.2;
    }
    .vendas-mobile-meta {
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem 1rem;
        font-size: 0.8rem;
        color: #475569;
        padding: 0.5rem 0.65rem;
        background: #f8fafc;
        border-radius: 9px;
    }
    .vendas-mobile-actions {
        display: flex;
        gap: 0.5rem;
        padding-top: 0.4rem;
        border-top: 1px solid #f1f5f9;
    }

    @media (max-width: 767.98px) {
        .vendas-header-actions {
            width: 100%;
            justify-content: space-between;
        }
    }
</style>

<script>
function imprimir(id) {
    if (!id || isNaN(id)) return;
    window.open(`imprimirVenda.php?id=${encodeURIComponent(id)}`, '_blank');
}

document.addEventListener('DOMContentLoaded', function () {
    const deleteButtons = document.querySelectorAll('.open-delete-modal');
    const productIdInput = document.getElementById('productIdToDelete');
    deleteButtons.forEach(button => {
        button.addEventListener('click', function () {
            productIdInput.value = this.getAttribute('data-id');
        });
    });
});
</script>
