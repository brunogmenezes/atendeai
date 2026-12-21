<?php
/**
 * Catálogo Público de Modelos Disponíveis (WhatsApp)
 * Acesso público sem login:
 *   - catalogo.php       -> Catálogo completo com todos os produtos que possuem modelos disponíveis
 *   - catalogo.php?p=ID  -> Modelos disponíveis de um produto específico (com link discreto para o catálogo completo)
 *   - catalogo.php?m=ID  -> Abre o produto e destaca o modelo #ID (usado como prévia de foto no WhatsApp via OpenGraph)
 */

require_once 'config.php';
require_once 'catalogo_helper.php';

garantirTabelaProdutoModelos($pdo);

// Dados públicos da empresa (nome, logo e WhatsApp)
$stmtEmp = $pdo->query("SELECT nome, telefone, logo FROM empresa LIMIT 1");
$empresa = $stmtEmp ? ($stmtEmp->fetch(PDO::FETCH_ASSOC) ?: []) : [];
$empresaNome = !empty($empresa['nome']) ? $empresa['nome'] : 'Catálogo da Loja';
$empresaLogo = (!empty($empresa['logo']) && is_file(__DIR__ . '/uploads/' . $empresa['logo']))
    ? 'uploads/' . $empresa['logo']
    : null;
$whatsappNumero = formatarTelefoneWhatsApp($empresa['telefone'] ?? '');

$urlBase = obterUrlBaseCatalogo();

$modeloDestaqueId = isset($_GET['m']) ? (int)$_GET['m'] : 0;
$produtoId = isset($_GET['p']) ? (int)$_GET['p'] : 0;
$modeloDestaque = null;

// Se veio ?m=ID, busca o modelo (mesmo que tenha esgotado depois) para gerar OpenGraph e abrir no produto certo
if ($modeloDestaqueId > 0) {
    $stmtModDest = $pdo->prepare("
        SELECT m.id, m.produto_id, m.titulo, m.imagem, m.disponivel,
               p.nome AS produto_nome, p.descricao AS produto_descricao, p.preco_venda
        FROM produto_modelos m
        INNER JOIN produtos p ON p.id = m.produto_id
        WHERE m.id = :id
    ");
    $stmtModDest->execute([':id' => $modeloDestaqueId]);
    $modeloDestaque = $stmtModDest->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($modeloDestaque && $produtoId <= 0) {
        $produtoId = (int)$modeloDestaque['produto_id'];
    }
}

$modoProdutoUnico = ($produtoId > 0);
$produtoAtual = null;
$modelos = [];
$produtosComModelos = [];

if ($modoProdutoUnico) {
    $stmtProd = $pdo->prepare("SELECT id, nome, descricao, preco_venda FROM produtos WHERE id = :id");
    $stmtProd->execute([':id' => $produtoId]);
    $produtoAtual = $stmtProd->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($produtoAtual) {
        $stmtMod = $pdo->prepare("
            SELECT m.id, m.produto_id, m.titulo, m.imagem, m.disponivel,
                   p.nome AS produto_nome, p.preco_venda
            FROM produto_modelos m
            INNER JOIN produtos p ON p.id = m.produto_id
            WHERE m.produto_id = :produto_id AND m.disponivel = TRUE
            ORDER BY m.id DESC
        ");
        $stmtMod->execute([':produto_id' => $produtoId]);
        $modelos = $stmtMod->fetchAll(PDO::FETCH_ASSOC);
    }
} else {
    $stmtMod = $pdo->query("
        SELECT m.id, m.produto_id, m.titulo, m.imagem, m.disponivel,
               p.nome AS produto_nome, p.preco_venda
        FROM produto_modelos m
        INNER JOIN produtos p ON p.id = m.produto_id
        WHERE m.disponivel = TRUE
        ORDER BY p.nome ASC, m.id DESC
    ");
    $modelos = $stmtMod ? $stmtMod->fetchAll(PDO::FETCH_ASSOC) : [];

    // Agrupa contagem por produto para os chips de filtro
    foreach ($modelos as $row) {
        $pid = (int)$row['produto_id'];
        if (!isset($produtosComModelos[$pid])) {
            $produtosComModelos[$pid] = [
                'id' => $pid,
                'nome' => $row['produto_nome'],
                'count' => 0
            ];
        }
        $produtosComModelos[$pid]['count']++;
    }
}

// Normaliza modelos para JS/HTML
$modelosNormalizados = [];
foreach ($modelos as $row) {
    $id = (int)$row['id'];
    $titulo = formatarTituloModelo($row);
    $preco = (float)$row['preco_venda'];
    $modelosNormalizados[] = [
        'id' => $id,
        'produto_id' => (int)$row['produto_id'],
        'produto_nome' => (string)$row['produto_nome'],
        'titulo' => $titulo,
        'preco' => $preco,
        'imagem' => 'uploads/' . $row['imagem'],
        'imagem_abs' => $urlBase . '/uploads/' . $row['imagem'],
        'link_modelo' => $urlBase . '/catalogo.php?m=' . $id,
        'disponivel' => true
    ];
}

// Se o modelo de ?m=ID está esgotado, prepara objeto especial para o aviso no lightbox
$modeloDestaqueEsgotado = null;
if ($modeloDestaque) {
    $dispDest = ($modeloDestaque['disponivel'] === true || $modeloDestaque['disponivel'] === 't' || $modeloDestaque['disponivel'] === 1 || $modeloDestaque['disponivel'] === '1');
    if (!$dispDest) {
        $modeloDestaqueEsgotado = [
            'id' => (int)$modeloDestaque['id'],
            'produto_id' => (int)$modeloDestaque['produto_id'],
            'produto_nome' => (string)$modeloDestaque['produto_nome'],
            'titulo' => formatarTituloModelo($modeloDestaque),
            'preco' => (float)$modeloDestaque['preco_venda'],
            'imagem' => 'uploads/' . $modeloDestaque['imagem'],
            'imagem_abs' => $urlBase . '/uploads/' . $modeloDestaque['imagem'],
            'link_modelo' => $urlBase . '/catalogo.php?m=' . (int)$modeloDestaque['id'],
            'disponivel' => false
        ];
    }
}

// OpenGraph Meta Tags (para prévia bonita com foto no WhatsApp!)
if ($modeloDestaque) {
    $ogTitulo = $modeloDestaque['produto_nome'] . ' — ' . formatarTituloModelo($modeloDestaque) . ' (R$ ' . number_format((float)$modeloDestaque['preco_venda'], 2, ',', '.') . ')';
    $ogDesc = 'Confira este modelo em ' . $empresaNome . '.';
    $ogImagem = $urlBase . '/uploads/' . $modeloDestaque['imagem'];
    $ogUrl = $urlBase . '/catalogo.php?m=' . (int)$modeloDestaque['id'];
} elseif ($modoProdutoUnico && $produtoAtual) {
    $qtdDisp = count($modelosNormalizados);
    $ogTitulo = $produtoAtual['nome'] . ' — R$ ' . number_format((float)$produtoAtual['preco_venda'], 2, ',', '.') . ' | ' . $empresaNome;
    $ogDesc = $qtdDisp > 0
        ? "Veja {$qtdDisp} " . ($qtdDisp === 1 ? 'modelo disponível' : 'modelos disponíveis') . " e escolha o seu pelo WhatsApp!"
        : "Confira os modelos disponíveis em {$empresaNome}.";
    $ogImagem = !empty($modelosNormalizados[0]['imagem_abs'])
        ? $modelosNormalizados[0]['imagem_abs']
        : ($empresaLogo ? $urlBase . '/' . $empresaLogo : '');
    $ogUrl = $urlBase . '/catalogo.php?p=' . (int)$produtoAtual['id'];
} else {
    $qtdDisp = count($modelosNormalizados);
    $ogTitulo = 'Catálogo Disponível | ' . $empresaNome;
    $ogDesc = $qtdDisp > 0
        ? "Explore {$qtdDisp} modelos disponíveis agora e peça direto pelo WhatsApp!"
        : "Confira os modelos disponíveis em {$empresaNome}.";
    $ogImagem = !empty($modelosNormalizados[0]['imagem_abs'])
        ? $modelosNormalizados[0]['imagem_abs']
        : ($empresaLogo ? $urlBase . '/' . $empresaLogo : '');
    $ogUrl = $urlBase . '/catalogo.php';
}

$pageTitle = ($modoProdutoUnico && $produtoAtual)
    ? $produtoAtual['nome'] . ' — ' . $empresaNome
    : 'Catálogo — ' . $empresaNome;

$wppLinkBase = $whatsappNumero !== '' ? "https://wa.me/{$whatsappNumero}" : "https://wa.me/";
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?></title>

    <!-- OpenGraph para prévia com foto no WhatsApp -->
    <meta property="og:type" content="website">
    <meta property="og:title" content="<?= htmlspecialchars($ogTitulo) ?>">
    <meta property="og:description" content="<?= htmlspecialchars($ogDesc) ?>">
    <meta property="og:url" content="<?= htmlspecialchars($ogUrl) ?>">
    <?php if ($ogImagem !== ''): ?>
        <meta property="og:image" content="<?= htmlspecialchars($ogImagem) ?>">
        <meta name="twitter:card" content="summary_large_image">
        <meta name="twitter:image" content="<?= htmlspecialchars($ogImagem) ?>">
    <?php endif; ?>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Public+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="css/catalogo.css">
</head>
<body>
    <!-- Cabeçalho da Loja -->
    <header class="cat-header">
        <div class="cat-header-inner">
            <a href="catalogo.php" class="cat-brand">
                <?php if ($empresaLogo): ?>
                    <img src="<?= htmlspecialchars($empresaLogo) ?>" alt="<?= htmlspecialchars($empresaNome) ?>" class="cat-brand-logo">
                <?php else: ?>
                    <span class="cat-brand-fallback"><?= htmlspecialchars(mb_strtoupper(mb_substr($empresaNome, 0, 1))) ?></span>
                <?php endif; ?>
                <div style="min-width:0;">
                    <div class="cat-brand-name"><?= htmlspecialchars($empresaNome) ?></div>
                    <span class="cat-brand-sub">Catálogo de modelos disponíveis</span>
                </div>
            </a>

            <div class="cat-header-actions">
                <?php if ($modoProdutoUnico): ?>
                    <a href="catalogo.php" class="cat-pill-link">
                        <i class="fas fa-th-large"></i>
                        <span>Ver catálogo completo</span>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <main class="cat-main">
        <?php if ($modoProdutoUnico && !$produtoAtual): ?>
            <div class="cat-empty">
                <i class="fas fa-search"></i>
                <h3>Produto não encontrado</h3>
                <p>Este link pode ter expirado ou o produto não está mais disponível.</p>
                <a href="catalogo.php" class="btn-quero-esse" style="max-width:260px;margin:0 auto;">
                    <i class="fas fa-th-large"></i> Ver catálogo completo
                </a>
            </div>
        <?php else: ?>
            <?php if ($modoProdutoUnico && $produtoAtual): ?>
                <!-- Cabeçalho do Produto Específico -->
                <section class="cat-product-hero">
                    <div>
                        <h1 class="cat-product-hero-title"><?= htmlspecialchars($produtoAtual['nome']) ?></h1>
                        <?php if (!empty($produtoAtual['descricao'])): ?>
                            <p class="cat-product-hero-desc"><?= htmlspecialchars($produtoAtual['descricao']) ?></p>
                        <?php endif; ?>
                    </div>
                    <div class="cat-product-hero-meta">
                        <div class="cat-product-hero-price">
                            R$ <?= number_format((float)$produtoAtual['preco_venda'], 2, ',', '.') ?>
                        </div>
                        <span class="cat-count-badge">
                            <i class="fas fa-check-circle"></i>
                            <?= count($modelosNormalizados) ?> <?= count($modelosNormalizados) === 1 ? 'modelo disponível' : 'modelos disponíveis' ?>
                        </span>
                    </div>
                </section>
            <?php else: ?>
                <!-- Busca e Filtros do Catálogo Completo -->
                <?php if (!empty($modelosNormalizados)): ?>
                    <section class="cat-toolbar">
                        <div class="cat-search-wrap">
                            <i class="fas fa-search"></i>
                            <input type="search" id="cat-search" class="cat-search-input" placeholder="Buscar produto ou modelo...">
                        </div>
                        <?php if (count($produtosComModelos) > 1): ?>
                            <div class="cat-filter-pills" id="cat-filter-pills">
                                <button type="button" class="cat-filter-chip is-active" data-produto="all">
                                    Todos (<?= count($modelosNormalizados) ?>)
                                </button>
                                <?php foreach ($produtosComModelos as $prodChip): ?>
                                    <button type="button" class="cat-filter-chip" data-produto="<?= $prodChip['id'] ?>">
                                        <?= htmlspecialchars($prodChip['nome']) ?> (<?= $prodChip['count'] ?>)
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
            <?php endif; ?>

            <?php if (empty($modelosNormalizados)): ?>
                <div class="cat-empty">
                    <i class="fas fa-box-open"></i>
                    <h3>
                        <?= $modoProdutoUnico ? 'Modelos esgotados no momento' : 'Nenhum modelo disponível no momento' ?>
                    </h3>
                    <p>
                        <?= $modoProdutoUnico
                            ? 'Todos os modelos deste produto já foram vendidos. Fale com a gente no WhatsApp para saber quando chegam novidades!'
                            : 'Estamos atualizando nossas fotos. Fale com a gente no WhatsApp para ver as novidades!' ?>
                    </p>
                    <div style="display:flex;flex-wrap:wrap;gap:0.5rem;justify-content:center;">
                        <a href="<?= htmlspecialchars($wppLinkBase . '?text=' . rawurlencode('Olá! Gostaria de saber sobre os modelos disponíveis em ' . $empresaNome . '.')) ?>" target="_blank" class="btn-quero-esse" style="width:auto;padding:0.65rem 1.25rem;">
                            <i class="fab fa-whatsapp"></i> Chamar no WhatsApp
                        </a>
                        <?php if ($modoProdutoUnico): ?>
                            <a href="catalogo.php" class="cat-pill-link">
                                <i class="fas fa-th-large"></i> Ver outros produtos
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php else: ?>
                <!-- Grade de Modelos Disponíveis -->
                <section class="cat-grid" id="cat-grid">
                    <?php foreach ($modelosNormalizados as $idx => $m): ?>
                        <?php
                            $msgDireta = "Olá! Tenho interesse neste modelo:\n\n• {$m['produto_nome']} — {$m['titulo']} (R$ " . number_format($m['preco'], 2, ',', '.') . ")\n📷 Foto: {$m['link_modelo']}";
                            $hrefWpp = $wppLinkBase . '?text=' . rawurlencode($msgDireta);
                        ?>
                        <article class="cat-card"
                                 data-id="<?= $m['id'] ?>"
                                 data-produto-id="<?= $m['produto_id'] ?>"
                                 data-search="<?= htmlspecialchars(mb_strtolower($m['produto_nome'] . ' ' . $m['titulo'] . ' #' . $m['id'])) ?>">
                            <div class="cat-card-media" data-open-lightbox="<?= $idx ?>">
                                <img src="<?= htmlspecialchars($m['imagem']) ?>" alt="<?= htmlspecialchars($m['produto_nome'] . ' - ' . $m['titulo']) ?>" class="cat-card-img" loading="lazy">
                                <span class="cat-card-code">#<?= $m['id'] ?></span>
                                <span class="cat-card-zoom" title="Ampliar foto"><i class="fas fa-expand-alt"></i></span>
                            </div>
                            <div class="cat-card-body">
                                <?php if (!$modoProdutoUnico): ?>
                                    <div class="cat-card-product"><?= htmlspecialchars($m['produto_nome']) ?></div>
                                <?php endif; ?>
                                <h2 class="cat-card-title"><?= htmlspecialchars($m['titulo']) ?></h2>
                                <div class="cat-card-price">R$ <?= number_format($m['preco'], 2, ',', '.') ?></div>

                                <div class="cat-card-actions">
                                    <a href="<?= htmlspecialchars($hrefWpp) ?>" target="_blank" rel="noopener" class="btn-quero-esse">
                                        <i class="fab fa-whatsapp"></i> Quero esse!
                                    </a>
                                    <button type="button" class="btn-bag-toggle" data-toggle-bag="<?= $m['id'] ?>">
                                        <i class="fas fa-shopping-bag"></i> <span>Adicionar à sacola</span>
                                    </button>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </section>

                <div id="cat-no-results" class="cat-empty" style="display:none;">
                    <i class="fas fa-search"></i>
                    <h3>Nenhum modelo encontrado</h3>
                    <p>Tente buscar por outro nome ou limpe o filtro selecionado.</p>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </main>

    <!-- Barra Flutuante da Sacola de Interesse -->
    <div id="cat-bag-bar" class="cat-bag-bar" aria-live="polite">
        <div class="cat-bag-bar-info" id="cat-open-bag-info">
            <span class="cat-bag-count-circle" id="cat-bag-count">0</span>
            <div>
                <div class="cat-bag-bar-title" id="cat-bag-bar-title">0 modelos escolhidos</div>
                <div class="cat-bag-bar-sub" id="cat-bag-bar-total">Total estimado: R$ 0,00</div>
            </div>
        </div>
        <button type="button" class="cat-bag-bar-btn" id="cat-open-bag-btn">
            <i class="fab fa-whatsapp"></i> Ver e Enviar
        </button>
    </div>

    <!-- Modal Lightbox (Foto em tela cheia) -->
    <div id="cat-lightbox-overlay" class="cat-overlay" role="dialog" aria-modal="true" aria-label="Visualizar modelo">
        <div class="cat-lightbox">
            <div class="cat-lightbox-media">
                <img id="lb-img" src="" alt="">
                <button type="button" class="cat-lightbox-close" id="lb-close" aria-label="Fechar"><i class="fas fa-times"></i></button>
                <button type="button" class="cat-lightbox-nav cat-lightbox-nav--prev" id="lb-prev" aria-label="Anterior"><i class="fas fa-chevron-left"></i></button>
                <button type="button" class="cat-lightbox-nav cat-lightbox-nav--next" id="lb-next" aria-label="Próximo"><i class="fas fa-chevron-right"></i></button>
            </div>
            <div class="cat-lightbox-footer">
                <div class="cat-lightbox-head">
                    <div>
                        <div class="cat-card-product" id="lb-product"></div>
                        <div style="font-size:1.05rem;font-weight:700;" id="lb-title"></div>
                    </div>
                    <div style="font-size:1.15rem;font-weight:800;white-space:nowrap;" id="lb-price"></div>
                </div>
                <div id="lb-esgotado-aviso" style="display:none;padding:0.55rem 0.75rem;border-radius:10px;background:#fef2f2;color:#b91c1c;font-size:0.82rem;font-weight:600;">
                    <i class="fas fa-info-circle"></i> Este modelo já foi esgotado. Veja os outros modelos disponíveis!
                </div>
                <div class="cat-lightbox-actions" id="lb-actions">
                    <a href="#" id="lb-wpp" target="_blank" rel="noopener" class="btn-quero-esse">
                        <i class="fab fa-whatsapp"></i> Quero esse!
                    </a>
                    <button type="button" id="lb-bag" class="btn-bag-toggle">
                        <i class="fas fa-shopping-bag"></i> <span>Adicionar à sacola</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Drawer da Sacola -->
    <div id="cat-bag-overlay" class="cat-overlay" role="dialog" aria-modal="true" aria-label="Modelos selecionados">
        <div class="cat-bag-sheet">
            <div class="cat-bag-sheet-head">
                <div style="font-weight:700;font-size:1rem;">
                    <i class="fas fa-shopping-bag" style="color:#16a34a;margin-right:6px;"></i>Modelos Escolhidos
                </div>
                <button type="button" id="bag-close" style="border:none;background:#f1f5f9;width:32px;height:32px;border-radius:999px;cursor:pointer;">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="cat-bag-sheet-list" id="bag-list"></div>
            <div class="cat-bag-sheet-foot">
                <div class="cat-bag-total-row">
                    <span style="color:#64748b;font-weight:600;">Total estimado</span>
                    <strong id="bag-sheet-total" style="font-size:1.1rem;">R$ 0,00</strong>
                </div>
                <a href="#" id="bag-send-wpp" target="_blank" rel="noopener" class="btn-quero-esse" style="padding:0.75rem;font-size:0.9rem;">
                    <i class="fab fa-whatsapp"></i> Enviar escolhidos no WhatsApp
                </a>
                <button type="button" id="bag-clear" class="btn-bag-toggle">
                    Limpar lista
                </button>
            </div>
        </div>
    </div>

    <script>
        (function () {
            'use strict';

            const MODELOS = <?= json_encode($modelosNormalizados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
            const MODELO_DESTAQUE_ID = <?= (int)$modeloDestaqueId ?>;
            const MODELO_ESGOTADO = <?= json_encode($modeloDestaqueEsgotado, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
            const WPP_BASE = <?= json_encode($wppLinkBase, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
            const STORAGE_KEY = 'atendeai_catalogo_sacola_v1';

            const modelosMap = new Map();
            MODELOS.forEach(m => modelosMap.set(Number(m.id), m));

            function formatBRL(val) {
                return Number(val || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
            }

            function loadBag() {
                try {
                    const raw = localStorage.getItem(STORAGE_KEY);
                    const arr = raw ? JSON.parse(raw) : [];
                    return Array.isArray(arr) ? arr : [];
                } catch (e) {
                    return [];
                }
            }

            function saveBag(bag) {
                try {
                    localStorage.setItem(STORAGE_KEY, JSON.stringify(bag));
                } catch (e) {
                    // Ignora erro de storage
                }
            }

            let bag = loadBag();
            // Atualiza metadados dos itens da sacola que existem nesta página
            bag = bag.map(item => {
                const atual = modelosMap.get(Number(item.id));
                return atual ? atual : item;
            });
            saveBag(bag);

            function isInBag(id) {
                return bag.some(item => Number(item.id) === Number(id));
            }

            function toggleBagItem(modelo) {
                if (!modelo || !modelo.disponivel) return;
                const id = Number(modelo.id);
                if (isInBag(id)) {
                    bag = bag.filter(item => Number(item.id) !== id);
                } else {
                    bag.push(modelo);
                }
                saveBag(bag);
                syncUI();
            }

            function buildSingleWppUrl(m) {
                const msg = `Olá! Tenho interesse neste modelo:\n\n• ${m.produto_nome} — ${m.titulo} (${formatBRL(m.preco)})\n📷 Foto: ${m.link_modelo}`;
                return WPP_BASE + '?text=' + encodeURIComponent(msg);
            }

            function buildBagWppUrl() {
                let total = 0;
                const linhas = bag.map((item, idx) => {
                    total += Number(item.preco || 0);
                    return `${idx + 1}. ${item.produto_nome} — ${item.titulo} (${formatBRL(item.preco)})\n   📷 ${item.link_modelo}`;
                });
                const msg = `Olá! Gostei destes modelos no catálogo:\n\n${linhas.join('\n\n')}\n\nTotal estimado: ${formatBRL(total)}`;
                return WPP_BASE + '?text=' + encodeURIComponent(msg);
            }

            // Sincroniza botões nos cards, barra flutuante e lightbox
            const bagBar = document.getElementById('cat-bag-bar');
            const bagCountEl = document.getElementById('cat-bag-count');
            const bagTitleEl = document.getElementById('cat-bag-bar-title');
            const bagTotalEl = document.getElementById('cat-bag-bar-total');
            const bagSheetList = document.getElementById('bag-list');
            const bagSheetTotal = document.getElementById('bag-sheet-total');
            const bagSendWpp = document.getElementById('bag-send-wpp');

            function syncUI() {
                document.querySelectorAll('.cat-card').forEach(card => {
                    const id = Number(card.dataset.id);
                    const added = isInBag(id);
                    card.classList.toggle('is-in-bag', added);
                    const btn = card.querySelector('.btn-bag-toggle');
                    if (btn) {
                        btn.classList.toggle('is-added', added);
                        btn.innerHTML = added
                            ? '<i class="fas fa-check"></i> <span>Na sacola</span>'
                            : '<i class="fas fa-shopping-bag"></i> <span>Adicionar à sacola</span>';
                    }
                });

                const count = bag.length;
                const total = bag.reduce((s, item) => s + Number(item.preco || 0), 0);

                if (bagBar) {
                    bagBar.classList.toggle('is-visible', count > 0);
                    bagCountEl.textContent = String(count);
                    bagTitleEl.textContent = count === 1 ? '1 modelo escolhido' : `${count} modelos escolhidos`;
                    bagTotalEl.textContent = `Total estimado: ${formatBRL(total)}`;
                }

                renderBagSheet();
                if (currentLightboxModel) {
                    updateLightboxBagBtn(currentLightboxModel);
                }
            }

            function escapeHtml(str) {
                return String(str || '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#39;');
            }

            function renderBagSheet() {
                if (!bagSheetList) return;
                const total = bag.reduce((s, item) => s + Number(item.preco || 0), 0);
                bagSheetTotal.textContent = formatBRL(total);
                bagSendWpp.href = buildBagWppUrl();

                if (bag.length === 0) {
                    bagSheetList.innerHTML = '<div style="text-align:center;color:#94a3b8;padding:2rem 1rem;">Nenhum modelo na sacola.</div>';
                    return;
                }

                bagSheetList.innerHTML = bag.map(item => `
                    <div class="cat-bag-item">
                        <img src="${escapeHtml(item.imagem)}" alt="${escapeHtml(item.titulo)}">
                        <div class="cat-bag-item-info">
                            <div class="cat-bag-item-title">${escapeHtml(item.produto_nome)} — ${escapeHtml(item.titulo)}</div>
                            <div class="cat-bag-item-sub">${formatBRL(item.preco)} • #${Number(item.id)}</div>
                        </div>
                        <button type="button" class="cat-bag-item-remove" data-remove-bag="${Number(item.id)}" title="Remover">
                            <i class="fas fa-trash-alt"></i>
                        </button>
                    </div>
                `).join('');
            }

            // Cliques na grade (Sacola e Lightbox)
            const gridEl = document.getElementById('cat-grid');
            if (gridEl) {
                gridEl.addEventListener('click', function (e) {
                    const bagBtn = e.target.closest('[data-toggle-bag]');
                    if (bagBtn) {
                        const id = Number(bagBtn.getAttribute('data-toggle-bag'));
                        const m = modelosMap.get(id);
                        if (m) toggleBagItem(m);
                        return;
                    }

                    const mediaEl = e.target.closest('[data-open-lightbox]');
                    if (mediaEl) {
                        const idx = Number(mediaEl.getAttribute('data-open-lightbox'));
                        openLightboxByIndex(idx);
                    }
                });
            }

            // Filtros no catálogo completo
            const searchInput = document.getElementById('cat-search');
            const filterPills = document.getElementById('cat-filter-pills');
            const noResultsEl = document.getElementById('cat-no-results');
            let activeProductFilter = 'all';

            function applyFilters() {
                if (!gridEl) return;
                const term = (searchInput ? searchInput.value : '').trim().toLowerCase();
                let visibleCount = 0;

                gridEl.querySelectorAll('.cat-card').forEach(card => {
                    const matchProd = activeProductFilter === 'all' || card.dataset.produtoId === activeProductFilter;
                    const matchText = term === '' || (card.dataset.search || '').includes(term);
                    const show = matchProd && matchText;
                    card.style.display = show ? '' : 'none';
                    if (show) visibleCount++;
                });

                if (noResultsEl) {
                    noResultsEl.style.display = visibleCount === 0 ? '' : 'none';
                }
            }

            if (searchInput) {
                searchInput.addEventListener('input', applyFilters);
            }

            if (filterPills) {
                filterPills.addEventListener('click', function (e) {
                    const chip = e.target.closest('.cat-filter-chip');
                    if (!chip) return;
                    activeProductFilter = chip.dataset.produto || 'all';
                    filterPills.querySelectorAll('.cat-filter-chip').forEach(c => c.classList.remove('is-active'));
                    chip.classList.add('is-active');
                    applyFilters();
                });
            }

            // Lightbox
            const lbOverlay = document.getElementById('cat-lightbox-overlay');
            const lbImg = document.getElementById('lb-img');
            const lbProduct = document.getElementById('lb-product');
            const lbTitle = document.getElementById('lb-title');
            const lbPrice = document.getElementById('lb-price');
            const lbWpp = document.getElementById('lb-wpp');
            const lbBag = document.getElementById('lb-bag');
            const lbActions = document.getElementById('lb-actions');
            const lbEsgotadoAviso = document.getElementById('lb-esgotado-aviso');
            const lbPrev = document.getElementById('lb-prev');
            const lbNext = document.getElementById('lb-next');
            let currentLightboxIdx = -1;
            let currentLightboxModel = null;

            function updateLightboxBagBtn(m) {
                if (!lbBag) return;
                const added = isInBag(m.id);
                lbBag.classList.toggle('is-added', added);
                lbBag.innerHTML = added
                    ? '<i class="fas fa-check"></i> <span>Na sacola</span>'
                    : '<i class="fas fa-shopping-bag"></i> <span>Adicionar à sacola</span>';
            }

            function renderLightboxModel(m, allowNav) {
                currentLightboxModel = m;
                lbImg.src = m.imagem;
                lbImg.alt = `${m.produto_nome} - ${m.titulo}`;
                lbProduct.textContent = m.produto_nome;
                lbTitle.textContent = `${m.titulo} (#${m.id})`;
                lbPrice.textContent = formatBRL(m.preco);

                if (m.disponivel) {
                    lbEsgotadoAviso.style.display = 'none';
                    lbActions.style.display = '';
                    lbWpp.href = buildSingleWppUrl(m);
                    updateLightboxBagBtn(m);
                } else {
                    lbEsgotadoAviso.style.display = '';
                    lbActions.style.display = 'none';
                }

                const showNav = allowNav && MODELOS.length > 1;
                lbPrev.style.display = showNav ? '' : 'none';
                lbNext.style.display = showNav ? '' : 'none';
                lbOverlay.classList.add('is-open');
            }

            function openLightboxByIndex(idx) {
                if (idx < 0 || idx >= MODELOS.length) return;
                currentLightboxIdx = idx;
                renderLightboxModel(MODELOS[idx], true);
            }

            function closeLightbox() {
                lbOverlay.classList.remove('is-open');
                currentLightboxModel = null;
            }

            document.getElementById('lb-close').addEventListener('click', closeLightbox);
            lbOverlay.addEventListener('click', function (e) {
                if (e.target === lbOverlay) closeLightbox();
            });
            lbPrev.addEventListener('click', function () {
                if (MODELOS.length <= 1) return;
                openLightboxByIndex((currentLightboxIdx - 1 + MODELOS.length) % MODELOS.length);
            });
            lbNext.addEventListener('click', function () {
                if (MODELOS.length <= 1) return;
                openLightboxByIndex((currentLightboxIdx + 1) % MODELOS.length);
            });
            lbBag.addEventListener('click', function () {
                if (currentLightboxModel) toggleBagItem(currentLightboxModel);
            });

            // Drawer da Sacola
            const bagOverlay = document.getElementById('cat-bag-overlay');
            function openBagSheet() {
                renderBagSheet();
                bagOverlay.classList.add('is-open');
            }
            function closeBagSheet() {
                bagOverlay.classList.remove('is-open');
            }

            document.getElementById('cat-open-bag-btn').addEventListener('click', openBagSheet);
            document.getElementById('cat-open-bag-info').addEventListener('click', openBagSheet);
            document.getElementById('bag-close').addEventListener('click', closeBagSheet);
            bagOverlay.addEventListener('click', function (e) {
                if (e.target === bagOverlay) closeBagSheet();
            });

            bagSheetList.addEventListener('click', function (e) {
                const rmBtn = e.target.closest('[data-remove-bag]');
                if (!rmBtn) return;
                const id = Number(rmBtn.getAttribute('data-remove-bag'));
                bag = bag.filter(item => Number(item.id) !== id);
                saveBag(bag);
                syncUI();
                if (bag.length === 0) closeBagSheet();
            });

            document.getElementById('bag-clear').addEventListener('click', function () {
                bag = [];
                saveBag(bag);
                syncUI();
                closeBagSheet();
            });

            // Teclado no lightbox
            document.addEventListener('keydown', function (e) {
                if (!lbOverlay.classList.contains('is-open')) return;
                if (e.key === 'Escape') closeLightbox();
                if (e.key === 'ArrowLeft' && MODELOS.length > 1) lbPrev.click();
                if (e.key === 'ArrowRight' && MODELOS.length > 1) lbNext.click();
            });

            // Inicialização
            syncUI();

            // Se abriu via link direto ?m=ID, já abre o modelo em destaque no lightbox
            if (MODELO_DESTAQUE_ID > 0) {
                const idxDestaque = MODELOS.findIndex(m => Number(m.id) === MODELO_DESTAQUE_ID);
                if (idxDestaque >= 0) {
                    openLightboxByIndex(idxDestaque);
                } else if (MODELO_ESGOTADO) {
                    renderLightboxModel(MODELO_ESGOTADO, false);
                }
            }
        })();
    </script>
</body>
</html>
