<?php
/**
 * Sidebar widget that displays one ad unit.
 *
 * @package TruceLabelAds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TLAds_Widget extends WP_Widget {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			'tlads_widget',
			__( 'Truce Label Ad', 'truce-label-ads' ),
			array( 'description' => __( 'Display one of your ad units.', 'truce-label-ads' ) )
		);
	}

	/**
	 * Register the widget.
	 *
	 * @return void
	 */
	public static function register() {
		register_widget( 'TLAds_Widget' );
	}

	/**
	 * Front-end output.
	 *
	 * @param array $args     Sidebar args.
	 * @param array $instance Saved values.
	 * @return void
	 */
	public function widget( $args, $instance ) {
		$id   = isset( $instance['unit_id'] ) ? (int) $instance['unit_id'] : 0;
		$unit = TLAds_Settings::unit( $id );
		if ( ! $unit ) {
			return;
		}
		$ad = TLAds_Render::render( $unit );
		if ( '' === $ad ) {
			return;
		}

		echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme markup.
		if ( ! empty( $instance['title'] ) ) {
			echo $args['before_title'] . esc_html( $instance['title'] ) . $args['after_title']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme markup.
		}
		echo $ad; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- controlled template output from TLAds_Networks.
		echo $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme markup.
	}

	/**
	 * Settings form.
	 *
	 * @param array $instance Saved values.
	 * @return void
	 */
	public function form( $instance ) {
		$title   = isset( $instance['title'] ) ? $instance['title'] : '';
		$unit_id = isset( $instance['unit_id'] ) ? (int) $instance['unit_id'] : 0;
		$units   = TLAds_Settings::units();
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title (optional):', 'truce-label-ads' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $title ); ?>" />
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'unit_id' ) ); ?>"><?php esc_html_e( 'Ad unit:', 'truce-label-ads' ); ?></label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'unit_id' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'unit_id' ) ); ?>">
				<option value="0"><?php esc_html_e( '— Select —', 'truce-label-ads' ); ?></option>
				<?php foreach ( $units as $u ) : ?>
					<option value="<?php echo (int) $u['id']; ?>" <?php selected( $unit_id, (int) $u['id'] ); ?>>
						<?php echo esc_html( $u['name'] ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</p>
		<?php
	}

	/**
	 * Save settings.
	 *
	 * @param array $new New values.
	 * @param array $old Old values.
	 * @return array
	 */
	public function update( $new, $old ) {
		return array(
			'title'   => isset( $new['title'] ) ? sanitize_text_field( $new['title'] ) : '',
			'unit_id' => isset( $new['unit_id'] ) ? (int) $new['unit_id'] : 0,
		);
	}
}
