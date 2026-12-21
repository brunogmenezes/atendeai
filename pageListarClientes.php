<?php
include("config.php");
include("funcoes.php");
require_once 'auth.php';
verificarSessao();

$filtro                = trim((string)($_GET['filtro'] ?? ''));
$valor                 = trim((string)($_GET['valor'] ?? ''));
$apenasAniversariantes = !empty($_GET['aniversariantes']);
$pagina                = max(1, (int)($_GET['pagina'] ?? 1));
$limite                = 15;
$offset                = ($pagina - 1) * $limite;

// KPIs globais da base de clientes
$statsClientes = [
    'total'                => 0,
    'com_telefone'         => 0,
    'aniversariantes_mes'  => 0,
    'aniversariantes_hoje' => 0,
];
try {
    $stmtStats = $pdo->query("
        SELECT
            COUNT(*)::int AS total,
            COUNT(*) FILTER (WHERE COALESCE(TRIM(telefone), '') <> '')::int AS com_telefone,
            COUNT(*) FILTER (
                WHERE data_nascimento IS NOT NULL
                  AND EXTRACT(MONTH FROM data_nascimento) = EXTRACT(MONTH FROM CURRENT_DATE)
            )::int AS aniversariantes_mes,
            COUNT(*) FILTER (
                WHERE data_nascimento IS NOT NULL
                  AND EXTRACT(MONTH FROM data_nascimento) = EXTRACT(MONTH FROM CURRENT_DATE)
                  AND EXTRACT(DAY FROM data_nascimento) = EXTRACT(DAY FROM CURRENT_DATE)
            )::int AS aniversariantes_hoje
        FROM clientes
    ");
    $rowStats = $stmtStats->fetch(PDO::FETCH_ASSOC);
    if ($rowStats) {
        $statsClientes = array_map('intval', $rowStats);
    }
} catch (Throwable $e) {
    // Mantém zeros em caso de falha pontual
}

$totalClientes = contarClientes($filtro, $valor, $apenasAniversariantes);
$totalPaginas  = max(1, (int)ceil($totalClientes / $limite));
if ($pagina > $totalPaginas) {
    $pagina = $totalPaginas;
    $offset = ($pagina - 1) * $limite;
}
$clientes = buscarClientes($filtro, $valor, $limite, $offset, $apenasAniversariantes);

$inicioItem = $totalClientes > 0 ? ($offset + 1) : 0;
$fimItem    = min($totalClientes, $offset + count($clientes));

// Helpers de formatação
function formatarTelefoneBr(?string $tel): string
{
    $dig = preg_replace('/\D/', '', (string)$tel);
    if (strlen($dig) === 11) {
        return '(' . substr($dig, 0, 2) . ') ' . substr($dig, 2, 5) . '-' . substr($dig, 7);
    }
    if (strlen($dig) === 10) {
        return '(' . substr($dig, 0, 2) . ') ' . substr($dig, 2, 4) . '-' . substr($dig, 6);
    }
    return trim((string)$tel);
}

function linkWhatsappCliente(?string $tel): ?string
{
    $dig = preg_replace('/\D/', '', (string)$tel);
    if (strlen($dig) < 10) {
        return null;
    }
    if (strlen($dig) === 10 || strlen($dig) === 11) {
        $dig = '55' . $dig;
    }
    return 'https://wa.me/' . $dig;
}

function iniciaisCliente(string $nome): string
{
    $partes = preg_split('/\s+/', trim($nome));
    if (empty($partes) || $partes[0] === '') {
        return 'C';
    }
    $first = mb_strtoupper(mb_substr($partes[0], 0, 1, 'UTF-8'), 'UTF-8');
    $last  = count($partes) > 1 ? mb_strtoupper(mb_substr($partes[count($partes) - 1], 0, 1, 'UTF-8'), 'UTF-8') : '';
    return $first . $last;
}

// Montar query string base para paginação
$queryParams = ['page' => 'ListarClientes'];
if ($filtro !== '') {
    $queryParams['filtro'] = $filtro;
}
if ($valor !== '') {
    $queryParams['valor'] = $valor;
}
if ($apenasAniversariantes) {
    $queryParams['aniversariantes'] = '1';
}
$buildPageUrl = static function (int $p) use ($queryParams): string {
    $params           = $queryParams;
    $params['pagina'] = $p;
    return '?' . http_build_query($params);
};

// Paginação compacta com reticências
$paginasVisiveis = [];
if ($totalPaginas <= 7) {
    for ($i = 1; $i <= $totalPaginas; $i++) {
        $paginasVisiveis[] = $i;
    }
} else {
    $paginasVisiveis[] = 1;
    if ($pagina > 3) {
        $paginasVisiveis[] = '...';
    }
    $start = max(2, $pagina - 1);
    $end   = min($totalPaginas - 1, $pagina + 1);
    for ($i = $start; $i <= $end; $i++) {
        $paginasVisiveis[] = $i;
    }
    if ($pagina < $totalPaginas - 2) {
        $paginasVisiveis[] = '...';
    }
    $paginasVisiveis[] = $totalPaginas;
}

$hojeMesDia = date('m-d');
$hojeMes    = date('m');
$msgFlash   = $_GET['msg'] ?? '';
$erroFlash  = $_GET['error'] ?? '';
?>

<style>
    .cli-avatar {
        width: 38px;
        height: 38px;
        border-radius: 10px;
        background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
        color: #ffffff;
        font-weight: 700;
        font-size: 0.8rem;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        letter-spacing: 0.03em;
    }
    .cli-avatar--bday {
        background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
    }
    .cli-table th {
        font-size: 0.72rem;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: #64748b;
        font-weight: 700;
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        padding: 0.8rem 1rem;
    }
    .cli-table td {
        padding: 0.85rem 1rem;
        vertical-align: middle;
        border-color: #f1f5f9;
    }
    .cli-filter-chip {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        padding: 0.45rem 0.9rem;
        border-radius: 999px;
        font-size: 0.8rem;
        font-weight: 600;
        text-decoration: none;
        border: 1px solid #dbe4f0;
        background: #ffffff;
        color: #475569;
        transition: all 0.15s ease;
    }
    .cli-filter-chip:hover {
        border-color: #2563eb;
        color: #2563eb;
    }
    .cli-filter-chip--active {
        background: #2563eb;
        border-color: #2563eb;
        color: #ffffff !important;
    }
    .cli-mobile-card {
        background: #ffffff;
        border: 1px solid #e6ecf5;
        border-radius: 14px;
        padding: 0.95rem 1rem;
        box-shadow: var(--shadow-sm);
    }
    .btn-wa-soft {
        background: rgba(16, 185, 129, 0.12);
        color: #047857;
        border: 1px solid rgba(16, 185, 129, 0.25);
        font-weight: 600;
    }
    .btn-wa-soft:hover {
        background: #10b981;
        color: #ffffff;
        border-color: #10b981;
    }
    @media (max-width: 767.98px) {
        .exec-dashboard .form-control,
        .exec-dashboard .form-select {
            font-size: 16px !important;
        }
    }
</style>

<div class="exec-dashboard">
    <!-- Cabeçalho Executivo -->
    <div class="exec-header">
        <div>
            <h1 class="exec-header-title">
                <i class="fas fa-user-friends text-primary me-2"></i>Clientes
            </h1>
            <p class="exec-header-subtitle">
                Gerencie sua base de clientes, contato rápido por WhatsApp e aniversariantes do mês.
            </p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <button type="button" class="btn btn-primary fw-semibold rounded-pill px-3 shadow-sm" data-bs-toggle="modal" data-bs-target="#addRowModal">
                <i class="fas fa-plus me-1"></i>Novo Cliente
            </button>
        </div>
    </div>

    <?php if ($msgFlash === 'cadastrado'): ?>
        <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mb-3" role="alert">
            <i class="fas fa-check-circle me-2"></i>Cliente cadastrado com sucesso!
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
        </div>
    <?php elseif ($msgFlash === 'editado'): ?>
        <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mb-3" role="alert">
            <i class="fas fa-check-circle me-2"></i>Cadastro do cliente atualizado com sucesso!
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
        </div>
    <?php elseif ($erroFlash !== ''): ?>
        <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mb-3" role="alert">
            <i class="fas fa-exclamation-triangle me-2"></i><?= htmlspecialchars((string)$erroFlash) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
        </div>
    <?php endif; ?>

    <!-- KPIs Executivos -->
    <div class="dash-section-label">Resumo da Base</div>
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <div class="card kpi-card kpi-card--accent-blue">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Total de Clientes</span>
                        <span class="kpi-icon-badge kpi-icon--blue"><i class="fas fa-users"></i></span>
                    </div>
                    <div class="kpi-value"><?= number_format($statsClientes['total'], 0, ',', '.') ?></div>
                    <p class="kpi-meta">Base cadastrada</p>
                </div>
            </div>
        </div>

        <div class="col-6 col-xl-3">
            <div class="card kpi-card kpi-card--accent-green">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Com Telefone</span>
                        <span class="kpi-icon-badge kpi-icon--green"><i class="fab fa-whatsapp"></i></span>
                    </div>
                    <div class="kpi-value"><?= number_format($statsClientes['com_telefone'], 0, ',', '.') ?></div>
                    <p class="kpi-meta">
                        <?php
                            $pctTel = $statsClientes['total'] > 0 ? round(($statsClientes['com_telefone'] / $statsClientes['total']) * 100) : 0;
                        ?>
                        <span class="kpi-pill kpi-pill--success"><?= $pctTel ?>% alcançáveis</span>
                    </p>
                </div>
            </div>
        </div>

        <div class="col-6 col-xl-3">
            <div class="card kpi-card kpi-card--accent-amber">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Aniv. do Mês</span>
                        <span class="kpi-icon-badge kpi-icon--amber"><i class="fas fa-birthday-cake"></i></span>
                    </div>
                    <div class="kpi-value"><?= number_format($statsClientes['aniversariantes_mes'], 0, ',', '.') ?></div>
                    <p class="kpi-meta">
                        <a href="?page=ListarClientes&aniversariantes=1" class="text-decoration-none fw-semibold text-warning">
                            Ver lista do mês &rarr;
                        </a>
                    </p>
                </div>
            </div>
        </div>

        <div class="col-6 col-xl-3">
            <div class="card kpi-card kpi-card--accent-purple">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Aniv. Hoje</span>
                        <span class="kpi-icon-badge kpi-icon--purple"><i class="fas fa-gift"></i></span>
                    </div>
                    <div class="kpi-value"><?= number_format($statsClientes['aniversariantes_hoje'], 0, ',', '.') ?></div>
                    <p class="kpi-meta">
                        <?php if ($statsClientes['aniversariantes_hoje'] > 0): ?>
                            <span class="kpi-pill kpi-pill--warning">Envie parabéns!</span>
                        <?php else: ?>
                            Nenhum hoje
                        <?php endif; ?>
                    </p>
                </div>
            </div>
        </div>
    </div>

    <!-- Barra de Busca e Filtros -->
    <div class="card chart-card mb-4">
        <div class="card-body p-3">
            <form method="GET" action="index.php" class="row g-2 align-items-center">
                <input type="hidden" name="page" value="ListarClientes">
                <?php if ($apenasAniversariantes): ?>
                    <input type="hidden" name="aniversariantes" value="1">
                <?php endif; ?>
                <div class="col-12 col-md-6">
                    <div class="input-group">
                        <span class="input-group-text bg-white border-end-0 text-muted">
                            <i class="fas fa-search"></i>
                        </span>
                        <input type="text"
                               name="valor"
                               value="<?= htmlspecialchars($valor) ?>"
                               class="form-control border-start-0"
                               placeholder="Buscar cliente por nome ou telefone...">
                    </div>
                </div>
                <div class="col-12 col-md-auto d-flex flex-wrap gap-2">
                    <button type="submit" class="btn btn-primary fw-semibold px-3">
                        <i class="fas fa-search me-1"></i>Buscar
                    </button>
                    <?php if ($valor !== '' || $apenasAniversariantes): ?>
                        <a href="?page=ListarClientes" class="btn btn-light border fw-semibold">
                            <i class="fas fa-times me-1"></i>Limpar
                        </a>
                    <?php endif; ?>
                </div>
                <div class="col-12 col-md ms-md-auto d-flex flex-wrap justify-content-md-end gap-2">
                    <a href="?page=ListarClientes<?= $valor !== '' ? '&valor=' . urlencode($valor) : '' ?>"
                       class="cli-filter-chip <?= !$apenasAniversariantes ? 'cli-filter-chip--active' : '' ?>">
                        <i class="fas fa-users"></i>Todos
                    </a>
                    <a href="?page=ListarClientes&aniversariantes=1<?= $valor !== '' ? '&valor=' . urlencode($valor) : '' ?>"
                       class="cli-filter-chip <?= $apenasAniversariantes ? 'cli-filter-chip--active' : '' ?>">
                        <i class="fas fa-birthday-cake"></i>Aniversariantes do Mês
                    </a>
                </div>
            </form>
        </div>
    </div>

    <!-- Lista de Clientes -->
    <div class="card chart-card">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2 py-3 px-3 px-md-4">
            <h5 class="card-title mb-0">
                <i class="fas fa-address-book text-primary me-2"></i>
                <?= $apenasAniversariantes ? 'Aniversariantes do Mês' : 'Lista de Clientes' ?>
            </h5>
            <span class="text-muted small fw-semibold">
                <?php if ($totalClientes > 0): ?>
                    Mostrando <?= $inicioItem ?>–<?= $fimItem ?> de <?= number_format($totalClientes, 0, ',', '.') ?>
                <?php else: ?>
                    0 clientes encontrados
                <?php endif; ?>
            </span>
        </div>

        <div class="card-body p-0">
            <?php if (empty($clientes)): ?>
                <div class="text-center py-5 px-3 text-muted">
                    <i class="fas fa-user-slash fa-2x mb-2 d-block opacity-50"></i>
                    <div class="fw-semibold text-dark mb-1">Nenhum cliente encontrado</div>
                    <small>
                        <?= ($valor !== '' || $apenasAniversariantes)
                            ? 'Tente limpar os filtros ou buscar por outro termo.'
                            : 'Clique em "Novo Cliente" acima para adicionar o primeiro cadastro.' ?>
                    </small>
                </div>
            <?php else: ?>
                <!-- Tabela Desktop -->
                <div class="table-responsive d-none d-md-block">
                    <table class="table table-hover cli-table mb-0">
                        <thead>
                            <tr>
                                <th class="ps-4">Cliente</th>
                                <th>Data de Nascimento</th>
                                <th>Contato</th>
                                <th class="text-end pe-4" style="width: 190px;">Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($clientes as $cliente):
                                $nomeCli = (string)($cliente['nome'] ?? '');
                                $nascRaw = (string)($cliente['data_nascimento'] ?? '');
                                $nascValida = ($nascRaw !== '' && $nascRaw !== '1970-01-01' && strtotime($nascRaw) !== false);
                                $nascFmt = $nascValida ? date('d/m/Y', strtotime($nascRaw)) : 'Não informada';
                                $ehAnivHoje = ($nascValida && date('m-d', strtotime($nascRaw)) === $hojeMesDia);
                                $ehAnivMes  = ($nascValida && date('m', strtotime($nascRaw)) === $hojeMes);
                                $telRaw  = (string)($cliente['telefone'] ?? '');
                                $telFmt  = formatarTelefoneBr($telRaw);
                                $waLink  = linkWhatsappCliente($telRaw);
                            ?>
                            <tr>
                                <td class="ps-4">
                                    <div class="d-flex align-items-center gap-3">
                                        <span class="cli-avatar <?= $ehAnivHoje ? 'cli-avatar--bday' : '' ?>">
                                            <?= htmlspecialchars(iniciaisCliente($nomeCli)) ?>
                                        </span>
                                        <div>
                                            <div class="fw-bold text-dark d-flex align-items-center flex-wrap gap-2">
                                                <span><?= htmlspecialchars($nomeCli) ?></span>
                                                <?php if ($ehAnivHoje): ?>
                                                    <span class="kpi-pill kpi-pill--warning">
                                                        <i class="fas fa-birthday-cake"></i>Hoje!
                                                    </span>
                                                <?php elseif ($ehAnivMes && $apenasAniversariantes): ?>
                                                    <span class="kpi-pill kpi-pill--info">
                                                        Dia <?= date('d', strtotime($nascRaw)) ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                            <small class="text-muted">ID #<?= (int)$cliente['id'] ?></small>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($nascValida): ?>
                                        <span class="text-dark fw-medium">
                                            <i class="far fa-calendar-alt text-muted me-1"></i><?= $nascFmt ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted small">Não informada</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($telFmt !== ''): ?>
                                        <span class="fw-medium text-dark"><?= htmlspecialchars($telFmt) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted small">Sem telefone</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end pe-4">
                                    <div class="d-inline-flex align-items-center gap-1">
                                        <?php if ($waLink): ?>
                                            <a href="<?= htmlspecialchars($waLink) ?>" target="_blank" rel="noopener"
                                               class="btn btn-sm btn-wa-soft" title="Abrir conversa no WhatsApp">
                                                <i class="fab fa-whatsapp"></i>
                                            </a>
                                        <?php endif; ?>
                                        <button type="button"
                                                class="btn btn-sm btn-light border text-primary open-edit-modal"
                                                title="Editar cliente"
                                                data-id="<?= (int)$cliente['id'] ?>"
                                                data-nome="<?= htmlspecialchars($nomeCli) ?>"
                                                data-data_nascimento="<?= $nascValida ? htmlspecialchars($nascRaw) : '' ?>"
                                                data-telefone="<?= htmlspecialchars($telRaw) ?>"
                                                data-bs-toggle="modal"
                                                data-bs-target="#editClienteModal">
                                            <i class="fas fa-pen"></i>
                                        </button>
                                        <button type="button"
                                                class="btn btn-sm btn-light border text-danger open-delete-modal"
                                                title="Excluir cliente"
                                                data-id="<?= (int)$cliente['id'] ?>"
                                                data-nome="<?= htmlspecialchars($nomeCli) ?>"
                                                data-bs-toggle="modal"
                                                data-bs-target="#confirmDeleteModal">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Cards Mobile -->
                <div class="d-md-none p-3 d-flex flex-column gap-3">
                    <?php foreach ($clientes as $cliente):
                        $nomeCli = (string)($cliente['nome'] ?? '');
                        $nascRaw = (string)($cliente['data_nascimento'] ?? '');
                        $nascValida = ($nascRaw !== '' && $nascRaw !== '1970-01-01' && strtotime($nascRaw) !== false);
                        $nascFmt = $nascValida ? date('d/m/Y', strtotime($nascRaw)) : 'Não informada';
                        $ehAnivHoje = ($nascValida && date('m-d', strtotime($nascRaw)) === $hojeMesDia);
                        $telRaw  = (string)($cliente['telefone'] ?? '');
                        $telFmt  = formatarTelefoneBr($telRaw);
                        $waLink  = linkWhatsappCliente($telRaw);
                    ?>
                    <div class="cli-mobile-card">
                        <div class="d-flex align-items-center gap-3 mb-2">
                            <span class="cli-avatar <?= $ehAnivHoje ? 'cli-avatar--bday' : '' ?>">
                                <?= htmlspecialchars(iniciaisCliente($nomeCli)) ?>
                            </span>
                            <div class="flex-grow-1 min-w-0">
                                <div class="fw-bold text-dark text-truncate"><?= htmlspecialchars($nomeCli) ?></div>
                                <div class="d-flex align-items-center gap-2">
                                    <small class="text-muted">ID #<?= (int)$cliente['id'] ?></small>
                                    <?php if ($ehAnivHoje): ?>
                                        <span class="kpi-pill kpi-pill--warning"><i class="fas fa-birthday-cake"></i>Hoje!</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap gap-3 small text-muted mb-3 ps-1">
                            <span><i class="fas fa-phone-alt me-1 text-primary"></i><?= $telFmt !== '' ? htmlspecialchars($telFmt) : 'Sem telefone' ?></span>
                            <span><i class="far fa-calendar-alt me-1 text-warning"></i><?= $nascFmt ?></span>
                        </div>

                        <div class="d-flex gap-2">
                            <?php if ($waLink): ?>
                                <a href="<?= htmlspecialchars($waLink) ?>" target="_blank" rel="noopener"
                                   class="btn btn-sm btn-wa-soft flex-grow-1">
                                    <i class="fab fa-whatsapp me-1"></i>WhatsApp
                                </a>
                            <?php endif; ?>
                            <button type="button"
                                    class="btn btn-sm btn-light border text-primary flex-grow-1 fw-semibold open-edit-modal"
                                    data-id="<?= (int)$cliente['id'] ?>"
                                    data-nome="<?= htmlspecialchars($nomeCli) ?>"
                                    data-data_nascimento="<?= $nascValida ? htmlspecialchars($nascRaw) : '' ?>"
                                    data-telefone="<?= htmlspecialchars($telRaw) ?>"
                                    data-bs-toggle="modal"
                                    data-bs-target="#editClienteModal">
                                <i class="fas fa-pen me-1"></i>Editar
                            </button>
                            <button type="button"
                                    class="btn btn-sm btn-light border text-danger open-delete-modal"
                                    data-id="<?= (int)$cliente['id'] ?>"
                                    data-nome="<?= htmlspecialchars($nomeCli) ?>"
                                    data-bs-toggle="modal"
                                    data-bs-target="#confirmDeleteModal">
                                <i class="fas fa-trash-alt"></i>
                            </button>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Paginação Compacta -->
        <?php if ($totalPaginas > 1): ?>
            <div class="card-footer bg-white border-top py-3 px-3 px-md-4 d-flex flex-wrap align-items-center justify-content-between gap-2">
                <small class="text-muted">Página <strong><?= $pagina ?></strong> de <strong><?= $totalPaginas ?></strong></small>
                <nav aria-label="Paginação de clientes">
                    <ul class="pagination pg-primary mb-0">
                        <li class="page-item <?= $pagina <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= $pagina > 1 ? htmlspecialchars($buildPageUrl($pagina - 1)) : '#' ?>" aria-label="Anterior">&laquo;</a>
                        </li>
                        <?php foreach ($paginasVisiveis as $item): ?>
                            <?php if ($item === '...'): ?>
                                <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                            <?php else: ?>
                                <li class="page-item <?= ($pagina === (int)$item) ? 'active' : '' ?>">
                                    <a class="page-link" href="<?= htmlspecialchars($buildPageUrl((int)$item)) ?>"><?= (int)$item ?></a>
                                </li>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <li class="page-item <?= $pagina >= $totalPaginas ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= $pagina < $totalPaginas ? htmlspecialchars($buildPageUrl($pagina + 1)) : '#' ?>" aria-label="Próxima">&raquo;</a>
                        </li>
                    </ul>
                </nav>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal de Cadastro -->
<div class="modal fade" id="addRowModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold">
                    <i class="fas fa-user-plus text-primary me-2"></i>Novo Cliente
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <form action="cadastrarCliente.php" method="POST">
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="nome" class="form-label small fw-bold text-secondary">Nome completo</label>
                            <input id="nome" name="nome" type="text" class="form-control" placeholder="Ex: Maria Oliveira" required>
                        </div>
                        <div class="col-12 col-sm-6">
                            <label for="data_nascimento" class="form-label small fw-bold text-secondary">Data de nascimento</label>
                            <input id="data_nascimento" type="date" class="form-control" name="data_nascimento">
                        </div>
                        <div class="col-12 col-sm-6">
                            <label for="telefone" class="form-label small fw-bold text-secondary">Telefone / WhatsApp</label>
                            <input id="telefone" type="tel" class="form-control" name="telefone" placeholder="Ex: 99999999999">
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary fw-semibold">
                        <i class="fas fa-check me-1"></i>Salvar Cliente
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal de Edição -->
<div class="modal fade" id="editClienteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold">
                    <i class="fas fa-user-edit text-primary me-2"></i>Editar Cliente
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <form id="editForm" action="editarCliente.php" method="POST">
                <input type="hidden" name="id" id="clienteIDEdit">
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="edit_nome" class="form-label small fw-bold text-secondary">Nome completo</label>
                            <input type="text" class="form-control" id="edit_nome" name="nome" required>
                        </div>
                        <div class="col-12 col-sm-6">
                            <label for="edit_data_nascimento" class="form-label small fw-bold text-secondary">Data de nascimento</label>
                            <input type="date" class="form-control" id="edit_data_nascimento" name="data_nascimento">
                        </div>
                        <div class="col-12 col-sm-6">
                            <label for="edit_telefone" class="form-label small fw-bold text-secondary">Telefone / WhatsApp</label>
                            <input type="tel" class="form-control" id="edit_telefone" name="telefone">
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary fw-semibold">
                        <i class="fas fa-save me-1"></i>Salvar Alterações
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal de Confirmação de Exclusão -->
<div class="modal fade" id="confirmDeleteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold text-danger">
                    <i class="fas fa-exclamation-triangle me-2"></i>Confirmar Exclusão
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body p-4">
                <p class="mb-0">
                    Tem certeza de que deseja excluir o cadastro de <strong id="clienteNomeDelete">este cliente</strong>?
                </p>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <form id="deleteForm" action="excluirCliente.php" method="POST" class="d-inline">
                    <input type="hidden" name="id" id="productIdToDelete">
                    <button type="submit" class="btn btn-danger fw-semibold">
                        <i class="fas fa-trash-alt me-1"></i>Excluir
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const productIdInput   = document.getElementById('productIdToDelete');
    const clienteNomeDel   = document.getElementById('clienteNomeDelete');
    const clienteIdEdit    = document.getElementById('clienteIDEdit');
    const clienteNameEdit  = document.getElementById('edit_nome');
    const clienteDataNasc  = document.getElementById('edit_data_nascimento');
    const clienteTelefone  = document.getElementById('edit_telefone');

    document.querySelectorAll('.open-delete-modal').forEach(function (button) {
        button.addEventListener('click', function () {
            productIdInput.value = this.getAttribute('data-id') || '';
            clienteNomeDel.textContent = this.getAttribute('data-nome') || 'este cliente';
        });
    });

    document.querySelectorAll('.open-edit-modal').forEach(function (button) {
        button.addEventListener('click', function () {
            clienteIdEdit.value   = this.getAttribute('data-id') || '';
            clienteNameEdit.value = this.getAttribute('data-nome') || '';
            clienteDataNasc.value = this.getAttribute('data-data_nascimento') || '';
            clienteTelefone.value = this.getAttribute('data-telefone') || '';
        });
    });
});
</script>
