<?php
/**
 * Order edit screen metabox listing DisputeGuard disputes.
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce\Admin;

use DisputeGuard\WooCommerce\Api\Client;
use DisputeGuard\WooCommerce\Config;
use DisputeGuard\WooCommerce\Mapping\Money;
use DisputeGuard\WooCommerce\Settings;
use DisputeGuard\WooCommerce\Support\OrderMeta;
use DisputeGuard\WooCommerce\Sync\OrderSync;

defined( 'ABSPATH' ) || exit;

/**
 * HPOS-compatible metabox (screen id from wc_get_page_screen_id( 'shop-order' )).
 */
class OrderMetabox {

	const CACHE_PREFIX = 'disputeguard_disputes_';
	const CACHE_TTL    = 600;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * API client.
	 *
	 * @var Client
	 */
	private $client;

	/**
	 * Order sync.
	 *
	 * @var OrderSync
	 */
	private $order_sync;

	/**
	 * Notices.
	 *
	 * @var Notices
	 */
	private $notices;

	/**
	 * Constructor.
	 *
	 * @param Settings  $settings   Settings.
	 * @param Client    $client     Client.
	 * @param OrderSync $order_sync Order sync.
	 * @param Notices   $notices    Notices.
	 */
	public function __construct( Settings $settings, Client $client, OrderSync $order_sync, Notices $notices ) {
		$this->settings   = $settings;
		$this->client     = $client;
		$this->order_sync = $order_sync;
		$this->notices    = $notices;
	}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'add_meta_boxes', array( $this, 'add' ) );
		add_action( 'admin_post_disputeguard_sync_order', array( $this, 'sync_now' ) );
	}

	/**
	 * Add the metabox to the order edit screen (legacy or HPOS).
	 */
	public function add(): void {
		if ( ! function_exists( 'wc_get_page_screen_id' ) || ! current_user_can( Config::CAPABILITY ) ) {
			return;
		}
		add_meta_box(
			'disputeguard-disputes',
			__( 'DisputeGuard', 'disputeguard' ),
			array( $this, 'render' ),
			wc_get_page_screen_id( 'shop-order' ),
			'side',
			'default'
		);
	}

	/**
	 * Render.
	 *
	 * @param \WP_Post|\WC_Order $post_or_order Post (legacy) or order (HPOS).
	 */
	public function render( $post_or_order ): void {
		$order = $post_or_order instanceof \WC_Order ? $post_or_order : wc_get_order( $post_or_order instanceof \WP_Post ? $post_or_order->ID : 0 );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		if ( ! $this->settings->is_connected() ) {
			printf(
				'<p>%s <a href="%s">%s</a></p>',
				esc_html__( 'DisputeGuard is not connected.', 'disputeguard' ),
				esc_url( Config::settings_url() ),
				esc_html__( 'Connect now', 'disputeguard' )
			);
			return;
		}

		$result = $this->disputes( (int) $order->get_id() );

		if ( null === $result ) {
			echo '<p>' . esc_html__( 'Disputes could not be loaded right now.', 'disputeguard' ) . '</p>';
		} elseif ( empty( $result ) ) {
			echo '<p>' . esc_html__( 'No disputes for this order.', 'disputeguard' ) . '</p>';
		} else {
			echo '<ul class="disputeguard-disputes">';
			foreach ( $result as $dispute ) {
				$this->render_dispute( $dispute );
			}
			echo '</ul>';
		}

		$synced_at = (string) $order->get_meta( OrderMeta::SYNCED_AT, true );
		$error     = (string) $order->get_meta( OrderMeta::SYNC_ERROR, true );

		echo '<p class="description">';
		if ( '' !== $synced_at ) {
			echo esc_html(
				sprintf(
					/* translators: %s: date. */
					__( 'Last synced: %s', 'disputeguard' ),
					SettingsPage::format_date( $synced_at )
				)
			);
		} else {
			esc_html_e( 'Not synced yet.', 'disputeguard' );
		}
		echo '</p>';

		if ( '' !== $error ) {
			echo '<p class="description" style="color:#b32d2e;">' . esc_html( $error ) . '</p>';
		}

		$url = wp_nonce_url(
			add_query_arg(
				array(
					'action'   => 'disputeguard_sync_order',
					'order_id' => (int) $order->get_id(),
				),
				admin_url( 'admin-post.php' )
			),
			'disputeguard_sync_order_' . (int) $order->get_id()
		);
		printf( '<p><a class="button" href="%s">%s</a></p>', esc_url( $url ), esc_html__( 'Sync now', 'disputeguard' ) );
	}

	/**
	 * One dispute row.
	 *
	 * @param array<string, mixed> $dispute Dispute.
	 */
	private function render_dispute( array $dispute ): void {
		$id       = isset( $dispute['id'] ) ? (string) $dispute['id'] : '';
		$currency = isset( $dispute['currency'] ) ? (string) $dispute['currency'] : '';
		$amount   = isset( $dispute['amount'] ) ? (int) $dispute['amount'] : 0;
		$status   = isset( $dispute['status'] ) ? (string) $dispute['status'] : '';
		$reason   = isset( $dispute['reason'] ) ? (string) $dispute['reason'] : '';
		$due      = isset( $dispute['evidence_due_by'] ) ? (string) $dispute['evidence_due_by'] : '';

		$formatted_amount = function_exists( 'wc_price' )
			? wp_strip_all_tags( wc_price( Money::from_minor( $amount, $currency ), array( 'currency' => strtoupper( $currency ) ) ) )
			: number_format( Money::from_minor( $amount, $currency ), Money::decimals( $currency ) ) . ' ' . strtoupper( $currency );
		?>
		<li class="disputeguard-dispute">
			<strong><?php echo esc_html( ucwords( str_replace( '_', ' ', $status ) ) ); ?></strong>
			&middot; <?php echo esc_html( $formatted_amount ); ?>
			<?php if ( '' !== $reason ) : ?>
				<br /><span><?php echo esc_html( ucwords( str_replace( '_', ' ', $reason ) ) ); ?></span>
			<?php endif; ?>
			<?php if ( '' !== $due ) : ?>
				<br /><span>
				<?php
				/* translators: %s: due date. */
				echo esc_html( sprintf( __( 'Evidence due: %s', 'disputeguard' ), SettingsPage::format_date( $due ) ) );
				?>
				</span>
			<?php endif; ?>
			<?php if ( isset( $dispute['packet']['score'] ) ) : ?>
				<br /><span>
				<?php
				/* translators: %d: evidence score 0-100. */
				echo esc_html( sprintf( __( 'Evidence score: %d/100', 'disputeguard' ), (int) $dispute['packet']['score'] ) );
				?>
				</span>
			<?php endif; ?>
			<?php if ( '' !== $id ) : ?>
				<br /><a href="<?php echo esc_url( Config::dispute_url( $id ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View in DisputeGuard', 'disputeguard' ); ?></a>
			<?php endif; ?>
		</li>
		<?php
	}

	/**
	 * Disputes for an order (cached for 10 minutes). Null on API failure.
	 *
	 * @param int $order_id Order id.
	 * @return array<int, array<string, mixed>>|null
	 */
	public function disputes( int $order_id ): ?array {
		$key    = self::CACHE_PREFIX . $order_id;
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$response = $this->client->list_disputes(
			array(
				'order_external_id' => (string) $order_id,
				'per_page'          => 25,
			)
		);
		if ( ! $response->ok() ) {
			return null;
		}

		$data     = $response->data();
		$disputes = isset( $data['data'] ) && is_array( $data['data'] ) ? array_values( array_filter( $data['data'], 'is_array' ) ) : array();
		set_transient( $key, $disputes, self::CACHE_TTL );

		return $disputes;
	}

	/**
	 * admin-post: sync one order immediately.
	 */
	public function sync_now(): void {
		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified below.
		if ( ! current_user_can( Config::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'disputeguard' ), 403 );
		}
		check_admin_referer( 'disputeguard_sync_order_' . $order_id );

		$order = wc_get_order( $order_id );
		if ( ! OrderSync::is_syncable( $order ) ) {
			wp_die( esc_html__( 'This order cannot be synced.', 'disputeguard' ) );
		}

		$response = $this->order_sync->sync( $order );
		delete_transient( self::CACHE_PREFIX . $order_id );

		if ( $response->ok() ) {
			$this->notices->add( 'success', __( 'Order synced to DisputeGuard.', 'disputeguard' ) );
		} else {
			/* translators: %s: error. */
			$this->notices->add( 'error', sprintf( __( 'Order sync failed: %s', 'disputeguard' ), $response->summary() ) );
		}

		wp_safe_redirect( $order->get_edit_order_url() );
		exit;
	}
}
