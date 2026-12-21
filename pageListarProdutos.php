<?php
include("config.php");
include("funcoes.php");
require_once 'auth.php';
require_once 'catalogo_helper.php';
verificarSessao();

$filtro = trim((string)($_GET['filtro'] ?? ''));
$valor = trim((string)($_GET['valor'] ?? ''));
$limite = 10;
$totalProdutos = contarProdutos($filtro, $valor);
$totalPaginas = max(1, (int)ceil($totalProdutos / $limite));
$pagina = max(1, min($totalPaginas, (int)($_GET['pagina'] ?? 1)));
$offset = ($pagina - 1) * $limite;

// Buscar produtos com paginação
$produtos = buscarProdutos($filtro, $valor, $limite, $offset);
$registroInicio = $totalProdutos > 0 ? ($offset + 1) : 0;
$registroFim = min($offset + $limite, $totalProdutos);

$urlBaseCatalogo = obterUrlBaseCatalogo();
$linkCatalogoGeral = $urlBaseCatalogo . '/catalogo.php';
$contagemModelos = [];
$resumoProdutos = [
    'total_skus' => 0,
    'total_unidades' => 0,
    'capital_estoque' => 0.0,
    'criticos' => 0,
    'modelos_disponiveis' => 0,
    'produtos_com_modelos' => 0
];

try {
    garantirTabelaProdutoModelos($pdo);

    if (!empty($produtos)) {
        $contagemModelos = contarModelosPorProdutos($pdo, array_column($produtos, 'id'));
    }

    $stmtRes = $pdo->query("
        SELECT
            COUNT(*) AS total_skus,
            COALESCE(SUM(quantidade), 0) AS total_unidades,
            COALESCE(SUM(COALESCE(preco_custo, 0) * COALESCE(quantidade, 0)), 0) AS capital_estoque,
            COALESCE(SUM(CASE WHEN quantidade <= quantidade_critico THEN 1 ELSE 0 END), 0) AS criticos
        FROM produtos
    ");
    if ($stmtRes && ($rowRes = $stmtRes->fetch(PDO::FETCH_ASSOC))) {
        $resumoProdutos['total_skus'] = (int)$rowRes['total_skus'];
        $resumoProdutos['total_unidades'] = (int)$rowRes['total_unidades'];
        $resumoProdutos['capital_estoque'] = (float)$rowRes['capital_estoque'];
        $resumoProdutos['criticos'] = (int)$rowRes['criticos'];
    }

    $stmtModRes = $pdo->query("
        SELECT
            COUNT(*) AS modelos_disponiveis,
            COUNT(DISTINCT produto_id) AS produtos_com_modelos
        FROM produto_modelos
        WHERE disponivel = TRUE
    ");
    if ($stmtModRes && ($rowMod = $stmtModRes->fetch(PDO::FETCH_ASSOC))) {
        $resumoProdutos['modelos_disponiveis'] = (int)$rowMod['modelos_disponiveis'];
        $resumoProdutos['produtos_com_modelos'] = (int)$rowMod['produtos_com_modelos'];
    }
} catch (Throwable $e) {
    // Segue sem interromper a listagem
}
?>

<div class="exec-dashboard prod-page">
    <!-- Cabeçalho Executivo -->
    <div class="exec-header">
        <div>
            <h2 class="exec-header-title">Catálogo de Produtos</h2>
            <p class="exec-header-subtitle">Gerencie estoque, preços e fotos dos modelos disponíveis para o WhatsApp</p>
        </div>
        <div class="prod-header-tools">
            <a href="<?= htmlspecialchars($linkCatalogoGeral) ?>" target="_blank" class="btn btn-outline-success btn-round btn-sm px-3 fw-semibold" title="Abrir catálogo público completo">
                <i class="fas fa-external-link-alt me-1"></i> <span>Ver Catálogo</span>
            </a>
            <button type="button" class="btn btn-success btn-round btn-sm px-3 fw-semibold btn-copiar-link-catalogo" data-link="<?= htmlspecialchars($linkCatalogoGeral) ?>" title="Copiar link do catálogo completo para enviar no WhatsApp">
                <i class="fab fa-whatsapp me-1"></i> <span>Link Catálogo</span>
            </button>
            <button type="button" class="btn btn-primary btn-round btn-sm px-3 fw-semibold prod-btn-novo" data-bs-toggle="modal" data-bs-target="#addRowModal">
                <i class="fa fa-plus me-1"></i> Novo Produto
            </button>
        </div>
    </div>

    <!-- KPIs de Estoque e Catálogo -->
    <div class="dash-section-label">Resumo do Estoque</div>
    <div class="row g-2 g-md-3 mb-2">
        <div class="col-6 col-xl-3">
            <div class="card kpi-card kpi-card--hero">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Capital Estoque</span>
                        <span class="kpi-icon-badge"><i class="fas fa-vault"></i></span>
                    </div>
                    <div class="kpi-value">R$ <?= number_format($resumoProdutos['capital_estoque'], 2, ',', '.') ?></div>
                    <p class="kpi-meta">
                        <span><?= number_format($resumoProdutos['total_skus'], 0, ',', '.') ?> <?= $resumoProdutos['total_skus'] === 1 ? 'produto' : 'produtos' ?></span>
                    </p>
                </div>
            </div>
        </div>

        <div class="col-6 col-xl-3">
            <div class="card kpi-card kpi-card--accent-blue">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Unidades</span>
                        <span class="kpi-icon-badge kpi-icon--blue"><i class="fas fa-boxes"></i></span>
                    </div>
                    <div class="kpi-value"><?= number_format($resumoProdutos['total_unidades'], 0, ',', '.') ?> <small>un</small></div>
                    <p class="kpi-meta"><span>Em estoque físico</span></p>
                </div>
            </div>
        </div>

        <div class="col-6 col-xl-3">
            <div class="card kpi-card kpi-card--accent-green">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Catálogo WPP</span>
                        <span class="kpi-icon-badge kpi-icon--green"><i class="fas fa-images"></i></span>
                    </div>
                    <div class="kpi-value"><?= number_format($resumoProdutos['modelos_disponiveis'], 0, ',', '.') ?> <small>fotos</small></div>
                    <p class="kpi-meta">
                        <span>Em <?= $resumoProdutos['produtos_com_modelos'] ?> <?= $resumoProdutos['produtos_com_modelos'] === 1 ? 'produto' : 'produtos' ?></span>
                    </p>
                </div>
            </div>
        </div>

        <div class="col-6 col-xl-3">
            <div class="card kpi-card <?= $resumoProdutos['criticos'] > 0 ? 'kpi-card--accent-danger' : 'kpi-card--accent-green' ?>">
                <div class="card-body">
                    <div class="kpi-top">
                        <span class="kpi-label">Críticos</span>
                        <span class="kpi-icon-badge <?= $resumoProdutos['criticos'] > 0 ? 'kpi-icon--danger' : 'kpi-icon--green' ?>">
                            <i class="fas fa-exclamation-triangle"></i>
                        </span>
                    </div>
                    <div class="kpi-value <?= $resumoProdutos['criticos'] > 0 ? 'text-danger' : 'text-success' ?>">
                        <?= number_format($resumoProdutos['criticos'], 0, ',', '.') ?> <small>itens</small>
                    </div>
                    <p class="kpi-meta">
                        <?php if ($resumoProdutos['criticos'] > 0): ?>
                            <span class="kpi-pill kpi-pill--danger">Repor estoque</span>
                        <?php else: ?>
                            <span class="kpi-pill kpi-pill--success">Saudável</span>
                        <?php endif; ?>
                    </p>
                </div>
            </div>
        </div>
    </div>

    <!-- Lista de Produtos -->
    <div class="dash-section-label">Produtos Cadastrados</div>
    <div class="card chart-card">
        <div class="card-header">
            <div class="chart-title-group">
                <span class="chart-title-icon kpi-icon--blue"><i class="fas fa-tags"></i></span>
                <div>
                    <h5 class="chart-title-text">Listagem de Produtos</h5>
                    <p class="chart-subtitle-text">
                        <?= $totalProdutos ?> <?= $totalProdutos === 1 ? 'produto encontrado' : 'produtos encontrados' ?>
                    </p>
                </div>
            </div>
        </div>
        <div class="card-body p-0">
            <!-- Barra de Busca -->
            <div class="p-3 border-bottom" style="background: #f8fafc;">
                <form method="GET" action="index.php" class="row g-2 align-items-center">
                    <input type="hidden" name="page" value="ListarProdutos">
                    <input type="hidden" name="pagina" value="1">
                    <div class="col-12 col-md-6 col-lg-5">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white border-end-0 text-muted">
                                <i class="fas fa-search"></i>
                            </span>
                            <input type="search"
                                   name="valor"
                                   class="form-control border-start-0"
                                   placeholder="Buscar por nome, descrição ou ID..."
                                   value="<?= htmlspecialchars($valor) ?>">
                            <button type="submit" class="btn btn-primary px-3 fw-semibold">
                                Buscar
                            </button>
                        </div>
                    </div>
                    <?php if ($valor !== ''): ?>
                        <div class="col-12 col-md d-flex flex-wrap align-items-center justify-content-between justify-content-md-end gap-2">
                            <span class="small text-muted">
                                <?= $totalProdutos ?> <?= $totalProdutos === 1 ? 'resultado' : 'resultados' ?> para "<strong><?= htmlspecialchars($valor) ?></strong>"
                            </span>
                            <a href="index.php?page=ListarProdutos" class="btn btn-outline-secondary btn-round btn-sm px-3">
                                <i class="fas fa-times me-1"></i> Limpar
                            </a>
                        </div>
                    <?php endif; ?>
                </form>
            </div>

            <!-- Visualização Mobile (Cards otimizados para toque) -->
            <div class="d-md-none p-3 prod-mobile-list">
                <?php if ($produtos): ?>
                    <?php foreach ($produtos as $produto): ?>
                        <?php
                            $pid = (int)$produto['id'];
                            $infoMod = $contagemModelos[$pid] ?? ['total' => 0, 'disponiveis' => 0, 'capa' => null];
                            $qtd = (int)$produto['quantidade'];
                            $critico = (int)$produto['quantidade_critico'];
                            if ($qtd <= 0) {
                                $estoqueBadge = '<span class="kpi-pill kpi-pill--danger">Sem estoque</span>';
                            } elseif ($qtd <= $critico) {
                                $estoqueBadge = '<span class="kpi-pill kpi-pill--warning">Crítico (' . $qtd . ')</span>';
                            } else {
                                $estoqueBadge = '<span class="kpi-pill kpi-pill--success">' . $qtd . ' un</span>';
                            }
                        ?>
                        <div class="prod-mobile-card">
                            <div class="prod-mobile-top">
                                <button type="button"
                                        class="p-0 border-0 bg-transparent flex-shrink-0 open-modelos-modal"
                                        data-produto-thumb="<?= $pid ?>"
                                        data-id="<?= $pid ?>"
                                        data-nome="<?= htmlspecialchars($produto['nome']); ?>"
                                        title="Ver ou adicionar fotos dos modelos disponíveis">
                                    <?php if (!empty($infoMod['capa'])): ?>
                                        <img src="<?= htmlspecialchars($infoMod['capa']) ?>" class="prod-mobile-avatar" alt="<?= htmlspecialchars($produto['nome']); ?>">
                                    <?php else: ?>
                                        <div class="prod-mobile-avatar prod-mobile-avatar--empty">
                                            <i class="fas fa-images text-muted"></i>
                                        </div>
                                    <?php endif; ?>
                                </button>
                                <div class="prod-mobile-info">
                                    <div class="d-flex align-items-start justify-content-between gap-2">
                                        <div class="prod-mobile-name"><?= htmlspecialchars($produto['nome']); ?></div>
                                        <span class="prod-mobile-id">#<?= $pid ?></span>
                                    </div>
                                    <div class="d-flex flex-wrap align-items-center gap-1 mt-1">
                                        <?= $estoqueBadge ?>
                                        <span data-produto-badge="<?= $pid ?>">
                                            <?php if ($infoMod['total'] > 0): ?>
                                                <span class="kpi-pill <?= $infoMod['disponiveis'] > 0 ? 'kpi-pill--info' : '' ?>" style="<?= $infoMod['disponiveis'] > 0 ? '' : 'background:#f1f5f9;color:#64748b;' ?>">
                                                    <i class="fas fa-images"></i> <?= $infoMod['disponiveis'] ?> <?= $infoMod['disponiveis'] === 1 ? 'modelo' : 'modelos' ?>
                                                </span>
                                            <?php endif; ?>
                                        </span>
                                    </div>
                                    <?php if (!empty($produto['descricao'])): ?>
                                        <div class="prod-mobile-desc"><?= htmlspecialchars($produto['descricao']); ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="prod-mobile-prices">
                                <div class="prod-mobile-price-box">
                                    <span class="prod-mobile-price-label">Venda</span>
                                    <span class="prod-mobile-price-val text-primary">R$ <?= number_format((float)$produto['preco_venda'], 2, ',', '.'); ?></span>
                                </div>
                                <div class="prod-mobile-price-box">
                                    <span class="prod-mobile-price-label">Custo</span>
                                    <span class="prod-mobile-price-val">R$ <?= number_format((float)$produto['preco_custo'], 2, ',', '.'); ?></span>
                                </div>
                            </div>

                            <div class="prod-mobile-actions">
                                <div class="prod-mobile-actions-primary">
                                    <button type="button" class="btn btn-success btn-sm prod-mobile-btn-main open-modelos-modal"
                                        data-id="<?= $pid ?>"
                                        data-nome="<?= htmlspecialchars($produto['nome']); ?>">
                                        <i class="fas fa-images me-1"></i> Fotos / Modelos
                                    </button>
                                    <button type="button" class="btn btn-outline-success btn-sm prod-mobile-btn-share btn-copiar-link-produto"
                                        data-link="<?= htmlspecialchars($urlBaseCatalogo . '/catalogo.php?p=' . $pid) ?>"
                                        data-nome="<?= htmlspecialchars($produto['nome']); ?>"
                                        title="Copiar link para WhatsApp">
                                        <i class="fas fa-share-alt me-1"></i> Link
                                    </button>
                                </div>
                                <div class="prod-mobile-actions-secondary">
                                    <button type="button" class="btn btn-outline-primary btn-sm prod-mobile-btn-sec open-edit-modal"
                                        data-id="<?= $pid ?>"
                                        data-nome="<?= htmlspecialchars($produto['nome']); ?>"
                                        data-descricao="<?= htmlspecialchars((string)$produto['descricao']); ?>"
                                        data-preco_custo="<?= htmlspecialchars((string)$produto['preco_custo']); ?>"
                                        data-preco_venda="<?= htmlspecialchars((string)$produto['preco_venda']); ?>"
                                        data-quantidade="<?= (int)$produto['quantidade']; ?>"
                                        data-quantidade_critico="<?= (int)$produto['quantidade_critico']; ?>"
                                        data-bs-toggle="modal" data-bs-target="#editProductModal">
                                        <i class="fa fa-edit me-1"></i> Editar
                                    </button>
                                    <button type="button" class="btn btn-outline-warning btn-sm prod-mobile-btn-sec open-history-modal"
                                        data-id="<?= $pid ?>"
                                        data-nome="<?= htmlspecialchars($produto['nome']); ?>">
                                        <i class="fa fa-history me-1"></i> Custos
                                    </button>
                                    <button type="button" class="btn btn-outline-danger btn-sm prod-mobile-btn-sec open-delete-modal"
                                        data-id="<?= $pid ?>"
                                        data-bs-toggle="modal" data-bs-target="#confirmDeleteModal">
                                        <i class="fa fa-trash-alt me-1"></i> Excluir
                                    </button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="text-center py-5 text-muted">
                        <i class="fas fa-box-open fa-2x mb-2 opacity-50 d-block"></i>
                        Nenhum produto encontrado.
                    </div>
                <?php endif; ?>
            </div>

            <!-- Visualização Desktop / Tablet (Tabela) -->
            <div class="table-responsive d-none d-md-block">
                <table class="table table-hover align-middle mb-0 prod-table">
                    <thead>
                        <tr>
                            <th scope="col" style="width: 80px">ID</th>
                            <th scope="col" class="text-start">Produto</th>
                            <th scope="col" class="text-center" style="width: 145px">Estoque</th>
                            <th scope="col" class="text-end" style="width: 135px">Preço Custo</th>
                            <th scope="col" class="text-end" style="width: 135px">Preço Venda</th>
                            <th scope="col" class="text-center" style="width: 205px">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($produtos): ?>
                            <?php foreach ($produtos as $produto):
                                $pid = (int)$produto['id'];
                                $infoMod = $contagemModelos[$pid] ?? ['total' => 0, 'disponiveis' => 0, 'capa' => null];
                                $qtd = (int)$produto['quantidade'];
                                $critico = (int)$produto['quantidade_critico'];
                            ?>
                                <tr>
                                    <td><span class="prod-id-chip">#<?= $pid ?></span></td>
                                    <td class="text-start">
                                        <div class="d-flex align-items-center gap-2">
                                            <button type="button"
                                                    data-produto-thumb="<?= $pid ?>"
                                                    class="p-0 border-0 bg-transparent flex-shrink-0 open-modelos-modal"
                                                    data-id="<?= $pid ?>"
                                                    data-nome="<?= htmlspecialchars($produto['nome']); ?>"
                                                    title="Ver ou adicionar fotos dos modelos disponíveis">
                                                <?php if (!empty($infoMod['capa'])): ?>
                                                    <img src="<?= htmlspecialchars($infoMod['capa']) ?>" class="prod-desktop-thumb" alt="<?= htmlspecialchars($produto['nome']); ?>">
                                                <?php else: ?>
                                                    <div class="prod-desktop-thumb prod-desktop-thumb--empty">
                                                        <i class="fas fa-images text-muted"></i>
                                                    </div>
                                                <?php endif; ?>
                                            </button>
                                            <div style="min-width: 0;">
                                                <div class="d-flex flex-wrap align-items-center gap-1">
                                                    <span class="fw-bold text-dark"><?= htmlspecialchars($produto['nome']); ?></span>
                                                    <span data-produto-badge="<?= $pid ?>">
                                                        <?php if ($infoMod['total'] > 0): ?>
                                                            <span class="kpi-pill <?= $infoMod['disponiveis'] > 0 ? 'kpi-pill--info' : '' ?>" style="<?= $infoMod['disponiveis'] > 0 ? '' : 'background:#f1f5f9;color:#64748b;' ?>">
                                                                <i class="fas fa-images"></i> <?= $infoMod['disponiveis'] ?> <?= $infoMod['disponiveis'] === 1 ? 'modelo' : 'modelos' ?>
                                                            </span>
                                                        <?php endif; ?>
                                                    </span>
                                                </div>
                                                <?php if (!empty($produto['descricao'])): ?>
                                                    <div class="small text-muted text-truncate" style="max-width: 340px;">
                                                        <?= htmlspecialchars((string)$produto['descricao']); ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($qtd <= 0): ?>
                                            <span class="kpi-pill kpi-pill--danger">Sem Estoque</span>
                                        <?php elseif ($qtd <= $critico): ?>
                                            <span class="kpi-pill kpi-pill--warning">Crítico (<?= $qtd ?>)</span>
                                        <?php else: ?>
                                            <span class="kpi-pill kpi-pill--success"><?= $qtd ?> un</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end fw-semibold text-muted" style="font-variant-numeric: tabular-nums;">
                                        R$ <?= number_format((float)$produto['preco_custo'], 2, ',', '.'); ?>
                                    </td>
                                    <td class="text-end fw-bold text-primary" style="font-variant-numeric: tabular-nums;">
                                        R$ <?= number_format((float)$produto['preco_venda'], 2, ',', '.'); ?>
                                    </td>
                                    <td class="text-center">
                                        <div class="d-inline-flex align-items-center gap-1">
                                            <button type="button" class="btn btn-sm btn-outline-success prod-action-btn open-modelos-modal"
                                                data-id="<?= $pid ?>"
                                                data-nome="<?= htmlspecialchars($produto['nome']); ?>"
                                                title="Modelos do Catálogo (Fotos / Esgotados)">
                                                <i class="fas fa-images"></i>
                                            </button>
                                            <button type="button" class="btn btn-sm btn-outline-success prod-action-btn btn-copiar-link-produto"
                                                data-link="<?= htmlspecialchars($urlBaseCatalogo . '/catalogo.php?p=' . $pid) ?>"
                                                data-nome="<?= htmlspecialchars($produto['nome']); ?>"
                                                title="Copiar link público deste produto para WhatsApp">
                                                <i class="fas fa-share-alt"></i>
                                            </button>
                                            <button type="button" class="btn btn-sm btn-outline-primary prod-action-btn open-edit-modal"
                                                data-id="<?= $pid ?>"
                                                data-nome="<?= htmlspecialchars($produto['nome']); ?>"
                                                data-descricao="<?= htmlspecialchars((string)$produto['descricao']); ?>"
                                                data-preco_custo="<?= htmlspecialchars((string)$produto['preco_custo']); ?>"
                                                data-preco_venda="<?= htmlspecialchars((string)$produto['preco_venda']); ?>"
                                                data-quantidade="<?= (int)$produto['quantidade']; ?>"
                                                data-quantidade_critico="<?= (int)$produto['quantidade_critico']; ?>"
                                                data-bs-toggle="modal" data-bs-target="#editProductModal" title="Editar produto">
                                                <i class="fa fa-edit"></i>
                                            </button>
                                            <button type="button" class="btn btn-sm btn-outline-warning prod-action-btn open-history-modal"
                                                data-id="<?= $pid ?>"
                                                data-nome="<?= htmlspecialchars($produto['nome']); ?>" title="Histórico de Custos">
                                                <i class="fa fa-history"></i>
                                            </button>
                                            <button type="button" class="btn btn-sm btn-outline-danger prod-action-btn open-delete-modal"
                                                data-id="<?= $pid ?>"
                                                data-bs-toggle="modal" data-bs-target="#confirmDeleteModal" title="Excluir produto">
                                                <i class="fas fa-trash-alt"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="text-center py-5 text-muted">
                                    <i class="fas fa-box-open fa-2x mb-2 opacity-50 d-block"></i>
                                    Nenhum produto encontrado.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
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
                    $qsBusca = '&filtro=' . urlencode($filtro) . '&valor=' . urlencode($valor);
                ?>
                <div class="card-footer d-flex flex-column flex-md-row align-items-center justify-content-between gap-2">
                    <div class="text-muted small text-center text-md-start">
                        Mostrando <strong><?= $registroInicio ?>–<?= $registroFim ?></strong> de <strong><?= $totalProdutos ?></strong> produtos
                        <span class="ms-1">(Página <?= $pagina ?> de <?= $totalPaginas ?>)</span>
                    </div>
                    <nav aria-label="Paginação de produtos">
                        <ul class="pagination pg-primary mb-0 flex-wrap justify-content-center justify-content-md-end">
                            <li class="page-item <?= ($pagina <= 1) ? 'disabled' : '' ?>">
                                <a class="page-link" href="index.php?page=ListarProdutos&pagina=<?= max(1, $pagina - 1) . $qsBusca ?>" aria-label="Anterior">
                                    <span aria-hidden="true">&lsaquo;</span>
                                </a>
                            </li>
                            <li class="page-item <?= ($pagina === 1) ? 'active' : '' ?>">
                                <a class="page-link" href="index.php?page=ListarProdutos&pagina=1<?= $qsBusca ?>">1</a>
                            </li>
                            <?php if ($inicioPag > 2): ?>
                                <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                            <?php endif; ?>
                            <?php for ($i = $inicioPag; $i <= $fimPag; $i++): ?>
                                <li class="page-item <?= ($pagina === $i) ? 'active' : '' ?>">
                                    <a class="page-link" href="index.php?page=ListarProdutos&pagina=<?= $i . $qsBusca ?>"><?= $i ?></a>
                                </li>
                            <?php endfor; ?>
                            <?php if ($fimPag < $totalPaginas - 1): ?>
                                <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                            <?php endif; ?>
                            <li class="page-item <?= ($pagina === $totalPaginas) ? 'active' : '' ?>">
                                <a class="page-link" href="index.php?page=ListarProdutos&pagina=<?= $totalPaginas . $qsBusca ?>"><?= $totalPaginas ?></a>
                            </li>
                            <li class="page-item <?= ($pagina >= $totalPaginas) ? 'disabled' : '' ?>">
                                <a class="page-link" href="index.php?page=ListarProdutos&pagina=<?= min($totalPaginas, $pagina + 1) . $qsBusca ?>" aria-label="Próxima">
                                    <span aria-hidden="true">&rsaquo;</span>
                                </a>
                            </li>
                        </ul>
                    </nav>
                </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modais (Cadastro, Edição, Exclusão) -->
<!-- Modal de Confirmação de Exclusão -->
<div class="modal fade" id="confirmDeleteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title text-danger fw-bold">Excluir Produto?</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p>Esta ação não pode ser desfeita. Deseja continuar?</p>
            </div>
            <div class="modal-footer border-0">
                <form id="deleteForm" action="excluirProduto.php" method="POST">
                    <input type="hidden" name="id" id="productIdToDelete">
                    <button type="submit" class="btn btn-danger">Excluir</button>
                </form>
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal de Cadastro -->
<div class="modal fade" id="addRowModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-fullscreen-sm-down modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Cadastrar Novo Produto</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form action="cadastrarProduto.php" method="POST" enctype="multipart/form-data">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label">Nome do Produto</label>
                            <input name="nome" type="text" class="form-control" required placeholder="Ex: Anel de Prata">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Preço de Venda (R$)</label>
                            <input name="preco_venda" type="number" step="0.01" class="form-control" required placeholder="0,00">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Descrição</label>
                            <textarea class="form-control" name="descricao" rows="2" placeholder="Detalhes do produto..."></textarea>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Preço de Custo</label>
                            <input name="preco_custo" type="number" step="0.01" class="form-control" required placeholder="0,00">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Qtd Inicial</label>
                            <input name="quantidade" type="number" class="form-control" required value="0">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Qtd Crítica</label>
                            <input name="quantidade_critico" type="number" class="form-control" required value="2">
                        </div>
                    </div>
                    <div class="small text-muted mt-3">
                        <i class="fas fa-images text-success me-1"></i>Após salvar, adicione as fotos dos modelos disponíveis pelo botão de galeria na listagem.
                    </div>
                    <div class="modal-footer border-0 px-0 pb-0 mt-4">
                        <button type="submit" class="btn btn-primary btn-round">Salvar Produto</button>
                        <button type="button" class="btn btn-light btn-round" data-bs-dismiss="modal">Cancelar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modal de Edição -->
<div class="modal fade" id="editProductModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-fullscreen-sm-down modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Editar Produto</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="editForm" action="editarProduto.php" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="id" id="productIdToEdit">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label">Nome do Produto</label>
                            <input type="text" class="form-control" id="edit_nome" name="nome" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Preço de Venda (R$)</label>
                            <input type="number" step="0.01" class="form-control" id="edit_preco_venda" name="preco_venda" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Descrição</label>
                            <textarea class="form-control" id="edit_descricao" name="descricao" rows="2"></textarea>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Preço de Custo</label>
                            <input type="number" step="0.01" class="form-control" id="edit_preco_custo" name="preco_custo" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Estoque Atual</label>
                            <input type="number" class="form-control" id="edit_quantidade" name="quantidade" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Estoque Crítico</label>
                            <input type="number" class="form-control" id="edit_quantidade_critico" name="quantidade_critico" required>
                        </div>
                    </div>
                    <div class="modal-footer border-0 px-0 pb-0 mt-4">
                        <button type="submit" class="btn btn-primary btn-round">Atualizar Produto</button>
                        <button type="button" class="btn btn-light btn-round" data-bs-dismiss="modal">Cancelar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // Exclusão
    const deleteButtons = document.querySelectorAll('.open-delete-modal');
    const productIdInput = document.getElementById('productIdToDelete');
    deleteButtons.forEach(button => {
        button.addEventListener('click', function () {
            productIdInput.value = this.getAttribute('data-id');
        });
    });

    // Edição
    const editButtons = document.querySelectorAll('.open-edit-modal');
    const productIdEdit = document.getElementById('productIdToEdit');
    const productNameEdit = document.getElementById('edit_nome');
    const productDescEdit = document.getElementById('edit_descricao');
    const productQuantityEdit = document.getElementById('edit_quantidade');
    const productCriticalEdit = document.getElementById('edit_quantidade_critico');
    const productCostEdit = document.getElementById('edit_preco_custo');
    const productSaleEdit = document.getElementById('edit_preco_venda');

    editButtons.forEach(button => {
        button.addEventListener('click', function () {
            productIdEdit.value = this.getAttribute('data-id');
            productNameEdit.value = this.getAttribute('data-nome');
            productDescEdit.value = this.getAttribute('data-descricao');
            productQuantityEdit.value = this.getAttribute('data-quantidade');
            productCriticalEdit.value = this.getAttribute('data-quantidade_critico');
            productCostEdit.value = this.getAttribute('data-preco_custo');
            productSaleEdit.value = this.getAttribute('data-preco_venda');
        });
    });
});
</script>
<!-- Modal Histórico de Custos -->
<div class="modal fade" id="modalHistoricoCusto" tabindex="-1" aria-labelledby="modalHistoricoCustoLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-fullscreen-sm-down modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-warning text-white">
                <h5 class="modal-title fw-bold" id="modalHistoricoCustoLabel"><i class="fas fa-history me-2"></i>Histórico de Custos: <span id="hist-produto-nome"></span></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div style="height: 400px; width: 100%;">
                    <canvas id="chartHistoricoCusto"></canvas>
                </div>
                <div class="table-responsive mt-4">
                    <table class="table table-sm table-hover" id="table-historico-custo">
                        <thead>
                            <tr>
                                <th>Data</th>
                                <th class="text-end">Custo Base</th>
                                <th class="text-end">Custo Diluído</th>
                            </tr>
                        </thead>
                        <tbody>
                            <!-- Dados via JS -->
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    let costChart = null;

    document.querySelectorAll('.open-history-modal').forEach(button => {
        button.addEventListener('click', function() {
            const id = this.dataset.id;
            const nome = this.dataset.nome;
            document.getElementById('hist-produto-nome').textContent = nome;

            fetch(`buscar_historico_custo.php?produto_id=${id}`)
                .then(response => response.json())
                .then(data => {
                    if (data.error) {
                        swal("Erro!", data.error, "error");
                        return;
                    }

                    if (data.length === 0) {
                        swal("Informação", "Nenhum histórico de compra encontrado para este produto.", "info");
                        return;
                    }

                    // Renderizar Tabela
                    const tbody = document.querySelector('#table-historico-custo tbody');
                    tbody.innerHTML = '';
                    data.forEach(item => {
                        const row = `
                            <tr>
                                <td>${new Date(item.data_compra).toLocaleDateString('pt-BR')}</td>
                                <td class="text-end">R$ ${parseFloat(item.preco_custo).toLocaleString('pt-BR', {minimumFractionDigits: 2})}</td>
                                <td class="text-end text-success fw-bold">R$ ${parseFloat(item.preco_custo_diluido).toLocaleString('pt-BR', {minimumFractionDigits: 2})}</td>
                            </tr>
                        `;
                        tbody.insertAdjacentHTML('beforeend', row);
                    });

                    // Renderizar Gráfico
                    const ctx = document.getElementById('chartHistoricoCusto').getContext('2d');
                    
                    if (costChart) {
                        costChart.destroy();
                    }

                    costChart = new Chart(ctx, {
                        type: 'line',
                        data: {
                            labels: data.map(item => new Date(item.data_compra).toLocaleDateString('pt-BR')),
                            datasets: [
                                {
                                    label: 'Custo Base',
                                    data: data.map(item => parseFloat(item.preco_custo)),
                                    borderColor: '#17a2b8',
                                    backgroundColor: 'rgba(23, 162, 184, 0.1)',
                                    tension: 0.3,
                                    fill: true
                                },
                                {
                                    label: 'Custo Diluído',
                                    data: data.map(item => parseFloat(item.preco_custo_diluido)),
                                    borderColor: '#28a745',
                                    backgroundColor: 'rgba(40, 167, 69, 0.1)',
                                    tension: 0.3,
                                    fill: true
                                }
                            ]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: {
                                legend: {
                                    position: 'top',
                                },
                                tooltip: {
                                    mode: 'index',
                                    intersect: false,
                                    callbacks: {
                                        label: function(context) {
                                            let label = context.dataset.label || '';
                                            if (label) {
                                                label += ': ';
                                            }
                                            if (context.parsed.y !== null) {
                                                label += new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(context.parsed.y);
                                            }
                                            return label;
                                        }
                                    }
                                }
                            },
                            scales: {
                                y: {
                                    beginAtZero: false,
                                    ticks: {
                                        callback: function(value) {
                                            return 'R$ ' + value.toLocaleString('pt-BR', {minimumFractionDigits: 2});
                                        }
                                    }
                                }
                            }
                        }
                    });

                    $('#modalHistoricoCusto').modal('show');
                })
                .catch(err => {
                    console.error(err);
                    swal("Erro!", "Falha ao carregar histórico.", "error");
                });
        });
    });
});
</script>

<!-- Modal Gerenciar Modelos do Catálogo (Fotos / Disponibilidade / Link WhatsApp) -->
<div class="modal fade" id="modalModelosCatalogo" tabindex="-1" aria-labelledby="modalModelosCatalogoLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-fullscreen-md-down modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <div>
                    <h5 class="modal-title fw-bold mb-0" id="modalModelosCatalogoLabel">
                        <i class="fas fa-images me-2 text-success"></i>Modelos do Catálogo: <span id="cat-produto-nome"></span>
                    </h5>
                    <small class="text-white-50" id="cat-produto-resumo">Carregando...</small>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <!-- Barra de Link Público -->
                <div class="p-3 mb-3 rounded-3 border bg-light d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div class="flex-grow-1" style="min-width: 220px;">
                        <div class="small fw-bold text-uppercase text-muted mb-1">
                            <i class="fas fa-link me-1 text-primary"></i>Link Público deste Produto (para enviar no WhatsApp)
                        </div>
                        <div class="input-group input-group-sm">
                            <input type="text" id="cat-link-publico" class="form-control bg-white fw-semibold" readonly>
                            <button type="button" id="btn-cat-copiar-link" class="btn btn-primary">
                                <i class="fas fa-copy me-1"></i>Copiar
                            </button>
                        </div>
                    </div>
                    <div class="d-grid d-md-flex gap-2 align-self-end w-100 w-md-auto prod-modal-link-btns">
                        <a href="#" id="btn-cat-enviar-wpp" target="_blank" class="btn btn-sm btn-success">
                            <i class="fab fa-whatsapp me-1"></i>WhatsApp
                        </a>
                        <a href="#" id="btn-cat-abrir-publico" target="_blank" class="btn btn-sm btn-outline-secondary">
                            <i class="fas fa-external-link-alt me-1"></i>Visualizar
                        </a>
                    </div>
                </div>

                <!-- Formulário de Upload Múltiplo -->
                <form id="formUploadModelos" class="p-3 mb-4 rounded-3 border" style="border-style: dashed !important; background: #f8fafc;">
                    <input type="hidden" name="action" value="upload">
                    <input type="hidden" name="produto_id" id="cat-upload-produto-id">
                    <div class="row g-2 align-items-end">
                        <div class="col-md-6">
                            <label for="cat-input-imagens" class="form-label small fw-bold mb-1">
                                <i class="fas fa-cloud-upload-alt me-1 text-primary"></i>Adicionar fotos dos modelos disponíveis (pode selecionar várias de uma vez)
                            </label>
                            <input type="file" id="cat-input-imagens" name="imagens[]" class="form-control form-control-sm" accept="image/*" multiple required>
                        </div>
                        <div class="col-md-4">
                            <label for="cat-input-titulo" class="form-label small fw-bold mb-1">Nome / Cor (opcional)</label>
                            <input type="text" id="cat-input-titulo" name="titulo" class="form-control form-control-sm" placeholder="Ex: Dourado fundo preto">
                        </div>
                        <div class="col-md-2 d-grid">
                            <button type="submit" id="btn-cat-enviar-fotos" class="btn btn-primary btn-sm fw-semibold">
                                <i class="fas fa-plus me-1"></i>Enviar Fotos
                            </button>
                        </div>
                    </div>
                </form>

                <!-- Grade de Modelos -->
                <div id="cat-modelos-grid" class="row g-3">
                    <!-- Preenchido via JS -->
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light btn-round" data-bs-dismiss="modal">Fechar</button>
            </div>
        </div>
    </div>
</div>

<style>
    .prod-table thead th {
        font-size: 0.72rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #64748b;
        background: #f8fafc;
        border-bottom: 1px solid #e6ecf5;
        padding: 0.8rem 0.9rem;
    }
    .prod-table tbody td {
        padding: 0.85rem 0.9rem;
        border-bottom: 1px solid #f1f5f9;
    }
    .prod-id-chip {
        display: inline-block;
        font-size: 0.78rem;
        font-weight: 700;
        color: #334155;
        background: #f1f5f9;
        padding: 3px 8px;
        border-radius: 999px;
    }
    .prod-desktop-thumb {
        width: 42px;
        height: 42px;
        border-radius: 10px;
        object-fit: cover;
        border: 1px solid #e2e8f0;
        display: block;
    }
    .prod-desktop-thumb--empty {
        background: #f1f5f9;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 0.95rem;
    }
    .prod-action-btn {
        width: 32px;
        height: 32px;
        padding: 0;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    /* --- Responsividade da Gestão de Produtos --- */
    .prod-header-tools {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.45rem;
    }

    @media (max-width: 767.98px) {
        .prod-card-header .card-head-row {
            flex-direction: column;
            align-items: stretch !important;
        }
        .prod-header-tools {
            width: 100%;
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.45rem;
        }
        .prod-header-tools .prod-btn-novo {
            grid-column: 1 / -1;
            padding-top: 0.5rem;
            padding-bottom: 0.5rem;
            font-weight: 600;
        }
        .prod-header-tools .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            white-space: nowrap;
        }
    }

    /* Cards Mobile de Produtos */
    .prod-mobile-list {
        display: flex;
        flex-direction: column;
        gap: 0.85rem;
        background: #f8fafc;
    }

    .prod-mobile-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 0.9rem;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
        display: flex;
        flex-direction: column;
        gap: 0.75rem;
    }

    .prod-mobile-top {
        display: flex;
        align-items: flex-start;
        gap: 0.75rem;
    }

    .prod-mobile-avatar {
        width: 52px;
        height: 52px;
        border-radius: 12px;
        object-fit: cover;
        border: 1px solid #e2e8f0;
        display: block;
    }

    .prod-mobile-avatar--empty {
        background: #f1f5f9;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.1rem;
    }

    .prod-mobile-info {
        flex-grow: 1;
        min-width: 0;
    }

    .prod-mobile-name {
        font-size: 0.95rem;
        font-weight: 700;
        color: #0f172a;
        line-height: 1.25;
        word-break: break-word;
    }

    .prod-mobile-id {
        font-size: 0.75rem;
        font-weight: 600;
        color: #64748b;
        background: #f1f5f9;
        padding: 2px 7px;
        border-radius: 999px;
        flex-shrink: 0;
    }

    .prod-mobile-desc {
        font-size: 0.78rem;
        color: #64748b;
        margin-top: 0.3rem;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }

    .prod-mobile-prices {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 0.5rem;
    }

    .prod-mobile-price-box {
        background: #f8fafc;
        border: 1px solid #eef2f7;
        border-radius: 10px;
        padding: 0.45rem 0.65rem;
        display: flex;
        flex-direction: column;
    }

    .prod-mobile-price-label {
        font-size: 0.68rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #64748b;
    }

    .prod-mobile-price-val {
        font-size: 0.92rem;
        font-weight: 700;
        color: #0f172a;
        font-variant-numeric: tabular-nums;
    }

    .prod-mobile-actions {
        display: flex;
        flex-direction: column;
        gap: 0.45rem;
        padding-top: 0.6rem;
        border-top: 1px solid #f1f5f9;
    }

    .prod-mobile-actions-primary {
        display: grid;
        grid-template-columns: 1fr auto;
        gap: 0.45rem;
    }

    .prod-mobile-actions-secondary {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 0.4rem;
    }

    .prod-mobile-btn-main {
        font-weight: 600;
        border-radius: 10px;
        padding: 0.52rem 0.75rem;
    }

    .prod-mobile-btn-share {
        font-weight: 600;
        border-radius: 10px;
        padding: 0.52rem 0.85rem;
        white-space: nowrap;
    }

    .prod-mobile-btn-sec {
        font-weight: 600;
        font-size: 0.76rem;
        border-radius: 9px;
        padding: 0.42rem 0.4rem;
        white-space: nowrap;
    }

    @media (max-width: 767.98px) {
        .prod-modal-link-btns {
            grid-template-columns: 1fr 1fr;
        }
        #modalModelosCatalogo .cat-admin-card .btn-cat-toggle {
            font-size: 0.72rem;
            padding: 0.35rem 0.4rem;
            white-space: nowrap;
        }
        #modalModelosCatalogo .cat-admin-card .btn-cat-excluir {
            padding: 0.35rem 0.5rem;
        }
        #addRowModal .form-control,
        #editProductModal .form-control,
        #modalModelosCatalogo .form-control {
            font-size: 16px;
        }
    }

    /* Cards do Modal de Modelos */
    .cat-admin-card {
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        overflow: hidden;
        background: #ffffff;
        transition: box-shadow 0.2s ease, opacity 0.2s ease;
        height: 100%;
        display: flex;
        flex-direction: column;
    }
    .cat-admin-card:hover {
        box-shadow: 0 6px 18px rgba(15, 23, 42, 0.08);
    }
    .cat-admin-card.is-esgotado .cat-admin-thumb {
        filter: grayscale(80%);
        opacity: 0.55;
    }
    .cat-admin-thumb-wrap {
        position: relative;
        width: 100%;
        aspect-ratio: 1 / 1;
        background: #f1f5f9;
        overflow: hidden;
    }
    .cat-admin-thumb {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }
    .cat-admin-status {
        position: absolute;
        top: 8px;
        left: 8px;
        font-size: 0.7rem;
        font-weight: 700;
        padding: 3px 8px;
        border-radius: 999px;
        box-shadow: 0 2px 6px rgba(0, 0, 0, 0.18);
    }
    .cat-admin-code {
        position: absolute;
        top: 8px;
        right: 8px;
        background: rgba(15, 23, 42, 0.72);
        color: #ffffff;
        font-size: 0.7rem;
        font-weight: 600;
        padding: 2px 7px;
        border-radius: 999px;
    }
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const ENDPOINT = 'endpoint_catalogo_modelos.php';
    const modalEl = document.getElementById('modalModelosCatalogo');
    const nomeEl = document.getElementById('cat-produto-nome');
    const resumoEl = document.getElementById('cat-produto-resumo');
    const linkInput = document.getElementById('cat-link-publico');
    const btnCopiarModal = document.getElementById('btn-cat-copiar-link');
    const btnEnviarWpp = document.getElementById('btn-cat-enviar-wpp');
    const btnAbrirPublico = document.getElementById('btn-cat-abrir-publico');
    const uploadProdutoId = document.getElementById('cat-upload-produto-id');
    const formUpload = document.getElementById('formUploadModelos');
    const inputImagens = document.getElementById('cat-input-imagens');
    const inputTitulo = document.getElementById('cat-input-titulo');
    const btnEnviarFotos = document.getElementById('btn-cat-enviar-fotos');
    const gridEl = document.getElementById('cat-modelos-grid');

    function copiarTexto(texto, tituloSucesso) {
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(texto).then(() => {
                notificarSucesso(tituloSucesso || 'Link copiado!');
            }).catch(() => fallbackCopiar(texto, tituloSucesso));
        } else {
            fallbackCopiar(texto, tituloSucesso);
        }
    }

    function fallbackCopiar(texto, tituloSucesso) {
        const tmp = document.createElement('textarea');
        tmp.value = texto;
        tmp.style.position = 'fixed';
        tmp.style.opacity = '0';
        document.body.appendChild(tmp);
        tmp.select();
        try {
            document.execCommand('copy');
            notificarSucesso(tituloSucesso || 'Link copiado!');
        } catch (e) {
            swal('Link', texto, 'info');
        }
        document.body.removeChild(tmp);
    }

    function notificarSucesso(msg) {
        if (window.$ && $.notify) {
            $.notify({ icon: 'fas fa-check-circle', message: msg }, { type: 'success', delay: 2200, placement: { from: 'top', align: 'right' } });
        } else {
            swal('Pronto!', msg, 'success');
        }
    }

    function notificarErro(msg) {
        swal('Atenção', msg || 'Não foi possível concluir a operação.', 'error');
    }

    function escapeHtml(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function atualizarBadgeLinha(produtoId, total, disponiveis, modelos) {
        document.querySelectorAll(`[data-produto-badge="${produtoId}"]`).forEach(badgeWrap => {
            if (total > 0) {
                const pillCls = disponiveis > 0 ? 'kpi-pill kpi-pill--info' : 'kpi-pill';
                const pillStyle = disponiveis > 0 ? '' : ' style="background:#f1f5f9;color:#64748b;"';
                const label = disponiveis === 1 ? 'modelo' : 'modelos';
                badgeWrap.innerHTML = `<span class="${pillCls}"${pillStyle}><i class="fas fa-images"></i> ${disponiveis} ${label}</span>`;
            } else {
                badgeWrap.innerHTML = '';
            }
        });

        if (Array.isArray(modelos)) {
            const primeiroDisp = modelos.find(m => m.disponivel);
            document.querySelectorAll(`[data-produto-thumb="${produtoId}"]`).forEach(thumbBtn => {
                const isMobile = !!thumbBtn.closest('.prod-mobile-card');
                if (primeiroDisp && primeiroDisp.url_imagem) {
                    thumbBtn.innerHTML = isMobile
                        ? `<img src="${escapeHtml(primeiroDisp.url_imagem)}" class="prod-mobile-avatar">`
                        : `<img src="${escapeHtml(primeiroDisp.url_imagem)}" class="prod-desktop-thumb">`;
                } else {
                    thumbBtn.innerHTML = isMobile
                        ? '<div class="prod-mobile-avatar prod-mobile-avatar--empty"><i class="fas fa-images text-muted"></i></div>'
                        : '<div class="prod-desktop-thumb prod-desktop-thumb--empty"><i class="fas fa-images text-muted"></i></div>';
                }
            });
        }
    }

    function renderizarModelos(payload) {
        const produto = payload.produto;
        const modelos = payload.modelos || [];
        const total = Number(payload.total || 0);
        const disponiveis = Number(payload.disponiveis || 0);

        nomeEl.textContent = produto.nome;
        resumoEl.textContent = `R$ ${Number(produto.preco_venda || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} • ${disponiveis} disponíveis de ${total} cadastrados`;
        linkInput.value = produto.link_publico;
        btnAbrirPublico.href = produto.link_publico;

        const textoWpp = `Olá! Veja os modelos de ${produto.nome} disponíveis agora:\n${produto.link_publico}`;
        btnEnviarWpp.href = 'https://wa.me/?text=' + encodeURIComponent(textoWpp);

        atualizarBadgeLinha(produto.id, total, disponiveis, modelos);

        if (modelos.length === 0) {
            gridEl.innerHTML = `
                <div class="col-12">
                    <div class="text-center py-5 text-muted border rounded-3 bg-light">
                        <i class="fas fa-images fa-3x mb-3 opacity-50"></i>
                        <h6 class="fw-bold mb-1">Nenhum modelo cadastrado ainda</h6>
                        <p class="small mb-0">Selecione uma ou mais fotos acima para montar o catálogo deste produto.</p>
                    </div>
                </div>
            `;
            return;
        }

        gridEl.innerHTML = modelos.map(m => {
            const esgotadoClass = m.disponivel ? '' : ' is-esgotado';
            const statusBadge = m.disponivel
                ? '<span class="cat-admin-status bg-success text-white">Disponível</span>'
                : '<span class="cat-admin-status bg-danger text-white">Esgotado</span>';
            const toggleBtnClass = m.disponivel ? 'btn-outline-warning' : 'btn-success';
            const toggleBtnText = m.disponivel
                ? '<i class="fas fa-ban me-1"></i>Esgotado'
                : '<i class="fas fa-check me-1"></i>Reativar';

            return `
                <div class="col-6 col-md-4 col-lg-3">
                    <div class="cat-admin-card${esgotadoClass}">
                        <div class="cat-admin-thumb-wrap">
                            <img src="${escapeHtml(m.url_imagem)}" alt="${escapeHtml(m.titulo_exibicao)}" class="cat-admin-thumb" loading="lazy">
                            ${statusBadge}
                            <span class="cat-admin-code">#${m.id}</span>
                        </div>
                        <div class="p-2 d-flex flex-column gap-2 flex-grow-1 justify-content-between">
                            <input type="text"
                                class="form-control form-control-sm cat-input-renomear"
                                data-id="${m.id}"
                                value="${escapeHtml(m.titulo || '')}"
                                placeholder="Modelo #${m.id} (opcional)"
                                title="Edite o nome e pressione Enter ou clique fora para salvar">
                            <div class="d-flex gap-1">
                                <button type="button" class="btn btn-sm ${toggleBtnClass} flex-grow-1 btn-cat-toggle" data-id="${m.id}">
                                    ${toggleBtnText}
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-danger btn-cat-excluir" data-id="${m.id}" title="Excluir foto">
                                    <i class="fas fa-trash-alt"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            `;
        }).join('');
    }

    function carregarModelos(produtoId) {
        gridEl.innerHTML = '<div class="col-12 text-center py-4 text-muted"><i class="fas fa-spinner fa-spin me-2"></i>Carregando modelos...</div>';
        fetch(`${ENDPOINT}?action=listar&produto_id=${encodeURIComponent(produtoId)}`)
            .then(r => r.json())
            .then(data => {
                if (!data.success) {
                    notificarErro(data.message);
                    return;
                }
                renderizarModelos(data);
            })
            .catch(() => notificarErro('Erro ao carregar os modelos do produto.'));
    }

    // Botão copiar link do catálogo completo
    document.querySelectorAll('.btn-copiar-link-catalogo').forEach(btn => {
        btn.addEventListener('click', function () {
            copiarTexto(this.dataset.link, 'Link do catálogo completo copiado! Cole no WhatsApp.');
        });
    });

    // Botão copiar link rápido de um produto na tabela
    document.querySelectorAll('.btn-copiar-link-produto').forEach(btn => {
        btn.addEventListener('click', function () {
            const nome = this.dataset.nome || 'produto';
            copiarTexto(this.dataset.link, `Link de "${nome}" copiado! Cole no WhatsApp.`);
        });
    });

    // Abrir modal de modelos
    document.querySelectorAll('.open-modelos-modal').forEach(btn => {
        btn.addEventListener('click', function () {
            const id = this.dataset.id;
            const nome = this.dataset.nome || '';
            uploadProdutoId.value = id;
            nomeEl.textContent = nome;
            inputImagens.value = '';
            inputTitulo.value = '';
            carregarModelos(id);
            if (window.bootstrap && bootstrap.Modal) {
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            } else {
                $('#modalModelosCatalogo').modal('show');
            }
        });
    });

    // Copiar link dentro do modal
    if (btnCopiarModal) {
        btnCopiarModal.addEventListener('click', function () {
            copiarTexto(linkInput.value, 'Link do produto copiado!');
        });
    }

    // Upload múltiplo
    if (formUpload) {
        formUpload.addEventListener('submit', function (e) {
            e.preventDefault();
            if (!inputImagens.files || inputImagens.files.length === 0) {
                notificarErro('Selecione pelo menos uma imagem.');
                return;
            }

            const formData = new FormData(formUpload);
            const originalHtml = btnEnviarFotos.innerHTML;
            btnEnviarFotos.disabled = true;
            btnEnviarFotos.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Enviando...';

            fetch(ENDPOINT, { method: 'POST', body: formData })
                .then(r => r.json())
                .then(data => {
                    if (!data.success) {
                        notificarErro(data.message);
                        return;
                    }
                    inputImagens.value = '';
                    inputTitulo.value = '';
                    renderizarModelos(data);
                    notificarSucesso(data.message || 'Fotos adicionadas!');
                })
                .catch(() => notificarErro('Falha ao enviar fotos.'))
                .finally(() => {
                    btnEnviarFotos.disabled = false;
                    btnEnviarFotos.innerHTML = originalHtml;
                });
        });
    }

    // Delegação de eventos na grade (Toggle Esgotado, Excluir, Renomear)
    if (gridEl) {
        gridEl.addEventListener('click', function (e) {
            const toggleBtn = e.target.closest('.btn-cat-toggle');
            if (toggleBtn) {
                const id = toggleBtn.dataset.id;
                toggleBtn.disabled = true;
                const fd = new FormData();
                fd.append('action', 'toggle');
                fd.append('id', id);
                fetch(ENDPOINT, { method: 'POST', body: fd })
                    .then(r => r.json())
                    .then(data => {
                        if (!data.success) {
                            notificarErro(data.message);
                            toggleBtn.disabled = false;
                            return;
                        }
                        renderizarModelos(data);
                        notificarSucesso(data.message);
                    })
                    .catch(() => {
                        toggleBtn.disabled = false;
                        notificarErro('Erro ao atualizar disponibilidade.');
                    });
                return;
            }

            const delBtn = e.target.closest('.btn-cat-excluir');
            if (delBtn) {
                const id = delBtn.dataset.id;
                const confirmarExclusao = window.atendeConfirm
                    ? window.atendeConfirm({
                        type: 'danger',
                        icon: 'fa-trash-alt',
                        title: 'Remover foto do catálogo?',
                        message: 'Esta foto será removida do catálogo público de modelos disponíveis.',
                        confirmText: 'Sim, remover',
                        cancelText: 'Cancelar'
                    })
                    : Promise.resolve(true);
                confirmarExclusao.then(function (ok) {
                    if (!ok) return;
                    delBtn.disabled = true;
                    const fd = new FormData();
                    fd.append('action', 'excluir');
                    fd.append('id', id);
                    fetch(ENDPOINT, { method: 'POST', body: fd })
                        .then(r => r.json())
                        .then(data => {
                            if (!data.success) {
                                notificarErro(data.message);
                                delBtn.disabled = false;
                                return;
                            }
                            renderizarModelos(data);
                            notificarSucesso(data.message);
                        })
                        .catch(() => {
                            delBtn.disabled = false;
                            notificarErro('Erro ao excluir modelo.');
                        });
                });
            }
        });

        gridEl.addEventListener('change', function (e) {
            const input = e.target.closest('.cat-input-renomear');
            if (!input) return;
            const id = input.dataset.id;
            const fd = new FormData();
            fd.append('action', 'renomear');
            fd.append('id', id);
            fd.append('titulo', input.value.trim());
            fetch(ENDPOINT, { method: 'POST', body: fd })
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        notificarSucesso('Nome salvo!');
                    } else {
                        notificarErro(data.message);
                    }
                })
                .catch(() => notificarErro('Erro ao renomear modelo.'));
        });
    }
});
</script>
