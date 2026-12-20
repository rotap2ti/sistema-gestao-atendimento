<?php
/**
 * Desinstalação. Por padrão NÃO remove dados; só remove se o administrador
 * habilitou "remover dados ao desinstalar" nas Configurações técnicas.
 *
 * @package RPSGA
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

$settings_table = $wpdb->prefix . 'rpsga_settings';

// Se a tabela não existe, não há nada a decidir.
if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $settings_table ) ) ) {
	return;
}

$flag = $wpdb->get_var(
	$wpdb->prepare( "SELECT setting_value FROM {$settings_table} WHERE scope='global' AND scope_id=0 AND setting_key=%s", 'remove_data_on_uninstall' ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
);

if ( '1' !== (string) $flag ) {
	return;
}

foreach ( array( 'units', 'departments', 'counters', 'categories', 'sequences', 'tickets', 'queues', 'attendances', 'calls', 'panels', 'media', 'messages', 'settings', 'audit', 'telegram_logs', 'telegram_links', 'appointments', 'members' ) as $name ) {
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'rpsga_' . $name ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery
}

foreach ( array( 'rpsga_units', 'rpsga_departments', 'rpsga_counters' ) as $meta_key ) {
	delete_metadata( 'user', 0, $meta_key, '', true );
}

delete_option( 'rpsga_db_version' );
delete_option( 'rpsga_version' );

foreach ( array( 'rpsga_unit_admin', 'rpsga_manager', 'rpsga_supervisor', 'rpsga_attendant', 'rpsga_kiosk', 'rpsga_viewer' ) as $role ) {
	remove_role( $role );
}

$admin = get_role( 'administrator' );
if ( $admin ) {
	foreach ( array( 'rpsga_manage_all', 'rpsga_manage_unit', 'rpsga_manage_queue', 'rpsga_attend', 'rpsga_issue_ticket', 'rpsga_view_dashboard', 'rpsga_view_reports', 'rpsga_view_audit', 'rpsga_manage_settings' ) as $cap ) {
		$admin->remove_cap( $cap );
	}
}
