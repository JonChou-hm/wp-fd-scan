<?php

if (!defined('ABSPATH')) {
    exit;
}

class foodiisi_Admin {
    const OPTION_RESTAURANT_ID = 'foodiisi_restaurant_id';
    const OPTION_RESERVATION_TYPE = 'foodiisi_reservation_type';
    const RESERVATION_TYPE_DIRECT = 'direct';
    const RESERVATION_TYPE_NETWORK = 'network';

    public static function init() {
        add_action('admin_enqueue_scripts', [self::class, 'enqueue_admin_styles']);
        add_action('admin_menu', [self::class, 'add_admin_menu']);
        add_action('admin_init', [self::class, 'register_settings']);
    }

    public static function enqueue_admin_styles() {
        wp_enqueue_style('foodiisi-admin-style', FOODIISI_URL . 'css/foodiisi-admin-style.css', array(), filemtime(FOODIISI_PATH . 'css/foodiisi-admin-style.css'));
        wp_enqueue_script('foodiisi-script', FOODIISI_URL . 'js/foodiisi-admin-script.js', [], filemtime(FOODIISI_PATH . 'js/foodiisi-admin-script.js'), true);
    }

    public static function add_admin_menu() {
        add_menu_page(
            'Foodii.si - Nastavitve',
            'Foodii.si - Nastavitve',
            'manage_options',
            'foodii-si-settings',
            [self::class, 'display_settings_page'],
            'dashicons-admin-generic', 
            10
        );
    }

    public static function sanitize_foodiisi_restaurant_id($input) {
        return absint($input);
    }

    public static function sanitize_reservation_type($input) {
        $valid_types = [self::RESERVATION_TYPE_DIRECT, self::RESERVATION_TYPE_NETWORK];
        return in_array($input, $valid_types, true) ? $input : self::RESERVATION_TYPE_DIRECT;
    }

    public static function register_settings() {
        register_setting('foodiisi_reservation_settings_group', self::OPTION_RESTAURANT_ID, ['sanitize_callback' => [self::class, 'sanitize_foodiisi_restaurant_id']]);
        register_setting('foodiisi_reservation_settings_group', self::OPTION_RESERVATION_TYPE, ['sanitize_callback' => [self::class, 'sanitize_reservation_type']]);

        add_settings_section(
            'foodiisi_reservation_settings_section',
            null,
            null,
            'foodiisi_reservation_settings_group'
        );

        add_settings_field(
            self::OPTION_RESTAURANT_ID,
            'ID Restauracji',
            [self::class, 'foodiisi_restaurant_id_callback'],
            'foodiisi_reservation_settings_group',
            'foodiisi_reservation_settings_section'
        );

        add_settings_field(
            null,
            null,
            [self::class, 'foodiisi_restaurant_id_comment_callback'],
            'foodiisi_reservation_settings_group',
            'foodiisi_reservation_settings_section',
            ['class' => 'form-field-comment']
        );

        add_settings_field(
            self::OPTION_RESERVATION_TYPE,
            'Wybierz rodzaj wyświetlanej rezerwacji',
            [self::class, 'reservation_type_callback'],
            'foodiisi_reservation_settings_group',
            'foodiisi_reservation_settings_section'
        );

    }

    public static function foodiisi_restaurant_id_callback() {
        $foodiisi_restaurant_id = get_option(self::OPTION_RESTAURANT_ID, '');
        ?>
        <input type="number" min="0" step="1" name="<?php echo esc_attr(self::OPTION_RESTAURANT_ID); ?>" value="<?php echo esc_attr($foodiisi_restaurant_id); ?>" class="admin-settings-field">
        <?php
    }

    public static function foodiisi_restaurant_id_comment_callback() {
        ?>
        <p class="description">Številko ID najdeš v svoji nadzorni plošči na foodii.si, ko premakneš kazalec na svoj logotip.</p>
        <?php
    }

    public static function reservation_type_callback() {
        $foodiisi_reservation_type = get_option(self::OPTION_RESERVATION_TYPE, self::RESERVATION_TYPE_DIRECT);
        ?>
        <select name="<?php echo esc_attr(self::OPTION_RESERVATION_TYPE); ?>" class="admin-settings-field">
            <option value="<?php echo esc_attr(self::RESERVATION_TYPE_DIRECT); ?>" <?php selected($foodiisi_reservation_type, self::RESERVATION_TYPE_DIRECT); ?>>Neposredna rezervacija v vaši restavraciji</option>
            <option value="<?php echo esc_attr(self::RESERVATION_TYPE_NETWORK); ?>" <?php selected($foodiisi_reservation_type, self::RESERVATION_TYPE_NETWORK); ?>>Rezervacija z izbiro restavracije v verigi</option>
        </select>
        <?php
    }

    public static function display_settings_page() {
        ?>
        <div id="foodiisi-settings">
            <div id="foodiisi-settings-header">
                <a href="https://foodii.si" target="_blank" id="foodiisi-settings-header-logo" class="no-decorations-link background-image-center"></a>
                <h1>-</h1><h1>Nastavitve restavracije</h1>
                <button type="button" id="foodiisi-settings-save-button" class="button button-primary">Shrani</button>
            </div>
            <div id="foodiisi-settings-content">
                <div id="foodiisi-settings-description">
                    <div id="foodiisi-settings-description-logo" ></div>
                    <h3 class="line-height-1-5">
                        Foodii.si je preprost in enostaven vtičnik za upravljanje rezervacij v restavracijah neposredno z vaše WordPress strani. <br />
                        Ta vtičnik se poveže z zunanjo storitvijo za prenos pripomočka, ki ga uporabnik nastavi v nadzorni plošči Foodii.si. <br />
                        Omogoča upravljanje velikosti, položaja in videza pripomočka na enem mestu ter samodejno uporabo teh nastavitev na spletni strani.
                    </h3>
                </div>
                <form method="post" action="options.php" id="foodiisi-settings-form">
                    <?php
                    settings_fields('foodiisi_reservation_settings_group');
                    do_settings_sections('foodiisi_reservation_settings_group');
                    wp_nonce_field('foodiisi_settings_action', 'foodiisi_settings_nonce');
                    ?>
                    <h4>Velikost, položaj in videz pripomočka lahko prilagodiš v svoji nadzorni plošči <a href="https://foodii.si" class="no-decorations-link" target="_blank">Foodii.si</a> v razdelku Kanali rezervacij / Widget.</h4>
                </form>
            </div>
            <div id="foodiisi-settings-footer">
                <div class="foodiisi-developer-info">
                    razvito pri BEE Devs
                    <a href="https://beedevs.pl" target="_blank" id="foodiisi-bee-devs-logo" class="no-decorations-link background-image-center"></a>
                </div>
            </div>
        </div>
        <?php
    }
}