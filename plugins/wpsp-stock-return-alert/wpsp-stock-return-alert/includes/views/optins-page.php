<?php
/**
 * Opt-ins tab — the waitlist table.
 *
 * Expects $optins (array of row objects) to be set by
 * Settings::render_settings_page().
 *
 * @package WPSPStockReturnAlert
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// $optins: array<int, object> rows from the opt-ins table (id, product_id, email, notified, confirmed, created_at, notified_at).
// $pagination: ready-made page links (escaped by paginate_links()), or null when everything fits on one page.
?>
<h2><?php esc_html_e( 'Waitlist', 'wpsp-stock-return-alert' ); ?></h2>

<?php if ( $optins ) : ?>
	<table class="widefat striped">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Product', 'wpsp-stock-return-alert' ); ?></th>
				<th><?php esc_html_e( 'Email', 'wpsp-stock-return-alert' ); ?></th>
				<th><?php esc_html_e( 'Status', 'wpsp-stock-return-alert' ); ?></th>
				<th><?php esc_html_e( 'Requested', 'wpsp-stock-return-alert' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $optins as $wpsp_stock_return_alert_optin ) : ?>
				<?php
				$wpsp_stock_return_alert_product = function_exists( 'wc_get_product' ) ? wc_get_product( $wpsp_stock_return_alert_optin->product_id ) : false;
				?>
				<tr>
					<td>
						<?php if ( $wpsp_stock_return_alert_product ) : ?>
							<a href="<?php echo esc_url( get_edit_post_link( $wpsp_stock_return_alert_optin->product_id ) ); ?>"><?php echo esc_html( $wpsp_stock_return_alert_product->get_name() ); ?></a>
						<?php else : ?>
							<?php echo esc_html__( '(product no longer exists)', 'wpsp-stock-return-alert' ); ?>
						<?php endif; ?>
					</td>
					<td><?php echo esc_html( $wpsp_stock_return_alert_optin->email ); ?></td>
					<td>
						<?php if ( ! (int) $wpsp_stock_return_alert_optin->confirmed ) : ?>
							<span class="wpsp-stock-return-alert-status wpsp-stock-return-alert-status--unconfirmed"><?php esc_html_e( 'Unconfirmed', 'wpsp-stock-return-alert' ); ?></span>
						<?php elseif ( \WPSPStockReturnAlert\Config::STATE_NOTIFIED === (int) $wpsp_stock_return_alert_optin->notified ) : ?>
							<span class="wpsp-stock-return-alert-status wpsp-stock-return-alert-status--notified"><?php esc_html_e( 'Notified', 'wpsp-stock-return-alert' ); ?></span>
						<?php else : ?>
							<span class="wpsp-stock-return-alert-status wpsp-stock-return-alert-status--waiting"><?php esc_html_e( 'Waiting', 'wpsp-stock-return-alert' ); ?></span>
						<?php endif; ?>
					</td>
					<td><?php echo esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $wpsp_stock_return_alert_optin->created_at ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<?php if ( $pagination ) : ?>
		<div class="tablenav"><div class="tablenav-pages"><?php echo wp_kses_post( $pagination ); ?></div></div>
	<?php endif; ?>
<?php else : ?>
	<p><?php esc_html_e( 'No restock requests yet.', 'wpsp-stock-return-alert' ); ?></p>
<?php endif; ?>
