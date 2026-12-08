<?php
/**
 * Swish onboarding popup html
 *
 * @package Wetail\Swish
 */

namespace Wetail\Payments\Swish;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

?>

<div class="wetail-swish-settings-sidebar">
	<!-- Swish service status -->
	<div class="wetail-swish-settings-sidebar__section">
		<h3 class="wetail-swish-settings-sidebar__section-title">
			<?php _e( 'Swish service status', 'wetail-payments-swish' ); ?>
		</h3>
		<div class="wetail-swish-settings-sidebar__section-content">
			<!--<div class="wetail-swish-settings-sidebar__section-status">
				<div class="wetail-swish-settings-sidebar__section-status-icon"></div>
				<span><?php /*_e( 'All Systems Operational', 'wetail-payments-swish' ); */?></span>
			</div>-->
			<div class="wetail-swish-settings-sidebar__section-text">
				<?php _e( 'Subscribe to swish service update', 'wetail-payments-swish' ); ?>
			</div>
			<a href="https://status.swish.nu/" target="_blank"
			   class="wetail-swish-settings-sidebar__section-link wetail-swish-settings-sidebar__section-link--blue">
				<?php _e( 'Read more', 'wetail-payments-swish' ); ?>
			</a>
		</div>
	</div>

	<!-- Onboarding assistance -->
	<div class="wetail-swish-settings-sidebar__section">
		<h3 class="wetail-swish-settings-sidebar__section-title">
			<?php _e( 'Onboarding assistance', 'wetail-payments-swish' ); ?>
		</h3>
		<ul class="wetail-swish-settings-sidebar__section-list">
			<li class="wetail-swish-settings-sidebar__section-item wetail-swish-settings-sidebar__section-item--whole-link">
				<a href="https://docs.wetail.io/woocommerce/sahar-installerar-du-swish-till-woocommerce/"
				   class="wetail-swish-settings-sidebar__section-link wetail-swish-settings-sidebar__section-link--external wetail-swish-settings-sidebar__section-link--doc"
				   target="_blank"><?php _e( 'Onboarding documentation', 'wetail-payments-swish' ); ?></a>
			</li>
			<li class="wetail-swish-settings-sidebar__section-item wetail-swish-settings-sidebar__section-item--whole-link">
				<a href="https://docs.wetail.io/woocommerce/sahar-installerar-du-swish-till-woocommerce/"
				   class="wetail-swish-settings-sidebar__section-link wetail-swish-settings-sidebar__section-link--external wetail-swish-settings-sidebar__section-link--video"
				   target="_blank"><?php _e( 'Video instructions', 'wetail-payments-swish' ); ?></a>
			</li>
			<li class="wetail-swish-settings-sidebar__section-item wetail-swish-settings-sidebar__section-item--whole-link">
				<a href="https://wetail.io/support/"
				   class="wetail-swish-settings-sidebar__section-link wetail-swish-settings-sidebar__section-link--external wetail-swish-settings-sidebar__section-link--support"
				   target="_blank"><?php _e( 'Support', 'wetail-payments-swish' ); ?></a>
			</li>
		</ul>
	</div>

	<!-- Shop upgrades -->
	<div class="wetail-swish-settings-sidebar__section">
		<h3 class="wetail-swish-settings-sidebar__section-title wetail-swish-settings-sidebar__section-title--stars">
			<?php _e( 'Shop upgrades', 'wetail-payments-swish' ); ?>
		</h3>
		<ul class="wetail-swish-settings-sidebar__section-list">
			<li class="wetail-swish-settings-sidebar__section-item">
				<h5><?php _e( 'Automate your accounting', 'wetail-payments-swish' ); ?></h5>
				<p><?php _e( 'Integrate your shop with smart integrations to Fortnox, Visma or Economic', 'wetail-payments-swish' ) ?></p>
				<a href="https://wetail.io/plugins-for-woocommerce-e-handel/?filter_kategori=affarssystem&query_type_kategori=or"
				   class="wetail-swish-settings-sidebar__section-link wetail-swish-settings-sidebar__section-link--blue"
				   target="_blank">
					<?php _e( 'Read more', 'wetail-payments-swish' ) ?>
				</a>
			</li>
			<li class="wetail-swish-settings-sidebar__section-item">
				<h5><?php _e( 'Wetail Shipping', 'wetail-payments-swish' ); ?></h5>
				<p><?php _e( 'Automate your deliveries and create shipping labels on the fly.', 'wetail-payments-swish' ) ?></p>
				<p><?php _e( 'No platform fee | Pay as you go', 'wetail-payments-swish' ) ?></p>
				<a href="https://wetail.io/integrationer/wetail-shipping/"
				   class="wetail-swish-settings-sidebar__section-link wetail-swish-settings-sidebar__section-link--blue"
				   target="_blank">
					<?php _e( 'Read more', 'wetail-payments-swish' ) ?>
				</a>
			</li>
			<li class="wetail-swish-settings-sidebar__section-item">
				<h5><?php _e( 'Lightning fast hosting', 'wetail-payments-swish' ); ?></h5>
				<p><?php _e( 'Get more sales with state of the art hosting with Wetail', 'wetail-payments-swish' ) ?></p>
				<a href="https://wetail.io/priser/"
				   class="wetail-swish-settings-sidebar__section-link wetail-swish-settings-sidebar__section-link--blue"
				   target="_blank">
					<?php _e( 'Read more', 'wetail-payments-swish' ) ?>
				</a>
			</li>
		</ul>
	</div>
</div>
