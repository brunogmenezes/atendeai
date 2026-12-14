<?php
/**
 * run_migration_mensalidades.php
 * Executa a criação das tabelas do módulo de Mensalidades (Efí Bank Pix)
 * e registra a permissão 'gerenciar_mensalidade'.
 *
 * Acesse uma vez pelo navegador: https://seudominio.com/run_migration_mensalidades.php
 * Remova este arquivo após executar em produção.
 */
require_once 'config.php';

try {
    $sqlFile = __DIR__ . '/migration_mensalidades.sql';
    if (!file_exists($sqlFile)) {
        throw new Exception('Arquivo migration_mensalidades.sql não encontrado.');
    }

    $sql = file_get_contents($sqlFile);
    $pdo->exec($sql);

    echo '<div style="font-family:Arial,sans-serif;padding:24px;background:#d1e7dd;color:#0f5132;border-radius:10px;max-width:560px;margin:40px auto;border:1px solid #badbcc;">';
    echo '<h3 style="margin-top:0;">✅ Migration de Mensalidades executada com sucesso!</h3>';
    echo '<p>As tabelas <strong>assinatura_config</strong> e <strong>mensalidades_pagamentos</strong> foram criadas e a permissão <strong>gerenciar_mensalidade</strong> foi registrada.</p>';
    echo '<p style="margin-bottom:0;"><strong>Próximo passo:</strong> coloque o certificado da Efí na pasta <code>certs/</code>, informe sua Chave Pix em <code>config_efi.php</code> e apague este arquivo <code>run_migration_mensalidades.php</code>.</p>';
    echo '</div>';
} catch (Throwable $e) {
    echo '<div style="font-family:Arial,sans-serif;padding:24px;background:#f8d7da;color:#842029;border-radius:10px;max-width:560px;margin:40px auto;border:1px solid #f5c2c7;">';
    echo '<h3 style="margin-top:0;">❌ Erro ao executar migration</h3>';
    echo '<p>' . htmlspecialchars($e->getMessage()) . '</p>';
    echo '</div>';
}
