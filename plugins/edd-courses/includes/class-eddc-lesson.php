<?php
/**
 * Class for handling a single Lesson
 */

 if ( ! defined( 'ABSPATH' ) ) { return; }

/**
 * Lesson Class
 */
class EDDC_Lesson extends EDDC_Course_Item {

    /**
     * Get Video.
     *
     * @return void
     */
    public function get_video() {
        $video_url = $this->get_video_url();
        
        if ( $type = $this->is_url_for_videojs( $video_url ) ) {
            return $this->get_video_html( $video_url, array( 'type' => $type ) );
        }
        
        if ( $video_url ) {
            $oembed = wp_oembed_get( $video_url );
            if ( $oembed ) {
                return '<div class="edd-course-video-container">' . $oembed . '</div>';
            }
            return $this->get_video_html( $video_url );
        }

        return '';
    }
    
    /**
     * Is URL for VideoJS
     *
     * @param  string $url
     * @return boolean
     */
    public function is_url_for_videojs( $url ) {
        $formats = $this->get_videojs_supported_formats();
        $file_info = pathinfo( $url );
        foreach( $formats as $format ) {
            $type = $format['type'];
            $keywords = $format['keywords'];
            if ( 'extension' === $type ) {
                if ( ! isset( $file_info['extension'] ) ) { continue; }
                foreach ( $keywords as $keyword ) {
                    if ( $file_info['extension'] === $keyword ) {
                        return $format['video_type'];
                    }
                }
            } else {
                foreach ( $keywords as $keyword ) {
                    if ( false !== strpos( $url, $keyword ) ) {
                        return $format['video_type'];
                    }
                }
            }
        }
        return false;
    }

    /**
     * Get Supported Formats for VideoJS.
     *
     * @return void
     */
    public function get_videojs_supported_formats() {
        return apply_filters( 'get_video_js_supported_formats', array(
            'mp4'     => array( 
                'type' => 'extension',
                'keywords' => array( '.mp4' ),
                'video_type' => 'video/mp4' 
            ),
            'youtube' => array( 
                'type' => 'url', 
                'keywords' => array( 
                    'youtube.com', 
                    'youtu.be' 
                ),
                'video_type' => 'video/youtube'
            ),
        ));
    }

    /**
     * Get Video HTML
     *
     * @param [type] $url
     * @return void
     */
    public function get_video_html( $url, $attrs = array() ) {
        $defaults = array(
            'type' => 'video/mp4',
            'techOrder' => array( 'youtube', 'html5' ),
        );

        $attrs = wp_parse_args( $attrs, $defaults );
        ob_start();
        ?>
        <video
            id="eddcVideoPlayer"
            class="video-js edd-course-video-container"
            controls
            preload="auto"
            sposter=""
            data-setup='{ 
                "techOrder": ["<?php echo implode( '","', $attrs['techOrder'] ); ?>"], 
                "sources": [
                { "type": "<?php echo $attrs['type']; ?>", "src": "<?php  echo $url; ?>"}
                ],
                "youtube": { "iv_load_policy": 1, "modestbranding": 1, "rel": 0, "showinfo": 0 }
             }'>
        </video>
        <?php
        return apply_filters( 'eddc_lesson_get_video_html', ob_get_clean(), $url, $this );
    }

    /**
     * Get the Video URL.
     *
     * @return void
     */
    public function get_video_url() {
        $video_url = $this->get_meta( '_video_url' );
        
        return $video_url;
    }

    /**
     * Available Content
     *
     * @return void
     */
    public function available_content( $content = '' ) {
        echo $this->get_video();
        echo $content;
    }
}