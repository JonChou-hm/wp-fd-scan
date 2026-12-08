<?php
/**
 * Classic "Været Widget" (Appearance > Widgets, Customizer, Legacy Widget block).
 *
 * The widget id and the stored setting names are unchanged from 1.0.0, so
 * widgets that are already placed keep working after the update.
 *
 * @package Været
 * @since   1.0.0
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class vaeret_widget extends WP_Widget {

	/** Background colours that 1.0.0 stored when the user never picked one. */
	const LEGACY_DEFAULT_BG = '#becffb';
	const LEGACY_FORM_BG    = '#eff3ff';

	public function __construct() {
		parent::__construct(
			'vaeret_widget',
			'Været Widget',
			array(
				'classname'                   => 'vaeret_widget',
				'description'                 => 'Norwegian weather forecast widget.',
				'customize_selective_refresh' => true,
			)
		);
	}

	/**
	 * Convert a stored instance (1.0.0 or 2.0.0 format) to renderer settings.
	 *
	 * @param array $instance Stored instance.
	 * @return array
	 */
	public static function instance_to_settings( $instance ) {
		$instance = is_array( $instance ) ? $instance : array();

		$background = isset( $instance['backgroundColor'] ) ? vaeret_sanitize_color( $instance['backgroundColor'] ) : '';
		if ( self::LEGACY_DEFAULT_BG === $background || self::LEGACY_FORM_BG === $background ) {
			$background = '';
		}

		if ( isset( $instance['theme'] ) ) {
			$theme = $instance['theme'];
		} else {
			$theme = $background ? 'custom' : 'auto';
		}

		$width = ( isset( $instance['widgetWidth'] ) && 'tight' === $instance['widgetWidth'] ) ? 'tight' : 'full';

		return array(
			'city'        => isset( $instance['city'] ) ? $instance['city'] : '',
			'country'     => isset( $instance['country'] ) ? $instance['country'] : 'Norway',
			'language'    => isset( $instance['language'] ) ? $instance['language'] : 'norwegian',
			'days'        => isset( $instance['days'] ) ? $instance['days'] : 3,
			'showCurrent' => isset( $instance['showCurrent'] ) ? $instance['showCurrent'] : 'on',
			'showDetails' => isset( $instance['showWind'] ) ? $instance['showWind'] : '',
			'showSun'     => isset( $instance['showSunrise'] ) ? $instance['showSunrise'] : '',
			'theme'       => $theme,
			'unit'        => isset( $instance['unit'] ) ? $instance['unit'] : 'c',
			'width'       => $width,
			'title'       => isset( $instance['widgetHeader'] ) ? $instance['widgetHeader'] : '',
			'background'  => $background,
			'textColor'   => isset( $instance['textColor'] ) ? $instance['textColor'] : '',
		);
	}

	public function widget( $args, $instance ) {
		echo $args['before_widget']; // Provided by the theme.
		echo vaeret_render_widget( self::instance_to_settings( $instance ) ); // Escaped in the renderer.
		echo $args['after_widget']; // Provided by the theme.
	}

	/**
	 * Print a <select>.
	 *
	 * @param string $field   Field name.
	 * @param string $current Current value.
	 * @param array  $options value => label.
	 * @param string $key     Preview key (data-vaeret).
	 */
	private function select( $field, $current, $options, $key = '' ) {
		printf( '<select class="widefat" data-vaeret="%s" id="%s" name="%s">', esc_attr( $key ), esc_attr( $this->get_field_id( $field ) ), esc_attr( $this->get_field_name( $field ) ) );
		foreach ( $options as $value => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $value ), selected( (string) $current, (string) $value, false ), esc_html( $label ) );
		}
		echo '</select>';
	}

	public function form( $instance ) {
		$s = vaeret_sanitize_settings( self::instance_to_settings( $instance ) );
		if ( empty( $instance['city'] ) ) {
			$s['days']        = 5;
			$s['showDetails'] = true;
			$s['showSun']     = true;
		}
		$background = $s['background'] ? $s['background'] : '#a21caf';
		$text_color = $s['textColor'] ? $s['textColor'] : '#ffffff';
		$themes     = array(
			'auto'   => 'Auto',
			'dark'   => 'Dark',
			'light'  => 'Light',
			'custom' => 'Custom',
		);
		?>
		<div class="vaeret-form" data-vaeret-form>

			<div class="vaeret-form__section">
				<span class="vaeret-form__label">Location</span>
				<div class="vaeret-form__row">
					<p>
						<label for="<?php echo esc_attr( $this->get_field_id( 'city' ) ); ?>">City</label>
						<input class="widefat" data-vaeret="city" type="text" placeholder="Oslo" id="<?php echo esc_attr( $this->get_field_id( 'city' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'city' ) ); ?>" value="<?php echo esc_attr( $s['city'] ); ?>" />
					</p>
					<p>
						<label for="<?php echo esc_attr( $this->get_field_id( 'country' ) ); ?>">Country</label>
						<input class="widefat" data-vaeret="country" type="text" placeholder="Norway" id="<?php echo esc_attr( $this->get_field_id( 'country' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'country' ) ); ?>" value="<?php echo esc_attr( $s['country'] ); ?>" />
					</p>
				</div>
				<p class="vaeret-form__hint">Try the English name if the preview shows the wrong place.</p>
				<p>
					<label for="<?php echo esc_attr( $this->get_field_id( 'widgetHeader' ) ); ?>">Title <span class="vaeret-form__opt">(optional)</span></label>
					<input class="widefat" data-vaeret="title" type="text" placeholder="Været i <?php echo esc_attr( $s['city'] ); ?>" id="<?php echo esc_attr( $this->get_field_id( 'widgetHeader' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'widgetHeader' ) ); ?>" value="<?php echo esc_attr( $s['title'] ); ?>" />
				</p>
			</div>

			<div class="vaeret-form__section">
				<span class="vaeret-form__label">Show</span>
				<div class="vaeret-form__row">
					<p>
						<label for="<?php echo esc_attr( $this->get_field_id( 'language' ) ); ?>">Language</label>
						<?php $this->select( 'language', $s['language'], array( 'norwegian' => 'Norwegian', 'english' => 'English' ), 'language' ); ?>
					</p>
					<p>
						<label for="<?php echo esc_attr( $this->get_field_id( 'unit' ) ); ?>">Temperature</label>
						<?php $this->select( 'unit', $s['unit'], array( 'c' => 'Celsius (°C)', 'f' => 'Fahrenheit (°F)' ), 'unit' ); ?>
					</p>
				</div>
				<p class="vaeret-form__days">
					<label for="<?php echo esc_attr( $this->get_field_id( 'days' ) ); ?>">Forecast days <output><?php echo (int) $s['days']; ?></output></label>
					<input type="range" min="0" max="7" step="1" data-vaeret="days" id="<?php echo esc_attr( $this->get_field_id( 'days' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'days' ) ); ?>" value="<?php echo (int) $s['days']; ?>" />
				</p>
				<?php
				$this->toggle( 'showCurrent', $s['showCurrent'], 'Current weather' );
				$this->toggle( 'showWind', $s['showDetails'], 'Humidity, wind and rain' );
				$this->toggle( 'showSunrise', $s['showSun'], 'Sunrise and sunset' );
				?>
			</div>

			<div class="vaeret-form__section">
				<span class="vaeret-form__label">Style</span>
				<div class="vaeret-swatches" role="radiogroup" aria-label="Style">
					<?php foreach ( $themes as $value => $label ) : ?>
						<label class="vaeret-swatch vaeret-swatch--<?php echo esc_attr( $value ); ?>">
							<input type="radio" data-vaeret="theme" name="<?php echo esc_attr( $this->get_field_name( 'theme' ) ); ?>" value="<?php echo esc_attr( $value ); ?>"<?php checked( $s['theme'], $value ); ?> />
							<span class="vaeret-swatch__chip" aria-hidden="true"></span>
							<span class="vaeret-swatch__name"><?php echo esc_html( $label ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
				<div class="vaeret-form__row vaeret-form__colors"<?php echo 'custom' === $s['theme'] ? '' : ' hidden'; ?>>
					<p>
						<label for="<?php echo esc_attr( $this->get_field_id( 'backgroundColor' ) ); ?>">Background</label>
						<input type="color" data-vaeret="bg" id="<?php echo esc_attr( $this->get_field_id( 'backgroundColor' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'backgroundColor' ) ); ?>" value="<?php echo esc_attr( $background ); ?>" />
					</p>
					<p>
						<label for="<?php echo esc_attr( $this->get_field_id( 'textColor' ) ); ?>">Text</label>
						<input type="color" data-vaeret="text" id="<?php echo esc_attr( $this->get_field_id( 'textColor' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'textColor' ) ); ?>" value="<?php echo esc_attr( $text_color ); ?>" />
					</p>
				</div>
				<p>
					<label for="<?php echo esc_attr( $this->get_field_id( 'widgetWidth' ) ); ?>">Width</label>
					<?php $this->select( 'widgetWidth', 'tight' === $s['width'] ? 'tight' : '100', array( '100' => 'Fill the available space', 'tight' => 'Compact, centred' ), 'width' ); ?>
				</p>
			</div>

			<div class="vaeret-form__section">
				<span class="vaeret-form__label">Preview</span>
				<div class="vaeret-form__preview"></div>
			</div>

			<p class="vaeret-form__tip">
				Tip: you can also use the <strong>Været</strong> block, or a shortcode from the
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=vaeret-settings' ) ); ?>">shortcode builder</a>.
			</p>
		</div>
		<?php
		return '';
	}

	/**
	 * Print a switch-style checkbox stored as "on" / "false" (the 1.0.0 format).
	 *
	 * @param string $field Field name.
	 * @param bool   $on    Checked.
	 * @param string $label Label.
	 */
	private function toggle( $field, $on, $label ) {
		$map = array(
			'showCurrent' => 'current',
			'showWind'    => 'details',
			'showSunrise' => 'sun',
		);
		printf(
			'<label class="vaeret-switch" for="%1$s"><input type="checkbox" data-vaeret="%5$s" id="%1$s" name="%2$s"%3$s /><span class="vaeret-switch__track" aria-hidden="true"></span><span>%4$s</span></label>',
			esc_attr( $this->get_field_id( $field ) ),
			esc_attr( $this->get_field_name( $field ) ),
			checked( $on, true, false ),
			esc_html( $label ),
			esc_attr( $map[ $field ] )
		);
	}

	public function update( $new_instance, $old_instance ) {
		$s = vaeret_sanitize_settings(
			array(
				'city'        => isset( $new_instance['city'] ) ? $new_instance['city'] : '',
				'country'     => isset( $new_instance['country'] ) ? $new_instance['country'] : '',
				'title'       => isset( $new_instance['widgetHeader'] ) ? $new_instance['widgetHeader'] : '',
				'language'    => isset( $new_instance['language'] ) ? $new_instance['language'] : '',
				'unit'        => isset( $new_instance['unit'] ) ? $new_instance['unit'] : '',
				'days'        => isset( $new_instance['days'] ) ? $new_instance['days'] : 0,
				'theme'       => isset( $new_instance['theme'] ) ? $new_instance['theme'] : '',
				'width'       => ( isset( $new_instance['widgetWidth'] ) && 'tight' === $new_instance['widgetWidth'] ) ? 'tight' : 'full',
				'background'  => isset( $new_instance['backgroundColor'] ) ? $new_instance['backgroundColor'] : '',
				'textColor'   => isset( $new_instance['textColor'] ) ? $new_instance['textColor'] : '',
				'showCurrent' => ! empty( $new_instance['showCurrent'] ),
				'showDetails' => ! empty( $new_instance['showWind'] ),
				'showSun'     => ! empty( $new_instance['showSunrise'] ),
			)
		);

		// Stored in the 1.0.0 key names so downgrades keep working too.
		return array(
			'city'            => $s['city'],
			'country'         => $s['country'],
			'widgetHeader'    => $s['title'],
			'language'        => $s['language'],
			'unit'            => $s['unit'],
			'days'            => (string) $s['days'],
			'theme'           => $s['theme'],
			'widgetWidth'     => 'tight' === $s['width'] ? 'tight' : '100',
			'backgroundColor' => $s['background'],
			'textColor'       => $s['textColor'],
			'showCurrent'     => $s['showCurrent'] ? 'on' : 'false',
			'showWind'        => $s['showDetails'] ? 'on' : 'false',
			'showSunrise'     => $s['showSun'] ? 'on' : 'false',
		);
	}
}

/**
 * Register the classic widget.
 */
function jpen_register_vaeret_widget() {
	register_widget( 'vaeret_widget' );
}
add_action( 'widgets_init', 'jpen_register_vaeret_widget' );
