<?php

/**
 * Video URL input
 */

if ( ! defined( 'ABSPATH' ) ) { return; }

?>
<p class="eddc-lesson-resource eddc-lesson-resource-video">
    <label for="eddc_lesson_video">
        <?php esc_html_e( 'Video URL', 'edd-courses' ); ?>
    </label>
    <button type="button" data-types="video" class="button button-secondary eddc-upload-media" data-uploader-button-text="<?php esc_attr_e( 'Add Video', 'edd-courses' ); ?>"  data-uploader-title="<?php esc_attr_e( 'Select a Video', 'edd-courses' ); ?>" data-input="#eddc_lesson_video"><?php esc_html_e( 'Add Video', 'edd-courses') ?></button>
    <input type="text" class="widefat" id="eddc_lesson_video" name="eddc_lesson_video" placeholder="<?php esc_attr_e( 'http://youtube.com/?v=34343') ?>" value="<?php echo esc_attr( $data['video'] ); ?>"/>
    <em class="description">
        <?php
        esc_html_e( 'Video URL can also be an URL from other services such as YouTube or Vimeo', 'edd-courses' );
        ?>
    </em>
</p>