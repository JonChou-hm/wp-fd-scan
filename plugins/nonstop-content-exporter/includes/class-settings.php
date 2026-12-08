<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Plugin settings — built on the native WordPress Settings API.
 *
 * This is the standard NonStop Dev settings pattern, intentionally kept
 * self-contained and vendor-prefixed so it can never collide with another
 * plugin (unlike a shared framework). To reuse in another plugin:
 *
 *   1. Copy this class, rename the WPEXPC_ prefix to your plugin's prefix.
 *   2. Change OPTION_GROUP / OPTION_NAME / PAGE_SLUG constants.
 *   3. Define your fields in get_fields().
 *
 * All settings are stored as a single serialized option (one DB row).
 */
class WPEXPC_Settings {

	const OPTION_GROUP = 'wpexpc_settings_group';
	const OPTION_NAME  = 'wpexpc_settings';
	const PAGE_SLUG    = 'wpexpc-settings';

	public function __construct() {
		// No separate menu page — settings render as a tab on the main export
		// screen (see WPEXPC_Admin::render_page). We only register the settings
		// so options.php can process the form.
		add_action( 'admin_init', [ $this, 'register_settings' ] );
	}

	// =========================================================================
	// Field definitions — the only part that changes between plugins
	// =========================================================================

	private function get_fields(): array {
		return [
			'default_format' => [
				'type'    => 'select',
				'label'   => __( 'Default Export Format', 'nonstop-content-exporter' ),
				'help'    => __( 'Pre-selects the format on the export screen.', 'nonstop-content-exporter' ),
				'default' => 'html',
				'options' => [
					'html' => __( 'Clean HTML', 'nonstop-content-exporter' ),
					'text' => __( 'Plain Text', 'nonstop-content-exporter' ),
				],
			],
		];
	}

	// =========================================================================
	// Page registration
	// =========================================================================

	public function register_settings(): void {
		register_setting(
			self::OPTION_GROUP,
			self::OPTION_NAME,
			[
				'type'              => 'array',
				'sanitize_callback' => [ $this, 'sanitize' ],
				'default'           => $this->defaults(),
			]
		);

		add_settings_section(
			'wpexpc_main_section',
			'',
			'__return_false',
			self::PAGE_SLUG
		);

		foreach ( $this->get_fields() as $key => $field ) {
			add_settings_field(
				$key,
				esc_html( $field['label'] ),
				[ $this, 'render_field' ],
				self::PAGE_SLUG,
				'wpexpc_main_section',
				[ 'key' => $key, 'field' => $field ]
			);
		}
	}

	// =========================================================================
	// Rendering
	// =========================================================================

	/**
	 * Render just the settings form (no page wrapper) so the main admin
	 * screen can embed it inside its "Settings" tab.
	 */
	public function render_form(): void {
		?>
		<form method="post" action="options.php">
			<?php
			settings_fields( self::OPTION_GROUP );
			do_settings_sections( self::PAGE_SLUG );
			submit_button();
			?>
		</form>
		<?php
	}

	public function render_field( array $args ): void {
		$key      = $args['key'];
		$field    = $args['field'];
		$value    = self::get( $key );
		$name     = self::OPTION_NAME . '[' . $key . ']';

		switch ( $field['type'] ) {
			case 'select':
				echo '<select name="' . esc_attr( $name ) . '" id="' . esc_attr( $key ) . '">';
				foreach ( $field['options'] as $opt_val => $opt_label ) {
					printf(
						'<option value="%s" %s>%s</option>',
						esc_attr( $opt_val ),
						selected( $value, $opt_val, false ),
						esc_html( $opt_label )
					);
				}
				echo '</select>';
				break;

			case 'checkbox':
				printf(
					'<label><input type="checkbox" name="%s" value="1" %s> %s</label>',
					esc_attr( $name ),
					checked( $value, '1', false ),
					esc_html( $field['inline_label'] ?? '' )
				);
				break;

			case 'text':
			default:
				printf(
					'<input type="text" class="regular-text" name="%s" id="%s" value="%s">',
					esc_attr( $name ),
					esc_attr( $key ),
					esc_attr( $value )
				);
		}

		if ( ! empty( $field['help'] ) ) {
			echo '<p class="description">' . esc_html( $field['help'] ) . '</p>';
		}
	}

	// =========================================================================
	// Save / sanitize
	// =========================================================================

	public function sanitize( $input ): array {
		$input  = is_array( $input ) ? $input : [];
		$clean  = [];
		$fields = $this->get_fields();

		foreach ( $fields as $key => $field ) {
			$raw = $input[ $key ] ?? '';

			switch ( $field['type'] ) {
				case 'select':
					$clean[ $key ] = isset( $field['options'][ $raw ] ) ? $raw : $field['default'];
					break;
				case 'checkbox':
					$clean[ $key ] = empty( $raw ) ? '0' : '1';
					break;
				default:
					$clean[ $key ] = sanitize_text_field( $raw );
			}
		}

		return $clean;
	}

	// =========================================================================
	// Accessors
	// =========================================================================

	private function defaults(): array {
		$out = [];
		foreach ( $this->get_fields() as $key => $field ) {
			$out[ $key ] = $field['default'] ?? '';
		}
		return $out;
	}

	/**
	 * Read one setting value. Static so other classes can call it directly:
	 *   WPEXPC_Settings::get( 'default_format', 'html' );
	 */
	public static function get( string $key, string $fallback = '' ): string {
		$opts = get_option( self::OPTION_NAME, [] );
		if ( is_array( $opts ) && isset( $opts[ $key ] ) && $opts[ $key ] !== '' ) {
			return (string) $opts[ $key ];
		}
		return $fallback;
	}
}
