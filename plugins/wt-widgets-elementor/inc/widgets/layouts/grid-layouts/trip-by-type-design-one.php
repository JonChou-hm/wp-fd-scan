<div class="wtwe-trips-by-type-wrapper wp-travel-itinerary-items wptravel-archive-wrapper  grid-view wtwe-trips-layout-grid">
    <?php
    while ($query->have_posts()) :
        $query->the_post();
        wptravel_get_template_part('v2/content', 'archive-itineraries');
    endwhile;
    wp_reset_postdata();
    ?>
</div>