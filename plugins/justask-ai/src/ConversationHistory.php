<?php
namespace ChatmanDesign\JustAskWP;

use ChatmanDesign\JustAskWP\{Core, ConversationHistoryTable};

/**
 * Class ConversationHistory
 *
 * Tracks conversation IDs reported by the client, requests conversation data on
 * demand, and provides an admin review UI.
 *
 * @package ChatmanDesign\JustAskWP
 * @since 0.4.0
 */
class ConversationHistory {
	public const NAME = 'Conversations';

	private const DB_VERSION        = '1.0'; // Bump when table schema changes.
	private const DB_VERSION_OPTION = 'justask_conversation_history_db_version';
	private const RETENTION_DAYS    = 30;
	private const CACHE_GROUP       = 'justask_conversations';


	//# Setup

	public static function init( string $main_file ): void {
		self::maybe_create_table();

		\add_action( 'admin_menu', [ __CLASS__, 'add_admin_page' ] );
		\add_action( 'admin_enqueue_scripts', [ __CLASS__, 'admin_enqueue_scripts' ] );
		\add_action( 'rest_api_init', [ __CLASS__, 'register_rest_routes' ] );

		\register_activation_hook( $main_file, [ __CLASS__, 'maybe_create_table' ] );
	}

	/**
	 * Create or upgrade the conversations table if the schema version has changed.
	 * Safe to run repeatedly — exits immediately when version matches.
	 */
	public static function maybe_create_table(): void {
		// if ( \get_option( self::DB_VERSION_OPTION ) === self::DB_VERSION ) {
		//  return;
		// }

		global $wpdb;

		$table           = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		// dbDelta only makes changes when they are needed, so re-running
		// on upgrade is safe and will add new columns / indexes as required.
		$sql = 'CREATE TABLE `' . $table . '` (
			conversation_id    varchar(255)         NOT NULL,
			page_url           varchar(2083)            NULL DEFAULT NULL,
			content            longtext                 NULL DEFAULT NULL,
			content_fetched_at datetime                 NULL DEFAULT NULL,
			pinned             tinyint(1)           NOT NULL DEFAULT 0,
			created_at         datetime             NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (conversation_id),
			KEY          idx_created_at (created_at),
			KEY          idx_pinned (pinned)
		) ' . $charset_collate . ';';

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		\dbDelta( $sql );

		// autoload = false: this option is only needed at init, not on every page load.
		\update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
	}


	//# REST API

	public static function register_rest_routes(): void {
		$namespace = Core::$api_namespace;

		// Public: Client reports a new conversation ID.
		\register_rest_route(
			$namespace,
			'/conversation',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ __CLASS__, 'handle_report_conversation' ],
				'permission_callback' => '__return_true',
				'args'                => [
					'conversation_id' => [
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => static function ( $value ): bool {
							return is_string( $value ) && strlen( $value ) > 0 && strlen( $value ) <= 255;
						},
					],
					'page_url'        => [
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'esc_url_raw',
					],
				],
			]
		);

		// Admin: Fetch or refresh the content of a conversation.
		\register_rest_route(
			$namespace,
			'/conversation/(?P<conversation_id>[a-zA-Z0-9_-]+)/fetch',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ __CLASS__, 'handle_fetch_conversation' ],
				'permission_callback' => static function (): bool {
					return \current_user_can( 'manage_options' );
				},
				'args'                => [
					'conversation_id' => [
						'required' => true,
						'type'     => 'string',
					],
				],
			]
		);

		// Admin: Toggle pinned.
		\register_rest_route(
			$namespace,
			'/conversation/(?P<conversation_id>[a-zA-Z0-9_-]+)/pin',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ __CLASS__, 'handle_toggle_pin' ],
				'permission_callback' => static function (): bool {
					return \current_user_can( 'manage_options' );
				},
				'args'                => [
					'conversation_id' => [
						'required' => true,
						'type'     => 'string',
					],
				],
			]
		);
	}

	/**
	 * Handle a conversation ID report from the client.
	 *
	 * Idempotent: duplicate conversation_ids are silently ignored via
	 * INSERT IGNORE + the unique index on conversation_id.
	 */
	public static function handle_report_conversation( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; idempotent write, not cacheable.
		$result = $wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (conversation_id, page_url) VALUES (%s, %s)',
				self::table_name(),
				$request->get_param( 'conversation_id' ),
				$request->get_param( 'page_url' ) ?: null
			)
		);

		if ( $result === false ) {
			Core::log( 'ConversationHistory failed to insert conversation: ' . $wpdb->last_error );
			return new \WP_Error(
				'db_error',
				__( 'Failed to record conversation.', 'justask-ai' ),
				[ 'status' => 500 ]
			);
		}

		self::prune();

		return new \WP_REST_Response( [ 'success' => true ], 200 );
	}

	/**
	 * Fetch the conversation items from the AI service and cache it.
	 *
	 * On a failed refresh, the existing cached content is returned alongside
	 * the error so the admin page can degrade gracefully.
	 */
	public static function handle_fetch_conversation( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		global $wpdb;
		$table           = self::table_name();
		$conversation_id = $request->get_param( 'conversation_id' );

		$row = self::get_conversation( $conversation_id );

		if ( ! $row ) {
			return new \WP_Error(
				'not_found',
				__( 'Conversation record not found.', 'justask-ai' ),
				[ 'status' => 404 ]
			);
		}

		$response = self::fetch_conversation( $row->conversation_id );

		if ( \is_wp_error( $response ) ) {
			// Return the error, but include any cached content so the admin
			// page can show "failed to refresh — here's the last saved version."
			$data = [
				'error'      => $response->get_error_message(),
				'error_code' => $response->get_error_code(),
			];

			if ( $row->content ) {
				$data['content']            = json_decode( $row->content );
				$data['content_fetched_at'] = $row->content_fetched_at;
				$data['stale']              = true;
			}

			$http_status = $response->get_error_code() === 'conversation_not_found' ? 404 : 502;
			return new \WP_REST_Response( $data, $http_status );
		}

		// Cache the response.
		$now = \current_time( 'mysql' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table.
		$wpdb->update(
			$table,
			[
				'content'            => \wp_json_encode( $response ),
				'content_fetched_at' => $now,
			],
			[ 'conversation_id' => $conversation_id ],
			[ '%s', '%s' ],
			[ '%s' ]
		);

		wp_cache_delete( $conversation_id, self::CACHE_GROUP );

		return new \WP_REST_Response(
			[
				'content'            => $response,
				'content_fetched_at' => $now,
			],
			200
		);
	}

	/**
	 * Toggle the pinned status of a conversation.
	 *
	 * Pinned conversations are excluded from automatic pruning. They remain
	 * until an admin unpins them, at which point they will be removed on the
	 * next prune pass.
	 */
	public static function handle_toggle_pin( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		global $wpdb;
		$table           = self::table_name();
		$conversation_id = $request->get_param( 'conversation_id' );

		$row = self::get_conversation( $conversation_id );

		if ( ! $row ) {
			return new \WP_Error(
				'not_found',
				__( 'Conversation record not found.', 'justask-ai' ),
				[ 'status' => 404 ]
			);
		}

		$new_pinned = $row->pinned ? 0 : 1;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table.
		$wpdb->update(
			$table,
			[ 'pinned' => $new_pinned ],
			[ 'conversation_id' => $conversation_id ],
			[ '%s' ],
			[ '%s' ]
		);

		wp_cache_delete( $conversation_id, self::CACHE_GROUP );

		return new \WP_REST_Response( [ 'pinned' => (bool) $new_pinned ], 200 );
	}


	//# Service integration

	/**
	 * Retrieve a conversation object from the AI service.
	 *
	 * @return \OpenAI\Responses\Responses\RetrieveResponse|\WP_Error
	 */
	private static function fetch_conversation( string $conversation_id ): \OpenAI\Responses\Conversations\ConversationItemList|\WP_Error {
		try {
			$api      = Core::get_openai();
			$response = $api->conversations()->items()->list( $conversation_id );

			return $response;
		} catch ( \OpenAI\Exceptions\ErrorException $e ) {
			if ( $e->getCode() === 404 ) {
				return new \WP_Error(
					'conversation_not_found',
					__(
						'Conversation not found. Conversations are only retained by the service for 30 days.',
						'justask-ai'
					)
				);
			}

			// HTTP error we weren't expecting (4xx/5xx other than 404).
			Core::log( 'ConversationHistory: Service error for ' . $conversation_id . ': ' . $e->getMessage() );
			return new \WP_Error(
				'service_error',
				sprintf(
					/* translators: %d: HTTP status code */
					__( 'An unexpected error occurred while loading this conversation (HTTP %d). Please try again later.', 'justask-ai' ),
					$e->getCode()
				)
			);

		} catch ( \OpenAI\Exceptions\TransporterException $e ) {
			Core::log( 'ConversationHistory: Connection error for ' . $conversation_id . ': ' . $e->getMessage() );
			return new \WP_Error(
				'connection_error',
				__( 'Could not connect to the service. Please check your connection and try again.', 'justask-ai' )
			);

		} catch ( \Exception $e ) {
			Core::log( "ConversationHistory: Unexpected service error for {$conversation_id}: {$e->getMessage()}" );
			Core::log( 'Response:', $e );
			return new \WP_Error(
				'service_error',
				__( 'An unexpected error occurred while loading this conversation. Please try again later.', 'justask-ai' )
			);
		}
	}

	/**
	 * Fetch a conversation from the service, cache it, and return the row.
	 * Used during server-side page render when content is not yet cached.
	 *
	 * @return object|null The updated DB row on success, null on failure.
	 */
	private static function fetch_and_cache( object $row ): ?object {
		global $wpdb;

		$response = self::fetch_conversation( $row->conversation_id );

		if ( \is_wp_error( $response ) ) {
			return null;
		}

		$now = \current_time( 'mysql' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table.
		$wpdb->update(
			self::table_name(),
			[
				'content'            => \wp_json_encode( $response ),
				'content_fetched_at' => $now,
			],
			[ 'conversation_id' => $row->conversation_id ],
			[ '%s', '%s' ],
			[ '%s' ]
		);

		wp_cache_delete( $row->conversation_id, self::CACHE_GROUP );

		$row->content            = \wp_json_encode( $response );
		$row->content_fetched_at = $now;

		return $row;
	}


	//# Data helpers

	/**
	 * Delete unpinned conversations older than the retention period.
	 *
	 * Called after every successful report. The DELETE runs against
	 * the indexed created_at column, so it stays cheap even at scale.
	 */
	public static function prune(): void {
		global $wpdb;
		$table = self::table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table.
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE `pinned` = 0 AND `created_at` < ( NOW() - INTERVAL %d DAY )',
				$table,
				self::RETENTION_DAYS
			)
		);

		wp_cache_flush_group( self::CACHE_GROUP );
	}

	/**
	 * Get a conversation from the DB by internal id.
	 */
	public static function get_conversation( string $conversation_id ): ?object {
		$cached = wp_cache_get( $conversation_id, self::CACHE_GROUP );
		if ( false !== $cached ) {
			return $cached;
		}

		global $wpdb;
		$table = self::table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table.
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE conversation_id = %s LIMIT 1', $table, $conversation_id )
		) ?: null;

		if ( $row ) {
			wp_cache_set( $conversation_id, $row, self::CACHE_GROUP );
		}

		return $row;
	}

	/**
	 * The fully-qualified conversations table name.
	 */
	public static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . Core::prefix( 'conversations' );
	}


	//# Admin page

	/**
	 * Hook suffix of this plugin's Conversations admin page, set by
	 * add_admin_page(). Used to scope admin_enqueue_scripts() to this page only.
	 */
	private static string $admin_page_hook = '';

	public static function add_admin_page(): void {
		self::$admin_page_hook = (string) \add_submenu_page(
			Core::prefix( 'admin' ),
			self::NAME,
			self::NAME,
			'manage_options',
			Core::prefix( 'chat_history' ),
			[ __CLASS__, 'render_admin_page' ]
		);
	}

	/**
	 * Enqueue styles and scripts for the Conversations admin page.
	 *
	 * @param string $hook_suffix The current admin page.
	 *
	 * @return void
	 */
	public static function admin_enqueue_scripts( string $hook_suffix ): void {
		if ( $hook_suffix !== self::$admin_page_hook ) {
			return;
		}

		Core::enqueue_admin_assets();
	}

	/**
	 * Route to list view or single conversation view depending on whether
	 * a conversation id param is present.
	 */
	public static function render_admin_page(): void {
		if ( ! \current_user_can( 'manage_options' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view select; no save, no nonce.
		$conversation_id = isset( $_GET['conversation_id'] ) ? sanitize_text_field( wp_unslash( $_GET['conversation_id'] ) ) : null;

		if ( $conversation_id ) {
			self::render_single_conversation_page( $conversation_id );
		} else {
			self::render_conversations_page();
		}
	}

	/**
	 * Render the conversation list view.
	 */
	private static function render_conversations_page(): void {
		$table = new ConversationHistoryTable();
		$table->prepare_items();
		?>
		<div class="wrap">
			<h1><?php echo \esc_html( self::NAME ); ?></h1>

			<form method="get">
				<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination param; no save, no nonce. ?>
				<input type="hidden" name="page" value="<?php echo isset( $_GET['page'] ) ? \esc_attr( \sanitize_text_field( \wp_unslash( $_GET['page'] ) ) ) : ''; ?>">
				<?php $table->display(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Render single conversation.
	 */
	private static function render_single_conversation_page( string $conversation_id ): void {
		$row = self::get_conversation( $conversation_id );

		$list_url = \add_query_arg(
			[ 'page' => Core::prefix( 'chat_history' ) ],
			\admin_url( 'admin.php' )
		);

		if ( ! $row ) {
			?>
			<div class="wrap">
				<a href="<?php echo \esc_url( $list_url ); ?>">&larr; <?php \esc_html_e( 'Back to Chat History', 'justask-ai' ); ?></a>
				<div class="notice notice-error" style="margin-top: 1rem;"><p><?php \esc_html_e( 'Conversation not found.', 'justask-ai' ); ?></p></div>
			</div>
			<?php
			return;
		}

		// Fetch from service if not cached.
		$fetch_error = null;
		if ( ! $row->content ) {
			$fetched = self::fetch_and_cache( $row );
			if ( $fetched ) {
				$row = $fetched;
			} else {
				// Re-fetch the row to get any partial state, then record the error.
				$row         = self::get_conversation( $conversation_id ) ?? $row;
				$fetch_error = self::fetch_conversation( $row->conversation_id );
			}
		}

		$content  = $row->content ? json_decode( $row->content, true ) : null;
		$messages = self::extract_messages( $content );

		$rest_base = \rest_url( Core::$api_namespace );
		$is_pinned = (bool) $row->pinned;
		?>
		<div class="wrap">
			<a href="<?php echo \esc_url( $list_url ); ?>">&larr; <?php \esc_html_e( 'Back to Conversations', 'justask-ai' ); ?></a>

			<h1 style="margin-top: 0.5rem;"><?php \esc_html_e( 'Conversation', 'justask-ai' ); ?></h1>

			<?php if ( $fetch_error && \is_wp_error( $fetch_error ) ) : ?>
				<div class="notice notice-error"><p><?php echo \esc_html( $fetch_error->get_error_message() ); ?></p></div>
			<?php endif; ?>

			<div class="justask-conversation-meta">
				<div class="justask-conversation-meta__actions">
					<button
						id="justask-pin-button"
						class="button"
						data-pinned="<?php echo \esc_attr( $is_pinned ? '1' : '0' ); ?>"
						data-url="<?php echo \esc_url( $rest_base . '/conversation/' . $conversation_id . '/pin' ); ?>"
						title="<?php \esc_attr_e( 'Unpinned conversations are only stored for 30 days', 'justask-ai' ); ?>"
					>
						<?php echo $is_pinned ? \esc_html__( '📌 Unpin', 'justask-ai' ) : \esc_html__( '📌 Pin', 'justask-ai' ); ?>
					</button>
					<?php if ( $row->content ) : ?>
						<button
							id="justask-refresh-button"
							class="button"
							data-url="<?php echo \esc_url( $rest_base . '/conversation/' . $conversation_id . '/fetch' ); ?>"
						>
							<?php \esc_html_e( '↻ Refresh', 'justask-ai' ); ?>
						</button>
						<?php if ( $row->content_fetched_at ) : ?>
							<div id="justask-fetched-at"><?php \esc_html_e( 'Last fetched', 'justask-ai' ); ?> <span id="justask-fetched-at-value"><?php echo \esc_html( $row->content_fetched_at ); ?></span></div>
						<?php endif; ?>
					<?php endif; ?>
				</div><!-- actions -->
				<div><strong><?php \esc_html_e( 'Date:', 'justask-ai' ); ?></strong> <?php echo \wp_kses( self::date_text( $row->created_at ), [ 'span' => [ 'title' => true ] ] ); ?></div>
				<?php if ( $row->page_url ) : ?>
					<div><strong><?php \esc_html_e( 'Page:', 'justask-ai' ); ?></strong> <a href="<?php echo \esc_url( $row->page_url ); ?>" target="_blank"><?php echo \esc_html( $row->page_url ); ?></a></div>
				<?php endif; ?>
				<div><strong><?php \esc_html_e( 'Conversation ID:', 'justask-ai' ); ?></strong> <?php echo \esc_html( $row->conversation_id ); ?></div>
			</div>

			<?php if ( ! empty( $messages ) ) : ?>
				<div class="justask-conversation-messages" id="justask-conversation-messages">
					<?php foreach ( $messages as $message ) : ?>
						<div class="justask-conversation-message justask-conversation-message--<?php echo \esc_attr( $message['role'] ); ?>">
							<div class="justask-conversation-message__role"><?php echo \esc_html( $message['role'] === 'user' ? ucfirst( $message['role'] ) : 'AI' ); ?></div>
							<div><?php echo \wp_kses_post( nl2br( \esc_html( $message['text'] ) ) ); ?></div>
						</div>
					<?php endforeach; ?>
				</div>
			<?php elseif ( ! $fetch_error ) : ?>
				<p><?php \esc_html_e( 'No messages found in this conversation.', 'justask-ai' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Extract a flat array of { role, text } message objects from the stored
	 * conversation content JSON.
	 *
	 * The OpenAI Responses API returns output as an array of items. Each item
	 * has a `type` (e.g. "message") and a `content` array of parts. Input
	 * messages from the user are in the top-level `input` array.
	 *
	 * @param  array|null $content Decoded JSON content from the DB.
	 * @return array<int, array{role: string, text: string}>
	 */
	private static function extract_messages( ?array $content ): array {
		if ( empty( $content['data'] ) || ! is_array( $content['data'] ) ) {
			return [];
		}

		$messages = [];

		foreach ( $content['data'] as $entry ) {
			$item = $entry['item'] ?? null;

			if ( ! $item || ( $item['type'] ?? '' ) !== 'message' ) {
				continue;
			}

			$role = $item['role'] ?? 'user';
			$text = self::extract_text_from_content_parts( $item['content'] ?? [] );

			if ( $text !== '' ) {
				$messages[] = [
					'role' => $role,
					'text' => $text,
				];
			}
		}

		return array_reverse( $messages );
	}

	/**
	 * Concatenate text from an array of OpenAI content parts.
	 *
	 * @param  array $parts
	 * @return string
	 */
	private static function extract_text_from_content_parts( array $parts ): string {
		if ( is_string( $parts ) ) {
			return $parts;
		}

		$text = '';
		foreach ( $parts as $part ) {
			if ( is_string( $part ) ) {
				$text .= $part;
			} elseif ( isset( $part['text'] ) ) {
				$text .= $part['text'];
			}
		}
		return trim( $text );
	}

	public static function date_text( string $datetime ): string {
		return '<span title="' . \esc_attr( $datetime ) . '">' . esc_html(
			wp_date(
				get_option( 'date_format' ) . ' ' . get_option( 'time_format' ),
				mysql2date( 'U', $datetime )
			)
		) . '</span>';
	}
} // ConversationHistory
