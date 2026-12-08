<?php
/**
 * The first run on a shop that already has orders: documents may have been issued before, by an
 * earlier version of the plugin or another program, whose data this version does not read. Until
 * the merchant confirms where the numbering goes on (Settings → Numbering), no invoice, credit note
 * or sales document is issued: a number used twice cannot be taken back.
 *
 * The merchant is also told of delivery methods in the shipping zones that no plugin provides any
 * more (buyers see none of them), so an update that left the checkout without delivery shows at once.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Install;

use BulCommerce\Admin\SettingsPage;
use BulCommerce\Settings;

final class NumberingCheck {

	/** "todo" on the first run, then "pending" (waiting for the merchant) or "done". */
	public const OPTION = 'bulcom_numbering_check';

	public static function register(): void {
		add_action( 'admin_init', array( self::class, 'resolve' ) );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
		add_action( 'admin_post_bulcom_confirm_numbering', array( self::class, 'handle_confirm' ) );
	}

	/** Called on the first run of this version on a site (no tables version stored before). */
	public static function first_run(): void {
		if ( false === get_option( self::OPTION ) ) {
			update_option( self::OPTION, 'todo', true );
		}
	}

	/** Decides, once the shop is loaded, whether it has a history to take care of. */
	public static function resolve(): void {
		// Either shop. Asked for WooCommerce alone, this question was never answered at all on a shop
		// selling through FluentCart only: the option stayed at "todo", which is not "pending", so the
		// pause never came on and the first document took number 1 - over whatever numbers the shop's
		// earlier program had already given out. The one thing that cannot be taken back.
		if ( 'todo' !== get_option( self::OPTION ) || ! \BulCommerce\Store::any() ) {
			return;
		}
		global $wpdb;
		$documents = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Schema::documents_table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the plugin's own table name, not input.
		update_option( self::OPTION, ! $documents && self::shop_has_orders() ? 'pending' : 'done', true );
	}

	/** Whether the shop has sold anything before this plugin began keeping its documents. */
	private static function shop_has_orders(): bool {
		if ( function_exists( 'wc_get_orders' ) && wc_get_orders( array( 'type' => 'shop_order', 'limit' => 1, 'return' => 'ids', 'status' => array_keys( wc_get_order_statuses() ) ) ) ) {
			return true;
		}
		if ( ! \BulCommerce\Store::has_fluent() || ! class_exists( '\FluentCart\App\Models\Order' ) ) {
			return false;
		}
		$rows = \FluentCart\App\Models\Order::query()->limit( 1 )->pluck( 'id' );
		return array() !== (array) ( is_array( $rows ) ? $rows : $rows->toArray() );
	}

	public static function pending(): bool {
		// Decide the numbering now if the first run has not been resolved yet (resolve() otherwise waits for
		// admin_init): a front-end order placed before any admin page is opened - after an auto-update, say -
		// must still find the pause active, or it could issue a document that reuses an earlier system's numbers.
		if ( 'todo' === get_option( self::OPTION ) ) {
			self::resolve();
		}
		return 'pending' === get_option( self::OPTION );
	}

	public static function confirm(): void {
		update_option( self::OPTION, 'done', true );
	}

	/**
	 * Delivery methods in the zones whose plugin is gone.
	 *
	 * @return string[] "zone: method id"
	 */
	public static function orphan_methods(): array {
		global $wpdb;
		if ( ! function_exists( 'WC' ) || ! WC()->shipping() ) {
			return array();
		}
		$known = array_keys( WC()->shipping()->get_shipping_methods() );
		$rows  = (array) $wpdb->get_results( "SELECT m.method_id, m.zone_id, z.zone_name FROM {$wpdb->prefix}woocommerce_shipping_zone_methods m LEFT JOIN {$wpdb->prefix}woocommerce_shipping_zones z ON z.zone_id = m.zone_id WHERE m.is_enabled = 1", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WooCommerce's zone table, read once on an admin screen.
		$out   = array();
		foreach ( $rows as $row ) {
			if ( ! in_array( (string) $row['method_id'], $known, true ) ) {
				$out[] = ( '' !== (string) $row['zone_name'] ? $row['zone_name'] : __( 'Locations not covered by your other zones', 'bulcommerce' ) ) . ': ' . $row['method_id'];
			}
		}
		return array_values( array_unique( $out ) );
	}

	public static function notice(): void {
		// A shop that issues no documents has no numbering to check, and this notice cannot be dismissed
		// — only answered. Asking it to answer a question about something it has switched off is a
		// warning on every admin page for nothing. The state is kept: switch documents back on and the
		// question comes back with it.
		if ( ! self::pending() || ! Settings::documents_enabled() || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$orphans = self::orphan_methods();
		echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'BulCommerce: check the document numbering before the first document.', 'bulcommerce' ) . '</strong></p>';
		echo '<p>' . esc_html__( 'This shop has earlier orders. If invoices, credit notes or sales documents were issued before (by an earlier version of BulCommerce or another program), set the next numbers so none is used twice. Until you confirm, no documents are issued; orders are taken as usual.', 'bulcommerce' ) . '</p>';
		if ( $orphans ) {
			echo '<p>' . esc_html__( 'These delivery methods in your shipping zones no longer exist, so buyers do not see them. Add the BulCommerce courier methods to the zones:', 'bulcommerce' ) . ' ' . esc_html( implode( ', ', $orphans ) ) . '</p>';
		}
		// A second way to answer it, right here: confirm and never show it again, without leaving the page.
		// Confirming starts the document issuing, so a shop with earlier documents is warned to set the
		// numbering first before it hides the notice.
		$dismiss_warning = esc_js( __( 'This starts issuing documents. If this shop issued invoices before, set the numbering first. Hide this notice?', 'bulcommerce' ) );
		echo '<p><a class="button button-primary" href="' . esc_url( SettingsPage::section_url( 'documents' ) . '#numbering' ) . '">' . esc_html__( 'Check the numbering', 'bulcommerce' ) . '</a> ';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
		wp_nonce_field( 'bulcom_confirm_numbering' );
		echo '<input type="hidden" name="action" value="bulcom_confirm_numbering">';
		echo '<input type="hidden" name="bulcom_numbering_dismiss" value="1">';
		echo '<button type="submit" class="button" onclick="return confirm(\'' . $dismiss_warning . '\')">' . esc_html__( 'Read, do not show again', 'bulcommerce' ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the message is escaped with esc_js above.
		echo '</form></p></div>';
	}

	public static function handle_confirm(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'bulcommerce' ), 403 );
		}
		check_admin_referer( 'bulcom_confirm_numbering' );
		self::confirm();
		// Dismissed from the admin notice: stay where the merchant was, instead of going to the numbering.
		$dismissed = isset( $_POST['bulcom_numbering_dismiss'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['bulcom_numbering_dismiss'] ) );
		$back      = $dismissed ? wp_get_referer() : '';
		wp_safe_redirect( '' !== (string) $back ? (string) $back : SettingsPage::section_url( 'documents' ) . '#numbering' );
		exit;
	}

	/** The confirmation form, shown in the numbering section while pending. */
	public static function form(): void {
		if ( ! self::pending() || ! Settings::documents_enabled() ) {
			return;
		}
		?>
		<div class="bulcom-alert" style="margin:0 0 12px">
			<p style="margin:0 0 8px"><?php esc_html_e( 'Documents are paused. Set the next number of each series you used before (below), then confirm. If this shop never issued documents, confirm right away.', 'bulcommerce' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0">
				<?php wp_nonce_field( 'bulcom_confirm_numbering' ); ?>
				<input type="hidden" name="action" value="bulcom_confirm_numbering">
				<button class="bulcom-btn bulcom-btn--small"><?php esc_html_e( 'The numbering is checked: issue documents', 'bulcommerce' ); ?></button>
			</form>
		</div>
		<?php
	}
}
