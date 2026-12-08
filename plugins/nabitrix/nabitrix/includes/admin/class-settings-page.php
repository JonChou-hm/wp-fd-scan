<?php
/**
 * Settings page.
 *
 * @package Nabitrix
 */

namespace Nabitrix\Admin;

use Nabitrix\Bot_Registry;
use Nabitrix\Data_Eraser;
use Nabitrix\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Settings built on the Settings API (capability and nonce are checked by WordPress's options.php), plus a
 * separate "delete all data" form that checks its own nonce, capability and typed confirmation.
 */
final class Settings_Page {

	/**
	 * Page slug.
	 */
	const SLUG = 'nabitrix-settings';

	/**
	 * Settings API option group.
	 */
	const GROUP = 'nabitrix_settings_group';

	/**
	 * admin-post action and nonce action for deleting all data.
	 */
	const DELETE_ACTION = 'nabitrix_delete_all';

	/**
	 * Hooks registration and the delete handler.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_post_' . self::DELETE_ACTION, array( $this, 'handle_delete_all' ) );
	}

	/**
	 * Adds the submenu page.
	 *
	 * @return void
	 */
	public function add_menu() {
		add_submenu_page(
			Admin_Menu::DASHBOARD_SLUG,
			__( 'Nabitrix settings', 'nabitrix' ),
			__( 'Settings', 'nabitrix' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Registers the option, sections and fields.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			self::GROUP,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => Settings::defaults(),
			)
		);

		// Wraps each section in a card. WordPress 6.0 ignores these arguments and prints the plain layout.
		$card = array(
			'before_section' => '<div class="nabitrix-panel">',
			'after_section'  => '</div>',
		);

		add_settings_section( 'nabitrix_retention', __( 'Data retention', 'nabitrix' ), array( $this, 'retention_intro' ), self::SLUG, $card );
		add_settings_field( 'retention_days', __( 'Keep data for', 'nabitrix' ), array( $this, 'field_retention' ), self::SLUG, 'nabitrix_retention', array( 'label_for' => 'nabitrix-retention-days' ) );

		add_settings_section( 'nabitrix_exclusions', __( 'Exclusions', 'nabitrix' ), '__return_false', self::SLUG, $card );
		add_settings_field( 'excluded_paths', __( 'Excluded paths', 'nabitrix' ), array( $this, 'field_excluded_paths' ), self::SLUG, 'nabitrix_exclusions', array( 'label_for' => 'nabitrix-excluded-paths' ) );
		add_settings_field( 'disabled_bots', __( 'Do not record these bots', 'nabitrix' ), array( $this, 'field_disabled_bots' ), self::SLUG, 'nabitrix_exclusions' );

		add_settings_section( 'nabitrix_referrals', __( 'Visits from AI assistants', 'nabitrix' ), array( $this, 'referrals_intro' ), self::SLUG, $card );
		add_settings_field( 'referral_mode', __( 'How to count them', 'nabitrix' ), array( $this, 'field_referral_mode' ), self::SLUG, 'nabitrix_referrals' );
	}

	/**
	 * Sanitize callback: validates against the bots that can be recorded.
	 *
	 * @param mixed $input Submitted values.
	 * @return array
	 */
	public function sanitize( $input ) {
		$loggable = array();
		foreach ( Bot_Registry::all() as $id => $bot ) {
			if ( false !== ( $bot['loggable'] ?? true ) ) {
				$loggable[] = $id;
			}
		}
		return Settings::sanitize( $input, $loggable );
	}

	/**
	 * Section text.
	 *
	 * @return void
	 */
	public function retention_intro() {
		echo '<p>' . esc_html__( 'Older daily counts are deleted automatically once a day.', 'nabitrix' ) . '</p>';
	}

	/**
	 * Section text.
	 *
	 * @return void
	 */
	public function referrals_intro() {
		echo '<p>' . esc_html__( 'Many clicks from AI assistants carry no referrer, so these counts are always a minimum.', 'nabitrix' ) . '</p>';
	}

	/**
	 * Retention select.
	 *
	 * @return void
	 */
	public function field_retention() {
		$current = Settings::get()['retention_days'];

		echo '<select id="nabitrix-retention-days" name="' . esc_attr( Settings::OPTION ) . '[retention_days]">';
		foreach ( Settings::RETENTION_CHOICES as $days ) {
			printf(
				'<option value="%1$d"%2$s>%3$s</option>',
				(int) $days,
				selected( $current, $days, false ),
				/* translators: %d: number of days. */
				esc_html( sprintf( __( '%d days', 'nabitrix' ), $days ) )
			);
		}
		echo '</select>';
	}

	/**
	 * Excluded paths textarea.
	 *
	 * @return void
	 */
	public function field_excluded_paths() {
		$paths = Settings::get()['excluded_paths'];

		printf(
			'<textarea id="nabitrix-excluded-paths" name="%1$s[excluded_paths]" rows="5" class="large-text code">%2$s</textarea>',
			esc_attr( Settings::OPTION ),
			esc_textarea( implode( "\n", (array) $paths ) )
		);
		echo '<p class="description">' . esc_html__( 'One path per line, for example /members. A path also covers everything below it. Query strings are never stored.', 'nabitrix' ) . '</p>';
	}

	/**
	 * Bot checkboxes.
	 *
	 * @return void
	 */
	public function field_disabled_bots() {
		$disabled = (array) Settings::get()['disabled_bots'];

		echo '<fieldset class="nabitrix-checks">';
		foreach ( Bot_Registry::all() as $id => $bot ) {
			if ( false === ( $bot['loggable'] ?? true ) ) {
				continue;
			}
			printf(
				'<label><input type="checkbox" name="%1$s[disabled_bots][]" value="%2$s"%3$s> %4$s</label>',
				esc_attr( Settings::OPTION ),
				esc_attr( $id ),
				checked( in_array( $id, $disabled, true ), true, false ),
				esc_html( $bot['name'] . ( isset( $bot['vendor'] ) ? ' (' . $bot['vendor'] . ')' : '' ) )
			);
		}
		echo '</fieldset>';
	}

	/**
	 * Referral mode radios.
	 *
	 * @return void
	 */
	public function field_referral_mode() {
		$current = Settings::get()['referral_mode'];
		$options = array(
			'auto'   => array(
				__( 'Automatic (recommended)', 'nabitrix' ),
				__( 'Count on the server, or with a tiny browser script when a page cache is detected.', 'nabitrix' ),
			),
			'server' => array(
				__( 'Server only', 'nabitrix' ),
				__( 'Count in PHP. Visits to pages served from a cache are missed.', 'nabitrix' ),
			),
			'beacon' => array(
				__( 'Browser script only', 'nabitrix' ),
				__( 'A small script (no cookies, nothing stored on the visitor) reports a visit that came from an AI assistant. These counts are unverified.', 'nabitrix' ),
			),
		);

		echo '<fieldset>';
		foreach ( $options as $value => $text ) {
			printf(
				'<label><input type="radio" name="%1$s[referral_mode]" value="%2$s"%3$s> %4$s</label><p class="description">%5$s</p>',
				esc_attr( Settings::OPTION ),
				esc_attr( $value ),
				checked( $current, $value, false ),
				esc_html( $text[0] ),
				esc_html( $text[1] )
			);
		}
		echo '</fieldset>';
	}

	/**
	 * Prints the page.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'nabitrix' ), '', array( 'response' => 403 ) );
		}

		// Read-only display flag set by our own redirect; it changes nothing.
		$deleted = isset( $_GET['nabitrix_deleted'] ) ? sanitize_key( wp_unslash( $_GET['nabitrix_deleted'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="wrap nabitrix nabitrix-settings">
			<hr class="wp-header-end">
			<header class="nabitrix-header">
				<div>
					<h1><?php echo esc_html__( 'Nabitrix settings', 'nabitrix' ); ?></h1>
					<p><?php echo esc_html__( 'Choose what is recorded and how long it is kept.', 'nabitrix' ); ?></p>
				</div>
			</header>

			<?php if ( '1' === $deleted ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html__( 'All Nabitrix data was deleted.', 'nabitrix' ); ?></p></div>
			<?php elseif ( '0' === $deleted ) : ?>
				<div class="notice notice-error is-dismissible"><p><?php echo esc_html__( 'Nothing was deleted. Type DELETE in capital letters to confirm.', 'nabitrix' ); ?></p></div>
			<?php endif; ?>

			<?php settings_errors(); ?>

			<form method="post" action="options.php">
				<?php
				settings_fields( self::GROUP );
				do_settings_sections( self::SLUG );
				submit_button();
				?>
			</form>

			<div class="nabitrix-panel nabitrix-danger">
			<h2><?php echo esc_html__( 'Delete all data', 'nabitrix' ); ?></h2>
			<p><?php echo esc_html__( 'Permanently deletes every recorded bot hit and AI visit. Your settings are kept. This cannot be undone.', 'nabitrix' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::DELETE_ACTION ); ?>">
				<?php wp_nonce_field( self::DELETE_ACTION ); ?>
				<p>
					<label for="nabitrix-confirm"><?php echo esc_html__( 'Type DELETE to confirm:', 'nabitrix' ); ?></label>
					<input type="text" id="nabitrix-confirm" name="confirm" autocomplete="off" required>
				</p>
				<?php submit_button( __( 'Delete all data', 'nabitrix' ), 'delete', 'submit', false ); ?>
			</form>
			</div>

			<?php About_Card::render(); ?>
		</div>
		<?php
	}

	/**
	 * Handles the delete form: capability, nonce and typed confirmation, then erases and redirects back.
	 *
	 * @return void
	 */
	public function handle_delete_all() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'nabitrix' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::DELETE_ACTION );

		$confirmed = isset( $_POST['confirm'] ) && 'DELETE' === sanitize_text_field( wp_unslash( $_POST['confirm'] ) );
		if ( $confirmed ) {
			Data_Eraser::erase_all();
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'             => self::SLUG,
					'nabitrix_deleted' => $confirmed ? '1' : '0',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
