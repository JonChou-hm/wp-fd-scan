<?php
namespace ChatmanDesign\JustAskWP;

use ChatmanDesign\JustAskWP\Exporter;
use Illuminate\Support\Str;

class Admin {
	// Initialize the admin functionality
	public static function init(): void {
		Admin\Settings::instance();
		add_filter( 'plugin_action_links_' . BASENAME, [ __CLASS__, 'plugin_action_links' ] );
	}

	/**
	 * Initialize default options on plugin activation
	 */
	public static function init_option_defaults(): void {
		$settings = Admin\Settings::instance()->get_api();

		foreach ( $settings->get_settings_fields() as $section => $fields ) {
			$existing_fields = get_option( $section );
			$existing_fields = is_array( $existing_fields ) ? $existing_fields : [];
			$option_changed  = false;

			foreach ( $fields as $field ) {
				$name = $field['name'];

				if ( ! array_key_exists( $name, $existing_fields ) && array_key_exists( 'default', $field ) ) {
					$existing_fields[ $name ] = $field['default'];
					$option_changed           = true;
				}
			}

			if ( $option_changed ) {
				get_option( $section ) === false
					? add_option( $section, $existing_fields )
					: update_option( $section, $existing_fields );
			}
		}
	}

	/**
	 * Set WordPress option
	 * Should not be used to set options that are tied to settings sections
	 *
	 * @param string $name
	 * @param mixed $value
	 */
	public static function set_option( string $name, mixed $value ): bool {
		return update_option( Core::prefix( $name ), $value );
	}

	/**
	 * Get WordPress option
	 *
	 * @param string $name
	 * @param string $section
	 *
	 * @return mixed
	 */
	public static function get_option( string $name, string $section = '' ): mixed {
		if ( empty( $section ) ) {
			// For options outside of the main settings
			return get_option( Core::prefix( $name ) );

		} else {
			// For options within their own settings
			$value = Admin\Settings::instance()
				->settings_api
				->get_option( $name, Core::prefix( $section ) );

			// Backwards compatability if the section based option isn't found
			if ( empty( $value ) ) {
				$value = get_option( Core::prefix( $name ) );
			}

			return $value;
		}
	}

	public static function require_option( string $name, string $section = '' ): mixed {
		$value = self::get_option( $name, $section );
		if ( empty( $value ) || $value === false ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $name is always a hardcoded internal key, never user input; message may be logged or JSON-encoded, not necessarily rendered as HTML.
			throw new AdminOptionInvalidException( "Option '$name' not set." );
		}
		return $value;
	}

	// Callback function to display the settings page
	public static function render_settings_page(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only flag to display a message; no state change, no nonce.
		$just_activated = ! empty( $_GET['activated'] ) ? sanitize_text_field( wp_unslash( $_GET['activated'] ) ) : '';
		?>
		<div class="wrap">
			<h1><?php echo esc_html( Core::$name ); ?> Settings</h1>

			<?php if ( $just_activated ) : ?>
				<div class="notice notice-success is-dismissible">
					<p>License activated successfully. Welcome!</p>
				</div>
			<?php endif; ?>

			<?php LicenseManager::render_license_details(); ?>

			<form method="post" action="options.php">
				<?php
				// Output security fields for the registered settings
				settings_fields( Core::prefix( 'settings_group' ) );

				// Output setting sections and their fields
				do_settings_sections( Core::prefix( 'settings' ) );

				// Output save settings button
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Action links on the plugin screen.
	 *
	 * @param mixed $action_links Current plugin action links.
	 *
	 * @return array
	 */
	public static function plugin_action_links( $action_links ) {
		if ( LicenseManager::is_activated() ) {
			$admin_url = admin_url( 'admin.php?page=' . Core::prefix( 'admin' ) );
			$aria      = 'View ' . Core::$name . ' settings';
			$label     = 'Settings';
		} else {
			$admin_url = admin_url( 'admin.php?page=' . Core::prefix( 'activate' ) );
			$aria      = 'Activate ' . Core::$name . ' license';
			$label     = 'Activate';
		}

		$action_links['settings'] = '<a href="' . $admin_url . '" aria-label="' . $aria . '">' . $label . '</a>';

		return $action_links;
	}


	//# Utility functions

	/**
	 * Format text in kebab-case or snake_case as a Human Friendly Title.
	 *
	 * @param  string $text
	 * @param  array  $separators
	 * @return string
	 *
	 * @example self::humanize('hello_world'); // Returns 'Hello World'
	 */
	public static function humanize( string $text, array $separators = [ '-', '_' ] ): string {
		return Str::of( $text )->replace( $separators, ' ' )->title();
	}
} // Admin
