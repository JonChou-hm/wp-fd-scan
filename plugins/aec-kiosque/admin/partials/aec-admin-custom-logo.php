<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<style type="text/css">
	#wpadminbar #wp-admin-bar-wp-logo > .ab-item .ab-icon:before {
        background-image: url(<?php echo esc_url(AEC_URL . '/admin/img/logo.png') ?>) !important;
		background-position: 0 0;
		color: rgba(0, 0, 0, 0);
	}

	#wpadminbar #wp-admin-bar-wp-logo.hover > .ab-item .ab-icon {
		background-position: 0 0;
	}
</style>
