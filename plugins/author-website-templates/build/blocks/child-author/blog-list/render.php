<?php
/**
 * Blog List Block - Server-Side Render
 * 
 * Hybrid Layout: Dynamic Posts Loop + InnerBlocks Sidebar
 * 
 * @package Author_Website_Templates
 * @since 1.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Extract attributes
$posts_to_show   = isset( $attributes['postsToShow'] ) ? absint( $attributes['postsToShow'] ) : 6;
$show_image      = isset( $attributes['showImage'] ) ? (bool) $attributes['showImage'] : true;
$show_excerpt    = isset( $attributes['showExcerpt'] ) ? (bool) $attributes['showExcerpt'] : true;
$read_more_text  = isset( $attributes['readMoreText'] ) ? sanitize_text_field( $attributes['readMoreText'] ) : __( 'Read More', 'author-website-templates' );

// Extract color attributes
$section_bg_color         = isset( $attributes['sectionBgColor'] ) ? sanitize_hex_color( $attributes['sectionBgColor'] ) : '';
$category_color           = isset( $attributes['categoryColor'] ) ? sanitize_hex_color( $attributes['categoryColor'] ) : '#f97316';
$title_hover_color        = isset( $attributes['titleHoverColor'] ) ? sanitize_hex_color( $attributes['titleHoverColor'] ) : '#0ea5e9';
$read_more_color          = isset( $attributes['readMoreColor'] ) ? sanitize_hex_color( $attributes['readMoreColor'] ) : '#0ea5e9';
$pagination_bg_color      = isset( $attributes['paginationBgColor'] ) ? sanitize_hex_color( $attributes['paginationBgColor'] ) : '#ffffff';
$pagination_text_color    = isset( $attributes['paginationTextColor'] ) ? sanitize_hex_color( $attributes['paginationTextColor'] ) : '#1e293b';
$pagination_hover_bg      = isset( $attributes['paginationHoverBgColor'] ) ? sanitize_hex_color( $attributes['paginationHoverBgColor'] ) : '#0ea5e9';
$pagination_hover_text    = isset( $attributes['paginationHoverTextColor'] ) ? sanitize_hex_color( $attributes['paginationHoverTextColor'] ) : '#ffffff';

// CSS Variables for scoped styling
$styles = array();
if ( ! empty( $section_bg_color ) ) {
    $styles[] = '--awt-blog-list-bg: ' . $section_bg_color;
}
if ( ! empty( $category_color ) ) {
    $styles[] = '--awt-blog-list-cat-color: ' . $category_color;
}
if ( ! empty( $title_hover_color ) ) {
    $styles[] = '--awt-blog-list-title-hover: ' . $title_hover_color;
}
if ( ! empty( $read_more_color ) ) {
    $styles[] = '--awt-blog-list-read-more: ' . $read_more_color;
}
if ( ! empty( $pagination_bg_color ) ) {
    $styles[] = '--awt-blog-list-page-bg: ' . $pagination_bg_color;
}
if ( ! empty( $pagination_text_color ) ) {
    $styles[] = '--awt-blog-list-page-text: ' . $pagination_text_color;
}
if ( ! empty( $pagination_hover_bg ) ) {
    $styles[] = '--awt-blog-list-page-hover-bg: ' . $pagination_hover_bg;
}
if ( ! empty( $pagination_hover_text ) ) {
    $styles[] = '--awt-blog-list-page-hover-text: ' . $pagination_hover_text;
}

$inline_style = ! empty( $styles ) ? ' style="' . esc_attr( implode( '; ', $styles ) ) . '"' : '';

global $wp_query;
$use_global_query = ( is_home() || is_search() || is_category() || is_tag() || is_author() || is_date() || is_archive() );

if ( $use_global_query && $wp_query->have_posts() ) {
    $query = $wp_query;
} else {
    $args = array(
        'post_type'      => 'post',
        'posts_per_page' => $posts_to_show,
        'post_status'    => 'publish',
        'paged'          => get_query_var('paged') ? get_query_var('paged') : 1,
    );
    $query = new WP_Query( $args );
}
?>

<section class="awt-child-blog-list"<?php echo $inline_style; ?>>
    <div class="awt-child-blog-list__container">
        <div class="awt-child-blog-list__layout">
            
            <!-- Main Content - Posts Loop -->
            <div class="awt-child-blog-list__main">
                <?php
                if ( $query->have_posts() ) :
                    while ( $query->have_posts() ) : $query->the_post();
                ?>
                    <article class="awt-child-blog-list__card">
                        
                        <!-- Image -->
                        <?php if ( $show_image && has_post_thumbnail() ) : ?>
                            <a href="<?php the_permalink(); ?>" class="awt-child-blog-list__media">
                                <?php the_post_thumbnail( 'medium_large', array(
                                    'class' => 'awt-child-blog-list__thumb'
                                ) ); ?>
                            </a>
                        <?php endif; ?>

                        <div class="awt-child-blog-list__content">

                            <!-- Category Link -->
                            <?php
                            $categories = get_the_category();
                            if ( ! empty( $categories ) ) :
                                $cat_link = get_category_link( $categories[0]->term_id );
                            ?>
                                <a href="<?php echo esc_url( $cat_link ); ?>" 
                                    class="awt-child-blog-list__category">
                                    <?php echo esc_html( $categories[0]->name ); ?>
                                </a>
                            <?php endif; ?>

                            <!-- Title Link -->
                            <h3 class="awt-child-blog-list__post-title">
                                <a href="<?php the_permalink(); ?>">
                                    <?php the_title(); ?>
                                </a>
                            </h3>

                            <!-- Excerpt -->
                            <?php if ( $show_excerpt ) : ?>
                                <p class="awt-child-blog-list__excerpt">
                                    <?php echo esc_html( get_the_excerpt() ); ?>
                                </p>
                            <?php endif; ?>

                            <!-- Read More Button -->
                            <a href="<?php the_permalink(); ?>" class="awt-child-blog-list__read-more">
                                <?php echo esc_html( $read_more_text ); ?> &rarr;
                            </a>

                        </div>
                    </article>

                <?php
                    endwhile;

                    // Pagination
                    if ( $query->max_num_pages > 1 ) :
                ?>
                    <div class="awt-child-blog-list__pagination">
                        <?php
                        $big = 999999999;

                        $pagination = paginate_links( array(
                            'base'        => str_replace( $big, '%#%', esc_url( get_pagenum_link( $big ) ) ),
                            'format'      => '?paged=%#%',
                            'total'       => $query->max_num_pages,
                            'current'     => max( 1, get_query_var( 'paged' ) ),
                            'prev_text'   => '&larr; Prev',
                            'next_text'   => 'Next &rarr;',
                            'type'        => 'array',
                        ) );

                        if ( ! empty( $pagination ) ) :
                        ?>
                            <nav class="awt-child-blog-list__pagination-nav" aria-label="<?php esc_attr_e( 'Posts pagination', 'author-website-templates' ); ?>">
                                <?php foreach ( $pagination as $page ) : 
                                    $is_active = strpos( $page, 'current' ) !== false;

                                    if ( $is_active ) {
                                        echo '<span class="awt-child-blog-list__pagination-item awt-child-blog-list__pagination-item--active">'
                                            . wp_kses_post( wp_strip_all_tags( $page ) ) .
                                        '</span>';
                                    } else {
                                        preg_match('/href=["\']([^"\']+)["\']/', $page, $match);
                                        $url = $match[1] ?? '#';

                                        echo '<a href="' . esc_url( $url ) . '" class="awt-child-blog-list__pagination-item">'
                                            . wp_kses_post( wp_strip_all_tags( $page ) ) .
                                        '</a>';
                                    }
                                endforeach; ?>
                            </nav>
                        <?php endif; ?>
                    </div>

                <?php
                    endif;

                else :
                ?>
                    <p class="awt-child-blog-list__empty">
                        <?php esc_html_e( 'No posts found.', 'author-website-templates' ); ?>
                    </p>
                <?php
                endif;

                if ( ! $use_global_query ) {
                    wp_reset_postdata();
                }
                ?>
            </div>

            <!-- Sidebar - InnerBlocks Content -->
            <aside class="awt-child-blog-list__sidebar">
                <?php echo $content; ?>
            </aside>

        </div>
    </div>
</section>