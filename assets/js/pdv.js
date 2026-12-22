// Variáveis globais
let cart = [];

function formatarMoedaBR(valor) {
    const num = Number(valor || 0);
    return num.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function alertarPdv(opts) {
    if (typeof window.atendeAlert === 'function') {
        return window.atendeAlert(opts);
    }
    return swal({
        title: opts.title || 'Atenção',
        text: opts.message || '',
        icon: opts.type === 'danger' ? 'error' : (opts.type || 'info'),
        button: opts.confirmText || 'Entendi'
    });
}

function confirmarPdv(opts) {
    if (typeof window.atendeConfirm === 'function') {
        return window.atendeConfirm(opts);
    }
    return swal({
        title: opts.title || 'Confirmar',
        text: opts.message || '',
        icon: opts.type === 'danger' ? 'warning' : (opts.type || 'warning'),
        buttons: {
            cancel: { text: opts.cancelText || 'Cancelar', value: false, visible: true, className: 'btn btn-secondary' },
            confirm: { text: opts.confirmText || 'Confirmar', value: true, visible: true, className: 'btn btn-danger' }
        }
    });
}

// Função para calcular desconto
function calcularDesconto() {
    const descontoInput = document.getElementById('desconto');
    let desconto = parseFloat(descontoInput?.value) || 0;
    if (desconto < 0) desconto = 0;
    if (desconto > 100) desconto = 100;

    const cartTotalEl = document.getElementById('cart-total');
    if (!cartTotalEl) return;

    const totalBruto = parseFloat(
        cartTotalEl.textContent.replace(/[^\d,]/g, '').replace(',', '.')
    ) || 0;

    const descontoValor = totalBruto * (desconto / 100);
    const totalComDesconto = totalBruto - descontoValor;

    const descontoEl = document.getElementById('cart-desconto');
    const totalDescontoEl = document.getElementById('cart-total-compra-com-desconto');

    if (descontoEl) {
        descontoEl.textContent = 'R$ ' + formatarMoedaBR(descontoValor);
    }
    if (totalDescontoEl) {
        totalDescontoEl.textContent = 'R$ ' + formatarMoedaBR(totalComDesconto);
    }
}

// Mostrar notificação toast elegante
function showToast(message, type = 'success') {
    const existingToasts = document.querySelectorAll('.pdv-toast');
    if (existingToasts.length >= 3) existingToasts[0].remove();

    const toast = document.createElement('div');
    toast.className = 'pdv-toast show';

    const icon = type === 'success' ? 'fa-check' : (type === 'danger' ? 'fa-exclamation-triangle' : 'fa-info-circle');
    const color = type === 'success' ? '#10b981' : (type === 'danger' ? '#ef4444' : '#f59e0b');
    toast.style.borderLeftColor = color;

    toast.innerHTML = `
        <div class="pdv-toast-content">
            <div class="pdv-toast-icon" style="background: ${color}">
                <i class="fas ${icon}"></i>
            </div>
            <div class="pdv-toast-message"></div>
        </div>
    `;
    toast.querySelector('.pdv-toast-message').textContent = message;
    document.body.appendChild(toast);

    setTimeout(() => {
        toast.classList.add('hide');
        setTimeout(() => toast.remove(), 400);
    }, 2400);
}

// Atualizar carrinho na tela
function updateCart() {
    const cartItems = document.getElementById('cart-items');
    const cartTotal = document.getElementById('cart-total');
    const emptyState = document.getElementById('cart-empty-state');
    const countBadge = document.getElementById('cart-count-badge');

    if (!cartItems || !cartTotal) return;

    let total = 0;
    let qtdTotal = 0;
    cartItems.innerHTML = '';

    if (emptyState) {
        emptyState.style.display = cart.length === 0 ? 'block' : 'none';
    }

    cart.forEach(item => {
        qtdTotal += item.qtd;
        total += item.qtd * item.preco;

        const row = document.createElement('tr');
        const tdNome = document.createElement('td');
        tdNome.innerHTML = `<div class="fw-bold text-dark small"></div><div class="text-muted" style="font-size:0.75rem;">R$ ${formatarMoedaBR(item.preco)} un</div>`;
        tdNome.querySelector('.fw-bold').textContent = item.nome;

        const tdQtd = document.createElement('td');
        tdQtd.className = 'text-center';
        tdQtd.innerHTML = `
            <div class="pdv-qty-box">
                <button type="button" class="update-qty" data-id="${item.id}" data-action="decrease" aria-label="Diminuir">&minus;</button>
                <span>${item.qtd}</span>
                <button type="button" class="update-qty" data-id="${item.id}" data-action="increase" aria-label="Aumentar">+</button>
            </div>
        `;

        const tdSub = document.createElement('td');
        tdSub.className = 'text-end fw-bold text-dark small';
        tdSub.style.fontVariantNumeric = 'tabular-nums';
        tdSub.textContent = 'R$ ' + formatarMoedaBR(item.qtd * item.preco);

        const tdRem = document.createElement('td');
        tdRem.className = 'text-end';
        tdRem.style.width = '32px';
        tdRem.innerHTML = `<button type="button" class="btn btn-link btn-sm text-danger p-1 remove-from-cart" data-id="${item.id}" title="Remover"><i class="fas fa-times"></i></button>`;

        row.appendChild(tdNome);
        row.appendChild(tdQtd);
        row.appendChild(tdSub);
        row.appendChild(tdRem);
        cartItems.appendChild(row);
    });

    const formattedTotal = formatarMoedaBR(total);
    cartTotal.textContent = 'R$ ' + formattedTotal;

    if (countBadge) {
        countBadge.textContent = qtdTotal === 1 ? '1 item' : `${qtdTotal} itens`;
    }

    const totalComprEl = document.getElementById('total-compra');
    if (totalComprEl) {
        totalComprEl.textContent = formattedTotal;
    }

    const finalizarBtn = document.getElementById('btn-finalizar-venda');
    if (finalizarBtn && finalizarBtn.disabled !== undefined) {
        finalizarBtn.disabled = cart.length === 0;
    }

    try {
        calcularDesconto();
    } catch (e) {
        console.warn('Erro ao calcular desconto:', e);
    }
}

// Adicionar produto ao carrinho
function addToCart(id, nome, preco) {
    const idStr = String(id);
    const existing = cart.find(item => item.id === idStr);

    if (existing) {
        existing.qtd++;
    } else {
        cart.push({ id: idStr, nome, preco: parseFloat(preco), qtd: 1 });
    }

    updateCart();
    showToast(`${nome} adicionado ao carrinho`);
}

document.addEventListener('DOMContentLoaded', function() {
    const cartItems = document.getElementById('cart-items');
    const clearCartBtn = document.getElementById('clear-cart');
    const paymentForm = document.getElementById('paymentForm');
    const descontoInput = document.getElementById('desconto');
    const productSearch = document.getElementById('product-search');
    const produtosCountEl = document.getElementById('pdv-produtos-count');

    window.onhelp = function() {
        return false;
    };

    // Atalhos de teclado globais
    window.addEventListener('keydown', function(e) {
        if (e.key === 'F1' || e.keyCode === 112) {
            e.preventDefault();
            e.stopPropagation();
            const input = document.getElementById('product-search');
            if (input) {
                input.focus();
                input.select();
            }
            return false;
        }
        if (e.key === 'F2' || e.keyCode === 113) {
            e.preventDefault();
            document.getElementById('clear-cart')?.click();
        }
        if (e.key === 'F9' || e.keyCode === 120) {
            e.preventDefault();
            document.getElementById('btn-finalizar-venda')?.click();
        }
    });

    // Auto-focus no campo de busca apenas em telas desktop (evita abrir teclado no celular)
    if (window.innerWidth >= 992) {
        setTimeout(() => {
            if (productSearch) {
                productSearch.focus();
                productSearch.select();
            }
        }, 350);
    }

    if (descontoInput) {
        descontoInput.addEventListener('input', calcularDesconto);
        descontoInput.addEventListener('change', calcularDesconto);
    }

    document.querySelectorAll('.add-to-cart').forEach(button => {
        button.addEventListener('click', function() {
            addToCart(
                this.getAttribute('data-id'),
                this.getAttribute('data-nome'),
                this.getAttribute('data-preco')
            );
        });
    });

    if (cartItems) {
        cartItems.addEventListener('click', function(event) {
            const target = event.target.closest('[data-id]');
            if (!target) return;

            const id = String(target.getAttribute('data-id'));
            const item = cart.find(item => item.id === id);
            if (!item) return;

            if (target.classList.contains('update-qty')) {
                const action = target.getAttribute('data-action');
                if (action === 'increase') {
                    item.qtd++;
                } else if (action === 'decrease' && item.qtd > 1) {
                    item.qtd--;
                }
                updateCart();
            } else if (target.classList.contains('remove-from-cart')) {
                cart = cart.filter(item => item.id !== id);
                updateCart();
                showToast('Item removido do carrinho', 'info');
            }
        });
    }

    if (clearCartBtn) {
        clearCartBtn.addEventListener('click', async function() {
            if (cart.length === 0) return;

            const ok = await confirmarPdv({
                type: 'danger',
                icon: 'fa-trash-alt',
                title: 'Limpar carrinho?',
                message: 'Todos os itens adicionados serão removidos da venda atual.',
                confirmText: 'Sim, limpar',
                cancelText: 'Cancelar'
            });
            if (ok) {
                cart = [];
                if (descontoInput) descontoInput.value = '0';
                updateCart();
                showToast('Carrinho limpo com sucesso', 'info');
            }
        });
    }

    // Busca em tempo real de produtos
    if (productSearch) {
        productSearch.addEventListener('input', function() {
            const filter = this.value.trim().toLowerCase();
            let visiveis = 0;
            document.querySelectorAll('#product-table tbody tr').forEach(row => {
                const productName = row.querySelector('.product-name')?.textContent.toLowerCase() || '';
                const productId = row.querySelector('td:first-child')?.textContent.toLowerCase() || '';
                const show = (productName.includes(filter) || productId.includes(filter));
                row.style.display = show ? '' : 'none';
                if (show) visiveis++;
            });
            if (produtosCountEl) {
                produtosCountEl.textContent = visiveis === 1 ? '1 item' : `${visiveis} itens`;
            }
        });

        productSearch.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                const visibleRows = document.querySelectorAll('#product-table tbody tr:not([style*="display: none"])');
                if (visibleRows.length > 0) {
                    const firstBtn = visibleRows[0].querySelector('.add-to-cart');
                    if (firstBtn) firstBtn.click();
                    this.value = '';
                    this.dispatchEvent(new Event('input'));
                }
            }
        });
    }

    // Botões rápidos de Tipo de Atendimento sincronizados com o <select>
    const tipoAtendSelect = document.getElementById('tipo_atendimento');
    const atendPills = document.querySelectorAll('.pdv-atend-pill');

    function sincronizarPillsAtendimento(valor) {
        atendPills.forEach(btn => {
            btn.classList.toggle('active', btn.getAttribute('data-atendimento') === valor);
        });
    }

    atendPills.forEach(btn => {
        btn.addEventListener('click', function() {
            const val = this.getAttribute('data-atendimento') || '';
            if (tipoAtendSelect) {
                tipoAtendSelect.value = val;
                tipoAtendSelect.dispatchEvent(new Event('change'));
            }
            sincronizarPillsAtendimento(val);
        });
    });

    // Abrir modal de pagamento
    const btnFinalizarVenda = document.getElementById('btn-finalizar-venda');
    if (btnFinalizarVenda) {
        btnFinalizarVenda.addEventListener('click', function() {
            if (cart.length === 0) {
                alertarPdv({
                    type: 'warning',
                    title: 'Carrinho vazio',
                    message: 'Adicione produtos ao carrinho antes de finalizar a venda.'
                });
                return;
            }
            const modalEl = document.getElementById('finalizarVenda');
            if (window.bootstrap && bootstrap.Modal) {
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            } else if (window.$) {
                $('#finalizarVenda').modal('show');
            }
        });
    }

    // Adicionar forma de pagamento (divisão)
    const addPaymentMethodBtn = document.getElementById('addPaymentMethod');
    if (addPaymentMethodBtn) {
        addPaymentMethodBtn.addEventListener('click', function() {
            const container = document.getElementById('paymentMethodsContainer');
            const newRow = document.createElement('div');
            newRow.className = 'payment-method-row mb-3 p-3 bg-light rounded-3 border';

            const selectHtml = document.querySelector('.payment-method')?.innerHTML || '<option value="">Selecione...</option>';
            newRow.innerHTML = `
                <div class="row g-2 align-items-end">
                    <div class="col-12 col-md-6">
                        <label class="form-label small text-muted fw-bold mb-1">Tipo de Pagamento</label>
                        <select class="form-select payment-method" name="payment_methods[]" required>
                            ${selectHtml}
                        </select>
                    </div>
                    <div class="col-9 col-md-4">
                        <label class="form-label small text-muted fw-bold mb-1">Valor (R$)</label>
                        <input type="number" class="form-control payment-amount fw-bold" name="payment_amounts[]" step="0.01" min="0" required placeholder="0.00">
                    </div>
                    <div class="col-3 col-md-2 text-center">
                        <button type="button" class="btn btn-outline-danger remove-payment w-100" title="Remover forma">
                            <i class="fas fa-trash-alt"></i>
                        </button>
                    </div>
                </div>
            `;
            container.appendChild(newRow);

            const totalDescontoEl = document.getElementById('cart-total-compra-com-desconto');
            if (totalDescontoEl) {
                const totalComDesconto = parseFloat(totalDescontoEl.textContent.replace(/[^\d,]/g, '').replace(',', '.')) || 0;
                let paid = 0;
                document.querySelectorAll('.payment-amount').forEach((input, idx, arr) => {
                    if (idx < arr.length - 1) paid += parseFloat(input.value) || 0;
                });
                const remaining = Math.max(totalComDesconto - paid, 0);
                newRow.querySelector('.payment-amount').value = remaining.toFixed(2);
            }

            updateRemainingAmount();
        });
    }

    document.addEventListener('click', function(e) {
        if (e.target.closest('.remove-payment')) {
            e.target.closest('.payment-method-row').remove();
            updateRemainingAmount();
        }
    });

    function updateRemainingAmount() {
        const totalDescontoEl = document.getElementById('cart-total-compra-com-desconto');
        if (!totalDescontoEl) return;

        const totalComDesconto = parseFloat(
            totalDescontoEl.textContent.replace(/[^\d,]/g, '').replace(',', '.')
        ) || 0;

        let paid = 0;
        document.querySelectorAll('.payment-amount').forEach(input => {
            paid += parseFloat(input.value) || 0;
        });

        const remaining = totalComDesconto - paid;
        const remainingElement = document.getElementById('remaining-amount');
        const progressBar = document.getElementById('payment-progress');

        if (remainingElement) {
            remainingElement.textContent = formatarMoedaBR(remaining);
            const parent = remainingElement.parentElement;
            if (parent) {
                parent.classList.toggle('text-danger', remaining > 0.001);
                parent.classList.toggle('text-success', remaining <= 0.001);
            }
        }

        if (progressBar) {
            const percent = totalComDesconto > 0 ? Math.min((paid / totalComDesconto) * 100, 100) : 0;
            progressBar.style.width = percent + '%';
        }

        const btnSubmit = document.getElementById('btn-submit-venda');
        if (btnSubmit) {
            let allMethodsSelected = true;
            document.querySelectorAll('.payment-method').forEach(select => {
                if (!select.value) allMethodsSelected = false;
            });
            btnSubmit.disabled = !(Math.abs(remaining) <= 0.001 && allMethodsSelected);
        }
    }

    // Atualizar valores ao abrir o modal
    const modalEl = document.getElementById('finalizarVenda');
    if (modalEl) {
        modalEl.addEventListener('show.bs.modal', function() {
            if (tipoAtendSelect) tipoAtendSelect.value = '';
            sincronizarPillsAtendimento('');

            // Mantém apenas a primeira linha de pagamento ao reabrir
            const rows = modalEl.querySelectorAll('.payment-method-row');
            rows.forEach((row, idx) => {
                if (idx > 0) row.remove();
            });

            const totalComDescontoEl = document.getElementById('cart-total-compra-com-desconto');
            if (totalComDescontoEl) {
                const totalVal = parseFloat(totalComDescontoEl.textContent.replace(/[^\d,]/g, '').replace(',', '.')) || 0;
                const totalCompraEl = document.getElementById('total-compra');
                if (totalCompraEl) totalCompraEl.textContent = formatarMoedaBR(totalVal);

                const firstAmountInput = document.querySelector('.payment-amount');
                if (firstAmountInput) {
                    firstAmountInput.value = totalVal.toFixed(2);
                }
            }
            updateRemainingAmount();
        });
    }

    document.addEventListener('input', function(e) {
        if (e.target.classList.contains('payment-amount') || e.target.classList.contains('payment-method')) {
            updateRemainingAmount();
        }
    });

    document.addEventListener('change', function(e) {
        if (e.target.classList.contains('payment-method')) {
            updateRemainingAmount();
        }
    });

    if (paymentForm) {
        paymentForm.addEventListener('submit', async function(event) {
            event.preventDefault();

            const btnSubmit = document.getElementById('btn-submit-venda');
            if (btnSubmit && btnSubmit.dataset.submitting === 'true') {
                return;
            }

            if (tipoAtendSelect && !tipoAtendSelect.value) {
                await alertarPdv({
                    type: 'warning',
                    title: 'Tipo de Atendimento',
                    message: 'Selecione se o atendimento foi Presencial ou Online antes de finalizar.'
                });
                if (btnSubmit) btnSubmit.dataset.submitting = 'false';
                return;
            }

            if (cart.length === 0) {
                await alertarPdv({
                    type: 'warning',
                    title: 'Carrinho vazio',
                    message: 'Adicione produtos antes de finalizar a venda.'
                });
                if (btnSubmit) btnSubmit.dataset.submitting = 'false';
                return;
            }

            const desconto = parseFloat(document.getElementById('desconto')?.value) || 0;
            const total = cart.reduce((sum, item) => sum + item.qtd * item.preco, 0);
            const totalComDesconto = parseFloat((total * (1 - desconto / 100)).toFixed(2));

            let paid = 0;
            const paymentMethods = [];
            const paymentAmounts = [];
            let selectionError = false;

            document.querySelectorAll('.payment-method').forEach((select) => {
                if (!select.value) {
                    selectionError = true;
                }
                paymentMethods.push(select.value);
            });

            if (selectionError) {
                await alertarPdv({
                    type: 'warning',
                    title: 'Forma de Pagamento',
                    message: 'Selecione a forma de pagamento para todos os valores inseridos.'
                });
                if (btnSubmit) btnSubmit.dataset.submitting = 'false';
                return;
            }

            document.querySelectorAll('.payment-amount').forEach((input) => {
                const value = parseFloat(input.value) || 0;
                paymentAmounts.push(value);
                paid += value;
            });

            if (Math.abs(paid - totalComDesconto) > 0.001) {
                await alertarPdv({
                    type: 'danger',
                    title: 'Divergência de Valores',
                    message: `O valor pago (R$ ${formatarMoedaBR(paid)}) é diferente do total da venda (R$ ${formatarMoedaBR(totalComDesconto)}).`
                });
                if (btnSubmit) btnSubmit.dataset.submitting = 'false';
                return;
            }

            const tipoAtendimentoValue = tipoAtendSelect ? tipoAtendSelect.value : '';
            if (!['presencial', 'online'].includes(tipoAtendimentoValue)) {
                await alertarPdv({
                    type: 'warning',
                    title: 'Tipo de Atendimento',
                    message: 'Selecione Presencial ou Online.'
                });
                if (btnSubmit) btnSubmit.dataset.submitting = 'false';
                return;
            }

            if (btnSubmit) {
                btnSubmit.dataset.submitting = 'true';
                btnSubmit.disabled = true;
            }

            const overlay = document.createElement('div');
            overlay.id = 'pdv-lock-overlay';
            overlay.style.cssText = 'position:fixed;inset:0;background:rgba(15,23,42,0.58);z-index:99999;display:flex;flex-direction:column;align-items:center;justify-content:center;color:white;backdrop-filter:blur(5px);';
            overlay.innerHTML = `
                <div class="spinner-border text-light mb-3" style="width: 3rem; height: 3rem;" role="status"></div>
                <h5 class="fw-bold mb-1">Processando venda...</h5>
                <p class="small opacity-75 mb-0">Aguarde um instante</p>
            `;
            document.body.appendChild(overlay);

            const dados = {
                total: total,
                desconto: desconto,
                paymentMethods: paymentMethods,
                paymentAmounts: paymentAmounts,
                pix_txid: null,
                tipo_atendimento: tipoAtendimentoValue,
                itens: cart.map(item => ({
                    id: item.id,
                    nome: item.nome,
                    qtd: item.qtd,
                    preco: item.preco
                }))
            };

            if (window.bootstrap && bootstrap.Modal) {
                bootstrap.Modal.getOrCreateInstance(modalEl).hide();
            } else if (window.$) {
                $('#finalizarVenda').modal('hide');
            }

            try {
                const response = await fetch('finalizar_compra.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(dados)
                });

                const data = await response.json();
                document.getElementById('pdv-lock-overlay')?.remove();

                if (data.status === 'success') {
                    await alertarPdv({
                        type: 'success',
                        title: 'Venda Finalizada!',
                        badge: 'Venda #' + data.venda_id,
                        message: 'O comprovante será aberto em seguida.',
                        confirmText: 'Concluir'
                    });
                    imprimirComprovante(data.venda_id);
                    window.location.href = 'index.php?page=InicioPVD';
                } else {
                    throw new Error(data.message || 'Erro ao finalizar a venda.');
                }
            } catch (error) {
                console.error('Erro:', error);
                document.getElementById('pdv-lock-overlay')?.remove();

                if (btnSubmit) {
                    btnSubmit.dataset.submitting = 'false';
                    updateRemainingAmount();
                }

                await alertarPdv({
                    type: 'danger',
                    title: 'Erro ao Finalizar',
                    message: error.message || 'Não foi possível concluir a venda.'
                });
            }
        });
    }

    updateCart();
});

function imprimirComprovante(vendaId) {
    if (!vendaId) {
        alertarPdv({
            type: 'danger',
            title: 'Erro de Impressão',
            message: 'Não foi possível gerar o comprovante (ID da venda ausente).'
        });
        return;
    }

    const url = `imprimirVenda.php?id=${encodeURIComponent(vendaId)}`;
    const janelaImpressao = window.open(url, '_blank', 'width=600,height=800');

    if (!janelaImpressao) {
        alertarPdv({
            type: 'warning',
            title: 'Pop-up Bloqueado',
            message: 'Permita pop-ups no navegador para abrir o comprovante automaticamente.'
        }).then(() => {
            window.location.href = url;
        });
    }
}
