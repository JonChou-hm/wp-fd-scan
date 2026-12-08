<?php
/**
 * @package Footer Widget Bundle
 * USE: Company Profile Widget.
 * DESCRIPTION: Company Profile Widget.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Company Profile Widget
 */
class FWB_Company_Profile extends WP_Widget {

	/**
	 * Constructor
	 */
	public function __construct() {

		parent::__construct(
			'fwb-company-profile',
			'FWB Company Profile',
			array(
				'description' => 'Company Information contained logo, content with social links',
			)
		);
	}

	/**
	 * Frontend Output
	 */
	public function widget( $args, $instance ) {

		$title      = ! empty( $instance['title'] ) ? $instance['title'] : '';
		$logo       = ! empty( $instance['logo'] ) ? $instance['logo'] : '';
		$content    = ! empty( $instance['content'] ) ? $instance['content'] : '';
		$facebook   = ! empty( $instance['facebook'] ) ? $instance['facebook'] : '';
		$twitter    = ! empty( $instance['twitter'] ) ? $instance['twitter'] : '';
		$googleplus = ! empty( $instance['google-plus'] ) ? $instance['google-plus'] : '';
		$linkedin   = ! empty( $instance['linkedin'] ) ? $instance['linkedin'] : '';
		$youtube    = ! empty( $instance['youtube'] ) ? $instance['youtube'] : '';
		$instagram  = ! empty( $instance['instagram'] ) ? $instance['instagram'] : '';
		$pinterest  = ! empty( $instance['pinterest'] ) ? $instance['pinterest'] : '';

		echo wp_kses_post( $args['before_widget'] );

		if ( ! empty( $title ) ) {
			echo wp_kses_post( $args['before_title'] );
			echo esc_html( $title );
			echo wp_kses_post( $args['after_title'] );
		}
		?>

		<div class="footer-logo">
			<?php if ( ! empty( $logo ) ) : ?>
				<img src="<?php echo esc_url( $logo ); ?>" width="162" alt="<?php echo esc_attr( $title ); ?>">
			<?php endif; ?>
		</div>

		<div class="wid-content">
			<?php echo wp_kses_post( $content ); ?>
		</div>

		<div class="social-footer">
			<ul>

				<?php if ( ! empty( $facebook ) ) : ?>
					<li>
						<a href="<?php echo esc_url( $facebook ); ?>" target="_blank" rel="noopener noreferrer">
							<span class="fa fa-facebook"></span>
						</a>
					</li>
				<?php endif; ?>

				<?php if ( ! empty( $twitter ) ) : ?>
					<li>
						<a href="<?php echo esc_url( $twitter ); ?>" target="_blank" rel="noopener noreferrer">
							<span class="fa fa-twitter"></span>
						</a>
					</li>
				<?php endif; ?>

				<?php if ( ! empty( $googleplus ) ) : ?>
					<li>
						<a href="<?php echo esc_url( $googleplus ); ?>" target="_blank" rel="noopener noreferrer">
							<span class="fa fa-google-plus"></span>
						</a>
					</li>
				<?php endif; ?>

				<?php if ( ! empty( $linkedin ) ) : ?>
					<li>
						<a href="<?php echo esc_url( $linkedin ); ?>" target="_blank" rel="noopener noreferrer">
							<span class="fa fa-linkedin"></span>
						</a>
					</li>
				<?php endif; ?>

				<?php if ( ! empty( $youtube ) ) : ?>
					<li>
						<a href="<?php echo esc_url( $youtube ); ?>" target="_blank" rel="noopener noreferrer">
							<span class="fa fa-youtube"></span>
						</a>
					</li>
				<?php endif; ?>

				<?php if ( ! empty( $instagram ) ) : ?>
					<li>
						<a href="<?php echo esc_url( $instagram ); ?>" target="_blank" rel="noopener noreferrer">
							<span class="fa fa-instagram"></span>
						</a>
					</li>
				<?php endif; ?>

				<?php if ( ! empty( $pinterest ) ) : ?>
					<li>
						<a href="<?php echo esc_url( $pinterest ); ?>" target="_blank" rel="noopener noreferrer">
							<span class="fa fa-pinterest"></span>
						</a>
					</li>
				<?php endif; ?>

			</ul>
		</div>

		<?php
		echo wp_kses_post( $args['after_widget'] );
	}

	/**
	 * Widget Form
	 */
	public function form( $instance ) {

		$defaults = array(
			'title'       => '',
			'logo'        => '',
			'content'     => '',
			'facebook'    => '',
			'twitter'     => '',
			'google-plus' => '',
			'linkedin'    => '',
			'youtube'     => '',
			'instagram'   => '',
			'pinterest'   => '',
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

		<div class="widget_box" style="display: flex; justify-content: space-between;">

			<button type="button" class="button" id="upload_korun">
				<?php esc_html_e( 'Upload Logo', 'footer-widget-bundle' ); ?>
			</button>
			<img src="<?php echo esc_url( $instance['logo'] ); ?>" width="auto" height="50px">

			<input
				type="hidden"
				class="image_er_link"
				name="<?php echo esc_attr( $this->get_field_name( 'logo' ) ); ?>"
				value="<?php echo esc_url( $instance['logo'] ); ?>">

		</div>

		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'content' ) ); ?>">
				<?php esc_html_e( 'Content', 'footer-widget-bundle' ); ?>
			</label>

			<textarea
				id="<?php echo esc_attr( $this->get_field_id( 'content' ) ); ?>"
				name="<?php echo esc_attr( $this->get_field_name( 'content' ) ); ?>"
				style="width:100%;height:150px"><?php echo esc_textarea( $instance['content'] ); ?></textarea>
		</p>

		<?php

		$social_fields = array(
			'facebook'    => 'Facebook Page URL',
			'twitter'     => 'Twitter Page URL',
			'google-plus' => 'Google Plus URL',
			'linkedin'    => 'LinkedIn URL',
			'youtube'     => 'YouTube Channel',
			'instagram'   => 'Instagram Channel',
			'pinterest'   => 'Pinterest Channel',
		);

		foreach ( $social_fields as $key => $label ) :
			?>

			<p>
				<label for="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>">
					<?php echo esc_html( $label ); ?>
				</label>

				<input
					type="url"
					class="widefat"
					id="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>"
					name="<?php echo esc_attr( $this->get_field_name( $key ) ); ?>"
					value="<?php echo esc_url( $instance[ $key ] ); ?>">
			</p>

			<?php
		endforeach;
	}

	/**
	 * Save Widget Data
	 */
	public function update( $new_instance, $old_instance ) {

		$instance = array();

		$instance['title']       = sanitize_text_field( $new_instance['title'] );
		$instance['logo']        = esc_url_raw( $new_instance['logo'] );
		$instance['content']     = wp_kses_post( $new_instance['content'] );
		$instance['facebook']    = esc_url_raw( $new_instance['facebook'] );
		$instance['twitter']     = esc_url_raw( $new_instance['twitter'] );
		$instance['google-plus'] = esc_url_raw( $new_instance['google-plus'] );
		$instance['linkedin']    = esc_url_raw( $new_instance['linkedin'] );
		$instance['youtube']     = esc_url_raw( $new_instance['youtube'] );
		$instance['instagram']   = esc_url_raw( $new_instance['instagram'] );
		$instance['pinterest']   = esc_url_raw( $new_instance['pinterest'] );

		return $instance;
	}
}