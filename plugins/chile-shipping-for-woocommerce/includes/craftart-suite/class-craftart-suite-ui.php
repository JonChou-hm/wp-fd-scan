<?php
/**
 * CraftArt Suite UI bridge.
 *
 * Reusable layer that lets every CraftArt plugin live under the same WordPress
 * admin parent menu and share one visual foundation, without making the full
 * CraftArt Suite plugin a hard dependency.
 *
 * @package ChileShippingFW
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'ChileShippingFW_Suite_UI' ) ) {
    /**
     * Shared menu + UI registry for CraftArt plugins.
     */
    final class ChileShippingFW_Suite_UI {
        const VERSION     = '1.1.3';
        const PARENT_SLUG = 'chileshippingfw-suite-core';

        /**
         * Registered CraftArt plugins.
         *
         * @var array<string,array<string,mixed>>
         */
        private static $plugins = array();

        /**
         * Shared asset source. First plugin that registers assets wins when the
         * standalone Suite plugin is not installed.
         *
         * @var array<string,string>
         */
        private static $assets = array(
            'url'     => '',
            'path'    => '',
            'version' => self::VERSION,
        );

        /**
         * Whether hooks were already attached.
         *
         * @var bool
         */
        private static $booted = false;

        /**
         * Register a CraftArt plugin inside the shared Suite menu.
         *
         * @param array<string,mixed> $args Plugin data.
         * @return void
         */
        public static function register_plugin( $args ) {
            $defaults = array(
                'slug'        => '',
                'page_title'  => '',
                'menu_title'  => '',
                'description' => '',
                'capability'  => 'manage_options',
                'callback'    => '__return_empty_string',
                'status'      => 'Instalado',
                'badge'       => '',
                'version'     => '',
                'url'         => '',
                'position'    => 20,
                'assets_url'  => '',
                'assets_path' => '',
                'text_domain' => 'default',
            );

            $plugin = wp_parse_args( $args, $defaults );
            $slug   = sanitize_key( (string) $plugin['slug'] );

            if ( '' === $slug ) {
                return;
            }

            $plugin['slug'] = $slug;

            if ( '' === $plugin['page_title'] ) {
                $plugin['page_title'] = $plugin['menu_title'];
            }

            if ( '' === $plugin['menu_title'] ) {
                $plugin['menu_title'] = $plugin['page_title'];
            }

            self::$plugins[ $slug ] = $plugin;

            if ( empty( self::$assets['url'] ) && ! empty( $plugin['assets_url'] ) ) {
                self::$assets = array(
                    'url'     => trailingslashit( (string) $plugin['assets_url'] ),
                    'path'    => ! empty( $plugin['assets_path'] ) ? trailingslashit( (string) $plugin['assets_path'] ) : '',
                    'version' => ! empty( $plugin['version'] ) ? (string) $plugin['version'] : self::VERSION,
                );
            }

            self::boot();
        }

        /**
         * Public getter for the full Suite dashboard.
         *
         * @return array<string,array<string,mixed>>
         */
        public static function get_registered_plugins() {
            return self::$plugins;
        }

        /**
         * Parent admin slug used by CraftArt plugins.
         *
         * @return string
         */
        public static function get_parent_slug() {
            return self::parent_slug();
        }

        /**
         * Attach WordPress hooks once.
         *
         * @return void
         */
        private static function boot() {
            if ( self::$booted ) {
                return;
            }

            self::$booted = true;

            add_action( 'admin_menu', array( __CLASS__, 'ensure_parent_menu' ), 120 );
            add_action( 'admin_menu', array( __CLASS__, 'register_submenus' ), 130 );
            add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ), 5 );
            add_filter( 'parent_file', array( __CLASS__, 'filter_parent_file' ) );
            add_filter( 'submenu_file', array( __CLASS__, 'filter_submenu_file' ) );
        }

        /**
         * Create the CraftArt Suite parent menu when the full Suite
         * plugin has not registered it yet.
         *
         * @return void
         */
        public static function ensure_parent_menu() {
            $parent_slug = self::parent_slug();

            if ( self::PARENT_SLUG !== $parent_slug || self::menu_slug_exists( $parent_slug ) ) {
                return;
            }

            $capability = self::first_accessible_capability();

            if ( '' === $capability ) {
                return;
            }

            add_menu_page(
                'CraftArt Suite',
                'CraftArt Suite',
                $capability,
                self::PARENT_SLUG,
                array( __CLASS__, 'render_fallback_page' ),
                'dashicons-screenoptions',
                56
            );
        }

        /**
         * Register each plugin below the shared parent menu.
         *
         * @return void
         */
        public static function register_submenus() {
            if ( empty( self::$plugins ) ) {
                return;
            }

            uasort(
                self::$plugins,
                static function ( $a, $b ) {
                    return (int) $a['position'] <=> (int) $b['position'];
                }
            );

            foreach ( self::$plugins as $plugin ) {
                if ( ! is_callable( $plugin['callback'] ) ) {
                    continue;
                }

                add_submenu_page(
                    self::parent_slug(),
                    (string) $plugin['page_title'],
                    (string) $plugin['menu_title'],
                    (string) $plugin['capability'],
                    (string) $plugin['slug'],
                    $plugin['callback']
                );
            }
        }

        /**
         * Enqueue shared Suite CSS on Suite screens.
         *
         * @return void
         */
        public static function enqueue_assets() {
            if ( ! self::is_suite_screen() ) {
                return;
            }

            if ( defined( 'CRAFTART_SUITE_CORE_LOADED' ) && defined( 'CRAFTART_SUITE_URL' ) ) {
                return;
            }

            if ( empty( self::$assets['url'] ) ) {
                return;
            }

            $relative = 'css/craftart-suite-ui.css';
            $path     = ! empty( self::$assets['path'] ) ? self::$assets['path'] . $relative : '';
            $version  = ( ! empty( $path ) && file_exists( $path ) ) ? (string) filemtime( $path ) : self::$assets['version'];

            wp_enqueue_style(
                'chileshippingfw-suite-ui',
                self::$assets['url'] . $relative,
                array(),
                $version
            );
        }

        /**
         * Keep CraftArt Suite highlighted as the active admin parent.
         *
         * @param string $parent_file Current parent file.
         * @return string
         */
        public static function filter_parent_file( $parent_file ) {
            if ( self::is_registered_plugin_screen() || self::is_parent_screen() ) {
                return self::parent_slug();
            }

            return $parent_file;
        }

        /**
         * Keep the current plugin highlighted inside the Suite submenu.
         *
         * @param string $submenu_file Current submenu file.
         * @return string
         */
        public static function filter_submenu_file( $submenu_file ) {
            $page = self::current_page_slug();

            if ( isset( self::$plugins[ $page ] ) ) {
                return $page;
            }

            return $submenu_file;
        }

        /**
         * Render the lightweight Suite landing page.
         *
         * @return void
         */
        public static function render_fallback_page() {
            $capability = self::first_accessible_capability();

            if ( '' === $capability || ! current_user_can( $capability ) ) {
                wp_die( esc_html__( 'No tienes permisos suficientes para acceder a esta página.', 'chile-shipping-for-woocommerce' ) );
            }

            $plugins       = self::accessible_plugins();
            $plugin_count  = count( $plugins );
            $first_plugins = array_slice( $plugins, 0, 4 );
            ?>
            <div class="wrap csp-admin-wrap ca-suite-core-wrap ca-suite-chile-layout ca-suite-fallback-wrap">
                <h1><?php echo esc_html__( 'CraftArt Suite', 'chile-shipping-for-woocommerce' ); ?></h1>
                <p><?php echo esc_html__( 'Accede a tus plugins CraftArt desde un solo lugar, con una experiencia clara y ordenada.', 'chile-shipping-for-woocommerce' ); ?></p>

                <div class="csp-metrics">
                    <div class="csp-metric">
                        <span class="csp-metric-label"><?php echo esc_html__( 'Estado', 'chile-shipping-for-woocommerce' ); ?></span>
                        <strong class="csp-metric-value"><?php echo esc_html__( 'Activa', 'chile-shipping-for-woocommerce' ); ?></strong>
                    </div>
                    <div class="csp-metric">
                        <span class="csp-metric-label"><?php echo esc_html__( 'Plugins activos', 'chile-shipping-for-woocommerce' ); ?></span>
                        <strong class="csp-metric-value"><?php echo esc_html( (string) $plugin_count ); ?></strong>
                    </div>
                    <div class="csp-metric">
                        <span class="csp-metric-label"><?php echo esc_html__( 'Plugins disponibles', 'chile-shipping-for-woocommerce' ); ?></span>
                        <strong class="csp-metric-value"><?php echo esc_html( (string) $plugin_count ); ?></strong>
                    </div>
                    <div class="csp-metric">
                        <span class="csp-metric-label"><?php echo esc_html__( 'Soporte', 'chile-shipping-for-woocommerce' ); ?></span>
                        <strong class="csp-metric-value"><?php echo esc_html__( 'Disponible', 'chile-shipping-for-woocommerce' ); ?></strong>
                    </div>
                </div>

                <nav class="nav-tab-wrapper csp-nav-tabs ca-suite-tabs" aria-label="Secciones de CraftArt Suite">
                    <a class="nav-tab nav-tab-active is-active" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::parent_slug() ) ); ?>">
                        <span class="csp-tab-label"><?php echo esc_html__( 'Inicio', 'chile-shipping-for-woocommerce' ); ?></span>
                    </a>
                    <a class="nav-tab" href="#ca-suite-fallback-plugins">
                        <span class="csp-tab-label"><?php echo esc_html__( 'Mis plugins', 'chile-shipping-for-woocommerce' ); ?></span>
                    </a>
                    <a class="nav-tab" href="#ca-suite-fallback-support">
                        <span class="csp-tab-label"><?php echo esc_html__( 'Soporte', 'chile-shipping-for-woocommerce' ); ?></span>
                    </a>
                </nav>

                <div class="csp-sticky-actions ca-suite-sticky-actions">
                    <div class="csp-sticky-left">
                        <strong><?php echo esc_html__( 'CraftArt Suite', 'chile-shipping-for-woocommerce' ); ?></strong>
                        <span class="csp-save-status is-saved"><?php echo esc_html__( 'Panel listo', 'chile-shipping-for-woocommerce' ); ?></span>
                    </div>
                    <div class="csp-sticky-right">
                        <a class="button button-primary button-large" href="#ca-suite-fallback-plugins">
                            <?php echo esc_html__( 'Ver plugins', 'chile-shipping-for-woocommerce' ); ?>
                        </a>
                    </div>
                </div>

                <div class="csp-card csp-panel is-active" data-csp-panel="home">
                    <div class="csp-section-head">
                        <div>
                            <h2><?php echo esc_html__( 'Inicio rápido', 'chile-shipping-for-woocommerce' ); ?></h2>
                            <p><?php echo esc_html__( 'Revisa tus herramientas instaladas y entra rápido a cada plugin CraftArt.', 'chile-shipping-for-woocommerce' ); ?></p>
                        </div>
                    </div>

                    <div class="csp-home-grid">
                        <div class="csp-general-group">
                            <h3><?php echo esc_html__( 'Resumen rápido', 'chile-shipping-for-woocommerce' ); ?></h3>
                            <div class="csp-home-status-list">
                                <span><strong><?php echo esc_html__( 'Suite:', 'chile-shipping-for-woocommerce' ); ?></strong> <?php echo esc_html__( 'Activa', 'chile-shipping-for-woocommerce' ); ?></span>
                                <span><strong><?php echo esc_html__( 'Plugins activos:', 'chile-shipping-for-woocommerce' ); ?></strong> <?php echo esc_html( (string) $plugin_count ); ?></span>
                                <span><strong><?php echo esc_html__( 'Soporte:', 'chile-shipping-for-woocommerce' ); ?></strong> <?php echo esc_html__( 'Disponible', 'chile-shipping-for-woocommerce' ); ?></span>
                            </div>
                        </div>

                        <div class="csp-general-group">
                            <h3><?php echo esc_html__( 'Accesos rápidos', 'chile-shipping-for-woocommerce' ); ?></h3>
                            <div class="csp-quick-actions">
                                <?php if ( empty( $first_plugins ) ) : ?>
                                    <a class="button button-primary" href="mailto:contacto@craftart.cl">
                                        <?php echo esc_html__( 'Contactar soporte', 'chile-shipping-for-woocommerce' ); ?>
                                    </a>
                                <?php else : ?>
                                    <?php $first_button_done = false; ?>
                                    <?php foreach ( $first_plugins as $plugin ) : ?>
                                        <a class="button<?php echo $first_button_done ? '' : ' button-primary'; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . (string) $plugin['slug'] ) ); ?>">
                                            <?php echo esc_html( (string) $plugin['menu_title'] ); ?>
                                        </a>
                                        <?php $first_button_done = true; ?>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                                <a class="button" href="#ca-suite-fallback-support"><?php echo esc_html__( 'Soporte', 'chile-shipping-for-woocommerce' ); ?></a>
                            </div>
                        </div>
                    </div>

                    <div class="csp-commercial-checklist" aria-label="Estado de CraftArt Suite">
                        <div class="csp-check-item is-done">
                            <span class="csp-check-dot"></span>
                            <div>
                                <strong><?php echo esc_html__( '1. Panel activo', 'chile-shipping-for-woocommerce' ); ?></strong>
                                <small><?php echo esc_html__( 'CraftArt Suite está disponible en el administrador.', 'chile-shipping-for-woocommerce' ); ?></small>
                            </div>
                        </div>
                        <div class="csp-check-item <?php echo $plugin_count > 0 ? 'is-done' : 'is-pending'; ?>">
                            <span class="csp-check-dot"></span>
                            <div>
                                <strong><?php echo esc_html__( '2. Plugins listos para usar', 'chile-shipping-for-woocommerce' ); ?></strong>
                                <small><?php echo $plugin_count > 0 ? esc_html__( 'Hay plugins CraftArt activos en este sitio.', 'chile-shipping-for-woocommerce' ) : esc_html__( 'Activa tus plugins CraftArt para verlos aquí.', 'chile-shipping-for-woocommerce' ); ?></small>
                            </div>
                        </div>
                        <div class="csp-check-item is-done">
                            <span class="csp-check-dot"></span>
                            <div>
                                <strong><?php echo esc_html__( '3. Soporte disponible', 'chile-shipping-for-woocommerce' ); ?></strong>
                                <small><?php echo esc_html__( 'Puedes contactarnos cuando necesites ayuda.', 'chile-shipping-for-woocommerce' ); ?></small>
                            </div>
                        </div>
                    </div>
                </div>

                <div id="ca-suite-fallback-plugins" class="csp-card csp-panel is-active" data-csp-panel="plugins">
                    <div class="csp-section-head">
                        <div>
                            <h2><?php echo esc_html__( 'Mis plugins', 'chile-shipping-for-woocommerce' ); ?></h2>
                            <p><?php echo esc_html__( 'Plugins CraftArt disponibles para administrar tu tienda desde un solo panel.', 'chile-shipping-for-woocommerce' ); ?></p>
                        </div>
                    </div>

                    <div class="csp-table-wrap ca-suite-table-wrap">
                        <table class="widefat striped ca-suite-table">
                            <thead>
                                <tr>
                                    <th><?php echo esc_html__( 'Plugin', 'chile-shipping-for-woocommerce' ); ?></th>
                                    <th><?php echo esc_html__( 'Estado', 'chile-shipping-for-woocommerce' ); ?></th>
                                    <th><?php echo esc_html__( 'Versión', 'chile-shipping-for-woocommerce' ); ?></th>
                                    <th><?php echo esc_html__( 'Plan', 'chile-shipping-for-woocommerce' ); ?></th>
                                    <th><?php echo esc_html__( 'Acción', 'chile-shipping-for-woocommerce' ); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ( empty( $plugins ) ) : ?>
                                    <tr>
                                        <td colspan="5">
                                            <span class="csp-muted"><?php echo esc_html__( 'Aún no hay plugins CraftArt disponibles para tu usuario.', 'chile-shipping-for-woocommerce' ); ?></span>
                                        </td>
                                    </tr>
                                <?php else : ?>
                                    <?php foreach ( $plugins as $plugin ) : ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo esc_html( (string) $plugin['menu_title'] ); ?></strong>
                                                <?php if ( ! empty( $plugin['description'] ) ) : ?>
                                                    <br><span class="csp-muted"><?php echo esc_html( (string) $plugin['description'] ); ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td><span class="csp-status is-set"><?php echo esc_html( ! empty( $plugin['status'] ) ? (string) $plugin['status'] : 'Instalado' ); ?></span></td>
                                            <td><?php echo esc_html( ! empty( $plugin['version'] ) ? (string) $plugin['version'] : '—' ); ?></td>
                                            <td><?php echo ! empty( $plugin['badge'] ) ? '<span class="csp-nav-tab-badge">' . esc_html( (string) $plugin['badge'] ) . '</span>' : '—'; ?></td>
                                            <td>
                                                <a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=' . (string) $plugin['slug'] ) ); ?>">
                                                    <?php echo esc_html__( 'Abrir plugin', 'chile-shipping-for-woocommerce' ); ?>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div id="ca-suite-fallback-support" class="csp-card csp-panel is-active" data-csp-panel="support">
                    <div class="csp-section-head">
                        <div>
                            <h2><?php echo esc_html__( 'Soporte', 'chile-shipping-for-woocommerce' ); ?></h2>
                            <p><?php echo esc_html__( 'Contáctanos si necesitas ayuda con la instalación, configuración o uso de tus plugins CraftArt.', 'chile-shipping-for-woocommerce' ); ?></p>
                        </div>
                    </div>
                    <div class="csp-quick-actions ca-suite-actions-row">
                        <a class="button button-primary" href="<?php echo esc_url( 'https://wa.me/56968356497' ); ?>" target="_blank" rel="noopener noreferrer">
                            <?php echo esc_html__( 'Enviar WhatsApp', 'chile-shipping-for-woocommerce' ); ?>
                        </a>
                        <a class="button" href="mailto:contacto@craftart.cl">
                            <?php echo esc_html__( 'contacto@craftart.cl', 'chile-shipping-for-woocommerce' ); ?>
                        </a>
                    </div>
                </div>
            </div>
            <?php
        }

        /**
         * Return plugins accessible by current user.
         *
         * @return array<int,array<string,mixed>>
         */
        private static function accessible_plugins() {
            $plugins = array();

            foreach ( self::$plugins as $plugin ) {
                if ( current_user_can( (string) $plugin['capability'] ) ) {
                    $plugins[] = $plugin;
                }
            }

            return $plugins;
        }

        /**
         * Pick the first capability the current user can access.
         *
         * @return string
         */
        private static function first_accessible_capability() {
            foreach ( self::$plugins as $plugin ) {
                $capability = (string) $plugin['capability'];

                if ( current_user_can( $capability ) ) {
                    return $capability;
                }
            }

            if ( current_user_can( 'manage_options' ) ) {
                return 'manage_options';
            }

            return '';
        }

        /**
         * Resolve the parent Suite menu slug. If the real CraftArt Suite is
         * installed, the bridge registers below that menu instead of creating
         * its own fallback Suite page.
         *
         * @return string
         */
        private static function parent_slug() {
            $external_slug = self::external_parent_slug();

            if ( '' !== $external_slug ) {
                return $external_slug;
            }

            return self::PARENT_SLUG;
        }

        /**
         * Find a parent slug from the real Suite plugin or from an existing
         * CraftArt Suite admin menu.
         *
         * @return string
         */
        private static function external_parent_slug() {
            if ( defined( 'CRAFTART_SUITE_PARENT_SLUG' ) && '' !== (string) CRAFTART_SUITE_PARENT_SLUG ) {
                return sanitize_key( (string) CRAFTART_SUITE_PARENT_SLUG );
            }

            if ( defined( 'CRAFTART_SUITE_SLUG' ) && '' !== (string) CRAFTART_SUITE_SLUG ) {
                return sanitize_key( (string) CRAFTART_SUITE_SLUG );
            }

            if ( class_exists( '\CraftArt_Suite_UI' ) && is_callable( array( '\CraftArt_Suite_UI', 'get_parent_slug' ) ) ) {
                $slug = call_user_func( array( '\CraftArt_Suite_UI', 'get_parent_slug' ) );
                if ( '' !== (string) $slug ) {
                    return sanitize_key( (string) $slug );
                }
            }

            if ( class_exists( '\CraftArt\Suite\UI' ) && is_callable( array( '\CraftArt\Suite\UI', 'get_parent_slug' ) ) ) {
                $slug = call_user_func( array( '\CraftArt\Suite\UI', 'get_parent_slug' ) );
                if ( '' !== (string) $slug ) {
                    return sanitize_key( (string) $slug );
                }
            }

            foreach ( self::known_suite_parent_slugs() as $slug ) {
                if ( self::menu_slug_exists( $slug ) ) {
                    return $slug;
                }
            }

            $title_slug = self::menu_slug_by_title( 'CraftArt Suite' );
            if ( '' !== $title_slug ) {
                return $title_slug;
            }

            return '';
        }

        /**
         * Known parent slugs used by CraftArt Suite versions.
         *
         * @return array<int,string>
         */
        private static function known_suite_parent_slugs() {
            return array(
                'craftart-suite',
                'craftart-suite-core',
                'craftart-suite-dashboard',
                'craftart-suite-ui-core',
                'ca-suite-core',
            );
        }

        /**
         * Whether a menu slug already exists.
         *
         * @param string $slug Menu slug.
         * @return bool
         */
        private static function menu_slug_exists( $slug ) {
            global $menu;

            if ( ! is_array( $menu ) ) {
                return false;
            }

            foreach ( $menu as $item ) {
                if ( isset( $item[2] ) && $slug === $item[2] ) {
                    return true;
                }
            }

            return false;
        }

        /**
         * Find a top-level menu slug by visible menu title.
         *
         * @param string $title Menu title to look for.
         * @return string
         */
        private static function menu_slug_by_title( $title ) {
            global $menu;

            if ( ! is_array( $menu ) ) {
                return '';
            }

            foreach ( $menu as $item ) {
                $menu_title = isset( $item[0] ) ? wp_strip_all_tags( (string) $item[0] ) : '';
                $menu_slug  = isset( $item[2] ) ? sanitize_key( (string) $item[2] ) : '';

                if ( '' !== $menu_slug && 0 === strcasecmp( $menu_title, $title ) ) {
                    return $menu_slug;
                }
            }

            return '';
        }

        /**
         * Current admin.php?page slug.
         *
         * @return string
         */
        private static function current_page_slug() {
            $page = filter_input( INPUT_GET, 'page', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
            return $page ? sanitize_key( $page ) : '';
        }

        /**
         * Whether the current request is the Suite parent page.
         *
         * @return bool
         */
        private static function is_parent_screen() {
            return self::parent_slug() === self::current_page_slug();
        }

        /**
         * Whether the current request belongs to a registered CraftArt plugin.
         *
         * @return bool
         */
        private static function is_registered_plugin_screen() {
            $page = self::current_page_slug();
            return '' !== $page && isset( self::$plugins[ $page ] );
        }

        /**
         * Whether shared Suite UI assets should be loaded.
         *
         * @return bool
         */
        private static function is_suite_screen() {
            return self::is_parent_screen() || self::is_registered_plugin_screen();
        }
    }
}
