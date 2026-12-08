<?php
/**
 * @package Footer Widget Bundle
 * USE: Latest post with thumbnail.
 * DESCRIPTION: Latest post with thumbnail.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Latest Post Widget
 */
class FWB_Latest_Post extends WP_Widget {

	/**
	 * Constructor
	 */
	public function __construct() {

		parent::__construct(
			'fwb-latest-post',
			'FWB Latest Post with Thumb',
			array(
				'description' => 'Popular Posts with Thumbnail and date',
			)
		);
	}

	/**
	 * Frontend Output
	 */
	public function widget( $args, $instance ) {

		$title      = ! empty( $instance['title'] ) ? $instance['title'] : '';
		$total_post = ! empty( $instance['totalpost'] ) ? absint( $instance['totalpost'] ) : 3;

		echo wp_kses_post( $args['before_widget'] );

		if ( ! empty( $title ) ) {
			echo wp_kses_post( $args['before_title'] );
			echo esc_html( $title );
			echo wp_kses_post( $args['after_title'] );
		}

		$postitems = new WP_Query(
			array(
				'post_type'      => 'post',
				'orderby'        => 'comment_count',
				'posts_per_page' => $total_post,
				'post_status'    => 'publish',
			)
		);

		if ( $postitems->have_posts() ) :
			?>

			<ul class="footer-latest-post">

				<?php
				while ( $postitems->have_posts() ) :
					$postitems->the_post();
					?>

					<li>
						<a href="<?php echo esc_url( get_permalink() ); ?>">

							<div class="featuredthumb">
								<?php
								if ( has_post_thumbnail() ) {
									the_post_thumbnail(
										'thumbnail',
										array(
											'alt' => esc_attr( get_the_title() ),
										)
									);
								}
								?>
							</div>

							<div class="footer-post-title">
								<p><?php echo esc_html( get_the_title() ); ?></p>
								<span><?php echo esc_html( get_the_date( 'F j, Y' ) ); ?></span>
							</div>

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
			'title'     => '',
			'totalpost' => 3,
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
			<label for="<?php echo esc_attr( $this->get_field_id( 'totalpost' ) ); ?>">
				<?php esc_html_e( 'Maximum Number of Posts (1-6)', 'footer-widget-bundle' ); ?>
			</label>

			<input
				type="number"
				min="1"
				max="6"
				class="widefat"
				id="<?php echo esc_attr( $this->get_field_id( 'totalpost' ) ); ?>"
				name="<?php echo esc_attr( $this->get_field_name( 'totalpost' ) ); ?>"
				value="<?php echo esc_attr( $instance['totalpost'] ); ?>">
		</p>

		<?php
	}

	/**
	 * Save Widget Data
	 */
	public function update( $new_instance, $old_instance ) {

		$instance = array();

		$instance['title'] = sanitize_text_field( $new_instance['title'] );

		$instance['totalpost'] = min(
			6,
			max(
				1,
				absint( $new_instance['totalpost'] )
			)
		);

		return $instance;
	}
}