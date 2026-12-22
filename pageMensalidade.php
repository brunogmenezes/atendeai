<?php
require_once 'config.php';
require_once 'auth.php';
require_once 'mensalidade_helper.php';

verificarSessao();

if (!temPermissao('gerenciar_mensalidade')) {
    echo '<div class="alert alert-danger mt-4"><i class="fas fa-lock me-2"></i><b>Acesso Restrito:</b> Apenas administradores ou usuários autorizados podem gerenciar a assinatura.</div>';
    return;
}

$assinatura = (isset($statusAssinatura) && is_array($statusAssinatura))
    ? $statusAssinatura
    : obterStatusAssinatura($pdo, true);
$usandoPm      = (($assinatura['modo'] ?? 'local') === 'portal_manager');
$pmConfig      = !empty($assinatura['pm_configurado']);
$chaveInvalida = (($assinatura['situacao'] ?? '') === 'CHAVE_INVALIDA');
$precisaAtivar = (!$pmConfig || $chaveInvalida);
$historico     = $precisaAtivar ? [] : listarHistoricoMensalidades($pdo, 50);

// Buscar cobrança pendente ativa (se houver) e totais pagos
$cobrancaAtiva = null;
$totalPagoQtd  = 0;
$totalPagoVal  = 0.0;
foreach ($historico as $item) {
    $stItem = strtoupper((string)($item['status'] ?? ''));
    if ($cobrancaAtiva === null && $stItem === 'PENDENTE') {
        $cobrancaAtiva = $item;
    }
    if ($stItem === 'PAGO') {
        $totalPagoQtd++;
        $totalPagoVal += (float)($item['valor'] ?? 0);
    }
}

// Dados da empresa para o comprovante
$stmtEmp = $pdo->query("SELECT nome, cnpj FROM empresa LIMIT 1");
$empresaDados = $stmtEmp->fetch(PDO::FETCH_ASSOC) ?: ['nome' => 'Minha Empresa', 'cnpj' => ''];

// Visual conforme situação
$statusUi = [
    'ATIVA' => [
        'pill_class'  => 'ass-pill--success',
        'accent'      => 'green',
        'icon'        => 'fa-check-circle',
        'titulo'      => 'Assinatura Ativa',
        'subtitulo'   => !empty($assinatura['mensagem']) ? $assinatura['mensagem'] : 'Seu sistema está regularizado e operando normalmente.',
    ],
    'ISENTA' => [
        'pill_class'  => 'ass-pill--info',
        'accent'      => 'cyan',
        'icon'        => 'fa-crown',
        'titulo'      => 'Assinatura Isenta',
        'subtitulo'   => !empty($assinatura['mensagem']) ? $assinatura['mensagem'] : 'Esta licença possui isenção de mensalidade.',
    ],
    'AVISO_VENCIMENTO' => [
        'pill_class'  => 'ass-pill--warning',
        'accent'      => 'amber',
        'icon'        => 'fa-clock',
        'titulo'      => 'Vencimento Próximo',
        'subtitulo'   => !empty($assinatura['mensagem'])
            ? $assinatura['mensagem']
            : ($assinatura['dias_restantes'] === 0
                ? 'Sua mensalidade vence hoje. Pague via Pix para renovar +30 dias.'
                : 'Faltam ' . $assinatura['dias_restantes'] . ' dia(s) para o vencimento. Você já pode antecipar pelo Pix.'),
    ],
    'TOLERANCIA' => [
        'pill_class'  => 'ass-pill--warning',
        'accent'      => 'amber',
        'icon'        => 'fa-exclamation-triangle',
        'titulo'      => 'Em Atraso (Tolerância)',
        'subtitulo'   => !empty($assinatura['mensagem'])
            ? $assinatura['mensagem']
            : ('Vencida há ' . $assinatura['dias_atraso'] . ' dia(s). Regularize em até ' . $assinatura['dias_ate_bloqueio'] . ' dia(s) para evitar a suspensão automática.'),
    ],
    'BLOQUEADA' => [
        'pill_class'  => 'ass-pill--danger',
        'accent'      => 'danger',
        'icon'        => 'fa-lock',
        'titulo'      => 'Assinatura Suspensa',
        'subtitulo'   => !empty($assinatura['mensagem'])
            ? $assinatura['mensagem']
            : 'O acesso aos módulos está temporariamente pausado. Pague o Pix abaixo para liberação imediata.',
    ],
    'CHAVE_INVALIDA' => [
        'pill_class'  => 'ass-pill--danger',
        'accent'      => 'danger',
        'icon'        => 'fa-key',
        'titulo'      => 'Chave Inválida ou Revogada',
        'subtitulo'   => !empty($assinatura['mensagem'])
            ? $assinatura['mensagem']
            : 'A chave informada foi revogada ou não existe no Portal Manager. Informe uma nova chave abaixo.',
    ],
    'ERRO_CONEXAO' => [
        'pill_class'  => 'ass-pill--warning',
        'accent'      => 'amber',
        'icon'        => 'fa-wifi',
        'titulo'      => 'Sem Conexão com o Portal',
        'subtitulo'   => !empty($assinatura['mensagem'])
            ? $assinatura['mensagem']
            : 'Não foi possível validar a licença neste instante. Clique em Sincronizar para tentar novamente.',
    ],
    'NAO_VINCULADO' => [
        'pill_class'  => 'ass-pill--info',
        'accent'      => 'blue',
        'icon'        => 'fa-plug',
        'titulo'      => 'Aguardando Chave de Ativação',
        'subtitulo'   => 'Cole a chave gerada no Portal Manager abaixo para vincular sua assinatura e ativar o Pix automático.',
    ],
];

$ui = $statusUi[$assinatura['situacao']] ?? $statusUi['ATIVA'];
$proxVencFmt = !empty($assinatura['proximo_vencimento']) ? date('d/m/Y', strtotime((string)$assinatura['proximo_vencimento'])) : '—';
$valorFmt    = number_format((float)($assinatura['valor_mensal'] ?? 0), 2, ',', '.');
$podePagarPix = (!$chaveInvalida && (($usandoPm && empty($assinatura['pm_erro_conexao'])) || (!$usandoPm && !empty($assinatura['migrado']))));

// Texto auxiliar do KPI de vencimento
if ($chaveInvalida) {
    $vencMetaHtml = '<span class="kpi-pill kpi-pill--danger"><i class="fas fa-key"></i>Reativação necessária</span>';
} elseif ($assinatura['situacao'] === 'ISENTA') {
    $vencMetaHtml = '<span class="kpi-pill kpi-pill--info"><i class="fas fa-crown"></i>Conta isenta</span>';
} elseif ((int)$assinatura['dias_atraso'] > 0) {
    $vencMetaHtml = '<span class="kpi-pill kpi-pill--danger"><i class="fas fa-exclamation-circle"></i>' . (int)$assinatura['dias_atraso'] . ' dia(s) de atraso</span>';
} elseif ((int)$assinatura['dias_restantes'] === 0) {
    $vencMetaHtml = '<span class="kpi-pill kpi-pill--warning"><i class="fas fa-clock"></i>Vence hoje</span>';
} else {
    $vencMetaHtml = '<span class="kpi-pill kpi-pill--success"><i class="fas fa-calendar-check"></i>Faltam ' . (int)$assinatura['dias_restantes'] . ' dia(s)</span>';
}
?>

<style>
    .ass-hero {
        position: relative;
        overflow: hidden;
        border-radius: 16px;
        background: linear-gradient(135deg, #0f172a 0%, #1e3a5f 62%, #1d4ed8 100%);
        color: #ffffff;
        padding: 1.5rem 1.75rem;
        box-shadow: 0 12px 30px rgba(15, 23, 42, 0.2);
    }
    .ass-hero--danger {
        background: linear-gradient(135deg, #450a0a 0%, #991b1b 60%, #dc2626 100%);
    }
    .ass-hero--amber {
        background: linear-gradient(135deg, #1e293b 0%, #78350f 65%, #b45309 100%);
    }
    .ass-hero::after {
        content: '';
        position: absolute;
        top: -55px;
        right: -55px;
        width: 220px;
        height: 220px;
        border-radius: 50%;
        background: radial-gradient(circle, rgba(255, 255, 255, 0.14) 0%, rgba(255, 255, 255, 0) 70%);
        pointer-events: none;
    }
    .ass-pill {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        padding: 0.3rem 0.85rem;
        border-radius: 999px;
        font-size: 0.78rem;
        font-weight: 700;
        letter-spacing: 0.02em;
    }
    .ass-pill--success { background: rgba(16, 185, 129, 0.22); color: #a7f3d0; border: 1px solid rgba(110, 231, 183, 0.35); }
    .ass-pill--warning { background: rgba(245, 158, 11, 0.24); color: #fde68a; border: 1px solid rgba(252, 211, 77, 0.38); }
    .ass-pill--danger  { background: rgba(239, 68, 68, 0.26); color: #fecaca; border: 1px solid rgba(252, 165, 165, 0.42); }
    .ass-pill--info    { background: rgba(56, 189, 248, 0.22); color: #bae6fd; border: 1px solid rgba(125, 211, 252, 0.35); }

    .ass-hero-price {
        font-size: 2rem;
        font-weight: 800;
        letter-spacing: -0.03em;
        line-height: 1.15;
        font-variant-numeric: tabular-nums;
    }
    .ass-hero-meta {
        display: flex;
        flex-wrap: wrap;
        gap: 0.65rem 1.25rem;
        font-size: 0.82rem;
        color: rgba(226, 232, 240, 0.88);
    }
    .ass-hero-cta {
        background: #ffffff;
        color: #0f172a;
        border: none;
        border-radius: 12px;
        padding: 0.85rem 1.25rem;
        font-weight: 700;
        box-shadow: 0 8px 20px rgba(15, 23, 42, 0.22);
        transition: transform 0.15s ease, box-shadow 0.15s ease;
    }
    .ass-hero-cta:hover {
        background: #f8fafc;
        color: #0f172a;
        transform: translateY(-1px);
        box-shadow: 0 12px 24px rgba(15, 23, 42, 0.28);
    }
    .ass-hero-cta-outline {
        background: rgba(255, 255, 255, 0.12);
        color: #ffffff;
        border: 1px solid rgba(255, 255, 255, 0.28);
        border-radius: 10px;
        font-weight: 600;
    }
    .ass-hero-cta-outline:hover {
        background: rgba(255, 255, 255, 0.22);
        color: #ffffff;
    }

    .ass-key-card {
        border-radius: 14px;
        border: 1px solid #dbe4f0;
        background: #ffffff;
        box-shadow: var(--shadow-md);
    }
    .ass-key-card--alert {
        border: 1.5px solid #fca5a5;
        background: linear-gradient(180deg, #fff5f5 0%, #ffffff 100%);
    }
    .ass-key-card--setup {
        border: 1.5px solid #bfdbfe;
        background: linear-gradient(180deg, #f0f7ff 0%, #ffffff 100%);
    }
    .ass-key-mono {
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        font-size: 0.88rem;
        letter-spacing: 0.01em;
    }
    .ass-key-badge-code {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        padding: 0.3rem 0.65rem;
        border-radius: 8px;
        background: #f1f5f9;
        border: 1px solid #e2e8f0;
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        font-size: 0.8rem;
        color: #0f172a;
    }

    .ass-table th {
        font-size: 0.72rem;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: #64748b;
        font-weight: 700;
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        padding: 0.8rem 1rem;
    }
    .ass-table td {
        padding: 0.85rem 1rem;
        vertical-align: middle;
        border-color: #f1f5f9;
    }

    .ass-mobile-item {
        background: #ffffff;
        border: 1px solid #e6ecf5;
        border-radius: 14px;
        padding: 1rem;
        box-shadow: var(--shadow-sm);
    }

    .pix-qr-frame {
        background: #ffffff;
        border: 2px dashed #cbd5e1;
        border-radius: 16px;
        padding: 14px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 230px;
        min-height: 230px;
    }
    .pix-qr-frame img {
        max-width: 215px;
        max-height: 215px;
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
        width: 9px;
        height: 9px;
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

    @media (max-width: 767.98px) {
        .ass-hero { padding: 1.2rem 1.15rem; }
        .ass-hero-price { font-size: 1.65rem; }
        .ass-key-mono, .form-control { font-size: 16px !important; }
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

<div class="exec-dashboard">
    <!-- Cabeçalho Executivo -->
    <div class="exec-header">
        <div>
            <h1 class="exec-header-title">
                <i class="fas <?= $precisaAtivar ? 'fa-key text-danger' : 'fa-crown text-primary' ?> me-2"></i><?= $precisaAtivar ? 'Ativação do Sistema' : 'Minha Assinatura' ?>
            </h1>
            <p class="exec-header-subtitle">
                <?= $precisaAtivar
                    ? 'Informe uma chave de licença válida do Portal Manager para desbloquear todas as funções do AtendeAí.'
                    : 'Validação de licença via Portal Manager, renovação instantânea por Pix e histórico de faturas.' ?>
            </p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <?php if ($pmConfig && !$chaveInvalida && empty($assinatura['pm_erro_conexao'])): ?>
                <span class="exec-period-pill">
                    <span class="pulse-dot" style="margin-right:0;"></span>
                    <span>Portal Manager Conectado</span>
                </span>
                <button type="button" class="btn btn-light border btn-sm fw-semibold rounded-pill px-3" id="btnSincronizarLicenca">
                    <i class="fas fa-sync-alt me-1 text-primary"></i>Sincronizar
                </button>
            <?php elseif ($chaveInvalida): ?>
                <span class="exec-period-pill text-danger border-danger">
                    <i class="fas fa-exclamation-triangle text-danger"></i>
                    <span>Chave Inválida</span>
                </span>
            <?php elseif ($pmConfig && !empty($assinatura['pm_erro_conexao'])): ?>
                <span class="exec-period-pill text-warning">
                    <i class="fas fa-wifi text-warning"></i>
                    <span>Sem resposta do Portal</span>
                </span>
                <button type="button" class="btn btn-light border btn-sm fw-semibold rounded-pill px-3" id="btnSincronizarLicenca">
                    <i class="fas fa-sync-alt me-1 text-primary"></i>Tentar Novamente
                </button>
            <?php else: ?>
                <span class="exec-period-pill">
                    <i class="fas fa-key text-primary"></i>
                    <span>Chave não vinculada</span>
                </span>
            <?php endif; ?>
        </div>
    </div>

    <!-- Aviso de bloqueio ativo -->
    <?php if (!empty($assinatura['bloqueado'])): ?>
        <div class="alert alert-danger border-0 shadow-sm rounded-3 d-flex align-items-start gap-3 mb-4" role="alert">
            <i class="fas fa-lock fa-lg mt-1"></i>
            <div>
                <div class="fw-bold">
                    <?php
                        if (($assinatura['situacao'] ?? '') === 'NAO_VINCULADO') {
                            echo 'Sistema bloqueado: Chave de licença não ativada';
                        } elseif ($chaveInvalida) {
                            echo 'Sistema bloqueado: Chave de licença inválida ou revogada';
                        } else {
                            echo 'Sistema temporariamente bloqueado';
                        }
                    ?>
                </div>
                <div class="small">
                    Todas as funções (PDV, Dashboard, Vendas, Estoque, Clientes e Financeiro) estão bloqueadas até que uma chave válida esteja ativa e regularizada.
                    <?= !empty($assinatura['mensagem']) ? '<br><strong>Detalhes:</strong> ' . htmlspecialchars((string)$assinatura['mensagem']) : '' ?>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Card de Ativação de Chave (quando não há chave ativada ou a chave foi revogada, exibe SOMENTE a tela de ativação) -->
    <?php if ($precisaAtivar): ?>
        <div class="card ass-key-card <?= $chaveInvalida ? 'ass-key-card--alert' : 'ass-key-card--setup' ?> mb-4">
            <div class="card-body p-3 p-md-4">
                <div class="d-flex align-items-start gap-3 mb-3">
                    <div class="kpi-icon-badge <?= $chaveInvalida ? 'kpi-icon--danger' : 'kpi-icon--blue' ?>">
                        <i class="fas fa-key"></i>
                    </div>
                    <div>
                        <h5 class="fw-bold mb-1 text-dark">
                            <?= $chaveInvalida ? 'Chave de Licença Inválida ou Revogada' : 'Ativar Assinatura com Chave do Portal Manager' ?>
                        </h5>
                        <p class="text-muted small mb-0">
                            <?= $chaveInvalida
                                ? 'A chave vinculada anteriormente não foi aceita pelo Portal Manager. Cole a nova chave abaixo para liberar o sistema.'
                                : 'Cole abaixo a chave (API Key) gerada para este cliente no Portal Manager. A validação é feita na hora e o sistema é desbloqueado imediatamente.' ?>
                        </p>
                    </div>
                </div>

                <form id="formAtivarChaveInline" class="row g-2 align-items-end">
                    <div class="col-12 col-lg-8">
                        <label for="inputApiKeyInline" class="form-label small fw-bold text-secondary mb-1">
                            Chave da Assinatura (API Key)
                        </label>
                        <input type="text"
                               id="inputApiKeyInline"
                               name="api_key"
                               class="form-control ass-key-mono"
                               placeholder="Cole aqui a chave (ex: pm_live_...)"
                               autocomplete="off"
                               spellcheck="false"
                               autofocus
                               required>
                    </div>
                    <div class="col-12 col-lg-4 d-grid">
                        <button type="submit" class="btn btn-primary fw-bold py-2" id="btnAtivarChaveInline">
                            <i class="fas fa-shield-alt me-2"></i>Validar e Ativar Chave
                        </button>
                    </div>
                    <div class="col-12 mt-2">
                        <a class="small text-muted text-decoration-none" data-bs-toggle="collapse" href="#collapseUrlAvancadaInline" role="button" aria-expanded="false">
                            <i class="fas fa-sliders-h me-1"></i>Configuração avançada (URL do Portal Manager)
                        </a>
                        <div class="collapse mt-2" id="collapseUrlAvancadaInline">
                            <label for="inputApiUrlInline" class="form-label small text-muted mb-1">URL do Portal Manager</label>
                            <input type="url"
                                   id="inputApiUrlInline"
                                   name="api_url"
                                   class="form-control form-control-sm ass-key-mono"
                                   value="<?= htmlspecialchars((string)($assinatura['pm_url'] ?? PORTAL_MANAGER_DEFAULT_URL)) ?>"
                                   placeholder="https://portalatendeai.netsolutions.com.br">
                            <small class="text-muted d-block mt-1">
                                Dica: se o Portal Manager estiver no mesmo servidor, você pode usar <code>http://127.0.0.1:3005</code> para conexão local instantânea.
                            </small>
                        </div>
                    </div>
                </form>

                <div id="feedbackAtivacaoInline" class="mt-3 d-none"></div>
            </div>
        </div>

        <div class="row g-3">
            <div class="col-12 col-md-4">
                <div class="card kpi-card">
                    <div class="card-body">
                        <div class="kpi-top">
                            <span class="kpi-label">Passo 1</span>
                            <span class="kpi-icon-badge kpi-icon--blue"><i class="fas fa-key"></i></span>
                        </div>
                        <div class="fw-bold text-dark mb-1">Obtenha sua chave</div>
                        <p class="small text-muted mb-0">Solicite ou copie a chave <code>pm_live_...</code> gerada no Portal Manager para esta empresa.</p>
                    </div>
                </div>
            </div>
            <div class="col-12 col-md-4">
                <div class="card kpi-card">
                    <div class="card-body">
                        <div class="kpi-top">
                            <span class="kpi-label">Passo 2</span>
                            <span class="kpi-icon-badge kpi-icon--purple"><i class="fas fa-shield-alt"></i></span>
                        </div>
                        <div class="fw-bold text-dark mb-1">Valide online</div>
                        <p class="small text-muted mb-0">Cole a chave no campo acima e clique em <strong>Validar e Ativar Chave</strong>.</p>
                    </div>
                </div>
            </div>
            <div class="col-12 col-md-4">
                <div class="card kpi-card">
                    <div class="card-body">
                        <div class="kpi-top">
                            <span class="kpi-label">Passo 3</span>
                            <span class="kpi-icon-badge kpi-icon--green"><i class="fas fa-unlock"></i></span>
                        </div>
                        <div class="fw-bold text-dark mb-1">Acesso liberado</div>
                        <p class="small text-muted mb-0">Assim que confirmada, todas as telas do sistema são desbloqueadas automaticamente.</p>
                    </div>
                </div>
            </div>
        </div>
    <?php else: ?>

    <!-- Hero Status da Assinatura -->
    <?php
        $heroMod = '';
        if (in_array($assinatura['situacao'], ['BLOQUEADA', 'CHAVE_INVALIDA'], true)) {
            $heroMod = 'ass-hero--danger';
        } elseif (in_array($assinatura['situacao'], ['TOLERANCIA', 'ERRO_CONEXAO'], true)) {
            $heroMod = 'ass-hero--amber';
        }
    ?>
    <div class="ass-hero <?= $heroMod ?> mb-4">
        <div class="row align-items-center g-4 position-relative" style="z-index:1;">
            <div class="col-lg-8">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <span class="ass-pill <?= $ui['pill_class'] ?>">
                        <i class="fas <?= $ui['icon'] ?>"></i><?= htmlspecialchars($ui['titulo']) ?>
                    </span>
                    <span class="small text-white-50 fw-semibold">
                        <i class="fas fa-layer-group me-1"></i><?= htmlspecialchars((string)$assinatura['plano_nome']) ?>
                    </span>
                    <?php if (!empty($assinatura['sistema_nome'])): ?>
                        <span class="small text-white-50">
                            &bull; <?= htmlspecialchars((string)$assinatura['sistema_nome']) ?>
                        </span>
                    <?php endif; ?>
                </div>

                <?php if (!$chaveInvalida): ?>
                    <div class="ass-hero-price mb-1">
                        R$ <?= $valorFmt ?> <span class="fs-6 fw-normal opacity-75">/ mês</span>
                    </div>
                <?php endif; ?>

                <p class="mb-3 opacity-90" style="max-width: 620px; font-size: 0.92rem;">
                    <?= htmlspecialchars((string)$ui['subtitulo']) ?>
                </p>

                <div class="ass-hero-meta">
                    <span><i class="far fa-calendar-check me-1"></i><strong>Vencimento:</strong> <?= $proxVencFmt ?></span>
                    <span><i class="fas fa-shield-alt me-1"></i><strong>Tolerância:</strong> <?= (int)$assinatura['dias_tolerancia'] ?> dia(s)</span>
                    <span><i class="fas fa-bolt me-1"></i><strong>Liberação:</strong> Automática via Pix</span>
                </div>
            </div>

            <div class="col-lg-4">
                <?php if ($podePagarPix && $assinatura['situacao'] !== 'ISENTA'): ?>
                    <?php if ($cobrancaAtiva): ?>
                        <button type="button"
                                class="btn ass-hero-cta w-100 mb-2 btn-abrir-pix-existente"
                                data-txid="<?= htmlspecialchars((string)$cobrancaAtiva['txid']) ?>">
                            <i class="fas fa-qrcode me-2 text-success"></i>Ver QR Code Pix Pendente
                        </button>
                        <button type="button" class="btn ass-hero-cta-outline btn-sm w-100" id="btnGerarNovoPixForcado">
                            <i class="fas fa-sync-alt me-1"></i>Gerar Novo QR Code
                        </button>
                    <?php else: ?>
                        <button type="button" class="btn ass-hero-cta w-100" id="btnGerarPixMensalidade">
                            <i class="fas fa-qrcode me-2 text-primary"></i>Pagar Mensalidade com Pix
                        </button>
                        <small class="d-block text-center mt-2 opacity-75">
                            Confirmação automática &bull; Renova +30 dias
                        </small>
                    <?php endif; ?>
                <?php elseif ($assinatura['situacao'] === 'ISENTA'): ?>
                    <div class="p-3 rounded-3 text-center" style="background: rgba(255,255,255,0.12); border: 1px solid rgba(255,255,255,0.2);">
                        <i class="fas fa-crown fa-lg mb-1"></i>
                        <div class="fw-bold small">Licença Isenta</div>
                        <small class="opacity-75">Nenhuma cobrança necessária</small>
                    </div>
                <?php elseif ($chaveInvalida): ?>
                    <a href="#inputApiKeyInline" class="btn ass-hero-cta w-100" onclick="document.getElementById('inputApiKeyInline').focus();">
                        <i class="fas fa-key me-2 text-danger"></i>Informar Nova Chave
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- KPIs Executivos -->
    <div class="dash-section-label">Resumo da Licença</div>
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <div class="card kpi-card kpi-card--accent-blue">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Valor do Plano</span>
                        <span class="kpi-icon-badge kpi-icon--blue"><i class="fas fa-tag"></i></span>
                    </div>
                    <div class="kpi-value">R$ <?= $valorFmt ?></div>
                    <p class="kpi-meta">
                        <span class="kpi-pill kpi-pill--info">Mensal</span>
                    </p>
                </div>
            </div>
        </div>

        <div class="col-6 col-xl-3">
            <div class="card kpi-card kpi-card--accent-<?= $ui['accent'] ?>">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Próx. Vencimento</span>
                        <span class="kpi-icon-badge kpi-icon--amber"><i class="far fa-calendar-alt"></i></span>
                    </div>
                    <div class="kpi-value"><?= $proxVencFmt ?></div>
                    <p class="kpi-meta"><?= $vencMetaHtml ?></p>
                </div>
            </div>
        </div>

        <div class="col-6 col-xl-3">
            <div class="card kpi-card kpi-card--accent-green">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Faturas Pagas</span>
                        <span class="kpi-icon-badge kpi-icon--green"><i class="fas fa-check-double"></i></span>
                    </div>
                    <div class="kpi-value"><?= $totalPagoQtd ?></div>
                    <p class="kpi-meta">Total R$ <?= number_format($totalPagoVal, 2, ',', '.') ?></p>
                </div>
            </div>
        </div>

        <div class="col-6 col-xl-3">
            <div class="card kpi-card kpi-card--accent-purple">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Validação</span>
                        <span class="kpi-icon-badge kpi-icon--purple"><i class="fas fa-shield-alt"></i></span>
                    </div>
                    <div class="kpi-value" style="font-size:1.15rem;">
                        <?= $usandoPm ? 'Portal Manager' : 'Local (Efí)' ?>
                    </div>
                    <p class="kpi-meta">
                        <?= $usandoPm ? 'Pix centralizado e suporte' : 'Vincule uma chave acima' ?>
                    </p>
                </div>
            </div>
        </div>
    </div>

    <!-- Barra Compacta da Chave Conectada -->
    <?php if ($pmConfig && !$chaveInvalida): ?>
        <div class="dash-section-label">Credencial da Licença</div>
        <div class="card ass-key-card mb-4">
            <div class="card-body p-3 d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="kpi-icon-badge kpi-icon--green">
                        <i class="fas fa-key"></i>
                    </div>
                    <div>
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                            <span class="fw-bold text-dark small">Chave vinculada ao Portal Manager</span>
                            <span class="kpi-pill kpi-pill--success">
                                <?= ($assinatura['pm_origem'] ?? '') === 'arquivo' ? 'Via config_manager.php' : 'Salva no sistema' ?>
                            </span>
                            <?php if (!empty($assinatura['pm_cache_fallback'])): ?>
                                <span class="kpi-pill kpi-pill--warning">Cache offline</span>
                            <?php endif; ?>
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="ass-key-badge-code">
                                <i class="fas fa-lock text-muted" style="font-size:0.7rem;"></i>
                                <?= htmlspecialchars((string)$assinatura['pm_key_mascarada']) ?>
                            </span>
                            <span class="text-muted small"><?= htmlspecialchars((string)$assinatura['pm_url']) ?></span>
                        </div>
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-outline-primary btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#modalTrocarChave">
                        <i class="fas fa-exchange-alt me-1"></i>Trocar Chave
                    </button>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Histórico de Pagamentos -->
    <div class="dash-section-label">Histórico Financeiro</div>
    <div class="card chart-card">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2 py-3 px-3 px-md-4">
            <div>
                <h5 class="card-title mb-0">
                    <i class="fas fa-history text-primary me-2"></i>Histórico de Pagamentos
                </h5>
            </div>
            <button type="button" class="btn btn-light btn-sm border fw-semibold" onclick="location.reload()">
                <i class="fas fa-sync-alt me-1"></i>Atualizar
            </button>
        </div>

        <div class="card-body p-0">
            <?php if (empty($historico)): ?>
                <div class="text-center py-5 px-3 text-muted">
                    <i class="fas fa-file-invoice-dollar fa-2x mb-2 d-block opacity-50"></i>
                    <div class="fw-semibold text-dark mb-1">Nenhuma cobrança registrada até o momento</div>
                    <small>Quando você gerar uma cobrança Pix ou efetuar um pagamento, ele aparecerá aqui.</small>
                </div>
            <?php else: ?>
                <!-- Tabela Desktop -->
                <div class="table-responsive d-none d-md-block">
                    <table class="table table-hover ass-table mb-0">
                        <thead>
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
                            <?php foreach ($historico as $pag):
                                $st = strtoupper((string)($pag['status'] ?? ''));
                                $badgeHtml = '<span class="kpi-pill kpi-pill--info">' . htmlspecialchars($st) . '</span>';
                                if ($st === 'PAGO') {
                                    $badgeHtml = '<span class="kpi-pill kpi-pill--success"><i class="fas fa-check"></i>Pago</span>';
                                } elseif ($st === 'PENDENTE') {
                                    $badgeHtml = '<span class="kpi-pill kpi-pill--warning"><i class="fas fa-clock"></i>Aguardando Pix</span>';
                                } elseif ($st === 'EXPIRADO') {
                                    $badgeHtml = '<span class="badge bg-secondary-subtle text-secondary rounded-pill px-2">Expirado</span>';
                                } elseif ($st === 'CANCELADO') {
                                    $badgeHtml = '<span class="kpi-pill kpi-pill--danger"><i class="fas fa-times"></i>Cancelado</span>';
                                }
                                $criadoFmt = !empty($pag['criado_em']) ? date('d/m/Y H:i', strtotime((string)$pag['criado_em'])) : '-';
                                $pagoFmt   = !empty($pag['pago_em']) ? date('d/m/Y H:i', strtotime((string)$pag['pago_em'])) : '-';
                            ?>
                            <tr>
                                <td class="ps-4 text-muted fw-semibold">#<?= (int)$pag['id'] ?></td>
                                <td>
                                    <span class="fw-bold text-dark"><?= htmlspecialchars((string)$pag['referencia']) ?></span>
                                    <?php if (($pag['ambiente'] ?? '') === 'homologacao'): ?>
                                        <span class="badge bg-light text-secondary border ms-1" style="font-size:0.65rem;">Sandbox</span>
                                    <?php endif; ?>
                                </td>
                                <td class="fw-bold text-primary">R$ <?= number_format((float)$pag['valor'], 2, ',', '.') ?></td>
                                <td class="text-muted small"><?= $criadoFmt ?></td>
                                <td class="text-muted small"><?= $pagoFmt ?></td>
                                <td><?= $badgeHtml ?></td>
                                <td class="text-end pe-4">
                                    <?php if ($st === 'PENDENTE' && !empty($pag['txid'])): ?>
                                        <button type="button" class="btn btn-sm btn-success me-1 btn-abrir-pix-existente"
                                                data-txid="<?= htmlspecialchars((string)$pag['txid']) ?>">
                                            <i class="fas fa-qrcode me-1"></i>QR Code
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-primary btn-verificar-linha"
                                                data-txid="<?= htmlspecialchars((string)$pag['txid']) ?>"
                                                title="Consultar confirmação de pagamento">
                                            <i class="fas fa-sync-alt"></i>
                                        </button>
                                    <?php elseif ($st === 'PAGO'): ?>
                                        <button type="button" class="btn btn-sm btn-outline-secondary btn-ver-comprovante"
                                                data-id="<?= (int)$pag['id'] ?>"
                                                data-referencia="<?= htmlspecialchars((string)$pag['referencia']) ?>"
                                                data-valor="R$ <?= number_format((float)$pag['valor'], 2, ',', '.') ?>"
                                                data-pago="<?= htmlspecialchars($pagoFmt) ?>"
                                                data-txid="<?= htmlspecialchars((string)($pag['txid'] ?: '-')) ?>"
                                                data-e2eid="<?= htmlspecialchars((string)($pag['e2eid'] ?? '-')) ?>">
                                            <i class="fas fa-receipt me-1"></i>Comprovante
                                        </button>
                                    <?php else: ?>
                                        <span class="text-muted small">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Cards Mobile -->
                <div class="d-md-none p-3 d-flex flex-column gap-3">
                    <?php foreach ($historico as $pag):
                        $st = strtoupper((string)($pag['status'] ?? ''));
                        $badgeHtml = '<span class="kpi-pill kpi-pill--info">' . htmlspecialchars($st) . '</span>';
                        if ($st === 'PAGO') {
                            $badgeHtml = '<span class="kpi-pill kpi-pill--success"><i class="fas fa-check"></i>Pago</span>';
                        } elseif ($st === 'PENDENTE') {
                            $badgeHtml = '<span class="kpi-pill kpi-pill--warning"><i class="fas fa-clock"></i>Aguardando Pix</span>';
                        } elseif ($st === 'EXPIRADO') {
                            $badgeHtml = '<span class="badge bg-secondary-subtle text-secondary rounded-pill px-2">Expirado</span>';
                        } elseif ($st === 'CANCELADO') {
                            $badgeHtml = '<span class="kpi-pill kpi-pill--danger"><i class="fas fa-times"></i>Cancelado</span>';
                        }
                        $criadoFmt = !empty($pag['criado_em']) ? date('d/m/Y H:i', strtotime((string)$pag['criado_em'])) : '-';
                        $pagoFmt   = !empty($pag['pago_em']) ? date('d/m/Y H:i', strtotime((string)$pag['pago_em'])) : '-';
                    ?>
                    <div class="ass-mobile-item">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <div>
                                <div class="fw-bold text-dark">Ref. <?= htmlspecialchars((string)$pag['referencia']) ?> <span class="text-muted fw-normal small">#<?= (int)$pag['id'] ?></span></div>
                                <div class="h5 fw-bold text-primary mb-0">R$ <?= number_format((float)$pag['valor'], 2, ',', '.') ?></div>
                            </div>
                            <?= $badgeHtml ?>
                        </div>
                        <div class="small text-muted mb-3">
                            <div><i class="far fa-clock me-1"></i>Gerado: <?= $criadoFmt ?></div>
                            <?php if ($st === 'PAGO'): ?>
                                <div><i class="fas fa-check-circle text-success me-1"></i>Pago em: <?= $pagoFmt ?></div>
                            <?php endif; ?>
                        </div>
                        <?php if ($st === 'PENDENTE' && !empty($pag['txid'])): ?>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-success btn-sm flex-grow-1 fw-semibold btn-abrir-pix-existente"
                                        data-txid="<?= htmlspecialchars((string)$pag['txid']) ?>">
                                    <i class="fas fa-qrcode me-1"></i>Ver QR Code
                                </button>
                                <button type="button" class="btn btn-outline-primary btn-sm btn-verificar-linha"
                                        data-txid="<?= htmlspecialchars((string)$pag['txid']) ?>">
                                    <i class="fas fa-sync-alt"></i>
                                </button>
                            </div>
                        <?php elseif ($st === 'PAGO'): ?>
                            <button type="button" class="btn btn-outline-secondary btn-sm w-100 fw-semibold btn-ver-comprovante"
                                    data-id="<?= (int)$pag['id'] ?>"
                                    data-referencia="<?= htmlspecialchars((string)$pag['referencia']) ?>"
                                    data-valor="R$ <?= number_format((float)$pag['valor'], 2, ',', '.') ?>"
                                    data-pago="<?= htmlspecialchars($pagoFmt) ?>"
                                    data-txid="<?= htmlspecialchars((string)($pag['txid'] ?: '-')) ?>"
                                    data-e2eid="<?= htmlspecialchars((string)($pag['e2eid'] ?? '-')) ?>">
                                <i class="fas fa-receipt me-1"></i>Ver Comprovante
                            </button>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- Modal Trocar / Gerenciar Chave do Portal Manager -->
<div class="modal fade" id="modalTrocarChave" tabindex="-1" aria-labelledby="modalTrocarChaveLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px; overflow: hidden;">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold" id="modalTrocarChaveLabel">
                    <i class="fas fa-key text-primary me-2"></i>Chave da Assinatura (Portal Manager)
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <form id="formTrocarChaveModal">
                <div class="modal-body p-4">
                    <p class="text-muted small mb-3">
                        Informe a nova chave gerada no Portal Manager. Ela será validada online antes de substituir a chave atual.
                    </p>
                    <div class="mb-3">
                        <label for="inputModalApiKey" class="form-label small fw-bold">Nova Chave (API Key)</label>
                        <input type="text" id="inputModalApiKey" name="api_key" class="form-control ass-key-mono" placeholder="pm_live_..." autocomplete="off" spellcheck="false" required>
                    </div>
                    <div class="mb-2">
                        <label for="inputModalApiUrl" class="form-label small fw-bold">URL do Portal Manager</label>
                        <input type="url" id="inputModalApiUrl" name="api_url" class="form-control ass-key-mono" value="<?= htmlspecialchars((string)($assinatura['pm_url'] ?? PORTAL_MANAGER_DEFAULT_URL)) ?>" required>
                        <small class="text-muted d-block mt-1">
                            Mesmo servidor? Use <code>http://127.0.0.1:3005</code> para evitar DNS/SSL interno.
                        </small>
                    </div>
                    <div id="feedbackTrocarChaveModal" class="mt-3 d-none"></div>
                </div>
                <div class="modal-footer border-top d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary fw-bold" id="btnSalvarChaveModal">
                        <i class="fas fa-check me-1"></i>Validar e Salvar
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal QR Code Pix -->
<div class="modal fade" id="modalPixMensalidade" tabindex="-1" aria-labelledby="modalPixMensalidadeLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 18px; overflow: hidden;">
            <div class="modal-header border-0 text-white" style="background: linear-gradient(135deg, #0f172a 0%, #1d4ed8 100%);">
                <div>
                    <h5 class="modal-title fw-bold mb-0" id="modalPixMensalidadeLabel">
                        <i class="fas fa-qrcode me-2"></i>Pagamento via Pix
                    </h5>
                    <small class="opacity-75" id="pixModalReferencia">Assinatura AtendeAí</small>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>

            <div class="modal-body p-4 text-center">
                <!-- Carregando -->
                <div id="pixStateLoading" class="py-5">
                    <div class="spinner-border text-primary mb-3" style="width: 3rem; height: 3rem;" role="status"></div>
                    <h6 class="fw-bold mb-1">Gerando QR Code Pix...</h6>
                    <p class="text-muted small mb-0">Conectando com o Portal de Pagamentos</p>
                </div>

                <!-- Erro -->
                <div id="pixStateError" class="py-4 d-none">
                    <div class="text-danger mb-3"><i class="fas fa-exclamation-circle fa-3x"></i></div>
                    <h6 class="fw-bold text-danger">Não foi possível gerar a cobrança Pix</h6>
                    <p class="text-muted small mb-3" id="pixErrorMsg"></p>
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Fechar</button>
                </div>

                <!-- QR Code Ativo -->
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
                            <i class="fas fa-check me-1"></i>Código Pix copiado!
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

                <!-- Pago com Sucesso -->
                <div id="pixStatePago" class="py-4 d-none">
                    <div class="text-success mb-3"><i class="fas fa-check-circle fa-4x"></i></div>
                    <h4 class="fw-bold text-success mb-2">Pagamento Confirmado!</h4>
                    <p class="text-muted mb-3" id="pixPagoMsg">Sua assinatura foi renovada e o acesso está liberado.</p>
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
    <div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold"><i class="fas fa-receipt text-success me-2"></i>Comprovante de Assinatura</h5>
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
                        <td class="text-end fw-bold"><?= htmlspecialchars((string)$empresaDados['nome']) ?></td>
                    </tr>
                    <?php if (!empty($empresaDados['cnpj'])): ?>
                    <tr>
                        <td class="text-muted">CNPJ:</td>
                        <td class="text-end"><?= htmlspecialchars((string)$empresaDados['cnpj']) ?></td>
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
    let txidAtual      = null;
    let pollingTimer   = null;
    let countdownTimer = null;
    let segundosLeft   = 0;

    function getModal(id) {
        const el = document.getElementById(id);
        return bootstrap.Modal.getOrCreateInstance(el);
    }

    function mostrarFeedback(el, tipo, texto) {
        if (!el) return;
        el.className = 'alert alert-' + tipo + ' py-2 px-3 small mb-0 mt-3';
        el.textContent = texto;
    }

    async function enviarAtivacaoChave(apiKey, apiUrl, btnEl, feedbackEl) {
        const origHtml = btnEl.innerHTML;
        btnEl.disabled = true;
        btnEl.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Validando chave...';
        if (feedbackEl) feedbackEl.classList.add('d-none');

        try {
            const fd = new FormData();
            fd.append('acao', 'ativar_chave');
            fd.append('api_key', apiKey.trim());
            if (apiUrl && apiUrl.trim()) fd.append('api_url', apiUrl.trim());

            const resp = await fetch('endpoint_mensalidade.php', { method: 'POST', body: fd });
            const data = await resp.json();

            if (!resp.ok || !data.ok) {
                throw new Error(data.erro || 'Não foi possível validar a chave.');
            }

            mostrarFeedback(feedbackEl, 'success', data.mensagem || 'Chave validada com sucesso! Recarregando...');
            setTimeout(function () { location.reload(); }, 900);
        } catch (err) {
            mostrarFeedback(feedbackEl, 'danger', err.message || 'Erro de conexão ao validar chave.');
            btnEl.disabled = false;
            btnEl.innerHTML = origHtml;
        }
    }

    // Formulário inline de ativação
    const formInline = document.getElementById('formAtivarChaveInline');
    if (formInline) {
        formInline.addEventListener('submit', function (e) {
            e.preventDefault();
            const key = document.getElementById('inputApiKeyInline').value;
            const url = document.getElementById('inputApiUrlInline').value;
            enviarAtivacaoChave(
                key,
                url,
                document.getElementById('btnAtivarChaveInline'),
                document.getElementById('feedbackAtivacaoInline')
            );
        });
    }

    // Formulário do modal Trocar Chave
    const formModal = document.getElementById('formTrocarChaveModal');
    if (formModal) {
        formModal.addEventListener('submit', function (e) {
            e.preventDefault();
            const key = document.getElementById('inputModalApiKey').value;
            const url = document.getElementById('inputModalApiUrl').value;
            enviarAtivacaoChave(
                key,
                url,
                document.getElementById('btnSalvarChaveModal'),
                document.getElementById('feedbackTrocarChaveModal')
            );
        });
    }

    // Remover chave salva no banco
    const btnRemover = document.getElementById('btnRemoverChaveBanco');
    if (btnRemover) {
        btnRemover.addEventListener('click', async function () {
            const ok = await window.atendeConfirm({
                type: 'danger',
                icon: 'fa-unlink',
                title: 'Desconectar chave?',
                message: 'Deseja desconectar esta chave do Portal Manager? O sistema deixará de sincronizar a assinatura automaticamente.',
                confirmText: 'Sim, desconectar',
                cancelText: 'Cancelar'
            });
            if (!ok) return;
            const orig = this.innerHTML;
            this.disabled = true;
            this.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Removendo...';
            try {
                const fd = new FormData();
                fd.append('acao', 'remover_chave');
                const resp = await fetch('endpoint_mensalidade.php', { method: 'POST', body: fd });
                const data = await resp.json();
                if (!resp.ok || !data.ok) throw new Error(data.erro || 'Erro ao desconectar.');
                location.reload();
            } catch (err) {
                await window.atendeAlert({
                    type: 'danger',
                    title: 'Erro ao desconectar',
                    message: err.message || 'Não foi possível remover a chave.'
                });
                this.disabled = false;
                this.innerHTML = orig;
            }
        });
    }

    // Sincronizar licença agora (ignora cache)
    const btnSync = document.getElementById('btnSincronizarLicenca');
    if (btnSync) {
        btnSync.addEventListener('click', async function () {
            const orig = this.innerHTML;
            this.disabled = true;
            this.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Sincronizando...';
            try {
                const fd = new FormData();
                fd.append('acao', 'sincronizar_licenca');
                await fetch('endpoint_mensalidade.php', { method: 'POST', body: fd });
                location.reload();
            } catch (err) {
                await window.atendeAlert({
                    type: 'danger',
                    title: 'Falha na sincronização',
                    message: 'Não foi possível conectar ao Portal Manager agora. Tente novamente em instantes.'
                });
                this.disabled = false;
                this.innerHTML = orig;
            }
        });
    }

    // ===== Fluxo Pix =====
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
                throw new Error(data.erro || 'Erro ao gerar cobrança Pix.');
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
            const partes = String(assinatura.proximo_vencimento).slice(0, 10).split('-');
            if (partes.length === 3) {
                msg = 'Pagamento confirmado! Próximo vencimento atualizado para ' + partes[2] + '/' + partes[1] + '/' + partes[0] + '.';
            }
        }
        document.getElementById('pixPagoMsg').textContent = msg;
        mostrarEstado('pixStatePago');
        setTimeout(function () { location.reload(); }, 3000);
    }

    function descreverStatusPagamento(statusRaw) {
        const st = String(statusRaw || '').toUpperCase();
        if (st === 'PAGO' || st === 'CONCLUIDA') {
            return {
                type: 'success',
                badge: 'Pagamento Confirmado',
                title: 'Assinatura Renovada!',
                message: 'Pagamento confirmado com sucesso! Sua assinatura foi renovada e o acesso está liberado.'
            };
        }
        if (st === 'EXPIRADO') {
            return {
                type: 'warning',
                icon: 'fa-hourglass-end',
                badge: 'Cobrança Expirada',
                title: 'QR Code Expirado',
                message: 'Esta cobrança Pix expirou. Clique em "Pagar Mensalidade com Pix" para gerar um novo QR Code.'
            };
        }
        if (st === 'CANCELADO' || st === 'REMOVIDA_PELO_USUARIO_RECEBEDOR' || st === 'REMOVIDA_PELO_PSP') {
            return {
                type: 'danger',
                badge: 'Cancelada',
                title: 'Cobrança Cancelada',
                message: 'Esta cobrança Pix foi cancelada. Gere uma nova cobrança caso ainda deseje realizar o pagamento.'
            };
        }
        return {
            type: 'warning',
            icon: 'fa-clock',
            badge: 'Aguardando Pagamento',
            title: 'Pagamento ainda pendente',
            message: 'A confirmação do Pix ainda não foi recebida. Se você acabou de pagar no banco, aguarde alguns segundos e tente consultar novamente.'
        };
    }

    async function verificarPagamento(txid, silencioso) {
        if (!txid) return;
        const btn = document.getElementById('btnVerificarAgora');
        if (!silencioso && btn) {
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Consultando pagamento...';
        }

        try {
            const fd = new FormData();
            fd.append('acao', 'verificar_status');
            fd.append('txid', txid);

            const resp = await fetch('endpoint_mensalidade.php', { method: 'POST', body: fd });
            const data = await resp.json();

            if (!resp.ok || !data.ok) {
                if (!silencioso) {
                    await window.atendeAlert({
                        type: 'danger',
                        title: 'Erro ao consultar pagamento',
                        message: data.erro || 'Não foi possível verificar o status agora. Tente novamente.'
                    });
                }
                return;
            }

            if (data.pago) {
                mostrarPago(data.assinatura);
            } else if (!silencioso) {
                const info = descreverStatusPagamento(data.status_efi || data.status);
                await window.atendeAlert(info);
            }
        } catch (err) {
            if (!silencioso) {
                await window.atendeAlert({
                    type: 'danger',
                    title: 'Erro de conexão',
                    message: 'Não foi possível consultar o pagamento no momento. Verifique sua conexão e tente novamente.'
                });
            }
        } finally {
            if (!silencioso && btn) {
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-check-circle me-2"></i>Já paguei — Verificar agora';
            }
        }
    }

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
                    await window.atendeAlert(descreverStatusPagamento('PAGO'));
                    location.reload();
                } else if (data.ok) {
                    const info = descreverStatusPagamento(data.status_efi || data.status);
                    await window.atendeAlert(info);
                    if (String(data.status || '').toUpperCase() !== 'PENDENTE') location.reload();
                } else {
                    await window.atendeAlert({
                        type: 'danger',
                        title: 'Erro ao consultar pagamento',
                        message: data.erro || 'Não foi possível verificar o status desta cobrança.'
                    });
                }
            } catch (e) {
                await window.atendeAlert({
                    type: 'danger',
                    title: 'Erro de conexão',
                    message: 'Não foi possível consultar o pagamento no momento.'
                });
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

    const modalEl = document.getElementById('modalPixMensalidade');
    if (modalEl) {
        modalEl.addEventListener('hidden.bs.modal', function () {
            pararTimers();
        });
    }
})();
</script>
