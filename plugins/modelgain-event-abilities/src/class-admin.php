<?php
/**
 * Minimal settings and diagnostics UI.
 *
 * @package ModelGainEventAbilities
 */

namespace ModelGain\WordPress\EventAbilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings page.
 */
final class Admin {
	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Provider.
	 *
	 * @var TecProvider
	 */
	private $provider;

	/**
	 * Constructor.
	 *
	 * @param Settings    $settings Settings.
	 * @param TecProvider $provider Provider.
	 */
	public function __construct( Settings $settings, TecProvider $provider ) {
		$this->settings = $settings;
		$this->provider = $provider;
	}

	/**
	 * Register admin hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_menu', array( $this, 'register_page' ) );
	}

	/**
	 * Register setting.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			'modelgain_event_abilities',
			Settings::OPTION,
			array(
				'type'              => 'object',
				'default'           => array(
					'external_exposure' => false,
				),
				'sanitize_callback' => array( $this->settings, 'sanitize' ),
			)
		);
	}

	/**
	 * Register Settings page.
	 *
	 * @return void
	 */
	public function register_page() {
		add_options_page(
			__( 'ModelGain Event Abilities', 'modelgain-event-abilities' ),
			__( 'Event Abilities', 'modelgain-event-abilities' ),
			'manage_options',
			'modelgain-event-abilities',
			array( $this, 'render' )
		);
	}

	/**
	 * Render settings and diagnostics.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage Event Abilities.', 'modelgain-event-abilities' ) );
		}

		$settings = $this->settings->all();
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'ModelGain Event Abilities', 'modelgain-event-abilities' ); ?></h1>
			<p><?php echo esc_html__( 'Expose a bounded event-management surface through the native WordPress Abilities API. External discovery is disabled by default.', 'modelgain-event-abilities' ); ?></p>

			<form method="post" action="options.php">
				<?php settings_fields( 'modelgain_event_abilities' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php echo esc_html__( 'External exposure', 'modelgain-event-abilities' ); ?></th>
						<td>
							<label>
								<input
									type="checkbox"
									name="<?php echo esc_attr( Settings::OPTION ); ?>[external_exposure]"
									value="1"
									<?php checked( $settings['external_exposure'], true ); ?>
								/>
								<?php echo esc_html__( 'Allow supported public clients, including WordPress REST Abilities and the official MCP Adapter, to discover these abilities.', 'modelgain-event-abilities' ); ?>
							</label>
							<p class="description"><?php echo esc_html__( 'Permission callbacks still run for every execution. Enabling this does not grant WordPress capabilities.', 'modelgain-event-abilities' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<h2><?php echo esc_html__( 'Diagnostics', 'modelgain-event-abilities' ); ?></h2>
			<table class="widefat striped">
				<tbody>
					<?php $this->diagnostic_row( __( 'WordPress Abilities API', 'modelgain-event-abilities' ), function_exists( 'wp_register_ability' ) ? __( 'Available', 'modelgain-event-abilities' ) : __( 'Unavailable', 'modelgain-event-abilities' ) ); ?>
					<?php $this->diagnostic_row( __( 'The Events Calendar', 'modelgain-event-abilities' ), $this->provider->is_available() ? __( 'Detected', 'modelgain-event-abilities' ) : __( 'Not detected', 'modelgain-event-abilities' ) ); ?>
					<?php $this->diagnostic_row( __( 'The Events Calendar version', 'modelgain-event-abilities' ), $this->provider->version() ? $this->provider->version() : '—' ); ?>
					<?php $this->diagnostic_row( __( 'Update boundary', 'modelgain-event-abilities' ), $this->provider->update_available() ? __( 'Available', 'modelgain-event-abilities' ) : __( 'Unavailable', 'modelgain-event-abilities' ) ); ?>
					<?php $this->diagnostic_row( __( 'External exposure', 'modelgain-event-abilities' ), $settings['external_exposure'] ? __( 'Enabled', 'modelgain-event-abilities' ) : __( 'Disabled', 'modelgain-event-abilities' ) ); ?>
					<tr>
						<th scope="row"><?php echo esc_html__( 'Declared abilities', 'modelgain-event-abilities' ); ?></th>
						<td>
							<?php foreach ( Abilities::names() as $ability_name ) : ?>
								<code><?php echo esc_html( $ability_name ); ?></code>
								<?php if ( function_exists( 'wp_has_ability' ) ) : ?>
									<?php echo wp_has_ability( $ability_name ) ? esc_html__( 'registered', 'modelgain-event-abilities' ) : esc_html__( 'not registered', 'modelgain-event-abilities' ); ?>
								<?php endif; ?>
								<br />
							<?php endforeach; ?>
						</td>
					</tr>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Render one diagnostics row.
	 *
	 * @param string $label Label.
	 * @param string $value Value.
	 * @return void
	 */
	private function diagnostic_row( $label, $value ) {
		?>
		<tr>
			<th scope="row"><?php echo esc_html( $label ); ?></th>
			<td><?php echo esc_html( $value ); ?></td>
		</tr>
		<?php
	}
}
