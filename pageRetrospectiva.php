<?php
require_once 'config.php';
require_once 'funcoes.php';
require_once 'auth.php';
require_once 'retrospectiva_helper.php';
verificarSessao();

$anosDisponiveis = listarAnosRetrospectiva($pdo);
$anoSelecionado  = isset($_GET['ano']) && is_numeric($_GET['ano']) ? (int)$_GET['ano'] : (int)date('Y');
if (!in_array($anoSelecionado, $anosDisponiveis, true)) {
    $anoSelecionado = $anosDisponiveis[0] ?? (int)date('Y');
}

$retro   = obterDadosRetrospectivaAnual($pdo, $anoSelecionado);
$resumo  = $retro['resumo'];
$comp    = $retro['comparativo'];
$melhorM = $retro['melhor_mes'];
$formaTop = $retro['forma_mais_aceita'];

$chartLabels = array_map(static fn($m) => $m['curto'], $retro['mensal']);
$chartValues = array_map(static fn($m) => round((float)$m['faturamento'], 2), $retro['mensal']);
$chartColors = array_map(static fn($m) => $m['eh_campeao'] ? '#f59e0b' : '#2563eb', $retro['mensal']);
?>

<style>
    .retro-hero {
        position: relative;
        overflow: hidden;
        border-radius: 18px;
        background: linear-gradient(135deg, #0f172a 0%, #1e3a5f 58%, #1d4ed8 100%);
        color: #ffffff;
        padding: 1.65rem 1.85rem;
        box-shadow: 0 14px 34px rgba(15, 23, 42, 0.22);
    }
    .retro-hero::after {
        content: '';
        position: absolute;
        top: -60px;
        right: -50px;
        width: 240px;
        height: 240px;
        border-radius: 50%;
        background: radial-gradient(circle, rgba(251, 191, 36, 0.26) 0%, rgba(251, 191, 36, 0) 70%);
        pointer-events: none;
    }
    .retro-badge-gold {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        padding: 0.28rem 0.8rem;
        border-radius: 999px;
        background: rgba(251, 191, 36, 0.2);
        border: 1px solid rgba(251, 191, 36, 0.45);
        color: #fde68a;
        font-size: 0.74rem;
        font-weight: 700;
        letter-spacing: 0.04em;
        text-transform: uppercase;
    }
    .retro-hero-amount {
        font-size: 2.35rem;
        font-weight: 800;
        letter-spacing: -0.03em;
        line-height: 1.1;
        font-variant-numeric: tabular-nums;
    }
    .retro-rank-num {
        width: 30px;
        height: 30px;
        border-radius: 9px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-weight: 800;
        font-size: 0.8rem;
        flex-shrink: 0;
        background: #f1f5f9;
        color: #334155;
    }
    .retro-rank-num--1 { background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); color: #ffffff; }
    .retro-rank-num--2 { background: linear-gradient(135deg, #64748b 0%, #475569 100%); color: #ffffff; }
    .retro-rank-num--3 { background: linear-gradient(135deg, #b45309 0%, #92400e 100%); color: #ffffff; }

    .retro-bar-track {
        height: 8px;
        border-radius: 999px;
        background: #eef2f7;
        overflow: hidden;
    }
    .retro-bar-fill {
        height: 100%;
        border-radius: 999px;
        background: linear-gradient(90deg, #2563eb 0%, #3b82f6 100%);
    }
    .retro-bar-fill--gold {
        background: linear-gradient(90deg, #f59e0b 0%, #fbbf24 100%);
    }
    .retro-bar-fill--green {
        background: linear-gradient(90deg, #10b981 0%, #34d399 100%);
    }
    .retro-table th {
        font-size: 0.7rem;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: #64748b;
        font-weight: 700;
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        padding: 0.7rem 0.9rem;
    }
    .retro-table td {
        padding: 0.72rem 0.9rem;
        vertical-align: middle;
        border-color: #f1f5f9;
        font-variant-numeric: tabular-nums;
    }
    .retro-row-campeao {
        background: rgba(251, 191, 36, 0.09) !important;
    }
    .retro-insight-box {
        border: 1px solid #e6ecf5;
        border-radius: 14px;
        background: #ffffff;
        padding: 1rem 1.15rem;
        height: 100%;
        box-shadow: var(--shadow-sm);
    }
    @media (max-width: 767.98px) {
        .retro-hero { padding: 1.25rem 1.15rem; }
        .retro-hero-amount { font-size: 1.8rem; }
    }
</style>

<div class="exec-dashboard">
    <!-- Cabeçalho Executivo -->
    <div class="exec-header">
        <div>
            <div class="mb-1">
                <a href="index.php?page=ListarRelatorios" class="small text-decoration-none text-muted fw-semibold">
                    <i class="fas fa-arrow-left me-1"></i>Voltar para Central de Relatórios
                </a>
            </div>
            <h1 class="exec-header-title">
                <i class="fas fa-trophy text-warning me-2"></i>Retrospectiva <?= $anoSelecionado ?>
            </h1>
            <p class="exec-header-subtitle">
                <?= htmlspecialchars((string)($retro['empresa']['nome'] ?? 'Minha Empresa')) ?> &bull; Período: <?= htmlspecialchars($retro['periodo_label']) ?>
            </p>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2">
            <!-- Seletor de Ano -->
            <div class="d-flex align-items-center gap-1">
                <?php foreach ($anosDisponiveis as $anoOp): ?>
                    <a href="index.php?page=Retrospectiva&ano=<?= $anoOp ?>"
                       class="cashflow-year-pill <?= $anoOp === $anoSelecionado ? 'is-active' : '' ?>">
                        <?= $anoOp ?>
                    </a>
                <?php endforeach; ?>
            </div>

            <a href="relatorios.php?tipo=retrospectiva&ano=<?= $anoSelecionado ?>"
               target="_blank"
               class="btn btn-primary fw-semibold rounded-pill px-3 shadow-sm">
                <i class="fas fa-file-pdf me-1"></i>Exportar PDF (A4)
            </a>
        </div>
    </div>

    <!-- Hero Faturamento Anual -->
    <div class="retro-hero mb-4">
        <div class="row align-items-center g-4 position-relative" style="z-index:1;">
            <div class="col-lg-7">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <span class="retro-badge-gold">
                        <i class="fas fa-star"></i>Retrospectiva <?= $anoSelecionado ?>
                    </span>
                    <?php if ($comp['variacao_pct'] !== null): ?>
                        <?php $cresceu = $comp['variacao_pct'] >= 0; ?>
                        <span class="badge rounded-pill px-2 py-1 <?= $cresceu ? 'bg-success' : 'bg-danger' ?>">
                            <i class="fas <?= $cresceu ? 'fa-arrow-up' : 'fa-arrow-down' ?> me-1"></i>
                            <?= ($cresceu ? '+' : '') . number_format($comp['variacao_pct'], 1, ',', '.') ?>% vs <?= $comp['ano_anterior'] ?>
                        </span>
                    <?php endif; ?>
                </div>
                <div class="small text-white-50 text-uppercase fw-bold" style="letter-spacing:0.07em;">Faturamento Líquido Acumulado</div>
                <div class="retro-hero-amount my-1">
                    R$ <?= number_format($resumo['faturamento_liquido'], 2, ',', '.') ?>
                </div>
                <div class="d-flex flex-wrap gap-3 small text-white-50 mt-2">
                    <span><i class="fas fa-receipt me-1 text-info"></i><strong class="text-white"><?= number_format($resumo['total_vendas'], 0, ',', '.') ?></strong> vendas concluídas</span>
                    <span><i class="fas fa-cubes me-1 text-warning"></i><strong class="text-white"><?= number_format($resumo['total_itens'], 0, ',', '.') ?></strong> itens vendidos</span>
                    <span><i class="fas fa-calendar-check me-1 text-success"></i><strong class="text-white"><?= $resumo['dias_com_vendas'] ?></strong> dias com movimento</span>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="row g-2">
                    <div class="col-6">
                        <div class="p-3 rounded-3" style="background:rgba(255,255,255,0.1);border:1px solid rgba(255,255,255,0.15);">
                            <div class="small text-white-50">Mês Campeão</div>
                            <div class="fw-bold fs-6 text-warning mt-1">
                                <?= $melhorM ? htmlspecialchars($melhorM['nome']) : '—' ?>
                            </div>
                            <div class="small text-white">
                                <?= $melhorM ? ('R$ ' . number_format($melhorM['faturamento'], 2, ',', '.')) : 'Sem dados' ?>
                            </div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="p-3 rounded-3" style="background:rgba(255,255,255,0.1);border:1px solid rgba(255,255,255,0.15);">
                            <div class="small text-white-50">Pagamento #1</div>
                            <div class="fw-bold fs-6 text-info mt-1 text-truncate" title="<?= $formaTop ? htmlspecialchars($formaTop['forma']) : '' ?>">
                                <?= $formaTop ? htmlspecialchars($formaTop['forma']) : '—' ?>
                            </div>
                            <div class="small text-white">
                                <?= $formaTop ? (number_format($formaTop['pct_valor'], 1, ',', '.') . '% do total') : 'Sem dados' ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- 4 KPIs Executivos -->
    <div class="dash-section-label">Indicadores do Ano</div>
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <div class="card kpi-card kpi-card--accent-blue">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Total de Vendas</span>
                        <span class="kpi-icon-badge kpi-icon--blue"><i class="fas fa-shopping-bag"></i></span>
                    </div>
                    <div class="kpi-value"><?= number_format($resumo['total_vendas'], 0, ',', '.') ?></div>
                    <p class="kpi-meta"><?= number_format($resumo['itens_por_venda'], 1, ',', '.') ?> itens/venda em média</p>
                </div>
            </div>
        </div>

        <div class="col-6 col-xl-3">
            <div class="card kpi-card kpi-card--accent-green">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Ticket Médio</span>
                        <span class="kpi-icon-badge kpi-icon--green"><i class="fas fa-receipt"></i></span>
                    </div>
                    <div class="kpi-value">R$ <?= number_format($resumo['ticket_medio'], 2, ',', '.') ?></div>
                    <p class="kpi-meta">Média diária R$ <?= number_format($resumo['media_diaria'], 2, ',', '.') ?></p>
                </div>
            </div>
        </div>

        <div class="col-6 col-xl-3">
            <div class="card kpi-card kpi-card--accent-purple">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Lucro Bruto Est.</span>
                        <span class="kpi-icon-badge kpi-icon--purple"><i class="fas fa-chart-line"></i></span>
                    </div>
                    <div class="kpi-value">R$ <?= number_format($resumo['lucro_estimado'], 2, ',', '.') ?></div>
                    <p class="kpi-meta">
                        <span class="kpi-pill kpi-pill--success">Margem <?= number_format($resumo['margem_estimada'], 1, ',', '.') ?>%</span>
                    </p>
                </div>
            </div>
        </div>

        <?php $totalEstornosDescontos = $resumo['valor_estornos'] + $resumo['total_descontos']; ?>
        <div class="col-6 col-xl-3">
            <div class="card kpi-card kpi-card--accent-amber">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Estornos & Descontos</span>
                        <span class="kpi-icon-badge kpi-icon--amber"><i class="fas fa-undo-alt"></i></span>
                    </div>
                    <div class="kpi-value">R$ <?= number_format($totalEstornosDescontos, 2, ',', '.') ?></div>
                    <p class="kpi-meta">
                        <?= $resumo['total_estornos'] ?> estorno(s)<?= $resumo['total_descontos'] > 0 ? ' (R$ ' . number_format($resumo['valor_estornos'], 2, ',', '.') . ')' : '' ?>
                        &middot; Desc.: R$ <?= number_format($resumo['total_descontos'], 2, ',', '.') ?>
                    </p>
                </div>
            </div>
        </div>
    </div>

    <!-- Gráfico + Tabela Mês a Mês -->
    <div class="dash-section-label">Faturamento Mês a Mês</div>
    <div class="row g-3 mb-4">
        <div class="col-12 col-xl-7">
            <div class="card chart-card h-100">
                <div class="card-header py-3 px-4 d-flex align-items-center justify-content-between">
                    <h5 class="card-title mb-0">
                        <i class="fas fa-chart-bar text-primary me-2"></i>Evolução Mensal (<?= $anoSelecionado ?>)
                    </h5>
                    <?php if ($melhorM): ?>
                        <span class="kpi-pill kpi-pill--warning">
                            <i class="fas fa-crown"></i>Campeão: <?= htmlspecialchars($melhorM['nome']) ?>
                        </span>
                    <?php endif; ?>
                </div>
                <div class="card-body p-3 p-md-4">
                    <div style="position:relative; height: 290px;">
                        <canvas id="retroMonthlyChart"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-5">
            <div class="card chart-card h-100">
                <div class="card-header py-3 px-4">
                    <h5 class="card-title mb-0">
                        <i class="far fa-calendar-alt text-primary me-2"></i>Detalhamento Mensal
                    </h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive" style="max-height: 330px;">
                        <table class="table table-hover retro-table mb-0">
                            <thead>
                                <tr>
                                    <th>Mês</th>
                                    <th class="text-center">Vendas</th>
                                    <th class="text-end">Faturamento</th>
                                    <th class="text-end">%</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($retro['mensal'] as $m): ?>
                                    <tr class="<?= $m['eh_campeao'] ? 'retro-row-campeao' : '' ?>">
                                        <td class="fw-semibold text-dark">
                                            <?= htmlspecialchars($m['nome']) ?>
                                            <?php if ($m['eh_campeao']): ?>
                                                <i class="fas fa-trophy text-warning ms-1" title="Mês com maior faturamento"></i>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center text-muted"><?= number_format($m['qtd_vendas'], 0, ',', '.') ?></td>
                                        <td class="text-end fw-bold <?= $m['eh_campeao'] ? 'text-warning' : 'text-dark' ?>">
                                            R$ <?= number_format($m['faturamento'], 2, ',', '.') ?>
                                        </td>
                                        <td class="text-end small text-muted"><?= number_format($m['pct_total'], 1, ',', '.') ?>%</td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Top 5 Produtos + Formas de Pagamento -->
    <div class="dash-section-label">Produtos & Formas de Pagamento</div>
    <div class="row g-3 mb-4">
        <div class="col-12 col-lg-6">
            <div class="card chart-card h-100">
                <div class="card-header py-3 px-4 d-flex align-items-center justify-content-between">
                    <h5 class="card-title mb-0">
                        <i class="fas fa-medal text-warning me-2"></i>Top 5 Produtos Mais Vendidos
                    </h5>
                    <span class="text-muted small"><?= number_format($resumo['produtos_distintos'], 0, ',', '.') ?> produtos distintos</span>
                </div>
                <div class="card-body p-3 p-md-4">
                    <?php if (empty($retro['top_produtos'])): ?>
                        <div class="text-center text-muted py-4">Nenhuma venda registrada neste ano.</div>
                    <?php else: ?>
                        <div class="d-flex flex-column gap-3">
                            <?php foreach ($retro['top_produtos'] as $idx => $tp):
                                $pos = $idx + 1;
                                $rankCls = $pos <= 3 ? ('retro-rank-num--' . $pos) : '';
                            ?>
                            <div>
                                <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                                    <div class="d-flex align-items-center gap-2 min-w-0">
                                        <span class="retro-rank-num <?= $rankCls ?>"><?= $pos ?>º</span>
                                        <div class="min-w-0">
                                            <div class="fw-bold text-dark text-truncate"><?= htmlspecialchars($tp['nome']) ?></div>
                                            <small class="text-muted"><?= number_format($tp['qtd_vendida'], 0, ',', '.') ?> un &bull; <?= $tp['qtd_pedidos'] ?> pedido(s)</small>
                                        </div>
                                    </div>
                                    <div class="text-end flex-shrink-0">
                                        <div class="fw-bold text-primary">R$ <?= number_format($tp['receita_gerada'], 2, ',', '.') ?></div>
                                    </div>
                                </div>
                                <div class="retro-bar-track">
                                    <div class="retro-bar-fill <?= $pos === 1 ? 'retro-bar-fill--gold' : '' ?>" style="width: <?= $tp['pct_barra'] ?>%;"></div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <div class="card chart-card h-100">
                <div class="card-header py-3 px-4 d-flex align-items-center justify-content-between">
                    <h5 class="card-title mb-0">
                        <i class="fas fa-credit-card text-success me-2"></i>Formas de Pagamento Mais Aceitas
                    </h5>
                    <?php if ($formaTop): ?>
                        <span class="kpi-pill kpi-pill--success">#1 <?= htmlspecialchars($formaTop['forma']) ?></span>
                    <?php endif; ?>
                </div>
                <div class="card-body p-3 p-md-4">
                    <?php if (empty($retro['formas_pagamento'])): ?>
                        <div class="text-center text-muted py-4">Nenhum pagamento registrado neste ano.</div>
                    <?php else: ?>
                        <div class="d-flex flex-column gap-3">
                            <?php foreach ($retro['formas_pagamento'] as $idx => $fp): ?>
                            <div>
                                <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                                    <div>
                                        <span class="fw-bold text-dark"><?= htmlspecialchars($fp['forma']) ?></span>
                                        <?php if ($idx === 0): ?>
                                            <span class="kpi-pill kpi-pill--success ms-1">Mais usada</span>
                                        <?php endif; ?>
                                        <div class="small text-muted"><?= number_format($fp['qtd_vendas'], 0, ',', '.') ?> venda(s) &bull; <?= number_format($fp['pct_valor'], 1, ',', '.') ?>%</div>
                                    </div>
                                    <div class="fw-bold text-success">R$ <?= number_format($fp['total_valor'], 2, ',', '.') ?></div>
                                </div>
                                <div class="retro-bar-track">
                                    <div class="retro-bar-fill retro-bar-fill--green" style="width: <?= min(100, round($fp['pct_valor'], 1)) ?>%;"></div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Destaques Estratégicos Extras -->
    <div class="dash-section-label">Destaques & Inteligência do Ano</div>
    <div class="row g-3 mb-4">
        <div class="col-12 col-md-4">
            <div class="retro-insight-box">
                <div class="d-flex align-items-center gap-2 mb-2">
                    <span class="kpi-icon-badge kpi-icon--amber"><i class="fas fa-fire"></i></span>
                    <div>
                        <div class="small text-muted fw-bold text-uppercase">Dia Recorde de Vendas</div>
                        <div class="fw-bold text-dark">
                            <?= $retro['dia_recorde'] ? htmlspecialchars($retro['dia_recorde']['dia_fmt']) : '—' ?>
                        </div>
                    </div>
                </div>
                <?php if ($retro['dia_recorde']): ?>
                    <div class="h4 fw-bold text-primary mb-1">R$ <?= number_format($retro['dia_recorde']['faturamento'], 2, ',', '.') ?></div>
                    <small class="text-muted"><?= number_format($retro['dia_recorde']['qtd_vendas'], 0, ',', '.') ?> vendas realizadas em um único dia!</small>
                <?php else: ?>
                    <small class="text-muted">Sem registros neste ano.</small>
                <?php endif; ?>
            </div>
        </div>

        <div class="col-12 col-md-4">
            <div class="retro-insight-box">
                <div class="d-flex align-items-center gap-2 mb-2">
                    <span class="kpi-icon-badge kpi-icon--blue"><i class="fas fa-calendar-week"></i></span>
                    <div>
                        <div class="small text-muted fw-bold text-uppercase">Dia da Semana Mais Forte</div>
                        <div class="fw-bold text-dark">
                            <?= $retro['melhor_dia_semana'] ? htmlspecialchars($retro['melhor_dia_semana']['nome']) : '—' ?>
                        </div>
                    </div>
                </div>
                <?php if ($retro['melhor_dia_semana']): ?>
                    <div class="h4 fw-bold text-success mb-1">R$ <?= number_format($retro['melhor_dia_semana']['faturamento'], 2, ',', '.') ?></div>
                    <small class="text-muted"><?= number_format($retro['melhor_dia_semana']['qtd_vendas'], 0, ',', '.') ?> vendas acumuladas neste dia da semana.</small>
                <?php else: ?>
                    <small class="text-muted">Sem registros neste ano.</small>
                <?php endif; ?>
            </div>
        </div>

        <div class="col-12 col-md-4">
            <div class="retro-insight-box">
                <div class="d-flex align-items-center gap-2 mb-2">
                    <span class="kpi-icon-badge kpi-icon--purple"><i class="fas fa-store"></i></span>
                    <div>
                        <div class="small text-muted fw-bold text-uppercase">Presencial vs Online</div>
                        <div class="fw-bold text-dark">Canais de Venda</div>
                    </div>
                </div>
                <?php if (empty($retro['canais'])): ?>
                    <small class="text-muted">Sem dados de canal neste ano.</small>
                <?php else: ?>
                    <div class="d-flex flex-column gap-2 mt-2">
                        <?php foreach ($retro['canais'] as $cn): ?>
                            <div class="d-flex justify-content-between align-items-center small">
                                <span class="fw-semibold text-dark"><?= htmlspecialchars($cn['nome']) ?></span>
                                <span class="text-muted">
                                    <strong><?= number_format($cn['pct'], 1, ',', '.') ?>%</strong>
                                    (R$ <?= number_format($cn['faturamento'], 2, ',', '.') ?>)
                                </span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Ranking de Vendedores -->
    <?php if (!empty($retro['vendedores'])): ?>
        <div class="card chart-card">
            <div class="card-header py-3 px-4">
                <h5 class="card-title mb-0">
                    <i class="fas fa-user-tie text-primary me-2"></i>Desempenho da Equipe (Vendedores)
                </h5>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover retro-table mb-0">
                        <thead>
                            <tr>
                                <th class="ps-4">Vendedor</th>
                                <th class="text-center">Vendas</th>
                                <th class="text-end">Ticket Médio</th>
                                <th class="text-end">Faturamento</th>
                                <th class="text-end pe-4">Participação</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($retro['vendedores'] as $idx => $vd): ?>
                                <tr>
                                    <td class="ps-4 fw-bold text-dark">
                                        <?= ($idx + 1) ?>º <?= htmlspecialchars($vd['nome']) ?>
                                    </td>
                                    <td class="text-center"><?= number_format($vd['qtd_vendas'], 0, ',', '.') ?></td>
                                    <td class="text-end text-muted">R$ <?= number_format($vd['ticket_medio'], 2, ',', '.') ?></td>
                                    <td class="text-end fw-bold text-primary">R$ <?= number_format($vd['faturamento'], 2, ',', '.') ?></td>
                                    <td class="text-end pe-4"><span class="kpi-pill kpi-pill--info"><?= number_format($vd['pct'], 1, ',', '.') ?>%</span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const canvas = document.getElementById('retroMonthlyChart');
    if (!canvas || typeof Chart === 'undefined') return;

    const labels = <?= json_encode($chartLabels, JSON_UNESCAPED_UNICODE) ?>;
    const values = <?= json_encode($chartValues) ?>;
    const colors = <?= json_encode($chartColors) ?>;

    new Chart(canvas.getContext('2d'), {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [{
                label: 'Faturamento (R$)',
                data: values,
                backgroundColor: colors,
                borderRadius: 8,
                maxBarThickness: 38
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: function (ctx) {
                            const v = Number(ctx.parsed.y || 0);
                            return ' R$ ' + v.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    grid: { color: '#eef2f7' },
                    ticks: {
                        callback: function (val) {
                            return 'R$ ' + Number(val).toLocaleString('pt-BR');
                        }
                    }
                },
                x: {
                    grid: { display: false }
                }
            }
        }
    });
});
</script>
