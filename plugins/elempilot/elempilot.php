<?php

/**
 * Plugin Name: ElemPilot - Timed Content Visibility
 * Description: Schedule timed content visibility across WordPress with popups, shortcode banners, floating notices, recurring weekdays and page rules.
 * Version: 1.1.32
 * Requires at least: 6.2
 * Tested up to: 7.0
 * Requires PHP: 7.4
 * Author: ZephCode
 * Text Domain: elempilot
 * License: GPLv2 or later
 * License URI: http://www.gnu.org/licenses/gpl-2.0.html
 *
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
if ( function_exists( 'elempilot_fs' ) ) {
    elempilot_fs()->set_basename( false, __FILE__ );
    return;
}
if ( !function_exists( 'elempilot_fs' ) ) {
    // Create a helper function for easy SDK access.
    function elempilot_fs() {
        global $elempilot_fs;
        if ( !isset( $elempilot_fs ) ) {
            // Include Freemius SDK.
            require_once dirname( __FILE__ ) . '/vendor/freemius/start.php';
            $elempilot_fs = fs_dynamic_init( [
                'id'               => '30685',
                'slug'             => 'elempilot',
                'type'             => 'plugin',
                'public_key'       => 'pk_27abb8be0c91655b9f74c5f73d744',
                'is_premium'       => false,
                'premium_suffix'   => 'PRO',
                'has_addons'       => false,
                'has_paid_plans'   => true,
                'is_org_compliant' => true,
                'menu'             => [
                    'slug' => 'elempilot-dashboard',
                ],
                'is_live'          => true,
            ] );
        }
        return $elempilot_fs;
    }

    // Init Freemius.
    elempilot_fs();
    // Signal that SDK was initiated.
    do_action( 'elempilot_fs_loaded' );
}
class Elempilot_Plugin {
    const VERSION = '1.1.32';

    const WEBSITE_URL = 'https://elempilot.com/';

    const DOCS_URL = 'https://elempilot.com/docs/';

    const POST_TYPE = 'elempilot_item';

    private $footer_shortcode_items = [];

    private $smart_templates_module = null;

    public function __construct() {
        add_action( 'init', [$this, 'register_cpt'] );
        add_action( 'admin_menu', [$this, 'register_dashboard'] );
        add_action(
            'add_meta_boxes',
            [$this, 'setup_builder_ui'],
            999,
            2
        );
        add_action( 'save_post', [$this, 'save_meta_box_data'] );
        add_action( 'admin_enqueue_scripts', [$this, 'admin_scripts'] );
        add_filter(
            'wp_insert_post_data',
            [$this, 'force_publish_status'],
            10,
            2
        );
        add_action( 'wp_enqueue_scripts', [$this, 'enqueue_assets'] );
        add_action( 'wp_footer', [$this, 'render_auto_items'] );
        add_action( 'wp_ajax_elempilot_visible_items', [$this, 'ajax_render_visible_items'] );
        add_action( 'wp_ajax_nopriv_elempilot_visible_items', [$this, 'ajax_render_visible_items'] );
        add_action( 'init', [$this, 'register_shortcodes'] );
    }

    public function label( $es, $en ) {
        $language = get_option( 'elempilot_visibility_language', 'auto' );
        if ( $language === 'es' ) {
            return $es;
        }
        if ( $language === 'en' ) {
            return $en;
        }
        $locale = ( function_exists( 'determine_locale' ) ? determine_locale() : get_locale() );
        return ( strpos( $locale, 'es' ) === 0 ? $es : $en );
    }

    public function register_cpt() {
        $labels = [
            'name'          => $this->label( 'ElemPilot Items', 'ElemPilot Items' ),
            'singular_name' => $this->label( 'ElemPilot Item', 'ElemPilot Item' ),
            'menu_name'     => 'ElemPilot',
            'add_new_item'  => $this->label( 'Nuevo item temporal', 'New timed item' ),
            'edit_item'     => $this->label( 'Editar item temporal', 'Edit timed item' ),
        ];
        register_post_type( self::POST_TYPE, [
            'label'              => 'ElemPilot Item',
            'labels'             => $labels,
            'supports'           => ['title'],
            'public'             => false,
            'show_ui'            => true,
            'show_in_menu'       => false,
            'publicly_queryable' => false,
            'capability_type'    => 'post',
        ] );
    }

    public function register_dashboard() {
        add_menu_page(
            'ElemPilot',
            'ElemPilot',
            'manage_options',
            'elempilot-dashboard',
            [$this, 'render_dashboard'],
            'dashicons-clock',
            80
        );
    }

    public function render_dashboard() {
        $settings_saved = false;
        if ( isset( $_POST['elempilot_settings_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['elempilot_settings_nonce'] ) ), 'elempilot_save_settings' ) && current_user_can( 'manage_options' ) ) {
            if ( isset( $_POST['elempilot_plugin_language'] ) ) {
                $language = $this->sanitize_choice( sanitize_text_field( wp_unslash( $_POST['elempilot_plugin_language'] ) ), ['auto', 'es', 'en'], 'auto' );
                update_option( 'elempilot_visibility_language', $language );
            }
            $settings_saved = true;
        }
        $demo_catalog = $this->demo_catalog();
        $active_tab = ( isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'items' );
        $dashboard_tabs = ['items', 'demos', 'settings'];
        if ( !in_array( $active_tab, $dashboard_tabs, true ) ) {
            $active_tab = 'items';
        }
        require_once plugin_dir_path( __FILE__ ) . 'includes/dashboard-template.php';
    }

    public function admin_scripts( $hook ) {
        $screen = get_current_screen();
        if ( $screen && $screen->post_type === self::POST_TYPE || strpos( (string) $hook, 'elempilot-dashboard' ) !== false ) {
            wp_enqueue_media();
            wp_enqueue_script(
                'elempilot-admin-js',
                plugin_dir_url( __FILE__ ) . 'assets/admin.js',
                ['jquery'],
                self::VERSION,
                true
            );
            wp_enqueue_style(
                'elempilot-admin-css',
                plugin_dir_url( __FILE__ ) . 'assets/admin.css',
                [],
                self::VERSION
            );
            wp_enqueue_style(
                'elempilot-css',
                plugin_dir_url( __FILE__ ) . 'assets/style.css',
                [],
                self::VERSION
            );
            $admin_data = [
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'labels'  => [
                    'allDays'                => $this->label( 'Todos los dias', 'Every day' ),
                    'weekdays'               => $this->label( 'Lunes a viernes', 'Monday to Friday' ),
                    'weekends'               => $this->label( 'Fines de semana', 'Weekends' ),
                    'contentPlaceholder'     => $this->label( 'Contenido...', 'Content...' ),
                    'endsIn'                 => $this->label( 'Termina en', 'Ends in' ),
                    'days'                   => $this->label( 'dias', 'days' ),
                    'hours'                  => $this->label( 'horas', 'hours' ),
                    'minutes'                => $this->label( 'min', 'min' ),
                    'seconds'                => $this->label( 'seg', 'sec' ),
                    'yourCoupon'             => $this->label( 'Tu cupon', 'Your coupon' ),
                    'copy'                   => $this->label( 'Copiar', 'Copy' ),
                    'image'                  => $this->label( 'Imagen', 'Image' ),
                    'selectImage'            => $this->label( 'Seleccionar imagen', 'Select image' ),
                    'useImage'               => $this->label( 'Usar imagen', 'Use image' ),
                    'selectImages'           => $this->label( 'Seleccionar imagenes', 'Select images' ),
                    'addToSlider'            => $this->label( 'Anadir al slider', 'Add to slider' ),
                    'countdownHelpTitle'     => $this->label( 'Countdown', 'Countdown' ),
                    'countdownHelpText'      => $this->label( 'Este formato solo muestra el contador. Configura el estilo en Formato y el objetivo en Horario. Si quieres imagen, slider o HTML con contador, usa Popup y activa "Agregar countdown dentro del popup".', 'This format only shows the counter. Set the style in Format and the target in Schedule. If you want image, slider or HTML with a counter, use Popup and enable "Add countdown".' ),
                    'ctaHelpTitle'           => $this->label( 'CTA flotante global', 'Global floating CTA' ),
                    'ctaHelpText'            => $this->label( 'Este formato usa solo el boton circular configurado en la pestana Formato. El contenido no aplica.', 'This format only uses the circular button configured in Format. Content does not apply.' ),
                    'compactBannerTitle'     => $this->label( 'Banner compacto', 'Compact banner' ),
                    'compactBannerText'      => $this->label( 'Franja 100% ancho: 90px escritorio y 50px movil. Imagen recomendada sin countdown: 1600 x 180 px; con countdown: 1120 x 180 px para la zona visual.', 'Full-width strip: 90px desktop and 50px mobile. Recommended image without countdown: 1600 x 180 px; with countdown: 1120 x 180 px for the visual area.' ),
                    'manualBannerTitle'      => $this->label( 'Banner manual', 'Manual banner' ),
                    'manualBannerText'       => $this->label( 'Se inserta solo donde pegues su shortcode. La altura la define tu imagen o HTML.', 'Appears only where you paste its shortcode. Height is defined by your image or HTML.' ),
                    'smartTemplateTitle'     => $this->label( 'Plantilla visual', 'Visual template' ),
                    'smartTemplateText'      => $this->label( 'El formato tiene tamano y posicion fijos. Edita textos, imagen, colores y boton aqui; el horario sigue en su pestana.', 'The format has fixed size and position. Edit text, image, colors and button here; schedule stays in its tab.' ),
                    'madeForYou'             => $this->label( 'Hecho para ti', 'Made for you' ),
                    'wait'                   => $this->label( 'Espera', 'Wait' ),
                    'limitedTime'            => $this->label( 'Tiempo limitado', 'Limited time' ),
                    'flashOffer'             => $this->label( 'Oferta flash', 'Flash offer' ),
                    'saveToday'              => $this->label( 'Ahorra hoy', 'Save today' ),
                    'specialPrice'           => $this->label( 'Precio especial', 'Special price' ),
                    'bestSeller'             => $this->label( 'Top ventas', 'Best seller' ),
                    'specialCoupon'          => $this->label( 'Cupon especial', 'Special coupon' ),
                    'attention'              => $this->label( 'Atencion', 'Attention' ),
                    'attentionBang'          => $this->label( 'Atencion!', 'Attention!' ),
                    'lastChance'             => $this->label( 'Ultima oportunidad!', 'Last chance!' ),
                    'flashSale'              => $this->label( 'Flash Sale', 'Flash Sale' ),
                    'noticeImageHelp'        => $this->label( 'Notice recorta la imagen para mantenerlo compacto. Recomendado: 900 x 360 px. Normal muestra 140px y Grande 180px en escritorio.', 'Notice crops images to stay compact. Recommended: 900 x 360 px. Normal shows 140px and Large 180px on desktop.' ),
                    'bannerImageHelp'        => $this->label( 'Banner manual mantiene la imagen completa. Recomendado: 1200-1600 px de ancho y altura proporcional segun tu diseno.', 'Manual banner keeps the full image. Recommended: 1200-1600 px wide and proportional height for your design.' ),
                    'compactBannerImageHelp' => $this->label( 'Banner compacto recorta a 90px en escritorio y 50px en movil. Recomendado sin countdown: 1600 x 180 px. Con countdown: 1120 x 180 px para la zona visual.', 'Compact banner crops to 90px desktop and 50px mobile. Recommended without countdown: 1600 x 180 px. With countdown: 1120 x 180 px for the visual area.' ),
                    'save'                   => $this->label( 'Guardar', 'Save' ),
                    'published'              => $this->label( 'Publicado', 'Published' ),
                    'saveChanges'            => $this->label( 'Guardar cambios', 'Save changes' ),
                    'untitledItem'           => $this->label( 'Item ElemPilot sin titulo', 'Untitled ElemPilot item' ),
                    'requiredUrl'            => $this->label( 'Agrega una URL para este boton.', 'Add a URL for this button.' ),
                    'dateOrderError'         => $this->label( 'La fecha final debe ser posterior a la fecha inicial.', 'End date must be after start date.' ),
                    'timeOrderError'         => $this->label( 'La hora final debe ser posterior a la hora inicial en el mismo dia.', 'End time must be after start time for the same day.' ),
                ],
            ];
            wp_localize_script( 'elempilot-admin-js', 'elempilotAdmin', $admin_data );
        }
    }

    public function enqueue_assets() {
        wp_enqueue_style(
            'elempilot-css',
            plugin_dir_url( __FILE__ ) . 'assets/style.css',
            [],
            self::VERSION
        );
        $script_dependencies = [];
        wp_enqueue_script(
            'elempilot-js',
            plugin_dir_url( __FILE__ ) . 'assets/script.js',
            $script_dependencies,
            self::VERSION,
            true
        );
        wp_localize_script( 'elempilot-js', 'elempilotFrontend', [
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
        ] );
    }

    public function register_shortcodes() {
        add_shortcode( 'elempilot', [$this, 'render_shortcode'] );
    }

    public function setup_builder_ui( $post_type, $post ) {
        if ( $post_type !== self::POST_TYPE ) {
            return;
        }
        remove_meta_box( 'submitdiv', self::POST_TYPE, 'side' );
        remove_meta_box( 'slugdiv', self::POST_TYPE, 'normal' );
        add_meta_box(
            'elempilot_builder_ui',
            'ElemPilot Builder',
            [$this, 'render_builder_interface'],
            self::POST_TYPE,
            'normal',
            'high'
        );
    }

    public function render_builder_interface( $post ) {
        wp_nonce_field( 'elempilot_save_meta_box_data', 'elempilot_meta_box_nonce' );
        $placement_value = ( get_post_meta( $post->ID, '_elempilot_placement', true ) ?: 'popup' );
        if ( $placement_value === 'global_banner' ) {
            $placement_value = 'banner';
        }
        $values = [
            'title'                   => $post->post_title,
            'placement'               => $placement_value,
            'type'                    => ( get_post_meta( $post->ID, '_elempilot_type', true ) ?: 'standard' ),
            'image_url'               => get_post_meta( $post->ID, '_elempilot_image_url', true ),
            'gallery_images'          => ( get_post_meta( $post->ID, '_elempilot_gallery_images', true ) ?: [] ),
            'html_content'            => get_post_meta( $post->ID, '_elempilot_html_content', true ),
            'std_content'             => get_post_meta( $post->ID, '_elempilot_std_content', true ),
            'hide_title'              => get_post_meta( $post->ID, '_elempilot_hide_title', true ),
            'bgcolor'                 => ( get_post_meta( $post->ID, '_elempilot_bgcolor', true ) ?: '#ffffff' ),
            'textcolor'               => ( get_post_meta( $post->ID, '_elempilot_textcolor', true ) ?: '#333333' ),
            'radius'                  => ( ($radius = get_post_meta( $post->ID, '_elempilot_radius', true )) !== '' ? $radius : '12' ),
            'padding'                 => ( ($padding = get_post_meta( $post->ID, '_elempilot_padding', true )) !== '' ? $padding : '24' ),
            'width'                   => ( get_post_meta( $post->ID, '_elempilot_width', true ) ?: 'medium' ),
            'custom_width'            => get_post_meta( $post->ID, '_elempilot_custom_width', true ),
            'delay'                   => ( get_post_meta( $post->ID, '_elempilot_delay', true ) ?: '2' ),
            'rule'                    => ( get_post_meta( $post->ID, '_elempilot_display_rule', true ) ?: 'entire_site' ),
            'use_shortcode'           => ( get_post_meta( $post->ID, '_elempilot_use_shortcode', true ) === '1' ? '1' : '0' ),
            'position'                => ( get_post_meta( $post->ID, '_elempilot_position', true ) ?: 'top' ),
            'notice_size'             => ( get_post_meta( $post->ID, '_elempilot_notice_size', true ) ?: 'normal' ),
            'button_label'            => ( get_post_meta( $post->ID, '_elempilot_button_label', true ) ?: $this->label( 'Ver ahora', 'View now' ) ),
            'button_url'              => get_post_meta( $post->ID, '_elempilot_button_url', true ),
            'button_style'            => ( get_post_meta( $post->ID, '_elempilot_button_style', true ) ?: 'whatsapp' ),
            'whatsapp_number'         => get_post_meta( $post->ID, '_elempilot_whatsapp_number', true ),
            'whatsapp_message'        => get_post_meta( $post->ID, '_elempilot_whatsapp_message', true ),
            'telegram_user'           => get_post_meta( $post->ID, '_elempilot_telegram_user', true ),
            'telegram_message'        => get_post_meta( $post->ID, '_elempilot_telegram_message', true ),
            'coupon_code'             => get_post_meta( $post->ID, '_elempilot_coupon_code', true ),
            'smart_template'          => ( get_post_meta( $post->ID, '_elempilot_smart_template', true ) ?: 'bar_content' ),
            'smart_data'              => [],
            'smart_templates'         => [],
            'countdown_label'         => $this->countdown_label_for_item( $post->ID ),
            'countdown_style'         => ( get_post_meta( $post->ID, '_elempilot_countdown_style', true ) ?: 'dark' ),
            'popup_countdown_enabled' => ( get_post_meta( $post->ID, '_elempilot_item_countdown_enabled', true ) === '1' ? '1' : '0' ),
            'banner_compact'          => ( get_post_meta( $post->ID, '_elempilot_banner_compact', true ) === '1' ? '1' : '0' ),
            'enabled'                 => ( get_post_meta( $post->ID, '_elempilot_enabled', true ) !== '0' ? '1' : '0' ),
            'schedule_enabled'        => '0',
            'start_date'              => '',
            'end_date'                => '',
            'start_time'              => '',
            'end_time'                => '',
            'weekdays'                => $this->normalize_weekdays( get_post_meta( $post->ID, '_elempilot_weekdays', true ) ),
            'device'                  => 'all',
            'audience'                => 'all',
            'status'                  => $this->get_visibility_status( $post->ID ),
            'loaded_demo_key'         => '',
            'loaded_demo_label'       => '',
        ];
        $demo_key = '';
        if ( isset( $_GET['elempilot_demo'] ) ) {
            $demo_key = sanitize_key( wp_unslash( $_GET['elempilot_demo'] ) );
        } elseif ( isset( $_GET['elempilot_template'] ) ) {
            $demo_key = sanitize_key( wp_unslash( $_GET['elempilot_template'] ) );
        }
        if ( $post->post_status === 'auto-draft' && $demo_key !== '' ) {
            $values = array_merge( $values, $this->demo_template_values( $demo_key ) );
            $values['loaded_demo_key'] = $demo_key;
        }
        $values['demo_catalog'] = $this->demo_catalog();
        if ( $values['loaded_demo_key'] && isset( $values['demo_catalog'][$values['loaded_demo_key']] ) ) {
            $values['loaded_demo_label'] = $values['demo_catalog'][$values['loaded_demo_key']]['label'];
        }
        if ( $values['placement'] === 'banner' ) {
            $values['use_shortcode'] = '1';
        }
        require_once plugin_dir_path( __FILE__ ) . 'includes/builder-template.php';
    }

    public function force_publish_status( $data, $postarr ) {
        $force_publish = ( isset( $_POST['elempilot_force_publish'] ) ? sanitize_text_field( wp_unslash( $_POST['elempilot_force_publish'] ) ) : '' );
        if ( $data['post_type'] === self::POST_TYPE && $force_publish === '1' ) {
            $data['post_status'] = 'publish';
        }
        return $data;
    }

    private function sanitize_html_content( $html ) {
        if ( current_user_can( 'unfiltered_html' ) ) {
            return $html;
        }
        return wp_kses_post( $html );
    }

    private function sanitize_public_html( $html ) {
        $allowed = wp_kses_allowed_html( 'post' );
        $global_attrs = [
            'id'                         => true,
            'class'                      => true,
            'style'                      => true,
            'title'                      => true,
            'role'                       => true,
            'aria-label'                 => true,
            'aria-hidden'                => true,
            'aria-expanded'              => true,
            'data-id'                    => true,
            'data-device'                => true,
            'data-delay'                 => true,
            'data-mp-dismiss'            => true,
            'data-mp-smart-topbar'       => true,
            'data-mp-countdown-deadline' => true,
            'data-mp-show-days'          => true,
            'data-mp-slider-mode'        => true,
            'data-mp-slider-interval'    => true,
            'data-mp-coupon-toggle'      => true,
            'data-mp-copy'               => true,
            'data-ep-smart-template'     => true,
            'data-ep-smart-surface'      => true,
            'data-ep-smart-copy'         => true,
            'data-ep-smart-close'        => true,
            'data-ep-smart-countdown'    => true,
            'data-ep-smart-days'         => true,
            'data-ep-smart-ready'        => true,
            'data-hours'                 => true,
            'data-minutes'               => true,
            'data-seconds'               => true,
            'data-days'                  => true,
        ];
        foreach ( [
            'div',
            'span',
            'button',
            'a',
            'img',
            'code',
            'strong',
            'em',
            'small',
            'p',
            'ul',
            'ol',
            'li',
            'h1',
            'h2',
            'h3',
            'h4',
            'h5',
            'h6',
            'section',
            'article'
        ] as $tag ) {
            $allowed[$tag] = ( isset( $allowed[$tag] ) ? array_merge( $allowed[$tag], $global_attrs ) : $global_attrs );
        }
        $allowed['button'] = array_merge( ( isset( $allowed['button'] ) ? $allowed['button'] : [] ), $global_attrs, [
            'type'     => true,
            'disabled' => true,
        ] );
        $allowed['a'] = array_merge( ( isset( $allowed['a'] ) ? $allowed['a'] : [] ), $global_attrs, [
            'href'   => true,
            'target' => true,
            'rel'    => true,
        ] );
        $allowed['img'] = array_merge( ( isset( $allowed['img'] ) ? $allowed['img'] : [] ), $global_attrs, [
            'src'      => true,
            'alt'      => true,
            'width'    => true,
            'height'   => true,
            'loading'  => true,
            'decoding' => true,
        ] );
        $allowed['iframe'] = array_merge( $global_attrs, [
            'src'             => true,
            'srcdoc'          => true,
            'scrolling'       => true,
            'width'           => true,
            'height'          => true,
            'frameborder'     => true,
            'allow'           => true,
            'allowfullscreen' => true,
        ] );
        $allowed['svg'] = array_merge( $global_attrs, [
            'viewbox'         => true,
            'viewBox'         => true,
            'fill'            => true,
            'stroke'          => true,
            'stroke-width'    => true,
            'stroke-linecap'  => true,
            'stroke-linejoin' => true,
            'xmlns'           => true,
            'aria-hidden'     => true,
            'focusable'       => true,
        ] );
        foreach ( [
            'path',
            'circle',
            'rect',
            'polygon',
            'polyline',
            'line',
            'g'
        ] as $tag ) {
            $allowed[$tag] = [
                'd'               => true,
                'cx'              => true,
                'cy'              => true,
                'r'               => true,
                'x'               => true,
                'y'               => true,
                'x1'              => true,
                'y1'              => true,
                'x2'              => true,
                'y2'              => true,
                'width'           => true,
                'height'          => true,
                'rx'              => true,
                'points'          => true,
                'class'           => true,
                'style'           => true,
                'fill'            => true,
                'stroke'          => true,
                'stroke-width'    => true,
                'stroke-linecap'  => true,
                'stroke-linejoin' => true,
            ];
        }
        return wp_kses( $html, $allowed );
    }

    private function rendered_public_item_html( $id, $context ) {
        $html = $this->render_item( $id, $context );
        return $this->sanitize_public_html( $html );
    }

    public function save_meta_box_data( $post_id ) {
        if ( !isset( $_POST['elempilot_meta_box_nonce'] ) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['elempilot_meta_box_nonce'] ) ), 'elempilot_save_meta_box_data' ) ) {
            return;
        }
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }
        if ( wp_is_post_revision( $post_id ) || !current_user_can( 'edit_post', $post_id ) ) {
            return;
        }
        if ( isset( $_POST['post_title_custom'] ) ) {
            $custom_title = sanitize_text_field( wp_unslash( $_POST['post_title_custom'] ) );
            if ( $custom_title === '' ) {
                $custom_title = $this->label( 'Item ElemPilot sin titulo', 'Untitled ElemPilot item' );
            }
            remove_action( 'save_post', [$this, 'save_meta_box_data'] );
            wp_update_post( [
                'ID'         => $post_id,
                'post_title' => $custom_title,
            ] );
            add_action( 'save_post', [$this, 'save_meta_box_data'] );
        }
        if ( isset( $_POST['elempilot_html_content'] ) ) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by sanitize_html_content() via wp_kses().
            $html_content = wp_unslash( $_POST['elempilot_html_content'] );
            update_post_meta( $post_id, '_elempilot_html_content', $this->sanitize_html_content( $html_content ) );
        }
        $text_fields = [
            'elempilot_std_content'      => '_elempilot_std_content',
            'elempilot_type'             => '_elempilot_type',
            'elempilot_placement'        => '_elempilot_placement',
            'elempilot_radius'           => '_elempilot_radius',
            'elempilot_padding'          => '_elempilot_padding',
            'elempilot_width'            => '_elempilot_width',
            'elempilot_custom_width'     => '_elempilot_custom_width',
            'elempilot_delay'            => '_elempilot_delay',
            'elempilot_display_rule'     => '_elempilot_display_rule',
            'elempilot_position'         => '_elempilot_position',
            'elempilot_notice_size'      => '_elempilot_notice_size',
            'elempilot_button_label'     => '_elempilot_button_label',
            'elempilot_button_style'     => '_elempilot_button_style',
            'elempilot_whatsapp_number'  => '_elempilot_whatsapp_number',
            'elempilot_whatsapp_message' => '_elempilot_whatsapp_message',
            'elempilot_telegram_user'    => '_elempilot_telegram_user',
            'elempilot_telegram_message' => '_elempilot_telegram_message',
            'elempilot_coupon_code'      => '_elempilot_coupon_code',
            'elempilot_countdown_label'  => '_elempilot_countdown_label',
        ];
        foreach ( $text_fields as $field => $meta_key ) {
            if ( isset( $_POST[$field] ) ) {
                $value = sanitize_text_field( wp_unslash( $_POST[$field] ) );
                update_post_meta( $post_id, $meta_key, $value );
            }
        }
        $placement = ( isset( $_POST['elempilot_placement'] ) ? sanitize_key( wp_unslash( $_POST['elempilot_placement'] ) ) : get_post_meta( $post_id, '_elempilot_placement', true ) );
        if ( $placement === 'global_banner' ) {
            $placement = 'banner';
            update_post_meta( $post_id, '_elempilot_placement', 'banner' );
        }
        $smart_shortcode_only = false;
        $start_date = '';
        $end_date = '';
        $start_time = '';
        $end_time = '';
        $device = 'all';
        $audience = 'all';
        $schedule_enabled = false;
        if ( in_array( $placement, ['popup', 'banner'], true ) && isset( $_POST['elempilot_countdown_style_addon'] ) ) {
            update_post_meta( $post_id, '_elempilot_countdown_style', sanitize_key( wp_unslash( $_POST['elempilot_countdown_style_addon'] ) ) );
        } elseif ( isset( $_POST['elempilot_countdown_style'] ) ) {
            update_post_meta( $post_id, '_elempilot_countdown_style', sanitize_key( wp_unslash( $_POST['elempilot_countdown_style'] ) ) );
        }
        if ( isset( $_POST['elempilot_image_url'] ) ) {
            update_post_meta( $post_id, '_elempilot_image_url', esc_url_raw( wp_unslash( $_POST['elempilot_image_url'] ) ) );
        }
        if ( isset( $_POST['elempilot_button_url'] ) ) {
            update_post_meta( $post_id, '_elempilot_button_url', esc_url_raw( wp_unslash( $_POST['elempilot_button_url'] ) ) );
        }
        if ( isset( $_POST['elempilot_bgcolor'] ) ) {
            update_post_meta( $post_id, '_elempilot_bgcolor', sanitize_hex_color( wp_unslash( $_POST['elempilot_bgcolor'] ) ) );
        }
        if ( isset( $_POST['elempilot_textcolor'] ) ) {
            update_post_meta( $post_id, '_elempilot_textcolor', sanitize_hex_color( wp_unslash( $_POST['elempilot_textcolor'] ) ) );
        }
        if ( isset( $_POST['elempilot_gallery_images'] ) && is_array( $_POST['elempilot_gallery_images'] ) ) {
            $gallery = array_map( 'esc_url_raw', wp_unslash( $_POST['elempilot_gallery_images'] ) );
            update_post_meta( $post_id, '_elempilot_gallery_images', $gallery );
        } else {
            update_post_meta( $post_id, '_elempilot_gallery_images', [] );
        }
        $weekdays = ( isset( $_POST['elempilot_weekdays'] ) && is_array( $_POST['elempilot_weekdays'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['elempilot_weekdays'] ) ) : [] );
        $weekdays = $this->normalize_weekdays( $weekdays );
        update_post_meta( $post_id, '_elempilot_weekdays', $weekdays );
        if ( $weekdays ) {
            $start_date = '';
            $end_date = '';
        }
        update_post_meta( $post_id, '_elempilot_start_date', $start_date );
        update_post_meta( $post_id, '_elempilot_end_date', $end_date );
        update_post_meta( $post_id, '_elempilot_start_time', $this->clean_time( $start_time ) );
        update_post_meta( $post_id, '_elempilot_end_time', $this->clean_time( $end_time ) );
        update_post_meta( $post_id, '_elempilot_device', $this->sanitize_choice( $device, ['all', 'mobile', 'desktop'], 'all' ) );
        update_post_meta( $post_id, '_elempilot_audience', $this->sanitize_choice( $audience, ['all', 'logged_in', 'logged_out'], 'all' ) );
        update_post_meta( $post_id, '_elempilot_hide_title', ( isset( $_POST['elempilot_hide_title'] ) ? '1' : '0' ) );
        update_post_meta( $post_id, '_elempilot_enabled', ( isset( $_POST['elempilot_enabled'] ) ? '1' : '0' ) );
        update_post_meta( $post_id, '_elempilot_schedule_enabled', ( $schedule_enabled ? '1' : '0' ) );
        $countdown_enabled = isset( $_POST['elempilot_item_countdown_enabled'] );
        update_post_meta( $post_id, '_elempilot_item_countdown_enabled', ( $countdown_enabled ? '1' : '0' ) );
        $banner_compact = $placement === 'banner' && isset( $_POST['elempilot_banner_compact'] );
        update_post_meta( $post_id, '_elempilot_banner_compact', ( $banner_compact ? '1' : '0' ) );
        if ( $banner_compact ) {
            update_post_meta( $post_id, '_elempilot_width', 'full' );
            update_post_meta( $post_id, '_elempilot_custom_width', '' );
        }
        $use_shortcode = isset( $_POST['elempilot_use_shortcode'] );
        if ( $placement === 'banner' || $smart_shortcode_only ) {
            $use_shortcode = true;
        }
        update_post_meta( $post_id, '_elempilot_use_shortcode', ( $use_shortcode ? '1' : '0' ) );
    }

    public function render_auto_items() {
        $context = [
            'front_page'     => is_front_page(),
            'is_single_post' => is_single() && get_post_type() === 'post',
            'is_page'        => is_page(),
        ];
        echo '<div id="mp-async-root" data-context="' . esc_attr( wp_json_encode( $context ) ) . '" data-exclude="' . esc_attr( wp_json_encode( $this->footer_shortcode_items ) ) . '"></div>';
    }

    public function ajax_render_visible_items() {
        nocache_headers();
        $context = [];
        if ( isset( $_POST['context'] ) ) {
            $context_json = sanitize_text_field( wp_unslash( $_POST['context'] ) );
            $decoded = json_decode( $context_json, true );
            $context = ( is_array( $decoded ) ? array_map( 'rest_sanitize_boolean', $decoded ) : [] );
        }
        $exclude_ids = [];
        if ( isset( $_POST['exclude'] ) ) {
            $exclude_json = sanitize_text_field( wp_unslash( $_POST['exclude'] ) );
            $decoded_exclude = json_decode( $exclude_json, true );
            if ( is_array( $decoded_exclude ) ) {
                $exclude_ids = array_map( 'absint', $decoded_exclude );
            }
        }
        $html = '';
        $items = $this->get_items();
        foreach ( $items as $post ) {
            if ( in_array( (int) $post->ID, $exclude_ids, true ) ) {
                continue;
            }
            $placement = ( get_post_meta( $post->ID, '_elempilot_placement', true ) ?: 'popup' );
            $allowed_placements = ['popup', 'banner', 'notice'];
            if ( !in_array( $placement, $allowed_placements, true ) ) {
                continue;
            }
            if ( $placement === 'banner' || get_post_meta( $post->ID, '_elempilot_use_shortcode', true ) === '1' ) {
                continue;
            }
            if ( !$this->is_item_visible_for_context( $post->ID, $context ) ) {
                continue;
            }
            $html .= $this->render_item( $post->ID, 'auto' );
        }
        wp_send_json_success( [
            'html'        => $html,
            'generatedAt' => current_datetime()->format( DateTimeInterface::ATOM ),
            'timezone'    => wp_timezone_string(),
        ] );
    }

    public function render_shortcode( $atts, $content = null ) {
        $atts = shortcode_atts( [
            'id'         => 0,
            'start_date' => '',
            'end_date'   => '',
            'start_time' => '',
            'end_time'   => '',
            'weekdays'   => '',
            'device'     => 'all',
            'audience'   => 'all',
        ], $atts, 'elempilot' );
        $id = absint( $atts['id'] );
        if ( $id ) {
            if ( !$this->is_item_visible( $id, false ) ) {
                return '';
            }
            $placement = ( get_post_meta( $id, '_elempilot_placement', true ) ?: 'popup' );
            return $this->rendered_public_item_html( $id, 'shortcode' );
        }
        return '';
    }

    public function is_item_visible( $id, $respect_location = true ) {
        $post = get_post( $id );
        if ( !$post || $post->post_type !== self::POST_TYPE || $post->post_status !== 'publish' ) {
            return false;
        }
        if ( get_post_meta( $id, '_elempilot_enabled', true ) === '0' ) {
            return false;
        }
        if ( (( get_post_meta( $id, '_elempilot_placement', true ) ?: 'popup' )) === 'banner' ) {
            $respect_location = false;
        }
        if ( $respect_location && !$this->passes_location_rule( $id ) ) {
            return false;
        }
        return $this->rules_are_visible( $this->rules_from_item( $id ) );
    }

    private function is_item_visible_for_context( $id, $context ) {
        $post = get_post( $id );
        if ( !$post || $post->post_type !== self::POST_TYPE || $post->post_status !== 'publish' ) {
            return false;
        }
        if ( get_post_meta( $id, '_elempilot_enabled', true ) === '0' ) {
            return false;
        }
        if ( !$this->passes_location_rule_for_context( $id, $context ) ) {
            return false;
        }
        return $this->rules_are_visible( $this->rules_from_item( $id ) );
    }

    public function get_visibility_status( $id ) {
        $post = get_post( $id );
        if ( !$post || $post->post_status !== 'publish' ) {
            return [
                'key'    => 'draft',
                'label'  => $this->label( 'Borrador', 'Draft' ),
                'detail' => $this->label( 'No esta publicado.', 'Not published.' ),
            ];
        }
        if ( get_post_meta( $id, '_elempilot_enabled', true ) === '0' ) {
            return [
                'key'    => 'paused',
                'label'  => $this->label( 'Pausado', 'Paused' ),
                'detail' => $this->label( 'La visibilidad esta desactivada.', 'Visibility is disabled.' ),
            ];
        }
        $rules = $this->rules_from_item( $id );
        $now = new DateTimeImmutable('now', wp_timezone());
        $is_recurring = $this->has_weekday_recurrence( $rules );
        $start = null;
        $end = null;
        $time_context = $this->label( 'Ahora WP', 'WP now' ) . ' ' . $this->current_wp_time_label();
        if ( empty( $rules['schedule_enabled'] ) && !$is_recurring ) {
            return [
                'key'    => 'active',
                'label'  => $this->label( 'Activo ahora', 'Active now' ),
                'detail' => $this->label( 'Programacion apagada.', 'Schedule is off.' ) . ' ' . $time_context,
            ];
        }
        if ( !$this->passes_schedule( $rules, $now ) ) {
            return [
                'key'    => 'scheduled',
                'label'  => $this->label( 'Programado', 'Scheduled' ),
                'detail' => $this->label( 'La regla existe, pero no aplica en este momento.', 'The rule exists, but does not apply right now.' ) . ' ' . $time_context,
            ];
        }
        return [
            'key'    => 'active',
            'label'  => $this->label( 'Activo ahora', 'Active now' ),
            'detail' => $this->label( 'Visible segun las reglas actuales.', 'Visible under the current rules.' ) . ' ' . $time_context,
        ];
    }

    public function placement_label( $placement ) {
        $labels = [
            'popup'           => $this->label( 'Popup', 'Popup' ),
            'banner'          => $this->label( 'Banner manual', 'Manual banner' ),
            'inline'          => $this->label( 'Manual shortcode', 'Manual shortcode' ),
            'floating_button' => $this->label( 'CTA flotante global', 'Global floating CTA' ),
            'notice'          => $this->label( 'Aviso flotante', 'Floating notice' ),
            'section'         => $this->label( 'Schedule section', 'Schedule section' ),
            'countdown'       => $this->label( 'Countdown block', 'Countdown block' ),
            'smart'           => $this->label( 'Plantilla visual', 'Visual template' ),
        ];
        return ( isset( $labels[$placement] ) ? $labels[$placement] : $placement );
    }

    public function dashboard_item_summary( $id ) {
        $placement = ( get_post_meta( $id, '_elempilot_placement', true ) ?: 'popup' );
        if ( $placement === 'global_banner' ) {
            $placement = 'banner';
        }
        $type = ( get_post_meta( $id, '_elempilot_type', true ) ?: 'standard' );
        $rules = $this->rules_from_item( $id );
        $status = $this->get_visibility_status( $id );
        $now = new DateTimeImmutable('now', wp_timezone());
        $is_recurring = $this->has_weekday_recurrence( $rules );
        $start = ( $is_recurring ? null : $this->make_datetime( $rules['start_date'], $rules['start_time'], false ) );
        $end = ( $is_recurring ? null : $this->make_datetime( $rules['end_date'], $rules['end_time'], true ) );
        $has_countdown = false;
        $summary_use_shortcode = $placement === 'banner';
        $countdown_deadline = null;
        if ( $has_countdown ) {
            $countdown_deadline = ( $placement === 'smart' ? $this->smart_countdown_deadline__premium_only( $id ) : $this->countdown_deadline_from_rules( $rules, $now ) );
        }
        $start_date = ( $is_recurring ? '' : $this->clean_date( ( isset( $rules['start_date'] ) ? $rules['start_date'] : '' ) ) );
        $end_date = ( $is_recurring ? '' : $this->clean_date( ( isset( $rules['end_date'] ) ? $rules['end_date'] : '' ) ) );
        $time_from = $this->clean_time( ( isset( $rules['start_time'] ) ? $rules['start_time'] : '' ) );
        $time_to = $this->clean_time( ( isset( $rules['end_time'] ) ? $rules['end_time'] : '' ) );
        $days = $this->normalize_weekdays( ( isset( $rules['weekdays'] ) ? $rules['weekdays'] : [] ) );
        $day_options = $this->weekday_options();
        $day_labels = [];
        foreach ( $days as $day ) {
            if ( isset( $day_options[$day] ) ) {
                $day_labels[] = substr( $day_options[$day], 0, 3 );
            }
        }
        $schedule_note = ( $time_from || $time_to ? $this->label( 'Aplica cada dia dentro del rango.', 'Applies each day inside the range.' ) : $this->label( 'Aplica todo el dia dentro del rango.', 'Applies all day inside the range.' ) );
        if ( $day_labels ) {
            $schedule_note = ( $time_from || $time_to ? $this->label( 'Solo ', 'Only ' ) . implode( ', ', $day_labels ) : $this->label( 'Todo el dia: ', 'All day: ' ) . implode( ', ', $day_labels ) );
        }
        return [
            'placement'           => $placement,
            'placement_label'     => $this->placement_label( $placement ),
            'type'                => $type,
            'status'              => $status,
            'status_tone'         => $this->dashboard_status_tone( $status['key'] ),
            'schedule_enabled'    => !empty( $rules['schedule_enabled'] ),
            'use_shortcode'       => $summary_use_shortcode,
            'start_label'         => ( $start ? $this->format_dashboard_datetime( $start ) : $this->label( 'Ahora', 'Now' ) ),
            'end_label'           => ( $end ? $this->format_dashboard_datetime( $end ) : $this->label( 'Sin fecha fin', 'No end date' ) ),
            'date_range_label'    => $this->dashboard_date_range_label( $start_date, $end_date, $is_recurring ),
            'time_window'         => ( $time_from || $time_to ? (( $time_from ?: '00:00' )) . ' - ' . (( $time_to ?: '23:59' )) : $this->label( 'Todo el dia', 'All day' ) ),
            'schedule_note'       => $schedule_note,
            'days_label'          => ( $day_labels ? implode( ', ', $day_labels ) : '' ),
            'countdown_enabled'   => $has_countdown,
            'countdown_label'     => ( $placement === 'countdown' ? $this->label( 'Countdown', 'Countdown' ) : $this->label( 'Incluye countdown', 'Includes countdown' ) ),
            'countdown_end_label' => ( $countdown_deadline ? $this->format_dashboard_datetime( $countdown_deadline ) : $this->label( 'Sin objetivo', 'No target' ) ),
            'countdown_distance'  => ( $countdown_deadline ? $this->human_time_distance( $countdown_deadline, $now ) : $this->label( 'Configura fecha fin o dias recurrentes.', 'Set an end date or recurring days.' ) ),
            'now_label'           => $this->current_wp_time_label(),
        ];
    }

    private function dashboard_status_tone( $status_key ) {
        if ( $status_key === 'active' ) {
            return 'good';
        }
        if ( in_array( $status_key, [
            'scheduled',
            'starts_tomorrow',
            'waiting_window',
            'conditional'
        ], true ) ) {
            return 'wait';
        }
        return 'bad';
    }

    private function format_dashboard_datetime( $datetime ) {
        return $datetime->format( 'Y-m-d H:i' );
    }

    private function dashboard_date_range_label( $start_date, $end_date, $is_recurring = false ) {
        if ( $is_recurring ) {
            return $this->label( 'Recurrente semanal', 'Weekly recurring' );
        }
        if ( $start_date && $end_date ) {
            return ( $start_date === $end_date ? $start_date : $start_date . ' - ' . $end_date );
        }
        if ( $start_date ) {
            return $this->label( 'Desde ', 'From ' ) . $start_date;
        }
        if ( $end_date ) {
            return $this->label( 'Hasta ', 'Until ' ) . $end_date;
        }
        return $this->label( 'Sin rango de fechas', 'No date range' );
    }

    private function human_time_distance( $target, $now ) {
        $diff = $target->getTimestamp() - $now->getTimestamp();
        $past = $diff < 0;
        $seconds = abs( $diff );
        $days = (int) floor( $seconds / DAY_IN_SECONDS );
        $hours = (int) floor( $seconds % DAY_IN_SECONDS / HOUR_IN_SECONDS );
        $minutes = (int) floor( $seconds % HOUR_IN_SECONDS / MINUTE_IN_SECONDS );
        if ( $days > 0 ) {
            $value = $days . 'd ' . $hours . 'h';
        } elseif ( $hours > 0 ) {
            $value = $hours . 'h ' . $minutes . 'm';
        } else {
            $value = max( 0, $minutes ) . 'm';
        }
        return ( $past ? $this->label( 'Termino hace ', 'Ended ' ) . $value : $this->label( 'Falta ', 'Ends in ' ) . $value );
    }

    private function demo_catalog() {
        $base_path = plugin_dir_path( __FILE__ ) . 'demos/';
        $catalog = [
            'newsletter_popup' => [
                'label'       => $this->label( 'Newsletter popup', 'Newsletter popup' ),
                'description' => $this->label( 'Mensaje de suscripcion visual, sin formulario ni accion falsa.', 'Visual subscription message, without fake form or action.' ),
                'file'        => $base_path . 'newsletter-popup.html',
                'placement'   => 'popup',
                'type'        => 'html',
                'title'       => $this->label( 'Newsletter popup', 'Newsletter popup' ),
                'bgcolor'     => '#ffffff',
                'textcolor'   => '#1d2327',
                'padding'     => '30',
                'radius'      => '14',
                'width'       => 'medium',
            ],
            'promo_popup'      => [
                'label'       => $this->label( 'Popup promo', 'Promo popup' ),
                'description' => $this->label( 'Oferta corta lista para programar por fecha u horario.', 'Short offer ready to schedule by date or time.' ),
                'file'        => $base_path . 'promo-popup.html',
                'placement'   => 'popup',
                'type'        => 'html',
                'title'       => $this->label( 'Popup promo HTML', 'HTML promo popup' ),
                'bgcolor'     => '#ffffff',
                'textcolor'   => '#1d2327',
                'padding'     => '30',
                'radius'      => '14',
                'width'       => 'medium',
            ],
            'coupon_popup'     => [
                'label'       => $this->label( 'Cupon visible', 'Visible coupon' ),
                'description' => $this->label( 'Cupon promocional mostrado como pieza visual, sin boton.', 'Promotional coupon shown as a visual block, without button.' ),
                'file'        => $base_path . 'coupon-popup.html',
                'placement'   => 'popup',
                'type'        => 'html',
                'title'       => $this->label( 'Popup cupon HTML', 'HTML coupon popup' ),
                'bgcolor'     => '#ffffff',
                'textcolor'   => '#1d2327',
                'padding'     => '30',
                'radius'      => '14',
                'width'       => 'medium',
            ],
            'shipping_popup'   => [
                'label'       => $this->label( 'Envio gratis', 'Free shipping' ),
                'description' => $this->label( 'Aviso limpio para envio gratis, lanzamiento o beneficio temporal.', 'Clean notice for free shipping, launch or temporary benefit.' ),
                'file'        => $base_path . 'shipping-popup.html',
                'placement'   => 'popup',
                'type'        => 'html',
                'title'       => $this->label( 'Popup envio gratis HTML', 'HTML free shipping popup' ),
                'bgcolor'     => '#ffffff',
                'textcolor'   => '#1d2327',
                'padding'     => '30',
                'radius'      => '14',
                'width'       => 'medium',
            ],
        ];
        $catalog['compact_course_banner'] = [
            'label'                   => $this->label( 'Banner compacto curso', 'Compact course banner' ),
            'description'             => $this->label( 'Franja 70/30 con imagen y countdown integrado.', '70/30 strip with image and integrated countdown.' ),
            'file'                    => $base_path . 'compact-course-banner.html',
            'placement'               => 'banner',
            'type'                    => 'html',
            'title'                   => $this->label( 'Banner compacto curso', 'Compact course banner' ),
            'bgcolor'                 => '#ffffff',
            'textcolor'               => '#111827',
            'padding'                 => '0',
            'radius'                  => '8',
            'width'                   => 'full',
            'banner_compact'          => '1',
            'popup_countdown_enabled' => '1',
            'countdown_style'         => 'compact_panel',
        ];
        $catalog['compact_slider_banner'] = [
            'label'                   => $this->label( 'Banner compacto beneficios', 'Compact benefits banner' ),
            'description'             => $this->label( 'Dos beneficios con transicion suave y countdown.', 'Two benefits with a smooth transition and countdown.' ),
            'file'                    => $base_path . 'compact-slider-banner.html',
            'placement'               => 'banner',
            'type'                    => 'html',
            'title'                   => $this->label( 'Banner compacto beneficios', 'Compact benefits banner' ),
            'bgcolor'                 => '#ffffff',
            'textcolor'               => '#111827',
            'padding'                 => '0',
            'radius'                  => '8',
            'width'                   => 'full',
            'banner_compact'          => '1',
            'popup_countdown_enabled' => '1',
            'countdown_style'         => 'compact_panel',
        ];
        return $catalog;
    }

    public function demo_preview_srcdoc( $template ) {
        $values = $this->demo_template_values( $template );
        $content = ( isset( $values['html_content'] ) ? $values['html_content'] : '' );
        return '<!doctype html><html><head><meta charset="utf-8"><base target="_blank"></head><body><div class="mp-demo-preview-shell">' . $content . '</div></body></html>';
    }

    private function demo_content_for_language( $template, $content ) {
        if ( $this->label( 'es', 'en' ) !== 'en' ) {
            return $content;
        }
        $replacements = [
            'Unete a la lista VIP'                                                                  => 'Join the VIP list',
            'Recibe novedades, descuentos y lanzamientos antes que nadie durante esta campana.'     => 'Get updates, discounts and launches before everyone else during this campaign.',
            'Ideal para mostrar antes de abrir tu formulario real o enlazar desde el contenido.'    => 'Ideal to show before opening your real form or linking from the content.',
            'Ejemplo visual sin formulario. Puedes cambiar este texto o enlazar desde otro bloque.' => 'Visual example without a form. You can change this text or link from another block.',
            'Solo por hoy'                                                                          => 'Today only',
            '20% de descuento'                                                                      => '20% off',
            'Activa esta promocion solo durante una fecha u horario especifico.'                    => 'Show this promotion only during a specific date or time window.',
            'Codigo visible para copiar manualmente en tu tienda.'                                  => 'Visible code visitors can copy manually in your store.',
            'Cupon activo'                                                                          => 'Active coupon',
            'Compra inteligente'                                                                    => 'Smart shopping',
            'Usa este bloque para mostrar un cupon durante una ventana programada.'                 => 'Use this block to show a coupon during a scheduled window.',
            'Codigo'                                                                                => 'Code',
            'Sin boton ni formulario: solo HTML visual facil de adaptar.'                           => 'No button or form: just visual HTML that is easy to adapt.',
            'Beneficio temporal'                                                                    => 'Timed benefit',
            'Envio gratis esta semana'                                                              => 'Free shipping this week',
            'Perfecto para avisos de temporada, beneficios por horario o mensajes recurrentes.'     => 'Perfect for seasonal notices, timed benefits or recurring messages.',
            'Sin minimo'                                                                            => 'No minimum',
            'Solo online'                                                                           => 'Online only',
            'Hasta domingo'                                                                         => 'Until Sunday',
            'Laptop con notas de marketing'                                                         => 'Laptop with marketing notes',
            'Oferta especial'                                                                       => 'Special offer',
            'Masterclass SEO Completa'                                                              => 'Complete SEO Masterclass',
            'Aprende a posicionar tu web como un experto con este curso limitado.'                  => 'Learn to rank your website like an expert with this limited course.',
            'Beneficio 1'                                                                           => 'Benefit 1',
            'Soporte tecnico 24/7'                                                                  => '24/7 technical support',
            'Incluido gratis por la compra hoy.'                                                    => 'Included free with today\'s purchase.',
            'Beneficio 2'                                                                           => 'Benefit 2',
            'Actualizaciones de por vida'                                                           => 'Lifetime updates',
            'No pagues mensualidades nunca mas.'                                                    => 'Never pay monthly fees again.',
        ];
        return strtr( $content, $replacements );
    }

    private function read_demo_file( $path ) {
        if ( empty( $path ) || !file_exists( $path ) ) {
            return '';
        }
        global $wp_filesystem;
        if ( !function_exists( 'WP_Filesystem' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        if ( !WP_Filesystem() || !$wp_filesystem ) {
            return '';
        }
        $content = $wp_filesystem->get_contents( $path );
        return ( is_string( $content ) ? $content : '' );
    }

    private function demo_catalog_for_js() {
        $catalog = [];
        foreach ( $this->demo_catalog() as $key => $demo ) {
            $catalog[$key] = $this->demo_template_values( $key );
            $catalog[$key]['label'] = $demo['label'];
            $catalog[$key]['description'] = $demo['description'];
        }
        return $catalog;
    }

    private function demo_template_values( $template ) {
        $catalog = $this->demo_catalog();
        if ( isset( $catalog[$template] ) ) {
            $demo = $catalog[$template];
            $content = '';
            if ( !empty( $demo['file'] ) && file_exists( $demo['file'] ) ) {
                $content = $this->demo_content_for_language( $template, $this->read_demo_file( $demo['file'] ) );
            }
            $values = [
                'title'        => ( isset( $demo['title'] ) ? $demo['title'] : $demo['label'] ),
                'placement'    => ( isset( $demo['placement'] ) ? $demo['placement'] : 'popup' ),
                'type'         => ( isset( $demo['type'] ) ? $demo['type'] : 'html' ),
                'html_content' => $content,
                'std_content'  => '',
                'bgcolor'      => ( isset( $demo['bgcolor'] ) ? $demo['bgcolor'] : '#ffffff' ),
                'textcolor'    => ( isset( $demo['textcolor'] ) ? $demo['textcolor'] : '#1d2327' ),
                'padding'      => ( isset( $demo['padding'] ) ? $demo['padding'] : '24' ),
                'radius'       => ( isset( $demo['radius'] ) ? $demo['radius'] : '12' ),
                'width'        => ( isset( $demo['width'] ) ? $demo['width'] : 'medium' ),
            ];
            foreach ( [
                'position',
                'countdown_label',
                'button_label',
                'button_url',
                'banner_compact',
                'popup_countdown_enabled',
                'countdown_style'
            ] as $field ) {
                if ( isset( $demo[$field] ) ) {
                    $values[$field] = $demo[$field];
                }
            }
            return $values;
        }
        $today = current_datetime();
        $tomorrow = $today->modify( '+1 day' );
        $base = [
            'enabled'          => '1',
            'schedule_enabled' => '1',
            'start_date'       => $today->format( 'Y-m-d' ),
            'end_date'         => $tomorrow->format( 'Y-m-d' ),
            'start_time'       => '14:00',
            'end_time'         => '14:30',
            'weekdays'         => [],
            'rule'             => 'entire_site',
            'device'           => 'all',
            'audience'         => 'all',
        ];
        if ( $template === 'banner' ) {
            return array_merge( $base, [
                'title'        => $this->label( 'Demo Banner 24 horas', 'Demo 24-hour Banner' ),
                'placement'    => 'banner',
                'type'         => 'html',
                'html_content' => '<strong>Promo flash:</strong> envio gratis solo durante esta ventana.',
                'position'     => 'top',
                'bgcolor'      => '#101820',
                'textcolor'    => '#ffffff',
                'padding'      => '14',
                'radius'       => '8',
                'width'        => 'full',
            ] );
        }
        if ( $template === 'countdown' ) {
            return array_merge( $base, [
                'title'           => $this->label( 'Demo Countdown de oferta', 'Demo Offer Countdown' ),
                'placement'       => 'countdown',
                'type'            => 'standard',
                'std_content'     => '',
                'countdown_label' => $this->label( 'Oferta termina en', 'Offer ends in' ),
                'bgcolor'         => '#101820',
                'textcolor'       => '#ffffff',
            ] );
        }
        return array_merge( $base, [
            'title'       => $this->label( 'Demo Popup promocional', 'Demo Promotional Popup' ),
            'placement'   => 'popup',
            'type'        => 'standard',
            'std_content' => '<h2>Promo activa</h2><p>Este popup aparece solo dentro del horario configurado.</p><p><strong>Usa ?elempilot_debug=1 para probarlo varias veces.</strong></p>',
            'delay'       => '1',
            'bgcolor'     => '#ffffff',
            'textcolor'   => '#1d2327',
            'padding'     => '28',
            'radius'      => '12',
            'width'       => 'medium',
        ] );
    }

    public function weekday_options() {
        return [
            '1' => $this->label( 'Lunes', 'Monday' ),
            '2' => $this->label( 'Martes', 'Tuesday' ),
            '3' => $this->label( 'Miercoles', 'Wednesday' ),
            '4' => $this->label( 'Jueves', 'Thursday' ),
            '5' => $this->label( 'Viernes', 'Friday' ),
            '6' => $this->label( 'Sabado', 'Saturday' ),
            '7' => $this->label( 'Domingo', 'Sunday' ),
        ];
    }

    private function get_items() {
        $query = new WP_Query([
            'post_type'      => self::POST_TYPE,
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'orderby'        => 'menu_order date',
            'order'          => 'ASC',
        ]);
        return $query->posts;
    }

    private function render_item( $id, $context ) {
        $placement = ( get_post_meta( $id, '_elempilot_placement', true ) ?: 'popup' );
        if ( $placement === 'global_banner' ) {
            $placement = 'banner';
        }
        $device = $this->sanitize_choice( ( get_post_meta( $id, '_elempilot_device', true ) ?: 'all' ), ['all', 'mobile', 'desktop'], 'all' );
        if ( $placement === 'popup' ) {
            return $this->render_popup( $id, $device );
        }
        return $this->render_item_special( $id, $device, $placement );
    }

    private function render_item_special( $id, $device, $placement ) {
        if ( !in_array( $placement, ['banner', 'notice'], true ) ) {
            return '';
        }
        $type = ( get_post_meta( $id, '_elempilot_type', true ) ?: 'standard' );
        $content = $this->get_content_html( $id, $placement );
        if ( $content === '' ) {
            return '';
        }
        $has_countdown = false;
        $allowed_positions = ( $placement === 'notice' ? ['top', 'bottom'] : [
            'top',
            'bottom',
            'left',
            'right'
        ] );
        $position = $this->sanitize_choice( ( get_post_meta( $id, '_elempilot_position', true ) ?: 'top' ), $allowed_positions, 'top' );
        $media_only = in_array( $type, ['image', 'slider'], true );
        $style = $this->style_for_item( $id, $media_only, $placement );
        $classes = [
            'mp-shell',
            'mp-device-' . $device,
            'mp-placement-' . $placement,
            'mp-type-' . sanitize_html_class( $type )
        ];
        if ( $placement === 'banner' ) {
            $classes[] = 'mp-banner';
            $classes[] = 'mp-banner-inline';
            if ( $has_countdown ) {
                $classes[] = 'mp-banner-has-countdown';
            }
        } elseif ( $placement === 'notice' ) {
            $classes[] = 'mp-notice';
            $classes[] = 'mp-notice-' . $position;
            $notice_size = $this->sanitize_choice( ( get_post_meta( $id, '_elempilot_notice_size', true ) ?: 'normal' ), ['compact', 'normal', 'large'], 'normal' );
            $notice_size = 'normal';
            $classes[] = 'mp-notice-size-' . $notice_size;
        } else {
            $classes[] = 'mp-inline-shell';
        }
        $close = ( $placement === 'notice' ? '<button class="mp-inline-close" type="button" aria-label="' . esc_attr( $this->label( 'Cerrar', 'Close' ) ) . '">' . $this->close_icon() . '</button>' : '' );
        return sprintf(
            '<div id="mp-item-%1$d" class="%2$s" style="%3$s" data-mp-dismiss="%4$s" data-id="%1$d" data-device="%5$s"><div class="mp-shell-content">%6$s</div>%7$s</div>',
            absint( $id ),
            esc_attr( implode( ' ', $classes ) ),
            esc_attr( $style ),
            ( $placement === 'notice' ? '1' : '0' ),
            esc_attr( $device ),
            $content,
            $close
        );
    }

    private function render_popup( $id, $device ) {
        $type = ( get_post_meta( $id, '_elempilot_type', true ) ?: 'standard' );
        $delay = intval( ( get_post_meta( $id, '_elempilot_delay', true ) ?: '2' ) ) * 1000;
        $width = ( get_post_meta( $id, '_elempilot_width', true ) ?: 'medium' );
        $placement = ( get_post_meta( $id, '_elempilot_placement', true ) ?: 'popup' );
        if ( $placement === 'banner' && get_post_meta( $id, '_elempilot_banner_compact', true ) === '1' ) {
            $width = 'full';
        }
        $content = $this->get_content_html( $id, 'popup' );
        $has_popup_countdown = false;
        if ( $content === '' ) {
            return '';
        }
        $classes = 'mp-popup-container mp-type-' . sanitize_html_class( $type );
        if ( $has_popup_countdown ) {
            $classes .= ' mp-popup-has-countdown';
        }
        if ( $width !== 'custom' && $type !== 'image' && $type !== 'slider' ) {
            $classes .= ' mp-size-' . sanitize_html_class( $width );
        }
        return sprintf(
            '<div id="mp-popup-%1$d" class="mp-overlay mp-device-%7$s" style="display:none;" data-id="%1$d" data-delay="%2$d" data-device="%7$s"><div class="%3$s" style="%4$s"><button class="mp-close-btn" type="button" aria-label="%5$s">%6$s</button><div class="mp-content">%8$s</div></div></div>',
            absint( $id ),
            absint( $delay ),
            esc_attr( $classes ),
            esc_attr( $this->style_for_item( $id, in_array( $type, ['image', 'slider'], true ), 'popup' ) ),
            esc_attr( $this->label( 'Cerrar', 'Close' ) ),
            $this->close_icon(),
            esc_attr( $device ),
            $content
        );
    }

    private function countdown_label_for_item( $id ) {
        return $this->normalize_countdown_label( get_post_meta( $id, '_elempilot_countdown_label', true ) );
    }

    private function normalize_countdown_label( $label ) {
        $label = trim( (string) $label );
        $legacy_labels = [
            'ends in',
            'offer ends in',
            'termina en',
            'oferta termina en'
        ];
        if ( $label === '' || in_array( strtolower( $label ), $legacy_labels, true ) ) {
            return $this->label( 'Termina en', 'Ends in' );
        }
        return $label;
    }

    private function countdown_deadline_from_rules( $rules, $now = null ) {
        $now = ( $now ?: new DateTimeImmutable('now', wp_timezone()) );
        $weekdays = $this->normalize_weekdays( ( isset( $rules['weekdays'] ) ? $rules['weekdays'] : [] ) );
        if ( $weekdays ) {
            return $this->recurring_countdown_deadline( $weekdays, ( isset( $rules['end_time'] ) ? $rules['end_time'] : '' ), $now );
        }
        return $this->make_datetime( ( isset( $rules['end_date'] ) ? $rules['end_date'] : '' ), ( isset( $rules['end_time'] ) ? $rules['end_time'] : '' ), true );
    }

    private function recurring_countdown_deadline( $weekdays, $end_time, $now ) {
        $weekdays = array_values( array_unique( array_map( 'intval', $weekdays ) ) );
        sort( $weekdays );
        if ( !$weekdays ) {
            return null;
        }
        $end_time = ( $this->clean_time( $end_time ) ?: '23:59' );
        $selected = array_fill_keys( $weekdays, true );
        $today = (int) $now->format( 'N' );
        for ($offset = 0; $offset < 7; $offset++) {
            $candidate_weekday = ($today + $offset - 1) % 7 + 1;
            if ( empty( $selected[$candidate_weekday] ) ) {
                continue;
            }
            $candidate_date = $now->modify( '+' . $offset . ' days' );
            $candidate_deadline = $this->make_datetime( $candidate_date->format( 'Y-m-d' ), $end_time, true );
            if ( !$candidate_deadline || $offset === 0 && $now > $candidate_deadline ) {
                continue;
            }
            if ( count( $weekdays ) === 7 ) {
                return $candidate_deadline;
            }
            $run_length = 0;
            while ( $run_length < 6 ) {
                $next_weekday = ($candidate_weekday + $run_length) % 7 + 1;
                if ( empty( $selected[$next_weekday] ) ) {
                    break;
                }
                $run_length++;
            }
            if ( $run_length > 0 ) {
                $candidate_date = $candidate_date->modify( '+' . $run_length . ' days' );
                $candidate_deadline = $this->make_datetime( $candidate_date->format( 'Y-m-d' ), $end_time, true );
            }
            return $candidate_deadline;
        }
        return null;
    }

    private function countdown_markup(
        $deadline,
        $label,
        $extra_class = '',
        $show_days = 'auto',
        $countdown_style = 'dark'
    ) {
        $day_mode = ( $show_days === false ? '0' : (( $show_days === true ? '1' : 'auto' )) );
        $day_cell = ( $day_mode !== '0' ? '<span><strong data-days>0</strong><em>' . esc_html( $this->label( 'dias', 'days' ) ) . '</em></span>' : '' );
        $style_class = 'mp-countdown-style-' . sanitize_html_class( $countdown_style );
        return sprintf(
            '<div class="mp-countdown %1$s %9$s" data-mp-countdown-deadline="%2$s" data-mp-show-days="%8$s"><span class="mp-countdown-label">%3$s</span><span class="mp-countdown-grid">%4$s<span><strong data-hours>0</strong><em>%5$s</em></span><span><strong data-minutes>0</strong><em>%6$s</em></span><span><strong data-seconds>0</strong><em>%7$s</em></span></span></div>',
            esc_attr( $extra_class ),
            esc_attr( $deadline->format( DateTimeInterface::ATOM ) ),
            esc_html( $label ),
            $day_cell,
            esc_html( $this->label( 'horas', 'hours' ) ),
            esc_html( $this->label( 'min', 'min' ) ),
            esc_html( $this->label( 'seg', 'sec' ) ),
            esc_attr( $day_mode ),
            esc_attr( $style_class )
        );
    }

    private function get_content_html( $id, $placement = '' ) {
        $type = ( get_post_meta( $id, '_elempilot_type', true ) ?: 'standard' );
        if ( $type === 'image' ) {
            $img_url = get_post_meta( $id, '_elempilot_image_url', true );
            return ( $img_url ? '<img src="' . esc_url( $img_url ) . '" alt="" loading="eager" class="mp-popup-img">' : '' );
        }
        if ( $type === 'slider' ) {
            return '';
        }
        if ( $type === 'html' ) {
            $html_content = (string) get_post_meta( $id, '_elempilot_html_content', true );
            $html_content = $this->normalize_demo_html_classes( $html_content );
            return do_shortcode( $html_content );
        }
        $standard_content = (string) get_post_meta( $id, '_elempilot_std_content', true );
        return wp_kses_post( wpautop( do_shortcode( $standard_content ) ) );
    }

    private function normalize_demo_html_classes( $html ) {
        $demo_classes = [
            'ElemPilot: Newsletter Popup Demo' => 'ep-demo-newsletter',
            'ElemPilot: Promo Popup Demo'      => 'ep-demo-promo',
            'ElemPilot: Coupon Popup Demo'     => 'ep-demo-coupon',
            'ElemPilot: Shipping Popup Demo'   => 'ep-demo-shipping',
        ];
        foreach ( $demo_classes as $marker => $class_name ) {
            if ( strpos( $html, $marker ) === false ) {
                continue;
            }
            $processor = new WP_HTML_Tag_Processor($html);
            if ( $processor->next_tag( 'div' ) ) {
                $processor->add_class( 'ep-demo-card' );
                $processor->add_class( $class_name );
                return $processor->get_updated_html();
            }
        }
        return $html;
    }

    private function style_for_item( $id, $media_only, $placement = 'popup' ) {
        $type = ( get_post_meta( $id, '_elempilot_type', true ) ?: 'standard' );
        $bgcolor = ( get_post_meta( $id, '_elempilot_bgcolor', true ) ?: '#ffffff' );
        $textcolor = ( get_post_meta( $id, '_elempilot_textcolor', true ) ?: '#333333' );
        $radius = $this->clean_number( get_post_meta( $id, '_elempilot_radius', true ), 12 );
        $padding = $this->clean_number( get_post_meta( $id, '_elempilot_padding', true ), 24 );
        $width = ( get_post_meta( $id, '_elempilot_width', true ) ?: 'medium' );
        $custom_width = trim( (string) get_post_meta( $id, '_elempilot_custom_width', true ) );
        $is_compact_banner = false;
        if ( $media_only ) {
            $style = "background-color: transparent; box-shadow: none; padding: 0; border-radius: {$radius}px;";
        } else {
            $style = "background-color: {$bgcolor}; border-radius: {$radius}px; padding: {$padding}px;";
            if ( $type === 'standard' ) {
                $style .= " color: {$textcolor};";
            }
        }
        if ( $placement === 'notice' ) {
            $notice_widths = [
                'small'  => '300px',
                'medium' => '360px',
                'large'  => '420px',
                'full'   => 'calc(100vw - 32px)',
            ];
            if ( $width === 'custom' && $custom_width !== '' ) {
                if ( is_numeric( $custom_width ) ) {
                    $custom_width .= 'px';
                }
                $style .= " width: min({$custom_width}, calc(100vw - 32px)); max-width: calc(100vw - 32px);";
            } elseif ( isset( $notice_widths[$width] ) ) {
                $style .= " width: min({$notice_widths[$width]}, calc(100vw - 32px)); max-width: calc(100vw - 32px);";
            }
            return $style;
        }
        if ( $is_compact_banner ) {
            $style .= ' width: 100% !important; max-width: 100% !important;';
            return $style;
        }
        if ( $width === 'custom' && $custom_width !== '' ) {
            if ( is_numeric( $custom_width ) ) {
                $custom_width .= 'px';
            }
            $style .= " max-width: {$custom_width} !important; width: 100% !important;";
        } elseif ( $media_only ) {
            $style .= ' width: 100% !important;';
        }
        return $style;
    }

    private function rules_from_item( $id ) {
        $rules = [
            'schedule_enabled' => false,
            'start_date'       => '',
            'end_date'         => '',
            'start_time'       => '',
            'end_time'         => '',
            'weekdays'         => $this->normalize_weekdays( get_post_meta( $id, '_elempilot_weekdays', true ) ),
            'device'           => 'all',
            'audience'         => 'all',
        ];
        return $rules;
    }

    private function rules_are_visible( $rules ) {
        if ( !$this->passes_schedule( $rules ) ) {
            return false;
        }
        return true;
    }

    private function passes_schedule( $rules, $now = null ) {
        $now = ( $now ?: new DateTimeImmutable('now', wp_timezone()) );
        $weekdays = $this->normalize_weekdays( ( isset( $rules['weekdays'] ) ? $rules['weekdays'] : [] ) );
        $is_recurring = !empty( $weekdays );
        if ( $weekdays && !in_array( $now->format( 'N' ), $weekdays, true ) ) {
            return false;
        }
        if ( $is_recurring ) {
            return true;
        }
        if ( empty( $rules['schedule_enabled'] ) ) {
            return true;
        }
        return true;
    }

    private function passes_daily_time_window( $start_time, $end_time, $now ) {
        $start_time = $this->clean_time( $start_time );
        $end_time = $this->clean_time( $end_time );
        if ( !$start_time && !$end_time ) {
            return true;
        }
        $current = (int) $now->format( 'G' ) * 60 + (int) $now->format( 'i' );
        $start = ( $start_time ? $this->time_to_minutes( $start_time ) : 0 );
        $end = ( $end_time ? $this->time_to_minutes( $end_time ) : 1439 );
        if ( $start <= $end ) {
            return $current >= $start && $current <= $end;
        }
        return $current >= $start || $current <= $end;
    }

    private function has_invalid_schedule( $rules ) {
        if ( $this->has_weekday_recurrence( $rules ) ) {
            return false;
        }
        $start = $this->make_datetime( ( isset( $rules['start_date'] ) ? $rules['start_date'] : '' ), ( isset( $rules['start_time'] ) ? $rules['start_time'] : '' ), false );
        $end = $this->make_datetime( ( isset( $rules['end_date'] ) ? $rules['end_date'] : '' ), ( isset( $rules['end_time'] ) ? $rules['end_time'] : '' ), true );
        return $start && $end && $end < $start;
    }

    private function has_weekday_recurrence( $rules ) {
        return !empty( $this->normalize_weekdays( ( isset( $rules['weekdays'] ) ? $rules['weekdays'] : [] ) ) );
    }

    public function get_plugin_language() {
        return $this->sanitize_choice( get_option( 'elempilot_visibility_language', 'auto' ), ['auto', 'es', 'en'], 'auto' );
    }

    private function passes_location_rule( $id ) {
        $rule = ( get_post_meta( $id, '_elempilot_display_rule', true ) ?: 'entire_site' );
        if ( $rule === 'front_page' ) {
            return is_front_page();
        }
        if ( $rule === 'all_posts' ) {
            return is_single() && get_post_type() === 'post';
        }
        if ( $rule === 'all_pages' ) {
            return is_page();
        }
        return true;
    }

    private function passes_location_rule_for_context( $id, $context ) {
        $rule = ( get_post_meta( $id, '_elempilot_display_rule', true ) ?: 'entire_site' );
        if ( $rule === 'front_page' ) {
            return !empty( $context['front_page'] );
        }
        if ( $rule === 'all_posts' ) {
            return !empty( $context['is_single_post'] );
        }
        if ( $rule === 'all_pages' ) {
            return !empty( $context['is_page'] );
        }
        return true;
    }

    private function make_datetime( $date, $time, $is_end ) {
        $date = $this->clean_date( $date );
        if ( !$date ) {
            return null;
        }
        $time = $this->clean_time( $time );
        if ( !$time ) {
            $time = ( $is_end ? '23:59:59' : '00:00:00' );
        } elseif ( strlen( $time ) === 5 ) {
            $time .= ( $is_end ? ':59' : ':00' );
        }
        try {
            return new DateTimeImmutable($date . ' ' . $time, wp_timezone());
        } catch ( Exception $e ) {
            return null;
        }
    }

    private function format_schedule_datetime( $datetime ) {
        return $datetime->format( 'Y-m-d H:i' ) . ' (' . wp_timezone_string() . ')';
    }

    public function current_wp_time_label() {
        return current_datetime()->format( 'Y-m-d H:i' ) . ' (' . wp_timezone_string() . ')';
    }

    private function normalize_weekdays( $weekdays ) {
        if ( is_string( $weekdays ) ) {
            $weekdays = array_filter( array_map( 'trim', explode( ',', $weekdays ) ) );
        }
        if ( !is_array( $weekdays ) ) {
            return [];
        }
        $allowed = [
            '1',
            '2',
            '3',
            '4',
            '5',
            '6',
            '7'
        ];
        $weekdays = array_map( 'strval', $weekdays );
        return array_values( array_intersect( $allowed, $weekdays ) );
    }

    private function clean_number( $value, $default ) {
        return ( is_numeric( $value ) ? max( 0, (int) $value ) : $default );
    }

    private function clean_date( $date ) {
        $date = trim( (string) $date );
        return ( preg_match( '/^\\d{4}-\\d{2}-\\d{2}$/', $date ) ? $date : '' );
    }

    private function clean_time( $time ) {
        $time = trim( (string) $time );
        return ( preg_match( '/^\\d{2}:\\d{2}$/', $time ) ? $time : '' );
    }

    private function time_to_minutes( $time ) {
        $parts = array_map( 'intval', explode( ':', $time ) );
        return $parts[0] * 60 + $parts[1];
    }

    private function sanitize_choice( $value, $allowed, $default ) {
        $value = sanitize_key( $value );
        return ( in_array( $value, $allowed, true ) ? $value : $default );
    }

    private function close_icon() {
        return '<svg width="14" height="14" viewBox="0 0 14 14" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="M13 1L1 13M1 1L13 13" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    }

}

new Elempilot_Plugin();