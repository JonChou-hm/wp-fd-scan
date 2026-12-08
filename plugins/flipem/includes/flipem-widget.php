<?php
/*
FlipEm
Copyright (c) 2026 Andrei Petcu
Author: Andrei Petcu <hello@andreipetcu.com>
License: GNU General Public License v2.0 (GPLv2)
❤︎: FFF
*/

/**
 * Widget for FlipEm cards.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * FlipEm widget class.
 */
class FlipEm_Widget extends WP_Widget {

	/**
	 * Setup widget.
	 */
	public function __construct() {
		parent::__construct(
			'flipem_widget',
			__( 'FlipEm Card', 'flipem' ),
			array(
				'classname'   => 'flipem-widget',
				'description' => __( 'Display a FlipEm card in a sidebar.', 'flipem' ),
			)
		);
	}

	/**
	 * Output widget front-end HTML.
	 *
	 * @param array $args Display arguments.
	 * @param array $instance Saved values.
	 */
	public function widget( $args, $instance ) {
		$instance = wp_parse_args( (array) $instance, $this->flipem_get_widget_defaults() );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Wrapper markup comes from core/theme widget args.
		echo $args['before_widget'];

		$title = isset( $instance['title'] ) ? $instance['title'] : '';
		$title = apply_filters( 'widget_title', $title, $instance, $this->id_base );
		if ( '' !== $title ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Wrapper markup comes from core/theme widget args.
			echo $args['before_title'] . esc_html( $title ) . $args['after_title'];
		}

		$card_atts = array(
			'type'          => $instance['type'],
			'direction'     => $instance['direction'],
			'autoflip'      => $instance['autoflip'],
			'autoflipstart' => $instance['autoflipstart'],
			'float'         => $instance['float'],
			'margin'        => $instance['margin'],
			'width'         => $instance['width'],
			'height'        => $instance['height'],
			'border'        => $instance['border'],
			'borderradius'  => $instance['borderradius'],
			'padding'       => $instance['padding'],
			'background'    => $instance['background'],
			'backgroundimagefront' => $instance['backgroundimagefront'],
			'backgroundimageback' => $instance['backgroundimageback'],
			'backgroundrepeat' => $instance['backgroundrepeat'],
			'backgroundsize' => $instance['backgroundsize'],
			'backgroundposition' => $instance['backgroundposition'],
			'color'         => $instance['color'],
			'textalign'     => $instance['textalign'],
		);

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Card renderer outputs controlled markup with sanitized attributes.
		echo flipem_render_card(
			array(
				'atts'  => $card_atts,
				'front' => isset( $instance['front'] ) ? $instance['front'] : '',
				'back'  => isset( $instance['back'] ) ? $instance['back'] : '',
			)
		);

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Wrapper markup comes from core/theme widget args.
		echo $args['after_widget'];
	}

	/**
	 * Save widget values.
	 *
	 * @param array $new_instance New values.
	 * @param array $old_instance Old values.
	 * @return array
	 */
	public function update( $new_instance, $old_instance ) {
		unset( $old_instance );

		$defaults = flipem_get_options();
		$clean    = $this->flipem_get_widget_defaults();
		$new_instance = wp_parse_args( (array) $new_instance, $clean );

		$clean['title']         = sanitize_text_field( $new_instance['title'] );
		$clean['type']          = flipem_sanitize_type( $new_instance['type'], $defaults['type'] );
		$clean['direction']     = flipem_sanitize_direction( $new_instance['direction'], $defaults['direction'] );
		$clean['autoflip']      = (string) flipem_sanitize_positive_int( $new_instance['autoflip'], $defaults['autoflip'] );
		$clean['autoflipstart'] = (string) flipem_sanitize_positive_int( $new_instance['autoflipstart'], $defaults['autoflipstart'] );
		$clean['float']         = flipem_sanitize_float( $new_instance['float'], $defaults['float'] );
		$clean['margin']        = flipem_sanitize_css_box_value( $new_instance['margin'], $defaults['margin'], true );
		$clean['width']         = flipem_sanitize_css_size_value( $new_instance['width'], $defaults['width'], true );
		$clean['height']        = flipem_sanitize_css_size_value( $new_instance['height'], $defaults['height'], true );
		$clean['border']        = flipem_sanitize_border( $new_instance['border'], $defaults['border'] );
		$clean['borderradius']  = flipem_sanitize_border_radius( $new_instance['borderradius'], $defaults['borderradius'] );
		$clean['padding']       = flipem_sanitize_css_box_value( $new_instance['padding'], $defaults['padding'], false );
		$clean['background']    = flipem_sanitize_css_color( $new_instance['background'], $defaults['background'] );
		$clean['backgroundimagefront'] = flipem_sanitize_background_image( $new_instance['backgroundimagefront'], $defaults['backgroundimagefront'] );
		$clean['backgroundimageback'] = flipem_sanitize_background_image( $new_instance['backgroundimageback'], $defaults['backgroundimageback'] );
		$clean['backgroundrepeat'] = flipem_sanitize_background_repeat( $new_instance['backgroundrepeat'], $defaults['backgroundrepeat'] );
		$clean['backgroundsize'] = flipem_sanitize_background_size( $new_instance['backgroundsize'], $defaults['backgroundsize'] );
		$clean['backgroundposition'] = flipem_sanitize_background_position( $new_instance['backgroundposition'], $defaults['backgroundposition'] );
		$clean['color']         = flipem_sanitize_css_color( $new_instance['color'], $defaults['color'] );
		$clean['textalign']     = flipem_sanitize_textalign( $new_instance['textalign'], $defaults['textalign'] );

		if ( current_user_can( 'unfiltered_html' ) ) {
			$clean['front'] = isset( $new_instance['front'] ) ? (string) $new_instance['front'] : '';
			$clean['back']  = isset( $new_instance['back'] ) ? (string) $new_instance['back'] : '';
		} else {
			$clean['front'] = isset( $new_instance['front'] ) ? wp_kses_post( $new_instance['front'] ) : '';
			$clean['back']  = isset( $new_instance['back'] ) ? wp_kses_post( $new_instance['back'] ) : '';
		}

		return $clean;
	}

	/**
	 * Render admin form.
	 *
	 * @param array $instance Saved values.
	 */
	public function form( $instance ) {
		$instance = wp_parse_args( (array) $instance, $this->flipem_get_widget_defaults() );
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php echo esc_html__( 'Title', 'flipem' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $instance['title'] ); ?>" />
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'type' ) ); ?>"><?php echo esc_html__( 'Type', 'flipem' ); ?></label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'type' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'type' ) ); ?>">
				<option value="over" <?php selected( $instance['type'], 'over' ); ?>>over</option>
				<option value="click" <?php selected( $instance['type'], 'click' ); ?>>click</option>
				<option value="button" <?php selected( $instance['type'], 'button' ); ?>>button</option>
				<option value="auto" <?php selected( $instance['type'], 'auto' ); ?>>auto</option>
			</select>
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'direction' ) ); ?>"><?php echo esc_html__( 'Direction', 'flipem' ); ?></label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'direction' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'direction' ) ); ?>">
				<option value="right" <?php selected( $instance['direction'], 'right' ); ?>>right</option>
				<option value="left" <?php selected( $instance['direction'], 'left' ); ?>>left</option>
				<option value="top" <?php selected( $instance['direction'], 'top' ); ?>>top</option>
				<option value="bottom" <?php selected( $instance['direction'], 'bottom' ); ?>>bottom</option>
			</select>
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'autoflip' ) ); ?>"><?php echo esc_html__( 'Autoflip interval (ms)', 'flipem' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'autoflip' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'autoflip' ) ); ?>" type="number" min="1" step="1" value="<?php echo esc_attr( $instance['autoflip'] ); ?>" />
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'autoflipstart' ) ); ?>"><?php echo esc_html__( 'Autoflip start delay (ms)', 'flipem' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'autoflipstart' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'autoflipstart' ) ); ?>" type="number" min="0" step="1" value="<?php echo esc_attr( $instance['autoflipstart'] ); ?>" />
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'width' ) ); ?>"><?php echo esc_html__( 'width', 'flipem' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'width' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'width' ) ); ?>" type="text" value="<?php echo esc_attr( $instance['width'] ); ?>" />
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'height' ) ); ?>"><?php echo esc_html__( 'height', 'flipem' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'height' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'height' ) ); ?>" type="text" value="<?php echo esc_attr( $instance['height'] ); ?>" />
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'margin' ) ); ?>"><?php echo esc_html__( 'margin', 'flipem' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'margin' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'margin' ) ); ?>" type="text" value="<?php echo esc_attr( $instance['margin'] ); ?>" />
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'padding' ) ); ?>"><?php echo esc_html__( 'padding', 'flipem' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'padding' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'padding' ) ); ?>" type="text" value="<?php echo esc_attr( $instance['padding'] ); ?>" />
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'background' ) ); ?>"><?php echo esc_html__( 'background', 'flipem' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'background' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'background' ) ); ?>" type="text" value="<?php echo esc_attr( $instance['background'] ); ?>" />
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'backgroundimagefront' ) ); ?>"><?php echo esc_html__( 'background image front', 'flipem' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'backgroundimagefront' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'backgroundimagefront' ) ); ?>" type="text" value="<?php echo esc_attr( $instance['backgroundimagefront'] ); ?>" />
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'backgroundimageback' ) ); ?>"><?php echo esc_html__( 'background image back', 'flipem' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'backgroundimageback' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'backgroundimageback' ) ); ?>" type="text" value="<?php echo esc_attr( $instance['backgroundimageback'] ); ?>" />
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'backgroundrepeat' ) ); ?>"><?php echo esc_html__( 'background repeat', 'flipem' ); ?></label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'backgroundrepeat' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'backgroundrepeat' ) ); ?>">
				<option value="no-repeat" <?php selected( $instance['backgroundrepeat'], 'no-repeat' ); ?>>no-repeat</option>
				<option value="repeat" <?php selected( $instance['backgroundrepeat'], 'repeat' ); ?>>repeat</option>
				<option value="repeat-x" <?php selected( $instance['backgroundrepeat'], 'repeat-x' ); ?>>repeat-x</option>
				<option value="repeat-y" <?php selected( $instance['backgroundrepeat'], 'repeat-y' ); ?>>repeat-y</option>
				<option value="space" <?php selected( $instance['backgroundrepeat'], 'space' ); ?>>space</option>
				<option value="round" <?php selected( $instance['backgroundrepeat'], 'round' ); ?>>round</option>
			</select>
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'backgroundsize' ) ); ?>"><?php echo esc_html__( 'background size', 'flipem' ); ?></label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'backgroundsize' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'backgroundsize' ) ); ?>">
				<option value="cover" <?php selected( $instance['backgroundsize'], 'cover' ); ?>>cover</option>
				<option value="contain" <?php selected( $instance['backgroundsize'], 'contain' ); ?>>contain</option>
				<option value="auto" <?php selected( $instance['backgroundsize'], 'auto' ); ?>>auto</option>
			</select>
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'backgroundposition' ) ); ?>"><?php echo esc_html__( 'background position', 'flipem' ); ?></label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'backgroundposition' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'backgroundposition' ) ); ?>">
				<option value="center center" <?php selected( $instance['backgroundposition'], 'center center' ); ?>>center center</option>
				<option value="center top" <?php selected( $instance['backgroundposition'], 'center top' ); ?>>center top</option>
				<option value="center bottom" <?php selected( $instance['backgroundposition'], 'center bottom' ); ?>>center bottom</option>
				<option value="left center" <?php selected( $instance['backgroundposition'], 'left center' ); ?>>left center</option>
				<option value="right center" <?php selected( $instance['backgroundposition'], 'right center' ); ?>>right center</option>
				<option value="left top" <?php selected( $instance['backgroundposition'], 'left top' ); ?>>left top</option>
				<option value="left bottom" <?php selected( $instance['backgroundposition'], 'left bottom' ); ?>>left bottom</option>
				<option value="right top" <?php selected( $instance['backgroundposition'], 'right top' ); ?>>right top</option>
				<option value="right bottom" <?php selected( $instance['backgroundposition'], 'right bottom' ); ?>>right bottom</option>
			</select>
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'color' ) ); ?>"><?php echo esc_html__( 'color', 'flipem' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'color' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'color' ) ); ?>" type="text" value="<?php echo esc_attr( $instance['color'] ); ?>" />
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'border' ) ); ?>"><?php echo esc_html__( 'border', 'flipem' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'border' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'border' ) ); ?>" type="text" value="<?php echo esc_attr( $instance['border'] ); ?>" />
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'borderradius' ) ); ?>"><?php echo esc_html__( 'borderradius', 'flipem' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'borderradius' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'borderradius' ) ); ?>" type="text" value="<?php echo esc_attr( $instance['borderradius'] ); ?>" />
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'textalign' ) ); ?>"><?php echo esc_html__( 'textalign', 'flipem' ); ?></label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'textalign' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'textalign' ) ); ?>">
				<option value="left" <?php selected( $instance['textalign'], 'left' ); ?>>left</option>
				<option value="center" <?php selected( $instance['textalign'], 'center' ); ?>>center</option>
				<option value="right" <?php selected( $instance['textalign'], 'right' ); ?>>right</option>
				<option value="justify" <?php selected( $instance['textalign'], 'justify' ); ?>>justify</option>
				<option value="start" <?php selected( $instance['textalign'], 'start' ); ?>>start</option>
				<option value="end" <?php selected( $instance['textalign'], 'end' ); ?>>end</option>
			</select>
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'float' ) ); ?>"><?php echo esc_html__( 'float', 'flipem' ); ?></label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'float' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'float' ) ); ?>">
				<option value="none" <?php selected( $instance['float'], 'none' ); ?>>none</option>
				<option value="left" <?php selected( $instance['float'], 'left' ); ?>>left</option>
				<option value="right" <?php selected( $instance['float'], 'right' ); ?>>right</option>
			</select>
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'front' ) ); ?>"><?php echo esc_html__( 'Front content (HTML + shortcodes)', 'flipem' ); ?></label>
			<textarea class="widefat" rows="6" id="<?php echo esc_attr( $this->get_field_id( 'front' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'front' ) ); ?>"><?php echo esc_textarea( $instance['front'] ); ?></textarea>
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'back' ) ); ?>"><?php echo esc_html__( 'Back content (HTML + shortcodes)', 'flipem' ); ?></label>
			<textarea class="widefat" rows="6" id="<?php echo esc_attr( $this->get_field_id( 'back' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'back' ) ); ?>"><?php echo esc_textarea( $instance['back'] ); ?></textarea>
		</p>
		<?php
	}

	/**
	 * Widget defaults.
	 *
	 * @return array
	 */
	private function flipem_get_widget_defaults() {
		$defaults = flipem_get_options();

		return array(
			'title'         => '',
			'type'          => $defaults['type'],
			'direction'     => $defaults['direction'],
			'autoflip'      => $defaults['autoflip'],
			'autoflipstart' => $defaults['autoflipstart'],
			'float'         => $defaults['float'],
			'margin'        => $defaults['margin'],
			'width'         => $defaults['width'],
			'height'        => $defaults['height'],
			'border'        => $defaults['border'],
			'borderradius'  => $defaults['borderradius'],
			'padding'       => $defaults['padding'],
			'background'    => $defaults['background'],
			'backgroundimagefront' => $defaults['backgroundimagefront'],
			'backgroundimageback' => $defaults['backgroundimageback'],
			'backgroundrepeat' => $defaults['backgroundrepeat'],
			'backgroundsize' => $defaults['backgroundsize'],
			'backgroundposition' => $defaults['backgroundposition'],
			'color'         => $defaults['color'],
			'textalign'     => $defaults['textalign'],
			'front'         => '',
			'back'          => '',
		);
	}
}

/**
 * Register widget class.
 */
function flipem_register_widget() {
	register_widget( 'FlipEm_Widget' );
}
add_action( 'widgets_init', 'flipem_register_widget' );
