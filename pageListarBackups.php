<?php
/**
 * pageListarBackups.php
 * Interface de gestão de backups do banco de dados.
 * Exibe os 7 backups semanais, permite gerar, baixar e restaurar.
 */
require_once('config.php');
require_once('funcoes.php');
require_once 'auth.php';
verificarSessao();

if (!temPermissao('visualizar_backup')) {
    echo '<div class="alert alert-danger mt-4"><i class="fas fa-exclamation-triangle me-2"></i><b>Acesso Negado.</b> Você não tem permissão para visualizar backups.</div>';
    return;
}

$podeGerar = temPermissao('gerar_backup');
$podeBaixar = temPermissao('baixar_backup');
$podeRestaurar = temPermissao('restaurar_backup');

// Mapa de backups da semana
$diasSemana = [
    1 => ['slug' => 'segunda',  'label' => 'Segunda-feira'],
    2 => ['slug' => 'terca',    'label' => 'Terça-feira'],
    3 => ['slug' => 'quarta',   'label' => 'Quarta-feira'],
    4 => ['slug' => 'quinta',   'label' => 'Quinta-feira'],
    5 => ['slug' => 'sexta',    'label' => 'Sexta-feira'],
    6 => ['slug' => 'sabado',   'label' => 'Sábado'],
    7 => ['slug' => 'domingo',  'label' => 'Domingo'],
];

$backupDir = __DIR__ . DIRECTORY_SEPARATOR . 'backups';
$diaAtualN = (int) date('N');

$backups = [];
foreach ($diasSemana as $num => $dia) {
    $arquivo = $backupDir . DIRECTORY_SEPARATOR . 'backup_' . $dia['slug'] . '.sql';
    $existe   = file_exists($arquivo);
    $backups[$num] = [
        'slug'     => $dia['slug'],
        'label'    => $dia['label'],
        'arquivo'  => 'backup_' . $dia['slug'] . '.sql',
        'existe'   => $existe,
        'tamanho'  => $existe ? filesize($arquivo) : 0,
        'data_mod' => $existe ? filemtime($arquivo) : null,
        'eh_hoje'  => ($num === $diaAtualN),
    ];
}

// Último backup realizado
$ultimoBackup = null;
foreach ($backups as $b) {
    if ($b['existe'] && (!$ultimoBackup || $b['data_mod'] > $ultimoBackup['data_mod'])) {
        $ultimoBackup = $b;
    }
}

$disponiveis  = count(array_filter($backups, fn($b) => $b['existe']));
$totalTamanho = array_sum(array_column($backups, 'tamanho'));

// Log (últimas 10 linhas)
$logFile   = $backupDir . DIRECTORY_SEPARATOR . 'backup.log';
$logLinhas = [];
if (file_exists($logFile)) {
    $all       = file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $logLinhas = array_slice(array_reverse($all), 0, 10);
}

function formatarTamanhoPage(int $bytes): string {
    if ($bytes >= 1073741824) return round($bytes / 1073741824, 2) . ' GB';
    if ($bytes >= 1048576)    return round($bytes / 1048576, 2)    . ' MB';
    if ($bytes >= 1024)       return round($bytes / 1024, 2)       . ' KB';
    return $bytes . ' B';
}
?>

<div class="exec-dashboard bkp-page">
    <!-- Cabeçalho Executivo -->
    <div class="exec-header">
        <div>
            <h2 class="exec-header-title">Gerenciamento de Backup</h2>
            <p class="exec-header-subtitle">Backup automático semanal em 7 slots (1 arquivo por dia da semana com acesso protegido)</p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2 bkp-header-actions">
            <div class="exec-period-pill">
                <i class="fas fa-calendar-day"></i>
                <span>Hoje: <?= htmlspecialchars($diasSemana[$diaAtualN]['label']) ?></span>
            </div>
            <?php if ($podeGerar): ?>
                <button type="button" id="btnGerarAgora" class="btn btn-primary btn-round btn-sm px-3 fw-semibold" onclick="gerarBackupAgora()">
                    <span id="btnTexto"><i class="fas fa-play-circle me-1"></i> Gerar Backup Agora</span>
                    <span id="btnSpinner" class="bkp-spinner"></span>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Alerta de resultado das ações -->
    <div id="alertaBackup" class="alert rounded-3 shadow-sm mb-3" style="display:none;"></div>

    <!-- KPIs de Status -->
    <div class="dash-section-label">Status do Sistema</div>
    <div class="row g-2 g-md-3 mb-2">
        <!-- Último Backup (Card Hero) -->
        <div class="col-12 col-md-4">
            <div class="card kpi-card kpi-card--hero">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Último Backup</span>
                        <span class="kpi-icon-badge"><i class="fas fa-database"></i></span>
                    </div>
                    <?php if ($ultimoBackup): ?>
                        <div class="kpi-value" style="font-size: 1.35rem;"><?= date('d/m/Y H:i', $ultimoBackup['data_mod']) ?></div>
                        <p class="kpi-meta">
                            <span class="kpi-pill kpi-pill--hero"><?= htmlspecialchars($ultimoBackup['label']) ?></span>
                            <span><?= formatarTamanhoPage($ultimoBackup['tamanho']) ?></span>
                        </p>
                    <?php else: ?>
                        <div class="kpi-value" style="font-size: 1.2rem;">Nenhum backup</div>
                        <p class="kpi-meta"><span>Clique em Gerar Backup Agora</span></p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Slots Disponíveis -->
        <div class="col-6 col-md-4">
            <div class="card kpi-card kpi-card--accent-green">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Slots na Semana</span>
                        <span class="kpi-icon-badge kpi-icon--green"><i class="fas fa-hdd"></i></span>
                    </div>
                    <div class="kpi-value"><?= $disponiveis ?> <small>de 7</small></div>
                    <div class="bkp-bar-track my-1">
                        <div class="bkp-bar-fill" style="width: <?= round(($disponiveis / 7) * 100, 1) ?>%;"></div>
                    </div>
                    <p class="kpi-meta"><span>Rotação automática semanal</span></p>
                </div>
            </div>
        </div>

        <!-- Espaço Utilizado -->
        <div class="col-6 col-md-4">
            <div class="card kpi-card kpi-card--accent-blue">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Espaço Usado</span>
                        <span class="kpi-icon-badge kpi-icon--blue"><i class="fas fa-server"></i></span>
                    </div>
                    <div class="kpi-value"><?= formatarTamanhoPage($totalTamanho) ?></div>
                    <p class="kpi-meta">
                        <span><i class="fas fa-lock me-1"></i>Acesso direto bloqueado</span>
                    </p>
                </div>
            </div>
        </div>
    </div>

    <!-- Backups por Dia da Semana -->
    <div class="dash-section-label">Rotação Semanal</div>
    <div class="card chart-card mb-3">
        <div class="card-header">
            <div class="chart-title-group">
                <span class="chart-title-icon kpi-icon--blue"><i class="fas fa-calendar-week"></i></span>
                <div>
                    <h5 class="chart-title-text">Backups por Dia da Semana</h5>
                    <p class="chart-subtitle-text">Cada dia possui seu próprio arquivo; novos backups sobrescrevem o slot do mesmo dia</p>
                </div>
            </div>
        </div>

        <div class="card-body p-0">
            <!-- Visualização Mobile (Cards) -->
            <div class="d-md-none p-3 bkp-mobile-list">
                <?php foreach ($backups as $b): ?>
                    <div class="bkp-mobile-card <?= $b['eh_hoje'] ? 'is-today' : '' ?>">
                        <div class="d-flex align-items-center justify-content-between gap-2">
                            <div class="d-flex align-items-center gap-2">
                                <span class="fw-bold text-dark"><?= htmlspecialchars($b['label']) ?></span>
                                <?php if ($b['eh_hoje']): ?>
                                    <span class="kpi-pill kpi-pill--info">HOJE</span>
                                <?php endif; ?>
                            </div>
                            <span data-bkp-st="<?= htmlspecialchars($b['slug']) ?>" class="kpi-pill <?= $b['existe'] ? 'kpi-pill--success' : 'kpi-pill--danger' ?>">
                                <?= $b['existe'] ? 'Disponível' : 'Não gerado' ?>
                            </span>
                        </div>

                        <div class="bkp-mobile-meta">
                            <div class="bkp-file-code"><i class="fas fa-file-code me-1 text-muted"></i><?= htmlspecialchars($b['arquivo']) ?></div>
                            <div class="d-flex justify-content-between small text-muted mt-1">
                                <span>Tamanho: <strong class="text-dark" data-bkp-tam="<?= htmlspecialchars($b['slug']) ?>"><?= $b['existe'] ? formatarTamanhoPage($b['tamanho']) : '—' ?></strong></span>
                                <span data-bkp-dt="<?= htmlspecialchars($b['slug']) ?>"><?= $b['existe'] ? date('d/m/Y H:i', $b['data_mod']) : '—' ?></span>
                            </div>
                        </div>

                        <div class="bkp-mobile-actions" data-bkp-acoes="<?= htmlspecialchars($b['slug']) ?>" data-bkp-mode="mobile">
                            <?php if ($b['existe']): ?>
                                <?php if ($podeBaixar): ?>
                                    <a href="downloadBackup.php?arquivo=<?= urlencode($b['arquivo']) ?>" class="btn btn-outline-primary btn-sm fw-semibold">
                                        <i class="fas fa-download me-1"></i> Baixar
                                    </a>
                                <?php endif; ?>
                                <?php if ($podeRestaurar): ?>
                                    <button type="button"
                                            class="btn btn-outline-warning btn-sm fw-semibold"
                                            onclick="confirmarRestauracao('<?= htmlspecialchars($b['arquivo'], ENT_QUOTES) ?>', '<?= htmlspecialchars($b['label'], ENT_QUOTES) ?>', '<?= date('d/m/Y H:i', $b['data_mod']) ?>')">
                                        <i class="fas fa-undo-alt me-1"></i> Restaurar
                                    </button>
                                <?php endif; ?>
                                <?php if (!$podeBaixar && !$podeRestaurar): ?>
                                    <span class="small text-muted">Sem ações disponíveis</span>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="small text-muted fst-italic">Aguardando geração do backup</span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Visualização Desktop / Tablet (Tabela) -->
            <div class="table-responsive d-none d-md-block">
                <table class="table table-hover align-middle mb-0 bkp-table">
                    <thead>
                        <tr>
                            <th>Dia</th>
                            <th>Arquivo</th>
                            <th style="width: 120px">Tamanho</th>
                            <th style="width: 165px">Gerado em</th>
                            <th class="text-center" style="width: 135px">Status</th>
                            <th class="text-end" style="width: 215px">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($backups as $b): ?>
                            <tr class="<?= $b['eh_hoje'] ? 'bkp-today-row' : '' ?>" id="row-<?= htmlspecialchars($b['slug']) ?>">
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <strong class="text-dark"><?= htmlspecialchars($b['label']) ?></strong>
                                        <?php if ($b['eh_hoje']): ?>
                                            <span class="kpi-pill kpi-pill--info">HOJE</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td><span class="bkp-file-code"><?= htmlspecialchars($b['arquivo']) ?></span></td>
                                <td class="small fw-semibold text-dark" style="font-variant-numeric: tabular-nums;">
                                    <span data-bkp-tam="<?= htmlspecialchars($b['slug']) ?>">
                                        <?= $b['existe'] ? formatarTamanhoPage($b['tamanho']) : '—' ?>
                                    </span>
                                </td>
                                <td class="small text-muted" style="font-variant-numeric: tabular-nums;">
                                    <span data-bkp-dt="<?= htmlspecialchars($b['slug']) ?>">
                                        <?= $b['existe'] ? date('d/m/Y H:i', $b['data_mod']) : '—' ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <span data-bkp-st="<?= htmlspecialchars($b['slug']) ?>" class="kpi-pill <?= $b['existe'] ? 'kpi-pill--success' : 'kpi-pill--danger' ?>">
                                        <?= $b['existe'] ? 'Disponível' : 'Não gerado' ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex gap-1 justify-content-end" data-bkp-acoes="<?= htmlspecialchars($b['slug']) ?>" data-bkp-mode="desktop">
                                        <?php if ($b['existe']): ?>
                                            <?php if ($podeBaixar): ?>
                                                <a href="downloadBackup.php?arquivo=<?= urlencode($b['arquivo']) ?>"
                                                   class="btn btn-sm btn-outline-primary btn-round px-2"
                                                   title="Baixar <?= htmlspecialchars($b['arquivo']) ?>">
                                                    <i class="fas fa-download me-1"></i>Baixar
                                                </a>
                                            <?php endif; ?>
                                            <?php if ($podeRestaurar): ?>
                                                <button type="button"
                                                        class="btn btn-sm btn-outline-warning btn-round px-2"
                                                        title="Restaurar banco a partir de <?= htmlspecialchars($b['arquivo']) ?>"
                                                        onclick="confirmarRestauracao('<?= htmlspecialchars($b['arquivo'], ENT_QUOTES) ?>', '<?= htmlspecialchars($b['label'], ENT_QUOTES) ?>', '<?= date('d/m/Y H:i', $b['data_mod']) ?>')">
                                                    <i class="fas fa-undo-alt me-1"></i>Restaurar
                                                </button>
                                            <?php endif; ?>
                                            <?php if (!$podeBaixar && !$podeRestaurar): ?>
                                                <span class="text-muted small">—</span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="text-muted small">—</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Log de Atividades -->
    <?php if (!empty($logLinhas)): ?>
        <div class="dash-section-label">Auditoria</div>
        <div class="card chart-card">
            <div class="card-header">
                <div class="chart-title-group">
                    <span class="chart-title-icon kpi-icon--slate"><i class="fas fa-terminal"></i></span>
                    <div>
                        <h5 class="chart-title-text">Log de Atividades</h5>
                        <p class="chart-subtitle-text">Últimas 10 execuções de backup e restauração</p>
                    </div>
                </div>
            </div>
            <div class="card-body">
                <div class="bkp-log-box">
                    <?php foreach ($logLinhas as $linha): ?>
                        <div class="<?= strpos($linha, '[OK]') !== false ? 'bkp-log-ok' : (strpos($linha, 'RESTAURACAO_OK') !== false ? 'bkp-log-rest' : 'bkp-log-err') ?>">
                            <?= htmlspecialchars($linha) ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Modal de Confirmação de Restauração -->
<div class="modal fade" id="modalRestaurar" tabindex="-1" aria-labelledby="modalRestaurarLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-danger" id="modalRestaurarLabel">
                    <i class="fas fa-exclamation-triangle me-2"></i>Confirmar Restauração
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="p-3 rounded-3 mb-3 small" style="background:#fffbeb; border:1px solid #fde68a; color:#92400e;">
                    <strong><i class="fas fa-exclamation-circle me-1"></i>Atenção:</strong>
                    Esta ação irá <strong>sobrescrever todos os dados atuais</strong> do banco com os dados do backup selecionado. Esta operação <strong>não pode ser desfeita</strong>.
                </div>
                <div class="p-2 px-3 rounded-3 bg-light border">
                    <div class="small text-muted fw-semibold">Backup selecionado</div>
                    <div class="fw-bold text-dark bkp-file-code mt-1" id="modalArquivoInfo"></div>
                    <div class="small text-muted mt-1" id="modalDataInfo"></div>
                </div>
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-light btn-round px-3" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-danger btn-round px-4 fw-semibold" id="btnConfirmarRestaurar" onclick="executarRestauracao()">
                    <span id="txtRestaurar"><i class="fas fa-undo-alt me-1"></i>Sim, Restaurar</span>
                    <span id="spinRestaurar" class="bkp-spinner"></span>
                </button>
            </div>
        </div>
    </div>
</div>

<style>
    .bkp-spinner {
        display: none;
        width: 14px;
        height: 14px;
        border: 2px solid rgba(255, 255, 255, 0.4);
        border-top-color: #ffffff;
        border-radius: 50%;
        animation: bkp-spin 0.7s linear infinite;
        vertical-align: middle;
        margin-left: 6px;
    }
    @keyframes bkp-spin {
        to { transform: rotate(360deg); }
    }

    .bkp-bar-track {
        height: 6px;
        border-radius: 999px;
        background: #eef2f7;
        overflow: hidden;
    }
    .bkp-bar-fill {
        height: 100%;
        border-radius: 999px;
        background: linear-gradient(90deg, #10b981 0%, #059669 100%);
    }

    .bkp-table thead th {
        font-size: 0.72rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #64748b;
        background: #f8fafc;
        border-bottom: 1px solid #e6ecf5;
        padding: 0.8rem 0.9rem;
    }
    .bkp-table tbody td {
        padding: 0.85rem 0.9rem;
        border-bottom: 1px solid #f1f5f9;
    }
    .bkp-today-row {
        background: rgba(16, 185, 129, 0.05);
    }
    .bkp-today-row td:first-child {
        box-shadow: inset 3px 0 0 #10b981;
    }
    .bkp-file-code {
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        font-size: 0.78rem;
        color: #475569;
    }

    /* Mobile Cards */
    .bkp-mobile-list {
        display: flex;
        flex-direction: column;
        gap: 0.75rem;
        background: #f8fafc;
    }
    .bkp-mobile-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 0.9rem;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
        display: flex;
        flex-direction: column;
        gap: 0.6rem;
    }
    .bkp-mobile-card.is-today {
        border-color: #86efac;
        box-shadow: 0 2px 10px rgba(16, 185, 129, 0.08);
    }
    .bkp-mobile-meta {
        background: #f8fafc;
        border: 1px solid #eef2f7;
        border-radius: 10px;
        padding: 0.55rem 0.7rem;
    }
    .bkp-mobile-actions {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 0.45rem;
        padding-top: 0.4rem;
        border-top: 1px solid #f1f5f9;
    }
    .bkp-mobile-actions > span {
        grid-column: 1 / -1;
        text-align: center;
    }

    /* Log box */
    .bkp-log-box {
        background: #0f172a;
        color: #e2e8f0;
        border-radius: 12px;
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        font-size: 0.76rem;
        line-height: 1.55;
        max-height: 220px;
        overflow-y: auto;
        padding: 0.9rem 1rem;
    }
    .bkp-log-ok   { color: #4ade80; }
    .bkp-log-rest { color: #fbbf24; }
    .bkp-log-err  { color: #f87171; }

    @media (max-width: 767.98px) {
        .bkp-header-actions {
            width: 100%;
            justify-content: space-between;
        }
        .bkp-header-actions .btn {
            flex-grow: 1;
            padding-top: 0.5rem;
            padding-bottom: 0.5rem;
        }
    }
</style>

<script>
let arquivoParaRestaurar = '';
const BKP_PODE_BAIXAR = <?= $podeBaixar ? 'true' : 'false' ?>;
const BKP_PODE_RESTAURAR = <?= $podeRestaurar ? 'true' : 'false' ?>;
const BKP_LABELS = {
    segunda: 'Segunda-feira',
    terca: 'Terça-feira',
    quarta: 'Quarta-feira',
    quinta: 'Quinta-feira',
    sexta: 'Sexta-feira',
    sabado: 'Sábado',
    domingo: 'Domingo'
};

function confirmarRestauracao(arquivo, label, dataHora) {
    arquivoParaRestaurar = arquivo;
    document.getElementById('modalArquivoInfo').textContent = arquivo;
    document.getElementById('modalDataInfo').textContent = label + ' — gerado em ' + dataHora;
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalRestaurar')).show();
}

function executarRestauracao() {
    if (!arquivoParaRestaurar) return;

    const btn    = document.getElementById('btnConfirmarRestaurar');
    const txt    = document.getElementById('txtRestaurar');
    const spin   = document.getElementById('spinRestaurar');
    const alerta = document.getElementById('alertaBackup');

    btn.disabled = true;
    spin.style.display = 'inline-block';
    txt.textContent = 'Restaurando...';

    const formData = new FormData();
    formData.append('arquivo', arquivoParaRestaurar);

    fetch('restaurarBackup.php', { method: 'POST', body: formData })
        .then(r => r.json())
        .then(data => {
            bootstrap.Modal.getInstance(document.getElementById('modalRestaurar'))?.hide();
            alerta.style.display = 'block';
            if (data.sucesso) {
                alerta.className = 'alert alert-success rounded-3 shadow-sm mb-3';
                alerta.innerHTML = '<i class="fas fa-check-circle me-2"></i><strong>Restauração concluída!</strong> ' + data.mensagem;
            } else {
                alerta.className = 'alert alert-danger rounded-3 shadow-sm mb-3';
                alerta.innerHTML = '<i class="fas fa-times-circle me-2"></i><strong>Falha na restauração:</strong> ' + data.mensagem;
            }
            window.scrollTo({ top: 0, behavior: 'smooth' });
        })
        .catch(() => {
            bootstrap.Modal.getInstance(document.getElementById('modalRestaurar'))?.hide();
            alerta.style.display = 'block';
            alerta.className = 'alert alert-danger rounded-3 shadow-sm mb-3';
            alerta.innerHTML = '<i class="fas fa-times-circle me-2"></i>Erro de comunicação com o servidor.';
        })
        .finally(() => {
            btn.disabled = false;
            spin.style.display = 'none';
            txt.innerHTML = '<i class="fas fa-undo-alt me-1"></i>Sim, Restaurar';
        });
}

function gerarBackupAgora() {
    const btn      = document.getElementById('btnGerarAgora');
    const btnTexto = document.getElementById('btnTexto');
    const btnSpin  = document.getElementById('btnSpinner');
    const alerta   = document.getElementById('alertaBackup');

    btn.disabled = true;
    btnSpin.style.display = 'inline-block';
    btnTexto.innerHTML = '<i class="fas fa-hourglass-half me-1"></i> Gerando backup...';
    alerta.style.display = 'none';

    fetch('gerarBackup.php')
        .then(r => r.json())
        .then(data => {
            alerta.style.display = 'block';
            if (data.sucesso) {
                alerta.className = 'alert alert-success rounded-3 shadow-sm mb-3';
                alerta.innerHTML = '<i class="fas fa-check-circle me-2"></i><strong>Sucesso!</strong> ' + data.mensagem;
                atualizarLinhaDia(data.arquivo, data.tamanho, data.data_hora);
            } else {
                alerta.className = 'alert alert-danger rounded-3 shadow-sm mb-3';
                alerta.innerHTML = '<i class="fas fa-exclamation-circle me-2"></i><strong>Erro:</strong> ' + data.mensagem;
            }
        })
        .catch(() => {
            alerta.style.display = 'block';
            alerta.className = 'alert alert-danger rounded-3 shadow-sm mb-3';
            alerta.innerHTML = '<i class="fas fa-exclamation-circle me-2"></i>Erro de comunicação com o servidor.';
        })
        .finally(() => {
            btn.disabled = false;
            btnSpin.style.display = 'none';
            btnTexto.innerHTML = '<i class="fas fa-play-circle me-1"></i> Gerar Backup Agora';
        });
}

function atualizarLinhaDia(arquivo, tamanho, dataHora) {
    const match = String(arquivo || '').match(/^backup_(.+)\.sql$/);
    if (!match) return;
    const slug = match[1];
    const label = BKP_LABELS[slug] || slug;

    document.querySelectorAll(`[data-bkp-tam="${slug}"]`).forEach(el => {
        el.textContent = formatarTamanho(tamanho);
    });
    document.querySelectorAll(`[data-bkp-dt="${slug}"]`).forEach(el => {
        el.textContent = dataHora;
    });
    document.querySelectorAll(`[data-bkp-st="${slug}"]`).forEach(el => {
        el.className = 'kpi-pill kpi-pill--success';
        el.textContent = 'Disponível';
    });

    document.querySelectorAll(`[data-bkp-acoes="${slug}"]`).forEach(el => {
        const isMobile = el.dataset.bkpMode === 'mobile';
        const btnCls = isMobile ? 'btn btn-sm fw-semibold' : 'btn btn-sm btn-round px-2';
        let html = '';
        if (BKP_PODE_BAIXAR) {
            html += `<a href="downloadBackup.php?arquivo=${encodeURIComponent(arquivo)}" class="${btnCls} btn-outline-primary"><i class="fas fa-download me-1"></i>Baixar</a>`;
        }
        if (BKP_PODE_RESTAURAR) {
            html += `<button type="button" class="${btnCls} btn-outline-warning" onclick="confirmarRestauracao('${arquivo}', '${label}', '${dataHora}')"><i class="fas fa-undo-alt me-1"></i>Restaurar</button>`;
        }
        if (!html) {
            html = '<span class="small text-muted">—</span>';
        }
        el.innerHTML = html;
    });
}

function formatarTamanho(bytes) {
    if (bytes >= 1073741824) return (bytes / 1073741824).toFixed(2) + ' GB';
    if (bytes >= 1048576)    return (bytes / 1048576).toFixed(2)    + ' MB';
    if (bytes >= 1024)       return (bytes / 1024).toFixed(2)       + ' KB';
    return bytes + ' B';
}
</script>
