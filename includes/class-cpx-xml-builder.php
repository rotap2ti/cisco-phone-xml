<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fachada: escolhe o gerador certo, resolve nomes de arquivo e gera os arquivos
 * auxiliares (dialplan.xml, diretório, SEPDefault).
 */
final class CPX_XML_Builder {

	/** XML do dispositivo conforme o modo. */
	public static function for_device( array $dev ) {
		if ( in_array( $dev['mode'], array( 'sccp', 'sip' ), true ) ) {
			return CPX_XML_SEP::build( $dev );
		}
		return CPX_XML_MPP::build( $dev );
	}

	/** Nome do arquivo (sem diretório) para um dispositivo. */
	public static function filename( array $dev ) {
		$key = in_array( $dev['mode'], array( 'sccp', 'sip' ), true ) ? 'name_sep' : ( 'mpp' === $dev['mode'] ? 'name_mpp' : 'name_spa' );
		return self::apply_pattern( CPX_Settings::get( $key ), $dev['mac'] );
	}

	public static function apply_pattern( $pattern, $mac ) {
		// {MAC} -> maiúsculo, {mac} -> minúsculo (case-sensitive de propósito).
		return str_replace( array( '{MAC}', '{mac}' ), array( strtoupper( $mac ), strtolower( $mac ) ), $pattern );
	}

	/**
	 * Identifica a qual dispositivo/arquivo um nome pedido corresponde.
	 *
	 * @return array|null { type: device|dialplan|directory|default, mac?: string }
	 */
	public static function match_filename( $file ) {
		$file = basename( (string) $file );
		if ( strtolower( $file ) === strtolower( CPX_Endpoint::dialplan_filename() ) ) {
			return array( 'type' => 'dialplan' );
		}
		if ( 'directory.xml' === strtolower( $file ) ) {
			return array( 'type' => 'directory' );
		}
		if ( 0 === strcasecmp( $file, 'SEPDefault.cnf.xml' ) || 0 === strcasecmp( $file, 'XMLDefault.cnf.xml' ) ) {
			return array( 'type' => 'default' );
		}
		foreach ( array( 'name_sep', 'name_mpp', 'name_spa' ) as $key ) {
			$re = self::pattern_to_regex( CPX_Settings::get( $key ) );
			if ( preg_match( $re, $file, $m ) ) {
				$mac = CPX_Util::normalize_mac( $m[1] );
				if ( $mac ) {
					return array( 'type' => 'device', 'mac' => $mac, 'key' => $key );
				}
			}
		}
		return null;
	}

	private static function pattern_to_regex( $pattern ) {
		$quoted = preg_quote( $pattern, '/' );
		$quoted = str_replace( array( preg_quote( '{MAC}', '/' ), preg_quote( '{mac}', '/' ) ), '([0-9A-Fa-f]{12})', $quoted );
		return '/^' . $quoted . '$/i';
	}

	/** Arquivo de plano de discagem (gerado pela aba Dialplan). */
	public static function dialplan_xml() {
		return CPX_Dialplan::xml();
	}

	/** CiscoIPPhoneDirectory com todos os ramais dos dispositivos ativos (máx. 32 por página). */
	public static function directory_xml( $page = 1 ) {
		$entries = array();
		foreach ( CPX_DB::all_enabled() as $dev ) {
			foreach ( $dev['lines'] as $ln ) {
				$entries[] = array(
					'name'   => $ln['display'] ? $ln['display'] : ( $dev['name'] ? $dev['name'] : $ln['ext'] ),
					'number' => $ln['ext'],
				);
			}
		}
		usort( $entries, function ( $a, $b ) { return strcasecmp( $a['name'], $b['name'] ); } );

		$per   = 32; // limite do CiscoIPPhoneDirectory
		$pages = max( 1, (int) ceil( count( $entries ) / $per ) );
		$page  = max( 1, min( $pages, (int) $page ) );
		$slice = array_slice( $entries, ( $page - 1 ) * $per, $per );

		$w = new XMLWriter();
		$w->openMemory();
		$w->setIndent( true );
		$w->startDocument( '1.0', 'UTF-8' );
		$w->startElement( 'CiscoIPPhoneDirectory' );
		$w->writeElement( 'Title', sprintf( 'Diretório %d/%d', $page, $pages ) );
		$w->writeElement( 'Prompt', 'Selecione um ramal' );
		foreach ( $slice as $e ) {
			$w->startElement( 'DirectoryEntry' );
			$w->writeElement( 'Name', CPX_Util::clean( $e['name'] ) );
			$w->writeElement( 'Telephone', CPX_Util::clean( $e['number'] ) );
			$w->endElement();
		}
		if ( $page < $pages ) {
			$w->startElement( 'SoftKeyItem' );
			$w->writeElement( 'Name', 'Próx.' );
			$w->writeElement( 'URL', add_query_arg( array( 'cpx_file' => 'directory.xml', 'page' => $page + 1 ), home_url( '/' ) ) );
			$w->writeElement( 'Position', '1' );
			$w->endElement();
		}
		$w->endElement();
		$w->endDocument();
		return $w->outputMemory();
	}

	/** SEPDefault.cnf.xml mínimo: aponta o telefone para o servidor sem linhas. */
	public static function default_xml() {
		$dev = array(
			'mac' => '000000000000', 'name' => 'Default', 'model' => '7960G', 'mode' => 'sip',
			'firmware' => '', 'lines' => array(), 'keys' => array(), 'extra' => '',
		);
		return CPX_XML_SEP::build( $dev );
	}

	/**
	 * Valida um fragmento XML (pode ter vários elementos raiz).
	 *
	 * @return true|WP_Error
	 */
	public static function validate_fragment( $fragment ) {
		$prev = libxml_use_internal_errors( true );
		libxml_clear_errors();
		$doc = new DOMDocument();
		$ok  = $doc->loadXML( '<wrapper>' . $fragment . '</wrapper>', LIBXML_NONET );
		$err = libxml_get_errors();
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		if ( ! $ok ) {
			$msg = $err ? trim( $err[0]->message ) : 'XML mal formado';
			return new WP_Error( 'extra_xml', 'XML extra inválido: ' . $msg );
		}
		return true;
	}

	/** Verifica se um XML completo é bem formado. */
	public static function is_well_formed( $xml ) {
		$prev = libxml_use_internal_errors( true );
		$doc  = new DOMDocument();
		$ok   = $doc->loadXML( $xml, LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		return (bool) $ok;
	}
}
