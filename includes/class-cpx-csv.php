<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Importação/exportação CSV (delimitador ; , ou TAB detectado automaticamente).
 *
 * Colunas: mac;modelo;modo;nome;local;firmware;ativo;ramal_1;display_1;usuario_auth_1;senha_1;rotulo_1;ramal_2;...
 * Cabeçalhos em português ou inglês (mac, model/modelo, mode/modo, name/nome, ...).
 */
final class CPX_CSV {

	const MAX_LINES = 16;

	private static function alias() {
		return array(
			'mac' => 'mac', 'modelo' => 'model', 'model' => 'model', 'modo' => 'mode', 'mode' => 'mode',
			'nome' => 'name', 'name' => 'name', 'local' => 'location', 'location' => 'location',
			'firmware' => 'firmware', 'ativo' => 'enabled', 'enabled' => 'enabled',
			'serie' => 'series', 'série' => 'series', 'series' => 'series', 'fabricante' => 'vendor',
		);
	}

	public static function headers() {
		$h = array( 'mac', 'modelo', 'modo', 'nome', 'local', 'firmware', 'ativo' );
		for ( $i = 1; $i <= self::MAX_LINES; $i++ ) {
			array_push( $h, "ramal_$i", "display_$i", "usuario_auth_$i", "senha_$i", "rotulo_$i" );
		}
		return $h;
	}

	/** Escapa células que o Excel interpretaria como fórmula (CSV injection). */
	private static function safe( $v ) {
		$v = (string) $v;
		if ( '' !== $v && in_array( $v[0], array( '=', '+', '-', '@' ), true ) && ! is_numeric( $v ) ) {
			return "'" . $v;
		}
		return $v;
	}

	private static function put( $fh, array $row ) {
		fputcsv( $fh, array_map( array( __CLASS__, 'safe' ), $row ), ';', '"', '\\' );
	}

	/** Envia o CSV de dispositivos para download e encerra. */
	public static function export_devices() {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="cisco-dispositivos-' . gmdate( 'Ymd-His' ) . '.csv"' );
		$fh = fopen( 'php://output', 'w' );
		fwrite( $fh, "\xEF\xBB\xBF" ); // BOM p/ Excel
		self::put( $fh, self::headers() );
		$r = CPX_DB::query( array( 'orderby' => 'id', 'order' => 'asc' ) );
		foreach ( $r['items'] as $d ) {
			$row = array( CPX_Util::format_mac( $d['mac'] ), $d['model'], $d['mode'], $d['name'], $d['location'], $d['firmware'], $d['enabled'] );
			for ( $i = 0; $i < self::MAX_LINES; $i++ ) {
				$ln = isset( $d['lines'][ $i ] ) ? $d['lines'][ $i ] : array();
				array_push( $row, isset( $ln['ext'] ) ? $ln['ext'] : '', isset( $ln['display'] ) ? $ln['display'] : '', isset( $ln['auth_user'] ) ? $ln['auth_user'] : '', isset( $ln['password'] ) ? $ln['password'] : '', isset( $ln['label'] ) ? $ln['label'] : '' );
			}
			self::put( $fh, $row );
		}
		fclose( $fh );
		exit;
	}

	/** Catálogo de modelos suportados (Fabricante;Série;Modelo). */
	public static function export_catalog() {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="cisco-modelos-suportados.csv"' );
		$fh = fopen( 'php://output', 'w' );
		fwrite( $fh, "\xEF\xBB\xBF" );
		self::put( $fh, array( 'Fabricante', 'Série', 'Modelo', 'Modos', 'Linhas' ) );
		foreach ( CPX_Models::all() as $m ) {
			self::put( $fh, array( $m['vendor'], $m['series'], $m['model'], implode( '/', $m['modes'] ), $m['lines'] ) );
		}
		fclose( $fh );
		exit;
	}

	/** Planilha modelo com uma linha de exemplo. */
	public static function export_template() {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="cisco-modelo-importacao.csv"' );
		$fh = fopen( 'php://output', 'w' );
		fwrite( $fh, "\xEF\xBB\xBF" );
		self::put( $fh, self::headers() );
		$ex = array( '00:1B:2A:3C:4D:5E', '8845', 'sip', 'Recepção', 'Matriz', '', '1', '1001', 'Recepção', '', 'senhaSegura', '1001' );
		self::put( $fh, $ex );
		fclose( $fh );
		exit;
	}

	/**
	 * Importa um arquivo CSV.
	 *
	 * @param string $path     arquivo temporário
	 * @param bool   $update   atualizar dispositivos existentes (mesmo MAC)
	 * @return array{created:int,updated:int,skipped:int,errors:string[]}
	 */
	public static function import( $path, $update = true ) {
		$res = array( 'created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => array() );
		$fh  = fopen( $path, 'r' );
		if ( ! $fh ) {
			$res['errors'][] = 'Não foi possível abrir o arquivo.';
			return $res;
		}
		$first = fgets( $fh );
		if ( false === $first ) {
			$res['errors'][] = 'Arquivo vazio.';
			fclose( $fh );
			return $res;
		}
		$first = preg_replace( '/^\xEF\xBB\xBF/', '', $first );
		$delim = CPX_Util::detect_delimiter( $first );
		$head  = str_getcsv( $first, $delim, '"', '\\' );
		$alias = self::alias();
		$map   = array(); // coluna => campo | array('line', n, campo)
		foreach ( $head as $i => $h ) {
			$h = strtolower( trim( $h ) );
			if ( isset( $alias[ $h ] ) ) {
				$map[ $i ] = $alias[ $h ];
			} elseif ( preg_match( '/^(ramal|ext|display|usuario_auth|auth|senha|password|rotulo|label)_(\d+)$/', $h, $m ) ) {
				$f = array( 'ramal' => 'ext', 'ext' => 'ext', 'display' => 'display', 'usuario_auth' => 'auth_user', 'auth' => 'auth_user', 'senha' => 'password', 'password' => 'password', 'rotulo' => 'label', 'label' => 'label' );
				$map[ $i ] = array( 'line', (int) $m[2], $f[ $m[1] ] );
			}
		}
		if ( ! in_array( 'mac', $map, true ) || ! in_array( 'model', $map, true ) ) {
			$res['errors'][] = 'Cabeçalho precisa ter ao menos as colunas "mac" e "modelo".';
			fclose( $fh );
			return $res;
		}

		$n = 1;
		while ( false !== ( $row = fgetcsv( $fh, 0, $delim, '"', '\\' ) ) ) {
			$n++;
			if ( 1 === count( $row ) && ( null === $row[0] || '' === trim( $row[0] ) ) ) {
				continue;
			}
			$in = array( 'lines' => array(), 'enabled' => 1 );
			foreach ( $map as $i => $f ) {
				$val = isset( $row[ $i ] ) ? trim( $row[ $i ] ) : '';
				// desfaz a proteção contra injeção ao reimportar um export nosso
				if ( '' !== $val && "'" === $val[0] && isset( $val[1] ) && in_array( $val[1], array( '=', '+', '-', '@' ), true ) ) {
					$val = substr( $val, 1 );
				}
				if ( is_array( $f ) ) {
					$in['lines'][ $f[1] ][ $f[2] ] = $val;
				} elseif ( 'enabled' === $f ) {
					$in['enabled'] = ( '' === $val ) ? 1 : ( CPX_Util::bool( $val ) ? 1 : 0 );
				} else {
					$in[ $f ] = $val;
				}
			}
			ksort( $in['lines'] );
			$in['lines'] = array_values( $in['lines'] );
			$in['model'] = isset( $in['model'] ) ? self::match_model( $in['model'] ) : '';

			$mac      = CPX_Util::normalize_mac( isset( $in['mac'] ) ? $in['mac'] : '' );
			$existing = $mac ? CPX_DB::get_by_mac( $mac ) : null;
			if ( $existing && ! $update ) {
				$res['skipped']++;
				continue;
			}
			$clean = CPX_DB::sanitize( $in, $existing ? $existing['id'] : 0 );
			if ( is_wp_error( $clean ) ) {
				$res['errors'][] = "Linha $n: " . $clean->get_error_message();
				continue;
			}
			if ( $existing ) {
				$clean['extra'] = $existing['extra']; // CSV não carrega campo extra; preserva o atual
				$clean['keys']  = $existing['keys'];
			}
			$id = CPX_DB::save( $clean, $existing ? $existing['id'] : 0 );
			if ( is_wp_error( $id ) ) {
				$res['errors'][] = "Linha $n: " . $id->get_error_message();
				continue;
			}
			$existing ? $res['updated']++ : $res['created']++;
			CPX_Publisher::maybe_auto( CPX_DB::get( $id ) );
		}
		fclose( $fh );
		return $res;
	}

	/** Aceita "8845", "Cisco 8845", "CP-8845", "cp8845", "SPA504G" etc. */
	private static function match_model( $raw ) {
		$raw = strtoupper( trim( $raw ) );
		$raw = preg_replace( '/^(CISCO|CP)[\s-]*/', '', $raw );
		$raw = preg_replace( '/^(CISCO|CP)[\s-]*/', '', $raw );
		foreach ( CPX_Models::all() as $k => $m ) {
			if ( strtoupper( $k ) === $raw ) {
				return $k;
			}
		}
		// "7960" -> "7960G"
		foreach ( CPX_Models::all() as $k => $m ) {
			if ( strtoupper( $k ) === $raw . 'G' ) {
				return $k;
			}
		}
		return $raw;
	}
}
