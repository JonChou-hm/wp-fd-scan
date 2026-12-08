<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Admin Settings page.
 *
 * @package BasisRedirects
 */


// Placeholder settings page
?>
<div class="wrap">
	<h1><?php echo esc_html__( 'Settings', 'basis-redirects' ); ?></h1>
	<div class="basisr-card">
		<form method="post" action="options.php" class="basisr-form">
			<?php
				settings_fields( 'basis_redirects_options' );
				do_settings_sections( 'basis-redirects-settings' );
			?>
			<div class="basisr-toolbar"><span></span><div><?php submit_button( esc_html__( 'Save Settings', 'basis-redirects' ), 'primary', '', false ); ?></div></div>
		</form>
	</div>
</div>

