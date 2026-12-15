<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gerador de <flat-profile> para firmware Multiplataforma (6800/7800/8800/9800/DECT)
 * e para a linha SPA300/SPA500.
 *
 * Os nomes de parâmetros seguem o padrão Cisco: espaços viram "_" e o índice de
 * linha usa o sufixo "_N_" (ex.: <User_ID_1_>).
 */
final class CPX_XML_MPP {

	public static function build( array $dev ) {
		$params = self::params( $dev );

		$w = new XMLWriter();
		$w->openMemory();
		$w->setIndent( true );
		$w->setIndentString( '  ' );
		$w->startDocument( '1.0', 'UTF-8' );
		$w->startElement( 'flat-profile' );
		foreach ( $params as $name => $value ) {
			if ( ! preg_match( '/^[A-Za-z_][A-Za-z0-9_.-]*$/', (string) $name ) ) {
				continue; // nome de tag inválido: ignora em vez de gerar XML quebrado
			}
			$w->startElement( $name );
			$w->text( CPX_Util::clean( (string) $value ) );
			$w->endElement();
		}
		$w->endElement();
		$w->endDocument();
		return $w->outputMemory();
	}

	/** Retorna array ordenado nome => valor. */
	public static function params( array $dev ) {
		$s    = CPX_Settings::all();
		$spec = CPX_Models::get( $dev['model'] );
		$mpp  = ( 'mpp' === $dev['mode'] );
		$p    = array();

		$p['Station_Name']           = $dev['name'];
		$p['Primary_NTP_Server']     = $s['ntp_server'];
		$p['Time_Zone']              = $s['tz_mpp'];
		$p['Daylight_Saving_Time_Enable'] = 'no';
		if ( '' !== $s['admin_password'] ) {
			$p['Admin_Passwd'] = $s['admin_password'];
		}
		if ( $mpp ) {
			$p['Resync_Periodic']     = (int) $s['mpp_resync'];
			$p['Resync_On_Reset']     = 'Yes';
			$p['Resync_Random_Delay'] = 2;
			if ( $s['mpp_upgrade_rule'] ) {
				$p['Upgrade_Rule'] = $s['mpp_upgrade_rule'];
			}
			$p['Web_Server_Enable']   = $s['web_access'] ? 'Yes' : 'No';
			if ( '' !== $s['voice_vlan'] && ctype_digit( $s['voice_vlan'] ) ) {
				$p['Enable_VLAN']  = 'Yes';
				$p['VLAN_ID']      = (int) $s['voice_vlan'];
			}
			$p['Dial_Plan']       = self::dial_plan();
		} else {
			$p['Resync_Periodic']  = (int) $s['mpp_resync'];
			$p['Resync_On_Reset']  = 'Yes';
			$p['Dial_Plan_1_']     = self::dial_plan();
			if ( '' !== $s['voice_vlan'] && ctype_digit( $s['voice_vlan'] ) ) {
				$p['Enable_VLAN']  = 'Yes';
				$p['VLAN_ID']      = (int) $s['voice_vlan'];
			}
		}

		$transport = strtoupper( $s['transport'] );
		$max       = $spec ? $spec['lines'] : 1;
		$lines     = array_values( (array) $dev['lines'] );
		if ( count( $lines ) > $max ) {
			$lines = array_slice( $lines, 0, $max );
		}

		// Desabilita as linhas não usadas explicitamente (evita herdar config antiga).
		for ( $i = 1; $i <= $max; $i++ ) {
			$ln = isset( $lines[ $i - 1 ] ) ? $lines[ $i - 1 ] : null;
			if ( ! $ln ) {
				$p[ "Line_Enable_{$i}_" ] = 'No';
				continue;
			}
			$proxy = $ln['proxy'] ? $ln['proxy'] : $s['sip_server'];
			$port  = $ln['port'] ? (int) $ln['port'] : (int) $s['sip_port'];
			if ( $port && 5060 !== $port && false === strpos( $proxy, ':' ) ) {
				$proxy_value = $proxy . ':' . $port;
			} else {
				$proxy_value = $proxy;
			}
			$p[ "Line_Enable_{$i}_" ]      = 'Yes';
			$p[ "Proxy_{$i}_" ]            = $proxy_value;
			$p[ "Outbound_Proxy_{$i}_" ]   = $s['outbound_proxy'];
			$p[ "Alternate_Proxy_{$i}_" ]  = $s['backup_proxy'];
			$p[ "Display_Name_{$i}_" ]     = $ln['display'] ? $ln['display'] : $ln['ext'];
			$p[ "User_ID_{$i}_" ]          = $ln['ext'];
			$p[ "Password_{$i}_" ]         = $ln['password'];
			$p[ "Use_Auth_ID_{$i}_" ]      = $ln['auth_user'] ? 'Yes' : 'No';
			$p[ "Auth_ID_{$i}_" ]          = $ln['auth_user'];
			$p[ "Register_{$i}_" ]         = 'Yes';
			$p[ "Register_Expires_{$i}_" ] = (int) $s['register_expiry'];
			$p[ "SIP_Transport_{$i}_" ]    = $transport;
			$p[ "Short_Name_{$i}_" ]       = $ln['label'] ? $ln['label'] : $ln['ext'];
			$p[ "Mailbox_ID_{$i}_" ]       = $s['voicemail'];
			$p[ "Preferred_Codec_{$i}_" ]  = self::codec( $s['codec'] );
			$p[ "Use_Pref_Codec_Only_{$i}_" ] = 'No';
			$p[ "DTMF_Tx_Method_{$i}_" ]   = self::dtmf( $s['dtmf'] );
			$p[ "Share_Ext_{$i}_" ]        = ! empty( $ln['shared'] ) ? 'shared' : 'private';
		}

		// Teclas programáveis: ocupam as teclas de linha livres (após as linhas SIP usadas).
		// Extension_N_=Disabled libera a tecla N para Extended_Function_N_ (speed dial / BLF).
		$slot = count( $lines );
		foreach ( (array) $dev['keys'] as $key ) {
			if ( empty( $key['number'] ) ) {
				continue;
			}
			$slot++;
			if ( $slot > $max ) {
				break; // sem teclas livres neste modelo
			}
			$label = $key['label'] ? $key['label'] : $key['number'];
			$tgt   = $key['number'] . '@' . $s['sip_server'];
			$p[ "Extension_{$slot}_" ]         = 'Disabled';
			$p[ "Extended_Function_{$slot}_" ] = ( 'blf' === $key['type'] )
				? 'fnc=blf+sd+cp;sub=' . $tgt . ';nme=' . $label
				: 'fnc=sd;ext=' . $tgt . ';nme=' . $label;
			unset( $p[ "Line_Enable_{$slot}_" ] );
		}

		// Parâmetros globais (config do plugin) e depois os do dispositivo — o último vence.
		foreach ( CPX_Util::parse_kv( $s['mpp_extra'] ) as $name => $v ) {
			$p[ self::norm_name( $name ) ] = $v;
		}
		foreach ( CPX_Util::parse_kv( $dev['extra'] ) as $name => $v ) {
			$p[ self::norm_name( $name ) ] = $v;
		}

		return $p;
	}

	/** "Proxy 1" / "Proxy_1_" -> "Proxy_1_" */
	public static function norm_name( $name ) {
		$name = trim( $name );
		$name = preg_replace( '/[\s]+/', '_', $name );
		return $name;
	}

	/** String Dial_Plan vinda da aba Dialplan. */
	public static function dial_plan() {
		return CPX_Dialplan::mpp_string();
	}

	private static function codec( $c ) {
		$map = array( 'g711ulaw' => 'G711u', 'g711alaw' => 'G711a', 'g729' => 'G729a', 'none' => 'G711u' );
		return isset( $map[ $c ] ) ? $map[ $c ] : 'G711u';
	}

	private static function dtmf( $d ) {
		$map = array( 'avt' => 'AVT', 'avt_always' => 'AVT', 'inband' => 'InBand', 'none' => 'Auto' );
		return isset( $map[ $d ] ) ? $map[ $d ] : 'Auto';
	}
}
