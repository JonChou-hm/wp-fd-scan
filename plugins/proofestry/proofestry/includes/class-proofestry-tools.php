<?php
/**
 * Tools, Proofestry: plan and units, the queue, bulk runs over the existing library, and the compliance report export. Also the dashboard widget and the
 * link snapshots box on posts. Everything here needs the manage_options capability (the box on a post needs edit_post), and every form has a nonce.
 *
 * @package Proofestry
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Proofestry_Tools {

	const PAGE = 'proofestry-tools';

	/** Bulk actions: label, kind. */
	const BULK = array(
		'clean'      => 'Remove private metadata from images (1 unit each)',
		'privacy'    => 'Check HEIC images and videos for location and device data (1 unit each)',
		'provenance' => 'Check images for Content Credentials and AI signals (1 unit each)',
		'scan_file'  => 'Scan PDF, Office and text files for hidden content (2 units each)',
		'redactions' => 'Check PDFs for redactions that can be undone (3 units each)',
		'timestamp'  => 'Timestamp every file (2 units each)',
	);

	/**
	 * @return void
	 */
	public function hooks() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_post_proofestry_bulk', array( $this, 'handle_bulk' ) );
		add_action( 'admin_post_proofestry_queue', array( $this, 'handle_queue' ) );
		add_action( 'admin_post_proofestry_report', array( $this, 'handle_report' ) );
		add_action( 'wp_dashboard_setup', array( $this, 'widget' ) );
		add_action( 'add_meta_boxes', array( $this, 'meta_box' ) );
	}

	/**
	 * @return void
	 */
	public function menu() {
		add_management_page( __( 'Proofestry', 'proofestry' ), __( 'Proofestry', 'proofestry' ), 'manage_options', self::PAGE, array( $this, 'render' ) );
	}

	/**
	 * Attachment ids a bulk run would cover for an action and a scope, not yet done.
	 *
	 * @param string $kind  Kind.
	 * @param string $scope images, products (WooCommerce product images) or all.
	 * @param int    $limit At most this many.
	 * @return int[]
	 */
	public static function targets( $kind, $scope = 'all', $limit = 1000 ) {
		$done_meta = array(
			'clean'      => '_proofestry_clean',
			'privacy'    => '_proofestry_privacy',
			'provenance' => '_proofestry_prov',
			'scan_file'  => '_proofestry_scan',
			'redactions' => '_proofestry_redact',
			'timestamp'  => '_proofestry_ts',
		);
		$types = array(
			'clean'      => Proofestry_Tasks::CLEAN_TYPES,
			'privacy'    => Proofestry_Tasks::PRIV_TYPES,
			'provenance' => Proofestry_Tasks::PROV_TYPES,
			'scan_file'  => Proofestry_Tasks::DOC_TYPES,
			'redactions' => array( 'application/pdf' ),
			'timestamp'  => array(),
		);
		if ( ! isset( $done_meta[ $kind ] ) ) {
			return array();
		}
		$args = array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'posts_per_page' => max( 1, (int) $limit ),
			'fields'         => 'ids',
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'no_found_rows'  => true,
			'meta_query'     => array( array( 'key' => $done_meta[ $kind ], 'compare' => 'NOT EXISTS' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		);
		if ( $types[ $kind ] ) {
			$args['post_mime_type'] = $types[ $kind ];
		}
		if ( 'products' === $scope ) {
			$args['post__in'] = self::product_image_ids() ?: array( 0 );
		}
		$ids    = get_posts( $args );
		$queued = Proofestry_Queue::all();
		return array_values(
			array_filter(
				array_map( 'intval', $ids ),
				static function ( $id ) use ( $queued, $kind ) {
					return ! isset( $queued[ 'attachment:' . $id . ':' . $kind ] );
				}
			)
		);
	}

	/**
	 * Images used by WooCommerce products (the featured image and the gallery).
	 *
	 * @return int[]
	 */
	public static function product_image_ids() {
		if ( ! post_type_exists( 'product' ) ) {
			return array();
		}
		$ids      = array();
		$products = get_posts( array( 'post_type' => 'product', 'post_status' => 'any', 'posts_per_page' => 5000, 'fields' => 'ids', 'no_found_rows' => true ) );
		foreach ( $products as $pid ) {
			$thumb = (int) get_post_thumbnail_id( $pid );
			if ( $thumb ) {
				$ids[] = $thumb;
			}
			foreach ( array_filter( array_map( 'intval', explode( ',', (string) get_post_meta( $pid, '_product_image_gallery', true ) ) ) ) as $gid ) {
				$ids[] = $gid;
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Queue a bulk run. Returns the number queued.
	 *
	 * @param string $kind  Kind.
	 * @param string $scope Scope.
	 * @param int    $limit At most.
	 * @return int
	 */
	public static function enqueue_bulk( $kind, $scope, $limit ) {
		$items = array();
		foreach ( self::targets( $kind, $scope, $limit ) as $id ) {
			$items[] = array( 'attachment', $id, $kind, array() );
		}
		return Proofestry_Queue::add_many( $items );
	}

	/**
	 * @return void
	 */
	public function handle_bulk() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'proofestry' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'proofestry_bulk' );
		$kind  = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '';
		$scope = isset( $_POST['scope'] ) && 'products' === $_POST['scope'] ? 'products' : 'all';
		$limit = isset( $_POST['limit'] ) ? min( 20000, max( 1, absint( wp_unslash( $_POST['limit'] ) ) ) ) : 1000;
		$n     = isset( self::BULK[ $kind ] ) ? self::enqueue_bulk( $kind, $scope, $limit ) : 0;
		set_transient( 'proofestry_tools_msg_' . get_current_user_id(), sprintf( /* translators: %d: number of files queued */ _n( '%d file queued.', '%d files queued.', $n, 'proofestry' ), $n ), 120 );
		wp_safe_redirect( admin_url( 'tools.php?page=' . self::PAGE ) );
		exit;
	}

	/**
	 * @return void
	 */
	public function handle_queue() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'proofestry' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'proofestry_queue' );
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		if ( 'clear' === $do ) {
			$n = Proofestry_Queue::clear();
			set_transient( 'proofestry_tools_msg_' . get_current_user_id(), sprintf( /* translators: %d: number of tasks removed */ _n( '%d task removed from the queue.', '%d tasks removed from the queue.', $n, 'proofestry' ), $n ), 120 );
		} elseif ( 'resume' === $do ) {
			delete_option( 'proofestry_pause_until' );
			delete_option( 'proofestry_key_problem' );
			Proofestry_Queue::kick( 3 );
			set_transient( 'proofestry_tools_msg_' . get_current_user_id(), __( 'The queue was resumed.', 'proofestry' ), 120 );
		}
		wp_safe_redirect( admin_url( 'tools.php?page=' . self::PAGE ) );
		exit;
	}

	/**
	 * Download the compliance report as CSV: every image marked through this site's ledger. Each page of up to 5,000 images is one report call (170 units).
	 *
	 * @return void
	 */
	public function handle_report() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'proofestry' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'proofestry_report' );
		$client = new Proofestry_Client( Proofestry_Settings::key() );
		$rows   = self::report_rows( $client, 20 );
		if ( is_wp_error( $rows ) ) {
			wp_die( esc_html( $rows->get_error_message() ), '', array( 'response' => 200, 'back_link' => true ) );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="proofestry-compliance-report-' . gmdate( 'Y-m-d' ) . '.csv"' );
		echo self::csv( $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a CSV file, cells are neutralized in csv().
		exit;
	}

	/**
	 * Fetch the report pages and flatten them.
	 *
	 * @param Proofestry_Client $client    Client.
	 * @param int               $max_pages At most this many pages (5,000 images each).
	 * @return array|WP_Error Rows (the first is the header), with a last row noting a cut-off.
	 */
	public static function report_rows( $client, $max_pages = 20 ) {
		$ledger = $client->ledger();
		if ( is_wp_error( $ledger ) ) {
			return $ledger;
		}
		$rows   = array( array( 'asset_id', 'profile', 'created', 'last_issued', 'issuances', 'layers', 'iscc', 'content_sha256', 'watermark_id', 'signed_at' ) );
		$cursor = '';
		for ( $page = 0; $page < $max_pages; $page++ ) {
			$body = array( 'ledger_id' => $ledger['id'] );
			if ( '' !== $cursor ) {
				$body['cursor'] = $cursor;
			}
			$r = $client->request( 'POST', '/v1/compliance/report', $body, 120, array( 'X-Resource-Token' => $ledger['token'] ) );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			foreach ( isset( $r['assets'] ) && is_array( $r['assets'] ) ? $r['assets'] : array() as $a ) {
				$rows[] = array(
					$a['asset_id'] ?? '',
					$a['profile'] ?? '',
					$a['created'] ?? '',
					$a['last_issued'] ?? '',
					$a['issuances'] ?? '',
					isset( $a['layers'] ) && is_array( $a['layers'] ) ? implode( ' ', $a['layers'] ) : '',
					$a['iscc'] ?? '',
					$a['content_sha256'] ?? '',
					$a['watermark_id'] ?? '',
					$a['signed_at'] ?? '',
				);
			}
			$cursor = isset( $r['next_cursor'] ) && is_string( $r['next_cursor'] ) ? $r['next_cursor'] : '';
			if ( '' === $cursor ) {
				return $rows;
			}
		}
		$rows[] = array( 'NOTE', 'the report was cut off after ' . $max_pages . ' pages; run it again from the command line for more' );
		return $rows;
	}

	/**
	 * Rows as CSV text. A cell that starts like a formula is neutralized (spreadsheet injection).
	 *
	 * @param array $rows Rows.
	 * @return string
	 */
	public static function csv( array $rows ) {
		$out = '';
		foreach ( $rows as $row ) {
			$cells = array();
			foreach ( $row as $cell ) {
				$cell    = (string) $cell;
				$cell    = ( '' !== $cell && false !== strpos( "=+-@\t\r", $cell[0] ) ) ? "'" . $cell : $cell;
				$cells[] = '"' . str_replace( '"', '""', $cell ) . '"';
			}
			$out .= implode( ',', $cells ) . "\r\n";
		}
		return $out;
	}

	/**
	 * Counts of what the plugin has recorded on the library (one query per kind; a count of attachments with the record).
	 *
	 * @return array kind => count
	 */
	private function counts() {
		global $wpdb;
		$out = array();
		foreach ( array( 'clean' => '_proofestry_clean', 'privacy' => '_proofestry_privacy', 'provenance' => '_proofestry_prov', 'scan_file' => '_proofestry_scan', 'redactions' => '_proofestry_redact', 'timestamp' => '_proofestry_ts', 'mark' => '_proofestry_mark' ) as $kind => $meta ) {
			$out[ $kind ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key = %s", $meta ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		return $out;
	}

	/**
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$msg = get_transient( 'proofestry_tools_msg_' . get_current_user_id() );
		delete_transient( 'proofestry_tools_msg_' . get_current_user_id() );
		$queue   = Proofestry_Queue::summary();
		$problem = (string) get_option( 'proofestry_key_problem', '' );
		$usage   = '' === Proofestry_Settings::key() ? null : ( new Proofestry_Client( Proofestry_Settings::key() ) )->usage();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Proofestry', 'proofestry' ); ?></h1>
			<?php if ( $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $msg ); ?></p></div>
			<?php endif; ?>
			<?php if ( '' !== $problem ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( sprintf( /* translators: %s: the problem */ __( 'The background queue is paused: %s Fix the key or the subscription under Settings, Proofestry, then resume.', 'proofestry' ), $problem ) ); ?></p></div>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Your plan', 'proofestry' ); ?></h2>
			<?php if ( null === $usage ) : ?>
				<p><?php esc_html_e( 'No API key is set yet. Add one under Settings, Proofestry.', 'proofestry' ); ?></p>
			<?php elseif ( is_wp_error( $usage ) ) : ?>
				<p><?php echo esc_html( $usage->get_error_message() ); ?></p>
			<?php else : ?>
				<p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: plan, 2: units left, 3: units per minute */
							__( 'Plan: %1$s. Units left now: %2$d (refills at %3$d a minute).', 'proofestry' ),
							isset( $usage['tier'] ) ? (string) $usage['tier'] : '?',
							isset( $usage['bucket']['remaining'] ) ? (int) $usage['bucket']['remaining'] : 0,
							isset( $usage['limits']['units_per_min'] ) ? (int) $usage['limits']['units_per_min'] : 0
						)
					);
					?>
				</p>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Background queue', 'proofestry' ); ?></h2>
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: number of tasks waiting */
						_n( '%d task is waiting.', '%d tasks are waiting.', (int) $queue['total'], 'proofestry' ),
						(int) $queue['total']
					)
				);
				echo ' ';
				if ( $queue['by_kind'] ) {
					echo esc_html( implode( ', ', array_map( static function ( $k, $n ) { return $k . ': ' . $n; }, array_keys( $queue['by_kind'] ), $queue['by_kind'] ) ) );
				}
				?>
			</p>
			<p class="description"><?php esc_html_e( 'Files over the size of a single call (1 to 4 MB, up to 1 GiB), the optional checks and bulk runs are worked off in the background, paced to your plan. This needs WP-Cron (it runs when your site gets visits).', 'proofestry' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
				<input type="hidden" name="action" value="proofestry_queue">
				<?php wp_nonce_field( 'proofestry_queue' ); ?>
				<button class="button" name="do" value="resume"><?php esc_html_e( 'Resume', 'proofestry' ); ?></button>
				<button class="button" name="do" value="clear"><?php esc_html_e( 'Clear the queue', 'proofestry' ); ?></button>
			</form>

			<h2><?php esc_html_e( 'Process the existing library', 'proofestry' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="proofestry_bulk">
				<?php wp_nonce_field( 'proofestry_bulk' ); ?>
				<p><label><?php esc_html_e( 'Action', 'proofestry' ); ?>
					<select name="kind">
						<?php foreach ( self::BULK as $kind => $label ) : ?>
							<option value="<?php echo esc_attr( $kind ); ?>"><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select></label>
					<label><?php esc_html_e( 'Files', 'proofestry' ); ?>
					<select name="scope">
						<option value="all"><?php esc_html_e( 'The whole library', 'proofestry' ); ?></option>
						<?php if ( post_type_exists( 'product' ) ) : ?>
							<option value="products"><?php esc_html_e( 'WooCommerce product images', 'proofestry' ); ?></option>
						<?php endif; ?>
					</select></label>
					<label><?php esc_html_e( 'At most', 'proofestry' ); ?> <input type="number" name="limit" value="1000" min="1" max="20000" class="small-text"></label>
					<?php submit_button( __( 'Queue', 'proofestry' ), 'secondary', 'submit', false ); ?></p>
				<p class="description"><?php esc_html_e( 'Files that were already processed are skipped. Each file uses the units shown; large files use 1 more unit to start. From the command line: wp proofestry bulk.', 'proofestry' ); ?></p>
			</form>
			<p>
				<?php
				$counts = $this->counts();
				echo esc_html(
					sprintf(
						/* translators: 1: images checked for private data, 2: documents scanned, 3: images marked */
						__( 'So far: images checked for private data: %1$d. Documents scanned: %2$d. Images marked: %3$d.', 'proofestry' ),
						$counts['clean'],
						$counts['scan_file'],
						$counts['mark']
					)
				);
				?>
			</p>

			<h2><?php esc_html_e( 'Compliance report', 'proofestry' ); ?></h2>
			<p><?php esc_html_e( 'A record of the images you marked as AI-generated through this site: which layers were applied, when, and the file fingerprints. It helps document your disclosure efforts; it does not guarantee compliance.', 'proofestry' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="proofestry_report">
				<?php wp_nonce_field( 'proofestry_report' ); ?>
				<?php submit_button( __( 'Download the report (CSV)', 'proofestry' ), 'secondary', 'submit', false ); ?>
				<span class="description"><?php esc_html_e( 'Uses 170 units for each 5,000 images.', 'proofestry' ); ?></span>
			</form>
			<?php $this->render_log(); ?>
		</div>
		<?php
	}

	/**
	 * @return void
	 */
	private function render_log() {
		$log = array_slice( Proofestry_Log::recent(), 0, 12 );
		if ( ! $log ) {
			return;
		}
		echo '<h2>' . esc_html__( 'Recent activity', 'proofestry' ) . '</h2><table class="widefat striped" style="max-width:720px"><tbody>';
		foreach ( $log as $row ) {
			echo '<tr><td>' . esc_html( wp_date( 'Y-m-d H:i', (int) $row['at'] ) ) . '</td><td>' . esc_html( $row['kind'] . ' #' . $row['id'] ) . '</td><td>' . esc_html( $row['result'] . ( $row['message'] ? ': ' . $row['message'] : '' ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * @return void
	 */
	public function widget() {
		if ( current_user_can( 'manage_options' ) && '' !== Proofestry_Settings::key() ) {
			wp_add_dashboard_widget( 'proofestry_widget', __( 'Proofestry', 'proofestry' ), array( $this, 'render_widget' ) );
		}
	}

	/**
	 * @return void
	 */
	public function render_widget() {
		$usage = get_transient( 'proofestry_widget_usage' );
		if ( ! is_array( $usage ) ) {
			$usage = ( new Proofestry_Client( Proofestry_Settings::key() ) )->usage();
			set_transient( 'proofestry_widget_usage', is_wp_error( $usage ) ? array( 'error' => $usage->get_error_message() ) : $usage, 300 );
		}
		$problem = (string) get_option( 'proofestry_key_problem', '' );
		if ( '' !== $problem ) {
			echo '<p><strong>' . esc_html( $problem ) . '</strong></p>';
		}
		if ( isset( $usage['error'] ) ) {
			echo '<p>' . esc_html( $usage['error'] ) . '</p>';
		} else {
			echo '<p>' . esc_html(
				sprintf(
					/* translators: 1: plan, 2: units left, 3: units per minute */
					__( 'Plan: %1$s. Units left: %2$d (refills at %3$d a minute).', 'proofestry' ),
					isset( $usage['tier'] ) ? (string) $usage['tier'] : '?',
					isset( $usage['bucket']['remaining'] ) ? (int) $usage['bucket']['remaining'] : 0,
					isset( $usage['limits']['units_per_min'] ) ? (int) $usage['limits']['units_per_min'] : 0
				)
			) . '</p>';
		}
		$q = Proofestry_Queue::summary();
		/* translators: %d: tasks waiting */
		echo '<p>' . esc_html( sprintf( _n( '%d task waiting in the background.', '%d tasks waiting in the background.', (int) $q['total'], 'proofestry' ), (int) $q['total'] ) ) . '</p>';
		$fails = array_filter(
			array_slice( Proofestry_Log::recent(), 0, 10 ),
			static function ( $row ) {
				return in_array( $row['result'], array( 'fail', 'halt' ), true );
			}
		);
		if ( $fails ) {
			/* translators: %d: number of recent failures */
			echo '<p>' . esc_html( sprintf( _n( '%d recent failure.', '%d recent failures.', count( $fails ), 'proofestry' ), count( $fails ) ) ) . ' <a href="' . esc_url( admin_url( 'tools.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Details', 'proofestry' ) . '</a></p>';
		}
		echo '<p><a href="' . esc_url( admin_url( 'tools.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Open Tools, Proofestry', 'proofestry' ) . '</a></p>';
	}

	/**
	 * @return void
	 */
	public function meta_box() {
		if ( ! (int) Proofestry_Settings::get( 'snapshot_links', 0 ) ) {
			return;
		}
		foreach ( get_post_types( array( 'public' => true ) ) as $type ) {
			if ( 'attachment' !== $type ) {
				add_meta_box( 'proofestry_snapshots', __( 'Proofestry link snapshots', 'proofestry' ), array( $this, 'render_meta_box' ), $type, 'side' );
			}
		}
	}

	/**
	 * @param WP_Post $post The post.
	 * @return void
	 */
	public function render_meta_box( $post ) {
		$snaps = get_post_meta( $post->ID, '_proofestry_snapshots', true );
		if ( ! is_array( $snaps ) || ! $snaps ) {
			echo '<p>' . esc_html__( 'When this post is published, the links to other sites are recorded (what each page said, with an independent timestamp).', 'proofestry' ) . '</p>';
			return;
		}
		echo '<ul>';
		foreach ( $snaps as $url => $snap ) {
			echo '<li>' . esc_html( $url ) . '<br>';
			if ( ! empty( $snap['id'] ) ) {
				echo '<a href="' . esc_url( Proofestry_Client::base() . '/v1/snapshots/' . rawurlencode( $snap['id'] ) . '/verify' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Check the proof', 'proofestry' ) . '</a>';
			} else {
				esc_html_e( 'Could not be recorded', 'proofestry' );
			}
			echo '</li>';
		}
		echo '</ul>';
	}
}
