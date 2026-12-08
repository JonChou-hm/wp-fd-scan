<?php
/**
 * Settings screen.
 *
 * @package Jmwsh
 * @since   1.0.0
 */

namespace Jmwsh;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the administrator interface.
 *
 * @since 1.0.0
 */
class Admin {

	/**
	 * Adds the settings page under Settings.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function menu(): void {
		add_options_page(
			__( 'Website Security', 'jm-website-security-hardening' ),
			__( 'Website Security', 'jm-website-security-hardening' ),
			'manage_options',
			'jmwsh-website-security',
			array( self::class, 'render' )
		);
	}

	/**
	 * Loads styles and the small helper script on this screen only.
	 *
	 * @since 1.0.0
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public static function assets( $hook ): void {
		if ( 'settings_page_jmwsh-website-security' !== $hook ) {
			return;
		}

		$style_path  = plugin_dir_path( FILE ) . 'assets/css/admin.css';
		$script_path = plugin_dir_path( FILE ) . 'assets/js/admin.js';
		$style_ver  = is_readable( $style_path ) ? (string) filemtime( $style_path ) : VERSION;
		$script_ver = is_readable( $script_path ) ? (string) filemtime( $script_path ) : VERSION;

		wp_enqueue_style(
			'jmwsh-admin',
			plugins_url( 'assets/css/admin.css', FILE ),
			array(),
			$style_ver
		);

		wp_enqueue_script(
			'jmwsh-admin',
			plugins_url( 'assets/js/admin.js', FILE ),
			array(),
			$script_ver,
			true
		);

		wp_add_inline_script(
			'jmwsh-admin',
			'window.jmwshAdmin = ' . wp_json_encode(
				array(
					'presets'       => Settings::presets_for_script(),
					'strictConfirm' => __( 'Strict answers block code written directly in the page. The site, the dashboard, and the login screen can stop working until you change the answers. Continue?', 'jm-website-security-hardening' ),
					'filled'        => __( 'The form is filled. Review it, then save.', 'jm-website-security-hardening' ),
					'scanNonce'     => wp_create_nonce( 'jmwsh_scan' ),
					'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
					'scan'          => array(
						'pause'    => __( 'Pause', 'jm-website-security-hardening' ),
						'resume'   => __( 'Resume', 'jm-website-security-hardening' ),
						'none'     => __( 'There is nothing published to visit.', 'jm-website-security-hardening' ),
						'failed'   => __( 'The visit could not start. Reload this screen and try again.', 'jm-website-security-hardening' ),
						'done'     => __( 'Finished.', 'jm-website-security-hardening' ),
						'stopped'  => __( 'Stopped.', 'jm-website-security-hardening' ),
						'paused'   => __( 'Paused.', 'jm-website-security-hardening' ),
						/* translators: 1: current visit number, 2: total visits. */
						'progress' => __( 'Visiting %1$d of %2$d.', 'jm-website-security-hardening' ),
						'added'    => __( 'Added. Save to keep it.', 'jm-website-security-hardening' ),
					),
				),
				JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
			) . ';',
			'before'
		);
	}

	/**
	 * Adds a settings link on the plugins screen.
	 *
	 * @since 1.0.0
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public static function links( array $links ): array {
		$url = admin_url( 'options-general.php?page=jmwsh-website-security' );

		array_unshift(
			$links,
			'<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'jm-website-security-hardening' ) . '</a>'
		);

		return $links;
	}

	/**
	 * Points a new administrator to the settings screen once.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( $screen && 'settings_page_jmwsh-website-security' === $screen->id ) {
			return;
		}

		if ( get_user_meta( get_current_user_id(), 'jmwsh_seen_settings', true ) ) {
			return;
		}

		$url = admin_url( 'options-general.php?page=jmwsh-website-security' );

		echo '<div class="notice notice-info"><p>';
		esc_html_e( 'Choose what this site is allowed to do.', 'jm-website-security-hardening' );
		echo ' <a href="' . esc_url( $url ) . '">';
		esc_html_e( 'Open website security.', 'jm-website-security-hardening' );
		echo '</a></p></div>';
	}

	/**
	 * Prints the settings screen.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( ! get_user_meta( get_current_user_id(), 'jmwsh_seen_settings', true ) ) {
			update_user_meta( get_current_user_id(), 'jmwsh_seen_settings', '1' );
		}

		$settings = Settings::get();

		echo '<div class="wrap jmwsh-wrap">';
		echo '<h1>' . esc_html__( 'Website Security', 'jm-website-security-hardening' ) . '</h1>';
		echo '<p class="description">';
		printf(
			/* translators: %s: plugin version number. */
			esc_html__( 'Plugin version %s.', 'jm-website-security-hardening' ),
			esc_html( VERSION )
		);
		echo '</p>';
		echo '<p class="jmwsh-intro">';
		esc_html_e( 'Decide what this website is allowed to do. You do not need to know how security headers work. Answer the questions, save, and the site will send the matching rules to the browser.', 'jm-website-security-hardening' );
		echo '</p>';

		settings_errors( OPTION );

		if ( htaccess_debug_enabled() ) {
			self::render_htaccess_status( $settings );
		}

		echo '<form action="' . esc_url( admin_url( 'options.php' ) ) . '" method="post">';
		settings_fields( 'jmwsh' );

		self::render_switch( $settings );
		self::render_resources( $settings );
		self::render_embedding( $settings );
		self::render_downloads( $settings );
		self::render_browser( $settings );
		self::render_preview( $settings );

		submit_button( __( 'Save rules', 'jm-website-security-hardening' ) );
		echo '</form>';

		self::render_reports();

		if ( htaccess_debug_enabled() ) {
			self::render_htaccess_debug();
		}

		echo '</div>';
	}

	/**
	 * Handles the .htaccess debug write button.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function handle_htaccess_debug(): void {
		if ( ! htaccess_debug_enabled() || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Forbidden.', 'jm-website-security-hardening' ) );
		}

		check_admin_referer( 'jmwsh_htaccess_debug' );

		$force_site = isset( $_POST['jmwsh_force_site'] ) && '1' === (string) wp_unslash( $_POST['jmwsh_force_site'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compared to literal "1" after unslash.

		$log = Hotlink::debug_write( $force_site );
		set_transient( 'jmwsh_htaccess_debug_log', $log, HOUR_IN_SECONDS );

		wp_safe_redirect( admin_url( 'options-general.php?page=jmwsh-website-security&jmwsh_debug=1#jmwsh-htaccess-debug' ) );
		exit;
	}

	/**
	 * Prints the on/off controls.
	 *
	 * @since 1.0.0
	 *
	 * @param array $settings Current settings.
	 * @return void
	 */
	private static function render_switch( array $settings ): void {
		echo '<div class="jmwsh-card">';
		echo '<h2>' . esc_html__( 'Protection', 'jm-website-security-hardening' ) . '</h2>';

		echo '<p><label><input type="checkbox" name="' . esc_attr( OPTION ) . '[enabled]" value="1" data-jmwsh-path="enabled" ';
		checked( ! empty( $settings['enabled'] ) );
		echo '> ';
		esc_html_e( 'Apply these rules', 'jm-website-security-hardening' );
		echo '</label></p>';

		echo '<p><label for="jmwsh-enforcement"><strong>';
		esc_html_e( 'When something is not allowed', 'jm-website-security-hardening' );
		echo '</strong></label><br>';
		echo '<select id="jmwsh-enforcement" name="' . esc_attr( OPTION ) . '[enforcement]" data-jmwsh-path="enforcement">';
		self::option_tag( 'report-only', __( 'Allow it, and keep a note', 'jm-website-security-hardening' ), $settings['enforcement'] );
		self::option_tag( 'enforce', __( 'Block it', 'jm-website-security-hardening' ), $settings['enforcement'] );
		echo '</select></p>';
		echo '<p class="description">';
		esc_html_e( 'Start with a note. Browse the site, then read the log at the bottom of this page. Switch to blocking when the log looks right. This choice applies to what the site loads. The other protections below apply as soon as you turn protection on.', 'jm-website-security-hardening' );
		echo '</p>';

		echo '<p><label><input type="checkbox" name="' . esc_attr( OPTION ) . '[reporting]" value="1" data-jmwsh-path="reporting" ';
		checked( ! empty( $settings['reporting'] ) );
		echo '> ';
		esc_html_e( 'Keep a note when a rule matches.', 'jm-website-security-hardening' );
		echo '</label></p>';

		echo '<p><label for="jmwsh-preset"><strong>';
		esc_html_e( 'Starting point', 'jm-website-security-hardening' );
		echo '</strong></label><br>';
		// No name attribute: applying a starting point only fills the form via JS.
		// A named select would resubmit on every save and wipe answers such as downloads.
		echo '<select id="jmwsh-preset">';
		self::option_tag( '', __( 'Keep the answers below', 'jm-website-security-hardening' ), '' );
		self::option_tag( 'recommended', __( 'Replace with recommended answers', 'jm-website-security-hardening' ), '' );
		self::option_tag( 'strict', __( 'Replace with strict answers', 'jm-website-security-hardening' ), '' );
		echo '</select></p>';
		echo '<p id="jmwsh-preset-status" class="description" aria-live="polite"></p>';
		echo '<p class="description">';
		esc_html_e( 'Recommended answers fit a normal site: the site can load its own files, and images from any secure address. Strict answers refuse code written directly in the page. That can break a theme, a plugin, the dashboard, or the login screen. Choosing a starting point only fills this form; Save rules stores what you see below.', 'jm-website-security-hardening' );
		echo '</p>';

		submit_button( __( 'Save rules', 'jm-website-security-hardening' ), 'primary', 'submit', false );
		echo '</div>';
	}

	/**
	 * Prints the questions about files this site may load.
	 *
	 * @since 1.0.0
	 *
	 * @param array $settings Current settings.
	 * @return void
	 */
	private static function render_resources( array $settings ): void {
		echo '<div class="jmwsh-card">';
		echo '<h2>' . esc_html__( 'What this site may load', 'jm-website-security-hardening' ) . '</h2>';
		echo '<p class="description">';
		esc_html_e( 'A domain is the name of another site, such as videos.example.com. Write one domain per line. HTTPS is used when you leave the address type out.', 'jm-website-security-hardening' );
		echo '</p>';

		foreach ( Settings::RESOURCES as $key ) {
			$group = isset( $settings['resources'][ $key ] ) && is_array( $settings['resources'][ $key ] ) ? $settings['resources'][ $key ] : array();
			self::render_resource( $key, $group );
		}

		echo '</div>';
	}

	/**
	 * Prints one resource question.
	 *
	 * @since 1.0.0
	 *
	 * @param string $key   Resource key.
	 * @param array  $group Saved group.
	 * @return void
	 */
	private static function render_resource( string $key, array $group ): void {
		$copy = self::resource_copy( $key );
		$mode = isset( $group['mode'] ) ? $group['mode'] : 'self';
		$base = OPTION . '[resources][' . $key . ']';
		$path = 'resources.' . $key;

		echo '<fieldset class="jmwsh-choice">';
		echo '<legend>' . esc_html( $copy['legend'] ) . '</legend>';
		echo '<p class="description">' . esc_html( $copy['help'] ) . '</p>';
		echo '<div class="jmwsh-options">';

		foreach ( $copy['modes'] as $choice ) {
			echo '<label><input type="radio" name="' . esc_attr( $base . '[mode]' ) . '" value="' . esc_attr( $choice ) . '" data-jmwsh-path="' . esc_attr( $path . '.mode' ) . '" ';
			checked( $mode, $choice );
			echo '> ' . esc_html( self::mode_label( $choice ) ) . '</label>';

			if ( 'https' === $choice && '' !== $copy['https_warning'] ) {
				echo '<p class="description jmwsh-warn">' . esc_html( $copy['https_warning'] ) . '</p>';
			}
		}

		echo '</div>';

		self::flag( $base . '[inline]', $path . '.inline', ! empty( $group['inline'] ), $copy['inline'] );
		self::flag( $base . '[eval]', $path . '.eval', ! empty( $group['eval'] ), $copy['eval'] );
		self::flag( $base . '[data]', $path . '.data', ! empty( $group['data'] ), $copy['data'] );
		self::flag( $base . '[blob]', $path . '.blob', ! empty( $group['blob'] ), $copy['blob'] );

		$hosts = isset( $group['hosts'] ) && is_array( $group['hosts'] ) ? implode( "\n", $group['hosts'] ) : '';
		$id    = 'jmwsh-' . $key . '-hosts';

		echo '<div class="jmwsh-hosts">';
		echo '<label for="' . esc_attr( $id ) . '">';
		esc_html_e( 'Extra domains', 'jm-website-security-hardening' );
		echo '</label>';
		echo '<textarea id="' . esc_attr( $id ) . '" name="' . esc_attr( $base . '[hosts]' ) . '" rows="4" cols="45" class="large-text code" spellcheck="false" data-jmwsh-path="' . esc_attr( $path . '.hosts' ) . '">';
		echo esc_textarea( $hosts );
		echo '</textarea>';
		echo '<p class="description">' . esc_html( $copy['example'] ) . '</p>';
		echo '</div>';
		echo '</fieldset>';
	}

	/**
	 * Prints the question about who may frame this site.
	 *
	 * @since 1.0.0
	 *
	 * @param array $settings Current settings.
	 * @return void
	 */
	private static function render_embedding( array $settings ): void {
		$group = isset( $settings['embedding'] ) && is_array( $settings['embedding'] ) ? $settings['embedding'] : array();
		$mode  = isset( $group['mode'] ) ? $group['mode'] : 'self';
		$hosts = isset( $group['hosts'] ) && is_array( $group['hosts'] ) ? implode( "\n", $group['hosts'] ) : '';

		echo '<div class="jmwsh-card">';
		echo '<h2>' . esc_html__( 'Who may place this site inside their own site', 'jm-website-security-hardening' ) . '</h2>';
		echo '<fieldset class="jmwsh-choice">';
		echo '<legend>' . esc_html__( 'Who may show this site inside a frame?', 'jm-website-security-hardening' ) . '</legend>';
		echo '<p class="description">';
		esc_html_e( 'This stops another site from wrapping your pages in a hidden frame and tricking a visitor into clicking something they did not intend.', 'jm-website-security-hardening' );
		echo '</p><div class="jmwsh-options">';

		$choices = array(
			'self'      => __( 'Only this website may embed these pages', 'jm-website-security-hardening' ),
			'allowlist' => __( 'This website and the domains below', 'jm-website-security-hardening' ),
			'any'       => __( 'Any website', 'jm-website-security-hardening' ),
		);

		foreach ( $choices as $value => $label ) {
			echo '<label><input type="radio" name="' . esc_attr( OPTION . '[embedding][mode]' ) . '" value="' . esc_attr( $value ) . '" data-jmwsh-path="embedding.mode" ';
			checked( $mode, $value );
			echo '> ' . esc_html( $label ) . '</label>';
		}

		echo '</div>';
		echo '<div class="jmwsh-hosts">';
		echo '<label for="jmwsh-embedding-hosts">';
		esc_html_e( 'Extra domains', 'jm-website-security-hardening' );
		echo '</label>';
		echo '<textarea id="jmwsh-embedding-hosts" name="' . esc_attr( OPTION . '[embedding][hosts]' ) . '" rows="4" cols="45" class="large-text code" spellcheck="false" data-jmwsh-path="embedding.hosts">';
		echo esc_textarea( $hosts );
		echo '</textarea>';
		echo '<p class="description">';
		esc_html_e( 'One domain per line, such as partner.example.com. Used only when you allow this website and extra domains.', 'jm-website-security-hardening' );
		echo '</p></div></fieldset></div>';
	}

	/**
	 * Prints the question about who may display hosted images.
	 *
	 * @since 1.0.0
	 *
	 * @param array $settings Current settings.
	 * @return void
	 */
	private static function render_downloads( array $settings ): void {
		$group = isset( $settings['downloads'] ) && is_array( $settings['downloads'] ) ? $settings['downloads'] : array();
		$mode  = isset( $group['mode'] ) ? $group['mode'] : 'anyone';
		$hosts = isset( $group['hosts'] ) && is_array( $group['hosts'] ) ? implode( "\n", $group['hosts'] ) : '';

		echo '<div class="jmwsh-card">';
		echo '<h2>' . esc_html__( 'Who may display images hosted on this site', 'jm-website-security-hardening' ) . '</h2>';
		echo '<fieldset class="jmwsh-choice">';
		echo '<legend>' . esc_html__( 'Who may use images stored in the media library?', 'jm-website-security-hardening' ) . '</legend>';
		echo '<p class="description">';
		esc_html_e( 'This is not the same as “what this site may load”. Here you choose who may show YOUR media library images on their pages. Choose Anyone if other HTTPS sites should display them. Only this website blocks other domains in .htaccess (and sends Cross-Origin-Resource-Policy). Browsers that hide the previous address are treated as a direct visit.', 'jm-website-security-hardening' );
		echo '</p><div class="jmwsh-options">';

		$choices = array(
			'anyone'    => __( 'Any website (no hotlink block)', 'jm-website-security-hardening' ),
			'site'      => __( 'Block other websites from displaying them', 'jm-website-security-hardening' ),
			'allowlist' => __( 'This website and the domains below', 'jm-website-security-hardening' ),
		);

		foreach ( $choices as $value => $label ) {
			echo '<label><input type="radio" name="' . esc_attr( OPTION . '[downloads][mode]' ) . '" value="' . esc_attr( $value ) . '" data-jmwsh-path="downloads.mode" ';
			checked( $mode, $value );
			echo '> ' . esc_html( $label ) . '</label>';
		}

		echo '</div>';
		echo '<div class="jmwsh-hosts">';
		echo '<label for="jmwsh-downloads-hosts">';
		esc_html_e( 'Extra domains', 'jm-website-security-hardening' );
		echo '</label>';
		echo '<textarea id="jmwsh-downloads-hosts" name="' . esc_attr( OPTION . '[downloads][hosts]' ) . '" rows="4" cols="45" class="large-text code" spellcheck="false" data-jmwsh-path="downloads.hosts">';
		echo esc_textarea( $hosts );
		echo '</textarea>';
		echo '<p class="description">';
		esc_html_e( 'One domain per line, such as partner.example.com.', 'jm-website-security-hardening' );
		echo '</p></div></fieldset>';

		if ( 'anyone' !== $mode ) {
			echo '<div class="jmwsh-server">';

			if ( Hotlink::is_nginx() || ! Hotlink::supports_htaccess() ) {
				echo '<p class="description">';
				esc_html_e( 'This server does not apply root .htaccess rules. Paste this into your nginx server block so image files that never run PHP are covered:', 'jm-website-security-hardening' );
				echo '</p>';
				echo '<textarea class="large-text code" rows="10" readonly="readonly">';
				echo esc_textarea( Hotlink::nginx_example( $settings ) );
				echo '</textarea>';
			} else {
				echo '<details class="jmwsh-nginx">';
				echo '<summary>' . esc_html__( 'nginx configuration', 'jm-website-security-hardening' ) . '</summary>';
				echo '<p class="description">';
				esc_html_e( 'If this site is fronted by nginx, or you move to nginx later, paste this into the server block instead of relying on .htaccess:', 'jm-website-security-hardening' );
				echo '</p>';
				echo '<textarea class="large-text code" rows="10" readonly="readonly">';
				echo esc_textarea( Hotlink::nginx_example( $settings ) );
				echo '</textarea>';
				echo '</details>';
			}

			echo '</div>';
		}

		echo '</div>';
	}

	/**
	 * Prints root .htaccess status at the top of the settings screen.
	 *
	 * @since 1.0.0
	 *
	 * @param array $settings Current settings.
	 * @return void
	 */
	private static function render_htaccess_status( array $settings ): void {
		$mode    = isset( $settings['downloads']['mode'] ) ? (string) $settings['downloads']['mode'] : 'anyone';
		$enabled = ! empty( $settings['enabled'] );
		$present = Hotlink::rules_present();
		$class   = $present ? 'notice-success' : 'notice-warning';

		echo '<div class="notice ' . esc_attr( $class ) . ' inline" id="jmwsh-htaccess-status" style="margin:12px 0;padding:12px;">';
		echo '<p><strong>' . esc_html__( 'Root .htaccess status', 'jm-website-security-hardening' ) . '</strong></p>';

		if ( $present ) {
			echo '<p>';
			esc_html_e( 'The # BEGIN JMWSH block is present in the root .htaccess file.', 'jm-website-security-hardening' );
			echo '</p>';
		} else {
			echo '<p>';
			esc_html_e( 'The # BEGIN JMWSH block is missing from the root .htaccess file.', 'jm-website-security-hardening' );
			echo '</p>';
		}

		if ( ! $enabled ) {
			echo '<p>';
			esc_html_e( 'Protection is turned off, so Apache rules are not written.', 'jm-website-security-hardening' );
			echo '</p>';
		} elseif ( 'anyone' === $mode ) {
			echo '<p>';
			esc_html_e( '“Who may display images” is still “Any website (no hotlink block)”, so hotlink rules are not written. Choose “Block other websites from displaying them” (or the allowlist), then save.', 'jm-website-security-hardening' );
			echo '</p>';
		} elseif ( ! $present ) {
			echo '<p>';
			esc_html_e( 'Protection is on and image limits are active, but the .htaccess file was not updated. Check writability below, then save again.', 'jm-website-security-hardening' );
			echo '</p>';
		}

		self::render_htaccess_diagnose();
		echo '</div>';
	}

	/**
	 * Prints path and writability details for the root .htaccess file.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private static function render_htaccess_diagnose(): void {
		$rows = Hotlink::diagnose();

		if ( array() === $rows ) {
			return;
		}

		echo '<ul class="ul-disc" style="margin-left:1.2em;">';

		foreach ( $rows as $row ) {
			$status = array();
			$status[] = ! empty( $row['exists'] ) ? __( 'file exists', 'jm-website-security-hardening' ) : __( 'file missing', 'jm-website-security-hardening' );
			$status[] = ! empty( $row['writable'] ) ? __( 'writable', 'jm-website-security-hardening' ) : __( 'not writable', 'jm-website-security-hardening' );
			$status[] = ! empty( $row['has_marker'] ) ? __( 'JMWSH markers present', 'jm-website-security-hardening' ) : __( 'JMWSH markers missing', 'jm-website-security-hardening' );

			echo '<li><code>' . esc_html( (string) $row['path'] ) . '</code> — ' . esc_html( implode( '; ', $status ) ) . '</li>';
		}

		echo '</ul>';
	}

	/**
	 * Prints the .htaccess debug panel with a forced-write button and log.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private static function render_htaccess_debug(): void {
		$log = get_transient( 'jmwsh_htaccess_debug_log' );

		echo '<div class="jmwsh-card" id="jmwsh-htaccess-debug">';
		echo '<h2>' . esc_html__( '.htaccess debug', 'jm-website-security-hardening' ) . '</h2>';
		echo '<p class="description">';
		esc_html_e( 'Runs the same write path used on save and prints every step. Hotlink rules are written only when “Who may display images” is not Anyone — turning the main protection switch on is not enough.', 'jm-website-security-hardening' );
		echo '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="jmwsh_htaccess_debug" />';
		wp_nonce_field( 'jmwsh_htaccess_debug' );
		echo '<p><label><input type="checkbox" name="jmwsh_force_site" value="1" /> ';
		esc_html_e( 'Before writing: if hotlink mode is still “Any website”, switch it to “Block other websites”, save that, then write .htaccess', 'jm-website-security-hardening' );
		echo '</label></p>';
		submit_button( __( 'Write .htaccess now and show log', 'jm-website-security-hardening' ), 'secondary', 'submit', false );
		echo '</form>';

		if ( is_array( $log ) && array() !== $log ) {
			echo '<h3>' . esc_html__( 'Last debug log', 'jm-website-security-hardening' ) . '</h3>';
			echo '<textarea class="large-text code" rows="24" readonly="readonly" id="jmwsh-htaccess-debug-log" style="font-family:Consolas,Monaco,monospace;white-space:pre;">';
			echo esc_textarea( implode( "\n", array_map( 'strval', $log ) ) );
			echo '</textarea>';
		} elseif ( isset( $_GET['jmwsh_debug'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<p class="description">';
			esc_html_e( 'No debug log was stored. Run the button again.', 'jm-website-security-hardening' );
			echo '</p>';
		}

		echo '</div>';
	}

	/**
	 * Prints the extra browser protections.
	 *
	 * @since 1.0.0
	 *
	 * @param array $settings Current settings.
	 * @return void
	 */
	private static function render_browser( array $settings ): void {
		echo '<div class="jmwsh-card">';
		echo '<h2>' . esc_html__( 'Extra browser protections', 'jm-website-security-hardening' ) . '</h2>';
		echo '<p class="description">';
		esc_html_e( 'These rules are separate from the list of domains. They apply as soon as protection is on.', 'jm-website-security-hardening' );
		echo '</p>';

		self::flag( OPTION . '[nosniff]', 'nosniff', ! empty( $settings['nosniff'] ), __( 'Stop the browser from guessing what a file is.', 'jm-website-security-hardening' ) );
		self::flag( OPTION . '[xss_audit]', 'xss_audit', ! empty( $settings['xss_audit'] ), __( 'Turn off the old, unreliable cross-site scripting filter in older browsers.', 'jm-website-security-hardening' ) );
		self::flag( OPTION . '[cross_domain]', 'cross_domain', ! empty( $settings['cross_domain'] ), __( 'Stop old Flash and PDF files from reading this site.', 'jm-website-security-hardening' ) );
		self::flag( OPTION . '[upgrade_insecure]', 'upgrade_insecure', ! empty( $settings['upgrade_insecure'] ), __( 'Ask the browser to load insecure parts of the page over HTTPS instead.', 'jm-website-security-hardening' ) );
		self::flag( OPTION . '[protect_admin]', 'protect_admin', ! empty( $settings['protect_admin'] ), __( 'Also apply the content rules in the dashboard.', 'jm-website-security-hardening' ) );

		echo '<p class="description">';
		esc_html_e( 'The login screen always receives the content rules when protection is on. The dashboard uses a lot of code written directly in the page, so leave that box empty unless you have checked the editor.', 'jm-website-security-hardening' );
		echo '</p>';

		echo '<p><label for="jmwsh-referrer"><strong>';
		esc_html_e( 'What may the browser tell the next website?', 'jm-website-security-hardening' );
		echo '</strong></label><br>';
		echo '<select id="jmwsh-referrer" name="' . esc_attr( OPTION . '[referrer]' ) . '" data-jmwsh-path="referrer">';
		self::option_tag( 'strict-origin-when-cross-origin', __( 'The full page on this site, and only the site name on a secure site', 'jm-website-security-hardening' ), $settings['referrer'] );
		self::option_tag( 'same-origin', __( 'The full page only when the visitor stays on this site', 'jm-website-security-hardening' ), $settings['referrer'] );
		self::option_tag( 'origin', __( 'Only this site’s name', 'jm-website-security-hardening' ), $settings['referrer'] );
		self::option_tag( 'no-referrer', __( 'Nothing', 'jm-website-security-hardening' ), $settings['referrer'] );
		echo '</select></p>';

		echo '<h3>' . esc_html__( 'Remember HTTPS', 'jm-website-security-hardening' ) . '</h3>';

		if ( ! is_ssl() ) {
			echo '<p class="description">';
			esc_html_e( 'This site is not using HTTPS right now, so the browser will ignore this rule until it is.', 'jm-website-security-hardening' );
			echo '</p>';
		}

		$hsts = isset( $settings['hsts'] ) && is_array( $settings['hsts'] ) ? $settings['hsts'] : array();

		self::flag( OPTION . '[hsts][enabled]', 'hsts.enabled', ! empty( $hsts['enabled'] ), __( 'Tell browsers to use HTTPS for future visits.', 'jm-website-security-hardening' ) );

		echo '<p><label for="jmwsh-hsts-age">';
		esc_html_e( 'How long browsers should remember', 'jm-website-security-hardening' );
		echo '</label><br>';
		echo '<select id="jmwsh-hsts-age" name="' . esc_attr( OPTION . '[hsts][max_age]' ) . '" data-jmwsh-path="hsts.max_age">';
		$age = isset( $hsts['max_age'] ) ? (string) $hsts['max_age'] : '15552000';
		self::option_tag( '2592000', __( '1 month', 'jm-website-security-hardening' ), $age );
		self::option_tag( '15552000', __( '6 months', 'jm-website-security-hardening' ), $age );
		self::option_tag( '31536000', __( '1 year', 'jm-website-security-hardening' ), $age );
		self::option_tag( '63072000', __( '2 years', 'jm-website-security-hardening' ), $age );
		echo '</select></p>';

		self::flag( OPTION . '[hsts][subdomains]', 'hsts.subdomains', ! empty( $hsts['subdomains'] ), __( 'Include subdomains, such as shop.example.com.', 'jm-website-security-hardening' ) );
		self::flag( OPTION . '[hsts][preload]', 'hsts.preload', ! empty( $hsts['preload'] ), __( 'Ask to be included in the browser preload list. This is difficult to undo.', 'jm-website-security-hardening' ) );

		echo '<h3>' . esc_html__( 'Keep this site separate from pages it opens', 'jm-website-security-hardening' ) . '</h3>';
		echo '<p><label for="jmwsh-coop" class="screen-reader-text">';
		esc_html_e( 'Window isolation', 'jm-website-security-hardening' );
		echo '</label>';
		echo '<select id="jmwsh-coop" name="' . esc_attr( OPTION . '[coop]' ) . '" data-jmwsh-path="coop">';
		self::option_tag( '', __( 'Leave this to the browser', 'jm-website-security-hardening' ), $settings['coop'] );
		self::option_tag( 'same-origin-allow-popups', __( 'Isolate this site, but still allow login and payment windows', 'jm-website-security-hardening' ), $settings['coop'] );
		self::option_tag( 'same-origin', __( 'Isolate this site completely', 'jm-website-security-hardening' ), $settings['coop'] );
		echo '</select></p>';

		echo '<h3>' . esc_html__( 'Browser features', 'jm-website-security-hardening' ) . '</h3>';
		echo '<p class="description">';
		esc_html_e( 'Choose whether a page on this site may ask for each feature.', 'jm-website-security-hardening' );
		echo '</p>';

		foreach ( self::permission_labels() as $feature => $label ) {
			$current = isset( $settings['permissions'][ $feature ] ) ? $settings['permissions'][ $feature ] : 'none';
			$id      = 'jmwsh-permission-' . $feature;

			echo '<p><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><br>';
			echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( OPTION . '[permissions][' . $feature . ']' ) . '" data-jmwsh-path="' . esc_attr( 'permissions.' . $feature ) . '">';
			self::option_tag( 'none', __( 'Blocked', 'jm-website-security-hardening' ), $current );
			self::option_tag( 'self', __( 'This website only', 'jm-website-security-hardening' ), $current );
			self::option_tag( 'any', __( 'Any website', 'jm-website-security-hardening' ), $current );
			echo '</select></p>';
		}

		echo '<p class="description">';
		esc_html_e( 'While protection is on, the site also refuses to be used as the base address of an injected link, and it refuses embedded plug-ins such as Flash.', 'jm-website-security-hardening' );
		echo '</p></div>';
	}

	/**
	 * Prints the headers that match the saved answers.
	 *
	 * @since 1.0.0
	 *
	 * @param array $settings Current settings.
	 * @return void
	 */
	private static function render_preview( array $settings ): void {
		echo '<div class="jmwsh-card">';
		echo '<h2>' . esc_html__( 'Rules the browser will receive', 'jm-website-security-hardening' ) . '</h2>';
		echo '<p class="description">';

		if ( empty( $settings['enabled'] ) ) {
			esc_html_e( 'Protection is off, so nothing below is sent yet. This is the saved result, shown for review.', 'jm-website-security-hardening' );
		} else {
			esc_html_e( 'This is what the last save sends. You can ignore it if the questions above are enough.', 'jm-website-security-hardening' );
		}

		echo '</p><pre class="jmwsh-preview">';

		foreach ( Headers::build( $settings ) as $name => $value ) {
			echo esc_html( $name . ': ' . $value ) . "\n";
		}

		echo '</pre></div>';
	}

	/**
	 * Prints the report log and its own form.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private static function render_reports(): void {
		echo '<div class="jmwsh-card">';
		echo '<h2>' . esc_html__( 'Notes from the browser', 'jm-website-security-hardening' ) . '</h2>';
		echo '<p class="description">';
		esc_html_e( 'After you save, open the public site and come back. Each note is the page, the kind of file, and the address that was outside the rules. Notes are written to a log file in the uploads folder. Only the latest notes are kept, so the file stays small.', 'jm-website-security-hardening' );

		$log_path = Reports::relative_path();

		if ( '' !== $log_path ) {
			echo ' ';
			printf(
				/* translators: %s: log file path inside the WordPress directory. */
				esc_html__( 'The file is %s.', 'jm-website-security-hardening' ),
				'<code>' . esc_html( $log_path ) . '</code>'
			);
		}

		if ( ! Hotlink::supports_htaccess() ) {
			echo ' ';
			esc_html_e( 'On nginx, block visitors from downloading that file.', 'jm-website-security-hardening' );
		}

		echo '</p>';

		echo '<div class="jmwsh-scan" id="jmwsh-scan">';
		echo '<p class="description">';
		esc_html_e( 'Opens every published page, the newest post, and the newest item of every other public type. The notes refresh after each visit.', 'jm-website-security-hardening' );

		$scan_settings = Settings::get();

		if ( empty( $scan_settings['enabled'] ) || empty( $scan_settings['reporting'] ) ) {
			echo ' ';
			esc_html_e( 'Turn protection on, keep a note when a rule matches, and save. These visits record notes only after that.', 'jm-website-security-hardening' );
		}

		echo '</p>';
		echo '<p class="jmwsh-scan-actions">';
		echo '<button type="button" class="button button-primary" id="jmwsh-scan-start">';
		esc_html_e( 'Visit pages', 'jm-website-security-hardening' );
		echo '</button> ';
		echo '<button type="button" class="button" id="jmwsh-scan-pause" hidden>';
		esc_html_e( 'Pause', 'jm-website-security-hardening' );
		echo '</button> ';
		echo '<button type="button" class="button" id="jmwsh-scan-stop" hidden>';
		esc_html_e( 'Stop', 'jm-website-security-hardening' );
		echo '</button>';
		echo '</p>';
		echo '<p id="jmwsh-scan-status" class="description" aria-live="polite"></p>';
		echo '<p id="jmwsh-scan-url" class="jmwsh-scan-url" hidden><code></code></p>';
		echo '<iframe id="jmwsh-scan-frame" class="jmwsh-scan-frame" loading="eager" title="' . esc_attr__( 'Page being visited', 'jm-website-security-hardening' ) . '" tabindex="-1" aria-hidden="true"></iframe>';
		echo '</div>';

		echo '<div id="jmwsh-log">';
		echo self::notes_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- notes_html() escapes its own markup.
		echo '</div></div>';
	}

	/**
	 * Notes table, or the empty message, including the clear control.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function notes_html(): string {
		ob_start();

		$items = Reports::all();

		if ( array() === $items ) {
			echo '<p>';
			esc_html_e( 'Nothing has been recorded yet.', 'jm-website-security-hardening' );
			echo '</p>';

			return (string) ob_get_clean();
		}

		echo '<table class="widefat striped"><thead><tr>';
		echo '<th>' . esc_html__( 'When', 'jm-website-security-hardening' ) . '</th>';
		echo '<th>' . esc_html__( 'Kind', 'jm-website-security-hardening' ) . '</th>';
		echo '<th>' . esc_html__( 'Blocked address', 'jm-website-security-hardening' ) . '</th>';
		echo '<th>' . esc_html__( 'Blocked domain', 'jm-website-security-hardening' ) . '</th>';
		echo '<th>' . esc_html__( 'Page', 'jm-website-security-hardening' ) . '</th>';
		echo '<th>' . esc_html__( 'Times', 'jm-website-security-hardening' ) . '</th>';
		echo '</tr></thead><tbody>';

		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$when = isset( $item['time'] ) ? wp_date( $format, (int) $item['time'] ) : '';

			echo '<tr>';
			echo '<td>' . esc_html( $when ) . '</td>';
			$blocked   = isset( $item['blocked'] ) ? (string) $item['blocked'] : '';
			$directive = isset( $item['directive'] ) ? (string) $item['directive'] : '';
			$domain    = self::blocked_domain( $blocked );
			$hosts     = self::hosts_path( $directive );

			echo '<td>' . esc_html( $directive ) . '</td>';
			echo '<td>' . esc_html( $blocked ) . '</td>';
			echo '<td class="jmwsh-domain">';
			echo esc_html( $domain );

			if ( '' !== $domain && '' !== $hosts && self::is_allowable_host( $domain ) ) {
				echo '<div class="jmwsh-domain-action"><button type="button" class="button-link jmwsh-allow-domain" data-jmwsh-domain="' . esc_attr( $domain ) . '" data-jmwsh-hosts="' . esc_attr( $hosts ) . '">';
				esc_html_e( 'Allow this domain', 'jm-website-security-hardening' );
				echo '</button></div>';
			}

			echo '</td>';
			echo '<td>' . esc_html( isset( $item['document'] ) ? (string) $item['document'] : '' ) . '</td>';
			echo '<td>' . esc_html( isset( $item['count'] ) ? (string) (int) $item['count'] : '1' ) . '</td>';
			echo '</tr>';
		}

		echo '</tbody></table>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="jmwsh_clear_reports">';
		wp_nonce_field( 'jmwsh_clear_reports' );
		submit_button( __( 'Clear the log', 'jm-website-security-hardening' ), 'delete' );
		echo '</form>';

		return (string) ob_get_clean();
	}

	/**
	 * Host of a blocked address.
	 *
	 * @since 1.0.0
	 *
	 * @param string $url Blocked address.
	 * @return string
	 */
	private static function blocked_domain( string $url ): string {
		$host = wp_parse_url( $url, PHP_URL_HOST );

		if ( is_string( $host ) && '' !== $host ) {
			return strtolower( $host );
		}

		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );

		if ( is_string( $scheme ) && '' !== $scheme ) {
			return strtolower( $scheme );
		}

		return '';
	}

	/**
	 * Settings path of the domain list for one kind of blocked file.
	 *
	 * @since 1.0.0
	 *
	 * @param string $directive CSP directive from the note.
	 * @return string
	 */
	private static function hosts_path( string $directive ): string {
		$paths = array(
			'script-src'       => 'resources.scripts.hosts',
			'script-src-elem'  => 'resources.scripts.hosts',
			'script-src-attr'  => 'resources.scripts.hosts',
			'worker-src'       => 'resources.scripts.hosts',
			'style-src'        => 'resources.styles.hosts',
			'style-src-elem'   => 'resources.styles.hosts',
			'style-src-attr'   => 'resources.styles.hosts',
			'img-src'          => 'resources.images.hosts',
			'font-src'         => 'resources.fonts.hosts',
			'media-src'        => 'resources.media.hosts',
			'frame-src'        => 'resources.frames.hosts',
			'connect-src'      => 'resources.connections.hosts',
			'form-action'      => 'resources.forms.hosts',
			'frame-ancestors'  => 'embedding.hosts',
		);

		$directive = strtolower( $directive );

		return isset( $paths[ $directive ] ) ? $paths[ $directive ] : '';
	}

	/**
	 * Whether this value is a domain that can be written into a list.
	 *
	 * @since 1.0.0
	 *
	 * @param string $domain Host name from a blocked address.
	 * @return bool
	 */
	private static function is_allowable_host( string $domain ): bool {
		if ( 'localhost' === $domain ) {
			return true;
		}

		if ( preg_match( '/^(?:\d{1,3}\.){3}\d{1,3}$/', $domain ) ) {
			return true;
		}

		return 1 === preg_match( '/^(?:[a-z0-9-]+\.)+[a-z]{2,63}$/', $domain );
	}

	/**
	 * Prints one checkbox when it has a label.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name    Input name.
	 * @param string $path    Script path.
	 * @param bool   $checked Whether it is checked.
	 * @param string $label   Already translated label, or an empty string to skip.
	 * @return void
	 */
	private static function flag( string $name, string $path, bool $checked, string $label ): void {
		if ( '' === $label ) {
			return;
		}

		echo '<p><label><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" data-jmwsh-path="' . esc_attr( $path ) . '" ';
		checked( $checked );
		echo '> ' . esc_html( $label ) . '</label></p>';
	}

	/**
	 * Prints one select option.
	 *
	 * @since 1.0.0
	 *
	 * @param string $value    Option value.
	 * @param string $label    Already translated label.
	 * @param string $current  Selected value.
	 * @return void
	 */
	private static function option_tag( string $value, string $label, string $current ): void {
		echo '<option value="' . esc_attr( $value ) . '"';
		selected( $current, $value );
		echo '>' . esc_html( $label ) . '</option>';
	}

	/**
	 * Friendly label for a shared mode.
	 *
	 * @since 1.0.0
	 *
	 * @param string $mode Mode key.
	 * @return string
	 */
	private static function mode_label( string $mode ): string {
		switch ( $mode ) {
			case 'self':
				return __( 'Only files hosted on this website', 'jm-website-security-hardening' );
			case 'allowlist':
				return __( 'This website and the domains below', 'jm-website-security-hardening' );
			case 'https':
				return __( 'Any website that uses HTTPS', 'jm-website-security-hardening' );
			case 'none':
				return __( 'Nowhere', 'jm-website-security-hardening' );
		}

		return '';
	}

	/**
	 * Question text for one resource group.
	 *
	 * @since 1.0.0
	 *
	 * @param string $key Resource key.
	 * @return array{legend: string, help: string, example: string, https_warning: string, modes: string[], inline: string, eval: string, blob: string, data: string}
	 */
	private static function resource_copy( string $key ): array {
		$empty = array(
			'legend'        => '',
			'help'          => '',
			'example'       => '',
			'https_warning' => '',
			'modes'         => array( 'self', 'allowlist', 'https' ),
			'inline'        => '',
			'eval'          => '',
			'blob'          => '',
			'data'          => '',
		);

		switch ( $key ) {
			case 'scripts':
				$empty['legend']        = __( 'Where may this site load JavaScript from?', 'jm-website-security-hardening' );
				$empty['help']          = __( 'JavaScript runs in the visitor’s browser. Most themes need the option that allows code written directly in the page.', 'jm-website-security-hardening' );
				$empty['example']       = __( 'One domain per line, such as www.googletagmanager.com. Used only with the domains option.', 'jm-website-security-hardening' );
				$empty['https_warning'] = __( 'This is very open. A script from any secure site would be allowed to run here.', 'jm-website-security-hardening' );
				$empty['inline']        = __( 'Allow JavaScript written directly in the page.', 'jm-website-security-hardening' );
				$empty['eval']          = __( 'Allow JavaScript that builds new code while it runs.', 'jm-website-security-hardening' );
				$empty['blob']          = __( 'Allow temporary scripts created by the page.', 'jm-website-security-hardening' );
				break;
			case 'styles':
				$empty['legend']        = __( 'Where may this site load styles from?', 'jm-website-security-hardening' );
				$empty['help']          = __( 'Styles control how the site looks. Many themes write some of that CSS directly in the page.', 'jm-website-security-hardening' );
				$empty['example']       = __( 'One domain per line, such as fonts.googleapis.com. Used only with the domains option.', 'jm-website-security-hardening' );
				$empty['https_warning'] = __( 'This allows styles from any secure site.', 'jm-website-security-hardening' );
				$empty['inline']        = __( 'Allow CSS written directly in the page.', 'jm-website-security-hardening' );
				break;
			case 'images':
				$empty['legend']        = __( 'Where may this site load images from?', 'jm-website-security-hardening' );
				$empty['help']          = __( 'This includes photos in posts, icons, and pictures stored on another service.', 'jm-website-security-hardening' );
				$empty['example']       = __( 'One domain per line, such as secure.gravatar.com. Used only with the domains option.', 'jm-website-security-hardening' );
				$empty['https_warning'] = __( 'This allows images from any secure site. It is a practical choice for most sites.', 'jm-website-security-hardening' );
				$empty['data']          = __( 'Allow images saved inside the page.', 'jm-website-security-hardening' );
				$empty['blob']          = __( 'Allow temporary images created by the page.', 'jm-website-security-hardening' );
				break;
			case 'fonts':
				$empty['legend']  = __( 'Where may this site load fonts from?', 'jm-website-security-hardening' );
				$empty['help']    = __( 'This is about the font files, not the words on the page.', 'jm-website-security-hardening' );
				$empty['example'] = __( 'One domain per line, such as fonts.gstatic.com. Used only with the domains option.', 'jm-website-security-hardening' );
				$empty['data']    = __( 'Allow fonts saved inside the page.', 'jm-website-security-hardening' );
				break;
			case 'media':
				$empty['legend']  = __( 'Where may this site load audio and video from?', 'jm-website-security-hardening' );
				$empty['help']    = __( 'This is the file that plays, not a video shown inside a frame.', 'jm-website-security-hardening' );
				$empty['example'] = __( 'One domain per line, such as media.example.com. Used only with the domains option.', 'jm-website-security-hardening' );
				$empty['blob']    = __( 'Allow temporary audio or video created by the page.', 'jm-website-security-hardening' );
				break;
			case 'frames':
				$empty['legend']  = __( 'Which sites may be shown inside a frame on this site?', 'jm-website-security-hardening' );
				$empty['help']    = __( 'A frame is how a page shows another site inside it, such as a video or a map.', 'jm-website-security-hardening' );
				$empty['example'] = __( 'One domain per line, such as www.youtube.com. Used only with the domains option.', 'jm-website-security-hardening' );
				$empty['modes']   = array( 'none', 'self', 'allowlist', 'https' );
				break;
			case 'connections':
				$empty['legend']        = __( 'Which sites may this site contact in the background?', 'jm-website-security-hardening' );
				$empty['help']          = __( 'This covers statistics, live updates, and other requests the page makes after it has loaded.', 'jm-website-security-hardening' );
				$empty['example']       = __( 'One domain per line, such as www.google-analytics.com. Used only with the domains option.', 'jm-website-security-hardening' );
				$empty['https_warning'] = __( 'This allows background requests to any secure site.', 'jm-website-security-hardening' );
				break;
			case 'forms':
				$empty['legend']  = __( 'Where may forms on this site send their data?', 'jm-website-security-hardening' );
				$empty['help']    = __( 'Leave this as only this website unless a form is handled by another service.', 'jm-website-security-hardening' );
				$empty['example'] = __( 'One domain per line, such as forms.example.com. Used only with the domains option.', 'jm-website-security-hardening' );
				break;
		}

		return $empty;
	}

	/**
	 * Labels for the browser-feature choices.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	private static function permission_labels(): array {
		return array(
			'camera'          => __( 'Camera', 'jm-website-security-hardening' ),
			'microphone'      => __( 'Microphone', 'jm-website-security-hardening' ),
			'geolocation'     => __( 'Location', 'jm-website-security-hardening' ),
			'payment'         => __( 'Payment', 'jm-website-security-hardening' ),
			'usb'             => __( 'USB devices', 'jm-website-security-hardening' ),
			'display-capture' => __( 'Screen sharing', 'jm-website-security-hardening' ),
			'fullscreen'      => __( 'Full screen', 'jm-website-security-hardening' ),
			'autoplay'        => __( 'Autoplay', 'jm-website-security-hardening' ),
		);
	}
}
