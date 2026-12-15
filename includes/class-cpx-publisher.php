<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Grava os XMLs em disco (raiz do servidor TFTP) para telefones que buscam
 * a configuração por TFTP (SCCP/SIP legados 7900/6900/8900/9900/3900).
 */
final class CPX_Publisher {

	public static function dir() {
		return (string) CPX_Settings::get( 'tftp_dir' );
	}

	/** @return true|WP_Error */
	public static function check_dir() {
		$dir = self::dir();
		if ( '' === $dir ) {
			return new WP_Error( 'dir', 'Diretório TFTP não configurado.' );
		}
		if ( ! is_dir( $dir ) ) {
			return new WP_Error( 'dir', 'O diretório não existe: ' . $dir );
		}
		if ( ! is_writable( $dir ) ) {
			return new WP_Error( 'dir', 'O diretório não tem permissão de escrita para o usuário do PHP: ' . $dir );
		}
		return true;
	}

	/** Escrita atômica (tmp + rename) para o TFTP nunca servir arquivo parcial. */
	private static function write( $name, $content ) {
		$name = basename( $name );
		$path = trailingslashit( self::dir() ) . $name;
		$tmp  = $path . '.tmp' . wp_rand( 1000, 9999 );
		if ( false === file_put_contents( $tmp, $content, LOCK_EX ) ) {
			return new WP_Error( 'write', 'Falha ao gravar ' . $name );
		}
		@chmod( $tmp, 0644 );
		if ( ! @rename( $tmp, $path ) ) {
			@unlink( $tmp );
			return new WP_Error( 'write', 'Falha ao renomear ' . $name );
		}
		return $path;
	}

	public static function publish_device( array $dev ) {
		$ok = self::check_dir();
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		if ( ! $dev['enabled'] ) {
			self::remove_device( $dev );
			return true;
		}
		$r = self::write( CPX_XML_Builder::filename( $dev ), CPX_XML_Builder::for_device( $dev ) );
		return is_wp_error( $r ) ? $r : true;
	}

	public static function remove_device( array $dev ) {
		if ( '' === self::dir() ) {
			return;
		}
		$path = trailingslashit( self::dir() ) . basename( CPX_XML_Builder::filename( $dev ) );
		if ( is_file( $path ) ) {
			@unlink( $path );
		}
	}

	/** Grava só o dialplan.xml. */
	public static function publish_dialplan() {
		$ok = self::check_dir();
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$r = self::write( CPX_Endpoint::dialplan_filename(), CPX_XML_Builder::dialplan_xml() );
		return is_wp_error( $r ) ? $r : true;
	}

	/** Publica todos os ativos + dialplan. @return array{ok:int, fail:array} */
	public static function publish_all() {
		$res = array( 'ok' => 0, 'fail' => array() );
		$chk = self::check_dir();
		if ( is_wp_error( $chk ) ) {
			$res['fail'][] = $chk->get_error_message();
			return $res;
		}
		foreach ( CPX_DB::all_enabled() as $dev ) {
			$r = self::publish_device( $dev );
			if ( is_wp_error( $r ) ) {
				$res['fail'][] = $r->get_error_message();
			} else {
				$res['ok']++;
			}
		}
		$r = self::write( CPX_Endpoint::dialplan_filename(), CPX_XML_Builder::dialplan_xml() );
		if ( is_wp_error( $r ) ) {
			$res['fail'][] = $r->get_error_message();
		}
		$r = self::write( 'SEPDefault.cnf.xml', CPX_XML_Builder::default_xml() );
		if ( is_wp_error( $r ) ) {
			$res['fail'][] = $r->get_error_message();
		}
		return $res;
	}

	/** Chamado após salvar/excluir para manter o disco sincronizado. */
	public static function maybe_auto( array $dev, $deleted = false ) {
		if ( ! CPX_Settings::get( 'auto_publish' ) || '' === self::dir() ) {
			return;
		}
		if ( $deleted ) {
			self::remove_device( $dev );
		} else {
			self::publish_device( $dev );
		}
	}
}
