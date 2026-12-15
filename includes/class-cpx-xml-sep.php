<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gerador de SEP<MAC>.cnf.xml (SCCP e SIP) – séries 3900/6900/7800/7900/8800/8900/9800/9900.
 * Usa XMLWriter, então todo valor é escapado corretamente.
 */
final class CPX_XML_SEP {

	/** @var XMLWriter */
	private $w;

	public static function build( array $dev ) {
		$g       = new self();
		$g->w    = new XMLWriter();
		$g->w->openMemory();
		$g->w->setIndent( true );
		$g->w->setIndentString( '  ' );
		$g->w->startDocument( '1.0', 'UTF-8' );
		$g->device( $dev );
		$g->w->endDocument();
		return $g->w->outputMemory();
	}

	private function el( $name, $value = '' ) {
		$this->w->startElement( $name );
		if ( '' !== (string) $value ) {
			$this->w->text( CPX_Util::clean( $value ) );
		} else {
			$this->w->text( '' ); // força <tag></tag> (alguns firmwares rejeitam <tag/> em campos de texto)
		}
		$this->w->endElement();
	}

	private function open( $name, array $attrs = array() ) {
		$this->w->startElement( $name );
		foreach ( $attrs as $k => $v ) {
			$this->w->writeAttribute( $k, (string) $v );
		}
	}

	private function close() {
		$this->w->endElement();
	}

	private function bool( $v ) {
		return $v ? 'true' : 'false';
	}

	private function device( array $dev ) {
		$s     = CPX_Settings::all();
		$sip   = ( 'sip' === $dev['mode'] );
		$spec  = CPX_Models::get( $dev['model'] );
		$host  = $s['sip_server'];
		$port  = (int) $s['sip_port'];
		$load  = $dev['firmware'] ? $dev['firmware'] : CPX_Settings::firmware_for( $dev['model'] );
		$lsrv  = CPX_Settings::load_server();

		$this->open( 'device' );

		if ( $sip ) {
			$this->el( 'deviceProtocol', 'SIP' );
		}
		$this->el( 'sshUserId', '' );
		$this->el( 'sshPassword', '' );

		// devicePool
		$this->open( 'devicePool' );
		$this->open( 'dateTimeSetting' );
		$this->el( 'dateTemplate', $s['date_template'] );
		$this->el( 'timeZone', $s['tz_sep'] );
		if ( $s['ntp_server'] ) {
			$this->open( 'ntps' );
			$this->open( 'ntp' );
			$this->el( 'name', $s['ntp_server'] );
			$this->el( 'ntpMode', 'Unicast' );
			$this->close();
			$this->close();
		}
		$this->close(); // dateTimeSetting

		$this->open( 'callManagerGroup' );
		$this->open( 'members' );
		$this->callmanager( 0, $host, $port, $sip );
		if ( $s['backup_proxy'] ) {
			$this->callmanager( 1, $s['backup_proxy'], $port, $sip );
		}
		$this->close();
		$this->close();
		$this->close(); // devicePool

		if ( $sip ) {
			$this->sip_profile( $dev, $s, $host, $port, $load );
		}

		$this->open( 'commonProfile' );
		$this->el( 'phonePassword', $s['phone_password'] );
		$this->el( 'backgroundImageAccess', 'true' );
		$this->el( 'callLogBlfEnabled', '2' );
		$this->close();

		if ( $sip ) {
			$this->el( 'loadInformation', $load );
		} else {
			$this->el( 'versionStamp', gmdate( 'U' ) );
			$this->el( 'loadInformation', $load );
		}

		$this->open( 'vendorConfig' );
		$this->el( 'disableSpeaker', 'false' );
		$this->el( 'disableSpeakerAndHeadset', 'false' );
		$this->el( 'pcPort', '0' );
		$this->el( 'settingsAccess', (string) (int) $s['settings_access'] );
		$this->el( 'garp', '0' );
		$this->el( 'voiceVlanAccess', '0' );
		$this->el( 'videoCapability', ( $spec && $spec['video'] ) ? '1' : '0' );
		$this->el( 'autoSelectLineEnable', '0' );
		$this->el( 'webAccess', $s['web_access'] ? '0' : '1' ); // 0 = habilitado, 1 = desabilitado
		$this->el( 'spanToPCPort', '1' );
		$this->el( 'loggingDisplay', '1' );
		$this->el( 'loadServer', $lsrv );
		$this->close();

		$this->open( 'userLocale' );
		$this->el( 'name', $s['user_locale'] );
		$this->el( 'langCode', $s['lang_code'] );
		$this->close();
		$this->el( 'networkLocale', $s['network_locale'] );
		$this->open( 'networkLocaleInfo' );
		$this->el( 'name', $s['network_locale'] );
		$this->close();

		$this->el( 'deviceSecurityMode', '1' );
		$this->el( 'idleTimeout', '0' );
		foreach ( array( 'authenticationURL', 'informationURL', 'messagesURL', 'proxyServerURL', 'servicesURL', 'idleURL' ) as $u ) {
			$this->el( $u, '' );
		}
		$this->el( 'directoryURL', CPX_Endpoint::directory_url() );

		if ( $sip ) {
			$this->el( 'transportLayerProtocol', 'tcp' === $s['transport'] ? '1' : '2' );
		}

		// teclas extras (speed dial / BLF) em <phoneServices>-like: usamos <sipLines> apenas p/ linhas;
		// discagem rápida em SEP é gerenciada pelo CUCM/PBX, então vai como comentário informativo.
		$speed = array_filter( (array) $dev['keys'], function ( $k ) { return ! empty( $k['number'] ); } );
		if ( $speed ) {
			$this->w->writeComment( ' Teclas configuradas no plugin (informativo): ' . $this->comment_keys( $speed ) . ' ' );
		}

		// Fragmento extra do usuário (já validado no salvamento)
		if ( '' !== trim( (string) $dev['extra'] ) ) {
			$this->w->writeRaw( "\n" . trim( $dev['extra'] ) . "\n" );
		}

		$this->close(); // device
	}

	private function comment_keys( array $keys ) {
		$parts = array();
		foreach ( $keys as $k ) {
			$parts[] = ( 'blf' === $k['type'] ? 'BLF' : 'SD' ) . ':' . $k['label'] . '=' . $k['number'];
		}
		// "--" é proibido dentro de comentários XML
		return str_replace( '--', '- -', CPX_Util::clean( implode( ', ', $parts ) ) );
	}

	private function callmanager( $prio, $host, $port, $sip ) {
		$this->open( 'member', array( 'priority' => $prio ) );
		$this->open( 'callManager' );
		$this->el( 'name', $host );
		$this->open( 'ports' );
		$this->el( 'ethernetPhonePort', '2000' );
		if ( $sip ) {
			$this->el( 'sipPort', (string) $port );
			$this->el( 'securedSipPort', '5061' );
		} else {
			$this->open( 'mgcpPorts' );
			$this->el( 'listen', '2427' );
			$this->el( 'keepAlive', '2428' );
			$this->close();
		}
		$this->close();
		$this->el( 'processNodeName', $host );
		$this->close();
		$this->close();
	}

	private function sip_profile( array $dev, array $s, $host, $port, $load ) {
		$this->open( 'sipProfile' );

		$this->open( 'sipProxies' );
		$this->el( 'backupProxy', $s['backup_proxy'] );
		$this->el( 'backupProxyPort', $s['backup_proxy'] ? (string) $port : '' );
		$this->el( 'emergencyProxy', '' );
		$this->el( 'emergencyProxyPort', '' );
		$this->el( 'outboundProxy', $s['outbound_proxy'] );
		$this->el( 'outboundProxyPort', $s['outbound_proxy'] ? (string) $port : '' );
		$this->el( 'registerWithProxy', 'true' );
		$this->close();

		$this->open( 'sipCallFeatures' );
		$this->el( 'cnfJoinEnabled', 'true' );
		$this->el( 'callForwardURI', 'x-cisco-serviceuri-cfwdall' );
		$this->el( 'callPickupURI', 'x-cisco-serviceuri-pickup' );
		$this->el( 'callPickupListURI', 'x-cisco-serviceuri-opickup' );
		$this->el( 'callPickupGroupURI', 'x-cisco-serviceuri-gpickup' );
		$this->el( 'meetMeServiceURI', 'x-cisco-serviceuri-meetme' );
		$this->el( 'abbreviatedDialURI', 'x-cisco-serviceuri-abbrdial' );
		$this->el( 'rfc2543Hold', 'false' );
		$this->el( 'callHoldRingback', '2' );
		$this->el( 'localCfwdEnable', 'true' );
		$this->el( 'semiAttendedTransfer', 'true' );
		$this->el( 'anonymousCallBlock', '2' );
		$this->el( 'callerIdBlocking', '2' );
		$this->el( 'dndControl', '0' );
		$this->el( 'remoteCcEnable', 'true' );
		$this->close();

		$this->open( 'sipStack' );
		$this->el( 'sipInviteRetx', '6' );
		$this->el( 'sipRetx', '10' );
		$this->el( 'timerInviteExpires', '180' );
		$this->el( 'timerRegisterExpires', (string) (int) $s['register_expiry'] );
		$this->el( 'timerRegisterDelta', '5' );
		$this->el( 'timerKeepAliveExpires', '120' );
		$this->el( 'timerSubscribeExpires', '120' );
		$this->el( 'timerSubscribeDelta', '5' );
		$this->el( 'timerT1', '500' );
		$this->el( 'timerT2', '4000' );
		$this->el( 'maxRedirects', '70' );
		$this->el( 'remotePartyID', 'false' );
		$this->el( 'userInfo', 'None' );
		$this->close();

		$this->el( 'autoAnswerTimer', '1' );
		$this->el( 'autoAnswerAltBehavior', 'false' );
		$this->el( 'autoAnswerOverride', 'true' );
		$this->el( 'transferOnhookEnabled', 'false' );
		$this->el( 'enableVad', 'false' );
		$this->el( 'preferredCodec', $this->codec( $s['codec'] ) );
		$this->el( 'dtmfAvtPayload', '101' );
		$this->el( 'dtmfDbLevel', '3' );
		$this->el( 'dtmfOutofBand', in_array( $s['dtmf'], array( 'none', 'avt', 'avt_always', 'inband' ), true ) ? $s['dtmf'] : 'avt' );
		$this->el( 'kpml', '3' );
		$this->el( 'phoneLabel', $dev['name'] );
		$this->el( 'stutterMsgWaiting', '0' );
		$this->el( 'callStats', 'false' );
		$this->el( 'offhookToFirstDigitTimer', '15000' );
		$this->el( 'silentPeriodBetweenCallWaitingBursts', '10' );
		$this->el( 'disableLocalSpeedDialConfig', 'false' );
		$this->el( 'startMediaPort', '16384' );
		$this->el( 'stopMediaPort', '32766' );

		$this->open( 'sipLines' );
		$n = 0;
		foreach ( (array) $dev['lines'] as $ln ) {
			$n++;
			$this->sip_line( $n, $ln, $dev, $s, $host, $port );
		}
		if ( 0 === $n ) {
			// Sem linhas: ainda emitimos uma linha vazia para o firmware não rejeitar o arquivo.
			$this->open( 'line', array( 'button' => '1' ) );
			$this->el( 'featureID', '9' );
			$this->el( 'featureLabel', '' );
			$this->el( 'proxy', 'USECALLMANAGER' );
			$this->el( 'port', (string) $port );
			$this->el( 'name', '' );
			$this->close();
		}
		$this->close(); // sipLines

		$this->el( 'voipControlPort', (string) $port );
		$this->el( 'dscpForAudio', '184' );
		$this->el( 'ringSettingBusyStationPolicy', '0' );
		$this->el( 'dialTemplate', CPX_Endpoint::dialplan_filename() );
		$this->close(); // sipProfile
	}

	private function sip_line( $n, array $ln, array $dev, array $s, $host, $port ) {
		$ext   = $ln['ext'];
		$label = $ln['label'] ? $ln['label'] : $ext;
		$proxy = $ln['proxy'] ? $ln['proxy'] : 'USECALLMANAGER';
		$lport = $ln['port'] ? $ln['port'] : $port;

		$this->open( 'line', array( 'button' => (string) $n ) );
		$this->el( 'featureID', '9' );
		$this->el( 'featureLabel', $label );
		$this->el( 'proxy', $proxy );
		$this->el( 'port', (string) $lport );
		$this->el( 'name', $ext );
		$this->el( 'displayName', $ln['display'] ? $ln['display'] : $ext );
		$this->open( 'autoAnswer' );
		$this->el( 'autoAnswerEnabled', '2' );
		$this->close();
		$this->el( 'callWaiting', '3' );
		$this->el( 'authName', $ln['auth_user'] ? $ln['auth_user'] : $ext );
		$this->el( 'authPassword', $ln['password'] );
		$this->el( 'sharedLine', $this->bool( $ln['shared'] ) );
		$this->el( 'messageWaitingLampPolicy', '1' );
		$this->el( 'messagesNumber', $s['voicemail'] );
		$this->el( 'ringSettingIdle', '4' );
		$this->el( 'ringSettingActive', '5' );
		$this->el( 'contact', $ext );
		$this->open( 'forwardCallInfoDisplay' );
		$this->el( 'callerName', 'true' );
		$this->el( 'callerNumber', 'false' );
		$this->el( 'redirectedNumber', 'false' );
		$this->el( 'dialedNumber', 'true' );
		$this->close();
		$this->close();
	}

	private function codec( $c ) {
		$map = array( 'g711ulaw' => 'g711ulaw', 'g711alaw' => 'g711alaw', 'g729' => 'g729a', 'none' => 'none' );
		return isset( $map[ $c ] ) ? $map[ $c ] : 'none';
	}
}
