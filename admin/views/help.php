<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$base = CPX_Endpoint::base_url();
?>
<div class="cpx-box cpx-help">
	<h2>Como apontar os telefones</h2>
	<h3>MPP – séries 6800 / 7800 / 8800 / 9800 / DECT (e SPA300/500)</h3>
	<p>Na interface web do telefone (Voice → Provisioning) ou via DHCP opção 66, configure:</p>
	<pre><?php echo esc_html( 'Profile_Rule = ' . $base . '$MA.xml' ); ?></pre>
	<p>Use <code>$MA</code> (MAC minúsculo, sem separadores; <code>$MAU</code> = maiúsculo) com o padrão <code>{mac}.xml</code>; para SPA, <code>spa$MA.xml</code>. Se mudar o padrão de nome em Configurações, ajuste a regra igual.</p>

	<h3>SCCP / SIP – séries 7900, 6900, 8900, 9900, 3900 (e 7800/8800 com firmware CUCM)</h3>
	<p>Esses aparelhos baixam <code>SEP&lt;MAC&gt;.cnf.xml</code> por <strong>TFTP</strong> (DHCP opção 150 ou 66). Como o WordPress não fala TFTP, defina o <em>Diretório TFTP</em> em Configurações e use <em>Publicar</em> (ou a publicação automática). Firmwares recentes de 7800/8800 aceitam também HTTP: informe a URL base acima.</p>

	<h3>Diretório telefônico</h3>
	<p>URL: <code><?php echo esc_html( $base . 'directory.xml' ); ?></code> — já vai em <code>&lt;directoryURL&gt;</code> nos arquivos SEP quando o diretório está habilitado.</p>

	<h2>Para que serve cada aba</h2>
	<ul>
		<li><strong>Dispositivos:</strong> lista, busca, <em>Editar</em>, ativar/desativar, ver/baixar XML e excluir.</li>
		<li><strong>Novo/Editar dispositivo:</strong> cadastro de um aparelho (MAC, modelo pesquisável, ramais, teclas).</li>
		<li><strong>Modelos:</strong> catálogo de modelos; cadastre um modelo que falta ou ajuste linhas/modos de um existente.</li>
		<li><strong>Dialplan:</strong> regras de discagem, com testador de números e predefinições.</li>
		<li><strong>Configurações:</strong> dados do servidor SIP, fuso, firmware, segurança e TFTP.</li>
		<li><strong>Importar / Exportar:</strong> CSV em massa e publicação dos arquivos em disco.</li>
		<li><strong>Logs:</strong> quais telefones buscaram qual arquivo e se deu certo.</li>
	</ul>
	<p>O passo a passo completo para iniciantes está no <code>README.md</code> que acompanha o plugin.</p>

	<h2>Arquivos de parâmetros extras</h2>
	<ul>
		<li><strong>MPP/SPA:</strong> uma linha <code>Nome_Do_Parametro=valor</code> por parâmetro (ex.: <code>Ring_Tone_1_=2</code>).</li>
		<li><strong>SCCP/SIP:</strong> fragmento XML válido, inserido ao final de <code>&lt;device&gt;</code> (ex.: <code>&lt;sshUserId&gt;admin&lt;/sshUserId&gt;</code>).</li>
	</ul>

	<h2>Observações importantes</h2>
	<ul>
		<li>Os XMLs contêm credenciais SIP em texto puro. Use HTTPS, token e lista de IPs permitidos.</li>
		<li>Séries antigas (7902G, 7905G, 7910, 7912G, 7920) marcadas como <em>legado</em> usam formato de config próprio do firmware original; o XML é "melhor esforço".</li>
		<li>Em modo SCCP as linhas são definidas no CUCM; o XML só aponta o servidor e demais parâmetros.</li>
		<li>Nomes de parâmetros e valores de firmware variam entre versões: valide com um aparelho de cada família antes de implantar em massa.</li>
	</ul>
</div>
