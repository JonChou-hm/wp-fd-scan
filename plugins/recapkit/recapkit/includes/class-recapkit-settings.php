<?php
/**
 * Reports › Settings: branding, the optional review step and data clean-up, all in one option.
 *
 * @package RecapKit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings.
 */
final class RecapKit_Settings {

	const OPTION = 'recapkit_settings';

	/** Hooks. */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
	}

	/** Defaults, worked out at read time (the company name follows the site title). */
	public static function defaults() {
		return array(
			'company'     => wp_strip_all_tags( (string) get_bloginfo( 'name' ) ),
			'logo'        => 0,
			'accent'      => '#2f5bea',
			'cover'       => 'bold',
			'footer'      => '',
			'review'      => false,
			'approvers'   => array(),
			'watermark'   => __( 'DRAFT', 'recapkit' ),
			'delete_data' => false,
		);
	}

	/**
	 * One setting, or all of them.
	 *
	 * @param string|null $key Setting key.
	 * @return mixed
	 */
	public static function get( $key = null ) {
		$saved = get_option( self::OPTION, array() ); // cached by WordPress after the first read
		$all   = array_merge(
			self::defaults(),
			is_array( $saved ) ? array_filter(
				$saved,
				static function ( $v ) {
					return '' !== $v && null !== $v; }
			) : array()
		);
		return null === $key ? $all : ( $all[ $key ] ?? null );
	}

	/** The footer line, with {year} and {company} filled in. */
	public static function footer() {
		$footer = (string) self::get( 'footer' );
		if ( '' === $footer ) {
			$footer = '© {year} {company}';
		}
		return strtr(
			$footer,
			array(
				'{year}'    => wp_date( 'Y' ),
				'{company}' => (string) self::get( 'company' ),
			)
		);
	}

	/** Registers the option with its cleaner. */
	public static function register() {
		register_setting(
			'recapkit_settings',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => array(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Cleans the settings, whatever writes them.
	 *
	 * @param mixed $raw Posted settings.
	 * @return array
	 */
	public static function sanitize( $raw ) {
		$raw       = is_array( $raw ) ? $raw : array();
		$logo      = absint( $raw['logo'] ?? 0 );
		$approvers = array();
		foreach ( (array) ( $raw['approvers'] ?? array() ) as $user_id ) {
			$user = get_userdata( absint( $user_id ) );
			if ( $user && user_can( $user, 'edit_others_posts' ) ) {
				$approvers[] = $user->ID;
			}
		}
		return array(
			'company'     => RecapKit_Blocks::line( $raw['company'] ?? '', 120 ),
			'logo'        => $logo && wp_attachment_is_image( $logo ) ? $logo : 0,
			'accent'      => sanitize_hex_color( $raw['accent'] ?? '' ) ? sanitize_hex_color( $raw['accent'] ) : '#2f5bea',
			'cover'       => in_array( $raw['cover'] ?? '', array( 'bold', 'clean' ), true ) ? $raw['cover'] : 'bold',
			'footer'      => RecapKit_Blocks::line( $raw['footer'] ?? '', 160 ),
			'review'      => ! empty( $raw['review'] ),
			'approvers'   => array_values( array_unique( array_slice( $approvers, 0, 50 ) ) ),
			'watermark'   => RecapKit_Blocks::line( $raw['watermark'] ?? '', 30 ),
			'delete_data' => ! empty( $raw['delete_data'] ),
		);
	}

	/** The settings page. */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'recapkit-settings', RECAPKIT_URL . 'assets/js/settings.js', array( 'jquery', 'wp-color-picker' ), RecapKit_Plugin::ver( 'assets/js/settings.js' ), true );
		wp_localize_script(
			'recapkit-settings',
			'recapkitSettings',
			array(
				'choose' => __( 'Choose a logo', 'recapkit' ),
				'use'    => __( 'Use this logo', 'recapkit' ),
			)
		);

		$s         = self::get();
		$name      = self::OPTION;
		$logo_url  = $s['logo'] ? wp_get_attachment_image_url( (int) $s['logo'], 'medium' ) : '';
		$approvers = get_users(
			array(
				'capability' => 'edit_others_posts',
				'fields'     => array( 'ID', 'display_name' ),
				'number'     => 200,
				'orderby'    => 'display_name',
			)
		);
		?>
		<div class="wrap recapkit-wrap">
			<h1><?php esc_html_e( 'Report settings', 'recapkit' ); ?></h1>
			<?php settings_errors(); ?>
			<form method="post" action="options.php" class="recapkit-settings">
				<?php settings_fields( 'recapkit_settings' ); ?>

				<h2><?php esc_html_e( 'Branding', 'recapkit' ); ?></h2>
				<p class="recapkit-lead"><?php esc_html_e( 'How every report and PDF looks.', 'recapkit' ); ?></p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="recapkit-company"><?php esc_html_e( 'Company name', 'recapkit' ); ?></label></th>
						<td><input type="text" class="regular-text" id="recapkit-company" name="<?php echo esc_attr( $name ); ?>[company]" value="<?php echo esc_attr( $s['company'] ); ?>" maxlength="120"></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Logo', 'recapkit' ); ?></th>
						<td>
							<div class="recapkit-logo-field">
								<img class="recapkit-logo-preview" src="<?php echo esc_url( $logo_url ? $logo_url : '' ); ?>" alt="" <?php echo $logo_url ? '' : 'hidden'; ?>>
								<input type="hidden" name="<?php echo esc_attr( $name ); ?>[logo]" value="<?php echo esc_attr( (string) $s['logo'] ); ?>" class="recapkit-logo-id">
								<button type="button" class="button recapkit-logo-choose"><?php esc_html_e( 'Choose logo', 'recapkit' ); ?></button>
								<button type="button" class="button-link recapkit-logo-remove" <?php echo $logo_url ? '' : 'hidden'; ?>><?php esc_html_e( 'Remove', 'recapkit' ); ?></button>
							</div>
							<p class="description"><?php esc_html_e( 'A PNG or JPG from the media library. Shown on the cover.', 'recapkit' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="recapkit-accent"><?php esc_html_e( 'Accent colour', 'recapkit' ); ?></label></th>
						<td><input type="text" id="recapkit-accent" class="recapkit-color" name="<?php echo esc_attr( $name ); ?>[accent]" value="<?php echo esc_attr( $s['accent'] ); ?>" data-default-color="#2f5bea"></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Cover', 'recapkit' ); ?></th>
						<td>
							<fieldset class="recapkit-cover-choice">
								<legend class="screen-reader-text"><?php esc_html_e( 'Cover', 'recapkit' ); ?></legend>
								<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[cover]" value="bold" <?php checked( $s['cover'], 'bold' ); ?>> <span class="recapkit-cover-sample is-bold" style="background:<?php echo esc_attr( $s['accent'] ); ?>;border-color:<?php echo esc_attr( $s['accent'] ); ?>" aria-hidden="true"></span> <?php esc_html_e( 'Bold: the accent colour fills the cover', 'recapkit' ); ?></label>
								<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[cover]" value="clean" <?php checked( $s['cover'], 'clean' ); ?>> <span class="recapkit-cover-sample is-clean" style="background:linear-gradient(90deg,<?php echo esc_attr( $s['accent'] ); ?> 0 5px,#fff 5px)" aria-hidden="true"></span> <?php esc_html_e( 'Clean: white, with an accent stripe', 'recapkit' ); ?></label>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="recapkit-footer"><?php esc_html_e( 'Footer', 'recapkit' ); ?></label></th>
						<td>
							<input type="text" class="regular-text" id="recapkit-footer" name="<?php echo esc_attr( $name ); ?>[footer]" value="<?php echo esc_attr( $s['footer'] ); ?>" placeholder="<?php echo esc_attr( '© {year} {company}' ); ?>" maxlength="160">
							<p class="description"><?php esc_html_e( 'At the bottom of every page. {year} and {company} are filled in.', 'recapkit' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Review', 'recapkit' ); ?></h2>
				<p class="recapkit-lead"><?php esc_html_e( 'Optional: have reports approved before they go out.', 'recapkit' ); ?></p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Approval', 'recapkit' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[review]" value="1" <?php checked( $s['review'] ); ?>> <?php esc_html_e( 'Reports need approval before the final PDF', 'recapkit' ); ?></label>
							<p class="description"><?php esc_html_e( 'Until a report is approved, its PDF carries a watermark. Once approved, only approvers can change it.', 'recapkit' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Approvers', 'recapkit' ); ?></th>
						<td>
							<fieldset class="recapkit-approvers">
								<legend class="screen-reader-text"><?php esc_html_e( 'Approvers', 'recapkit' ); ?></legend>
								<?php foreach ( $approvers as $user ) : ?>
									<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[approvers][]" value="<?php echo esc_attr( (string) $user->ID ); ?>" <?php checked( in_array( (int) $user->ID, (array) $s['approvers'], true ) ); ?>> <?php echo esc_html( $user->display_name ); ?></label>
								<?php endforeach; ?>
							</fieldset>
							<p class="description"><?php esc_html_e( 'None ticked: every editor and administrator can approve.', 'recapkit' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="recapkit-watermark"><?php esc_html_e( 'Watermark', 'recapkit' ); ?></label></th>
						<td><input type="text" id="recapkit-watermark" name="<?php echo esc_attr( $name ); ?>[watermark]" value="<?php echo esc_attr( $s['watermark'] ); ?>" maxlength="30"></td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Data', 'recapkit' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'When deleted', 'recapkit' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[delete_data]" value="1" <?php checked( $s['delete_data'] ); ?>> <?php esc_html_e( 'Delete all reports, templates and settings when the plugin is deleted', 'recapkit' ); ?></label>
							<p class="description"><?php esc_html_e( 'Off: they stay in the database, ready if the plugin is installed again.', 'recapkit' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button( __( 'Save settings', 'recapkit' ) ); ?>
			</form>
		</div>
		<?php
	}
}
