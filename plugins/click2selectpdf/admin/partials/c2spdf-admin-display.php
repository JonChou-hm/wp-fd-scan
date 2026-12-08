<?php

/**
 * Provide a admin area view for the plugin
 *
 * This file is used to markup the admin-facing aspects of the plugin.
 *
 * @link       https://jointmedia.de
 * @since      1.0.0
 *
 * @package    C2spdf
 * @subpackage C2spdf/admin/partials
 */
?>
<?php
	/* This file should primarily consist of HTML with a little bit of PHP. */

function c2spdf_pdf_attachment( $post ) {

	wp_nonce_field( '_c2spdf_attachment_nonce', 'c2spdf_pdf_attachment_nonce' );

	$value = wp_upload_dir()['baseurl'] . get_post_meta( $post->ID, 'c2spdf_pdf_attachment', true );

	if ( $value ) {
		$file_name = basename( $value );

		echo '
                    <embed src="' . esc_url( $value ) . '" width="200" height="auto" type="application/pdf"/>
                    <a href="' . esc_url( $value ) . '" target="_blank">' . esc_html( $file_name ) . '</a>
                ';
	}
	?>
		<p class="description">
		<?php esc_html_e( 'Upload your PDF here.', 'click2selectpdf' ); ?>
		</p>
		<input type="file" id="c2spdf_pdf_attachment" name="c2spdf_pdf_attachment" size="5" accept="application/pdf" />
		<?php
}

function c2spdf_image_position( $post ) {

	// Add an nonce field so we can check for it later.
	wp_nonce_field( '_c2spdf_image_position_nonce', 'c2spdf_image_position_nonce' );

	/*
	 * Use get_post_meta() to retrieve an existing value
	 * from the database and use the value for the form.
	 */
	$value = get_post_meta( $post->ID, 'c2spdf_image_position', true );
	?>
				<input type="radio" name="c2spdf_image_position" value="1" <?php checked( $value, '1' ); ?> > <?php esc_html_e( 'Image before title', 'click2selectpdf' ); ?><br><br>
		<input type="radio" name="c2spdf_image_position" value="2" <?php checked( $value, '2' ); ?> > <?php esc_html_e( 'Image beside Text-right', 'click2selectpdf' ); ?><br><br>
		<input type="radio" name="c2spdf_image_position" value="3" <?php checked( $value, '3' ); ?> > <?php esc_html_e( 'Image beside Text-left', 'click2selectpdf' ); ?><br><br>
		<input type="radio" name="c2spdf_image_position" value="4" <?php checked( $value, '4' ); ?> > <?php esc_html_e( 'Image under Text', 'click2selectpdf' ); ?><br><br>
		<input type="radio" name="c2spdf_image_position" value="5" <?php checked( $value, '5' ); ?> > <?php esc_html_e( 'No Image', 'click2selectpdf' ); ?><br><br>
		<?php
}

function c2spdf_display_custom_notification() {
	echo '<div class="notice notice-success is-dismissible">
            <h3>' . esc_html( __( 'Click2selectPDF', 'click2selectpdf' ) ) . '</h3>
            <p>' . esc_html( __( 'Unleash your productivity and maximize your customer support on your website with the full version of this plugin! The demo was just the beginning - with the full version you have limitless possibilities.', 'click2selectpdf' ) ) . '</p>

            <p>' . esc_html( __( 'With our full version, you can not only customize all email texts as you wish, but also add multiple PDF files (services)  that the customer can have sent to them.', 'click2selectpdf' ) ) . '</p> 
            
            <p>' . esc_html( __( 'Why wait? Take the chance and purchase the full version today. Remove restrictions and unleash your full potential!', 'click2selectpdf' ) ) . ' </p>

            <a href="https://jointmedia.de/en/shop/" target="_blank" class="custom-button">' . esc_html( __( 'Buy now', 'click2selectpdf' ) ) . '</a></div>';
}
