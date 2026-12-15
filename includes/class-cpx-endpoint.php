<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Endpoint HTTP público:
 *   https://site/cisco-provision/SEP001122334455.cnf.xml
 *   https://site/cisco-provision/<token>/SEP001122334455.cnf.xml  (se token configurado)
 *   https://site/?cpx_file=SEP001122334455.cnf.xml&cpx_token=...  (fallback sem permalinks)
 */
final class CPX_Endpoint {

	const BASE = 'cisco-provision';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'add_rewrite' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'parse_request', array( __CLASS__, 'handle' ), 1 );
	}

	public static function add_rewrite() {
		add_rewrite_rule( '^' . self::BASE . '/(?:([A-Za-z0-9_-]{8,64})/)?([A-Za-z0-9._-]+)/?$', 'index.php?cpx_token=$matches[1]&cpx_file=$matches[2]', 'top' );
	}

	public static function query_vars( $vars ) {
		$vars[] = 'cpx_file';
		$vars[] = 'cpx_token';
		return $vars;
	}

	public static function dialplan_filename() {
		return 'dialplan.xml';
	}

	/** URL base de provisionamento (para exibir no painel). */
	public static function base_url() {
		$token = CPX_Settings::get( 'token' );
		$url   = home_url( '/' . self::BASE . '/' );
		return $token ? $url . rawurlencode( $token ) . '/' : $url;
	}

	public static function directory_url() {
		if ( ! CPX_Settings::get( 'directory_on' ) ) {
			return '';
		}
		return self::base_url() . 'directory.xml';
	}

	private static function respond( $status, $body, $content_type = 'text/plain; charset=utf-8' ) {
		status_header( $status );
		nocache_headers();
		header( 'Content-Type: ' . $content_type );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Length: ' . strlen( $body ) );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput -- XML/texto gerado e escapado via XMLWriter
		exit;
	}

	public static function handle( $wp ) {
		$file = isset( $wp->query_vars['cpx_file'] ) ? $wp->query_vars['cpx_file'] : '';
		if ( '' === $file ) {
			return;
		}
		$token = isset( $wp->query_vars['cpx_token'] ) ? $wp->query_vars['cpx_token'] : '';
		$file  = basename( preg_replace( '/[^A-Za-z0-9._-]/', '', $file ) );
		$ip    = CPX_Util::client_ip();
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$match = CPX_XML_Builder::match_filename( $file );
		$mac   = ( $match && isset( $match['mac'] ) ) ? $match['mac'] : '';
		$log   = (bool) CPX_Settings::get( 'log_requests' );

		$fail = function ( $status, $msg ) use ( $log, $mac, $file, $ip, $agent ) {
			if ( $log ) {
				CPX_DB::log( $mac, $file, $status, $ip, $agent );
			}
			self::respond( $status, $msg );
		};

		if ( ! CPX_Settings::get( 'endpoint_on' ) ) {
			$fail( 404, 'Not found' );
		}
		if ( ! in_array( $_SERVER['REQUEST_METHOD'], array( 'GET', 'HEAD' ), true ) ) {
			$fail( 405, 'Method not allowed' );
		}
		$allowed = trim( (string) CPX_Settings::get( 'allowed_ips' ) );
		if ( '' !== $allowed && ( '' === $ip || ! CPX_Util::ip_allowed( $ip, $allowed ) ) ) {
			$fail( 403, 'Forbidden' );
		}
		$need = (string) CPX_Settings::get( 'token' );
		if ( '' !== $need ) {
			if ( '' === $token && isset( $_GET['cpx_token'] ) ) {
				$token = sanitize_text_field( wp_unslash( $_GET['cpx_token'] ) );
			}
			if ( ! hash_equals( $need, (string) $token ) ) {
				$fail( 403, 'Forbidden' );
			}
		}
		if ( ! $match ) {
			$fail( 404, 'Not found' );
		}

		switch ( $match['type'] ) {
			case 'dialplan':
				$xml = CPX_XML_Builder::dialplan_xml();
				break;
			case 'directory':
				if ( ! CPX_Settings::get( 'directory_on' ) ) {
					$fail( 404, 'Not found' );
				}
				$page = isset( $_GET['page'] ) ? absint( $_GET['page'] ) : 1;
				$xml  = CPX_XML_Builder::directory_xml( $page );
				break;
			case 'default':
				$xml = CPX_XML_Builder::default_xml();
				break;
			default:
				$dev = CPX_DB::get_by_mac( $match['mac'] );
				if ( ! $dev || ! $dev['enabled'] ) {
					$fail( 404, 'Not found' );
				}
				// O nome pedido tem que corresponder ao modo do dispositivo (evita servir SEP p/ um SPA etc.)
				if ( CPX_XML_Builder::filename( $dev ) !== $file && 0 !== strcasecmp( CPX_XML_Builder::filename( $dev ), $file ) ) {
					$fail( 404, 'Not found' );
				}
				$xml = CPX_XML_Builder::for_device( $dev );
				CPX_DB::touch( $dev['mac'], $ip, $file );
		}

		if ( $log ) {
			CPX_DB::log( $mac, $file, 200, $ip, $agent );
		}
		self::respond( 200, 'HEAD' === $_SERVER['REQUEST_METHOD'] ? '' : $xml, 'text/xml; charset=utf-8' );
	}
}
