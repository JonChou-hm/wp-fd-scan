<?php defined( 'WPINC' ) || exit;

/**
 * Display the Sandbox tab.
 * 
 * @version    0.1.0 (10-04-2026)
 * @package    ENGO
 * @subpackage ENGO/admin/partials/debug_page/
 */
?>
<div class="postbox">
	<div class="inside">
		<?php
		try {
			engo_run_sandbox();
		} catch (Exception $e) {
			echo 'Exception: ', esc_html( $e->getMessage() ), "\n";
		}
		?>
	</div>
</div>