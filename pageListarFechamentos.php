<?php
include("config.php");
include("funcoes.php");
require_once 'auth.php';
verificarSessao();

$limite = 10;
$totalFechamentos = (int)(contarFechamentos() ?? 0);
$totalPaginas = max(1, (int)ceil($totalFechamentos / $limite));
$pagina = max(1, min($totalPaginas, (int)($_GET['pagina'] ?? 1)));
$offset = ($pagina - 1) * $limite;

$fechamentos = buscarFechamentos($limite, $offset) ?: [];
$registroInicio = $totalFechamentos > 0 ? ($offset + 1) : 0;
$registroFim = min($offset + $limite, $totalFechamentos);

// Dados do dia atual (para status no cabeçalho e modal de Novo Fechamento)
$hojeYmd = date('Y-m-d');
$fechamento_existente = buscarFechamentoDoDia($hojeYmd);

$entradasnodia = buscarFinanceiroEntradasnodia($hojeYmd);
$total_Entrada = (float)(!empty($entradasnodia[0]['total']) ? $entradasnodia[0]['total'] : 0);
$estornosnodia = buscarFinanceiroEstornosnodia($hojeYmd);
$totalEstornos = (float)(!empty($estornosnodia[0]['total']) ? $estornosnodia[0]['total'] : 0);
$totalEntradaHoje = $total_Entrada - $totalEstornos;
$saidasnodia = buscarFinanceiroSaidasnodia($hojeYmd);
$totalSaidaHoje = (float)(!empty($saidasnodia[0]['total']) ? $saidasnodia[0]['total'] : 0);
$performanceHoje = $totalEntradaHoje - $totalSaidaHoje;

// Estatísticas dos fechamentos (último fechamento e quantidade no mês)
$ultimoFechamento = null;
$fechamentosNoMes = 0;
try {
    $stmtUlt = $pdo->query("SELECT id, dia_fechamento, saldo, entrada, saida, usuario FROM fechamentos ORDER BY dia_fechamento DESC, id DESC LIMIT 1");
    $ultimoFechamento = $stmtUlt ? ($stmtUlt->fetch(PDO::FETCH_ASSOC) ?: null) : null;

    $stmtMes = $pdo->prepare("SELECT COUNT(*) FROM fechamentos WHERE dia_fechamento >= :ini AND dia_fechamento < :fim");
    $stmtMes->execute([
        ':ini' => date('Y-m-01'),
        ':fim' => date('Y-m-01', strtotime('+1 month'))
    ]);
    $fechamentosNoMes = (int)$stmtMes->fetchColumn();
} catch (Throwable $e) {
    // Segue sem interromper a tela
}

$mesesPt = [
    1 => 'Janeiro', 2 => 'Fevereiro', 3 => 'Março', 4 => 'Abril',
    5 => 'Maio', 6 => 'Junho', 7 => 'Julho', 8 => 'Agosto',
    9 => 'Setembro', 10 => 'Outubro', 11 => 'Novembro', 12 => 'Dezembro'
];
$mesAtualLabel = ($mesesPt[(int)date('n')] ?? date('m')) . ' ' . date('Y');
?>

<div class="exec-dashboard fech-page">
    <!-- Cabeçalho Executivo -->
    <div class="exec-header">
        <div>
            <h2 class="exec-header-title">Fechamentos de Caixa</h2>
            <p class="exec-header-subtitle">Conferência diária de entradas, saídas e saldos acumulados nas contas</p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2 fech-header-actions">
            <?php if ($fechamento_existente): ?>
                <span class="kpi-pill kpi-pill--success px-3 py-2">
                    <i class="fas fa-check-circle"></i> Fechado hoje (<?= date('d/m') ?>)
                </span>
            <?php else: ?>
                <span class="kpi-pill kpi-pill--warning px-3 py-2">
                    <i class="fas fa-clock"></i> Fechamento de hoje pendente
                </span>
            <?php endif; ?>
            <button type="button" class="btn btn-primary btn-round btn-sm px-3 fw-semibold" data-bs-toggle="modal" data-bs-target="#addRowModal">
                <i class="fa fa-plus me-1"></i> Novo Fechamento
            </button>
        </div>
    </div>

    <!-- KPIs de Fechamento -->
    <div class="dash-section-label">Resumo de Caixa</div>
    <div class="row g-3 mb-2">
        <!-- Movimento do Dia Atual (Card Hero) -->
        <div class="col-sm-12 col-lg-4">
            <div class="card kpi-card kpi-card--hero">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Resultado de Hoje (<?= date('d/m') ?>)</span>
                        <span class="kpi-icon-badge"><i class="fas fa-cash-register"></i></span>
                    </div>
                    <div class="kpi-value">R$ <?= number_format($performanceHoje, 2, ',', '.') ?></div>
                    <p class="kpi-meta">
                        <span>Entradas: R$ <?= number_format($totalEntradaHoje, 2, ',', '.') ?></span>
                        <span>&bull;</span>
                        <span>Saídas: R$ <?= number_format($totalSaidaHoje, 2, ',', '.') ?></span>
                    </p>
                </div>
            </div>
        </div>

        <!-- Último Fechamento -->
        <div class="col-sm-6 col-lg-4">
            <div class="card kpi-card kpi-card--accent-blue">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Último Saldo Fechado</span>
                        <span class="kpi-icon-badge kpi-icon--blue"><i class="fas fa-wallet"></i></span>
                    </div>
                    <div class="kpi-value">
                        R$ <?= number_format((float)($ultimoFechamento['saldo'] ?? 0), 2, ',', '.') ?>
                    </div>
                    <p class="kpi-meta">
                        <?php if ($ultimoFechamento): ?>
                            <span>Em <?= date('d/m/Y', strtotime($ultimoFechamento['dia_fechamento'])) ?> por <strong><?= htmlspecialchars($ultimoFechamento['usuario']) ?></strong></span>
                        <?php else: ?>
                            <span>Nenhum fechamento registrado</span>
                        <?php endif; ?>
                    </p>
                </div>
            </div>
        </div>

        <!-- Fechamentos no Mês -->
        <div class="col-sm-6 col-lg-4">
            <div class="card kpi-card kpi-card--accent-green">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Fechamentos no Mês</span>
                        <span class="kpi-icon-badge kpi-icon--green"><i class="fas fa-calendar-check"></i></span>
                    </div>
                    <div class="kpi-value"><?= $fechamentosNoMes ?> <small>dias</small></div>
                    <p class="kpi-meta">
                        <span><?= htmlspecialchars($mesAtualLabel) ?> &bull; <?= number_format($totalFechamentos, 0, ',', '.') ?> no histórico</span>
                    </p>
                </div>
            </div>
        </div>
    </div>

    <!-- Histórico de Fechamentos -->
    <div class="dash-section-label">Histórico</div>
    <div class="card chart-card">
        <div class="card-header">
            <div class="chart-title-group">
                <span class="chart-title-icon kpi-icon--blue"><i class="fas fa-history"></i></span>
                <div>
                    <h5 class="chart-title-text">Histórico de Fechamentos</h5>
                    <p class="chart-subtitle-text">
                        <?= $totalFechamentos ?> <?= $totalFechamentos === 1 ? 'fechamento registrado' : 'fechamentos registrados' ?>
                    </p>
                </div>
            </div>
            <button type="button" class="btn btn-outline-secondary btn-round btn-sm px-3 d-none d-md-inline-flex align-items-center" onclick="window.print()">
                <i class="fa fa-print me-1"></i> Imprimir
            </button>
        </div>

        <div class="card-body p-0">
            <!-- Visualização Mobile (Cards) -->
            <div class="d-md-none p-3 fech-mobile-list">
                <?php if ($fechamentos): ?>
                    <?php foreach ($fechamentos as $fechamento):
                        $ent = (float)$fechamento['entrada'];
                        $sai = (float)$fechamento['saida'];
                        $resDia = $ent - $sai;
                        $saldoTot = (float)$fechamento['saldo_total'];
                    ?>
                        <div class="fech-mobile-card">
                            <div class="d-flex align-items-center justify-content-between gap-2">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="fech-id-chip">#<?= (int)$fechamento['id'] ?></span>
                                    <span class="fw-bold text-dark small">
                                        <i class="far fa-calendar-alt me-1 text-primary"></i><?= date('d/m/Y', strtotime($fechamento['dia_fechamento'])) ?>
                                    </span>
                                </div>
                                <span class="small text-muted">
                                    <i class="far fa-user me-1"></i><?= htmlspecialchars($fechamento['usuario']) ?>
                                </span>
                            </div>

                            <div class="fech-mobile-grid">
                                <div class="fech-mobile-metric">
                                    <span class="fech-mobile-metric-label">Entradas</span>
                                    <span class="fech-mobile-metric-val text-success">R$ <?= number_format($ent, 2, ',', '.') ?></span>
                                </div>
                                <div class="fech-mobile-metric">
                                    <span class="fech-mobile-metric-label">Saídas</span>
                                    <span class="fech-mobile-metric-val text-danger">R$ <?= number_format($sai, 2, ',', '.') ?></span>
                                </div>
                                <div class="fech-mobile-metric">
                                    <span class="fech-mobile-metric-label">Saldo Total</span>
                                    <span class="fech-mobile-metric-val text-dark">R$ <?= number_format($saldoTot, 2, ',', '.') ?></span>
                                </div>
                                <div class="fech-mobile-metric">
                                    <span class="fech-mobile-metric-label">Resultado Dia</span>
                                    <span class="fech-mobile-metric-val <?= $resDia >= 0 ? 'text-primary' : 'text-danger' ?>">
                                        <?= $resDia >= 0 ? '+' : '' ?>R$ <?= number_format($resDia, 2, ',', '.') ?>
                                    </span>
                                </div>
                            </div>

                            <button type="button" class="btn btn-outline-primary btn-sm w-100 fw-semibold" onclick="visualizarDetalhes(<?= (int)$fechamento['id'] ?>)">
                                <i class="fa fa-eye me-1"></i> Ver Detalhes
                            </button>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="text-center py-5 text-muted">
                        <i class="fas fa-cash-register fa-2x mb-2 opacity-50 d-block"></i>
                        Nenhum fechamento encontrado.
                    </div>
                <?php endif; ?>
            </div>

            <!-- Visualização Desktop / Tablet (Tabela) -->
            <div class="table-responsive d-none d-md-block">
                <table id="add-row" class="table table-hover align-middle mb-0 fech-table">
                    <thead>
                        <tr>
                            <th style="width: 80px">ID</th>
                            <th style="width: 120px">Data</th>
                            <th>Usuário</th>
                            <th class="text-end">Entradas</th>
                            <th class="text-end">Saídas</th>
                            <th class="text-end">Resultado Dia</th>
                            <th class="text-end">Saldo Total</th>
                            <th style="width: 90px" class="text-center">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($fechamentos): ?>
                            <?php foreach ($fechamentos as $fechamento):
                                $ent = (float)$fechamento['entrada'];
                                $sai = (float)$fechamento['saida'];
                                $resDia = $ent - $sai;
                                $saldoTot = (float)$fechamento['saldo_total'];
                                $userNome = (string)($fechamento['usuario'] ?? 'Usuário');
                            ?>
                                <tr>
                                    <td><span class="fech-id-chip">#<?= (int)$fechamento['id'] ?></span></td>
                                    <td class="fw-semibold text-dark small" style="font-variant-numeric: tabular-nums;">
                                        <?= date('d/m/Y', strtotime($fechamento['dia_fechamento'])) ?>
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="fech-user-dot"><?= htmlspecialchars(mb_strtoupper(mb_substr($userNome, 0, 1))) ?></span>
                                            <span class="small fw-medium text-dark"><?= htmlspecialchars($userNome) ?></span>
                                        </div>
                                    </td>
                                    <td class="text-end text-success fw-bold" style="font-variant-numeric: tabular-nums;">
                                        R$ <?= number_format($ent, 2, ',', '.') ?>
                                    </td>
                                    <td class="text-end text-danger fw-bold" style="font-variant-numeric: tabular-nums;">
                                        R$ <?= number_format($sai, 2, ',', '.') ?>
                                    </td>
                                    <td class="text-end" style="font-variant-numeric: tabular-nums;">
                                        <span class="kpi-pill <?= $resDia >= 0 ? 'kpi-pill--success' : 'kpi-pill--danger' ?>">
                                            <?= $resDia >= 0 ? '+' : '' ?>R$ <?= number_format($resDia, 2, ',', '.') ?>
                                        </span>
                                    </td>
                                    <td class="text-end fw-bold text-dark" style="font-variant-numeric: tabular-nums;">
                                        R$ <?= number_format($saldoTot, 2, ',', '.') ?>
                                    </td>
                                    <td class="text-center">
                                        <button type="button"
                                                class="btn btn-sm btn-outline-primary fech-action-btn"
                                                data-bs-toggle="tooltip"
                                                title="Ver Detalhes"
                                                onclick="visualizarDetalhes(<?= (int)$fechamento['id'] ?>)">
                                            <i class="fa fa-eye"></i>
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" class="text-center py-5 text-muted">
                                    <i class="fas fa-cash-register fa-2x mb-2 opacity-50 d-block"></i>
                                    Nenhum fechamento encontrado.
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
                $inicio = max(2, $pagina - $janela);
                $fim = min($totalPaginas - 1, $pagina + $janela);
                if ($pagina <= 3) {
                    $fim = min($totalPaginas - 1, 5);
                } elseif ($pagina >= $totalPaginas - 2) {
                    $inicio = max(2, $totalPaginas - 4);
                }
            ?>
            <div class="card-footer d-flex flex-column flex-md-row align-items-center justify-content-between gap-2">
                <div class="text-muted small text-center text-md-start">
                    Mostrando <strong><?= $registroInicio ?>–<?= $registroFim ?></strong> de <strong><?= $totalFechamentos ?></strong> fechamentos
                    <span class="ms-1">(Página <?= $pagina ?> de <?= $totalPaginas ?>)</span>
                </div>
                <nav aria-label="Paginação de fechamentos">
                    <ul class="pagination pg-primary mb-0 flex-wrap justify-content-center justify-content-md-end">
                        <li class="page-item <?= ($pagina <= 1) ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=ListarFechamentos&pagina=<?= max(1, $pagina - 1) ?>" aria-label="Anterior" title="Página anterior">
                                <span aria-hidden="true">&lsaquo;</span>
                            </a>
                        </li>
                        <li class="page-item <?= ($pagina === 1) ? 'active' : '' ?>">
                            <a class="page-link" href="?page=ListarFechamentos&pagina=1">1</a>
                        </li>
                        <?php if ($inicio > 2): ?>
                            <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                        <?php endif; ?>
                        <?php for ($i = $inicio; $i <= $fim; $i++): ?>
                            <li class="page-item <?= ($pagina === $i) ? 'active' : '' ?>">
                                <a class="page-link" href="?page=ListarFechamentos&pagina=<?= $i ?>"><?= $i ?></a>
                            </li>
                        <?php endfor; ?>
                        <?php if ($fim < $totalPaginas - 1): ?>
                            <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                        <?php endif; ?>
                        <li class="page-item <?= ($pagina === $totalPaginas) ? 'active' : '' ?>">
                            <a class="page-link" href="?page=ListarFechamentos&pagina=<?= $totalPaginas ?>"><?= $totalPaginas ?></a>
                        </li>
                        <li class="page-item <?= ($pagina >= $totalPaginas) ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=ListarFechamentos&pagina=<?= min($totalPaginas, $pagina + 1) ?>" aria-label="Próxima" title="Próxima página">
                                <span aria-hidden="true">&rsaquo;</span>
                            </a>
                        </li>
                    </ul>
                </nav>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal para detalhes -->
<div class="modal fade" id="detalhesModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-fullscreen-md-down modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="fas fa-file-invoice-dollar text-primary me-2"></i>Detalhes do Fechamento
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body" id="detalhesConteudo">
                <!-- Conteúdo carregado via AJAX -->
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-light btn-round px-3" data-bs-dismiss="modal">Fechar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Cadastrar Fechamento -->
<div class="modal fade" id="addRowModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-fullscreen-md-down modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title fw-bold mb-0">
                        <i class="fas fa-cash-register text-primary me-2"></i>Novo Fechamento
                    </h5>
                    <small class="text-muted">Referência: <?= date('d/m/Y') ?></small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <?php if ($fechamento_existente): ?>
                    <div class="alert alert-warning d-flex align-items-center mb-0" role="alert">
                        <i class="fas fa-exclamation-triangle fa-2x me-3"></i>
                        <div>
                            <h6 class="fw-bold mb-1">Fechamento já realizado hoje!</h6>
                            <p class="mb-0 small">
                                Já existe um fechamento para <strong><?= date('d/m/Y') ?></strong> realizado por <strong><?= htmlspecialchars($fechamento_existente['usuario']) ?></strong>.
                            </p>
                        </div>
                    </div>
                    <div class="modal-footer border-0 px-0 pb-0 mt-3">
                        <button type="button" class="btn btn-light btn-round px-3" data-bs-dismiss="modal">Fechar</button>
                    </div>
                <?php else: ?>
                    <form id="formFechamentos" action="cadastrarFechamentos.php" method="POST" enctype="multipart/form-data">
                        <input type="hidden" name="valor_entrada" value="<?= $totalEntradaHoje ?>" />
                        <input type="hidden" name="valor_saida" value="<?= $totalSaidaHoje ?>" />

                        <div class="row g-2 mb-4">
                            <div class="col-4">
                                <div class="fech-modal-kpi fech-modal-kpi--green">
                                    <span class="fech-modal-kpi-label">Entradas</span>
                                    <span class="fech-modal-kpi-val text-success">R$ <?= number_format($totalEntradaHoje, 2, ',', '.') ?></span>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="fech-modal-kpi fech-modal-kpi--red">
                                    <span class="fech-modal-kpi-label">Saídas</span>
                                    <span class="fech-modal-kpi-val text-danger">R$ <?= number_format($totalSaidaHoje, 2, ',', '.') ?></span>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="fech-modal-kpi fech-modal-kpi--blue">
                                    <span class="fech-modal-kpi-label">Resultado</span>
                                    <span class="fech-modal-kpi-val <?= $performanceHoje >= 0 ? 'text-primary' : 'text-danger' ?>">R$ <?= number_format($performanceHoje, 2, ',', '.') ?></span>
                                </div>
                            </div>
                        </div>

                        <div class="mb-4">
                            <h6 class="fw-bold small text-uppercase text-muted mb-2">Vendas por Tipo de Pagamento</h6>
                            <div class="table-responsive border rounded-3">
                                <table class="table table-sm table-hover mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Forma de Pagamento</th>
                                            <th class="text-end">Valor</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $totaisPorPagamento = buscarTotalVendasPorTipoPagamento($_GET['dia'] ?? null, $_GET['mes'] ?? null, $_GET['ano'] ?? null) ?: [];
                                        $totalVendas = 0;
                                        foreach ($totaisPorPagamento as $pagamento):
                                            $totalVendas += (float)$pagamento['total_vendas'];
                                        ?>
                                            <tr>
                                                <td><i class="fas fa-check-circle text-success me-2"></i><?= htmlspecialchars($pagamento['tipo_pagamento']) ?></td>
                                                <td class="text-end fw-bold" style="font-variant-numeric: tabular-nums;">R$ <?= number_format((float)$pagamento['total_vendas'], 2, ',', '.') ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                        <?php if (empty($totaisPorPagamento)): ?>
                                            <tr>
                                                <td colspan="2" class="text-center text-muted small py-3">Nenhuma venda registrada hoje.</td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                    <tfoot class="bg-light fw-bold">
                                        <tr>
                                            <td class="text-end">Total de Vendas:</td>
                                            <td class="text-end text-primary" style="font-variant-numeric: tabular-nums;">R$ <?= number_format($totalVendas, 2, ',', '.') ?></td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>

                        <div class="mb-3">
                            <h6 class="fw-bold small text-uppercase text-muted mb-2">Saldos Atuais em Contas</h6>
                            <div class="table-responsive border rounded-3">
                                <table class="table table-sm table-hover mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Conta</th>
                                            <th class="text-end">Saldo</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $contas = buscarContas('', '', 100, 0) ?: [];
                                        foreach ($contas as $conta):
                                        ?>
                                            <input type="hidden" name="ids_contas[]" value="<?= (int)$conta['id'] ?>" />
                                            <input type="hidden" name="saldos_contas[]" value="<?= htmlspecialchars((string)$conta['saldo']) ?>" />
                                            <tr>
                                                <td><i class="fas fa-university text-muted me-2"></i><?= htmlspecialchars($conta['nome']) ?></td>
                                                <td class="text-end fw-bold" style="font-variant-numeric: tabular-nums;">R$ <?= number_format((float)$conta['saldo'], 2, ',', '.') ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                    <tfoot class="bg-light fw-bold">
                                        <tr>
                                            <?php $somaSaldoContas = (float)(BuscarSomaSaldoContas() ?? 0); ?>
                                            <td class="text-end">Saldo Total em Contas:</td>
                                            <td class="text-end text-success" style="font-variant-numeric: tabular-nums;">R$ <?= number_format($somaSaldoContas, 2, ',', '.') ?></td>
                                        </tr>
                                    </tfoot>
                                    <input type="hidden" name="saldo_total" value="<?= $somaSaldoContas ?>" />
                                </table>
                            </div>
                        </div>

                        <div class="modal-footer border-0 px-0 pb-0 mt-4">
                            <button type="button" class="btn btn-light btn-round px-3" data-bs-dismiss="modal">Cancelar</button>
                            <button type="submit" class="btn btn-primary btn-round px-4 fw-semibold">
                                <i class="fas fa-check me-1"></i> Confirmar Fechamento
                            </button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<style>
    .fech-table thead th {
        font-size: 0.72rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #64748b;
        background: #f8fafc;
        border-bottom: 1px solid #e6ecf5;
        padding: 0.8rem 0.9rem;
    }
    .fech-table tbody td {
        padding: 0.85rem 0.9rem;
        border-bottom: 1px solid #f1f5f9;
    }
    .fech-id-chip {
        display: inline-block;
        font-size: 0.78rem;
        font-weight: 700;
        color: #334155;
        background: #f1f5f9;
        padding: 3px 8px;
        border-radius: 999px;
    }
    .fech-user-dot {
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
    .fech-action-btn {
        width: 32px;
        height: 32px;
        padding: 0;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    /* Mobile Cards */
    .fech-mobile-list {
        display: flex;
        flex-direction: column;
        gap: 0.8rem;
        background: #f8fafc;
    }
    .fech-mobile-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 0.9rem;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
        display: flex;
        flex-direction: column;
        gap: 0.65rem;
    }
    .fech-mobile-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 0.45rem;
    }
    .fech-mobile-metric {
        background: #f8fafc;
        border: 1px solid #eef2f7;
        border-radius: 9px;
        padding: 0.45rem 0.6rem;
        display: flex;
        flex-direction: column;
    }
    .fech-mobile-metric-label {
        font-size: 0.66rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #64748b;
    }
    .fech-mobile-metric-val {
        font-size: 0.88rem;
        font-weight: 700;
        font-variant-numeric: tabular-nums;
    }

    /* KPIs internos do Modal de Novo Fechamento */
    .fech-modal-kpi {
        background: #f8fafc;
        border: 1px solid #e6ecf5;
        border-radius: 12px;
        padding: 0.7rem 0.85rem;
        display: flex;
        flex-direction: column;
        gap: 0.15rem;
    }
    .fech-modal-kpi--green { border-top: 3px solid #10b981; }
    .fech-modal-kpi--red   { border-top: 3px solid #ef4444; }
    .fech-modal-kpi--blue  { border-top: 3px solid #2563eb; }
    .fech-modal-kpi-label {
        font-size: 0.7rem;
        font-weight: 700;
        text-transform: uppercase;
        color: #64748b;
    }
    .fech-modal-kpi-val {
        font-size: 1rem;
        font-weight: 800;
        font-variant-numeric: tabular-nums;
    }

    @media (max-width: 767.98px) {
        .fech-header-actions {
            width: 100%;
            justify-content: space-between;
        }
        .fech-header-actions .btn {
            flex-grow: 1;
        }
        .fech-modal-kpi-val {
            font-size: 0.86rem;
        }
    }
</style>

<script>
function visualizarDetalhes(fechamentoId) {
    $('#detalhesConteudo').html('<div class="text-center py-5 text-muted"><i class="fas fa-spinner fa-spin fa-2x mb-2 d-block"></i>Carregando detalhes...</div>');
    $('#detalhesModal').modal('show');
    $.ajax({
        url: 'detalhes_fechamento.php',
        type: 'GET',
        data: { id: fechamentoId },
        success: function (response) {
            $('#detalhesConteudo').html(response);
        },
        error: function () {
            $('#detalhesConteudo').html('<div class="alert alert-danger mb-0">Erro ao carregar detalhes do fechamento.</div>');
        }
    });
}

$(document).ready(function () {
    $('[data-bs-toggle="tooltip"]').tooltip();
});
</script>
