<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$per    = 50;
$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
$errors = ! empty( $_GET['errors'] );
$r      = CPX_DB::recent_logs( $per, ( $paged - 1 ) * $per, $errors );
$pages  = max( 1, (int) ceil( $r['total'] / $per ) );
?>
<div class="cpx-box">
	<p>
		<a class="button <?php echo $errors ? '' : 'button-primary'; ?>" href="<?php echo esc_url( CPX_Admin::url( array( 'tab' => 'logs' ) ) ); ?>">Todos</a>
		<a class="button <?php echo $errors ? 'button-primary' : ''; ?>" href="<?php echo esc_url( CPX_Admin::url( array( 'tab' => 'logs', 'errors' => 1 ) ) ); ?>">Só erros</a>
		<span class="displaying-num"><?php echo esc_html( number_format_i18n( $r['total'] ) ); ?> registro(s)</span>
	</p>
	<table class="widefat striped">
		<thead><tr><th>Data</th><th>IP</th><th>Arquivo</th><th>MAC</th><th>Status</th><th>User-Agent</th><th></th></tr></thead>
		<tbody>
		<?php if ( ! $r['items'] ) : ?><tr><td colspan="7">Sem registros.</td></tr><?php endif; ?>
		<?php foreach ( $r['items'] as $l ) : ?>
			<tr>
				<td><?php echo esc_html( CPX_Util::local_date( $l['ts'] ) ); ?></td>
				<td><?php echo esc_html( $l['ip'] ); ?></td>
				<td><code><?php echo esc_html( $l['file'] ); ?></code></td>
				<td><?php echo $l['mac'] ? '<code>' . esc_html( CPX_Util::format_mac( $l['mac'] ) ) . '</code>' : '—'; ?></td>
				<td><span class="cpx-tag <?php echo (int) $l['status'] < 400 ? 'cpx-ok' : 'cpx-bad'; ?>"><?php echo (int) $l['status']; ?></span></td>
				<td><small><?php echo esc_html( $l['agent'] ); ?></small></td>
				<td><?php if ( $l['mac'] && 404 === (int) $l['status'] && ! CPX_DB::get_by_mac( $l['mac'] ) ) : ?>
					<a href="<?php echo esc_url( CPX_Admin::url( array( 'tab' => 'edit', 'mac' => $l['mac'] ) ) ); ?>">Cadastrar</a>
				<?php endif; ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php if ( $pages > 1 ) : ?>
		<div class="tablenav bottom"><div class="tablenav-pages">
			<?php echo wp_kses_post( paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $paged, 'total' => $pages ) ) ); ?>
		</div></div>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('Apagar todos os logs?');">
		<input type="hidden" name="action" value="cpx_clear_logs">
		<?php wp_nonce_field( 'cpx_clear_logs' ); ?>
		<button class="button">Limpar logs</button>
	</form>
</div>
