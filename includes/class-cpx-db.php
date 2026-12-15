<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Persistência: tabelas {prefix}cpx_devices e {prefix}cpx_logs.
 *
 * Cada dispositivo guarda:
 *   lines  (JSON) [ {ext, display, label, auth_user, password, proxy, port, shared} ]
 *   keys   (JSON) [ {type: speed|blf, label, number} ]  -> teclas extras / discagem rápida
 *   extra  (texto) mpp/spa: CHAVE=VALOR ; sep: fragmento XML injetado em <device>
 */
final class CPX_DB {

	public static function devices() {
		global $wpdb;
		return $wpdb->prefix . 'cpx_devices';
	}

	public static function logs() {
		global $wpdb;
		return $wpdb->prefix . 'cpx_logs';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$d       = self::devices();
		$l       = self::logs();

		dbDelta( "CREATE TABLE {$d} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			mac char(12) NOT NULL,
			name varchar(120) NOT NULL DEFAULT '',
			series varchar(20) NOT NULL DEFAULT '',
			model varchar(20) NOT NULL DEFAULT '',
			mode varchar(8) NOT NULL DEFAULT 'sip',
			location varchar(120) NOT NULL DEFAULT '',
			firmware varchar(80) NOT NULL DEFAULT '',
			lines_json longtext NULL,
			keys_json longtext NULL,
			extra longtext NULL,
			enabled tinyint(1) NOT NULL DEFAULT 1,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			last_seen datetime NULL,
			last_ip varchar(45) NOT NULL DEFAULT '',
			last_file varchar(120) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			UNIQUE KEY mac (mac),
			KEY model (model)
		) {$charset};" );

		dbDelta( "CREATE TABLE {$l} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			ts datetime NOT NULL,
			ip varchar(45) NOT NULL DEFAULT '',
			file varchar(160) NOT NULL DEFAULT '',
			mac char(12) NOT NULL DEFAULT '',
			status smallint(5) unsigned NOT NULL DEFAULT 200,
			agent varchar(200) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY ts (ts),
			KEY mac (mac)
		) {$charset};" );

		update_option( 'cpx_db_version', CPX_DB_VERSION, false );
	}

	public static function maybe_upgrade() {
		if ( get_option( 'cpx_db_version' ) !== CPX_DB_VERSION ) {
			self::install();
		}
	}

	/* ------------------------------------------------------------ devices */

	private static function hydrate( $row ) {
		if ( ! $row ) {
			return null;
		}
		$row['lines'] = CPX_Util::json_array( $row['lines_json'] );
		$row['keys']  = CPX_Util::json_array( $row['keys_json'] );
		unset( $row['keys_json'], $row['lines_json'] );
		$row['enabled'] = (int) $row['enabled'];
		$row['id']      = (int) $row['id'];
		return $row;
	}

	public static function get( $id ) {
		global $wpdb;
		return self::hydrate( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::devices() . ' WHERE id = %d', $id ), ARRAY_A ) );
	}

	public static function get_by_mac( $mac ) {
		global $wpdb;
		return self::hydrate( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::devices() . ' WHERE mac = %s', $mac ), ARRAY_A ) );
	}

	/**
	 * @param array $args search, series, model, mode, enabled, orderby, order, limit, offset
	 */
	public static function query( array $args = array() ) {
		global $wpdb;
		$t     = self::devices();
		$where = array( '1=1' );
		$vals  = array();
		if ( ! empty( $args['search'] ) ) {
			$like    = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$mac_raw = '%' . $wpdb->esc_like( strtoupper( preg_replace( '/[^0-9A-Fa-f]/', '', $args['search'] ) ) ) . '%';
			$where[] = '(name LIKE %s OR location LIKE %s OR model LIKE %s OR mac LIKE %s OR lines_json LIKE %s)';
			array_push( $vals, $like, $like, $like, $mac_raw, $like );
		}
		foreach ( array( 'series', 'model', 'mode' ) as $f ) {
			if ( ! empty( $args[ $f ] ) ) {
				$where[] = "{$f} = %s";
				$vals[]  = $args[ $f ];
			}
		}
		if ( isset( $args['enabled'] ) && '' !== $args['enabled'] ) {
			$where[] = 'enabled = %d';
			$vals[]  = (int) $args['enabled'];
		}
		$sql_where = implode( ' AND ', $where );

		$orderable = array( 'id', 'mac', 'name', 'model', 'mode', 'last_seen', 'updated_at' );
		$orderby   = ( isset( $args['orderby'] ) && in_array( $args['orderby'], $orderable, true ) ) ? $args['orderby'] : 'id';
		$order     = ( isset( $args['order'] ) && 'asc' === strtolower( $args['order'] ) ) ? 'ASC' : 'DESC';
		$limit     = isset( $args['limit'] ) ? max( 1, (int) $args['limit'] ) : 0;
		$offset    = isset( $args['offset'] ) ? max( 0, (int) $args['offset'] ) : 0;

		$count_sql = "SELECT COUNT(*) FROM {$t} WHERE {$sql_where}";
		$sql       = "SELECT * FROM {$t} WHERE {$sql_where} ORDER BY {$orderby} {$order}";
		$sql_vals  = $vals;
		if ( $limit ) {
			$sql      .= ' LIMIT %d OFFSET %d';
			$sql_vals[] = $limit;
			$sql_vals[] = $offset;
		}
		$total = (int) ( $vals ? $wpdb->get_var( $wpdb->prepare( $count_sql, $vals ) ) : $wpdb->get_var( $count_sql ) );
		$rows  = $sql_vals ? $wpdb->get_results( $wpdb->prepare( $sql, $sql_vals ), ARRAY_A ) : $wpdb->get_results( $sql, ARRAY_A );

		return array(
			'total' => $total,
			'items' => array_map( array( __CLASS__, 'hydrate' ), (array) $rows ),
		);
	}

	public static function all_enabled() {
		$r = self::query( array( 'enabled' => 1, 'orderby' => 'name', 'order' => 'asc' ) );
		return $r['items'];
	}

	/**
	 * Valida e normaliza os dados vindos do formulário/CSV.
	 *
	 * @return array|WP_Error dados prontos para gravar
	 */
	public static function sanitize( array $in, $current_id = 0 ) {
		$mac = CPX_Util::normalize_mac( isset( $in['mac'] ) ? $in['mac'] : '' );
		if ( '' === $mac ) {
			return new WP_Error( 'mac', 'MAC inválido. Use 12 dígitos hexadecimais (ex.: 00:1B:2A:3C:4D:5E).' );
		}
		$model = isset( $in['model'] ) ? sanitize_text_field( $in['model'] ) : '';
		$spec  = CPX_Models::get( $model );
		if ( ! $spec ) {
			return new WP_Error( 'model', 'Modelo não suportado: ' . esc_html( $model ) );
		}
		$mode = isset( $in['mode'] ) && '' !== $in['mode'] ? sanitize_key( $in['mode'] ) : CPX_Models::default_mode( $model );
		if ( ! CPX_Models::supports_mode( $model, $mode ) ) {
			return new WP_Error( 'mode', sprintf( 'O modelo %s não suporta o modo "%s" (permitidos: %s).', $model, $mode, implode( ', ', $spec['modes'] ) ) );
		}

		$dup = self::get_by_mac( $mac );
		if ( $dup && (int) $dup['id'] !== (int) $current_id ) {
			return new WP_Error( 'dup', 'Já existe um dispositivo com o MAC ' . CPX_Util::format_mac( $mac ) . '.' );
		}

		// Linhas
		$lines = array();
		$raw   = isset( $in['lines'] ) && is_array( $in['lines'] ) ? $in['lines'] : array();
		foreach ( $raw as $ln ) {
			$ext = isset( $ln['ext'] ) ? trim( sanitize_text_field( $ln['ext'] ) ) : '';
			if ( '' === $ext ) {
				continue;
			}
			if ( count( $lines ) >= $spec['lines'] ) {
				return new WP_Error( 'lines', sprintf( 'O %s suporta no máximo %d linha(s).', $spec['label'], $spec['lines'] ) );
			}
			$port = isset( $ln['port'] ) && '' !== $ln['port'] ? (int) $ln['port'] : 0;
			if ( $port < 0 || $port > 65535 ) {
				return new WP_Error( 'port', 'Porta SIP inválida na linha ' . esc_html( $ext ) . '.' );
			}
			$lines[] = array(
				'ext'       => $ext,
				'display'   => isset( $ln['display'] ) ? sanitize_text_field( $ln['display'] ) : '',
				'label'     => isset( $ln['label'] ) ? sanitize_text_field( $ln['label'] ) : '',
				'auth_user' => isset( $ln['auth_user'] ) ? sanitize_text_field( $ln['auth_user'] ) : '',
				'password'  => isset( $ln['password'] ) ? trim( (string) $ln['password'] ) : '',
				'proxy'     => isset( $ln['proxy'] ) ? sanitize_text_field( $ln['proxy'] ) : '',
				'port'      => $port,
				'shared'    => ! empty( $ln['shared'] ) ? 1 : 0,
			);
		}

		// Teclas (speed dial / BLF)
		$keys = array();
		$rawk = isset( $in['keys'] ) && is_array( $in['keys'] ) ? $in['keys'] : array();
		foreach ( $rawk as $k ) {
			$num = isset( $k['number'] ) ? trim( sanitize_text_field( $k['number'] ) ) : '';
			if ( '' === $num ) {
				continue;
			}
			$type   = ( isset( $k['type'] ) && 'blf' === $k['type'] ) ? 'blf' : 'speed';
			$keys[] = array(
				'type'   => $type,
				'label'  => isset( $k['label'] ) ? sanitize_text_field( $k['label'] ) : $num,
				'number' => $num,
			);
		}

		// Extra
		$extra = isset( $in['extra'] ) ? trim( (string) $in['extra'] ) : '';
		$extra = CPX_Util::clean( $extra );
		if ( in_array( $mode, array( 'sccp', 'sip' ), true ) && '' !== $extra ) {
			$err = CPX_XML_Builder::validate_fragment( $extra );
			if ( is_wp_error( $err ) ) {
				return $err;
			}
		} elseif ( '' !== $extra ) {
			$extra = wp_kses( $extra, array() ); // flat-profile: apenas texto CHAVE=VALOR
		}

		return array(
			'mac'      => $mac,
			'name'     => isset( $in['name'] ) ? sanitize_text_field( $in['name'] ) : '',
			'series'   => $spec['series'],
			'model'    => $model,
			'mode'     => $mode,
			'location' => isset( $in['location'] ) ? sanitize_text_field( $in['location'] ) : '',
			'firmware' => isset( $in['firmware'] ) ? sanitize_text_field( $in['firmware'] ) : '',
			'lines'    => $lines,
			'keys'     => $keys,
			'extra'    => $extra,
			'enabled'  => ! empty( $in['enabled'] ) ? 1 : 0,
		);
	}

	/** Insere ou atualiza (por id). Retorna id ou WP_Error. */
	public static function save( array $clean, $id = 0 ) {
		global $wpdb;
		$row = array(
			'mac'        => $clean['mac'],
			'name'       => $clean['name'],
			'series'     => $clean['series'],
			'model'      => $clean['model'],
			'mode'       => $clean['mode'],
			'location'   => $clean['location'],
			'firmware'   => $clean['firmware'],
			'lines_json'  => wp_json_encode( $clean['lines'], JSON_UNESCAPED_UNICODE ),
			'keys_json'  => wp_json_encode( $clean['keys'], JSON_UNESCAPED_UNICODE ),
			'extra'      => $clean['extra'],
			'enabled'    => $clean['enabled'],
			'updated_at' => CPX_Util::now(),
		);
		if ( $id ) {
			$ok = $wpdb->update( self::devices(), $row, array( 'id' => (int) $id ) );
			if ( false === $ok ) {
				return new WP_Error( 'db', 'Erro ao atualizar: ' . $wpdb->last_error );
			}
			return (int) $id;
		}
		$row['created_at'] = CPX_Util::now();
		if ( ! $wpdb->insert( self::devices(), $row ) ) {
			return new WP_Error( 'db', 'Erro ao inserir: ' . $wpdb->last_error );
		}
		return (int) $wpdb->insert_id;
	}

	public static function delete( $id ) {
		global $wpdb;
		return false !== $wpdb->delete( self::devices(), array( 'id' => (int) $id ) );
	}

	public static function set_enabled( $id, $enabled ) {
		global $wpdb;
		return false !== $wpdb->update( self::devices(), array( 'enabled' => $enabled ? 1 : 0, 'updated_at' => CPX_Util::now() ), array( 'id' => (int) $id ) );
	}

	public static function touch( $mac, $ip, $file ) {
		global $wpdb;
		$wpdb->update(
			self::devices(),
			array( 'last_seen' => CPX_Util::now(), 'last_ip' => $ip, 'last_file' => substr( $file, 0, 120 ) ),
			array( 'mac' => $mac )
		);
	}

	public static function count_by_model( $model ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::devices() . ' WHERE model = %s', $model ) );
	}

	public static function counts_by_series() {
		global $wpdb;
		return (array) $wpdb->get_results( 'SELECT series, COUNT(*) AS n FROM ' . self::devices() . ' GROUP BY series ORDER BY n DESC', ARRAY_A );
	}

	/* --------------------------------------------------------------- logs */

	public static function log( $mac, $file, $status, $ip, $agent ) {
		global $wpdb;
		$wpdb->insert(
			self::logs(),
			array(
				'ts'     => CPX_Util::now(),
				'ip'     => substr( (string) $ip, 0, 45 ),
				'file'   => substr( (string) $file, 0, 160 ),
				'mac'    => (string) $mac,
				'status' => (int) $status,
				'agent'  => substr( (string) $agent, 0, 200 ),
			)
		);
	}

	public static function recent_logs( $limit = 50, $offset = 0, $only_errors = false ) {
		global $wpdb;
		$t     = self::logs();
		$where = $only_errors ? 'WHERE status >= 400' : '';
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t} {$where}" );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} {$where} ORDER BY id DESC LIMIT %d OFFSET %d", $limit, $offset ), ARRAY_A );
		return array( 'total' => $total, 'items' => (array) $rows );
	}

	public static function clear_logs() {
		global $wpdb;
		$wpdb->query( 'TRUNCATE TABLE ' . self::logs() );
	}

	public static function purge_logs() {
		global $wpdb;
		$days = (int) CPX_Settings::get( 'log_days' );
		if ( $days <= 0 ) {
			return;
		}
		$cut = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::logs() . ' WHERE ts < %s', $cut ) );
	}
}
