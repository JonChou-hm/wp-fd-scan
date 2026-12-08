<?php
defined( 'ABSPATH' ) || exit;

final class Clavyz_Easy_Mobile_Menu_Lite_Renderer {
    private function get_logo_url(): string {
        if ( wp_installing() ) {
            return '';
        }

        $logo_id = (int) get_theme_mod( 'custom_logo', 0 );
        if ( $logo_id ) {
            $url = wp_get_attachment_image_url( $logo_id, 'full' );
            if ( $url ) {
                return esc_url_raw( $url );
            }
        }

        $site_logo = get_option( 'site_logo', 0 );
        if ( is_numeric( $site_logo ) && (int) $site_logo > 0 ) {
            $url = wp_get_attachment_image_url( (int) $site_logo, 'full' );
            if ( $url ) {
                return esc_url_raw( $url );
            }
        } elseif ( is_array( $site_logo ) ) {
            if ( ! empty( $site_logo['url'] ) ) {
                return esc_url_raw( $site_logo['url'] );
            }
            if ( ! empty( $site_logo['id'] ) ) {
                $url = wp_get_attachment_image_url( (int) $site_logo['id'], 'full' );
                if ( $url ) {
                    return esc_url_raw( $url );
                }
            }
        }

        // Only resolve settings from a real kit in the current site's database.
        // Elementor can return an empty document when no active kit exists.
        $active_kit_id = absint( get_option( 'elementor_active_kit', 0 ) );
        $kit_post      = $active_kit_id ? get_post( $active_kit_id ) : null;
        $has_kit       = $kit_post instanceof WP_Post
            && 'elementor_library' === $kit_post->post_type
            && 'trash' !== $kit_post->post_status
            && 'kit' === get_post_meta( $active_kit_id, '_elementor_template_type', true );
        if ( $has_kit ) {
            $kit_settings = get_post_meta( $active_kit_id, '_elementor_page_settings', true );
            $kit_logo     = $this->logo_url_from_settings( $kit_settings );
            if ( $kit_logo ) {
                return $kit_logo;
            }
        }

        $cached = get_transient( 'clavyz_easy_mobile_menu_logo_fallback' );
        if ( is_array( $cached ) && array_key_exists( 'url', $cached ) ) {
            $best_url = $cached['url'] ? esc_url_raw( $cached['url'] ) : '';
        } else {
            $best_url = $this->find_elementor_header_logo();
            set_transient(
                'clavyz_easy_mobile_menu_logo_fallback',
                array( 'url' => $best_url ),
                12 * HOUR_IN_SECONDS
            );
        }

        if ( $best_url ) {
            return $best_url;
        }

        if ( function_exists( 'get_custom_logo' ) ) {
            $custom_logo_html = get_custom_logo();
            if ( $custom_logo_html && preg_match( '/<img[^>]+src=["\']([^"\']+)["\']/i', $custom_logo_html, $matches ) ) {
                return esc_url_raw( $matches[1] );
            }
        }

        return '';
    }

    private function logo_url_from_settings( $settings ): string {
        if ( ! is_array( $settings ) ) {
            return '';
        }

        foreach ( array( 'site_logo', 'site_logo_image', 'logo' ) as $key ) {
            if ( empty( $settings[ $key ] ) ) {
                continue;
            }

            $value = $settings[ $key ];
            if ( is_array( $value ) ) {
                if ( ! empty( $value['url'] ) ) {
                    return esc_url_raw( $value['url'] );
                }
                if ( ! empty( $value['id'] ) ) {
                    $url = wp_get_attachment_image_url( (int) $value['id'], 'full' );
                    if ( $url ) {
                        return esc_url_raw( $url );
                    }
                }
            } elseif ( is_numeric( $value ) ) {
                $url = wp_get_attachment_image_url( (int) $value, 'full' );
                if ( $url ) {
                    return esc_url_raw( $url );
                }
            } elseif ( is_string( $value ) && filter_var( $value, FILTER_VALIDATE_URL ) ) {
                return esc_url_raw( $value );
            }
        }

        return '';
    }

    private function find_elementor_header_logo(): string {
        if ( wp_installing() || ! post_type_exists( 'elementor_library' ) ) {
            return '';
        }

        $query_args = array(
            'post_type'      => 'elementor_library',
            'post_status'    => 'publish',
            'posts_per_page' => 20,
            'orderby'        => array( 'modified' => 'DESC', 'ID' => 'DESC' ),
            'fields'         => 'ids',
            'no_found_rows'  => true,
        );
        // Read the template library in bounded batches. Resolve its type terms
        // separately, preserving the taxonomy-first and legacy metadata fallback.
        $header_templates = array();
        $legacy_headers   = array();
        $has_taxonomy     = taxonomy_exists( 'elementor_library_type' );
        $page             = 1;

        do {
            $ids = get_posts( array_merge( $query_args, array(
                'posts_per_page' => 50,
                'paged'          => $page,
            ) ) );
            if ( ! $ids ) {
                break;
            }

            if ( $has_taxonomy ) {
                $terms = wp_get_object_terms( $ids, 'elementor_library_type', array(
                    'fields' => 'all_with_object_id',
                ) );
                if ( ! is_wp_error( $terms ) ) {
                    $header_ids = array();
                    foreach ( $terms as $term ) {
                        if ( 'header' === $term->slug ) {
                            $header_ids[ (int) $term->object_id ] = true;
                        }
                    }
                    foreach ( $ids as $id ) {
                        if ( isset( $header_ids[ (int) $id ] ) ) {
                            $header_templates[] = $id;
                            if ( count( $header_templates ) >= 20 ) {
                                break;
                            }
                        }
                    }
                }
            }

            if ( ! $header_templates && count( $legacy_headers ) < 20 ) {
                update_meta_cache( 'post', $ids );
                foreach ( $ids as $id ) {
                    if ( 'header' === get_post_meta( $id, '_elementor_template_type', true ) ) {
                        $legacy_headers[] = $id;
                        if ( count( $legacy_headers ) >= 20 ) {
                            break;
                        }
                    }
                }
            }

            ++$page;
        } while ( count( $ids ) === 50 && count( $header_templates ) < 20
            && ( $has_taxonomy || count( $legacy_headers ) < 20 ) );

        if ( ! $header_templates ) {
            $header_templates = $legacy_headers;
        }

        $home_normalized = untrailingslashit( home_url( '/' ) );
        $best_url        = '';
        $best_score      = -1;

        $scan_elements = static function ( $elements ) use ( &$scan_elements, &$best_url, &$best_score, $home_normalized ) {
            if ( ! is_array( $elements ) ) {
                return;
            }

            foreach ( $elements as $element ) {
                if ( ! is_array( $element ) ) {
                    continue;
                }

                $widget_type = isset( $element['widgetType'] ) ? (string) $element['widgetType'] : '';
                $settings    = isset( $element['settings'] ) && is_array( $element['settings'] ) ? $element['settings'] : array();

                if ( 'image' === $widget_type && ! empty( $settings['image'] ) && is_array( $settings['image'] ) ) {
                    $url = '';
                    if ( ! empty( $settings['image']['url'] ) ) {
                        $url = esc_url_raw( $settings['image']['url'] );
                    } elseif ( ! empty( $settings['image']['id'] ) ) {
                        $maybe_url = wp_get_attachment_image_url( (int) $settings['image']['id'], 'full' );
                        $url       = $maybe_url ? esc_url_raw( $maybe_url ) : '';
                    }

                    if ( $url ) {
                        $score   = 1;
                        $classes = strtolower( (string) ( $settings['_css_classes'] ?? '' ) );
                        if ( false !== strpos( $classes, 'logo' ) ) {
                            $score += 80;
                        }

                        $link_url = ! empty( $settings['link']['url'] ) ? untrailingslashit( (string) $settings['link']['url'] ) : '';
                        if ( $link_url && $link_url === $home_normalized ) {
                            $score += 120;
                        }

                        $caption = strtolower( (string) ( $settings['caption'] ?? '' ) );
                        if ( false !== strpos( $caption, 'logo' ) ) {
                            $score += 30;
                        }

                        if ( $score > $best_score ) {
                            $best_score = $score;
                            $best_url   = $url;
                        }
                    }
                }

                if ( ! empty( $element['elements'] ) ) {
                    $scan_elements( $element['elements'] );
                }
            }
        };

        if ( $header_templates ) {
            update_meta_cache( 'post', $header_templates );
        }

        foreach ( $header_templates as $header_template_id ) {
            $raw_data = get_post_meta( (int) $header_template_id, '_elementor_data', true );
            if ( ! is_string( $raw_data ) || '' === trim( $raw_data ) ) {
                continue;
            }

            $elements = json_decode( $raw_data, true );
            if ( is_array( $elements ) ) {
                $scan_elements( $elements );
            }
        }

        return $best_score >= 80 ? $best_url : '';
    }

    public function render( array $settings, bool $is_edit = false, string $placement_id = '' ): void {
        if ( wp_installing() ) {
            return;
        }

        $menu_id  = absint( $settings['menu_id'] ?? 0 );


        if ( ! $menu_id || ! wp_get_nav_menu_object( $menu_id ) ) {
            if ( $is_edit ) {
                echo '<div class="vmm-editor-message">' . esc_html__( 'Select the WordPress menu in Clavyz Easy Mobile Menu.', 'clavyz-easy-mobile-menu-lite' ) . '</div>';
            }
            return;
        }

        static $render_sequence = 0;
        ++$render_sequence;
        $instance    = 'vmm-' . ( '' !== $placement_id ? sanitize_html_class( $placement_id ) . '-' : '' ) . $render_sequence;
        $panel_id    = $instance . '-panel';
        $overlay_id  = $instance . '-overlay';
        $title_id    = $instance . '-title';
        $menu_dom_id = $instance . '-menu';
        $show_logo   = 'no' !== ( $settings['show_site_logo'] ?? 'yes' );
        $logo_url    = $show_logo ? $this->get_logo_url() : '';
        $side        = 'right' === ( $settings['opening_direction'] ?? 'left' ) ? 'right' : 'left';
        $layout      = 'fullscreen' === ( $settings['layout_preset'] ?? '' ) ? 'fullscreen' : 'drawer';
        $skin        = 'dark' === ( $settings['design_skin'] ?? '' ) ? 'dark' : 'light';
        $is_text     = 'text' === ( $settings['menu_button_type'] ?? '' );
        $preview     = $is_edit;
        $toggle_icon = array( 'value' => 'fas fa-bars', 'library' => 'fa-solid' );
        $close_icon  = array( 'value' => 'fas fa-times', 'library' => 'fa-solid' );
        ?>
        <div class="vmm-root vmm-lite-mode vmm-toggle-right vmm-source-skin vmm-layout-<?php echo esc_attr( $layout ); ?> vmm-skin-<?php echo esc_attr( $skin ); ?>"
            data-vmm-instance="<?php echo esc_attr( $instance ); ?>"
            data-vmm-editor="<?php echo $preview ? '1' : '0'; ?>"
            data-vmm-logo-url="<?php echo esc_attr( $logo_url ); ?>"
            data-vmm-home-url="<?php echo esc_url( home_url( '/' ) ); ?>"
            data-vmm-layout="<?php echo esc_attr( $layout ); ?>"
            data-vmm-skin="<?php echo esc_attr( $skin ); ?>">
            <button class="vmm-toggle<?php echo $is_text ? ' vmm-lite-trigger' : ''; ?>" type="button" aria-expanded="false" aria-controls="<?php echo esc_attr( $panel_id ); ?>"
                aria-label="<?php esc_attr_e( 'Open menu', 'clavyz-easy-mobile-menu-lite' ); ?>"
                data-open-label="<?php esc_attr_e( 'Open menu', 'clavyz-easy-mobile-menu-lite' ); ?>"
                data-close-label="<?php esc_attr_e( 'Close menu', 'clavyz-easy-mobile-menu-lite' ); ?>">
                <?php if ( $is_text ) : ?>
                    <span class="vmm-lite-trigger__label"><?php esc_html_e( 'Menu', 'clavyz-easy-mobile-menu-lite' ); ?></span>
                <?php else : ?>
                    <span class="vmm-toggle-icon"><?php clavyz_easy_mobile_menu_render_icon( $toggle_icon ); ?></span>
                <?php endif; ?>
            </button>
            <div class="vmm-portal vmm-layout-<?php echo esc_attr( $layout ); ?> vmm-skin-<?php echo esc_attr( $skin ); ?> vmm-source-skin" data-vmm-owner="<?php echo esc_attr( $instance ); ?>">
                <div id="<?php echo esc_attr( $overlay_id ); ?>" class="vmm-overlay" hidden></div>
                <div id="<?php echo esc_attr( $panel_id ); ?>"
                    class="vmm-panel vmm-side-<?php echo esc_attr( $side ); ?> vmm-panel-layout-<?php echo esc_attr( $layout ); ?> vmm-scroll<?php echo $show_logo ? ' vmm-has-logo' : ''; ?>"
                    role="dialog" aria-modal="true" aria-hidden="true" inert aria-labelledby="<?php echo esc_attr( $title_id ); ?>"
                    data-layout="<?php echo esc_attr( $layout ); ?>" 
                    data-instance="<?php echo esc_attr( $instance ); ?>">
                    <div class="vmm-header">
                        <div id="<?php echo esc_attr( $title_id ); ?>" class="vmm-title"><?php esc_html_e( 'Menu', 'clavyz-easy-mobile-menu-lite' ); ?></div>
                        <button class="vmm-close" type="button" aria-label="<?php esc_attr_e( 'Close menu', 'clavyz-easy-mobile-menu-lite' ); ?>">
                            <?php clavyz_easy_mobile_menu_render_icon( $close_icon ); ?>
                        </button>
                    </div>
                    <div class="vmm-content">
                        <nav class="vmm-nav" aria-label="<?php esc_attr_e( 'Main navigation', 'clavyz-easy-mobile-menu-lite' ); ?>">
                            <?php
                            wp_nav_menu( array(
                                'menu'        => $menu_id,
                                'container'   => false,
                                'menu_class'  => 'vmm-menu',
                                'menu_id'     => $menu_dom_id,
                                'fallback_cb' => false,
                                'depth'       => 0,
                            ) );
                            ?>
                        </nav>
                    </div>
                    <?php if ( $show_logo ) : ?>
                    <?php
                    $site_name = get_bloginfo( 'name' );
                    $logo_label = $site_name ? sprintf( 
/* translators: Placeholder values identify the menu, site, account or count described by this message. */
__( '%s homepage', 'clavyz-easy-mobile-menu-lite' ), $site_name ) : __( 'Homepage', 'clavyz-easy-mobile-menu-lite' );
                    ?>
                    <div class="vmm-logo<?php echo $logo_url ? ' vmm-logo-ready' : ''; ?>" data-logo-url="<?php echo esc_attr( $logo_url ); ?>">
                        <a class="vmm-logo-link" href="<?php echo esc_url( home_url( '/' ) ); ?>" aria-label="<?php echo esc_attr( $logo_label ); ?>">
                            <?php if ( $logo_url ) : ?>
                                <img class="vmm-logo-image" src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( $site_name ); ?>" loading="eager" decoding="async" data-vmm-server-logo="1">
                            <?php endif; ?>
                        </a>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php
    }
}
