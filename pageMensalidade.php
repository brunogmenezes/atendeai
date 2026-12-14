<?php
require_once 'config.php';
require_once 'auth.php';
require_once 'mensalidade_helper.php';

verificarSessao();

if (!temPermissao('gerenciar_mensalidade')) {
    echo '<div class="alert alert-danger mt-4"><i class="fas fa-lock me-2"></i><b>Acesso Restrito:</b> Apenas administradores ou usuários autorizados podem gerenciar mensalidades.</div>';
    return;
}

$assinatura = obterStatusAssinatura($pdo);
$historico  = listarHistoricoMensalidades($pdo, 50);

// Buscar cobrança pendente ativa (se houver)
$cobrancaAtiva = null;
$totalPagoQtd  = 0;
$totalPagoVal  = 0.0;
foreach ($historico as $item) {
    if ($cobrancaAtiva === null && $item['status'] === 'PENDENTE') {
        $cobrancaAtiva = $item;
    }
    if ($item['status'] === 'PAGO') {
        $totalPagoQtd++;
        $totalPagoVal += (float)$item['valor'];
    }
}

// Dados da empresa para o comprovante
$stmtEmp = $pdo->query("SELECT nome, cnpj FROM empresa LIMIT 1");
$empresaDados = $stmtEmp->fetch(PDO::FETCH_ASSOC) ?: ['nome' => 'Minha Empresa', 'cnpj' => ''];

// Visual conforme situação
$statusUi = [
    'ATIVA' => [
        'badge_class' => 'bg-success',
        'border_color'=> '#198754',
        'icon'        => 'fa-check-circle',
        'titulo'      => 'Assinatura Ativa',
        'subtitulo'   => 'Seu sistema está regularizado e funcionando normalmente.',
    ],
    'ISENTA' => [
        'badge_class' => 'bg-info',
        'border_color'=> '#0dcaf0',
        'icon'        => 'fa-crown',
        'titulo'      => 'Assinatura Isenta',
        'subtitulo'   => 'Esta conta possui isenção de mensalidade.',
    ],
    'AVISO_VENCIMENTO' => [
        'badge_class' => 'bg-warning text-dark',
        'border_color'=> '#ffc107',
        'icon'        => 'fa-clock',
        'titulo'      => 'Vencimento Próximo',
        'subtitulo'   => $assinatura['dias_restantes'] === 0
            ? 'Sua mensalidade vence hoje. Pague via Pix para renovar +30 dias.'
            : 'Faltam ' . $assinatura['dias_restantes'] . ' dia(s) para o vencimento. Você já pode antecipar pelo Pix.',
    ],
    'TOLERANCIA' => [
        'badge_class' => 'bg-warning text-dark',
        'border_color'=> '#fd7e14',
        'icon'        => 'fa-exclamation-triangle',
        'titulo'      => 'Mensalidade em Atraso (Tolerância)',
        'subtitulo'   => 'Vencida há ' . $assinatura['dias_atraso'] . ' dia(s). Regularize em até ' . $assinatura['dias_ate_bloqueio'] . ' dia(s) para evitar a suspensão automática.',
    ],
    'BLOQUEADA' => [
        'badge_class' => 'bg-danger',
        'border_color'=> '#dc3545',
        'icon'        => 'fa-lock',
        'titulo'      => 'Assinatura Suspensa',
        'subtitulo'   => 'O acesso aos módulos está temporariamente pausado. Pague o Pix abaixo para liberação imediata.',
    ],
    'NAO_MIGRADO' => [
        'badge_class' => 'bg-secondary',
        'border_color'=> '#6c757d',
        'icon'        => 'fa-database',
        'titulo'      => 'Módulo Aguardando Instalação do Banco',
        'subtitulo'   => 'Execute a migration de mensalidades para ativar o histórico e a cobrança.',
    ],
];
$ui = $statusUi[$assinatura['situacao']] ?? $statusUi['ATIVA'];
$proxVencFmt = date('d/m/Y', strtotime($assinatura['proximo_vencimento']));
$valorFmt    = number_format((float)$assinatura['valor_mensal'], 2, ',', '.');
?>

<style>
    .mensalidade-hero {
        border: none;
        border-radius: 16px;
        overflow: hidden;
        box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08);
        border-left: 6px solid <?= $ui['border_color'] ?>;
        background: #ffffff;
    }
    .mensalidade-kpi {
        border: none;
        border-radius: 14px;
        box-shadow: 0 4px 16px rgba(15, 23, 42, 0.05);
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    .mensalidade-kpi:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 22px rgba(15, 23, 42, 0.09);
    }
    .kpi-icon-box {
        width: 48px;
        height: 48px;
        border-radius: 12px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1.25rem;
    }
    .pix-qr-frame {
        background: #ffffff;
        border: 2px dashed #cbd5e1;
        border-radius: 16px;
        padding: 16px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 240px;
        min-height: 240px;
    }
    .pix-qr-frame img {
        max-width: 220px;
        max-height: 220px;
        border-radius: 8px;
    }
    .pix-code-box {
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        font-size: 0.78rem;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        resize: none;
    }
    .pulse-dot {
        display: inline-block;
        width: 10px;
        height: 10px;
        border-radius: 50%;
        background: #16a34a;
        margin-right: 8px;
        animation: pulseRing 1.5s infinite;
    }
    @keyframes pulseRing {
        0%   { box-shadow: 0 0 0 0 rgba(22, 163, 74, 0.55); }
        70%  { box-shadow: 0 0 0 9px rgba(22, 163, 74, 0); }
        100% { box-shadow: 0 0 0 0 rgba(22, 163, 74, 0); }
    }
    @media print {
        body * { visibility: hidden; }
        #comprovantePrintArea, #comprovantePrintArea * { visibility: visible; }
        #comprovantePrintArea {
            position: fixed;
            inset: 0;
            padding: 24px;
            background: #fff;
        }
    }
</style>

<div class="d-flex flex-wrap align-items-center justify-content-between pt-2 pb-3 gap-2">
    <div>
        <h3 class="fw-bold mb-1">
            <i class="fas fa-receipt text-primary me-2"></i>Mensalidade &amp; Assinatura
        </h3>
        <p class="text-muted mb-0">Acompanhe sua assinatura, gere o QR Code Pix na hora e consulte seu histórico de pagamentos.</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <?php if ($assinatura['ambiente'] === 'homologacao'): ?>
            <span class="badge bg-warning text-dark px-3 py-2 rounded-pill">
                <i class="fas fa-flask me-1"></i>Ambiente Efí: Homologação (Testes)
            </span>
        <?php else: ?>
            <span class="badge bg-success px-3 py-2 rounded-pill">
                <i class="fas fa-shield-alt me-1"></i>Pix Efí Bank Ativo
            </span>
        <?php endif; ?>
    </div>
</div>

<?php if (!$assinatura['migrado']): ?>
    <div class="alert alert-warning border-0 shadow-sm rounded-3 mb-4">
        <div class="d-flex align-items-start gap-3">
            <i class="fas fa-database fa-2x mt-1"></i>
            <div>
                <h5 class="fw-bold mb-1">Banco de dados ainda não preparado para Mensalidades</h5>
                <p class="mb-2">Execute a migration SQL para criar as tabelas <code>assinatura_config</code> e <code>mensalidades_pagamentos</code>.</p>
                <a href="run_migration_mensalidades.php" target="_blank" class="btn btn-sm btn-dark">
                    <i class="fas fa-play me-1"></i>Executar Migration Agora
                </a>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if (!empty($assinatura['efi_pendencias']) && (!empty($_SESSION['is_admin']) || in_array('all', $_SESSION['permissoes'] ?? [], true))): ?>
    <div class="alert alert-info border-0 shadow-sm rounded-3 mb-4">
        <div class="d-flex align-items-start gap-3">
            <i class="fas fa-wrench fa-lg mt-1 text-primary"></i>
            <div>
                <h6 class="fw-bold mb-1">Configuração pendente para gerar Pix na Efí Bank:</h6>
                <ul class="mb-0 ps-3 small">
                    <?php foreach ($assinatura['efi_pendencias'] as $pend): ?>
                        <li><?= htmlspecialchars($pend) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- Card Principal da Assinatura -->
<div class="card mensalidade-hero mb-4">
    <div class="card-body p-4">
        <div class="row align-items-center g-4">
            <div class="col-lg-8">
                <div class="d-flex align-items-center flex-wrap gap-2 mb-2">
                    <span class="badge <?= $ui['badge_class'] ?> px-3 py-2 rounded-pill fs-6">
                        <i class="fas <?= $ui['icon'] ?> me-1"></i><?= htmlspecialchars($ui['titulo']) ?>
                    </span>
                    <span class="text-muted small">
                        <i class="fas fa-layer-group me-1"></i><?= htmlspecialchars($assinatura['plano_nome']) ?>
                    </span>
                </div>
                <h4 class="fw-bold mb-1 text-dark">
                    Mensalidade: <span class="text-primary">R$ <?= $valorFmt ?></span>
                    <small class="text-muted fw-normal fs-6">/ mês</small>
                </h4>
                <p class="text-muted mb-2"><?= htmlspecialchars($ui['subtitulo']) ?></p>
                <div class="d-flex flex-wrap gap-3 small text-secondary">
                    <span><i class="far fa-calendar-check me-1 text-primary"></i><strong>Próximo vencimento:</strong> <?= $proxVencFmt ?></span>
                    <span><i class="fas fa-shield-alt me-1 text-success"></i><strong>Tolerância:</strong> <?= (int)$assinatura['dias_tolerancia'] ?> dias</span>
                    <span><i class="fas fa-bolt me-1 text-warning"></i><strong>Liberação:</strong> Automática via Pix</span>
                </div>
            </div>
            <div class="col-lg-4 text-lg-end">
                <?php if ($assinatura['migrado']): ?>
                    <?php if ($cobrancaAtiva): ?>
                        <button type="button" class="btn btn-success btn-lg w-100 fw-bold shadow-sm mb-2 btn-abrir-pix-existente"
                                data-txid="<?= htmlspecialchars($cobrancaAtiva['txid']) ?>">
                            <i class="fas fa-qrcode me-2"></i>Ver QR Code Pix Pendente
                        </button>
                        <button type="button" class="btn btn-outline-primary btn-sm w-100" id="btnGerarNovoPixForcado">
                            <i class="fas fa-sync-alt me-1"></i>Gerar Novo QR Code
                        </button>
                    <?php else: ?>
                        <button type="button" class="btn btn-primary btn-lg w-100 fw-bold shadow-sm" id="btnGerarPixMensalidade">
                            <i class="fas fa-qrcode me-2"></i>Pagar Mensalidade com Pix
                        </button>
                        <small class="d-block text-muted mt-2 text-center">
                            Renova automaticamente por +30 dias
                        </small>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- KPIs Resumo -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="card mensalidade-kpi h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="kpi-icon-box bg-primary bg-opacity-10 text-primary">
                    <i class="fas fa-tag"></i>
                </div>
                <div>
                    <div class="text-muted small">Valor do Plano</div>
                    <div class="h5 fw-bold mb-0">R$ <?= $valorFmt ?></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card mensalidade-kpi h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="kpi-icon-box bg-warning bg-opacity-10 text-warning">
                    <i class="far fa-calendar-alt"></i>
                </div>
                <div>
                    <div class="text-muted small">Próximo Vencimento</div>
                    <div class="h5 fw-bold mb-0"><?= $proxVencFmt ?></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card mensalidade-kpi h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="kpi-icon-box bg-success bg-opacity-10 text-success">
                    <i class="fas fa-check-double"></i>
                </div>
                <div>
                    <div class="text-muted small">Pagamentos Confirmados</div>
                    <div class="h5 fw-bold mb-0"><?= $totalPagoQtd ?> <small class="text-muted fw-normal fs-6">(R$ <?= number_format($totalPagoVal, 2, ',', '.') ?>)</small></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card mensalidade-kpi h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="kpi-icon-box bg-info bg-opacity-10 text-info">
                    <i class="fas fa-bolt"></i>
                </div>
                <div>
                    <div class="text-muted small">Meio de Pagamento</div>
                    <div class="h6 fw-bold mb-0">Pix Instantâneo (Efí)</div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Histórico de Pagamentos -->
<div class="card border-0 shadow-sm" style="border-radius: 16px;">
    <div class="card-header bg-white py-3 d-flex flex-wrap align-items-center justify-content-between gap-2" style="border-radius: 16px 16px 0 0;">
        <div>
            <h5 class="card-title mb-0 fw-bold">
                <i class="fas fa-history text-primary me-2"></i>Histórico de Pagamentos
            </h5>
        </div>
        <button type="button" class="btn btn-light btn-sm border" onclick="location.reload()">
            <i class="fas fa-sync-alt me-1"></i>Atualizar Lista
        </button>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-4">#</th>
                        <th>Referência</th>
                        <th>Valor</th>
                        <th>Gerado em</th>
                        <th>Pago em</th>
                        <th>Status</th>
                        <th class="text-end pe-4">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($historico)): ?>
                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">
                                <i class="fas fa-file-invoice-dollar fa-2x mb-2 d-block opacity-50"></i>
                                Nenhuma cobrança registrada até o momento.<br>
                                <small>Clique em <strong>"Pagar Mensalidade com Pix"</strong> acima para gerar seu primeiro QR Code.</small>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($historico as $pag):
                            $st = strtoupper((string)$pag['status']);
                            $badgeHtml = '<span class="badge bg-secondary">' . htmlspecialchars($st) . '</span>';
                            if ($st === 'PAGO') {
                                $badgeHtml = '<span class="badge bg-success"><i class="fas fa-check me-1"></i>Pago</span>';
                            } elseif ($st === 'PENDENTE') {
                                $badgeHtml = '<span class="badge bg-warning text-dark"><i class="fas fa-clock me-1"></i>Aguardando Pix</span>';
                            } elseif ($st === 'EXPIRADO') {
                                $badgeHtml = '<span class="badge bg-secondary"><i class="fas fa-hourglass-end me-1"></i>Expirado</span>';
                            } elseif ($st === 'CANCELADO') {
                                $badgeHtml = '<span class="badge bg-danger"><i class="fas fa-times me-1"></i>Cancelado</span>';
                            }
                            $criadoFmt = $pag['criado_em'] ? date('d/m/Y H:i', strtotime($pag['criado_em'])) : '-';
                            $pagoFmt   = $pag['pago_em'] ? date('d/m/Y H:i', strtotime($pag['pago_em'])) : '-';
                        ?>
                        <tr>
                            <td class="ps-4 text-muted fw-semibold">#<?= (int)$pag['id'] ?></td>
                            <td>
                                <span class="fw-bold text-dark"><?= htmlspecialchars($pag['referencia']) ?></span>
                                <?php if ($pag['ambiente'] === 'homologacao'): ?>
                                    <span class="badge bg-light text-secondary border ms-1" style="font-size:0.65rem;">Sandbox</span>
                                <?php endif; ?>
                            </td>
                            <td class="fw-bold text-primary">R$ <?= number_format((float)$pag['valor'], 2, ',', '.') ?></td>
                            <td class="text-muted small"><?= $criadoFmt ?></td>
                            <td class="text-muted small"><?= $pagoFmt ?></td>
                            <td><?= $badgeHtml ?></td>
                            <td class="text-end pe-4">
                                <?php if ($st === 'PENDENTE'): ?>
                                    <button type="button" class="btn btn-sm btn-success me-1 btn-abrir-pix-existente"
                                            data-txid="<?= htmlspecialchars($pag['txid']) ?>">
                                        <i class="fas fa-qrcode me-1"></i>QR Code
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-primary btn-verificar-linha"
                                            data-txid="<?= htmlspecialchars($pag['txid']) ?>"
                                            title="Consultar pagamento na Efí">
                                        <i class="fas fa-sync-alt"></i>
                                    </button>
                                <?php elseif ($st === 'PAGO'): ?>
                                    <button type="button" class="btn btn-sm btn-outline-secondary btn-ver-comprovante"
                                            data-id="<?= (int)$pag['id'] ?>"
                                            data-referencia="<?= htmlspecialchars($pag['referencia']) ?>"
                                            data-valor="R$ <?= number_format((float)$pag['valor'], 2, ',', '.') ?>"
                                            data-pago="<?= htmlspecialchars($pagoFmt) ?>"
                                            data-txid="<?= htmlspecialchars($pag['txid']) ?>"
                                            data-e2eid="<?= htmlspecialchars($pag['e2eid'] ?? '-') ?>">
                                        <i class="fas fa-receipt me-1"></i>Comprovante
                                    </button>
                                <?php else: ?>
                                    <span class="text-muted small">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal QR Code Pix -->
<div class="modal fade" id="modalPixMensalidade" tabindex="-1" aria-labelledby="modalPixMensalidadeLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px; overflow: hidden;">
            <div class="modal-header border-0 text-white" style="background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);">
                <div>
                    <h5 class="modal-title fw-bold mb-0" id="modalPixMensalidadeLabel">
                        <i class="fas fa-qrcode me-2"></i>Pagamento via Pix — Efí Bank
                    </h5>
                    <small class="opacity-75" id="pixModalReferencia">Mensalidade AtendeAí</small>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>

            <div class="modal-body p-4 text-center">
                <!-- Estado: Carregando -->
                <div id="pixStateLoading" class="py-5">
                    <div class="spinner-border text-primary mb-3" style="width: 3rem; height: 3rem;" role="status"></div>
                    <h6 class="fw-bold mb-1">Gerando QR Code Pix...</h6>
                    <p class="text-muted small mb-0">Conectando com a Efí Bank</p>
                </div>

                <!-- Estado: Erro -->
                <div id="pixStateError" class="py-4 d-none">
                    <div class="text-danger mb-3"><i class="fas fa-exclamation-circle fa-3x"></i></div>
                    <h6 class="fw-bold text-danger">Não foi possível gerar a cobrança Pix</h6>
                    <p class="text-muted small mb-3" id="pixErrorMsg"></p>
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Fechar</button>
                </div>

                <!-- Estado: QR Code Ativo -->
                <div id="pixStateQr" class="d-none">
                    <div class="mb-2">
                        <span class="text-muted small text-uppercase">Valor a pagar</span>
                        <div class="h2 fw-bold text-success mb-0" id="pixModalValor">R$ 0,00</div>
                    </div>

                    <div class="pix-qr-frame my-3">
                        <img id="pixQrImg" src="" alt="QR Code Pix">
                    </div>

                    <div class="mb-3">
                        <span class="badge bg-light text-dark border px-3 py-2 rounded-pill">
                            <i class="far fa-clock text-primary me-1"></i>
                            Expira em: <strong id="pixCountdown">--:--</strong>
                        </span>
                    </div>

                    <div class="text-start mb-3">
                        <label class="form-label small fw-bold text-muted mb-1">Pix Copia e Cola</label>
                        <div class="input-group">
                            <textarea id="pixCopiaCola" class="form-control pix-code-box" rows="2" readonly></textarea>
                            <button class="btn btn-primary fw-semibold" type="button" id="btnCopiarPix">
                                <i class="far fa-copy me-1"></i>Copiar
                            </button>
                        </div>
                        <small class="text-success d-none mt-1" id="pixCopiadoMsg">
                            <i class="fas fa-check me-1"></i>Código Pix copiado para a área de transferência!
                        </small>
                    </div>

                    <div class="alert alert-light border d-flex align-items-center justify-content-center py-2 px-3 mb-3 small">
                        <span class="pulse-dot"></span>
                        <span>Aguardando confirmação automática do pagamento...</span>
                    </div>

                    <div class="d-grid gap-2">
                        <button type="button" class="btn btn-success fw-bold" id="btnVerificarAgora">
                            <i class="fas fa-check-circle me-2"></i>Já paguei — Verificar agora
                        </button>
                    </div>
                    <div class="mt-2">
                        <small class="text-muted">TxID: <code id="pixModalTxid">-</code></small>
                    </div>
                </div>

                <!-- Estado: Pago com Sucesso -->
                <div id="pixStatePago" class="py-4 d-none">
                    <div class="text-success mb-3"><i class="fas fa-check-circle fa-4x"></i></div>
                    <h4 class="fw-bold text-success mb-2">Pagamento Confirmado!</h4>
                    <p class="text-muted mb-3" id="pixPagoMsg">Sua mensalidade foi confirmada e o acesso está liberado.</p>
                    <button type="button" class="btn btn-success btn-lg px-4 fw-bold" onclick="location.reload()">
                        <i class="fas fa-arrow-right me-2"></i>Atualizar e Continuar
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Comprovante -->
<div class="modal fade" id="modalComprovante" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold"><i class="fas fa-receipt text-success me-2"></i>Comprovante de Mensalidade</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body p-4" id="comprovantePrintArea">
                <div class="text-center mb-4">
                    <h4 class="fw-bold text-primary mb-0">AtendeAí</h4>
                    <small class="text-muted">Comprovante de Pagamento de Assinatura</small>
                    <div class="mt-2">
                        <span class="badge bg-success px-3 py-2 rounded-pill"><i class="fas fa-check me-1"></i>PAGO VIA PIX</span>
                    </div>
                </div>
                <table class="table table-sm table-borderless mb-0">
                    <tr>
                        <td class="text-muted">Empresa:</td>
                        <td class="text-end fw-bold"><?= htmlspecialchars($empresaDados['nome']) ?></td>
                    </tr>
                    <?php if (!empty($empresaDados['cnpj'])): ?>
                    <tr>
                        <td class="text-muted">CNPJ:</td>
                        <td class="text-end"><?= htmlspecialchars($empresaDados['cnpj']) ?></td>
                    </tr>
                    <?php endif; ?>
                    <tr>
                        <td class="text-muted">Fatura / Ref.:</td>
                        <td class="text-end fw-bold" id="compRef">-</td>
                    </tr>
                    <tr>
                        <td class="text-muted">Valor Pago:</td>
                        <td class="text-end fw-bold text-success fs-5" id="compValor">-</td>
                    </tr>
                    <tr>
                        <td class="text-muted">Data/Hora Pagamento:</td>
                        <td class="text-end" id="compPagoEm">-</td>
                    </tr>
                    <tr>
                        <td class="text-muted">TxID:</td>
                        <td class="text-end"><code id="compTxid" style="font-size:0.75rem;">-</code></td>
                    </tr>
                    <tr>
                        <td class="text-muted">ID Transação (E2E):</td>
                        <td class="text-end"><code id="compE2e" style="font-size:0.75rem;">-</code></td>
                    </tr>
                </table>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Fechar</button>
                <button type="button" class="btn btn-primary" onclick="window.print()">
                    <i class="fas fa-print me-1"></i>Imprimir / Salvar PDF
                </button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    let txidAtual       = null;
    let pollingTimer    = null;
    let countdownTimer  = null;
    let segundosLeft    = 0;

    function getModal(id) {
        const el = document.getElementById(id);
        return bootstrap.Modal.getOrCreateInstance(el);
    }

    function mostrarEstado(estado) {
        ['pixStateLoading', 'pixStateError', 'pixStateQr', 'pixStatePago'].forEach(function (id) {
            document.getElementById(id).classList.add('d-none');
        });
        document.getElementById(estado).classList.remove('d-none');
    }

    function pararTimers() {
        if (pollingTimer) { clearInterval(pollingTimer); pollingTimer = null; }
        if (countdownTimer) { clearInterval(countdownTimer); countdownTimer = null; }
    }

    function atualizarCountdown() {
        const el = document.getElementById('pixCountdown');
        if (segundosLeft <= 0) {
            el.textContent = 'Expirado';
            pararTimers();
            return;
        }
        const min = Math.floor(segundosLeft / 60);
        const sec = segundosLeft % 60;
        el.textContent = String(min).padStart(2, '0') + ':' + String(sec).padStart(2, '0');
        segundosLeft--;
    }

    function exibirCobrancaNoModal(cob) {
        txidAtual    = cob.txid;
        segundosLeft = parseInt(cob.segundos_restantes || 0, 10);

        document.getElementById('pixModalReferencia').textContent = 'Referência: ' + (cob.referencia || '-');
        document.getElementById('pixModalValor').textContent      = cob.valor_formatado || 'R$ 0,00';
        document.getElementById('pixModalTxid').textContent       = cob.txid || '-';
        document.getElementById('pixCopiaCola').value             = cob.pix_copia_cola || '';
        document.getElementById('pixCopiadoMsg').classList.add('d-none');

        const imgEl = document.getElementById('pixQrImg');
        if (cob.qrcode_base64) {
            imgEl.src = cob.qrcode_base64;
            imgEl.classList.remove('d-none');
        } else {
            imgEl.classList.add('d-none');
        }

        mostrarEstado('pixStateQr');
        pararTimers();
        atualizarCountdown();
        countdownTimer = setInterval(atualizarCountdown, 1000);
        pollingTimer   = setInterval(function () {
            verificarPagamento(txidAtual, true);
        }, 5000);
    }

    async function gerarCobrancaPix(forcarNovo) {
        mostrarEstado('pixStateLoading');
        getModal('modalPixMensalidade').show();

        try {
            const fd = new FormData();
            fd.append('acao', 'gerar_pix');
            if (forcarNovo) fd.append('forcar_novo', '1');

            const resp = await fetch('endpoint_mensalidade.php', { method: 'POST', body: fd });
            const data = await resp.json();

            if (!resp.ok || !data.ok) {
                throw new Error(data.erro || 'Erro ao comunicar com a Efí Bank.');
            }

            exibirCobrancaNoModal(data.cobranca);
        } catch (err) {
            document.getElementById('pixErrorMsg').textContent = err.message;
            mostrarEstado('pixStateError');
        }
    }

    async function abrirCobrancaExistente(txid) {
        mostrarEstado('pixStateLoading');
        getModal('modalPixMensalidade').show();

        try {
            const fd = new FormData();
            fd.append('acao', 'obter_qrcode');
            fd.append('txid', txid);

            const resp = await fetch('endpoint_mensalidade.php', { method: 'POST', body: fd });
            const data = await resp.json();

            if (!resp.ok || !data.ok) {
                throw new Error(data.erro || 'Não foi possível carregar o QR Code.');
            }

            if (data.cobranca.status === 'PAGO') {
                mostrarPago(data.cobranca);
                return;
            }

            exibirCobrancaNoModal(data.cobranca);
        } catch (err) {
            document.getElementById('pixErrorMsg').textContent = err.message;
            mostrarEstado('pixStateError');
        }
    }

    function mostrarPago(assinatura) {
        pararTimers();
        let msg = 'Sua mensalidade foi confirmada e o acesso ao sistema está 100% liberado!';
        if (assinatura && assinatura.proximo_vencimento) {
            const partes = assinatura.proximo_vencimento.split('-');
            if (partes.length === 3) {
                msg = 'Pagamento confirmado! Próximo vencimento atualizado para ' + partes[2] + '/' + partes[1] + '/' + partes[0] + '.';
            }
        }
        document.getElementById('pixPagoMsg').textContent = msg;
        mostrarEstado('pixStatePago');
        setTimeout(function () { location.reload(); }, 3000);
    }

    async function verificarPagamento(txid, silencioso) {
        if (!txid) return;
        const btn = document.getElementById('btnVerificarAgora');
        if (!silencioso && btn) {
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Consultando na Efí...';
        }

        try {
            const fd = new FormData();
            fd.append('acao', 'verificar_status');
            fd.append('txid', txid);

            const resp = await fetch('endpoint_mensalidade.php', { method: 'POST', body: fd });
            const data = await resp.json();

            if (!resp.ok || !data.ok) {
                if (!silencioso) alert('Erro ao consultar pagamento: ' + (data.erro || 'tente novamente'));
                return;
            }

            if (data.pago) {
                mostrarPago(data.assinatura);
            } else if (!silencioso) {
                alert('Pagamento ainda não confirmado pela Efí (Status: ' + (data.status_efi || data.status) + '). Se você acabou de pagar, aguarde alguns segundos e tente novamente.');
            }
        } catch (err) {
            if (!silencioso) alert('Erro de conexão ao verificar pagamento.');
        } finally {
            if (!silencioso && btn) {
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-check-circle me-2"></i>Já paguei — Verificar agora';
            }
        }
    }

    // Eventos dos botões
    const btnGerar = document.getElementById('btnGerarPixMensalidade');
    if (btnGerar) {
        btnGerar.addEventListener('click', function () { gerarCobrancaPix(false); });
    }

    const btnForcar = document.getElementById('btnGerarNovoPixForcado');
    if (btnForcar) {
        btnForcar.addEventListener('click', function () { gerarCobrancaPix(true); });
    }

    document.querySelectorAll('.btn-abrir-pix-existente').forEach(function (el) {
        el.addEventListener('click', function () {
            abrirCobrancaExistente(this.getAttribute('data-txid'));
        });
    });

    document.querySelectorAll('.btn-verificar-linha').forEach(function (el) {
        el.addEventListener('click', async function () {
            const txid = this.getAttribute('data-txid');
            const orig = this.innerHTML;
            this.disabled = true;
            this.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
            try {
                const fd = new FormData();
                fd.append('acao', 'verificar_status');
                fd.append('txid', txid);
                const resp = await fetch('endpoint_mensalidade.php', { method: 'POST', body: fd });
                const data = await resp.json();
                if (data.ok && data.pago) {
                    alert('Pagamento confirmado com sucesso! Sua assinatura foi renovada.');
                    location.reload();
                } else if (data.ok) {
                    alert('Status atual na Efí: ' + (data.status_efi || data.status));
                    if (data.status !== 'PENDENTE') location.reload();
                } else {
                    alert(data.erro || 'Erro ao consultar na Efí.');
                }
            } catch (e) {
                alert('Erro de conexão ao consultar na Efí.');
            } finally {
                this.disabled = false;
                this.innerHTML = orig;
            }
        });
    });

    const btnVerificarAgora = document.getElementById('btnVerificarAgora');
    if (btnVerificarAgora) {
        btnVerificarAgora.addEventListener('click', function () {
            verificarPagamento(txidAtual, false);
        });
    }

    const btnCopiar = document.getElementById('btnCopiarPix');
    if (btnCopiar) {
        btnCopiar.addEventListener('click', function () {
            const textarea = document.getElementById('pixCopiaCola');
            const texto = textarea.value;
            if (!texto) return;

            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(texto).then(function () {
                    document.getElementById('pixCopiadoMsg').classList.remove('d-none');
                });
            } else {
                textarea.select();
                document.execCommand('copy');
                document.getElementById('pixCopiadoMsg').classList.remove('d-none');
            }
        });
    }

    // Comprovante
    document.querySelectorAll('.btn-ver-comprovante').forEach(function (el) {
        el.addEventListener('click', function () {
            document.getElementById('compRef').textContent    = '#' + this.getAttribute('data-id') + ' — ' + this.getAttribute('data-referencia');
            document.getElementById('compValor').textContent  = this.getAttribute('data-valor');
            document.getElementById('compPagoEm').textContent = this.getAttribute('data-pago');
            document.getElementById('compTxid').textContent   = this.getAttribute('data-txid');
            document.getElementById('compE2e').textContent    = this.getAttribute('data-e2eid');
            getModal('modalComprovante').show();
        });
    });

    // Parar polling quando fechar o modal
    const modalEl = document.getElementById('modalPixMensalidade');
    if (modalEl) {
        modalEl.addEventListener('hidden.bs.modal', function () {
            pararTimers();
        });
    }
})();
</script>
