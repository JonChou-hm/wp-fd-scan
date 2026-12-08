<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- This admin page reads and writes Mima Menu Builder custom database tables.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching -- These admin actions must reflect the latest custom-table data immediately.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table names are generated internally and escaped before interpolation.
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table names are generated internally and escaped before interpolation.
// phpcs:disable WordPress.Security.NonceVerification.Missing -- POST actions are verified once in handle_post() before dispatching to action handlers.
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Admin GET parameters here only control view state and are sanitized before use.

class MimaMenu_Page_Menus {

    private $wpdb;

    public function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
    }

    private function table( $name ) {
        return esc_sql( $this->wpdb->prefix . $name );
    }

    private function localized_item_name( $item, $lang = 'en' ) {
        $lang = sanitize_key( $lang ?: 'en' );
        $props = is_object( $item ) ? get_object_vars( $item ) : (array) $item;
        if ( ! empty( $props[ 'name_' . $lang ] ) ) {
            return (string) $props[ 'name_' . $lang ];
        }
        if ( ! empty( $props['name_en'] ) ) {
            return (string) $props['name_en'];
        }
        foreach ( $props as $key => $value ) {
            if ( strpos( (string) $key, 'name_' ) === 0 && trim( (string) $value ) !== '' ) {
                return (string) $value;
            }
        }
        return 'Item #' . ( isset( $props['id'] ) ? absint( $props['id'] ) : '' );
    }


    private function localized_category_name( $category, $lang = 'en' ) {
        $lang = sanitize_key( $lang ?: 'en' );
        $props = is_object( $category ) ? get_object_vars( $category ) : (array) $category;
        if ( ! empty( $props[ 'name_' . $lang ] ) ) {
            return (string) $props[ 'name_' . $lang ];
        }
        if ( ! empty( $props['name_en'] ) ) {
            return (string) $props['name_en'];
        }
        foreach ( $props as $key => $value ) {
            if ( strpos( (string) $key, 'name_' ) === 0 && trim( (string) $value ) !== '' ) {
                return (string) $value;
            }
        }
        return __( 'Uncategorized', 'mima-menu-builder' );
    }

    public function handle_post() {
        if ( empty( $_POST['mimamenu_menus_action'] ) ) {
            return;
        }

        if ( ! mimamenu_user_can_manage_plugin() ) {
            wp_die( esc_html__( 'Forbidden', 'mima-menu-builder' ) );
        }

        if ( empty( $_POST['mimamenu_menus_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mimamenu_menus_nonce'] ) ), 'mimamenu_menus' ) ) {
            wp_safe_redirect( add_query_arg( [ 'page' => 'mimamenu_menus', 'msg' => 'bad_nonce' ], admin_url( 'admin.php' ) ) );
            exit;
        }

        $action = sanitize_key( wp_unslash( $_POST['mimamenu_menus_action'] ) );
        if ( 'save' === $action ) {
            $this->save_menu();
        } elseif ( 'delete' === $action ) {
            $this->delete_menu();
        } elseif ( 'duplicate' === $action ) {
            $this->duplicate_menu();
        } elseif ( 'toggle_status' === $action ) {
            $this->toggle_menu_status();
        }
    }

    private function save_menu() {
        $wpdb = $this->wpdb;
        $menus_table = $this->table( 'mimamenu_menus' );
        $links_table = $this->table( 'mimamenu_menu_items' );

        $id = isset( $_POST['menu_id'] ) ? absint( $_POST['menu_id'] ) : 0;
        $name = isset( $_POST['menu_name'] ) ? sanitize_text_field( wp_unslash( $_POST['menu_name'] ) ) : '';
        $slug = isset( $_POST['menu_slug'] ) ? sanitize_title( wp_unslash( $_POST['menu_slug'] ) ) : '';
        $theme_id = 'theme1';
        $description = isset( $_POST['menu_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['menu_description'] ) ) : '';
        $status = ! empty( $_POST['menu_status'] ) ? 1 : 0;
        $is_default = ! empty( $_POST['menu_is_default'] ) ? 1 : 0;

        if ( '' === $name ) {
            $name = __( 'Untitled Menu', 'mima-menu-builder' );
        }
        if ( '' === $slug ) {
            $slug = sanitize_title( $name );
        }
        if ( '' === $slug ) {
            $slug = 'menu-' . time();
        }

        $available_themes = function_exists( 'mimamenu_get_available_themes' ) ? mimamenu_get_available_themes() : [ 'theme1' => 'Theme 1' ];
        if ( ! isset( $available_themes[ $theme_id ] ) ) {
            $theme_id = function_exists( 'ezm_get_active_theme' ) ? ezm_get_active_theme() : 'theme1';
        }

        $base_slug = $slug;
        $suffix = 2;
        while ( true ) {
            $existing_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$menus_table}` WHERE slug=%s LIMIT 1", $slug ) );
            if ( ! $existing_id || $existing_id === $id ) {
                break;
            }
            $slug = $base_slug . '-' . $suffix;
            $suffix++;
        }

        $now = current_time( 'mysql' );
        $data = [
            'name'        => $name,
            'slug'        => $slug,
            'theme_id'    => $theme_id,
            'description' => $description,
            'status'      => $status,
            'is_default'  => $is_default,
            'updated_at'  => $now,
        ];
        $formats = [ '%s', '%s', '%s', '%s', '%d', '%d', '%s' ];

        if ( $id > 0 ) {
            $wpdb->update( $menus_table, $data, [ 'id' => $id ], $formats, [ '%d' ] );
        } else {
            $data['created_at'] = $now;
            $data['sort_order'] = (int) $wpdb->get_var( "SELECT COALESCE(MAX(sort_order), 0) FROM `{$menus_table}`" ) + 1;
            $formats[] = '%s';
            $formats[] = '%d';
            $wpdb->insert( $menus_table, $data, $formats );
            $id = (int) $wpdb->insert_id;
        }

        if ( $is_default && $id > 0 ) {
            $wpdb->query( $wpdb->prepare( "UPDATE `{$menus_table}` SET is_default=0 WHERE id<>%d", $id ) );
            $wpdb->update( $menus_table, [ 'is_default' => 1, 'status' => 1 ], [ 'id' => $id ], [ '%d', '%d' ], [ '%d' ] );
        }

        $selected_items = [];
        if ( ! empty( $_POST['menu_items'] ) && is_array( $_POST['menu_items'] ) ) {
            $selected_items = array_values( array_unique( array_filter( array_map( 'absint', wp_unslash( $_POST['menu_items'] ) ) ) ) );
        }

        $wpdb->delete( $links_table, [ 'menu_id' => $id ], [ '%d' ] );
        $sort = 1;
        foreach ( $selected_items as $item_id ) {
            $wpdb->insert(
                $links_table,
                [ 'menu_id' => $id, 'item_id' => $item_id, 'sort_order' => $sort ],
                [ '%d', '%d', '%d' ]
            );
            $sort++;
        }

        if ( function_exists( 'ezm_bump_theme_cache_version' ) ) {
            ezm_bump_theme_cache_version();
        }

        wp_safe_redirect( add_query_arg( [ 'page' => 'mimamenu_menus', 'msg' => 'saved' ], admin_url( 'admin.php' ) ) );
        exit;
    }

    private function duplicate_menu() {
        $wpdb = $this->wpdb;
        $menus_table = $this->table( 'mimamenu_menus' );
        $links_table = $this->table( 'mimamenu_menu_items' );

        $source_id = isset( $_POST['menu_id'] ) ? absint( $_POST['menu_id'] ) : 0;
        if ( $source_id <= 0 ) {
            wp_safe_redirect( add_query_arg( [ 'page' => 'mimamenu_menus', 'msg' => 'missing' ], admin_url( 'admin.php' ) ) );
            exit;
        }

        $source = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$menus_table}` WHERE id=%d", $source_id ) );
        if ( ! $source ) {
            wp_safe_redirect( add_query_arg( [ 'page' => 'mimamenu_menus', 'msg' => 'missing' ], admin_url( 'admin.php' ) ) );
            exit;
        }

        /* translators: %s: menu name. */
        $base_name = sprintf( __( '%s Copy', 'mima-menu-builder' ), $source->name );
        $base_slug = sanitize_title( $source->slug . '-copy' );
        $name = $base_name;
        $slug = $base_slug;
        $suffix = 2;

        while ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$menus_table}` WHERE slug=%s LIMIT 1", $slug ) ) ) {
            $slug = $base_slug . '-' . $suffix;
            $suffix++;
        }

        $now = current_time( 'mysql' );
        $sort_order = (int) $wpdb->get_var( "SELECT COALESCE(MAX(sort_order), 0) FROM `{$menus_table}`" ) + 1;

        $wpdb->insert(
            $menus_table,
            [
                'name'        => $name,
                'slug'        => $slug,
                'theme_id'    => sanitize_key( $source->theme_id ),
                'description' => sanitize_textarea_field( $source->description ),
                'status'      => (int) $source->status,
                'is_default'  => 0,
                'sort_order'  => $sort_order,
                'created_at'  => $now,
                'updated_at'  => $now,
            ],
            [ '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%s' ]
        );

        $new_id = (int) $wpdb->insert_id;
        if ( $new_id > 0 ) {
            $links = $wpdb->get_results( $wpdb->prepare( "SELECT item_id, sort_order FROM `{$links_table}` WHERE menu_id=%d ORDER BY sort_order ASC, id ASC", $source_id ) );
            foreach ( (array) $links as $link ) {
                $wpdb->insert(
                    $links_table,
                    [ 'menu_id' => $new_id, 'item_id' => absint( $link->item_id ), 'sort_order' => absint( $link->sort_order ) ],
                    [ '%d', '%d', '%d' ]
                );
            }
        }

        if ( function_exists( 'ezm_bump_theme_cache_version' ) ) {
            ezm_bump_theme_cache_version();
        }

        wp_safe_redirect( add_query_arg( [ 'page' => 'mimamenu_menus', 'msg' => 'duplicated' ], admin_url( 'admin.php' ) ) );
        exit;
    }

    private function toggle_menu_status() {
        $wpdb = $this->wpdb;
        $menus_table = $this->table( 'mimamenu_menus' );

        $id = isset( $_POST['menu_id'] ) ? absint( $_POST['menu_id'] ) : 0;
        $status = ! empty( $_POST['menu_status'] ) ? 1 : 0;

        if ( $id <= 0 ) {
            wp_safe_redirect( add_query_arg( [ 'page' => 'mimamenu_menus', 'msg' => 'missing' ], admin_url( 'admin.php' ) ) );
            exit;
        }

        $wpdb->update(
            $menus_table,
            [
                'status'     => $status,
                'updated_at' => current_time( 'mysql' ),
            ],
            [ 'id' => $id ],
            [ '%d', '%s' ],
            [ '%d' ]
        );

        if ( function_exists( 'ezm_bump_theme_cache_version' ) ) {
            ezm_bump_theme_cache_version();
        }

        wp_safe_redirect( add_query_arg( [ 'page' => 'mimamenu_menus', 'msg' => 'status' ], admin_url( 'admin.php' ) ) );
        exit;
    }

    private function delete_menu() {
        $wpdb = $this->wpdb;
        $menus_table = $this->table( 'mimamenu_menus' );
        $links_table = $this->table( 'mimamenu_menu_items' );
        $id = isset( $_POST['menu_id'] ) ? absint( $_POST['menu_id'] ) : 0;
        if ( $id <= 0 ) {
            wp_safe_redirect( add_query_arg( [ 'page' => 'mimamenu_menus', 'msg' => 'missing' ], admin_url( 'admin.php' ) ) );
            exit;
        }

        $count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$menus_table}`" );
        if ( $count <= 1 ) {
            wp_safe_redirect( add_query_arg( [ 'page' => 'mimamenu_menus', 'msg' => 'last_menu' ], admin_url( 'admin.php' ) ) );
            exit;
        }

        $was_default = (int) $wpdb->get_var( $wpdb->prepare( "SELECT is_default FROM `{$menus_table}` WHERE id=%d", $id ) );
        $wpdb->delete( $links_table, [ 'menu_id' => $id ], [ '%d' ] );
        $wpdb->delete( $menus_table, [ 'id' => $id ], [ '%d' ] );

        if ( $was_default ) {
            $next_id = (int) $wpdb->get_var( "SELECT id FROM `{$menus_table}` ORDER BY id ASC LIMIT 1" );
            if ( $next_id > 0 ) {
                $wpdb->update( $menus_table, [ 'is_default' => 1, 'status' => 1 ], [ 'id' => $next_id ], [ '%d', '%d' ], [ '%d' ] );
            }
        }

        if ( function_exists( 'ezm_bump_theme_cache_version' ) ) {
            ezm_bump_theme_cache_version();
        }

        wp_safe_redirect( add_query_arg( [ 'page' => 'mimamenu_menus', 'msg' => 'deleted' ], admin_url( 'admin.php' ) ) );
        exit;
    }

    public function render() {
        if ( function_exists( 'mimamenu_ensure_default_menu' ) ) {
            mimamenu_ensure_default_menu();
        }

        $wpdb = $this->wpdb;
        $menus_table      = $this->table( 'mimamenu_menus' );
        $links_table      = $this->table( 'mimamenu_menu_items' );
        $items_table      = $this->table( 'mimamenu_items' );
        $categories_table = $this->table( 'mimamenu_categories' );

        $active_languages = get_option( 'mimamenu_active_languages', [ 'en' ] );
        if ( is_string( $active_languages ) ) {
            $active_languages = preg_split( '/[,\s]+/', $active_languages, -1, PREG_SPLIT_NO_EMPTY );
        }
        $default_lang = sanitize_key( (array_values( (array) $active_languages )[0] ?? 'en') );

        $themes = function_exists( 'mimamenu_get_available_themes' ) ? mimamenu_get_available_themes() : [ 'theme1' => 'Theme 1' ];
        $menus  = $wpdb->get_results( "SELECT * FROM `{$menus_table}` ORDER BY is_default DESC, sort_order ASC, id ASC" );

        $item_columns = $wpdb->get_col( "SHOW COLUMNS FROM `{$items_table}`", 0 );
        $item_cat_col = in_array( 'cat_id', $item_columns, true ) ? 'cat_id' : ( in_array( 'category_id', $item_columns, true ) ? 'category_id' : '' );
        $cat_select   = $item_cat_col ? ", {$item_cat_col} AS menu_category_id" : ", 0 AS menu_category_id";

        $items = $wpdb->get_results( "SELECT * {$cat_select} FROM `{$items_table}` ORDER BY CASE WHEN item_order IS NULL OR item_order <= 0 OR item_order >= 9999 THEN id ELSE item_order END ASC, id ASC" );
        $categories = $wpdb->get_results( "SELECT * FROM `{$categories_table}` ORDER BY CASE WHEN category_order IS NULL OR category_order <= 0 OR category_order >= 9999 THEN id ELSE category_order END ASC, id ASC" );

        $category_map = [];
        foreach ( (array) $categories as $category ) {
            $category_map[ absint( $category->id ) ] = $category;
        }

        $items_by_category = [];
        $uncat_key = 0;
        foreach ( (array) $items as $item ) {
            $cat_id = isset( $item->menu_category_id ) ? absint( $item->menu_category_id ) : 0;
            if ( ! isset( $category_map[ $cat_id ] ) ) {
                $cat_id = $uncat_key;
            }
            if ( ! isset( $items_by_category[ $cat_id ] ) ) {
                $items_by_category[ $cat_id ] = [];
            }
            $items_by_category[ $cat_id ][] = $item;
        }

        $ordered_category_ids = [];
        foreach ( (array) $categories as $category ) {
            $cat_id = absint( $category->id );
            if ( ! empty( $items_by_category[ $cat_id ] ) ) {
                $ordered_category_ids[] = $cat_id;
            }
        }
        if ( ! empty( $items_by_category[ $uncat_key ] ) ) {
            $ordered_category_ids[] = $uncat_key;
        }

        $menu_item_counts = [];
        $count_rows = $wpdb->get_results( "SELECT menu_id, COUNT(*) AS total_items FROM `{$links_table}` GROUP BY menu_id" );
        foreach ( (array) $count_rows as $row ) {
            $menu_item_counts[ absint( $row->menu_id ) ] = absint( $row->total_items );
        }

        $edit_id = isset( $_GET['edit_menu'] ) ? absint( $_GET['edit_menu'] ) : 0;
        $editing = $edit_id ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$menus_table}` WHERE id=%d", $edit_id ) ) : null;
        $show_form = (bool) $editing || ! empty( $_GET['add_new'] );
        $selected_ids = [];
        if ( $editing ) {
            $selected_ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT item_id FROM `{$links_table}` WHERE menu_id=%d ORDER BY sort_order ASC, id ASC", $editing->id ) ) );
        }
        $selected_count = $editing ? count( $selected_ids ) : count( $items );
        $total_count    = count( $items );

        $active_theme = function_exists( 'ezm_get_active_theme' ) ? ezm_get_active_theme() : 'theme1';
        $form_theme   = $editing && ! empty( $editing->theme_id ) ? sanitize_key( $editing->theme_id ) : sanitize_key( $active_theme );
        $form_status  = $editing ? (int) $editing->status : 1;
        $form_default = $editing ? (int) $editing->is_default : 0;
        ?>
        <div class="wrap mimamenu-page-wrap mimamenu-menus-wrap">
            <div class="mimamenu-page-header">
                <div>
                    <h1 class="mimamenu-page-title"><?php echo esc_html__( 'Menus', 'mima-menu-builder' ); ?></h1>
                    <p class="mimamenu-page-description"><?php echo esc_html__( 'Create separate menus for dine-in, catering, events, delivery, breakfast, and more. All menus use the Theme Customizer settings.', 'mima-menu-builder' ); ?></p>
                </div>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=mimamenu_menus&add_new=1' ) ); ?>" class="em-btn em-btn-primary mimamenu-add-menu-btn"><span>+</span> <?php echo esc_html__( 'Add New Menu', 'mima-menu-builder' ); ?></a>
            </div>

            <?php if ( ! empty( $_GET['msg'] ) ) : ?>
                <div class="notice notice-success is-dismissible"><p><?php echo esc_html__( 'Menu updated.', 'mima-menu-builder' ); ?></p></div>
            <?php endif; ?>

            <div class="mimamenu-menus-stack">
                <?php if ( $show_form ) : ?>
                <div class="em-card big em-compact mimamenu-menu-editor-card">
                    <div class="mimamenu-card-head">
                        <div>
                            <div class="em-card-title"><?php echo $editing ? esc_html__( 'Edit Menu', 'mima-menu-builder' ) : esc_html__( 'Create Menu', 'mima-menu-builder' ); ?></div>
                            <p class="mimamenu-card-subtitle"><?php echo esc_html__( 'Choose the name, status, and items that belong to this menu.', 'mima-menu-builder' ); ?></p>
                        </div>
                    </div>

                    <form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=mimamenu_menus' ) ); ?>" class="em-form">
                        <?php wp_nonce_field( 'mimamenu_menus', 'mimamenu_menus_nonce' ); ?>
                        <input type="hidden" name="mimamenu_menus_action" value="save">
                        <input type="hidden" name="menu_id" value="<?php echo esc_attr( $editing ? $editing->id : 0 ); ?>">

                        <div class="em-fieldgrid-2">
                            <div class="em-field">
                                <label><?php echo esc_html__( 'Menu Name', 'mima-menu-builder' ); ?></label>
                                <input type="text" name="menu_name" required value="<?php echo esc_attr( $editing->name ?? '' ); ?>" placeholder="Dine-in Menu">
                            </div>
                            <div class="em-field">
                                <label><?php echo esc_html__( 'Slug', 'mima-menu-builder' ); ?></label>
                                <input type="text" name="menu_slug" value="<?php echo esc_attr( $editing->slug ?? '' ); ?>" placeholder="dine-in">
                            </div>
                        </div>

                        <div class="em-fieldgrid-2">
                            <div class="em-field">
                                <label><?php echo esc_html__( 'Theme Customizer', 'mima-menu-builder' ); ?></label>
                                <input type="hidden" name="menu_theme_id" value="theme1">
                                <div class="mimamenu-design-note"><?php echo esc_html__( 'This menu uses the Theme Customizer settings.', 'mima-menu-builder' ); ?></div>
                            </div>
                            <div class="em-field">
                                <label><?php echo esc_html__( 'Description', 'mima-menu-builder' ); ?></label>
                                <input type="text" name="menu_description" value="<?php echo esc_attr( $editing->description ?? '' ); ?>" placeholder="Optional internal note">
                            </div>
                        </div>

                        <div class="mimamenu-status-row">
                            <label class="mimamenu-toggle-line">
                                <span class="switch"><input type="checkbox" name="menu_status" value="1" <?php checked( $form_status, 1 ); ?>><span class="slider"></span></span>
                                <span><?php echo esc_html__( 'Active', 'mima-menu-builder' ); ?></span>
                            </label>
                            <label class="mimamenu-toggle-line">
                                <span class="switch"><input type="checkbox" name="menu_is_default" value="1" <?php checked( $form_default, 1 ); ?>><span class="slider"></span></span>
                                <span><?php echo esc_html__( 'Default menu for [mimamenu]', 'mima-menu-builder' ); ?></span>
                            </label>
                        </div>

                        <div class="em-divider"></div>

                        <div class="mimamenu-picker-head">
                            <div>
                                <div class="em-card-title mimamenu-small-title"><?php echo esc_html__( 'Items in this menu', 'mima-menu-builder' ); ?></div>
                                <p class="em-muted"><?php echo esc_html__( 'Select items by category. Use the category checkbox to select or clear the whole category.', 'mima-menu-builder' ); ?></p>
                            </div>
                            <div class="mimamenu-picker-actions">
                                <span class="mimamenu-inline-counter"><strong id="mimamenu-selected-count"><?php echo esc_html( $selected_count ); ?></strong> / <?php echo esc_html( $total_count ); ?> <?php echo esc_html__( 'selected', 'mima-menu-builder' ); ?></span>
                                <button type="button" class="em-btn em-btn-ghost" id="mimamenu-select-all"><?php echo esc_html__( 'Select All', 'mima-menu-builder' ); ?></button>
                                <button type="button" class="em-btn em-btn-ghost" id="mimamenu-deselect-all"><?php echo esc_html__( 'Deselect All', 'mima-menu-builder' ); ?></button>
                            </div>
                        </div>

                        <div class="mimamenu-items-picker" id="mimamenu-items-picker">
                            <?php if ( empty( $items ) ) : ?>
                                <div class="em-empty-line"><?php echo esc_html__( 'No items yet. Add items first, then assign them to menus.', 'mima-menu-builder' ); ?></div>
                            <?php else : ?>
                                <?php foreach ( $ordered_category_ids as $index => $cat_id ) : ?>
                                    <?php
                                    $category_items = $items_by_category[ $cat_id ] ?? [];
                                    $category_label = $cat_id && isset( $category_map[ $cat_id ] ) ? $this->localized_category_name( $category_map[ $cat_id ], $default_lang ) : __( 'Uncategorized', 'mima-menu-builder' );
                                    $category_selected = 0;
                                    foreach ( $category_items as $category_item ) {
                                        $item_id = absint( $category_item->id );
                                        if ( in_array( $item_id, $selected_ids, true ) || ( ! $editing && empty( $selected_ids ) ) ) {
                                            $category_selected++;
                                        }
                                    }
                                    ?>
                                    <div class="mimamenu-category-group <?php echo 0 === $index ? 'is-open' : ''; ?>" data-category-group>
                                        <div class="mimamenu-category-bar">
                                            <button type="button" class="mimamenu-category-toggle" data-category-toggle aria-expanded="<?php echo 0 === $index ? 'true' : 'false'; ?>">
                                                <span class="mimamenu-plus">+</span>
                                            </button>
                                            <label class="mimamenu-category-selectline">
                                                <input type="checkbox" class="mimamenu-category-checkbox" data-category-checkbox>
                                                <span class="mimamenu-category-title"><?php echo esc_html( $category_label ); ?></span>
                                            </label>
                                            <span class="mimamenu-category-count"><span data-category-selected><?php echo esc_html( $category_selected ); ?></span> / <?php echo esc_html( count( $category_items ) ); ?></span>
                                            <div class="mimamenu-category-actions">
                                                <button type="button" class="mimamenu-mini-action" data-category-select><?php echo esc_html__( 'Select', 'mima-menu-builder' ); ?></button>
                                                <button type="button" class="mimamenu-mini-action" data-category-clear><?php echo esc_html__( 'Clear', 'mima-menu-builder' ); ?></button>
                                            </div>
                                        </div>
                                        <div class="mimamenu-category-items">
                                            <?php foreach ( $category_items as $item ) : ?>
                                                <?php $item_id = absint( $item->id ); ?>
                                                <label class="mimamenu-item-check">
                                                    <input type="checkbox" name="menu_items[]" value="<?php echo esc_attr( $item_id ); ?>" <?php checked( in_array( $item_id, $selected_ids, true ) || ( ! $editing && empty( $selected_ids ) ), true ); ?>>
                                                    <span><?php echo esc_html( $this->localized_item_name( $item, $default_lang ) ); ?></span>
                                                    <small>#<?php echo esc_html( $item_id ); ?></small>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>

                        <div class="em-actions-row mimamenu-form-actions">
                            <button type="submit" class="em-btn em-btn-green"><?php echo $editing ? esc_html__( 'Update Menu', 'mima-menu-builder' ) : esc_html__( 'Save Menu', 'mima-menu-builder' ); ?></button>
                            <a class="em-btn em-btn-ghost" href="<?php echo esc_url( admin_url( 'admin.php?page=mimamenu_menus' ) ); ?>"><?php echo esc_html__( 'Cancel', 'mima-menu-builder' ); ?></a>
                        </div>
                    </form>
                </div>
                <?php endif; ?>

                <div class="em-card big em-compact mimamenu-existing-card">
                    <div class="mimamenu-card-head">
                        <div>
                            <div class="em-card-title"><?php echo esc_html__( 'Existing Menus', 'mima-menu-builder' ); ?></div>
                            <p class="mimamenu-card-subtitle"><?php echo esc_html__( 'Copy shortcodes, preview menus, or edit menu settings.', 'mima-menu-builder' ); ?></p>
                        </div>
                    </div>
                    <table class="em-table mimamenu-menus-table">
                        <thead>
                            <tr>
                                <th><?php echo esc_html__( 'Menu', 'mima-menu-builder' ); ?></th>
                                <th><?php echo esc_html__( 'Theme', 'mima-menu-builder' ); ?></th>
                                <th><?php echo esc_html__( 'Items', 'mima-menu-builder' ); ?></th>
                                <th><?php echo esc_html__( 'Status', 'mima-menu-builder' ); ?></th>
                                <th><?php echo esc_html__( 'Shortcode', 'mima-menu-builder' ); ?></th>
                                <th><?php echo esc_html__( 'Actions', 'mima-menu-builder' ); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ( $menus as $menu ) : ?>
                                <?php $preview_url = add_query_arg( [ 'action' => 'mimamenu_embed', 'menu_id' => absint( $menu->id ), 'v' => time() ], admin_url( 'admin-ajax.php' ) ); ?>
                                <tr class="<?php echo ( $editing && absint( $editing->id ) === absint( $menu->id ) ) ? 'is-editing-menu' : ''; ?>">
                                    <td>
                                        <strong><?php echo esc_html( $menu->name ); ?></strong>
                                        <?php if ( ! empty( $menu->is_default ) ) : ?><span class="mimamenu-pill"><?php echo esc_html__( 'Default', 'mima-menu-builder' ); ?></span><?php endif; ?>
                                        <?php if ( $editing && absint( $editing->id ) === absint( $menu->id ) ) : ?><span class="mimamenu-pill mimamenu-pill-editing"><?php echo esc_html__( 'Editing', 'mima-menu-builder' ); ?></span><?php endif; ?>
                                        <?php if ( empty( $menu->status ) ) : ?><span class="mimamenu-pill mimamenu-pill-muted"><?php echo esc_html__( 'Inactive', 'mima-menu-builder' ); ?></span><?php endif; ?>
                                        <div class="em-muted">/<?php echo esc_html( $menu->slug ); ?></div>
                                    </td>
                                    <td><span class="mimamenu-theme-badge"><?php echo esc_html__( 'Theme Customizer', 'mima-menu-builder' ); ?></span></td>
                                    <td><span class="mimamenu-count-badge"><?php echo esc_html( $menu_item_counts[ absint( $menu->id ) ] ?? 0 ); ?></span></td>
                                    <td>
                                        <form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=mimamenu_menus' ) ); ?>" class="mimamenu-status-form">
                                            <?php wp_nonce_field( 'mimamenu_menus', 'mimamenu_menus_nonce' ); ?>
                                            <input type="hidden" name="mimamenu_menus_action" value="toggle_status">
                                            <input type="hidden" name="menu_id" value="<?php echo esc_attr( $menu->id ); ?>">
                                            <input type="hidden" name="menu_status" value="0">
                                            <label class="switch small mimamenu-table-switch" title="<?php echo esc_attr__( 'Active / inactive', 'mima-menu-builder' ); ?>">
                                                <input type="checkbox" name="menu_status" value="1" <?php checked( (int) $menu->status, 1 ); ?> onchange="this.form.submit();">
                                                <span class="slider"></span>
                                            </label>
                                        </form>
                                    </td>
                                    <td class="mimamenu-shortcode-cell">
                                        <?php $main_shortcode = '[mimamenu id="' . absint( $menu->id ) . '"]'; ?>
                                        <div class="mimamenu-shortcode-copy-wrap">
                                            <code><?php echo esc_html( $main_shortcode ); ?></code>
                                            <button type="button" class="mimamenu-copy-shortcode" data-copy="<?php echo esc_attr( $main_shortcode ); ?>" title="<?php echo esc_attr__( 'Copy shortcode', 'mima-menu-builder' ); ?>" aria-label="<?php echo esc_attr__( 'Copy shortcode', 'mima-menu-builder' ); ?>">
                                                <span class="dashicons dashicons-admin-page"></span>
                                                <span class="mimamenu-copy-text"><?php echo esc_html__( 'Copy', 'mima-menu-builder' ); ?></span>
                                            </button>
                                        </div>
                                    </td>
                                    <td class="mimamenu-actions-cell"><div class="mimamenu-actions-inner">
                                        <a class="em-btn-icon em-blue" href="<?php echo esc_url( $preview_url ); ?>" target="_blank" rel="noopener" title="<?php echo esc_attr__( 'View', 'mima-menu-builder' ); ?>" aria-label="<?php echo esc_attr__( 'View menu', 'mima-menu-builder' ); ?>"><span class="dashicons dashicons-visibility"></span></a>
                                        <a class="em-btn-icon em-green" href="<?php echo esc_url( admin_url( 'admin.php?page=mimamenu_menus&edit_menu=' . absint( $menu->id ) ) ); ?>" title="<?php echo esc_attr__( 'Edit', 'mima-menu-builder' ); ?>" aria-label="<?php echo esc_attr__( 'Edit menu', 'mima-menu-builder' ); ?>"><span class="dashicons dashicons-edit"></span></a>
                                        <form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=mimamenu_menus' ) ); ?>" class="mimamenu-inline-form">
                                            <?php wp_nonce_field( 'mimamenu_menus', 'mimamenu_menus_nonce' ); ?>
                                            <input type="hidden" name="mimamenu_menus_action" value="duplicate">
                                            <input type="hidden" name="menu_id" value="<?php echo esc_attr( $menu->id ); ?>">
                                            <button type="submit" class="em-btn-icon em-purple" title="<?php echo esc_attr__( 'Duplicate', 'mima-menu-builder' ); ?>" aria-label="<?php echo esc_attr__( 'Duplicate menu', 'mima-menu-builder' ); ?>"><span class="dashicons dashicons-admin-page"></span></button>
                                        </form>
                                        <form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=mimamenu_menus' ) ); ?>" class="mimamenu-inline-form" onsubmit="return confirm('<?php echo esc_js( __( 'Delete this menu?', 'mima-menu-builder' ) ); ?>');">
                                            <?php wp_nonce_field( 'mimamenu_menus', 'mimamenu_menus_nonce' ); ?>
                                            <input type="hidden" name="mimamenu_menus_action" value="delete">
                                            <input type="hidden" name="menu_id" value="<?php echo esc_attr( $menu->id ); ?>">
                                            <button type="submit" class="em-btn-icon em-red" title="<?php echo esc_attr__( 'Delete', 'mima-menu-builder' ); ?>" aria-label="<?php echo esc_attr__( 'Delete menu', 'mima-menu-builder' ); ?>"><span class="dashicons dashicons-trash"></span></button>
                                        </form>
                                    </div></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <style>
            .mimamenu-menus-wrap{
                max-width:1480px;
                overflow-x:hidden;
            }
            .mimamenu-menus-wrap .mimamenu-page-header{
                display:flex;
                align-items:flex-start;
                justify-content:space-between;
                gap:18px;
                margin:22px 0 18px;
            }
            .mimamenu-menus-wrap .mimamenu-page-title{
                margin:0 0 8px;
                font-size:32px;
                font-weight:800;
                letter-spacing:-.03em;
                color:#0f172a;
            }
            .mimamenu-menus-wrap .mimamenu-page-description{
                max-width:780px;
                margin:0;
                color:#64748b;
                font-size:14px;
                line-height:1.6;
            }
            .mimamenu-menus-wrap .em-btn{
                display:inline-flex;
                align-items:center;
                justify-content:center;
                gap:8px;
                min-height:38px;
                padding:9px 16px;
                border-radius:12px;
                border:1px solid transparent;
                font-weight:800;
                font-size:13px;
                line-height:1;
                text-decoration:none;
                cursor:pointer;
                box-sizing:border-box;
                transition:background .15s ease,border-color .15s ease,box-shadow .15s ease,transform .15s ease;
            }
            .mimamenu-menus-wrap .em-btn:hover{
                transform:translateY(-1px);
                text-decoration:none;
            }
            .mimamenu-menus-wrap .em-btn-primary,
            .mimamenu-menus-wrap .mimamenu-add-menu-btn{
                min-height:48px;
                padding:0 24px;
                border-radius:14px;
                background:#2563eb;
                color:#fff;
                box-shadow:0 10px 24px rgba(37,99,235,.22);
            }
            .mimamenu-menus-wrap .em-btn-primary:hover,
            .mimamenu-menus-wrap .mimamenu-add-menu-btn:hover{
                background:#1d4ed8;
                color:#fff;
            }
            .mimamenu-menus-wrap .em-btn-green{
                background:#16a34a;
                color:#fff;
                border-color:#16a34a;
                box-shadow:0 8px 18px rgba(22,163,74,.16);
            }
            .mimamenu-menus-wrap .em-btn-green:hover{
                background:#15803d;
                color:#fff;
            }
            .mimamenu-menus-wrap .em-btn-ghost{
                background:#f8fafc;
                color:#0f172a;
                border-color:#e5eaf3;
            }
            .mimamenu-menus-wrap .em-btn-ghost:hover{
                background:#eef2ff;
                border-color:#c7d2fe;
                color:#1d4ed8;
            }
            .mimamenu-menus-stack{
                display:flex;
                flex-direction:column;
                gap:22px;
                align-items:stretch;
            }
            .mimamenu-menu-editor-card,
            .mimamenu-existing-card{
                border:1px solid #e8edf5!important;
                border-radius:18px!important;
                background:#fff!important;
                box-shadow:0 14px 40px rgba(15,23,42,.055)!important;
                padding:0!important;
                overflow:hidden;
            }
            .mimamenu-card-head{
                display:flex;
                align-items:flex-start;
                justify-content:space-between;
                gap:14px;
                margin:0;
                padding:22px 24px 18px;
                border-bottom:1px solid #eef2f7;
                background:linear-gradient(180deg,#fff 0%,#fbfdff 100%);
            }
            .mimamenu-menu-editor-card .em-form{
                padding:22px 24px 24px;
                margin:0;
            }
            .mimamenu-existing-card .em-table{
                margin:0;
            }
            .mimamenu-existing-card{
                overflow-x:auto;
            }
            .mimamenu-existing-card table{
                width:100%;
                min-width:980px;
                border-collapse:collapse;
                table-layout:fixed;
            }
            .mimamenu-existing-card thead th{
                background:#f8fafc;
                color:#334155;
                font-size:12px;
                font-weight:900;
                padding:14px 16px;
                border-bottom:1px solid #e8eef6;
                text-align:left;
                vertical-align:middle;
            }
            .mimamenu-existing-card thead th:nth-child(1){width:24%;}
            .mimamenu-existing-card thead th:nth-child(2){width:12%;}
            .mimamenu-existing-card thead th:nth-child(3){width:9%;}
            .mimamenu-existing-card thead th:nth-child(4){width:9%;}
            .mimamenu-existing-card thead th:nth-child(5){width:28%;}
            .mimamenu-existing-card thead th:nth-child(6){width:18%;}
            .mimamenu-existing-card tbody tr{
                background:#fff;
                transition:background .15s ease, box-shadow .15s ease;
            }
            .mimamenu-existing-card tbody tr:hover{
                background:#fbfdff;
            }
            .mimamenu-existing-card tbody tr.is-editing-menu{
                background:#eff6ff;
                box-shadow:inset 4px 0 0 #2563eb;
            }
            .mimamenu-existing-card tbody td{
                padding:17px 16px;
                border-bottom:1px solid #e8eef6;
                vertical-align:middle;
            }
            .mimamenu-existing-card tbody tr:last-child td{
                border-bottom:0;
            }
            .mimamenu-card-subtitle{
                margin:7px 0 0;
                color:#64748b;
                font-size:13px;
                line-height:1.55;
            }
            .mimamenu-menu-editor-card .em-card-title,
            .mimamenu-existing-card .em-card-title{
                margin:0;
                font-size:17px;
                font-weight:850;
                color:#0f172a;
                letter-spacing:-.01em;
            }
            .mimamenu-menu-editor-card .em-fieldgrid-2{
                display:grid;
                grid-template-columns:1fr 1fr;
                gap:18px 20px;
                margin:0 0 18px;
            }
            .mimamenu-menu-editor-card .em-field{
                display:flex;
                flex-direction:column;
                gap:8px;
                min-width:0;
            }
            .mimamenu-menu-editor-card .em-field label{
                margin:0;
                font-size:12px;
                font-weight:850;
                color:#334155;
            }
            .mimamenu-menu-editor-card .em-field input[type=text],
            .mimamenu-menu-editor-card .em-field select{
                width:100%;
                max-width:100%;
                min-height:46px;
                border:1px solid #d9e1ec;
                border-radius:12px;
                background:#fff;
                padding:0 14px;
                color:#0f172a;
                box-shadow:0 1px 2px rgba(15,23,42,.03);
                box-sizing:border-box;
            }
            .mimamenu-menu-editor-card .em-field input::placeholder{
                color:#94a3b8;
            }
            .mimamenu-menu-editor-card .em-field input:focus,
            .mimamenu-menu-editor-card .em-field select:focus{
                border-color:#60a5fa;
                box-shadow:0 0 0 4px rgba(59,130,246,.12);
                outline:none;
            }
            .mimamenu-status-row{
                display:flex;
                flex-wrap:wrap;
                gap:12px;
                margin:4px 0 20px;
            }
            .mimamenu-toggle-line{
                display:inline-flex;
                align-items:center;
                gap:10px;
                min-height:42px;
                background:#f8fafc;
                border:1px solid #e5eaf3;
                border-radius:14px;
                padding:8px 14px;
                font-weight:800;
                color:#334155;
            }
            .mimamenu-menu-editor-card .em-divider{
                height:1px;
                background:#eef2f7;
                margin:20px -24px 0;
            }
            .mimamenu-picker-head{
                display:grid;
                grid-template-columns:1fr auto;
                align-items:center;
                gap:18px;
                margin:0 -24px 0;
                padding:20px 24px;
                background:#fbfdff;
                border-bottom:1px solid #eef2f7;
            }
            .mimamenu-small-title{
                font-size:16px!important;
            }
            .mimamenu-picker-head .em-muted{
                margin:7px 0 0;
                max-width:540px;
                color:#64748b;
                line-height:1.55;
            }
            .mimamenu-picker-actions{
                display:grid;
                grid-template-columns:auto auto;
                gap:8px;
                align-items:center;
                justify-items:stretch;
            }
            .mimamenu-inline-counter{
                grid-column:1 / -1;
                display:flex;
                align-items:center;
                justify-content:center;
                min-height:34px;
                padding:0 14px;
                border-radius:999px;
                background:#eff6ff;
                border:1px solid #bfdbfe;
                color:#1e40af;
                font-size:12px;
                font-weight:900;
                white-space:nowrap;
            }
            .mimamenu-inline-counter strong{
                font-size:14px;
                margin-right:3px;
            }
            .mimamenu-items-picker{
                max-height:520px;
                overflow:auto;
                border:0;
                border-radius:0;
                padding:16px 14px 18px;
                background:#f3f6fb;
            }
            .mimamenu-category-group{
                border:1px solid #dde6f2;
                border-radius:16px;
                background:#fff;
                margin:0 0 12px;
                overflow:hidden;
                box-shadow:0 3px 10px rgba(15,23,42,.035);
            }
            .mimamenu-category-bar{
                display:grid;
                grid-template-columns:36px minmax(0,1fr) auto auto;
                align-items:center;
                gap:12px;
                padding:13px 14px;
                background:#fff;
            }
            .mimamenu-category-toggle{
                width:34px;
                height:34px;
                border:1px solid #dbe5f2;
                background:#f8fafc;
                border-radius:12px;
                display:inline-flex;
                align-items:center;
                justify-content:center;
                cursor:pointer;
                flex:0 0 auto;
            }
            .mimamenu-category-toggle:hover{
                background:#eef2ff;
                border-color:#c7d2fe;
            }
            .mimamenu-plus{
                display:inline-flex;
                align-items:center;
                justify-content:center;
                color:#1d4ed8;
                font-weight:900;
                font-size:15px;
                line-height:1;
                transition:transform .15s ease;
            }
            .mimamenu-category-group.is-open .mimamenu-plus{
                transform:rotate(45deg);
            }
            .mimamenu-category-selectline{
                display:flex;
                align-items:center;
                gap:12px;
                min-width:0;
                flex:1;
                font-weight:900;
                color:#0f172a;
                cursor:pointer;
            }
            .mimamenu-category-selectline input,
            .mimamenu-item-check input{
                width:18px;
                height:18px;
                flex:0 0 auto;
            }
            .mimamenu-category-title{
                min-width:0;
                white-space:nowrap;
                overflow:hidden;
                text-overflow:ellipsis;
                font-size:14px;
            }
            .mimamenu-category-count{
                display:inline-flex;
                align-items:center;
                justify-content:center;
                min-width:64px;
                background:#f1f5f9;
                color:#475569;
                border:1px solid #e2e8f0;
                border-radius:999px;
                padding:6px 10px;
                font-size:12px;
                font-weight:900;
                white-space:nowrap;
            }
            .mimamenu-category-actions{
                display:flex;
                gap:7px;
            }
            .mimamenu-mini-action{
                min-height:30px;
                border:1px solid #dbe5f2;
                background:#f8fafc;
                border-radius:10px;
                padding:0 10px;
                color:#334155;
                font-weight:900;
                font-size:11px;
                cursor:pointer;
            }
            .mimamenu-mini-action:hover{
                background:#eef2ff;
                border-color:#c7d2fe;
                color:#1d4ed8;
            }
            .mimamenu-category-items{
                display:none;
                padding:12px 14px 14px;
                background:#fbfdff;
                border-top:1px solid #eef2f7;
            }
            .mimamenu-category-group.is-open .mimamenu-category-items{
                display:grid;
                grid-template-columns:1fr;
                gap:8px;
            }
            .mimamenu-item-check{
                display:grid;
                grid-template-columns:18px minmax(0,1fr) auto;
                align-items:center;
                gap:12px;
                background:#fff;
                border:1px solid #edf2f7;
                border-radius:13px;
                padding:11px 13px;
                font-weight:760;
                color:#1e293b;
                box-shadow:0 1px 4px rgba(15,23,42,.025);
                transition:border-color .15s ease,background .15s ease,box-shadow .15s ease;
                cursor:pointer;
            }
            .mimamenu-item-check:hover{
                border-color:#c7d2fe;
                background:#ffffff;
                box-shadow:0 4px 12px rgba(15,23,42,.045);
            }
            .mimamenu-item-check span{
                min-width:0;
                overflow:hidden;
                text-overflow:ellipsis;
                white-space:nowrap;
            }
            .mimamenu-item-check small{
                color:#94a3b8;
                font-weight:900;
            }
            .mimamenu-form-actions{
                margin-top:18px;
                display:flex;
                align-items:center;
                gap:10px;
            }
            .mimamenu-pill{
                display:inline-flex;
                margin-left:8px;
                padding:4px 8px;
                border-radius:999px;
                background:#dcfce7;
                color:#166534;
                font-size:11px;
                font-weight:900;
            }
            .mimamenu-pill-muted{
                background:#f1f5f9;
                color:#64748b;
            }
            .mimamenu-pill-editing{
                background:#dbeafe;
                color:#1d4ed8;
            }
            .mimamenu-design-note{
                display:flex;
                align-items:center;
                min-height:42px;
                border:1px solid #dbeafe;
                background:#eff6ff;
                color:#1d4ed8;
                border-radius:14px;
                padding:0 14px;
                font-weight:800;
            }
            .mimamenu-theme-badge,
            .mimamenu-count-badge{
                display:inline-flex;
                align-items:center;
                justify-content:center;
                border:1px solid #e2e8f0;
                background:#f8fafc;
                border-radius:999px;
                padding:6px 12px;
                font-weight:900;
                color:#334155;
                white-space:nowrap;
            }
            .mimamenu-count-badge{
                min-width:34px;
                background:#eff6ff;
                color:#1d4ed8;
                border-color:#bfdbfe;
            }
            .mimamenu-shortcode-copy-wrap{
                display:inline-flex;
                align-items:center;
                max-width:100%;
                gap:8px;
                padding:5px;
                border:1px solid #e5eaf3;
                background:#f8fafc;
                border-radius:12px;
            }
            .mimamenu-shortcode-cell code{
                display:inline-flex;
                align-items:center;
                max-width:100%;
                min-height:30px;
                font-size:12px;
                margin:0;
                padding:0 9px;
                background:#fff;
                border:1px solid #eef2f7;
                border-radius:9px;
                color:#0f172a;
                white-space:nowrap;
            }
            .mimamenu-copy-shortcode{
                display:inline-flex;
                align-items:center;
                justify-content:center;
                gap:5px;
                min-height:30px;
                padding:0 10px;
                border:0;
                border-radius:9px;
                background:#2563eb;
                color:#fff;
                font-size:12px;
                font-weight:850;
                cursor:pointer;
                transition:background .15s ease, transform .15s ease;
            }
            .mimamenu-copy-shortcode:hover{
                background:#1d4ed8;
                transform:translateY(-1px);
            }
            .mimamenu-copy-shortcode .dashicons{
                width:15px;
                height:15px;
                font-size:15px;
                line-height:15px;
            }
            .mimamenu-copy-shortcode.is-copied{
                background:#16a34a;
            }
            .mimamenu-status-form{
                margin:0;
                display:inline-flex;
                align-items:center;
            }
            .mimamenu-menus-wrap .switch{
                position:relative;
                display:inline-block;
                width:46px;
                height:24px;
                vertical-align:middle;
            }
            .mimamenu-menus-wrap .switch.small{
                width:40px;
                height:22px;
            }
            .mimamenu-menus-wrap .switch input{
                display:none;
            }
            .mimamenu-menus-wrap .switch .slider{
                position:absolute;
                cursor:pointer;
                inset:0;
                background:#cbd5e1;
                border-radius:999px;
                transition:.2s;
            }
            .mimamenu-menus-wrap .switch .slider:before{
                content:"";
                position:absolute;
                width:18px;
                height:18px;
                left:3px;
                bottom:3px;
                background:#fff;
                border-radius:50%;
                box-shadow:0 1px 2px rgba(15,23,42,.2);
                transition:.2s;
            }
            .mimamenu-menus-wrap .switch.small .slider:before{
                width:16px;
                height:16px;
            }
            .mimamenu-menus-wrap .switch input:checked + .slider{
                background:#22c55e;
            }
            .mimamenu-menus-wrap .switch input:checked + .slider:before{
                transform:translateX(22px);
            }
            .mimamenu-menus-wrap .switch.small input:checked + .slider:before{
                transform:translateX(18px);
            }
            .mimamenu-table-switch{
                margin:0;
            }
            .mimamenu-actions-cell{
                white-space:nowrap;
            }
            .mimamenu-actions-inner{
                display:flex;
                align-items:center;
                gap:8px;
                min-height:40px;
            }
            .mimamenu-actions-cell .em-btn-icon{
                width:40px;
                height:40px;
                border:0;
                border-radius:12px;
                display:inline-flex;
                align-items:center;
                justify-content:center;
                cursor:pointer;
                text-decoration:none;
                box-shadow:none;
                transition:transform .15s ease, filter .15s ease;
            }
            .mimamenu-actions-cell .em-btn-icon:hover{
                transform:translateY(-1px);
                filter:brightness(.98);
            }
            .mimamenu-actions-cell .dashicons{
                width:18px;
                height:18px;
                font-size:18px;
                line-height:18px;
            }
            .mimamenu-actions-cell .em-blue{background:#e0f2fe;color:#2563eb;}
            .mimamenu-actions-cell .em-green{background:#dcfce7;color:#16a34a;}
            .mimamenu-actions-cell .em-purple{background:#f3e8ff;color:#7e22ce;}
            .mimamenu-actions-cell .em-red{background:#fee2e2;color:#dc2626;}
            .mimamenu-inline-form{
                display:inline-block;
                margin:0;
            }
            .em-btn-danger-soft{
                color:#b91c1c!important;
            }
            .em-btn-danger-soft:hover{
                border-color:#fecaca!important;
                background:#fef2f2!important;
                color:#991b1b!important;
            }
            .mimamenu-menus-table th,
            .mimamenu-menus-table td{
                vertical-align:middle;
            }
            @media(max-width:1180px){
                .mimamenu-menus-stack{
                    display:flex;
                    flex-direction:column;
                }
                .mimamenu-existing-card{
                    overflow-x:auto;
                }
            }
            @media(max-width:782px){
                .mimamenu-menus-wrap .mimamenu-page-header{
                    flex-direction:column;
                    align-items:stretch;
                }
                .mimamenu-menus-wrap .mimamenu-add-menu-btn{
                    width:100%;
                }
                .mimamenu-menu-editor-card .em-fieldgrid-2{
                    grid-template-columns:1fr;
                }
                .mimamenu-card-head,
                .mimamenu-picker-head{
                    grid-template-columns:1fr;
                    flex-direction:column;
                }
                .mimamenu-picker-actions{
                    grid-template-columns:1fr 1fr;
                    justify-content:stretch;
                }
                .mimamenu-category-bar{
                    grid-template-columns:34px minmax(0,1fr) auto;
                }
                .mimamenu-category-actions{
                    grid-column:2 / -1;
                    justify-content:flex-start;
                }
                .mimamenu-actions-cell{
                    white-space:normal;
                }
                .mimamenu-actions-inner{
                    flex-wrap:wrap;
                }
                .mimamenu-shortcode-copy-wrap{
                    width:100%;
                }
                .mimamenu-shortcode-cell code{
                    width:100%;
                    min-width:0;
                    overflow:hidden;
                    text-overflow:ellipsis;
                }
            }
        </style>
        <script>
            (function(){
                function fallbackCopy(text, done){
                    var input = document.createElement('textarea');
                    input.value = text;
                    input.setAttribute('readonly', 'readonly');
                    input.style.position = 'fixed';
                    input.style.top = '0';
                    input.style.left = '-9999px';
                    document.body.appendChild(input);
                    input.focus();
                    input.select();
                    input.setSelectionRange(0, input.value.length);
                    try { document.execCommand('copy'); } catch(e) {}
                    document.body.removeChild(input);
                    if (typeof done === 'function') done();
                }

                document.addEventListener('click', function(e){
                    var copyButton = e.target.closest('.mimamenu-copy-shortcode');
                    if (!copyButton) return;
                    e.preventDefault();

                    var shortcode = copyButton.getAttribute('data-copy') || '';
                    var textLabel = copyButton.querySelector('.mimamenu-copy-text');
                    var originalText = textLabel ? textLabel.textContent : '';

                    function copiedState(){
                        copyButton.classList.add('is-copied');
                        if (textLabel) textLabel.textContent = 'Copied';
                        window.setTimeout(function(){
                            copyButton.classList.remove('is-copied');
                            if (textLabel) textLabel.textContent = originalText || 'Copy';
                        }, 1400);
                    }

                    if (navigator.clipboard && navigator.clipboard.writeText) {
                        navigator.clipboard.writeText(shortcode).then(copiedState).catch(function(){
                            fallbackCopy(shortcode, copiedState);
                        });
                    } else {
                        fallbackCopy(shortcode, copiedState);
                    }
                });

                var picker = document.getElementById('mimamenu-items-picker');
                var selectedCount = document.getElementById('mimamenu-selected-count');
                var selectAll = document.getElementById('mimamenu-select-all');
                var deselectAll = document.getElementById('mimamenu-deselect-all');
                if (!picker) return;

                function boxes(scope){
                    return Array.prototype.slice.call((scope || picker).querySelectorAll('input[type="checkbox"][name="menu_items[]"]'));
                }

                function setBoxes(scope, checked){
                    boxes(scope).forEach(function(box){ box.checked = checked; });
                    updateCounts();
                }

                function updateCounts(){
                    var all = boxes();
                    var selected = all.filter(function(box){ return box.checked; }).length;
                    if (selectedCount) selectedCount.textContent = selected;

                    Array.prototype.slice.call(picker.querySelectorAll('[data-category-group]')).forEach(function(group){
                        var groupBoxes = boxes(group);
                        var groupSelected = groupBoxes.filter(function(box){ return box.checked; }).length;
                        var target = group.querySelector('[data-category-selected]');
                        var categoryCheckbox = group.querySelector('[data-category-checkbox]');

                        if (target) target.textContent = groupSelected;
                        if (categoryCheckbox) {
                            categoryCheckbox.checked = groupBoxes.length > 0 && groupSelected === groupBoxes.length;
                            categoryCheckbox.indeterminate = groupSelected > 0 && groupSelected < groupBoxes.length;
                        }
                    });
                }

                picker.addEventListener('click', function(e){
                    var selectCategory = e.target.closest('[data-category-select]');
                    var clearCategory = e.target.closest('[data-category-clear]');
                    var toggle = e.target.closest('[data-category-toggle]');

                    if (selectCategory || clearCategory) {
                        var actionGroup = e.target.closest('[data-category-group]');
                        if (!actionGroup) return;
                        setBoxes(actionGroup, !!selectCategory);
                        actionGroup.classList.add('is-open');
                        var actionToggle = actionGroup.querySelector('[data-category-toggle]');
                        if (actionToggle) actionToggle.setAttribute('aria-expanded', 'true');
                        return;
                    }

                    if (!toggle) return;
                    var group = toggle.closest('[data-category-group]');
                    if (!group) return;
                    var open = !group.classList.contains('is-open');
                    group.classList.toggle('is-open', open);
                    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                });

                picker.addEventListener('change', function(e){
                    var categoryCheckbox = e.target.closest('[data-category-checkbox]');
                    if (categoryCheckbox) {
                        var group = categoryCheckbox.closest('[data-category-group]');
                        if (group) {
                            setBoxes(group, categoryCheckbox.checked);
                            group.classList.add('is-open');
                            var toggle = group.querySelector('[data-category-toggle]');
                            if (toggle) toggle.setAttribute('aria-expanded', 'true');
                            return;
                        }
                    }
                    updateCounts();
                });

                if (selectAll) selectAll.addEventListener('click', function(){ setBoxes(picker, true); });
                if (deselectAll) deselectAll.addEventListener('click', function(){ setBoxes(picker, false); });


                updateCounts();
            })();
        </script>
        <?php
    }
}
