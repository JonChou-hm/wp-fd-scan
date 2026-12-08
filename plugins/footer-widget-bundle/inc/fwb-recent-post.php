<?php
/**
 * @package Footer Widget Bundle
 * USE: Recent Post with date.
 * DESCRIPTION: Recent Post with date.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Recent Post Widget
 */
class FWB_Recent_Post extends WP_Widget {

	/**
	 * Constructor
	 */
	public function __construct() {

		parent::__construct(
			'fwb-recent-post',
			'FWB Recent Post',
			array(
				'description' => 'Recent Posts with date',
			)
		);
	}

	/**
	 * Frontend Output
	 */
	public function widget( $args, $instance ) {

		$title       = ! empty( $instance['title'] ) ? $instance['title'] : '';
		$total_posts = ! empty( $instance['recentpostmaximum'] ) ? absint( $instance['recentpostmaximum'] ) : 5;

		echo wp_kses_post( $args['before_widget'] );

		if ( ! empty( $title ) ) {
			echo wp_kses_post( $args['before_title'] );
			echo esc_html( $title );
			echo wp_kses_post( $args['after_title'] );
		}

		$postitems = new WP_Query(
			array(
				'post_type'      => 'post',
				'posts_per_page' => $total_posts,
				'post_status'    => 'publish',
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);

		if ( $postitems->have_posts() ) :
			?>

			<ul class="list-unstyled footer-post">

				<?php
				while ( $postitems->have_posts() ) :
					$postitems->the_post();
					?>

					<li>

						<span class="date">
							<?php echo esc_html( get_the_date( 'j' ) ); ?>
							<small><?php echo esc_html( get_the_date( 'M' ) ); ?></small>
						</span>

						<a href="<?php echo esc_url( get_permalink() ); ?>">
							<?php echo esc_html( get_the_title() ); ?>
						</a>

					</li>

					<?php
				endwhile;
				?>

			</ul>

			<?php
			wp_reset_postdata();

		endif;

		echo wp_kses_post( $args['after_widget'] );
	}

	/**
	 * Widget Form
	 */
	public function form( $instance ) {

		$defaults = array(
			'title'             => '',
			'recentpostmaximum' => 5,
		);

		$instance = wp_parse_args( (array) $instance, $defaults );
		?>

		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>">
				<?php esc_html_e( 'Title', 'footer-widget-bundle' ); ?>
			</label>

			<input
				type="text"
				class="widefat"
				id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"
				name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>"
				value="<?php echo esc_attr( $instance['title'] ); ?>">
		</p>

		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'recentpostmaximum' ) ); ?>">
				<?php esc_html_e( 'Maximum Number of Posts', 'footer-widget-bundle' ); ?>
			</label>

			<input
				type="number"
				min="1"
				max="10"
				class="tiny-text"
				id="<?php echo esc_attr( $this->get_field_id( 'recentpostmaximum' ) ); ?>"
				name="<?php echo esc_attr( $this->get_field_name( 'recentpostmaximum' ) ); ?>"
				value="<?php echo esc_attr( $instance['recentpostmaximum'] ); ?>">
		</p>

		<?php
	}

	/**
	 * Save Widget Data
	 */
	public function update( $new_instance, $old_instance ) {

		$instance = array();

		$instance['title'] = sanitize_text_field( $new_instance['title'] );

		$instance['recentpostmaximum'] = min(
			10,
			max(
				1,
				absint( $new_instance['recentpostmaximum'] )
			)
		);

		return $instance;
	}
}