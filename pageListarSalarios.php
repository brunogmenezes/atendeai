<?php
include("config.php");
include("funcoes.php");
require_once 'auth.php';
verificarSessao();

$stmtPerfis = $pdo->query("SELECT id, nome FROM perfis ORDER BY nome ASC");
$perfis = $stmtPerfis ? $stmtPerfis->fetchAll(PDO::FETCH_ASSOC) : [];

$valor = trim((string)($_GET['valor'] ?? ''));
$tabela = 'colaboradores';
$tabela2 = 'usuarios';
$limite = 10;

// Busca segura por nome ou username
$whereSql = '';
$paramsBusca = [];
if ($valor !== '') {
    $whereSql = " WHERE (c.nome ILIKE :valor OR COALESCE(u.username, '') ILIKE :valor)";
    $paramsBusca[':valor'] = "%$valor%";
}

$stmtCount = $pdo->prepare("
    SELECT COUNT(*)
    FROM colaboradores c
    LEFT JOIN usuarios u ON c.idusuario = u.id
    $whereSql
");
foreach ($paramsBusca as $k => $v) {
    $stmtCount->bindValue($k, $v, PDO::PARAM_STR);
}
$stmtCount->execute();
$totalColaboradores = (int)$stmtCount->fetchColumn();

$totalPaginas = max(1, (int)ceil($totalColaboradores / $limite));
$pagina = max(1, min($totalPaginas, (int)($_GET['pagina'] ?? 1)));
$offset = ($pagina - 1) * $limite;

$sqlColabs = "
    SELECT c.*, u.username, u.\"isAdmin\", u.perfil_id, p.nome AS perfil_nome
    FROM colaboradores c
    LEFT JOIN usuarios u ON c.idusuario = u.id
    LEFT JOIN perfis p ON u.perfil_id = p.id
    $whereSql
    ORDER BY c.id ASC
    LIMIT :limite OFFSET :offset
";
$stmtColabs = $pdo->prepare($sqlColabs);
foreach ($paramsBusca as $k => $v) {
    $stmtColabs->bindValue($k, $v, PDO::PARAM_STR);
}
$stmtColabs->bindValue(':limite', $limite, PDO::PARAM_INT);
$stmtColabs->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmtColabs->execute();
$colaboradores = $stmtColabs->fetchAll(PDO::FETCH_ASSOC) ?: [];

$registroInicio = $totalColaboradores > 0 ? ($offset + 1) : 0;
$registroFim = min($offset + $limite, $totalColaboradores);

// KPIs globais da equipe
$somaSalarioColaboradores = (float)(BuscarSomaSalarioColaboradores() ?? 0);
$totalEquipeGeral = 0;
$totalAdmins = 0;
try {
    $stmtKpi = $pdo->query("
        SELECT
            COUNT(*) AS total_equipe,
            COALESCE(SUM(CASE WHEN u.\"isAdmin\" = TRUE THEN 1 ELSE 0 END), 0) AS total_admins
        FROM colaboradores c
        LEFT JOIN usuarios u ON c.idusuario = u.id
    ");
    if ($stmtKpi && ($rowKpi = $stmtKpi->fetch(PDO::FETCH_ASSOC))) {
        $totalEquipeGeral = (int)$rowKpi['total_equipe'];
        $totalAdmins = (int)$rowKpi['total_admins'];
    }
} catch (Throwable $e) {
    $totalEquipeGeral = $totalColaboradores;
}
$mediaSalarial = $totalEquipeGeral > 0 ? ($somaSalarioColaboradores / $totalEquipeGeral) : 0.0;
?>

<div class="exec-dashboard colab-page">
    <!-- Cabeçalho Executivo -->
    <div class="exec-header">
        <div>
            <h2 class="exec-header-title">Colaboradores & Folha</h2>
            <p class="exec-header-subtitle">Gerencie equipe, salários, credenciais de acesso e perfis de permissão</p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2 colab-header-actions">
            <a href="index.php?page=ListarPerfis" class="btn btn-outline-secondary btn-round btn-sm px-3 fw-semibold">
                <i class="fas fa-user-shield me-1"></i> Perfis
            </a>
            <button type="button" class="btn btn-primary btn-round btn-sm px-3 fw-semibold" data-bs-toggle="modal" data-bs-target="#addRowModal">
                <i class="fa fa-plus me-1"></i> Novo Colaborador
            </button>
        </div>
    </div>

    <!-- KPIs Executivos -->
    <div class="dash-section-label">Resumo da Equipe</div>
    <div class="row g-2 g-md-3 mb-2">
        <div class="col-12 col-md-4">
            <div class="card kpi-card kpi-card--hero">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Folha Salarial Mensal</span>
                        <span class="kpi-icon-badge"><i class="fas fa-money-check-alt"></i></span>
                    </div>
                    <div class="kpi-value">R$ <?= number_format($somaSalarioColaboradores, 2, ',', '.') ?></div>
                    <p class="kpi-meta">
                        <span><?= $totalEquipeGeral ?> <?= $totalEquipeGeral === 1 ? 'colaborador ativo' : 'colaboradores ativos' ?></span>
                    </p>
                </div>
            </div>
        </div>

        <div class="col-6 col-md-4">
            <div class="card kpi-card kpi-card--accent-blue">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Média Salarial</span>
                        <span class="kpi-icon-badge kpi-icon--blue"><i class="fas fa-chart-bar"></i></span>
                    </div>
                    <div class="kpi-value">R$ <?= number_format($mediaSalarial, 2, ',', '.') ?></div>
                    <p class="kpi-meta"><span>Por colaborador</span></p>
                </div>
            </div>
        </div>

        <div class="col-6 col-md-4">
            <div class="card kpi-card kpi-card--accent-green">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Administradores</span>
                        <span class="kpi-icon-badge kpi-icon--green"><i class="fas fa-user-shield"></i></span>
                    </div>
                    <div class="kpi-value"><?= $totalAdmins ?> <small>de <?= $totalEquipeGeral ?></small></div>
                    <p class="kpi-meta"><span><?= max(0, $totalEquipeGeral - $totalAdmins) ?> operadores/outros</span></p>
                </div>
            </div>
        </div>
    </div>

    <!-- Lista de Colaboradores -->
    <div class="dash-section-label">Equipe Cadastrada</div>
    <div class="card chart-card">
        <div class="card-header">
            <div class="chart-title-group">
                <span class="chart-title-icon kpi-icon--blue"><i class="fas fa-users"></i></span>
                <div>
                    <h5 class="chart-title-text">Colaboradores</h5>
                    <p class="chart-subtitle-text">
                        <?= $totalColaboradores ?> <?= $totalColaboradores === 1 ? 'colaborador encontrado' : 'colaboradores encontrados' ?>
                    </p>
                </div>
            </div>
        </div>

        <div class="card-body p-0">
            <!-- Barra de Busca -->
            <div class="p-3 border-bottom" style="background: #f8fafc;">
                <form method="GET" action="index.php" class="row g-2 align-items-center">
                    <input type="hidden" name="page" value="ListarSalarios">
                    <input type="hidden" name="pagina" value="1">
                    <div class="col-12 col-md-6 col-lg-5">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white border-end-0 text-muted">
                                <i class="fas fa-search"></i>
                            </span>
                            <input type="search"
                                   name="valor"
                                   class="form-control border-start-0"
                                   placeholder="Buscar por nome ou usuário..."
                                   value="<?= htmlspecialchars($valor) ?>">
                            <button type="submit" class="btn btn-primary px-3 fw-semibold">
                                Buscar
                            </button>
                        </div>
                    </div>
                    <?php if ($valor !== ''): ?>
                        <div class="col-12 col-md d-flex flex-wrap align-items-center justify-content-between justify-content-md-end gap-2">
                            <span class="small text-muted">
                                <?= $totalColaboradores ?> <?= $totalColaboradores === 1 ? 'resultado' : 'resultados' ?> para "<strong><?= htmlspecialchars($valor) ?></strong>"
                            </span>
                            <a href="index.php?page=ListarSalarios" class="btn btn-outline-secondary btn-round btn-sm px-3">
                                <i class="fas fa-times me-1"></i> Limpar
                            </a>
                        </div>
                    <?php endif; ?>
                </form>
            </div>

            <!-- Visualização Mobile (Cards) -->
            <div class="d-md-none p-3 colab-mobile-list">
                <?php if ($colaboradores): ?>
                    <?php foreach ($colaboradores as $colaborador):
                        $rawAdmin = array_key_exists('isAdmin', $colaborador) ? $colaborador['isAdmin'] : ($colaborador['isadmin'] ?? false);
                        $isAdmin = ($rawAdmin === true || $rawAdmin === 't' || $rawAdmin === 1 || $rawAdmin === '1');
                        $dataContratacaoIso = !empty($colaborador['data_contratacao']) ? date('Y-m-d', strtotime($colaborador['data_contratacao'])) : '';
                        $dataContratacaoFmt = !empty($colaborador['data_contratacao']) ? date('d/m/Y', strtotime($colaborador['data_contratacao'])) : '—';
                        $nomeColab = (string)$colaborador['nome'];
                    ?>
                        <div class="colab-mobile-card">
                            <div class="d-flex align-items-start justify-content-between gap-2">
                                <div class="d-flex align-items-center gap-2" style="min-width:0;">
                                    <span class="colab-avatar-dot <?= $isAdmin ? 'is-admin' : '' ?>">
                                        <?= htmlspecialchars(mb_strtoupper(mb_substr($nomeColab, 0, 1))) ?>
                                    </span>
                                    <div style="min-width:0;">
                                        <div class="colab-mobile-name"><?= htmlspecialchars($nomeColab) ?></div>
                                        <?php if (!empty($colaborador['username'])): ?>
                                            <div class="small text-muted">@<?= htmlspecialchars($colaborador['username']) ?></div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <span class="colab-id-chip">#<?= (int)$colaborador['id'] ?></span>
                            </div>

                            <div class="d-flex flex-wrap align-items-center gap-1">
                                <?php if ($isAdmin): ?>
                                    <span class="kpi-pill kpi-pill--success"><i class="fas fa-user-shield"></i> Administrador</span>
                                <?php elseif (!empty($colaborador['perfil_nome'])): ?>
                                    <span class="kpi-pill kpi-pill--info"><i class="fas fa-user-tag"></i> <?= htmlspecialchars($colaborador['perfil_nome']) ?></span>
                                <?php else: ?>
                                    <span class="kpi-pill" style="background:#f1f5f9;color:#64748b;">Sem perfil de acesso</span>
                                <?php endif; ?>
                            </div>

                            <div class="colab-mobile-grid">
                                <div class="colab-mobile-metric">
                                    <span class="colab-mobile-metric-label">Salário</span>
                                    <span class="colab-mobile-metric-val text-primary">R$ <?= number_format((float)$colaborador['salario'], 2, ',', '.') ?></span>
                                </div>
                                <div class="colab-mobile-metric">
                                    <span class="colab-mobile-metric-label">Contratação</span>
                                    <span class="colab-mobile-metric-val"><?= $dataContratacaoFmt ?></span>
                                </div>
                            </div>

                            <div class="colab-mobile-actions">
                                <button type="button"
                                        class="btn btn-outline-primary btn-sm fw-semibold open-edit-modal"
                                        data-id="<?= (int)$colaborador['id'] ?>"
                                        data-nome="<?= htmlspecialchars($nomeColab) ?>"
                                        data-username="<?= htmlspecialchars((string)($colaborador['username'] ?? '')) ?>"
                                        data-salario="<?= htmlspecialchars((string)$colaborador['salario']) ?>"
                                        data-data_contratacao="<?= htmlspecialchars($dataContratacaoIso) ?>"
                                        data-perfil_id="<?= htmlspecialchars((string)($colaborador['perfil_id'] ?? '')) ?>"
                                        data-is_admin="<?= $isAdmin ? '1' : '0' ?>"
                                        data-bs-toggle="modal"
                                        data-bs-target="#editColaboradorFixaModal">
                                    <i class="fa fa-edit me-1"></i> Editar
                                </button>
                                <button type="button"
                                        class="btn btn-outline-danger btn-sm fw-semibold open-delete-modal"
                                        data-id="<?= (int)$colaborador['id'] ?>"
                                        data-idusuario="<?= (int)($colaborador['idusuario'] ?? 0) ?>"
                                        data-nome="<?= htmlspecialchars($nomeColab) ?>"
                                        data-bs-toggle="modal"
                                        data-bs-target="#confirmDeleteModal">
                                    <i class="fas fa-trash-alt me-1"></i> Excluir
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="text-center py-5 text-muted">
                        <i class="fas fa-users fa-2x mb-2 opacity-50 d-block"></i>
                        Nenhum colaborador encontrado.
                    </div>
                <?php endif; ?>
            </div>

            <!-- Visualização Desktop / Tablet (Tabela) -->
            <div class="table-responsive d-none d-md-block">
                <table id="add-row" class="table table-hover align-middle mb-0 colab-table">
                    <thead>
                        <tr>
                            <th style="width: 80px">ID</th>
                            <th>Colaborador</th>
                            <th style="width: 220px">Perfil / Acesso</th>
                            <th class="text-center" style="width: 135px">Contratação</th>
                            <th class="text-end" style="width: 155px">Salário</th>
                            <th class="text-center" style="width: 110px">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($colaboradores): ?>
                            <?php foreach ($colaboradores as $colaborador):
                                $rawAdmin = array_key_exists('isAdmin', $colaborador) ? $colaborador['isAdmin'] : ($colaborador['isadmin'] ?? false);
                                $isAdmin = ($rawAdmin === true || $rawAdmin === 't' || $rawAdmin === 1 || $rawAdmin === '1');
                                $dataContratacaoIso = !empty($colaborador['data_contratacao']) ? date('Y-m-d', strtotime($colaborador['data_contratacao'])) : '';
                                $dataContratacaoFmt = !empty($colaborador['data_contratacao']) ? date('d/m/Y', strtotime($colaborador['data_contratacao'])) : '—';
                                $nomeColab = (string)$colaborador['nome'];
                            ?>
                                <tr>
                                    <td><span class="colab-id-chip">#<?= (int)$colaborador['id'] ?></span></td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="colab-avatar-dot <?= $isAdmin ? 'is-admin' : '' ?>">
                                                <?= htmlspecialchars(mb_strtoupper(mb_substr($nomeColab, 0, 1))) ?>
                                            </span>
                                            <div>
                                                <div class="fw-bold text-dark"><?= htmlspecialchars($nomeColab) ?></div>
                                                <?php if (!empty($colaborador['username'])): ?>
                                                    <div class="small text-muted">@<?= htmlspecialchars($colaborador['username']) ?></div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if ($isAdmin): ?>
                                            <span class="kpi-pill kpi-pill--success"><i class="fas fa-user-shield"></i> Administrador</span>
                                        <?php elseif (!empty($colaborador['perfil_nome'])): ?>
                                            <span class="kpi-pill kpi-pill--info"><i class="fas fa-user-tag"></i> <?= htmlspecialchars($colaborador['perfil_nome']) ?></span>
                                        <?php else: ?>
                                            <span class="kpi-pill" style="background:#f1f5f9;color:#64748b;">Sem perfil de acesso</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center small text-muted" style="font-variant-numeric: tabular-nums;">
                                        <?= $dataContratacaoFmt ?>
                                    </td>
                                    <td class="text-end fw-bold text-primary" style="font-variant-numeric: tabular-nums;">
                                        R$ <?= number_format((float)$colaborador['salario'], 2, ',', '.') ?>
                                    </td>
                                    <td class="text-center">
                                        <div class="d-inline-flex align-items-center gap-1">
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-primary colab-action-btn open-edit-modal"
                                                    data-id="<?= (int)$colaborador['id'] ?>"
                                                    data-nome="<?= htmlspecialchars($nomeColab) ?>"
                                                    data-username="<?= htmlspecialchars((string)($colaborador['username'] ?? '')) ?>"
                                                    data-salario="<?= htmlspecialchars((string)$colaborador['salario']) ?>"
                                                    data-data_contratacao="<?= htmlspecialchars($dataContratacaoIso) ?>"
                                                    data-perfil_id="<?= htmlspecialchars((string)($colaborador['perfil_id'] ?? '')) ?>"
                                                    data-is_admin="<?= $isAdmin ? '1' : '0' ?>"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#editColaboradorFixaModal"
                                                    title="Editar colaborador">
                                                <i class="fa fa-edit"></i>
                                            </button>
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-danger colab-action-btn open-delete-modal"
                                                    data-id="<?= (int)$colaborador['id'] ?>"
                                                    data-idusuario="<?= (int)($colaborador['idusuario'] ?? 0) ?>"
                                                    data-nome="<?= htmlspecialchars($nomeColab) ?>"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#confirmDeleteModal"
                                                    title="Excluir colaborador">
                                                <i class="fas fa-trash-alt"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="text-center py-5 text-muted">
                                    <i class="fas fa-users fa-2x mb-2 opacity-50 d-block"></i>
                                    Nenhum colaborador encontrado.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                    <?php if ($colaboradores): ?>
                        <tfoot>
                            <tr class="colab-tfoot-row">
                                <td colspan="4" class="text-end fw-bold text-muted text-uppercase small">Total da Folha Mensal</td>
                                <td class="text-end fw-bold text-dark" style="font-size: 1rem; font-variant-numeric: tabular-nums;">
                                    R$ <?= number_format($somaSalarioColaboradores, 2, ',', '.') ?>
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
                $qs = '&valor=' . urlencode($valor);
            ?>
            <div class="card-footer d-flex flex-column flex-md-row align-items-center justify-content-between gap-2">
                <div class="text-muted small text-center text-md-start">
                    Mostrando <strong><?= $registroInicio ?>–<?= $registroFim ?></strong> de <strong><?= $totalColaboradores ?></strong> colaboradores
                    <span class="ms-1">(Página <?= $pagina ?> de <?= $totalPaginas ?>)</span>
                </div>
                <nav aria-label="Paginação de colaboradores">
                    <ul class="pagination pg-primary mb-0 flex-wrap justify-content-center justify-content-md-end">
                        <li class="page-item <?= ($pagina <= 1) ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=ListarSalarios&pagina=<?= max(1, $pagina - 1) . $qs ?>" aria-label="Anterior">&lsaquo;</a>
                        </li>
                        <li class="page-item <?= ($pagina === 1) ? 'active' : '' ?>">
                            <a class="page-link" href="?page=ListarSalarios&pagina=1<?= $qs ?>">1</a>
                        </li>
                        <?php if ($inicioPag > 2): ?>
                            <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                        <?php endif; ?>
                        <?php for ($i = $inicioPag; $i <= $fimPag; $i++): ?>
                            <li class="page-item <?= ($pagina === $i) ? 'active' : '' ?>">
                                <a class="page-link" href="?page=ListarSalarios&pagina=<?= $i . $qs ?>"><?= $i ?></a>
                            </li>
                        <?php endfor; ?>
                        <?php if ($fimPag < $totalPaginas - 1): ?>
                            <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                        <?php endif; ?>
                        <li class="page-item <?= ($pagina === $totalPaginas) ? 'active' : '' ?>">
                            <a class="page-link" href="?page=ListarSalarios&pagina=<?= $totalPaginas . $qs ?>"><?= $totalPaginas ?></a>
                        </li>
                        <li class="page-item <?= ($pagina >= $totalPaginas) ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=ListarSalarios&pagina=<?= min($totalPaginas, $pagina + 1) . $qs ?>" aria-label="Próxima">&rsaquo;</a>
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
                <h5 class="modal-title text-danger fw-bold"><i class="fas fa-exclamation-triangle me-2"></i>Excluir Colaborador?</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2">O cadastro do colaborador e o usuário de acesso associado serão removidos.</p>
                <div id="deleteColabResumo" class="p-2 rounded bg-light border small fw-semibold text-dark"></div>
            </div>
            <div class="modal-footer border-0">
                <form id="deleteForm" action="formExcluir.php" method="POST">
                    <input type="hidden" name="tabela" value="<?= htmlspecialchars($tabela) ?>">
                    <input type="hidden" name="tabela2" value="<?= htmlspecialchars($tabela2) ?>">
                    <input type="hidden" name="funcao" value="ExcluirColaborador">
                    <input type="hidden" name="page" value="ListarSalarios">
                    <input type="hidden" name="id" id="productIdToDelete">
                    <input type="hidden" name="idusuario" id="productIdUsuarioToDelete">
                    <button type="submit" class="btn btn-danger btn-round btn-sm px-3">Sim, Excluir</button>
                </form>
                <button type="button" class="btn btn-light btn-round btn-sm px-3" data-bs-dismiss="modal">Cancelar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal de Cadastro -->
<div class="modal fade" id="addRowModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-fullscreen-sm-down modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="fas fa-user-plus text-primary me-2"></i>Novo Colaborador
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <form action="formCadastrar.php" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="funcao" value="CadastrarColaborador">
                    <input type="hidden" name="page" value="ListarSalarios">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="nome" class="form-label small fw-semibold text-muted mb-1">Nome Completo</label>
                            <input id="nome" name="nome" type="text" class="form-control" placeholder="Ex: Maria Silva" required />
                        </div>
                        <div class="col-6">
                            <label for="salario" class="form-label small fw-semibold text-muted mb-1">Salário (R$)</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light fw-bold text-muted">R$</span>
                                <input id="salario" type="number" step="0.01" class="form-control fw-bold" name="salario" placeholder="0,00" required />
                            </div>
                        </div>
                        <div class="col-6">
                            <label for="data_contratacao" class="form-label small fw-semibold text-muted mb-1">Data Contratação</label>
                            <input id="data_contratacao" type="date" class="form-control" name="data_contratacao" value="<?= date('Y-m-d') ?>" />
                        </div>
                        <div class="col-6">
                            <label for="usuario" class="form-label small fw-semibold text-muted mb-1">Usuário (Login)</label>
                            <input id="usuario" name="usuario" type="text" class="form-control" placeholder="maria" required />
                        </div>
                        <div class="col-6">
                            <label for="senha" class="form-label small fw-semibold text-muted mb-1">Senha</label>
                            <input id="senha" name="senha" type="password" class="form-control" placeholder="••••••" required />
                        </div>
                        <div class="col-12">
                            <label for="perfil_id" class="form-label small fw-semibold text-muted mb-1">Perfil de Permissão</label>
                            <select id="perfil_id" name="perfil_id" class="form-select">
                                <option value="">Nenhum (Sem Acesso)</option>
                                <?php foreach ($perfis as $p): ?>
                                    <option value="<?= (int)$p['id'] ?>"><?= htmlspecialchars($p['nome']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <div class="p-2 px-3 rounded-3 bg-light border d-flex align-items-center">
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" name="is_admin" id="is_admin" value="1">
                                    <label class="form-check-label fw-semibold text-success small" for="is_admin">
                                        <i class="fas fa-shield-alt me-1"></i>Administrador (Acesso total ao sistema)
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer border-0 px-0 pb-0 mt-4">
                        <button type="button" class="btn btn-light btn-round px-3" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary btn-round px-4 fw-semibold">
                            <i class="fas fa-check me-1"></i> Salvar Colaborador
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modal de Edição -->
<div class="modal fade" id="editColaboradorFixaModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-fullscreen-sm-down modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="fas fa-user-edit text-primary me-2"></i>Editar Colaborador
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <form id="editForm" action="formEditar.php" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="funcao" value="EditarColaborador">
                    <input type="hidden" name="page" value="ListarSalarios">
                    <input type="hidden" name="id" id="colaboradorIDEdit" value="">
                    <div class="row g-3">
                        <div class="col-12 col-sm-6">
                            <label for="edit_nome" class="form-label small fw-semibold text-muted mb-1">Nome Completo</label>
                            <input id="edit_nome" name="nome" type="text" class="form-control" required />
                        </div>
                        <div class="col-12 col-sm-6">
                            <label for="edit_username" class="form-label small fw-semibold text-muted mb-1">Usuário / Username</label>
                            <input id="edit_username" name="username" type="text" class="form-control" required />
                        </div>
                        <div class="col-6">
                            <label for="edit_salario" class="form-label small fw-semibold text-muted mb-1">Salário (R$)</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light fw-bold text-muted">R$</span>
                                <input id="edit_salario" type="number" step="0.01" class="form-control fw-bold" name="salario" required />
                            </div>
                        </div>
                        <div class="col-6">
                            <label for="edit_data_contratacao" class="form-label small fw-semibold text-muted mb-1">Data Contratação</label>
                            <input id="edit_data_contratacao" type="date" class="form-control" name="data_contratacao" />
                        </div>
                        <div class="col-12">
                            <label for="edit_perfil_id" class="form-label small fw-semibold text-muted mb-1">Perfil de Permissão</label>
                            <select id="edit_perfil_id" name="perfil_id" class="form-select">
                                <option value="">Nenhum (Sem Acesso)</option>
                                <?php foreach ($perfis as $p): ?>
                                    <option value="<?= (int)$p['id'] ?>"><?= htmlspecialchars($p['nome']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <div class="p-2 px-3 rounded-3 bg-light border d-flex align-items-center">
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" name="is_admin" id="edit_is_admin" value="1">
                                    <label class="form-check-label fw-semibold text-success small" for="edit_is_admin">
                                        <i class="fas fa-shield-alt me-1"></i>Administrador (Acesso total ao sistema)
                                    </label>
                                </div>
                            </div>
                        </div>
                        <div class="col-12">
                            <label for="edit_senha" class="form-label small fw-semibold text-muted mb-1">Nova Senha <span class="fw-normal">(Opcional)</span></label>
                            <input id="edit_senha" name="senha" type="password" class="form-control" placeholder="Deixe em branco para manter a senha atual" />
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
    .colab-table thead th {
        font-size: 0.72rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #64748b;
        background: #f8fafc;
        border-bottom: 1px solid #e6ecf5;
        padding: 0.8rem 0.9rem;
    }
    .colab-table tbody td {
        padding: 0.85rem 0.9rem;
        border-bottom: 1px solid #f1f5f9;
    }
    .colab-tfoot-row td {
        background: #f8fafc;
        border-top: 1px solid #e6ecf5;
        padding: 0.85rem 0.9rem;
    }
    .colab-id-chip {
        display: inline-block;
        font-size: 0.78rem;
        font-weight: 700;
        color: #334155;
        background: #f1f5f9;
        padding: 3px 8px;
        border-radius: 999px;
    }
    .colab-avatar-dot {
        width: 34px;
        height: 34px;
        border-radius: 10px;
        background: rgba(37, 99, 235, 0.1);
        color: #1d4ed8;
        font-size: 0.85rem;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .colab-avatar-dot.is-admin {
        background: rgba(16, 185, 129, 0.14);
        color: #047857;
    }
    .colab-action-btn {
        width: 32px;
        height: 32px;
        padding: 0;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    /* Mobile Cards */
    .colab-mobile-list {
        display: flex;
        flex-direction: column;
        gap: 0.8rem;
        background: #f8fafc;
    }
    .colab-mobile-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 0.9rem;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
        display: flex;
        flex-direction: column;
        gap: 0.65rem;
    }
    .colab-mobile-name {
        font-size: 0.95rem;
        font-weight: 700;
        color: #0f172a;
        line-height: 1.25;
        word-break: break-word;
    }
    .colab-mobile-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 0.45rem;
    }
    .colab-mobile-metric {
        background: #f8fafc;
        border: 1px solid #eef2f7;
        border-radius: 9px;
        padding: 0.45rem 0.65rem;
        display: flex;
        flex-direction: column;
    }
    .colab-mobile-metric-label {
        font-size: 0.66rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #64748b;
    }
    .colab-mobile-metric-val {
        font-size: 0.9rem;
        font-weight: 700;
        color: #0f172a;
        font-variant-numeric: tabular-nums;
    }
    .colab-mobile-actions {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 0.45rem;
        padding-top: 0.45rem;
        border-top: 1px solid #f1f5f9;
    }

    @media (max-width: 767.98px) {
        .colab-header-actions {
            width: 100%;
            display: grid !important;
            grid-template-columns: auto 1fr;
        }
        .colab-header-actions .btn {
            justify-content: center;
            padding-top: 0.5rem;
            padding-bottom: 0.5rem;
        }
        #addRowModal .form-control,
        #addRowModal .form-select,
        #editColaboradorFixaModal .form-control,
        #editColaboradorFixaModal .form-select {
            font-size: 16px;
        }
    }
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // Exclusão
    const deleteButtons = document.querySelectorAll('.open-delete-modal');
    const productIdInput = document.getElementById('productIdToDelete');
    const productIdUsuarioInput = document.getElementById('productIdUsuarioToDelete');
    const deleteResumoEl = document.getElementById('deleteColabResumo');

    deleteButtons.forEach(button => {
        button.addEventListener('click', function () {
            const id = this.getAttribute('data-id');
            const idUsuario = this.getAttribute('data-idusuario');
            const nome = this.getAttribute('data-nome') || '';
            productIdInput.value = id;
            productIdUsuarioInput.value = idUsuario;
            if (deleteResumoEl) {
                deleteResumoEl.textContent = `#${id} — ${nome}`;
            }
        });
    });

    // Edição
    const editButtons = document.querySelectorAll('.open-edit-modal');
    const colaboradorIDEdit = document.getElementById('colaboradorIDEdit');
    const colaboradorNome = document.getElementById('edit_nome');
    const colaboradorUsername = document.getElementById('edit_username');
    const colaboradorSalario = document.getElementById('edit_salario');
    const colaboradorDataContratacao = document.getElementById('edit_data_contratacao');
    const colaboradorPerfil = document.getElementById('edit_perfil_id');
    const colaboradorIsAdmin = document.getElementById('edit_is_admin');

    editButtons.forEach(button => {
        button.addEventListener('click', function () {
            colaboradorIDEdit.value = this.getAttribute('data-id');
            colaboradorNome.value = this.getAttribute('data-nome') || '';
            colaboradorUsername.value = this.getAttribute('data-username') || '';
            colaboradorSalario.value = this.getAttribute('data-salario') || '';
            colaboradorDataContratacao.value = this.getAttribute('data-data_contratacao') || '';

            document.getElementById('edit_senha').value = '';

            const perfilId = this.getAttribute('data-perfil_id');
            const isAdmin = this.getAttribute('data-is_admin');

            colaboradorPerfil.value = perfilId ? perfilId : '';
            colaboradorIsAdmin.checked = (isAdmin === '1');
        });
    });
});
</script>
