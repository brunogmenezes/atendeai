<?php
include("config.php");
include("funcoes.php");
require_once 'auth.php';
verificarSessao();

$filtro = trim((string)($_GET['filtro'] ?? ''));
if ($filtro !== '' && $filtro !== 'nome') {
    $filtro = '';
}
$valorBusca = trim((string)($_GET['valor'] ?? ''));
$filtroEfetivo = ($valorBusca !== '' && $filtro === '') ? 'nome' : $filtro;

$limite = 10;
$totalTipoPagamento = (int)(contarTipoPagamento($filtroEfetivo, $valorBusca) ?? 0);
$totalPaginas = max(1, (int)ceil($totalTipoPagamento / $limite));
$pagina = max(1, min($totalPaginas, (int)($_GET['pagina'] ?? 1)));
$offset = ($pagina - 1) * $limite;

$tipoPagamentos = buscarTipoPagamento($filtroEfetivo, $valorBusca, $limite, $offset) ?: [];
$registroInicio = $totalTipoPagamento > 0 ? ($offset + 1) : 0;
$registroFim = min($offset + $limite, $totalTipoPagamento);

// Carrega todas as contas uma única vez e indexa por ID (elimina queries N+1)
$contasLista = buscarTodasContasFinanceiro() ?: [];
$contasPorId = [];
foreach ($contasLista as $c) {
    $contasPorId[(int)$c['id']] = $c;
}

// Estatísticas gerais
$totalGeralTipos = (int)(contarTipoPagamento('', '') ?? 0);
$contasVinculadasSet = [];
try {
    $stmtVinc = $pdo->query("SELECT DISTINCT conta FROM tipopagamento WHERE conta IS NOT NULL");
    if ($stmtVinc) {
        $contasVinculadasSet = $stmtVinc->fetchAll(PDO::FETCH_COLUMN);
    }
} catch (Throwable $e) {
    // Segue sem interromper
}

function obterVisualTipoPagamento(string $nome): array
{
    $n = mb_strtolower($nome);
    if (strpos($n, 'pix') !== false) {
        return ['icon' => 'fas fa-qrcode', 'iconClass' => 'kpi-icon--cyan'];
    }
    if (strpos($n, 'dinheiro') !== false || strpos($n, 'espécie') !== false || strpos($n, 'especie') !== false) {
        return ['icon' => 'fas fa-money-bill-wave', 'iconClass' => 'kpi-icon--green'];
    }
    if (strpos($n, 'crédito') !== false || strpos($n, 'credito') !== false) {
        return ['icon' => 'fas fa-credit-card', 'iconClass' => 'kpi-icon--purple'];
    }
    if (strpos($n, 'débito') !== false || strpos($n, 'debito') !== false) {
        return ['icon' => 'far fa-credit-card', 'iconClass' => 'kpi-icon--blue'];
    }
    return ['icon' => 'fas fa-wallet', 'iconClass' => 'kpi-icon--amber'];
}
?>

<div class="exec-dashboard pgmt-page">
    <!-- Cabeçalho Executivo -->
    <div class="exec-header">
        <div>
            <h2 class="exec-header-title">Configurações de Pagamento</h2>
            <p class="exec-header-subtitle">Defina as formas de pagamento aceitas no PDV e a conta de destino de cada uma</p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2 pgmt-header-actions">
            <a href="index.php?page=ListarContas" class="btn btn-outline-secondary btn-round btn-sm px-3 fw-semibold">
                <i class="fas fa-university me-1"></i> Minhas Contas
            </a>
            <button type="button" class="btn btn-primary btn-round btn-sm px-3 fw-semibold" data-bs-toggle="modal" data-bs-target="#addRowModal">
                <i class="fa fa-plus me-1"></i> Novo Tipo
            </button>
        </div>
    </div>

    <!-- KPIs -->
    <div class="dash-section-label">Resumo de Meios de Pagamento</div>
    <div class="row g-2 g-md-3 mb-2">
        <div class="col-12 col-md-4">
            <div class="card kpi-card kpi-card--hero">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Formas Cadastradas</span>
                        <span class="kpi-icon-badge"><i class="fas fa-credit-card"></i></span>
                    </div>
                    <div class="kpi-value"><?= $totalGeralTipos ?> <small style="color:rgba(226,232,240,0.8);"><?= $totalGeralTipos === 1 ? 'meio' : 'meios' ?></small></div>
                    <p class="kpi-meta"><span>Disponíveis no caixa (PDV)</span></p>
                </div>
            </div>
        </div>

        <div class="col-6 col-md-4">
            <div class="card kpi-card kpi-card--accent-blue">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Contas Vinculadas</span>
                        <span class="kpi-icon-badge kpi-icon--blue"><i class="fas fa-university"></i></span>
                    </div>
                    <div class="kpi-value"><?= count($contasVinculadasSet) ?> <small>de <?= count($contasLista) ?></small></div>
                    <p class="kpi-meta"><span>Recebendo lançamentos</span></p>
                </div>
            </div>
        </div>

        <div class="col-6 col-md-4">
            <div class="card kpi-card kpi-card--accent-green">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Integração PDV</span>
                        <span class="kpi-icon-badge kpi-icon--green"><i class="fas fa-check-circle"></i></span>
                    </div>
                    <div class="kpi-value text-success">Ativa</div>
                    <p class="kpi-meta"><span>Crédito automático na conta</span></p>
                </div>
            </div>
        </div>
    </div>

    <!-- Lista de Tipos de Pagamento -->
    <div class="dash-section-label">Meios Configurados</div>
    <div class="card chart-card">
        <div class="card-header">
            <div class="chart-title-group">
                <span class="chart-title-icon kpi-icon--blue"><i class="fas fa-cash-register"></i></span>
                <div>
                    <h5 class="chart-title-text">Tipos de Pagamento</h5>
                    <p class="chart-subtitle-text">
                        <?= $totalTipoPagamento ?> <?= $totalTipoPagamento === 1 ? 'registro encontrado' : 'registros encontrados' ?>
                    </p>
                </div>
            </div>
        </div>

        <div class="card-body p-0">
            <!-- Barra de Busca -->
            <div class="p-3 border-bottom" style="background: #f8fafc;">
                <form method="GET" action="index.php" class="row g-2 align-items-center">
                    <input type="hidden" name="page" value="ListarTipoPagamento">
                    <input type="hidden" name="filtro" value="nome">
                    <input type="hidden" name="pagina" value="1">
                    <div class="col-12 col-md-6 col-lg-5">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white border-end-0 text-muted"><i class="fas fa-search"></i></span>
                            <input type="search" name="valor" class="form-control border-start-0" placeholder="Buscar forma de pagamento..." value="<?= htmlspecialchars($valorBusca) ?>">
                            <button type="submit" class="btn btn-primary px-3 fw-semibold">Buscar</button>
                        </div>
                    </div>
                    <?php if ($valorBusca !== ''): ?>
                        <div class="col-12 col-md d-flex align-items-center justify-content-between justify-content-md-end gap-2">
                            <span class="small text-muted">
                                <?= $totalTipoPagamento ?> <?= $totalTipoPagamento === 1 ? 'resultado' : 'resultados' ?> para "<strong><?= htmlspecialchars($valorBusca) ?></strong>"
                            </span>
                            <a href="?page=ListarTipoPagamento" class="btn btn-outline-secondary btn-round btn-sm px-3">
                                <i class="fas fa-times me-1"></i> Limpar
                            </a>
                        </div>
                    <?php endif; ?>
                </form>
            </div>

            <!-- Visualização Mobile (Cards) -->
            <div class="d-md-none p-3 pgmt-mobile-list">
                <?php if ($tipoPagamentos): ?>
                    <?php foreach ($tipoPagamentos as $tp):
                        $contaId = (int)($tp['conta'] ?? 0);
                        $contaObj = $contasPorId[$contaId] ?? null;
                        $nomeConta = $contaObj ? (string)$contaObj['nome'] : 'Conta não vinculada';
                        $visual = obterVisualTipoPagamento((string)$tp['nome']);
                        $dataRef = !empty($tp['data_atualizacao']) ? $tp['data_atualizacao'] : ($contaObj['data_atualizacao'] ?? null);
                        $dataFmt = $dataRef ? date('d/m/Y H:i', strtotime($dataRef)) : '—';
                    ?>
                        <div class="pgmt-mobile-card">
                            <div class="d-flex align-items-start justify-content-between gap-2">
                                <div class="d-flex align-items-center gap-2" style="min-width:0;">
                                    <span class="pgmt-type-icon <?= $visual['iconClass'] ?>">
                                        <i class="<?= $visual['icon'] ?>"></i>
                                    </span>
                                    <div style="min-width:0;">
                                        <div class="pgmt-mobile-name"><?= htmlspecialchars($tp['nome']) ?></div>
                                        <div class="small text-muted">Atualizado em <?= $dataFmt ?></div>
                                    </div>
                                </div>
                                <span class="pgmt-id-chip">#<?= (int)$tp['id'] ?></span>
                            </div>

                            <div class="pgmt-mobile-dest">
                                <span class="small text-muted">Conta de destino:</span>
                                <span class="kpi-pill <?= $contaObj ? 'kpi-pill--info' : 'kpi-pill--warning' ?>">
                                    <i class="fas fa-university"></i> <?= htmlspecialchars($nomeConta) ?>
                                </span>
                            </div>

                            <div class="pgmt-mobile-actions">
                                <button type="button"
                                        class="btn btn-outline-primary btn-sm fw-semibold open-edit-modal"
                                        data-id="<?= (int)$tp['id'] ?>"
                                        data-nome="<?= htmlspecialchars($tp['nome']) ?>"
                                        data-conta="<?= $contaId ?>"
                                        data-bs-toggle="modal"
                                        data-bs-target="#editTipoPagamentoModal">
                                    <i class="fa fa-edit me-1"></i> Editar
                                </button>
                                <button type="button"
                                        class="btn btn-outline-danger btn-sm fw-semibold open-delete-modal"
                                        data-id="<?= (int)$tp['id'] ?>"
                                        data-nome="<?= htmlspecialchars($tp['nome']) ?>"
                                        data-bs-toggle="modal"
                                        data-bs-target="#confirmDeleteModal">
                                    <i class="fas fa-trash-alt me-1"></i> Excluir
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="text-center py-5 text-muted">
                        <i class="fas fa-credit-card fa-2x mb-2 opacity-50 d-block"></i>
                        Nenhum tipo de pagamento encontrado.
                    </div>
                <?php endif; ?>
            </div>

            <!-- Visualização Desktop / Tablet (Tabela) -->
            <div class="table-responsive d-none d-md-block">
                <table id="add-row" class="table table-hover align-middle mb-0 pgmt-table">
                    <thead>
                        <tr>
                            <th style="width: 80px">ID</th>
                            <th>Forma de Pagamento</th>
                            <th style="width: 240px">Conta de Destino</th>
                            <th class="text-center" style="width: 170px">Última Alteração</th>
                            <th class="text-center" style="width: 110px">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($tipoPagamentos): ?>
                            <?php foreach ($tipoPagamentos as $tp):
                                $contaId = (int)($tp['conta'] ?? 0);
                                $contaObj = $contasPorId[$contaId] ?? null;
                                $nomeConta = $contaObj ? (string)$contaObj['nome'] : 'Conta não vinculada';
                                $visual = obterVisualTipoPagamento((string)$tp['nome']);
                                $dataRef = !empty($tp['data_atualizacao']) ? $tp['data_atualizacao'] : ($contaObj['data_atualizacao'] ?? null);
                                $dataFmt = $dataRef ? date('d/m/Y H:i', strtotime($dataRef)) : '—';
                            ?>
                                <tr>
                                    <td><span class="pgmt-id-chip">#<?= (int)$tp['id'] ?></span></td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="pgmt-type-icon <?= $visual['iconClass'] ?>">
                                                <i class="<?= $visual['icon'] ?>"></i>
                                            </span>
                                            <span class="fw-bold text-dark"><?= htmlspecialchars($tp['nome']) ?></span>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="kpi-pill <?= $contaObj ? 'kpi-pill--info' : 'kpi-pill--warning' ?>">
                                            <i class="fas fa-university"></i> <?= htmlspecialchars($nomeConta) ?>
                                        </span>
                                    </td>
                                    <td class="text-center small text-muted" style="font-variant-numeric: tabular-nums;">
                                        <?= $dataFmt ?>
                                    </td>
                                    <td class="text-center">
                                        <div class="d-inline-flex align-items-center gap-1">
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-primary pgmt-action-btn open-edit-modal"
                                                    data-id="<?= (int)$tp['id'] ?>"
                                                    data-nome="<?= htmlspecialchars($tp['nome']) ?>"
                                                    data-conta="<?= $contaId ?>"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#editTipoPagamentoModal"
                                                    title="Editar tipo de pagamento">
                                                <i class="fa fa-edit"></i>
                                            </button>
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-danger pgmt-action-btn open-delete-modal"
                                                    data-id="<?= (int)$tp['id'] ?>"
                                                    data-nome="<?= htmlspecialchars($tp['nome']) ?>"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#confirmDeleteModal"
                                                    title="Excluir tipo de pagamento">
                                                <i class="fas fa-trash-alt"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" class="text-center py-5 text-muted">
                                    <i class="fas fa-credit-card fa-2x mb-2 opacity-50 d-block"></i>
                                    Nenhum tipo de pagamento encontrado.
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
                $qs = '&filtro=' . urlencode($filtro) . '&valor=' . urlencode($valorBusca);
            ?>
            <div class="card-footer d-flex flex-column flex-md-row align-items-center justify-content-between gap-2">
                <div class="text-muted small text-center text-md-start">
                    Mostrando <strong><?= $registroInicio ?>–<?= $registroFim ?></strong> de <strong><?= $totalTipoPagamento ?></strong> tipos
                    <span class="ms-1">(Página <?= $pagina ?> de <?= $totalPaginas ?>)</span>
                </div>
                <nav aria-label="Paginação de tipos de pagamento">
                    <ul class="pagination pg-primary mb-0 flex-wrap justify-content-center justify-content-md-end">
                        <li class="page-item <?= ($pagina <= 1) ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=ListarTipoPagamento&pagina=<?= max(1, $pagina - 1) . $qs ?>" aria-label="Anterior">&lsaquo;</a>
                        </li>
                        <li class="page-item <?= ($pagina === 1) ? 'active' : '' ?>">
                            <a class="page-link" href="?page=ListarTipoPagamento&pagina=1<?= $qs ?>">1</a>
                        </li>
                        <?php if ($inicioPag > 2): ?>
                            <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                        <?php endif; ?>
                        <?php for ($i = $inicioPag; $i <= $fimPag; $i++): ?>
                            <li class="page-item <?= ($pagina === $i) ? 'active' : '' ?>">
                                <a class="page-link" href="?page=ListarTipoPagamento&pagina=<?= $i . $qs ?>"><?= $i ?></a>
                            </li>
                        <?php endfor; ?>
                        <?php if ($fimPag < $totalPaginas - 1): ?>
                            <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                        <?php endif; ?>
                        <li class="page-item <?= ($pagina === $totalPaginas) ? 'active' : '' ?>">
                            <a class="page-link" href="?page=ListarTipoPagamento&pagina=<?= $totalPaginas . $qs ?>"><?= $totalPaginas ?></a>
                        </li>
                        <li class="page-item <?= ($pagina >= $totalPaginas) ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=ListarTipoPagamento&pagina=<?= min($totalPaginas, $pagina + 1) . $qs ?>" aria-label="Próxima">&rsaquo;</a>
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
                <h5 class="modal-title fw-bold text-danger"><i class="fas fa-exclamation-triangle me-2"></i>Excluir Tipo?</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2">Tem certeza de que deseja remover esta forma de pagamento?</p>
                <div id="deletePgmtResumo" class="p-2 rounded bg-light border small fw-semibold text-dark"></div>
            </div>
            <div class="modal-footer border-0">
                <form id="deleteForm" action="excluirTipoPagamento.php" method="POST">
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
                    <i class="fas fa-plus-circle text-primary me-2"></i>Novo Tipo de Pagamento
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <form action="cadastrarTipoPagamento.php" method="POST" enctype="multipart/form-data">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="nome" class="form-label small fw-semibold text-muted mb-1">Nome da Forma de Pagamento</label>
                            <input id="nome" name="nome" type="text" class="form-control" placeholder="Ex: Pix, Dinheiro, Cartão Crédito..." required />
                        </div>
                        <div class="col-12">
                            <label for="conta_add" class="form-label small fw-semibold text-muted mb-1">Conta de Destino</label>
                            <select class="form-select" id="conta_add" name="conta" required>
                                <option value="">Selecione a conta</option>
                                <?php foreach ($contasLista as $contaOpt): ?>
                                    <option value="<?= (int)$contaOpt['id'] ?>"><?= htmlspecialchars($contaOpt['nome']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="small text-muted mt-1">Os recebimentos feitos com esta forma serão creditados nesta conta.</div>
                        </div>
                    </div>
                    <div class="modal-footer border-0 px-0 pb-0 mt-4">
                        <button type="button" class="btn btn-light btn-round px-3" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary btn-round px-4 fw-semibold">
                            <i class="fas fa-check me-1"></i> Salvar
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modal de Edição -->
<div class="modal fade" id="editTipoPagamentoModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="fas fa-edit text-primary me-2"></i>Editar Tipo de Pagamento
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <form id="editForm" action="editarTipoPagamento.php" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="id" id="tipoPagamentoIDEdit">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="edit_nome" class="form-label small fw-semibold text-muted mb-1">Nome da Forma de Pagamento</label>
                            <input type="text" class="form-control" id="edit_nome" name="nome" required>
                        </div>
                        <div class="col-12">
                            <label for="edit_conta" class="form-label small fw-semibold text-muted mb-1">Conta de Destino</label>
                            <select class="form-select" id="edit_conta" name="conta" required>
                                <option value="">Selecione a conta</option>
                                <?php foreach ($contasLista as $contaOpt): ?>
                                    <option value="<?= (int)$contaOpt['id'] ?>"><?= htmlspecialchars($contaOpt['nome']) ?></option>
                                <?php endforeach; ?>
                            </select>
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
    .pgmt-table thead th {
        font-size: 0.72rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #64748b;
        background: #f8fafc;
        border-bottom: 1px solid #e6ecf5;
        padding: 0.8rem 0.9rem;
    }
    .pgmt-table tbody td {
        padding: 0.85rem 0.9rem;
        border-bottom: 1px solid #f1f5f9;
    }
    .pgmt-id-chip {
        display: inline-block;
        font-size: 0.78rem;
        font-weight: 700;
        color: #334155;
        background: #f1f5f9;
        padding: 3px 8px;
        border-radius: 999px;
    }
    .pgmt-type-icon {
        width: 34px;
        height: 34px;
        border-radius: 9px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.88rem;
        flex-shrink: 0;
    }
    .pgmt-action-btn {
        width: 32px;
        height: 32px;
        padding: 0;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    /* Mobile Cards */
    .pgmt-mobile-list {
        display: flex;
        flex-direction: column;
        gap: 0.8rem;
        background: #f8fafc;
    }
    .pgmt-mobile-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 0.9rem;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
        display: flex;
        flex-direction: column;
        gap: 0.65rem;
    }
    .pgmt-mobile-name {
        font-size: 0.95rem;
        font-weight: 700;
        color: #0f172a;
        line-height: 1.25;
        word-break: break-word;
    }
    .pgmt-mobile-dest {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.4rem;
        background: #f8fafc;
        border: 1px solid #eef2f7;
        border-radius: 10px;
        padding: 0.55rem 0.7rem;
    }
    .pgmt-mobile-actions {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 0.45rem;
        padding-top: 0.45rem;
        border-top: 1px solid #f1f5f9;
    }

    @media (max-width: 767.98px) {
        .pgmt-header-actions {
            width: 100%;
            display: grid !important;
            grid-template-columns: auto 1fr;
        }
        .pgmt-header-actions .btn {
            justify-content: center;
            padding-top: 0.5rem;
            padding-bottom: 0.5rem;
        }
        #addRowModal .form-control,
        #addRowModal .form-select,
        #editTipoPagamentoModal .form-control,
        #editTipoPagamentoModal .form-select {
            font-size: 16px;
        }
    }
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // Exclusão
    const deleteButtons = document.querySelectorAll('.open-delete-modal');
    const productIdInput = document.getElementById('productIdToDelete');
    const deleteResumoEl = document.getElementById('deletePgmtResumo');

    deleteButtons.forEach(button => {
        button.addEventListener('click', function () {
            const id = this.getAttribute('data-id');
            const nome = this.getAttribute('data-nome') || '';
            productIdInput.value = id;
            if (deleteResumoEl) {
                deleteResumoEl.textContent = `#${id} — ${nome}`;
            }
        });
    });

    // Edição (corrigido: seleciona corretamente a conta vinculada!)
    const editButtons = document.querySelectorAll('.open-edit-modal');
    const idEdit = document.getElementById('tipoPagamentoIDEdit');
    const nomeEdit = document.getElementById('edit_nome');
    const contaEdit = document.getElementById('edit_conta');

    editButtons.forEach(button => {
        button.addEventListener('click', function () {
            idEdit.value = this.getAttribute('data-id');
            nomeEdit.value = this.getAttribute('data-nome') || '';
            contaEdit.value = this.getAttribute('data-conta') || '';
        });
    });
});
</script>
