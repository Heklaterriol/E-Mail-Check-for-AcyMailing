<?php
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}
global $wpdb;
foreach (['echfam_results', 'echfam_whitelist', 'echfam_keys', 'echfam_log'] as $echfam_name) {
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $wpdb->prefix . $echfam_name)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}
foreach (['echfam_cleanup', 'echfam_scheduled_scan', 'echfam_scheduled_step'] as $echfam_hook) {
    wp_unschedule_hook($echfam_hook);
}
delete_option('echfam_settings');
delete_option('echfam_version');
delete_transient('echfam_error');
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query($wpdb->prepare(
    'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s',
    $wpdb->options,
    $wpdb->esc_like('_transient_echfam_dns_') . '%',
    $wpdb->esc_like('_transient_timeout_echfam_dns_') . '%'
));

// Eintrag, den AcyMailing für die Anmeldeprüfung in seiner eigenen Tabelle anlegt.
$echfam_table = $wpdb->prefix . 'acym_plugin';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($echfam_table))) === $echfam_table) {
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    $wpdb->delete($echfam_table, ['folder_name' => 'echfam']);
}
