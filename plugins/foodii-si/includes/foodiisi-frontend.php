<?php
if (!defined('ABSPATH')) {
    exit;
}

class Foodiisi_Frontend {
    public static function init() {
        add_action('wp_enqueue_scripts', [self::class, 'enqueue_scripts']);
        add_action('wp_footer', [self::class, 'add_floating_button']);
    }

    public static function enqueue_scripts() {
        if (!empty(get_option('foodiisi_restaurant_id', ''))) {
            wp_enqueue_script('foodiisi-script', FOODIISI_URL . 'js/script.js', array('jquery'), filemtime(FOODIISI_PATH . 'js/script.js'), true);
        }
    }

    public static function add_floating_button() {
        $foodiisi_restaurant_id = get_option('foodiisi_restaurant_id', '');
        $foodiisi_reservation_type = get_option('foodiisi_reservation_type', '');

        if (!empty($foodiisi_restaurant_id)) {
            ?>
                <div
                    class="zjedzmy-widget"
                    data-id="<?php echo esc_attr($foodiisi_restaurant_id); ?>"
                    data-site-url="https://foodii.si"
                    <?php
                    if ($foodiisi_reservation_type === Foodiisi_Admin::RESERVATION_TYPE_NETWORK) {
                        echo 'data-selector="1"';
                    }
                    ?>
                >
                </div>
            <?php
        }
    }
}
