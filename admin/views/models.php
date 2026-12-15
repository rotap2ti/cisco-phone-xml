<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$all     = CPX_Models::all();
$edit_k  = isset( $_GET['edit'] ) ? sanitize_text_field( wp_unslash( $_GET['edit'] ) ) : '';
$is_new  = isset( $_GET['new'] );
$editing = ( '' !== $edit_k && isset( $all[ $edit_k ] ) ) ? $all[ $edit_k ] : null;
$show    = $is_new || $editing;

$m = $editing ? $editing : array(
	'vendor' => 'Cisco', 'series' => '', 'model' => '', 'modes' => array( 'sip' ), 'lines' => 2,
	'video' => false, 'wifi' => false, 'dect' => false, 'legacy' => false, 'source' => 'new',
);
$label = array( 'builtin' => 'Fábrica', 'modified' => 'Ajustado', 'custom' => 'Personalizado' );

// Quantos dispositivos usam cada modelo
global $wpdb;
$use  = array();
$rows = $wpdb->get_results( 'SELECT model, COUNT(*) AS n FROM ' . CPX_DB::devices() . ' GROUP BY model', ARRAY_A ); // phpcs:ignore
foreach ( (array) $rows as $r ) {
	$use[ $r['model'] ] = (int) $r['n'];
}
?>
<?php if ( $show ) : ?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cpx-box cpx-form">
	<input type="hidden" name="action" value="cpx_save_model">
	<input type="hidden" name="original" value="<?php echo esc_attr( $editing ? $editing['model'] : '' ); ?>">
	<?php wp_nonce_field( 'cpx_save_model' ); ?>
	<h2><?php echo $editing ? 'Editar modelo ' . esc_html( $editing['model'] ) : 'Novo modelo'; ?></h2>
	<?php if ( $editing && 'builtin' === $editing['source'] ) : ?>
		<div class="notice notice-info inline"><p>Este é um modelo de fábrica. Ao salvar, suas alterações ficam registradas como ajuste e podem ser desfeitas a qualquer momento (botão "Restaurar padrão").</p></div>
	<?php endif; ?>
	<table class="form-table" role="presentation">
		<tr><th><label for="m_vendor">Fabricante</label></th>
			<td><input type="text" id="m_vendor" name="m[vendor]" value="<?php echo esc_attr( $m['vendor'] ); ?>" class="regular-text" <?php echo $editing ? 'readonly' : ''; ?>></td></tr>
		<tr><th><label for="m_model">Modelo *</label></th>
			<td><input type="text" id="m_model" name="m[model]" value="<?php echo esc_attr( $m['model'] ); ?>" class="regular-text" maxlength="20" required <?php echo $editing ? 'readonly' : ''; ?> placeholder="Ex.: 8845, 7962G, SPA525G2">
				<p class="description">Exatamente como o modelo é escrito no aparelho (sem "Cisco" e sem "CP-"). Não pode ser alterado depois.</p></td></tr>
		<tr><th><label for="m_series">Série *</label></th>
			<td><input type="text" id="m_series" name="m[series]" value="<?php echo esc_attr( $m['series'] ); ?>" class="regular-text" maxlength="20" required list="cpx-series-list" placeholder="Ex.: 8800">
				<datalist id="cpx-series-list"><?php foreach ( array_keys( CPX_Models::by_series() ) as $sr ) : ?><option value="<?php echo esc_attr( $sr ); ?>"><?php endforeach; ?></datalist>
				<p class="description">Só agrupa os modelos na lista. Escolha uma existente ou digite uma nova.</p></td></tr>
		<tr><th>Modos suportados *</th>
			<td>
				<?php foreach ( CPX_Models::mode_labels() as $k => $l ) : ?>
					<label style="display:block"><input type="checkbox" name="m[modes][]" value="<?php echo esc_attr( $k ); ?>" <?php checked( in_array( $k, $m['modes'], true ) ); ?>> <?php echo esc_html( $l ); ?></label>
				<?php endforeach; ?>
				<p class="description">O primeiro marcado é o padrão ao cadastrar um dispositivo. <strong>SCCP/SIP</strong> = firmware que busca <code>SEP&lt;MAC&gt;.cnf.xml</code>; <strong>MPP/SPA</strong> = firmware que lê <code>&lt;flat-profile&gt;</code>.</p></td></tr>
		<tr><th><label for="m_lines">Máximo de linhas *</label></th>
			<td><input type="number" id="m_lines" name="m[lines]" value="<?php echo (int) $m['lines']; ?>" min="1" max="64" class="small-text" required>
				<p class="description">Quantidade de linhas/teclas de linha do aparelho. O cadastro de dispositivos respeita este limite.</p></td></tr>
		<tr><th>Recursos</th>
			<td>
				<label><input type="checkbox" name="m[video]" value="1" <?php checked( $m['video'] ); ?>> Vídeo</label>&emsp;
				<label><input type="checkbox" name="m[wifi]" value="1" <?php checked( $m['wifi'] ); ?>> Wi-Fi</label>&emsp;
				<label><input type="checkbox" name="m[dect]" value="1" <?php checked( $m['dect'] ); ?>> DECT</label>&emsp;
				<label><input type="checkbox" name="m[legacy]" value="1" <?php checked( $m['legacy'] ); ?>> Formato legado (config antiga)</label>
			</td></tr>
	</table>
	<p class="submit">
		<button class="button button-primary button-large">Salvar modelo</button>
		<a class="button button-large" href="<?php echo esc_url( CPX_Admin::url( array( 'tab' => 'models' ) ) ); ?>">Cancelar</a>
	</p>
</form>
<?php endif; ?>

<div class="cpx-box">
	<p>
		<a class="button button-primary" href="<?php echo esc_url( CPX_Admin::url( array( 'tab' => 'models', 'new' => 1 ) ) ); ?>">+ Novo modelo</a>
		<input type="search" id="cpx-model-filter" placeholder="Filtrar a lista (série, modelo, modo)…" class="regular-text">
		<span class="displaying-num"><?php echo (int) count( $all ); ?> modelo(s)</span>
	</p>
	<table class="widefat striped cpx-table" id="cpx-models-table">
		<thead><tr><th>Série</th><th>Modelo</th><th>Modos</th><th>Linhas</th><th>Recursos</th><th>Origem</th><th>Em uso</th><th>Ações</th></tr></thead>
		<tbody>
		<?php foreach ( $all as $k => $mm ) :
			$feat = array_filter( array( $mm['video'] ? 'vídeo' : '', $mm['wifi'] ? 'Wi-Fi' : '', $mm['dect'] ? 'DECT' : '', $mm['legacy'] ? 'legado' : '' ) );
			$n    = isset( $use[ $k ] ) ? $use[ $k ] : 0;
			?>
			<tr>
				<td><?php echo esc_html( $mm['series'] ); ?></td>
				<td><strong><?php echo esc_html( $mm['label'] ); ?></strong></td>
				<td><?php foreach ( $mm['modes'] as $md ) : ?><span class="cpx-tag cpx-<?php echo esc_attr( $md ); ?>"><?php echo esc_html( strtoupper( $md ) ); ?></span> <?php endforeach; ?></td>
				<td><?php echo (int) $mm['lines']; ?></td>
				<td><?php echo esc_html( $feat ? implode( ', ', $feat ) : '—' ); ?></td>
				<td><span class="cpx-tag"><?php echo esc_html( $label[ $mm['source'] ] ); ?></span></td>
				<td><?php echo $n ? '<a href="' . esc_url( CPX_Admin::url( array( 's' => $k ) ) ) . '">' . (int) $n . '</a>' : '0'; ?></td>
				<td class="cpx-actions">
					<a href="<?php echo esc_url( CPX_Admin::url( array( 'tab' => 'models', 'edit' => $k ) ) ); ?>">Editar</a>
					<?php if ( 'modified' === $mm['source'] ) : ?>
						· <a class="cpx-del" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=cpx_delete_model&model=' . rawurlencode( $k ) ), 'cpx_delete_model_' . $k ) ); ?>">Restaurar padrão</a>
					<?php elseif ( 'custom' === $mm['source'] ) : ?>
						· <?php if ( $n ) : ?><span title="Remova ou altere os dispositivos que usam este modelo primeiro">Excluir 🔒</span><?php else : ?>
						<a class="cpx-del" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=cpx_delete_model&model=' . rawurlencode( $k ) ), 'cpx_delete_model_' . $k ) ); ?>">Excluir</a><?php endif; ?>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
</div>
