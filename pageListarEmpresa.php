<?php
include("config.php");
include("funcoes.php");
require_once 'auth.php';
verificarSessao();

$filtro = trim((string)($_GET['filtro'] ?? ''));
$valor = trim((string)($_GET['valor'] ?? ''));
$limite = 10;

$totalEmpresas = (int)(contarNumeroPorTabela('empresa', $filtro, $valor) ?? 0);
$totalPaginas = max(1, (int)ceil($totalEmpresas / $limite));
$pagina = max(1, min($totalPaginas, (int)($_GET['pagina'] ?? 1)));
$offset = ($pagina - 1) * $limite;

$empresas = buscarTabela('empresa', $filtro, $valor, $limite, $offset) ?: [];
$primeiraEmpresa = !empty($empresas) ? $empresas[0] : null;
?>

<div class="exec-dashboard emp-page">
    <?php if (isset($_GET['status'])): ?>
        <?php if ($_GET['status'] === 'success'): ?>
            <div class="alert alert-success alert-dismissible fade show rounded-3 shadow-sm mb-3" role="alert">
                <i class="fas fa-check-circle me-2"></i><?= htmlspecialchars($_GET['message'] ?? 'Operação realizada com sucesso!') ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
            </div>
        <?php elseif ($_GET['status'] === 'error'): ?>
            <div class="alert alert-danger alert-dismissible fade show rounded-3 shadow-sm mb-3" role="alert">
                <i class="fas fa-exclamation-triangle me-2"></i><?= htmlspecialchars($_GET['message'] ?? 'Ocorreu um erro ao processar a operação.') ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <!-- Cabeçalho Executivo -->
    <div class="exec-header">
        <div>
            <h2 class="exec-header-title">Dados da Empresa</h2>
            <p class="exec-header-subtitle">Identidade visual, CNPJ, endereço e WhatsApp exibidos no login, recibos e catálogo público</p>
        </div>
        <?php if ($primeiraEmpresa): ?>
            <div class="emp-header-actions">
                <button type="button"
                        class="btn btn-primary btn-round btn-sm px-3 fw-semibold open-edit-modal"
                        data-id="<?= (int)$primeiraEmpresa['id'] ?>"
                        data-nome="<?= htmlspecialchars($primeiraEmpresa['nome']) ?>"
                        data-cnpj="<?= htmlspecialchars((string)$primeiraEmpresa['cnpj']) ?>"
                        data-endereco="<?= htmlspecialchars((string)$primeiraEmpresa['endereco']) ?>"
                        data-telefone="<?= htmlspecialchars((string)$primeiraEmpresa['telefone']) ?>"
                        data-email="<?= htmlspecialchars((string)($primeiraEmpresa['email'] ?? '')) ?>"
                        data-logo="<?= htmlspecialchars((string)($primeiraEmpresa['logo'] ?? '')) ?>"
                        data-bs-toggle="modal"
                        data-bs-target="#editEmpresaModal">
                    <i class="fa fa-edit me-1"></i> Editar Dados & Logo
                </button>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($empresas): ?>
        <div class="dash-section-label">Perfil Institucional</div>
        <div class="row g-3">
            <?php foreach ($empresas as $empresa):
                $logoPath = !empty($empresa['logo']) ? 'uploads/' . $empresa['logo'] : '';
                $hasLogo = !empty($logoPath) && file_exists(__DIR__ . '/' . $logoPath);
                $temTelefone = !empty(preg_replace('/\D+/', '', (string)($empresa['telefone'] ?? '')));
                $dataAtualizacaoFmt = !empty($empresa['data_atualizacao'])
                    ? date('d/m/Y \à\s H:i', strtotime($empresa['data_atualizacao']))
                    : 'Não registrada';
            ?>
                <div class="col-12">
                    <div class="card emp-profile-card">
                        <!-- Banner Superior da Empresa -->
                        <div class="emp-hero">
                            <div class="emp-hero-main">
                                <div class="emp-logo-box">
                                    <?php if ($hasLogo): ?>
                                        <img src="<?= htmlspecialchars($logoPath) ?>" alt="Logo <?= htmlspecialchars($empresa['nome']) ?>">
                                    <?php else: ?>
                                        <div class="emp-logo-empty">
                                            <i class="fas fa-building"></i>
                                            <span>Sem logo</span>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <div class="emp-hero-info">
                                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                        <span class="emp-id-pill">#<?= (int)$empresa['id'] ?></span>
                                        <?php if ($hasLogo): ?>
                                            <span class="kpi-pill kpi-pill--hero"><i class="fas fa-check-circle"></i> Logo ativa</span>
                                        <?php else: ?>
                                            <span class="kpi-pill kpi-pill--warning"><i class="fas fa-image"></i> Sem logo</span>
                                        <?php endif; ?>
                                    </div>
                                    <h3 class="emp-name"><?= htmlspecialchars($empresa['nome']) ?></h3>
                                    <div class="emp-cnpj">
                                        <i class="fas fa-id-card me-1"></i>CNPJ: <?= htmlspecialchars(formatarCNPJ($empresa['cnpj'])) ?>
                                    </div>
                                </div>
                            </div>

                            <div class="emp-hero-cta">
                                <button type="button"
                                        class="btn btn-light btn-round btn-sm px-3 fw-semibold open-edit-modal"
                                        data-id="<?= (int)$empresa['id'] ?>"
                                        data-nome="<?= htmlspecialchars($empresa['nome']) ?>"
                                        data-cnpj="<?= htmlspecialchars((string)$empresa['cnpj']) ?>"
                                        data-endereco="<?= htmlspecialchars((string)$empresa['endereco']) ?>"
                                        data-telefone="<?= htmlspecialchars((string)$empresa['telefone']) ?>"
                                        data-email="<?= htmlspecialchars((string)($empresa['email'] ?? '')) ?>"
                                        data-logo="<?= htmlspecialchars((string)($empresa['logo'] ?? '')) ?>"
                                        data-bs-toggle="modal"
                                        data-bs-target="#editEmpresaModal">
                                    <i class="fa fa-edit me-1"></i> Editar
                                </button>
                            </div>
                        </div>

                        <!-- Detalhes em Grade Responsiva -->
                        <div class="card-body emp-details-body">
                            <div class="row g-3">
                                <div class="col-12 col-md-6">
                                    <div class="emp-info-tile">
                                        <span class="emp-info-icon kpi-icon--green">
                                            <i class="fab fa-whatsapp"></i>
                                        </span>
                                        <div class="emp-info-content">
                                            <span class="emp-info-label">Telefone / WhatsApp</span>
                                            <div class="emp-info-value">
                                                <?= $temTelefone ? htmlspecialchars(formatarTelefone($empresa['telefone'])) : '<span class="text-muted fw-normal">Não informado</span>' ?>
                                            </div>
                                            <span class="emp-info-hint">
                                                <?= $temTelefone ? 'Usado no botão "Quero esse!" do Catálogo Público' : 'Cadastre para receber pedidos do Catálogo no WhatsApp' ?>
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-12 col-md-6">
                                    <div class="emp-info-tile">
                                        <span class="emp-info-icon kpi-icon--blue">
                                            <i class="fas fa-envelope"></i>
                                        </span>
                                        <div class="emp-info-content">
                                            <span class="emp-info-label">E-mail de Contato</span>
                                            <div class="emp-info-value">
                                                <?= !empty($empresa['email']) ? htmlspecialchars($empresa['email']) : '<span class="text-muted fw-normal">Não informado</span>' ?>
                                            </div>
                                            <span class="emp-info-hint">Contato institucional da empresa</span>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-12 col-md-8">
                                    <div class="emp-info-tile">
                                        <span class="emp-info-icon kpi-icon--amber">
                                            <i class="fas fa-map-marker-alt"></i>
                                        </span>
                                        <div class="emp-info-content">
                                            <span class="emp-info-label">Endereço Completo</span>
                                            <div class="emp-info-value">
                                                <?= !empty($empresa['endereco']) ? htmlspecialchars($empresa['endereco']) : '<span class="text-muted fw-normal">Não informado</span>' ?>
                                            </div>
                                            <span class="emp-info-hint">Exibido em comprovantes e relatórios impressos</span>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-12 col-md-4">
                                    <div class="emp-info-tile">
                                        <span class="emp-info-icon kpi-icon--slate">
                                            <i class="far fa-clock"></i>
                                        </span>
                                        <div class="emp-info-content">
                                            <span class="emp-info-label">Última Atualização</span>
                                            <div class="emp-info-value" style="font-variant-numeric: tabular-nums;">
                                                <?= htmlspecialchars($dataAtualizacaoFmt) ?>
                                            </div>
                                            <span class="emp-info-hint">Registro sincronizado</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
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
            <div class="d-flex justify-content-center mt-4">
                <nav aria-label="Paginação de empresas">
                    <ul class="pagination pg-primary mb-0 flex-wrap justify-content-center">
                        <li class="page-item <?= ($pagina <= 1) ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=ListarEmpresa&pagina=<?= max(1, $pagina - 1) . $qs ?>" aria-label="Anterior">&lsaquo;</a>
                        </li>
                        <li class="page-item <?= ($pagina === 1) ? 'active' : '' ?>">
                            <a class="page-link" href="?page=ListarEmpresa&pagina=1<?= $qs ?>">1</a>
                        </li>
                        <?php if ($inicioPag > 2): ?>
                            <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                        <?php endif; ?>
                        <?php for ($i = $inicioPag; $i <= $fimPag; $i++): ?>
                            <li class="page-item <?= ($pagina === $i) ? 'active' : '' ?>">
                                <a class="page-link" href="?page=ListarEmpresa&pagina=<?= $i . $qs ?>"><?= $i ?></a>
                            </li>
                        <?php endfor; ?>
                        <?php if ($fimPag < $totalPaginas - 1): ?>
                            <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                        <?php endif; ?>
                        <li class="page-item <?= ($pagina === $totalPaginas) ? 'active' : '' ?>">
                            <a class="page-link" href="?page=ListarEmpresa&pagina=<?= $totalPaginas . $qs ?>"><?= $totalPaginas ?></a>
                        </li>
                        <li class="page-item <?= ($pagina >= $totalPaginas) ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=ListarEmpresa&pagina=<?= min($totalPaginas, $pagina + 1) . $qs ?>" aria-label="Próxima">&rsaquo;</a>
                        </li>
                    </ul>
                </nav>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <div class="card chart-card">
            <div class="card-body text-center py-5 text-muted">
                <i class="fas fa-building fa-2x mb-2 opacity-50 d-block"></i>
                Nenhum registro de empresa encontrado.
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Modal de Edição de Empresa -->
<div class="modal fade" id="editEmpresaModal" tabindex="-1" role="dialog" aria-labelledby="editEmpresaModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-fullscreen-sm-down modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="editEmpresaModalLabel">
                    <i class="fas fa-building text-primary me-2"></i>Editar Dados da Empresa
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <form id="editForm" action="editarEmpresa.php" method="POST" enctype="multipart/form-data">
                <div class="modal-body">
                    <input type="hidden" name="id" id="empresaIdEdit">
                    <input type="hidden" name="remover_logo" id="edit_remover_logo" value="0">

                    <!-- Seção da Logo da Empresa -->
                    <div class="p-3 mb-4 rounded-3 border" style="background-color: #f8fafc;">
                        <label class="form-label fw-bold text-dark d-block mb-2 small text-uppercase">
                            <i class="fas fa-image text-primary me-1"></i> Logo da Empresa
                        </label>
                        <div class="d-flex flex-column flex-sm-row align-items-center align-items-sm-start gap-3">
                            <div id="logo-preview-container" class="border rounded-3 bg-white d-flex align-items-center justify-content-center p-2 flex-shrink-0" style="width: 104px; height: 104px; box-shadow: 0 2px 6px rgba(15,23,42,0.06);">
                                <img id="edit_logo_preview" src="" alt="Prévia da Logo" style="max-width: 100%; max-height: 100%; object-fit: contain; display: none;">
                                <div id="edit_logo_placeholder" class="text-center text-muted">
                                    <i class="fas fa-image fa-2x mb-1 text-secondary opacity-50"></i>
                                    <div style="font-size: 11px;">Sem logo</div>
                                </div>
                            </div>
                            <div class="flex-grow-1 w-100">
                                <div class="mb-2">
                                    <input type="file" class="form-control" id="edit_logo" name="logo" accept="image/png, image/jpeg, image/jpg, image/webp, image/svg+xml">
                                </div>
                                <div class="small text-muted mb-2">
                                    <i class="fas fa-info-circle me-1"></i> Formatos recomendados: <strong>PNG, JPG, WEBP ou SVG</strong>. Exibida no <strong>login</strong>, na <strong>barra lateral</strong> e no <strong>catálogo público</strong>.
                                </div>
                                <div id="btn-remover-logo-container" style="display: none;">
                                    <button type="button" class="btn btn-sm btn-outline-danger btn-round" id="btn-remover-logo">
                                        <i class="fas fa-trash-alt me-1"></i> Remover logo atual
                                    </button>
                                    <span id="txt-logo-removida" class="text-danger small ms-2 fw-semibold" style="display: none;">
                                        (Será excluída ao salvar)
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Campos de Dados da Empresa -->
                    <div class="row g-3">
                        <div class="col-md-7">
                            <label for="edit_nome" class="form-label small fw-semibold text-muted mb-1">Nome / Razão Social <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="edit_nome" name="nome" required placeholder="Nome da empresa">
                        </div>
                        <div class="col-md-5">
                            <label for="edit_cnpj" class="form-label small fw-semibold text-muted mb-1">CNPJ <span class="text-danger">*</span></label>
                            <input type="text" class="form-control cnpj-mask" id="edit_cnpj" name="cnpj" required placeholder="00.000.000/0000-00">
                        </div>
                        <div class="col-12">
                            <label for="edit_endereco" class="form-label small fw-semibold text-muted mb-1">Endereço Completo <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="edit_endereco" name="endereco" required placeholder="Rua, número, bairro, cidade - UF">
                        </div>
                        <div class="col-md-6">
                            <label for="edit_telefone" class="form-label small fw-semibold text-muted mb-1">Telefone / WhatsApp <span class="fw-normal">(Opcional)</span></label>
                            <input type="text" class="form-control phone-mask" id="edit_telefone" name="telefone" placeholder="(00) 00000-0000">
                        </div>
                        <div class="col-md-6">
                            <label for="edit_email" class="form-label small fw-semibold text-muted mb-1">E-mail <span class="fw-normal">(Opcional)</span></label>
                            <input type="email" class="form-control" id="edit_email" name="email" placeholder="contato@empresa.com">
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light btn-round px-3" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary btn-round px-4 fw-semibold">
                        <i class="fas fa-save me-1"></i> Salvar Alterações
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
    .emp-profile-card {
        border-radius: 16px;
        border: 1px solid #e6ecf5;
        overflow: hidden;
    }

    .emp-hero {
        background: linear-gradient(135deg, #0f172a 0%, #1e3a5f 65%, #1d4ed8 100%);
        color: #ffffff;
        padding: 1.4rem 1.5rem;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 1rem;
        position: relative;
        overflow: hidden;
    }

    .emp-hero::after {
        content: '';
        position: absolute;
        top: -50px;
        right: -50px;
        width: 180px;
        height: 180px;
        border-radius: 50%;
        background: radial-gradient(circle, rgba(56, 189, 248, 0.22) 0%, rgba(56, 189, 248, 0) 70%);
        pointer-events: none;
    }

    .emp-hero-main {
        display: flex;
        align-items: center;
        gap: 1.1rem;
        min-width: 0;
        position: relative;
        z-index: 1;
    }

    .emp-logo-box {
        width: 86px;
        height: 86px;
        border-radius: 16px;
        background: #ffffff;
        padding: 8px;
        display: flex;
        align-items: center;
        justify-content: center;
        box-shadow: 0 8px 20px rgba(0, 0, 0, 0.22);
        flex-shrink: 0;
    }

    .emp-logo-box img {
        max-width: 100%;
        max-height: 100%;
        object-fit: contain;
        display: block;
    }

    .emp-logo-empty {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        color: #94a3b8;
        gap: 4px;
    }

    .emp-logo-empty i {
        font-size: 1.6rem;
    }

    .emp-logo-empty span {
        font-size: 0.65rem;
        font-weight: 600;
    }

    .emp-hero-info {
        min-width: 0;
    }

    .emp-id-pill {
        display: inline-flex;
        align-items: center;
        padding: 2px 8px;
        border-radius: 999px;
        background: rgba(255, 255, 255, 0.14);
        color: #e2e8f0;
        font-size: 0.72rem;
        font-weight: 700;
    }

    .emp-name {
        font-size: 1.35rem;
        font-weight: 700;
        color: #ffffff;
        margin: 0 0 0.2rem;
        letter-spacing: -0.02em;
        word-break: break-word;
    }

    .emp-cnpj {
        font-size: 0.85rem;
        color: rgba(226, 232, 240, 0.85);
        font-variant-numeric: tabular-nums;
    }

    .emp-hero-cta {
        position: relative;
        z-index: 1;
    }

    .emp-details-body {
        padding: 1.35rem 1.5rem;
        background: #ffffff;
    }

    .emp-info-tile {
        display: flex;
        align-items: flex-start;
        gap: 0.85rem;
        padding: 0.95rem 1rem;
        border-radius: 12px;
        background: #f8fafc;
        border: 1px solid #eef2f7;
        height: 100%;
    }

    .emp-info-icon {
        width: 40px;
        height: 40px;
        border-radius: 10px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1.05rem;
        flex-shrink: 0;
    }

    .emp-info-content {
        min-width: 0;
        flex-grow: 1;
    }

    .emp-info-label {
        display: block;
        font-size: 0.7rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #64748b;
        margin-bottom: 0.2rem;
    }

    .emp-info-value {
        font-size: 0.95rem;
        font-weight: 700;
        color: #0f172a;
        word-break: break-word;
        line-height: 1.35;
    }

    .emp-info-hint {
        display: block;
        font-size: 0.74rem;
        color: #64748b;
        margin-top: 0.2rem;
    }

    @media (max-width: 767.98px) {
        .emp-header-actions {
            width: 100%;
        }
        .emp-header-actions .btn {
            width: 100%;
            padding-top: 0.55rem;
            padding-bottom: 0.55rem;
        }
        .emp-hero {
            padding: 1.15rem;
            flex-direction: column;
            align-items: flex-start;
        }
        .emp-logo-box {
            width: 68px;
            height: 68px;
            border-radius: 12px;
        }
        .emp-name {
            font-size: 1.12rem;
        }
        .emp-hero-cta {
            width: 100%;
        }
        .emp-hero-cta .btn {
            width: 100%;
        }
        .emp-details-body {
            padding: 1rem !important;
        }
        #editEmpresaModal .form-control {
            font-size: 16px;
        }
    }
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const editButtons = document.querySelectorAll('.open-edit-modal');
    const empresaIdEdit = document.getElementById('empresaIdEdit');
    const empresaNomeEdit = document.getElementById('edit_nome');
    const empresaCnpjEdit = document.getElementById('edit_cnpj');
    const empresaEnderecoEdit = document.getElementById('edit_endereco');
    const empresaTelefoneEdit = document.getElementById('edit_telefone');
    const empresaEmailEdit = document.getElementById('edit_email');
    const editLogoInput = document.getElementById('edit_logo');
    const editLogoPreview = document.getElementById('edit_logo_preview');
    const editLogoPlaceholder = document.getElementById('edit_logo_placeholder');
    const btnRemoverLogoContainer = document.getElementById('btn-remover-logo-container');
    const btnRemoverLogo = document.getElementById('btn-remover-logo');
    const editRemoverLogoInput = document.getElementById('edit_remover_logo');
    const txtLogoRemovida = document.getElementById('txt-logo-removida');

    let currentLogoFile = '';

    editButtons.forEach(button => {
        button.addEventListener('click', function () {
            const id = this.getAttribute('data-id');
            const nome = this.getAttribute('data-nome') || '';
            const cnpj = this.getAttribute('data-cnpj') || '';
            const endereco = this.getAttribute('data-endereco') || '';
            const telefone = this.getAttribute('data-telefone') || '';
            const email = this.getAttribute('data-email') || '';
            const logo = this.getAttribute('data-logo') || '';

            empresaIdEdit.value = id;
            empresaNomeEdit.value = nome;
            empresaCnpjEdit.value = cnpj;
            empresaEnderecoEdit.value = endereco;
            empresaTelefoneEdit.value = telefone;
            if (empresaEmailEdit) empresaEmailEdit.value = email;

            currentLogoFile = logo;
            editRemoverLogoInput.value = '0';
            if (editLogoInput) editLogoInput.value = '';
            if (txtLogoRemovida) txtLogoRemovida.style.display = 'none';

            if (logo && logo.trim() !== '') {
                editLogoPreview.src = 'uploads/' + logo;
                editLogoPreview.style.display = 'block';
                editLogoPlaceholder.style.display = 'none';
                btnRemoverLogoContainer.style.display = 'block';
                if (btnRemoverLogo) {
                    btnRemoverLogo.innerHTML = '<i class="fas fa-trash-alt me-1"></i> Remover logo atual';
                    btnRemoverLogo.classList.remove('btn-outline-secondary');
                    btnRemoverLogo.classList.add('btn-outline-danger');
                }
            } else {
                editLogoPreview.src = '';
                editLogoPreview.style.display = 'none';
                editLogoPlaceholder.style.display = 'block';
                btnRemoverLogoContainer.style.display = 'none';
            }
        });
    });

    if (editLogoInput) {
        editLogoInput.addEventListener('change', function () {
            const file = this.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function (e) {
                    editLogoPreview.src = e.target.result;
                    editLogoPreview.style.display = 'block';
                    editLogoPlaceholder.style.display = 'none';
                    editRemoverLogoInput.value = '0';
                    if (txtLogoRemovida) txtLogoRemovida.style.display = 'none';
                };
                reader.readAsDataURL(file);
            }
        });
    }

    if (btnRemoverLogo) {
        btnRemoverLogo.addEventListener('click', function () {
            if (editRemoverLogoInput.value === '0') {
                editRemoverLogoInput.value = '1';
                editLogoInput.value = '';
                editLogoPreview.style.display = 'none';
                editLogoPlaceholder.style.display = 'block';
                if (txtLogoRemovida) txtLogoRemovida.style.display = 'inline';
                btnRemoverLogo.innerHTML = '<i class="fas fa-undo me-1"></i> Desfazer remoção';
                btnRemoverLogo.classList.remove('btn-outline-danger');
                btnRemoverLogo.classList.add('btn-outline-secondary');
            } else {
                editRemoverLogoInput.value = '0';
                if (txtLogoRemovida) txtLogoRemovida.style.display = 'none';
                if (currentLogoFile) {
                    editLogoPreview.src = 'uploads/' + currentLogoFile;
                    editLogoPreview.style.display = 'block';
                    editLogoPlaceholder.style.display = 'none';
                }
                btnRemoverLogo.innerHTML = '<i class="fas fa-trash-alt me-1"></i> Remover logo atual';
                btnRemoverLogo.classList.remove('btn-outline-secondary');
                btnRemoverLogo.classList.add('btn-outline-danger');
            }
        });
    }

    if (typeof $ !== 'undefined' && $.fn.inputmask) {
        $('.cnpj-mask').inputmask('99.999.999/9999-99');
        $('.phone-mask').inputmask('(99) 9999-9999[9]');
    }
});
</script>
