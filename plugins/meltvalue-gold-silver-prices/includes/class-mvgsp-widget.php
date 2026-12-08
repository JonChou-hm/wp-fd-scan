<?php
/**
 * Classic widget for sidebars and footers.
 *
 * @package MeltValue_Prices
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * "MeltValue Gold & Silver Prices" widget.
 */
class MVGSP_Widget extends WP_Widget {

	/**
	 * Sets up the widget.
	 */
	public function __construct() {
		parent::__construct(
			'mvgsp_prices',
			__( 'MeltValue Gold & Silver Prices', 'meltvalue-gold-silver-prices' ),
			array(
				'description'                 => __( 'Live gold, silver, platinum and palladium prices.', 'meltvalue-gold-silver-prices' ),
				'customize_selective_refresh' => true,
			)
		);
	}

	/**
	 * Front-end output.
	 *
	 * @param array $args     Sidebar arguments.
	 * @param array $instance Saved widget settings.
	 */
	public function widget( $args, $instance ) {
		$instance = wp_parse_args( (array) $instance, $this->defaults() );

		echo wp_kses_post( $args['before_widget'] );
		if ( '' !== $instance['title'] ) {
			echo wp_kses_post( $args['before_title'] ) . esc_html( apply_filters( 'widget_title', $instance['title'], $instance, $this->id_base ) ) . wp_kses_post( $args['after_title'] );
		}
		// The widget title above replaces the box's own heading.
		$html = MVGSP_Render::render(
			array(
				'metals'      => $instance['metals'],
				'unit'        => $instance['unit'],
				'show_change' => (bool) $instance['show_change'],
				'theme'       => $instance['theme'],
				'title'       => '',
			)
		);
		echo wp_kses( $html, MVGSP_Render::allowed_html() );
		echo wp_kses_post( $args['after_widget'] );
	}

	/**
	 * Defaults for a new widget, taken from the plugin settings.
	 *
	 * @return array
	 */
	private function defaults() {
		$s = MVGSP_Settings::get();
		return array(
			'title'       => $s['title'],
			'metals'      => $s['metals'],
			'unit'        => $s['unit'],
			'show_change' => $s['show_change'],
			'theme'       => $s['theme'],
		);
	}

	/**
	 * Admin form.
	 *
	 * @param array $instance Saved widget settings.
	 * @return string
	 */
	public function form( $instance ) {
		$instance = wp_parse_args( (array) $instance, $this->defaults() );
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title:', 'meltvalue-gold-silver-prices' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $instance['title'] ); ?>" />
		</p>
		<p><?php esc_html_e( 'Metals:', 'meltvalue-gold-silver-prices' ); ?><br />
			<?php foreach ( MVGSP_Settings::metals() as $slug => $label ) : ?>
				<label style="margin-right:10px">
					<input type="checkbox" name="<?php echo esc_attr( $this->get_field_name( 'metals' ) ); ?>[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, (array) $instance['metals'], true ) ); ?> />
					<?php echo esc_html( $label ); ?>
				</label>
			<?php endforeach; ?>
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'unit' ) ); ?>"><?php esc_html_e( 'Unit:', 'meltvalue-gold-silver-prices' ); ?></label>
			<select id="<?php echo esc_attr( $this->get_field_id( 'unit' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'unit' ) ); ?>">
				<option value="oz" <?php selected( $instance['unit'], 'oz' ); ?>><?php esc_html_e( 'Per troy ounce', 'meltvalue-gold-silver-prices' ); ?></option>
				<option value="gram" <?php selected( $instance['unit'], 'gram' ); ?>><?php esc_html_e( 'Per gram', 'meltvalue-gold-silver-prices' ); ?></option>
			</select>
			<label for="<?php echo esc_attr( $this->get_field_id( 'theme' ) ); ?>" style="margin-left:10px"><?php esc_html_e( 'Style:', 'meltvalue-gold-silver-prices' ); ?></label>
			<select id="<?php echo esc_attr( $this->get_field_id( 'theme' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'theme' ) ); ?>">
				<option value="light" <?php selected( $instance['theme'], 'light' ); ?>><?php esc_html_e( 'Light', 'meltvalue-gold-silver-prices' ); ?></option>
				<option value="dark" <?php selected( $instance['theme'], 'dark' ); ?>><?php esc_html_e( 'Dark', 'meltvalue-gold-silver-prices' ); ?></option>
			</select>
		</p>
		<p>
			<label><input type="checkbox" name="<?php echo esc_attr( $this->get_field_name( 'show_change' ) ); ?>" value="1" <?php checked( (int) $instance['show_change'], 1 ); ?> /> <?php esc_html_e( "Show today's change", 'meltvalue-gold-silver-prices' ); ?></label>
		</p>
		<?php
		return '';
	}

	/**
	 * Saves widget settings.
	 *
	 * @param array $new_instance Submitted values.
	 * @param array $old_instance Previous values.
	 * @return array
	 */
	public function update( $new_instance, $old_instance ) {
		$metals = isset( $new_instance['metals'] ) ? array_map( 'sanitize_key', (array) $new_instance['metals'] ) : array();
		$metals = array_values( array_intersect( array_keys( MVGSP_Settings::metals() ), $metals ) );

		return array(
			'title'       => isset( $new_instance['title'] ) ? sanitize_text_field( $new_instance['title'] ) : '',
			'metals'      => $metals ? $metals : array( 'gold' ),
			'unit'        => isset( $new_instance['unit'] ) && 'gram' === $new_instance['unit'] ? 'gram' : 'oz',
			'show_change' => empty( $new_instance['show_change'] ) ? 0 : 1,
			'theme'       => isset( $new_instance['theme'] ) && 'dark' === $new_instance['theme'] ? 'dark' : 'light',
		);
	}
}
