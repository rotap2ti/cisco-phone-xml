<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$id  = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
$dev = $id ? CPX_DB::get( $id ) : null;
if ( $id && ! $dev ) {
	echo '<div class="notice notice-error"><p>Dispositivo não encontrado.</p></div>';
	return;
}

// Reabre o formulário com o que o usuário digitou quando a validação falhou.
$keep = isset( $_GET['keep'] ) ? get_transient( 'cpx_form_' . get_current_user_id() ) : false;
if ( $keep ) {
	delete_transient( 'cpx_form_' . get_current_user_id() );
}
$d = array_merge(
	array( 'mac' => isset( $_GET['mac'] ) ? CPX_Util::format_mac( CPX_Util::normalize_mac( wp_unslash( $_GET['mac'] ) ) ) : '', 'name' => '', 'model' => '', 'mode' => '', 'location' => '', 'firmware' => '', 'extra' => '', 'enabled' => 1, 'lines' => array(), 'keys' => array() ),
	$dev ? $dev : array(),
	$keep ? $keep : array()
);
if ( $dev && ! $keep ) {
	$d['mac'] = CPX_Util::format_mac( $d['mac'] );
}
if ( ! $d['lines'] ) {
	$d['lines'] = array( array() );
}
$line_defaults = array( 'ext' => '', 'display' => '', 'label' => '', 'auth_user' => '', 'password' => '', 'proxy' => '', 'port' => '', 'shared' => 0 );
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cpx-box cpx-form" id="cpx-form" autocomplete="off">
	<input type="hidden" name="action" value="cpx_save_device">
	<input type="hidden" name="id" value="<?php echo (int) $id; ?>">
	<?php wp_nonce_field( 'cpx_save_device' ); ?>

	<h2><?php echo $dev ? 'Editar dispositivo' : 'Novo dispositivo'; ?></h2>

	<table class="form-table" role="presentation">
		<tr>
			<th><label for="cpx-mac">Endereço MAC *</label></th>
			<td><input type="text" id="cpx-mac" name="dev[mac]" value="<?php echo esc_attr( $d['mac'] ); ?>" required maxlength="17" pattern="[0-9A-Fa-f:.\-\s]{12,17}" placeholder="00:1B:2A:3C:4D:5E" class="regular-text">
				<p class="description">Aceita qualquer separador (: - .) ou sem separador.</p></td>
		</tr>
		<tr>
			<th><label for="cpx-name">Nome / identificação</label></th>
			<td><input type="text" id="cpx-name" name="dev[name]" value="<?php echo esc_attr( $d['name'] ); ?>" class="regular-text" maxlength="120"></td>
		</tr>
		<tr>
			<th><label for="cpx-model-search">Modelo *</label></th>
			<td>
				<input type="hidden" id="cpx-model" name="dev[model]" value="<?php echo esc_attr( $d['model'] ); ?>">
				<input type="text" id="cpx-model-search" list="cpx-model-list" class="regular-text" autocomplete="off"
					value="<?php echo esc_attr( $d['model'] ); ?>" placeholder="Digite para buscar: 8845, 7960, SPA504…" required>
				<datalist id="cpx-model-list">
					<?php foreach ( CPX_Models::all() as $m ) : ?>
						<option value="<?php echo esc_attr( $m['model'] ); ?>" label="<?php echo esc_attr( $m['label'] . ' · série ' . $m['series'] . ' · ' . strtoupper( implode( '/', $m['modes'] ) ) ); ?>"></option>
					<?php endforeach; ?>
				</datalist>
				<span id="cpx-model-state" class="cpx-state"></span>
				<p class="description" id="cpx-model-info"></p>
				<p class="description">Não achou o aparelho? <a href="<?php echo esc_url( CPX_Admin::url( array( 'tab' => 'models' ) ) ); ?>">Cadastre o modelo na aba Modelos</a>.</p>
			</td>
		</tr>
		<tr>
			<th><label for="cpx-mode">Modo / firmware *</label></th>
			<td>
				<select id="cpx-mode" name="dev[mode]" data-current="<?php echo esc_attr( $d['mode'] ); ?>"></select>
				<p class="description" id="cpx-mode-help"></p>
			</td>
		</tr>
		<tr>
			<th><label for="cpx-loc">Local</label></th>
			<td><input type="text" id="cpx-loc" name="dev[location]" value="<?php echo esc_attr( $d['location'] ); ?>" class="regular-text" maxlength="120"></td>
		</tr>
		<tr>
			<th><label for="cpx-fw">Firmware (load)</label></th>
			<td><input type="text" id="cpx-fw" name="dev[firmware]" value="<?php echo esc_attr( $d['firmware'] ); ?>" class="regular-text" maxlength="80" placeholder="vazio = padrão do modelo (Configurações)">
				<p class="description">Ex.: <code>sip8845.14-3-1-0001-1</code> ou <code>SCCP41.9-4-2SR3-1S</code>. Usado em &lt;loadInformation&gt; nos modos SCCP/SIP.</p></td>
		</tr>
		<tr>
			<th>Ativo</th>
			<td><label><input type="checkbox" name="dev[enabled]" value="1" <?php checked( $d['enabled'] ); ?>> O endpoint só entrega o XML de dispositivos ativos</label></td>
		</tr>
	</table>

	<h3>Linhas / ramais <small id="cpx-line-count"></small></h3>
	<table class="widefat cpx-repeat" id="cpx-lines">
		<thead><tr><th>Ramal *</th><th>Nome exibido</th><th>Rótulo</th><th>Usuário auth</th><th>Senha</th><th>Proxy (opc.)</th><th>Porta</th><th title="Linha compartilhada">Comp.</th><th></th></tr></thead>
		<tbody>
		<?php foreach ( $d['lines'] as $i => $ln ) :
			$ln = array_merge( $line_defaults, $ln );
			$has_pw = ( '' !== $ln['password'] && $dev && ! $keep );
			?>
			<tr>
				<td><input type="text" name="dev[lines][<?php echo (int) $i; ?>][ext]" value="<?php echo esc_attr( $ln['ext'] ); ?>" size="8"></td>
				<td><input type="text" name="dev[lines][<?php echo (int) $i; ?>][display]" value="<?php echo esc_attr( $ln['display'] ); ?>"></td>
				<td><input type="text" name="dev[lines][<?php echo (int) $i; ?>][label]" value="<?php echo esc_attr( $ln['label'] ); ?>" size="10"></td>
				<td><input type="text" name="dev[lines][<?php echo (int) $i; ?>][auth_user]" value="<?php echo esc_attr( $ln['auth_user'] ); ?>" size="10"></td>
				<td><input type="password" name="dev[lines][<?php echo (int) $i; ?>][password]" value="" autocomplete="new-password" size="12" placeholder="<?php echo $has_pw ? '•••••• (manter)' : ''; ?>"></td>
				<td><input type="text" name="dev[lines][<?php echo (int) $i; ?>][proxy]" value="<?php echo esc_attr( $ln['proxy'] ); ?>" size="12"></td>
				<td><input type="number" name="dev[lines][<?php echo (int) $i; ?>][port]" value="<?php echo esc_attr( $ln['port'] ); ?>" min="0" max="65535" style="width:70px"></td>
				<td><input type="checkbox" name="dev[lines][<?php echo (int) $i; ?>][shared]" value="1" <?php checked( $ln['shared'] ); ?>></td>
				<td><button type="button" class="button-link cpx-rm" title="Remover">✕</button></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<p><button type="button" class="button" id="cpx-add-line">+ Adicionar linha</button>
		<span class="description">Senha em branco ao editar mantém a senha atual. Em modo SCCP as linhas vêm do CUCM; aqui servem só como referência/diretório.</span></p>

	<h3>Teclas programáveis (discagem rápida / BLF)</h3>
	<table class="widefat cpx-repeat" id="cpx-keys">
		<thead><tr><th>Tipo</th><th>Rótulo</th><th>Número / ramal</th><th></th></tr></thead>
		<tbody>
		<?php foreach ( $d['keys'] as $i => $k ) : ?>
			<tr>
				<td><select name="dev[keys][<?php echo (int) $i; ?>][type]"><option value="speed" <?php selected( $k['type'], 'speed' ); ?>>Discagem rápida</option><option value="blf" <?php selected( $k['type'], 'blf' ); ?>>BLF</option></select></td>
				<td><input type="text" name="dev[keys][<?php echo (int) $i; ?>][label]" value="<?php echo esc_attr( $k['label'] ); ?>"></td>
				<td><input type="text" name="dev[keys][<?php echo (int) $i; ?>][number]" value="<?php echo esc_attr( $k['number'] ); ?>"></td>
				<td><button type="button" class="button-link cpx-rm">✕</button></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<p><button type="button" class="button" id="cpx-add-key">+ Adicionar tecla</button>
		<span class="description">Aplicadas nos modos MPP/SPA nas teclas de linha livres (<code>Extended_Function_N_</code>). Em SCCP/SIP viram só um comentário no XML.</span></p>

	<h3>Avançado</h3>
	<p><label for="cpx-extra"><strong id="cpx-extra-label">Parâmetros extras</strong></label></p>
	<textarea id="cpx-extra" name="dev[extra]" rows="6" class="large-text code" spellcheck="false"><?php echo esc_textarea( $d['extra'] ); ?></textarea>
	<p class="description" id="cpx-extra-help"></p>

	<p class="submit">
		<button class="button button-primary button-large">Salvar dispositivo</button>
		<a class="button button-large" href="<?php echo esc_url( CPX_Admin::url() ); ?>">Cancelar</a>
		<?php if ( $dev ) : ?>
			<a class="button button-large" href="<?php echo esc_url( CPX_Admin::url( array( 'tab' => 'preview', 'id' => $id ) ) ); ?>">Ver XML gerado</a>
		<?php endif; ?>
	</p>
</form>
