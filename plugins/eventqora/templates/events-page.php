<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Template Name: Events Page
 * Description: EventQora event discovery page with filters and AJAX results.
 */
get_header();
$evqra_categories = get_terms(['taxonomy' => 'evqra_event_category', 'hide_empty' => false, 'orderby' => 'name', 'order' => 'ASC']);
$evqra_venues = get_posts(['post_type' => 'evqra_venue', 'post_status' => 'publish', 'posts_per_page' => 50, 'orderby' => 'title', 'order' => 'ASC']);
$evqra_organizers = get_posts(['post_type' => 'evqra_organizer', 'post_status' => 'publish', 'posts_per_page' => 50, 'orderby' => 'title', 'order' => 'ASC']);
?>
<div class="evqra-directory evqra-events-discovery" aria-labelledby="evqra-events-page-title">
    <header class="evqra-events-hero">
        <div class="evqra-events-hero-copy">
            <span class="evqra-directory-eyebrow"><?php esc_html_e('Discover something worth remembering', 'eventqora'); ?></span>
            <h1 id="evqra-events-page-title"><?php echo esc_html(get_the_title()); ?></h1>
            <p><?php esc_html_e('Find upcoming experiences, filter by what matters, and open every event with the details you need.', 'eventqora'); ?></p>
        </div>
        <div class="evqra-events-hero-art" aria-hidden="true"><span></span><span></span><span></span></div>
    </header>

    <form id="evqra-event-filters" class="evqra-event-filters evqra-event-filters--modern" aria-label="<?php esc_attr_e('Filter events', 'eventqora'); ?>">
        <div class="evqra-filter-search">
            <label for="evqra-filter-keyword"><?php esc_html_e('Search events', 'eventqora'); ?></label>
            <input type="search" name="keyword" id="evqra-filter-keyword" placeholder="<?php esc_attr_e('Search by event name…', 'eventqora'); ?>" />
        </div>
        <div class="evqra-filter-field"><label for="evqra-filter-category"><?php esc_html_e('Category', 'eventqora'); ?></label><select name="category" id="evqra-filter-category"><option value=""><?php esc_html_e('All categories', 'eventqora'); ?></option><?php if (!is_wp_error($evqra_categories)) foreach ($evqra_categories as $cat) echo '<option value="' . esc_attr($cat->slug) . '">' . esc_html($cat->name) . '</option>'; ?></select></div>
        <div class="evqra-filter-field"><label for="evqra-filter-venue"><?php esc_html_e('Venue', 'eventqora'); ?></label><select name="venue" id="evqra-filter-venue"><option value=""><?php esc_html_e('All venues', 'eventqora'); ?></option><?php foreach ($evqra_venues as $evqra_venue) echo '<option value="' . esc_attr($evqra_venue->ID) . '">' . esc_html($evqra_venue->post_title) . '</option>'; ?></select></div>
        <div class="evqra-filter-field"><label for="evqra-filter-organizer"><?php esc_html_e('Organizer', 'eventqora'); ?></label><select name="organizer" id="evqra-filter-organizer"><option value=""><?php esc_html_e('All organizers', 'eventqora'); ?></option><?php foreach ($evqra_organizers as $evqra_organizer) echo '<option value="' . esc_attr($evqra_organizer->ID) . '">' . esc_html($evqra_organizer->post_title) . '</option>'; ?></select></div>
        <div class="evqra-filter-field"><label for="evqra-filter-date"><?php esc_html_e('Date', 'eventqora'); ?></label><input type="date" name="date" id="evqra-filter-date" /></div>
        <div class="evqra-filter-actions"><button type="submit" id="evqra-filter-submit" class="evqra-btn evqra-btn--primary"><?php esc_html_e('Find events', 'eventqora'); ?></button><button type="button" id="evqra-filter-reset" class="evqra-btn evqra-btn--ghost"><?php esc_html_e('Reset', 'eventqora'); ?></button></div>
    </form>

    <div class="evqra-results-header"><div><span class="evqra-directory-eyebrow"><?php esc_html_e('Upcoming', 'eventqora'); ?></span><h2><?php esc_html_e('Explore events', 'eventqora'); ?></h2></div><span class="evqra-results-hint"><?php esc_html_e('Use filters above to refine your search.', 'eventqora'); ?></span></div>
    <div id="evqra-event-list-results" class="evqra-event-results">
        <?php evqra_render_event_list(); ?>
    </div>
    <div id="evqra-event-load-more-container" class="evqra-load-more-wrap"><button type="button" id="evqra-load-more-btn" class="evqra-btn evqra-btn--secondary" data-page="1"><?php esc_html_e('Load more events', 'eventqora'); ?></button></div>
</div>
<?php get_footer(); ?>
