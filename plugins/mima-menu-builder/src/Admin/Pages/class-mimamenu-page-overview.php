<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class MimaMenu_Page_Overview {

    private $wpdb;

    public function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
    }

    public function render() {
        $active_languages  = $this->normalize_languages( get_option( 'mimamenu_active_languages', array( 'en' ) ) );
        $active_currencies = $this->normalize_currencies( get_option( 'mimamenu_active_currencies', array( 'USD' ) ) );

        $counts        = $this->get_counts();
        $order_stats   = $this->get_order_stats();
        $recent_items  = $this->get_recent_items();
        $recent_cats   = $this->get_recent_categories();
        $recent_groups = mimamenu_is_pro_enabled() ? $this->get_recent_groups() : array();

        $default_lang = $active_languages[0] ?? 'en';
        $default_cur  = $active_currencies[0] ?? 'USD';
        ?>
        <div class="wrap em-overview-wrap">
            <div class="em-overview-head" style="display:flex;align-items:flex-start;justify-content:space-between;gap:16px;margin-bottom:8px;">
                <div>
                    <h1 class="mimamenu-page-title"><?php echo esc_html__( 'Mima Menu Builder Overview', 'mima-menu-builder' ); ?></h1>
                    <p class="mimamenu-page-description em-overview-subtitle"><?php echo esc_html__( 'A quick snapshot of your menu content and display tools.', 'mima-menu-builder' ); ?></p>
                </div>
                <div class="em-overview-head-actions" style="margin-left:auto;display:flex;align-items:center;gap:10px;flex-wrap:wrap;justify-content:flex-end;">
                    <a class="em-btn em-btn-green" href="<?php echo esc_url( admin_url( 'admin.php?page=mimamenu_items' ) ); ?>">+ <?php echo esc_html__( 'Add New Item', 'mima-menu-builder' ); ?></a>
                </div>
            </div>

            <div class="em-section-label" style="margin-top:8px;font-size:12px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:.08em;"><?php echo esc_html__( 'Menu Snapshot', 'mima-menu-builder' ); ?></div>
            <div class="em-grid em-grid-4" style="margin-top:14px;">
                <?php
                $this->render_kpi_card( $counts['cats'], 'Categories', $counts['cats_avail'], 'mimamenu_categories' );
                $this->render_kpi_card( $counts['items'], 'Items', $counts['items_avail'], 'mimamenu_items', $counts['items_best'] );
                $this->render_simple_link_card( 'Theme Customizer', __('Customize your menu look.', 'mima-menu-builder'), 'mimamenu_theme_customizer' );
                $this->render_simple_link_card( 'Reception Display', __('Create a tablet display for your venue.', 'mima-menu-builder'), 'mimamenu_screensaver' );
                ?>
            </div>

            <div class="em-grid em-grid-4" style="margin-top:14px;">
                <div class="em-card">
                    <div class="em-card-title"><?php echo esc_html__( 'Languages', 'mima-menu-builder' ); ?></div>
                    <div class="em-chiprow">
                        <?php foreach ( $active_languages as $ln ) : ?>
                            <span class="em-chip"><?php echo esc_html( $ln ); ?></span>
                        <?php endforeach; ?>
                    </div>
                    <div class="em-meta">
                        <strong><?php echo esc_html__( 'Default:', 'mima-menu-builder' ); ?></strong>
                        <?php echo esc_html( $default_lang ); ?>
                    </div>
                </div>

                <div class="em-card">
                    <div class="em-card-title"><?php echo esc_html__( 'Currencies', 'mima-menu-builder' ); ?></div>
                    <div class="em-chiprow">
                        <?php foreach ( $active_currencies as $c ) : ?>
                            <span class="em-chip"><?php echo esc_html( $c ); ?></span>
                        <?php endforeach; ?>
                    </div>
                    <div class="em-meta">
                        <strong><?php echo esc_html__( 'Default:', 'mima-menu-builder' ); ?></strong>
                        <?php echo esc_html( $default_cur ); ?>
                    </div>
                </div>

                <div class="em-card">
                    <div class="em-card-title"><?php echo esc_html__( 'Add-ons', 'mima-menu-builder' ); ?></div>
                    <div class="em-meta"><?php echo esc_html__( 'Create simple item options for your menu items.', 'mima-menu-builder' ); ?></div>
                    <a class="em-btn em-btn-ghost" style="margin-top:12px;display:inline-flex;" href="<?php echo esc_url( admin_url( 'admin.php?page=mimamenu_addons' ) ); ?>">
                        <?php echo esc_html__( 'Manage Add-ons', 'mima-menu-builder' ); ?>
                    </a>
                </div>

                <div class="em-card">
                    <div class="em-card-title"><?php echo esc_html__( 'Quick Actions', 'mima-menu-builder' ); ?></div>
                    <div class="em-actions-col">
                        <a class="em-btn em-btn-green" href="<?php echo esc_url( admin_url( 'admin.php?page=mimamenu_items' ) ); ?>">
                            + <?php echo esc_html__( 'Add New Item', 'mima-menu-builder' ); ?>
                        </a>
                        <a class="em-btn em-btn-blue" href="<?php echo esc_url( admin_url( 'admin.php?page=mimamenu_categories' ) ); ?>">
                            + <?php echo esc_html__( 'Add New Category', 'mima-menu-builder' ); ?>
                        </a>
                        <a class="em-btn em-btn-ghost" href="<?php echo esc_url( admin_url( 'admin.php?page=mimamenu_screensaver' ) ); ?>">
                            <?php echo esc_html__( 'Reception Display', 'mima-menu-builder' ); ?>
                        </a>
                    </div>
                </div>
            </div>

            <?php $this->render_recent_items_table( $recent_items, $active_languages, $default_cur ); ?>

            <div class="em-grid em-grid-2" style="margin-top:16px;">
                <?php
                $this->render_recent_categories( $recent_cats, $active_languages );
                if ( mimamenu_is_pro_enabled() ) {
                    $this->render_recent_groups( $recent_groups, $active_languages );
                }
                ?>
            </div>
        </div>
        <?php
    }

    private function normalize_languages( $opt ) {
        if ( is_string( $opt ) ) {
            $opt = preg_split( '/[,\s]+/', $opt, -1, PREG_SPLIT_NO_EMPTY );
        }

        $langs = array();
        foreach ( (array) $opt as $key => $value ) {
            if ( is_string( $key ) && $key !== '' ) {
                $langs[] = strtolower( sanitize_text_field( $key ) );
            } elseif ( is_string( $value ) ) {
                $langs[] = strtolower( sanitize_text_field( $value ) );
            } elseif ( is_array( $value ) && ! empty( $value['code'] ) ) {
                $langs[] = strtolower( sanitize_text_field( $value['code'] ) );
            } elseif ( is_object( $value ) && ! empty( $value->code ) ) {
                $langs[] = strtolower( sanitize_text_field( $value->code ) );
            }
        }

        $langs = array_values( array_unique( array_filter( $langs ) ) );
        return $langs ?: array( 'en' );
    }

    private function normalize_currencies( $opt ) {
        if ( is_string( $opt ) ) {
            $opt = preg_split( '/[,\s]+/', $opt, -1, PREG_SPLIT_NO_EMPTY );
        }

        $currencies = array();
        foreach ( (array) $opt as $value ) {
            if ( is_string( $value ) ) {
                $currencies[] = $this->canonical_currency( $value );
            }
        }

        $currencies = array_values( array_unique( array_filter( $currencies ) ) );
        return $currencies ?: array( 'USD' );
    }

    private function canonical_currency( $value ) {
        $value = strtoupper( preg_replace( '/[^A-Z0-9_]/', '', (string) $value ) );
        if ( 'QR' === $value ) {
            return 'QAR';
        }
        if ( 'SR' === $value ) {
            return 'SAR';
        }
        return $value ?: 'USD';
    }

    private function table( $suffix ) {
        return $this->wpdb->prefix . $suffix;
    }

    private function table_exists( $table_name ) {
        $like = $this->wpdb->esc_like( $table_name );
        $sql  = $this->wpdb->prepare( 'SHOW TABLES LIKE %s', $like );
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery -- Prepared query stored in a variable for readability.
        return (string) $this->wpdb->get_var( $sql ) === $table_name;
    }

    private function column_exists( $table_name, $column_name ) {
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Dynamic table name belongs to this plugin and is built from $wpdb->prefix.
        $sql = $this->wpdb->prepare( "SHOW COLUMNS FROM `{$table_name}` LIKE %s", $column_name );
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery -- Prepared query stored in a variable for readability.
        return ! empty( $this->wpdb->get_var( $sql ) );
    }

    private function count_rows( $table_name, $available_only = false ) {
        if ( ! $this->table_exists( $table_name ) ) {
            return 0;
        }

        if ( $available_only && $this->column_exists( $table_name, 'available' ) ) {
            // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Dynamic database identifier is plugin-owned and sanitized before query execution. Dynamic table name belongs to this plugin and is built from $wpdb->prefix.
            return (int) $this->wpdb->get_var( "SELECT COUNT(*) FROM `{$table_name}` WHERE available = 1" );
        }

        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Dynamic database identifier is plugin-owned and sanitized before query execution. Dynamic table name belongs to this plugin and is built from $wpdb->prefix.
        return (int) $this->wpdb->get_var( "SELECT COUNT(*) FROM `{$table_name}`" );
    }

    private function get_counts() {
        $items_table       = $this->table( 'mimamenu_items' );
        $cats_table        = $this->table( 'mimamenu_categories' );
        $groups_table      = $this->table( 'mimamenu_addon_groups' );
        $addon_items_table = $this->table( 'mimamenu_addon_items' );

        $items_best = 0;
        if ( $this->table_exists( $items_table ) && $this->column_exists( $items_table, 'best_seller' ) ) {
            // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Dynamic database identifier is plugin-owned and sanitized before query execution. Dynamic table name belongs to this plugin and is built from $wpdb->prefix.
            $items_best = (int) $this->wpdb->get_var( "SELECT COUNT(*) FROM `{$items_table}` WHERE best_seller = 1" );
        }

        return array(
            'cats'         => $this->count_rows( $cats_table ),
            'cats_avail'   => $this->count_rows( $cats_table, true ),
            'items'        => $this->count_rows( $items_table ),
            'items_avail'  => $this->count_rows( $items_table, true ),
            'items_best'   => $items_best,
            'groups'       => $this->count_rows( $groups_table ),
            'groups_avail' => $this->count_rows( $groups_table, true ),
            'addon_items'  => $this->count_rows( $addon_items_table ),
            'addon_avail'  => $this->count_rows( $addon_items_table, true ),
        );
    }

    private function get_order_stats() {
        $orders_table = $this->table( 'mimamenu_orders' );
        $stats = array(
            'currency'      => 'USD',
            'total_orders'  => 0,
            'today_orders'  => 0,
            'today_sales'   => 0,
            'pending'       => 0,
            'scheduled'     => 0,
            'preparing'     => 0,
            'ready'         => 0,
            'completed'     => 0,
            'average_total' => 0,
        );

        if ( ! $this->table_exists( $orders_table ) ) {
            return $stats;
        }

        $default_currencies = $this->normalize_currencies( get_option( 'mimamenu_active_currencies', array( 'USD' ) ) );
        $stats['currency']  = $default_currencies[0] ?? 'USD';
        $today              = current_time( 'Y-m-d' );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
        $stats['total_orders'] = (int) $this->wpdb->get_var( "SELECT COUNT(*) FROM `{$orders_table}`" );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
        $stats['today_orders'] = (int) $this->wpdb->get_var( $this->wpdb->prepare( "SELECT COUNT(*) FROM `{$orders_table}` WHERE DATE(created_at) = %s", $today ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
        $stats['today_sales']  = (float) $this->wpdb->get_var( $this->wpdb->prepare( "SELECT COALESCE(SUM(total),0) FROM `{$orders_table}` WHERE DATE(created_at) = %s", $today ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
        $stats['average_total'] = (float) $this->wpdb->get_var( "SELECT COALESCE(AVG(total),0) FROM `{$orders_table}`" );
        $stats['pending']      = $this->count_orders_by_status( $orders_table, 'pending' );
        $stats['scheduled']    = $this->count_orders_by_status( $orders_table, 'scheduled' );
        $stats['preparing']    = $this->count_orders_by_status( $orders_table, 'preparing' );
        $stats['ready']        = $this->count_orders_by_status( $orders_table, 'ready' );
        $stats['completed']    = $this->count_orders_by_status( $orders_table, 'completed' );

        if ( $this->column_exists( $orders_table, 'currency' ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
            $currency = $this->wpdb->get_var( "SELECT currency FROM `{$orders_table}` WHERE currency IS NOT NULL AND currency <> '' ORDER BY id DESC LIMIT 1" );
            if ( is_string( $currency ) && $currency !== '' ) {
                $stats['currency'] = $this->canonical_currency( $currency );
            }
        }

        return $stats;
    }

    private function count_orders_by_status( $orders_table, $status ) {
        $status = strtolower( (string) $status );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is generated from the plugin-owned orders table and the status value is prepared.
        return (int) $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT COUNT(*) FROM `{$orders_table}` WHERE LOWER(status) = %s",
                $status
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
    }

    private function get_recent_items() {
        $items_table = $this->table( 'mimamenu_items' );
        if ( ! $this->table_exists( $items_table ) ) {
            return array();
        }

        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Dynamic database identifier is plugin-owned and sanitized before query execution. Dynamic table name belongs to this plugin and is built from $wpdb->prefix.
        return $this->wpdb->get_results( "SELECT * FROM `{$items_table}` ORDER BY id DESC LIMIT 8" );
    }

    private function get_recent_categories() {
        $cats_table = $this->table( 'mimamenu_categories' );
        if ( ! $this->table_exists( $cats_table ) ) {
            return array();
        }

        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Dynamic database identifier is plugin-owned and sanitized before query execution. Dynamic table name belongs to this plugin and is built from $wpdb->prefix.
        return $this->wpdb->get_results( "SELECT * FROM `{$cats_table}` ORDER BY id DESC LIMIT 6" );
    }

    private function get_recent_groups() {
        $groups_table      = $this->table( 'mimamenu_addon_groups' );
        $addon_items_table = $this->table( 'mimamenu_addon_items' );

        if ( ! $this->table_exists( $groups_table ) ) {
            return array();
        }

        if ( $this->table_exists( $addon_items_table ) && $this->column_exists( $addon_items_table, 'group_id' ) ) {
            // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- Dynamic database identifier is plugin-owned and sanitized before query execution.
            return $this->wpdb->get_results(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Dynamic table name belongs to this plugin and is built from $wpdb->prefix.
                "SELECT g.*, (SELECT COUNT(*) FROM `{$addon_items_table}` ai WHERE ai.group_id = g.id) AS items_count FROM `{$groups_table}` g ORDER BY g.id DESC LIMIT 6"
            );
        }

        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Dynamic database identifier is plugin-owned and sanitized before query execution. Dynamic table name belongs to this plugin and is built from $wpdb->prefix.
        $rows = $this->wpdb->get_results( "SELECT * FROM `{$groups_table}` ORDER BY id DESC LIMIT 6" );
        foreach ( $rows as $row ) {
            $row->items_count = 0;
        }
        return $rows;
    }

    private function get_localized_name( $row, $langs ) {
        $props = is_object( $row ) ? get_object_vars( $row ) : (array) $row;

        foreach ( (array) $langs as $ln ) {
            $key = 'name_' . strtolower( (string) $ln );
            if ( ! empty( $props[ $key ] ) ) {
                return (string) $props[ $key ];
            }
        }

        if ( ! empty( $props['name_en'] ) ) {
            return (string) $props['name_en'];
        }

        if ( ! empty( $props['name'] ) ) {
            return (string) $props['name'];
        }

        return '—';
    }

    private function get_price_value( $row, $default_cur ) {
        $props = is_object( $row ) ? get_object_vars( $row ) : (array) $row;
        $aliases = array_unique( array( $this->canonical_currency( $default_cur ), strtoupper( (string) $default_cur ) ) );

        foreach ( $aliases as $cur ) {
            $key = 'price_' . $cur;
            if ( isset( $props[ $key ] ) && $props[ $key ] !== '' && $props[ $key ] !== null ) {
                return (float) $props[ $key ];
            }
        }

        if ( isset( $props['price'] ) && $props['price'] !== '' && $props['price'] !== null ) {
            return (float) $props['price'];
        }

        return 0;
    }

    private function get_item_category_label( $row, $langs ) {
        $props      = is_object( $row ) ? get_object_vars( $row ) : (array) $row;
        $cats_table = $this->table( 'mimamenu_categories' );

        if ( ! $this->table_exists( $cats_table ) ) {
            return '—';
        }

        $cat_id = 0;
        foreach ( array( 'cat_id', 'category_id' ) as $key ) {
            if ( ! empty( $props[ $key ] ) ) {
                $cat_id = (int) $props[ $key ];
                break;
            }
        }

        if ( ! $cat_id ) {
            return '—';
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
        $cat = $this->wpdb->get_row( $this->wpdb->prepare( "SELECT * FROM `{$cats_table}` WHERE id = %d LIMIT 1", $cat_id ) );
        if ( ! $cat ) {
            return '—';
        }

        return $this->get_localized_name( $cat, $langs );
    }

    private function get_group_name_by_lang( $row, $lang ) {
        $props = is_object( $row ) ? get_object_vars( $row ) : (array) $row;
        $lang  = strtolower( (string) $lang );

        $key = 'name_' . $lang;
        if ( ! empty( $props[ $key ] ) ) {
            return (string) $props[ $key ];
        }

        if ( ! empty( $props['names'] ) ) {
            $names = json_decode( (string) $props['names'], true );
            if ( is_array( $names ) ) {
                if ( ! empty( $names[ $lang ] ) ) {
                    return (string) $names[ $lang ];
                }
                foreach ( $names as $value ) {
                    if ( is_string( $value ) && $value !== '' ) {
                        return $value;
                    }
                }
            }
        }

        return '—';
    }

    private function render_kpi_card( $value, $label, $available, $page, $best = null ) {
        ?>
        <div class="em-card em-kpi">
            <div class="em-kpi-value"><?php echo esc_html( $value ); ?></div>
            <div class="em-kpi-label"><?php echo esc_html( $label ); ?></div>

            <div class="em-kpi-sub">
                <?php echo esc_html( $available ); ?> <?php echo esc_html__( 'available', 'mima-menu-builder' ); ?>
                <?php if ( null !== $best ) : ?>
                    · <?php echo esc_html( $best ); ?> <?php echo esc_html__( 'best', 'mima-menu-builder' ); ?>
                <?php endif; ?>
            </div>

            <div class="em-kpi-actions">
                <a class="em-btn-sm em-blue" href="<?php echo esc_url( admin_url( "admin.php?page={$page}" ) ); ?>">
                    <?php echo esc_html__( 'Manage', 'mima-menu-builder' ); ?>
                </a>
                <?php if ( 'mimamenu_items' === $page || 'mimamenu_categories' === $page ) : ?>
                    <a class="em-btn-sm em-ghost" href="<?php echo esc_url( admin_url( "admin.php?page={$page}" ) ); ?>">
                        + <?php echo esc_html__( 'Add', 'mima-menu-builder' ); ?>
                    </a>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    private function render_simple_link_card( $label, $sub, $page_slug ) {
        ?>
        <div class="em-card">
            <div class="em-card-title"><?php echo esc_html( $label ); ?></div>
            <div class="em-meta"><?php echo esc_html( $sub ); ?></div>
            <a class="em-btn em-btn-ghost" style="margin-top:14px;display:inline-flex;" href="<?php echo esc_url( admin_url( 'admin.php?page=' . sanitize_key( $page_slug ) ) ); ?>">
                <?php echo esc_html__( 'Manage', 'mima-menu-builder' ); ?>
            </a>
        </div>
        <?php
    }

    private function render_metric_card( $value, $label, $sub, $accent_class = '' ) {
        ?>
        <div class="em-card em-kpi em-order-kpi <?php echo esc_attr( $accent_class ); ?>">
            <div class="em-kpi-value"><?php echo esc_html( $value ); ?></div>
            <div class="em-kpi-label"><?php echo esc_html( $label ); ?></div>
            <div class="em-kpi-sub"><?php echo esc_html( $sub ); ?></div>
        </div>
        <?php
    }

    private function format_money( $amount, $currency ) {
        return $this->canonical_currency( $currency ) . ' ' . number_format_i18n( (float) $amount, 2 );
    }

    private function render_recent_items_table( $rows, $langs, $default_cur ) {
        ?>
        <div class="em-card big" style="margin-top:16px;">
            <div class="em-card-title"><?php echo esc_html__( 'Recent Items', 'mima-menu-builder' ); ?></div>

            <table class="em-table">
                <thead>
                    <tr>
                        <th><?php echo esc_html__( 'ID', 'mima-menu-builder' ); ?></th>
                        <th><?php echo esc_html__( 'Category', 'mima-menu-builder' ); ?></th>
                        <?php foreach ( $langs as $ln ) : ?>
                            <th><?php echo esc_html( 'Name (' . $ln . ')' ); ?></th>
                        <?php endforeach; ?>
                        <th><?php echo esc_html__( 'Price', 'mima-menu-builder' ); ?></th>
                        <th><?php echo esc_html__( 'Avail', 'mima-menu-builder' ); ?></th>
                    </tr>
                </thead>

                <tbody>
                <?php if ( ! $rows ) : ?>
                    <tr>
                        <td colspan="<?php echo esc_attr( 5 + count( $langs ) ); ?>">
                            <?php echo esc_html__( 'No items yet.', 'mima-menu-builder' ); ?>
                        </td>
                    </tr>
                <?php else : foreach ( $rows as $r ) : ?>
                    <tr>
                        <td>#<?php echo esc_html( (int) $r->id ); ?></td>
                        <td><?php echo esc_html( $this->get_item_category_label( $r, $langs ) ); ?></td>

                        <?php foreach ( $langs as $ln ) : ?>
                            <td><?php echo esc_html( $this->get_localized_name_for_lang( $r, $ln ) ); ?></td>
                        <?php endforeach; ?>

                        <td><?php echo esc_html( number_format_i18n( $this->get_price_value( $r, $default_cur ), 2 ) ); ?></td>
                        <td><?php echo esc_html( ! empty( $r->available ) ? 'Yes' : 'No' ); ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    private function get_localized_name_for_lang( $row, $lang ) {
        $props = is_object( $row ) ? get_object_vars( $row ) : (array) $row;
        $key = 'name_' . strtolower( (string) $lang );
        if ( ! empty( $props[ $key ] ) ) {
            return (string) $props[ $key ];
        }
        return $this->get_localized_name( $row, array( $lang ) );
    }

    private function render_recent_categories( $rows, $langs ) {
        ?>
        <div class="em-card">
            <div class="em-card-title"><?php echo esc_html__( 'Recent Categories', 'mima-menu-builder' ); ?></div>

            <table class="em-table">
                <thead>
                    <tr>
                        <th><?php echo esc_html__( 'ID', 'mima-menu-builder' ); ?></th>
                        <?php foreach ( $langs as $ln ) : ?>
                            <th><?php echo esc_html( 'Name (' . $ln . ')' ); ?></th>
                        <?php endforeach; ?>
                        <th><?php echo esc_html__( 'Avail', 'mima-menu-builder' ); ?></th>
                    </tr>
                </thead>

                <tbody>
                <?php if ( ! $rows ) : ?>
                    <tr>
                        <td colspan="<?php echo esc_attr( 2 + count( $langs ) ); ?>">
                            <?php echo esc_html__( 'No categories yet.', 'mima-menu-builder' ); ?>
                        </td>
                    </tr>
                <?php else : foreach ( $rows as $c ) : ?>
                    <tr>
                        <td>#<?php echo esc_html( (int) $c->id ); ?></td>
                        <?php foreach ( $langs as $ln ) : ?>
                            <td><?php echo esc_html( $this->get_localized_name_for_lang( $c, $ln ) ); ?></td>
                        <?php endforeach; ?>
                        <td><?php echo esc_html( ! empty( $c->available ) ? 'Yes' : 'No' ); ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    private function render_recent_groups( $rows, $langs ) {
        ?>
        <div class="em-card">
            <div class="em-card-title"><?php echo esc_html__( 'Recent Choice Groups', 'mima-menu-builder' ); ?></div>

            <table class="em-table">
                <thead>
                    <tr>
                        <th><?php echo esc_html__( 'ID', 'mima-menu-builder' ); ?></th>
                        <?php foreach ( $langs as $ln ) : ?>
                            <th><?php echo esc_html( 'Name (' . $ln . ')' ); ?></th>
                        <?php endforeach; ?>
                        <th><?php echo esc_html__( 'Items', 'mima-menu-builder' ); ?></th>
                        <th><?php echo esc_html__( 'Avail', 'mima-menu-builder' ); ?></th>
                    </tr>
                </thead>

                <tbody>
                <?php if ( ! $rows ) : ?>
                    <tr>
                        <td colspan="<?php echo esc_attr( 3 + count( $langs ) ); ?>">
                            <?php echo esc_html__( 'No groups yet.', 'mima-menu-builder' ); ?>
                        </td>
                    </tr>
                <?php else : foreach ( $rows as $g ) : ?>
                    <tr>
                        <td>#<?php echo esc_html( (int) $g->id ); ?></td>
                        <?php foreach ( $langs as $ln ) : ?>
                            <td><?php echo esc_html( $this->get_group_name_by_lang( $g, $ln ) ); ?></td>
                        <?php endforeach; ?>
                        <td><?php echo esc_html( (int) ( $g->items_count ?? 0 ) ); ?></td>
                        <td><?php echo esc_html( ! empty( $g->available ) ? 'Yes' : 'No' ); ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }
}
