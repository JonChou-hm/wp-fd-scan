<?php

namespace Heureka\Abstracts;

use DOMException;
use Heureka\Helpers\VariationCombinations;
use Heureka\Repositories\SettingsRepository;
use HeurekaDeps\Spatie\ArrayToXml\ArrayToXml;
use HeurekaDeps\Wpify\Log\RotatingFileLog;
use Throwable;

/**
 * Class AbstractFeed
 */
abstract class AbstractFeed {

	/**
	 * Shared VariationCombinations helper — SSOT for `_Q_` combination IDs.
	 * Lazy-initialized with feed-bound `add_generation_issue` callback for warning logging.
	 */
	protected ?VariationCombinations $combinations = null;

	public function __construct() {
		add_action( "{$this->feed_name()}_generate_feed", array( $this, 'generate_feed' ) );
		add_action( "template_redirect", array( $this, 'trigger_generate_feed' ) );
		add_action( "template_redirect", array( $this, 'schedule_generate_feed' ) );

		if ( (bool) heureka_container()->get( SettingsRepository::class )->get_feed_setting( 'auto_regenerate_on_product_update' ) === true ) {
			add_action( 'woocommerce_update_product', array( $this, 'schedule_feed_update' ) );
		}
		add_action( "{$this->feed_name()}_update_product", array( $this, 'update_product' ) );

		if ( 'heureka_availability' !== $this->feed_name() ) {
			add_action(
				'admin_init',
				function () {
					if ( as_has_scheduled_action( sprintf( '%s_generate_feed', $this->feed_name() ) ) ) {
						add_action( 'admin_notices', [ $this, 'render_feed_generating_notice' ] );
					}
				}
			);
		}
	}

	/**
	 * Shared VariationCombinations helper — SSOT for `_Q_` combination IDs.
	 */
	protected function combinations(): VariationCombinations {
		if ( null === $this->combinations ) {
			$this->combinations = new VariationCombinations(
				function ( string $type, int $product_id, array $extra = array() ): void {
					$this->add_generation_issue( $type, $product_id, $extra );
				}
			);
		}
		return $this->combinations;
	}

	/**
	 * Schedule update of product in feed when product is updated.
	 *
	 * @param $product_id
	 *
	 * @return void
	 */
	public function schedule_feed_update( $product_id ) {
		// Save to transient, as the woocommerce_update_product is triggered multiple times during single request.
		$transient     = sprintf( '%s_update_product_%s', $this->feed_name(), $product_id );
		$update_action = sprintf( '%s_update_product', $this->feed_name() );
		if ( false === ( get_transient( $transient ) ) && false === as_next_scheduled_action( $update_action, array( 'product_id' => $product_id ) ) ) {
			// 5 sec should be enough
			as_schedule_single_action( strtotime( 'now + 5 seconds' ), $update_action, array( 'product_id' => $product_id ), 'heureka' );
			set_transient( $transient, $product_id, 2 ); // change 2 seconds if not enough
		}
	}

	/**
	 * Update single product in feed
	 *
	 * @param $product_id
	 *
	 * @return void
	 * @throws DOMException
	 */
	public function update_product( $product_id ) {
		try {
			$product = wc_get_product( $product_id );
			if ( ! $product ) {
				return;
			}

			$product_feed_data = $product->get_meta( '_heureka_feed' );

			if ( is_array( $product_feed_data ) && isset( $product_feed_data['exclude'] ) && (bool) $product_feed_data['exclude'] === true ) {
				return;
			}

			$new_data = $this->data( array( $product ) );
			if ( empty( $new_data ) ) {
				return;
			}

			$tmp_files = $this->get_tmp_chunk_files();
			if ( empty( $tmp_files ) ) {
				// No existing feed data — nothing to update.
				return;
			}

			// Generic-aware dedup: if toggle is on and product is variable, remove any
			// existing `_Q_{variation_id}_*` items (stale combinations) from chunks before
			// merging new data. Without this, removed attribute terms leave dead items.
			$expand_generic = (bool) heureka_container()->get( SettingsRepository::class )->get_feed_setting( 'expand_generic_variations' );
			if ( $expand_generic && $product->is_type( 'variable' ) ) {
				$variation_ids = array_map( 'intval', (array) $product->get_children() );
				if ( ! empty( $variation_ids ) ) {
					foreach ( $tmp_files as $file ) {
						$chunk = json_decode( (string) file_get_contents( $file ), true );
						if ( ! is_array( $chunk ) ) {
							continue;
						}
						$changed = false;
						foreach ( $chunk as $key => $item ) {
							if ( ! is_array( $item ) || ! isset( $item['feed_product_id'] ) ) {
								continue;
							}
							foreach ( $variation_ids as $vid ) {
								if ( $this->combinations()->is_combination_id_for_variation( (string) $item['feed_product_id'], $vid ) ) {
									unset( $chunk[ $key ] );
									$changed = true;
									break;
								}
							}
						}
						if ( $changed ) {
							$this->save_tmp_data( $chunk, $file );
						}
					}
				}
			}

			$remaining = $new_data;

			// Try to update each product in the chunk file where it already lives.
			foreach ( $tmp_files as $file ) {
				if ( empty( $remaining ) ) {
					break;
				}

				$chunk = json_decode( (string) file_get_contents( $file ), true );
				if ( ! is_array( $chunk ) ) {
					continue;
				}

				$chunk_changed = false;
				foreach ( $remaining as $new_key => $new_item ) {
					if ( empty( $new_item['feed_product_id'] ) ) {
						continue;
					}

					foreach ( $chunk as $chunk_key => $chunk_item ) {
						if ( isset( $chunk_item['feed_product_id'] ) && $chunk_item['feed_product_id'] === $new_item['feed_product_id'] ) {
							$chunk[ $chunk_key ] = $new_item;
							$chunk_changed       = true;
							unset( $remaining[ $new_key ] );
							break;
						}
					}
				}

				if ( $chunk_changed ) {
					$this->save_tmp_data( $chunk, $file );
				}
			}

			// Items that didn't exist before → append as a new chunk.
			if ( ! empty( $remaining ) ) {
				$this->add_tmp_data( $remaining );
			}

			$this->save_feed( $this->get_xml_from_array( $this->get_tmp_data(), $this->get_root_name() ) );
		} catch ( Throwable $e ) {
			$this->log_error( 'update_product', $e, array( 'product_id' => $product_id ) );
			throw $e;
		}
	}

	/**
	 * Save feed to specified folder
	 *
	 * @param $data
	 *
	 * @return false|int
	 */
	public function save_feed( $data ) {
		if ( wp_mkdir_p( $this->get_dir_path() ) ) {
			return file_put_contents( $this->get_xml_path(), $data );
		}

		return false;
	}

	/**
	 * Generate the feed.
	 *
	 * @return void
	 * @throws DOMException
	 */
	public function generate_feed() {
		try {
			$product_ids = $this->get_product_ids_to_generate();
			if ( empty( $product_ids ) ) {
				return;
			}

			// Get the chunk of products to generate
			$generate = array_splice( $product_ids, 0, $this->products_per_run() );

			// Get products data.
			$data = $this->get_data_for_products( $generate );

			// Add it to the tmp data (skip if no products returned)
			if ( $data && ! empty( $data['data'] ) ) {
				$this->add_tmp_data( $data['data'] );
			}

			// Update the chunk of products to generate
			if ( ! empty( $product_ids ) ) {
				$this->save_product_ids_to_generate( $product_ids );
				$this->schedule_feed_generation();
			} else {
				// We are done, save the feed
				$tmp_data = $this->get_tmp_data();
				$result   = $this->save_feed( $this->get_xml_from_array( $tmp_data, $this->get_root_name() ) );
				$this->delete_product_ids_to_generate();

				// Save feed generation metadata
				update_option( $this->feed_name() . '_last_generated', array(
					'time'  => current_time( 'mysql' ),
					'items' => count( $tmp_data ),
					'size'  => $result ? filesize( $this->get_xml_path() ) : 0,
				), false );

				$this->flush_generation_issues();
			}
		} catch ( Throwable $e ) {
			$this->log_error( 'generate_feed', $e, array( 'generate' => $generate ?? null ) );
			throw $e;
		}
	}

	/**
	 * Transient key for accumulating per-run generation issues across chunks.
	 */
	protected function get_generation_issues_transient_name(): string {
		return sprintf( '%s_generation_issues', $this->feed_name() );
	}

	/**
	 * Record a per-product issue to be aggregated and logged once at the end of the feed run.
	 *
	 * @param string $type       Issue type identifier (e.g. 'delivery_methods_invalid', 'heureka_cpc_exceeded').
	 * @param int    $product_id Affected product ID.
	 * @param array  $extra      Arbitrary extra context (codes, values, …).
	 */
	protected function add_generation_issue( string $type, int $product_id, array $extra = array() ): void {
		$issues                = get_transient( $this->get_generation_issues_transient_name() ) ?: array();
		$issues[ $type ][]     = array_merge( array( 'product_id' => $product_id ), $extra );
		set_transient( $this->get_generation_issues_transient_name(), $issues, HOUR_IN_SECONDS );
	}

	/**
	 * Log a single aggregated warning with all issues accumulated during the feed run, then clear state.
	 *
	 * For each issue type: include full entries if affected product count < 10, otherwise only totals.
	 */
	protected function flush_generation_issues(): void {
		$issues = get_transient( $this->get_generation_issues_transient_name() );
		if ( empty( $issues ) || ! is_array( $issues ) ) {
			return;
		}

		$context = array();
		foreach ( $issues as $type => $entries ) {
			if ( ! is_array( $entries ) || empty( $entries ) ) {
				continue;
			}

			$unique_products = array_unique( array_column( $entries, 'product_id' ) );
			$summary         = array(
				'affected_product_count' => count( $unique_products ),
				'total_occurrences'      => count( $entries ),
			);

			if ( count( $unique_products ) < 10 ) {
				$summary['entries'] = $entries;
			}

			$context[ $type ] = $summary;
		}

		delete_transient( $this->get_generation_issues_transient_name() );

		if ( empty( $context ) ) {
			return;
		}

		heureka_container()->get( RotatingFileLog::class )->warning(
			sprintf( '%s feed completed with issues', $this->feed_name() ),
			$context
		);
	}

	/**
	 * Log an exception with full stack trace via RotatingFileLog.
	 *
	 * Always logs (not gated by WP_DEBUG) because feed failures are critical
	 * and must be diagnosable in production.
	 *
	 * @param string    $operation Short description (e.g. 'generate_feed').
	 * @param Throwable $e         Caught exception.
	 * @param array     $context   Extra context to include in the log.
	 */
	protected function log_error( string $operation, Throwable $e, array $context = array() ): void {
		$log     = heureka_container()->get( RotatingFileLog::class );
		$message = sprintf(
			'%s %s: %s at %s:%d',
			$this->feed_name(),
			$operation,
			$e->getMessage(),
			$e->getFile(),
			$e->getLine()
		);
		$log->error( $message, array_merge( $context, array(
			'exception' => get_class( $e ),
			'trace'     => $e->getTraceAsString(),
		) ) );
	}

	/**
	 * Get the ids of products to generate.
	 *
	 * @return array
	 */
	/**
	 * File path for the queue of product IDs to process.
	 */
	public function get_product_ids_to_generate_file_path(): string {
		return $this->get_tmp_dir_path() . sprintf( '%s_%s_product_ids_to_generate.json', $this->feed_name(), get_current_blog_id() );
	}

	public function get_product_ids_to_generate(): array {
		$path = $this->get_product_ids_to_generate_file_path();
		if ( ! file_exists( $path ) ) {
			return array();
		}

		$ids = json_decode( (string) file_get_contents( $path ), true );

		return is_array( $ids ) ? $ids : array();
	}

	/**
	 * Save product ID queue to a JSON file (avoids DB option bloat on large feeds).
	 *
	 * @param array $ids
	 * @return bool
	 */
	public function save_product_ids_to_generate( array $ids ): bool {
		if ( ! wp_mkdir_p( $this->get_tmp_dir_path() ) ) {
			return false;
		}

		return false !== file_put_contents( $this->get_product_ids_to_generate_file_path(), wp_json_encode( $ids ) );
	}

	public function delete_product_ids_to_generate(): bool {
		$path = $this->get_product_ids_to_generate_file_path();
		if ( ! file_exists( $path ) ) {
			return true;
		}

		return @unlink( $path );
	}

	/**
	 * Init the feed generation.
	 *
	 * @return void
	 */
	public function start_feed_generation() {
		// Delete old tmp file and clean up stale tmp files.
		$this->delete_tmp_file();
		$this->cleanup_stale_tmp_files();

		// Clear any stale aggregated issues from a previous run.
		delete_transient( $this->get_generation_issues_transient_name() );

		// Get product IDs to generate
		$args = array(
			'limit'      => - 1,
			'status'     => 'publish',
			'visibility' => 'visible',
			'return'     => 'ids',
		);

		$args = apply_filters( $this->feed_name() . '_get_product_ids_args', $args );

		$product_ids = apply_filters( $this->feed_name() . '_feed_product_ids', wc_get_products( $args ) );

		// Save the IDs.
		$this->save_product_ids_to_generate( $product_ids );

		// Schedule Action Scheduler queue.
		$this->schedule_feed_generation();
	}

	/**
	 * Schedule the AS feed generation queue
	 *
	 * @return void
	 */
	private function schedule_feed_generation() {
		as_schedule_single_action(
			time(),
			sprintf( '%s_generate_feed', $this->feed_name() ),
			array(),
			'heureka'
		);
	}

	/**
	 * Get feed name
	 *
	 * @return mixed
	 */
	abstract public function feed_name();

	/**
	 * Get feed title
	 *
	 * @return mixed
	 */
	abstract public function feed_title();

	public function get_data_for_products( array $product_ids ): ?array {
		$args = array(
			'limit'      => - 1,
			'include'    => $product_ids,
			'status'     => 'publish',
			'visibility' => 'visible',
		);

		$args = apply_filters( $this->feed_name() . '_get_data_for_products_args', $args );

		$products = wc_get_products( $args );
		if ( empty( $products ) ) {
			return null;
		}

		return array(
			'data'  => $this->data( $products ),
			'count' => count( $products ),
		);
	}

	/**
	 * Read + merge all tmp chunk files for this feed.
	 *
	 * @return array
	 */
	public function get_tmp_data(): array {
		$tmp_dir = $this->get_tmp_dir_path();
		if ( ! is_dir( $tmp_dir ) ) {
			return array();
		}

		$files = $this->get_tmp_chunk_files();
		if ( empty( $files ) ) {
			return array();
		}

		$data = array();
		foreach ( $files as $file ) {
			$chunk = json_decode( (string) file_get_contents( $file ), true );
			if ( is_array( $chunk ) ) {
				$data = array_merge( $data, $chunk );
			}
		}

		return $data;
	}

	/**
	 * List all tmp chunk files for this feed sorted by filename (microtime → chronological).
	 *
	 * @return array<int, string>
	 */
	protected function get_tmp_chunk_files(): array {
		$tmp_dir = $this->get_tmp_dir_path();
		if ( ! is_dir( $tmp_dir ) ) {
			return array();
		}

		$pattern = $tmp_dir . sprintf( '%s_%s_*_tmp.json', $this->feed_name(), get_current_blog_id() );
		$files   = glob( $pattern );
		if ( ! is_array( $files ) ) {
			$files = array();
		}

		// Legacy single-file name (pre-multi-file refactor) still merged for BC.
		$legacy = $tmp_dir . sprintf( '%s_%s_tmp.json', $this->feed_name(), get_current_blog_id() );
		if ( file_exists( $legacy ) ) {
			$files[] = $legacy;
		}

		sort( $files );

		return $files;
	}

	/**
	 * Get the path for saving the data
	 *
	 * @return string
	 */
	public function get_dir_path(): string {
		return trailingslashit( wp_upload_dir()['basedir'] ) . trailingslashit( $this->get_directory_name() );
	}

	/**
	 * Get feeds directory.
	 *
	 * @return mixed|void
	 */
	public function get_directory_name() {
		return apply_filters( $this->feed_name() . '_feed_directory', 'xml' );
	}

	/**
	 * Get XML path
	 *
	 * @return string
	 */
	public function get_xml_path(): string {
		return $this->get_dir_path() . $this->get_file_name();
	}

	/**
	 * Get feed filename
	 *
	 * @return string
	 */
	public function get_file_name(): string {
		return apply_filters(
			$this->feed_name() . '_feed_filename_' . $this->feed_name(),
			sprintf( '%s_%s.xml', $this->feed_name(), get_current_blog_id() ),
			$this->feed_name(),
			$this
		);
	}

	/**
	 * Get path for tmp dir
	 *
	 * @return string
	 */
	public function get_tmp_dir_path(): string {
		return trailingslashit( wp_upload_dir()['basedir'] ) . trailingslashit( $this->get_directory_name() ) . 'tmp/';
	}

	/**
	 * Build a unique chunk filename using microtime, so parallel / sequential writes never collide.
	 */
	protected function build_tmp_chunk_path(): string {
		return $this->get_tmp_dir_path() . sprintf(
			'%s_%s_%d_tmp.json',
			$this->feed_name(),
			get_current_blog_id(),
			(int) floor( microtime( true ) * 1000 )
		);
	}

	/**
	 * @param array $product
	 *
	 * @return array
	 */
	abstract public function data( array $product ): array;

	/**
	 * Append a chunk of feed data to the tmp storage.
	 *
	 * Each call writes a new chunk file — no read-modify-write on existing data, so parallel
	 * ActionScheduler runs can't corrupt each other.
	 *
	 * @param array $data
	 * @return array The same data array (for chaining).
	 */
	public function add_tmp_data( array $data ): array {
		$this->save_tmp_data( $data );

		return $data;
	}

	/**
	 * Save a tmp chunk.
	 *
	 * @param array  $data
	 * @param string $path Optional explicit path (used when updating a specific existing chunk in-place).
	 *                     When empty, a fresh unique chunk file is created.
	 *
	 * @return false|int
	 */
	public function save_tmp_data( array $data, string $path = '' ) {
		if ( ! wp_mkdir_p( $this->get_tmp_dir_path() ) ) {
			return false;
		}

		$target = '' !== $path ? $path : $this->build_tmp_chunk_path();

		return file_put_contents( $target, wp_json_encode( $data ) );
	}

	/**
	 * @param array $data
	 * @param string $root_name
	 * @param string $encoding
	 *
	 * @return string
	 * @throws DOMException
	 */
	public function get_xml_from_array( array $data, string $root_name = 'root', string $encoding = 'UTF-8' ): string {
		// Deduplicate by feed_product_id (keep last occurrence)
		$seen = array();
		foreach ( $data as $key => $item ) {
			if ( isset( $item['feed_product_id'] ) ) {
				$pid = $item['feed_product_id'];
				if ( isset( $seen[ $pid ] ) ) {
					unset( $data[ $seen[ $pid ] ] );
				}
				$seen[ $pid ] = $key;
			}
		}

		$data = array_map(
			function ( $item ) {
				if ( isset( $item['feed_product_id'] ) ) {
					unset( $item['feed_product_id'] );
				}

				return $item;
			},
			$data
		);
		$data = apply_filters( $this->feed_name() . '_feed_data', $data, $this->feed_name() );
		$xml  = new ArrayToXml( $data, $root_name, true, $encoding );

		return $xml->prettify()->toXml();
	}

	/**
	 * Get root name of XML
	 *
	 * @return string
	 */
	public function get_root_name(): string {
		return 'root';
	}

	/**
	 * Delete the temp file
	 *
	 * @return void
	 */
	public function delete_tmp_file() {
		foreach ( $this->get_tmp_chunk_files() as $file ) {
			@unlink( $file );
		}
	}

	/**
	 * Get XML Uri
	 *
	 * @return string
	 */
	public function get_xml_url(): string {
		return $this->get_dir_url() . $this->get_file_name();
	}

	/**
	 * Get directory Uri
	 *
	 * @return string
	 */
	public function get_dir_url(): string {
		return trailingslashit( wp_upload_dir()['baseurl'] ) . trailingslashit( $this->get_directory_name() );
	}

	/**
	 * Get number of product per run
	 *
	 * @return int
	 */
	public function products_per_run(): int {
		return apply_filters( $this->feed_name() . '_products_per_run', 100 );
	}

	/**
	 * Show admin notice.
	 *
	 * @return void
	 */
	public function render_feed_generating_notice() {
		$actions = as_get_scheduled_actions(
			[
				'hook'   => sprintf( '%s_generate_feed', $this->feed_name() ),
				'status' => \ActionScheduler_Store::STATUS_PENDING,
			]
		);
		if ( empty( $actions ) ) {
			return;
		}

		$action_id   = array_key_first( $actions );
		$action_link = add_query_arg(
			array(
				'row_action' => 'run',
				'row_id'     => $action_id,
				'nonce'      => wp_create_nonce( 'run::' . $action_id ),
			),
			admin_url( 'admin.php?page=wc-status&tab=action-scheduler&status=pending' )
		);
		printf(
			'<div class="updated notice"><p>%s</p><p>%s</p></div>',
			sprintf(
				/* translators: 1: feed title, 2: remaining items count */
				esc_html__( 'Feed %1$s is being generated on background. Number of remaining items: %2$s', 'heureka' ),
				esc_html( $this->feed_title() ),
				esc_html( count( $this->get_product_ids_to_generate() ) )
			),
			sprintf(
				/* translators: %s: URL to process next batch */
				__( 'To process next batch <a href="%s" target="_blank">click here</a>, or just wait a few moments.', 'heureka' ),
				esc_url( $action_link )
			)
		);
	}

	public function trigger_generate_feed() {
		if ( ! isset( $_GET['heureka-action'] ) || $_GET['heureka-action'] !== 'generate'
		     || ! isset( $_GET['heureka-feed'] )
		     || $_GET['heureka-feed'] !== $this->feed_name()
		) {
			return;
		}

		if ( ! $this->verify_feed_token() ) {
			wp_die( __( 'Invalid or missing token.', 'heureka' ), 403 );
		}

		if ( $this->is_rate_limited() ) {
			wp_die( __( 'Too many requests. Please wait a few minutes.', 'heureka' ), 429 );
		}

		$actions = as_get_scheduled_actions( [ 'group' => 'heureka', 'status' => \ActionScheduler_Store::STATUS_PENDING ] );

		foreach ( $actions as $id => $action ) {
			\ActionScheduler_QueueRunner::instance()->process_action( $id, 'Admin List Table' );
		}

		die( sprintf( 'Feed %s generation triggered', $this->feed_name() ) );
	}

	public function schedule_generate_feed() {
		if ( ! isset( $_GET['heureka-action'] ) || $_GET['heureka-action'] !== 'schedule'
		     || ! isset( $_GET['heureka-feed'] )
		     || $_GET['heureka-feed'] !== $this->feed_name()
		) {
			return;
		}

		if ( ! $this->verify_feed_token() ) {
			wp_die( __( 'Invalid or missing token.', 'heureka' ), 403 );
		}

		if ( $this->is_rate_limited() ) {
			wp_die( __( 'Too many requests. Please wait a few minutes.', 'heureka' ), 429 );
		}

		$this->start_feed_generation();
		die( sprintf( 'Feed %s scheduled for generation', $this->feed_name() ) );
	}

	/**
	 * Verify feed cron token from URL parameter.
	 *
	 * @return bool
	 */
	private function verify_feed_token(): bool {
		$token = $_GET['heureka-token'] ?? '';

		return ! empty( $token ) && hash_equals( self::get_feed_token(), $token );
	}

	/**
	 * Rate limit feed triggers (one request per 5 minutes per feed).
	 *
	 * @return bool True if rate limited.
	 */
	private function is_rate_limited(): bool {
		$transient_key = 'heureka_feed_trigger_' . $this->feed_name();
		if ( get_transient( $transient_key ) ) {
			return true;
		}
		set_transient( $transient_key, 1, 5 * MINUTE_IN_SECONDS );

		return false;
	}

	/**
	 * Get or generate the feed cron token.
	 *
	 * @return string
	 */
	public static function get_feed_token(): string {
		$token = get_option( 'heureka_feed_token' );
		if ( ! $token ) {
			$token = wp_generate_password( 32, false );
			update_option( 'heureka_feed_token', $token, true );
		}

		return $token;
	}

	/**
	 * Clean up stale tmp files older than 24 hours.
	 *
	 * @return void
	 */
	private function cleanup_stale_tmp_files(): void {
		$tmp_dir = $this->get_tmp_dir_path();
		if ( ! is_dir( $tmp_dir ) ) {
			return;
		}

		$files = glob( $tmp_dir . '*_tmp.json' );
		if ( ! $files ) {
			return;
		}

		$threshold = time() - DAY_IN_SECONDS;
		foreach ( $files as $file ) {
			if ( filemtime( $file ) < $threshold ) {
				@unlink( $file );
			}
		}
	}

	/**
	 * Get feed generation statistics.
	 *
	 * @return array{time: string, items: int, size: int}|null
	 */
	public function get_feed_stats(): ?array {
		return get_option( $this->feed_name() . '_last_generated', null ) ?: null;
	}
}
