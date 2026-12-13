<?php
// Remoção do plugin pelo painel: apaga os trechos, o histórico e os avisos temporários.
defined('WP_UNINSTALL_PLUGIN') || exit;
// The two distributions share signed records. Removing one must not erase the other's data.
$other = basename(__DIR__) === 'wp-opensnippets' ? 'csgs-trechos/csgs-trechos.php' : 'wp-opensnippets/wp-opensnippets.php';
if (is_file(WP_PLUGIN_DIR . '/' . $other)) {
    return;
}
delete_option('csgs_trechos');
delete_option('csgs_trechos_historico');
delete_transient('csgs_trechos_aviso');
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_csgs\_trechos\_%' OR option_name LIKE '\_transient\_timeout\_csgs\_trechos\_%'");
delete_metadata('user', 0, 'csgs_trechos_por_pagina', '', true);
// Com cache de objetos persistente (Redis), transients não ficam na tabela: apagar um a um, por usuário.
foreach (get_users(['fields' => 'ID', 'capability' => 'manage_options']) as $csgs_trechos_uid) {
    foreach (['import', 'avisos', 'rascunho', 'cache'] as $csgs_trechos_tipo) {
        delete_transient('csgs_trechos_' . $csgs_trechos_tipo . '_' . (int) $csgs_trechos_uid);
    }
}
