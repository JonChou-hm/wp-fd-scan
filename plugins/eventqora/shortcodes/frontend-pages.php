<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Frontend directory shortcodes used by EventQora-managed pages.
 */
function evqra_enqueue_directory_assets() {
    if (is_admin()) return;
    wp_enqueue_style('evqra-directories', EVQRA_CSS_URL . 'evqra-directories.css', ['evqra-events-style'], EVQRA_PLUGIN_VERSION);
}

function evqra_directory_event_count($post_type, $meta_key, $post_id) {
    $query = new WP_Query(['post_type'=>'evqra_event','post_status'=>'publish','posts_per_page'=>1,'fields'=>'ids','no_found_rows'=>false,'meta_query'=>[['key'=>$meta_key,'value'=>absint($post_id),'compare'=>'=','type'=>'NUMERIC']]]);
    return (int) $query->found_posts;
}

function evqra_render_directory_hero($eyebrow, $title, $description, $context = '') {
    $context_class = $context ? ' evqra-directory-hero--' . sanitize_html_class($context) : '';
    $title_id = 'evqra-directory-title-' . sanitize_html_class($context ?: 'directory');
    echo '<header class="evqra-directory-hero' . esc_attr($context_class) . '">';
    echo '<div class="evqra-directory-hero-copy">';
    echo '<span class="evqra-directory-eyebrow">' . esc_html($eyebrow) . '</span>';
    echo '<h1 id="' . esc_attr($title_id) . '">' . esc_html($title) . '</h1>';
    echo '<p>' . esc_html($description) . '</p>';
    echo '</div><div class="evqra-directory-hero-mark" aria-hidden="true"><span></span><span></span><span></span></div></header>';
}

function evqra_directory_defaults() {
    return [
        'show_view_switcher' => 1,
        'categories' => ['view'=>'cards','per_page'=>24,'columns'=>3,'show_images'=>1,'show_count'=>1,'show_meta'=>1],
        'venues' => ['view'=>'cards','per_page'=>24,'columns'=>3,'show_images'=>1,'show_count'=>1,'show_meta'=>1],
        'organizers' => ['view'=>'cards','per_page'=>24,'columns'=>3,'show_images'=>1,'show_count'=>1,'show_meta'=>1],
    ];
}

function evqra_get_directory_settings($type) {
    $defaults = evqra_directory_defaults();
    $saved = get_option('evqra_directory_settings', []);
    $row = isset($saved[$type]) && is_array($saved[$type]) ? $saved[$type] : [];
    return wp_parse_args($row, $defaults[$type]);
}

function evqra_directory_view($type, $atts = []) {
    $settings = evqra_get_directory_settings($type);
    $view = isset($atts['view']) && $atts['view'] !== '' ? sanitize_key($atts['view']) : '';
    if (!$view && filter_input(INPUT_GET, 'evqra_view', FILTER_SANITIZE_SPECIAL_CHARS)) {
        $view = sanitize_key(wp_unslash(filter_input(INPUT_GET, 'evqra_view', FILTER_SANITIZE_SPECIAL_CHARS)));
    }
    if (!in_array($view, ['cards', 'list', 'compact'], true)) {
        $view = $settings['view'];
    }
    return $view;
}

function evqra_directory_limit($type, $atts, $default = 24) {
    if (isset($atts['limit']) && $atts['limit'] !== '') {
        return max(1, min(100, absint($atts['limit'])));
    }
    $settings = evqra_get_directory_settings($type);
    return max(1, min(100, absint($settings['per_page'] ?? $default)));
}

function evqra_directory_view_switcher($type, $current_view) {
    $global = evqra_directory_defaults();
    $saved = get_option('evqra_directory_settings', []);
    if (isset($saved['show_view_switcher']) && empty($saved['show_view_switcher'])) {
        return;
    }

    $labels = [
        'cards' => __('Cards', 'eventqora'),
        'list' => __('List', 'eventqora'),
        'compact' => __('Compact', 'eventqora'),
    ];

    echo '<div class="evqra-directory-view-switcher" aria-label="' . esc_attr__('Directory view', 'eventqora') . '">';
    foreach ($labels as $view => $label) {
        $url = add_query_arg('evqra_view', $view);
        $class = $current_view === $view ? ' is-active' : '';
        echo '<a class="evqra-directory-view-switcher__item' . esc_attr($class) . '" href="' . esc_url($url) . '">' . esc_html($label) . '</a>';
    }
    echo '</div>';
}

function evqra_directory_grid_style($type) {
    $settings = evqra_get_directory_settings($type);
    return '--evqra-directory-columns:' . absint($settings['columns']) . ';';
}

function evqra_venue_list_shortcode($atts = []) {
    evqra_enqueue_directory_assets();
    $atts = shortcode_atts(['limit'=>null, 'view'=>''], $atts, 'evqra_venue_list');
    $settings = evqra_get_directory_settings('venues');
    $view = evqra_directory_view('venues', $atts);
    $limit = evqra_directory_limit('venues', $atts);
    $venues = get_posts(['post_type'=>'evqra_venue','post_status'=>'publish','posts_per_page'=>$limit,'orderby'=>'title','order'=>'ASC']);

    ob_start();
    echo '<div class="evqra-page-chrome">' . wp_kses_post(wp_kses_post(EVQRA_Core::frontend_navigation())) . '</div>';
    echo '<section class="evqra-directory evqra-directory-page evqra-venues-directory evqra-directory-view--' . esc_attr($view) . '" aria-labelledby="evqra-directory-title-venues">';
    evqra_render_directory_hero(__('Discover places','eventqora'), __('Venues','eventqora'), __('Find the places where your next great event is happening. Explore locations, maps, directions, and upcoming events in one place.','eventqora'), 'venues');
    if (!$venues) {
        echo '<div class="evqra-directory-empty"><div class="evqra-empty-icon" aria-hidden="true">⌖</div><h2>'.esc_html__('No venues yet','eventqora').'</h2><p>'.esc_html__('Published venues will appear here when they are ready to be discovered.','eventqora').'</p></div></section>';
        return ob_get_clean();
    }

    echo '<div class="evqra-directory-toolbar"><div><strong>'.esc_html(number_format_i18n(count($venues))).'</strong> '.esc_html(_n('venue','venues',count($venues),'eventqora')).'</div>';
    evqra_directory_view_switcher('venues', $view);
    echo '</div>';

    if ($view === 'compact') {
        echo '<div class="evqra-directory-compact">';
        foreach ($venues as $venue) {
            $event_count = evqra_directory_event_count('evqra_venue','_evqra_event_venue_id',$venue->ID);
            $permalink = get_permalink($venue);
            echo '<a class="evqra-directory-compact__item" href="' . esc_url($permalink) . '"><span class="evqra-directory-compact__title">' . esc_html(get_the_title($venue)) . '</span>';

            // translators: %s is the localized event count.
            if (!empty($settings['show_count'])) echo '<span class="evqra-directory-compact__meta">' . esc_html(sprintf(_n('%s event','%s events',$event_count,'eventqora'),number_format_i18n($event_count))) . '</span>';
            echo '</a>';
        }
    } elseif ($view === 'list') {
        echo '<div class="evqra-directory-list">';
        foreach ($venues as $venue) {
            $address=get_post_meta($venue->ID,'_evqra_venue_address',true); $city=get_post_meta($venue->ID,'_evqra_venue_city',true); $state=get_post_meta($venue->ID,'_evqra_venue_state',true); $country=get_post_meta($venue->ID,'_evqra_venue_country',true);
            $location=implode(', ',array_filter([$city,$state,$country])); $full_address=implode(', ',array_filter([$address,$city,$state,$country])); $event_count=evqra_directory_event_count('evqra_venue','_evqra_event_venue_id',$venue->ID); $permalink=get_permalink($venue);
            echo '<article class="evqra-directory-list__item">';
            if (!empty($settings['show_images'])) {
                echo '<a class="evqra-directory-list__media" href="' . esc_url($permalink) . '">';
                if (has_post_thumbnail($venue->ID)) echo get_the_post_thumbnail($venue->ID,'medium_large',['loading'=>'lazy']); else echo '<span class="evqra-card-placeholder" aria-hidden="true">⌂</span>';
                echo '</a>';
            }
            echo '<div class="evqra-directory-list__body"><div class="evqra-card-kicker"><span>'.esc_html__('Venue','eventqora').'</span>';
            if (!empty($settings['show_count'])) echo '<strong>'.esc_html(number_format_i18n($event_count)).'</strong>';
            echo '</div><h2><a href="'.esc_url($permalink).'">'.esc_html(get_the_title($venue)).'</a></h2>';
            if (!empty($settings['show_meta'])) {
                if ($location) echo '<p class="evqra-directory-location">'.esc_html($location).'</p>';
                if ($full_address) echo '<p class="evqra-directory-address">'.esc_html($full_address).'</p>';
            }
            echo '<a class="evqra-card-link" href="'.esc_url($permalink).'">'.esc_html__('Explore venue','eventqora').' →</a></div></article>';
        }
    } else {
        echo '<div class="evqra-directory-grid evqra-venue-grid" style="' . esc_attr(evqra_directory_grid_style('venues')) . '">';
        foreach ($venues as $venue) {
            $address=get_post_meta($venue->ID,'_evqra_venue_address',true); $city=get_post_meta($venue->ID,'_evqra_venue_city',true); $state=get_post_meta($venue->ID,'_evqra_venue_state',true); $country=get_post_meta($venue->ID,'_evqra_venue_country',true);
            $location=implode(', ',array_filter([$city,$state,$country])); $full_address=implode(', ',array_filter([$address,$city,$state,$country])); $event_count=evqra_directory_event_count('evqra_venue','_evqra_event_venue_id',$venue->ID); $permalink=get_permalink($venue);
            echo '<article class="evqra-directory-card evqra-directory-card--venue">';
            if (!empty($settings['show_images'])) {
                echo '<a class="evqra-directory-card-media" href="'.esc_url($permalink).'">';
                if (has_post_thumbnail($venue->ID)) echo get_the_post_thumbnail($venue->ID,'medium_large',['loading'=>'lazy']); else echo '<span class="evqra-card-placeholder" aria-hidden="true">⌂</span>';
                echo '<span class="evqra-card-arrow" aria-hidden="true">↗</span></a>';
            }
            echo '<div class="evqra-directory-card-body"><div class="evqra-card-kicker"><span>'.esc_html__('Venue','eventqora').'</span>';
            if (!empty($settings['show_count'])) echo '<strong>'.esc_html(number_format_i18n($event_count)).'</strong>';
            echo '</div><h2><a href="'.esc_url($permalink).'">'.esc_html(get_the_title($venue)).'</a></h2>';
            if (!empty($settings['show_meta'])) {
                if ($location) echo '<p class="evqra-directory-location">'.esc_html($location).'</p>';
                if ($full_address) echo '<p class="evqra-directory-address">'.esc_html($full_address).'</p>';
            }

            // translators: %s is the localized event count.
            echo '<div class="evqra-card-footer"><span>'.esc_html(sprintf(_n('%s event','%s events',$event_count,'eventqora'),number_format_i18n($event_count))).'</span><a class="evqra-card-link" href="'.esc_url($permalink).'">'.esc_html__('Explore venue','eventqora').' →</a></div></div></article>';
        }
    }
    echo '</div></section>';
    return ob_get_clean();
}
add_shortcode('evqra_venue_list','evqra_venue_list_shortcode');

function evqra_event_categories_shortcode($atts = []) {
    evqra_enqueue_directory_assets();
    $atts=shortcode_atts(['hide_empty'=>false, 'limit'=>null, 'view'=>''],$atts,'evqra_event_categories');
    $settings=evqra_get_directory_settings('categories');
    $view=evqra_directory_view('categories',$atts);
    $limit=evqra_directory_limit('categories',$atts);
    $terms=get_terms(['taxonomy'=>'evqra_event_category','hide_empty'=>filter_var($atts['hide_empty'],FILTER_VALIDATE_BOOLEAN),'orderby'=>'name','order'=>'ASC','number'=>$limit]);

    ob_start();
    echo '<div class="evqra-page-chrome">'.wp_kses_post(EVQRA_Core::frontend_navigation()).'</div><section class="evqra-directory evqra-directory-page evqra-categories-directory evqra-directory-view--'.esc_attr($view).'" aria-labelledby="evqra-directory-title-categories">';
    evqra_render_directory_hero(__('Browse by interest','eventqora'),__('Event categories','eventqora'),__('Jump straight into the experiences that matter to you. Explore categories and discover events by theme.','eventqora'),'categories');
    if (is_wp_error($terms) || !$terms) { echo '<div class="evqra-directory-empty"><div class="evqra-empty-icon" aria-hidden="true">◈</div><h2>'.esc_html__('No categories yet','eventqora').'</h2><p>'.esc_html__('Create and publish a category to start building your event discovery experience.','eventqora').'</p></div></section>'; return ob_get_clean(); }

    echo '<div class="evqra-directory-toolbar"><div><strong>'.esc_html(number_format_i18n(count($terms))).'</strong> '.esc_html(_n('category','categories',count($terms),'eventqora')).'</div>';
    evqra_directory_view_switcher('categories',$view);
    echo '</div>';

    if ($view === 'compact') {
        echo '<div class="evqra-directory-compact">';
        foreach ($terms as $term) {
            $url=get_term_link($term); if (is_wp_error($url)) continue;
            echo '<a class="evqra-directory-compact__item" href="'.esc_url($url).'"><span class="evqra-directory-compact__title">'.esc_html($term->name).'</span>';

            // translators: %s is the localized event count.
            if (!empty($settings['show_count'])) echo '<span class="evqra-directory-compact__meta">'.esc_html(sprintf(_n('%s event','%s events',(int)$term->count,'eventqora'),number_format_i18n((int)$term->count))).'</span>';
            echo '</a>';
        }
    } elseif ($view === 'list') {
        echo '<div class="evqra-directory-list">';
        foreach ($terms as $term) {
            $url=get_term_link($term); if (is_wp_error($url)) continue;
            $image_id=absint(get_term_meta($term->term_id,'evqra_category_image',true)); $description=wp_trim_words(wp_strip_all_tags($term->description),18); $initial=function_exists('mb_substr')?mb_substr($term->name,0,1):substr($term->name,0,1);
            echo '<article class="evqra-directory-list__item">';
            if (!empty($settings['show_images'])) {
                echo '<a class="evqra-directory-list__media evqra-directory-list__media--category" href="'.esc_url($url).'">';
                if ($image_id) echo wp_get_attachment_image($image_id,'medium',['loading'=>'lazy']); else echo '<span class="evqra-category-icon" aria-hidden="true">'.esc_html($initial).'</span>';
                echo '</a>';
            }
            echo '<div class="evqra-directory-list__body"><div class="evqra-card-kicker"><span>'.esc_html__('Category','eventqora').'</span>';
            if (!empty($settings['show_count'])) echo '<strong>'.esc_html(number_format_i18n((int)$term->count)).'</strong>';
            echo '</div><h2><a href="'.esc_url($url).'">'.esc_html($term->name).'</a></h2>';
            if (!empty($settings['show_meta']) && $description) echo '<p class="evqra-directory-address">'.esc_html($description).'</p>';
            echo '<a class="evqra-card-link" href="'.esc_url($url).'">'.esc_html__('Explore category','eventqora').' →</a></div></article>';
        }
    } else {
        echo '<div class="evqra-directory-grid evqra-category-directory-grid" style="' . esc_attr(evqra_directory_grid_style('categories')) . '">';
        foreach ($terms as $term) {
            $url=get_term_link($term); if (is_wp_error($url)) continue;
            $palette_class = evqra_get_category_palette_class($term->term_id); $image_id=absint(get_term_meta($term->term_id,'evqra_category_image',true)); $initial=function_exists('mb_substr')?mb_substr($term->name,0,1):substr($term->name,0,1);
            echo '<a class="evqra-category-directory-card ' . esc_attr($palette_class) . '" href="'.esc_url($url).'">';
            if (!empty($settings['show_images'])) {
                echo '<span class="evqra-category-icon evqra-category-icon--image" aria-hidden="true">';
                if ($image_id) echo wp_get_attachment_image($image_id,'thumbnail',['loading'=>'lazy']); else echo esc_html($initial);
                echo '</span>';
            } else {
                echo '<span class="evqra-category-icon" aria-hidden="true">'.esc_html($initial).'</span>';
            }
            echo '<span class="evqra-category-copy"><strong>'.esc_html($term->name).'</strong>';

            // translators: %s is the localized event count.
            if (!empty($settings['show_count'])) echo '<small>'.esc_html(sprintf(_n('%s event','%s events',(int)$term->count,'eventqora'),number_format_i18n((int)$term->count))).'</small>';
            echo '</span><span class="evqra-category-arrow" aria-hidden="true">→</span></a>';
        }
    }
    echo '</div></section>'; return ob_get_clean();
}
add_shortcode('evqra_event_categories','evqra_event_categories_shortcode');

function evqra_organizer_list_shortcode($atts = []) {
    evqra_enqueue_directory_assets();
    $atts=shortcode_atts(['limit'=>null, 'view'=>''],$atts,'evqra_organizer_list');
    $settings=evqra_get_directory_settings('organizers');
    $view=evqra_directory_view('organizers',$atts);
    $limit=evqra_directory_limit('organizers',$atts);
    $organizers=get_posts(['post_type'=>'evqra_organizer','post_status'=>'publish','posts_per_page'=>$limit,'orderby'=>'title','order'=>'ASC']);

    ob_start();
    echo '<div class="evqra-page-chrome"><div class="evqra-page-chrome-inner">' . wp_kses_post(EVQRA_Core::frontend_navigation()) . '</div></div><section class="evqra-directory evqra-directory-page evqra-organizers-directory evqra-directory-view--'.esc_attr($view).'" aria-labelledby="evqra-directory-title-organizers">';
    evqra_render_directory_hero(__('People behind the experiences','eventqora'),__('Organizers','eventqora'),__('Meet the people and teams shaping the events you want to attend. Discover their upcoming programs and follow their work.','eventqora'),'organizers');
    if (!$organizers) { echo '<div class="evqra-directory-empty"><div class="evqra-empty-icon" aria-hidden="true">◎</div><h2>'.esc_html__('No organizers yet','eventqora').'</h2><p>'.esc_html__('Published organizers will appear here as soon as they have an active profile.','eventqora').'</p></div></section>'; return ob_get_clean(); }

    echo '<div class="evqra-directory-toolbar"><div><strong>'.esc_html(number_format_i18n(count($organizers))).'</strong> '.esc_html(_n('organizer','organizers',count($organizers),'eventqora')).'</div>';
    evqra_directory_view_switcher('organizers',$view);
    echo '</div>';

    if ($view === 'compact') {
        echo '<div class="evqra-directory-compact">';
        foreach ($organizers as $organizer) {
            $event_count=evqra_directory_event_count('evqra_organizer','_evqra_event_organizer_id',$organizer->ID); $permalink=get_permalink($organizer);
            echo '<a class="evqra-directory-compact__item" href="'.esc_url($permalink).'"><span class="evqra-directory-compact__title">'.esc_html(get_the_title($organizer)).'</span>';

            // translators: %s is the localized event count.
            if (!empty($settings['show_count'])) echo '<span class="evqra-directory-compact__meta">'.esc_html(sprintf(_n('%s event','%s events',$event_count,'eventqora'),number_format_i18n($event_count))).'</span>';
            echo '</a>';
        }
    } elseif ($view === 'list') {
        echo '<div class="evqra-directory-list">';
        foreach ($organizers as $organizer) {
            $email=get_post_meta($organizer->ID,'_evqra_organizer_email',true); $website=get_post_meta($organizer->ID,'_evqra_organizer_website',true); $event_count=evqra_directory_event_count('evqra_organizer','_evqra_event_organizer_id',$organizer->ID); $permalink=get_permalink($organizer); $initial=function_exists('mb_substr')?mb_substr(get_the_title($organizer),0,1):substr(get_the_title($organizer),0,1);
            echo '<article class="evqra-directory-list__item">';
            if (!empty($settings['show_images'])) {
                echo '<a class="evqra-directory-list__media evqra-directory-list__media--avatar" href="'.esc_url($permalink).'">';
                if (has_post_thumbnail($organizer->ID)) echo get_the_post_thumbnail($organizer->ID,'medium',['loading'=>'lazy']); else echo '<span class="evqra-organizer-initial" aria-hidden="true">'.esc_html($initial).'</span>';
                echo '</a>';
            }
            echo '<div class="evqra-directory-list__body"><div class="evqra-card-kicker"><span>'.esc_html__('Organizer','eventqora').'</span>';
            if (!empty($settings['show_count'])) echo '<strong>'.esc_html(number_format_i18n($event_count)).'</strong>';
            echo '</div><h2><a href="'.esc_url($permalink).'">'.esc_html(get_the_title($organizer)).'</a></h2>';
            if (!empty($settings['show_meta'])) {
                if ($email) echo '<p class="evqra-directory-contact"><a href="'.esc_url('mailto:'.$email).'">'.esc_html($email).'</a></p>';
                elseif ($website) echo '<p class="evqra-directory-contact"><a href="'.esc_url($website).'" target="_blank" rel="noopener noreferrer">'.esc_html__('Visit website','eventqora').' </a></p>';
            }
            echo '<a class="evqra-card-link" href="'.esc_url($permalink).'">'.esc_html__('View profile','eventqora').' →</a></div></article>';
        }
    } else {
        echo '<div class="evqra-directory-grid evqra-organizer-grid" style="' . esc_attr(evqra_directory_grid_style('organizers')) . '">';
        foreach ($organizers as $organizer) {
            $email=get_post_meta($organizer->ID,'_evqra_organizer_email',true); $website=get_post_meta($organizer->ID,'_evqra_organizer_website',true); $event_count=evqra_directory_event_count('evqra_organizer','_evqra_event_organizer_id',$organizer->ID); $permalink=get_permalink($organizer); $initial=function_exists('mb_substr')?mb_substr(get_the_title($organizer),0,1):substr(get_the_title($organizer),0,1);
            echo '<article class="evqra-directory-card evqra-directory-card--organizer">';
            if (!empty($settings['show_images'])) {
                echo '<a class="evqra-directory-card-media evqra-directory-card-media--avatar" href="'.esc_url($permalink).'">';
                if (has_post_thumbnail($organizer->ID)) echo get_the_post_thumbnail($organizer->ID,'medium_large',['loading'=>'lazy']); else echo '<span class="evqra-organizer-initial" aria-hidden="true">'.esc_html($initial).'</span>';
                echo '<span class="evqra-card-arrow" aria-hidden="true">↗</span></a>';
            }
            echo '<div class="evqra-directory-card-body"><div class="evqra-card-kicker"><span>'.esc_html__('Organizer','eventqora').'</span>';
            if (!empty($settings['show_count'])) echo '<strong>'.esc_html(number_format_i18n($event_count)).'</strong>';
            echo '</div><h2><a href="'.esc_url($permalink).'">'.esc_html(get_the_title($organizer)).'</a></h2>';
            if (!empty($settings['show_meta'])) {
                if ($email) echo '<p class="evqra-directory-contact"><a href="'.esc_url('mailto:'.$email).'">'.esc_html($email).'</a></p>';
                elseif ($website) echo '<p class="evqra-directory-contact"><a href="'.esc_url($website).'" target="_blank" rel="noopener noreferrer">'.esc_html__('Visit website','eventqora').' </a></p>';
            }

            // translators: %s is the localized event count.
            echo '<div class="evqra-card-footer"><span>'.esc_html(sprintf(_n('%s event','%s events',$event_count,'eventqora'),number_format_i18n($event_count))).'</span><a class="evqra-card-link" href="'.esc_url($permalink).'">'.esc_html__('View profile','eventqora').' →</a></div></div></article>';
        }
    }
    echo '</div></section>'; return ob_get_clean();
}
add_shortcode('evqra_organizer_list','evqra_organizer_list_shortcode');

/**
 * Exclude the internal Payment Process page from WordPress public navigation
 * without disabling or deleting the checkout workflow itself.
 */
function evqra_exclude_payment_page_from_navigation_items( $items ) {
    $payment_page_id = absint( get_option( 'evqra_payment_page_id' ) );
    if ( ! $payment_page_id ) {
        return $items;
    }

    foreach ( $items as $key => $item ) {
        if ( isset( $item->object, $item->object_id ) && 'page' === $item->object && $payment_page_id === absint( $item->object_id ) ) {
            unset( $items[ $key ] );
        }
    }

    return $items;
}
add_filter( 'wp_nav_menu_objects', 'evqra_exclude_payment_page_from_navigation_items', 20 );

/**
 * Also exclude the internal payment page from automatic page-list menus.
 */
function evqra_exclude_payment_page_from_page_lists( $exclude ) {
    $payment_page_id = absint( get_option( 'evqra_payment_page_id' ) );
    if ( ! is_array( $exclude ) ) {
        $exclude = array();
    }

    if ( $payment_page_id && ! in_array( $payment_page_id, $exclude, true ) ) {
        $exclude[] = $payment_page_id;
    }

    return $exclude;
}
add_filter( 'wp_list_pages_excludes', 'evqra_exclude_payment_page_from_page_lists', 20 );
