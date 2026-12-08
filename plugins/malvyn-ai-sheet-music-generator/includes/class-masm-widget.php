<?php
/**
 * Front-end transcription widget for Malvyn AI Sheet Music Generator.
 *
 * One renderer serves both the [malvyn_ai_sheet_music] shortcode and
 * the Gutenberg block. Layout: a left-hand column carries the plain-
 * English guidance (what a lead sheet is and is not, the 6-minute /
 * 10 MB caps, the flat 5-credit price, the music-only warning);
 * beside it sits the form — a recording (uploaded, picked from the
 * Media Library, or given as a URL) plus optional title, words-by
 * and lyrics fields — and below, the signed-in user's job list with
 * live status and the three deliverable files. All appearance
 * choices come from the plugin's design settings (accent colour,
 * layout, button label).
 *
 * @package Malvyn_AI_Sheet_Music_Generator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sheet music UI renderer.
 */
class Masm_Widget {

	/**
	 * Whether assets have been enqueued for this request already.
	 *
	 * @var bool
	 */
	protected static $assets_enqueued = false;

	/**
	 * Number of widgets rendered in this request (for unique ids).
	 *
	 * @var int
	 */
	protected static $instance_count = 0;

	/**
	 * Register the shortcode and the block.
	 */
	public static function init() {
		add_shortcode( 'malvyn_ai_sheet_music', array( __CLASS__, 'render_shortcode' ) );
		add_action( 'init', array( __CLASS__, 'register_block' ) );
	}

	/**
	 * Register the Gutenberg block from block.json, rendering on the
	 * server through the same code path as the shortcode.
	 */
	public static function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		register_block_type(
			MASM_PLUGIN_DIR . 'block',
			array(
				'render_callback' => array( __CLASS__, 'render_block' ),
			)
		);
	}

	/**
	 * Shortcode callback.
	 *
	 * @param array $atts Shortcode attributes (unused in v1).
	 * @return string
	 */
	public static function render_shortcode( $atts ) {
		return self::render();
	}

	/**
	 * Block render callback.
	 *
	 * @param array $attributes Block attributes (unused in v1).
	 * @return string
	 */
	public static function render_block( $attributes ) {
		return self::render();
	}

	/**
	 * Enqueue the widget's CSS/JS once per request.
	 */
	protected static function enqueue_assets() {
		if ( self::$assets_enqueued ) {
			return;
		}
		self::$assets_enqueued = true;

		wp_enqueue_style(
			'masm-widget',
			MASM_PLUGIN_URL . 'assets/css/widget.css',
			array(),
			MASM_VERSION
		);
		wp_enqueue_script(
			'masm-widget',
			MASM_PLUGIN_URL . 'assets/js/widget.js',
			array(),
			MASM_VERSION,
			true
		);
		// The media modal powers the form's upload / Media Library
		// pick button. Only users who may upload get the stack —
		// everyone else keeps the paste-a-URL route on its own.
		if ( current_user_can( 'upload_files' ) ) {
			wp_enqueue_media();
		}

		$account = Masm_API::is_connected() ? Masm_Admin::get_account_cached() : null;
		$rate    = 5;
		if ( is_array( $account ) && isset( $account['rates']['sheetmusic_per_song'] ) ) {
			$rate = (int) $account['rates']['sheetmusic_per_song'];
		}

		wp_localize_script(
			'masm-widget',
			'masmWidget',
			array(
				'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
				'nonce'         => wp_create_nonce( 'masm_widget_nonce' ),
				'sheetMusicRate' => $rate,
				'pollInterval'  => 15000,
				'strings'       => array(
					'working'      => __( 'Working…', 'malvyn-ai-sheet-music-generator' ),
					'submitting'   => __( 'Submitting…', 'malvyn-ai-sheet-music-generator' ),
					'queued'       => __( 'Queued', 'malvyn-ai-sheet-music-generator' ),
					'running'      => __( 'Transcribing…', 'malvyn-ai-sheet-music-generator' ),
					'completed'    => __( 'Importing…', 'malvyn-ai-sheet-music-generator' ),
					'imported'     => __( 'Ready', 'malvyn-ai-sheet-music-generator' ),
					'failed'       => __( 'Failed', 'malvyn-ai-sheet-music-generator' ),
					'importFailed' => __( 'Import failed', 'malvyn-ai-sheet-music-generator' ),
					/* translators: %d: number of credits refunded. */
					'refunded'     => __( 'Refunded in full: %d credits.', 'malvyn-ai-sheet-music-generator' ),
					'needAudio'    => __( 'Please provide a recording first.', 'malvyn-ai-sheet-music-generator' ),
					'networkError' => __( 'Something went wrong. Please try again.', 'malvyn-ai-sheet-music-generator' ),
					'pickAudioTitle'  => __( 'Choose a recording', 'malvyn-ai-sheet-music-generator' ),
					'pickAudioButton' => __( 'Use this recording', 'malvyn-ai-sheet-music-generator' ),
				),
			)
		);
	}

	/**
	 * Render the transcription widget.
	 *
	 * @return string HTML.
	 */
	public static function render() {
		if ( ! is_user_logged_in() ) {
			return '<div class="masm-widget masm-notice"><p>' . esc_html__( 'Please sign in to use Malvyn AI Sheet Music Generator.', 'malvyn-ai-sheet-music-generator' ) . '</p></div>';
		}
		if ( ! Masm_Admin::current_user_can_generate() ) {
			return '<div class="masm-widget masm-notice"><p>' . esc_html__( 'Your account does not have access to sheet music transcription. Please ask a site administrator if you need access.', 'malvyn-ai-sheet-music-generator' ) . '</p></div>';
		}
		if ( ! Masm_API::is_connected() ) {
			$message = current_user_can( 'manage_options' )
				? __( 'Malvyn AI Sheet Music Generator is not connected yet. Add your API key in the plugin settings to start transcribing.', 'malvyn-ai-sheet-music-generator' )
				: __( 'Malvyn AI Sheet Music Generator is not available right now. Please check back shortly.', 'malvyn-ai-sheet-music-generator' );
			return '<div class="masm-widget masm-notice"><p>' . esc_html( $message ) . '</p></div>';
		}

		self::enqueue_assets();
		self::$instance_count++;

		$options = Masm_Admin::get_options();
		$accent  = sanitize_hex_color( $options['accent_color'] );
		if ( ! $accent ) {
			$accent = Masm_Admin::default_options()['accent_color'];
		}

		ob_start();
		?>
		<div class="masm-widget masm-layout-<?php echo esc_attr( $options['layout'] ); ?>" style="--masm-accent: <?php echo esc_attr( $accent ); ?>;">
			<div class="masm-columns">
				<aside class="masm-guide" aria-label="<?php esc_attr_e( 'How sheet music transcription works', 'malvyn-ai-sheet-music-generator' ); ?>">
					<h3 class="masm-guide-heading"><?php esc_html_e( 'Your song, written down', 'malvyn-ai-sheet-music-generator' ); ?></h3>
					<p><?php esc_html_e( 'Give it a recording of your song. Our studio notation engine listens and writes down the melody and the chords, and you get three files back in your Media Library:', 'malvyn-ai-sheet-music-generator' ); ?></p>
					<ul class="masm-guide-list">
						<li><?php esc_html_e( 'A printable lead sheet (PDF)', 'malvyn-ai-sheet-music-generator' ); ?></li>
						<li><?php esc_html_e( 'MusicXML, for notation software', 'malvyn-ai-sheet-music-generator' ); ?></li>
						<li><?php esc_html_e( 'A transcription MIDI file', 'malvyn-ai-sheet-music-generator' ); ?></li>
					</ul>
					<p><strong><?php esc_html_e( 'What a lead sheet is:', 'malvyn-ai-sheet-music-generator' ); ?></strong> <?php esc_html_e( 'a working musician\'s sheet — the melody line and chord symbols a player needs to perform the song. It is not a note-perfect full score of every instrument, and dense, loud recordings can fool it.', 'malvyn-ai-sheet-music-generator' ); ?></p>
					<p><?php esc_html_e( 'Recordings up to 6 minutes and 10 MB. Cost: 5 credits per song, flat — no per-minute metering, no subscription.', 'malvyn-ai-sheet-music-generator' ); ?></p>
					<p><?php esc_html_e( 'Your recording must contain music. A silent or spoken-word recording cannot be transcribed: it will fail after processing, and its 5 credits are refunded in full, automatically.', 'malvyn-ai-sheet-music-generator' ); ?></p>
					<p><?php esc_html_e( 'If a job fails for any reason, its credits come back in full, automatically.', 'malvyn-ai-sheet-music-generator' ); ?></p>
				</aside>

				<div class="masm-main">
					<form class="masm-form masm-form-sheetmusic" novalidate>
						<?php $can_upload = current_user_can( 'upload_files' ); ?>
						<label class="masm-field-label" for="<?php echo esc_attr( self::uid( 'audio' ) ); ?>"><?php esc_html_e( 'Your recording', 'malvyn-ai-sheet-music-generator' ); ?></label>
						<div class="masm-field-row">
							<input type="url" class="masm-audio-url" id="<?php echo esc_attr( self::uid( 'audio' ) ); ?>" placeholder="https://…" />
							<input type="hidden" class="masm-audio-attachment" value="" />
							<?php if ( $can_upload ) : ?>
								<button type="button" class="masm-pick-button" data-masm-pick="audio"><?php esc_html_e( 'Upload or pick', 'malvyn-ai-sheet-music-generator' ); ?></button>
							<?php endif; ?>
						</div>
						<?php if ( $can_upload ) : ?>
							<p class="masm-form-note"><?php esc_html_e( 'Upload a file, pick one from your Media Library, or paste a URL — whichever suits you. Up to 6 minutes and 10 MB per song.', 'malvyn-ai-sheet-music-generator' ); ?></p>
						<?php endif; ?>

						<label class="masm-field-label" for="<?php echo esc_attr( self::uid( 'title' ) ); ?>"><?php esc_html_e( 'Song title (optional)', 'malvyn-ai-sheet-music-generator' ); ?></label>
						<input type="text" class="masm-song-title" id="<?php echo esc_attr( self::uid( 'title' ) ); ?>" maxlength="200" />
						<p class="masm-form-note"><?php esc_html_e( 'Printed at the top of the lead sheet.', 'malvyn-ai-sheet-music-generator' ); ?></p>

						<label class="masm-field-label" for="<?php echo esc_attr( self::uid( 'wordsby' ) ); ?>"><?php esc_html_e( 'Words by (optional)', 'malvyn-ai-sheet-music-generator' ); ?></label>
						<input type="text" class="masm-words-by" id="<?php echo esc_attr( self::uid( 'wordsby' ) ); ?>" maxlength="200" />
						<p class="masm-form-note"><?php esc_html_e( 'Kept with your job record. The printed sheet carries the title and any lyrics you provide — a words-by credit is not printed on it.', 'malvyn-ai-sheet-music-generator' ); ?></p>

						<label class="masm-field-label" for="<?php echo esc_attr( self::uid( 'lyrics' ) ); ?>"><?php esc_html_e( 'Lyrics (optional)', 'malvyn-ai-sheet-music-generator' ); ?></label>
						<textarea class="masm-lyrics" id="<?php echo esc_attr( self::uid( 'lyrics' ) ); ?>" rows="5" maxlength="<?php echo esc_attr( (string) MASM_MAX_LYRICS_CHARS ); ?>"></textarea>
						<p class="masm-form-note"><?php esc_html_e( 'Lyrics print under the melody. The engine writes down the music only — it does not transcribe sung words — so paste the words here if you want them on the sheet. Up to 10,000 characters.', 'malvyn-ai-sheet-music-generator' ); ?></p>

						<p class="masm-form-note"><?php esc_html_e( 'One song costs 5 credits, flat. If the recording has no music in it, the job fails and the 5 credits are refunded in full, automatically.', 'malvyn-ai-sheet-music-generator' ); ?></p>
						<button type="submit" class="masm-submit"><?php echo esc_html( $options['button_label'] ); ?></button>
					</form>

					<div class="masm-message" role="status" aria-live="polite"></div>

					<div class="masm-jobs">
						<h3 class="masm-jobs-heading"><?php esc_html_e( 'Your sheet music', 'malvyn-ai-sheet-music-generator' ); ?></h3>
						<ul class="masm-job-list">
							<?php
							$jobs = self::current_user_jobs();
							if ( ! $jobs ) {
								echo '<li class="masm-job-empty">' . esc_html__( 'Nothing yet — your finished lead sheets will appear here and in your Media Library.', 'malvyn-ai-sheet-music-generator' ) . '</li>';
							}
							foreach ( $jobs as $job ) {
								// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_job_item escapes all dynamic values.
								echo self::render_job_item( $job );
							}
							?>
						</ul>
					</div>
				</div>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Unique-ish element id suffix per widget instance, so multiple
	 * widgets on one page keep their labels valid.
	 *
	 * @param string $part Element name.
	 * @return string
	 */
	protected static function uid( $part ) {
		return 'masm-' . $part . '-' . max( 1, self::$instance_count );
	}

	/**
	 * The current user's most recent jobs.
	 *
	 * @param int $limit Max jobs to return.
	 * @return WP_Post[]
	 */
	public static function current_user_jobs( $limit = 10 ) {
		$query = new WP_Query(
			array(
				'post_type'      => Masm_Jobs::POST_TYPE,
				'post_status'    => 'publish',
				'author'         => get_current_user_id(),
				'posts_per_page' => $limit,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);
		return $query->posts;
	}

	/**
	 * Render one job list item. Used by the widget, and returned by the
	 * submit AJAX handler so the new job appears without a page reload.
	 *
	 * @param WP_Post $post Job post.
	 * @return string HTML.
	 */
	public static function render_job_item( $post ) {
		$payload = Masm_Jobs::job_payload( $post );
		$status  = $payload['status'];
		$labels  = array(
			'queued'        => __( 'Queued', 'malvyn-ai-sheet-music-generator' ),
			'running'       => __( 'Transcribing…', 'malvyn-ai-sheet-music-generator' ),
			'completed'     => __( 'Importing…', 'malvyn-ai-sheet-music-generator' ),
			'imported'      => __( 'Ready', 'malvyn-ai-sheet-music-generator' ),
			'failed'        => __( 'Failed', 'malvyn-ai-sheet-music-generator' ),
			'import_failed' => __( 'Import failed', 'malvyn-ai-sheet-music-generator' ),
		);
		$label = isset( $labels[ $status ] ) ? $labels[ $status ] : $status;

		ob_start();
		?>
		<li class="masm-job masm-job-<?php echo esc_attr( $status ); ?>" data-local-id="<?php echo esc_attr( (string) $payload['local_id'] ); ?>" data-status="<?php echo esc_attr( $status ); ?>">
			<div class="masm-job-head">
				<span class="masm-job-title"><?php echo esc_html( $payload['title'] ); ?></span>
				<span class="masm-job-status"><?php echo esc_html( $label ); ?></span>
			</div>
			<div class="masm-job-meta">
				<?php esc_html_e( 'Sheet Music', 'malvyn-ai-sheet-music-generator' ); ?>
				· <?php echo esc_html( $payload['date'] ); ?>
				<?php if ( $payload['credits_charged'] ) : ?>
					· <?php
					printf(
						/* translators: %d: credits charged. */
						esc_html__( '%d credit(s)', 'malvyn-ai-sheet-music-generator' ),
						(int) $payload['credits_charged']
					);
					?>
				<?php endif; ?>
			</div>
			<?php if ( 'failed' === $status ) : ?>
				<p class="masm-job-refund">
					<?php
					printf(
						/* translators: %d: credits refunded. */
						esc_html__( 'This transcription failed and was refunded in full: %d credit(s) back on your account.', 'malvyn-ai-sheet-music-generator' ),
						(int) $payload['credits_refunded']
					);
					?>
				</p>
				<?php if ( $payload['error'] ) : ?>
					<p class="masm-job-error"><?php echo esc_html( $payload['error'] ); ?></p>
				<?php endif; ?>
			<?php endif; ?>
			<?php if ( 'imported' === $status ) : ?>
				<p class="masm-job-files">
					<?php foreach ( $payload['files'] as $file ) : ?>
						<?php if ( $file['url'] ) : ?>
							<a class="masm-job-file" href="<?php echo esc_url( $file['url'] ); ?>" download><?php echo esc_html( $file['label'] ); ?></a>
						<?php endif; ?>
					<?php endforeach; ?>
				</p>
			<?php endif; ?>
		</li>
		<?php
		return ob_get_clean();
	}
}
