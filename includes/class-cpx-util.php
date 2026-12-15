<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Funções utilitárias sem dependência do restante do plugin.
 */
final class CPX_Util {

	/** Normaliza um MAC para 12 hex maiúsculos. Retorna '' se inválido. */
	public static function normalize_mac( $raw ) {
		$hex = strtoupper( preg_replace( '/[^0-9A-Fa-f]/', '', (string) $raw ) );
		return strlen( $hex ) === 12 ? $hex : '';
	}

	public static function format_mac( $mac, $sep = ':' ) {
		return implode( $sep, str_split( (string) $mac, 2 ) );
	}

	/** Remove UTF-8 inválido e caracteres de controle proibidos em XML 1.0. */
	public static function clean( $s ) {
		$s = wp_check_invalid_utf8( (string) $s, true );
		return preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $s );
	}

	public static function bool( $v ) {
		return in_array( $v, array( true, 1, '1', 'yes', 'on', 'true', 'sim', 'y', 's' ), true )
			|| ( is_string( $v ) && in_array( strtolower( $v ), array( 'yes', 'on', 'true', 'sim', 'y', 's' ), true ) );
	}

	public static function json_array( $value ) {
		if ( is_array( $value ) ) {
			return $value;
		}
		$decoded = json_decode( (string) $value, true );
		return is_array( $decoded ) ? $decoded : array();
	}

	public static function now() {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/** Converte datetime UTC do banco para o fuso do WordPress. */
	public static function local_date( $utc ) {
		if ( empty( $utc ) || '0000-00-00 00:00:00' === $utc ) {
			return '—';
		}
		return get_date_from_gmt( $utc, 'd/m/Y H:i:s' );
	}

	/** IP do cliente. Só confia em X-Forwarded-For se a opção trust_proxy estiver ligada. */
	public static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '';
		if ( CPX_Settings::get( 'trust_proxy' ) && ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			$parts = explode( ',', (string) $_SERVER['HTTP_X_FORWARDED_FOR'] );
			$first = trim( $parts[0] );
			if ( filter_var( $first, FILTER_VALIDATE_IP ) ) {
				$ip = $first;
			}
		}
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/** Verifica se $ip pertence a algum item (IP ou CIDR, um por linha) de $list. */
	public static function ip_allowed( $ip, $list ) {
		$items = preg_split( '/[\s,;]+/', trim( (string) $list ), -1, PREG_SPLIT_NO_EMPTY );
		foreach ( $items as $item ) {
			if ( self::ip_in_cidr( $ip, $item ) ) {
				return true;
			}
		}
		return false;
	}

	public static function ip_in_cidr( $ip, $cidr ) {
		$ipb = @inet_pton( $ip );
		if ( false === $ipb ) {
			return false;
		}
		if ( false === strpos( $cidr, '/' ) ) {
			$cb = @inet_pton( $cidr );
			return false !== $cb && $cb === $ipb;
		}
		list( $subnet, $bits ) = explode( '/', $cidr, 2 );
		$sb = @inet_pton( $subnet );
		if ( false === $sb || strlen( $sb ) !== strlen( $ipb ) || ! ctype_digit( $bits ) ) {
			return false;
		}
		$bits = (int) $bits;
		if ( $bits > strlen( $ipb ) * 8 ) {
			return false;
		}
		$bytes = intdiv( $bits, 8 );
		$rem   = $bits % 8;
		if ( $bytes > 0 && substr( $ipb, 0, $bytes ) !== substr( $sb, 0, $bytes ) ) {
			return false;
		}
		if ( $rem > 0 ) {
			$mask = ( 0xFF << ( 8 - $rem ) ) & 0xFF;
			if ( ( ord( $ipb[ $bytes ] ) & $mask ) !== ( ord( $sb[ $bytes ] ) & $mask ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Converte um texto "CHAVE=VALOR" (uma por linha) em array.
	 * Linhas vazias e iniciadas por # ou ; são ignoradas.
	 */
	public static function parse_kv( $text ) {
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
			$line = trim( $line );
			if ( '' === $line || '#' === $line[0] || ';' === $line[0] || false === strpos( $line, '=' ) ) {
				continue;
			}
			list( $k, $v ) = array_map( 'trim', explode( '=', $line, 2 ) );
			if ( '' !== $k ) {
				$out[ $k ] = $v;
			}
		}
		return $out;
	}

	/** Detecta o delimitador (; , ou tab) da primeira linha de um CSV. */
	public static function detect_delimiter( $first_line ) {
		$best  = ';';
		$count = -1;
		foreach ( array( ';', ',', "\t" ) as $d ) {
			$c = substr_count( $first_line, $d );
			if ( $c > $count ) {
				$count = $c;
				$best  = $d;
			}
		}
		return $best;
	}
}
