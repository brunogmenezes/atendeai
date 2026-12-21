<?php
include("config.php");
include("funcoes.php");
require_once 'auth.php';
verificarSessao();

$limite = 10;
$totalQuerys = (int)(contarTransferencias() ?? 0);
$totalPaginas = max(1, (int)ceil($totalQuerys / $limite));
$pagina = max(1, min($totalPaginas, (int)($_GET['pagina'] ?? 1)));
$offset = ($pagina - 1) * $limite;

$querys = buscarTransferencias($limite, $offset) ?: [];
$registroInicio = $totalQuerys > 0 ? ($offset + 1) : 0;
$registroFim = min($offset + $limite, $totalQuerys);

// Contas e saldos atuais
$contasLista = buscarTodasContasFinanceiro() ?: [];
$saldoTotalContas = 0.0;
foreach ($contasLista as $c) {
    $saldoTotalContas += (float)($c['saldo'] ?? 0);
}

// Resumo de transferências (mês atual e total histórico)
$totalMesValor = 0.0;
$totalMesQtd = 0;
$totalHistoricoValor = 0.0;
try {
    $inicioMes = date('Y-m-01');
    $proximoMes = date('Y-m-01', strtotime('+1 month'));

    $stmtResumo = $pdo->prepare("
        SELECT
            COALESCE(SUM(valor), 0) AS total_historico,
            COALESCE(SUM(CASE WHEN data_lancamento >= :inicio_mes AND data_lancamento < :proximo_mes THEN valor ELSE 0 END), 0) AS total_mes,
            COALESCE(SUM(CASE WHEN data_lancamento >= :inicio_mes AND data_lancamento < :proximo_mes THEN 1 ELSE 0 END), 0) AS qtd_mes
        FROM transferencias
    ");
    $stmtResumo->execute([
        ':inicio_mes' => $inicioMes,
        ':proximo_mes' => $proximoMes
    ]);
    $resResumo = $stmtResumo->fetch(PDO::FETCH_ASSOC) ?: [];
    $totalHistoricoValor = (float)($resResumo['total_historico'] ?? 0);
    $totalMesValor = (float)($resResumo['total_mes'] ?? 0);
    $totalMesQtd = (int)($resResumo['qtd_mes'] ?? 0);
} catch (Throwable $e) {
    // Segue sem interromper a página
}

$mesesPt = [
    1 => 'Janeiro', 2 => 'Fevereiro', 3 => 'Março', 4 => 'Abril',
    5 => 'Maio', 6 => 'Junho', 7 => 'Julho', 8 => 'Agosto',
    9 => 'Setembro', 10 => 'Outubro', 11 => 'Novembro', 12 => 'Dezembro'
];
$mesAtualLabel = ($mesesPt[(int)date('n')] ?? date('m')) . ' ' . date('Y');
?>

<div class="exec-dashboard transf-page">
    <!-- Cabeçalho Executivo -->
    <div class="exec-header">
        <div>
            <h2 class="exec-header-title">Transferências entre Contas</h2>
            <p class="exec-header-subtitle">Movimente saldos entre bancos e caixa com atualização automática</p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2 transf-header-actions">
            <button type="button" class="btn btn-primary btn-round btn-sm px-3 fw-semibold" data-bs-toggle="modal" data-bs-target="#addRowModal">
                <i class="fas fa-exchange-alt me-1"></i> Nova Transferência
            </button>
        </div>
    </div>

    <!-- KPIs Executivos -->
    <div class="dash-section-label">Resumo Financeiro</div>
    <div class="row g-3 mb-2">
        <div class="col-sm-6 col-lg-4">
            <div class="card kpi-card kpi-card--hero">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Saldo Total em Contas</span>
                        <span class="kpi-icon-badge"><i class="fas fa-wallet"></i></span>
                    </div>
                    <div class="kpi-value">R$ <?= number_format($saldoTotalContas, 2, ',', '.') ?></div>
                    <p class="kpi-meta">
                        <span><?= count($contasLista) ?> <?= count($contasLista) === 1 ? 'conta cadastrada' : 'contas cadastradas' ?></span>
                    </p>
                </div>
            </div>
        </div>

        <div class="col-sm-6 col-lg-4">
            <div class="card kpi-card kpi-card--accent-blue">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Movimentado no Mês</span>
                        <span class="kpi-icon-badge kpi-icon--blue"><i class="fas fa-exchange-alt"></i></span>
                    </div>
                    <div class="kpi-value">R$ <?= number_format($totalMesValor, 2, ',', '.') ?></div>
                    <p class="kpi-meta">
                        <span><?= $totalMesQtd ?> <?= $totalMesQtd === 1 ? 'transferência' : 'transferências' ?> em <?= htmlspecialchars($mesAtualLabel) ?></span>
                    </p>
                </div>
            </div>
        </div>

        <div class="col-sm-12 col-lg-4">
            <div class="card kpi-card kpi-card--accent-green">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Total Histórico</span>
                        <span class="kpi-icon-badge kpi-icon--green"><i class="fas fa-history"></i></span>
                    </div>
                    <div class="kpi-value"><?= number_format($totalQuerys, 0, ',', '.') ?> <small>lançamentos</small></div>
                    <p class="kpi-meta">
                        <span>Volume total: R$ <?= number_format($totalHistoricoValor, 2, ',', '.') ?></span>
                    </p>
                </div>
            </div>
        </div>
    </div>

    <!-- Saldos Atuais por Conta -->
    <?php if (!empty($contasLista)): ?>
    <div class="dash-section-label">Saldos Atuais por Conta</div>
    <div class="row g-2 mb-2">
        <?php foreach ($contasLista as $conta):
            $saldoConta = (float)($conta['saldo'] ?? 0);
        ?>
            <div class="col-6 col-md-4 col-xl-3">
                <div class="card transf-conta-card h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center gap-2 mb-1">
                            <span class="transf-conta-icon"><i class="fas fa-university"></i></span>
                            <span class="transf-conta-nome" title="<?= htmlspecialchars($conta['nome']) ?>">
                                <?= htmlspecialchars($conta['nome']) ?>
                            </span>
                        </div>
                        <div class="transf-conta-saldo <?= $saldoConta < 0 ? 'text-danger' : 'text-dark' ?>">
                            R$ <?= number_format($saldoConta, 2, ',', '.') ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Histórico de Transferências -->
    <div class="dash-section-label">Histórico de Movimentações</div>
    <div class="card chart-card">
        <div class="card-header">
            <div class="chart-title-group">
                <span class="chart-title-icon kpi-icon--blue"><i class="fas fa-random"></i></span>
                <div>
                    <h5 class="chart-title-text">Transferências Realizadas</h5>
                    <p class="chart-subtitle-text">
                        <?= $totalQuerys ?> <?= $totalQuerys === 1 ? 'registro no histórico' : 'registros no histórico' ?>
                    </p>
                </div>
            </div>
        </div>

        <div class="card-body p-0">
            <!-- Visualização Mobile (Cards) -->
            <div class="d-md-none p-3 transf-mobile-list">
                <?php if ($querys): ?>
                    <?php foreach ($querys as $query): ?>
                        <div class="transf-mobile-card">
                            <div class="d-flex align-items-center justify-content-between gap-2">
                                <span class="transf-id-chip">#<?= (int)$query['id'] ?></span>
                                <span class="small text-muted">
                                    <i class="far fa-calendar-alt me-1"></i><?= date('d/m/Y', strtotime($query['data_lancamento'])) ?>
                                </span>
                            </div>

                            <div class="transf-route-box">
                                <span class="transf-account-tag transf-account-tag--origin">
                                    <?= htmlspecialchars($query['nome_conta_origem']) ?>
                                </span>
                                <i class="fas fa-arrow-right transf-route-arrow"></i>
                                <span class="transf-account-tag transf-account-tag--dest">
                                    <?= htmlspecialchars($query['nome_conta_destino']) ?>
                                </span>
                            </div>

                            <div class="d-flex align-items-center justify-content-between gap-2 pt-2 border-top">
                                <div class="transf-mobile-val">
                                    R$ <?= number_format((float)$query['valor'], 2, ',', '.') ?>
                                </div>
                                <button type="button"
                                        class="btn btn-outline-danger btn-sm fw-semibold open-delete-modal"
                                        data-id="<?= (int)$query['id'] ?>"
                                        data-id-conta-origem="<?= (int)$query['id_conta_origem'] ?>"
                                        data-id-conta-destino="<?= (int)$query['id_conta_destino'] ?>"
                                        data-valor="<?= htmlspecialchars((string)$query['valor']) ?>"
                                        data-origem-nome="<?= htmlspecialchars($query['nome_conta_origem']) ?>"
                                        data-destino-nome="<?= htmlspecialchars($query['nome_conta_destino']) ?>"
                                        data-bs-toggle="modal"
                                        data-bs-target="#confirmDeleteModal">
                                    <i class="fas fa-trash-alt me-1"></i> Excluir
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="text-center py-5 text-muted">
                        <i class="fas fa-exchange-alt fa-2x mb-2 opacity-50 d-block"></i>
                        Nenhuma transferência registrada ainda.
                    </div>
                <?php endif; ?>
            </div>

            <!-- Visualização Desktop / Tablet (Tabela) -->
            <div class="table-responsive d-none d-md-block">
                <table id="add-row" class="table table-hover align-middle mb-0 transf-table">
                    <thead>
                        <tr>
                            <th style="width: 85px">ID</th>
                            <th>Origem &rarr; Destino</th>
                            <th class="text-end" style="width: 180px">Valor</th>
                            <th class="text-center" style="width: 150px">Data</th>
                            <th class="text-center" style="width: 90px">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($querys): ?>
                            <?php foreach ($querys as $query): ?>
                                <tr>
                                    <td><span class="transf-id-chip">#<?= (int)$query['id'] ?></span></td>
                                    <td>
                                        <div class="d-inline-flex flex-wrap align-items-center gap-2">
                                            <span class="transf-account-tag transf-account-tag--origin">
                                                <?= htmlspecialchars($query['nome_conta_origem']) ?>
                                            </span>
                                            <i class="fas fa-arrow-right transf-route-arrow"></i>
                                            <span class="transf-account-tag transf-account-tag--dest">
                                                <?= htmlspecialchars($query['nome_conta_destino']) ?>
                                            </span>
                                        </div>
                                    </td>
                                    <td class="text-end fw-bold text-primary" style="font-variant-numeric: tabular-nums;">
                                        R$ <?= number_format((float)$query['valor'], 2, ',', '.') ?>
                                    </td>
                                    <td class="text-center small text-muted" style="font-variant-numeric: tabular-nums;">
                                        <?= date('d/m/Y', strtotime($query['data_lancamento'])) ?>
                                    </td>
                                    <td class="text-center">
                                        <button type="button"
                                                class="btn btn-sm btn-outline-danger transf-action-btn open-delete-modal"
                                                data-id="<?= (int)$query['id'] ?>"
                                                data-id-conta-origem="<?= (int)$query['id_conta_origem'] ?>"
                                                data-id-conta-destino="<?= (int)$query['id_conta_destino'] ?>"
                                                data-valor="<?= htmlspecialchars((string)$query['valor']) ?>"
                                                data-origem-nome="<?= htmlspecialchars($query['nome_conta_origem']) ?>"
                                                data-destino-nome="<?= htmlspecialchars($query['nome_conta_destino']) ?>"
                                                data-bs-toggle="modal"
                                                data-bs-target="#confirmDeleteModal"
                                                title="Excluir transferência e estornar saldos">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" class="text-center py-5 text-muted">
                                    <i class="fas fa-exchange-alt fa-2x mb-2 opacity-50 d-block"></i>
                                    Nenhuma transferência registrada ainda.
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
            ?>
            <div class="card-footer d-flex flex-column flex-md-row align-items-center justify-content-between gap-2">
                <div class="text-muted small text-center text-md-start">
                    Mostrando <strong><?= $registroInicio ?>–<?= $registroFim ?></strong> de <strong><?= $totalQuerys ?></strong> transferências
                    <span class="ms-1">(Página <?= $pagina ?> de <?= $totalPaginas ?>)</span>
                </div>
                <nav aria-label="Paginação de transferências">
                    <ul class="pagination pg-primary mb-0 flex-wrap justify-content-center justify-content-md-end">
                        <li class="page-item <?= ($pagina <= 1) ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=ListarTransferencias&pagina=<?= max(1, $pagina - 1) ?>" aria-label="Anterior">
                                <span aria-hidden="true">&lsaquo;</span>
                            </a>
                        </li>
                        <li class="page-item <?= ($pagina === 1) ? 'active' : '' ?>">
                            <a class="page-link" href="?page=ListarTransferencias&pagina=1">1</a>
                        </li>
                        <?php if ($inicioPag > 2): ?>
                            <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                        <?php endif; ?>
                        <?php for ($i = $inicioPag; $i <= $fimPag; $i++): ?>
                            <li class="page-item <?= ($pagina === $i) ? 'active' : '' ?>">
                                <a class="page-link" href="?page=ListarTransferencias&pagina=<?= $i ?>"><?= $i ?></a>
                            </li>
                        <?php endfor; ?>
                        <?php if ($fimPag < $totalPaginas - 1): ?>
                            <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                        <?php endif; ?>
                        <li class="page-item <?= ($pagina === $totalPaginas) ? 'active' : '' ?>">
                            <a class="page-link" href="?page=ListarTransferencias&pagina=<?= $totalPaginas ?>"><?= $totalPaginas ?></a>
                        </li>
                        <li class="page-item <?= ($pagina >= $totalPaginas) ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=ListarTransferencias&pagina=<?= min($totalPaginas, $pagina + 1) ?>" aria-label="Próxima">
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
                <h5 class="modal-title text-danger fw-bold"><i class="fas fa-exclamation-triangle me-2"></i>Excluir Transferência?</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2">Os saldos das contas envolvidas serão revertidos automaticamente.</p>
                <div id="deleteResumoTransferencia" class="p-2 rounded bg-light border small fw-semibold text-dark"></div>
            </div>
            <div class="modal-footer border-0">
                <form id="deleteForm" action="formExcluir.php" method="POST">
                    <input type="hidden" name="id" id="idTransferencia">
                    <input type="hidden" name="funcao" value="ExcluirTransferencia">
                    <input type="hidden" name="tabela" value="transferencias">
                    <input type="hidden" name="page" value="ListarTransferencias">
                    <input type="hidden" name="id_conta_origem" id="id_conta_origem">
                    <input type="hidden" name="id_conta_destino" id="id_conta_destino">
                    <input type="hidden" name="valor" id="valor">
                    <button type="submit" class="btn btn-danger btn-round btn-sm px-3">Sim, Excluir</button>
                </form>
                <button type="button" class="btn btn-light btn-round btn-sm px-3" data-bs-dismiss="modal">Cancelar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal de Nova Transferência -->
<div class="modal fade" id="addRowModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="fas fa-exchange-alt text-primary me-2"></i>Nova Transferência
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <form id="formTransferencia" action="cadastrarTransferencias.php" method="POST" enctype="multipart/form-data">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="cadastro_id_conta_origem" class="form-label small fw-semibold text-muted mb-1">Conta de Origem (sai o valor)</label>
                            <select class="form-select" id="cadastro_id_conta_origem" name="cadastro_id_conta_origem" required>
                                <option value="">Selecione a conta de origem</option>
                                <?php foreach ($contasLista as $conta): ?>
                                    <option value="<?= (int)$conta['id'] ?>">
                                        <?= htmlspecialchars($conta['nome']) ?> — R$ <?= number_format((float)($conta['saldo'] ?? 0), 2, ',', '.') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-12 text-center my-0">
                            <button type="button" id="btnInverterContas" class="btn btn-outline-secondary btn-sm btn-round px-3" title="Inverter conta de origem e destino">
                                <i class="fas fa-exchange-alt fa-rotate-90 me-1"></i> Inverter contas
                            </button>
                        </div>

                        <div class="col-12">
                            <label for="cadastro_id_conta_destino" class="form-label small fw-semibold text-muted mb-1">Conta de Destino (entra o valor)</label>
                            <select class="form-select" id="cadastro_id_conta_destino" name="cadastro_id_conta_destino" required>
                                <option value="">Selecione a conta de destino</option>
                                <?php foreach ($contasLista as $conta): ?>
                                    <option value="<?= (int)$conta['id'] ?>">
                                        <?= htmlspecialchars($conta['nome']) ?> — R$ <?= number_format((float)($conta['saldo'] ?? 0), 2, ',', '.') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-12">
                            <label for="cadastro_valor" class="form-label small fw-semibold text-muted mb-1">Valor da Transferência (R$)</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light fw-bold text-muted">R$</span>
                                <input id="cadastro_valor" type="number" step="0.01" min="0.01" class="form-control fw-bold" name="cadastro_valor" placeholder="0,00" required />
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer border-0 px-0 pb-0 mt-4">
                        <button type="button" class="btn btn-light btn-round px-3" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary btn-round px-4 fw-semibold">
                            <i class="fas fa-check me-1"></i> Confirmar Transferência
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<style>
    .transf-conta-card {
        border-radius: 12px;
        border: 1px solid #e6ecf5;
        background: #ffffff;
    }
    .transf-conta-card .card-body {
        padding: 0.75rem 0.9rem;
    }
    .transf-conta-icon {
        width: 26px;
        height: 26px;
        border-radius: 7px;
        background: rgba(37, 99, 235, 0.1);
        color: #2563eb;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.75rem;
        flex-shrink: 0;
    }
    .transf-conta-nome {
        font-size: 0.78rem;
        font-weight: 600;
        color: #475569;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .transf-conta-saldo {
        font-size: 1.05rem;
        font-weight: 700;
        font-variant-numeric: tabular-nums;
    }

    .transf-table thead th {
        font-size: 0.72rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #64748b;
        background: #f8fafc;
        border-bottom: 1px solid #e6ecf5;
        padding: 0.8rem 0.9rem;
    }
    .transf-table tbody td {
        padding: 0.85rem 0.9rem;
        border-bottom: 1px solid #f1f5f9;
    }
    .transf-id-chip {
        display: inline-block;
        font-size: 0.78rem;
        font-weight: 700;
        color: #334155;
        background: #f1f5f9;
        padding: 3px 8px;
        border-radius: 999px;
    }
    .transf-account-tag {
        display: inline-flex;
        align-items: center;
        padding: 0.25rem 0.65rem;
        border-radius: 8px;
        font-size: 0.82rem;
        font-weight: 600;
    }
    .transf-account-tag--origin {
        background: rgba(245, 158, 11, 0.12);
        color: #b45309;
    }
    .transf-account-tag--dest {
        background: rgba(16, 185, 129, 0.12);
        color: #047857;
    }
    .transf-route-arrow {
        color: #94a3b8;
        font-size: 0.78rem;
    }
    .transf-action-btn {
        width: 32px;
        height: 32px;
        padding: 0;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    /* Mobile Cards */
    .transf-mobile-list {
        display: flex;
        flex-direction: column;
        gap: 0.8rem;
        background: #f8fafc;
    }
    .transf-mobile-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 0.9rem;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
        display: flex;
        flex-direction: column;
        gap: 0.65rem;
    }
    .transf-route-box {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.45rem;
        padding: 0.55rem 0.65rem;
        border-radius: 10px;
        background: #f8fafc;
    }
    .transf-mobile-val {
        font-size: 1.15rem;
        font-weight: 800;
        color: #2563eb;
        font-variant-numeric: tabular-nums;
    }

    @media (max-width: 767.98px) {
        .transf-header-actions {
            width: 100%;
        }
        .transf-header-actions .btn {
            width: 100%;
            padding-top: 0.55rem;
            padding-bottom: 0.55rem;
        }
    }
</style>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const form = document.getElementById('formTransferencia');
        const origem = document.getElementById('cadastro_id_conta_origem');
        const destino = document.getElementById('cadastro_id_conta_destino');
        const valor = document.getElementById('cadastro_valor');
        const btnInverter = document.getElementById('btnInverterContas');

        if (btnInverter && origem && destino) {
            btnInverter.addEventListener('click', function () {
                const tmp = origem.value;
                origem.value = destino.value;
                destino.value = tmp;
            });
        }

        if (form) {
            form.addEventListener('submit', function (e) {
                let erros = [];

                if (!origem.value || !destino.value) {
                    erros.push('Selecione as contas de origem e destino.');
                } else if (origem.value === destino.value) {
                    erros.push('A conta de origem e destino não podem ser iguais.');
                }

                if (parseFloat(valor.value) <= 0 || isNaN(parseFloat(valor.value))) {
                    erros.push('O valor da transferência deve ser maior que zero.');
                }

                if (erros.length > 0) {
                    e.preventDefault();
                    if (window.atendeAlert) {
                        window.atendeAlert({
                            type: 'danger',
                            title: 'Atenção',
                            message: erros.join(' ')
                        });
                    } else if (window.$ && $.notify) {
                        $.notify({
                            icon: 'fas fa-exclamation-triangle',
                            title: 'Atenção',
                            message: erros.join('<br>')
                        }, {
                            type: 'danger',
                            placement: { from: 'top', align: 'right' },
                            time: 3000
                        });
                    }
                }
            });
        }

        const deleteButtons = document.querySelectorAll('.open-delete-modal');
        const idTransferenciaInput = document.getElementById('idTransferencia');
        const idContaOrigemInput = document.getElementById('id_conta_origem');
        const idContaDestinoInput = document.getElementById('id_conta_destino');
        const valorLancamentoInput = document.getElementById('valor');
        const resumoDeleteEl = document.getElementById('deleteResumoTransferencia');

        deleteButtons.forEach(button => {
            button.addEventListener('click', function () {
                const idTransferencia = this.getAttribute('data-id');
                const idContaOrigem = this.getAttribute('data-id-conta-origem');
                const idContaDestino = this.getAttribute('data-id-conta-destino');
                const valorTransferencia = this.getAttribute('data-valor');
                const origemNome = this.getAttribute('data-origem-nome') || '';
                const destinoNome = this.getAttribute('data-destino-nome') || '';

                idTransferenciaInput.value = idTransferencia;
                idContaOrigemInput.value = idContaOrigem;
                idContaDestinoInput.value = idContaDestino;
                valorLancamentoInput.value = valorTransferencia;

                if (resumoDeleteEl) {
                    const valFmt = Number(valorTransferencia || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
                    resumoDeleteEl.textContent = `#${idTransferencia}: ${origemNome} → ${destinoNome} (${valFmt})`;
                }
            });
        });
    });
</script>
