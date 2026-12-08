<?php if ( ! defined( 'ABSPATH' ) ) { exit; } // Exit if accessed directly

function pxtr_previous_posts_page_link( $paged ) {
    if ( $paged > 1 ) {
        $prev_page = $paged - 1;
        return get_pagenum_link( $prev_page );
    }
    return false;
}

function pxtr_next_posts_page_link( $paged, $max ) {
    if ( $paged < $max ) {
        $next_page = $paged + 1;
        return get_pagenum_link( $next_page );
    }
    return false;
}

function pxtr_pagi_previous_next( $wp_query ) {
    if( $wp_query->max_num_pages <= 1 )
        return;

    $paged = ( get_query_var('paged') ) ? absint( get_query_var( 'paged' ) ) : ( isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 );
    $max   = intval( $wp_query->max_num_pages );

    echo '<div class="pxtr-navigation navigation pxtr-pagi-p-n"><ul>' . "\n";
    
    // Previous link
    $prev_link = pxtr_previous_posts_page_link( $paged );
    if ( $prev_link ) {
        echo "<li><a href='". esc_url($prev_link) ."' class='page-numbers pxtr-pagi-pre-btn'>Previous</a></li>";
    }

    // Next link
    $next_link = pxtr_next_posts_page_link( $paged, $max );
    if ( $next_link ) {
        echo "<li><a href='". esc_url($next_link) ."' class='page-numbers'>Next</a></li>";
    }

    echo '</ul></div>' . "\n";
}

function pxtr_pagi_number_pre_next( $wp_query, $show_all = false ) {
    if ( empty( $wp_query ) || $wp_query->max_num_pages <= 1 ) {
        return;
    }
    $big = 999999999; // need an unlikely integer
    echo '<div class=" pxtr-navigation navigation">' . "\n";
    echo wp_kses_post( paginate_links( array(
        'base' => str_replace( $big, '%#%', esc_url( get_pagenum_link( $big ) ) ),
        'format' => '?paged=%#%',
        'current' => max( 1, get_query_var('paged') ),
        'total' => $wp_query->max_num_pages,
        'show_all' =>  $show_all,
        'type'       => 'list',
        'mid_size'   => 1,
    ) ) );
    echo '</div>' . "\n";
}

function pxtr_numeric_posts_pagination( $wp_query , $show_all = false  ) {
    if ( empty( $wp_query ) || $wp_query->max_num_pages <= 1 ) {
        return;
    }
    $big = 999999999; // need an unlikely integer
    echo '<div class="pxtr-navigation navigation">' . "\n";
    echo wp_kses_post( paginate_links( array(
        'base' => str_replace( $big, '%#%', esc_url( get_pagenum_link( $big ) ) ),
        'format' => '?paged=%#%',
        'current' => max( 1, get_query_var('paged') ),
        'total' => $wp_query->max_num_pages,
        'show_all' => $show_all,
        'type'       => 'list',
        'mid_size'   => 1,
        'prev_next'  => false,
    ) ) );
    echo '</div>' . "\n";
}