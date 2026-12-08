<?php
function cses_enqueue_styles() {
     if (!is_single() && !is_page() && !is_category() && !is_front_page()) {
        return; 
    }

    if (get_option('cses_enable_fontawesome', 1) && !is_admin()) {
        wp_enqueue_style('font-awesome', plugins_url('assets/fontawesome/css/all.min.css', plugin_dir_path(__FILE__)), array(), 'all');
    } else {
        wp_enqueue_style('dashicons');
    }

    wp_enqueue_style('cs-easy-share', plugins_url('assets/css/cs-redes.css', plugin_dir_path(__FILE__)), array(), 'all');
    wp_enqueue_script('cs-easy-share', plugins_url('assets/js/cs-redes.js', plugin_dir_path(__FILE__)), array('jquery'), filemtime(plugin_dir_path(__FILE__) . '../assets/js/cs-redes.js'), true);
}
add_action('wp_enqueue_scripts', 'cses_enqueue_styles');
function cses_buttons($content) {
    if (is_admin()) {
        return $content; 
    }
    $enable_box = get_option('cses_enable_box', 1);
    if (!$enable_box) {
        return $content;
    }
    $display_locations = (array)get_option('cses_display_location', ['all']);
    if (!(in_array('single', $display_locations) && is_single()) &&
        !(in_array('page', $display_locations) && is_page()) &&
        !(in_array('home', $display_locations) && is_front_page()) &&
        !in_array('all', $display_locations)) {
        return $content;
    }
    $display_position = get_option('cses_display_position', 'both');
    $display_buttons = (array)get_option('cses_display_buttons', ['x', 'facebook', 'linkedin', 'mastodon', 'reddit', 'meneame', 'mail', 'whatsapp']);
    $current_post_title = esc_html(get_the_title());
    $current_post_url = esc_url(get_permalink());
    $current_image_url = esc_url(get_the_post_thumbnail_url(get_the_ID(), 'full'));
    $question_text = esc_html(get_option('cses_question_text', ''));
    $social_networks = [
        'x' => [
            'url' => 'https://x.com/intent/tweet?text=' . urlencode($current_post_title) . '&url=' . urlencode($current_post_url) . '&image=' . urlencode($current_image_url),
            'icon' => 'fa-brands fa-x-twitter',
            'dashicon' => 'dashicons dashicons-twitter', 
            'name' => __(' X (Twitter)', 'cs-easy-share'),
            'aria_label' => __('Share us on X', 'cs-easy-share')
        ],
        'facebook' => [
            'url' => 'https://www.facebook.com/sharer/sharer.php?u=' . $current_post_url . '&picture=' . $current_image_url,
            'icon' => 'fa-brands fa-facebook',
            'dashicon' => 'dashicons dashicons-facebook', 
            'name' => __(' Facebook', 'cs-easy-share'),
            'aria_label' => __('Share us on Facebook', 'cs-easy-share')
        ],
        'linkedin' => [
            'url' => 'https://www.linkedin.com/shareArticle?mini=true&url=' . $current_post_url . '&title=' . urlencode($current_post_title) . '&summary=&source=&image=' . urlencode($current_image_url),
            'icon' => 'fa-brands fa-linkedin',
            'dashicon' => 'dashicons dashicons-linkedin', 
            'name' => __(' LinkedIn', 'cs-easy-share'),
            'aria_label' => __('Share us on LinkedIn', 'cs-easy-share')
        ],
       'mastodon' => [
    'url' => 'https://mastodon.social/share?url=' . urlencode($current_post_url). '&title=' . urlencode($current_post_title), 
    'icon' => 'fa-brands fa-mastodon',
    'dashicon' => 'dashicons dashicons-mastodon', 
    'name' => __('Mastodon', 'cs-easy-share'),
    'aria_label' => __('Share us on Mastodon', 'cs-easy-share')
],
        'reddit' => [
            'url' => 'https://www.reddit.com/submit?url=' . urlencode($current_post_url) . '&title=' . urlencode($current_post_title),
            'icon' => 'fa-brands fa-reddit',
            'dashicon' => 'dashicons dashicons-reddit', 
            'name' => __(' Reddit', 'cs-easy-share'),
            'aria_label' => __('Share us on Reddit', 'cs-easy-share')
        ],
        'meneame' => [
    'url' => 'https://www.meneame.net/submit?url=' . urlencode($current_post_url) . '&title=' . urlencode($current_post_title),
    'meneame'  => 'cs-meneame-front',   
    'icon' => 'fa-brands fa-meneame',
    'dashicon' => 'dashicons dashicons-meneame',         
    'name' => __(' Menéame', 'cs-easy-share'),
    'aria_label' => __('Share us on Menéame', 'cs-easy-share')
],
        'mail' => [
            'url' => 'mailto:?subject=' . urlencode($current_post_title) . '&body=' . urlencode($current_post_url),
            'icon' => 'fa-regular fa-envelope',
            'dashicon' => 'dashicons dashicons-email', 
            'name' => __(' Mail', 'cs-easy-share'),
            'aria_label' => __('Send us an mail', 'cs-easy-share')
        ],
        'whatsapp' => [
            'url' => 'https://wa.me/?text=' . urlencode($current_post_title . ' ' . $current_post_url),
            'icon' => 'fa-brands fa-whatsapp',
            'dashicon' => 'dashicons dashicons-whatsapp', 
            'name' => __(' WhatsApp', 'cs-easy-share'),
            'aria_label' => __('Share us on WhatsApp', 'cs-easy-share')
        ],
    ];
    $show_icon_names = get_option('cses_display_icon_names', 0); 
    $buttons_html = '<div class="cs-social"><p class="cs-header">' . $question_text . '</p>';
    foreach ($social_networks as $network => $data) {
        if (in_array($network, $display_buttons)) {
            $icon_class = (get_option('cses_enable_fontawesome', 1)) ? $data['icon'] : $data['dashicon'];
            $buttons_html .= '<a aria-label="' . esc_attr($data['aria_label']) . '" href="' . esc_url($data['url']) . '" class="cs-button cs-' . esc_attr($network) . '" target="_blank" rel="nofollow noopener" title="' . esc_attr($data['name']) . '">
                <i class="' . esc_attr($icon_class) . '"></i>';
            if ($show_icon_names) {
                $buttons_html .= '<span class="cs-button-text">' . esc_html($data['name']) . '</span>';
            }
            $buttons_html .= '</a>';
        }
    }
    $buttons_html .= '</div>';
    if ($display_position === 'both' || $display_position === 'top') {
        $content = $buttons_html . $content;
    }
    if ($display_position === 'both' || $display_position === 'bottom') {
        $content .= $buttons_html;
    }
    return $content;
}
add_filter('the_content', 'cses_buttons');
?>