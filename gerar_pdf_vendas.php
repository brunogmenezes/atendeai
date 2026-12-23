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

// Parâmetros opcionais: dia, mes, ano e limite
$dia    = isset($_GET['dia']) && is_numeric($_GET['dia']) && (int)$_GET['dia'] > 0 ? (int)$_GET['dia'] : null;
$mes    = isset($_GET['mes']) && is_numeric($_GET['mes']) && (int)$_GET['mes'] > 0 ? (int)$_GET['mes'] : null;
$ano    = isset($_GET['ano']) && is_numeric($_GET['ano']) && (int)$_GET['ano'] > 0 ? (int)$_GET['ano'] : null;
$limite = isset($_GET['limite']) && is_numeric($_GET['limite']) ? (int)$_GET['limite'] : 500;

$mesesNomes = [
    1 => 'Janeiro', 2 => 'Fevereiro', 3 => 'Março', 4 => 'Abril',
    5 => 'Maio', 6 => 'Junho', 7 => 'Julho', 8 => 'Agosto',
    9 => 'Setembro', 10 => 'Outubro', 11 => 'Novembro', 12 => 'Dezembro',
];

$eyebrow          = 'Relatório de Vendas';
$periodoSubtitulo = null;
$fileSuffix       = date('Y-m-d');

if ($ano && $mes && $dia && checkdate($mes, $dia, $ano)) {
    $startData = sprintf('%04d-%02d-%02d', $ano, $mes, $dia);
    $endData   = $startData;
    $ehHoje    = ($startData === date('Y-m-d'));
    $eyebrow   = $ehHoje ? 'Relatório de Vendas de Hoje' : 'Relatório Diário de Vendas';
    $periodoSubtitulo = date('d/m/Y', strtotime($startData)) . ($ehHoje ? ' (Hoje)' : '');
    $fileSuffix       = $startData;
} elseif ($ano && $mes && $mes >= 1 && $mes <= 12) {
    $startData = sprintf('%04d-%02d-01', $ano, $mes);
    $endData   = date('Y-m-t', strtotime($startData));
    $eyebrow   = 'Relatório Mensal de Vendas';
    $periodoSubtitulo = ($mesesNomes[$mes] ?? str_pad((string)$mes, 2, '0', STR_PAD_LEFT)) . ' / ' . $ano;
    $fileSuffix       = sprintf('%04d-%02d', $ano, $mes);
} elseif ($ano && $ano >= 2000 && $ano <= 2100) {
    $startData = sprintf('%04d-01-01', $ano);
    $endData   = sprintf('%04d-12-31', $ano);
    $eyebrow   = 'Relatório Anual de Vendas';
    $periodoSubtitulo = 'Ano ' . $ano . ' (01/01/' . $ano . ' a 31/12/' . $ano . ')';
    $fileSuffix       = (string)$ano;
} else {
    // Fallback seguro: últimos 30 dias
    $endData   = date('Y-m-d');
    $startData = date('Y-m-d', strtotime('-29 days'));
    $eyebrow   = 'Relatório de Vendas (Últimos 30 dias)';
}

$dados   = obterDadosRelatorioVendasPeriodo($pdo, $startData, $endData, $limite);
$pdfHtml = renderizarHtmlRelatorioVendasPeriodo($dados, $eyebrow, $periodoSubtitulo);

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
$dompdf->stream('relatorio_vendas_' . $fileSuffix . '.pdf', ['Attachment' => false]);
exit;
