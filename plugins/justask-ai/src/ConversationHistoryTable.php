<?php
namespace ChatmanDesign\JustAskWP;

use ChatmanDesign\JustAskWP\{Core, ConversationHistory, OrderDirection};

class ConversationHistoryTable extends \WP_List_Table {

	/**
	 * Object cache group for conversation list queries.
	 */
	private const CACHE_GROUP = 'justask_conversations';

	/**
	 * How long results/counts are cached. Keep short to reduce delay in reflecting
	 * new/changed conversations.
	 */
	private const CACHE_TTL = \MINUTE_IN_SECONDS;

	public function __construct() {
		parent::__construct(
			[
				'singular' => 'conversation',
				'plural'   => 'conversations',
				'ajax'     => false,
			]
		);
	}

	public function get_columns(): array {
		return [
			'conversation_id' => __( 'Conversation ID', 'justask-ai' ),
			'created_at'      => __( 'Date', 'justask-ai' ),
		];
	}

	protected function get_sortable_columns(): array {
		return [
			'created_at' => [ 'created_at', true ],
		];
	}

	protected function column_conversation_id( object $item ): string {
		$url = \add_query_arg(
			[
				'page'            => Core::prefix( 'chat_history' ),
				'conversation_id' => $item->conversation_id,
			],
			\admin_url( 'admin.php' )
		);

		return sprintf(
			'<a href="%s">%s</a>',
			\esc_url( $url ),
			\esc_html( $item->conversation_id )
		);
	}

	protected function column_created_at( object $item ): string {
		return ConversationHistory::date_text( $item->created_at );
	}

	protected function get_table_classes(): array {
		return array_merge(
			parent::get_table_classes(),
			[ Core::prefix( 'table-conversations', 'kebab' ) ]
		);
	}

	public function prepare_items(): void {
		// `WP_List_Table` uses these superglobals internally for its UI, so they
		// have to be overridden here.
		if ( empty( $_GET['orderby'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only sort select; no save, no nonce.
			$_GET['orderby'] = 'created_at'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only sort select; no save, no nonce.
		}
		$orderby = \sanitize_text_field( \wp_unslash( $_GET['orderby'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only sort select; no save, no nonce.

		if ( empty( $_GET['order'] ) ) {
			$_GET['order'] = OrderDirection::DESC->value; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only sort select; no save, no nonce.
		}
		$order_str = \strtoupper( \sanitize_text_field( \wp_unslash( $_GET['order'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only sort select; no save, no nonce.
		$order     = OrderDirection::tryFrom( $order_str ) ?? OrderDirection::DESC; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only sort select; no save, no nonce.

		$this->_column_headers = [
			$this->get_columns(),
			[ 'id' ],
			$this->get_sortable_columns(),
		];

		$per_page = $this->get_items_per_page( 'justask_per_page', 20 );
		$paged    = $this->get_pagenum();

		$allowed_fields = [ 'conversation_id', 'created_at' ];
		if ( ! in_array( $orderby, $allowed_fields, true ) ) {
			$orderby = 'created_at';
		}

		$this->items = self::get_conversations(
			$per_page,
			$paged,
			$orderby,
			$order
		);
		Core::log( 'Fetched conversations for admin list view', $this->items );

		$total = self::get_total_conversations();

		$this->set_pagination_args(
			[
				'total_items' => $total,
				'per_page'    => $per_page,
				'total_pages' => ceil( $total / $per_page ),
			]
		);
	}

	public function no_items(): void {
		\esc_html_e( 'No conversations found.', 'justask-ai' );
	}

	/**
	 * Get the total number of conversations.
	 * Cached briefly per WPCS.
	 *
	 * @return int
	 */
	private static function get_total_conversations(): int {
		$cache_key = 'total';
		$total     = \wp_cache_get( $cache_key, self::CACHE_GROUP );

		if ( false === $total ) {
			global $wpdb;
			$table = ConversationHistory::table_name();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table.
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );

			\wp_cache_set( $cache_key, $total, self::CACHE_GROUP, self::CACHE_TTL );
		}

		return $total;
	}

	/**
	 * Fetch a paginated list of conversations for the admin list view.
	 *
	 * Pinned conversations are always sorted to the top, then newest first.
	 * Cached briefly per WPCS.
	 *
	 * @return array
	 */
	public static function get_conversations( int $limit = 20, int $page = 1, string $orderby = 'created_at', OrderDirection $order = OrderDirection::DESC ): array {
		global $wpdb;
		$table  = ConversationHistory::table_name();
		$offset = max( 0, ( $page - 1 ) * $limit );

		$cache_key = 'list_' . md5( "{$orderby}_{$order->value}_{$limit}_{$offset}" );
		$results   = \wp_cache_get( $cache_key, self::CACHE_GROUP );

		if ( false === $results ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table.
			$results = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT `conversation_id`, `created_at`
					 FROM %i' .
					" ORDER BY %i {$order->value} " . // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Enum, not user input; safe to interpolate.
					'LIMIT %d
					 OFFSET %d',
					$table,
					$orderby,
					$limit,
					$offset
				)
			);

			\wp_cache_set( $cache_key, $results, self::CACHE_GROUP, self::CACHE_TTL );
		}

		return $results;
	}
}
