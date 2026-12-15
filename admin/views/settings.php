<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$s = CPX_Settings::all();

$text = function ( $key, $label, $desc = '', $attrs = '' ) use ( $s ) {
	printf(
		'<tr><th><label for="s_%1$s">%2$s</label></th><td><input type="text" id="s_%1$s" name="s[%1$s]" value="%3$s" class="regular-text" %5$s>%4$s</td></tr>',
		esc_attr( $key ),
		esc_html( $label ),
		esc_attr( $s[ $key ] ),
		$desc ? '<p class="description">' . wp_kses_post( $desc ) . '</p>' : '',
		$attrs // phpcs:ignore WordPress.Security.EscapeOutput -- literais fixos
	);
};
$num = function ( $key, $label, $min, $max, $desc = '' ) use ( $s ) {
	printf(
		'<tr><th><label for="s_%1$s">%2$s</label></th><td><input type="number" id="s_%1$s" name="s[%1$s]" value="%3$d" min="%4$d" max="%5$d" class="small-text">%6$s</td></tr>',
		esc_attr( $key ), esc_html( $label ), (int) $s[ $key ], (int) $min, (int) $max,
		$desc ? '<p class="description">' . wp_kses_post( $desc ) . '</p>' : ''
	);
};
$check = function ( $key, $label, $desc = '' ) use ( $s ) {
	printf(
		'<tr><th>%2$s</th><td><label><input type="checkbox" name="s[%1$s]" value="1" %3$s> %4$s</label></td></tr>',
		esc_attr( $key ), esc_html( $label ), checked( ! empty( $s[ $key ] ), true, false ), esc_html( $desc )
	);
};
$area = function ( $key, $label, $desc = '', $rows = 5 ) use ( $s ) {
	printf(
		'<tr><th><label for="s_%1$s">%2$s</label></th><td><textarea id="s_%1$s" name="s[%1$s]" rows="%5$d" class="large-text code" spellcheck="false">%3$s</textarea>%4$s</td></tr>',
		esc_attr( $key ), esc_html( $label ), esc_textarea( $s[ $key ] ),
		$desc ? '<p class="description">' . wp_kses_post( $desc ) . '</p>' : '', (int) $rows
	);
};
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cpx-box cpx-form">
	<input type="hidden" name="action" value="cpx_save_settings">
	<?php wp_nonce_field( 'cpx_save_settings' ); ?>

	<h2>Servidor SIP / PBX</h2>
	<table class="form-table" role="presentation">
		<?php
		$text( 'sip_server', 'Servidor SIP (host/IP)', 'IP ou FQDN do Asterisk/FreePBX/CUCM. Obrigatório.' );
		$num( 'sip_port', 'Porta SIP', 1, 65535 );
		?>
		<tr><th><label for="s_transport">Transporte</label></th><td>
			<select id="s_transport" name="s[transport]">
				<?php foreach ( array( 'udp' => 'UDP', 'tcp' => 'TCP', 'tls' => 'TLS (só MPP/SPA)' ) as $k => $l ) : ?>
					<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['transport'], $k ); ?>><?php echo esc_html( $l ); ?></option>
				<?php endforeach; ?>
			</select></td></tr>
		<?php
		$text( 'backup_proxy', 'Servidor backup', 'Opcional.' );
		$text( 'outbound_proxy', 'Outbound proxy', 'Opcional.' );
		$num( 'register_expiry', 'Expiração do registro (s)', 60, 86400 );
		$text( 'voicemail', 'Número do correio de voz' );
		$text( 'ntp_server', 'Servidor NTP' );
		?>
	</table>

	<h2>Localização</h2>
	<table class="form-table" role="presentation">
		<?php
		$text( 'tz_sep', 'Fuso (SCCP/SIP)', 'Nome Windows usado pelo CUCM. Brasília: <code>E. South America Standard Time</code>.' );
		$text( 'tz_mpp', 'Fuso (MPP/SPA)', 'Formato <code>GMT-03:00</code>.' );
		$text( 'date_template', 'Formato de data', '<code>D/M/Y</code>, <code>M/D/Y</code>, <code>Y/M/D</code>…' );
		$text( 'user_locale', 'Idioma (nome do locale)', 'Ex.: <code>portuguese_brazil</code>.' );
		$text( 'lang_code', 'Código do idioma', 'Ex.: <code>pt_BR</code>.' );
		$text( 'network_locale', 'Locale de rede (tons)', 'Ex.: <code>Brazil</code>.' );
		?>
	</table>

	<h2>Telefone</h2>
	<table class="form-table" role="presentation">
		<?php
		$text( 'admin_password', 'Senha admin (MPP/SPA)', 'Vai em <code>Admin_Passwd</code>. Fica em texto no XML entregue ao telefone.' );
		$text( 'phone_password', 'Senha do telefone (SCCP/SIP)', '&lt;phonePassword&gt;' );
		$check( 'web_access', 'Acesso web do telefone', 'Habilitar a interface web do aparelho' );
		?>
		<tr><th><label for="s_settings_access">Acesso ao menu Settings</label></th><td>
			<select id="s_settings_access" name="s[settings_access]">
				<option value="1" <?php selected( $s['settings_access'], 1 ); ?>>Habilitado</option>
				<option value="0" <?php selected( $s['settings_access'], 0 ); ?>>Desabilitado</option>
				<option value="2" <?php selected( $s['settings_access'], 2 ); ?>>Restrito</option>
			</select></td></tr>
		<?php $text( 'voice_vlan', 'VLAN de voz (MPP/SPA)', 'Só o número; vazio = não configurar.' ); ?>
		<tr><th><label for="s_codec">Codec preferido</label></th><td>
			<select id="s_codec" name="s[codec]">
				<?php foreach ( array( 'g711ulaw' => 'G.711 µ-law', 'g711alaw' => 'G.711 A-law', 'g729' => 'G.729a', 'none' => 'Sem preferência' ) as $k => $l ) : ?>
					<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['codec'], $k ); ?>><?php echo esc_html( $l ); ?></option>
				<?php endforeach; ?>
			</select></td></tr>
		<tr><th><label for="s_dtmf">DTMF</label></th><td>
			<select id="s_dtmf" name="s[dtmf]">
				<?php foreach ( array( 'avt' => 'RFC 2833 (AVT)', 'inband' => 'In-band', 'none' => 'Automático' ) as $k => $l ) : ?>
					<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['dtmf'], $k ); ?>><?php echo esc_html( $l ); ?></option>
				<?php endforeach; ?>
			</select></td></tr>
	</table>

	<h2>Firmware</h2>
	<table class="form-table" role="presentation">
		<?php
		$text( 'load_server', 'Servidor de firmware/TFTP', 'Vazio = usa o servidor SIP.' );
		$area( 'firmware_map', 'Firmware padrão por modelo', 'Um por linha: <code>8845=sip8845.14-3-1-0001-1</code>. Usado em &lt;loadInformation&gt; quando o dispositivo não define o seu.' );
		$text( 'mpp_upgrade_rule', 'Upgrade_Rule (MPP)', 'Ex.: <code>https://host/fw/sip88xx.14-3-1-0001-1.loads</code>' );
		$num( 'mpp_resync', 'Resync periódico (s) MPP/SPA', 30, 604800 );
		$area( 'mpp_extra', 'Parâmetros globais MPP/SPA', 'Um por linha <code>Nome_Do_Parametro=valor</code>, aplicados a todos os flat-profile. Os do dispositivo têm prioridade.' );
		?>
	</table>

	<h2>Arquivos e plano de discagem</h2>
	<table class="form-table" role="presentation">
		<?php
		$text( 'name_sep', 'Nome do arquivo SCCP/SIP', 'Tokens: <code>{MAC}</code> (maiúsculo) e <code>{mac}</code> (minúsculo). Padrão Cisco: <code>SEP{MAC}.cnf.xml</code>.' );
		$text( 'name_mpp', 'Nome do arquivo MPP', 'Padrão: <code>{mac}.xml</code>. Configure o Profile_Rule do telefone para a URL correspondente.' );
		$text( 'name_spa', 'Nome do arquivo SPA', 'Padrão: <code>spa{mac}.xml</code>.' );
		echo '<tr><th>Plano de discagem</th><td>Agora é configurado na aba <a href="' . esc_url( CPX_Admin::url( array( 'tab' => 'dialplan' ) ) ) . '">Dialplan</a>.</td></tr>';
		$check( 'directory_on', 'Diretório', 'Servir directory.xml (CiscoIPPhoneDirectory) com os ramais cadastrados' );
		?>
	</table>

	<h2>Publicação em disco (TFTP)</h2>
	<table class="form-table" role="presentation">
		<?php
		$text( 'tftp_dir', 'Diretório TFTP', 'Caminho absoluto gravável pelo PHP, ex.: <code>/srv/tftp</code>. Necessário para telefones 79xx/69xx/89xx/99xx/39xx que buscam a config por TFTP.' );
		$check( 'auto_publish', 'Publicação automática', 'Gravar o arquivo ao salvar/ativar/excluir um dispositivo' );
		?>
	</table>

	<h2>Segurança do endpoint HTTP</h2>
	<table class="form-table" role="presentation">
		<?php
		$check( 'endpoint_on', 'Endpoint HTTP', 'Servir os XMLs em /' . CPX_Endpoint::BASE . '/' );
		?>
		<tr><th><label for="s_token">Token na URL</label></th><td>
			<input type="text" id="s_token" name="s[token]" value="<?php echo esc_attr( $s['token'] ); ?>" class="regular-text code">
			<button type="submit" class="button" form="cpx-newtoken">Gerar novo</button>
			<p class="description">Se preenchido, a URL passa a ser <code>/<?php echo esc_html( CPX_Endpoint::BASE ); ?>/&lt;token&gt;/arquivo.xml</code>. Como os XMLs contêm senhas SIP, <strong>use token e/ou lista de IPs</strong> e HTTPS.</p></td></tr>
		<?php
		$area( 'allowed_ips', 'IPs/redes permitidos', 'Um por linha ou separados por vírgula (IPv4/IPv6 ou CIDR, ex.: <code>10.0.0.0/8</code>). Vazio = qualquer origem.', 3 );
		$check( 'trust_proxy', 'Confiar em X-Forwarded-For', 'Marque só se o WordPress estiver atrás de proxy reverso confiável' );
		$check( 'log_requests', 'Registrar acessos', 'Guardar log de requisições dos telefones' );
		$num( 'log_days', 'Retenção dos logs (dias)', 0, 3650, '0 = nunca apagar.' );
		?>
	</table>

	<p class="submit"><button class="button button-primary button-large">Salvar configurações</button></p>
</form>

<form id="cpx-newtoken" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('Gerar novo token? Os telefones com a URL antiga deixarão de funcionar.');">
	<input type="hidden" name="action" value="cpx_new_token">
	<?php wp_nonce_field( 'cpx_new_token' ); ?>
</form>
