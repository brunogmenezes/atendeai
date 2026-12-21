<?php
include("config.php");
include("funcoes.php");
require_once 'auth.php';
verificarSessao();

if (!temPermissao('gerenciar_sistema')) {
    echo '<div class="alert alert-danger mt-4"><i class="fas fa-exclamation-triangle me-2"></i>Acesso Negado. Você não tem permissão para gerenciar perfis.</div>';
    return;
}

// Flash messages de formSalvarPerfil.php
$flashSuccess = $_SESSION['success_message'] ?? null;
$flashError = $_SESSION['error_message'] ?? null;
unset($_SESSION['success_message'], $_SESSION['error_message']);

// Buscar todos os perfis cadastrados
$stmtPerfis = $pdo->query("SELECT * FROM perfis ORDER BY id ASC");
$perfis = $stmtPerfis ? $stmtPerfis->fetchAll(PDO::FETCH_ASSOC) : [];

// Buscar todas as permissões cadastradas
$stmtPermissoes = $pdo->query("SELECT * FROM permissoes ORDER BY descricao ASC, nome ASC");
$permissoesDisponiveis = $stmtPermissoes ? $stmtPermissoes->fetchAll(PDO::FETCH_ASSOC) : [];

// Mapa de permissões (IDs e descrições) por perfil em uma única consulta
$perfilPermissoesMapa = [];
$perfilPermissoesDesc = [];
foreach ($perfis as $p) {
    $pid = (int)$p['id'];
    $perfilPermissoesMapa[$pid] = [];
    $perfilPermissoesDesc[$pid] = [];
}

$stmtAllMap = $pdo->query("
    SELECT pp.perfil_id, p.id AS permissao_id, p.descricao
    FROM perfil_permissoes pp
    INNER JOIN permissoes p ON p.id = pp.permissao_id
    ORDER BY p.descricao ASC
");
if ($stmtAllMap) {
    foreach ($stmtAllMap->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $pid = (int)$row['perfil_id'];
        if (isset($perfilPermissoesMapa[$pid])) {
            $perfilPermissoesMapa[$pid][] = (int)$row['permissao_id'];
            $perfilPermissoesDesc[$pid][] = (string)$row['descricao'];
        }
    }
}

// Contagem de usuários vinculados a cada perfil
$usuariosPorPerfil = [];
$totalUsuariosVinculados = 0;
try {
    $stmtUsers = $pdo->query("SELECT perfil_id, COUNT(*) AS qtd FROM usuarios WHERE perfil_id IS NOT NULL GROUP BY perfil_id");
    if ($stmtUsers) {
        foreach ($stmtUsers->fetchAll(PDO::FETCH_ASSOC) as $uRow) {
            $pid = (int)$uRow['perfil_id'];
            $qtd = (int)$uRow['qtd'];
            $usuariosPorPerfil[$pid] = $qtd;
            $totalUsuariosVinculados += $qtd;
        }
    }
} catch (Throwable $e) {
    // Segue sem interromper
}

// Definição dos segmentos de permissões para organização visual
$segmentos = [
    'Painel & Vendas' => [
        'icon' => 'fas fa-desktop',
        'iconClass' => 'kpi-icon--blue',
        'perms' => ['ver_dashboard', 'acessar_pdv', 'listar_vendas', 'estornar_venda']
    ],
    'Estoque & Mercadorias' => [
        'icon' => 'fas fa-boxes',
        'iconClass' => 'kpi-icon--amber',
        'perms' => ['listar_produtos', 'editar_produtos', 'listar_compras', 'lancar_compras']
    ],
    'Pessoas & Financeiro' => [
        'icon' => 'fas fa-wallet',
        'iconClass' => 'kpi-icon--green',
        'perms' => ['listar_clientes', 'editar_clientes', 'listar_financeiro', 'editar_financeiro']
    ],
    'Relatórios & Sistema' => [
        'icon' => 'fas fa-cogs',
        'iconClass' => 'kpi-icon--purple',
        'perms' => ['listar_relatorios', 'gerenciar_sistema', 'gerenciar_mensalidade', 'visualizar_backup', 'gerar_backup', 'baixar_backup', 'restaurar_backup']
    ]
];

$totalPerfis = count($perfis);
$totalPermissoesDisp = count($permissoesDisponiveis);
?>

<div class="exec-dashboard perfis-page">
    <?php if ($flashSuccess): ?>
        <div class="alert alert-success alert-dismissible fade show rounded-3 shadow-sm mb-3" role="alert">
            <i class="fas fa-check-circle me-2"></i><?= htmlspecialchars($flashSuccess) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
        </div>
    <?php endif; ?>
    <?php if ($flashError): ?>
        <div class="alert alert-danger alert-dismissible fade show rounded-3 shadow-sm mb-3" role="alert">
            <i class="fas fa-exclamation-triangle me-2"></i><?= htmlspecialchars($flashError) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
        </div>
    <?php endif; ?>

    <!-- Cabeçalho Executivo -->
    <div class="exec-header">
        <div>
            <h2 class="exec-header-title">Perfis & Permissões</h2>
            <p class="exec-header-subtitle">Controle o nível de acesso e os privilégios de cada grupo de colaboradores</p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2 perfis-header-actions">
            <a href="index.php?page=ListarSalarios" class="btn btn-outline-secondary btn-round btn-sm px-3 fw-semibold">
                <i class="fas fa-users me-1"></i> Colaboradores
            </a>
            <button type="button" class="btn btn-primary btn-round btn-sm px-3 fw-semibold open-add-profile-modal" data-bs-toggle="modal" data-bs-target="#profileModal">
                <i class="fa fa-plus me-1"></i> Novo Perfil
            </button>
        </div>
    </div>

    <!-- KPIs de Acesso -->
    <div class="dash-section-label">Resumo de Controle de Acesso</div>
    <div class="row g-2 g-md-3 mb-2">
        <div class="col-12 col-md-4">
            <div class="card kpi-card kpi-card--hero">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Perfis Cadastrados</span>
                        <span class="kpi-icon-badge"><i class="fas fa-user-shield"></i></span>
                    </div>
                    <div class="kpi-value"><?= $totalPerfis ?> <small style="color:rgba(226,232,240,0.8);"><?= $totalPerfis === 1 ? 'grupo' : 'grupos' ?></small></div>
                    <p class="kpi-meta"><span>Grupos de acesso personalizados</span></p>
                </div>
            </div>
        </div>

        <div class="col-6 col-md-4">
            <div class="card kpi-card kpi-card--accent-blue">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Permissões</span>
                        <span class="kpi-icon-badge kpi-icon--blue"><i class="fas fa-key"></i></span>
                    </div>
                    <div class="kpi-value"><?= $totalPermissoesDisp ?></div>
                    <p class="kpi-meta"><span>Módulos controláveis</span></p>
                </div>
            </div>
        </div>

        <div class="col-6 col-md-4">
            <div class="card kpi-card kpi-card--accent-green">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Usuários c/ Perfil</span>
                        <span class="kpi-icon-badge kpi-icon--green"><i class="fas fa-users"></i></span>
                    </div>
                    <div class="kpi-value"><?= $totalUsuariosVinculados ?></div>
                    <p class="kpi-meta"><span>Vinculados a grupos</span></p>
                </div>
            </div>
        </div>
    </div>

    <!-- Lista de Perfis (Cards Responsivos) -->
    <div class="dash-section-label">Grupos de Permissão</div>
    <?php if ($perfis): ?>
        <div class="row g-3">
            <?php foreach ($perfis as $perfil):
                $pid = (int)$perfil['id'];
                $nomePerfil = (string)$perfil['nome'];
                $perms = $perfilPermissoesDesc[$pid] ?? [];
                $qtdPerms = count($perms);
                $qtdUsers = $usuariosPorPerfil[$pid] ?? 0;
                $iniciais = mb_strtoupper(mb_substr($nomePerfil, 0, 2));
            ?>
                <div class="col-12 col-lg-6">
                    <div class="card perfil-card h-100">
                        <div class="card-header perfil-card-header">
                            <div class="d-flex align-items-center gap-2" style="min-width: 0;">
                                <span class="perfil-avatar"><?= htmlspecialchars($iniciais) ?></span>
                                <div style="min-width: 0;">
                                    <div class="d-flex align-items-center gap-2">
                                        <h5 class="perfil-card-name"><?= htmlspecialchars($nomePerfil) ?></h5>
                                        <span class="perfil-id-chip">#<?= $pid ?></span>
                                    </div>
                                    <div class="d-flex flex-wrap align-items-center gap-2 mt-1">
                                        <span class="kpi-pill kpi-pill--info">
                                            <i class="fas fa-key"></i> <?= $qtdPerms ?> <?= $qtdPerms === 1 ? 'permissão' : 'permissões' ?>
                                        </span>
                                        <span class="kpi-pill <?= $qtdUsers > 0 ? 'kpi-pill--success' : '' ?>" style="<?= $qtdUsers > 0 ? '' : 'background:#f1f5f9;color:#64748b;' ?>">
                                            <i class="fas fa-user"></i> <?= $qtdUsers ?> <?= $qtdUsers === 1 ? 'usuário' : 'usuários' ?>
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <div class="d-inline-flex align-items-center gap-1 flex-shrink-0">
                                <button type="button"
                                        class="btn btn-sm btn-outline-primary perfil-action-btn open-edit-profile-modal"
                                        data-id="<?= $pid ?>"
                                        data-nome="<?= htmlspecialchars($nomePerfil) ?>"
                                        data-bs-toggle="modal"
                                        data-bs-target="#profileModal"
                                        title="Editar perfil e permissões">
                                    <i class="fa fa-edit"></i>
                                </button>
                                <button type="button"
                                        class="btn btn-sm btn-outline-danger perfil-action-btn open-delete-profile-modal"
                                        data-id="<?= $pid ?>"
                                        data-nome="<?= htmlspecialchars($nomePerfil) ?>"
                                        data-bs-toggle="modal"
                                        data-bs-target="#deleteProfileModal"
                                        title="Excluir perfil">
                                    <i class="fas fa-trash-alt"></i>
                                </button>
                            </div>
                        </div>
                        <div class="card-body">
                            <?php if ($perms): ?>
                                <div class="perfil-perms-wrap">
                                    <?php foreach ($perms as $permDesc): ?>
                                        <span class="perfil-perm-chip">
                                            <i class="fas fa-check-circle text-success"></i>
                                            <span><?= htmlspecialchars($permDesc) ?></span>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div class="text-muted small fst-italic py-2">
                                    <i class="fas fa-lock me-1"></i>Nenhuma permissão atribuída a este perfil.
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="card chart-card">
            <div class="card-body text-center py-5 text-muted">
                <i class="fas fa-user-shield fa-2x mb-2 opacity-50 d-block"></i>
                Nenhum perfil cadastrado ainda. Clique em <strong>Novo Perfil</strong> para começar.
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Modal Unificado de Cadastro/Edição de Perfil -->
<div class="modal fade" id="profileModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-fullscreen-sm-down modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <form id="profileForm" action="formSalvarPerfil.php" method="POST">
                <input type="hidden" name="id" id="profile_id" value="">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title fw-bold mb-0" id="profileModalTitle">
                            <i class="fas fa-user-shield me-2 text-primary"></i><span id="profileModalTitleText">Novo Perfil de Acesso</span>
                        </h5>
                        <small class="text-muted" id="profilePermsCounter">0 de <?= $totalPermissoesDisp ?> permissões selecionadas</small>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-4">
                        <label for="profile_nome" class="form-label small fw-semibold text-muted mb-1">Nome do Perfil / Grupo <span class="text-danger">*</span></label>
                        <input id="profile_nome" name="nome" type="text" class="form-control fw-semibold" placeholder="Ex: Gerente Financeiro, Operador de Caixa" required />
                    </div>

                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 pb-2 border-bottom">
                        <span class="small fw-bold text-uppercase text-muted" style="letter-spacing: 0.05em;">
                            <i class="fas fa-list-check me-1 text-primary"></i>Permissões do Grupo
                        </span>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-outline-primary btn-sm btn-round py-1 px-2" id="btnMarcarTodasPerms" style="font-size: 0.74rem;">
                                Marcar todas
                            </button>
                            <button type="button" class="btn btn-outline-secondary btn-sm btn-round py-1 px-2" id="btnDesmarcarTodasPerms" style="font-size: 0.74rem;">
                                Limpar
                            </button>
                        </div>
                    </div>

                    <div class="row g-3">
                        <?php
                        $permsRenderizadas = [];
                        foreach ($segmentos as $segInfo) {
                            $permsRenderizadas = array_merge($permsRenderizadas, $segInfo['perms']);
                        }

                        $segIndex = 0;
                        foreach ($segmentos as $tituloSegmento => $segInfo):
                            $segIndex++;
                            $permsDoSegmento = array_values(array_filter(
                                $permissoesDisponiveis,
                                fn($p) => in_array($p['nome'], $segInfo['perms'], true)
                            ));
                        ?>
                            <div class="col-12 col-md-6">
                                <div class="perfil-seg-box h-100" data-seg-group="seg_<?= $segIndex ?>">
                                    <div class="perfil-seg-head">
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="perfil-seg-icon <?= $segInfo['iconClass'] ?>">
                                                <i class="<?= $segInfo['icon'] ?>"></i>
                                            </span>
                                            <span class="fw-bold small text-dark"><?= htmlspecialchars($tituloSegmento) ?></span>
                                        </div>
                                        <?php if (!empty($permsDoSegmento)): ?>
                                            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none small fw-semibold btn-toggle-seg" data-seg="seg_<?= $segIndex ?>">
                                                Alternar
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                    <div class="perfil-seg-body">
                                        <?php if (!empty($permsDoSegmento)): ?>
                                            <?php foreach ($permsDoSegmento as $permissao): ?>
                                                <label class="perfil-perm-row" for="perm_<?= (int)$permissao['id'] ?>">
                                                    <div class="form-check form-switch m-0">
                                                        <input class="form-check-input permission-checkbox"
                                                               type="checkbox"
                                                               name="permissoes[]"
                                                               value="<?= (int)$permissao['id'] ?>"
                                                               id="perm_<?= (int)$permissao['id'] ?>">
                                                    </div>
                                                    <div style="min-width:0; line-height:1.25;">
                                                        <div class="fw-semibold text-dark" style="font-size: 0.82rem;"><?= htmlspecialchars($permissao['descricao']) ?></div>
                                                        <div class="text-muted" style="font-size: 0.7rem;"><?= htmlspecialchars($permissao['nome']) ?></div>
                                                    </div>
                                                </label>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <div class="text-muted small fst-italic py-1">Nenhuma permissão neste segmento.</div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>

                        <?php
                        $outrasPerms = array_values(array_filter(
                            $permissoesDisponiveis,
                            fn($p) => !in_array($p['nome'], $permsRenderizadas, true)
                        ));
                        if (!empty($outrasPerms)):
                        ?>
                            <div class="col-12 col-md-6">
                                <div class="perfil-seg-box h-100" data-seg-group="seg_outros">
                                    <div class="perfil-seg-head">
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="perfil-seg-icon kpi-icon--slate">
                                                <i class="fas fa-ellipsis-h"></i>
                                            </span>
                                            <span class="fw-bold small text-dark">Outras Permissões</span>
                                        </div>
                                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none small fw-semibold btn-toggle-seg" data-seg="seg_outros">
                                            Alternar
                                        </button>
                                    </div>
                                    <div class="perfil-seg-body">
                                        <?php foreach ($outrasPerms as $permissao): ?>
                                            <label class="perfil-perm-row" for="perm_<?= (int)$permissao['id'] ?>">
                                                <div class="form-check form-switch m-0">
                                                    <input class="form-check-input permission-checkbox"
                                                           type="checkbox"
                                                           name="permissoes[]"
                                                           value="<?= (int)$permissao['id'] ?>"
                                                           id="perm_<?= (int)$permissao['id'] ?>">
                                                </div>
                                                <div style="min-width:0; line-height:1.25;">
                                                    <div class="fw-semibold text-dark" style="font-size: 0.82rem;"><?= htmlspecialchars($permissao['descricao']) ?></div>
                                                    <div class="text-muted" style="font-size: 0.7rem;"><?= htmlspecialchars($permissao['nome']) ?></div>
                                                </div>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light btn-round px-3" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary btn-round px-4 fw-semibold">
                        <i class="fas fa-check me-1"></i> Salvar Perfil
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal de Confirmação de Exclusão -->
<div class="modal fade" id="deleteProfileModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content">
            <form action="formSalvarPerfil.php" method="POST">
                <input type="hidden" name="id" id="delete_profile_id">
                <input type="hidden" name="action" value="excluir">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold text-danger"><i class="fas fa-exclamation-triangle me-2"></i>Excluir Perfil?</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <p class="small mb-2">Deseja excluir o perfil <strong id="delete_profile_name" class="text-dark"></strong>?</p>
                    <div class="p-2 rounded bg-light border small text-muted">
                        <i class="fas fa-info-circle text-warning me-1"></i>Colaboradores vinculados perderão as permissões deste grupo até receberem outro perfil.
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light btn-round btn-sm px-3" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-danger btn-round btn-sm px-3 fw-semibold">Sim, Excluir</button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
    .perfil-card {
        border-radius: 14px;
        border: 1px solid #e6ecf5;
        overflow: hidden;
    }
    .perfil-card-header {
        background: #ffffff;
        border-bottom: 1px solid #eef2f7;
        padding: 1rem 1.15rem;
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 0.75rem;
    }
    .perfil-avatar {
        width: 42px;
        height: 42px;
        border-radius: 11px;
        background: linear-gradient(135deg, #0f172a 0%, #1d4ed8 100%);
        color: #ffffff;
        font-size: 0.85rem;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .perfil-card-name {
        font-size: 1rem;
        font-weight: 700;
        color: #0f172a;
        margin: 0;
        line-height: 1.25;
        word-break: break-word;
    }
    .perfil-id-chip {
        font-size: 0.72rem;
        font-weight: 700;
        color: #64748b;
        background: #f1f5f9;
        padding: 2px 7px;
        border-radius: 999px;
        flex-shrink: 0;
    }
    .perfil-action-btn {
        width: 32px;
        height: 32px;
        padding: 0;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }
    .perfil-perms-wrap {
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem;
    }
    .perfil-perm-chip {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        padding: 0.28rem 0.62rem;
        border-radius: 8px;
        background: #f8fafc;
        border: 1px solid #e6ecf5;
        font-size: 0.76rem;
        font-weight: 600;
        color: #334155;
    }

    /* Segmentos dentro do Modal */
    .perfil-seg-box {
        border: 1px solid #e6ecf5;
        border-radius: 12px;
        overflow: hidden;
        background: #ffffff;
    }
    .perfil-seg-head {
        background: #f8fafc;
        border-bottom: 1px solid #eef2f7;
        padding: 0.6rem 0.85rem;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
    }
    .perfil-seg-icon {
        width: 28px;
        height: 28px;
        border-radius: 7px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.78rem;
        flex-shrink: 0;
    }
    .perfil-seg-body {
        padding: 0.45rem 0.6rem;
        display: flex;
        flex-direction: column;
        gap: 2px;
    }
    .perfil-perm-row {
        display: flex;
        align-items: center;
        gap: 0.6rem;
        padding: 0.45rem 0.5rem;
        border-radius: 8px;
        cursor: pointer;
        margin: 0;
        transition: background-color 0.15s ease;
    }
    .perfil-perm-row:hover {
        background: #f8fafc;
    }

    @media (max-width: 767.98px) {
        .perfis-header-actions {
            width: 100%;
            display: grid !important;
            grid-template-columns: auto 1fr;
        }
        .perfis-header-actions .btn {
            justify-content: center;
            padding-top: 0.5rem;
            padding-bottom: 0.5rem;
        }
        #profileModal .form-control {
            font-size: 16px;
        }
    }
</style>

<script>
const perfilPermissoesMapa = <?= json_encode($perfilPermissoesMapa) ?>;
const totalPermissoesDisp = <?= (int)$totalPermissoesDisp ?>;

document.addEventListener('DOMContentLoaded', function () {
    const profileIdInput = document.getElementById('profile_id');
    const profileNomeInput = document.getElementById('profile_nome');
    const profileModalTitleText = document.getElementById('profileModalTitleText');
    const counterEl = document.getElementById('profilePermsCounter');
    const checkboxes = document.querySelectorAll('.permission-checkbox');

    function atualizarContador() {
        if (!counterEl) return;
        let marcadas = 0;
        checkboxes.forEach(cb => { if (cb.checked) marcadas++; });
        counterEl.textContent = `${marcadas} de ${totalPermissoesDisp} permissões selecionadas`;
    }

    checkboxes.forEach(cb => cb.addEventListener('change', atualizarContador));

    document.getElementById('btnMarcarTodasPerms')?.addEventListener('click', function () {
        checkboxes.forEach(cb => cb.checked = true);
        atualizarContador();
    });

    document.getElementById('btnDesmarcarTodasPerms')?.addEventListener('click', function () {
        checkboxes.forEach(cb => cb.checked = false);
        atualizarContador();
    });

    document.querySelectorAll('.btn-toggle-seg').forEach(btn => {
        btn.addEventListener('click', function () {
            const box = document.querySelector(`[data-seg-group="${this.dataset.seg}"]`);
            if (!box) return;
            const cbs = Array.from(box.querySelectorAll('.permission-checkbox'));
            const todasMarcadas = cbs.length > 0 && cbs.every(cb => cb.checked);
            cbs.forEach(cb => cb.checked = !todasMarcadas);
            atualizarContador();
        });
    });

    // Novo Perfil
    document.querySelectorAll('.open-add-profile-modal').forEach(button => {
        button.addEventListener('click', function () {
            profileIdInput.value = '';
            profileNomeInput.value = '';
            if (profileModalTitleText) profileModalTitleText.textContent = 'Novo Perfil de Acesso';
            checkboxes.forEach(cb => cb.checked = false);
            atualizarContador();
        });
    });

    // Editar Perfil
    document.querySelectorAll('.open-edit-profile-modal').forEach(button => {
        button.addEventListener('click', function () {
            const id = this.getAttribute('data-id');
            const nome = this.getAttribute('data-nome') || '';

            profileIdInput.value = id;
            profileNomeInput.value = nome;
            if (profileModalTitleText) profileModalTitleText.textContent = 'Editar Perfil: ' + nome;

            checkboxes.forEach(cb => cb.checked = false);
            const permsAtribuidas = perfilPermissoesMapa[id] || [];
            permsAtribuidas.forEach(permId => {
                const cb = document.getElementById('perm_' + permId);
                if (cb) cb.checked = true;
            });
            atualizarContador();
        });
    });

    // Excluir Perfil
    document.querySelectorAll('.open-delete-profile-modal').forEach(button => {
        button.addEventListener('click', function () {
            document.getElementById('delete_profile_id').value = this.getAttribute('data-id');
            document.getElementById('delete_profile_name').textContent = this.getAttribute('data-nome') || '';
        });
    });
});
</script>
