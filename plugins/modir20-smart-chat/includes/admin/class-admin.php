<?php
/**
 * Admin shell: menu, assets, notices and shared form helpers.
 *
 * @package Modir20_Smart_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Modir20_SC_Admin
 */
class Modir20_SC_Admin {

	/**
	 * Capability required to manage the plugin.
	 *
	 * @return string
	 */
	public static function capability() {
		$cap = (string) Modir20_SC_Settings::get( 'general', 'capability', 'manage_options' );

		return $cap ? $cap : 'manage_options';
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'render_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( M20SC_PLUGIN_FILE ), array( __CLASS__, 'action_links' ) );

		add_action( 'admin_post_m20sc_save_settings', array( __CLASS__, 'handle_save_settings' ) );

		Modir20_SC_Admin_Dashboard::init();
		Modir20_SC_Admin_Conversations::init();
		Modir20_SC_Admin_Bale::init();
		Modir20_SC_Admin_Settings_Pages::init();
	}

	/**
	 * Register the top-level menu and its submenus.
	 *
	 * @return void
	 */
	public static function register_menu() {
		$capability = self::capability();
		$unread     = self::unread_count();
		$label      = 'Modir20 Smart Chat';

		if ( $unread > 0 ) {
			$label .= ' <span class="update-plugins count-' . (int) $unread . '"><span class="plugin-count">' . number_format_i18n( $unread ) . '</span></span>';
		}

		add_menu_page(
			__( 'Modir20 Smart Chat', 'modir20-smart-chat' ),
			$label,
			$capability,
			'm20sc-dashboard',
			array( 'Modir20_SC_Admin_Dashboard', 'render' ),
			'dashicons-format-chat',
			56
		);

		add_submenu_page(
			'm20sc-dashboard',
			__( 'داشبورد', 'modir20-smart-chat' ),
			__( 'داشبورد', 'modir20-smart-chat' ),
			$capability,
			'm20sc-dashboard',
			array( 'Modir20_SC_Admin_Dashboard', 'render' )
		);

		add_submenu_page(
			'm20sc-dashboard',
			__( 'گفتگوها', 'modir20-smart-chat' ),
			__( 'گفتگوها', 'modir20-smart-chat' ) . ( $unread > 0 ? ' <span class="awaiting-mod">' . (int) $unread . '</span>' : '' ),
			$capability,
			'm20sc-conversations',
			array( 'Modir20_SC_Admin_Conversations', 'render' )
		);

		add_submenu_page(
			'm20sc-dashboard',
			__( 'پیام‌رسان بله', 'modir20-smart-chat' ),
			__( 'پیام‌رسان بله', 'modir20-smart-chat' ),
			$capability,
			'm20sc-bale',
			array( 'Modir20_SC_Admin_Bale', 'render' )
		);

		add_submenu_page(
			'm20sc-dashboard',
			__( 'ظاهر گفتگو', 'modir20-smart-chat' ),
			__( 'ظاهر گفتگو', 'modir20-smart-chat' ),
			$capability,
			'm20sc-appearance',
			array( 'Modir20_SC_Admin_Settings_Pages', 'render_appearance' )
		);

		add_submenu_page(
			'm20sc-dashboard',
			__( 'قواعد نمایش', 'modir20-smart-chat' ),
			__( 'قواعد نمایش', 'modir20-smart-chat' ),
			$capability,
			'm20sc-display',
			array( 'Modir20_SC_Admin_Settings_Pages', 'render_display' )
		);

		add_submenu_page(
			'm20sc-dashboard',
			__( 'اعلان‌های ایمیلی', 'modir20-smart-chat' ),
			__( 'اعلان‌های ایمیلی', 'modir20-smart-chat' ),
			$capability,
			'm20sc-email',
			array( 'Modir20_SC_Admin_Settings_Pages', 'render_email' )
		);

		add_submenu_page(
			'm20sc-dashboard',
			__( 'تنظیمات عمومی', 'modir20-smart-chat' ),
			__( 'تنظیمات عمومی', 'modir20-smart-chat' ),
			$capability,
			'm20sc-settings',
			array( 'Modir20_SC_Admin_Settings_Pages', 'render_general' )
		);
	}

	/**
	 * Conversations with unread visitor messages.
	 *
	 * @return int
	 */
	public static function unread_count() {
		// Shares the one minute cache with the admin bar bubble.
		$counts = Modir20_SC_Admin_Bar::counts();

		return (int) $counts['unread'];
	}

	/**
	 * Enqueue admin assets on plugin screens only.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public static function enqueue_assets( $hook ) {
		if ( false === strpos( (string) $hook, 'm20sc' ) ) {
			return;
		}

		wp_enqueue_style(
			'm20sc-admin',
			M20SC_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			M20SC_VERSION . '.' . (int) @filemtime( M20SC_PLUGIN_DIR . 'assets/css/admin.css' ) // phpcs:ignore WordPress.PHP.NoSilencedErrors
		);

		wp_enqueue_script(
			'm20sc-admin',
			M20SC_PLUGIN_URL . 'assets/js/admin.js',
			array(),
			M20SC_VERSION . '.' . (int) @filemtime( M20SC_PLUGIN_DIR . 'assets/js/admin.js' ), // phpcs:ignore WordPress.PHP.NoSilencedErrors
			true
		);

		wp_localize_script(
			'm20sc-admin',
			'M20SC_ADMIN',
			array(
				'restUrl'   => esc_url_raw( rest_url( Modir20_SC_REST::NAMESPACE_V1 ) ),
				'nonce'     => wp_create_nonce( 'wp_rest' ),
				'capability'=> self::capability(),
				'strings'   => array(
					'testing'      => __( 'در حال بررسی…', 'modir20-smart-chat' ),
					'testFailed'   => __( 'بررسی اتصال ناموفق بود.', 'modir20-smart-chat' ),
					'networkError' => __( 'خطای شبکه در ارتباط با REST API.', 'modir20-smart-chat' ),
					'confirmDelete'=> __( 'این مورد برای همیشه حذف شود؟', 'modir20-smart-chat' ),
					'copied'       => __( 'کپی شد', 'modir20-smart-chat' ),
					'liveLabel'    => __( 'به‌روزرسانی زنده فعال است', 'modir20-smart-chat' ),
				),
			)
		);
	}

	/**
	 * Render a flash notice (stored per user, so nothing arbitrary lands in the URL).
	 *
	 * @return void
	 */
	public static function render_notice() {
		if ( ! current_user_can( self::capability() ) ) {
			return;
		}

		$flash = get_transient( 'm20sc_flash_' . get_current_user_id() );
		if ( ! is_array( $flash ) || empty( $flash['message'] ) ) {
			return;
		}

		delete_transient( 'm20sc_flash_' . get_current_user_id() );

		$type = ( isset( $flash['type'] ) && 'error' === $flash['type'] ) ? 'error' : 'success';

		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $type ),
			esc_html( $flash['message'] )
		);
	}

	/**
	 * Queue a one-shot admin notice.
	 *
	 * @param string $message Message.
	 * @param string $type    success|error.
	 * @return void
	 */
	public static function flash( $message, $type = 'success' ) {
		set_transient(
			'm20sc_flash_' . get_current_user_id(),
			array(
				'message' => (string) $message,
				'type'    => ( 'error' === $type ) ? 'error' : 'success',
			),
			MINUTE_IN_SECONDS
		);
	}

	/**
	 * Redirect back to a plugin screen after an action.
	 *
	 * @param string $page    Page slug.
	 * @param array  $args    Extra query args.
	 * @return void
	 */
	public static function redirect( $page, array $args = array() ) {
		$url = add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );

		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * URL of an admin-post action.
	 *
	 * @param string $action Action name.
	 * @param array  $args   Extra args.
	 * @return string
	 */
	public static function post_url( $action, array $args = array() ) {
		return add_query_arg(
			array_merge(
				array( 'action' => $action ),
				$args
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Plugin action links.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		$settings = sprintf(
			'<a href="%s">%s</a>',
			esc_url( add_query_arg( array( 'page' => 'm20sc-settings' ), admin_url( 'admin.php' ) ) ),
			esc_html__( 'تنظیمات', 'modir20-smart-chat' )
		);

		array_unshift( $links, $settings );

		return $links;
	}

	/**
	 * Handle saving any settings group.
	 *
	 * @return void
	 */
	public static function handle_save_settings() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'دسترسی کافی ندارید.', 'modir20-smart-chat' ), 403 );
		}

		check_admin_referer( 'm20sc_save_settings' );

		$group = isset( $_GET['group'] ) ? sanitize_key( wp_unslash( $_GET['group'] ) ) : '';
		$pages = array(
			'general'    => 'm20sc-settings',
			'appearance' => 'm20sc-appearance',
			'display'    => 'm20sc-display',
			'email'      => 'm20sc-email',
			'bale'       => 'm20sc-bale',
		);

		if ( ! isset( $pages[ $group ] ) ) {
			self::flash( __( 'گروه تنظیمات نامعتبر است.', 'modir20-smart-chat' ), 'error' );
			self::redirect( 'm20sc-dashboard' );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is sanitised by its declared type in Modir20_SC_Settings::update_group().
		$input = isset( $_POST['settings'] ) ? wp_unslash( (array) $_POST['settings'] ) : array();
		$input = is_array( $input ) ? $input : array();

		if ( 'bale' === $group ) {
			$input = self::process_bale_token( $input );

			if ( '' === (string) Modir20_SC_Settings::get( 'bale', 'webhook_secret', '' ) ) {
				$input['webhook_secret'] = Modir20_SC_Security::random_id( 16 );
			}

			// A save always starts from a clean slate: no stale provider errors.
			$input['last_error'] = '';
		}

		// Only a changed retention window triggers the following purge.
		$previous_retention = (int) Modir20_SC_Settings::get( 'general', 'retention_days', 0 );

		Modir20_SC_Settings::update_group( $group, $input );

		if ( 'display' === $group ) {
			Modir20_SC_Display_Rules::reset();
		}

		if ( 'general' === $group ) {
			$retention_days = (int) Modir20_SC_Settings::get( 'general', 'retention_days', 0 );

			// WP-Cron only fires on site traffic, so a changed window runs the pass now.
			if ( $retention_days > 0 && $retention_days !== $previous_retention ) {
				$purged = Modir20_SC_DB::purge_old_conversations( $retention_days );

				if ( $purged > 0 ) {
					Modir20_SC_Admin_Bar::flush();
					self::$save_notice = array(
						sprintf(
							/* translators: 1: number of conversations, 2: number of days. */
							__( 'تنظیمات ذخیره شد و %1$s گفتگوی قدیمی‌تر از %2$s روز پاک شد.', 'modir20-smart-chat' ),
							number_format_i18n( $purged ),
							number_format_i18n( $retention_days )
						),
					);
				}
			}
		}

		if ( 'bale' === $group ) {
			Modir20_SC_Bale::reset_health();
			$sync = Modir20_SC_Bale::sync_mode();

			// A disabled integration removes the provider webhook; tell the
			// administrator when Bale could not be reached instead of staying silent.
			if ( is_wp_error( $sync ) && null === self::$save_notice ) {
				self::$save_notice = array(
					__( 'تنظیمات ذخیره شد، اما حذف Webhook از بله انجام نشد: ', 'modir20-smart-chat' ) . $sync->get_error_message(),
					'error',
				);
			}
		}

		if ( null !== self::$save_notice ) {
			self::flash( self::$save_notice[0], self::$save_notice[1] );
			self::$save_notice = null;
		} else {
			self::flash( __( 'تنظیمات با موفقیت ذخیره شد.', 'modir20-smart-chat' ) );
		}

		self::redirect( $pages[ $group ] );
	}

	/**
	 * One-shot notice overriding the generic "saved" flash.
	 *
	 * @var array<string,string>|null
	 */
	private static $save_notice = null;

	/**
	 * Encrypt a newly submitted Bale bot token.
	 *
	 * The token is posted outside the settings array and never rendered back.
	 *
	 * @param array $input Posted settings.
	 * @return array
	 */
	private static function process_bale_token( array $input ) {
		$remove = ! empty( $_POST['m20sc_bale_remove_token'] ); // phpcs:ignore WordPress.Security.NonceVerification
		$value = isset( $_POST['m20sc_bale_token'] ) ? sanitize_text_field( wp_unslash( $_POST['m20sc_bale_token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

		if ( $remove ) {
			$input['token_enc']   = '';
			$input['token_last4'] = '';
			return $input;
		}

		if ( '' === $value ) {
			return $input;
		}

		// Verify against the provider BEFORE replacing a token that may work.
		$verified = Modir20_SC_Bale::verify_token( $value );

		if ( is_wp_error( $verified ) ) {
			self::$save_notice = array(
				__( 'توکن ذخیره نشد: ', 'modir20-smart-chat' ) . $verified->get_error_message(),
				'error',
			);
			return $input; // Keep the previously stored token untouched.
		}

		$value     = Modir20_SC_Bale::normalize_token( $value );
		$encrypted = Modir20_SC_Security::encrypt( $value );

		if ( '' === $encrypted ) {
			self::$save_notice = array(
				__( 'رمزنگاری توکن روی این سرور ممکن نیست؛ توکن ذخیره نشد.', 'modir20-smart-chat' ),
				'error',
			);
			return $input;
		}

		$input['token_enc']   = $encrypted;
		$input['token_last4'] = substr( $value, -4 );

		return $input;
	}

	/* ------------------------------------------------------------------ */
	/* Form helpers                                                       */
	/* ------------------------------------------------------------------ */

	/**
	 * Page heading.
	 *
	 * @param string $title    Title.
	 * @param string $subtitle Subtitle.
	 * @return void
	 */
	public static function page_header( $title, $subtitle = '' ) {
		echo '<div class="m20sc-page-header">';
		echo '<div>';
		echo '<h1 class="m20sc-page-title">' . esc_html( $title ) . '</h1>';
		if ( '' !== $subtitle ) {
			echo '<p class="m20sc-page-subtitle">' . esc_html( $subtitle ) . '</p>';
		}
		echo '</div>';
		echo '<span class="m20sc-version">v' . esc_html( M20SC_VERSION ) . '</span>';
		echo '</div>';
	}

	/**
	 * Scoped "clean up old conversations" control.
	 *
	 * Defaults to a safe scope (old and optionally resolved threads). A full wipe
	 * needs both the acknowledgement and the typed confirmation word.
	 *
	 * @return void
	 */
	public static function cleanup_form() {
		if ( ! current_user_can( self::capability() ) ) {
			return;
		}

		$days = (int) Modir20_SC_Settings::get( 'general', 'retention_days', 30 );
		if ( $days < 1 ) {
			$days = 30;
		}

		echo '<div class="m20sc-cleanup">';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="m20sc-cleanup__form">';
		echo '<input type="hidden" name="action" value="m20sc_cleanup_conversations">';
		wp_nonce_field( 'm20sc_cleanup_conversations' );

		echo '<label class="m20sc-cleanup__field"><span>' . esc_html__( 'قدیمی‌تر از', 'modir20-smart-chat' ) . '</span>';
		echo '<input type="number" name="days" value="' . esc_attr( $days ) . '" min="1" max="3650">';
		echo '<span>' . esc_html__( 'روز', 'modir20-smart-chat' ) . '</span></label>';

		echo '<label class="m20sc-cleanup__check"><input type="checkbox" name="only_resolved" value="1" checked><span>' . esc_html__( 'فقط گفتگوهای حل‌شده یا بسته', 'modir20-smart-chat' ) . '</span></label>';

		echo '<label class="m20sc-cleanup__check"><input type="checkbox" name="wipe_all" value="1"><span>' . esc_html__( 'همهٔ گفتگوها (بدون محدودیت تاریخ و وضعیت)', 'modir20-smart-chat' ) . '</span></label>';

		echo '<label class="m20sc-cleanup__field"><span>' . esc_html__( 'تأیید کامل بنویسید: حذف', 'modir20-smart-chat' ) . '</span>';
		echo '<input type="text" name="confirm_word" value="" autocomplete="off" placeholder="' . esc_attr__( 'حذف', 'modir20-smart-chat' ) . '"></label>';

		echo '<label class="m20sc-cleanup__check"><input type="checkbox" name="confirm_delete" value="1" required><span>' . esc_html__( 'می‌دانم این حذف قابل بازگشت نیست', 'modir20-smart-chat' ) . '</span></label>';

		echo '<button type="submit" class="button button-link-delete" data-m20sc-confirm="1" data-m20sc-confirm-text="' . esc_attr__( 'گفتگوهای انتخاب‌شده برای همیشه حذف شوند؟ این کار قابل بازگشت نیست.', 'modir20-smart-chat' ) . '">' . esc_html__( 'حذف گفتگوها', 'modir20-smart-chat' ) . '</button>';

		echo '</form>';
		echo '<p class="m20sc-cleanup__hint">' . esc_html__( 'به‌طور پیش‌فرض فقط گفتگوهای قدیمی‌تر از این بازه (بر اساس آخرین فعالیت) و در صورت تیک، فقط حل‌شده یا بسته حذف می‌شوند. با تیک «همهٔ گفتگوها» تاریخ و وضعیت نادیده گرفته می‌شود و باید کلمهٔ «حذف» را در کادر تأیید بنویسید.', 'modir20-smart-chat' ) . '</p>';
		echo '</div>';
	}

	/**
	 * Start a settings form with nonce and action URL.
	 *
	 * @param string $group Settings group.
	 * @return void
	 */
	public static function form_open( $group ) {
		printf(
			'<form method="post" action="%1$s" class="m20sc-form">',
			esc_url( self::post_url( 'm20sc_save_settings', array( 'group' => $group ) ) )
		);
		wp_nonce_field( 'm20sc_save_settings' );
	}

	/**
	 * Submit button row.
	 *
	 * @param string $label Button label.
	 * @return void
	 */
	public static function form_submit( $label = '' ) {
		if ( '' === $label ) {
			$label = __( 'ذخیره تغییرات', 'modir20-smart-chat' );
		}

		echo '<p class="m20sc-submit"><button type="submit" class="button button-primary button-hero">' . esc_html( $label ) . '</button></p>';
		echo '</form>';
	}

	/**
	 * Card wrapper start.
	 *
	 * @param string $title Card title.
	 * @param string $desc  Optional description.
	 * @param string $class Extra class.
	 * @return void
	 */
	public static function card_open( $title, $desc = '', $class = '' ) {
		echo '<section class="m20sc-card ' . esc_attr( $class ) . '">';
		if ( '' !== $title ) {
			echo '<h2 class="m20sc-card__title">' . esc_html( $title ) . '</h2>';
		}
		if ( '' !== $desc ) {
			echo '<p class="m20sc-card__desc">' . wp_kses_post( $desc ) . '</p>';
		}
	}

	/**
	 * Card wrapper end.
	 *
	 * @return void
	 */
	public static function card_close() {
		echo '</section>';
	}

	/**
	 * Render one form field.
	 *
	 * @param string $type  Field type.
	 * @param string $name  Input name.
	 * @param mixed  $value Current value.
	 * @param array  $args  Extra settings.
	 * @return void
	 */
	public static function field( $type, $name, $value, array $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'label'       => '',
				'description' => '',
				'placeholder' => '',
				'options'     => array(),
				'min'         => null,
				'max'         => null,
				'step'        => null,
				'rows'        => 5,
				'dir'         => '',
				'class'       => '',
				'disabled'    => false,
				'attr'        => '',
			)
		);

		$id      = 'm20sc-field-' . sanitize_key( str_replace( array( '[', ']' ), '-', $name ) );
		$classes = 'm20sc-field' . ( 'checkbox' === $type ? ' m20sc-field--check' : '' ) . ( $args['class'] ? ' ' . $args['class'] : '' );

		echo '<div class="' . esc_attr( $classes ) . '">';

		if ( 'checkbox' === $type ) {
			printf(
				'<label class="m20sc-check" for="%1$s"><input type="checkbox" id="%1$s" name="%2$s" value="1" %3$s %4$s><span>%5$s</span></label>',
				esc_attr( $id ),
				esc_attr( $name ),
				checked( (bool) $value, true, false ),
				$args['disabled'] ? 'disabled' : '',
				esc_html( $args['label'] )
			);
		} elseif ( 'select' === $type ) {
			echo '<label class="m20sc-label" for="' . esc_attr( $id ) . '">' . esc_html( $args['label'] ) . '</label>';
			echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"' . ( $args['disabled'] ? ' disabled' : '' ) . '>';

			foreach ( $args['options'] as $option_value => $option_label ) {
				printf(
					'<option value="%1$s" %2$s>%3$s</option>',
					esc_attr( $option_value ),
					selected( (string) $value, (string) $option_value, false ),
					esc_html( $option_label )
				);
			}

			echo '</select>';
		} elseif ( 'textarea' === $type ) {
			echo '<label class="m20sc-label" for="' . esc_attr( $id ) . '">' . esc_html( $args['label'] ) . '</label>';
			printf(
				'<textarea id="%1$s" name="%2$s" rows="%3$d" placeholder="%4$s" %5$s %6$s>%7$s</textarea>',
				esc_attr( $id ),
				esc_attr( $name ),
				(int) $args['rows'],
				esc_attr( $args['placeholder'] ),
				'' !== $args['dir'] ? 'dir="' . esc_attr( $args['dir'] ) . '"' : '',
				$args['disabled'] ? 'disabled' : '',
				esc_textarea( (string) $value )
			);
		} elseif ( 'checkbox_list' === $type ) {
			echo '<span class="m20sc-label">' . esc_html( $args['label'] ) . '</span>';
			echo '<div class="m20sc-checklist">';

			foreach ( $args['options'] as $option_value => $option_label ) {
				printf(
					'<label class="m20sc-check"><input type="checkbox" name="%1$s[]" value="%2$s" %3$s><span>%4$s</span></label>',
					esc_attr( $name ),
					esc_attr( $option_value ),
					checked( in_array( (string) $option_value, array_map( 'strval', (array) $value ), true ), true, false ),
					esc_html( $option_label )
				);
			}

			echo '</div>';
		} else {
			echo '<label class="m20sc-label" for="' . esc_attr( $id ) . '">' . esc_html( $args['label'] ) . '</label>';

			$attributes = '';

			if ( null !== $args['min'] ) {
				$attributes .= ' min="' . esc_attr( $args['min'] ) . '"';
			}
			if ( null !== $args['max'] ) {
				$attributes .= ' max="' . esc_attr( $args['max'] ) . '"';
			}
			if ( null !== $args['step'] ) {
				$attributes .= ' step="' . esc_attr( $args['step'] ) . '"';
			}
			if ( '' !== $args['dir'] ) {
				$attributes .= ' dir="' . esc_attr( $args['dir'] ) . '"';
			}
			if ( $args['disabled'] ) {
				$attributes .= ' disabled';
			}
			if ( '' !== $args['attr'] ) {
				$attributes .= ' ' . $args['attr'];
			}

			printf(
				'<input type="%1$s" id="%2$s" name="%3$s" value="%4$s" placeholder="%5$s"%6$s>',
				esc_attr( $type ),
				esc_attr( $id ),
				esc_attr( $name ),
				esc_attr( (string) $value ),
				esc_attr( $args['placeholder'] ),
				$attributes // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			);
		}

		if ( '' !== $args['description'] ) {
			echo '<p class="m20sc-help">' . wp_kses_post( $args['description'] ) . '</p>';
		}

		echo '</div>';
	}

	/**
	 * Status badge markup.
	 *
	 * @param string $status Status key.
	 * @return string HTML.
	 */
	public static function status_badge( $status ) {
		$labels = array(
			'open'     => __( 'باز', 'modir20-smart-chat' ),
			'pending'  => __( 'در انتظار پاسخ', 'modir20-smart-chat' ),
			'resolved' => __( 'حل‌شده', 'modir20-smart-chat' ),
			'closed'   => __( 'بسته', 'modir20-smart-chat' ),
			'human'    => __( 'کارشناس انسانی', 'modir20-smart-chat' ),
		);

		$label = isset( $labels[ $status ] ) ? $labels[ $status ] : $status;

		return '<span class="m20sc-badge m20sc-badge--' . esc_attr( $status ) . '">' . esc_html( $label ) . '</span>';
	}
}
