<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$form_id = isset( $_GET['form_id'] ) ? (int) $_GET['form_id'] : 0;
?>
<div class="wrap petalforms-wrap petalforms-builder-wrap">
	<div id="petalforms-builder-root" data-form-id="<?php echo esc_attr( $form_id ); ?>">
		<p><?php esc_html_e( 'Loading builder…', 'petal-forms' ); ?></p>
	</div>
</div>
