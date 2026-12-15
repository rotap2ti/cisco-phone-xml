<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CPX_Admin {

	const SLUG = 'cisco-phone-xml';
	// Capacidades próprias para que gerenciadores de papéis possam conceder
	// acesso ao plugin sem liberar as configurações gerais do WordPress.
	const CAP          = 'cpx_manage_cisco_phones';
	const SETTINGS_CAP = 'cpx_manage_cisco_phone_settings';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CPX_FILE ), array( __CLASS__, 'action_links' ) );

		foreach ( array( 'save_device', 'save_model', 'delete_model', 'save_dialplan', 'publish_dialplan', 'delete_device', 'toggle_device', 'bulk', 'save_settings', 'import', 'export', 'publish_all', 'clear_logs', 'download_xml', 'new_token' ) as $a ) {
			add_action( 'admin_post_cpx_' . $a, array( __CLASS__, 'do_' . $a ) );
		}
	}

	/* ----------------------------------------------------------- infra */

	public static function url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">Dispositivos</a>' );
		return $links;
	}

	public static function menu() {
		add_menu_page( 'Cisco Phones', 'Cisco Phones', self::CAP, self::SLUG, array( __CLASS__, 'render' ), 'dashicons-phone', 58 );
	}

	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'cpx-admin', CPX_URL . 'assets/admin.css', array(), CPX_VERSION );
		wp_enqueue_script( 'cpx-admin', CPX_URL . 'assets/admin.js', array( 'jquery' ), CPX_VERSION, true );
		wp_localize_script( 'cpx-admin', 'CPX', array(
			'models' => CPX_Models::for_js(),
			'modes'  => CPX_Models::mode_labels(),
			'i18n'   => array(
				'maxLines' => 'Limite de linhas deste modelo atingido.',
				'confirm'  => 'Confirma a exclusão?',
				'copied'   => 'Copiado!',
			),
		) );
	}

	private static function guard( $nonce_action, $capability = self::CAP ) {
		if ( ! current_user_can( $capability ) ) {
			wp_die( 'Sem permissão.', 403 );
		}
		check_admin_referer( $nonce_action );
	}

	private static function back( array $args = array(), $msg = '', $type = 'success' ) {
		if ( $msg ) {
			set_transient( 'cpx_notice_' . get_current_user_id(), array( 'm' => $msg, 't' => $type ), 60 );
		}
		wp_safe_redirect( self::url( $args ) );
		exit;
	}

	private static function notice() {
		$k = 'cpx_notice_' . get_current_user_id();
		$n = get_transient( $k );
		if ( $n ) {
			delete_transient( $k );
			printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $n['t'] ), wp_kses_post( $n['m'] ) );
		}
	}

	/* ---------------------------------------------------------- render */

	public static function render() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Sem permissão.', 403 );
		}
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'devices';
		$editing = ( 'edit' === $tab && ! empty( $_GET['id'] ) );
		$tabs    = array(
			'devices'  => 'Dispositivos',
			'edit'     => $editing ? 'Editar dispositivo' : 'Novo dispositivo',
			'models'   => 'Modelos',
			'dialplan' => 'Dialplan',
			'settings' => 'Configurações',
			'tools'    => 'Importar / Exportar',
			'logs'     => 'Logs',
			'help'     => 'Ajuda',
		);
		if ( ! current_user_can( self::SETTINGS_CAP ) ) {
			unset( $tabs['settings'] );
			if ( 'settings' === $tab ) {
				wp_die( 'Sem permissão para acessar as configurações do Cisco Phones.', 403 );
			}
		}
		if ( ! isset( $tabs[ $tab ] ) && 'preview' !== $tab ) {
			$tab = 'devices';
		}
		echo '<div class="wrap cpx-wrap"><h1 class="wp-heading-inline">Cisco IP Phone XML</h1><hr class="wp-header-end">';
		self::notice();
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $k => $label ) {
			$active = ( $tab === $k || ( 'preview' === $tab && 'devices' === $k ) ) ? ' nav-tab-active' : '';
			printf( '<a class="nav-tab%s" href="%s">%s</a>', esc_attr( $active ), esc_url( self::url( array( 'tab' => $k ) ) ), esc_html( $label ) );
		}
		echo '</nav>';
		$file = CPX_DIR . 'admin/views/' . ( 'preview' === $tab ? 'preview' : $tab ) . '.php';
		if ( is_readable( $file ) ) {
			include $file;
		}
		echo '</div>';
	}

	/* --------------------------------------------------------- devices */

	public static function do_save_device() {
		self::guard( 'cpx_save_device' );
		$id   = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$in   = isset( $_POST['dev'] ) && is_array( $_POST['dev'] ) ? wp_unslash( $_POST['dev'] ) : array();
		$in   = self::stash_form( $in );
		$old  = $id ? CPX_DB::get( $id ) : null;
		$data = CPX_DB::sanitize( $in, $id );
		if ( is_wp_error( $data ) ) {
			set_transient( 'cpx_form_' . get_current_user_id(), $in, 120 );
			self::back( array( 'tab' => 'edit', 'id' => $id, 'keep' => 1 ), $data->get_error_message(), 'error' );
		}
		// Senha em branco na edição = manter a atual (o campo nunca é preenchido de volta no HTML).
		// Casa pelo ramal (não pela posição), para não trocar senhas se uma linha for removida/reordenada.
		if ( $old ) {
			$pw = array();
			foreach ( $old['lines'] as $ol ) {
				$pw[ $ol['ext'] ] = $ol['password'];
			}
			foreach ( $data['lines'] as $i => $ln ) {
				if ( '' === $ln['password'] && isset( $pw[ $ln['ext'] ] ) ) {
					$data['lines'][ $i ]['password'] = $pw[ $ln['ext'] ];
				}
			}
		}
		$saved = CPX_DB::save( $data, $id );
		if ( is_wp_error( $saved ) ) {
			self::back( array( 'tab' => 'edit', 'id' => $id ), $saved->get_error_message(), 'error' );
		}
		$dev = CPX_DB::get( $saved );
		if ( $old && $old['mac'] !== $dev['mac'] || $old && CPX_XML_Builder::filename( $old ) !== CPX_XML_Builder::filename( $dev ) ) {
			CPX_Publisher::maybe_auto( $old, true );
		}
		CPX_Publisher::maybe_auto( $dev );
		self::back( array( 'tab' => 'devices' ), 'Dispositivo salvo: ' . esc_html( CPX_Util::format_mac( $dev['mac'] ) ) . '.' );
	}

	/** Reindexa linhas/teclas vindas do formulário e mantém só chaves esperadas. */
	private static function stash_form( array $in ) {
		foreach ( array( 'lines', 'keys' ) as $k ) {
			$in[ $k ] = isset( $in[ $k ] ) && is_array( $in[ $k ] ) ? array_values( $in[ $k ] ) : array();
		}
		return $in;
	}

	public static function do_delete_device() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		self::guard( 'cpx_delete_' . $id );
		$dev = CPX_DB::get( $id );
		if ( $dev ) {
			CPX_DB::delete( $id );
			CPX_Publisher::maybe_auto( $dev, true );
		}
		self::back( array(), 'Dispositivo excluído.' );
	}

	public static function do_toggle_device() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		self::guard( 'cpx_toggle_' . $id );
		$dev = CPX_DB::get( $id );
		if ( $dev ) {
			CPX_DB::set_enabled( $id, ! $dev['enabled'] );
			CPX_Publisher::maybe_auto( CPX_DB::get( $id ) );
		}
		self::back( array(), $dev ? ( $dev['enabled'] ? 'Dispositivo desativado.' : 'Dispositivo ativado.' ) : '' );
	}

	public static function do_bulk() {
		self::guard( 'cpx_bulk' );
		$action = isset( $_POST['bulk_action'] ) ? sanitize_key( $_POST['bulk_action'] ) : '';
		$ids    = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? array_map( 'absint', $_POST['ids'] ) : array();
		if ( ! $ids || ! $action ) {
			self::back( array(), 'Nenhum item/ação selecionado.', 'warning' );
		}
		$n = 0;
		foreach ( $ids as $id ) {
			$dev = CPX_DB::get( $id );
			if ( ! $dev ) {
				continue;
			}
			if ( 'delete' === $action ) {
				CPX_DB::delete( $id );
				CPX_Publisher::maybe_auto( $dev, true );
			} elseif ( 'enable' === $action || 'disable' === $action ) {
				CPX_DB::set_enabled( $id, 'enable' === $action );
				CPX_Publisher::maybe_auto( CPX_DB::get( $id ) );
			} elseif ( 'publish' === $action ) {
				$r = CPX_Publisher::publish_device( $dev );
				if ( is_wp_error( $r ) ) {
					self::back( array(), $r->get_error_message(), 'error' );
				}
			} else {
				continue;
			}
			$n++;
		}
		self::back( array(), sprintf( 'Ação aplicada a %d dispositivo(s).', $n ) );
	}

	public static function do_download_xml() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		self::guard( 'cpx_xml_' . $id );
		$dev = CPX_DB::get( $id );
		if ( ! $dev ) {
			wp_die( 'Dispositivo não encontrado.' );
		}
		$xml = CPX_XML_Builder::for_device( $dev );
		nocache_headers();
		header( 'Content-Type: text/xml; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . CPX_XML_Builder::filename( $dev ) . '"' );
		echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}

	/* ---------------------------------------------------------- modelos */

	public static function do_save_model() {
		self::guard( 'cpx_save_model' );
		$in  = isset( $_POST['m'] ) && is_array( $_POST['m'] ) ? wp_unslash( $_POST['m'] ) : array();
		$orig = isset( $_POST['original'] ) ? sanitize_text_field( wp_unslash( $_POST['original'] ) ) : '';
		$r   = CPX_Models::save_custom( $in, $orig );
		if ( is_wp_error( $r ) ) {
			self::back( array( 'tab' => 'models', 'edit' => $orig ), $r->get_error_message(), 'error' );
		}
		self::back( array( 'tab' => 'models' ), 'Modelo salvo: ' . esc_html( $r ) . '.' );
	}

	public static function do_delete_model() {
		$key = isset( $_GET['model'] ) ? sanitize_text_field( wp_unslash( $_GET['model'] ) ) : '';
		self::guard( 'cpx_delete_model_' . $key );
		$builtin = CPX_Models::is_builtin( $key );
		$used    = $builtin ? 0 : CPX_DB::count_by_model( $key );
		if ( $used ) {
			self::back( array( 'tab' => 'models' ), sprintf( 'Não é possível excluir %s: há %d dispositivo(s) usando este modelo.', esc_html( $key ), $used ), 'error' );
		}
		if ( ! CPX_Models::delete_custom( $key ) ) {
			self::back( array( 'tab' => 'models' ), 'Nada a remover: este modelo é de fábrica e não foi alterado.', 'warning' );
		}
		self::back( array( 'tab' => 'models' ), $builtin ? 'Ajustes removidos: o modelo voltou ao padrão de fábrica.' : 'Modelo excluído.' );
	}

	/* --------------------------------------------------------- dialplan */

	public static function do_save_dialplan() {
		self::guard( 'cpx_save_dialplan' );
		$in = isset( $_POST['dp'] ) && is_array( $_POST['dp'] ) ? wp_unslash( $_POST['dp'] ) : array();
		$r  = CPX_Dialplan::save( $in );
		if ( is_wp_error( $r ) ) {
			set_transient( 'cpx_dp_' . get_current_user_id(), $in, 120 );
			self::back( array( 'tab' => 'dialplan', 'keep' => 1 ), $r->get_error_message(), 'error' );
		}
		$msg = 'Dialplan salvo (' . count( $r['rules'] ) . ' regra(s)).';
		if ( CPX_Settings::get( 'auto_publish' ) && '' !== CPX_Publisher::dir() ) {
			$p = CPX_Publisher::publish_dialplan();
			$msg .= is_wp_error( $p ) ? ' Falha ao publicar: ' . esc_html( $p->get_error_message() ) : ' dialplan.xml publicado em disco.';
		}
		self::back( array( 'tab' => 'dialplan' ), $msg );
	}

	public static function do_publish_dialplan() {
		self::guard( 'cpx_publish_dialplan' );
		$p = CPX_Publisher::publish_dialplan();
		if ( is_wp_error( $p ) ) {
			self::back( array( 'tab' => 'dialplan' ), esc_html( $p->get_error_message() ), 'error' );
		}
		self::back( array( 'tab' => 'dialplan' ), 'dialplan.xml gravado em ' . esc_html( CPX_Publisher::dir() ) . '.' );
	}

	/* -------------------------------------------------------- settings */

	public static function do_save_settings() {
		self::guard( 'cpx_save_settings', self::SETTINGS_CAP );
		$in = isset( $_POST['s'] ) && is_array( $_POST['s'] ) ? $_POST['s'] : array();
		CPX_Settings::save( $in );
		flush_rewrite_rules();
		$msg = 'Configurações salvas.';
		if ( CPX_Settings::get( 'tftp_dir' ) ) {
			$chk = CPX_Publisher::check_dir();
			if ( is_wp_error( $chk ) ) {
				self::back( array( 'tab' => 'settings' ), $msg . ' Atenção: ' . esc_html( $chk->get_error_message() ), 'warning' );
			}
		}
		self::back( array( 'tab' => 'settings' ), $msg );
	}

	public static function do_new_token() {
		self::guard( 'cpx_new_token', self::SETTINGS_CAP );
		$s          = CPX_Settings::all();
		$s['token'] = CPX_Settings::new_token();
		update_option( CPX_Settings::OPTION, $s, false );
		self::back( array( 'tab' => 'settings' ), 'Novo token gerado. Atualize a URL de provisionamento nos telefones.' );
	}

	public static function do_publish_all() {
		self::guard( 'cpx_publish_all' );
		$r = CPX_Publisher::publish_all();
		if ( $r['fail'] ) {
			self::back( array( 'tab' => 'tools' ), sprintf( '%d arquivo(s) publicado(s). Erros: %s', $r['ok'], esc_html( implode( ' | ', $r['fail'] ) ) ), 'error' );
		}
		self::back( array( 'tab' => 'tools' ), sprintf( '%d arquivo(s) publicado(s) em %s.', $r['ok'], esc_html( CPX_Publisher::dir() ) ) );
	}

	/* ----------------------------------------------------- import/export */

	public static function do_import() {
		self::guard( 'cpx_import' );
		if ( empty( $_FILES['csv']['tmp_name'] ) || ! is_uploaded_file( $_FILES['csv']['tmp_name'] ) ) {
			self::back( array( 'tab' => 'tools' ), 'Selecione um arquivo CSV.', 'error' );
		}
		if ( $_FILES['csv']['size'] > 2 * MB_IN_BYTES ) {
			self::back( array( 'tab' => 'tools' ), 'Arquivo maior que 2 MB.', 'error' );
		}
		$ext = strtolower( pathinfo( (string) $_FILES['csv']['name'], PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, array( 'csv', 'txt' ), true ) ) {
			self::back( array( 'tab' => 'tools' ), 'Envie um arquivo .csv.', 'error' );
		}
		$r   = CPX_CSV::import( $_FILES['csv']['tmp_name'], ! empty( $_POST['update'] ) );
		$msg = sprintf( 'Importação: %d criado(s), %d atualizado(s), %d ignorado(s), %d erro(s).', $r['created'], $r['updated'], $r['skipped'], count( $r['errors'] ) );
		if ( $r['errors'] ) {
			$msg .= '<br>' . implode( '<br>', array_map( 'esc_html', array_slice( $r['errors'], 0, 15 ) ) );
			if ( count( $r['errors'] ) > 15 ) {
				$msg .= '<br>… e mais ' . ( count( $r['errors'] ) - 15 ) . ' erro(s).';
			}
		}
		self::back( array( 'tab' => 'tools' ), $msg, $r['errors'] ? ( $r['created'] + $r['updated'] ? 'warning' : 'error' ) : 'success' );
	}

	public static function do_export() {
		self::guard( 'cpx_export' );
		$what = isset( $_GET['what'] ) ? sanitize_key( $_GET['what'] ) : '';
		if ( 'devices' === $what ) {
			CPX_CSV::export_devices();
		} elseif ( 'catalog' === $what ) {
			CPX_CSV::export_catalog();
		} elseif ( 'template' === $what ) {
			CPX_CSV::export_template();
		}
		self::back( array( 'tab' => 'tools' ) );
	}

	public static function do_clear_logs() {
		self::guard( 'cpx_clear_logs' );
		CPX_DB::clear_logs();
		self::back( array( 'tab' => 'logs' ), 'Logs apagados.' );
	}
}
