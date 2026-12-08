<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds and safely saves the "Name Details" meta box (meaning, pronunciation).
 */
class WPNED_Meta_Fields {

	private static $instance = null;

	const NONCE_ACTION = 'wpned_save_meta_fields';
	const NONCE_NAME   = 'wpned_meta_fields_nonce';
	const MAX_LENGTH   = 255;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_action( 'save_post_wpned_name', array( $this, 'save_meta_box' ), 10, 2 );
		add_action( 'wp_trash_post', array( $this, 'activate_redirect_on_trash' ) );
	}

	public function add_meta_box() {
		add_meta_box(
			'wpned_name_details',
			__( 'Name Details', 'estasoft-name-catalog' ),
			array( $this, 'render_meta_box' ),
			'wpned_name',
			'normal',
			'high'
		);
	}

	public function render_meta_box( $post ) {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );

		$meaning        = get_post_meta( $post->ID, '_wpned_meaning', true );
		$pronunciation  = get_post_meta( $post->ID, '_wpned_pronunciation', true );
		$spellings      = get_post_meta( $post->ID, '_wpned_spellings', true );
		$popularity_raw = get_post_meta( $post->ID, '_wpned_popularity_rank', true );
		?>
		<p>
			<label for="wpned_meaning"><strong><?php esc_html_e( 'Meaning', 'estasoft-name-catalog' ); ?></strong></label><br />
			<input
				type="text"
				id="wpned_meaning"
				name="wpned_meaning"
				class="widefat"
				value="<?php echo esc_attr( $meaning ); ?>"
				maxlength="<?php echo esc_attr( self::MAX_LENGTH ); ?>"
			/>
		</p>
		<p>
			<label for="wpned_pronunciation"><strong><?php esc_html_e( 'Pronunciation', 'estasoft-name-catalog' ); ?></strong></label><br />
			<input
				type="text"
				id="wpned_pronunciation"
				name="wpned_pronunciation"
				class="widefat"
				value="<?php echo esc_attr( $pronunciation ); ?>"
				maxlength="<?php echo esc_attr( self::MAX_LENGTH ); ?>"
				placeholder="<?php esc_attr_e( 'e.g. THEE-oh-dor', 'estasoft-name-catalog' ); ?>"
			/>
		</p>
		<p>
			<label for="wpned_spellings"><strong><?php esc_html_e( 'Alternate spellings', 'estasoft-name-catalog' ); ?></strong></label><br />
			<input
				type="text"
				id="wpned_spellings"
				name="wpned_spellings"
				class="widefat"
				value="<?php echo esc_attr( $spellings ); ?>"
				maxlength="<?php echo esc_attr( self::MAX_LENGTH ); ?>"
				placeholder="<?php esc_attr_e( 'Comma-separated, e.g. Adya, Aadhya, Ahdia', 'estasoft-name-catalog' ); ?>"
			/>
		</p>
		<p>
			<label for="wpned_popularity_rank"><strong><?php esc_html_e( 'Popularity rank', 'estasoft-name-catalog' ); ?></strong></label><br />
			<input
				type="number"
				id="wpned_popularity_rank"
				name="wpned_popularity_rank"
				min="1"
				max="1000000"
				step="1"
				value="<?php echo esc_attr( $popularity_raw ); ?>"
				placeholder="<?php esc_attr_e( 'Leave blank if not ranked', 'estasoft-name-catalog' ); ?>"
			/>
			<p class="description"><?php esc_html_e( 'Optional. Lower number = more popular (1 is most popular). Powers the "How popular is this name" section.', 'estasoft-name-catalog' ); ?></p>
		</p>
		<p>
			<label for="wpned_redirect_to"><strong><?php esc_html_e( 'Redirect this name to', 'estasoft-name-catalog' ); ?></strong></label><br />
			<input
				type="url"
				id="wpned_redirect_to"
				name="wpned_redirect_to"
				class="widefat"
				dir="ltr"
				value="<?php echo esc_attr( get_post_meta( $post->ID, '_wpned_redirect_to', true ) ); ?>"
				maxlength="500"
				placeholder="https://example.com/name/welat/"
			/>
			<p class="description"><?php esc_html_e( 'Optional. If set, moving this name to the Trash sends visitors (and search engines) on to the address above instead of a dead page. Leave empty for no redirect.', 'estasoft-name-catalog' ); ?></p>
		</p>
		<p class="description">
			<?php esc_html_e( 'Use the main editor above for a longer description of this name.', 'estasoft-name-catalog' ); ?>
		</p>
		<?php
	}

	/**
	 * Save handler with full standard WordPress security checks:
	 * nonce verification, autosave bail-out, capability check, sanitized input.
	 *
	 * @param int     $post_id
	 * @param WP_Post $post
	 */
	/**
	 * A plain http(s) address only, capped at 500 characters - never '' -> '' -> refused.
	 *
	 * @param mixed $raw
	 * @return string
	 */
	public static function sanitize_redirect_target( $raw ) {
		if ( ! is_scalar( $raw ) ) {
			return '';
		}
		$url = esc_url_raw( trim( (string) $raw ) );
		if ( '' === $url || ! preg_match( '#^https?://#i', $url ) || strlen( $url ) > 500 ) {
			return '';
		}
		return $url;
	}

	/**
	 * When a name with a "Redirect this name to" address is moved to the Trash, activate the redirect
	 * straight away - a visitor (or a search engine) hitting the old permalink is sent on immediately,
	 * rather than only once the site owner remembers to empty the Trash.
	 *
	 * @param int $post_id
	 */
	public function activate_redirect_on_trash( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || 'wpned_name' !== $post->post_type ) {
			return;
		}

		$target = get_post_meta( $post_id, '_wpned_redirect_to', true );
		if ( '' === trim( (string) $target ) || ! class_exists( 'WPNED_Redirects' ) ) {
			return;
		}
		if ( class_exists( 'WPNED_Settings' ) && ! WPNED_Settings::get( 'seo_redirect_on_delete_enabled', true ) ) {
			return;
		}

		WPNED_Redirects::add_redirect( get_permalink( $post_id ), $target );
	}

	public function save_meta_box( $post_id, $post ) {

		// 1. Nonce present?
		if ( ! isset( $_POST[ self::NONCE_NAME ] ) ) {
			return;
		}

		// 2. Nonce valid?
		$nonce = sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) );
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return;
		}

		// 3. Ignore autosaves.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		// 4. Ignore ajax/bulk edit contexts we are not handling here.
		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}

		// 5. Capability check - the current user must be allowed to edit this specific post.
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// 6. Sanitize and store.
		if ( isset( $_POST['wpned_meaning'] ) ) {
			$meaning = sanitize_text_field( wp_unslash( $_POST['wpned_meaning'] ) );
			$meaning = wpned_safe_substr( $meaning, 0, self::MAX_LENGTH );
			update_post_meta( $post_id, '_wpned_meaning', $meaning );
		}

		if ( isset( $_POST['wpned_pronunciation'] ) ) {
			$pronunciation = sanitize_text_field( wp_unslash( $_POST['wpned_pronunciation'] ) );
			$pronunciation = wpned_safe_substr( $pronunciation, 0, self::MAX_LENGTH );
			update_post_meta( $post_id, '_wpned_pronunciation', $pronunciation );
		}

		if ( isset( $_POST['wpned_redirect_to'] ) ) {
			$redirect_to = self::sanitize_redirect_target( wp_unslash( $_POST['wpned_redirect_to'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below.
			if ( '' === $redirect_to ) {
				delete_post_meta( $post_id, '_wpned_redirect_to' );
			} else {
				update_post_meta( $post_id, '_wpned_redirect_to', $redirect_to );
			}
		}

		if ( isset( $_POST['wpned_spellings'] ) ) {
			$spellings = sanitize_text_field( wp_unslash( $_POST['wpned_spellings'] ) );
			$spellings = wpned_safe_substr( $spellings, 0, self::MAX_LENGTH );
			update_post_meta( $post_id, '_wpned_spellings', $spellings );
		}

		if ( isset( $_POST['wpned_popularity_rank'] ) ) {
			$raw_rank = sanitize_text_field( wp_unslash( $_POST['wpned_popularity_rank'] ) );
			if ( '' === $raw_rank ) {
				delete_post_meta( $post_id, '_wpned_popularity_rank' );
			} else {
				$rank = absint( $raw_rank );
				if ( $rank > 0 ) {
					update_post_meta( $post_id, '_wpned_popularity_rank', $rank );
				} else {
					delete_post_meta( $post_id, '_wpned_popularity_rank' );
				}
			}
		}

		// The name may have changed spelling/title - drop its cached
		// "similar names" so the list is recomputed fresh next view.
		if ( class_exists( 'WPNED_Similar' ) ) {
			WPNED_Similar::clear_cache_for( $post_id );
		}
	}
}
