<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$per    = 25;
$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
$f      = array(
	'search'  => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
	'series'  => isset( $_GET['series'] ) ? sanitize_text_field( wp_unslash( $_GET['series'] ) ) : '',
	'mode'    => isset( $_GET['mode'] ) ? sanitize_key( $_GET['mode'] ) : '',
	'enabled' => isset( $_GET['enabled'] ) ? sanitize_key( $_GET['enabled'] ) : '',
	'orderby' => isset( $_GET['orderby'] ) ? sanitize_key( $_GET['orderby'] ) : 'id',
	'order'   => isset( $_GET['order'] ) ? sanitize_key( $_GET['order'] ) : 'desc',
);
$r      = CPX_DB::query( array_merge( $f, array( 'limit' => $per, 'offset' => ( $paged - 1 ) * $per ) ) );
$pages  = max( 1, (int) ceil( $r['total'] / $per ) );
$series = array_keys( CPX_Models::by_series() );

$sort = function ( $col, $label ) use ( $f ) {
	$dir = ( $f['orderby'] === $col && 'asc' === $f['order'] ) ? 'desc' : 'asc';
	$arr = ( $f['orderby'] === $col ) ? ( 'asc' === $f['order'] ? ' ▲' : ' ▼' ) : '';
	$url = CPX_Admin::url( array_filter( array( 's' => $f['search'], 'series' => $f['series'], 'mode' => $f['mode'], 'enabled' => $f['enabled'], 'orderby' => $col, 'order' => $dir ), 'strlen' ) );
	return '<a href="' . esc_url( $url ) . '">' . esc_html( $label . $arr ) . '</a>';
};
?>
<div class="cpx-box">
	<p class="cpx-url">URL de provisionamento HTTP:
		<code id="cpx-baseurl"><?php echo esc_html( CPX_Endpoint::base_url() ); ?></code>
		<button type="button" class="button button-small" data-cpx-copy="#cpx-baseurl">Copiar</button>
		<?php if ( ! CPX_Settings::get( 'sip_server' ) ) : ?>
			<span class="cpx-warn">⚠ Configure o servidor SIP em <a href="<?php echo esc_url( CPX_Admin::url( array( 'tab' => 'settings' ) ) ); ?>">Configurações</a>.</span>
		<?php endif; ?>
	</p>

	<form method="get" class="cpx-filters">
		<input type="hidden" name="page" value="<?php echo esc_attr( CPX_Admin::SLUG ); ?>">
		<input type="search" name="s" value="<?php echo esc_attr( $f['search'] ); ?>" placeholder="Buscar MAC, nome, ramal, local…">
		<select name="series">
			<option value="">Todas as séries</option>
			<?php foreach ( $series as $s ) : ?>
				<option value="<?php echo esc_attr( $s ); ?>" <?php selected( $f['series'], $s ); ?>><?php echo esc_html( $s ); ?></option>
			<?php endforeach; ?>
		</select>
		<select name="mode">
			<option value="">Todos os modos</option>
			<?php foreach ( CPX_Models::mode_labels() as $k => $l ) : ?>
				<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $f['mode'], $k ); ?>><?php echo esc_html( strtoupper( $k ) ); ?></option>
			<?php endforeach; ?>
		</select>
		<select name="enabled">
			<option value="">Ativos e inativos</option>
			<option value="1" <?php selected( $f['enabled'], '1' ); ?>>Só ativos</option>
			<option value="0" <?php selected( $f['enabled'], '0' ); ?>>Só inativos</option>
		</select>
		<button class="button">Filtrar</button>
		<a class="button button-primary" href="<?php echo esc_url( CPX_Admin::url( array( 'tab' => 'edit' ) ) ); ?>">+ Novo dispositivo</a>
	</form>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="cpx_bulk">
		<?php wp_nonce_field( 'cpx_bulk' ); ?>
		<div class="tablenav top">
			<select name="bulk_action">
				<option value="">Ações em massa</option>
				<option value="enable">Ativar</option>
				<option value="disable">Desativar</option>
				<option value="publish">Publicar em disco (TFTP)</option>
				<option value="delete">Excluir</option>
			</select>
			<button class="button" data-cpx-bulk>Aplicar</button>
			<span class="displaying-num"><?php echo esc_html( number_format_i18n( $r['total'] ) ); ?> dispositivo(s)</span>
		</div>

		<table class="widefat striped cpx-table">
			<thead><tr>
				<td class="check-column"><input type="checkbox" id="cpx-all"></td>
				<th><?php echo $sort( 'mac', 'MAC' ); // phpcs:ignore ?></th>
				<th><?php echo $sort( 'name', 'Nome' ); // phpcs:ignore ?></th>
				<th><?php echo $sort( 'model', 'Modelo' ); // phpcs:ignore ?></th>
				<th><?php echo $sort( 'mode', 'Modo' ); // phpcs:ignore ?></th>
				<th>Ramais</th>
				<th>Arquivo</th>
				<th><?php echo $sort( 'last_seen', 'Último acesso' ); // phpcs:ignore ?></th>
				<th style="min-width:260px">Ações</th>
			</tr></thead>
			<tbody>
			<?php if ( ! $r['items'] ) : ?>
				<tr><td colspan="9">Nenhum dispositivo. <a href="<?php echo esc_url( CPX_Admin::url( array( 'tab' => 'edit' ) ) ); ?>">Cadastre o primeiro</a> ou <a href="<?php echo esc_url( CPX_Admin::url( array( 'tab' => 'tools' ) ) ); ?>">importe um CSV</a>.</td></tr>
			<?php endif; ?>
			<?php foreach ( $r['items'] as $d ) :
				$exts = implode( ', ', wp_list_pluck( $d['lines'], 'ext' ) );
				$spec = CPX_Models::get( $d['model'] );
				?>
				<tr class="<?php echo $d['enabled'] ? '' : 'cpx-off'; ?>">
					<th class="check-column"><input type="checkbox" name="ids[]" value="<?php echo (int) $d['id']; ?>"></th>
					<td><code><?php echo esc_html( CPX_Util::format_mac( $d['mac'] ) ); ?></code></td>
					<td><strong><a href="<?php echo esc_url( CPX_Admin::url( array( 'tab' => 'edit', 'id' => $d['id'] ) ) ); ?>"><?php echo esc_html( $d['name'] ? $d['name'] : '(sem nome)' ); ?></a></strong>
						<?php if ( $d['location'] ) : ?><br><small><?php echo esc_html( $d['location'] ); ?></small><?php endif; ?></td>
					<td><?php echo esc_html( $d['model'] ); ?> <small>(<?php echo esc_html( $d['series'] ); ?>)</small>
						<?php if ( $spec && $spec['legacy'] ) : ?><span class="cpx-tag" title="Firmware com formato de config antigo: valide em campo">legado</span><?php endif; ?></td>
					<td><span class="cpx-tag cpx-<?php echo esc_attr( $d['mode'] ); ?>"><?php echo esc_html( strtoupper( $d['mode'] ) ); ?></span></td>
					<td><?php echo esc_html( $exts ? $exts : '—' ); ?></td>
					<td><code><?php echo esc_html( CPX_XML_Builder::filename( $d ) ); ?></code></td>
					<td><?php echo esc_html( CPX_Util::local_date( $d['last_seen'] ) ); ?><?php echo $d['last_ip'] ? '<br><small>' . esc_html( $d['last_ip'] ) . '</small>' : ''; ?></td>
					<td class="cpx-actions">
						<a class="button button-small button-primary" href="<?php echo esc_url( CPX_Admin::url( array( 'tab' => 'edit', 'id' => $d['id'] ) ) ); ?>">Editar</a>
						<a href="<?php echo esc_url( CPX_Admin::url( array( 'tab' => 'preview', 'id' => $d['id'] ) ) ); ?>">Ver XML</a> ·
						<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=cpx_download_xml&id=' . $d['id'] ), 'cpx_xml_' . $d['id'] ) ); ?>">Baixar</a> ·
						<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=cpx_toggle_device&id=' . $d['id'] ), 'cpx_toggle_' . $d['id'] ) ); ?>"><?php echo $d['enabled'] ? 'Desativar' : 'Ativar'; ?></a> ·
						<a class="cpx-del" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=cpx_delete_device&id=' . $d['id'] ), 'cpx_delete_' . $d['id'] ) ); ?>">Excluir</a>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</form>

	<?php if ( $pages > 1 ) : ?>
		<div class="tablenav bottom"><div class="tablenav-pages">
			<?php
			echo wp_kses_post( paginate_links( array(
				'base'      => add_query_arg( 'paged', '%#%' ),
				'format'    => '',
				'current'   => $paged,
				'total'     => $pages,
				'prev_text' => '‹',
				'next_text' => '›',
			) ) );
			?>
		</div></div>
	<?php endif; ?>
</div>
