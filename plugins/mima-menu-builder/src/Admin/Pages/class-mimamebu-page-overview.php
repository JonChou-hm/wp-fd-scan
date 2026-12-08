<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Mimamebu_Page_Overview {

    private $wpdb;
    private $t_cats;

    public function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
        $this->t_cats = $wpdb->prefix . 'mimamebu_categories';
    }

    /* -------------------------------------------
       Render Page
    -------------------------------------------- */
    public function render() {

        $active_languages  = $this->get_active_languages();
        $active_currencies = $this->get_active_currencies();

        $counts        = $this->get_counts();
        $recent_items  = $this->get_recent_items();
        $recent_cats   = $this->get_recent_categories();
        // Add-ons are disabled for now.

        $default_lang = $active_languages[0] ?? 'EN';
        $default_cur  = $active_currencies[0] ?? 'USD';

        ?>
        <div class="wrap">
            <h1 class="wp-heading-inline"><?php echo esc_html__( 'Mima Menu Builder Overview', 'mima-menu-builder' ); ?></h1>

            <div class="em-grid em-grid-4" style="margin-top:14px;">
                <?php
                $this->render_kpi_card( $counts['cats'], 'Categories', $counts['cats_avail'], 'mimamebu_categories' );
                $this->render_kpi_card( $counts['items'], 'Items', $counts['items_avail'], 'mimamebu_items', $counts['items_best'] );
                // Add-ons are disabled for now.
                ?>
            </div>

            <div class="em-grid em-grid-3" style="margin-top:14px;">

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
                    <div class="em-card-title"><?php echo esc_html__( 'Quick Actions', 'mima-menu-builder' ); ?></div>
                    <div class="em-actions-col">
                        <a class="em-btn em-btn-green" href="<?php echo esc_url( admin_url( 'admin.php?page=mimamebu_items' ) ); ?>">
                            + <?php echo esc_html__( 'Add New Item', 'mima-menu-builder' ); ?>
                        </a>
                        <a class="em-btn em-btn-blue" href="<?php echo esc_url( admin_url( 'admin.php?page=mimamebu_categories' ) ); ?>">
                            + <?php echo esc_html__( 'Add New Category', 'mima-menu-builder' ); ?>
                        </a>
                        <!-- Add-ons are disabled for now. -->
                    </div>
                </div>

            </div>

            <?php $this->render_recent_items_table( $recent_items, $active_languages, $default_cur ); ?>

            <div class="em-grid em-grid-2" style="margin-top:16px;">
                <?php
                $this->render_recent_categories( $recent_cats, $active_languages );
                // Add-ons are disabled for now.
                ?>
            </div>

        </div>
        <?php
    }

    /* -------------------------------------------
       Helpers
    -------------------------------------------- */

    private function get_active_languages() {
        $langs = get_option( 'mimamebu_active_languages', array( 'EN' ) );
        return array_map( 'sanitize_text_field', (array) $langs );
    }

    private function get_active_currencies() {
        $cur = get_option( 'mimamebu_active_currencies', array( 'USD' ) );
        return array_map( 'sanitize_text_field', (array) $cur );
    }

    /* -------------------------------------------
       SAFE COUNT QUERIES – ZERO ERRORS
    -------------------------------------------- */
    private function get_counts() {
        global $wpdb;
	        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

        $t_cats = $this->t_cats;
        $t_items  = $wpdb->prefix . 'mimamebu_items';

        return array(
            'cats'        => (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$t_cats}`" ),
            'cats_avail'  => (int) $wpdb->get_var( $wpdb->prepare(
                                "SELECT COUNT(*) FROM `{$t_cats}` WHERE available = %d", 1 ) ),

            'items'       => (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$t_items}`" ),
            'items_avail' => (int) $wpdb->get_var( $wpdb->prepare(
                                "SELECT COUNT(*) FROM `{$t_items}` WHERE available = %d", 1 ) ),
            'items_best'  => (int) $wpdb->get_var( $wpdb->prepare(
                                "SELECT COUNT(*) FROM `{$t_items}` WHERE best_seller = %d", 1 ) ),

            // Add-ons are disabled for now.
            'groups'       => 0,
            'groups_avail' => 0,
            'addon_items'  => 0,
            'addon_avail'  => 0,
        );
	        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    /* -------------------------------------------
       Recent Items – ZERO SQL WARNINGS
    -------------------------------------------- */
    
    private function get_recent_items() {
        global $wpdb;
	        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

        $t_items = $wpdb->prefix . 'mimamebu_items';
        $t_cats = $this->t_cats;

        // Detect the category column name on items table (older installs may differ).
        $cols   = $wpdb->get_col( "SHOW COLUMNS FROM `{$t_items}`", 0 );
        $catcol = in_array( 'cat_id', $cols, true ) ? 'cat_id' : ( in_array( 'category_id', $cols, true ) ? 'category_id' : '' );

        // Build query with category name (fallback to em dash if missing).
        $query = "
            SELECT i.*,
                   c.name_en AS category
            FROM `{$t_items}` i
            LEFT JOIN `{$t_cats}` c
                   ON c.id = " . ( $catcol ? "i.`{$catcol}`" : "0" ) . "
            ORDER BY i.id DESC
            LIMIT %d
        ";

	        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table/column identifiers are hardcoded/whitelisted; only LIMIT is prepared.
        return $wpdb->get_results( $wpdb->prepare( $query, 8 ) );
	        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    }


    private function get_recent_categories() {
        global $wpdb;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

        $t_cats = $this->t_cats;

        return $wpdb->get_results(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
            $wpdb->prepare(
                "SELECT * FROM `{$t_cats}` ORDER BY id DESC LIMIT %d",
                6
            )
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    private function get_recent_groups() {
        // Add-ons are disabled for now.
        return [];
    }

    /* -------------------------------------------
       UI Rendering
    -------------------------------------------- */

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
                <?php if ( 'mimamebu_items' === $page || 'mimamebu_categories' === $page ) : ?>
                    <a class="em-btn-sm em-ghost" href="<?php echo esc_url( admin_url( "admin.php?page={$page}" ) ); ?>">
                        + <?php echo esc_html__( 'Add', 'mima-menu-builder' ); ?>
                    </a>
                <?php endif; ?>
            </div>
        </div>
        <?php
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
                            <th><?php echo esc_html( "Name ({$ln})" ); ?></th>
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
                        <td><?php echo esc_html( $r->category ?? '—' ); ?></td>

                        <?php foreach ( $langs as $ln ) :
                            $f = 'name_' . strtolower( $ln );
                        ?>
                            <td><?php echo esc_html( $r->$f ?? '—' ); ?></td>
                        <?php endforeach; ?>

                        <td>
                            <?php
                            $price = (float) ( $r->{"price_{$default_cur}"} ?? 0 );
                            echo esc_html( number_format_i18n( $price, 2 ) );
                            ?>
                        </td>

                        <td><?php echo esc_html( $r->available ? 'Yes' : 'No' ); ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>

        </div>
        <?php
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
                            <th><?php echo esc_html( "Name ({$ln})" ); ?></th>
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

                        <?php foreach ( $langs as $ln ) :
                            $f = 'name_' . strtolower( $ln );
                        ?>
                            <td><?php echo esc_html( $c->$f ?? '—' ); ?></td>
                        <?php endforeach; ?>

                        <td><?php echo esc_html( $c->available ? 'Yes' : 'No' ); ?></td>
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
                            <th><?php echo esc_html( "Name ({$ln})" ); ?></th>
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

                        <?php
                        $names = json_decode( $g->names, true ) ?: array();
                        foreach ( $langs as $ln ) :
                            $k   = strtolower( $ln );
                            $val = $names[ $k ] ?? reset( $names ) ?? '—';
                        ?>
                            <td><?php echo esc_html( $val ); ?></td>
                        <?php endforeach; ?>

                        <td><?php echo esc_html( (int) $g->items_count ); ?></td>
                        <td><?php echo esc_html( $g->available ? 'Yes' : 'No' ); ?></td>
                    </tr>

                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }
}