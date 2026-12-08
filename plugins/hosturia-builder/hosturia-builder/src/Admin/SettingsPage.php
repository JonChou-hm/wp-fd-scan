<?php
/**
 * Settings page.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Admin;

use Hosturia\Builder\Core\Capabilities;
use Hosturia\Builder\Data\SettingsRepository;
use Hosturia\Builder\Styling\StyleTokens;

defined( 'ABSPATH' ) || exit;

/**
 * Hosturia Builder > Settings: debug mode, front-end optimizations, design tokens.
 */
final class SettingsPage {

	public const SLUG = 'hosturia-builder';

	private const GROUP = 'hosturia_builder_settings_group';

	/**
	 * Constructor.
	 *
	 * @param SettingsRepository $settings Settings.
	 * @param StyleTokens        $tokens   Design tokens (for sanitizing).
	 */
	public function __construct(
		private readonly SettingsRepository $settings,
		private readonly StyleTokens $tokens
	) {}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_filter( 'option_page_capability_' . self::GROUP, static fn(): string => Capabilities::MANAGE_SETTINGS );
	}

	/**
	 * Add the menu.
	 */
	public function add_menu(): void {
		add_menu_page(
			__( 'Hosturia Builder', 'hosturia-builder' ),
			__( 'Hosturia Builder', 'hosturia-builder' ),
			Capabilities::MANAGE_SETTINGS,
			self::SLUG,
			array( $this, 'render' ),
			'dashicons-layout',
			58
		);

		// The first submenu item repeats the menu title; call it "Settings".
		add_submenu_page( self::SLUG, __( 'Settings', 'hosturia-builder' ), __( 'Settings', 'hosturia-builder' ), Capabilities::MANAGE_SETTINGS, self::SLUG, array( $this, 'render' ) );
	}

	/**
	 * Register the option with its sanitize callback.
	 */
	public function register_setting(): void {
		register_setting(
			self::GROUP,
			SettingsRepository::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Sanitize submitted settings.
	 *
	 * @param mixed $input Raw input.
	 * @return array<string, mixed>
	 */
	public function sanitize( mixed $input ): array {
		$input    = is_array( $input ) ? $input : array();
		$defaults = $this->settings->defaults();
		$tokens   = is_array( $input['tokens'] ?? null ) ? $input['tokens'] : array();
		$clean    = array(
			'debug'                => ! empty( $input['debug'] ),
			'inline_css_max_bytes' => min( 65536, absint( $input['inline_css_max_bytes'] ?? $defaults['inline_css_max_bytes'] ) ),
			'optimizer'            => array(),
			'tokens'               => array(),
		);

		foreach ( array_keys( $defaults['optimizer'] ) as $key ) {
			$clean['optimizer'][ $key ] = ! empty( $input['optimizer'][ $key ] );
		}

		$clean['tokens'] = $this->tokens->sanitize_tokens( $tokens, $defaults['tokens'] );

		// Dark mode. A dark color equal to the generated one is stored as '' so
		// it keeps following the brand colors; "Regenerate" clears them all.
		$clean['dark_mode']   = StyleTokens::sanitize_mode( $input['dark_mode'] ?? 'off' );
		$generated            = StyleTokens::generate_dark( $clean['tokens'] );
		$dark                 = $this->tokens->sanitize_dark( is_array( $input['dark_tokens'] ?? null ) ? $input['dark_tokens'] : array() );
		$clean['dark_tokens'] = array();
		foreach ( $dark as $token => $value ) {
			$clean['dark_tokens'][ $token ] = ! empty( $input['dark_reset'] ) || strtolower( $value ) === strtolower( $generated[ $token ] ) ? '' : $value;
		}

		return $clean;
	}

	/**
	 * Render the page.
	 */
	public function render(): void {
		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			return;
		}

		$settings = $this->settings->all();
		$name     = SettingsRepository::OPTION;
		$labels   = $this->token_labels();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Hosturia Builder', 'hosturia-builder' ); ?></h1>
			<form method="post" action="options.php">
				<?php settings_fields( self::GROUP ); ?>

				<h2><?php esc_html_e( 'Design tokens', 'hosturia-builder' ); ?></h2>
				<p><?php esc_html_e( 'Global colors used by every builder page. Changing one updates the whole site without rebuilding pages.', 'hosturia-builder' ); ?></p>
				<table class="form-table" role="presentation">
					<?php foreach ( StyleTokens::COLOR_TOKENS as $token ) : ?>
						<tr>
							<th scope="row"><label for="hb-token-<?php echo esc_attr( $token ); ?>"><?php echo esc_html( $labels[ $token ] ); ?></label></th>
							<td><input type="color" id="hb-token-<?php echo esc_attr( $token ); ?>" name="<?php echo esc_attr( $name . '[tokens][' . $token . ']' ); ?>" value="<?php echo esc_attr( (string) $settings['tokens'][ $token ] ); ?>"></td>
						</tr>
					<?php endforeach; ?>
					<tr>
						<th scope="row"><label for="hb-token-content-width"><?php esc_html_e( 'Content width', 'hosturia-builder' ); ?></label></th>
						<td>
							<input type="text" class="regular-text" id="hb-token-content-width" name="<?php echo esc_attr( $name . '[tokens][content_width]' ); ?>" value="<?php echo esc_attr( (string) $settings['tokens']['content_width'] ); ?>">
							<p class="description"><?php esc_html_e( 'For example 1200px or 75rem.', 'hosturia-builder' ); ?></p>
						</td>
					</tr>
					<?php
					foreach ( array(
						'font_heading' => __( 'Heading font', 'hosturia-builder' ),
						'font_body'    => __( 'Body font', 'hosturia-builder' ),
					) as $font => $font_label ) :
						?>
						<tr>
							<th scope="row"><label for="hb-token-<?php echo esc_attr( $font ); ?>"><?php echo esc_html( $font_label ); ?></label></th>
							<td><input type="text" class="large-text" dir="ltr" id="hb-token-<?php echo esc_attr( $font ); ?>" name="<?php echo esc_attr( $name . '[tokens][' . $font . ']' ); ?>" value="<?php echo esc_attr( (string) $settings['tokens'][ $font ] ); ?>"></td>
						</tr>
					<?php endforeach; ?>
				</table>

				<h2 id="dark-mode"><?php esc_html_e( 'Dark mode', 'hosturia-builder' ); ?></h2>
				<p><?php esc_html_e( 'Every design made with the site colors (and every library item) is ready for dark mode. Choose when it is used.', 'hosturia-builder' ); ?></p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="hb-dark-mode"><?php esc_html_e( 'Dark mode', 'hosturia-builder' ); ?></label></th>
						<td>
							<select id="hb-dark-mode" name="<?php echo esc_attr( $name . '[dark_mode]' ); ?>">
								<?php
								foreach ( array(
									'off'    => __( 'Off (always light)', 'hosturia-builder' ),
									'auto'   => __( "Follow the visitor's device (and the Dark mode toggle widget)", 'hosturia-builder' ),
									'always' => __( 'Always dark', 'hosturia-builder' ),
								) as $mode => $mode_label ) :
									?>
									<option value="<?php echo esc_attr( $mode ); ?>" <?php selected( $this->tokens->mode(), $mode ); ?>><?php echo esc_html( $mode_label ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<?php
					$dark      = $this->tokens->dark();
					$overrides = $this->tokens->dark_overrides();
					foreach ( StyleTokens::COLOR_TOKENS as $token ) :
						?>
						<tr>
							<th scope="row"><label for="hb-dark-<?php echo esc_attr( $token ); ?>">
								<?php
								/* translators: %s: color name, for example "Primary". */
								echo esc_html( sprintf( __( '%s (dark)', 'hosturia-builder' ), $labels[ $token ] ) );
								?>
							</label></th>
							<td>
								<input type="color" id="hb-dark-<?php echo esc_attr( $token ); ?>" name="<?php echo esc_attr( $name . '[dark_tokens][' . $token . ']' ); ?>" value="<?php echo esc_attr( $dark[ $token ] ); ?>">
								<span class="description"><?php echo '' === $overrides[ $token ] ? esc_html__( 'Generated from your colors', 'hosturia-builder' ) : esc_html__( 'Your color', 'hosturia-builder' ); ?></span>
							</td>
						</tr>
					<?php endforeach; ?>
					<tr>
						<th scope="row"></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $name . '[dark_reset]' ); ?>" value="1"> <?php esc_html_e( 'Regenerate all dark colors from my colors when saving', 'hosturia-builder' ); ?></label></td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Performance', 'hosturia-builder' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php foreach ( $this->optimizer_labels() as $key => $label ) : ?>
						<tr>
							<th scope="row"><?php echo esc_html( $label ); ?></th>
							<td><label><input type="checkbox" name="<?php echo esc_attr( $name . '[optimizer][' . $key . ']' ); ?>" value="1" <?php checked( ! empty( $settings['optimizer'][ $key ] ) ); ?>> <?php esc_html_e( 'Enabled on builder pages', 'hosturia-builder' ); ?></label></td>
						</tr>
					<?php endforeach; ?>
					<tr>
						<th scope="row"><label for="hb-inline-css"><?php esc_html_e( 'Inline CSS up to (bytes)', 'hosturia-builder' ); ?></label></th>
						<td>
							<input type="number" min="0" max="65536" class="small-text" id="hb-inline-css" name="<?php echo esc_attr( $name . '[inline_css_max_bytes]' ); ?>" value="<?php echo esc_attr( (string) $settings['inline_css_max_bytes'] ); ?>">
							<p class="description"><?php esc_html_e( 'Small page CSS is printed inline (no extra request). Larger CSS is loaded as one cached file.', 'hosturia-builder' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Debug', 'hosturia-builder' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Debug mode', 'hosturia-builder' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $name . '[debug]' ); ?>" value="1" <?php checked( ! empty( $settings['debug'] ) ); ?>> <?php esc_html_e( 'Write detailed logs', 'hosturia-builder' ); ?></label>
							<p class="description"><?php esc_html_e( 'Keep this off on live sites.', 'hosturia-builder' ); ?></p>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Translated token labels.
	 *
	 * @return array<string, string>
	 */
	private function token_labels(): array {
		return array(
			'primary'    => __( 'Primary', 'hosturia-builder' ),
			'secondary'  => __( 'Secondary', 'hosturia-builder' ),
			'accent'     => __( 'Accent', 'hosturia-builder' ),
			'text'       => __( 'Text', 'hosturia-builder' ),
			'muted'      => __( 'Muted text', 'hosturia-builder' ),
			'surface'    => __( 'Surface', 'hosturia-builder' ),
			'background' => __( 'Background', 'hosturia-builder' ),
		);
	}

	/**
	 * Translated optimizer labels.
	 *
	 * @return array<string, string>
	 */
	private function optimizer_labels(): array {
		return array(
			'emoji'        => __( 'Remove emoji script', 'hosturia-builder' ),
			'embeds'       => __( 'Remove embed script', 'hosturia-builder' ),
			'dashicons'    => __( 'Remove Dashicons for visitors', 'hosturia-builder' ),
			'core_presets' => __( 'Remove unused WordPress color and size presets', 'hosturia-builder' ),
		);
	}
}
