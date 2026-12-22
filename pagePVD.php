<?php
require_once 'config.php';
require_once 'funcoes.php';
require_once 'auth.php';

verificarSessao();

try {
    $produtosLista = BuscarporTabela('produtos');
    if (empty($produtosLista)) {
        $mensagem_erro = "Nenhum produto disponível para venda.";
    }
    $dadosEmpresa = buscarDadosEmpresa();
} catch (Exception $e) {
    $mensagem_erro = "Erro ao carregar dados: " . $e->getMessage();
    $produtosLista = [];
}

$formasPagamento = buscarTipoPagamento();
$totalProdutosCatalogo = is_array($produtosLista) ? count($produtosLista) : 0;
?>

<style>
    .pdv-exec .pdv-search-wrap {
        position: relative;
    }
    .pdv-exec .pdv-search-input {
        padding-left: 2.5rem;
        padding-right: 4.5rem;
        height: 46px;
        border-radius: 12px;
        border: 1.5px solid #dbe4f0;
        background: #f8fafc;
        font-size: 0.95rem;
        transition: all 0.18s ease;
    }
    .pdv-exec .pdv-search-input:focus {
        background: #ffffff;
        border-color: #2563eb;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
    }
    .pdv-exec .pdv-search-icon {
        position: absolute;
        left: 0.95rem;
        top: 50%;
        transform: translateY(-50%);
        color: #94a3b8;
        pointer-events: none;
    }
    .pdv-exec .pdv-search-kbd {
        position: absolute;
        right: 0.75rem;
        top: 50%;
        transform: translateY(-50%);
        background: #e2e8f0;
        color: #475569;
        font-size: 0.7rem;
        font-weight: 700;
        padding: 0.18rem 0.48rem;
        border-radius: 6px;
        pointer-events: none;
    }

    .pdv-exec .pdv-catalog-scroll {
        overflow-y: auto;
        max-height: calc(100vh - 305px);
        min-height: 360px;
    }
    .pdv-exec .pdv-catalog-scroll::-webkit-scrollbar,
    .pdv-exec .pdv-cart-scroll::-webkit-scrollbar {
        width: 6px;
    }
    .pdv-exec .pdv-catalog-scroll::-webkit-scrollbar-thumb,
    .pdv-exec .pdv-cart-scroll::-webkit-scrollbar-thumb {
        background: #cbd5e1;
        border-radius: 999px;
    }

    .pdv-exec .pdv-table th {
        position: sticky;
        top: 0;
        z-index: 2;
        font-size: 0.7rem;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: #64748b;
        font-weight: 700;
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        padding: 0.72rem 0.9rem;
    }
    .pdv-exec .pdv-table td {
        padding: 0.72rem 0.9rem;
        vertical-align: middle;
        border-color: #f1f5f9;
    }
    .pdv-exec .pdv-table tbody tr {
        transition: background-color 0.12s ease;
    }
    .pdv-exec .pdv-table tbody tr:hover {
        background-color: #f8fbff;
    }

    .pdv-exec .pdv-add-btn {
        width: 34px;
        height: 34px;
        padding: 0;
        border-radius: 10px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        transition: transform 0.12s ease, box-shadow 0.12s ease;
    }
    .pdv-exec .pdv-add-btn:hover {
        transform: scale(1.06);
    }

    .pdv-exec .pdv-cart-card {
        display: flex;
        flex-direction: column;
        height: 100%;
    }
    .pdv-exec .pdv-cart-scroll {
        flex: 1 1 auto;
        overflow-y: auto;
        min-height: 185px;
        max-height: calc(100vh - 540px);
    }
    .pdv-exec .pdv-cart-empty {
        text-align: center;
        padding: 2.25rem 1rem;
        color: #94a3b8;
    }
    .pdv-exec .pdv-cart-empty i {
        font-size: 2rem;
        margin-bottom: 0.5rem;
        opacity: 0.45;
        display: block;
    }

    .pdv-exec .pdv-qty-box {
        display: inline-flex;
        align-items: center;
        border: 1px solid #dbe4f0;
        border-radius: 8px;
        background: #f8fafc;
        overflow: hidden;
    }
    .pdv-exec .pdv-qty-box button {
        border: none;
        background: transparent;
        width: 26px;
        height: 26px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-weight: 700;
        color: #334155;
        cursor: pointer;
    }
    .pdv-exec .pdv-qty-box button:hover {
        background: #e2e8f0;
        color: #0f172a;
    }
    .pdv-exec .pdv-qty-box span {
        min-width: 26px;
        text-align: center;
        font-size: 0.82rem;
        font-weight: 700;
        color: #0f172a;
    }

    .pdv-exec .pdv-summary-box {
        background: #f8fafc;
        border: 1px solid #e6ecf5;
        border-radius: 12px;
        padding: 0.75rem 0.9rem;
    }

    .pdv-exec .pdv-total-hero {
        position: relative;
        overflow: hidden;
        background: linear-gradient(135deg, #0f172a 0%, #1e3a5f 65%, #1d4ed8 100%);
        color: #ffffff;
        border-radius: 14px;
        padding: 1rem 1.15rem;
        box-shadow: 0 10px 24px rgba(15, 23, 42, 0.22);
    }
    .pdv-exec .pdv-total-hero::after {
        content: '';
        position: absolute;
        top: -35px;
        right: -35px;
        width: 110px;
        height: 110px;
        border-radius: 50%;
        background: radial-gradient(circle, rgba(56, 189, 248, 0.24) 0%, rgba(56, 189, 248, 0) 70%);
        pointer-events: none;
    }
    .pdv-exec .pdv-total-label {
        font-size: 0.7rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: rgba(226, 232, 240, 0.8);
    }
    .pdv-exec .pdv-total-value {
        font-size: 1.95rem;
        font-weight: 800;
        color: #6ee7b7;
        line-height: 1.15;
        letter-spacing: -0.025em;
        font-variant-numeric: tabular-nums;
    }
    .pdv-exec .pdv-pay-btn {
        background: #10b981;
        border: none;
        color: #ffffff;
        font-weight: 700;
        font-size: 0.98rem;
        padding: 0.8rem 1rem;
        border-radius: 11px;
        box-shadow: 0 8px 18px rgba(16, 185, 129, 0.35);
        transition: transform 0.15s ease, background 0.15s ease;
    }
    .pdv-exec .pdv-pay-btn:hover:not(:disabled) {
        background: #059669;
        color: #ffffff;
        transform: translateY(-1px);
    }
    .pdv-exec .pdv-pay-btn:disabled {
        background: rgba(255, 255, 255, 0.18);
        color: rgba(255, 255, 255, 0.55);
        box-shadow: none;
    }

    .pdv-exec .shortcut-badge {
        display: inline-flex;
        align-items: center;
        background: #f1f5f9;
        color: #475569;
        padding: 0.12rem 0.45rem;
        border-radius: 5px;
        font-size: 0.68rem;
        font-weight: 700;
        border: 1px solid #dbe4f0;
    }

    .pdv-atendimento-pills {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 0.65rem;
    }
    .pdv-atend-pill {
        border: 1.5px solid #dbe4f0;
        background: #ffffff;
        color: #334155;
        border-radius: 12px;
        padding: 0.7rem 0.9rem;
        font-weight: 700;
        font-size: 0.88rem;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 0.5rem;
        cursor: pointer;
        transition: all 0.15s ease;
    }
    .pdv-atend-pill:hover {
        border-color: #2563eb;
        color: #2563eb;
    }
    .pdv-atend-pill.active {
        background: #eff6ff;
        border-color: #2563eb;
        color: #1d4ed8;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
    }

    /* Toast discreto do PDV */
    .pdv-toast {
        position: fixed;
        top: 20px;
        right: 20px;
        z-index: 10000;
        background: rgba(15, 23, 42, 0.94);
        color: #ffffff;
        backdrop-filter: blur(8px);
        border-radius: 12px;
        box-shadow: 0 12px 28px rgba(15, 23, 42, 0.25);
        padding: 10px 14px;
        min-width: 240px;
        max-width: calc(100vw - 32px);
        transform: translateX(120%);
        transition: all 0.35s cubic-bezier(0.22, 1, 0.36, 1);
        border-left: 4px solid #10b981;
    }
    .pdv-toast.show { transform: translateX(0); }
    .pdv-toast.hide { transform: translateX(120%); opacity: 0; }
    .pdv-toast-content { display: flex; align-items: center; gap: 10px; }
    .pdv-toast-icon {
        width: 28px;
        height: 28px;
        border-radius: 8px;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #ffffff;
        font-size: 0.85rem;
        flex-shrink: 0;
    }
    .pdv-toast-message {
        font-weight: 600;
        color: #f8fafc;
        font-size: 0.84rem;
    }

    @media (max-width: 991.98px) {
        .pdv-exec .pdv-catalog-scroll {
            max-height: 46vh;
            min-height: 220px;
        }
        .pdv-exec .pdv-cart-scroll {
            max-height: 320px;
            min-height: 120px;
        }
        .pdv-exec .pdv-search-input,
        .pdv-exec .form-control,
        .pdv-exec .form-select {
            font-size: 16px !important;
        }
        .pdv-exec .pdv-total-value {
            font-size: 1.65rem;
        }
    }
</style>

<div class="exec-dashboard pdv-exec">
    <!-- Cabeçalho Executivo -->
    <div class="exec-header">
        <div>
            <h1 class="exec-header-title">
                <i class="fas fa-cash-register text-primary me-2"></i>Ponto de Venda (PDV)
            </h1>
            <p class="exec-header-subtitle">
                <?= isset($dadosEmpresa['nome']) ? htmlspecialchars((string)$dadosEmpresa['nome']) : 'Minha Empresa' ?> &bull; Terminal de Vendas #01
            </p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="exec-period-pill">
                <i class="far fa-user"></i>
                <span><?= htmlspecialchars((string)($_SESSION['username'] ?? 'Operador')) ?></span>
                <span class="exec-period-dot"></span>
                <i class="far fa-calendar-alt"></i>
                <span><?= date('d/m/Y') ?></span>
            </span>
        </div>
    </div>

    <?php if (isset($mensagem_erro)): ?>
        <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mb-3" role="alert">
            <i class="fas fa-exclamation-circle me-2"></i><?= htmlspecialchars((string)$mensagem_erro) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
        </div>
    <?php endif; ?>

    <div class="row g-3 g-lg-4 align-items-stretch">
        <!-- Catálogo de Produtos (Esquerda) -->
        <div class="col-12 col-lg-7">
            <div class="card chart-card h-100">
                <div class="card-header py-3 px-3 px-md-4 d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <h5 class="card-title mb-0">
                        <i class="fas fa-boxes text-primary me-2"></i>Produtos Disponíveis
                    </h5>
                    <span class="kpi-pill kpi-pill--info" id="pdv-produtos-count">
                        <?= number_format($totalProdutosCatalogo, 0, ',', '.') ?> itens
                    </span>
                </div>
                <div class="card-body p-3">
                    <div class="pdv-search-wrap mb-3">
                        <i class="fas fa-search pdv-search-icon"></i>
                        <input type="text"
                               id="product-search"
                               class="form-control pdv-search-input"
                               placeholder="Buscar produto por nome ou ID... (Enter para adicionar)"
                               autocomplete="off">
                        <span class="pdv-search-kbd d-none d-sm-inline">F1</span>
                    </div>

                    <div class="pdv-catalog-scroll">
                        <table class="table table-hover align-middle pdv-table mb-0" id="product-table">
                            <thead>
                                <tr>
                                    <th class="d-none d-sm-table-cell" style="width: 72px;">ID</th>
                                    <th>Produto</th>
                                    <th class="text-center" style="width: 95px;">Estoque</th>
                                    <th class="text-end" style="width: 115px;">Preço</th>
                                    <th class="text-center" style="width: 64px;">Add</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($produtosLista as $produto):
                                    $qtdEstoque = (int)($produto['quantidade'] ?? 0);
                                    $qtdCritico = (int)($produto['quantidade_critico'] ?? 5);
                                    if ($qtdEstoque <= 0) {
                                        $stockClass = 'kpi-pill--danger';
                                    } elseif ($qtdEstoque <= $qtdCritico) {
                                        $stockClass = 'kpi-pill--warning';
                                    } else {
                                        $stockClass = 'kpi-pill--success';
                                    }
                                ?>
                                <tr>
                                    <td class="text-muted small fw-semibold d-none d-sm-table-cell">#<?= (int)$produto['id'] ?></td>
                                    <td>
                                        <div class="fw-bold text-dark product-name"><?= htmlspecialchars((string)$produto['nome']) ?></div>
                                        <small class="text-muted d-sm-none">#<?= (int)$produto['id'] ?></small>
                                    </td>
                                    <td class="text-center">
                                        <span class="kpi-pill <?= $stockClass ?>">
                                            <?= $qtdEstoque ?> un
                                        </span>
                                    </td>
                                    <td class="text-end fw-bold text-primary" style="font-variant-numeric: tabular-nums;">
                                        R$ <?= number_format((float)$produto['preco_venda'], 2, ',', '.') ?>
                                    </td>
                                    <td class="text-center">
                                        <button type="button"
                                                class="btn btn-primary pdv-add-btn add-to-cart shadow-sm"
                                                title="Adicionar ao carrinho"
                                                data-id="<?= (int)$produto['id'] ?>"
                                                data-nome="<?= htmlspecialchars((string)$produto['nome']) ?>"
                                                data-preco="<?= htmlspecialchars((string)$produto['preco_venda']) ?>">
                                            <i class="fas fa-plus"></i>
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Carrinho de Venda (Direita) -->
        <div class="col-12 col-lg-5">
            <div class="card chart-card pdv-cart-card">
                <div class="card-header py-3 px-3 px-md-4 d-flex align-items-center justify-content-between gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <h5 class="card-title mb-0">
                            <i class="fas fa-shopping-basket text-primary me-2"></i>Carrinho
                        </h5>
                        <span class="kpi-pill kpi-pill--info" id="cart-count-badge">0 itens</span>
                    </div>
                    <button type="button" class="btn btn-light btn-sm border text-danger fw-semibold" id="clear-cart">
                        <i class="fas fa-trash-alt me-1"></i>Limpar <span class="d-none d-sm-inline">(F2)</span>
                    </button>
                </div>

                <div class="card-body p-3 d-flex flex-column">
                    <div class="pdv-cart-scroll mb-3">
                        <div id="cart-empty-state" class="pdv-cart-empty">
                            <i class="fas fa-shopping-cart"></i>
                            <div class="fw-semibold text-secondary small">Carrinho vazio</div>
                            <small>Clique no botão <strong>+</strong> de um produto ou pressione <kbd>F1</kbd> para buscar.</small>
                        </div>
                        <table class="table table-sm align-middle mb-0">
                            <tbody id="cart-items"></tbody>
                        </table>
                    </div>

                    <div class="mt-auto">
                        <div class="pdv-summary-box mb-3 small">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="text-muted fw-semibold">Subtotal</span>
                                <span class="fw-bold text-dark" id="cart-total" style="font-variant-numeric: tabular-nums;">R$ 0,00</span>
                            </div>
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <label for="desconto" class="text-muted fw-semibold mb-0">Desconto (%)</label>
                                <div class="input-group input-group-sm" style="width: 96px;">
                                    <input type="number" id="desconto" class="form-control text-end fw-semibold" min="0" max="100" step="0.5" value="0">
                                    <span class="input-group-text bg-white">%</span>
                                </div>
                            </div>
                            <div class="d-flex justify-content-between align-items-center border-top pt-2">
                                <span class="text-muted fw-semibold">Valor do Desconto</span>
                                <span class="fw-bold text-danger" id="cart-desconto" style="font-variant-numeric: tabular-nums;">R$ 0,00</span>
                            </div>
                        </div>

                        <div class="pdv-total-hero">
                            <div class="position-relative" style="z-index: 1;">
                                <div class="d-flex justify-content-between align-items-baseline mb-2">
                                    <span class="pdv-total-label">Total a Pagar</span>
                                    <span class="pdv-total-value" id="cart-total-compra-com-desconto">R$ 0,00</span>
                                </div>
                                <button type="button" class="btn pdv-pay-btn w-100 mt-2" id="btn-finalizar-venda" disabled>
                                    <i class="fas fa-check-circle me-2"></i>RECEBER VENDA (F9)
                                </button>
                            </div>
                        </div>

                        <div class="mt-3 text-center d-none d-md-flex justify-content-center gap-3 small text-muted">
                            <span><span class="shortcut-badge me-1">F1</span>Buscar</span>
                            <span><span class="shortcut-badge me-1">F2</span>Limpar</span>
                            <span><span class="shortcut-badge me-1">F9</span>Receber</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal de Finalização de Venda -->
<div class="modal fade" id="finalizarVenda" tabindex="-1" role="dialog" aria-labelledby="finalizarVendaLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-fullscreen-sm-down" role="document">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 18px; overflow: hidden;">
            <div class="modal-header border-0 text-white py-3 px-4" style="background: linear-gradient(135deg, #0f172a 0%, #1e3a5f 65%, #1d4ed8 100%);">
                <div class="d-flex align-items-center gap-3">
                    <div class="rounded-3 d-inline-flex align-items-center justify-content-center" style="width: 44px; height: 44px; background: rgba(255,255,255,0.16);">
                        <i class="fas fa-cash-register fa-lg text-white"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold mb-0 text-white" id="finalizarVendaLabel">Recebimento da Venda</h5>
                        <small class="text-white-50">Informe o tipo de atendimento e as formas de pagamento</small>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white shadow-none" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>

            <div class="modal-body p-3 p-md-4 bg-light">
                <!-- Resumo de Valores -->
                <div class="row g-3 mb-3">
                    <div class="col-6">
                        <div class="card kpi-card kpi-card--accent-blue">
                            <div class="card-body py-3">
                                <span class="kpi-label">Total da Venda</span>
                                <div class="kpi-value mb-0 mt-1">R$ <span id="total-compra">0,00</span></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="card kpi-card kpi-card--accent-green">
                            <div class="card-body py-3">
                                <span class="kpi-label">Valor Restante</span>
                                <div class="kpi-value mb-0 mt-1 text-danger">R$ <span id="remaining-amount">0,00</span></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Barra de Progresso -->
                <div class="progress mb-3" style="height: 8px; border-radius: 999px; background: #e2e8f0;">
                    <div id="payment-progress" class="progress-bar bg-success progress-bar-striped progress-bar-animated" role="progressbar" style="width: 0%"></div>
                </div>

                <form id="paymentForm" class="bg-white p-3 p-md-4 rounded-4 border shadow-sm">
                    <!-- Tipo de Atendimento (botões rápidos + select sincronizado) -->
                    <div class="mb-4">
                        <label for="tipo_atendimento" class="form-label small text-secondary fw-bold mb-2">
                            <i class="fas fa-handshake text-primary me-1"></i>Tipo de Atendimento <span class="text-danger">*</span>
                        </label>
                        <div class="pdv-atendimento-pills mb-2">
                            <button type="button" class="pdv-atend-pill" data-atendimento="presencial">
                                <i class="fas fa-store"></i>Presencial
                            </button>
                            <button type="button" class="pdv-atend-pill" data-atendimento="online">
                                <i class="fas fa-globe"></i>Online
                            </button>
                        </div>
                        <select class="form-select d-none" id="tipo_atendimento" name="tipo_atendimento" required>
                            <option value="">Selecione...</option>
                            <option value="presencial">Presencial</option>
                            <option value="online">Online</option>
                        </select>
                    </div>

                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <h6 class="fw-bold text-dark mb-0">
                            <i class="fas fa-credit-card text-primary me-2"></i>Formas de Pagamento
                        </h6>
                    </div>

                    <div id="paymentMethodsContainer">
                        <div class="payment-method-row mb-3 p-3 bg-light rounded-3 border">
                            <div class="row g-2 align-items-end">
                                <div class="col-12 col-md-6">
                                    <label class="form-label small text-muted fw-bold mb-1">Tipo de Pagamento</label>
                                    <select class="form-select payment-method" name="payment_methods[]" required>
                                        <option value="">Selecione...</option>
                                        <?php
                                            if (!empty($formasPagamento)) {
                                                foreach ($formasPagamento as $conta) {
                                                    echo "<option value='" . htmlspecialchars((string)$conta['id']) . "'>" . htmlspecialchars((string)$conta['nome']) . "</option>";
                                                }
                                            }
                                        ?>
                                    </select>
                                </div>
                                <div class="col-9 col-md-4">
                                    <label class="form-label small text-muted fw-bold mb-1">Valor (R$)</label>
                                    <input type="number" class="form-control payment-amount fw-bold" name="payment_amounts[]" step="0.01" min="0" required placeholder="0.00">
                                </div>
                                <div class="col-3 col-md-2 text-center">
                                    <button type="button" class="btn btn-outline-danger remove-payment w-100" style="display: none;" title="Remover forma">
                                        <i class="fas fa-trash-alt"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="d-grid mb-3">
                        <button type="button" id="addPaymentMethod" class="btn btn-outline-primary btn-sm fw-semibold py-2" style="border-style: dashed;">
                            <i class="fas fa-plus-circle me-1"></i>Adicionar outra forma de pagamento (Divisão)
                        </button>
                    </div>

                    <div class="row g-2 pt-3 border-top">
                        <div class="col-12 col-sm-5">
                            <button type="button" class="btn btn-light border w-100 py-2 fw-bold text-secondary" data-bs-dismiss="modal">
                                Cancelar
                            </button>
                        </div>
                        <div class="col-12 col-sm-7">
                            <button type="submit" class="btn btn-success w-100 py-2 fw-bold shadow-sm" id="btn-submit-venda">
                                <i class="fas fa-check-circle me-2"></i>FINALIZAR VENDA
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script src="assets/js/pdv.js?v=2"></script>
