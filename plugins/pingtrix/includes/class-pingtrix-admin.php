<?php
/**
 * Settings page: Settings → Pingtrix.
 *
 * @package Pingtrix
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI.
 */
class Pingtrix_Admin {

	/**
	 * Page hook suffix.
	 *
	 * @var string
	 */
	private static $hook = '';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_footer', array( __CLASS__, 'donate_button' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
		add_action( 'wp_ajax_pingtrix_test', array( __CLASS__, 'ajax_test' ) );
		add_action( 'wp_ajax_pingtrix_chats', array( __CLASS__, 'ajax_chats' ) );
		add_action( 'admin_post_pingtrix_clear_log', array( __CLASS__, 'clear_log' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( PINGTRIX_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Menu entry under Settings.
	 */
	public static function menu() {
		self::$hook = (string) add_options_page( __( 'Pingtrix – notifications', 'pingtrix' ), 'Pingtrix', 'manage_options', 'pingtrix', array( __CLASS__, 'render' ) );
	}

	/**
	 * Settings registration.
	 */
	public static function register() {
		register_setting(
			'pingtrix',
			Pingtrix_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Pingtrix_Settings', 'sanitize' ),
			)
		);
	}

	/**
	 * Plugins list link.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=pingtrix' ) ) . '">' . esc_html__( 'Settings', 'pingtrix' ) . '</a>' );
		return $links;
	}

	/**
	 * Admin assets on the plugin page only.
	 *
	 * @param string $hook Current page.
	 */
	public static function assets( $hook ) {
		if ( $hook !== self::$hook ) {
			return;
		}
		wp_enqueue_style( 'pingtrix-admin', PINGTRIX_URL . 'assets/css/admin.css', array(), PINGTRIX_VERSION );
		wp_enqueue_script( 'pingtrix-admin', PINGTRIX_URL . 'assets/js/admin.js', array(), PINGTRIX_VERSION, true );
		wp_localize_script(
			'pingtrix-admin',
			'pingtrixAdmin',
			array(
				'ajax'  => esc_url_raw( admin_url( 'admin-ajax.php' ) ),
				'nonce' => wp_create_nonce( 'pingtrix_admin' ),
				'i18n'  => array(
					'sending' => __( 'Sending…', 'pingtrix' ),
					'loading' => __( 'Loading…', 'pingtrix' ),
					'error'   => __( 'Request failed.', 'pingtrix' ),
					'none'    => __( 'No chats found. Send any message to the bot (or add it to the group) and try again.', 'pingtrix' ),
					'use'     => __( 'Use', 'pingtrix' ),
					'chat'    => __( 'chat', 'pingtrix' ),
					'user'    => __( 'user', 'pingtrix' ),
					'save'    => __( 'Now click "Save Changes".', 'pingtrix' ),
				),
			)
		);
	}

	/**
	 * Common checks for AJAX handlers.
	 *
	 * @return string Channel key.
	 */
	private static function ajax_guard() {
		check_ajax_referer( 'pingtrix_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Sorry, you are not allowed to do that.', 'pingtrix' ) ), 403 );
		}
		$channel = isset( $_POST['channel'] ) ? sanitize_key( wp_unslash( $_POST['channel'] ) ) : '';
		if ( ! isset( Pingtrix_Sender::channels()[ $channel ] ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown channel.', 'pingtrix' ) ), 400 );
		}
		return $channel;
	}

	/**
	 * Sends a test message.
	 */
	public static function ajax_test() {
		$channel = self::ajax_guard();
		$result  = Pingtrix_Sender::test( $channel );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array( 'message' => __( 'Test message sent. Check the messenger.', 'pingtrix' ) ) );
	}

	/**
	 * Lists chats from the bot's recent updates.
	 */
	public static function ajax_chats() {
		$channel = self::ajax_guard();
		$class   = Pingtrix_Sender::channels()[ $channel ];
		$result  = $class::chats( Pingtrix_Settings::get() );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array( 'chats' => $result ) );
	}

	/**
	 * Clears the log.
	 */
	public static function clear_log() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'pingtrix' ), 403 );
		}
		check_admin_referer( 'pingtrix_clear_log' );
		Pingtrix_Log::clear();
		wp_safe_redirect(
			add_query_arg(
				array(
					'tab'             => 'log',
					'pingtrix_notice' => 'cleared',
				),
				admin_url( 'options-general.php?page=pingtrix' )
			)
		);
		exit;
	}

	/**
	 * Page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tabs = array(
			'channels' => __( 'Channels', 'pingtrix' ),
			'events'   => __( 'Events', 'pingtrix' ),
			'log'      => __( 'Log', 'pingtrix' ),
		);
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only navigation parameters.
		$tab    = isset( $_GET['tab'] ) && isset( $tabs[ sanitize_key( wp_unslash( $_GET['tab'] ) ) ] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'channels';
		$notice = isset( $_GET['pingtrix_notice'] ) ? sanitize_key( wp_unslash( $_GET['pingtrix_notice'] ) ) : '';
		// phpcs:enable
		?>
		<div class="wrap pingtrix-admin">
			<h1><?php esc_html_e( 'Pingtrix – notifications for Telegram and MAX', 'pingtrix' ); ?></h1>
			<?php if ( 'cleared' === $notice ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'The log is cleared.', 'pingtrix' ); ?></p></div>
			<?php endif; ?>
			<nav class="nav-tab-wrapper">
				<?php foreach ( $tabs as $key => $label ) : ?>
					<a href="<?php echo esc_url( add_query_arg( 'tab', $key, admin_url( 'options-general.php?page=pingtrix' ) ) ); ?>" class="nav-tab <?php echo $tab === $key ? 'nav-tab-active' : ''; ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php call_user_func( array( __CLASS__, 'tab_' . $tab ) ); ?>
		</div>
		<?php
	}

	/**
	 * Opens the settings form of a tab.
	 *
	 * @param string $tab Tab key.
	 */
	private static function form_start( $tab ) {
		echo '<form method="post" action="options.php" autocomplete="off">';
		settings_fields( 'pingtrix' );
		echo '<input type="hidden" name="' . esc_attr( Pingtrix_Settings::OPTION ) . '[_tab]" value="' . esc_attr( $tab ) . '">';
	}

	/**
	 * Field name helper.
	 *
	 * @param string $key Key.
	 * @param string $sub Sub key.
	 * @param string $sub2 Second sub key.
	 * @return string
	 */
	private static function name( $key, $sub = '', $sub2 = '' ) {
		return Pingtrix_Settings::OPTION . '[' . $key . ']' . ( '' !== $sub ? '[' . $sub . ']' : '' ) . ( '' !== $sub2 ? '[' . $sub2 . ']' : '' );
	}

	/**
	 * Checkbox row.
	 *
	 * @param string $title Row title.
	 * @param string $key   Setting key.
	 * @param string $label Label.
	 * @param string $help  Description.
	 */
	private static function checkbox_row( $title, $key, $label, $help = '' ) {
		$s = Pingtrix_Settings::get();
		echo '<tr><th scope="row">' . esc_html( $title ) . '</th><td><label><input type="checkbox" name="' . esc_attr( self::name( $key ) ) . '" value="1" ' . checked( ! empty( $s[ $key ] ), true, false ) . '> ' . esc_html( $label ) . '</label>';
		if ( $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * Token row: the saved token is never printed, only its masked form.
	 *
	 * @param string $channel Channel key.
	 */
	private static function token_row( $channel ) {
		$s   = Pingtrix_Settings::get();
		$key = $channel . '_token';
		$id  = 'pingtrix-' . $channel . '-token';
		?>
		<tr><th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Bot token', 'pingtrix' ); ?></label></th><td>
			<input id="<?php echo esc_attr( $id ); ?>" type="password" class="regular-text code" autocomplete="new-password" spellcheck="false" name="<?php echo esc_attr( self::name( $key ) ); ?>" value="" placeholder="<?php echo esc_attr( '' !== $s[ $key ] ? Pingtrix_Settings::mask( $s[ $key ] ) : '' ); ?>">
			<?php if ( '' !== $s[ $key ] ) : ?>
				<p class="description">
					<?php
					/* translators: %s: masked token. */
					echo esc_html( sprintf( __( 'Saved: %s. Leave the field empty to keep it.', 'pingtrix' ), Pingtrix_Settings::mask( $s[ $key ] ) ) );
					?>
					<label class="pingtrix-clear"><input type="checkbox" name="<?php echo esc_attr( self::name( $key . '_clear' ) ); ?>" value="1"> <?php esc_html_e( 'Remove the saved token', 'pingtrix' ); ?></label>
				</p>
			<?php endif; ?>
		</td></tr>
		<?php
	}

	/**
	 * Test and "find chat" buttons.
	 *
	 * @param string $channel Channel key.
	 */
	private static function buttons_row( $channel ) {
		?>
		<tr><th scope="row"><?php esc_html_e( 'Check', 'pingtrix' ); ?></th><td>
			<button type="button" class="button" data-pingtrix-test="<?php echo esc_attr( $channel ); ?>"><?php esc_html_e( 'Send a test message', 'pingtrix' ); ?></button>
			<span class="pingtrix-result" aria-live="polite"></span>
			<p class="description"><?php esc_html_e( 'Uses the saved settings: save the changes first.', 'pingtrix' ); ?></p>
		</td></tr>
		<?php
	}

	/**
	 * Channels tab.
	 */
	private static function tab_channels() {
		$s = Pingtrix_Settings::get();
		self::form_start( 'channels' );
		?>
		<h2 class="pingtrix-channel-title">Telegram</h2>
		<div class="pingtrix-howto">
			<ol>
				<li><?php esc_html_e( 'In Telegram, open @BotFather, send /newbot and follow the steps. Copy the token it gives you.', 'pingtrix' ); ?></li>
				<li><?php esc_html_e( 'Send any message to your new bot. For a group, add the bot to the group; for a channel, add it as an administrator.', 'pingtrix' ); ?></li>
				<li><?php esc_html_e( 'Save the token below, then click "Find chat ID" and choose the chat.', 'pingtrix' ); ?></li>
			</ol>
		</div>
		<table class="form-table" role="presentation">
			<?php self::checkbox_row( __( 'Enable', 'pingtrix' ), 'telegram_enabled', __( 'Send notifications to Telegram', 'pingtrix' ) ); ?>
			<?php self::token_row( 'telegram' ); ?>
			<tr><th scope="row"><label for="pingtrix-telegram-chat"><?php esc_html_e( 'Chat ID', 'pingtrix' ); ?></label></th><td>
				<input id="pingtrix-telegram-chat" type="text" class="regular-text code" name="<?php echo esc_attr( self::name( 'telegram_chat' ) ); ?>" value="<?php echo esc_attr( $s['telegram_chat'] ); ?>" placeholder="-1001234567890">
				<button type="button" class="button" data-pingtrix-chats="telegram" data-pingtrix-target="pingtrix-telegram-chat"><?php esc_html_e( 'Find chat ID', 'pingtrix' ); ?></button>
				<div class="pingtrix-chats" aria-live="polite"></div>
				<p class="description"><?php esc_html_e( 'A number (groups and channels start with -100) or @channelname for a public channel.', 'pingtrix' ); ?></p>
			</td></tr>
			<?php self::buttons_row( 'telegram' ); ?>
		</table>

		<h2 class="pingtrix-channel-title">MAX</h2>
		<div class="pingtrix-howto">
			<ol>
				<li><?php esc_html_e( 'Create a bot on the MAX partner platform (business.max.ru): Chat bots → create. MAX requires a verified organization or entrepreneur from Russia.', 'pingtrix' ); ?></li>
				<li><?php esc_html_e( 'Copy the bot token from the bot settings (Integration → Get token).', 'pingtrix' ); ?></li>
				<li><?php esc_html_e( 'Start a dialog with the bot or add it to a group chat, save the token below and click "Find chat ID".', 'pingtrix' ); ?></li>
			</ol>
		</div>
		<table class="form-table" role="presentation">
			<?php self::checkbox_row( __( 'Enable', 'pingtrix' ), 'max_enabled', __( 'Send notifications to MAX', 'pingtrix' ) ); ?>
			<?php self::token_row( 'max' ); ?>
			<tr><th scope="row"><label for="pingtrix-max-recipient"><?php esc_html_e( 'Recipient', 'pingtrix' ); ?></label></th><td>
				<select id="pingtrix-max-target" name="<?php echo esc_attr( self::name( 'max_target' ) ); ?>" aria-label="<?php esc_attr_e( 'Recipient type', 'pingtrix' ); ?>">
					<option value="chat" <?php selected( $s['max_target'], 'chat' ); ?>><?php esc_html_e( 'Chat ID', 'pingtrix' ); ?></option>
					<option value="user" <?php selected( $s['max_target'], 'user' ); ?>><?php esc_html_e( 'User ID', 'pingtrix' ); ?></option>
				</select>
				<input id="pingtrix-max-recipient" type="text" class="regular-text code" name="<?php echo esc_attr( self::name( 'max_recipient' ) ); ?>" value="<?php echo esc_attr( $s['max_recipient'] ); ?>">
				<button type="button" class="button" data-pingtrix-chats="max" data-pingtrix-target="pingtrix-max-recipient" data-pingtrix-type="pingtrix-max-target"><?php esc_html_e( 'Find chat ID', 'pingtrix' ); ?></button>
				<div class="pingtrix-chats" aria-live="polite"></div>
				<p class="description"><?php esc_html_e( '"Find chat ID" reads the latest updates of the bot. It does not work if the bot already has a webhook (for example, it is connected to another service).', 'pingtrix' ); ?></p>
			</td></tr>
			<?php self::buttons_row( 'max' ); ?>
		</table>

		<h2><?php esc_html_e( 'General', 'pingtrix' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><label for="pingtrix-delivery"><?php esc_html_e( 'Delivery', 'pingtrix' ); ?></label></th><td>
				<select id="pingtrix-delivery" name="<?php echo esc_attr( self::name( 'delivery' ) ); ?>">
					<option value="background" <?php selected( $s['delivery'], 'background' ); ?>><?php esc_html_e( 'In the background (recommended)', 'pingtrix' ); ?></option>
					<option value="instant" <?php selected( $s['delivery'], 'instant' ); ?>><?php esc_html_e( 'At the end of the request', 'pingtrix' ); ?></option>
				</select>
				<p class="description"><?php esc_html_e( 'In the background, messages are sent by WP-Cron right after the page is served, so forms and checkout stay fast. Choose "At the end of the request" if your hosting blocks WP-Cron and messages are late.', 'pingtrix' ); ?></p>
			</td></tr>
			<?php self::checkbox_row( __( 'Uninstall', 'pingtrix' ), 'delete_on_uninstall', __( 'Delete Pingtrix settings and log when the plugin is deleted', 'pingtrix' ) ); ?>
		</table>
		<?php
		submit_button();
		echo '</form>';
	}

	/**
	 * Events tab.
	 */
	private static function tab_events() {
		$s = Pingtrix_Settings::get();
		self::form_start( 'events' );
		echo '<p>' . esc_html__( 'Choose what to send and edit the messages. Placeholders in braces are replaced with real data; a line is removed when all its placeholders are empty. Password, card and captcha fields are never sent.', 'pingtrix' ) . '</p>';
		echo '<table class="form-table pingtrix-events" role="presentation">';
		foreach ( Pingtrix_Settings::events() as $key => $event ) {
			$id = 'pingtrix-event-' . $key;
			?>
			<tr><th scope="row"><?php echo esc_html( $event['label'] ); ?></th><td>
				<label><input type="checkbox" name="<?php echo esc_attr( self::name( 'events', $key, 'on' ) ); ?>" value="1" <?php checked( ! empty( $s['events'][ $key ]['on'] ) ); ?>> <?php esc_html_e( 'Send', 'pingtrix' ); ?></label>
				<?php if ( ! Pingtrix_Events::available( $key ) ) : ?>
					<span class="pingtrix-badge">
						<?php
						/* translators: %s: plugin name. */
						echo esc_html( sprintf( __( '%s is not active', 'pingtrix' ), $event['group'] ) );
						?>
					</span>
				<?php endif; ?>
				<textarea id="<?php echo esc_attr( $id ); ?>" class="large-text code" rows="6" name="<?php echo esc_attr( self::name( 'events', $key, 'template' ) ); ?>" aria-label="<?php echo esc_attr( $event['label'] ); ?>"><?php echo esc_textarea( $s['events'][ $key ]['template'] ); ?></textarea>
				<p class="description pingtrix-placeholders">
					<?php
					echo esc_html__( 'Placeholders:', 'pingtrix' ) . ' ';
					echo wp_kses(
						implode(
							' ',
							array_map(
								static function ( $p ) {
									return '<code>{' . esc_html( $p ) . '}</code>';
								},
								$event['placeholders']
							)
						),
						array( 'code' => array() )
					);
					?>
				</p>
			</td></tr>
			<?php
		}
		echo '</table>';
		echo '<p class="description">' . esc_html__( 'Clear a template and save to restore the default text. In Telegram the first line is shown in bold.', 'pingtrix' ) . '</p>';
		submit_button();
		echo '</form>';
	}

	/**
	 * Log tab.
	 */
	private static function tab_log() {
		$log      = Pingtrix_Log::all();
		$events   = Pingtrix_Settings::events();
		$channels = array(
			'telegram' => 'Telegram',
			'max'      => 'MAX',
		);
		?>
		<p>
			<?php
			/* translators: %d: number of entries. */
			echo esc_html( sprintf( __( 'The last %d delivery attempts. Message texts are not stored.', 'pingtrix' ), Pingtrix_Log::SIZE ) );
			?>
		</p>
		<?php if ( empty( $log ) ) : ?>
			<p><?php esc_html_e( 'No messages have been sent yet.', 'pingtrix' ); ?></p>
			<?php
			return;
		endif;
		?>
		<table class="widefat striped pingtrix-log">
			<thead><tr>
				<th><?php esc_html_e( 'Time', 'pingtrix' ); ?></th>
				<th><?php esc_html_e( 'Event', 'pingtrix' ); ?></th>
				<th><?php esc_html_e( 'Channel', 'pingtrix' ); ?></th>
				<th><?php esc_html_e( 'Result', 'pingtrix' ); ?></th>
				<th><?php esc_html_e( 'Details', 'pingtrix' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $log as $entry ) : ?>
				<?php
				$event = (string) ( $entry['event'] ?? '' );
				$label = 'test' === $event ? __( 'Test message', 'pingtrix' ) : ( $events[ $event ]['label'] ?? $event );
				?>
				<tr>
					<td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) ( $entry['time'] ?? 0 ) ) ); ?></td>
					<td><?php echo esc_html( $label ); ?></td>
					<td><?php echo esc_html( $channels[ $entry['channel'] ?? '' ] ?? ( $entry['channel'] ?? '' ) ); ?></td>
					<td>
						<?php if ( ! empty( $entry['ok'] ) ) : ?>
							<span class="pingtrix-badge pingtrix-badge--ok"><?php esc_html_e( 'Sent', 'pingtrix' ); ?></span>
						<?php else : ?>
							<span class="pingtrix-badge pingtrix-badge--fail"><?php esc_html_e( 'Failed', 'pingtrix' ); ?></span>
						<?php endif; ?>
						<?php if ( (int) ( $entry['attempt'] ?? 1 ) > 1 ) : ?>
							<span class="description"><?php esc_html_e( 'retry', 'pingtrix' ); ?></span>
						<?php endif; ?>
					</td>
					<td><?php echo esc_html( $entry['note'] ?? '' ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="pingtrix_clear_log">
			<?php wp_nonce_field( 'pingtrix_clear_log' ); ?>
			<?php submit_button( __( 'Clear the log', 'pingtrix' ), 'secondary', 'submit', false ); ?>
		</form>
		<?php
	}

	/**
	 * Floating "Donate" button on the plugin's own admin pages.
	 */
	public static function donate_button() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( self::$hook ), true ) ) {
			return;
		}
		?>
		<a class="pingtrix-donate" href="<?php echo esc_url( 'https://genius-bot.ru/plugins/?utm_source=pingtrix&utm_medium=admin#donat' ); ?>" target="_blank" rel="noopener noreferrer">
			<svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor" aria-hidden="true"><path d="M12 21.35 10.55 20C5.4 15.36 2 12.27 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.77-3.4 6.86-8.55 11.54z"/></svg>
			<span><?php esc_html_e( 'Donate – thank the developer', 'pingtrix' ); ?></span>
		</a>
		<?php
	}

	/**
	 * "Donate" link under the plugin description on the Plugins screen.
	 *
	 * @param array  $links Meta links.
	 * @param string $file  Plugin basename.
	 * @return array
	 */
	public static function row_meta( $links, $file ) {
		if ( plugin_basename( PINGTRIX_FILE ) === $file ) {
			$links[] = '<a href="' . esc_url( 'https://genius-bot.ru/plugins/?utm_source=pingtrix&utm_medium=admin#donat' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Donate', 'pingtrix' ) . '</a>';
		}
		return $links;
	}
}
