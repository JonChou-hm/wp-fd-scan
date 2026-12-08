<?php

use Automattic\WooCommerce\Utilities\OrderUtil;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


?>

<?php if(!get_option('_wc_billingo_plus_migrated', false) && !get_option('_wc_billingo_plus_migrating', false)): ?>
<div class="wc-billingo-plus-migrate">
	<div class="wc-billingo-plus-migrate-header"><span class="dashicons dashicons-database-export"></span> <strong><?php esc_html_e('Update Woo Billingo Plus', 'wc-billingo-plus'); ?></strong></div>
	<p><?php esc_html_e('The database contains settings and invoices created by the official Billingo plugin. Want to migrate these settings and invoices to Woo Billingo Plus? After the migration, the official extension will be disabled.', 'wc-billingo-plus'); ?></p>
	<p>
		<a class="button-primary wc-billingo-plus-migrate-button-ok" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wc-billingo-plus-migrate' ) ); ?>" href="#"><?php esc_html_e( 'Yes, migrate the data', 'wc-billingo-plus' ); ?></a>
		<a class="button-secondary wc-billingo-plus-migrate-button-skip" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wc-billingo-plus-migrate' ) ); ?>" href="#"><?php esc_html_e( "I don't want to migrate", 'wc-billingo-plus' ); ?></a>
	</p>
</div>
<?php endif; ?>

<?php if(get_option('_wc_billingo_plus_migrating', false) || (!get_option('_wc_billingo_plus_migrated', false) && !get_option('_wc_billingo_plus_migrating', false))): ?>
<div class="wc-billingo-plus-migrate wc-billingo-plus-migrating" <?php if(!get_option('_wc_billingo_plus_migrating', false)): ?>style="display:none"<?php endif; ?>>
	<div class="wc-billingo-plus-migrate-header"><img src="<?php echo esc_url( get_admin_url() . 'images/spinner-2x.gif' ); ?>" width="24" height="24" /> <strong><?php esc_html_e('Migrating in progress', 'wc-billingo-plus'); ?></strong></div>
	<p><?php esc_html_e('Woo Billingo Plus syncs orders in the background so you can continue to see previously created invoices in your orders. If you have a lot of orders, this may take a few minutes.', 'wc-billingo-plus'); ?></p>
	<div class="wc-billingo-plus-migrating-progress">
		<?php

		//Count how many orders we have to migrate
		$totals = OrderUtil::get_count_for_type( 'shop_order' );
		$orders_to_migrate = array_sum($totals);
		$orders_migrated = get_option('_wc_billingo_plus_migrated_count', 0);
		$percentage = ($orders_migrated / $orders_to_migrate) * 100;
		$rounded_percentage = round($percentage);

		?>
		<div class="wc-billingo-plus-migrating-progress-bar" style="width:<?php echo esc_attr($percentage); ?>%">
			<span><?php echo esc_html($rounded_percentage); ?>%</span>
		</div>
	</div>
	<p>
		<a class="button-secondary wc-billingo-plus-migrate-button-skip" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wc-billingo-plus-migrate' ) ); ?>" href="#"><?php esc_html_e( "Cancel migration", 'wc-billingo-plus' ); ?></a>
	</p>
</div>
<?php endif; ?>

<?php if(get_option('_wc_billingo_plus_migrating_finished', false)): ?>
<div class="wc-billingo-plus-migrate wc-billingo-plus-migrated">
	<div class="wc-billingo-plus-migrate-header"><span class="dashicons dashicons-yes-alt"></span> <strong><?php esc_html_e('Migrating finished', 'wc-billingo-plus'); ?></strong></div>
	<p><?php esc_html_e('Woo Billingo Plus has finished syncing previously created invoices. The official Billingo plugin has been disabled.', 'wc-billingo-plus'); ?></p> 
	<p>
		<a class="button-secondary wc-billingo-plus-migrate-button-skip" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wc-billingo-plus-migrate' ) ); ?>" href="#"><?php esc_html_e( "Hide notice", 'wc-billingo-plus' ); ?></a>
	</p>
</div>
<?php endif; ?>

<script>
jQuery(document).ready(function($) {
	var wc_billingo_plus_migrate = {
		$notice: $('.wc-billingo-plus-migrate'),
		$notice_pending: $('.wc-billingo-plus-migrating'),
		$notice_finished: $('.wc-billingo-plus-migrated'),
		init: function() {

			//Start or skip teh migration
			$('.wc-billingo-plus-migrate-button-ok').on('click', this.start_migration);
			$('body').on('click', '.wc-billingo-plus-migrate-button-skip', this.skip_migration);

		},
		start_migration: function() {

			//Build ajax request
			var data = {
				action: 'wc_billingo_plus_migration_start',
				nonce: wc_billingo_plus_params.nonces.settings
			};

			//Show loading indicator
			wc_billingo_plus_migrate.$notice.block({
				message: null,
				overlayCSS: {
					background: '#FFFFFF url(' + wc_billingo_plus_params.loading + ') no-repeat center',
					backgroundSize: '16px 16px',
					opacity: 0.6
				}
			});

			//Send the request
			$.post(ajaxurl, data, function(response) {

				//Hide loading indicator
				wc_billingo_plus_migrate.$notice.unblock();

				//Hide the notice and show the pending one
				wc_billingo_plus_migrate.$notice.slideUp();
				wc_billingo_plus_migrate.$notice_pending.slideDown();

				//Fill in the api key field
				if(response.data.api_key) {
					$('#wc_billingo_plus_api_key').val(response.data.api_key);
				}

			});

			return false;
		},
		skip_migration: function() {

			//Build ajax request
			var $notice = $(this).parents('.wc-billingo-plus-migrate');
			var data = {
				action: 'wc_billingo_plus_migration_skip',
				nonce: wc_billingo_plus_params.nonces.settings
			};

			//Show loading indicator
			$notice.block({
				message: null,
				overlayCSS: {
					background: '#FFFFFF url(' + wc_billingo_plus_params.loading + ') no-repeat center',
					backgroundSize: '16px 16px',
					opacity: 0.6
				}
			});

			//Send the request
			$.post(ajaxurl, data, function(response) {

				//Hide loading indicator
				$notice.unblock();

				//Hide the notice
				$notice.slideUp();

			});

			return false;
		}
	}

	//Init migrate actions
	if($('.wc-billingo-plus-migrate').length) {
		wc_billingo_plus_migrate.init();
	}

});
</script>