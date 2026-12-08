<?php if (!empty($query->posts)) : ?>
    <div class="df-jobs">
        <?php foreach ($query->posts as $iter => $post) : ?>
            <?php
            $meta = get_post_meta($post->ID);
            $job_data = array();

            $job_first_item_class = ($iter === 0) ? 'first-job' : '';

            if (isset($meta['industry'], $meta['industry'][0]) && $meta['industry'][0]) {
                $job_data[] = $meta['industry'][0];
            }
            if (isset($meta['employment_type'], $meta['employment_type'][0]) && $meta['employment_type'][0]) {
                $job_data[] = $this->container['job']->ucwords($meta['employment_type'][0]);
            }
            ?>

            <article id='df-job-<?php echo $post->ID; ?>' class='df-job-listing-item <?php echo $job_first_item_class; ?>'>
                <h3><a href="<?php echo get_the_permalink($post); ?>"><?php echo $post->post_title; ?></a></h3>

                <?php
                $location = $this->container['job']->getLocationText($post, $meta);
                if ($location) {
                    $job_data[] = '<div class="df-job-location">
					<a href="https://maps.google.com/?daddr=' . urlencode($location) . '><img src="' . $this->container['plugin_url'] . '/resources/images/location-on.png' . '">' . $location . '</a></li></div>';
                }
                ?>

                <?php if (!empty($job_data)) : ?>
                    <div class='job-meta'>
                        <?php echo implode(', ', $job_data) ?>
                    </div>
                <?php endif?>


                <p>
                    <?php echo wp_trim_words($post->post_content, 60) ?>&nbsp;<a href="<?php echo get_the_permalink($post); ?>">Read more...</a>

                </p>

                <?php if ($attrs['show_apply_button']) : ?>
                <div class='job-apply-btn-container'>
                    <a class='job-apply-link <?php echo $attrs["button_classes"] ?>' href="<?php echo $this->container['settings']->get_form_url($post->ID) ?>"><?php echo $attrs['button_text']; ?></a>
                </div>
                <?php endif ?>
            </article>
        <?php endforeach?>
        <div class="pagination">
            <?php
            echo paginate_links(array(
            'base' => str_replace(999999999, '%#%', esc_url(get_pagenum_link(999999999))),
            'total' => $query->max_num_pages,
            'current' => max(1, get_query_var('paged')),
            'show_all' => false,
            'type' => 'plain',
            'end_size' => 2,
            'mid_size' => 1,
            'prev_next' => true,
            'prev_text' => sprintf('<i></i> %1$s', __('<<', 'text-domain')),
            'next_text' => sprintf('%1$s <i></i>', __('>>', 'text-domain')),
            'add_args' => false,
            'add_fragment' => '',
            ));
            ?>
        </div>

    </div>
    <?php wp_reset_query();?>
<?php endif?>