<?php
/**
 * Plugin Name:       Cisco IP Phone XML Provisioner
 * Plugin URI:        https://github.com/rotap2ti/cisco-phone-xml
 * Description:       Gera e serve os XMLs de provisionamento (SEP<MAC>.cnf.xml para SCCP/SIP e flat-profile para firmware multiplataforma) de telefones IP Cisco das séries 9800, 8800, 7800, 6800, DECT, 7900, 6900, 8900, 9900, 3900, SPA300 e SPA500.
 * Version:           1.1.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Rota Paralela
 * Author URI:        https://rotaparalela.com.br
 * License:           GPL-2.0-or-later
 * Text Domain:       cisco-phone-xml
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CPX_VERSION', '1.1.0' );
define( 'CPX_DB_VERSION', '1' );
define( 'CPX_FILE', __FILE__ );
define( 'CPX_DIR', plugin_dir_path( __FILE__ ) );
define( 'CPX_URL', plugin_dir_url( __FILE__ ) );

foreach ( array( 'util', 'models', 'settings', 'db', 'xml-sep', 'xml-mpp', 'dialplan', 'xml-builder', 'publisher', 'endpoint', 'csv' ) as $cpx_part ) {
	require_once CPX_DIR . 'includes/class-cpx-' . $cpx_part . '.php';
}
unset( $cpx_part );

if ( is_admin() ) {
	require_once CPX_DIR . 'includes/class-cpx-admin.php';
}

final class CPX_Plugin {

	/** Capacidades que os plugins de gestão de papéis podem atribuir. */
	public static function ensure_capabilities() {
		if ( 1 === (int) get_option( 'cpx_capabilities_version', 0 ) ) {
			return;
		}
	$administrator = get_role( 'administrator' );
	if ( $administrator ) {
		$administrator->add_cap( 'cpx_manage_cisco_phones' );
		$administrator->add_cap( 'cpx_manage_cisco_phone_settings' );
	}
	update_option( 'cpx_capabilities_version', 1, false );
	}

	public static function init() {
		self::ensure_capabilities();
		CPX_DB::maybe_upgrade();
		CPX_Endpoint::init();
		if ( is_admin() ) {
			CPX_Admin::init();
		}
		add_action( 'cpx_purge_logs', array( 'CPX_DB', 'purge_logs' ) );
	}

	public static function activate() {
		self::ensure_capabilities();
		CPX_DB::install();
		CPX_Endpoint::add_rewrite();
		flush_rewrite_rules();
		if ( ! wp_next_scheduled( 'cpx_purge_logs' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'cpx_purge_logs' );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( 'cpx_purge_logs' );
		flush_rewrite_rules();
	}
}

register_activation_hook( __FILE__, array( 'CPX_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'CPX_Plugin', 'deactivate' ) );
add_action( 'plugins_loaded', array( 'CPX_Plugin', 'init' ) );
