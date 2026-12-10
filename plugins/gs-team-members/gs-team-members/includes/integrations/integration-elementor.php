<?php

namespace GSTEAM;
/**
 * Protect direct access
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// Integration Class
class Integration_Elementor {

    private static $_instance = null;
    
    public static function get_instance() {

        if ( is_null( self::$_instance ) ) {
            self::$_instance = new self();
        }

        return self::$_instance;
        
    }

    public function __construct() {

        add_action( 'elementor/widgets/register', [ $this, 'register_elementor_widget' ] );
        add_action( 'elementor/elements/categories_registered', [$this, 'add_elementor_widget_category'] );
        
        add_action( 'elementor/editor/after_enqueue_scripts', [ $this, 'print_elementor_editor_scripts' ] );
        add_action( 'elementor/editor/after_enqueue_styles', [ $this, 'print_elementor_editor_styles' ] );

        add_action( 'elementor/preview/enqueue_styles', [ $this, 'print_elementor_preview_styles' ] );
        add_action( 'elementor/preview/enqueue_scripts', [ $this, 'print_elementor_preview_scripts' ] );

        add_filter( 'gs_team_external_shortcode_settings', [ $this, 'get_builder_widget_shortcode_settings' ], 10, 3 );
        
    }

    public function register_elementor_widget( $widgets_manager ) {

        load_elementor_widget_class();

        $widgets_manager->register( new Elementor_Widget() );

        require_once GSTEAM_PLUGIN_DIR . 'includes/integrations/elementor/widget-builder.php';
        $widgets_manager->register( new Elementor_Widget_Builder() );

    }

    public static function store_builder_widget_settings( $id, $settings ) {
        update_option( 'gs_team_el_builder_' . sanitize_key( $id ), $settings, false );
    }

    public function get_builder_widget_shortcode_settings( $settings, $id, $is_preview ) {

        if ( 0 !== strpos( (string) $id, 'gste_' ) ) {
            return $settings;
        }

        $stored = get_option( 'gs_team_el_builder_' . sanitize_key( $id ), false );

        if ( ! is_array( $stored ) ) {
            return $settings;
        }

        return $stored;

    }

    public function add_elementor_widget_category( $elements_manager ) {

        $elements_manager->add_category(
            'gs-plugins',
            [
                'title' => 'GS Plugins',
                'icon' => 'fa fa-plug',
            ]
        );
    
    }

    public function print_elementor_editor_scripts() {

        ?>
        <script>
            
            window.onload = function() {

                elementor.hooks.addAction( 'panel/open_editor/widget/gs-team-members', function( panel, model, view ) {

                    var $shortcode_field = jQuery('.elementor-control-gs_team_shortcode .elementor-control-input-wrapper select');
                    var $edit_link = jQuery('.elementor-control-gs_team_shortcode .gs-team-edit-link');
                    var shortcode_id = $shortcode_field.val();
                    var href = $edit_link.attr('href');
                    href = href.substring(0, href.indexOf('/shortcode/')+11);

                    $edit_link.attr( 'href', href + shortcode_id );

                    $shortcode_field.on('change', function() {
                        shortcode_id = jQuery(this).val();
                        $edit_link.attr( 'href', href + shortcode_id );
                    });

                });

            };

            (function() {
                <?php if ( ! gtm_fs()->is_paying_or_trial() ) : ?>
                // GS Team Builder: Pro choices stay visible. Picking one keeps the old value and shows an upgrade prompt.
                var gsTeamPro = <?php echo wp_json_encode( [
                    'suffix'  => ' (' . __( 'Pro', 'gsteam' ) . ')',
                    'url'     => pricing_url( 'elementor-builder' ),
                    'title'   => __( 'Unlock this with GS Team Pro', 'gsteam' ),
                    /* translators: %s: name of the Pro option that was picked, such as Grid 9 or Ajax Pagination. */
                    'message' => __( '%s is a Pro feature. Upgrade to GS Team Pro to use it, along with 46 more designs, side panel and drawer profiles, AJAX pagination, image effects and more.', 'gsteam' ),
                    'confirm' => __( 'Upgrade to Pro', 'gsteam' ),
                    'cancel'  => __( 'Not now', 'gsteam' ),
                ] ); ?>;

                function gsTeamIsBuilderOpen() {
                    try {
                        var view = elementor.getPanelView().getCurrentPageView();
                        return !! ( view && view.model && view.model.get( 'widgetType' ) === 'gs-team-members-builder' );
                    } catch ( e ) {
                        return false; // Editor panel is not ready yet.
                    }
                }

                function gsTeamIsProText( text ) {
                    text = jQuery.trim( text || '' );
                    return text.slice( -gsTeamPro.suffix.length ) === gsTeamPro.suffix || /Pro\)$/.test( text );
                }

                var gsTeamDialog = null;

                function gsTeamShowProPrompt( optionText ) {
                    var name = jQuery.trim( optionText ).replace( /\s*\((New - )?Pro\)$/, '' );
                    var message = gsTeamPro.message.replace( '%s', '<strong>' + jQuery( '<div>' ).text( name ).html() + '</strong>' );

                    if ( ! window.elementorCommon || ! elementorCommon.dialogsManager ) {
                        if ( window.confirm( gsTeamPro.title + '\n\n' + jQuery( '<div>' ).html( message ).text() ) ) {
                            window.open( gsTeamPro.url, '_blank', 'noopener' );
                        }
                        return;
                    }

                    if ( ! gsTeamDialog ) {
                        gsTeamDialog = elementorCommon.dialogsManager.createWidget( 'confirm', {
                            id: 'gsteam-pro-prompt',
                            headerMessage: gsTeamPro.title,
                            strings: { confirm: gsTeamPro.confirm, cancel: gsTeamPro.cancel },
                            // The click that finishes a dropdown pick would close it, so only the background, Esc and the buttons close it.
                            hide: { onOutsideClick: false, onBackgroundClick: true, onEscKeyPress: true },
                            onConfirm: function() {
                                window.open( gsTeamPro.url, '_blank', 'noopener' );
                            }
                        } );
                    }

                    gsTeamDialog.setMessage( message );
                    setTimeout( function() { gsTeamDialog.show(); }, 0 );
                }

                // jQuery and the panel load after this script, so wire everything up once the page is ready.
                window.addEventListener( 'DOMContentLoaded', function() {
                    // Plain selects: remember the value, and put it back if a Pro choice is picked.
                    document.addEventListener( 'focusin', function( e ) {
                        var el = e.target;
                        if ( el && el.tagName === 'SELECT' && el.closest( '#elementor-controls' ) ) el.gsTeamPrev = el.value;
                    }, true );

                    document.addEventListener( 'change', function( e ) {
                        var el = e.target;
                        if ( ! el || el.tagName !== 'SELECT' || el.multiple || jQuery( el ).hasClass( 'select2-hidden-accessible' ) ) return;
                        if ( ! el.closest( '#elementor-controls' ) || ! gsTeamIsBuilderOpen() ) return;

                        var option = el.options[ el.selectedIndex ];
                        if ( option && gsTeamIsProText( option.textContent ) ) {
                            e.stopImmediatePropagation();
                            if ( typeof el.gsTeamPrev !== 'undefined' ) el.value = el.gsTeamPrev;
                            el.blur();
                            gsTeamShowProPrompt( option.textContent );
                            return;
                        }

                        el.gsTeamPrev = el.value;
                    }, true );

                    // Select2 dropdowns (designs, multi-selects): cancel the pick before it happens.
                    jQuery( document ).on( 'select2:selecting', '#elementor-controls select', function( e ) {
                        if ( ! gsTeamIsBuilderOpen() ) return;
                        var data = e.params && e.params.args && e.params.args.data;
                        if ( data && gsTeamIsProText( data.text ) ) {
                            e.preventDefault();
                            jQuery( this ).select2( 'close' );
                            gsTeamShowProPrompt( data.text );
                        }
                    } );

                    // Grey out Pro rows in open Select2 lists, so they read as locked but stay clickable.
                    new MutationObserver( function() {
                        if ( ! gsTeamIsBuilderOpen() ) return;
                        jQuery( '.select2-container--open .select2-results__option:not(.gsteam-pro-checked)' ).each( function() {
                            jQuery( this ).addClass( 'gsteam-pro-checked' ).toggleClass( 'gsteam-pro-option', gsTeamIsProText( this.textContent ) );
                        } );
                    } ).observe( document.body, { childList: true, subtree: true } );

                    jQuery( '<style>' ).text(
                        '.select2-results__option.gsteam-pro-option{color:#a4afb7}' +
                        '.select2-results__option.gsteam-pro-option.select2-results__option--highlighted{color:#fff}' +
                        '#gsteam-pro-prompt .dialog-message{line-height:1.6}'
                    ).appendTo( 'head' );
                } );
                <?php endif; ?>
            })();

        </script>

        <?php

    }

    public function print_elementor_editor_styles() {

        $icon = GSTEAM_PLUGIN_URI . '/assets/img/icon.svg';

        ?>

        <style>

            body #elementor-controls .elementor-control-gs_team_shortcode .elementor-control-field-description {
                font-size: 12px;
                line-height: 1.8;
            }

            body #elementor-panel-elements-wrapper .icon .gs-team-members {
                background: url('<?php echo esc_url( $icon ); ?>') no-repeat center center;
                background-size: contain;
                height: 29px;
                display: block;
            }

        </style>

        <?php

    }

    public function print_elementor_preview_styles() {

        plugin()->scripts->wp_enqueue_style_all( 'public', ['gs-team-divi-public'] );

    }

    public function print_elementor_preview_scripts() {

        plugin()->scripts->wp_enqueue_script_all( 'public' );

        wp_enqueue_script( 'gs-team-elementor-preview-js', GSTEAM_PLUGIN_URI . '/includes/integrations/assets/elementor/elementor-preview.min.js', ['jquery'], GSTEAM_VERSION, true );

    }

}

function load_elementor_widget_class() {
    // Elementor Widget Class
    class Elementor_Widget extends \Elementor\Widget_Base {

        public function get_name() {
            return 'gs-team-members';
        }

        public function get_title() {
            return __( 'GS Team Shortcodes', 'gsteam' );
        }

        public function get_icon() {
            return 'gs-team-members';
        }

        public function get_categories() {
            return [ 'gs-plugins', 'general' ];
        }

        protected function register_controls() {

            $this->start_controls_section(
                'content_section',
                [
                    'label' => __( 'Content', 'gsteam' ),
                    'tab' => \Elementor\Controls_Manager::TAB_CONTENT,
                ]
            );

            $this->add_control(
                'gs_team_shortcode',
                [
                    'label' => __( 'Team Shortcode', 'gsteam' ),
                    'description' => $this->get_field_description(),
                    'label_block' => true,
                    'type' => \Elementor\Controls_Manager::SELECT2,
                    'options' => $this->get_shortcode_list(),
                    'default' => (string) $this->get_default_item(),
                ]
            );

            $this->end_controls_section();

        }

        protected function get_field_description() {

            $eidt_link = sprintf( '%s: <a class="gs-team-edit-link" href="%s" target="_blank">%s</a>',
                __('Edit this shortcode', 'gsteam'),
                admin_url( "edit.php?post_type=gs_team&page=gs-team-shortcode#/shortcode/" ),
                __('Edit', 'gsteam')
            );

            $create_link = sprintf( '%s: <a class="gs-team-create-link" href="%s" target="_blank">%s</a>',
                __('Create new shortcode', 'gsteam'),
                admin_url( 'edit.php?post_type=gs_team&page=gs-team-shortcode#/shortcode' ),
                __('Create', 'gsteam')
            );

            return implode( '<br />', [$eidt_link, $create_link] );

        }

        protected function get_shortcode_list() {

            $shortcodes = get_shortcodes();

            if ( !empty($shortcodes) ) {
                return wp_list_pluck( $shortcodes, 'shortcode_name', 'id' );
            }
            
            return [];

        }

        protected function get_default_item() {

            $shortcodes = get_shortcodes();

            if ( !empty($shortcodes) ) {
                return $shortcodes[0]['id'];
            }

            return '';

        }

        protected function render_notice() {

            $has_shortcodes = ! empty( get_shortcodes() );

            $title   = __( 'GS Team Members', 'gsteam' );
            $message = $has_shortcodes
                ? __( 'Choose a shortcode from the widget panel to show your team here.', 'gsteam' )
                : __( 'You have not created a shortcode yet. Create one to show your team here.', 'gsteam' );

            $button = '';

            if ( ! $has_shortcodes ) {
                $button = sprintf(
                    '<a href="%s" target="_blank" rel="noopener" style="display:inline-flex;align-items:center;height:36px;padding:0 16px;background:#5e6be5;border-radius:6px;color:#fff;font-size:14px;font-weight:600;line-height:1;text-decoration:none;">%s</a>',
                    esc_url( admin_url( 'edit.php?post_type=gs_team&page=gs-team-shortcode#/shortcode' ) ),
                    esc_html__( 'Create shortcode', 'gsteam' )
                );
            }

            printf(
                '<div class="gsteam-elementor-no-shortcode" style="box-sizing:border-box;display:flex;flex-wrap:wrap;align-items:center;gap:14px 18px;padding:24px 28px;background:#f6f7fb;border:1px dashed #c3c8dc;border-radius:12px;font-family:-apple-system,BlinkMacSystemFont,&quot;Segoe UI&quot;,Roboto,sans-serif;text-align:left;">
                    <img src="%s" alt="" width="44" height="44" style="width:44px;height:44px;flex:none;margin:0;">
                    <div style="flex:1 1 240px;min-width:0;">
                        <div style="margin:0 0 4px;color:#1d2327;font-size:16px;font-weight:600;line-height:1.4;">%s</div>
                        <div style="margin:0;color:#50575e;font-size:14px;line-height:1.5;">%s</div>
                    </div>
                    %s
                </div>',
                esc_url( GSTEAM_PLUGIN_URI . '/assets/img/icon.svg' ),
                esc_html( $title ),
                esc_html( $message ),
                $button
            );

        }

        protected function render() {

            $shortcode_id = $this->get_settings_for_display( 'gs_team_shortcode' );

            if ( empty($shortcode_id) ) {
                if ( is_user_logged_in() && current_user_can( 'publish_pages' ) ) {
                    $this->render_notice();
                }
            } else {
                echo do_shortcode( "[gsteam id={$shortcode_id}]" );
            }

        }

    }
}
