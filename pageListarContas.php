<?php
include("config.php");
include("funcoes.php");
require_once 'auth.php';
verificarSessao();

$filtro = trim((string)($_GET['filtro'] ?? ''));
$valor = trim((string)($_GET['valor'] ?? ''));
$limite = 10;

$totalContas = (int)(contarContas($filtro, $valor) ?? 0);
$totalPaginas = max(1, (int)ceil($totalContas / $limite));
$pagina = max(1, min($totalPaginas, (int)($_GET['pagina'] ?? 1)));
$offset = ($pagina - 1) * $limite;

$contas = buscarContas($filtro, $valor, $limite, $offset) ?: [];
$registroInicio = $totalContas > 0 ? ($offset + 1) : 0;
$registroFim = min($offset + $limite, $totalContas);

// Estatísticas globais das contas para os KPIs
$todasContas = buscarTodasContasFinanceiro() ?: [];
$somaSaldoContas = (float)(BuscarSomaSaldoContas() ?? 0);
$qtdTotalContas = count($todasContas);
$qtdPositivas = 0;
$somaPositivas = 0.0;
$maiorContaNome = '—';
$maiorContaSaldo = null;

foreach ($todasContas as $c) {
    $s = (float)($c['saldo'] ?? 0);
    if ($s > 0) {
        $qtdPositivas++;
        $somaPositivas += $s;
    }
    if ($maiorContaSaldo === null || $s > $maiorContaSaldo) {
        $maiorContaSaldo = $s;
        $maiorContaNome = (string)$c['nome'];
    }
}
if ($maiorContaSaldo === null) {
    $maiorContaSaldo = 0.0;
}

function obterVisualTipoConta(string $tipo): array
{
    $t = mb_strtolower($tipo);
    if (strpos($t, 'caixa') !== false) {
        return ['icon' => 'fas fa-cash-register', 'iconClass' => 'kpi-icon--amber', 'pillClass' => 'kpi-pill--warning'];
    }
    if (strpos($t, 'poupan') !== false) {
        return ['icon' => 'fas fa-piggy-bank', 'iconClass' => 'kpi-icon--green', 'pillClass' => 'kpi-pill--success'];
    }
    if (strpos($t, 'cart') !== false || strpos($t, 'máquina') !== false || strpos($t, 'maquina') !== false) {
        return ['icon' => 'fas fa-credit-card', 'iconClass' => 'kpi-icon--purple', 'pillClass' => 'kpi-pill--info'];
    }
    return ['icon' => 'fas fa-university', 'iconClass' => 'kpi-icon--blue', 'pillClass' => 'kpi-pill--info'];
}
?>

<div class="exec-dashboard contas-page">
    <!-- Cabeçalho Executivo -->
    <div class="exec-header">
        <div>
            <h2 class="exec-header-title">Minhas Contas</h2>
            <p class="exec-header-subtitle">Gerencie contas bancárias, caixa físico e acompanhe a distribuição do seu saldo</p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2 contas-header-actions">
            <a href="index.php?page=ListarTransferencias" class="btn btn-outline-secondary btn-round btn-sm px-3 fw-semibold">
                <i class="fas fa-exchange-alt me-1"></i> Transferir
            </a>
            <button type="button" class="btn btn-primary btn-round btn-sm px-3 fw-semibold" data-bs-toggle="modal" data-bs-target="#addRowModal">
                <i class="fa fa-plus me-1"></i> Nova Conta
            </button>
        </div>
    </div>

    <!-- KPIs Executivos -->
    <div class="dash-section-label">Resumo Patrimonial</div>
    <div class="row g-3 mb-2">
        <div class="col-sm-6 col-lg-4">
            <div class="card kpi-card kpi-card--hero">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Saldo Consolidado</span>
                        <span class="kpi-icon-badge"><i class="fas fa-wallet"></i></span>
                    </div>
                    <div class="kpi-value">R$ <?= number_format($somaSaldoContas, 2, ',', '.') ?></div>
                    <p class="kpi-meta">
                        <span>Soma de <?= $qtdTotalContas ?> <?= $qtdTotalContas === 1 ? 'conta cadastrada' : 'contas cadastradas' ?></span>
                    </p>
                </div>
            </div>
        </div>

        <div class="col-sm-6 col-lg-4">
            <div class="card kpi-card kpi-card--accent-green">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Contas Positivas</span>
                        <span class="kpi-icon-badge kpi-icon--green"><i class="fas fa-check-circle"></i></span>
                    </div>
                    <div class="kpi-value"><?= $qtdPositivas ?> <small>de <?= $qtdTotalContas ?></small></div>
                    <p class="kpi-meta">
                        <span>Disponível positivo: R$ <?= number_format($somaPositivas, 2, ',', '.') ?></span>
                    </p>
                </div>
            </div>
        </div>

        <div class="col-sm-12 col-lg-4">
            <div class="card kpi-card kpi-card--accent-blue">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Maior Saldo</span>
                        <span class="kpi-icon-badge kpi-icon--blue"><i class="fas fa-university"></i></span>
                    </div>
                    <div class="kpi-value">R$ <?= number_format($maiorContaSaldo, 2, ',', '.') ?></div>
                    <p class="kpi-meta">
                        <span>Conta: <strong><?= htmlspecialchars($maiorContaNome) ?></strong></span>
                    </p>
                </div>
            </div>
        </div>
    </div>

    <!-- Lista de Contas -->
    <div class="dash-section-label">Contas Cadastradas</div>
    <div class="card chart-card">
        <div class="card-header">
            <div class="chart-title-group">
                <span class="chart-title-icon kpi-icon--blue"><i class="fas fa-landmark"></i></span>
                <div>
                    <h5 class="chart-title-text">Carteiras & Bancos</h5>
                    <p class="chart-subtitle-text">
                        <?= $totalContas ?> <?= $totalContas === 1 ? 'conta listada' : 'contas listadas' ?>
                    </p>
                </div>
            </div>
        </div>

        <div class="card-body p-0">
            <!-- Visualização Mobile (Cards) -->
            <div class="d-md-none p-3 contas-mobile-list">
                <?php if ($contas): ?>
                    <?php foreach ($contas as $conta):
                        $saldo = (float)($conta['saldo'] ?? 0);
                        $visual = obterVisualTipoConta((string)($conta['tipo'] ?? ''));
                        $pct = ($somaPositivas > 0 && $saldo > 0) ? (($saldo / $somaPositivas) * 100) : 0;
                        $dataFmt = !empty($conta['data_atualizacao']) ? date('d/m/Y H:i', strtotime($conta['data_atualizacao'])) : '—';
                    ?>
                        <div class="contas-mobile-card">
                            <div class="d-flex align-items-start justify-content-between gap-2">
                                <div class="d-flex align-items-center gap-2" style="min-width:0;">
                                    <span class="contas-type-icon <?= $visual['iconClass'] ?>">
                                        <i class="<?= $visual['icon'] ?>"></i>
                                    </span>
                                    <div style="min-width:0;">
                                        <div class="contas-mobile-name"><?= htmlspecialchars($conta['nome']) ?></div>
                                        <span class="kpi-pill <?= $visual['pillClass'] ?> mt-1"><?= htmlspecialchars($conta['tipo']) ?></span>
                                    </div>
                                </div>
                                <span class="contas-id-chip">#<?= (int)$conta['id'] ?></span>
                            </div>

                            <div class="contas-mobile-balance-box">
                                <div class="d-flex align-items-baseline justify-content-between gap-2">
                                    <span class="small text-muted fw-semibold">Saldo atual</span>
                                    <span class="contas-mobile-saldo <?= $saldo < 0 ? 'text-danger' : 'text-dark' ?>">
                                        R$ <?= number_format($saldo, 2, ',', '.') ?>
                                    </span>
                                </div>
                                <?php if ($somaPositivas > 0): ?>
                                    <div class="contas-bar-track mt-2">
                                        <div class="contas-bar-fill" style="width: <?= min(100, round($pct, 1)) ?>%;"></div>
                                    </div>
                                    <div class="d-flex justify-content-between small text-muted mt-1">
                                        <span>Participação</span>
                                        <strong><?= number_format($pct, 1, ',', '.') ?>%</strong>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="d-flex align-items-center justify-content-between gap-2 pt-2 border-top">
                                <span class="small text-muted">
                                    <i class="far fa-clock me-1"></i><?= $dataFmt ?>
                                </span>
                                <button type="button"
                                        class="btn btn-outline-primary btn-sm fw-semibold open-edit-modal"
                                        data-id="<?= (int)$conta['id'] ?>"
                                        data-nome="<?= htmlspecialchars($conta['nome']) ?>"
                                        data-tipo="<?= htmlspecialchars($conta['tipo']) ?>"
                                        data-saldo="<?= htmlspecialchars((string)$conta['saldo']) ?>"
                                        data-bs-toggle="modal"
                                        data-bs-target="#editContaModal">
                                    <i class="fa fa-edit me-1"></i> Editar
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="text-center py-5 text-muted">
                        <i class="fas fa-university fa-2x mb-2 opacity-50 d-block"></i>
                        Nenhuma conta cadastrada ainda.
                    </div>
                <?php endif; ?>
            </div>

            <!-- Visualização Desktop / Tablet (Tabela) -->
            <div class="table-responsive d-none d-md-block">
                <table id="add-row" class="table table-hover align-middle mb-0 contas-table">
                    <thead>
                        <tr>
                            <th style="width: 85px">ID</th>
                            <th>Conta</th>
                            <th>Tipo</th>
                            <th style="width: 190px">Participação</th>
                            <th class="text-end" style="width: 170px">Saldo</th>
                            <th class="text-center" style="width: 165px">Atualização</th>
                            <th class="text-center" style="width: 90px">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($contas): ?>
                            <?php foreach ($contas as $conta):
                                $saldo = (float)($conta['saldo'] ?? 0);
                                $visual = obterVisualTipoConta((string)($conta['tipo'] ?? ''));
                                $pct = ($somaPositivas > 0 && $saldo > 0) ? (($saldo / $somaPositivas) * 100) : 0;
                                $dataFmt = !empty($conta['data_atualizacao']) ? date('d/m/Y H:i', strtotime($conta['data_atualizacao'])) : '—';
                            ?>
                                <tr>
                                    <td><span class="contas-id-chip">#<?= (int)$conta['id'] ?></span></td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="contas-type-icon <?= $visual['iconClass'] ?>">
                                                <i class="<?= $visual['icon'] ?>"></i>
                                            </span>
                                            <span class="fw-bold text-dark"><?= htmlspecialchars($conta['nome']) ?></span>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="kpi-pill <?= $visual['pillClass'] ?>">
                                            <?= htmlspecialchars($conta['tipo']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="contas-bar-track flex-grow-1">
                                                <div class="contas-bar-fill" style="width: <?= min(100, round($pct, 1)) ?>%;"></div>
                                            </div>
                                            <span class="small fw-semibold text-muted" style="min-width: 42px; text-align:right; font-variant-numeric: tabular-nums;">
                                                <?= number_format($pct, 1, ',', '.') ?>%
                                            </span>
                                        </div>
                                    </td>
                                    <td class="text-end fw-bold <?= $saldo < 0 ? 'text-danger' : 'text-success' ?>" style="font-variant-numeric: tabular-nums;">
                                        R$ <?= number_format($saldo, 2, ',', '.') ?>
                                    </td>
                                    <td class="text-center small text-muted" style="font-variant-numeric: tabular-nums;">
                                        <?= $dataFmt ?>
                                    </td>
                                    <td class="text-center">
                                        <button type="button"
                                                class="btn btn-sm btn-outline-primary contas-action-btn open-edit-modal"
                                                data-id="<?= (int)$conta['id'] ?>"
                                                data-nome="<?= htmlspecialchars($conta['nome']) ?>"
                                                data-tipo="<?= htmlspecialchars($conta['tipo']) ?>"
                                                data-saldo="<?= htmlspecialchars((string)$conta['saldo']) ?>"
                                                data-bs-toggle="modal"
                                                data-bs-target="#editContaModal"
                                                title="Editar conta">
                                            <i class="fa fa-edit"></i>
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="text-center py-5 text-muted">
                                    <i class="fas fa-university fa-2x mb-2 opacity-50 d-block"></i>
                                    Nenhuma conta cadastrada ainda.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                    <?php if ($contas): ?>
                        <tfoot>
                            <tr class="contas-tfoot-row">
                                <td colspan="4" class="text-end fw-bold text-muted text-uppercase small">Saldo Total Consolidado</td>
                                <td class="text-end fw-bold text-dark" style="font-size: 1rem; font-variant-numeric: tabular-nums;">
                                    R$ <?= number_format($somaSaldoContas, 2, ',', '.') ?>
                                </td>
                                <td colspan="2"></td>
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
                    Mostrando <strong><?= $registroInicio ?>–<?= $registroFim ?></strong> de <strong><?= $totalContas ?></strong> contas
                    <span class="ms-1">(Página <?= $pagina ?> de <?= $totalPaginas ?>)</span>
                </div>
                <nav aria-label="Paginação de contas">
                    <ul class="pagination pg-primary mb-0 flex-wrap justify-content-center justify-content-md-end">
                        <li class="page-item <?= ($pagina <= 1) ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=ListarContas&pagina=<?= max(1, $pagina - 1) . $qs ?>" aria-label="Anterior">
                                <span aria-hidden="true">&lsaquo;</span>
                            </a>
                        </li>
                        <li class="page-item <?= ($pagina === 1) ? 'active' : '' ?>">
                            <a class="page-link" href="?page=ListarContas&pagina=1<?= $qs ?>">1</a>
                        </li>
                        <?php if ($inicioPag > 2): ?>
                            <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                        <?php endif; ?>
                        <?php for ($i = $inicioPag; $i <= $fimPag; $i++): ?>
                            <li class="page-item <?= ($pagina === $i) ? 'active' : '' ?>">
                                <a class="page-link" href="?page=ListarContas&pagina=<?= $i . $qs ?>"><?= $i ?></a>
                            </li>
                        <?php endfor; ?>
                        <?php if ($fimPag < $totalPaginas - 1): ?>
                            <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                        <?php endif; ?>
                        <li class="page-item <?= ($pagina === $totalPaginas) ? 'active' : '' ?>">
                            <a class="page-link" href="?page=ListarContas&pagina=<?= $totalPaginas . $qs ?>"><?= $totalPaginas ?></a>
                        </li>
                        <li class="page-item <?= ($pagina >= $totalPaginas) ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=ListarContas&pagina=<?= min($totalPaginas, $pagina + 1) . $qs ?>" aria-label="Próxima">
                                <span aria-hidden="true">&rsaquo;</span>
                            </a>
                        </li>
                    </ul>
                </nav>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal de Cadastro -->
<div class="modal fade" id="addRowModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="fas fa-plus-circle text-primary me-2"></i>Nova Conta
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <form action="cadastrarConta.php" method="POST" enctype="multipart/form-data">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="nome" class="form-label small fw-semibold text-muted mb-1">Nome da Conta</label>
                            <input id="nome" name="nome" type="text" class="form-control" placeholder="Ex: Caixa Loja, Banco Inter, Nubank..." required />
                        </div>
                        <div class="col-md-6">
                            <label for="tipo" class="form-label small fw-semibold text-muted mb-1">Tipo</label>
                            <select class="form-select" id="tipo" name="tipo" required>
                                <option value="">Selecione</option>
                                <option value="Conta Corrente">Conta Corrente</option>
                                <option value="Conta Poupança">Conta Poupança</option>
                                <option value="Em Caixa">Em Caixa</option>
                                <option value="Máquina de Cartão">Máquina de Cartão</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="saldo" class="form-label small fw-semibold text-muted mb-1">Saldo Inicial (R$)</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light fw-bold text-muted">R$</span>
                                <input id="saldo" type="number" step="0.01" class="form-control fw-bold" name="saldo" placeholder="0,00" required />
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer border-0 px-0 pb-0 mt-4">
                        <button type="button" class="btn btn-light btn-round px-3" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary btn-round px-4 fw-semibold">
                            <i class="fas fa-check me-1"></i> Salvar Conta
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modal de Edição -->
<div class="modal fade" id="editContaModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="fas fa-edit text-primary me-2"></i>Editar Conta
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <form id="editForm" action="editarConta.php" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="id" id="contaIDEdit">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="edit_nome" class="form-label small fw-semibold text-muted mb-1">Nome da Conta</label>
                            <input type="text" class="form-control" id="edit_nome" name="nome" required>
                        </div>
                        <div class="col-md-6">
                            <label for="edit_tipo" class="form-label small fw-semibold text-muted mb-1">Tipo</label>
                            <select class="form-select" id="edit_tipo" name="tipo" required>
                                <option value="">Selecione</option>
                                <option value="Conta Corrente">Conta Corrente</option>
                                <option value="Conta Poupança">Conta Poupança</option>
                                <option value="Em Caixa">Em Caixa</option>
                                <option value="Máquina de Cartão">Máquina de Cartão</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="edit_saldo" class="form-label small fw-semibold text-muted mb-1">Saldo Atual (R$)</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light fw-bold text-muted">R$</span>
                                <input type="number" step="0.01" class="form-control bg-light fw-bold" id="edit_saldo" name="saldo" disabled>
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="small text-muted">
                                <i class="fas fa-info-circle me-1 text-primary"></i>O saldo é atualizado automaticamente pelas vendas, lançamentos financeiros e transferências.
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
    .contas-table thead th {
        font-size: 0.72rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #64748b;
        background: #f8fafc;
        border-bottom: 1px solid #e6ecf5;
        padding: 0.8rem 0.9rem;
    }
    .contas-table tbody td {
        padding: 0.85rem 0.9rem;
        border-bottom: 1px solid #f1f5f9;
    }
    .contas-tfoot-row td {
        background: #f8fafc;
        border-top: 1px solid #e6ecf5;
        padding: 0.85rem 0.9rem;
    }
    .contas-id-chip {
        display: inline-block;
        font-size: 0.78rem;
        font-weight: 700;
        color: #334155;
        background: #f1f5f9;
        padding: 3px 8px;
        border-radius: 999px;
    }
    .contas-type-icon {
        width: 34px;
        height: 34px;
        border-radius: 9px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.88rem;
        flex-shrink: 0;
    }
    .contas-bar-track {
        height: 6px;
        border-radius: 999px;
        background: #eef2f7;
        overflow: hidden;
    }
    .contas-bar-fill {
        height: 100%;
        border-radius: 999px;
        background: linear-gradient(90deg, #2563eb 0%, #10b981 100%);
    }
    .contas-action-btn {
        width: 32px;
        height: 32px;
        padding: 0;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    /* Mobile Cards */
    .contas-mobile-list {
        display: flex;
        flex-direction: column;
        gap: 0.8rem;
        background: #f8fafc;
    }
    .contas-mobile-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 0.9rem;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
        display: flex;
        flex-direction: column;
        gap: 0.65rem;
    }
    .contas-mobile-name {
        font-size: 0.95rem;
        font-weight: 700;
        color: #0f172a;
        line-height: 1.25;
        word-break: break-word;
    }
    .contas-mobile-balance-box {
        background: #f8fafc;
        border: 1px solid #eef2f7;
        border-radius: 10px;
        padding: 0.65rem 0.75rem;
    }
    .contas-mobile-saldo {
        font-size: 1.15rem;
        font-weight: 800;
        font-variant-numeric: tabular-nums;
    }

    @media (max-width: 767.98px) {
        .contas-header-actions {
            width: 100%;
            display: grid !important;
            grid-template-columns: 1fr 1fr;
        }
        .contas-header-actions .btn {
            justify-content: center;
            padding-top: 0.5rem;
            padding-bottom: 0.5rem;
        }
    }
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const editButtons = document.querySelectorAll('.open-edit-modal');
    const contaIdEdit = document.getElementById('contaIDEdit');
    const contaNameEdit = document.getElementById('edit_nome');
    const contaTipo = document.getElementById('edit_tipo');
    const contaSaldo = document.getElementById('edit_saldo');

    editButtons.forEach(button => {
        button.addEventListener('click', function () {
            contaIdEdit.value = this.getAttribute('data-id');
            contaNameEdit.value = this.getAttribute('data-nome');
            contaTipo.value = this.getAttribute('data-tipo');
            contaSaldo.value = this.getAttribute('data-saldo');
        });
    });
});
</script>
