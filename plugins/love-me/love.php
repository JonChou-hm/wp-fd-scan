<?php
/**
 * Love me
 *
 * @package Love_me
 *
 * @wordpress-plugin
 * Plugin Name:       Love me
 * Plugin URI:        https://wordpress.org/plugins/love-me/
 * Description:       Display a very simple and customisable like button for your posts or any custom post type.
 * Version:           1.2.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Agence Whodunit
 * Author URI:        https://www.whodunit.fr/
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       love-me
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'LOVE_ME_VERSION', '1.2.0' );
define( 'LOVE_ME_FILE', __FILE__ );

if ( ! class_exists( 'Love_me' ) ) :

	/**
	 * Main plugin class.
	 *
	 * Public method names, hook names, option keys, meta keys, HTML markup and
	 * the AJAX contract are kept identical to 1.x for backward compatibility.
	 */
	class Love_me {

		/**
		 * Option name holding plugin settings.
		 */
		const OPTION = 'love_me_options';

		/**
		 * Post meta: like counter (kept in postmeta so themes can order by it).
		 */
		const META_LIKES = 'love_me_like';

		/**
		 * Post meta: hide the button for this post (0/1).
		 */
		const META_HIDE = 'love_me_hide';

		/**
		 * Legacy post meta holding the raw IP list (1.x). Read for migration only.
		 */
		const META_IPS = 'love_me_ips';

		/**
		 * Option prefix holding the hashed client list per post (not autoloaded).
		 */
		const OPTION_CLIENTS_PREFIX = 'love_me_ips_';

		/**
		 * Nonce action for the front-end AJAX toggle.
		 */
		const NONCE_AJAX = 'love-me';

		/**
		 * Nonce action for the edit-screen metabox.
		 */
		const NONCE_META = 'love_me_nonce';

		/**
		 * Singleton instance.
		 *
		 * @var Love_me|null
		 */
		protected static $instance = null;

		/**
		 * Whether front-end assets have already been enqueued for this request.
		 *
		 * @var bool
		 */
		private $assets_enqueued = false;

		/**
		 * Register hooks.
		 */
		public function __construct() {
			add_action( 'init', array( $this, 'load_textdomain' ) );
			add_action( 'init', array( $this, 'register_meta' ), 20 );

			add_action( 'wp_enqueue_scripts', array( $this, 'wp_enqueue_scripts_love_me' ) );
			add_action( 'wp_enqueue_scripts', array( $this, 'love_me_scripts' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'love_me_css' ), 11, 1 );

			add_action( 'add_meta_boxes', array( $this, 'love_me_boxes' ) );
			add_action( 'save_post', array( $this, 'save_love_me' ) );
			add_action( 'delete_post', array( $this, 'delete_post_data' ) );

			add_action( 'wp_ajax_love_me', array( $this, 'ajax' ) );
			add_action( 'wp_ajax_nopriv_love_me', array( $this, 'ajax' ) );
			add_action( 'wp_ajax_love_me_nonce', array( $this, 'ajax_nonce' ) );
			add_action( 'wp_ajax_nopriv_love_me_nonce', array( $this, 'ajax_nonce' ) );

			add_shortcode( 'love_me', array( $this, 'shortcode_love_me' ) );
			add_filter( 'the_content', array( $this, 'love_me_filter_the_content' ) );
			add_filter( 'is_protected_meta', array( $this, 'protect_meta' ), 10, 2 );

			if ( is_admin() ) {
				add_action( 'admin_menu', array( $this, 'love_me_add_admin_menu' ) );
				add_action( 'admin_init', array( $this, 'love_me_settings_init' ) );
				add_action( 'admin_init', array( $this, 'add_privacy_policy_content' ) );
				add_filter( 'plugin_action_links_' . plugin_basename( LOVE_ME_FILE ), array( $this, 'plugin_action_links' ) );
			}
		}

		/**
		 * Load translations. Hooked on `init` (required since WP 6.7).
		 */
		public function load_textdomain() {
			load_plugin_textdomain(
				'love-me',
				false,
				dirname( plugin_basename( LOVE_ME_FILE ) ) . '/languages/'
			);
		}

		/**
		 * Expose counter and hide flag to the REST API / block editor.
		 */
		public function register_meta() {
			foreach ( $this->get_all_cpt() as $post_type ) {
				register_post_meta(
					$post_type,
					self::META_LIKES,
					array(
						'type'              => 'integer',
						'single'            => true,
						'default'           => 0,
						'show_in_rest'      => true,
						'sanitize_callback' => 'absint',
						'auth_callback'     => array( $this, 'can_edit_meta' ),
					)
				);
				register_post_meta(
					$post_type,
					self::META_HIDE,
					array(
						'type'              => 'boolean',
						'single'            => true,
						'default'           => false,
						'show_in_rest'      => true,
						'sanitize_callback' => array( $this, 'sanitize_hide_meta' ),
						'auth_callback'     => array( $this, 'can_edit_meta' ),
					)
				);
			}
		}

		/**
		 * Store the hide flag as 0/1 (same format as 1.x) whatever the input.
		 *
		 * @param mixed $value Raw value.
		 * @return int
		 */
		public function sanitize_hide_meta( $value ) {
			return rest_sanitize_boolean( $value ) ? 1 : 0;
		}

		/**
		 * Meta auth callback: only users who can edit the post may write the meta.
		 *
		 * @param bool   $allowed  Unused.
		 * @param string $meta_key Unused.
		 * @param int    $post_id  Post ID.
		 * @return bool
		 */
		public function can_edit_meta( $allowed, $meta_key, $post_id ) {
			return current_user_can( 'edit_post', $post_id );
		}

		/**
		 * Hide the legacy IP meta from the Custom Fields UI.
		 *
		 * @param bool   $is_protected Whether the key is protected.
		 * @param string $meta_key  Meta key.
		 * @return bool
		 */
		public function protect_meta( $is_protected, $meta_key ) {
			return ( self::META_IPS === $meta_key ) ? true : $is_protected;
		}

		/**
		 * Register front-end styles. Enqueued only when a button is rendered.
		 */
		public function wp_enqueue_scripts_love_me() {
			wp_register_style( 'love-me.css', plugin_dir_url( LOVE_ME_FILE ) . 'love-me.css', array(), LOVE_ME_VERSION );

			if ( $this->should_enqueue_assets() ) {
				$this->enqueue_assets();
			}
		}

		/**
		 * Register the front-end script (vanilla JS, deferred, footer).
		 */
		public function love_me_scripts() {
			wp_register_script(
				'love',
				plugin_dir_url( LOVE_ME_FILE ) . 'love.js',
				array(),
				LOVE_ME_VERSION,
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);

			wp_localize_script(
				'love',
				'love_me',
				array(
					'url'   => admin_url( 'admin-ajax.php' ),
					'nonce' => wp_create_nonce( self::NONCE_AJAX ),
				)
			);
		}

		/**
		 * Whether assets should be enqueued early on `wp_enqueue_scripts`.
		 *
		 * Early enqueue lets themes dequeue on the same hook. Any other context
		 * (archives, `do_shortcode()` in templates) enqueues from the shortcode.
		 *
		 * @return bool
		 */
		private function should_enqueue_assets() {
			$enqueue = false;

			if ( is_singular() && ! is_feed() ) {
				$post = get_queried_object();

				if ( $post instanceof WP_Post && in_array( $post->post_type, $this->get_all_cpt(), true ) ) {
					$enqueue = $this->is_auto_display_enabled() || has_shortcode( $post->post_content, 'love_me' );
				}
			}

			/**
			 * Filter whether Love me front-end assets are enqueued on `wp_enqueue_scripts`.
			 *
			 * @param bool $enqueue Whether to enqueue.
			 */
			return (bool) apply_filters( 'love_me_enqueue_assets', $enqueue );
		}

		/**
		 * Enqueue front-end assets once per request.
		 */
		private function enqueue_assets() {
			if ( $this->assets_enqueued || is_admin() ) {
				return;
			}
			$this->assets_enqueued = true;

			$options = get_option( self::OPTION );

			if ( empty( $options['show_love_active_dashicons'] ) ) {
				wp_enqueue_style( 'dashicons' );
			}
			if ( empty( $options['show_love_active_css'] ) ) {
				wp_enqueue_style( 'love-me.css' );
			}
			wp_enqueue_script( 'love' );
		}

		/**
		 * Admin assets on the settings page and post edit screens.
		 *
		 * @param string $hook Current admin page hook suffix.
		 */
		public function love_me_css( $hook ) {
			if ( ! in_array( $hook, array( 'settings_page_love_me_options', 'post.php', 'post-new.php' ), true ) ) {
				return;
			}

			$plugins_url = plugin_dir_url( LOVE_ME_FILE );

			wp_enqueue_style( 'love-me.css', $plugins_url . 'love-me.css', array(), LOVE_ME_VERSION );
			wp_enqueue_script( 'love-admin', $plugins_url . 'love-admin.js', array(), LOVE_ME_VERSION, true );
		}

		/*
		 * ---------------------------------------------------------------------
		 * Settings
		 * ---------------------------------------------------------------------
		 */

		/**
		 * Register the settings, section and fields.
		 */
		public function love_me_settings_init() {
			register_setting(
				'love_me_group',
				self::OPTION,
				array(
					'type'              => 'array',
					'sanitize_callback' => array( $this, 'sanitize_options' ),
					'default'           => array(),
				)
			);

			add_settings_section(
				'love_me_options_page_section',
				__( 'Plugin settings', 'love-me' ),
				array( $this, 'love_me_options_page_settings_section_callback' ),
				'love_me_settings'
			);

			add_settings_field(
				'love_me_options_active_css',
				__( 'Disable plugin’s CSS', 'love-me' ),
				array( $this, 'love_me_options_field_active_css_render' ),
				'love_me_settings',
				'love_me_options_page_section'
			);

			add_settings_field(
				'love_me_options_active_dashicons',
				__( 'Disable plugin’s default dashicon', 'love-me' ),
				array( $this, 'love_me_options_field_active_dashicons_render' ),
				'love_me_settings',
				'love_me_options_page_section'
			);

			add_settings_field(
				'love_me_options_field_show',
				__( 'Button location', 'love-me' ),
				array( $this, 'love_me_options_field_show_render' ),
				'love_me_settings',
				'love_me_options_page_section'
			);

			add_settings_field(
				'love_me_options_field_show_on',
				__( 'Display like button on the following post types', 'love-me' ),
				array( $this, 'love_me_options_field_show_on_render' ),
				'love_me_settings',
				'love_me_options_page_section'
			);
		}

		/**
		 * Sanitize settings: whitelist known keys, store the legacy "true" string.
		 *
		 * @param mixed $input Raw submitted options.
		 * @return array
		 */
		public function sanitize_options( $input ) {
			$output = array();

			if ( ! is_array( $input ) ) {
				return $output;
			}

			$flags = array( 'show_love_active_css', 'show_love_active_dashicons', 'show_love_me_before', 'show_love_me_after' );
			foreach ( $flags as $flag ) {
				if ( ! empty( $input[ $flag ] ) ) {
					$output[ $flag ] = 'true';
				}
			}

			foreach ( get_post_types( array( 'public' => true ) ) as $slug ) {
				if ( ! empty( $input[ 'cpt_' . $slug ] ) ) {
					$output[ 'cpt_' . $slug ] = 'true';
				}
			}

			return $output;
		}

		/**
		 * Settings section intro.
		 */
		public function love_me_options_page_settings_section_callback() {
			echo '<p>' . esc_html__( 'This plugin displays a very simple and customisable like button for your posts or any custom post type.', 'love-me' ) . '</p>';
			echo '<p>' . esc_html__( 'One shortcode available:', 'love-me' ) . '</p>';
			echo '<ul><li>– ';
			printf(
				/* translators: %s is a shortcode used by the plugin */
				esc_html__( '%s which displays the like button and the number of likes received', 'love-me' ),
				'<code>[love_me]</code>'
			);
			echo '</li></ul>';
		}

		/**
		 * Output a single checkbox bound to an option key.
		 *
		 * @param string $key   Option key.
		 * @param string $label Label text (already translated).
		 */
		private function render_checkbox( $key, $label ) {
			$options = get_option( self::OPTION );
			printf(
				'<label for="%1$s"><input id="%1$s" type="checkbox" name="%2$s[%1$s]" value="true" %3$s /> %4$s</label>',
				esc_attr( $key ),
				esc_attr( self::OPTION ),
				checked( ! empty( $options[ $key ] ), true, false ),
				esc_html( $label )
			);
		}

		/**
		 * Field: disable CSS.
		 */
		public function love_me_options_field_active_css_render() {
			$this->render_checkbox( 'show_love_active_css', __( 'Check this to disable our CSS and use your own custom CSS rules.', 'love-me' ) );
		}

		/**
		 * Field: disable dashicons.
		 */
		public function love_me_options_field_active_dashicons_render() {
			$this->render_checkbox( 'show_love_active_dashicons', __( 'Check this to disable our heart dashicon and use your own custom button appearance.', 'love-me' ) );
		}

		/**
		 * Field: button location.
		 */
		public function love_me_options_field_show_render() {
			$this->render_checkbox( 'show_love_me_before', __( 'Before the content', 'love-me' ) );
			echo '<br>';
			$this->render_checkbox( 'show_love_me_after', __( 'After the content', 'love-me' ) );
			echo '<br>';

			if ( ! $this->is_auto_display_enabled() ) {
				echo '<p class="alert alert-warning"><span class="dashicons dashicons-warning"></span> ' . esc_html__( 'If nothing is checked, it will add the shortcode in the PHP code', 'love-me' ) . '</p>';
			}
		}

		/**
		 * Field: post types.
		 */
		public function love_me_options_field_show_on_render() {
			$post_types = get_post_types( array( 'public' => true ), 'objects' );

			foreach ( $post_types as $slug => $post_type ) {
				$this->render_checkbox( 'cpt_' . $slug, $post_type->labels->name . ' (' . $slug . ')' );
				echo '<br>';
			}
		}

		/**
		 * Settings page markup.
		 */
		public function love_me_options_page() {
			echo '<div class="wrap love-me-options"><h1>' . esc_html__( 'Love me Settings', 'love-me' ) . '</h1><form method="post" action="options.php">';
			settings_fields( 'love_me_group' );
			do_settings_sections( 'love_me_settings' );
			submit_button();
			echo '</form></div>';
		}

		/**
		 * Register the settings page under Settings.
		 */
		public function love_me_add_admin_menu() {
			add_options_page(
				__( 'Configuration Love me', 'love-me' ),
				__( 'Love me', 'love-me' ),
				'manage_options',
				'love_me_options',
				array( $this, 'love_me_options_page' )
			);
		}

		/**
		 * URL of the plugin settings page.
		 *
		 * @return string
		 */
		public function get_settings_url() {
			return admin_url( 'options-general.php?page=love_me_options' );
		}

		/**
		 * Add a "Settings" link on the Plugins screen row.
		 *
		 * @param string[] $links Existing action links.
		 * @return string[]
		 */
		public function plugin_action_links( $links ) {
			if ( current_user_can( 'manage_options' ) ) {
				array_unshift(
					$links,
					'<a href="' . esc_url( $this->get_settings_url() ) . '">' . esc_html__( 'Settings', 'love-me' ) . '</a>'
				);
			}
			return $links;
		}

		/**
		 * Suggested privacy policy text.
		 */
		public function add_privacy_policy_content() {
			if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
				return;
			}

			wp_add_privacy_policy_content(
				__( 'Love me', 'love-me' ),
				wp_kses_post( wpautop( __( 'When a visitor clicks the like button, a salted hash of their IP address is stored alongside the post so that the same visitor cannot like the same content twice. The IP address itself is not stored and the hash cannot be reversed. Sites upgraded from version 1.x may still hold raw IP addresses collected by earlier versions; they are replaced by hashes the next time the post receives a like.', 'love-me' ) ) )
			);
		}

		/*
		 * ---------------------------------------------------------------------
		 * Metabox
		 * ---------------------------------------------------------------------
		 */

		/**
		 * Register the metabox on enabled post types.
		 */
		public function love_me_boxes() {
			$post_types = $this->get_all_cpt();

			if ( ! empty( $post_types ) ) {
				add_meta_box(
					'meta-box-love-me',
					'<span class="dashicons dashicons-heart love-me-metabox-icon" aria-hidden="true"></span> ' . __( 'Love me', 'love-me' ),
					array( $this, 'love_me_metabox' ),
					array_values( $post_types ),
					'side'
				);
			}
		}

		/**
		 * Metabox content. Read-only: no database writes on render.
		 *
		 * @param WP_Post $post Current post.
		 */
		public function love_me_metabox( $post ) {
			$love = $this->get_likes( $post->ID );
			$hide = $this->is_hidden( $post->ID );

			wp_nonce_field( self::NONCE_META, 'love_me_metabox_nonce' );
			?>
			<div class="love-me-metabox">
				<div class="love-me-metabox__count" role="status">
					<span class="dashicons dashicons-heart" aria-hidden="true"></span>
					<strong class="love-me-metabox__number" id="love-me-current-count"><?php echo esc_html( number_format_i18n( $love ) ); ?></strong>
					<span class="love-me-metabox__caption"><?php echo esc_html( _n( 'like', 'likes', $love, 'love-me' ) ); ?></span>
				</div>

				<div class="love-me-metabox__field">
					<label for="hide-like-button">
						<input id="hide-like-button" name="hide-like-button" type="checkbox" value="1" <?php checked( $hide ); ?> />
						<?php esc_html_e( 'Hide the like button on this post', 'love-me' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'The counter is kept, only the button is removed.', 'love-me' ); ?></p>
				</div>

				<div class="love-me-metabox__field">
					<label for="update-likes-yes">
						<input id="update-likes-yes" name="update-likes-yes" type="checkbox" value="1" aria-controls="love-me-update-wrapper" aria-expanded="false" />
						<?php esc_html_e( 'Edit the counter manually', 'love-me' ); ?>
					</label>

					<div id="love-me-update-wrapper" class="love-me-metabox__manual" hidden>
						<label class="screen-reader-text" for="update-likes"><?php esc_html_e( 'New total', 'love-me' ); ?></label>
						<input class="small-text" id="update-likes" name="update-likes" type="number" min="0" step="1" inputmode="numeric" value="<?php echo esc_attr( (string) $love ); ?>" />
						<button type="button" class="button-link love-me-metabox__reset"><?php esc_html_e( 'Reset to 0', 'love-me' ); ?></button>
						<p class="description"><?php esc_html_e( 'Saved when you update the post.', 'love-me' ); ?></p>
					</div>
				</div>

				<?php if ( current_user_can( 'manage_options' ) ) : ?>
					<p class="love-me-metabox__footer">
						<a href="<?php echo esc_url( $this->get_settings_url() ); ?>"><?php esc_html_e( 'Plugin settings', 'love-me' ); ?></a>
					</p>
				<?php endif; ?>
			</div>
			<?php
		}

		/**
		 * Save metabox values.
		 *
		 * Only runs when the metabox nonce was submitted, so programmatic
		 * `wp_update_post()` calls and REST saves never touch the meta.
		 *
		 * @param int $post_id Post ID.
		 */
		public function save_love_me( $post_id ) {
			if ( ! isset( $_POST['love_me_metabox_nonce'] ) ) {
				return;
			}
			if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['love_me_metabox_nonce'] ) ), self::NONCE_META ) ) {
				return;
			}
			if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
				return;
			}
			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				return;
			}
			if ( ! in_array( get_post_type( $post_id ), $this->get_all_cpt(), true ) ) {
				return;
			}

			update_post_meta( $post_id, self::META_HIDE, empty( $_POST['hide-like-button'] ) ? 0 : 1 );

			if ( ! empty( $_POST['update-likes-yes'] ) && isset( $_POST['update-likes'] ) ) {
				update_post_meta( $post_id, self::META_LIKES, absint( wp_unslash( $_POST['update-likes'] ) ) );
			}
		}

		/**
		 * Remove per-post client list when a post is deleted.
		 *
		 * @param int $post_id Post ID.
		 */
		public function delete_post_data( $post_id ) {
			delete_option( self::OPTION_CLIENTS_PREFIX . (int) $post_id );
		}

		/*
		 * ---------------------------------------------------------------------
		 * Front-end
		 * ---------------------------------------------------------------------
		 */

		/**
		 * Auto-insert the button before/after the content.
		 *
		 * @param string $content Post content.
		 * @return string
		 */
		public function love_me_filter_the_content( $content ) {
			$display = ! is_feed()
				&& ! doing_filter( 'get_the_excerpt' )
				&& in_array( get_post_type(), $this->get_all_cpt(), true );

			/**
			 * Filter whether the button is auto-inserted in the current content.
			 *
			 * @param bool   $display Whether to insert the button.
			 * @param string $content Post content.
			 */
			if ( ! apply_filters( 'love_me_auto_display', $display, $content ) ) {
				return $content;
			}

			$options = get_option( self::OPTION );

			if ( ! empty( $options['show_love_me_before'] ) ) {
				$content = do_shortcode( '[love_me]' ) . $content;
			}
			if ( ! empty( $options['show_love_me_after'] ) ) {
				$content = $content . do_shortcode( '[love_me]' );
			}

			return $content;
		}

		/**
		 * `[love_me]` shortcode. Accepts an optional `id` attribute.
		 *
		 * @param array|string $atts    Shortcode attributes.
		 * @param string|null  $content Unused.
		 * @return string
		 */
		public function shortcode_love_me( $atts = array(), $content = null ) {
			$atts    = shortcode_atts( array( 'id' => 0 ), $atts, 'love_me' );
			$post_id = $atts['id'] ? absint( $atts['id'] ) : get_the_ID();

			if ( ! $post_id || $this->is_hidden( $post_id ) ) {
				return '';
			}

			$love  = $this->get_likes( $post_id );
			$liked = $this->has_liked( $post_id );

			$this->enqueue_assets();

			$html = sprintf(
				'<div class="love%1$s"><input %2$s id="post_%3$d" type="checkbox" class="LoveCheck" data-post-id="%3$d"/>
                <label for="post_%3$d" class="dashicons dashicons-heart LoveLabel" aria-label="%4$s"></label><span class="LoveCount">%5$d</span></div><!--/love-->',
				$liked ? ' liked' : '',
				$liked ? 'checked' : '',
				$post_id,
				esc_attr__( 'Like this', 'love-me' ),
				$love
			);

			/**
			 * Filter the rendered like button.
			 *
			 * @param string $html    Button markup.
			 * @param int    $post_id Post ID.
			 * @param int    $love    Like count.
			 * @param bool   $liked   Whether the current visitor already liked the post.
			 */
			return apply_filters( 'love_me_button_html', $html, $post_id, $love, $liked );
		}

		/**
		 * AJAX: return a fresh nonce (used by the JS when a cached page holds an expired one).
		 */
		public function ajax_nonce() {
			nocache_headers();
			wp_send_json_success( array( 'nonce' => wp_create_nonce( self::NONCE_AJAX ) ) );
		}

		/**
		 * AJAX: toggle the like for the current visitor.
		 *
		 * Response shape `{likes: int}` is unchanged from 1.x; `liked` is added.
		 */
		public function ajax() {
			nocache_headers();

			if ( ! check_ajax_referer( self::NONCE_AJAX, 'nonce', false ) ) {
				wp_send_json_error( array( 'code' => 'invalid_nonce' ), 403 );
			}

			$raw     = isset( $_POST['post'] ) ? sanitize_text_field( wp_unslash( $_POST['post'] ) ) : '';
			$post_id = absint( str_replace( 'post_', '', $raw ) );
			$post    = $post_id ? get_post( $post_id ) : null;

			if ( ! $post instanceof WP_Post
				|| ! in_array( $post->post_type, $this->get_all_cpt(), true )
				|| ! ( is_post_publicly_viewable( $post ) || current_user_can( 'read_post', $post->ID ) )
				|| post_password_required( $post )
				|| $this->is_hidden( $post->ID )
			) {
				wp_send_json_error( array( 'code' => 'invalid_post' ), 404 );
			}

			$client_id = $this->get_client_id();
			if ( '' === $client_id ) {
				wp_send_json_error( array( 'code' => 'no_client' ), 400 );
			}

			$clients = $this->get_client_list( $post->ID );
			$love    = $this->get_likes( $post->ID );
			$liked   = $this->list_contains_client( $clients, $client_id );

			if ( $liked ) {
				$clients = array_values(
					array_diff( $clients, array( $client_id, $this->get_client_ip() ) )
				);
				$love    = max( 0, $love - 1 );
				$liked   = false;
			} else {
				$clients[] = $client_id;
				++$love;
				$liked = true;
			}

			update_post_meta( $post->ID, self::META_LIKES, $love );
			$this->save_client_list( $post->ID, $clients );

			/**
			 * Fires after a like has been toggled.
			 *
			 * @param int  $post_id Post ID.
			 * @param bool $liked   New state.
			 * @param int  $love    New like count.
			 */
			do_action( 'love_me_toggled', $post->ID, $liked, $love );

			wp_send_json(
				array(
					'likes' => $love,
					'liked' => $liked,
				)
			);
		}

		/*
		 * ---------------------------------------------------------------------
		 * Data helpers
		 * ---------------------------------------------------------------------
		 */

		/**
		 * Like count for a post.
		 *
		 * @param int $post_id Post ID.
		 * @return int
		 */
		public function get_likes( $post_id ) {
			$love = get_post_meta( $post_id, self::META_LIKES, true );
			return is_numeric( $love ) ? max( 0, (int) $love ) : 0;
		}

		/**
		 * Whether the button is hidden for a post.
		 *
		 * @param int $post_id Post ID.
		 * @return bool
		 */
		public function is_hidden( $post_id ) {
			return 1 === (int) get_post_meta( $post_id, self::META_HIDE, true );
		}

		/**
		 * Whether the current visitor already liked a post.
		 *
		 * @param int $post_id Post ID.
		 * @return bool
		 */
		public function has_liked( $post_id ) {
			$client_id = $this->get_client_id();
			if ( '' === $client_id ) {
				return false;
			}
			return $this->list_contains_client( $this->get_client_list( $post_id ), $client_id );
		}

		/**
		 * Whether auto-insertion before or after the content is enabled.
		 *
		 * @return bool
		 */
		private function is_auto_display_enabled() {
			$options = get_option( self::OPTION );
			return ! empty( $options['show_love_me_before'] ) || ! empty( $options['show_love_me_after'] );
		}

		/**
		 * Visitor IP (REMOTE_ADDR only; proxies must be handled via the filter).
		 *
		 * @return string
		 */
		private function get_client_ip() {
			$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

			/**
			 * Filter the visitor IP used to identify likes (e.g. behind a reverse proxy).
			 *
			 * @param string $ip Visitor IP.
			 */
			$ip = (string) apply_filters( 'love_me_client_ip', $ip );

			return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
		}

		/**
		 * Pseudonymous visitor identifier (salted hash of the IP).
		 *
		 * @return string Empty string when no identifier is available.
		 */
		private function get_client_id() {
			$ip = $this->get_client_ip();
			$id = '' !== $ip ? $this->hash_ip( $ip ) : '';

			/**
			 * Filter the visitor identifier (e.g. to use a cookie instead of the IP).
			 *
			 * @param string $id Hashed identifier.
			 * @param string $ip Raw visitor IP.
			 */
			return (string) apply_filters( 'love_me_client_id', $id, $ip );
		}

		/**
		 * Hash an IP with the site salt.
		 *
		 * @param string $ip IP address.
		 * @return string
		 */
		private function hash_ip( $ip ) {
			return hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) );
		}

		/**
		 * Whether the list contains the visitor, matching hashed ids and legacy raw IPs.
		 *
		 * @param string[] $clients   Stored identifiers.
		 * @param string   $client_id Current visitor identifier.
		 * @return bool
		 */
		private function list_contains_client( array $clients, $client_id ) {
			if ( in_array( $client_id, $clients, true ) ) {
				return true;
			}
			$ip = $this->get_client_ip();
			return '' !== $ip && in_array( $ip, $clients, true );
		}

		/**
		 * Stored client list for a post. Reads the 1.2 option first, then the legacy meta.
		 *
		 * @param int $post_id Post ID.
		 * @return string[]
		 */
		private function get_client_list( $post_id ) {
			$stored = get_option( self::OPTION_CLIENTS_PREFIX . (int) $post_id, null );

			if ( null === $stored ) {
				$stored = get_post_meta( $post_id, self::META_IPS, true );
			}

			return $this->normalize_client_list( $stored );
		}

		/**
		 * Turn any stored representation (array, serialized string, double-serialized
		 * string from 1.x) into a flat list of strings.
		 *
		 * @param mixed $stored Stored value.
		 * @return string[]
		 */
		private function normalize_client_list( $stored ) {
			for ( $i = 0; $i < 3 && is_string( $stored ) && is_serialized( $stored ); $i++ ) {
				$stored = unserialize( $stored, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- legacy data, classes disabled.
			}

			if ( ! is_array( $stored ) ) {
				return array();
			}

			return array_values( array_unique( array_filter( $stored, 'is_string' ) ) );
		}

		/**
		 * Persist the client list. Raw IPs left by 1.x are hashed on the way,
		 * the list moves to a non-autoloaded option and the legacy meta is removed.
		 *
		 * @param int      $post_id Post ID.
		 * @param string[] $clients Identifiers.
		 */
		private function save_client_list( $post_id, array $clients ) {
			foreach ( $clients as $i => $entry ) {
				if ( filter_var( $entry, FILTER_VALIDATE_IP ) ) {
					$clients[ $i ] = $this->hash_ip( $entry );
				}
			}
			$clients = array_values( array_unique( $clients ) );

			/**
			 * Filter the maximum number of identifiers kept per post (0 = unlimited).
			 * Oldest entries are dropped first.
			 *
			 * @param int $max     Maximum entries.
			 * @param int $post_id Post ID.
			 */
			$max = (int) apply_filters( 'love_me_max_client_ids', 0, $post_id );
			if ( $max > 0 && count( $clients ) > $max ) {
				$clients = array_slice( $clients, -$max );
			}

			// Not autoloaded: the list is only read when a button is rendered.
			update_option( self::OPTION_CLIENTS_PREFIX . (int) $post_id, $clients, false );

			delete_post_meta( $post_id, self::META_IPS );
		}

		/**
		 * Enabled post types (slug => slug), filterable via `love_me_add_cpt`.
		 *
		 * @return string[]
		 */
		private function get_all_cpt() {
			$post_types = get_post_types( array( 'public' => true ) );
			$options    = get_option( self::OPTION );

			$cpts = array();
			foreach ( $post_types as $key => $value ) {
				if ( isset( $options[ 'cpt_' . $key ] ) ) {
					$cpts[ $key ] = $value;
				}
			}

			/**
			 * Filter the post types displaying the like button.
			 *
			 * @param string[] $cpts Post type slugs, keyed by slug.
			 */
			return (array) apply_filters( 'love_me_add_cpt', $cpts );
		}

		/**
		 * Singleton accessor.
		 *
		 * @return Love_me
		 */
		public static function get_instance() {
			if ( null === self::$instance ) {
				self::$instance = new self();
			}

			return self::$instance;
		}
	}

	Love_me::get_instance();

endif;
