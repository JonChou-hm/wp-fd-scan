<?php
/**
 * WordPress Privacy API integration.
 *
 * @package WPSPStockReturnAlert
 */

declare(strict_types=1);

namespace WPSPStockReturnAlert;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers privacy policy content, a personal data exporter, and an eraser
 * for the email addresses collected via the restock notify-me form.
 *
 * @since 1.0.0
 */
class Privacy {

	/**
	 * Registers all Privacy API hooks.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_init', array( self::class, 'add_privacy_policy_content' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'register_eraser' ) );
	}

	/**
	 * Adds this plugin's disclosure text to Settings → Privacy.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public static function add_privacy_policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content = '<p>' . esc_html__( 'When a visitor asks to be notified about a restocked product, WPSP Stock Return Alert stores the email address they submit, along with the product they asked about, so it can email them once. It first emails a confirmation link to that address, and every restock email contains an unsubscribe link. Requests that are never confirmed are deleted after seven days, and requests that have been emailed are deleted after 90 days. To limit spam it counts form submissions per visitor using a salted hash of the IP address, and it caps the confirmation emails sent to one address using a salted hash of that address; both hashes are kept for one hour. This data is not shared with any third party.', 'wpsp-stock-return-alert' ) . '</p>';

		wp_add_privacy_policy_content(
			esc_html__( 'WPSP Stock Return Alert', 'wpsp-stock-return-alert' ),
			wp_kses_post( $content )
		);
	}

	/**
	 * Registers the personal data exporter for restock opt-ins.
	 *
	 * @since  1.0.0
	 * @param  array<string, mixed> $exporters Registered exporters.
	 * @return array<string, mixed>
	 */
	public static function register_exporter( array $exporters ): array {
		$exporters['wpsp-stock-return-alert'] = array(
			'exporter_friendly_name' => esc_html__( 'WPSP Stock Return Alert', 'wpsp-stock-return-alert' ),
			'callback'               => array( self::class, 'export_data' ),
		);

		return $exporters;
	}

	/**
	 * Exports opt-in rows for a given email address.
	 *
	 * @since  1.0.0
	 * @param  string $email_address Email address to export data for.
	 * @param  int    $page          Pagination page (starts at 1).
	 * @return array{data: array<int, mixed>, done: bool}
	 */
	public static function export_data( string $email_address, int $page = 1 ): array {
		global $wpdb;

		$number       = 100;
		$offset       = ( $page - 1 ) * $number;
		$table_name   = $wpdb->prefix . Config::OPTINS_TABLE;
		$export_items = array();

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
			$wpdb->prepare(
				'SELECT * FROM %i WHERE email = %s LIMIT %d OFFSET %d',
				$table_name,
				$email_address,
				$number,
				$offset
			)
		);

		// Load every referenced product in one query instead of one per row.
		_prime_post_caches( array_map( 'intval', wp_list_pluck( $rows, 'product_id' ) ), false, false );

		foreach ( $rows as $row ) {
			$product      = function_exists( 'wc_get_product' ) ? wc_get_product( $row->product_id ) : false;
			$product_name = $product ? $product->get_name() : (string) $row->product_id;

			$export_items[] = array(
				'group_id'    => 'wpsp-stock-return-alert-optins',
				'group_label' => esc_html__( 'WPSP Stock Return Alert Opt-ins', 'wpsp-stock-return-alert' ),
				'item_id'     => 'wpsp-stock-return-alert-optin-' . $row->id,
				'data'        => array(
					array(
						'name'  => esc_html__( 'Email', 'wpsp-stock-return-alert' ),
						'value' => esc_html( $row->email ),
					),
					array(
						'name'  => esc_html__( 'Product', 'wpsp-stock-return-alert' ),
						'value' => esc_html( $product_name ),
					),
					array(
						'name'  => esc_html__( 'Date', 'wpsp-stock-return-alert' ),
						'value' => esc_html( $row->created_at ),
					),
					array(
						'name'  => esc_html__( 'Email confirmed', 'wpsp-stock-return-alert' ),
						'value' => $row->confirmed ? esc_html__( 'Yes', 'wpsp-stock-return-alert' ) : esc_html__( 'No', 'wpsp-stock-return-alert' ),
					),
					array(
						'name'  => esc_html__( 'Restock email sent', 'wpsp-stock-return-alert' ),
						'value' => Config::STATE_NOTIFIED === (int) $row->notified ? esc_html( (string) $row->notified_at ) : esc_html__( 'No', 'wpsp-stock-return-alert' ),
					),
				),
			);
		}

		return array(
			'data' => $export_items,
			'done' => count( $rows ) < $number,
		);
	}

	/**
	 * Registers the personal data eraser for restock opt-ins.
	 *
	 * @since  1.0.0
	 * @param  array<string, mixed> $erasers Registered erasers.
	 * @return array<string, mixed>
	 */
	public static function register_eraser( array $erasers ): array {
		$erasers['wpsp-stock-return-alert'] = array(
			'eraser_friendly_name' => esc_html__( 'WPSP Stock Return Alert', 'wpsp-stock-return-alert' ),
			'callback'             => array( self::class, 'erase_data' ),
		);

		return $erasers;
	}

	/**
	 * Erases opt-in rows for a given email address.
	 *
	 * @since  1.0.0
	 * @param  string $email_address Email address to erase data for.
	 * @param  int    $page          Pagination page. Unused: each call deletes up to
	 *                                $number rows outright, so a re-query on the next
	 *                                page (if any) naturally picks up the remainder —
	 *                                required by the wp_privacy_personal_data_erasers
	 *                                callback signature regardless.
	 * @return array{items_removed: int, items_retained: bool, messages: array<int, string>, done: bool}
	 */
	public static function erase_data( string $email_address, int $page = 1 ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		global $wpdb;

		$number     = 100;
		$table_name = $wpdb->prefix . Config::OPTINS_TABLE;

		// One statement removes the whole batch, rather than a query per row.
		$items_removed = (int) $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
			$wpdb->prepare(
				'DELETE FROM %i WHERE email = %s LIMIT %d',
				$table_name,
				$email_address,
				$number
			)
		);

		return array(
			'items_removed'  => $items_removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => $items_removed < $number,
		);
	}
}
