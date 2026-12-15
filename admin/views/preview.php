<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$id  = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
$dev = $id ? CPX_DB::get( $id ) : null;
if ( ! $dev ) {
	echo '<div class="notice notice-error"><p>Dispositivo não encontrado.</p></div>';
	return;
}
$xml  = CPX_XML_Builder::for_device( $dev );
$ok   = CPX_XML_Builder::is_well_formed( $xml );
$name = CPX_XML_Builder::filename( $dev );
$spec = CPX_Models::get( $dev['model'] );
$url  = CPX_Endpoint::base_url() . $name;
?>
<div class="cpx-box">
	<h2><?php echo esc_html( $name ); ?>
		<span class="cpx-tag <?php echo $ok ? 'cpx-ok' : 'cpx-bad'; ?>"><?php echo $ok ? 'XML bem formado' : 'XML INVÁLIDO'; ?></span>
	</h2>
	<p>Modelo <strong><?php echo esc_html( $spec ? $spec['label'] : $dev['model'] ); ?></strong> · modo <strong><?php echo esc_html( strtoupper( $dev['mode'] ) ); ?></strong> · URL:
		<code id="cpx-purl"><?php echo esc_html( $url ); ?></code>
		<button type="button" class="button button-small" data-cpx-copy="#cpx-purl">Copiar</button></p>
	<?php if ( $spec && $spec['legacy'] ) : ?>
		<div class="notice notice-warning inline"><p>Este modelo usa um formato de configuração antigo no firmware original. O XML é gerado em melhor esforço e deve ser validado no aparelho.</p></div>
	<?php endif; ?>
	<pre class="cpx-pre" id="cpx-xml"><?php echo esc_html( $xml ); ?></pre>
	<p>
		<button type="button" class="button" data-cpx-copy="#cpx-xml">Copiar XML</button>
		<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=cpx_download_xml&id=' . $id ), 'cpx_xml_' . $id ) ); ?>">Baixar arquivo</a>
		<a class="button" href="<?php echo esc_url( CPX_Admin::url( array( 'tab' => 'edit', 'id' => $id ) ) ); ?>">Editar</a>
		<a class="button" href="<?php echo esc_url( CPX_Admin::url() ); ?>">Voltar</a>
	</p>
</div>
