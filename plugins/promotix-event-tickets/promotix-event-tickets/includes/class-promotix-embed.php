<?php

defined( 'ABSPATH' ) || exit;

final class PromoTix_Embed {
	private static ?self $instance = null;

	public static function instance(): self {
		return self::$instance ??= new self();
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'promotix_embed_sync_events' );
		wp_clear_scheduled_hook( 'promotix_embed_sync_events_soon' );
	}

	/**
	 * Keep the visitor-facing catalog current instead of waiting for the hourly sync.
	 * Never calls PromoTix during page render: when the saved catalog is older than five
	 * minutes it queues one background sync (WP-Cron) and serves what is already saved.
	 *
	 * @param mixed $snapshot Saved `promotix_embed_event_snapshot` option.
	 */
	private function queue_stale_sync( mixed $snapshot ): void {
		$updated = is_array( $snapshot ) ? (int) ( $snapshot['updated_at'] ?? 0 ) : 0;
		if ( $updated && ( time() - $updated ) < 5 * MINUTE_IN_SECONDS ) return;
		if ( get_transient( 'promotix_embed_sync_queued' ) ) return;
		set_transient( 'promotix_embed_sync_queued', 1, MINUTE_IN_SECONDS );
		if ( ! wp_next_scheduled( 'promotix_embed_sync_events_soon' ) ) wp_schedule_single_event( time(), 'promotix_embed_sync_events_soon' );
		if ( function_exists( 'spawn_cron' ) ) spawn_cron();
	}

	public function boot(): void {
		add_action( 'init', array( $this, 'register_assets_and_block' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'provide_editor_events' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_settings_assets' ) );
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_notices', array( $this, 'activation_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( PROMOTIX_EMBED_FILE ), array( $this, 'plugin_action_links' ) );
		add_action( 'widgets_init', static fn() => register_widget( PromoTix_Embed_Widget::class ) );
		add_action( 'admin_post_promotix_embed_connect', array( $this, 'connect' ) );
		add_action( 'admin_post_promotix_embed_callback', array( $this, 'connection_callback' ) );
		add_action( 'admin_post_promotix_embed_disconnect', array( $this, 'disconnect' ) );
		add_action( 'admin_post_promotix_embed_refresh', array( $this, 'refresh_events' ) );
		add_action( 'promotix_embed_sync_events', array( $this, 'sync_event_snapshot' ) );
		add_action( 'promotix_embed_sync_events_soon', array( $this, 'sync_event_snapshot' ) );
		add_shortcode( 'promotix_checkout', array( $this, 'shortcode' ) );
		add_shortcode( 'promotix_calendar', array( $this, 'calendar_shortcode' ) );
		if ( ! wp_next_scheduled( 'promotix_embed_sync_events' ) ) wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'promotix_embed_sync_events' );
	}

	/**
	 * @param array<int, string> $links
	 * @return array<int, string>
	 */
	public function plugin_action_links( array $links ): array {
		$url = admin_url( 'options-general.php?page=promotix-embed' );
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( $url ),
				esc_html__( 'Settings', 'promotix-event-tickets' )
			)
		);
		return $links;
	}

	public function activation_notice(): void {
		if ( ! current_user_can( 'manage_options' ) || ! get_transient( 'promotix_embed_activated' ) ) {
			return;
		}
		delete_transient( 'promotix_embed_activated' );
		$url = admin_url( 'options-general.php?page=promotix-embed' );
		echo '<div class="notice notice-success is-dismissible"><p>';
		echo esc_html__( 'PromoTix Events & Checkout is active.', 'promotix-event-tickets' );
		echo ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Open Settings to connect and get started.', 'promotix-event-tickets' ) . '</a>';
		echo '</p></div>';
	}

	public static function activate(): void {
		set_transient( 'promotix_embed_activated', 1, MINUTE_IN_SECONDS * 5 );
	}

	public function register_assets_and_block(): void {
		wp_register_style(
			'promotix-embed',
			PROMOTIX_EMBED_URL . 'assets/embed.css',
			array(),
			self::asset_version( 'assets/embed.css' )
		);
		wp_register_script(
			'promotix-embed',
			PROMOTIX_EMBED_URL . 'assets/embed.js',
			array(),
			self::asset_version( 'assets/embed.js' ),
			array( 'in_footer' => true, 'strategy' => 'defer' )
		);
		wp_register_script(
			'promotix-embed-block',
			PROMOTIX_EMBED_URL . 'assets/block.js',
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-i18n' ),
			self::asset_version( 'assets/block.js' ),
			true
		);

		wp_register_script(
			'promotix-embed-connection',
			PROMOTIX_EMBED_URL . 'assets/connection.js',
			array(),
			self::asset_version( 'assets/connection.js' ),
			true
		);
		wp_set_script_translations( 'promotix-embed-block', 'promotix-event-tickets' );

		register_block_type(
			PROMOTIX_EMBED_DIR . 'blocks/checkout',
			array( 'render_callback' => array( $this, 'render_block' ) )
		);
		register_block_type(
			PROMOTIX_EMBED_DIR . 'blocks/calendar',
			array( 'render_callback' => array( $this, 'render_calendar_block' ) )
		);
	}

	public function provide_editor_events(): void {
		$choices = array();
		if ( PromoTix_Embed_Secrets::load() ) {
			$snapshot = get_option( 'promotix_embed_event_snapshot', array() );
			foreach ( self::snapshot_events( $snapshot ) as $event ) {
				$id = self::sanitize_event_id( $event['id'] ?? '' );
				$title = sanitize_text_field( (string) ( $event['title'] ?? '' ) );
				if ( $id && $title ) {
					$choices[] = array( 'value' => $id, 'label' => $title );
				}
			}
		}
		wp_localize_script( 'promotix-embed-block', 'PromoTixEmbedEditor', array(
			'events' => $choices,
			'settingsUrl' => admin_url( 'options-general.php?page=promotix-embed' ),
		) );
	}

	public function register_settings(): void {
		register_setting(
			'promotix_embed',
			'promotix_embed_settings',
			array( 'type' => 'object', 'sanitize_callback' => array( $this, 'sanitize_settings' ), 'default' => array() )
		);
	}

	public function add_settings_page(): void {
		add_options_page(
			esc_html__( 'PromoTix Events & Checkout', 'promotix-event-tickets' ),
			esc_html__( 'PromoTix', 'promotix-event-tickets' ),
			'manage_options',
			'promotix-embed',
			array( $this, 'render_settings_page' )
		);
	}

	public function sanitize_settings( mixed $raw ): array {
		$raw = is_array( $raw ) ? $raw : array();
		$existing = is_array( get_option( 'promotix_embed_settings', array() ) ) ? get_option( 'promotix_embed_settings', array() ) : array();
		$event_id = self::sanitize_event_id( $raw['event_id'] ?? $existing['event_id'] ?? '' );
		$source = self::extract_checkout_url( (string) ( $raw['checkout_source'] ?? $existing['checkout_url'] ?? '' ) );
		if ( $event_id ) $source = self::checkout_url_for_event( $event_id, 'production' );
		if ( $source && ! self::is_allowed_checkout_url( $source, 'production' ) ) {
			add_settings_error( 'promotix_embed', 'invalid_checkout', esc_html__( 'Use an HTTPS checkout URL copied from PromoTix. URLs containing credentials are rejected.', 'promotix-event-tickets' ) );
			$source = '';
		}

		return array(
			'environment'  => 'production',
			'event_id'     => $event_id,
			'checkout_url' => $source,
			'event_label'  => sanitize_text_field( $raw['event_label'] ?? '' ),
			'button_label' => sanitize_text_field( $raw['button_label'] ?? __( 'Buy tickets', 'promotix-event-tickets' ) ),
			'accent_color' => sanitize_hex_color( $raw['accent_color'] ?? '#ff6900' ) ?: '#ff6900',
			'font_family'  => self::sanitize_font_family( $raw['font_family'] ?? 'inherit' ),
			'button_size' => in_array( $raw['button_size'] ?? '', array( 'small', 'medium', 'large' ), true ) ? $raw['button_size'] : 'medium',
			'button_shape' => in_array( $raw['button_shape'] ?? '', array( 'square', 'rounded', 'pill' ), true ) ? $raw['button_shape'] : 'rounded',
			'height'       => min( 2400, max( 320, absint( $raw['height'] ?? 760 ) ) ),
			'calendar_heading' => sanitize_text_field( $raw['calendar_heading'] ?? '' ) ?: __( 'Upcoming events', 'promotix-event-tickets' ),
			'calendar_scope' => 'upcoming',
			'calendar_view' => ( $raw['calendar_view'] ?? 'cards' ) === 'month' ? 'month' : 'cards',
			'calendar_action' => in_array( $raw['calendar_action'] ?? '', array( 'modal', 'link', 'event' ), true ) ? $raw['calendar_action'] : 'modal',
			'calendar_columns' => min( 4, max( 1, absint( $raw['calendar_columns'] ?? 3 ) ) ),
			'show_images' => empty( $raw['show_images'] ) ? 0 : 1,
		);
	}

	public function enqueue_settings_assets( string $hook_suffix ): void {
		if ( 'settings_page_promotix-embed' !== $hook_suffix ) {
			return;
		}
		wp_enqueue_style( 'promotix-embed' );
		wp_enqueue_script( 'promotix-appearance', PROMOTIX_EMBED_URL . 'assets/appearance.js', array(), self::asset_version( 'assets/appearance.js' ), true );
		wp_enqueue_script( 'promotix-embed-connection' );
	}

	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) return;
		$s = wp_parse_args( get_option( 'promotix_embed_settings', array() ), self::defaults() );
		$connection = PromoTix_Embed_Secrets::load();
		$events = $connection ? $this->get_cached_events( $connection ) : array();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'PromoTix Events & Checkout', 'promotix-event-tickets' ); ?></h1>
			<p><?php esc_html_e( 'Create events and tickets in PromoTix. Connect once, then choose an existing event in each Checkout block you add to your site.', 'promotix-event-tickets' ); ?></p>
			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status set after a nonce-protected admin action or OAuth state validation. ?>
			<?php if ( isset( $_GET['promotix_status'] ) ) : $notice_status = sanitize_key( wp_unslash( $_GET['promotix_status'] ) ); ?><div class="notice notice-<?php echo esc_attr( in_array( $notice_status, array( 'connected', 'disconnected', 'refreshed' ), true ) ? 'success' : 'error' ); ?> is-dismissible"><p><?php echo esc_html( $this->status_message( $notice_status ) ); ?></p></div><?php endif; ?>
			<h2><?php esc_html_e( 'Getting started', 'promotix-event-tickets' ); ?></h2>
			<ol>
				<li><?php esc_html_e( 'Connect with PromoTix and sign in with your organizer account. Your connection stays in WordPress and is never shown to visitors.', 'promotix-event-tickets' ); ?></li>
				<li><?php esc_html_e( 'Add blocks: in the block editor, insert PromoTix Event Calendar and/or PromoTix Checkout (or use the shortcodes listed at the bottom of this page).', 'promotix-event-tickets' ); ?></li>
				<li><?php esc_html_e( 'Calendar: visitors can use Cards or Month calendar. Set the default view and ticket button destination here (checkout popup, checkout page in a new tab, or event details page). A calendar block can override the destination in its sidebar.', 'promotix-event-tickets' ); ?></li>
				<li><?php esc_html_e( 'Checkout: in each Checkout block, choose the PromoTix event and Display — Inline checkout, Button / popup, or Button / new page. Each block can sell a different event.', 'promotix-event-tickets' ); ?></li>
				<li><?php esc_html_e( 'Customize fonts, colors, button label, and embedded checkout height below, then click Save Changes. Publish your site, then open the live page to check your event displays and ticket buttons.', 'promotix-event-tickets' ); ?></li>
			</ol>
			<h2><?php esc_html_e( '1. Connect PromoTix', 'promotix-event-tickets' ); ?></h2>
			<?php if ( $connection ) : ?>
				<p><strong><?php esc_html_e( 'Connected', 'promotix-event-tickets' ); ?></strong>. <?php esc_html_e( 'Your PromoTix connection is stored securely in WordPress and is never shown to site visitors.', 'promotix-event-tickets' ); ?></p>
				<p><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=promotix_embed_refresh' ), 'promotix_embed_refresh' ) ); ?>"><?php esc_html_e( 'Refresh events', 'promotix-event-tickets' ); ?></a> <a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=promotix_embed_disconnect' ), 'promotix_embed_disconnect' ) ); ?>"><?php esc_html_e( 'Disconnect', 'promotix-event-tickets' ); ?></a></p>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" autocomplete="off" target="promotix-connect" data-promotix-connect>
					<input type="hidden" name="action" value="promotix_embed_connect"><?php wp_nonce_field( 'promotix_embed_connect' ); ?>
					<?php submit_button( __( 'Connect with PromoTix', 'promotix-event-tickets' ), 'primary', 'submit' ); ?>
					<p class="description"><?php esc_html_e( 'PromoTix opens in a separate connection window so this WordPress page stays open. Sign in there and WordPress will refresh automatically. Your PromoTix password is never entered into WordPress.', 'promotix-event-tickets' ); ?></p>
					<p><a href="https://www.promotix.com/user/signup" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Need an organizer account? Create one in PromoTix.', 'promotix-event-tickets' ); ?></a></p>
				</form>
			<?php endif; ?>
			<?php if ( is_wp_error( $events ) ) : ?><div class="notice notice-warning inline"><p><?php echo esc_html( $events->get_error_message() ); ?></p></div><?php endif; ?>
			<?php if ( $connection && ! is_wp_error( $events ) && $events ) : ?>
				<h2><?php esc_html_e( 'Available events', 'promotix-event-tickets' ); ?></h2>
				<p><?php esc_html_e( 'Choose an event inside each PromoTix Checkout block. You can embed as many different event checkouts as you need.', 'promotix-event-tickets' ); ?></p>
				<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Event', 'promotix-event-tickets' ); ?></th><th><?php esc_html_e( 'Shortcode', 'promotix-event-tickets' ); ?></th></tr></thead><tbody><?php foreach ( $events as $event ) : ?><tr><td><?php echo esc_html( $event['title'] ); ?></td><td><code>[promotix_checkout event="<?php echo esc_attr( $event['id'] ); ?>"]</code></td></tr><?php endforeach; ?></tbody></table>
			<?php endif; ?>
			<h2><?php esc_html_e( '2. Buttons & fonts', 'promotix-event-tickets' ); ?></h2>
			<p><?php esc_html_e( 'Style your website’s ticket buttons and event calendar here—no code needed. The checkout screens inside PromoTix keep their own appearance.', 'promotix-event-tickets' ); ?></p>
			<form method="post" action="options.php">
				<?php settings_fields( 'promotix_embed' ); ?>
				<table class="form-table" role="presentation">
				<tr><th scope="row"><label for="ptx-featured-event"><?php esc_html_e( 'Featured checkout event', 'promotix-event-tickets' ); ?></label></th><td>
					<?php if ( $connection && ! is_wp_error( $events ) && $events ) : ?>
						<select id="ptx-featured-event" name="promotix_embed_settings[event_id]">
							<option value=""><?php esc_html_e( 'None — choose an event in each Checkout block or shortcode', 'promotix-event-tickets' ); ?></option>
							<?php foreach ( $events as $event ) : $id = self::sanitize_event_id( $event['id'] ?? '' ); if ( ! $id ) continue; ?>
								<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $s['event_id'], $id ); ?>><?php echo esc_html( (string) ( $event['title'] ?? $id ) ); ?></option>
							<?php endforeach; ?>
						</select>
					<?php else : ?>
						<input class="regular-text" id="ptx-featured-event" name="promotix_embed_settings[event_id]" value="<?php echo esc_attr( $s['event_id'] ); ?>" placeholder="event-slug">
					<?php endif; ?>
					<p class="description"><?php esc_html_e( 'Used when a Checkout block or shortcode does not specify an event. Update this when you change which event should appear by default.', 'promotix-event-tickets' ); ?></p>
				</td></tr>
				<tr><th scope="row"><label for="ptx-button-label"><?php esc_html_e( 'Button label', 'promotix-event-tickets' ); ?></label></th><td><input class="regular-text" id="ptx-button-label" name="promotix_embed_settings[button_label]" value="<?php echo esc_attr( $s['button_label'] ); ?>"></td></tr>
				<tr><th scope="row"><label for="ptx-accent"><?php esc_html_e( 'Button color', 'promotix-event-tickets' ); ?></label></th><td><input type="color" id="ptx-accent" name="promotix_embed_settings[accent_color]" value="<?php echo esc_attr( $s['accent_color'] ); ?>"><p class="description"><?php esc_html_e( 'Text switches between dark and light automatically for readability.', 'promotix-event-tickets' ); ?></p></td></tr>
				<tr><th scope="row"><label for="ptx-font"><?php esc_html_e( 'Font', 'promotix-event-tickets' ); ?></label></th><td><select id="ptx-font" name="promotix_embed_settings[font_family]">
				<?php
				$fonts = array( 'inherit' => __( 'Match my website', 'promotix-event-tickets' ), 'Arial, sans-serif' => 'Arial — clean & simple', 'Verdana, sans-serif' => 'Verdana — easy to read', 'Georgia, serif' => 'Georgia — classic', 'Trebuchet MS, sans-serif' => 'Trebuchet — friendly', 'system-ui, sans-serif' => __( 'Device default', 'promotix-event-tickets' ) );
				if ( ! isset( $fonts[ $s['font_family'] ] ) ) $fonts[ $s['font_family'] ] = __( 'Saved custom font', 'promotix-event-tickets' );
				foreach ( $fonts as $value => $label ) : ?><option value="<?php echo esc_attr( $value ); ?>" <?php selected( $s['font_family'], $value ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?>
				</select></td></tr>
				<?php foreach ( array( 'button_size' => array( 'label' => __( 'Button size', 'promotix-event-tickets' ), 'default' => 'medium', 'choices' => array( 'small' => __( 'Small', 'promotix-event-tickets' ), 'medium' => __( 'Medium', 'promotix-event-tickets' ), 'large' => __( 'Large', 'promotix-event-tickets' ) ) ), 'button_shape' => array( 'label' => __( 'Button corners', 'promotix-event-tickets' ), 'default' => 'rounded', 'choices' => array( 'square' => __( 'Square', 'promotix-event-tickets' ), 'rounded' => __( 'Rounded', 'promotix-event-tickets' ), 'pill' => __( 'Pill', 'promotix-event-tickets' ) ) ) ) as $key => $control ) : ?>
				<tr><th scope="row"><label for="ptx-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $control['label'] ); ?></label></th><td><select id="ptx-<?php echo esc_attr( $key ); ?>" name="promotix_embed_settings[<?php echo esc_attr( $key ); ?>]"><?php foreach ( $control['choices'] as $value => $label ) : ?><option value="<?php echo esc_attr( $value ); ?>" <?php selected( $s[ $key ] ?? $control['default'], $value ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></td></tr>
				<?php endforeach; ?>
				<tr><th><?php esc_html_e( 'Live preview', 'promotix-event-tickets' ); ?></th><td><div id="ptx-style-preview" class="promotix-embed" style="<?php echo esc_attr( self::brand_style( $s ) ); ?>"><p><?php esc_html_e( 'Your event title', 'promotix-event-tickets' ); ?></p><button type="button" class="promotix-embed__button" aria-disabled="true"><?php echo esc_html( $s['button_label'] ); ?></button></div><p class="description"><?php esc_html_e( 'Preview only. Choose Save Changes below to apply. “Match my website” uses your site’s font on public pages.', 'promotix-event-tickets' ); ?></p></td></tr>
				<tr><th scope="row"><label for="ptx-height"><?php esc_html_e( 'Embedded checkout height (px)', 'promotix-event-tickets' ); ?></label></th><td><input type="number" min="320" max="2400" id="ptx-height" name="promotix_embed_settings[height]" value="<?php echo esc_attr( $s['height'] ); ?>"></td></tr>
				</table>
				<h2><?php esc_html_e( '3. Event calendar', 'promotix-event-tickets' ); ?></h2>
				<p><?php esc_html_e( 'Events update automatically every hour. Your latest saved events remain available during a temporary connection issue.', 'promotix-event-tickets' ); ?></p>
				<table class="form-table" role="presentation">
				<tr><th scope="row"><label for="ptx-calendar-heading"><?php esc_html_e( 'Heading', 'promotix-event-tickets' ); ?></label></th><td><input class="regular-text" id="ptx-calendar-heading" name="promotix_embed_settings[calendar_heading]" value="<?php echo esc_attr( $s['calendar_heading'] ); ?>"></td></tr>
				<tr><th scope="row"><label for="ptx-calendar-view"><?php esc_html_e( 'Default calendar view', 'promotix-event-tickets' ); ?></label></th><td><select id="ptx-calendar-view" name="promotix_embed_settings[calendar_view]"><option value="cards" <?php selected( $s['calendar_view'] ?? 'cards', 'cards' ); ?>><?php esc_html_e( 'Cards', 'promotix-event-tickets' ); ?></option><option value="month" <?php selected( $s['calendar_view'] ?? 'cards', 'month' ); ?>><?php esc_html_e( 'Month calendar', 'promotix-event-tickets' ); ?></option></select><p class="description"><?php esc_html_e( 'Visitors can switch between both views.', 'promotix-event-tickets' ); ?></p></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Events shown', 'promotix-event-tickets' ); ?></th><td><?php esc_html_e( 'Only upcoming published events are displayed.', 'promotix-event-tickets' ); ?></td></tr>
				<tr><th scope="row"><label for="ptx-calendar-action"><?php esc_html_e( 'Ticket button destination', 'promotix-event-tickets' ); ?></label></th><td><select id="ptx-calendar-action" name="promotix_embed_settings[calendar_action]"><option value="modal" <?php selected( $s['calendar_action'], 'modal' ); ?>><?php esc_html_e( 'Checkout popup — stay on this website', 'promotix-event-tickets' ); ?></option><option value="link" <?php selected( $s['calendar_action'], 'link' ); ?>><?php esc_html_e( 'Checkout page — open a new tab', 'promotix-event-tickets' ); ?></option><option value="event" <?php selected( $s['calendar_action'], 'event' ); ?>><?php esc_html_e( 'Event details page — open a new tab', 'promotix-event-tickets' ); ?></option></select><p class="description"><?php esc_html_e( 'Event details shows the description, venue and schedule before the attendee chooses Buy tickets. Individual calendar blocks may override this setting.', 'promotix-event-tickets' ); ?></p></td></tr>
				<tr><th scope="row"><label for="ptx-calendar-columns"><?php esc_html_e( 'Desktop columns', 'promotix-event-tickets' ); ?></label></th><td><input type="number" min="1" max="4" id="ptx-calendar-columns" name="promotix_embed_settings[calendar_columns]" value="<?php echo esc_attr( $s['calendar_columns'] ); ?>"></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Event images', 'promotix-event-tickets' ); ?></th><td><label><input type="checkbox" name="promotix_embed_settings[show_images]" value="1" <?php checked( $s['show_images'], 1 ); ?>> <?php esc_html_e( 'Show event images when PromoTix supplies them', 'promotix-event-tickets' ); ?></label></td></tr>
				</table>
				<?php submit_button(); ?>
			</form>
			<h2><?php esc_html_e( 'Shortcodes', 'promotix-event-tickets' ); ?></h2>
			<p><code>[promotix_calendar]</code> &nbsp; <code>[promotix_checkout mode="modal"]</code> <?php esc_html_e( '(uses Featured checkout event)', 'promotix-event-tickets' ); ?> &nbsp; <code>[promotix_checkout event="event-id" mode="inline"]</code></p>
		</div>
		<?php
	}

	public function connect(): void {
		$this->require_admin_action( 'promotix_embed_connect' );
		$state = bin2hex( random_bytes( 32 ) );
		$verifier = rtrim( strtr( base64_encode( random_bytes( 48 ) ), '+/', '-_' ), '=' );
		$challenge = rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' );
		$redirect_uri = add_query_arg( array( 'action' => 'promotix_embed_callback', 'promotix_popup' => '1' ), admin_url( 'admin-post.php' ) );
		set_transient( 'promotix_embed_oauth_' . get_current_user_id(), array( 'state' => $state, 'verifier' => $verifier, 'redirect_uri' => $redirect_uri, 'environment' => 'production' ), 10 * MINUTE_IN_SECONDS );
		$gateway = 'https://cmsauth.promotix.com/connect';
		// add_query_arg does not encode newly supplied values. The nested callback
		// includes its own query string, which must survive as one parameter.
		$gateway_host = (string) wp_parse_url( $gateway, PHP_URL_HOST );
		add_filter( 'allowed_redirect_hosts', static function ( array $hosts ) use ( $gateway_host ): array {
			$hosts[] = $gateway_host;
			return array_values( array_unique( $hosts ) );
		} );
		wp_safe_redirect( add_query_arg( array( 'integration' => 'wordpress', 'redirect_uri' => rawurlencode( $redirect_uri ), 'state' => $state, 'code_challenge' => $challenge, 'code_challenge_method' => 'S256', 'scope' => 'events:read' ), $gateway ) );
		exit;
	}

	public function connection_callback(): void {
		if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'You are not allowed to manage this connection.', 'promotix-event-tickets' ), 403 );
		$pending = get_transient( 'promotix_embed_oauth_' . get_current_user_id() );
		// OAuth state is the CSRF protection for this external callback.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$state = sanitize_text_field( wp_unslash( $_GET['state'] ?? '' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$code = sanitize_text_field( wp_unslash( $_GET['code'] ?? '' ) );
		if ( ! is_array( $pending ) || ! hash_equals( (string) $pending['state'], $state ) || ! $code ) $this->redirect_status( 'connection_failed' );
		delete_transient( 'promotix_embed_oauth_' . get_current_user_id() );
		if ( 'production' !== ( $pending['environment'] ?? '' ) ) $this->redirect_status( 'connection_failed' );
		$gateway = 'https://cmsauth.promotix.com/token';
		$response = wp_safe_remote_post( $gateway, array( 'headers' => array( 'Accept' => 'application/json', 'Content-Type' => 'application/json' ), 'body' => wp_json_encode( array( 'code' => $code, 'code_verifier' => $pending['verifier'], 'redirect_uri' => $pending['redirect_uri'], 'integration' => 'wordpress' ) ), 'timeout' => 20, 'redirection' => 0 ) );
		$json = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );
		$token = is_array( $json ) ? (string) ( $json['access_token'] ?? '' ) : '';
		$user_id = is_array( $json['organizer'] ?? null ) ? (string) ( $json['organizer']['id'] ?? '' ) : '';
		if ( ! $token || ! $user_id || ! PromoTix_Embed_Secrets::save( $token, $user_id, 'production', 'cms_gateway' ) ) $this->redirect_status( 'connection_failed' );
		// Replace any prior organizer catalog before serving visitor embeds again.
		self::clear_cached_catalog();
		$this->sync_event_snapshot();
		$this->redirect_status( 'connected' );
	}

	public function disconnect(): void {
		$this->require_admin_action( 'promotix_embed_disconnect' );
		$connection = PromoTix_Embed_Secrets::load();
		if ( $connection && 'cms_gateway' === ( $connection['auth_mode'] ?? '' ) ) ( new PromoTix_Embed_API() )->revoke_gateway( $connection['token'] );
		PromoTix_Embed_Secrets::delete();
		// Drop cached catalog so calendar/checkout stop serving prior organizer events.
		// Appearance settings and block/shortcode layout on pages are left intact.
		self::clear_cached_catalog();
		$this->redirect_status( 'disconnected' );
	}

	public function refresh_events(): void {
		$this->require_admin_action( 'promotix_embed_refresh' );
		delete_transient( 'promotix_embed_events_' . get_current_blog_id() );
		$this->redirect_status( $this->sync_event_snapshot() ? 'refreshed' : 'refresh_failed' );
	}

	public function sync_event_snapshot(): bool {
		$connection = PromoTix_Embed_Secrets::load();
		if ( ! $connection ) {
			self::clear_cached_catalog();
			return false;
		}
		$captured = self::connection_identity( $connection );
		$api = new PromoTix_Embed_API();
		$events = 'cms_gateway' === ( $connection['auth_mode'] ?? '' ) ? $api->gateway_events( $connection['token'] ) : $api->events( $connection['token'], $connection['user_id'] );
		if ( is_wp_error( $events ) ) return false;
		// Empty organizers intentionally overwrite the prior catalog when the connection is unchanged.
		return self::commit_event_snapshot( $captured, is_array( $events ) ? $events : array() );
	}

	/**
	 * Identity captured when a refresh starts so a later disconnect/swap cannot inherit the write.
	 *
	 * @param array<string, string> $connection
	 * @return array{user_id:string,environment:string,auth_mode:string,token:string}
	 */
	public static function connection_identity( array $connection ): array {
		return array(
			'user_id' => (string) ( $connection['user_id'] ?? '' ),
			'environment' => (string) ( $connection['environment'] ?? '' ),
			'auth_mode' => (string) ( $connection['auth_mode'] ?? '' ),
			'token' => (string) ( $connection['token'] ?? '' ),
		);
	}

	/**
	 * @param array<string, string>|null $left
	 * @param array<string, string>|null $right
	 */
	public static function connections_match( ?array $left, ?array $right ): bool {
		if ( ! $left || ! $right ) return false;
		return hash_equals( (string) ( $left['user_id'] ?? '' ), (string) ( $right['user_id'] ?? '' ) )
			&& hash_equals( (string) ( $left['token'] ?? '' ), (string) ( $right['token'] ?? '' ) )
			&& (string) ( $left['environment'] ?? '' ) === (string) ( $right['environment'] ?? '' )
			&& (string) ( $left['auth_mode'] ?? '' ) === (string) ( $right['auth_mode'] ?? '' );
	}

	/**
	 * Persist a fetched catalog only while the captured organizer connection is still active.
	 * Binds the snapshot to that organizer so visitor embeds cannot keep serving a swapped account.
	 *
	 * @param array{user_id:string,environment:string,auth_mode:string,token:string} $captured
	 * @param array<int, array<string, mixed>> $events
	 */
	public static function commit_event_snapshot( array $captured, array $events ): bool {
		$current = PromoTix_Embed_Secrets::load();
		if ( ! self::connections_match( $captured, $current ? self::connection_identity( $current ) : null ) ) {
			return false;
		}
		update_option(
			'promotix_embed_event_snapshot',
			array(
				'updated_at' => time(),
				'environment' => $current['environment'],
				'user_id' => $current['user_id'],
				'events' => $events,
			),
			false
		);
		set_transient( 'promotix_embed_events_' . get_current_blog_id(), array( 'user_id' => $current['user_id'], 'events' => $events ), 10 * MINUTE_IN_SECONDS );
		return true;
	}

	/**
	 * Remove persisted and transient event catalogs without touching appearance settings.
	 */
	public static function clear_cached_catalog(): void {
		delete_option( 'promotix_embed_event_snapshot' );
		delete_transient( 'promotix_embed_events_' . get_current_blog_id() );
		delete_transient( 'promotix_embed_sync_queued' );
		wp_clear_scheduled_hook( 'promotix_embed_sync_events_soon' );
	}

	/**
	 * @param mixed $snapshot
	 * @return array<string, true>
	 */
	public static function authorized_event_ids( mixed $snapshot = null ): array {
		if ( null === $snapshot ) {
			$snapshot = get_option( 'promotix_embed_event_snapshot', array() );
		}
		$ids = array();
		foreach ( self::snapshot_events( $snapshot ) as $event ) {
			$id = self::sanitize_event_id( $event['id'] ?? '' );
			if ( $id ) {
				$ids[ $id ] = true;
			}
		}
		return $ids;
	}

	/**
	 * Visitor checkout may only use event IDs present in the connected organizer catalog.
	 *
	 * @param array<string, true> $authorized_ids
	 */
	public static function can_serve_event( string $event_id, bool $connected, array $authorized_ids ): bool {
		$event_id = self::sanitize_event_id( $event_id );
		return $connected && '' !== $event_id && isset( $authorized_ids[ $event_id ] );
	}

	private function get_cached_events( array $connection ): array|WP_Error {
		$key = 'promotix_embed_events_' . get_current_blog_id();
		$cached = get_transient( $key );
		if ( is_array( $cached ) && ( $cached['user_id'] ?? '' ) === $connection['user_id'] && is_array( $cached['events'] ?? null ) ) return $cached['events'];
		$api = new PromoTix_Embed_API();
		$events = 'cms_gateway' === ( $connection['auth_mode'] ?? '' ) ? $api->gateway_events( $connection['token'] ) : $api->events( $connection['token'], $connection['user_id'] );
		if ( ! is_wp_error( $events ) ) set_transient( $key, array( 'user_id' => $connection['user_id'], 'events' => $events ), 5 * MINUTE_IN_SECONDS );
		return $events;
	}

	private function require_admin_action( string $nonce ): void {
		if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'You are not allowed to manage this connection.', 'promotix-event-tickets' ), 403 );
		check_admin_referer( $nonce );
	}

	private function redirect_status( string $status ): void {
		$target = add_query_arg( array( 'page' => 'promotix-embed', 'promotix_status' => $status ), admin_url( 'options-general.php' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Presentation flag after validated admin action or OAuth state.
		if ( '1' === sanitize_text_field( wp_unslash( $_GET['promotix_popup'] ?? '' ) ) ) {
			nocache_headers();
			wp_enqueue_script( 'promotix-embed-connection' );
			?>
			<!doctype html>
			<html <?php language_attributes(); ?>>
			<head>
				<meta charset="<?php bloginfo( 'charset' ); ?>">
				<meta name="viewport" content="width=device-width">
				<title><?php esc_html_e( 'Returning to WordPress', 'promotix-event-tickets' ); ?></title>
			</head>
			<body>
				<p><?php esc_html_e( 'PromoTix has finished. You can close this window or return to WordPress.', 'promotix-event-tickets' ); ?></p>
				<a href="<?php echo esc_url( $target ); ?>" data-promotix-connect-return><?php esc_html_e( 'Return to PromoTix settings', 'promotix-event-tickets' ); ?></a>
				<?php wp_print_scripts( 'promotix-embed-connection' ); ?>
			</body>
			</html>
			<?php
			exit;
		}
		wp_safe_redirect( $target );
		exit;
	}

	private function status_message( string $status ): string {
		$message = array( 'connected' => __( 'PromoTix connected and events are ready to select in each Checkout block.', 'promotix-event-tickets' ), 'disconnected' => __( 'PromoTix disconnected. Event calendar and checkout embeds are hidden until you connect again.', 'promotix-event-tickets' ), 'refreshed' => __( 'The event calendar was refreshed from PromoTix.', 'promotix-event-tickets' ), 'refresh_failed' => __( 'PromoTix could not refresh right now. Visitors will continue seeing the last successful event calendar while this site stays connected.', 'promotix-event-tickets' ), 'connection_failed' => __( 'PromoTix could not authorize this site.', 'promotix-event-tickets' ) )[ $status ] ?? __( 'The request could not be completed.', 'promotix-event-tickets' );
		if ( 'connection_failed' === $status ) {
			$key = 'promotix_embed_connection_error_' . get_current_user_id();
			$detail = sanitize_text_field( (string) get_transient( $key ) );
			delete_transient( $key );
			/* translators: %s: Error detail returned by PromoTix. */
			if ( $detail ) $message .= ' ' . sprintf( __( 'PromoTix response: %s', 'promotix-event-tickets' ), $detail );
		}
		return $message;
	}

	public function shortcode( array|string $attributes = array() ): string {
		return $this->render( shortcode_atts( array( 'event' => '', 'event_id' => '', 'mode' => 'inline', 'button_label' => '', 'height' => 0 ), $attributes, 'promotix_checkout' ) );
	}

	public function render_block( array $attributes ): string {
		return $this->render( $attributes );
	}

	public function calendar_shortcode( array|string $attributes = array() ): string {
		return $this->render_calendar( shortcode_atts( array( 'scope' => '', 'columns' => 0, 'action' => '', 'view' => '' ), $attributes, 'promotix_calendar' ) );
	}

	public function render_calendar_block( array $attributes ): string {
		return $this->render_calendar( $attributes );
	}

	public function render_calendar( array $attributes = array() ): string {
		$s = wp_parse_args( get_option( 'promotix_embed_settings', array() ), self::defaults() );
		if ( ! PromoTix_Embed_Secrets::load() ) {
			return current_user_can( 'edit_posts' ) ? '<p class="promotix-embed-notice">' . esc_html__( 'Connect PromoTix in Settings → PromoTix to show the event calendar.', 'promotix-event-tickets' ) . '</p>' : '';
		}
		$snapshot = get_option( 'promotix_embed_event_snapshot', array() );
		$this->queue_stale_sync( $snapshot );
		$events = self::snapshot_events( $snapshot );
		$action = in_array( $attributes['action'] ?? '', array( 'modal', 'link', 'event' ), true ) ? $attributes['action'] : $s['calendar_action'];
		$columns = min( 4, max( 1, absint( $attributes['columns'] ?? 0 ) ?: absint( $s['calendar_columns'] ) ) );
		$today = current_datetime()->setTime( 0, 0 )->getTimestamp();
		$events = self::select_upcoming_events( $events, $today );
		if ( ! $events ) return current_user_can( 'edit_posts' ) ? '<p class="promotix-embed-notice">' . esc_html__( 'No PromoTix events are available yet. Connect or refresh in Settings → PromoTix.', 'promotix-event-tickets' ) . '</p>' : '';
		wp_enqueue_style( 'promotix-embed' );
		if ( 'modal' === $action ) wp_enqueue_script( 'promotix-embed' );
		wp_enqueue_script( 'promotix-month', PROMOTIX_EMBED_URL . 'assets/calendar.js', array(), self::asset_version( 'assets/calendar.js' ), true );
		$style = self::brand_style( $s ) . ';--promotix-columns:' . $columns;
		$view = in_array( $attributes['view'] ?? '', array( 'cards', 'month' ), true ) ? $attributes['view'] : ( $s['calendar_view'] ?? 'cards' );
		$html = '<section class="promotix-calendar" data-view="' . esc_attr( $view ) . '" data-today="' . esc_attr( current_datetime()->format( 'Y-m-d' ) ) . '" style="' . $style . '" aria-label="' . esc_attr( $s['calendar_heading'] ) . '"><h2 class="promotix-calendar__heading">' . esc_html( $s['calendar_heading'] ) . '</h2><ol class="promotix-calendar__grid">';
		foreach ( $events as $event ) {
			if ( empty( $event['id'] ) || empty( $event['title'] ) ) continue;
			$url = self::checkout_url_for_event( $event['id'], 'production' );
			if ( 'event' === $action ) $url = str_replace( '/trade/select-tickets/', '/events/details/', strtok( $url, '?' ) );
			if ( 'link' === $action ) $url = strtok( $url, '?' );
			$html .= '<li class="promotix-calendar__item" data-occurrences="' . esc_attr( wp_json_encode( $event['occurrences'] ?? array() ) ) . '"><article class="promotix-calendar__card">';
			if ( ! empty( $s['show_images'] ) && ! empty( $event['image'] ) ) $html .= '<img class="promotix-calendar__image" src="' . esc_url( $event['image'] ) . '" alt="" loading="lazy">';
			$html .= '<div class="promotix-calendar__content"><h3>' . esc_html( $event['title'] ) . '</h3>';
			if ( ! empty( $event['date'] ) ) $html .= '<p class="promotix-calendar__date"><time' . ( ! empty( $event['timestamp'] ) ? ' datetime="' . esc_attr( gmdate( 'c', (int) $event['timestamp'] ) ) . '"' : '' ) . '>' . esc_html( $event['date'] ) . '</time></p>';
			if ( ! empty( $event['venue'] ) ) $html .= '<p class="promotix-calendar__venue">' . esc_html( $event['venue'] ) . '</p>';
			if ( in_array( $action, array( 'link', 'event' ), true ) ) {
				$html .= '<a class="promotix-embed__button" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $s['button_label'] ) . '</a>';
			} else {
				$id = wp_unique_id( 'promotix-event-' );
				/* translators: %s: Event title. */
				$checkout_title = sprintf( __( 'Checkout for %s', 'promotix-event-tickets' ), $event['title'] );
				$html .= '<button class="promotix-embed__button" type="button" data-promotix-open="' . esc_attr( $id ) . '">' . esc_html( $s['button_label'] ) . '</button><dialog class="promotix-embed__dialog" id="' . esc_attr( $id ) . '"><button class="promotix-embed__close" type="button" data-promotix-close aria-label="' . esc_attr__( 'Close checkout', 'promotix-event-tickets' ) . '">&times;</button>' . self::iframe( $url, $checkout_title, (int) $s['height'], true ) . '<p class="promotix-embed__fallback"><a href="' . esc_url( self::checkout_link_url( $url ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Open secure checkout in a new page', 'promotix-event-tickets' ) . '</a></p></dialog>';
			}
			$html .= '</div></article></li>';
		}
		return $html . '</ol></section>';
	}

	public function render( array $attributes = array() ): string {
		$s = wp_parse_args( get_option( 'promotix_embed_settings', array() ), self::defaults() );
		$connection = PromoTix_Embed_Secrets::load();
		if ( ! $connection ) {
			return current_user_can( 'edit_posts' ) ? '<p class="promotix-embed-notice">' . esc_html__( 'Connect PromoTix in Settings → PromoTix to show checkout.', 'promotix-event-tickets' ) . '</p>' : '';
		}
		$event_id = self::sanitize_event_id( $attributes['eventId'] ?? $attributes['event'] ?? $attributes['event_id'] ?? '' );
		if ( ! $event_id ) {
			$event_id = self::sanitize_event_id( $s['event_id'] ?? '' );
		}
		$snapshot = get_option( 'promotix_embed_event_snapshot', array() );
		$this->queue_stale_sync( $snapshot );
		$authorized = self::authorized_event_ids( $snapshot );
		if ( ! self::can_serve_event( $event_id, true, $authorized ) ) {
			return current_user_can( 'edit_posts' ) ? '<p class="promotix-embed-notice">' . esc_html__( 'Choose a PromoTix event for this Checkout block or shortcode.', 'promotix-event-tickets' ) . '</p>' : '';
		}
		$url = self::checkout_url_for_event( $event_id, 'production' );
		if ( ! self::is_allowed_checkout_url( $url, 'production' ) ) {
			return current_user_can( 'edit_posts' ) ? '<p class="promotix-embed-notice">' . esc_html__( 'Choose a PromoTix event for this Checkout block or shortcode.', 'promotix-event-tickets' ) . '</p>' : '';
		}

		$mode = in_array( $attributes['mode'] ?? 'inline', array( 'inline', 'modal', 'link' ), true ) ? $attributes['mode'] : 'inline';
		$attribute_label = $attributes['buttonLabel'] ?? $attributes['button_label'] ?? '';
		$label = sanitize_text_field( '' !== trim( (string) $attribute_label ) ? $attribute_label : $s['button_label'] );
		$attribute_height = absint( $attributes['height'] ?? 0 );
		$height = min( 2400, max( 320, $attribute_height ?: absint( $s['height'] ) ) );
		$event_title = self::event_title( $event_id, self::snapshot_events( $snapshot ) );
		/* translators: %s: Event title. */
		$title = $event_title ? sprintf( __( 'Checkout for %s', 'promotix-event-tickets' ), $event_title ) : __( 'PromoTix checkout', 'promotix-event-tickets' );
		$style = self::brand_style( $s );
		wp_enqueue_style( 'promotix-embed' );

		if ( 'link' === $mode ) {
			return '<a class="promotix-embed__button" style="' . $style . '" href="' . esc_url( self::checkout_link_url( $url ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $label ) . '</a>';
		}
		if ( 'modal' === $mode ) {
			wp_enqueue_script( 'promotix-embed' );
			$id = wp_unique_id( 'promotix-checkout-' );
			return '<div class="promotix-embed" style="' . $style . '"><button class="promotix-embed__button" type="button" data-promotix-open="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</button><dialog class="promotix-embed__dialog" id="' . esc_attr( $id ) . '"><button class="promotix-embed__close" type="button" data-promotix-close aria-label="' . esc_attr__( 'Close checkout', 'promotix-event-tickets' ) . '">&times;</button>' . self::iframe( $url, $title, $height, true ) . '<p class="promotix-embed__fallback"><a href="' . esc_url( self::checkout_link_url( $url ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Open secure checkout in a new page', 'promotix-event-tickets' ) . '</a></p></dialog></div>';
		}
		return '<div class="promotix-embed" style="' . $style . '">' . self::iframe( $url, $title, $height, false ) . '<p class="promotix-embed__fallback"><a href="' . esc_url( self::checkout_link_url( $url ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Having trouble? Open the secure checkout.', 'promotix-event-tickets' ) . '</a></p></div>';
	}

	private static function iframe( string $url, string $title, int $height, bool $lazy ): string {
		return $lazy
			? sprintf( '<iframe class="promotix-embed__frame" data-promotix-src="%s" src="about:blank" title="%s" height="%d" scrolling="yes" loading="lazy" referrerpolicy="strict-origin-when-cross-origin" allow="payment *"></iframe>', esc_url( $url ), esc_attr( $title ), $height )
			: sprintf( '<iframe class="promotix-embed__frame" src="%s" title="%s" height="%d" scrolling="yes" loading="lazy" referrerpolicy="strict-origin-when-cross-origin" allow="payment *"></iframe>', esc_url( $url ), esc_attr( $title ), $height );
	}

	public static function extract_checkout_url( string $input ): string {
		$input = trim( wp_unslash( $input ) );
		if ( preg_match( '/<iframe\b[^>]*\bsrc\s*=\s*(["\x27])([^"\x27]+)\1/i', $input, $m ) ) $input = html_entity_decode( $m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return esc_url_raw( $input, array( 'https' ) );
	}

	public static function is_allowed_checkout_url( string $url, string $environment ): bool {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || ( $parts['scheme'] ?? '' ) !== 'https' || ! empty( $parts['user'] ) || ! empty( $parts['pass'] ) ) return false;
		$host = strtolower( $parts['host'] ?? '' );
		$canonical = self::canonical_checkout_hosts( $environment );
		$filtered = apply_filters( 'promotix_embed_allowed_hosts', $canonical, $environment );
		$allowed = array();
		foreach ( is_array( $filtered ) ? $filtered : array() as $candidate ) {
			$candidate = strtolower( (string) $candidate );
			if ( in_array( $candidate, $canonical, true ) ) $allowed[] = $candidate;
		}
		if ( ! in_array( $host, $allowed, true ) ) return false;
		parse_str( $parts['query'] ?? '', $query );
		foreach ( array_keys( $query ) as $key ) if ( preg_match( '/^(access_token|auth|authorization|bearer|code|credential|jwt|password|refresh_token|secret|token)$/i', (string) $key ) ) return false;
		return true;
	}

	public static function canonical_checkout_hosts( string $environment ): array {
		return 'production' === $environment ? array( 'app.promotix.com' ) : array();
	}

	/**
	 * Live events stay visible when a later occurrence is still upcoming.
	 * Draft and completed events stay hidden. A live event with no date stays visible.
	 *
	 * @param array<int, array<string, mixed>> $events
	 * @return array<int, array<string, mixed>>
	 */
	public static function select_upcoming_events( array $events, int $today ): array {
		$out = array();
		foreach ( $events as $event ) {
			if ( ! is_array( $event ) ) continue;
			if ( 'live' !== strtolower( trim( (string) ( $event['status'] ?? '' ) ) ) ) continue;
			$occurrences = is_array( $event['occurrences'] ?? null ) ? $event['occurrences'] : array();
			if ( $occurrences ) {
				foreach ( $occurrences as $row ) {
					if ( ! is_array( $row ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', (string) ( $row['date'] ?? '' ), $match ) ) continue;
					$stamp = strtotime( sprintf( '%04d-%02d-%02d 00:00:00', (int) $match[1], (int) $match[2], (int) $match[3] ) );
					if ( false !== $stamp && $stamp >= $today ) {
						$out[] = $event;
						break;
					}
				}
				continue;
			}
			$timestamp = (int) ( $event['timestamp'] ?? 0 );
			if ( 0 === $timestamp || $timestamp >= $today ) $out[] = $event;
		}
		return $out;
	}

	public static function checkout_url_for_event( string $event_id, string $environment ): string {
		if ( 'production' !== $environment ) return '';
		return 'https://app.promotix.com/trade/select-tickets/' . rawurlencode( $event_id ) . '?embedded_to_iframe=true';
	}

	private static function asset_version( string $relative ): string {
		$path = PROMOTIX_EMBED_DIR . ltrim( $relative, '/' );
		$stamp = is_readable( $path ) ? (string) filemtime( $path ) : '0';
		return PROMOTIX_EMBED_VERSION . '.' . $stamp;
	}

	public static function checkout_link_url( string $url ): string {
		$hosted = strtok( $url, '?' );
		return is_string( $hosted ) && '' !== $hosted ? $hosted : $url;
	}

	public static function event_options(): array {
		if ( ! PromoTix_Embed_Secrets::load() ) {
			return array();
		}
		$snapshot = get_option( 'promotix_embed_event_snapshot', array() );
		$events = self::snapshot_events( $snapshot );
		$options = array();
		foreach ( $events as $event ) {
			$id = self::sanitize_event_id( $event['id'] ?? '' );
			$title = sanitize_text_field( (string) ( $event['title'] ?? '' ) );
			if ( $id && $title ) {
				$options[ $id ] = $title;
			}
		}
		return $options;
	}

	public static function sanitize_event_id( mixed $event_id ): string {
		$event_id = sanitize_text_field( (string) $event_id );
		return preg_match( '/^[A-Za-z0-9][A-Za-z0-9_-]{1,199}$/', $event_id ) ? $event_id : '';
	}

	private static function event_title( string $event_id, array $events ): string {
		foreach ( $events as $event ) {
			if ( self::sanitize_event_id( $event['id'] ?? '' ) === $event_id ) return sanitize_text_field( (string) ( $event['title'] ?? '' ) );
		}
		return '';
	}

	private static function snapshot_events( mixed $snapshot ): array {
		if ( ! is_array( $snapshot ) || empty( $snapshot['updated_at'] ) || 'production' !== ( $snapshot['environment'] ?? '' ) ) return array();
		$connection = PromoTix_Embed_Secrets::load();
		if ( ! $connection ) return array();
		// New writes bind user_id. Legacy production snapshots without it remain readable after upgrade.
		$bound = sanitize_text_field( (string) ( $snapshot['user_id'] ?? '' ) );
		if ( '' !== $bound && $bound !== (string) $connection['user_id'] ) return array();
		return is_array( $snapshot['events'] ?? null ) ? $snapshot['events'] : array();
	}

	private static function sanitize_font_family( mixed $font ): string {
		$font = sanitize_text_field( (string) $font );
		return preg_match( '/^[A-Za-z0-9 ,"\x27-]{1,160}$/', $font ) ? $font : 'inherit';
	}

	private static function brand_style( array $settings ): string {
		$hex = sanitize_hex_color( $settings['accent_color'] ?? '' ) ?: '#ff6900';
		$red = hexdec( substr( $hex, 1, 2 ) );
		$green = hexdec( substr( $hex, 3, 2 ) );
		$blue = hexdec( substr( $hex, 5, 2 ) );
		$contrast = ( ( $red * 299 + $green * 587 + $blue * 114 ) / 1000 ) >= 150 ? '#111111' : '#ffffff';
		$size = array( 'small' => '.875rem', 'medium' => '1rem', 'large' => '1.25rem' )[ $settings['button_size'] ?? 'medium' ] ?? '1rem';
		$radius = array( 'square' => '0', 'rounded' => '.45rem', 'pill' => '999px' )[ $settings['button_shape'] ?? 'rounded' ] ?? '.45rem';
		return '--promotix-accent:' . esc_attr( $hex ) . ';--promotix-contrast:' . $contrast . ';--promotix-font:' . esc_attr( $settings['font_family'] ) . ';--promotix-button-size:' . $size . ';--promotix-button-radius:' . $radius;
	}

	private static function defaults(): array {
		return array( 'environment' => 'production', 'event_id' => '', 'checkout_url' => '', 'event_label' => '', 'button_label' => __( 'Buy tickets', 'promotix-event-tickets' ), 'accent_color' => '#ff6900', 'font_family' => 'inherit', 'height' => 760, 'calendar_heading' => __( 'Upcoming events', 'promotix-event-tickets' ), 'calendar_scope' => 'upcoming', 'calendar_action' => 'modal', 'calendar_columns' => 3, 'show_images' => 1 );
	}
}
