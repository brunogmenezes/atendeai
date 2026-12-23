<?php
include("config.php");
include("funcoes.php");
require_once 'auth.php';
require_once 'retrospectiva_helper.php';
verificarSessao();

$anosRetro = listarAnosRetrospectiva($pdo);
$anoAtualRetro = (int)date('Y');
?>

<div class="exec-dashboard rel-page">
    <!-- Cabeçalho Executivo -->
    <div class="exec-header">
        <div>
            <h2 class="exec-header-title">Central de Relatórios</h2>
            <p class="exec-header-subtitle">Exporte relatórios gerenciais em PDF e visualize a retrospectiva anual do negócio</p>
        </div>
        <div class="exec-period-pill">
            <i class="fas fa-file-pdf text-danger"></i>
            <span>Exportação em PDF (A4)</span>
        </div>
    </div>

    <!-- Destaque: Retrospectiva do Ano -->
    <div class="dash-section-label">Retrospectiva do Ano</div>
    <div class="card rel-retro-hero mb-4">
        <div class="card-body p-4">
            <div class="row align-items-center g-3 position-relative" style="z-index:1;">
                <div class="col-lg-8">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <span class="rel-retro-badge"><i class="fas fa-trophy"></i>Especial <?= $anoAtualRetro ?></span>
                        <span class="small text-white-50">01/01/<?= $anoAtualRetro ?> até hoje (<?= date('d/m/Y') ?>)</span>
                    </div>
                    <h3 class="fw-bold text-white mb-2">Retrospectiva do Ano</h3>
                    <p class="text-white-50 mb-3" style="max-width: 640px; font-size: 0.9rem;">
                        Veja o balanço completo do ano até agora: faturamento total, quantidade de vendas, Top 5 produtos mais vendidos, forma de pagamento campeã, evolução mês a mês, dia recorde, canais (Presencial vs Online) e ranking de vendedores.
                    </p>
                    <div class="d-flex flex-wrap gap-2 small">
                        <span class="rel-retro-chip"><i class="fas fa-check text-warning me-1"></i>Faturamento & Vendas</span>
                        <span class="rel-retro-chip"><i class="fas fa-check text-warning me-1"></i>Top 5 Produtos</span>
                        <span class="rel-retro-chip"><i class="fas fa-check text-warning me-1"></i>Mês a Mês</span>
                        <span class="rel-retro-chip"><i class="fas fa-check text-warning me-1"></i>Pagamento #1</span>
                        <span class="rel-retro-chip"><i class="fas fa-check text-warning me-1"></i>Dia Recorde & Equipe</span>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="p-3 rounded-3" style="background: rgba(255,255,255,0.1); border: 1px solid rgba(255,255,255,0.18);">
                        <label for="selectAnoRetro" class="form-label small text-white-50 fw-semibold mb-1">Ano da Retrospectiva</label>
                        <select id="selectAnoRetro" class="form-select form-select-sm mb-3 fw-bold">
                            <?php foreach ($anosRetro as $anoOpt): ?>
                                <option value="<?= $anoOpt ?>" <?= $anoOpt === $anoAtualRetro ? 'selected' : '' ?>>
                                    Ano <?= $anoOpt ?><?= $anoOpt === $anoAtualRetro ? ' (até hoje)' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="d-grid gap-2">
                            <a href="index.php?page=Retrospectiva&ano=<?= $anoAtualRetro ?>" id="btnAbrirRetroTela" class="btn btn-warning fw-bold text-dark shadow-sm">
                                <i class="fas fa-chart-bar me-1"></i>Visualizar Retrospectiva
                            </a>
                            <a href="relatorios.php?tipo=retrospectiva&ano=<?= $anoAtualRetro ?>" id="btnAbrirRetroPdf" target="_blank" class="btn btn-outline-light btn-sm fw-semibold">
                                <i class="fas fa-file-pdf me-1"></i>Baixar PDF (A4)
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Seção 1: Gestão Financeira -->
    <div class="dash-section-label">Gestão Financeira</div>
    <div class="row g-3 mb-2">
        <!-- Vendas por Período -->
        <div class="col-12 col-md-6 col-lg-4">
            <div class="card rel-card rel-card--blue" role="button" tabindex="0" data-bs-toggle="modal" data-bs-target="#periodModal" data-report="Vendas por Período" data-report-type="financeiro-mensal">
                <div class="card-body">
                    <div class="rel-card-top">
                        <span class="rel-card-icon kpi-icon--blue"><i class="fas fa-shopping-bag"></i></span>
                        <span class="kpi-pill kpi-pill--info">Financeiro</span>
                    </div>
                    <h4 class="rel-card-title">Vendas por Período</h4>
                    <p class="rel-card-desc">Análise detalhada de faturamento líquido, quantidade de pedidos e resumo por forma de pagamento.</p>
                    <div class="rel-card-tags">
                        <span><i class="fas fa-check"></i> Faturamento</span>
                        <span><i class="fas fa-check"></i> Pagamentos</span>
                        <span><i class="fas fa-check"></i> Lista de pedidos</span>
                    </div>
                    <div class="rel-card-cta">
                        <span>Selecionar período</span>
                        <i class="fas fa-arrow-right"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Fluxo de Caixa -->
        <div class="col-12 col-md-6 col-lg-4">
            <div class="card rel-card rel-card--green" role="button" tabindex="0" data-bs-toggle="modal" data-bs-target="#periodModal" data-report="Fluxo de Caixa" data-report-type="fluxo-caixa">
                <div class="card-body">
                    <div class="rel-card-top">
                        <span class="rel-card-icon kpi-icon--green"><i class="fas fa-chart-line"></i></span>
                        <span class="kpi-pill kpi-pill--success">Financeiro</span>
                    </div>
                    <h4 class="rel-card-title">Fluxo de Caixa</h4>
                    <p class="rel-card-desc">Acompanhamento consolidado de entradas, saídas, estornos e saldo líquido diário no período.</p>
                    <div class="rel-card-tags">
                        <span><i class="fas fa-check"></i> Entradas</span>
                        <span><i class="fas fa-check"></i> Saídas</span>
                        <span><i class="fas fa-check"></i> Saldo líquido</span>
                    </div>
                    <div class="rel-card-cta">
                        <span>Selecionar período</span>
                        <i class="fas fa-arrow-right"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Resumo Rápido de Vendas de Hoje -->
        <div class="col-12 col-md-6 col-lg-4">
            <a href="gerar_pdf_vendas.php?dia=<?= date('d') ?>&mes=<?= date('m') ?>&ano=<?= date('Y') ?>" target="_blank" class="card rel-card rel-card--amber">
                <div class="card-body">
                    <div class="rel-card-top">
                        <span class="rel-card-icon kpi-icon--amber"><i class="fas fa-bolt"></i></span>
                        <span class="kpi-pill kpi-pill--warning">Acesso Rápido</span>
                    </div>
                    <h4 class="rel-card-title">Vendas de Hoje</h4>
                    <p class="rel-card-desc">Gere imediatamente o PDF das vendas realizadas hoje (<?= date('d/m/Y') ?>) sem precisar escolher datas.</p>
                    <div class="rel-card-tags">
                        <span><i class="fas fa-check"></i> Hoje (<?= date('d/m') ?>)</span>
                        <span><i class="fas fa-check"></i> 1 clique</span>
                    </div>
                    <div class="rel-card-cta">
                        <span>Gerar PDF agora</span>
                        <i class="fas fa-external-link-alt"></i>
                    </div>
                </div>
            </a>
        </div>
    </div>

    <!-- Seção 2: Controle Operacional -->
    <div class="dash-section-label">Controle Operacional</div>
    <div class="row g-3">
        <!-- Estoque Atual -->
        <div class="col-12 col-md-6 col-lg-4">
            <a href="relatorios.php?tipo=estoque" target="_blank" class="card rel-card rel-card--purple">
                <div class="card-body">
                    <div class="rel-card-top">
                        <span class="rel-card-icon kpi-icon--purple"><i class="fas fa-boxes"></i></span>
                        <span class="kpi-pill kpi-pill--info" style="background:rgba(124,58,237,0.1);color:#6d28d9;">Estoque</span>
                    </div>
                    <h4 class="rel-card-title">Posição de Estoque Atual</h4>
                    <p class="rel-card-desc">Inventário consolidado com quantidades físicas, custo médio, capital imobilizado e lucro potencial.</p>
                    <div class="rel-card-tags">
                        <span><i class="fas fa-check"></i> Itens físicos</span>
                        <span><i class="fas fa-check"></i> Custo & Venda</span>
                        <span><i class="fas fa-check"></i> Lucro estimado</span>
                    </div>
                    <div class="rel-card-cta">
                        <span>Gerar PDF agora</span>
                        <i class="fas fa-external-link-alt"></i>
                    </div>
                </div>
            </a>
        </div>
    </div>
</div>

<!-- Modal para Seleção de Período -->
<div class="modal fade" id="periodModal" tabindex="-1" aria-labelledby="periodModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rel-modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title fw-bold mb-0" id="periodModalLabel">Selecionar Período</h5>
                    <small class="text-muted">Relatório: <strong id="selectedReportText"></strong></small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label small fw-semibold text-muted mb-2">Atalhos Rápidos</label>
                    <div class="rel-period-pills">
                        <button type="button" class="cashflow-year-pill rel-period-btn" data-preset="today">Hoje</button>
                        <button type="button" class="cashflow-year-pill rel-period-btn" data-preset="7">7 dias</button>
                        <button type="button" class="cashflow-year-pill rel-period-btn is-active" data-preset="30">30 dias</button>
                        <button type="button" class="cashflow-year-pill rel-period-btn" data-preset="this_month">Mês Atual</button>
                        <button type="button" class="cashflow-year-pill rel-period-btn" data-preset="last_month">Mês Anterior</button>
                        <button type="button" class="cashflow-year-pill rel-period-btn" data-preset="90">90 dias</button>
                    </div>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label for="startDate" class="form-label small fw-semibold text-muted mb-1">Data Inicial</label>
                        <input type="date" class="form-control" id="startDate" required>
                    </div>
                    <div class="col-6">
                        <label for="endDate" class="form-label small fw-semibold text-muted mb-1">Data Final</label>
                        <input type="date" class="form-control" id="endDate" required>
                    </div>
                </div>

                <div id="periodSummaryBox" class="p-2 px-3 rounded-3 bg-light border small text-muted d-flex align-items-center gap-2">
                    <i class="fas fa-calendar-check text-primary"></i>
                    <span id="periodSummaryText">Selecione o intervalo desejado</span>
                </div>
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-light btn-round px-3" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary btn-round px-4 fw-semibold" id="generateReport">
                    <i class="fas fa-file-pdf me-1"></i> Gerar Relatório PDF
                </button>
            </div>
        </div>
    </div>
</div>

<style>
    .rel-retro-hero {
        position: relative;
        overflow: hidden;
        border: none !important;
        border-radius: 16px;
        background: linear-gradient(135deg, #0f172a 0%, #1e3a5f 60%, #1d4ed8 100%) !important;
        box-shadow: 0 12px 30px rgba(15, 23, 42, 0.2);
    }
    .rel-retro-hero::after {
        content: '';
        position: absolute;
        top: -55px;
        right: -55px;
        width: 220px;
        height: 220px;
        border-radius: 50%;
        background: radial-gradient(circle, rgba(251, 191, 36, 0.25) 0%, rgba(251, 191, 36, 0) 70%);
        pointer-events: none;
    }
    .rel-retro-badge {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        padding: 0.25rem 0.75rem;
        border-radius: 999px;
        background: rgba(251, 191, 36, 0.22);
        border: 1px solid rgba(251, 191, 36, 0.45);
        color: #fde68a;
        font-size: 0.72rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
    }
    .rel-retro-chip {
        display: inline-flex;
        align-items: center;
        padding: 0.2rem 0.6rem;
        border-radius: 999px;
        background: rgba(255, 255, 255, 0.1);
        color: #e2e8f0;
        font-size: 0.74rem;
        font-weight: 600;
    }
    .rel-card {
        cursor: pointer;
        height: 100%;
        border-radius: 14px;
        border: 1px solid #e6ecf5;
        background: #ffffff;
        text-decoration: none !important;
        color: inherit;
        overflow: hidden;
        transition: transform 0.22s ease, box-shadow 0.22s ease, border-color 0.22s ease;
    }
    .rel-card--blue   { border-top: 3px solid #2563eb; }
    .rel-card--green  { border-top: 3px solid #10b981; }
    .rel-card--amber  { border-top: 3px solid #f59e0b; }
    .rel-card--purple { border-top: 3px solid #7c3aed; }

    .rel-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 12px 28px rgba(15, 23, 42, 0.09);
        border-color: #cbd5e1;
    }

    .rel-card .card-body {
        padding: 1.25rem;
        display: flex;
        flex-direction: column;
        height: 100%;
    }

    .rel-card-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
        margin-bottom: 0.9rem;
    }

    .rel-card-icon {
        width: 44px;
        height: 44px;
        border-radius: 11px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1.15rem;
        flex-shrink: 0;
    }

    .rel-card-title {
        font-size: 1.05rem;
        font-weight: 700;
        color: #0f172a;
        margin: 0 0 0.4rem;
        letter-spacing: -0.015em;
    }

    .rel-card-desc {
        font-size: 0.84rem;
        color: #64748b;
        line-height: 1.5;
        margin: 0 0 1rem;
    }

    .rel-card-tags {
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem;
        margin-top: auto;
        margin-bottom: 1rem;
    }

    .rel-card-tags span {
        display: inline-flex;
        align-items: center;
        gap: 0.3rem;
        padding: 0.2rem 0.55rem;
        border-radius: 999px;
        background: #f8fafc;
        border: 1px solid #eef2f7;
        font-size: 0.72rem;
        font-weight: 600;
        color: #475569;
    }

    .rel-card-tags i {
        color: #10b981;
        font-size: 0.65rem;
    }

    .rel-card-cta {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding-top: 0.75rem;
        border-top: 1px solid #f1f5f9;
        font-size: 0.82rem;
        font-weight: 700;
        color: #2563eb;
    }

    .rel-card-cta i {
        transition: transform 0.2s ease;
    }

    .rel-card:hover .rel-card-cta i {
        transform: translateX(3px);
    }

    .rel-period-pills {
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem;
    }
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const periodModal = document.getElementById('periodModal');
    const startInput = document.getElementById('startDate');
    const endInput = document.getElementById('endDate');
    const summaryText = document.getElementById('periodSummaryText');
    const modalTitle = document.getElementById('periodModalLabel');
    const reportText = document.getElementById('selectedReportText');
    const generateBtn = document.getElementById('generateReport');
    const periodButtons = document.querySelectorAll('.rel-period-btn');

    let activeReportType = 'financeiro-mensal';

    function formatLocalYmd(dateObj) {
        const y = dateObj.getFullYear();
        const m = String(dateObj.getMonth() + 1).padStart(2, '0');
        const d = String(dateObj.getDate()).padStart(2, '0');
        return `${y}-${m}-${d}`;
    }

    function formatPtDate(ymd) {
        const parts = String(ymd || '').split('-');
        if (parts.length !== 3) return ymd;
        return `${parts[2]}/${parts[1]}/${parts[0]}`;
    }

    function updateSummary() {
        if (!summaryText) return;
        const s = startInput.value;
        const e = endInput.value;
        if (!s || !e) {
            summaryText.textContent = 'Selecione a data inicial e a data final.';
            return;
        }
        const d1 = new Date(s + 'T00:00:00');
        const d2 = new Date(e + 'T00:00:00');
        if (d1 > d2) {
            summaryText.innerHTML = '<span class="text-danger fw-semibold">A data inicial não pode ser maior que a final.</span>';
            return;
        }
        const diffDays = Math.round((d2 - d1) / (1000 * 60 * 60 * 24)) + 1;
        summaryText.innerHTML = `Intervalo de <strong>${diffDays} ${diffDays === 1 ? 'dia' : 'dias'}</strong> (${formatPtDate(s)} até ${formatPtDate(e)})`;
    }

    function applyPreset(preset) {
        const today = new Date();
        let start = new Date(today);
        let end = new Date(today);

        if (preset === 'today') {
            // hoje até hoje
        } else if (preset === 'this_month') {
            start = new Date(today.getFullYear(), today.getMonth(), 1);
        } else if (preset === 'last_month') {
            start = new Date(today.getFullYear(), today.getMonth() - 1, 1);
            end = new Date(today.getFullYear(), today.getMonth(), 0);
        } else {
            const days = parseInt(preset, 10) || 30;
            start.setDate(today.getDate() - (days - 1));
        }

        startInput.value = formatLocalYmd(start);
        endInput.value = formatLocalYmd(end);

        periodButtons.forEach(btn => {
            btn.classList.toggle('is-active', btn.dataset.preset === String(preset));
        });
        updateSummary();
    }

    if (periodModal) {
        periodModal.addEventListener('show.bs.modal', function (event) {
            const trigger = event.relatedTarget;
            const reportName = trigger?.getAttribute('data-report') || 'Relatório';
            activeReportType = trigger?.getAttribute('data-report-type') || 'financeiro-mensal';

            if (modalTitle) modalTitle.textContent = reportName;
            if (reportText) reportText.textContent = reportName;
            applyPreset('30');
        });
    }

    periodButtons.forEach(btn => {
        btn.addEventListener('click', function () {
            applyPreset(this.dataset.preset);
        });
    });

    [startInput, endInput].forEach(inp => {
        if (inp) {
            inp.addEventListener('change', function () {
                periodButtons.forEach(btn => btn.classList.remove('is-active'));
                updateSummary();
            });
        }
    });

    // Seletor de ano da Retrospectiva
    const selectAnoRetro = document.getElementById('selectAnoRetro');
    const btnAbrirRetroTela = document.getElementById('btnAbrirRetroTela');
    const btnAbrirRetroPdf = document.getElementById('btnAbrirRetroPdf');
    if (selectAnoRetro && btnAbrirRetroTela && btnAbrirRetroPdf) {
        selectAnoRetro.addEventListener('change', function () {
            const ano = encodeURIComponent(this.value);
            btnAbrirRetroTela.href = `index.php?page=Retrospectiva&ano=${ano}`;
            btnAbrirRetroPdf.href = `relatorios.php?tipo=retrospectiva&ano=${ano}`;
        });
    }

    // Suporte a tecla Enter/Espaço nos cards clicáveis
    document.querySelectorAll('.rel-card[role="button"]').forEach(card => {
        card.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                this.click();
            }
        });
    });

    function notificar(tipo, titulo, msg) {
        if (window.atendeAlert) {
            window.atendeAlert({ type: tipo === 'danger' ? 'danger' : (tipo === 'warning' ? 'warning' : 'info'), title: titulo, message: msg });
        } else if (window.$ && $.notify) {
            $.notify({ icon: 'fas fa-exclamation-circle', title: titulo, message: msg }, {
                type: tipo,
                placement: { from: 'top', align: 'right' },
                time: 2500
            });
        }
    }

    if (generateBtn) {
        generateBtn.addEventListener('click', function () {
            const startDate = startInput.value;
            const endDate = endInput.value;

            if (!startDate || !endDate) {
                notificar('warning', 'Atenção', 'Selecione a data inicial e a data final.');
                return;
            }
            if (new Date(startDate + 'T00:00:00') > new Date(endDate + 'T00:00:00')) {
                notificar('danger', 'Data inválida', 'A data inicial não pode ser maior que a data final.');
                return;
            }

            const params = new URLSearchParams({
                tipo: activeReportType,
                start: startDate,
                end: endDate
            });

            window.open(`relatorios.php?${params.toString()}`, '_blank');

            if (window.bootstrap && bootstrap.Modal) {
                bootstrap.Modal.getInstance(periodModal)?.hide();
            } else if (window.$) {
                $('#periodModal').modal('hide');
            }
        });
    }
});
</script>
