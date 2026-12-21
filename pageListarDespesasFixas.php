<?php
include("config.php");
include("funcoes.php");
require_once 'auth.php';
verificarSessao();

$filtro = trim((string)($_GET['filtro'] ?? ''));
if (!in_array($filtro, ['', 'descricao', 'valor'], true)) {
    $filtro = '';
}
$valor = trim((string)($_GET['valor'] ?? ''));
$limite = 10;

// Se digitou busca sem escolher campo, busca por descrição automaticamente
$filtroEfetivo = ($valor !== '' && $filtro === '') ? 'descricao' : $filtro;

$totalDespesasFixas = (int)(contarDespesasFixas($filtroEfetivo, $valor) ?? 0);
$totalPaginas = max(1, (int)ceil($totalDespesasFixas / $limite));
$pagina = max(1, min($totalPaginas, (int)($_GET['pagina'] ?? 1)));
$offset = ($pagina - 1) * $limite;

$despesasFixas = buscarDespesasFixas($filtroEfetivo, $valor, $limite, $offset) ?: [];
$registroInicio = $totalDespesasFixas > 0 ? ($offset + 1) : 0;
$registroFim = min($offset + $limite, $totalDespesasFixas);

$somaDespesasFiltradas = (float)(BuscarSomaPorTabela('despesasfixas', 'valor', $filtroEfetivo, $valor) ?? 0);
$somaDespesasGeral = (float)(BuscarSomaPorTabela('despesasfixas', 'valor') ?? 0);
$totalGeralItens = (int)(contarDespesasFixas('', '') ?? 0);
$mediaDespesa = $totalGeralItens > 0 ? ($somaDespesasGeral / $totalGeralItens) : 0.0;

$maiorDespesaNome = '—';
$maiorDespesaValor = 0.0;
try {
    $stmtMaior = $pdo->query("SELECT descricao, valor FROM despesasfixas ORDER BY valor DESC LIMIT 1");
    if ($stmtMaior && ($rowM = $stmtMaior->fetch(PDO::FETCH_ASSOC))) {
        $maiorDespesaNome = (string)$rowM['descricao'];
        $maiorDespesaValor = (float)$rowM['valor'];
    }
} catch (Throwable $e) {
    // Segue sem interromper
}
?>

<div class="exec-dashboard desp-page">
    <!-- Cabeçalho Executivo -->
    <div class="exec-header">
        <div>
            <h2 class="exec-header-title">Despesas Fixas Mensais</h2>
            <p class="exec-header-subtitle">Gerencie custos recorrentes usados no cálculo de ponto de equilíbrio e lucro líquido</p>
        </div>
        <div class="desp-header-actions">
            <button type="button" class="btn btn-primary btn-round btn-sm px-3 fw-semibold" data-bs-toggle="modal" data-bs-target="#addRowModal">
                <i class="fa fa-plus me-1"></i> Nova Despesa Fixa
            </button>
        </div>
    </div>

    <!-- KPIs de Custos Fixos -->
    <div class="dash-section-label">Resumo de Custos Fixos</div>
    <div class="row g-2 g-md-3 mb-2">
        <div class="col-12 col-md-4">
            <div class="card kpi-card kpi-card--hero">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Total Fixo Mensal</span>
                        <span class="kpi-icon-badge"><i class="fas fa-file-invoice-dollar"></i></span>
                    </div>
                    <div class="kpi-value">R$ <?= number_format($somaDespesasGeral, 2, ',', '.') ?></div>
                    <p class="kpi-meta">
                        <span><?= $totalGeralItens ?> <?= $totalGeralItens === 1 ? 'despesa recorrente' : 'despesas recorrentes' ?></span>
                    </p>
                </div>
            </div>
        </div>

        <div class="col-6 col-md-4">
            <div class="card kpi-card kpi-card--accent-amber">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Maior Despesa</span>
                        <span class="kpi-icon-badge kpi-icon--amber"><i class="fas fa-arrow-up"></i></span>
                    </div>
                    <div class="kpi-value text-danger">R$ <?= number_format($maiorDespesaValor, 2, ',', '.') ?></div>
                    <p class="kpi-meta">
                        <span class="text-truncate" style="max-width: 100%;" title="<?= htmlspecialchars($maiorDespesaNome) ?>">
                            <?= htmlspecialchars($maiorDespesaNome) ?>
                        </span>
                    </p>
                </div>
            </div>
        </div>

        <div class="col-6 col-md-4">
            <div class="card kpi-card kpi-card--accent-blue">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Média por Item</span>
                        <span class="kpi-icon-badge kpi-icon--blue"><i class="fas fa-calculator"></i></span>
                    </div>
                    <div class="kpi-value">R$ <?= number_format($mediaDespesa, 2, ',', '.') ?></div>
                    <p class="kpi-meta"><span>Valor médio cadastrado</span></p>
                </div>
            </div>
        </div>
    </div>

    <!-- Lista de Despesas Fixas -->
    <div class="dash-section-label">Despesas Cadastradas</div>
    <div class="card chart-card">
        <div class="card-header">
            <div class="chart-title-group">
                <span class="chart-title-icon kpi-icon--danger"><i class="fas fa-receipt"></i></span>
                <div>
                    <h5 class="chart-title-text">Custos Recorrentes</h5>
                    <p class="chart-subtitle-text">
                        <?= $totalDespesasFixas ?> <?= $totalDespesasFixas === 1 ? 'despesa listada' : 'despesas listadas' ?>
                    </p>
                </div>
            </div>
        </div>

        <div class="card-body p-0">
            <!-- Barra de Busca -->
            <div class="p-3 border-bottom" style="background: #f8fafc;">
                <form method="GET" action="index.php" class="row g-2 align-items-center">
                    <input type="hidden" name="page" value="ListarDespesasFixas">
                    <input type="hidden" name="pagina" value="1">
                    <div class="col-5 col-md-3 col-lg-2">
                        <select name="filtro" class="form-select form-select-sm">
                            <option value="descricao" <?= ($filtro !== 'valor' ? 'selected' : '') ?>>Descrição</option>
                            <option value="valor" <?= ($filtro === 'valor' ? 'selected' : '') ?>>Valor</option>
                        </select>
                    </div>
                    <div class="col-7 col-md-6 col-lg-5">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white border-end-0 text-muted"><i class="fas fa-search"></i></span>
                            <input type="search" name="valor" class="form-control border-start-0" placeholder="Buscar despesa..." value="<?= htmlspecialchars($valor) ?>">
                            <button type="submit" class="btn btn-primary px-3 fw-semibold">Buscar</button>
                        </div>
                    </div>
                    <?php if ($valor !== ''): ?>
                        <div class="col-12 col-md d-flex align-items-center justify-content-between justify-content-md-end gap-2">
                            <span class="small text-muted">
                                Subtotal filtrado: <strong class="text-danger">R$ <?= number_format($somaDespesasFiltradas, 2, ',', '.') ?></strong>
                            </span>
                            <a href="?page=ListarDespesasFixas" class="btn btn-outline-secondary btn-round btn-sm px-3">
                                <i class="fas fa-times me-1"></i> Limpar
                            </a>
                        </div>
                    <?php endif; ?>
                </form>
            </div>

            <!-- Visualização Mobile (Cards) -->
            <div class="d-md-none p-3 desp-mobile-list">
                <?php if ($despesasFixas): ?>
                    <?php foreach ($despesasFixas as $despesas):
                        $valDesp = (float)$despesas['valor'];
                        $pct = $somaDespesasGeral > 0 ? (($valDesp / $somaDespesasGeral) * 100) : 0;
                        $dataFmt = !empty($despesas['data_lancamento']) ? date('d/m/Y H:i', strtotime($despesas['data_lancamento'])) : '—';
                    ?>
                        <div class="desp-mobile-card">
                            <div class="d-flex align-items-start justify-content-between gap-2">
                                <div class="desp-mobile-name"><?= htmlspecialchars($despesas['descricao']) ?></div>
                                <span class="desp-id-chip">#<?= (int)$despesas['id'] ?></span>
                            </div>

                            <div class="desp-mobile-box">
                                <div class="d-flex align-items-baseline justify-content-between gap-2">
                                    <span class="small text-muted fw-semibold">Valor mensal</span>
                                    <span class="desp-mobile-val text-danger">R$ <?= number_format($valDesp, 2, ',', '.') ?></span>
                                </div>
                                <?php if ($somaDespesasGeral > 0): ?>
                                    <div class="desp-bar-track mt-2">
                                        <div class="desp-bar-fill" style="width: <?= min(100, round($pct, 1)) ?>%;"></div>
                                    </div>
                                    <div class="d-flex justify-content-between small text-muted mt-1">
                                        <span>Peso no custo fixo</span>
                                        <strong><?= number_format($pct, 1, ',', '.') ?>%</strong>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="small text-muted">
                                <i class="far fa-clock me-1"></i>Cadastrada em <?= $dataFmt ?>
                            </div>

                            <div class="desp-mobile-actions">
                                <button type="button"
                                        class="btn btn-outline-primary btn-sm fw-semibold open-edit-modal"
                                        data-id="<?= (int)$despesas['id'] ?>"
                                        data-descricao="<?= htmlspecialchars($despesas['descricao']) ?>"
                                        data-valor="<?= htmlspecialchars((string)$despesas['valor']) ?>"
                                        data-bs-toggle="modal"
                                        data-bs-target="#editDespesaFixaModal">
                                    <i class="fa fa-edit me-1"></i> Editar
                                </button>
                                <button type="button"
                                        class="btn btn-outline-danger btn-sm fw-semibold open-delete-modal"
                                        data-id="<?= (int)$despesas['id'] ?>"
                                        data-descricao="<?= htmlspecialchars($despesas['descricao']) ?>"
                                        data-valor="<?= htmlspecialchars((string)$despesas['valor']) ?>"
                                        data-bs-toggle="modal"
                                        data-bs-target="#confirmDeleteModal">
                                    <i class="fas fa-trash-alt me-1"></i> Excluir
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="text-center py-5 text-muted">
                        <i class="fas fa-file-invoice-dollar fa-2x mb-2 opacity-50 d-block"></i>
                        Nenhuma despesa fixa cadastrada.
                    </div>
                <?php endif; ?>
            </div>

            <!-- Visualização Desktop / Tablet (Tabela) -->
            <div class="table-responsive d-none d-md-block">
                <table id="add-row" class="table table-hover align-middle mb-0 desp-table">
                    <thead>
                        <tr>
                            <th style="width: 80px">ID</th>
                            <th>Descrição</th>
                            <th style="width: 185px">Peso no Custo</th>
                            <th class="text-center" style="width: 165px">Data Lançamento</th>
                            <th class="text-end" style="width: 150px">Valor Mensal</th>
                            <th class="text-center" style="width: 110px">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($despesasFixas): ?>
                            <?php foreach ($despesasFixas as $despesas):
                                $valDesp = (float)$despesas['valor'];
                                $pct = $somaDespesasGeral > 0 ? (($valDesp / $somaDespesasGeral) * 100) : 0;
                                $dataFmt = !empty($despesas['data_lancamento']) ? date('d/m/Y H:i', strtotime($despesas['data_lancamento'])) : '—';
                            ?>
                                <tr>
                                    <td><span class="desp-id-chip">#<?= (int)$despesas['id'] ?></span></td>
                                    <td class="fw-semibold text-dark"><?= htmlspecialchars($despesas['descricao']) ?></td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="desp-bar-track flex-grow-1">
                                                <div class="desp-bar-fill" style="width: <?= min(100, round($pct, 1)) ?>%;"></div>
                                            </div>
                                            <span class="small fw-semibold text-muted" style="min-width: 42px; text-align:right; font-variant-numeric: tabular-nums;">
                                                <?= number_format($pct, 1, ',', '.') ?>%
                                            </span>
                                        </div>
                                    </td>
                                    <td class="text-center small text-muted" style="font-variant-numeric: tabular-nums;">
                                        <?= $dataFmt ?>
                                    </td>
                                    <td class="text-end fw-bold text-danger" style="font-variant-numeric: tabular-nums;">
                                        R$ <?= number_format($valDesp, 2, ',', '.') ?>
                                    </td>
                                    <td class="text-center">
                                        <div class="d-inline-flex align-items-center gap-1">
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-primary desp-action-btn open-edit-modal"
                                                    data-id="<?= (int)$despesas['id'] ?>"
                                                    data-descricao="<?= htmlspecialchars($despesas['descricao']) ?>"
                                                    data-valor="<?= htmlspecialchars((string)$despesas['valor']) ?>"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#editDespesaFixaModal"
                                                    title="Editar despesa">
                                                <i class="fa fa-edit"></i>
                                            </button>
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-danger desp-action-btn open-delete-modal"
                                                    data-id="<?= (int)$despesas['id'] ?>"
                                                    data-descricao="<?= htmlspecialchars($despesas['descricao']) ?>"
                                                    data-valor="<?= htmlspecialchars((string)$despesas['valor']) ?>"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#confirmDeleteModal"
                                                    title="Excluir despesa">
                                                <i class="fas fa-trash-alt"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="text-center py-5 text-muted">
                                    <i class="fas fa-file-invoice-dollar fa-2x mb-2 opacity-50 d-block"></i>
                                    Nenhuma despesa fixa cadastrada.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                    <?php if ($despesasFixas): ?>
                        <tfoot>
                            <tr class="desp-tfoot-row">
                                <td colspan="4" class="text-end fw-bold text-muted text-uppercase small">
                                    <?= $valor !== '' ? 'Total Filtrado' : 'Total Mensal de Despesas Fixas' ?>
                                </td>
                                <td class="text-end fw-bold text-danger" style="font-size: 1rem; font-variant-numeric: tabular-nums;">
                                    R$ <?= number_format($somaDespesasFiltradas, 2, ',', '.') ?>
                                </td>
                                <td></td>
                            </tr>
                        </tfoot>
                    <?php endif; ?>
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
                $qs = '&filtro=' . urlencode($filtro) . '&valor=' . urlencode($valor);
            ?>
            <div class="card-footer d-flex flex-column flex-md-row align-items-center justify-content-between gap-2">
                <div class="text-muted small text-center text-md-start">
                    Mostrando <strong><?= $registroInicio ?>–<?= $registroFim ?></strong> de <strong><?= $totalDespesasFixas ?></strong> despesas
                    <span class="ms-1">(Página <?= $pagina ?> de <?= $totalPaginas ?>)</span>
                </div>
                <nav aria-label="Paginação de despesas fixas">
                    <ul class="pagination pg-primary mb-0 flex-wrap justify-content-center justify-content-md-end">
                        <li class="page-item <?= ($pagina <= 1) ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=ListarDespesasFixas&pagina=<?= max(1, $pagina - 1) . $qs ?>" aria-label="Anterior">&lsaquo;</a>
                        </li>
                        <li class="page-item <?= ($pagina === 1) ? 'active' : '' ?>">
                            <a class="page-link" href="?page=ListarDespesasFixas&pagina=1<?= $qs ?>">1</a>
                        </li>
                        <?php if ($inicioPag > 2): ?>
                            <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                        <?php endif; ?>
                        <?php for ($i = $inicioPag; $i <= $fimPag; $i++): ?>
                            <li class="page-item <?= ($pagina === $i) ? 'active' : '' ?>">
                                <a class="page-link" href="?page=ListarDespesasFixas&pagina=<?= $i . $qs ?>"><?= $i ?></a>
                            </li>
                        <?php endfor; ?>
                        <?php if ($fimPag < $totalPaginas - 1): ?>
                            <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                        <?php endif; ?>
                        <li class="page-item <?= ($pagina === $totalPaginas) ? 'active' : '' ?>">
                            <a class="page-link" href="?page=ListarDespesasFixas&pagina=<?= $totalPaginas . $qs ?>"><?= $totalPaginas ?></a>
                        </li>
                        <li class="page-item <?= ($pagina >= $totalPaginas) ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=ListarDespesasFixas&pagina=<?= min($totalPaginas, $pagina + 1) . $qs ?>" aria-label="Próxima">&rsaquo;</a>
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
                <h5 class="modal-title fw-bold text-danger"><i class="fas fa-exclamation-triangle me-2"></i>Excluir Despesa?</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2">Esta despesa fixa deixará de compor o custo mensal do sistema.</p>
                <div id="deleteDespesaResumo" class="p-2 rounded bg-light border small fw-semibold text-dark"></div>
            </div>
            <div class="modal-footer border-0">
                <form id="deleteForm" action="excluirDespesaFixa.php" method="POST">
                    <input type="hidden" name="id" id="productIdToDelete">
                    <button type="submit" class="btn btn-danger btn-round btn-sm px-3">Sim, Excluir</button>
                </form>
                <button type="button" class="btn btn-light btn-round btn-sm px-3" data-bs-dismiss="modal">Cancelar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal de Cadastro -->
<div class="modal fade" id="addRowModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="fas fa-plus-circle text-primary me-2"></i>Nova Despesa Fixa
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <form action="cadastrarDespesaFixa.php" method="POST" enctype="multipart/form-data">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="nome" class="form-label small fw-semibold text-muted mb-1">Descrição</label>
                            <input id="nome" name="nome" type="text" class="form-control" placeholder="Ex: Aluguel, Internet, Energia..." required />
                        </div>
                        <div class="col-12">
                            <label for="valor" class="form-label small fw-semibold text-muted mb-1">Valor Mensal (R$)</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light fw-bold text-muted">R$</span>
                                <input id="valor" type="number" step="0.01" min="0.01" class="form-control fw-bold" name="valor" placeholder="0,00" required />
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer border-0 px-0 pb-0 mt-4">
                        <button type="button" class="btn btn-light btn-round px-3" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary btn-round px-4 fw-semibold">
                            <i class="fas fa-check me-1"></i> Salvar Despesa
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modal de Edição -->
<div class="modal fade" id="editDespesaFixaModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="fas fa-edit text-primary me-2"></i>Editar Despesa Fixa
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <form id="editForm" action="editarDespesaFixa.php" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="id" id="despesaIDEdit">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="edit_descricao" class="form-label small fw-semibold text-muted mb-1">Descrição</label>
                            <input type="text" class="form-control" id="edit_descricao" name="descricao" required>
                        </div>
                        <div class="col-12">
                            <label for="edit_valor" class="form-label small fw-semibold text-muted mb-1">Valor Mensal (R$)</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light fw-bold text-muted">R$</span>
                                <input type="number" step="0.01" min="0.01" class="form-control fw-bold" id="edit_valor" name="valor" required>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer border-0 px-0 pb-0 mt-4">
                        <button type="button" class="btn btn-light btn-round px-3" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary btn-round px-4 fw-semibold">
                            <i class="fas fa-check me-1"></i> Salvar Alterações
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<style>
    .desp-table thead th {
        font-size: 0.72rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #64748b;
        background: #f8fafc;
        border-bottom: 1px solid #e6ecf5;
        padding: 0.8rem 0.9rem;
    }
    .desp-table tbody td {
        padding: 0.85rem 0.9rem;
        border-bottom: 1px solid #f1f5f9;
    }
    .desp-tfoot-row td {
        background: #f8fafc;
        border-top: 1px solid #e6ecf5;
        padding: 0.85rem 0.9rem;
    }
    .desp-id-chip {
        display: inline-block;
        font-size: 0.78rem;
        font-weight: 700;
        color: #334155;
        background: #f1f5f9;
        padding: 3px 8px;
        border-radius: 999px;
    }
    .desp-bar-track {
        height: 6px;
        border-radius: 999px;
        background: #eef2f7;
        overflow: hidden;
    }
    .desp-bar-fill {
        height: 100%;
        border-radius: 999px;
        background: linear-gradient(90deg, #f59e0b 0%, #ef4444 100%);
    }
    .desp-action-btn {
        width: 32px;
        height: 32px;
        padding: 0;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    /* Mobile Cards */
    .desp-mobile-list {
        display: flex;
        flex-direction: column;
        gap: 0.8rem;
        background: #f8fafc;
    }
    .desp-mobile-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 0.9rem;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
        display: flex;
        flex-direction: column;
        gap: 0.6rem;
    }
    .desp-mobile-name {
        font-size: 0.95rem;
        font-weight: 700;
        color: #0f172a;
        line-height: 1.25;
        word-break: break-word;
    }
    .desp-mobile-box {
        background: #f8fafc;
        border: 1px solid #eef2f7;
        border-radius: 10px;
        padding: 0.6rem 0.75rem;
    }
    .desp-mobile-val {
        font-size: 1.12rem;
        font-weight: 800;
        font-variant-numeric: tabular-nums;
    }
    .desp-mobile-actions {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 0.45rem;
        padding-top: 0.45rem;
        border-top: 1px solid #f1f5f9;
    }

    @media (max-width: 767.98px) {
        .desp-header-actions {
            width: 100%;
        }
        .desp-header-actions .btn {
            width: 100%;
            padding-top: 0.55rem;
            padding-bottom: 0.55rem;
        }
        #addRowModal .form-control,
        #editDespesaFixaModal .form-control {
            font-size: 16px;
        }
    }
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const deleteButtons = document.querySelectorAll('.open-delete-modal');
    const productIdInput = document.getElementById('productIdToDelete');
    const deleteResumoEl = document.getElementById('deleteDespesaResumo');

    deleteButtons.forEach(button => {
        button.addEventListener('click', function () {
            const id = this.getAttribute('data-id');
            const desc = this.getAttribute('data-descricao') || '';
            const val = this.getAttribute('data-valor') || 0;
            productIdInput.value = id;
            if (deleteResumoEl) {
                const valFmt = Number(val).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
                deleteResumoEl.textContent = `#${id} — ${desc} (${valFmt})`;
            }
        });
    });

    const editButtons = document.querySelectorAll('.open-edit-modal');
    const despesaIDEdit = document.getElementById('despesaIDEdit');
    const despesaFixaDescricao = document.getElementById('edit_descricao');
    const despesaFixaValor = document.getElementById('edit_valor');

    editButtons.forEach(button => {
        button.addEventListener('click', function () {
            despesaIDEdit.value = this.getAttribute('data-id');
            despesaFixaDescricao.value = this.getAttribute('data-descricao') || '';
            despesaFixaValor.value = this.getAttribute('data-valor') || '';
        });
    });
});
</script>
