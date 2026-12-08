<?php
declare( strict_types=1 );

namespace WatchTheDot\VisitNotifications;

defined( 'ABSPATH' ) || exit;

use WP_Post;
use WP_Term;

/**
 * The per-page options: a meta box on posts and fields on terms.
 *
 * The values live in the same post and term meta keys that Advanced Custom Fields used in
 * versions up to 3.1, so existing settings carry over without a migration:
 *
 * - vn_enable_notifications: '1' when on, '0' or '' when off.
 * - vn_schedule:             'visit', 'hourly' or 'daily'.
 * - vn_logged_in:            'global', 'on' or 'off'.
 *
 * ACF also kept a "_vn_..." reference key beside each one; those are no longer read or written.
 */
class PageOptions {
	const ENABLE    = 'vn_enable_notifications';
	const SCHEDULE  = 'vn_schedule';
	const LOGGED_IN = 'vn_logged_in';

	const NONCE_ACTION = 'visitnotifications_page_options';
	const NONCE_NAME   = 'visitnotifications_page_options_nonce';

	/**
	 * The main plugin object.
	 *
	 * @var VisitNotifications
	 */
	private $plugin;

	/**
	 * Constructor.
	 *
	 * @param VisitNotifications $plugin The main plugin object.
	 */
	public function __construct( $plugin ) {
		$this->plugin = $plugin;

		add_action( 'init', [ $this, 'register_meta' ] );
		add_filter( 'is_protected_meta', [ $this, 'filter_is_protected_meta' ], 10, 2 );

		add_action( 'add_meta_boxes', [ $this, 'add_meta_box' ] );
		add_action( 'save_post', [ $this, 'save_post' ], 10, 2 );

		add_action( 'admin_init', [ $this, 'add_term_fields' ] );
		add_action( 'created_term', [ $this, 'save_term' ], 10, 3 );
		add_action( 'edited_term', [ $this, 'save_term' ], 10, 3 );
	}

	/**
	 * The schedules, keyed by their stored value.
	 *
	 * @return array<string, string>
	 */
	public static function schedules(): array {
		return [
			'visit'  => __( 'On Visit', 'visit-notifications' ),
			'hourly' => __( 'Hourly', 'visit-notifications' ),
			'daily'  => __( 'Daily', 'visit-notifications' ),
		];
	}

	/**
	 * The logged in users choices, keyed by their stored value.
	 *
	 * @return array<string, string>
	 */
	public function logged_in_choices(): array {
		$global = $this->plugin->settings_instance()->get( 'enable_logged_in_users' )
			? __( 'Enabled', 'visit-notifications' )
			: __( 'Disabled', 'visit-notifications' );

		return [
			/* translators: %s: "Enabled" or "Disabled", the site-wide setting */
			'global' => sprintf( __( 'Respect Global (%s)', 'visit-notifications' ), $global ),
			'on'     => __( 'Enabled', 'visit-notifications' ),
			'off'    => __( 'Disabled', 'visit-notifications' ),
		];
	}

	/**
	 * Register the meta keys for every post type and taxonomy.
	 */
	public function register_meta() {
		foreach ( [ 'post', 'term' ] as $type ) {
			register_meta(
				$type,
				self::ENABLE,
				[
					'type'              => 'string',
					'single'            => true,
					'sanitize_callback' => [ self::class, 'sanitize_enable' ],
					'auth_callback'     => [ $this, 'auth_meta' ],
					'show_in_rest'      => false,
				]
			);
			register_meta(
				$type,
				self::SCHEDULE,
				[
					'type'              => 'string',
					'single'            => true,
					'sanitize_callback' => [ self::class, 'sanitize_schedule' ],
					'auth_callback'     => [ $this, 'auth_meta' ],
					'show_in_rest'      => false,
				]
			);
			register_meta(
				$type,
				self::LOGGED_IN,
				[
					'type'              => 'string',
					'single'            => true,
					'sanitize_callback' => [ self::class, 'sanitize_logged_in' ],
					'auth_callback'     => [ $this, 'auth_meta' ],
					'show_in_rest'      => false,
				]
			);
		}
	}

	/**
	 * Only people who can edit the post or term may change its options.
	 *
	 * @param bool   $allowed   Whether the user can add the meta.
	 * @param string $meta_key  The meta key.
	 * @param int    $object_id The post or term ID.
	 * @param int    $user_id   The user ID.
	 * @param string $cap       The capability being checked.
	 * @param array  $caps      The user's capabilities.
	 *
	 * @return bool
	 */
	public function auth_meta( $allowed, $meta_key, $object_id, $user_id = 0, $cap = '', $caps = [] ): bool { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- Signature of the auth_{$type}_meta_{$key} filter.
		if ( strpos( (string) $cap, '_term_meta' ) !== false ) {
			return user_can( (int) $user_id, 'edit_term', (int) $object_id );
		}

		return user_can( (int) $user_id, 'edit_post', (int) $object_id );
	}

	/**
	 * Keep the options out of the Custom Fields box, as ACF did.
	 *
	 * @param bool   $protected Whether the key is protected.
	 * @param string $meta_key  The meta key.
	 *
	 * @return bool
	 */
	public function filter_is_protected_meta( $protected, $meta_key ): bool {
		if ( in_array( $meta_key, [ self::ENABLE, self::SCHEDULE, self::LOGGED_IN ], true ) ) {
			return true;
		}

		return (bool) $protected;
	}

	/**
	 * Sanitise the enabled flag to '1' or '0'.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	public static function sanitize_enable( $value ): string {
		return self::is_on( $value ) ? '1' : '0';
	}

	/**
	 * Sanitise a schedule.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	public static function sanitize_schedule( $value ): string {
		$value = self::scalar( $value );

		return array_key_exists( $value, self::schedules() ) ? $value : 'visit';
	}

	/**
	 * Sanitise a logged in users choice.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	public static function sanitize_logged_in( $value ): string {
		$value = self::scalar( $value );

		return in_array( $value, [ 'global', 'on', 'off' ], true ) ? $value : 'global';
	}

	/**
	 * Whether a stored enabled flag is on. ACF stored 1 for on, and 0 or '' for off.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return bool
	 */
	public static function is_on( $value ): bool {
		$value = self::scalar( $value );

		return $value === '1' || $value === 'true' || $value === 'on';
	}

	/**
	 * A stored value as a string. A value saved as an array (as a select field can be) gives its first item.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return string
	 */
	public static function scalar( $value ): string {
		if ( is_array( $value ) ) {
			$value = reset( $value );
		}

		if ( is_bool( $value ) ) {
			return $value ? '1' : '0';
		}

		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/**
	 * Read an option of a post or term.
	 *
	 * @param WP_Post|WP_Term|null $object The post or term.
	 * @param string               $key    One of the class constants.
	 *
	 * @return string The stored value, or '' when none.
	 */
	public static function get( $object, string $key ): string {
		if ( $object instanceof WP_Post ) {
			return self::scalar( get_post_meta( $object->ID, $key, true ) );
		}

		if ( $object instanceof WP_Term ) {
			return self::scalar( get_term_meta( $object->term_id, $key, true ) );
		}

		return '';
	}

	/**
	 * Write an option of a post or term.
	 *
	 * @param WP_Post|WP_Term|null $object The post or term.
	 * @param string               $key    One of the class constants.
	 * @param string               $value  The value, sanitised by the registered callback.
	 *
	 * @return bool
	 */
	public static function set( $object, string $key, string $value ): bool {
		if ( $object instanceof WP_Post ) {
			return (bool) update_post_meta( $object->ID, $key, $value );
		}

		if ( $object instanceof WP_Term ) {
			return (bool) update_term_meta( $object->term_id, $key, $value );
		}

		return false;
	}

	/**
	 * Add the meta box to every post type with an edit screen.
	 *
	 * @param string $post_type The post type being edited.
	 */
	public function add_meta_box( $post_type ) {
		$type = get_post_type_object( (string) $post_type );

		if ( ! $type || ! $type->show_ui ) {
			return;
		}

		add_meta_box(
			'visitnotifications',
			__( 'Visit Notifications', 'visit-notifications' ),
			[ $this, 'render_meta_box' ],
			(string) $post_type,
			'side'
		);
	}

	/**
	 * Print the meta box.
	 *
	 * @param WP_Post $post The post being edited.
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );
		$this->render_fields( $post, 'box' );
	}

	/**
	 * Save the meta box.
	 *
	 * @param int     $post_id The post ID.
	 * @param WP_Post $post    The post.
	 */
	public function save_post( $post_id, $post ) {
		if ( ! isset( $_POST[ self::NONCE_NAME ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE_NAME ] ) ), self::NONCE_ACTION ) ) {
			return;
		}

		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( (int) $post_id ) || ! current_user_can( 'edit_post', (int) $post_id ) ) {
			return;
		}

		$this->save_from_request( $post );
	}

	/**
	 * Add the fields to every taxonomy's add and edit screens.
	 */
	public function add_term_fields() {
		foreach ( get_taxonomies( [ 'show_ui' => true ] ) as $taxonomy ) {
			add_action( "{$taxonomy}_add_form_fields", [ $this, 'render_add_term_fields' ] );
			add_action( "{$taxonomy}_edit_form_fields", [ $this, 'render_edit_term_fields' ] );
		}
	}

	/**
	 * Print the fields on the Add New term form.
	 */
	public function render_add_term_fields() {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );
		echo '<div class="form-field"><h2>' . esc_html__( 'Visit Notifications', 'visit-notifications' ) . '</h2>';
		$this->render_fields( null, 'add' );
		echo '</div>';
	}

	/**
	 * Print the fields on the Edit term form.
	 *
	 * @param WP_Term $term The term being edited.
	 */
	public function render_edit_term_fields( $term ) {
		echo '<tr class="form-field"><th scope="row">' . esc_html__( 'Visit Notifications', 'visit-notifications' ) . '</th><td>';
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );
		$this->render_fields( $term, 'edit' );
		echo '</td></tr>';
	}

	/**
	 * Save the term fields.
	 *
	 * @param int    $term_id  The term ID.
	 * @param int    $tt_id    The term taxonomy ID.
	 * @param string $taxonomy The taxonomy.
	 */
	public function save_term( $term_id, $tt_id = 0, $taxonomy = '' ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- Signature of the created_term and edited_term actions.
		if ( ! isset( $_POST[ self::NONCE_NAME ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE_NAME ] ) ), self::NONCE_ACTION ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_term', (int) $term_id ) ) {
			return;
		}

		$term = get_term( (int) $term_id );

		if ( ! ( $term instanceof WP_Term ) ) {
			return;
		}

		$this->save_from_request( $term );
	}

	/**
	 * Save the submitted fields. The caller has checked the nonce and capability.
	 *
	 * @param WP_Post|WP_Term $object The post or term.
	 */
	private function save_from_request( $object ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Checked by the caller.
		$enable    = isset( $_POST[ self::ENABLE ] ) ? '1' : '0';
		$schedule  = isset( $_POST[ self::SCHEDULE ] ) ? self::sanitize_schedule( sanitize_key( wp_unslash( $_POST[ self::SCHEDULE ] ) ) ) : 'visit';
		$logged_in = isset( $_POST[ self::LOGGED_IN ] ) ? self::sanitize_logged_in( sanitize_key( wp_unslash( $_POST[ self::LOGGED_IN ] ) ) ) : 'global';
		// phpcs:enable

		self::set( $object, self::ENABLE, $enable );
		self::set( $object, self::SCHEDULE, $schedule );
		self::set( $object, self::LOGGED_IN, $logged_in );
	}

	/**
	 * Print the three fields.
	 *
	 * @param WP_Post|WP_Term|null $object The post or term, or null on the Add New term form.
	 * @param string               $layout 'box', 'add' or 'edit'.
	 */
	private function render_fields( $object, string $layout ) {
		$enabled   = self::is_on( self::get( $object, self::ENABLE ) );
		$schedule  = self::sanitize_schedule( self::get( $object, self::SCHEDULE ) );
		$logged_in = self::sanitize_logged_in( self::get( $object, self::LOGGED_IN ) );
		?>
		<p>
			<label>
				<input type="checkbox" name="<?php echo esc_attr( self::ENABLE ); ?>" value="1" <?php checked( $enabled ); ?>>
				<?php esc_html_e( 'Enable Notifications', 'visit-notifications' ); ?>
			</label>
			<?php if ( $layout !== 'box' ) : ?>
				<br><span class="description"><?php esc_html_e( 'This will be enabled for the taxonomy page (Not each post under this taxonomy)', 'visit-notifications' ); ?></span>
			<?php endif; ?>
		</p>
		<p>
			<label for="<?php echo esc_attr( self::SCHEDULE ); ?>"><?php esc_html_e( 'Schedule', 'visit-notifications' ); ?></label><br>
			<select name="<?php echo esc_attr( self::SCHEDULE ); ?>" id="<?php echo esc_attr( self::SCHEDULE ); ?>">
				<?php foreach ( self::schedules() as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $schedule, $value ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<br><span class="description"><?php esc_html_e( 'What schedule should notifications be sent?', 'visit-notifications' ); ?></span>
		</p>
		<p>
			<label for="<?php echo esc_attr( self::LOGGED_IN ); ?>"><?php esc_html_e( 'Logged In Users', 'visit-notifications' ); ?></label><br>
			<select name="<?php echo esc_attr( self::LOGGED_IN ); ?>" id="<?php echo esc_attr( self::LOGGED_IN ); ?>">
				<?php foreach ( $this->logged_in_choices() as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $logged_in, $value ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<br><span class="description"><?php esc_html_e( 'Send notifications when logged in users visit the page', 'visit-notifications' ); ?></span>
		</p>
		<?php
	}
}
