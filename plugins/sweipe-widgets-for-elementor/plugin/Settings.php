<?php
/**
 * Settings screen for the free build.
 *
 * One page under Settings: the Facebook App ID and page URL the four Facebook widgets
 * read, stored in the same option the companion plugin uses, so nothing is lost if a
 * site later moves to the Sweipe theme.
 *
 * @package MobiusStudio\SweipeWidgets
 */

namespace MobiusStudio\SweipeWidgets;

/**
 * Settings → Sweipe Widgets.
 */
final class Settings {

	public const OPTION = 'sweipe_social_integrations';
	public const PAGE   = 'sweipe-widgets-for-elementor';

	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_page' ) );
		add_action( 'admin_init', array( self::class, 'register_settings' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SWEIPE_WIDGETS_FILE ), array( self::class, 'action_links' ) );
	}

	public static function add_page(): void {
		add_options_page(
			__( 'Sweipe Widgets', 'sweipe-widgets-for-elementor' ),
			__( 'Sweipe Widgets', 'sweipe-widgets-for-elementor' ),
			'manage_options',
			self::PAGE,
			array( self::class, 'render' )
		);
	}

	/**
	 * @param string[] $links Existing plugin row links.
	 * @return string[]
	 */
	public static function action_links( array $links ): array {
		$url = admin_url( 'options-general.php?page=' . self::PAGE );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'sweipe-widgets-for-elementor' ) . '</a>' );
		return $links;
	}

	public static function register_settings(): void {
		register_setting(
			self::PAGE,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( self::class, 'sanitize' ),
				'default'           => array(),
			)
		);

		add_settings_section(
			'sweipe_widgets_facebook',
			__( 'Facebook widgets', 'sweipe-widgets-for-elementor' ),
			static function (): void {
				echo '<p>' . esc_html__( 'The Facebook Button, Comments, Embed and Page widgets load the Facebook SDK, which needs an App ID from developers.facebook.com. Leave both fields empty if you do not use them.', 'sweipe-widgets-for-elementor' ) . '</p>';
			},
			self::PAGE
		);

		add_settings_field(
			'facebook_app_id',
			__( 'Facebook App ID', 'sweipe-widgets-for-elementor' ),
			array( self::class, 'field' ),
			self::PAGE,
			'sweipe_widgets_facebook',
			array( 'key' => 'facebook_app_id' )
		);
		add_settings_field(
			'facebook_page_url',
			__( 'Default Facebook page URL', 'sweipe-widgets-for-elementor' ),
			array( self::class, 'field' ),
			self::PAGE,
			'sweipe_widgets_facebook',
			array( 'key' => 'facebook_page_url' )
		);
	}

	/**
	 * @param mixed $input Raw option value.
	 * @return array<string,string>
	 */
	public static function sanitize( $input ): array {
		$input    = is_array( $input ) ? $input : array();
		$existing = get_option( self::OPTION, array() );
		$existing = is_array( $existing ) ? $existing : array();

		$existing['facebook_app_id']   = isset( $input['facebook_app_id'] ) ? preg_replace( '/[^0-9]/', '', (string) $input['facebook_app_id'] ) : '';
		$existing['facebook_page_url'] = isset( $input['facebook_page_url'] ) ? esc_url_raw( (string) $input['facebook_page_url'] ) : '';

		return $existing;
	}

	/**
	 * @param array{key:string} $args Field arguments.
	 */
	public static function field( array $args ): void {
		$options = get_option( self::OPTION, array() );
		$value   = is_array( $options ) && isset( $options[ $args['key'] ] ) ? (string) $options[ $args['key'] ] : '';
		printf(
			'<input type="text" class="regular-text" id="%1$s" name="%2$s[%1$s]" value="%3$s" />',
			esc_attr( $args['key'] ),
			esc_attr( self::OPTION ),
			esc_attr( $value )
		);
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Sweipe Widgets for Elementor', 'sweipe-widgets-for-elementor' ); ?></h1>
			<p>
				<?php
				printf(
					/* translators: 1: number of widgets, 2: link to the Sweipe theme page. */
					esc_html__( 'This plugin adds %1$s widgets to the Elementor editor under the "Sweipe" category. They are the same widgets that ship with the %2$s, where they come with a mobile-first theme, eleven demo sites and an AI site builder.', 'sweipe-widgets-for-elementor' ),
					esc_html( (string) count( \MobiusStudio\SweipeWidgets\Elementor\ElementorManager::widget_names() ) ),
					'<a href="https://mobius.studio/themes/sweipe-responsive-wordpress-mobile-theme/?utm_source=sweipe-widgets&amp;utm_medium=plugin" target="_blank" rel="noopener">' . esc_html__( 'Sweipe WordPress theme', 'sweipe-widgets-for-elementor' ) . '</a>'
				);
				?>
			</p>
			<form action="options.php" method="post">
				<?php
				settings_fields( self::PAGE );
				do_settings_sections( self::PAGE );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}
}
