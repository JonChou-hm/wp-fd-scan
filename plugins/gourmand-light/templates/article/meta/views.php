<?php
    global $post;

    if( !function_exists( 'stats_get_csv' ) )
        return;

    echo '<div class="meta activity">';

        // number of views ( support with jetpack plugin )
        if( function_exists( 'stats_get_csv' ) ) {

            $args = array(
                'days'      => -1,
                'post_id'   => $post -> ID,
            );

            $result = stats_get_csv( 'postviews', $args );
            $views  = $result[ 0 ][ 'views' ];

            echo '<span class="activity-item views">';
            echo '<i class="gourmand-icon-eye-4"></i> ' . number_format_i18n( absint( $views ) );
            echo '</span>';
        }

    echo '</div>';
?>
