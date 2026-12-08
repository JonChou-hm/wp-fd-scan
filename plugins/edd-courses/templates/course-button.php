<?php

/**
 * Purchase Link
 */

if ( ! defined( 'ABSPATH' ) ) {
    return;
}

global $post, $course, $student; 

if ( ! $course ) {
    $course = new EDDC_Course( $post );
}

$download_id = $course->get_download_id();
if ( ! $download_id ) { return; }

if ( ! $student ) {
    $student = $course->get_student();
}

if ( $student->is_enrolled_to( $course->get_id() ) ) {
    $item = $course->get_first_item();
    ?>
    <div class="edd_download_buy_button">
	    <a class="button blue" href="<?php echo $item->get_permalink(); ?>"><?php esc_html_e( 'Learn', 'edd-courses' ); ?></a>
    </div>
    <?php
    return;
}

if ( $student->is_visitor() ) {
    echo '<p><em>' . __( 'You have to be logged in to purchase this course', 'edd-courses' ) . '</em></p>';
    echo edd_login_form();
    return;
}
?>
<div class="edd_download_buy_button">
	<?php echo edd_get_purchase_link( array( 'download_id' => $download_id, 'direct' => true ) ); ?>
</div>