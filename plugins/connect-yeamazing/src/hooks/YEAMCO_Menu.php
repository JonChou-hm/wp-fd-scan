<?php
if ( !defined( 'ABSPATH' ) ) exit;

class YEAMCO_Menu {
    public function __construct() {
        add_action( 'admin_menu', [ $this, 'menu_page' ] );
        add_action( 'admin_init', [ $this, 'settings_init' ] );
    }

    public function menu_page() {
        add_menu_page( 'Yeamazing', 'Yeamazing', 'manage_options', 'yeamco',
            [ $this, 'menu_page_content' ],
            'dashicons-admin-generic'
        );
    }

    public function menu_page_content() {
        require_once YEAMCO_PATH . '/views/menu-page.php';
    }

    public function settings_init() {
        add_settings_section( 'yeamco_settings_section', 'Settings', [ $this, 'settings_section_callback' ], 'yeamco' );

        add_settings_field( 'store_key', 'Store key', [ $this, 'store_key_callback' ], 'yeamco', 'yeamco_settings_section' );
        add_settings_field( 'order_status', 'Oder complete status', [ $this, 'order_status_callback' ], 'yeamco', 'yeamco_settings_section' );

        register_setting( 'yeamco_settings_group', 'yeamco_setting', [
            'sanitize_callback' => [ $this, 'sanitizeSettings' ]
        ] );
    }

    public function sanitizeSettings( $input ) {
        $sanitized = [];
        $sanitized['store_key'] = isset( $input['store_key'] ) ? sanitize_text_field( $input['store_key'] ) : '';
        $sanitized['order_status'] = isset( $input['order_status'] ) ? sanitize_text_field( $input['order_status'] ) : '';
        return $sanitized;
    }

    function settings_section_callback() {

    }

    function order_status_callback() {
        $setting = YEAMCO_Fns::getOption();
        $order_status = $setting['order_status'] ?? '';
        ?>
        <select name="yeamco_setting[order_status]">
            <option value="completed"<?php echo $order_status === 'completed' ? ' selected' : '' ?>>Completed</option>
            <option value="processing"<?php echo $order_status === 'processing' ? ' selected' : '' ?>>Processing
            </option>
        </select>
        <?php
    }

    function store_key_callback() {
        $setting = YEAMCO_Fns::getOption();
        $storeKey = $setting['store_key'] ?? '';
        echo '<input type="text" name="yeamco_setting[store_key]" class="regular-text" value="' . esc_attr( $storeKey ) . '" />';
    }
}

new YEAMCO_Menu();