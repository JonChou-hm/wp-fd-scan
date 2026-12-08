<?php
namespace ChatmanDesign\JustAskWP;

use ChatmanDesign\JustAskWP\Admin;
use ChatmanDesign\JustAskWP\Admin\Settings;
use WP_Query;

class Exporter {
	public static string $meta_exported_id;
	public static string $meta_exported_date;
	public static string $meta_export_is_current;
	public static string $action_export_loop;
	public static string $lock_option;
	public static array $post_types;

	public static $batch_size_default  = 100;
	public static $batch_sleep_default = 1;

	/**
	 * Hook suffix of the Uploader admin page, set by add_admin_page(). Used to
	 * scope admin_enqueue_scripts() to this page only.
	 */
	private static string $export_page_hook = '';

	/**
	 * Estimated max time for a single post upload. Multiplied by batch size to get
	 * the lock TTL, so a crashed export does not stall the loop.
	 */
	private const EST_SECONDS_PER_UPLOAD = 5;

	/**
	 * Hook methods
	 *
	 * @return void
	 */
	public static function init(): void {
		// Init properties
		self::$meta_exported_id       = '_' . Core::prefix( 'exported_id' );
		self::$meta_exported_date     = '_' . Core::prefix( 'exported_date' );
		self::$meta_export_is_current = '_' . Core::prefix( 'export_is_current' );
		self::$action_export_loop     = Core::prefix( 'export_loop' );
		self::$lock_option            = Core::prefix( 'export_lock' );

		// Add hooks
		\add_action( 'admin_menu', [ __CLASS__, 'add_admin_page' ] );
		\add_action( 'admin_enqueue_scripts', [ __CLASS__, 'admin_enqueue_scripts' ] );

		\add_filter( Core::prefix( 'settings_sections' ), [ __CLASS__, 'register_settings_section' ] );
		\add_action( Core::prefix( 'register_settings' ), [ __CLASS__, 'register_settings' ] );

		\add_action( 'rest_api_init', [ __CLASS__, 'register_rest_routes' ] );
		\add_filter( 'cron_schedules', [ __CLASS__, 'filter_cron_schedules' ] );

		\add_action( 'add_meta_boxes', [ __CLASS__, 'add_meta_box' ] );
		\add_filter( 'default_hidden_meta_boxes', [ __CLASS__, 'filter_default_hidden_meta_boxes' ], 10, 2 );

		// Hooks: Handle exports
		\add_action( self::$action_export_loop, [ __CLASS__, 'export_loop' ] );
		\add_action( 'save_post', [ __CLASS__, 'remove_export_is_current' ] );
		\add_action( 'transition_post_status', [ __CLASS__, 'on_transition_post_status' ], 10, 3 );
		\add_action( 'wp_trash_post', [ __CLASS__, 'delete_export_for_post' ] );
		\add_action( 'before_delete_post', [ __CLASS__, 'delete_export_for_post' ] );
		\add_action( 'update_option_' . Core::prefix( 'core_settings' ), [ __CLASS__, 'on_post_types_option_saved' ], 10, 0 );
	} // init

	public static function get_exportable_post_types(): array {
		if ( ! isset( self::$post_types ) ) {
			$post_types = [];

			// Get array of public post types
			$post_type_objects = get_post_types(
				[
					'public' => true,
				],
				'objects'
			);

			foreach ( $post_type_objects as $slug => $object ) {
				$post_types[ $slug ] = $object->label;
			}
			$post_types = \apply_filters(
				Core::prefix( 'export_post_types' ),
				$post_types
			);

			// Exclude specific post types
			$excluded_types = \apply_filters(
				Core::prefix( 'export_excluded_post_types' ),
				[
					'attachment', // Attachment posts won't have useful content
				]
			);
			foreach ( $post_types as $slug => $_ ) {
				if ( in_array( $slug, $excluded_types, true ) ) {
					unset( $post_types[ $slug ] );
				}
			}
			self::$post_types = $post_types;
		}

		return self::$post_types;
	}

	/**
	 * Get the export data for the current post in The Loop.
	 *
	 * @return array
	 */
	public static function the_post_export_data(): array {
		$data = [];

		$data['title']         = \get_the_title();
		$data['type']          = \get_post_type();
		$data['url']           = \get_the_permalink();
		$data['date_modified'] = \get_the_modified_date();
		$data['summary']       = \get_the_excerpt();

		\ob_start();
		\the_content();
		if ( \method_exists( 'ChatmanDesign\CD_Blocks', 'the_blocks' ) ) {
			// Quick & dirty CD Blocks integration
			\ChatmanDesign\CD_Blocks::the_blocks();
		}
		$data['content'] = \ob_get_clean();

		/**
		 * Filter the array of data to be exported for each post.
		 *
		 * Runs within The Loop, so standard WP functions can be used to access
		 * additional post data, meta fields, etc.
		 *
		 * @since 0.1.0
		 * @param array $data Post data to be exported.
		 * @return array
		 */
		return \apply_filters( Core::prefix( 'post_export_data' ), $data );
	} // the_post_export_data

	/**
	 * Export public posts to OpenAI file search.
	 *
	 * @return int Number of posts found for export, or false on failure.
	 */
	public static function export( int $batch_size = null ): int {
		// Get required settings
		$batch_size = $batch_size ?? Admin::require_option( 'batch_size', 'uploader_settings' );

		// Get a batch of posts
		$posts      = self::query_posts_to_export();
		$post_count = $posts->found_posts;

		if ( $posts->have_posts() ) {
			// Initialize OpenAI client
			$vector_store_id = self::ensure_vector_store();
			$api             = Core::get_openai();

			while ( $posts->have_posts() ) {
				$posts->the_post();

				try {
								$json = json_encode( self::the_post_export_data() );

								// Core::log("Exporting post: {$json}");

								$temp_file_name = \urlencode( \get_the_permalink() );
								$temp_file_path = tempnam( sys_get_temp_dir(), $temp_file_name ) . '.json';
								file_put_contents( $temp_file_path, $json );

								// Upload to OpenAI
								$response = $api->files()->upload(
									[
										'purpose' => 'assistants',
										// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- OpenAI SDK requires a native file stream resource; WP_Filesystem has no equivalent.
										'file'    => fopen( $temp_file_path, 'r' ),
									]
								);

								// Close and clean up the temporary file
								wp_delete_file( $temp_file_path );

								// Check for successful response
					if ( isset( $response->id ) ) {
						$file_id = $response->id;

						$api->vectorStores()->files()->create(
							vectorStoreId: $vector_store_id,
							parameters: [
								'file_id' => $file_id,
							],
						);

						// Update meta
						$prev_exported_id = \get_post_meta( \get_the_ID(), self::$meta_exported_id, true );
						\update_post_meta( \get_the_ID(), self::$meta_exported_id, $file_id );
						\update_post_meta( \get_the_ID(), self::$meta_export_is_current, 1 );

						// Clean up old file (if any)
						if ( $prev_exported_id ) {
									self::delete_exported_file( $prev_exported_id );
						}
					} else {
						Core::log( "Failed to upload file: {$response}" );
					}
				} catch ( \Throwable $e ) {
					Core::log(
						'Failed to export post ' . get_the_ID() . ': ' . get_class( $e ) .
						' in ' . $e->getFile() . ' on line ' . $e->getLine() .
						' with message: ' . $e->getMessage() .
						"\nStack trace:\n" . $e->getTraceAsString()
					);
					continue; // Skip post, continue batch
				}
			} // while have posts
			wp_reset_postdata();
		} // if have posts

		return $post_count;
	} // export

	public static function export_loop(): void {
		$lock = self::acquire_lock();
		if ( ! $lock ) {
			Core::log( 'Export loop skipped: another export is already running.' );
			return;
		}

		try {
			$batch_size = Admin::require_option( 'batch_size', 'uploader_settings' );

			Core::log( "Exporting batch of {$batch_size} posts" );
			$posts_found = self::export();

			Core::log( "Found {$posts_found} posts to export" );

			if ( $posts_found <= $batch_size ) {
				// No more posts pending.
				Core::log( 'No posts pending. Stopping export loop.' );
				self::stop_export_loop();
			}
		} catch ( \Throwable $e ) {
			Core::log(
				__FUNCTION__ . ' failed: ' . get_class( $e ) .
				' in ' . $e->getFile() . ' on line ' . $e->getLine() .
				' with message: ' . $e->getMessage() .
				"\nStack trace:\n" . $e->getTraceAsString()
			);
		} finally {
			self::release_lock( $lock );
		}
	} // export_loop

	public static function delete_exported_file( string $file_id ): bool {
		try {
			$api = Core::get_openai();

			$response = $api->files()->delete( $file_id );

			Core::log( "Deleting export file {$response->id}: {$response->deleted}" );
			if ( ! $response->deleted ) {
				Core::log( "Failed to delete {$response->id}" );
			}

			return $response->deleted;
		} catch ( \Exception $e ) {
			Core::log( "Delete request failed for {$file_id}: {$e->getMessage()}" );
			return false;
		}
	}

	public static function delete_export_for_post( int $post_id ): bool {
		$exported_id = \get_post_meta( $post_id, self::$meta_exported_id, true );

		if ( ! $exported_id ) {
			return true; // No export ID, so we're all good.
		}

		$result = self::delete_exported_file( $exported_id );

		if ( $result ) {
			\delete_post_meta( $post_id, self::$meta_exported_id );
			\delete_post_meta( $post_id, self::$meta_export_is_current );
		}

		return $result;
	}

	public static function query_posts_to_export( ?int $batch_size = null, array $extend_query = [] ): \WP_Query {
		$batch_size = $batch_size ?? Admin::require_option( 'batch_size', 'uploader_settings' );
		$post_types = Admin::require_option( 'post_types', 'core_settings' );
		$post_types = is_array( $post_types ) ? array_keys( $post_types ) : [];
		$post_types = \apply_filters( Core::prefix( 'query_posts_to_export_post_types' ), $post_types );

		// Get the posts
		$posts = new WP_Query(
			[
				'post_type'      => $post_types,
				'post_status'    => 'publish',
				'has_password'   => false,
				'posts_per_page' => $batch_size,
				'meta_query'     => [
					[
						'key'     => self::$meta_export_is_current,
						'compare' => 'NOT EXISTS',
					],
				],
			] + $extend_query
		);

		return $posts;
	} // query_posts_to_export

	public static function count_posts_to_export(): int {
		return self::query_posts_to_export( 0 )->found_posts;
	}

	/**
	 * Handle form actions for the export page.
	 *
	 * @param  string $action
	 * @return array [string success|error|info, string message]
	 */
	public static function handle_export_page_actions( string $action ): array {
		switch ( $action ) {
			case 'start_export':
				// Start the export loop
				$result = self::start_export_loop();

				// Display the result message
				if ( $result ) {
					return [ 'success', __( 'Started upload process.', 'justask-ai' ) ];
				} else {
					return [ 'error', __( 'Failed to start upload process.', 'justask-ai' ) ];
				}
			case 'stop_export':
				// Stop the export loop
				$result = self::stop_export_loop();

				// Display the result message
				if ( $result ) {
					return [ 'success', __( 'Stopped upload process.', 'justask-ai' ) ];
				} else {
					return [ 'error', __( 'Failed to stop upload process.', 'justask-ai' ) ];
				}
			case 'remove_postmeta':
				$result = self::remove_postmeta();

				// Display the result message
				if ( $result ) {
					return [
						'success',
						sprintf(
							/* translators: %d: number of posts whose export status was reset */
							__( 'Reset export status for %d posts.', 'justask-ai' ),
							$result
						),
					];
				} else {
					return [
						'info',
						__( 'Tried to reset export status for all posts, but no posts were changed. This usually means no posts had been exported yet, or at least not since export status was last reset.', 'justask-ai' ),
					];
				}
			case 'remove_vector_store':
				$result = Admin::set_option( 'vector_store_id', '' );

				// Display the result message
				if ( $result ) {
					return [ 'success', __( 'Removed vector store. You probably want to reset export status next.', 'justask-ai' ) ];
				} else {
					return [ 'info', __( "Failed to remove vector store. That really shouldn't happen.", 'justask-ai' ) ];
				}
			default:
				return [ 'error', __( 'Unrecognized request.', 'justask-ai' ) ];
		} // switch action
	} // handle_export_page_actions()

	public static function render_export_page(): void {
		// Check if the button was clicked and handle the export
		$action = Core::prefix( 'action' );

		try {

			$count_to_export = \number_format_i18n( self::count_posts_to_export() );

			if ( isset( $_POST[ $action ] ) ) {
				check_admin_referer( Core::prefix( 'export_action' ) );

				$requested_action = sanitize_text_field( wp_unslash( $_POST[ $action ] ) );

				$notice      = self::handle_export_page_actions( $requested_action );
				$boilerplate = ( $notice[0] === 'error' ) ? __( 'Please try again later. If this issue persists, please contact customer support.', 'justask-ai' ) : '';
				printf(
					'<div class="notice notice-%s"><p>%s %s</p></div>',
					esc_attr( $notice[0] ),
					esc_html( $notice[1] ),
					esc_html( $boilerplate )
				);
			} // if post action

			// Check for in-progress export loop
			$next_scheduled = \wp_next_scheduled( self::$action_export_loop );
			if ( $next_scheduled ) {
				$progress_message  = '<div class="notice notice-info"><p><b>Upload in progress.</b> %s There are ' . esc_html( $count_to_export ) . ' posts pending. If this is a large number, it may take awhile. You may navigate away from this page and check back later.</p></div>';
				$batch_in_progress = self::is_locked();
				$until_next        = $next_scheduled - \time();

				// TODO: Would be nice to get this wired up to some ajax to update automatically
				if ( $batch_in_progress ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- developer-defined template, not user input.
					\printf( $progress_message, \esc_html__( 'Currently processing a batch.', 'justask-ai' ) );
				} elseif ( $until_next > -10 ) {
					$max_until_next = \max( $until_next, 0 );
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- developer-defined template, not user input.
					\printf( $progress_message, esc_html( sprintf( 'The next batch will be processed in %d seconds.', $max_until_next ) ) );
				} else {
					$abs_until_next = \abs( $until_next );
					\printf(
						'<div class="notice notice-warning"><p><b>Upload may be stalled.</b> %s</p></div>',
						esc_html( sprintf( "The next batch should have been processed %d seconds ago but hasn't run. Try refreshing. If you still see this message, stop the upload and restart it. If the problem still persists, this server may not support WordPress's built-in scheduler (WP-Cron). Contact your admin or host for further assistance.", $abs_until_next ) )
					);
				}
			}

			if ( \defined( '\JUSTASK_VECTOR_STORE_ID' ) ) {
				echo '<div class="notice notice-info"><p>' . \esc_html__( 'Using manually configured data store.', 'justask-ai' ) . '</p></div>';
			} elseif ( empty( Admin::get_option( 'vector_store_id' ) ) ) {
				echo '<div class="notice notice-info"><p>' . \esc_html__( 'Data store not found. Start Upload to initialize a new data store.', 'justask-ai' ) . '</p></div>';
			}
		} catch ( AdminOptionInvalidException $e ) {
			echo '<div class="notice notice-error"><p>';
			printf(
				/* translators: %1$s: the specific error message, %2$s: plugin name */
				esc_html__( 'Required settings are missing or invalid: %1$s Go to %2$s Settings to configure.', 'justask-ai' ),
				esc_html( $e->getMessage() ),
				esc_html( Core::$name )
			);
			echo '</p></div>';
		}
		?>
		<div class="wrap">
			<h1><?php \esc_html_e( 'Upload Posts to AI Data Store', 'justask-ai' ); ?></h1>
			<p>
				<b><?php \esc_html_e( 'Upload Status', 'justask-ai' ); ?></b>:
				<?php
				if ( isset( $count_to_export ) ) {
					printf(
						esc_html(
							/* translators: %s: number of posts pending export */
							_n(
								'%s post pending.',
								'%s posts pending.',
								$count_to_export,
								'justask-ai'
							)
						),
						esc_html( number_format_i18n( $count_to_export ) )
					);
				} else {
					esc_html_e( 'Unknown.', 'justask-ai' );
				}
				?>
			</p>

			<?php
			$export_post_types = Settings::instance()->get_export_post_types();
			$export_post_types = is_array( $export_post_types ) ? \implode( ', ', $export_post_types ) : 'None';
			?>
			<p>Included post types: <?php echo esc_html( $export_post_types ); ?>.</p>

			<?php if ( $next_scheduled ) : ?>
				<form method="POST">
					<input type="hidden" name="<?php echo \esc_attr( Core::prefix( 'action' ) ); ?>" value="stop_export">
					<?php wp_nonce_field( Core::prefix( 'export_action' ) ); ?>
					<?php \submit_button( 'Stop Upload' ); ?>
				</form>
			<?php else : ?>
			<form method="POST">
				<input type="hidden" name="<?php echo \esc_attr( Core::prefix( 'action' ) ); ?>" value="start_export">
				<?php wp_nonce_field( Core::prefix( 'export_action' ) ); ?>
				<?php \submit_button( 'Start Upload' ); ?>
			</form>
			<?php endif; ?>

			<details class="justask-advanced-tools__container">
				<summary class="justask-advanced-tools__summary">Advanced Tools</summary>
				<p class="justask-advanced-tools__warning"><b>WARNING:</b> These buttons perform <b>mass actions that cannot be
						undone</b> and have no confirmation. <br>Please <b>collapse this section unless you are absolutely sure you
						know what you're doing.</b></p>

				<div class="justask-advanced-tools__actions">
					<form method="POST">
						<input type="hidden" name="<?php echo \esc_attr( Core::prefix( 'action' ) ); ?>" value="remove_postmeta">
						<?php wp_nonce_field( Core::prefix( 'export_action' ) ); ?>
					<?php \submit_button( __( 'Reset Export Status for All Posts', 'justask-ai' ), 'justask-advanced-tools__danger-button' ); ?>
					</form>
					<form method="POST">
						<input type="hidden" name="<?php echo \esc_attr( Core::prefix( 'action' ) ); ?>" value="remove_vector_store">
						<?php wp_nonce_field( Core::prefix( 'export_action' ) ); ?>
					<?php \submit_button( __( 'Remove Vector Store', 'justask-ai' ), 'justask-advanced-tools__danger-button' ); ?>
					</form>
				</div>
			</details>
		</div>
		<?php
	} // render_export_page

	public static function start_export_loop( ?int $timestamp = null ): bool|\WP_Error {
		Core::log( 'Starting export loop' );
		$timestamp = $timestamp ?? time() + Admin::require_option( 'batch_sleep', 'uploader_settings' );

		return \wp_schedule_event( $timestamp, Core::prefix( 'export_loop' ), self::$action_export_loop );
	} // start_export_loop

	public static function stop_export_loop(): int|false|\WP_Error {
		Core::log( 'Stopping export loop' );
		return \wp_clear_scheduled_hook( self::$action_export_loop );
	} // stop_export_loop

	/**
	 * Attempt to acquire the export lock.
	 *
	 * Uses add_option() whose atomicity is guaranteed by the unique index on
	 * wp_options.option_name so only one concurrent INSERT can succeed.
	 *
	 * @return array{token: string, time: int}|null Lock array if acquired, otherwise null.
	 */
	private static function acquire_lock(): ?array {
		// Exit early if already locked (avoids unnecessary DB write).
		if ( self::is_locked() ) {
			return null;
		}

		// Attempt atomic acquisition
		$lock = [
			'token' => bin2hex( random_bytes( 16 ) ),
			'time'  => time(),
		];
		return add_option( self::$lock_option, $lock, '', false ) ? $lock : null;
	}

	/**
	 * Release the export lock, but only if we are still the owner.
	 *
	 * @param array{token: string, time: int} $lock The lock returned by acquire_lock().
	 */
	private static function release_lock( array $lock ): void {
		$existing_lock = get_option( self::$lock_option );

		if (
			is_array( $existing_lock ) &&
			$existing_lock['token'] === $lock['token']
		) {
			delete_option( self::$lock_option );
		}
	}

	/**
	 * Checks whether there is currently a fresh lock. Clears any stale locks.
	 *
	 * @return bool
	 */
	private static function is_locked(): bool {
		$existing_lock = get_option( self::$lock_option );
		if ( is_array( $existing_lock ) ) {
			$batch_size = (int) Admin::get_option( 'batch_size', 'uploader_settings' ) ?: self::$batch_size_default;
			$ttl        = $batch_size * self::EST_SECONDS_PER_UPLOAD;

			$is_fresh = ( time() - $existing_lock['time'] ) < $ttl;
			if ( $is_fresh ) {
				return true;
			}

			// Clear stale lock
			delete_option( self::$lock_option );
		}

		return false;
	}

	public static function remove_postmeta(): int|bool {
		global $wpdb;
		return $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->postmeta} WHERE meta_key IN (%s, %s, %s)",
				self::$meta_exported_date,
				self::$meta_export_is_current,
				self::$meta_exported_id
			)
		);
	} // remove_postmeta

	public static function get_posts_by_export_ids( array $export_ids ): \WP_Query {
		$query = [
			'post_type'      => 'any',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'meta_query'     => [
				'relation' => 'OR',
			],
		];

		foreach ( $export_ids as $id ) {
			$query['meta_query'][] = [
				'key'   => self::$meta_exported_id,
				'value' => $id,
			];
		}

		return new \WP_Query( $query );
	}

	/**
	 * Check if the post type is configured to be exported.
	 *
	 * @param  string $post_type
	 * @return bool
	 */
	public static function is_export_post_type( string $post_type ): bool {
		$export_post_types = Settings::instance()->get_export_post_types();

		return \is_array( $export_post_types ) ? \in_array( $post_type, $export_post_types, true ) : false;
	}

	//# WP Hooks

	/**
	 * Add a menu item to the admin menu.
	 *
	 * @return void
	 */
	public static function add_admin_page(): void {
		self::$export_page_hook = (string) add_submenu_page(
			Core::prefix( 'admin' ),
			'Uploader',
			'Uploader',
			'manage_options',
			Core::prefix( 'export' ),
			[ __CLASS__, 'render_export_page' ]
		);
	} // add_admin_page

	/**
	 * Enqueue styles for the Uploader admin page and, on post edit screens, the
	 * export status metabox.
	 *
	 * @param string $hook_suffix The current admin page.
	 *
	 * @return void
	 */
	public static function admin_enqueue_scripts( string $hook_suffix ): void {
		$is_export_page = $hook_suffix === self::$export_page_hook;
		$is_edit_screen = in_array( $hook_suffix, [ 'post.php', 'post-new.php' ], true );

		if ( $is_export_page || $is_edit_screen ) {
			Core::enqueue_admin_assets();
		}
	} // admin_enqueue_scripts

	/**
	 * Add custom interval to WP cron schedules.
	 *
	 * @param  array $schedules
	 * @return array
	 */
	public static function filter_cron_schedules( array $schedules ): array {
		$export_batch_sleep = Admin::get_option( 'batch_sleep', 'uploader_settings' );
		if ( $export_batch_sleep ) {
			$schedules[ Core::prefix( 'export_loop' ) ] = [
				'interval' => $export_batch_sleep,
				'display'  => Core::$name . ' Export Loop',
			];
		}

		return $schedules;
	} // on_filter_cron_schedules

	/**
	 * Filter 'posts_where' to add a SQL condition to only export posts that have
	 * been modified since the last export.
	 *
	 * This condition checks if the post has a meta value for the exported date
	 * that is older than the post modified date. If the meta value does not exist,
	 * the post has not been exported yet.
	 *
	 * @param string $where
	 * @param WP_Query $wp_query
	 * @return string
	 */
	public static function on_posts_where_modified_since_export( string $where, \WP_Query $wp_query ): string {
		// Only apply to query with the flag.
		if ( isset( $wp_query->query[ Core::prefix( 'modified_since_export' ) ] ) ) {
			global $wpdb;
			$meta_exported_date = self::$meta_exported_date;

			$where .= "
				AND (
					-- Case 1: No exported_date meta exists
					NOT EXISTS (
						SELECT 1 FROM {$wpdb->postmeta} pm
						WHERE pm.post_id = {$wpdb->posts}.ID
						AND pm.meta_key = '{$meta_exported_date}'
					)
					-- Case 2: exported_date exists but is older than post_modified
					OR (
						SELECT pm.meta_value
						FROM {$wpdb->postmeta} pm
						WHERE pm.post_id = {$wpdb->posts}.ID
						AND pm.meta_key = '{$meta_exported_date}'
					) < {$wpdb->posts}.post_modified
				)";
		}

		return $where;
	} // on_posts_where_modified_since_export

	/**
	 * When the post_types option is saved, start the export loop to ensure any new
	 * post types are exported.
	 */
	public static function on_post_types_option_saved() {
		self::start_export_loop();
	}

	public static function remove_export_is_current( $post_id ) {
		// Verify this is not an auto-save and the user has the right capabilities.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		// Verify post type should be exported
		if ( ! self::is_export_post_type( get_post_type( $post_id ) ) ) {
			return;
		}

		// Remove the 'export_is_current' meta field if it exists
		\delete_post_meta( $post_id, self::$meta_export_is_current );
		self::start_export_loop();
	}

	/** Handle scheduled posts */
	public static function on_transition_post_status( string $new_status, string $old_status, \WP_Post $post ) {
		// Verify post type should be exported
		if ( ! self::is_export_post_type( $post->post_type ) ) {
			return;
		}

		if ( $old_status === 'future' && $new_status === 'publish' ) {
			self::remove_export_is_current( $post->ID );
			return;
		}

		if ( $new_status === 'draft' ) {
			self::delete_export_for_post( $post->ID );
			return;
		}
	}

	private static function create_vector_store(): string {
		$api = Core::get_openai();

		$site_host = \wp_parse_url( \home_url(), PHP_URL_HOST );

		$response = $api->vectorStores()->create(
			[
				'name' => $site_host . ' exported content',
			]
		);

		if ( isset( $response->id ) ) {
			return $response->id;
		} else {
			Core::log( "Failed to create vector store: {$response}" );
			return false;
		}
	}

	public static function ensure_vector_store(): string {
		if ( \defined( '\JUSTASK_VECTOR_STORE_ID' ) ) {
			$vector_store_id = \JUSTASK_VECTOR_STORE_ID;
		} else {
			$vector_store_id = Admin::get_option( 'vector_store_id' );
		}

		if ( empty( $vector_store_id ) ) {
			$vector_store_id = self::create_vector_store();
			Admin::set_option( 'vector_store_id', $vector_store_id );
		}

		return $vector_store_id;
	}

	/**
	 * Register Uploader settings section
	 *
	 * @param  array $sections
	 * @return array
	 */
	public static function register_settings_section( array $sections ): array {
		$ai_name = Core::$ai_name;

		$sections[ Core::prefix( 'uploader_settings' ) ] = [
			'title' => 'Uploader',
			'desc'  => "Technical settings for uploading post content to the {$ai_name}'s data store for answering questions.",
		];

		return $sections;
	}

	/**
	 * Register Uploader settings
	 *
	 * @param ChatmanDesign\JustAskWP\Admin\Settings $settings
	 * @return void
	 */
	public static function register_settings( $settings ): void {
		$settings->settings_api->register_fields(
			Core::prefix( 'uploader_settings' ),
			[
				[
					'name'              => 'batch_size',
					'label'             => 'Batch Size',
					'desc'              => 'How many posts to upload at a time. Shouldn\'t need to be changed on most servers. Decrease if uploading impacts site performance.',
					'type'              => 'number',
					'default'           => Exporter::$batch_size_default,
					'sanitize_callback' => static function ( $value ) {
						return max( (int) $value, 1 );
					},
				],
				[
					'name'              => 'batch_sleep',
					'label'             => 'Batch Sleep',
					'desc'              => 'Seconds to wait between uploads. Shouldn\'t need to be changed on most servers. Decrease if uploading impacts site performance.',
					'type'              => 'number',
					'default'           => Exporter::$batch_sleep_default,
					'sanitize_callback' => static function ( $value ) {
						return max( (int) $value, 1 );
					},
				],
			]
		);

		if ( \is_multisite() ) {
			$settings->settings_api->register_field(
				Core::prefix( 'core_settings' ),
				[
					'name'              => 'multisite_citations',
					'label'             => 'Search multisite for citations',
					'default'           => 'off',
					'type'              => 'checkbox',
					'sanitize_callback' => static function ( $value ) {
						return 'on' === $value ? 'on' : 'off';
					},
				],
			);
		}
	}

	public static function register_rest_routes(): void {
		$allow_anonymous_users = \JUSTASK_ALLOW_ANONYMOUS_USERS; //Admin::get_option('allow_anonymous_users');

		register_rest_route(
			Core::$api_namespace,
			'/posts',
			[
				'methods'             => 'GET',
				'callback'            => [ __CLASS__, 'handle_get_posts_by_export_ids_request' ],
				'permission_callback' => $allow_anonymous_users ? '__return_true' : [ __NAMESPACE__ . '\Core', 'is_current_user_authorized' ],
				'args'                => [
					'export_id' => [
						'required' => true,
						'type'     => 'array',
						'items'    => [
							'type' => 'string',
						],
					],
				],
			]
		);
	}

	public static function handle_get_posts_by_export_ids_request( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$export_ids = $request->get_param( 'export_id' );
		Core::log( 'export_ids:', $export_ids );

		if ( ! is_array( $export_ids ) || empty( $export_ids ) ) {
			return new \WP_Error( 'invalid_export_ids', 'Invalid or missing export_id parameter.', [ 'status' => 400 ] );
		}

		// Handle multisite

		$sites[] = \get_current_blog_id();

		if ( \is_multisite() ) {
			$multisite_citations = Admin::get_option( 'multisite_citations', 'core_settings' );
			if ( ! empty( $multisite_citations ) && $multisite_citations !== 'off' ) {
				$network_sites = \get_sites(
					[
						'fields'   => 'ids',
						'archived' => 0,
						'spam'     => 0,
						'deleted'  => 0,
					]
				);

				$sites = \array_unique( \array_merge( $sites, $network_sites ) );
				Core::log( 'Multisite export:', $sites );
			} // if multisite_citations
		} // if is_multisite

		$results = [];

		foreach ( $sites as $site_id ) {
			if ( \is_multisite() ) {
				\switch_to_blog( $site_id );
			}

			$posts = self::get_posts_by_export_ids( $export_ids );
			Core::log( 'posts found: ' . $posts->found_posts );

			// Prepare the posts for the response
			while ( $posts->have_posts() ) {
				$posts->the_post();
				$exported_id = get_post_meta( get_the_ID(), self::$meta_exported_id, true );

				$results[ $exported_id ] = [
					'title' => get_the_title(),
					'url'   => get_permalink(),
				];
			} // while posts

			if ( \is_multisite() ) {
				\restore_current_blog();
			}
		} // foreach site

		return \rest_ensure_response( $results );
	}

	/**
	 * Register an info metabox for all public post types.
	 *
	 * Hidden by default, enable via Screen Options.
	 *
	 * @return void
	 */
	public static function add_meta_box(): void {
		$post_types = \array_keys( \get_post_types( [ 'public' => true ], 'names' ) );

		foreach ( $post_types as $post_type ) {
			\add_meta_box(
				Core::prefix( 'metabox' ),          // ID
				Core::$name,                        // Title
				[ __CLASS__, 'render_meta_box' ],   // Callback
				$post_type,                         // Screen
				'side',                             // Context
				'default'                           // Priority
			);
		}
	}

	/**
	 * Render the info metabox.
	 *
	 * Shows info related to upload status.
	 *
	 * @param  \WP_Post $post
	 * @return void
	 */
	public static function render_meta_box( \WP_Post $post ): void {
		$post_type        = \get_post_type( $post );
		$post_type_object = \get_post_type_object( $post_type );
		$post_type_label  = $post_type_object->labels->name ?? $post_type;

		if ( ! self::is_export_post_type( $post_type ) ) {
			$settings_url = \admin_url( 'admin.php?page=' . Core::prefix( 'admin' ) . '#' . Core::prefix( 'core_settings' ) );
			echo '<p style="margin: 0;">';
			printf(
				\wp_kses(
					/* translators: 1: plural post type label, 2: settings page URL */
					__( '<strong>%1$s</strong> are not uploaded to the data store. <a href="%2$s">Visit Settings</a> to change which post types are uploaded.', 'justask-ai' ),
					[
						'strong' => [],
						'a'      => [ 'href' => [] ],
					]
				),
				\esc_html( $post_type_label ),
				\esc_url( $settings_url )
			);
			echo '</p>';
			return;
		}

		$file_id    = \get_post_meta( $post->ID, self::$meta_exported_id );
		$is_current = \get_post_meta( $post->ID, self::$meta_export_is_current, true );

		$uploader_url = \admin_url( 'admin.php?page=' . Core::prefix( 'export' ) );

		if ( $is_current ) {
			$status_html = '✓ ' . \esc_html__( 'Uploaded', 'justask-ai' );
		} else {
			$status_html = '⟳ <a href="' . \esc_url( $uploader_url ) . '">' . \esc_html__( 'Upload pending…', 'justask-ai' ) . '</a>';
		}
		?>
		<table class="<?php echo \esc_attr( Core::prefix( 'metabox_info_table' ) ); ?>">
			<tr>
				<th scope="row"><?php \esc_html_e( 'Status', 'justask-ai' ); ?></th>
				<td>
					<?php echo $status_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php \esc_html_e( 'File ID', 'justask-ai' ); ?></th>
				<td>
					<?php if ( count( $file_id ) ) : ?>
						<?php foreach ( $file_id as $f ) : ?>
							<code><?php echo \esc_html( $f ); ?></code>
						<?php endforeach; ?>
					<?php else : ?>
						—
					<?php endif; ?>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Hide the export info metabox by default.
	 *
	 * It can still be enabled via Screen Options on any post edit screen.
	 *
	 * @param  string[]    $hidden  Currently hidden metabox IDs.
	 * @param  \WP_Screen  $screen  The current screen (unused).
	 * @return string[]
	 */
	public static function filter_default_hidden_meta_boxes( array $hidden, \WP_Screen $_ ): array {
		$hidden[] = Core::prefix( 'export_info' );
		return $hidden;
	}
} // class
