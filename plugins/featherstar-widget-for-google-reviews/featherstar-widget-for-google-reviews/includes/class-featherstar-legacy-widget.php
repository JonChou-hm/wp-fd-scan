<?php
/**
 * The classic "Featherstar Reviews" widget, for sidebars on sites that use the classic widgets screen (for example
 * with the Classic Widgets plugin) or the Customizer. The block widget editor has the Featherstar Reviews block, so
 * this widget is not offered there a second time. It has the settings of Look and reviews, like the block, and saving
 * it saves them to the widget at Featherstar too (Featherstar_Sync).
 */

defined( 'ABSPATH' ) || exit;

final class Featherstar_Legacy_Widget extends WP_Widget {

	const ID_BASE = 'featherstar_reviews';

	public static function register() {
		register_widget( __CLASS__ );
	}

	/** In the block widget editor the block does the same job: keep this one out of its Legacy Widget list. */
	public static function hide_in_block_editor( $types ) {
		$types   = (array) $types;
		$types[] = self::ID_BASE;
		return $types;
	}

	public function __construct() {
		parent::__construct(
			self::ID_BASE,
			__( 'Featherstar Reviews', 'featherstar-widget-for-google-reviews' ),
			array( 'description' => __( 'Your Google reviews as real HTML: grid, list, slider, badge and more.', 'featherstar-widget-for-google-reviews' ) )
		);
	}

	/**
	 * @param array $args     Theme markup around the widget.
	 * @param array $instance Saved settings.
	 */
	public function widget( $args, $instance ) {
		$instance = self::defaults( $instance );
		$id       = '' !== $instance['widget_id'] ? $instance['widget_id'] : Featherstar_Plugin::default_widget_id();
		$html     = Featherstar_Render::widget( $id, array_intersect_key( $instance, array_flip( Featherstar_Render::PLACEMENT ) ) );
		if ( '' === $html ) {
			return; // Nothing to show: no empty box in the sidebar.
		}
		$title = (string) apply_filters( 'widget_title', $instance['title'], $instance, $this->id_base );
		echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup from the theme's sidebar registration.
		if ( '' !== $title ) {
			echo $args['before_title'] . esc_html( $title ) . $args['after_title']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup from the theme's sidebar registration.
		}
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped by Featherstar_Render.
		echo $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup from the theme's sidebar registration.
	}

	/**
	 * One list of the form.
	 *
	 * @param string $key     The setting.
	 * @param string $label   Its name.
	 * @param array  $options Values and their names.
	 * @param string $value   The saved value.
	 * @param string $help    A line under the list.
	 */
	private function select( $key, $label, $options, $value, $help = '' ) {
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>"><?php echo esc_html( $label ); ?></label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( $key ) ); ?>">
				<?php foreach ( $options as $option => $name ) : ?>
					<option value="<?php echo esc_attr( (string) $option ); ?>" <?php selected( (string) $value, (string) $option ); ?>><?php echo esc_html( $name ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php if ( '' !== $help ) : ?>
				<small><?php echo esc_html( $help ); ?></small>
			<?php endif; ?>
		</p>
		<?php
	}

	/** @param array $instance Saved settings. */
	public function form( $instance ) {
		$instance = self::defaults( $instance );
		$default  = Featherstar_Plugin::default_widget_id();
		$labels   = Featherstar_Render::yes_no_labels();
		// The connected account's widgets as a list; a widget that is not among them (another account's, the demo) stays
		// in the list as its ID.
		$list    = Featherstar_Plugin::account_widget_list();
		$choices = array( '' => '' !== $default ? __( 'This site’s widget', 'featherstar-widget-for-google-reviews' ) : __( '— Choose a widget —', 'featherstar-widget-for-google-reviews' ) );
		foreach ( $list as $w ) {
			$choices[ $w['id'] ] = $w['label'];
		}
		if ( '' !== $instance['widget_id'] && ! isset( $choices[ $instance['widget_id'] ] ) ) {
			$choices[ $instance['widget_id'] ] = $instance['widget_id'];
		}
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title:', 'featherstar-widget-for-google-reviews' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $instance['title'] ); ?>">
		</p>
		<?php if ( $list ) : ?>
			<?php $this->select( 'widget_id', __( 'Widget', 'featherstar-widget-for-google-reviews' ), $choices, $instance['widget_id'], __( 'The widgets of your Featherstar account. The site’s widget is the one chosen under Featherstar → Reviews widget.', 'featherstar-widget-for-google-reviews' ) ); ?>
		<?php else : ?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'widget_id' ) ); ?>"><?php esc_html_e( 'Widget ID', 'featherstar-widget-for-google-reviews' ); ?></label>
			<input class="widefat code" id="<?php echo esc_attr( $this->get_field_id( 'widget_id' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'widget_id' ) ); ?>" type="text" value="<?php echo esc_attr( $instance['widget_id'] ); ?>" placeholder="<?php echo esc_attr( $default ); ?>">
			<small><?php esc_html_e( 'Leave empty to use the ID from Featherstar → Reviews widget.', 'featherstar-widget-for-google-reviews' ); ?></small>
		</p>
		<?php endif; ?>
		<?php if ( $list && current_user_can( 'manage_options' ) ) : ?>
		<p>
			<input type="hidden" name="<?php echo esc_attr( $this->get_field_name( 'sync_shown' ) ); ?>" value="1">
			<input type="checkbox" id="<?php echo esc_attr( $this->get_field_id( 'sync' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'sync' ) ); ?>" value="1" <?php checked( $instance['sync'] ); ?>>
			<label for="<?php echo esc_attr( $this->get_field_id( 'sync' ) ); ?>"><?php esc_html_e( 'Save these settings to the widget at Featherstar too', 'featherstar-widget-for-google-reviews' ); ?></label><br>
			<small><?php esc_html_e( 'What you set below then becomes the widget’s own setting: in Featherstar’s dashboard, and wherever the widget shows “as set in Featherstar”. Untick to change only this place.', 'featherstar-widget-for-google-reviews' ); ?></small>
		</p>
		<?php endif; ?>
		<?php
		$this->select( 'layout', __( 'Layout', 'featherstar-widget-for-google-reviews' ), Featherstar_Render::layout_options(), $instance['layout'] );
		$this->select( 'theme', __( 'Theme', 'featherstar-widget-for-google-reviews' ), Featherstar_Render::theme_options(), $instance['theme'] );
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'accent' ) ); ?>"><?php esc_html_e( 'Accent colour', 'featherstar-widget-for-google-reviews' ); ?></label>
			<input class="widefat code" id="<?php echo esc_attr( $this->get_field_id( 'accent' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'accent' ) ); ?>" type="text" value="<?php echo esc_attr( $instance['accent'] ); ?>" placeholder="#b8740f" maxlength="7">
			<small><?php esc_html_e( 'A colour like #b8740f. Leave empty for the colour set in Featherstar.', 'featherstar-widget-for-google-reviews' ); ?></small>
		</p>
		<?php
		$this->select( 'auto_lang', __( 'Language', 'featherstar-widget-for-google-reviews' ), Featherstar_Render::lang_mode_options(), $instance['auto_lang'] );
		$this->select( 'lang', __( 'Fixed or fallback language', 'featherstar-widget-for-google-reviews' ), Featherstar_Render::lang_options(), $instance['lang'] );
		$this->select( 'min_stars', __( 'Lowest rating shown', 'featherstar-widget-for-google-reviews' ), Featherstar_Render::stars_options(), $instance['min_stars'] );
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'max' ) ); ?>"><?php esc_html_e( 'How many reviews at most (0 = as set in Featherstar)', 'featherstar-widget-for-google-reviews' ); ?></label>
			<input class="tiny-text" id="<?php echo esc_attr( $this->get_field_id( 'max' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'max' ) ); ?>" type="number" min="0" max="50" step="1" value="<?php echo esc_attr( (string) $instance['max'] ); ?>">
		</p>
		<?php
		$this->select( 'sort', __( 'Order', 'featherstar-widget-for-google-reviews' ), Featherstar_Render::sort_options(), $instance['sort'] );
		foreach ( $labels as $key => $label ) {
			$this->select( $key, $label, Featherstar_Render::yes_no_options( 'credit' === $key ), $instance[ $key ] );
		}
		return '';
	}

	/**
	 * @param array $new_instance Submitted settings.
	 * @param array $old_instance Previous settings.
	 */
	public function update( $new_instance, $old_instance ) {
		$id  = isset( $new_instance['widget_id'] ) ? trim( sanitize_text_field( $new_instance['widget_id'] ) ) : '';
		$set = Featherstar_Render::placement( $new_instance );
		$out = array(
			'title'     => isset( $new_instance['title'] ) ? sanitize_text_field( $new_instance['title'] ) : '',
			'widget_id' => Featherstar_Snapshot::valid_id( $id ) ? $id : '',
			'layout'    => isset( $set['layout'] ) ? $set['layout'] : '',
			'theme'     => isset( $set['theme'] ) ? $set['theme'] : '',
			'accent'    => isset( $set['accent'] ) ? $set['accent'] : '',
			'auto_lang' => isset( $set['auto_lang'] ) ? $set['auto_lang'] : '',
			'lang'      => isset( $set['lang'] ) ? $set['lang'] : '',
			'min_stars' => isset( $set['min_stars'] ) ? 's' . $set['min_stars'] : '',
			'max'       => isset( $set['max'] ) ? $set['max'] : 0,
			'sort'      => isset( $set['sort'] ) ? $set['sort'] : '',
		);
		foreach ( array( 'only_with_text', 'show_reply', 'write_review', 'credit' ) as $key ) {
			$out[ $key ] = isset( $set[ $key ] ) ? ( $set[ $key ] ? 'yes' : 'no' ) : '';
		}
		// The box is there only for who can save to Featherstar: a save by anyone else keeps what it was.
		if ( ! empty( $new_instance['sync_shown'] ) ) {
			$out['sync'] = ! empty( $new_instance['sync'] );
		} else {
			$out['sync'] = ! is_array( $old_instance ) || ! isset( $old_instance['sync'] ) || $old_instance['sync'];
		}
		return $out;
	}

	private static function defaults( $instance ) {
		return wp_parse_args(
			(array) $instance,
			array(
				'title'     => '',
				'widget_id' => '',
				'layout'    => '',
				'theme'     => '',
				'max'       => 0,
				'accent'    => '',
				'auto_lang' => '',
				'lang'      => '',
				'min_stars' => '',
				'sort'      => '',
				'only_with_text' => '',
				'show_reply'     => '',
				'write_review'   => '',
				'credit'         => '',
				'sync'           => true,
			)
		);
	}
}
