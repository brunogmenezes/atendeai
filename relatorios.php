<?php
ini_set('memory_limit', '512M');
require_once 'dompdf/dompdf/vendor/autoload.php';
include("config.php");
include("funcoes.php");
require_once 'auth.php';
verificarSessao();
session_write_close();

require_once 'relatorio_vendas_helper.php';

use Dompdf\Dompdf;
use Dompdf\Options;

// Validação de parâmetros
$tipo = isset($_GET['tipo']) && in_array($_GET['tipo'], ['estoque', 'financeiro-mensal', 'fluxo-caixa', 'retrospectiva'], true)
    ? $_GET['tipo']
    : null;
$startData = isset($_GET['start']) && strtotime($_GET['start']) ? $_GET['start'] : null;
$endData   = isset($_GET['end']) && strtotime($_GET['end']) ? $_GET['end'] : null;

if (!$tipo) {
    die('Tipo de relatório inválido.');
}

function emitirPdfExecutivo(string $pdfHtml, string $fileName): void
{
    $options = new Options();
    $options->set('isRemoteEnabled', false);
    $options->set('defaultFont', 'Helvetica');
    $options->set('isFontSubsettingEnabled', true);
    $options->set('dpi', 72);

    $dompdf = new Dompdf($options);
    $dompdf->loadHtml($pdfHtml);
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();

    $canvas = $dompdf->getCanvas();
    $font   = $dompdf->getFontMetrics()->getFont('Helvetica', 'normal');
    $canvas->page_text(505, 822, 'Página {PAGE_NUM} de {PAGE_COUNT}', $font, 8, [0.39, 0.45, 0.55]);

    header('Cache-Control: private, no-store, max-age=0');
    $dompdf->stream($fileName, ['Attachment' => false]);
    exit;
}

// =========================================================================
// 1. RELATÓRIO DE POSIÇÃO DE ESTOQUE ATUAL
// =========================================================================
if ($tipo === 'estoque') {
    $dados   = obterDadosRelatorioEstoque($pdo);
    $emp     = $dados['empresa'];
    $res     = $dados['resumo'];
    $atencao = $dados['produtos_atencao'];
    $prods   = $dados['produtos'];

    $empNome = htmlspecialchars($emp['nome']);
    $empCnpj = !empty($emp['cnpj']) ? (' &bull; CNPJ: ' . htmlspecialchars($emp['cnpj'])) : '';

    $pdfHtml = '<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<title>Posição de Estoque Atual</title>
<style>' . obterCssBasePdfExecutivo('#7c3aed') . '</style>
</head>
<body>
    <div class="hero">
        <table class="hero-tbl">
            <tr>
                <td style="width:60%;">
                    <div class="hero-eyebrow" style="color:#c4b5fd;">Posição de Estoque Atual</div>
                    <div class="hero-title">' . $empNome . '</div>
                    <div class="hero-sub">Inventário consolidado de ' . number_format($res['total_produtos'], 0, ',', '.') . ' produto(s)' . $empCnpj . '</div>
                    <div class="hero-sub">Emitido em ' . date('d/m/Y H:i') . '</div>
                </td>
                <td style="width:40%;">
                    <div class="hero-total-lbl">Valor em Estoque (Venda)</div>
                    <div class="hero-total">R$ ' . number_format($res['total_venda'], 2, ',', '.') . '</div>
                    <div class="hero-total-sub">Custo imobilizado: R$ ' . number_format($res['total_custo'], 2, ',', '.') . '</div>
                </td>
            </tr>
        </table>
    </div>

    <table class="kpi-grid">
        <tr>
            <td style="border-top-color:#7c3aed;">
                <div class="kpi-lbl">Itens em Estoque</div>
                <div class="kpi-val">' . number_format($res['total_itens'], 0, ',', '.') . ' un</div>
                <div class="kpi-sub">' . number_format($res['total_produtos'], 0, ',', '.') . ' produtos cadastrados</div>
            </td>
            <td style="border-top-color:#2563eb;">
                <div class="kpi-lbl">Capital em Custo</div>
                <div class="kpi-val">R$ ' . number_format($res['total_custo'], 2, ',', '.') . '</div>
                <div class="kpi-sub">Custo médio: R$ ' . number_format($res['media_custo'], 2, ',', '.') . '/un</div>
            </td>
            <td style="border-top-color:#10b981;">
                <div class="kpi-lbl">Lucro Potencial</div>
                <div class="kpi-val">R$ ' . number_format($res['lucro_potencial'], 2, ',', '.') . '</div>
                <div class="kpi-sub">Markup ' . number_format($res['margem_sobre_custo'], 1, ',', '.') . '% &bull; Margem ' . number_format($res['margem_sobre_venda'], 1, ',', '.') . '%</div>
            </td>
            <td style="border-top-color:' . (($res['qtd_esgotado'] + $res['qtd_critico']) > 0 ? '#f59e0b' : '#10b981') . ';">
                <div class="kpi-lbl">Alertas de Estoque</div>
                <div class="kpi-val' . (($res['qtd_esgotado'] + $res['qtd_critico']) > 0 ? ' text-amber' : ' text-green') . '">' . number_format($res['qtd_esgotado'] + $res['qtd_critico'], 0, ',', '.') . ' ' . (($res['qtd_esgotado'] + $res['qtd_critico']) === 1 ? 'produto' : 'produtos') . '</div>
                <div class="kpi-sub">' . number_format($res['qtd_esgotado'], 0, ',', '.') . ' zerado(s) &bull; ' . number_format($res['qtd_critico'], 0, ',', '.') . ' crítico(s)</div>
            </td>
        </tr>
    </table>

    <table class="two-col">
        <tr>
            <td>
                <div class="sec-title">Saúde do Estoque &amp; Médias</div>
                <table class="data">
                    <tbody>
                        <tr class="conc-row">
                            <td style="width:48%;"><strong>Estoque Normal</strong><div class="bar-bg" style="margin-top:2px;"><div class="bar-fg-green" style="width:' . round($res['pct_normal'], 1) . '%;"></div></div></td>
                            <td class="text-right fw-bold text-green">' . number_format($res['qtd_normal'], 0, ',', '.') . ' (' . number_format($res['pct_normal'], 1, ',', '.') . '%)</td>
                        </tr>
                        <tr class="conc-row">
                            <td><strong>Estoque Crítico</strong><div class="bar-bg" style="margin-top:2px;"><div class="bar-fg-amber" style="width:' . round($res['pct_critico'], 1) . '%;"></div></div></td>
                            <td class="text-right fw-bold text-amber">' . number_format($res['qtd_critico'], 0, ',', '.') . ' (' . number_format($res['pct_critico'], 1, ',', '.') . '%)</td>
                        </tr>
                        <tr class="conc-row">
                            <td><strong>Esgotado (Zerado)</strong><div class="bar-bg" style="margin-top:2px;"><div class="bar-fg-red" style="width:' . round($res['pct_esgotado'], 1) . '%;"></div></div></td>
                            <td class="text-right fw-bold text-red">' . number_format($res['qtd_esgotado'], 0, ',', '.') . ' (' . number_format($res['pct_esgotado'], 1, ',', '.') . '%)</td>
                        </tr>
                        <tr class="conc-row">
                            <td>Preço Médio de Venda</td>
                            <td class="text-right fw-bold">R$ ' . number_format($res['media_venda'], 2, ',', '.') . '</td>
                        </tr>
                        <tr class="conc-row">
                            <td>Lucro Médio por Unidade</td>
                            <td class="text-right fw-bold text-green">R$ ' . number_format($res['lucro_medio_unit'], 2, ',', '.') . '</td>
                        </tr>
                    </tbody>
                </table>
            </td>
            <td>
                <div class="sec-title">Prioridade de Reposição (Críticos / Zerados)</div>
                <table class="data">
                    <thead>
                        <tr>
                            <th>Produto</th>
                            <th class="text-center" style="width:18%;">Qtd</th>
                            <th class="text-center" style="width:22%;">Status</th>
                        </tr>
                    </thead>
                    <tbody>';

    if (empty($atencao)) {
        $pdfHtml .= '<tr><td colspan="3" class="text-center text-green" style="padding:10px;">Nenhum produto esgotado ou em nível crítico.</td></tr>';
    } else {
        foreach ($atencao as $pa) {
            $pill = $pa['status'] === 'esgotado'
                ? '<span class="pill pill-danger">Zerado</span>'
                : '<span class="pill pill-warn">Crítico</span>';
            $pdfHtml .= '<tr>
                <td>' . htmlspecialchars($pa['nome']) . '</td>
                <td class="text-center fw-bold">' . (int)$pa['quantidade'] . ' un</td>
                <td class="text-center">' . $pill . '</td>
            </tr>';
        }
    }

    $pdfHtml .= '</tbody>
                </table>
            </td>
        </tr>
    </table>

    <div class="sec-title">Inventário Completo (' . number_format($res['total_produtos'], 0, ',', '.') . ' produto(s))</div>
    <table class="list-fixed">
        <thead>
            <tr>
                <th class="text-center" style="width:8%;">ID</th>
                <th style="width:32%;">Produto</th>
                <th class="text-center" style="width:11%;">Status</th>
                <th class="text-center" style="width:9%;">Qtd</th>
                <th class="text-right" style="width:11%;">Custo Un.</th>
                <th class="text-right" style="width:11%;">Venda Un.</th>
                <th class="text-right" style="width:18%;">Total Venda</th>
            </tr>
        </thead>
        <tbody>';

    if (empty($prods)) {
        $pdfHtml .= '<tr><td colspan="7" class="text-center text-muted" style="padding:12px;">Nenhum produto cadastrado.</td></tr>';
    } else {
        $rowsBuf = [];
        foreach ($prods as $p) {
            if ($p['status'] === 'esgotado') {
                $pill = '<span class="pill pill-danger">Zerado</span>';
            } elseif ($p['status'] === 'critico') {
                $pill = '<span class="pill pill-warn">Crítico</span>';
            } else {
                $pill = '<span class="pill pill-ok">OK</span>';
            }

            $rowsBuf[] = '<tr>'
                . '<td class="text-center fw-bold">#' . (int)$p['id'] . '</td>'
                . '<td>' . htmlspecialchars($p['nome']) . '</td>'
                . '<td class="text-center">' . $pill . '</td>'
                . '<td class="text-center fw-bold">' . (int)$p['quantidade'] . '</td>'
                . '<td class="text-right">R$ ' . number_format($p['preco_custo'], 2, ',', '.') . '</td>'
                . '<td class="text-right">R$ ' . number_format($p['preco_venda'], 2, ',', '.') . '</td>'
                . '<td class="text-right fw-bold">R$ ' . number_format($p['valor_venda_total'], 2, ',', '.') . '</td>'
                . '</tr>';
        }
        $pdfHtml .= implode('', $rowsBuf);
        $pdfHtml .= '<tr class="row-total">
            <td colspan="3" class="text-right">TOTAIS DO INVENTÁRIO</td>
            <td class="text-center">' . number_format($res['total_itens'], 0, ',', '.') . '</td>
            <td class="text-right" colspan="2">Custo: R$ ' . number_format($res['total_custo'], 2, ',', '.') . '</td>
            <td class="text-right">R$ ' . number_format($res['total_venda'], 2, ',', '.') . '</td>
        </tr>';
    }

    $pdfHtml .= '</tbody>
    </table>

    <div class="footer-note">
        AtendeAí &bull; Posição de Estoque Atual &bull; Emitido em ' . date('d/m/Y H:i:s') . '
    </div>
</body>
</html>';

    emitirPdfExecutivo($pdfHtml, 'relatorio_estoque_' . date('Y-m-d') . '.pdf');
}

// =========================================================================
// 2. RELATÓRIO DE VENDAS POR PERÍODO (FINANCEIRO-MENSAL)
// =========================================================================
if ($tipo === 'financeiro-mensal') {
    $limiteParam = isset($_GET['limite']) && is_numeric($_GET['limite']) ? (int)$_GET['limite'] : 500;
    $dados       = obterDadosRelatorioVendasPeriodo($pdo, $startData, $endData, $limiteParam);
    $pdfHtml     = renderizarHtmlRelatorioVendasPeriodo($dados, 'Relatório de Vendas por Período');
    $fileName    = 'relatorio_vendas_' . $dados['periodo']['start_ymd'] . '_a_' . $dados['periodo']['end_ymd'] . '.pdf';

    emitirPdfExecutivo($pdfHtml, $fileName);
}

// =========================================================================
// 3. RELATÓRIO DE FLUXO DE CAIXA
// =========================================================================
if ($tipo === 'fluxo-caixa') {
    $dados  = obterDadosRelatorioFluxoCaixa($pdo, $startData, $endData);
    $emp    = $dados['empresa'];
    $per    = $dados['periodo'];
    $res    = $dados['resumo'];
    $comp   = $dados['comparativo'];
    $saidas = $dados['maiores_saidas'];
    $dias   = $dados['dias'];

    $empNome = htmlspecialchars($emp['nome']);
    $empCnpj = !empty($emp['cnpj']) ? (' &bull; CNPJ: ' . htmlspecialchars($emp['cnpj'])) : '';

    $compBadge = '';
    if ($comp['variacao_pct'] !== null) {
        $sinal = $comp['variacao_pct'] >= 0 ? '+' : '';
        $corC  = $comp['variacao_pct'] >= 0 ? '#059669' : '#dc2626';
        $compBadge = ' <span style="display:inline-block;padding:2px 7px;border-radius:10px;background:' . $corC . ';color:#ffffff;font-size:8.5px;font-weight:bold;">'
            . $sinal . number_format($comp['variacao_pct'], 1, ',', '.') . '% vs período ant.</span>';
    }

    $saldoCls  = $res['saldo_final'] >= 0 ? 'hero-total' : 'hero-total hero-total-neg';
    $melhorTxt = $res['melhor_dia']
        ? ($res['melhor_dia']['data_br'] . ' (R$ ' . number_format($res['melhor_dia']['saldo_dia'], 2, ',', '.') . ')')
        : 'Sem movimento';

    $pdfHtml = '<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<title>Fluxo de Caixa - ' . htmlspecialchars($per['start_br']) . ' a ' . htmlspecialchars($per['end_br']) . '</title>
<style>' . obterCssBasePdfExecutivo('#10b981') . '</style>
</head>
<body>
    <div class="hero">
        <table class="hero-tbl">
            <tr>
                <td style="width:60%;">
                    <div class="hero-eyebrow" style="color:#6ee7b7;">Relatório de Fluxo de Caixa' . $compBadge . '</div>
                    <div class="hero-title">' . $empNome . '</div>
                    <div class="hero-sub">Período: ' . htmlspecialchars($per['start_br']) . ' a ' . htmlspecialchars($per['end_br']) . ' (' . (int)$per['dias'] . ' dia' . ($per['dias'] > 1 ? 's' : '') . ')' . $empCnpj . '</div>
                    <div class="hero-sub">Emitido em ' . date('d/m/Y H:i') . '</div>
                </td>
                <td style="width:40%;">
                    <div class="hero-total-lbl">Saldo Líquido do Período</div>
                    <div class="' . $saldoCls . '">R$ ' . number_format($res['saldo_final'], 2, ',', '.') . '</div>
                    <div class="hero-total-sub">Taxa de sobra: ' . number_format($res['taxa_sobra'], 1, ',', '.') . '% das entradas</div>
                </td>
            </tr>
        </table>
    </div>

    <table class="kpi-grid">
        <tr>
            <td style="border-top-color:#10b981;">
                <div class="kpi-lbl">Total de Entradas</div>
                <div class="kpi-val text-green">R$ ' . number_format($res['total_entradas'], 2, ',', '.') . '</div>
                <div class="kpi-sub">Média/dia ativo: R$ ' . number_format($res['media_entradas_dia'], 2, ',', '.') . '</div>
            </td>
            <td style="border-top-color:#dc2626;">
                <div class="kpi-lbl">Total de Saídas</div>
                <div class="kpi-val text-red">R$ ' . number_format($res['total_saidas'], 2, ',', '.') . '</div>
                <div class="kpi-sub">Média/dia ativo: R$ ' . number_format($res['media_saidas_dia'], 2, ',', '.') . '</div>
            </td>
            <td style="border-top-color:#2563eb;">
                <div class="kpi-lbl">Vendas Diretas (PDV)</div>
                <div class="kpi-val">R$ ' . number_format($res['total_vendas'], 2, ',', '.') . '</div>
                <div class="kpi-sub">' . number_format($res['qtd_vendas'], 0, ',', '.') . ' vendas (' . number_format($res['pct_vendas_entr'], 1, ',', '.') . '% das entradas)</div>
            </td>
            <td style="border-top-color:#f59e0b;">
                <div class="kpi-lbl">Dias com Movimento</div>
                <div class="kpi-val">' . (int)$res['dias_com_movimento'] . ' dia(s)</div>
                <div class="kpi-sub">' . (int)$res['dias_positivos'] . ' positivo(s) &bull; ' . (int)$res['dias_negativos'] . ' negativo(s)</div>
            </td>
        </tr>
    </table>

    <table class="two-col">
        <tr>
            <td>
                <div class="sec-title">Composição do Fluxo</div>
                <table class="data">
                    <tbody>
                        <tr class="conc-row">
                            <td style="width:58%;">
                                <strong>Vendas Diretas (PDV)</strong>
                                <div class="bar-bg" style="margin-top:2px;"><div class="bar-fg" style="width:' . round($res['pct_vendas_entr'], 1) . '%;"></div></div>
                            </td>
                            <td class="text-right fw-bold">R$ ' . number_format($res['total_vendas'], 2, ',', '.') . ' <span class="text-muted">(' . number_format($res['pct_vendas_entr'], 1, ',', '.') . '%)</span></td>
                        </tr>
                        <tr class="conc-row">
                            <td>
                                <strong>Outras Entradas (Financeiro)</strong>
                                <div class="bar-bg" style="margin-top:2px;"><div class="bar-fg-green" style="width:' . round($res['pct_outras_entr'], 1) . '%;"></div></div>
                            </td>
                            <td class="text-right fw-bold">R$ ' . number_format($res['outras_entradas'], 2, ',', '.') . ' <span class="text-muted">(' . number_format($res['pct_outras_entr'], 1, ',', '.') . '%)</span></td>
                        </tr>
                        <tr class="conc-row">
                            <td><strong>Total de Entradas</strong></td>
                            <td class="text-right fw-bold text-green">R$ ' . number_format($res['total_entradas'], 2, ',', '.') . '</td>
                        </tr>
                        <tr class="conc-row">
                            <td>(-) Total de Saídas / Despesas</td>
                            <td class="text-right fw-bold text-red">R$ ' . number_format($res['total_saidas'], 2, ',', '.') . '</td>
                        </tr>
                        <tr class="conc-row conc-total">
                            <td>(=) Saldo Líquido do Período</td>
                            <td class="text-right ' . ($res['saldo_final'] >= 0 ? 'text-green' : 'text-red') . '">R$ ' . number_format($res['saldo_final'], 2, ',', '.') . '</td>
                        </tr>
                        <tr class="conc-row">
                            <td>Melhor Dia do Período</td>
                            <td class="text-right fw-bold">' . htmlspecialchars($melhorTxt) . '</td>
                        </tr>
                    </tbody>
                </table>
            </td>
            <td>
                <div class="sec-title">Maiores Saídas / Despesas do Período</div>
                <table class="data">
                    <thead>
                        <tr>
                            <th style="width:18%;">Data</th>
                            <th>Descrição</th>
                            <th class="text-right" style="width:26%;">Valor</th>
                        </tr>
                    </thead>
                    <tbody>';

    if (empty($saidas)) {
        $pdfHtml .= '<tr><td colspan="3" class="text-center text-muted" style="padding:10px;">Nenhuma saída registrada neste período.</td></tr>';
    } else {
        foreach ($saidas as $sd) {
            $pdfHtml .= '<tr>
                <td class="text-muted">' . htmlspecialchars($sd['data_br']) . '</td>
                <td>' . htmlspecialchars($sd['descricao']) . '</td>
                <td class="text-right fw-bold text-red">R$ ' . number_format($sd['valor'], 2, ',', '.') . '</td>
            </tr>';
        }
    }

    $pdfHtml .= '</tbody>
                </table>
            </td>
        </tr>
    </table>

    <div class="sec-title">Movimentação Diária Consolidada (' . count($dias) . ' dia(s) com movimento)</div>
    <table class="list-fixed">
        <thead>
            <tr>
                <th class="text-center" style="width:13%;">Data</th>
                <th class="text-right" style="width:15%;">Vendas PDV</th>
                <th class="text-right" style="width:14%;">Outras Entr.</th>
                <th class="text-right" style="width:14%;">Total Entr.</th>
                <th class="text-right" style="width:14%;">Saídas</th>
                <th class="text-right" style="width:15%;">Saldo Dia</th>
                <th class="text-right" style="width:15%;">Saldo Acum.</th>
            </tr>
        </thead>
        <tbody>';

    if (empty($dias)) {
        $pdfHtml .= '<tr><td colspan="7" class="text-center text-muted" style="padding:12px;">Nenhuma movimentação financeira encontrada no período informado.</td></tr>';
    } else {
        $rowsBuf = [];
        foreach ($dias as $d) {
            $clsDia  = $d['saldo_dia'] >= 0 ? 'text-green' : 'text-red';
            $clsAcum = $d['saldo_acumulado'] >= 0 ? 'text-green' : 'text-red';
            $rowsBuf[] = '<tr>'
                . '<td class="text-center fw-bold">' . htmlspecialchars($d['data_br']) . '</td>'
                . '<td class="text-right">R$ ' . number_format($d['vendas'], 2, ',', '.') . '</td>'
                . '<td class="text-right">R$ ' . number_format($d['outras_entradas'], 2, ',', '.') . '</td>'
                . '<td class="text-right fw-bold">R$ ' . number_format($d['total_entradas'], 2, ',', '.') . '</td>'
                . '<td class="text-right text-red">R$ ' . number_format($d['total_saidas'], 2, ',', '.') . '</td>'
                . '<td class="text-right fw-bold ' . $clsDia . '">R$ ' . number_format($d['saldo_dia'], 2, ',', '.') . '</td>'
                . '<td class="text-right fw-bold ' . $clsAcum . '">R$ ' . number_format($d['saldo_acumulado'], 2, ',', '.') . '</td>'
                . '</tr>';
        }
        $pdfHtml .= implode('', $rowsBuf);
        $pdfHtml .= '<tr class="row-total">
            <td class="text-center">TOTAL</td>
            <td class="text-right">R$ ' . number_format($res['total_vendas'], 2, ',', '.') . '</td>
            <td class="text-right">R$ ' . number_format($res['outras_entradas'], 2, ',', '.') . '</td>
            <td class="text-right">R$ ' . number_format($res['total_entradas'], 2, ',', '.') . '</td>
            <td class="text-right text-red">R$ ' . number_format($res['total_saidas'], 2, ',', '.') . '</td>
            <td class="text-right ' . ($res['saldo_final'] >= 0 ? 'text-green' : 'text-red') . '">R$ ' . number_format($res['saldo_final'], 2, ',', '.') . '</td>
            <td class="text-right ' . ($res['saldo_final'] >= 0 ? 'text-green' : 'text-red') . '">R$ ' . number_format($res['saldo_final'], 2, ',', '.') . '</td>
        </tr>';
    }

    $pdfHtml .= '</tbody>
    </table>

    <div class="footer-note">
        AtendeAí &bull; Fluxo de Caixa (' . htmlspecialchars($per['start_br']) . ' a ' . htmlspecialchars($per['end_br']) . ') &bull; Emitido em ' . date('d/m/Y H:i:s') . '
    </div>
</body>
</html>';

    emitirPdfExecutivo($pdfHtml, 'fluxo_caixa_' . $per['start_ymd'] . '_a_' . $per['end_ymd'] . '.pdf');
}

// =========================================================================
// 4. RELATÓRIO DE RETROSPECTIVA ANUAL
// =========================================================================
if ($tipo === 'retrospectiva') {
    require_once 'retrospectiva_helper.php';
    $anoParam = isset($_GET['ano']) && is_numeric($_GET['ano']) ? (int)$_GET['ano'] : (int)date('Y');
    $retro    = obterDadosRetrospectivaAnual($pdo, $anoParam);
    $res      = $retro['resumo'];
    $comp     = $retro['comparativo'];
    $melhorM  = $retro['melhor_mes'];
    $formaTop = $retro['forma_mais_aceita'];
    $empNome  = htmlspecialchars((string)($retro['empresa']['nome'] ?? 'Minha Empresa'));
    $empCnpj  = !empty($retro['empresa']['cnpj']) ? (' &bull; CNPJ: ' . htmlspecialchars((string)$retro['empresa']['cnpj'])) : '';

    $yoyBadge = '';
    if ($comp['variacao_pct'] !== null) {
        $sinal = $comp['variacao_pct'] >= 0 ? '+' : '';
        $corY  = $comp['variacao_pct'] >= 0 ? '#059669' : '#dc2626';
        $yoyBadge = ' <span style="display:inline-block;padding:2px 8px;border-radius:10px;background:' . $corY . ';color:#fff;font-size:8.5px;font-weight:bold;">'
            . $sinal . number_format($comp['variacao_pct'], 1, ',', '.') . '% vs ' . (int)$comp['ano_anterior'] . '</span>';
    }

    $pdfHtml = '<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<title>Retrospectiva ' . (int)$retro['ano'] . '</title>
<style>' . obterCssBasePdfExecutivo('#f59e0b') . '
    table.data tr.campeao td { background: #fef3c7 !important; font-weight: bold; }
    .bar-fg-gold { height: 6px; background: #f59e0b; border-radius: 3px; }
    .insight-card { background: #f8fafc; border: 1px solid #dbe4f0; border-left: 4px solid #f59e0b; border-radius: 6px; padding: 8px 10px; margin-bottom: 7px; font-size: 8.8px; }
</style>
</head>
<body>
    <div class="hero">
        <table class="hero-tbl">
            <tr>
                <td style="width:62%;">
                    <div class="hero-eyebrow" style="color:#fbbf24;">Retrospectiva Anual ' . (int)$retro['ano'] . $yoyBadge . '</div>
                    <div class="hero-title">' . $empNome . '</div>
                    <div class="hero-sub">Período analisado: ' . htmlspecialchars($retro['periodo_label']) . $empCnpj . '</div>
                    <div class="hero-sub">Emitido em ' . date('d/m/Y H:i') . '</div>
                </td>
                <td style="width:38%;">
                    <div class="hero-total-lbl">Faturamento Líquido</div>
                    <div class="hero-total">R$ ' . number_format($res['faturamento_liquido'], 2, ',', '.') . '</div>
                    <div class="hero-total-sub">Bruto: R$ ' . number_format($res['faturamento_bruto'], 2, ',', '.') . '</div>
                </td>
            </tr>
        </table>
    </div>

    <table class="kpi-grid">
        <tr>
            <td>
                <div class="kpi-lbl">Vendas Concluídas</div>
                <div class="kpi-val">' . number_format($res['total_vendas'], 0, ',', '.') . '</div>
                <div class="kpi-sub">' . number_format($res['total_itens'], 0, ',', '.') . ' itens (' . number_format($res['itens_por_venda'], 1, ',', '.') . '/venda)</div>
            </td>
            <td style="border-top-color:#10b981;">
                <div class="kpi-lbl">Ticket Médio</div>
                <div class="kpi-val">R$ ' . number_format($res['ticket_medio'], 2, ',', '.') . '</div>
                <div class="kpi-sub">Média diária: R$ ' . number_format($res['media_diaria'], 2, ',', '.') . '</div>
            </td>
            <td style="border-top-color:#f59e0b;">
                <div class="kpi-lbl">Mês Campeão</div>
                <div class="kpi-val">' . ($melhorM ? htmlspecialchars($melhorM['nome']) : '—') . '</div>
                <div class="kpi-sub">' . ($melhorM ? 'R$ ' . number_format($melhorM['faturamento'], 2, ',', '.') : 'Sem dados') . '</div>
            </td>
            <td style="border-top-color:#7c3aed;">
                <div class="kpi-lbl">Pagamento #1</div>
                <div class="kpi-val" style="font-size:12px;">' . ($formaTop ? htmlspecialchars($formaTop['forma']) : '—') . '</div>
                <div class="kpi-sub">' . ($formaTop ? number_format($formaTop['pct_valor'], 1, ',', '.') . '% do faturamento' : 'Sem dados') . '</div>
            </td>
        </tr>
    </table>

    <div class="sec-title">Faturamento Mês a Mês (' . (int)$retro['ano'] . ')</div>
    <table class="data">
        <thead>
            <tr>
                <th style="width:24%;">Mês</th>
                <th class="text-center" style="width:11%;">Vendas</th>
                <th class="text-right" style="width:17%;">Ticket Médio</th>
                <th class="text-right" style="width:18%;">Faturamento</th>
                <th class="text-right" style="width:10%;">% Ano</th>
                <th style="width:20%;">Proporção</th>
            </tr>
        </thead>
        <tbody>';

    foreach ($retro['mensal'] as $m) {
        $rowCls = $m['eh_campeao'] ? ' class="campeao"' : '';
        $barCls = $m['eh_campeao'] ? 'bar-fg-gold' : 'bar-fg';
        $badgeCampeao = $m['eh_campeao']
            ? ' <span style="display:inline-block;padding:1px 5px;border-radius:8px;background:#d97706;color:#ffffff;font-size:6.8px;font-weight:bold;text-transform:uppercase;vertical-align:middle;">Campeão</span>'
            : '';
        $pdfHtml .= '<tr' . $rowCls . '>
            <td>' . htmlspecialchars($m['nome']) . $badgeCampeao . '</td>
            <td class="text-center">' . number_format($m['qtd_vendas'], 0, ',', '.') . '</td>
            <td class="text-right">R$ ' . number_format($m['ticket_medio'], 2, ',', '.') . '</td>
            <td class="text-right">R$ ' . number_format($m['faturamento'], 2, ',', '.') . '</td>
            <td class="text-right">' . number_format($m['pct_total'], 1, ',', '.') . '%</td>
            <td><div class="bar-bg"><div class="' . $barCls . '" style="width:' . $m['pct_barra'] . '%;"></div></div></td>
        </tr>';
    }

    $pdfHtml .= '</tbody></table>

    <table class="two-col">
        <tr>
            <td>
                <div class="sec-title">Top 5 Produtos Mais Vendidos</div>
                <table class="data">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Produto</th>
                            <th class="text-center">Qtd</th>
                            <th class="text-right">Receita</th>
                        </tr>
                    </thead>
                    <tbody>';

    if (empty($retro['top_produtos'])) {
        $pdfHtml .= '<tr><td colspan="4" class="text-center text-muted">Sem vendas no período.</td></tr>';
    } else {
        foreach ($retro['top_produtos'] as $i => $tp) {
            $pdfHtml .= '<tr>
                <td><strong>' . ($i + 1) . 'º</strong></td>
                <td>' . htmlspecialchars($tp['nome']) . '</td>
                <td class="text-center"><strong>' . number_format($tp['qtd_vendida'], 0, ',', '.') . '</strong></td>
                <td class="text-right">R$ ' . number_format($tp['receita_gerada'], 2, ',', '.') . '</td>
            </tr>';
        }
    }

    $pdfHtml .= '</tbody></table>
            </td>
            <td>
                <div class="sec-title">Formas de Pagamento</div>
                <table class="data">
                    <thead>
                        <tr>
                            <th>Forma</th>
                            <th class="text-center">Vendas</th>
                            <th class="text-right">Total</th>
                            <th class="text-right">%</th>
                        </tr>
                    </thead>
                    <tbody>';

    if (empty($retro['formas_pagamento'])) {
        $pdfHtml .= '<tr><td colspan="4" class="text-center text-muted">Sem pagamentos no período.</td></tr>';
    } else {
        foreach ($retro['formas_pagamento'] as $i => $fp) {
            $rowCls = $i === 0 ? ' class="campeao"' : '';
            $pdfHtml .= '<tr' . $rowCls . '>
                <td>' . htmlspecialchars($fp['forma']) . '</td>
                <td class="text-center">' . number_format($fp['qtd_vendas'], 0, ',', '.') . '</td>
                <td class="text-right">R$ ' . number_format($fp['total_valor'], 2, ',', '.') . '</td>
                <td class="text-right">' . number_format($fp['pct_valor'], 1, ',', '.') . '%</td>
            </tr>';
        }
    }

    $pdfHtml .= '</tbody></table>
            </td>
        </tr>
    </table>

    <div class="sec-title">Destaques Estratégicos &amp; Equipe</div>
    <table class="two-col">
        <tr>
            <td>
                <div class="insight-card">
                    <strong>Dia Recorde de Vendas:</strong> '
                    . ($retro['dia_recorde']
                        ? htmlspecialchars($retro['dia_recorde']['dia_fmt']) . ' — R$ ' . number_format($retro['dia_recorde']['faturamento'], 2, ',', '.') . ' (' . $retro['dia_recorde']['qtd_vendas'] . ' vendas)'
                        : 'Sem registros') . '
                </div>
                <div class="insight-card" style="border-left-color:#2563eb;">
                    <strong>Dia da Semana Mais Forte:</strong> '
                    . ($retro['melhor_dia_semana']
                        ? htmlspecialchars($retro['melhor_dia_semana']['nome']) . ' — R$ ' . number_format($retro['melhor_dia_semana']['faturamento'], 2, ',', '.') . ' (' . $retro['melhor_dia_semana']['qtd_vendas'] . ' vendas)'
                        : 'Sem registros') . '
                </div>
                <div class="insight-card" style="border-left-color:#10b981;">
                    <strong>Lucro Bruto Estimado:</strong> R$ ' . number_format($res['lucro_estimado'], 2, ',', '.')
                    . ' (Margem ~' . number_format($res['margem_estimada'], 1, ',', '.') . '%)<br>
                    <strong>Estornos &amp; Descontos:</strong> R$ ' . number_format($res['valor_estornos'] + $res['total_descontos'], 2, ',', '.')
                    . ' (' . $res['total_estornos'] . ' estorno(s) &bull; Desc.: R$ ' . number_format($res['total_descontos'], 2, ',', '.') . ')
                </div>
            </td>
            <td>';

    if (!empty($retro['canais'])) {
        $pdfHtml .= '<div class="insight-card" style="border-left-color:#7c3aed;"><strong>Canais de Atendimento:</strong><br>';
        foreach ($retro['canais'] as $cn) {
            $pdfHtml .= htmlspecialchars($cn['nome']) . ': <strong>' . number_format($cn['pct'], 1, ',', '.') . '%</strong> (R$ ' . number_format($cn['faturamento'], 2, ',', '.') . ')<br>';
        }
        $pdfHtml .= '</div>';
    }

    if (!empty($retro['vendedores'])) {
        $pdfHtml .= '<table class="data"><thead><tr><th>Vendedor</th><th class="text-center">Vendas</th><th class="text-right">Faturamento</th></tr></thead><tbody>';
        foreach (array_slice($retro['vendedores'], 0, 5) as $idx => $vd) {
            $pdfHtml .= '<tr><td>' . ($idx + 1) . 'º ' . htmlspecialchars($vd['nome']) . '</td><td class="text-center">' . number_format($vd['qtd_vendas'], 0, ',', '.') . '</td><td class="text-right">R$ ' . number_format($vd['faturamento'], 2, ',', '.') . '</td></tr>';
        }
        $pdfHtml .= '</tbody></table>';
    }

    $pdfHtml .= '</td>
        </tr>
    </table>

    <div class="footer-note">
        AtendeAí &bull; Retrospectiva Anual ' . (int)$retro['ano'] . ' &bull; Emitido em ' . date('d/m/Y H:i:s') . '
    </div>
</body>
</html>';

    emitirPdfExecutivo($pdfHtml, 'retrospectiva_' . (int)$retro['ano'] . '.pdf');
}
