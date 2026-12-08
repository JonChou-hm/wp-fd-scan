<?php
/**
 * No vars — every field is registered and rendered by Pivofim_Settings against
 * PIVOFIM_SETTINGS_SLUG; this file only supplies the <form> wrapper.
 */
defined( 'ABSPATH' ) || exit;
?>
<div class="wrap pivofim-wrap">
	<h1><?php esc_html_e( 'P-ivo File Integrity Monitor - Settings', 'p-ivo-file-integrity-monitor' ); ?></h1>
	<?php settings_errors( 'pivofim_settings' ); ?>
	<form method="post" action="options.php">
		<?php
		settings_fields( 'pivofim_settings_group' );
		do_settings_sections( PIVOFIM_SETTINGS_SLUG );
		submit_button();
		?>
	</form>
</div>
