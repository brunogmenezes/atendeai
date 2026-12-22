<?php
    require_once 'config.php';
    require_once 'auth.php';
    require_once 'mensalidade_helper.php';
    verificarSessao();

    $ignorarCacheAssinatura = (($_GET['page'] ?? '') === 'Mensalidade');
    $statusAssinatura = obterStatusAssinatura($pdo, $ignorarCacheAssinatura);


    $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE username = :username");
    $stmt->execute([':username' => $_SESSION['username']]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    // Buscar dados da empresa
    $stmtEmpresa = $pdo->prepare("SELECT nome, cnpj, logo FROM empresa LIMIT 1");
    $stmtEmpresa->execute();
    $empresa = $stmtEmpresa->fetch(PDO::FETCH_ASSOC);
    $empresaNome = $empresa['nome'] ?? 'Minha Empresa';
    $empresaLogo = $empresa['logo'] ?? null;
    $empresaCnpj = $empresa['cnpj'] ?? '';
    // Formatar CNPJ: 00.000.000/0000-00
    $cnpjNumeros = preg_replace('/\D/', '', $empresaCnpj);
    if (strlen($cnpjNumeros) === 14) {
        $empresaCnpjFormatado = substr($cnpjNumeros,0,2).'.'.substr($cnpjNumeros,2,3).'.'.substr($cnpjNumeros,5,3).'/'.substr($cnpjNumeros,8,4).'-'.substr($cnpjNumeros,12,2);
    } else {
        $empresaCnpjFormatado = $empresaCnpj;
    }

    $page = $_GET['page'] ?? 'InicioPVD';

    // Se a assinatura estiver suspensa e o usuário puder gerenciar mensalidades, abre direto na tela de pagamento
    if ($statusAssinatura['bloqueado'] && $page !== 'Mensalidade' && temPermissao('gerenciar_mensalidade')) {
        $page = 'Mensalidade';
    }
?>

<!DOCTYPE html>
<html lang="pt-BR">
    <head>
        <meta http-equiv="X-UA-Compatible" content="IE=edge" />
        <title>Atende Ai - Sistema de Vendas e controle de estoque</title>
        <meta content="width=device-width, initial-scale=1.0, shrink-to-fit=no" name="viewport"/>
        <link rel="icon" href="assets/img/kaiadmin/favicon.ico" type="image/x-icon"/>

        <!-- Fonts and icons -->
        <script src="assets/js/plugin/webfont/webfont.min.js"></script>

        <!-- Chart JS & Plugins -->
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
        <script src="https://cdn.jsdelivr.net/npm/chartjs-chart-matrix@2.0.1/dist/chartjs-chart-matrix.min.js"></script>
        <script>
            // Shim para compatibilidade com scripts que esperam Chart.instances (comportamento do v2)
            if (window.Chart && !Chart.instances) {
                Chart.instances = {};
            }
        </script>

        <script>
            WebFont.load(
            {
                google: { families: ["Public Sans:300,400,500,600,700"] },
                custom: 
                {
                    families: [
                        "Font Awesome 5 Solid",
                        "Font Awesome 5 Regular",
                        "Font Awesome 5 Brands",
                        "simple-line-icons",
                    ],
                    urls: ["assets/css/fonts.min.css"],
                },
                active: function ()
                {
                    sessionStorage.fonts = true;
                },
            });
        </script>

        <!-- CSS Files -->
        <link rel="stylesheet" href="assets/css/bootstrap.min.css" />
        <link rel="stylesheet" href="assets/css/plugins.min.css" />
        <link rel="stylesheet" href="assets/css/kaiadmin.min.css" />
        <link rel="stylesheet" href="assets/css/demo.css" />
        <link rel="stylesheet" href="css/dashboard-enhanced.css" />
        <link rel="stylesheet" href="css/natal.css" />
    </head>
    <body>
        <div class="wrapper">
            <!-- Sidebar -->
            <div class="sidebar" data-background-color="dark">
                <div class="sidebar-logo">
                    <div class="logo-header" data-background-color="dark">
                        <a href="index.php" class="logo" style="display:flex;align-items:center;gap:10px;text-decoration:none;line-height:1.2;padding:2px 0;">
                            <?php if (!empty($empresaLogo) && file_exists(__DIR__ . '/uploads/' . $empresaLogo)): ?>
                                <img src="uploads/<?= htmlspecialchars($empresaLogo) ?>" alt="Logo" style="height:32px;max-width:38px;object-fit:contain;border-radius:6px;background:#fff;padding:2px;box-shadow:0 1px 3px rgba(0,0,0,0.2);">
                            <?php endif; ?>
                            <div style="display:flex;flex-direction:column;align-items:flex-start;justify-content:center;overflow:hidden;">
                                <span style="font-size:14px;font-weight:700;color:#fff;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:145px;" title="<?= htmlspecialchars($empresaNome) ?>">
                                    <?= htmlspecialchars($empresaNome) ?>
                                </span>
                                <?php if ($empresaCnpjFormatado): ?>
                                <span style="font-size:10px;color:rgba(255,255,255,0.65);letter-spacing:0.3px;">
                                    <?= htmlspecialchars($empresaCnpjFormatado) ?>
                                </span>
                                <?php endif; ?>
                            </div>
                        </a>
                        <div class="nav-toggle">
                            <button class="btn btn-toggle toggle-sidebar">
                                <i class="gg-menu-right"></i>
                            </button>
                            <button class="btn btn-toggle sidenav-toggler">
                                <i class="gg-menu-left"></i>
                            </button>
                        </div>
                        <button class="topbar-toggler more">
                            <i class="gg-more-vertical-alt"></i>
                        </button>
                    </div>
                </div>
                <div class="sidebar-wrapper scrollbar scrollbar-inner">
                    <div class="sidebar-content">
                        <div class="user">
                            <div class="avatar-sm float-start me-2 natal-avatar-wrap">
                                <svg class="natal-santa-hat" viewBox="0 0 64 64" aria-hidden="true">
                                    <path d="M12 42 C16 18, 36 10, 52 24 C44 26, 40 34, 42 42 Z" fill="#dc2626"/>
                                    <path d="M10 42 C10 38, 44 38, 44 42 C44 47, 10 47, 10 42 Z" fill="#ffffff"/>
                                    <circle cx="52" cy="24" r="6" fill="#ffffff"/>
                                </svg>
                                <div class="avatar-title rounded-circle border border-white bg-primary text-white fw-bold">
                                    <?= strtoupper(substr($user['username'], 0, 1)) ?>
                                </div>
                            </div>
                            <div class="info">
                                <a data-bs-toggle="collapse" href="#collapseExample" aria-expanded="true">
                                    <span>
                                        <?= htmlspecialchars($user['username']) ?>
                                        <span class="user-level"><?= $user['isAdmin'] ? 'Administrador' : 'Operador' ?></span>
                                        <span class="caret"></span>
                                    </span>
                                </a>
                                <div class="clearfix"></div>
                                <div class="collapse" id="collapseExample">
                                    <ul class="nav">
                                        <li>
                                            <a href="#" data-bs-toggle="modal" data-bs-target="#modalMinhaConta">
                                                <span class="link-collapse"><i class="fas fa-user-cog me-2"></i>Minha Conta</span>
                                            </a>
                                        </li>
                                        <li>
                                            <a href="logout.php">
                                                <span class="link-collapse text-danger"><i class="fas fa-sign-out-alt me-2"></i>Sair do Sistema</span>
                                            </a>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                        <ul class="nav nav-secondary">
                            <?php if ($statusAssinatura['bloqueado']): ?>
                                <li class="nav-section">
                                    <span class="sidebar-mini-icon"><i class="fa fa-lock"></i></span>
                                    <h4 class="text-section text-danger">Acesso Bloqueado</h4>
                                </li>
                                <?php if (temPermissao('gerenciar_mensalidade')): ?>
                                    <li class="nav-item active">
                                        <a href="index.php?page=Mensalidade">
                                            <i class="fas <?= ($statusAssinatura['situacao'] === 'NAO_VINCULADO' || $statusAssinatura['situacao'] === 'CHAVE_INVALIDA') ? 'fa-key' : 'fa-crown' ?> text-danger"></i>
                                            <p><?= ($statusAssinatura['situacao'] === 'NAO_VINCULADO') ? 'Ativar Licença' : 'Minha Assinatura' ?></p>
                                            <span class="badge badge-danger">
                                                <?php
                                                    if ($statusAssinatura['situacao'] === 'NAO_VINCULADO') echo 'Ativar';
                                                    elseif ($statusAssinatura['situacao'] === 'CHAVE_INVALIDA') echo 'Chave';
                                                    else echo 'Suspensa';
                                                ?>
                                            </span>
                                        </a>
                                    </li>
                                <?php endif; ?>
                            <?php else: ?>
                            <?php if(temPermissao('ver_dashboard')): ?>
                                <li class="nav-section">
                                    <span class="sidebar-mini-icon"><i class="fa fa-ellipsis-h"></i></span>
                                    <h4 class="text-section">Dashboard</h4>
                                </li>
                                <li class="nav-item <?php echo ($page == 'Dashboard') ? 'active' : ''; ?>">
                                    <a href="index.php?page=Dashboard" >
                                        <i class="fas fa-chart-line"></i>
                                        <p>Visão Geral</p>
                                    </a>
                                </li>
                            <?php endif; ?>

                            <?php if(temPermissao('acessar_pdv') || temPermissao('listar_vendas')): ?>
                                <li class="nav-section">
                                    <span class="sidebar-mini-icon"><i class="fa fa-ellipsis-h"></i></span>
                                    <h4 class="text-section">Operacional</h4>
                                </li>
                                <?php if(temPermissao('acessar_pdv')): ?>
                                    <li class="nav-item <?php echo ($page == 'InicioPVD') ? 'active' : ''; ?>">
                                        <a href="index.php?page=InicioPVD">
                                            <i class="fas fa-dollar-sign"></i>
                                            <p>PDV</p>
                                        </a>
                                    </li>
                                <?php endif; ?>
                                <?php if(temPermissao('listar_vendas')): ?>
                                    <li class="nav-item <?php echo ($page == 'ListarVendas') ? 'active' : ''; ?>">
                                        <a data-bs-toggle="collapse" href="#sidebarVendas">
                                            <i class="fas fa-briefcase"></i>
                                            <p>Vendas</p>
                                            <span class="caret"></span>
                                        </a>
                                        <div class="collapse <?php echo ($page == 'ListarVendas') ? 'show' : ''; ?>" id="sidebarVendas">
                                             <ul class="nav nav-collapse">
                                                 <li>
                                                     <a href="index.php?page=ListarVendas&dia=<?=date('d');?>&mes=<?=date('m');?>&ano=<?=date('Y');?>">
                                                         <span class="sub-item">Relatório de Vendas</span>
                                                     </a>
                                                 </li>
                                             </ul>
                                         </div>
                                     </li>
                                 <?php endif; ?>
                             <?php endif; ?>

                             <?php if(temPermissao('listar_produtos') || temPermissao('listar_compras')): ?>
                                 <li class="nav-section">
                                     <span class="sidebar-mini-icon"><i class="fa fa-ellipsis-h"></i></span>
                                     <h4 class="text-section">Gestão de Estoque</h4>
                                 </li>
                                 <li class="nav-item <?php echo ($page == 'ListarProdutos' || $page == 'ListarCompras' || $page == 'AdicionarCompra') ? 'active' : ''; ?>">
                                     <a data-bs-toggle="collapse" href="#sidebarEstoque">
                                         <i class="fas fa-boxes"></i>
                                         <p>Mercadorias</p>
                                         <span class="caret"></span>
                                     </a>
                                     <div class="collapse <?php echo ($page == 'ListarProdutos' || $page == 'ListarCompras' || $page == 'AdicionarCompra') ? 'show' : ''; ?>" id="sidebarEstoque">
                                         <ul class="nav nav-collapse">
                                             <?php if(temPermissao('listar_produtos')): ?>
                                                 <li class="<?php echo ($page == 'ListarProdutos') ? 'active' : ''; ?>">
                                                     <a href="index.php?page=ListarProdutos">
                                                         <span class="sub-item">Catálogo de Produtos</span>
                                                     </a>
                                                 </li>
                                             <?php endif; ?>
                                             <?php if(temPermissao('listar_compras')): ?>
                                                 <li class="<?php echo ($page == 'ListarCompras' || $page == 'AdicionarCompra') ? 'active' : ''; ?>">
                                                     <a href="index.php?page=ListarCompras">
                                                         <span class="sub-item">Entradas / Compras</span>
                                                     </a>
                                                 </li>
                                             <?php endif; ?>
                                         </ul>
                                     </div>
                                 </li>
                             <?php endif; ?>

                             <?php if(temPermissao('listar_clientes') || temPermissao('listar_financeiro')): ?>
                                 <li class="nav-section">
                                     <span class="sidebar-mini-icon"><i class="fa fa-ellipsis-h"></i></span>
                                     <h4 class="text-section">Pessoas e Finanças</h4>
                                 </li>
                                 <?php if(temPermissao('listar_clientes')): ?>
                                     <li class="nav-item <?php echo ($page == 'ListarClientes') ? 'active' : ''; ?>">
                                         <a href="index.php?page=ListarClientes">
                                             <i class="fas fa-user-friends"></i>
                                             <p>Clientes</p>
                                         </a>
                                     </li>
                                 <?php endif; ?>
                                 <?php if(temPermissao('listar_financeiro')): ?>
                                     <li class="nav-item <?php echo ($page == 'ListarFinanceiro' || $page == 'ListarFechamentos' || $page == 'ListarTransferencias' || $page == 'ListarDespesasFixas' || $page == 'ListarTipoPagamento' || $page == 'ListarContas') ? 'active' : ''; ?>">
                                         <a data-bs-toggle="collapse" href="#financeiro">
                                             <i class="fas fa-wallet"></i>
                                             <p>Financeiro</p>
                                             <span class="caret"></span>
                                         </a>
                                         <div class="collapse <?php echo ($page == 'ListarFinanceiro' || $page == 'ListarFechamentos' || $page == 'ListarTransferencias' || $page == 'ListarDespesasFixas' || $page == 'ListarTipoPagamento' || $page == 'ListarContas') ? 'show' : ''; ?>" id="financeiro">
                                             <ul class="nav nav-collapse">
                                                 <li class="<?php echo ($page == 'ListarFinanceiro') ? 'active' : ''; ?>">
                                                     <a href="index.php?page=ListarFinanceiro">
                                                         <span class="sub-item">Fluxo de Caixa</span>
                                                     </a>
                                                 </li>
                                                 <li class="<?php echo ($page == 'ListarContas') ? 'active' : ''; ?>">
                                                     <a href="index.php?page=ListarContas">
                                                         <span class="sub-item">Minhas Contas</span>
                                                     </a>
                                                 </li>
                                                 <li class="<?php echo ($page == 'ListarTransferencias') ? 'active' : ''; ?>">
                                                     <a href="index.php?page=ListarTransferencias">
                                                         <span class="sub-item">Transferência entre Contas</span>
                                                     </a>
                                                 </li>
                                                 <li class="<?php echo ($page == 'ListarFechamentos') ? 'active' : ''; ?>">
                                                     <a href="index.php?page=ListarFechamentos">
                                                         <span class="sub-item">Fechamentos</span>
                                                     </a>
                                                 </li>
                                                 <li class="<?php echo ($page == 'ListarDespesasFixas') ? 'active' : ''; ?>">
                                                     <a href="index.php?page=ListarDespesasFixas">
                                                         <span class="sub-item">Despesas Fixas</span>
                                                     </a>
                                                 </li>
                                                 <li class="<?php echo ($page == 'ListarTipoPagamento') ? 'active' : ''; ?>">
                                                     <a href="index.php?page=ListarTipoPagamento">
                                                         <span class="sub-item">Config. Pagamentos</span>
                                                     </a>
                                                 </li>
                                             </ul>
                                         </div>
                                     </li>
                                 <?php endif; ?>
                             <?php endif; ?>

                             <?php if(temPermissao('listar_relatorios')): ?>
                                <li class="nav-item <?php echo ($page == 'ListarRelatorios') ? 'active' : ''; ?>">
                                    <a href="index.php?page=ListarRelatorios">
                                        <i class="fas fa-book"></i>
                                        <p>Relatórios</p>
                                    </a>
                                </li>
                             <?php endif; ?>

                             <?php if(temPermissao('gerenciar_mensalidade')): ?>
                                <li class="nav-item <?php echo ($page == 'Mensalidade') ? 'active' : ''; ?>">
                                    <a href="index.php?page=Mensalidade">
                                        <i class="fas fa-crown"></i>
                                        <p>Minha Assinatura</p>
                                        <?php if ($statusAssinatura['situacao'] === 'CHAVE_INVALIDA'): ?>
                                            <span class="badge badge-danger">Chave</span>
                                        <?php elseif ($statusAssinatura['situacao'] === 'BLOQUEADA'): ?>
                                            <span class="badge badge-danger">Suspensa</span>
                                        <?php elseif ($statusAssinatura['situacao'] === 'TOLERANCIA'): ?>
                                            <span class="badge badge-warning">Atraso</span>
                                        <?php elseif ($statusAssinatura['situacao'] === 'AVISO_VENCIMENTO'): ?>
                                            <span class="badge badge-info">Vence logo</span>
                                        <?php endif; ?>
                                    </a>
                                </li>
                             <?php endif; ?>

                             <?php if(temPermissao('gerenciar_sistema') || temPermissao('visualizar_backup')): ?>
                                <li class="nav-item <?php echo ($page == 'ListarEmpresa' || $page == 'ListarSalarios' || $page == 'ListarPerfis' || $page == 'ListarSistema' || $page == 'ListarBackups') ? 'active' : ''; ?>">
                                    <a data-bs-toggle="collapse" href="#sistema">
                                        <i class="fas fa-cog"></i>
                                        <p>Sistema</p>
                                        <span class="caret"></span>
                                    </a>
                                    <div class="collapse <?php echo ($page == 'ListarEmpresa' || $page == 'ListarSalarios' || $page == 'ListarPerfis' || $page == 'ListarBackups') ? 'show' : ''; ?>" id="sistema">
                                        <ul class="nav nav-collapse">
                                            <?php if(temPermissao('gerenciar_sistema')): ?>
                                            <li class="<?php echo ($page == 'ListarEmpresa') ? 'active' : ''; ?>">
                                                <a href="index.php?page=ListarEmpresa">
                                                    <span class="sub-item">Dados da Empresa</span>
                                                </a>
                                            </li>
                                            <li class="<?php echo ($page == 'ListarSalarios') ? 'active' : ''; ?>">
                                                <a href="index.php?page=ListarSalarios">
                                                    <span class="sub-item">Colaboradores</span>
                                                </a>
                                            </li>
                                            <li class="<?php echo ($page == 'ListarPerfis') ? 'active' : ''; ?>">
                                                <a href="index.php?page=ListarPerfis">
                                                    <span class="sub-item">Perfis e Permissões</span>
                                                </a>
                                            </li>
                                            <?php endif; ?>
                                            <?php if(temPermissao('visualizar_backup')): ?>
                                            <li class="<?php echo ($page == 'ListarBackups') ? 'active' : ''; ?>">
                                                <a href="index.php?page=ListarBackups">
                                                    <span class="sub-item">Backup</span>
                                                </a>
                                            </li>
                                            <?php endif; ?>
                                        </ul>
                                    </div>
                                </li>
                            <?php endif; ?>
                            <?php endif; ?>
                        </ul>
                    </div>
                </div>
            </div>
            <!-- End Sidebar -->

            <div class="main-panel">
                <div class="main-header">
                    <div class="main-header-logo">
                        <div class="logo-header" data-background-color="dark">
                            <a href="index.php" class="logo">
                                <img src="assets/img/testelogo.svg" alt="navbar brand" class="navbar-brand" height="20"/>
                            </a>
                            <div class="nav-toggle">
                                <button class="btn btn-toggle toggle-sidebar"><i class="gg-menu-right"></i></button>
                                <button class="btn btn-toggle sidenav-toggler"><i class="gg-menu-left"></i></button>
                            </div>
                            <button class="topbar-toggler more"><i class="gg-more-vertical-alt"></i></button>
                        </div>
                    </div>
                    <!-- TOPBAR REMOVED AS REQUESTED -->
                </div>
                <div class="container">
                    <div class="page-inner">
                        <?php
                            $page_permissions = [
                                'Dashboard' => 'ver_dashboard',
                                'InicioPVD' => 'acessar_pdv',
                                'ListarVendas' => 'listar_vendas',
                                'ListarProdutos' => 'listar_produtos',
                                'ListarClientes' => 'listar_clientes',
                                'ListarFinanceiro' => 'listar_financeiro',
                                'ListarTransferencias' => 'listar_financeiro',
                                'ListarFechamentos' => 'listar_financeiro',
                                'ListarDespesasFixas' => 'listar_financeiro',
                                'ListarTipoPagamento' => 'listar_financeiro',
                                'ListarContas' => 'listar_financeiro',
                                'ListarRelatorios' => 'listar_relatorios',
                                'ListarEmpresa' => 'gerenciar_sistema',
                                'ListarSalarios' => 'gerenciar_sistema',
                                'ListarPerfis' => 'gerenciar_sistema',
                                'ListarBackups' => 'visualizar_backup',
                                'ListarCompras' => 'listar_compras',
                                'AdicionarCompra' => 'lancar_compras',
                                'Mensalidade' => 'gerenciar_mensalidade'
                            ];

                            $active_page = !isset($_GET['page']) ? 'InicioPVD' : $page;

                            // Banner preventivo de vencimento ou tolerância (quando ainda não bloqueado)
                            if (!$statusAssinatura['bloqueado'] && $active_page !== 'Mensalidade' && in_array($statusAssinatura['situacao'], ['AVISO_VENCIMENTO', 'TOLERANCIA'], true)) {
                                $vencFmt = date('d/m/Y', strtotime($statusAssinatura['proximo_vencimento']));
                                if ($statusAssinatura['situacao'] === 'TOLERANCIA') {
                                    $alertClass = 'alert-danger';
                                    $alertMsg   = !empty($statusAssinatura['mensagem'])
                                        ? '<strong>Assinatura em atraso:</strong> ' . htmlspecialchars($statusAssinatura['mensagem'])
                                        : '<strong>Assinatura em atraso:</strong> venceu em ' . $vencFmt . '. Regularize em até <strong>' . (int)$statusAssinatura['dias_ate_bloqueio'] . ' dia(s)</strong> para evitar a suspensão do sistema.';
                                } else {
                                    $alertClass = 'alert-warning';
                                    $alertMsg   = '<strong>Lembrete de assinatura:</strong> sua mensalidade vence em <strong>' . $vencFmt . '</strong>.';
                                }
                                echo '<div class="alert ' . $alertClass . ' d-flex flex-wrap align-items-center justify-content-between gap-2 shadow-sm mb-3" role="alert">';
                                echo '<div><i class="fas fa-exclamation-circle me-2"></i>' . $alertMsg . '</div>';
                                if (temPermissao('gerenciar_mensalidade')) {
                                    echo '<a href="index.php?page=Mensalidade" class="btn btn-sm btn-dark fw-semibold"><i class="fas fa-qrcode me-1"></i>Minha Assinatura</a>';
                                }
                                echo '</div>';
                            }

                            // Bloqueio automático após término da tolerância ou chave revogada: libera apenas Minha Assinatura
                            if ($statusAssinatura['bloqueado'] && $active_page !== 'Mensalidade') {
                                if (temPermissao('gerenciar_mensalidade')) {
                                    $active_page = 'Mensalidade';
                                    $page = 'Mensalidade';
                                } else {
                                    if ($statusAssinatura['situacao'] === 'NAO_VINCULADO') {
                                        $tituloBloq = 'Sistema Aguardando Ativação';
                                    } elseif ($statusAssinatura['situacao'] === 'CHAVE_INVALIDA') {
                                        $tituloBloq = 'Licença Inválida ou Revogada';
                                    } else {
                                        $tituloBloq = 'Assinatura Temporariamente Suspensa';
                                    }
                                    $msgBloq = !empty($statusAssinatura['mensagem'])
                                        ? htmlspecialchars($statusAssinatura['mensagem']) . ' Solicite ao Administrador para regularizar na área Minha Assinatura.'
                                        : 'O acesso ao sistema está bloqueado até a ativação de uma chave válida. Solicite ao Administrador para regularizar na área Minha Assinatura.';
                                    echo '<div class="card border-danger shadow-sm mt-4"><div class="card-body text-center py-5">';
                                    echo '<i class="fas fa-lock fa-3x text-danger mb-3"></i>';
                                    echo '<h4 class="fw-bold text-danger">' . $tituloBloq . '</h4>';
                                    echo '<p class="text-muted mb-0">' . $msgBloq . '</p>';
                                    echo '</div></div>';
                                    $active_page = '__BLOQUEADO_OPERADOR__';
                                }
                            }

                            if ($active_page === '__BLOQUEADO_OPERADOR__') {
                                // Aviso já exibido acima
                            } elseif (isset($page_permissions[$active_page]) && !temPermissao($page_permissions[$active_page])) {
                                echo '<div class="alert alert-danger mt-4"><i class="fas fa-exclamation-triangle me-2"></i><b>Acesso Negado:</b> Você não tem permissão para acessar esta página.</div>';
                            } else {
                                if($active_page == 'InicioPVD') { include('pagePVD.php'); }
                                else if ($active_page == 'Dashboard') { include('pageDashboard.php'); }
                                else if ($active_page == 'ListarVendas') { include('pageListarVendas.php'); }
                                else if ($active_page == 'ListarProdutos') { include('pageListarProdutos.php'); }
                                else if ($active_page == 'ListarClientes') { include('pageListarClientes.php'); }
                                else if ($active_page == 'ListarFinanceiro') { include('pageListarFinanceiro.php'); }
                                else if ($active_page == 'ListarTransferencias') { include('pageListarTransferencias.php'); }
                                else if ($active_page == 'ListarFechamentos') { include('pageListarFechamentos.php'); }
                                else if ($active_page == 'ListarDespesasFixas') { include('pageListarDespesasFixas.php'); }
                                else if ($active_page == 'ListarSalarios') { include('pageListarSalarios.php'); }
                                else if ($active_page == 'ListarTipoPagamento') { include('pageListarTipoPagamento.php'); }
                                else if ($active_page == 'ListarContas') { include('pageListarContas.php'); }
                                else if ($active_page == 'ListarRelatorios') { include('pageListarRelatorios.php'); }
                                else if ($active_page == 'ListarEmpresa') { include('pageListarEmpresa.php'); }
                                else if ($active_page == 'ListarCompras') { include('pageListarCompras.php'); }
                                else if ($active_page == 'AdicionarCompra') { include('pageAdicionarCompra.php'); }
                                else if ($active_page == 'ListarPerfis') { include('pageListarPerfis.php'); }
                                else if ($active_page == 'ListarBackups') { include('pageListarBackups.php'); }
                                else if ($active_page == 'Mensalidade') { include('pageMensalidade.php'); }
                            }
                        ?>
                    </div>
                </div>

                <footer class="footer">
                    <div class="container-fluid d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div class="copyright">
                            <?=date('Y');?>, feito por <a href="https://netsolutions.com.br" target="_blank">NetSolutions</a>
                        </div>
                        <div class="natal-footer-badge">
                            <span class="natal-greeting"><span aria-hidden="true">&#127876;</span> Boas Festas!</span>
                            <button type="button" class="natal-toggle-btn" title="Ativar ou desativar decoração natalina">
                                <span aria-hidden="true">&#10052;</span> Clima de Natal: Ativo
                            </button>
                        </div>
                    </div>
                </footer>
            </div>
        </div>

        <!-- MODAL MINHA CONTA -->
        <div class="modal fade" id="modalMinhaConta" tabindex="-1" aria-labelledby="modalMinhaContaLabel" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="modalMinhaContaLabel">Minha Conta - Alterar Senha</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <form action="alterarSenha.php" method="POST">
                        <div class="modal-body">
                            <div class="form-group">
                                <label for="senha_atual">Senha Atual</label>
                                <input type="password" class="form-control" name="senha_atual" required>
                            </div>
                            <div class="form-group mt-2">
                                <label for="nova_senha">Nova Senha</label>
                                <input type="password" class="form-control" name="nova_senha" required>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fechar</button>
                            <button type="submit" class="btn btn-primary">Salvar Alterações</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- MODAL GLOBAL DE AVISOS E CONFIRMAÇÕES (Padrão Executivo) -->
        <div class="modal fade" id="atendeGlobalModal" tabindex="-1" aria-hidden="true" style="z-index: 1085;">
            <div class="modal-dialog modal-dialog-centered modal-sm" style="max-width: 410px;">
                <div class="modal-content border-0 shadow-lg" style="border-radius: 18px; overflow: hidden;">
                    <div class="modal-body p-4 text-center">
                        <div id="agmIconWrap" class="mx-auto mb-3 d-inline-flex align-items-center justify-content-center" style="width: 58px; height: 58px; border-radius: 16px; font-size: 1.5rem;">
                            <i id="agmIcon" class="fas fa-info-circle"></i>
                        </div>
                        <div id="agmBadgeWrap" class="mb-2 d-none">
                            <span id="agmBadge" class="kpi-pill kpi-pill--info"></span>
                        </div>
                        <h5 id="agmTitle" class="fw-bold text-dark mb-2" style="font-size: 1.1rem;">Aviso</h5>
                        <p id="agmMessage" class="text-muted mb-4" style="font-size: 0.9rem; line-height: 1.5;"></p>
                        <div id="agmFooter" class="d-flex justify-content-center gap-2">
                            <button type="button" id="agmBtnCancel" class="btn btn-light border fw-semibold px-4 rounded-pill d-none" data-bs-dismiss="modal">Cancelar</button>
                            <button type="button" id="agmBtnConfirm" class="btn btn-primary fw-semibold px-4 rounded-pill">Entendi</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!--   Core JS Files   -->
        <script src="assets/js/core/jquery-3.7.1.min.js"></script>
        <script src="assets/js/core/popper.min.js"></script>
        <script src="assets/js/core/bootstrap.min.js"></script>

        <script>
        (function () {
            const THEMES = {
                success: { bg: 'rgba(16, 185, 129, 0.14)', color: '#059669', icon: 'fa-check-circle', btn: 'btn-success', pill: 'kpi-pill--success' },
                warning: { bg: 'rgba(245, 158, 11, 0.15)', color: '#d97706', icon: 'fa-clock',        btn: 'btn-warning text-dark', pill: 'kpi-pill--warning' },
                danger:  { bg: 'rgba(239, 68, 68, 0.13)',  color: '#dc2626', icon: 'fa-exclamation-circle', btn: 'btn-danger', pill: 'kpi-pill--danger' },
                info:    { bg: 'rgba(37, 99, 235, 0.12)',  color: '#2563eb', icon: 'fa-info-circle',  btn: 'btn-primary', pill: 'kpi-pill--info' }
            };

            function abrirModalGlobal(opts) {
                return new Promise(function (resolve) {
                    const modalEl = document.getElementById('atendeGlobalModal');
                    if (!modalEl || typeof bootstrap === 'undefined') {
                        resolve(true);
                        return;
                    }
                    const cfg = Object.assign({
                        type: 'info',
                        title: 'Aviso',
                        message: '',
                        badge: '',
                        icon: '',
                        confirmText: 'Entendi',
                        cancelText: 'Cancelar',
                        showCancel: false
                    }, opts || {});

                    const theme = THEMES[cfg.type] || THEMES.info;
                    const iconWrap = document.getElementById('agmIconWrap');
                    const iconEl = document.getElementById('agmIcon');
                    const badgeWrap = document.getElementById('agmBadgeWrap');
                    const badgeEl = document.getElementById('agmBadge');
                    const titleEl = document.getElementById('agmTitle');
                    const msgEl = document.getElementById('agmMessage');
                    const btnCancel = document.getElementById('agmBtnCancel');
                    const btnConfirm = document.getElementById('agmBtnConfirm');

                    iconWrap.style.background = theme.bg;
                    iconWrap.style.color = theme.color;
                    iconEl.className = 'fas ' + (cfg.icon || theme.icon);

                    if (cfg.badge) {
                        badgeEl.className = 'kpi-pill ' + theme.pill;
                        badgeEl.textContent = cfg.badge;
                        badgeWrap.classList.remove('d-none');
                    } else {
                        badgeWrap.classList.add('d-none');
                    }

                    titleEl.textContent = cfg.title;
                    msgEl.textContent = cfg.message;

                    btnConfirm.className = 'btn fw-semibold px-4 rounded-pill ' + theme.btn;
                    btnConfirm.textContent = cfg.confirmText;

                    if (cfg.showCancel) {
                        btnCancel.textContent = cfg.cancelText;
                        btnCancel.classList.remove('d-none');
                    } else {
                        btnCancel.classList.add('d-none');
                    }

                    const bsModal = bootstrap.Modal.getOrCreateInstance(modalEl);
                    let settled = false;

                    function done(val) {
                        if (settled) return;
                        settled = true;
                        btnConfirm.removeEventListener('click', onConfirm);
                        modalEl.removeEventListener('hidden.bs.modal', onHidden);
                        resolve(val);
                    }
                    function onConfirm() {
                        done(true);
                        bsModal.hide();
                    }
                    function onHidden() {
                        done(false);
                    }

                    btnConfirm.addEventListener('click', onConfirm);
                    modalEl.addEventListener('hidden.bs.modal', onHidden);
                    bsModal.show();

                    // Garante backdrop acima de outro modal aberto (ex: Modal QR Code Pix)
                    setTimeout(function () {
                        const backdrops = document.querySelectorAll('.modal-backdrop');
                        if (backdrops.length > 1) {
                            backdrops[backdrops.length - 1].style.zIndex = '1080';
                        }
                    }, 10);
                });
            }

            window.atendeAlert = function (opts) {
                if (typeof opts === 'string') opts = { message: opts };
                return abrirModalGlobal(Object.assign({ showCancel: false, confirmText: 'Entendi' }, opts));
            };

            window.atendeConfirm = function (opts) {
                if (typeof opts === 'string') opts = { message: opts };
                return abrirModalGlobal(Object.assign({
                    type: 'warning',
                    title: 'Confirmar ação',
                    showCancel: true,
                    confirmText: 'Confirmar',
                    cancelText: 'Cancelar'
                }, opts));
            };
        })();
        </script>

        <!-- jQuery Scrollbar -->
        <script src="assets/js/plugin/jquery-scrollbar/jquery.scrollbar.min.js"></script>

        <!-- jQuery Sparkline -->
        <script src="assets/js/plugin/jquery.sparkline/jquery.sparkline.min.js"></script>
        <script src="assets/js/plugin/chart-circle/circles.min.js"></script>
        <script src="assets/js/plugin/datatables/datatables.min.js"></script>
        <script src="assets/js/plugin/bootstrap-notify/bootstrap-notify.min.js"></script>
        <script src="assets/js/plugin/jsvectormap/jsvectormap.min.js"></script>
        <script src="assets/js/plugin/jsvectormap/world-merc.js"></script>
        <script src="assets/js/plugin/sweetalert/sweetalert.min.js"></script>
        <script src="assets/js/kaiadmin.min.js"></script>
        <script src="assets/js/natal.js" defer></script>
        <?php
            if (!empty($statusAssinatura['pm_configurado'])
                && ($statusAssinatura['situacao'] ?? '') !== 'CHAVE_INVALIDA'
                && file_exists(__DIR__ . '/components/suporte_chat_widget.php')) {
                include __DIR__ . '/components/suporte_chat_widget.php';
            }
        ?>
    </body>
</html>
