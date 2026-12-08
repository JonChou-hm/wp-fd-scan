<?php
/**
 * @package Footer Widget Bundle
 * USE: Contact Widget in Footer.
 * DESCRIPTION: Contact Address in Footer Widget.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Contact Address Widget
 */
class FWB_Contact_Address extends WP_Widget {

	/**
	 * Constructor
	 */
	public function __construct() {

		parent::__construct(
			'fwb-contact-address',
			'FWB Contact Address',
			array(
				'description' => 'Contact Information contained phone, email and address.',
			)
		);
	}

	/**
	 * Frontend Output
	 */
	public function widget( $args, $instance ) {

		$title   = ! empty( $instance['title'] ) ? $instance['title'] : '';
		$email   = ! empty( $instance['email-address'] ) ? $instance['email-address'] : '';
		$phone   = ! empty( $instance['phone-no'] ) ? $instance['phone-no'] : '';
		$fax     = ! empty( $instance['fax'] ) ? $instance['fax'] : '';
		$address = ! empty( $instance['address'] ) ? $instance['address'] : '';

		echo wp_kses_post( $args['before_widget'] );

		if ( ! empty( $title ) ) {
			echo wp_kses_post( $args['before_title'] );
			echo esc_html( $title );
			echo wp_kses_post( $args['after_title'] );
		}
		?>

		<div class="footer-content">

			<?php if ( ! empty( $email ) ) : ?>
				<div class="email">
					<i class="fa fa-envelope" aria-hidden="true"></i>
					<p><?php echo esc_html( $email ); ?></p>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $phone ) ) : ?>
				<div class="phone">
					<i class="fa fa-phone" aria-hidden="true"></i>
					<p><?php echo esc_html( $phone ); ?></p>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $fax ) ) : ?>
				<div class="phone">
					<i class="fa fa-fax" aria-hidden="true"></i>
					<p><?php echo esc_html( $fax ); ?></p>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $address ) ) : ?>
				<div class="address">
					<i class="fa fa-map-marker" aria-hidden="true"></i>
					<p><?php echo nl2br( esc_html( $address ) ); ?></p>
				</div>
			<?php endif; ?>

		</div>

		<?php

		echo wp_kses_post( $args['after_widget'] );
	}

	/**
	 * Widget Form
	 */
	public function form( $instance ) {

		$defaults = array(
			'title'         => '',
			'email-address' => '',
			'phone-no'      => '',
			'fax'           => '',
			'address'       => '',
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
			<label for="<?php echo esc_attr( $this->get_field_id( 'email-address' ) ); ?>">
				<?php esc_html_e( 'Email', 'footer-widget-bundle' ); ?>
			</label>

			<input
				type="email"
				class="widefat"
				id="<?php echo esc_attr( $this->get_field_id( 'email-address' ) ); ?>"
				name="<?php echo esc_attr( $this->get_field_name( 'email-address' ) ); ?>"
				value="<?php echo esc_attr( $instance['email-address'] ); ?>">
		</p>

		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'phone-no' ) ); ?>">
				<?php esc_html_e( 'Phone', 'footer-widget-bundle' ); ?>
			</label>

			<input
				type="text"
				class="widefat"
				id="<?php echo esc_attr( $this->get_field_id( 'phone-no' ) ); ?>"
				name="<?php echo esc_attr( $this->get_field_name( 'phone-no' ) ); ?>"
				value="<?php echo esc_attr( $instance['phone-no'] ); ?>">
		</p>

		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'fax' ) ); ?>">
				<?php esc_html_e( 'Fax', 'footer-widget-bundle' ); ?>
			</label>

			<input
				type="text"
				class="widefat"
				id="<?php echo esc_attr( $this->get_field_id( 'fax' ) ); ?>"
				name="<?php echo esc_attr( $this->get_field_name( 'fax' ) ); ?>"
				value="<?php echo esc_attr( $instance['fax'] ); ?>">
		</p>

		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'address' ) ); ?>">
				<?php esc_html_e( 'Address', 'footer-widget-bundle' ); ?>
			</label>

			<textarea
				class="widefat"
				id="<?php echo esc_attr( $this->get_field_id( 'address' ) ); ?>"
				name="<?php echo esc_attr( $this->get_field_name( 'address' ) ); ?>"
				rows="5"><?php echo esc_textarea( $instance['address'] ); ?></textarea>
		</p>

		<?php
	}

	/**
	 * Save Widget Data
	 */
	public function update( $new_instance, $old_instance ) {

		$instance = array();

		$instance['title']         = sanitize_text_field( $new_instance['title'] );
		$instance['email-address'] = sanitize_email( $new_instance['email-address'] );
		$instance['phone-no']      = sanitize_text_field( $new_instance['phone-no'] );
		$instance['fax']           = sanitize_text_field( $new_instance['fax'] );
		$instance['address']       = sanitize_textarea_field( $new_instance['address'] );

		return $instance;
	}
}