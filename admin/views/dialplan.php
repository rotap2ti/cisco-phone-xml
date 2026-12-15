<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dp = CPX_Dialplan::get();
$from_preset = false;
if ( isset( $_GET['preset'] ) && isset( CPX_Dialplan::presets()[ sanitize_key( $_GET['preset'] ) ] ) ) {
	$dp['rules'] = CPX_Dialplan::preset( sanitize_key( $_GET['preset'] ) );
	$from_preset = true;
} elseif ( isset( $_GET['keep'] ) ) {
	$kept = get_transient( 'cpx_dp_' . get_current_user_id() );
	if ( is_array( $kept ) ) {
		delete_transient( 'cpx_dp_' . get_current_user_id() );
		$dp['timeout'] = isset( $kept['timeout'] ) ? (int) $kept['timeout'] : $dp['timeout'];
		$dp['lower']   = empty( $kept['lower'] ) ? 0 : 1;
		$dp['rules']   = isset( $kept['rules'] ) && is_array( $kept['rules'] ) ? array_values( $kept['rules'] ) : array();
	}
}
$blank = array( 'match' => '', 'timeout' => '', 'rewrite' => '', 'user' => 'Phone', 'note' => '', 'enabled' => 1 );
if ( ! $dp['rules'] ) {
	$dp['rules'] = array( $blank );
}
$saved_xml = CPX_Dialplan::xml();
$dp_url    = CPX_Endpoint::base_url() . CPX_Endpoint::dialplan_filename();
?>
<div class="cpx-box">
	<h2>Plano de discagem (Dialplan)</h2>
	<p>O dialplan diz ao telefone <strong>quando o número digitado está completo</strong>, para que ele disque sozinho sem esperar o botão "Discar". Ele alimenta dois lugares: o arquivo <code>dialplan.xml</code> (telefones SCCP/SIP) e o parâmetro <code>Dial_Plan</code> (telefones MPP/SPA).</p>
	<details>
		<summary><strong>Como escrever os padrões (clique para ver)</strong></summary>
		<table class="widefat striped" style="max-width:760px;margin-top:8px">
			<thead><tr><th>Símbolo</th><th>Significa</th><th>Exemplo</th><th>Casa com</th></tr></thead>
			<tbody>
				<tr><td><code>0-9 * #</code></td><td>a tecla exata</td><td><code>190</code></td><td>190</td></tr>
				<tr><td><code>X</code></td><td>qualquer um dígito (0 a 9)</td><td><code>XXXX</code></td><td>1001, 2345 (ramal de 4 dígitos)</td></tr>
				<tr><td><code>[2-9]</code></td><td>um dígito dentro da faixa</td><td><code>[2-9]XXXXXXX</code></td><td>33221100 (fixo de 8 dígitos)</td></tr>
				<tr><td><code>[135]</code></td><td>um dos dígitos listados</td><td><code>[135]XX</code></td><td>100, 355</td></tr>
				<tr><td><code>.</code></td><td>repete o item anterior quantas vezes quiser (inclusive zero)</td><td><code>0X.</code></td><td>0 + qualquer quantidade de dígitos</td></tr>
			</tbody>
		</table>
		<ul>
			<li><strong>Ordem importa:</strong> a primeira regra que casar vale. Use os botões ▲ ▼ para reordenar.</li>
			<li><strong>Timeout:</strong> segundos de espera após o último dígito. <code>0</code> = disca na hora (ideal para emergência). Vazio = usa o timeout padrão.</li>
			<li><strong>Reescrever:</strong> prefixo acrescentado ao número antes de discar (ex.: regra <code>XXXX</code> com reescrita <code>9</code> disca 9 + número). Só vale para SCCP/SIP (<code>dialplan.xml</code>).</li>
			<li><strong>Usuário:</strong> <code>Phone</code> (número comum) ou <code>IP</code> (chamada por endereço IP). Na dúvida, deixe <code>Phone</code>.</li>
		</ul>
	</details>
</div>

<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cpx-box cpx-form" id="cpx-dp-form" autocomplete="off">
	<input type="hidden" name="action" value="cpx_save_dialplan">
	<?php wp_nonce_field( 'cpx_save_dialplan' ); ?>

	<?php if ( $from_preset ) : ?>
		<div class="notice notice-warning inline"><p>Predefinição carregada no formulário, <strong>ainda não salva</strong>. Revise e clique em "Salvar dialplan".</p></div>
	<?php endif; ?>

	<table class="form-table" role="presentation">
		<tr><th><label for="dp_timeout">Timeout padrão (s)</label></th>
			<td><input type="number" id="dp_timeout" name="dp[timeout]" value="<?php echo (int) $dp['timeout']; ?>" min="0" max="30" class="small-text">
				<p class="description">Usado nas regras que ficam sem timeout próprio. Valor comum: 3.</p></td></tr>
		<tr><th>Curinga no dialplan.xml</th>
			<td><label><input type="checkbox" name="dp[lower]" value="1" <?php checked( $dp['lower'] ); ?>> Gravar <code>X</code> como <code>x</code> (minúsculo) no <code>dialplan.xml</code></label>
				<p class="description">Firmwares SCCP/SIP antigos esperam <code>x</code> minúsculo. Se um aparelho ignorar o plano, teste desmarcando. No MPP/SPA o plugin sempre usa <code>x</code> minúsculo.</p></td></tr>
		<tr><th>Predefinições</th>
			<td>
				<?php foreach ( CPX_Dialplan::presets() as $k => $l ) : ?>
					<a class="button" href="<?php echo esc_url( CPX_Admin::url( array( 'tab' => 'dialplan', 'preset' => $k ) ) ); ?>" onclick="return confirm('Substituir as regras do formulário por esta predefinição? (só salva se você clicar em Salvar)');"><?php echo esc_html( $l ); ?></a>
				<?php endforeach; ?>
			</td></tr>
	</table>

	<h3>Regras <small id="cpx-dp-count"></small></h3>
	<table class="widefat cpx-repeat" id="cpx-dp-rules">
		<thead><tr><th style="width:44px">Ativa</th><th>Padrão *</th><th style="width:80px">Timeout</th><th style="width:110px">Reescrever</th><th style="width:90px">Usuário</th><th>Descrição</th><th style="width:96px">Ordem</th></tr></thead>
		<tbody>
		<?php foreach ( $dp['rules'] as $i => $r ) :
			$r = array_merge( $blank, $r );
			$t = ( isset( $r['timeout'] ) && '' !== $r['timeout'] && (int) $r['timeout'] >= 0 ) ? (int) $r['timeout'] : '';
			?>
			<tr>
				<td><input type="checkbox" name="dp[rules][<?php echo (int) $i; ?>][enabled]" value="1" <?php checked( $r['enabled'] ); ?>></td>
				<td><input type="text" name="dp[rules][<?php echo (int) $i; ?>][match]" value="<?php echo esc_attr( $r['match'] ); ?>" maxlength="64" class="code" spellcheck="false"></td>
				<td><input type="number" name="dp[rules][<?php echo (int) $i; ?>][timeout]" value="<?php echo esc_attr( $t ); ?>" min="0" max="30" placeholder="padrão" style="width:76px"></td>
				<td><input type="text" name="dp[rules][<?php echo (int) $i; ?>][rewrite]" value="<?php echo esc_attr( $r['rewrite'] ); ?>" maxlength="32"></td>
				<td><select name="dp[rules][<?php echo (int) $i; ?>][user]"><option value="Phone" <?php selected( $r['user'], 'Phone' ); ?>>Phone</option><option value="IP" <?php selected( $r['user'], 'IP' ); ?>>IP</option></select></td>
				<td><input type="text" name="dp[rules][<?php echo (int) $i; ?>][note]" value="<?php echo esc_attr( $r['note'] ); ?>" maxlength="120"></td>
				<td class="cpx-order"><button type="button" class="button-link cpx-up" title="Subir">▲</button> <button type="button" class="button-link cpx-down" title="Descer">▼</button> <button type="button" class="button-link cpx-rm" title="Remover">✕</button></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<p><button type="button" class="button" id="cpx-dp-add">+ Adicionar regra</button></p>

	<p class="submit">
		<button class="button button-primary button-large">Salvar dialplan</button>
		<a class="button button-large" href="<?php echo esc_url( CPX_Admin::url( array( 'tab' => 'dialplan' ) ) ); ?>">Descartar alterações</a>
	</p>
</form>

<div class="cpx-box">
	<h3>Testar um número</h3>
	<p>Digite um número como o usuário digitaria. O teste usa as regras que estão <strong>no formulário agora</strong> (mesmo sem salvar).</p>
	<input type="text" id="cpx-dp-number" class="regular-text" placeholder="Ex.: 1001, 190, 011987654321" inputmode="tel">
	<button type="button" class="button" id="cpx-dp-test">Testar</button>
	<p id="cpx-dp-result" class="cpx-dp-result"></p>
</div>

<div class="cpx-box">
	<h3>Resultado salvo</h3>
	<p><strong>dialplan.xml</strong> (SCCP/SIP) — URL: <code id="cpx-dp-url"><?php echo esc_html( $dp_url ); ?></code>
		<button type="button" class="button button-small" data-cpx-copy="#cpx-dp-url">Copiar</button></p>
	<pre class="cpx-pre" id="cpx-dp-xml"><?php echo esc_html( $saved_xml ); ?></pre>
	<p><strong>Dial_Plan</strong> (MPP/SPA):</p>
	<pre class="cpx-pre" style="max-height:140px"><?php echo esc_html( CPX_Dialplan::mpp_string() ); ?></pre>
	<?php if ( '' !== CPX_Publisher::dir() ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="cpx_publish_dialplan">
			<?php wp_nonce_field( 'cpx_publish_dialplan' ); ?>
			<button class="button">Gravar dialplan.xml no diretório TFTP</button>
			<span class="description"><?php echo esc_html( CPX_Publisher::dir() ); ?></span>
		</form>
	<?php else : ?>
		<p class="description">Telefones que buscam por TFTP precisam do arquivo em disco: defina o <em>Diretório TFTP</em> em Configurações.</p>
	<?php endif; ?>
</div>
