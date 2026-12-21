<?php
/**
 * Funções auxiliares do Catálogo Público de Modelos (WhatsApp)
 */

/**
 * Garante que a tabela produto_modelos exista (auto-migration segura e idempotente).
 */
function garantirTabelaProdutoModelos(PDO $pdo): void
{
    static $verificado = false;
    if ($verificado) {
        return;
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS produto_modelos (
            id SERIAL PRIMARY KEY,
            produto_id INTEGER NOT NULL REFERENCES produtos(id) ON DELETE CASCADE,
            titulo VARCHAR(120) DEFAULT NULL,
            imagem VARCHAR(255) NOT NULL,
            disponivel BOOLEAN NOT NULL DEFAULT TRUE,
            criado_em TIMESTAMP WITHOUT TIME ZONE DEFAULT CURRENT_TIMESTAMP
        )
    ");

    $pdo->exec("
        CREATE INDEX IF NOT EXISTS idx_produto_modelos_produto_disp
            ON produto_modelos (produto_id, disponivel)
    ");

    $verificado = true;
}

/**
 * Retorna a URL base absoluta do sistema (ex: https://atendeaicopia.netsolutions.com.br)
 */
function obterUrlBaseCatalogo(): string
{
    $isHttps = (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
        (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) ||
        (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
    );

    $scheme = $isHttps ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $scriptDir = dirname($_SERVER['SCRIPT_NAME'] ?? '/');
    $scriptDir = str_replace('\\', '/', $scriptDir);
    $scriptDir = rtrim($scriptDir, '/');

    return $scheme . '://' . $host . ($scriptDir === '' ? '' : $scriptDir);
}

/**
 * Formata telefone da empresa para uso com wa.me (adiciona DDI 55 se tiver 10 ou 11 dígitos).
 */
function formatarTelefoneWhatsApp(?string $telefone): string
{
    $digitos = preg_replace('/\D+/', '', (string)$telefone);
    if ($digitos === '') {
        return '';
    }
    if (strlen($digitos) === 10 || strlen($digitos) === 11) {
        return '55' . $digitos;
    }
    return $digitos;
}

/**
 * Retorna o rótulo amigável de um modelo (título customizado ou "Modelo #ID").
 */
function formatarTituloModelo(array $modelo): string
{
    $titulo = trim((string)($modelo['titulo'] ?? ''));
    if ($titulo !== '') {
        return $titulo;
    }
    return 'Modelo #' . (int)($modelo['id'] ?? 0);
}

/**
 * Conta total de modelos e modelos disponíveis para uma lista de IDs de produtos.
 *
 * @return array<int, array{total:int, disponiveis:int}>
 */
function contarModelosPorProdutos(PDO $pdo, array $produtoIds): array
{
    if (empty($produtoIds)) {
        return [];
    }

    garantirTabelaProdutoModelos($pdo);

    $ids = array_values(array_unique(array_map('intval', $produtoIds)));
    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    $sql = "
        SELECT
            produto_id,
            COUNT(*) AS total,
            SUM(CASE WHEN disponivel THEN 1 ELSE 0 END) AS disponiveis,
            (
                SELECT pm2.imagem
                FROM produto_modelos pm2
                WHERE pm2.produto_id = produto_modelos.produto_id
                  AND pm2.disponivel = TRUE
                ORDER BY pm2.id DESC
                LIMIT 1
            ) AS capa_disponivel
        FROM produto_modelos
        WHERE produto_id IN ($placeholders)
        GROUP BY produto_id
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($ids);

    $mapa = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $mapa[(int)$row['produto_id']] = [
            'total' => (int)$row['total'],
            'disponiveis' => (int)$row['disponiveis'],
            'capa' => !empty($row['capa_disponivel']) ? ('uploads/' . $row['capa_disponivel']) : null
        ];
    }

    return $mapa;
}

/**
 * Salva e otimiza (quando GD está disponível) uma foto enviada para o catálogo.
 * Retorna o caminho relativo a uploads/ (ex: "catalogo/modelo_15_6789abcd.jpg").
 *
 * @throws Exception
 */
function salvarFotoModelo(array $arquivo, int $produtoId): string
{
    if (($arquivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new Exception('Falha no upload de uma das imagens.');
    }

    $maxBytes = 8 * 1024 * 1024; // 8 MB
    if (($arquivo['size'] ?? 0) > $maxBytes) {
        throw new Exception('Imagem muito grande (máximo 8 MB por foto).');
    }

    $tmpName = $arquivo['tmp_name'];
    $imageInfo = @getimagesize($tmpName);
    if ($imageInfo === false) {
        throw new Exception('Arquivo enviado não é uma imagem válida.');
    }

    $mimeMap = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif'
    ];

    $mime = $imageInfo['mime'] ?? '';
    if (!isset($mimeMap[$mime])) {
        throw new Exception('Formato não suportado. Use JPG, PNG ou WEBP.');
    }

    $dirDestino = __DIR__ . '/uploads/catalogo';
    if (!is_dir($dirDestino) && !mkdir($dirDestino, 0755, true) && !is_dir($dirDestino)) {
        throw new Exception('Não foi possível criar o diretório de fotos do catálogo.');
    }

    $ext = $mimeMap[$mime];
    $nomeBase = 'modelo_' . $produtoId . '_' . bin2hex(random_bytes(6));

    // Otimiza/redimensiona com GD quando disponível (max 1400px, excelente para mobile e WhatsApp)
    $otimizado = false;
    $nomeArquivo = $nomeBase . '.' . $ext;
    $caminhoCompleto = $dirDestino . '/' . $nomeArquivo;

    if (function_exists('imagecreatetruecolor') && in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        $src = null;
        if ($mime === 'image/jpeg' && function_exists('imagecreatefromjpeg')) {
            $src = @imagecreatefromjpeg($tmpName);
            // Corrigir orientação EXIF de fotos de celular (iPhone/Android)
            if ($src && function_exists('exif_read_data')) {
                $exif = @exif_read_data($tmpName);
                $orientation = (int)($exif['Orientation'] ?? 1);
                if ($orientation === 3) {
                    $src = imagerotate($src, 180, 0);
                } elseif ($orientation === 6) {
                    $src = imagerotate($src, -90, 0);
                } elseif ($orientation === 8) {
                    $src = imagerotate($src, 90, 0);
                }
            }
        } elseif ($mime === 'image/png' && function_exists('imagecreatefrompng')) {
            $src = @imagecreatefrompng($tmpName);
        } elseif ($mime === 'image/webp' && function_exists('imagecreatefromwebp')) {
            $src = @imagecreatefromwebp($tmpName);
        }

        if ($src) {
            $origW = imagesx($src);
            $origH = imagesy($src);
            $maxDim = 1400;

            if ($origW > $maxDim || $origH > $maxDim) {
                $ratio = min($maxDim / $origW, $maxDim / $origH);
                $newW = max(1, (int)round($origW * $ratio));
                $newH = max(1, (int)round($origH * $ratio));
            } else {
                $newW = $origW;
                $newH = $origH;
            }

            $dst = imagecreatetruecolor($newW, $newH);
            // Fundo branco para evitar transparência preta caso converta para JPEG
            $white = imagecolorallocate($dst, 255, 255, 255);
            imagefilledrectangle($dst, 0, 0, $newW, $newH, $white);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $origW, $origH);

            // Salva sempre como JPG otimizado (menor peso e 100% compatível com preview og:image do WhatsApp!)
            $nomeArquivo = $nomeBase . '.jpg';
            $caminhoCompleto = $dirDestino . '/' . $nomeArquivo;
            if (imagejpeg($dst, $caminhoCompleto, 84)) {
                $otimizado = true;
            }

            imagedestroy($dst);
            imagedestroy($src);
        }
    }

    if (!$otimizado) {
        if (!move_uploaded_file($tmpName, $caminhoCompleto)) {
            throw new Exception('Erro ao salvar a imagem no servidor.');
        }
    }

    return 'catalogo/' . $nomeArquivo;
}

/**
 * Remove com segurança o arquivo físico de uma foto do catálogo.
 */
function removerArquivoModelo(?string $caminhoRelativo): void
{
    if (!$caminhoRelativo) {
        return;
    }
    $caminhoRelativo = ltrim($caminhoRelativo, '/');
    if (strpos($caminhoRelativo, 'catalogo/') !== 0 || strpos($caminhoRelativo, '..') !== false) {
        return;
    }
    $fullPath = __DIR__ . '/uploads/' . $caminhoRelativo;
    if (is_file($fullPath)) {
        @unlink($fullPath);
    }
}
