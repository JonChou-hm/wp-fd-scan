<div id="wpmp-wrap">
    <?php
    $general = wpmp_general_options();
    $page_number = (isset($_GET['wpmp_pn']) and $_GET['wpmp_pn'] > 0) ? intval($_GET['wpmp_pn']) : 1;

    $args = array(
        'post_type' => $general['post_type'],
        'posts_per_page' => $general['posts_num'],
        'paged' => $page_number
    );

    $query = new WP_Query($args);
    ?>

    <?php if ($query->have_posts()): ?>
        <div>
            <div class="row no-gutters">
                <?php while ($query->have_posts()): ?>
                    <?php
                    $query->the_post();

                    $col = wpmp_post_columns_options();
                    $cols = 'col-sm-'.$col['sm'].' col-md-'.$col['md'].' col-lg-'.$col['lg'].' col-xl-'.$col['xl'].'';
                    ?>

                    <div class="<?php echo $cols; ?>">
                        <article class="wpmp-card">
                            <?php $image = wpmp_post_image_options(); ?>

                            <?php if ($image['display']): ?>
                                <div class="wpmp-image-wrap">
                                    <?php if ($image['height'] == 'equal'): ?>
                                        <a href="<?php the_permalink(); ?>">
                                            <div class="wpmp-image" style="background-image: url(<?php the_post_thumbnail_url($image['size']); ?>)"></div>
                                        </a>
                                    <?php else: ?>
                                        <a href="<?php the_permalink(); ?>">
                                            <img class="wpmp-image" src="<?php the_post_thumbnail_url($image['size']); ?>"/>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>

                            <?php $avatar = wpmp_avatar_options(); ?>

                            <?php if ($avatar['display']): ?>
                                <header class="wpmp-header">
                                    <img class="wpmp-avatar" src="<?php echo get_avatar_url(get_the_author_meta('email')); ?>" alt="<?php the_author(); ?>"/>
                                </header>
                            <?php endif; ?>

                            <div class="wpmp-content">
                                <?php $cat = wpmp_category_options(); ?>

                                <?php if ($cat['display']): ?>
                                    <div class="wpmp-category">
                                        <?php
                                        $sep = !empty($cat['sep']) ? '<span>'.$cat['sep'].'</span>' : '';

                                        the_category($sep, '', get_the_ID());
                                        ?>
                                    </div>
                                <?php endif; ?>

                                <div class="wpmp-title">
                                    <a href="<?php the_permalink(); ?>"><h2><?php the_title(); ?></h2></a>
                                </div>

                                <?php $excerpt = wpmp_excerpt_options(); ?>

                                <?php if ($excerpt['display']): ?>
                                    <div class="wpmp-excerpt">
                                        <?php the_excerpt(); ?>
                                    </div>
                                <?php endif; ?>

                                <?php $more = wpmp_read_more_options(); ?>

                                <?php if ($more['display']): ?>
                                    <div class="wpmp-more-wrap">
                                        <a href="<?php the_permalink(); ?>">
                                            <button class="wpmp-more"><?php echo $more['text']; ?></button>
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <?php $footer = wpmp_footer_options(); ?>

                            <?php if ($footer['footer_display'] and ($footer['author_display'] or $footer['date_display'])): ?>
                                <footer class="wpmp-footer">
                                    <?php if ($footer['author_display']): ?>
                                        <span class="wpmp-author"><?php the_author(); ?></span>
                                    <?php endif; ?>

                                    <?php if ($footer['date_display']): ?>
                                        <span class="wpmp-date"><?php echo get_the_date(); ?></span>
                                    <?php endif; ?>
                                </footer>
                            <?php endif; ?>
                        </article>
                    </div>
                <?php endwhile; ?>
            </div>
        </div>

        <div class="wpmp-clear"></div>

        <?php
        $pw = wpmp_pagination_options('pw');
        $ppn = wpmp_pagination_options('ppn');
        ?>

        <?php if ($pw['display'] and $query->max_num_pages > 1): ?>
            <div id="wpmp-pagination">
                <?php wpmp_posts_pagination($page_number, $query->max_num_pages, true); ?>
            </div>
        <?php endif; ?>

        <?php wp_reset_postdata(); ?>

        <div class="wpmp-clear"></div>
    <?php else: ?>
        <div id="wpmp-no-result">
            <h3><?php _e('Sorry, there is no result.', 'wp-mas-posts'); ?></h3>
        </div>

        <div class="wpmp-clear"></div>
    <?php endif; ?>
</div>