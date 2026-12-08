<?php
/**
 * TagDuck top-level menu and Settings screen.
 *
 * @package TagDuck
 */

namespace TagDuck\Admin;

use TagDuck\Connection\ConnectionTester;
use TagDuck\Features;
use TagDuck\Import\ImportRepository;
use TagDuck\Languages;
use TagDuck\Links;
use TagDuck\Library\LibraryQuery;
use TagDuck\Limits;
use TagDuck\Options;
use TagDuck\Queue\Manager;
use TagDuck\Rest\AccessController;
use TagDuck\Security\KeyStore;
use TagDuck\Settings;
use TagDuck\Site;
use TagDuck\Version\ClientStatus;

defined( 'ABSPATH' ) || exit;

/**
 * Settings screen. The "Writing to WordPress" options go through the Settings
 * API; the API key is handled by dedicated admin-post actions (nonce +
 * capability) because it is encrypted and must never be echoed back.
 */
class SettingsPage {

	public const SLUG = 'tagduck-settings';

	private const CAPABILITY = 'manage_options';

	/**
	 * Hook suffix of the page (set when the menu is added).
	 *
	 * @var string
	 */
	private string $hook = '';

	/**
	 * Constructor.
	 *
	 * @param KeyStore|null         $keys   Key store.
	 * @param ConnectionTester|null $tester Connection tester.
	 * @param Manager|null          $queue  Queue manager (woken when a key is saved).
	 * @param ImportRepository|null $imports Imports (counted for the key-change warning).
	 */
	public function __construct(
		private ?KeyStore $keys = null,
		private ?ConnectionTester $tester = null,
		private ?Manager $queue = null,
		private ?ImportRepository $imports = null
	) {
		$this->keys   = $keys ?? new KeyStore();
		$this->tester = $tester ?? new ConnectionTester( $this->keys );
	}

	/**
	 * Hooks. Site admin only: nothing is added to the network admin.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_post_tagduck_save_key', array( $this, 'handle_save_key' ) );
		add_action( 'admin_post_tagduck_disconnect', array( $this, 'handle_disconnect' ) );
	}

	/**
	 * URL of the settings screen.
	 *
	 * @return string
	 */
	public static function url(): string {
		return admin_url( 'admin.php?page=' . self::SLUG );
	}

	/**
	 * Adds the "Settings" submenu below the top-level menu owned by QueuePage.
	 *
	 * @return void
	 */
	public function add_menu(): void {
		$hook       = add_submenu_page(
			QueuePage::SLUG,
			__( 'TagDuck Settings', 'tagduck' ),
			__( 'Settings', 'tagduck' ),
			self::CAPABILITY,
			self::SLUG,
			array( $this, 'render' )
		);
		$this->hook = is_string( $hook ) ? $hook : '';
	}

	/**
	 * Registers the Settings API pieces.
	 *
	 * @return void
	 */
	public function register_settings(): void {
		register_setting(
			Settings::GROUP,
			Options::SETTINGS,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
				'default'           => Settings::defaults(),
			)
		);
		add_settings_section( 'tagduck_generation', '', '__return_false', 'tagduck-generation' );
		add_settings_field( 'context', __( 'Context', 'tagduck' ), array( $this, 'render_context_field' ), 'tagduck-generation', 'tagduck_generation', array( 'label_for' => 'tagduck_context' ) );
		add_settings_field( 'keywords', __( 'Must-have keywords', 'tagduck' ), array( $this, 'render_keywords_field' ), 'tagduck-generation', 'tagduck_generation', array( 'label_for' => 'tagduck_keywords' ) );
		add_settings_field( 'language', __( 'Output language', 'tagduck' ), array( $this, 'render_language_field' ), 'tagduck-generation', 'tagduck_generation', array( 'label_for' => 'tagduck_language' ) );
		if ( LibraryQuery::woo_active() ) {
			add_settings_field( 'woo_context', __( 'WooCommerce', 'tagduck' ), array( $this, 'render_woo_context_field' ), 'tagduck-generation', 'tagduck_generation' );
		}
		add_settings_section( 'tagduck_writing', '', '__return_false', 'tagduck-writing' );
		add_settings_field(
			'write_fields',
			__( 'When accepting', 'tagduck' ),
			array( $this, 'render_writing_field' ),
			'tagduck-writing',
			'tagduck_writing'
		);
		add_settings_section( 'tagduck_location', '', array( $this, 'render_location_intro' ), 'tagduck-location' );
		add_settings_field( 'default_location', __( 'Location', 'tagduck' ), array( $this, 'render_location_field' ), 'tagduck-location', 'tagduck_location', array( 'label_for' => 'tagduck_location_lat' ) );
		add_settings_section( 'tagduck_filename', '', array( $this, 'render_filename_intro' ), 'tagduck-filename' );
		add_settings_field( 'default_filename', __( 'File name', 'tagduck' ), array( $this, 'render_filename_field' ), 'tagduck-filename', 'tagduck_filename' );
		add_settings_section( 'tagduck_access', '', array( $this, 'render_access_intro' ), 'tagduck-access' );
		add_settings_field( 'access_roles', __( 'Roles', 'tagduck' ), array( $this, 'render_access_roles_field' ), 'tagduck-access', 'tagduck_access' );
		add_settings_field( 'access_users', __( 'Also allow these users', 'tagduck' ), array( $this, 'render_access_users_field' ), 'tagduck-access', 'tagduck_access', array( 'label_for' => 'tagduck-access-search' ) );
	}

	/**
	 * Enqueues local assets on the settings screen only.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue( string $hook_suffix ): void {
		if ( '' === $this->hook || $hook_suffix !== $this->hook ) {
			return;
		}
		wp_enqueue_style( 'tagduck-admin', TAGDUCK_URL . 'assets/css/admin.css', array(), TAGDUCK_VERSION );
		wp_enqueue_style( 'tagduck-filename-builder', TAGDUCK_URL . 'assets/css/filename-builder.css', array(), TAGDUCK_VERSION );
		wp_enqueue_script( 'tagduck-settings', TAGDUCK_URL . 'assets/js/settings.js', array(), TAGDUCK_VERSION, true );
		// The default-location map (MapLibre) loads on this screen only; without the build the plain fields remain.
		Assets::enqueue( 'settings-location' );
		wp_enqueue_script( 'tagduck-access', TAGDUCK_URL . 'assets/js/access.js', array(), TAGDUCK_VERSION, true );
		wp_localize_script(
			'tagduck-access',
			'tagduckAccess',
			array(
				'restUrl'   => esc_url_raw( rest_url( 'tagduck/v1/access/users' ) ),
				'nonce'     => wp_create_nonce( 'wp_rest' ),
				'minChars'  => AccessController::MIN_SEARCH,
				'fieldName' => Options::SETTINGS . '[access_users][]',
				'i18n'      => array(
					/* translators: %s: user name. */
					'remove'     => __( 'Remove %s', 'tagduck' ),
					'searching'  => __( 'Searching…', 'tagduck' ),
					/* translators: %d: number of users found. */
					'found'      => __( '%d users found. Use the arrow keys and Enter to add one.', 'tagduck' ),
					'none'       => __( 'No matching users who can upload files.', 'tagduck' ),
					/* translators: %s: user name. */
					'added'      => __( '%s added.', 'tagduck' ),
					/* translators: %s: user name. */
					'removed'    => __( '%s removed.', 'tagduck' ),
					'already'    => __( 'Already added.', 'tagduck' ),
					'requestErr' => __( 'The search failed. Reload the page and try again.', 'tagduck' ),
				),
			)
		);
		wp_localize_script(
			'tagduck-settings',
			'tagduckSettings',
			array(
				'restUrl'    => esc_url_raw( rest_url( 'tagduck/v1/connection/test' ) ),
				'refreshUrl' => esc_url_raw( rest_url( 'tagduck/v1/connection/refresh' ) ),
				'accountUrl' => esc_url_raw( Links::account() ),
				'nonce'      => wp_create_nonce( 'wp_rest' ),
				'cached'     => $this->tester->cached(),
				'i18n'       => array(
					'checkingPlan'   => __( 'Checking your plan…', 'tagduck' ),
					'planWarning'    => self::woo_plan_warning(),
					'upgrade'        => __( 'Upgrade', 'tagduck' ),
					/* translators: %d: maximum number of characters. */
					'contextTooLong' => sprintf( __( 'The default context is longer than %d characters. Shorten it to save.', 'tagduck' ), Limits::context() ),
					'testing'        => __( 'Testing connection…', 'tagduck' ),
					'connected'      => __( 'Connected to TagDuck.', 'tagduck' ),
					'failed'         => __( 'Connection failed.', 'tagduck' ),
					'supportLink'    => __( 'Open TagDuck support', 'tagduck' ),
					'requestErr'     => __( 'The request to your site failed. Reload the page and try again.', 'tagduck' ),
					'rows'           => array(
						'keyName'               => __( 'API key', 'tagduck' ),
						'boundSite'             => __( 'Bound to site', 'tagduck' ),
						'plan'                  => __( 'Plan', 'tagduck' ),
						'used'                  => __( 'Used this month', 'tagduck' ),
						'monthlyQuotaRemaining' => __( 'Monthly quota remaining', 'tagduck' ),
						'creditBalance'         => __( 'Credits', 'tagduck' ),
						'available'             => __( 'Available now', 'tagduck' ),
						'inFlight'              => __( 'In flight', 'tagduck' ),
						'planBatchLimit'        => __( 'Batch limit (images per job)', 'tagduck' ),
					),
				),
			)
		);
	}

	/**
	 * Renders the context textarea.
	 *
	 * @return void
	 */
	public function render_context_field(): void {
		$limit   = Limits::context();
		$current = Settings::get()['context'];
		printf(
			'<textarea id="tagduck_context" name="%1$s[context]" rows="5" cols="60" data-tagduck-limit="%2$d" class="large-text">%3$s</textarea><p class="description"><span id="tagduck-context-count" class="tagduck-count" aria-live="polite">%4$d/%2$d</span> %5$s</p>',
			esc_attr( Options::SETTINGS ),
			(int) $limit,
			esc_textarea( $current ),
			(int) mb_strlen( $current ),
			esc_html(
				sprintf(
					/* translators: %d: maximum number of characters. */
					__( 'Who you are, what you do and what your photos show. TagDuck uses this to personalise every description. This text is sent to TagDuck and to its AI providers together with your images, so do not enter confidential or personal data. Up to %d characters.', 'tagduck' ),
					$limit
				)
			)
		);
	}

	/**
	 * Renders the keywords textarea.
	 *
	 * @return void
	 */
	public function render_keywords_field(): void {
		printf(
			'<textarea id="tagduck_keywords" name="%1$s[keywords]" rows="4" cols="40" class="large-text">%2$s</textarea><p class="description">%3$s</p>',
			esc_attr( Options::SETTINGS ),
			esc_textarea( implode( "\n", Settings::get()['keywords'] ) ),
			esc_html(
				sprintf(
					/* translators: 1: maximum number of keywords, 2: maximum characters per keyword. */
					__( 'Keywords TagDuck should work into every description. One per line or separated by commas. Up to %1$d keywords, %2$d characters each.', 'tagduck' ),
					Settings::MAX_KEYWORDS,
					Settings::MAX_KEYWORD_CHARS
				)
			)
		);
	}

	/**
	 * Renders the language dropdown.
	 *
	 * @return void
	 */
	public function render_language_field(): void {
		$current = Settings::get()['language'];

		printf( '<select id="tagduck_language" name="%s[language]">', esc_attr( Options::SETTINGS ) );
		foreach ( Languages::choices( $current ) as $code => $label ) {
			printf(
				'<option value="%1$s" %2$s>%3$s</option>',
				esc_attr( (string) $code ),
				selected( $current, (string) $code, false ),
				esc_html( $label )
			);
		}
		echo '</select>';
		if ( ! Languages::has_list() ) {
			printf( '<p class="description">%s</p>', esc_html__( 'Use "Test connection" above to load all languages TagDuck supports.', 'tagduck' ) );
		}
	}

	/**
	 * Renders the WooCommerce toggle: product name, category and variant are sent as context for product images.
	 * Only while WooCommerce is active; on a plan without per-image context the choice is kept but explained.
	 *
	 * @return void
	 */
	public function render_woo_context_field(): void {
		$name = Options::SETTINGS . '[woo_context]';
		// Never an API call while the page renders: a warm cache gives the final state, a cold one the neutral
		// (enabled) state that settings.js refines after asking TagDuck in the background.
		$cached = $this->tester->cached();
		$known  = Features::per_image_context_known( $cached );
		$cold   = null === $cached;
		$locked = false === $known;
		if ( ! $locked ) {
			// A locked switch is not submitted at all, which keeps the stored choice (sanitize ignores a missing field).
			?>
			<input type="hidden" id="tagduck-woo-hidden" name="<?php echo esc_attr( $name ); ?>" value="0" />
			<?php
		}
		?>
		<label><input type="checkbox" id="tagduck-woo-context" name="<?php echo esc_attr( $name ); ?>" value="1" <?php echo checked( Settings::woo_context(), true, false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core returns a fixed attribute. ?> <?php echo disabled( $locked, true, false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core returns a fixed attribute. ?> <?php echo $cold ? 'data-tagduck-check-plan="1"' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed attribute. ?> /> <?php esc_html_e( 'Use product details as context (WooCommerce)', 'tagduck' ); ?></label>
		<span id="tagduck-woo-status" class="description" role="status" aria-live="polite"></span>
		<p class="description">
			<?php esc_html_e( 'For product images TagDuck also receives the product name, its category and, for variation images, the variant (for example "Color Red"). Never the description, price or SKU. It is added to the context of the batch.', 'tagduck' ); ?>
		</p>
		<div id="tagduck-woo-warning">
		<?php if ( $locked ) : ?>
			<div class="notice notice-warning inline td-woo-warning"><p>
				<?php echo esc_html( self::woo_plan_warning() ); ?>
				<a href="<?php echo esc_url( Links::account() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Upgrade', 'tagduck' ); ?></a>
			</p></div>
		<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * The warning shown (server side and by settings.js) on a plan without per-image context.
	 *
	 * @return string
	 */
	public static function woo_plan_warning(): string {
		return __( 'Product details (name, category, variant) are not used on your plan — available on Pro and Agency.', 'tagduck' );
	}

	/**
	 * Intro text of the Default location section.
	 *
	 * @return void
	 */
	public function render_location_intro(): void {
		printf( '<p class="description">%s</p>', esc_html__( 'Used as the starting point for new imports. Each person\'s last used location takes priority for them.', 'tagduck' ) );
	}

	/**
	 * Renders the default-location field: plain inputs (they work without JavaScript) that the settings-location
	 * bundle replaces with the map + pin. The map is offered only when an API key is connected, so no tile
	 * request is made before that.
	 *
	 * @return void
	 */
	public function render_location_field(): void {
		$location = Settings::default_location();
		$name     = Options::SETTINGS . '[default_location]';
		$config   = array(
			'fieldName' => $name,
			'location'  => $location,
			'showMap'   => KeyStore::STATUS_OK === $this->keys->status(),
		);
		?>
		<div id="tagduck-default-location" data-config="<?php echo esc_attr( (string) wp_json_encode( $config ) ); ?>">
			<fieldset>
			<legend class="screen-reader-text"><?php esc_html_e( 'Default location', 'tagduck' ); ?></legend>
			<p>
				<label for="tagduck_location_lat"><?php esc_html_e( 'Latitude', 'tagduck' ); ?></label>
				<input type="text" id="tagduck_location_lat" class="small-text" name="<?php echo esc_attr( $name ); ?>[lat]" value="<?php echo esc_attr( null === $location['lat'] ? '' : (string) $location['lat'] ); ?>" />
				<label for="tagduck_location_lng"><?php esc_html_e( 'Longitude', 'tagduck' ); ?></label>
				<input type="text" id="tagduck_location_lng" class="small-text" name="<?php echo esc_attr( $name ); ?>[lng]" value="<?php echo esc_attr( null === $location['lng'] ? '' : (string) $location['lng'] ); ?>" />
			</p>
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>[skip]" value="0" />
			<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[skip]" value="1" <?php echo checked( $location['skip'], true, false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core returns a fixed attribute. ?> /> <?php esc_html_e( "Don't set or override location", 'tagduck' ); ?></label><br />
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>[keepOwn]" value="0" />
			<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[keepOwn]" value="1" <?php echo checked( $location['keepOwn'], true, false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core returns a fixed attribute. ?> /> <?php esc_html_e( 'Keep original location where one exists', 'tagduck' ); ?></label>
			</fieldset>
			<p class="description"><?php esc_html_e( 'After a person\'s first import, their last used location applies; a change to this default only takes effect for them through "Reset to site default" on the Upload tab.', 'tagduck' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Intro text of the Default file name section.
	 *
	 * @return void
	 */
	public function render_filename_intro(): void {
		printf( '<p class="description">%s</p>', esc_html__( 'The file name new imports start with. After a person\'s first import, their last used file name applies; a change to this default only takes effect for them through "Reset to site default" on the Upload tab.', 'tagduck' ) );
	}

	/**
	 * Renders the mount point of the default file-name builder (the settings-location bundle fills it). Without
	 * JavaScript there are no fields, so a save leaves the stored default unchanged.
	 *
	 * @return void
	 */
	public function render_filename_field(): void {
		$filename = Settings::default_filename();
		$name     = Options::SETTINGS . '[default_filename]';
		$config   = array(
			'fieldName' => $name,
			'filename'  => $filename,
		);
		?>
		<div id="tagduck-default-filename" data-config="<?php echo esc_attr( (string) wp_json_encode( $config ) ); ?>">
			<p class="description"><?php esc_html_e( 'JavaScript is needed to edit the default file name. The saved one stays as it is.', 'tagduck' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Intro text of the Access section.
	 *
	 * @return void
	 */
	public function render_access_intro(): void {
		printf( '<p class="description">%s</p>', esc_html__( 'These people can describe images with TagDuck, which uses your TagDuck quota, and accept suggestions.', 'tagduck' ) );
	}

	/**
	 * Renders the role checkboxes (only roles that have upload_files).
	 *
	 * @return void
	 */
	public function render_access_roles_field(): void {
		$allowed = Settings::access()['roles'];
		$name    = Options::SETTINGS . '[access_roles][]';

		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Roles allowed to use TagDuck', 'tagduck' ) . '</legend>';
		// Present even when every box is cleared, so "none" is saved instead of "unchanged".
		printf( '<input type="hidden" name="%s" value="" />', esc_attr( $name ) );
		foreach ( wp_roles()->roles as $slug => $role ) {
			if ( empty( $role['capabilities']['upload_files'] ) ) {
				continue;
			}
			$slug  = (string) $slug;
			$label = translate_user_role( (string) $role['name'] );
			if ( 'administrator' === $slug ) {
				printf(
					'<label><input type="checkbox" checked="checked" disabled="disabled" /> %1$s <span class="description">(%2$s)</span></label><br />',
					esc_html( $label ),
					esc_html__( 'always allowed', 'tagduck' )
				);
				continue;
			}
			printf(
				'<label><input type="checkbox" name="%1$s" value="%2$s" %3$s /> %4$s</label><br />',
				esc_attr( $name ),
				esc_attr( $slug ),
				checked( in_array( $slug, $allowed, true ), true, false ),
				esc_html( $label )
			);
		}
		echo '</fieldset>';
	}

	/**
	 * Renders the "also allow these users" picker. Chosen users are rendered by
	 * ID; the search runs against the REST route (no user list in the page).
	 *
	 * @return void
	 */
	public function render_access_users_field(): void {
		$ids    = Settings::access()['users'];
		$chosen = array() === $ids ? array() : get_users(
			array(
				'include' => $ids,
				'fields'  => array( 'ID', 'display_name', 'user_login' ),
				'blog_id' => get_current_blog_id(),
				'orderby' => 'display_name',
			)
		);
		$name   = Options::SETTINGS . '[access_users][]';
		?>
		<div class="tagduck-access" id="tagduck-access">
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="" />
			<ul id="tagduck-access-chosen" class="tagduck-access-chosen">
				<?php foreach ( $chosen as $user ) : ?>
					<?php $label = sprintf( '%1$s (%2$s)', (string) $user->display_name, (string) $user->user_login ); ?>
					<li data-id="<?php echo esc_attr( (string) (int) $user->ID ); ?>">
						<span><?php echo esc_html( $label ); ?></span>
						<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) (int) $user->ID ); ?>" />
						<button type="button" class="button-link tagduck-access-remove" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: user name. */ __( 'Remove %s', 'tagduck' ), $label ) ); ?>"><span aria-hidden="true">&times;</span></button>
					</li>
				<?php endforeach; ?>
			</ul>
			<input type="search" id="tagduck-access-search" class="regular-text" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="tagduck-access-results" autocomplete="off" />
			<ul id="tagduck-access-results" class="tagduck-access-results" role="listbox" aria-label="<?php esc_attr_e( 'Matching users', 'tagduck' ); ?>" hidden></ul>
			<p class="description"><?php esc_html_e( 'Type at least 2 letters of a name or username. Only people who can upload files are listed.', 'tagduck' ); ?></p>
			<p id="tagduck-access-status" class="screen-reader-text" aria-live="polite"></p>
		</div>
		<?php
	}

	/**
	 * Renders what accepting (and adding a photo) writes: alt text and description always, image keywords and the
	 * caption by choice.
	 *
	 * @return void
	 */
	public function render_writing_field(): void {
		$name = esc_attr( Options::SETTINGS );
		?>
		<fieldset>
			<legend class="screen-reader-text"><?php esc_html_e( 'When accepting', 'tagduck' ); ?></legend>
			<p><label><input type="checkbox" checked="checked" disabled="disabled" /> <?php esc_html_e( 'Alt text', 'tagduck' ); ?></label></p>
			<p><label><input type="checkbox" checked="checked" disabled="disabled" /> <?php esc_html_e( 'Description', 'tagduck' ); ?></label></p>
			<p>
				<label>
					<input type="checkbox" name="<?php echo $name; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?>[write_keywords]" value="1" <?php checked( Settings::write_keywords() ); ?> />
					<?php esc_html_e( 'Write image keywords', 'tagduck' ); ?>
				</label>
			</p>
			<p>
				<label>
					<input type="checkbox" name="<?php echo $name; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?>[write_caption]" value="1" <?php checked( Settings::write_caption() ); ?> />
					<?php esc_html_e( 'Caption', 'tagduck' ); ?>
				</label>
			</p>
			<p class="description"><?php esc_html_e( 'Alt text and description are always written. "Image keywords" is a taxonomy on images: the terms show in Media → Library and can be used by themes and search plugins. The caption is off by default.', 'tagduck' ); ?></p>
		</fieldset>
		<?php
	}

	/**
	 * Handles "save / replace key".
	 *
	 * @return void
	 */
	public function handle_save_key(): void {
		$this->guard( 'tagduck_save_key' );

		$key = isset( $_POST['tagduck_api_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['tagduck_api_key'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in guard().

		$this->redirect( $this->save_key( $key ) );
	}

	/**
	 * Saves (or replaces) the key. Jobs in flight that belong to a different old key are closed locally.
	 *
	 * @param string $key Plain key as typed.
	 * @return string Message code: key_empty, key_invalid or key_saved.
	 */
	public function save_key( string $key ): string {
		if ( '' === $key ) {
			return 'key_empty';
		}
		$old = $this->keys->get();
		if ( ! $this->keys->save( $key ) ) {
			return 'key_invalid';
		}

		$queue = $this->queue ?? new Manager();
		if ( null !== $old && $old !== $key ) {
			// Jobs of the old key can never be collected with the new one.
			$queue->close_jobs_for_key_change();
			$this->note_open_imports();
		}

		$this->tester->clear_cache();
		delete_transient( Options::CLIENT_STATUS_FAIL );
		delete_option( Options::KEY_REJECTED );
		// Background work that stopped at a closed gate starts again with the new key.
		$queue->kick_all();

		return 'key_saved';
	}

	/**
	 * Handles "Disconnect". Keeps settings and the blocked flag (it concerns the
	 * plugin version, not the key).
	 *
	 * @return void
	 */
	public function handle_disconnect(): void {
		$this->guard( 'tagduck_disconnect' );

		$this->disconnect();
		$this->redirect( 'disconnected' );
	}

	/**
	 * Removes the key; jobs in flight can no longer be collected, so they are closed locally.
	 *
	 * @return void
	 */
	public function disconnect(): void {
		( $this->queue ?? new Manager() )->close_jobs_for_key_change();
		$this->note_open_imports();
		$this->keys->delete();
		$this->tester->clear_cache();
		delete_option( Options::KEY_REJECTED );
	}

	/**
	 * Remembers, for a one-time admin notice, that imports of the old key are left behind: imports still open at
	 * TagDuck, or finished ones with processed photos not added yet. They belong to the previous account, so their
	 * results can no longer be fetched with another key. Never blocks the key change.
	 *
	 * @return void
	 */
	private function note_open_imports(): void {
		$summary = ( $this->imports ?? new ImportRepository() )->pending_summary();
		if ( $summary['imports'] > 0 ) {
			update_option( Options::KEY_CHANGE_IMPORTS, $summary, false );
		}
	}

	/**
	 * Capability + nonce check for admin-post actions.
	 *
	 * @param string $action Nonce action.
	 * @return void
	 */
	private function guard( string $action ): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'tagduck' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * Redirects back to the screen with a message code, then exits.
	 *
	 * @param string $code Message code.
	 * @return never
	 */
	private function redirect( string $code ): never {
		wp_safe_redirect( add_query_arg( 'tagduck_msg', $code, self::url() ) );
		exit;
	}

	/**
	 * Flash messages shown after key actions.
	 *
	 * @return array<string,array{0:string,1:string}> code => [ notice type, text ].
	 */
	private function messages(): array {
		return array(
			'key_saved'    => array( 'success', __( 'API key saved. Use "Test connection" to check it.', 'tagduck' ) ),
			'key_empty'    => array( 'error', __( 'Please paste your API key.', 'tagduck' ) ),
			'key_invalid'  => array( 'error', __( 'That does not look like a TagDuck API key. Keys start with "td_live_".', 'tagduck' ) ),
			'disconnected' => array( 'success', __( 'Disconnected. Your API key was removed from this site.', 'tagduck' ) ),
		);
	}

	/**
	 * Renders the screen.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		$status   = $this->keys->status();
		$messages = $this->messages();
		$code     = isset( $_GET['tagduck_msg'] ) ? sanitize_key( wp_unslash( $_GET['tagduck_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Whitelisted display-only flag.
		?>
		<div class="wrap tagduck-wrap">
			<h1><?php esc_html_e( 'TagDuck Settings', 'tagduck' ); ?></h1>
			<?php
			settings_errors();
			if ( isset( $messages[ $code ] ) ) {
				printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $messages[ $code ][0] ), esc_html( $messages[ $code ][1] ) );
			}
			?>

			<h2><?php esc_html_e( 'Connection', 'tagduck' ); ?></h2>
			<p>
				<?php esc_html_e( 'This site\'s address:', 'tagduck' ); ?>
				<code><?php echo esc_html( Site::url() ); ?></code><br />
				<span class="description"><?php esc_html_e( 'Create your TagDuck API key for exactly this address.', 'tagduck' ); ?></span>
				<a href="<?php echo esc_url( Links::api_keys() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get an API key', 'tagduck' ); ?></a>
			</p>

			<?php if ( KeyStore::STATUS_OK === $status ) : ?>
				<p>
					<strong><?php esc_html_e( 'API key:', 'tagduck' ); ?></strong>
					<code><?php echo esc_html( $this->keys->masked() ); ?></code>
				</p>
				<p class="tagduck-actions">
					<button type="button" class="button button-primary" id="tagduck-test-connection"><?php esc_html_e( 'Test connection', 'tagduck' ); ?></button>
				</p>
				<div id="tagduck-test-result" class="tagduck-test-result" aria-live="polite"></div>

				<details class="tagduck-replace">
					<summary><?php esc_html_e( 'Replace key', 'tagduck' ); ?></summary>
					<?php $this->render_key_form( __( 'Replace key', 'tagduck' ) ); ?>
				</details>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="tagduck-disconnect">
					<input type="hidden" name="action" value="tagduck_disconnect" />
					<?php wp_nonce_field( 'tagduck_disconnect' ); ?>
					<?php submit_button( __( 'Disconnect', 'tagduck' ), 'delete', 'submit', false ); ?>
				</form>
			<?php else : ?>
				<?php $this->render_key_form( __( 'Save key', 'tagduck' ) ); ?>
			<?php endif; ?>

			<form method="post" action="options.php">
				<?php
				settings_fields( Settings::GROUP );
				// Last duplicate field wins: options.php must not redirect back to a URL carrying a stale flash message.
				printf( '<input type="hidden" name="_wp_http_referer" value="%s" />', esc_url( self::url() ) );
				?>
				<h2><?php esc_html_e( 'Generation defaults', 'tagduck' ); ?></h2>
				<?php do_settings_sections( 'tagduck-generation' ); ?>

				<h2><?php esc_html_e( 'Writing to WordPress', 'tagduck' ); ?></h2>
				<?php
				do_settings_sections( 'tagduck-writing' );
				?>

				<h2><?php esc_html_e( 'Default location', 'tagduck' ); ?></h2>
				<?php do_settings_sections( 'tagduck-location' ); ?>

				<h2><?php esc_html_e( 'Default file name', 'tagduck' ); ?></h2>
				<?php do_settings_sections( 'tagduck-filename' ); ?>

				<h2><?php esc_html_e( 'Access', 'tagduck' ); ?></h2>
				<?php
				do_settings_sections( 'tagduck-access' );
				submit_button();
				?>
			</form>

			<h2><?php esc_html_e( 'About', 'tagduck' ); ?></h2>
			<?php $this->render_about(); ?>
		</div>
		<?php
	}

	/**
	 * Renders the key form (never prefilled).
	 *
	 * @param string $button Submit button label.
	 * @return void
	 */
	private function render_key_form( string $button ): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="tagduck-key-form" autocomplete="off">
			<input type="hidden" name="action" value="tagduck_save_key" />
			<?php wp_nonce_field( 'tagduck_save_key' ); ?>
			<p>
				<label for="tagduck_api_key"><?php esc_html_e( 'API key', 'tagduck' ); ?></label><br />
				<input type="password" id="tagduck_api_key" name="tagduck_api_key" class="regular-text" value="" placeholder="td_live_…" autocomplete="new-password" spellcheck="false" />
			</p>
			<?php submit_button( $button, 'primary', 'submit', false ); ?>
		</form>
		<?php
	}

	/**
	 * Renders the About / status table.
	 *
	 * @return void
	 */
	private function render_about(): void {
		$cached = ClientStatus::cached();
		$labels = array(
			ClientStatus::STATUS_OK          => __( 'Up to date', 'tagduck' ),
			ClientStatus::STATUS_RECOMMENDED => __( 'Update recommended', 'tagduck' ),
			ClientStatus::STATUS_REQUIRED    => __( 'Update required', 'tagduck' ),
		);
		$text   = ( null !== $cached && isset( $labels[ $cached['status'] ] ) )
			? $labels[ $cached['status'] ]
			: __( 'Not checked yet', 'tagduck' );
		?>
		<table class="widefat striped tagduck-about">
			<tbody>
				<tr>
					<th scope="row"><?php esc_html_e( 'Plugin version', 'tagduck' ); ?></th>
					<td><?php echo esc_html( TAGDUCK_VERSION ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Version check', 'tagduck' ); ?></th>
					<td><?php echo esc_html( $text ); ?></td>
				</tr>
			</tbody>
		</table>
		<?php
	}
}
