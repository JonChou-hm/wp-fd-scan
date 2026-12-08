<?php
/**
 * Admin view: ad units list.
 *
 * @package TruceLabelAds
 * @var TLAds_Admin $admin
 * @var array       $settings
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template partial; these variables are scoped to the including admin controller method, not the global namespace.

$units         = isset( $settings['units'] ) ? $settings['units'] : array();
$labels        = TLAds_Networks::labels();
$add_url       = $admin->action_url( 'add', 0 );
$placement_lbl = array(
	'manual'          => __( 'Manual (shortcode/widget)', 'truce-label-ads' ),
	'before_content'  => __( 'Before content', 'truce-label-ads' ),
	'after_content'   => __( 'After content', 'truce-label-ads' ),
	'both_content'    => __( 'Before & after content', 'truce-label-ads' ),
	'after_paragraph' => __( 'After paragraph', 'truce-label-ads' ),
	'header'          => __( 'Header (site-wide)', 'truce-label-ads' ),
	'footer'          => __( 'Footer (site-wide)', 'truce-label-ads' ),
);
?>

<div class="tlads-panel">
	<div class="tlads-panel-head">
		<div>
			<h2><span class="dashicons dashicons-screenoptions"></span> <?php esc_html_e( 'Ad Units', 'truce-label-ads' ); ?></h2>
			<p class="tlads-sub"><?php esc_html_e( 'Each unit is one ad. Pick a network, enter your IDs, choose where it shows.', 'truce-label-ads' ); ?></p>
		</div>
		<a class="button button-primary button-hero" href="<?php echo esc_url( $add_url ); ?>"><span class="dashicons dashicons-plus-alt2"></span> <?php esc_html_e( 'Add Ad Unit', 'truce-label-ads' ); ?></a>
	</div>

	<?php if ( empty( $units ) ) : ?>
		<div class="tlads-empty">
			<span class="dashicons dashicons-megaphone"></span>
			<h3><?php esc_html_e( 'No ad units yet', 'truce-label-ads' ); ?></h3>
			<p><?php esc_html_e( 'Create your first ad unit to start showing ads safely.', 'truce-label-ads' ); ?></p>
			<a class="button button-primary button-hero" href="<?php echo esc_url( $add_url ); ?>"><span class="dashicons dashicons-plus-alt2"></span> <?php esc_html_e( 'Add Ad Unit', 'truce-label-ads' ); ?></a>
		</div>
	<?php else : ?>
		<div class="tlads-cards">
			<?php
			foreach ( $units as $u ) :
				$id        = (int) $u['id'];
				$edit_url  = $admin->page_url( TLAds_Admin::SLUG, array( 'edit' => $id ) );
				$del_url   = $admin->action_url( 'delete', $id );
				$tog_url   = $admin->action_url( 'toggle', $id );
				$net       = isset( $labels[ $u['network'] ] ) ? $labels[ $u['network'] ] : $u['network'];
				$place     = isset( $placement_lbl[ $u['placement'] ] ) ? $placement_lbl[ $u['placement'] ] : $u['placement'];
				$is_on     = ! empty( $u['enabled'] );
				$ready     = TLAds_Networks::is_configured( $u );
				?>
				<div class="tlads-card <?php echo $is_on ? 'is-on' : 'is-off'; ?>">
					<div class="tlads-card-top">
						<a class="tlads-card-title" href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( $u['name'] ); ?></a>
						<a class="tlads-toggle <?php echo $is_on ? 'on' : ''; ?>" href="<?php echo esc_url( $tog_url ); ?>" title="<?php echo $is_on ? esc_attr__( 'Enabled — click to disable', 'truce-label-ads' ) : esc_attr__( 'Disabled — click to enable', 'truce-label-ads' ); ?>"><span class="tlads-toggle-knob"></span></a>
					</div>
					<div class="tlads-card-meta">
						<span class="tlads-chip tlads-chip-net"><?php echo esc_html( $net ); ?></span>
						<span class="tlads-chip"><span class="dashicons dashicons-location"></span> <?php echo esc_html( $place ); ?></span>
						<?php if ( ! $ready ) : ?>
							<span class="tlads-chip tlads-chip-warn"><span class="dashicons dashicons-warning"></span> <?php esc_html_e( 'Needs IDs', 'truce-label-ads' ); ?></span>
						<?php endif; ?>
					</div>
					<div class="tlads-card-foot">
						<code class="tlads-shortcode" data-copy='[tlads_ad id="<?php echo esc_attr( $id ); ?>"]'>[tlads_ad id="<?php echo esc_html( $id ); ?>"]</code>
						<div class="tlads-card-actions">
							<a class="tlads-link" href="<?php echo esc_url( $edit_url ); ?>" title="<?php esc_attr_e( 'Edit', 'truce-label-ads' ); ?>"><span class="dashicons dashicons-edit"></span></a>
							<a class="tlads-link tlads-danger js-tlads-delete" href="<?php echo esc_url( $del_url ); ?>" title="<?php esc_attr_e( 'Delete', 'truce-label-ads' ); ?>"><span class="dashicons dashicons-trash"></span></a>
						</div>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
</div>

<div class="tlads-promo">
	<div class="tlads-promo-icon dashicons dashicons-video-alt3"></div>
	<div class="tlads-promo-body">
		<strong><?php esc_html_e( 'Monetize your videos with VAST ads', 'truce-label-ads' ); ?></strong>
		<p><?php esc_html_e( 'Truce Label Video Player plays your videos with VAST pre-roll, mid-roll, and post-roll ads — and you control the mid-roll intervals. A premium upgrade for serious video monetization.', 'truce-label-ads' ); ?></p>
	</div>
	<a class="tlads-promo-cta" href="https://checkout.freemius.com/plugin/31537/plan/51775/?trial=paid" target="_blank" rel="noopener">
		<?php esc_html_e( 'Start free trial', 'truce-label-ads' ); ?> <span class="dashicons dashicons-external"></span>
	</a>
</div>
