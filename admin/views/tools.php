<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$exp = function ( $what ) {
	return wp_nonce_url( admin_url( 'admin-post.php?action=cpx_export&what=' . $what ), 'cpx_export' );
};
$dir = CPX_Publisher::dir();
?>
<div class="cpx-box">
	<h2>Importar dispositivos (CSV)</h2>
	<p>Delimitador <code>;</code> <code>,</code> ou TAB (detectado). Colunas obrigatórias: <code>mac</code> e <code>modelo</code>. Opcionais: <code>modo, nome, local, firmware, ativo</code> e, por linha, <code>ramal_N, display_N, usuario_auth_N, senha_N, rotulo_N</code>.</p>
	<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="cpx_import">
		<?php wp_nonce_field( 'cpx_import' ); ?>
		<input type="file" name="csv" accept=".csv,.txt,text/csv" required>
		<label><input type="checkbox" name="update" value="1" checked> Atualizar dispositivos já existentes (mesmo MAC)</label>
		<button class="button button-primary">Importar</button>
	</form>
	<p>
		<a class="button" href="<?php echo esc_url( $exp( 'template' ) ); ?>">Baixar planilha modelo</a>
		<a class="button" href="<?php echo esc_url( $exp( 'devices' ) ); ?>">Exportar dispositivos</a>
		<a class="button" href="<?php echo esc_url( $exp( 'catalog' ) ); ?>">Catálogo de modelos (CSV)</a>
	</p>
	<p class="description">O CSV exportado contém as senhas SIP em texto puro: guarde-o com cuidado.</p>
</div>

<div class="cpx-box">
	<h2>Publicar em disco (TFTP)</h2>
	<?php if ( '' === $dir ) : ?>
		<p>Defina o diretório TFTP em <a href="<?php echo esc_url( CPX_Admin::url( array( 'tab' => 'settings' ) ) ); ?>">Configurações</a>.</p>
	<?php else :
		$chk = CPX_Publisher::check_dir(); ?>
		<p>Diretório: <code><?php echo esc_html( $dir ); ?></code>
			<?php echo is_wp_error( $chk ) ? '<span class="cpx-tag cpx-bad">' . esc_html( $chk->get_error_message() ) . '</span>' : '<span class="cpx-tag cpx-ok">gravável</span>'; ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="cpx_publish_all">
			<?php wp_nonce_field( 'cpx_publish_all' ); ?>
			<button class="button button-primary" <?php disabled( is_wp_error( $chk ) ); ?>>Publicar todos os dispositivos ativos</button>
		</form>
		<p class="description">Grava também <code>dialplan.xml</code> e <code>SEPDefault.cnf.xml</code>.</p>
	<?php endif; ?>
</div>
