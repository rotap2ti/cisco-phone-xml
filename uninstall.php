<?php
/**
 * Desinstalação. Por segurança, os dados (dispositivos, senhas, logs) só são apagados
 * se, no wp-config.php, existir:  define( 'CPX_REMOVE_DATA', true );
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
wp_clear_scheduled_hook( 'cpx_purge_logs' );
if ( defined( 'CPX_REMOVE_DATA' ) && CPX_REMOVE_DATA ) {
	global $wpdb;
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}cpx_devices" ); // phpcs:ignore
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}cpx_logs" ); // phpcs:ignore
	delete_option( 'cpx_settings' );
	delete_option( 'cpx_db_version' );
}
