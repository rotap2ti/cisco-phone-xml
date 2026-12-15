<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CPX_Settings {

	const OPTION = 'cpx_settings';

	private static $cache = null;

	public static function defaults() {
		return array(
			// Servidor SIP / PBX
			'sip_server'      => '',
			'sip_port'        => 5060,
			'transport'       => 'udp', // udp|tcp|tls
			'backup_proxy'    => '',
			'outbound_proxy'  => '',
			'register_expiry' => 3600,
			'voicemail'       => '*97',
			'ntp_server'      => 'pool.ntp.br',
			// Localização
			'tz_sep'          => 'E. South America Standard Time',
			'tz_mpp'          => 'GMT-03:00',
			'date_template'   => 'D/M/Y',
			'user_locale'     => 'portuguese_brazil',
			'lang_code'       => 'pt_BR',
			'network_locale'  => 'Brazil',
			// Telefone
			'admin_password'  => '',
			'phone_password'  => '',
			'web_access'      => 0,
			'settings_access' => 1,
			'voice_vlan'      => '',
			'codec'           => 'g711ulaw',
			'dtmf'            => 'avt',
			// Servidores de firmware / TFTP
			'load_server'     => '',
			'firmware_map'    => '',   // "8845=sip8845.14-3-1-0001-1" (uma por linha)
			'mpp_upgrade_rule'=> '',   // ex.: http://host/fw/sip88xx.14-3-1-0001-1.loads
			'mpp_resync'      => 3600,
			'mpp_extra'       => '',   // CHAVE=VALOR global para flat-profile
			// Arquivos
			'name_sep'        => 'SEP{MAC}.cnf.xml',
			'name_mpp'        => '{mac}.xml',
			'name_spa'        => 'spa{mac}.xml',
			// Diretório (CiscoIPPhoneDirectory)
			'directory_on'    => 1,
			// Publicação em disco (TFTP)
			'tftp_dir'        => '',
			'auto_publish'    => 0,
			// Segurança do endpoint HTTP
			'endpoint_on'     => 1,
			'token'           => '',
			'allowed_ips'     => '',
			'trust_proxy'     => 0,
			'log_requests'    => 1,
			'log_days'        => 30,
		);
	}

	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
		}
		return self::$cache;
	}

	public static function get( $key ) {
		$a = self::all();
		return isset( $a[ $key ] ) ? $a[ $key ] : null;
	}

	public static function save( array $input ) {
		$d   = self::defaults();
		$out = array();
		$txt = array( 'sip_server', 'backup_proxy', 'outbound_proxy', 'voicemail', 'ntp_server', 'tz_sep', 'tz_mpp', 'date_template', 'user_locale', 'lang_code', 'network_locale', 'load_server', 'codec', 'dtmf', 'admin_password', 'phone_password', 'voice_vlan', 'mpp_upgrade_rule' );
		foreach ( $txt as $k ) {
			$out[ $k ] = isset( $input[ $k ] ) ? sanitize_text_field( wp_unslash( $input[ $k ] ) ) : $d[ $k ];
		}
		$int = array( 'sip_port' => array( 1, 65535 ), 'register_expiry' => array( 60, 86400 ), 'mpp_resync' => array( 30, 604800 ), 'log_days' => array( 0, 3650 ), 'settings_access' => array( 0, 2 ) );
		foreach ( $int as $k => $r ) {
			$v         = isset( $input[ $k ] ) ? (int) $input[ $k ] : $d[ $k ];
			$out[ $k ] = max( $r[0], min( $r[1], $v ) );
		}
		$out['transport'] = ( isset( $input['transport'] ) && in_array( $input['transport'], array( 'udp', 'tcp', 'tls' ), true ) ) ? $input['transport'] : 'udp';
		foreach ( array( 'web_access', 'directory_on', 'auto_publish', 'endpoint_on', 'trust_proxy', 'log_requests' ) as $k ) {
			$out[ $k ] = empty( $input[ $k ] ) ? 0 : 1;
		}
		foreach ( array( 'firmware_map', 'mpp_extra', 'allowed_ips' ) as $k ) {
			$out[ $k ] = isset( $input[ $k ] ) ? sanitize_textarea_field( wp_unslash( $input[ $k ] ) ) : $d[ $k ];
		}
		// Padrões de nome de arquivo: só caracteres seguros e o token do MAC.
		foreach ( array( 'name_sep', 'name_mpp', 'name_spa' ) as $k ) {
			$v = isset( $input[ $k ] ) ? trim( wp_unslash( $input[ $k ] ) ) : '';
			$v = preg_replace( '/[^A-Za-z0-9._{}-]/', '', $v );
			if ( false === stripos( $v, '{mac}' ) || false !== strpos( $v, '..' ) ) {
				$v = $d[ $k ];
			}
			$out[ $k ] = $v;
		}
		$out['tftp_dir'] = isset( $input['tftp_dir'] ) ? rtrim( trim( wp_unslash( $input['tftp_dir'] ) ), "/\\" ) : '';
		$out['token']    = isset( $input['token'] ) ? preg_replace( '/[^A-Za-z0-9_-]/', '', wp_unslash( $input['token'] ) ) : '';

		// Preserva dados legados (migrados pela aba Dialplan na primeira leitura).
		$prev = get_option( self::OPTION, array() );
		foreach ( array( 'dialplan', 'dialplan_timeout' ) as $legacy ) {
			if ( is_array( $prev ) && isset( $prev[ $legacy ] ) ) {
				$out[ $legacy ] = $prev[ $legacy ];
			}
		}
		update_option( self::OPTION, $out, false );
		self::$cache = null;
		return self::all();
	}

	/** Gera um token aleatório seguro. */
	public static function new_token() {
		return wp_generate_password( 32, false, false );
	}

	/** Firmware padrão para um modelo (de firmware_map). */
	public static function firmware_for( $model ) {
		$map = CPX_Util::parse_kv( self::get( 'firmware_map' ) );
		return isset( $map[ $model ] ) ? $map[ $model ] : '';
	}

	/** Host efetivo do servidor de carga/TFTP. */
	public static function load_server() {
		$h = self::get( 'load_server' );
		return $h ? $h : self::get( 'sip_server' );
	}
}
