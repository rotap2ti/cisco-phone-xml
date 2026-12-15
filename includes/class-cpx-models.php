<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Catálogo dos modelos suportados.
 *
 * Modos de provisionamento:
 *   sccp -> SEP<MAC>.cnf.xml  (protocolo SCCP)
 *   sip  -> SEP<MAC>.cnf.xml  (protocolo SIP, firmware "CUCM/SIP")
 *   mpp  -> <mac>.xml         (firmware Multiplataforma, <flat-profile>)
 *   spa  -> spa<mac>.xml      (SPA300/SPA500, <flat-profile>)
 *
 * Flags: video, wifi, dect, legacy (formato de config antigo: o XML é gerado em
 * "melhor esforço" e precisa ser validado no firmware real).
 */
final class CPX_Models {

	const OPTION = 'cpx_models_custom';

	private static $cache = null;
	private static $base  = null;

	public static function mode_labels() {
		return array(
			'sccp' => 'SCCP (SEP<MAC>.cnf.xml)',
			'sip'  => 'SIP / CUCM-style (SEP<MAC>.cnf.xml)',
			'mpp'  => 'Multiplataforma MPP (flat-profile)',
			'spa'  => 'SPA (flat-profile)',
		);
	}

	/** Modelos de fábrica (tabela interna do plugin). */
	public static function base() {
		if ( null !== self::$base ) {
			return self::$base;
		}
		$ss = array( 'sccp', 'sip' );
		$sm = array( 'sip', 'mpp' );
		$ms = array( 'mpp', 'sip' );
		$rows = array(
			// série, modelo, modos, linhas, flags
			array( '9800', '9811', $ms, 4, 'v' ),
			array( '9800', '9841', $ms, 4, 'v' ),
			array( '9800', '9851', $ms, 10, 'v' ),
			array( '9800', '9861', $ms, 10, 'v' ),
			array( '9800', '9871', $ms, 16, 'v' ),
			array( '8800', '8811', $sm, 5, '' ),
			array( '8800', '8821', array( 'sip' ), 6, 'w' ),
			array( '8800', '8821-EX', array( 'sip' ), 6, 'w' ),
			array( '8800', '8832', $sm, 1, '' ),
			array( '8800', '8841', $sm, 5, 'v' ),
			array( '8800', '8845', $sm, 5, 'v' ),
			array( '8800', '8851', $sm, 10, 'v' ),
			array( '8800', '8851NR', $sm, 10, 'v' ),
			array( '8800', '8861', $sm, 10, 'v' ),
			array( '8800', '8865', $sm, 10, 'v' ),
			array( '8800', '8865NR', $sm, 10, 'v' ),
			array( '8800', '8875', $sm, 10, 'v' ),
			array( '7800', '7811', $sm, 1, '' ),
			array( '7800', '7821', $sm, 2, '' ),
			array( '7800', '7832', $sm, 1, '' ),
			array( '7800', '7841', $sm, 4, '' ),
			array( '7800', '7861', $sm, 16, '' ),
			array( '6800', '6821', $ms, 2, '' ),
			array( '6800', '6841', $ms, 4, '' ),
			array( '6800', '6851', $ms, 4, '' ),
			array( '6800', '6861', $ms, 4, '' ),
			array( '6800', '6871', $ms, 6, '' ),
			array( 'DECT', '6823', array( 'mpp' ), 2, 'd' ),
			array( 'DECT', '6825', array( 'mpp' ), 2, 'd' ),
			array( '7900', '7902G', array( 'sccp' ), 1, 'L' ),
			array( '7900', '7905G', $ss, 1, 'L' ),
			array( '7900', '7910', array( 'sccp' ), 1, 'L' ),
			array( '7900', '7911G', $ss, 1, '' ),
			array( '7900', '7912G', $ss, 1, 'L' ),
			array( '7900', '7920', array( 'sccp' ), 6, 'wL' ),
			array( '7900', '7921G', array( 'sccp' ), 6, 'w' ),
			array( '7900', '7925G', array( 'sccp' ), 6, 'w' ),
			array( '7900', '7931G', $ss, 24, '' ),
			array( '7900', '7935', array( 'sccp' ), 1, '' ),
			array( '7900', '7936', array( 'sccp' ), 1, '' ),
			array( '7900', '7937G', array( 'sccp' ), 1, '' ),
			array( '7900', '7940G', $ss, 2, '' ),
			array( '7900', '7941G', $ss, 2, '' ),
			array( '7900', '7942G', $ss, 2, '' ),
			array( '7900', '7945G', $ss, 2, '' ),
			array( '7900', '7960G', $ss, 6, '' ),
			array( '7900', '7961G', $ss, 6, '' ),
			array( '7900', '7962G', $ss, 6, '' ),
			array( '7900', '7965G', $ss, 6, '' ),
			array( '7900', '7970G', $ss, 8, '' ),
			array( '7900', '7971G', $ss, 8, '' ),
			array( '7900', '7985G', $ss, 1, 'v' ),
			array( '6900', '6901', $ss, 1, '' ),
			array( '6900', '6911', $ss, 1, '' ),
			array( '6900', '6921', $ss, 2, '' ),
			array( '6900', '6941', $ss, 4, '' ),
			array( '6900', '6945', $ss, 4, '' ),
			array( '6900', '6961', $ss, 12, '' ),
			array( '8900', '8941', $ss, 4, 'v' ),
			array( '8900', '8945', $ss, 4, 'v' ),
			array( '8900', '8961', $ss, 5, '' ),
			array( '9900', '9951', $ss, 5, 'v' ),
			array( '9900', '9971', $ss, 6, 'vw' ),
			array( '3900', '3911', $ss, 1, '' ),
			array( '3900', '3951', $ss, 1, '' ),
			array( 'SPA300', 'SPA301', array( 'spa' ), 1, '' ),
			array( 'SPA300', 'SPA303', array( 'spa' ), 3, '' ),
			array( 'SPA500', 'SPA501G', array( 'spa' ), 8, '' ),
			array( 'SPA500', 'SPA502G', array( 'spa' ), 1, '' ),
			array( 'SPA500', 'SPA504G', array( 'spa' ), 4, '' ),
			array( 'SPA500', 'SPA508G', array( 'spa' ), 8, '' ),
			array( 'SPA500', 'SPA509G', array( 'spa' ), 12, '' ),
			array( 'SPA500', 'SPA525G', array( 'spa' ), 5, 'w' ),
			array( 'SPA500', 'SPA525G2', array( 'spa' ), 5, 'w' ),
		);

		$out = array();
		foreach ( $rows as $r ) {
			list( $series, $model, $modes, $lines, $flags ) = $r;
			$out[ $model ] = array(
				'vendor' => 'Cisco',
				'series' => $series,
				'model'  => $model,
				'label'  => 'Cisco ' . $model,
				'modes'  => $modes,
				'lines'  => $lines,
				'video'  => false !== strpos( $flags, 'v' ),
				'wifi'   => false !== strpos( $flags, 'w' ),
				'dect'   => false !== strpos( $flags, 'd' ),
				'legacy' => false !== strpos( $flags, 'L' ),
			);
		}
		self::$base = $out;
		return $out;
	}

	/** Modelos cadastrados/alterados pelo usuário: chave => dados. */
	public static function custom() {
		$c = get_option( self::OPTION, array() );
		return is_array( $c ) ? $c : array();
	}

	/** Catálogo efetivo = fábrica + personalizados (novos) + ajustes de modelos de fábrica. */
	public static function all() {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$out = self::base();
		foreach ( $out as $k => $m ) {
			$out[ $k ]['source'] = 'builtin';
		}
		foreach ( self::custom() as $k => $c ) {
			if ( isset( $out[ $k ] ) ) {
				$out[ $k ] = array_merge( $out[ $k ], array(
					'series' => $c['series'], 'modes' => $c['modes'], 'lines' => $c['lines'],
					'video' => $c['video'], 'wifi' => $c['wifi'], 'dect' => $c['dect'], 'legacy' => $c['legacy'],
					'source' => 'modified',
				) );
			} else {
				$out[ $k ] = array(
					'vendor' => $c['vendor'], 'series' => $c['series'], 'model' => $k,
					'label'  => trim( $c['vendor'] . ' ' . $k ), 'modes' => $c['modes'], 'lines' => $c['lines'],
					'video'  => $c['video'], 'wifi' => $c['wifi'], 'dect' => $c['dect'], 'legacy' => $c['legacy'],
					'source' => 'custom',
				);
			}
		}
		self::$cache = $out;
		return $out;
	}

	public static function is_builtin( $key ) {
		return isset( self::base()[ $key ] );
	}

	/**
	 * Valida e grava um modelo (novo ou ajuste de um de fábrica).
	 *
	 * @return string|WP_Error chave gravada
	 */
	public static function save_custom( array $in, $original_key = '' ) {
		$key = isset( $in['model'] ) ? trim( (string) $in['model'] ) : '';
		if ( ! preg_match( '/^[A-Za-z0-9][A-Za-z0-9._-]{1,19}$/', $key ) ) {
			return new WP_Error( 'model', 'Nome do modelo inválido: use 2 a 20 letras, números, ponto, hífen ou _ (ex.: 8845, SPA525G2).' );
		}
		$builtin = self::is_builtin( $key );
		if ( '' !== $original_key && $original_key !== $key ) {
			return new WP_Error( 'model', 'O nome do modelo não pode ser alterado. Cadastre um novo e exclua o antigo.' );
		}
		if ( '' === $original_key && $builtin ) {
			return new WP_Error( 'model', 'O modelo ' . esc_html( $key ) . ' já existe no catálogo. Edite-o na lista.' );
		}
		$all = self::all();
		if ( '' === $original_key && isset( $all[ $key ] ) ) {
			return new WP_Error( 'model', 'Já existe um modelo com o nome ' . esc_html( $key ) . '.' );
		}
		$modes = array();
		foreach ( (array) ( isset( $in['modes'] ) ? $in['modes'] : array() ) as $m ) {
			if ( isset( self::mode_labels()[ $m ] ) ) {
				$modes[] = $m;
			}
		}
		$modes = array_values( array_unique( $modes ) );
		if ( ! $modes ) {
			return new WP_Error( 'model', 'Marque ao menos um modo de provisionamento.' );
		}
		$lines = isset( $in['lines'] ) ? (int) $in['lines'] : 0;
		if ( $lines < 1 || $lines > 64 ) {
			return new WP_Error( 'model', 'Número de linhas deve ficar entre 1 e 64.' );
		}
		$series = isset( $in['series'] ) ? trim( sanitize_text_field( $in['series'] ) ) : '';
		if ( '' === $series ) {
			return new WP_Error( 'model', 'Informe a série (ex.: 8800).' );
		}
		$custom         = self::custom();
		$custom[ $key ] = array(
			'vendor' => ( isset( $in['vendor'] ) && '' !== trim( $in['vendor'] ) ) ? sanitize_text_field( $in['vendor'] ) : 'Cisco',
			'series' => substr( $series, 0, 20 ),
			'modes'  => $modes,
			'lines'  => $lines,
			'video'  => ! empty( $in['video'] ),
			'wifi'   => ! empty( $in['wifi'] ),
			'dect'   => ! empty( $in['dect'] ),
			'legacy' => ! empty( $in['legacy'] ),
		);
		update_option( self::OPTION, $custom, false );
		self::$cache = null;
		return $key;
	}

	/** Remove um modelo personalizado ou desfaz o ajuste de um de fábrica. */
	public static function delete_custom( $key ) {
		$custom = self::custom();
		if ( ! isset( $custom[ $key ] ) ) {
			return false;
		}
		unset( $custom[ $key ] );
		update_option( self::OPTION, $custom, false );
		self::$cache = null;
		return true;
	}

	public static function get( $model ) {
		$all = self::all();
		return isset( $all[ $model ] ) ? $all[ $model ] : null;
	}

	public static function exists( $model ) {
		return null !== self::get( $model );
	}

	/** Série => [modelos] na ordem original. */
	public static function by_series() {
		$out = array();
		foreach ( self::all() as $m ) {
			$out[ $m['series'] ][] = $m;
		}
		return $out;
	}

	public static function default_mode( $model ) {
		$m = self::get( $model );
		return $m ? $m['modes'][0] : 'sip';
	}

	public static function supports_mode( $model, $mode ) {
		$m = self::get( $model );
		return $m && in_array( $mode, $m['modes'], true );
	}

	/** Lista simples para JS: model => {series, modes, lines, legacy}. */
	public static function for_js() {
		$out = array();
		foreach ( self::all() as $k => $m ) {
			$out[ $k ] = array(
				'series' => $m['series'],
				'label'  => $m['label'],
				'modes'  => $m['modes'],
				'lines'  => $m['lines'],
				'legacy' => $m['legacy'],
				'wifi'   => $m['wifi'],
			);
		}
		return $out;
	}
}
