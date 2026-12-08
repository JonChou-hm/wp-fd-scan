<?php
/**
 * Admin class — Free version
 *
 * @package Uruamerica_Order_Consolidator
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class UAOC_Admin {

    public static function init() {
        add_action( 'admin_menu',             array( __CLASS__, 'register_menu' ) );
        add_action( 'admin_enqueue_scripts',  array( __CLASS__, 'enqueue_assets' ) );
    }

    // ----------------------------------------------------------------
    // MENU
    // ----------------------------------------------------------------
    public static function register_menu() {
        add_submenu_page(
            'woocommerce',
            __( 'Order Consolidation', 'uruamerica-order-consolidator' ),
            __( 'Order Consolidation', 'uruamerica-order-consolidator' ),
            'manage_woocommerce',
            'uruamerica-order-consolidator',
            array( __CLASS__, 'render_page' )
        );
    }

    // ----------------------------------------------------------------
    // ENQUEUE STYLES AND SCRIPTS (wp_add_inline_style / wp_add_inline_script)
    // ----------------------------------------------------------------
    public static function enqueue_assets( $hook ) {
        // Only load on our plugin page
        if ( strpos( $hook, 'uruamerica-order-consolidator' ) === false ) {
            return;
        }

        // Register an empty style handle to attach our inline CSS to
        wp_register_style( 'uaoc-admin', false, array(), UAOC_VERSION );
        wp_enqueue_style( 'uaoc-admin' );

        wp_add_inline_style( 'uaoc-admin', self::get_css() );

        // Register an empty script handle to attach our inline JS to
        wp_register_script( 'uaoc-admin', false, array(), UAOC_VERSION, true );
        wp_enqueue_script( 'uaoc-admin' );

        wp_add_inline_script( 'uaoc-admin', self::get_js() );
    }

    private static function get_css() {
        return '
            :root {
                --uaoc-primary:    #7c3aed;
                --uaoc-primary-dk: #5b21b6;
                --uaoc-accent:     #a78bfa;
                --uaoc-bg:         #f5f3ff;
                --uaoc-card:       #ffffff;
                --uaoc-border:     #ddd6fe;
                --uaoc-text:       #1e1b4b;
                --uaoc-muted:      #6b7280;
                --uaoc-success:    #059669;
                --uaoc-row-alt:    #faf5ff;
            }
            #uaoc-wrap { font-family: "Segoe UI", system-ui, sans-serif; color: var(--uaoc-text); max-width: 1100px; padding: 24px 20px; }
            #uaoc-wrap h1 { font-size: 1.75rem; font-weight: 700; color: var(--uaoc-primary-dk); margin-bottom: 6px; display: flex; align-items: center; gap: 10px; }
            #uaoc-wrap h1 span.uaoc-icon { background: var(--uaoc-primary); color: #fff; border-radius: 10px; padding: 6px 10px; font-size: 1.1rem; }
            .uaoc-subtitle { color: var(--uaoc-muted); margin-bottom: 28px; font-size: 0.95rem; }
            .uaoc-card { background: var(--uaoc-card); border: 1.5px solid var(--uaoc-border); border-radius: 14px; padding: 28px 32px; margin-bottom: 28px; box-shadow: 0 2px 12px rgba(124,58,237,.07); }
            .uaoc-card h2 { font-size: 1.05rem; font-weight: 600; color: var(--uaoc-primary-dk); margin: 0 0 20px; padding-bottom: 12px; border-bottom: 2px solid var(--uaoc-bg); }
            .uaoc-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px 32px; }
            .uaoc-field { display: flex; flex-direction: column; gap: 6px; }
            .uaoc-field label { font-size: 0.82rem; font-weight: 600; text-transform: uppercase; letter-spacing: .06em; color: var(--uaoc-primary-dk); }
            .uaoc-field input[type="date"] { border: 1.5px solid var(--uaoc-border); border-radius: 8px; padding: 9px 12px; font-size: 0.95rem; color: var(--uaoc-text); background: var(--uaoc-bg); width: 100%; box-sizing: border-box; transition: border-color .2s; }
            .uaoc-field input[type="date"]:focus { outline: none; border-color: var(--uaoc-primary); box-shadow: 0 0 0 3px rgba(124,58,237,.12); }
            .uaoc-btn-row { display: flex; gap: 12px; margin-top: 24px; flex-wrap: wrap; }
            .uaoc-btn { display: inline-flex; align-items: center; gap: 7px; padding: 10px 22px; border-radius: 8px; border: none; font-size: 0.93rem; font-weight: 600; cursor: pointer; transition: all .2s; text-decoration: none; }
            .uaoc-btn-primary { background: var(--uaoc-primary); color: #fff; }
            .uaoc-btn-primary:hover { background: var(--uaoc-primary-dk); transform: translateY(-1px); box-shadow: 0 4px 14px rgba(124,58,237,.3); }
            .uaoc-btn-download { background: var(--uaoc-success); color: #fff; }
            .uaoc-btn-download:hover { background: #047857; transform: translateY(-1px); }
            .uaoc-resultados-header { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 16px; }
            .uaoc-badge { background: var(--uaoc-primary); color: #fff; border-radius: 20px; padding: 3px 12px; font-size: 0.82rem; font-weight: 600; }
            .uaoc-table-wrapper { overflow-x: auto; border-radius: 12px; border: 1.5px solid var(--uaoc-border); }
            table.uaoc-table { width: 100%; border-collapse: collapse; font-size: 0.92rem; }
            table.uaoc-table thead th { background: var(--uaoc-primary); color: #fff; padding: 12px 16px; text-align: left; font-weight: 600; font-size: 0.83rem; text-transform: uppercase; letter-spacing: .05em; white-space: nowrap; }
            table.uaoc-table tbody tr { border-bottom: 1px solid var(--uaoc-border); transition: background .15s; }
            table.uaoc-table tbody tr:nth-child(even) { background: var(--uaoc-row-alt); }
            table.uaoc-table tbody tr:hover { background: #ede9fe; }
            table.uaoc-table td { padding: 11px 16px; vertical-align: middle; }
            .uaoc-qty-pill { display: inline-block; background: var(--uaoc-primary); color: #fff; border-radius: 20px; padding: 2px 12px; font-weight: 700; font-size: 0.9rem; min-width: 36px; text-align: center; }
            .uaoc-tag-variable { display: inline-block; background: #fef3c7; color: #92400e; border: 1px solid #fde68a; border-radius: 4px; font-size: 0.75rem; padding: 1px 7px; font-weight: 600; margin-left: 6px; }
            .uaoc-tag-simple { display: inline-block; background: #d1fae5; color: #065f46; border: 1px solid #a7f3d0; border-radius: 4px; font-size: 0.75rem; padding: 1px 7px; font-weight: 600; margin-left: 6px; }
            .uaoc-orders-small { color: var(--uaoc-muted); font-size: 0.82rem; }
            .uaoc-empty { text-align: center; padding: 48px 20px; color: var(--uaoc-muted); }
            .uaoc-empty .uaoc-empty-icon { font-size: 3rem; display: block; margin-bottom: 12px; }
            .uaoc-stats-row { display: flex; gap: 16px; flex-wrap: wrap; margin-bottom: 20px; }
            .uaoc-stat-box { flex: 1; min-width: 160px; background: var(--uaoc-card); border: 1.5px solid var(--uaoc-border); border-radius: 10px; padding: 16px 20px; text-align: center; }
            .uaoc-stat-box .stat-num { font-size: 1.8rem; font-weight: 800; color: var(--uaoc-primary); line-height: 1; }
            .uaoc-stat-box .stat-label { font-size: 0.78rem; color: var(--uaoc-muted); margin-top: 5px; text-transform: uppercase; letter-spacing: .05em; }
            .uaoc-pro-banner { background: linear-gradient(135deg, #1e1b4b 0%, #4c1d95 100%); color: #fff; border-radius: 12px; padding: 20px 28px; margin-bottom: 24px; display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; }
            .uaoc-pro-banner p { margin: 0; font-size: 0.92rem; opacity: .9; }
            .uaoc-pro-banner strong { font-size: 1rem; display: block; margin-bottom: 4px; }
            .uaoc-pro-banner a { background: #a78bfa; color: #1e1b4b; font-weight: 700; border-radius: 8px; padding: 8px 18px; text-decoration: none; font-size: 0.88rem; white-space: nowrap; }
            .uaoc-pro-banner a:hover { background: #c4b5fd; }
            @media (max-width: 700px) { .uaoc-grid { grid-template-columns: 1fr; } .uaoc-stats-row { flex-direction: column; } }
        ';
    }

    private static function get_js() {
        $no_data_msg = esc_js( __( 'No data to download.', 'uruamerica-order-consolidator' ) );
        return '
        function uaoc_download_txt() {
            var content = document.getElementById("uaoc-txt-content").value;
            if (!content) { alert("' . $no_data_msg . '"); return; }
            var blob = new Blob([content], { type: "text/plain;charset=utf-8" });
            var url  = URL.createObjectURL(blob);
            var a    = document.createElement("a");
            a.href     = url;
            a.download = "order-consolidation-" + new Date().toISOString().slice(0,10) + ".txt";
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            URL.revokeObjectURL(url);
        }
        ';
    }

    // ----------------------------------------------------------------
    // RENDER PAGE
    // ----------------------------------------------------------------
    public static function render_page() {

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'uruamerica-order-consolidator' ) );
        }

        $date_from = isset( $_POST['uaoc_date_from'] ) ? sanitize_text_field( $_POST['uaoc_date_from'] ) : date( 'Y-m-d' );
        $date_to   = isset( $_POST['uaoc_date_to'] )   ? sanitize_text_field( $_POST['uaoc_date_to'] )   : date( 'Y-m-d' );
        $statuses  = array( 'wc-completed' );

        $do_search   = isset( $_POST['uaoc_search'] );
        $results     = null;
        $txt_content = '';

        if ( $do_search ) {
            if ( ! isset( $_POST['_uaoc_nonce'] ) || ! wp_verify_nonce(
                sanitize_text_field( wp_unslash( $_POST['_uaoc_nonce'] ) ), 'uaoc_nonce'
            ) ) {
                wp_die( esc_html__( 'Security check failed. Please reload the page.', 'uruamerica-order-consolidator' ) );
            }
            $date_from_dt = $date_from . 'T00:00';
            $date_to_dt   = $date_to   . 'T23:59';
            $results      = UAOC_Query::get_data( $date_from_dt, $date_to_dt, $statuses );
            $txt_content  = UAOC_Export::generate_txt( $results, $date_from_dt, $date_to_dt, $statuses );
        }
        ?>
        <div id="uaoc-wrap" class="wrap">

            <h1>
                <span class="uaoc-icon">📦</span>
                <?php esc_html_e( 'Order Consolidation', 'uruamerica-order-consolidator' ); ?>
            </h1>
            <p class="uaoc-subtitle">
                <?php esc_html_e( 'Group products from multiple orders by date range to prepare your shipments.', 'uruamerica-order-consolidator' ); ?>
            </p>

            <!-- Pro banner -->
            <div class="uaoc-pro-banner">
                <div>
                    <strong>🚀 <?php esc_html_e( 'Need more control?', 'uruamerica-order-consolidator' ); ?></strong>
                    <p><?php esc_html_e( 'Pro version: exact time filter, order status selection, manual order checkboxes, CSV and PDF export.', 'uruamerica-order-consolidator' ); ?></p>
                </div>
                <a href="https://uruamerica.com/plugins/wc-consolidado-pedidos" target="_blank" rel="noopener noreferrer">
                    <?php esc_html_e( '⬆ Upgrade to Pro', 'uruamerica-order-consolidator' ); ?>
                </a>
            </div>

            <!-- Search form -->
            <form method="POST">
                <?php wp_nonce_field( 'uaoc_nonce', '_uaoc_nonce' ); ?>
                <div class="uaoc-card">
                    <h2>🔍 <?php esc_html_e( 'Search parameters', 'uruamerica-order-consolidator' ); ?></h2>
                    <div class="uaoc-grid">
                        <div class="uaoc-field">
                            <label for="uaoc_date_from">📅 <?php esc_html_e( 'Start date', 'uruamerica-order-consolidator' ); ?></label>
                            <input type="date" id="uaoc_date_from" name="uaoc_date_from"
                                   value="<?php echo esc_attr( $date_from ); ?>" required>
                        </div>
                        <div class="uaoc-field">
                            <label for="uaoc_date_to">📅 <?php esc_html_e( 'End date', 'uruamerica-order-consolidator' ); ?></label>
                            <input type="date" id="uaoc_date_to" name="uaoc_date_to"
                                   value="<?php echo esc_attr( $date_to ); ?>" required>
                        </div>
                    </div>

                    <!-- Fixed status notice — free version -->
                    <div style="margin-top:18px; padding:14px 18px; background:#f5f3ff; border-radius:8px; border:1px solid #ddd6fe; display:flex; align-items:center; gap:10px;">
                        <span style="font-size:1.1rem;">🔒</span>
                        <span style="font-size:0.88rem; color:#5b21b6;">
                            <?php esc_html_e( 'Free version: consolidates orders with status', 'uruamerica-order-consolidator' ); ?>
                            <strong><?php esc_html_e( '"Completed"', 'uruamerica-order-consolidator' ); ?></strong><?php esc_html_e( ' only.', 'uruamerica-order-consolidator' ); ?>
                            <a href="https://uruamerica.com/plugins/wc-consolidado-pedidos" target="_blank" rel="noopener noreferrer">
                                <?php esc_html_e( 'Upgrade to Pro for all statuses.', 'uruamerica-order-consolidator' ); ?>
                            </a>
                        </span>
                    </div>

                    <div class="uaoc-btn-row">
                        <button type="submit" name="uaoc_search" class="uaoc-btn uaoc-btn-primary">
                            📊 <?php esc_html_e( 'Generate Consolidation', 'uruamerica-order-consolidator' ); ?>
                        </button>
                    </div>
                </div>
            </form>

            <!-- Results -->
            <?php if ( $do_search ) : ?>
                <?php if ( empty( $results['products'] ) ) : ?>
                    <div class="uaoc-card">
                        <div class="uaoc-empty">
                            <span class="uaoc-empty-icon">🔍</span>
                            <strong><?php esc_html_e( 'No results found', 'uruamerica-order-consolidator' ); ?></strong><br>
                            <?php esc_html_e( 'No completed orders were found in the selected date range.', 'uruamerica-order-consolidator' ); ?>
                        </div>
                    </div>
                <?php else :
                    $total_orders   = count( $results['order_ids'] );
                    $total_products = count( $results['products'] );
                    $total_units    = array_sum( array_column( $results['products'], 'qty' ) );
                ?>
                    <div class="uaoc-stats-row">
                        <div class="uaoc-stat-box">
                            <div class="stat-num"><?php echo esc_html( $total_orders ); ?></div>
                            <div class="stat-label"><?php esc_html_e( 'Orders included', 'uruamerica-order-consolidator' ); ?></div>
                        </div>
                        <div class="uaoc-stat-box">
                            <div class="stat-num"><?php echo esc_html( $total_products ); ?></div>
                            <div class="stat-label"><?php esc_html_e( 'Distinct products', 'uruamerica-order-consolidator' ); ?></div>
                        </div>
                        <div class="uaoc-stat-box">
                            <div class="stat-num"><?php echo esc_html( $total_units ); ?></div>
                            <div class="stat-label"><?php esc_html_e( 'Total units', 'uruamerica-order-consolidator' ); ?></div>
                        </div>
                    </div>

                    <div class="uaoc-card">
                        <div class="uaoc-resultados-header">
                            <h2 style="margin:0; border:none; padding:0;">
                                📋 <?php esc_html_e( 'Product Consolidation', 'uruamerica-order-consolidator' ); ?>
                                <span class="uaoc-badge"><?php echo esc_html( $total_products ); ?> <?php esc_html_e( 'items', 'uruamerica-order-consolidator' ); ?></span>
                            </h2>
                            <button type="button" class="uaoc-btn uaoc-btn-download" onclick="uaoc_download_txt()">
                                ⬇️ <?php esc_html_e( 'Download TXT', 'uruamerica-order-consolidator' ); ?>
                            </button>
                        </div>

                        <div class="uaoc-table-wrapper">
                            <table class="uaoc-table">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th><?php esc_html_e( 'SKU', 'uruamerica-order-consolidator' ); ?></th>
                                        <th><?php esc_html_e( 'Product', 'uruamerica-order-consolidator' ); ?></th>
                                        <th><?php esc_html_e( 'Type', 'uruamerica-order-consolidator' ); ?></th>
                                        <th><?php esc_html_e( 'Units', 'uruamerica-order-consolidator' ); ?></th>
                                        <th><?php esc_html_e( 'Orders', 'uruamerica-order-consolidator' ); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $products = $results['products'];
                                    usort( $products, function( $a, $b ) { return $b['qty'] - $a['qty']; } );
                                    $i = 1;
                                    foreach ( $products as $prod ) :
                                    ?>
                                    <tr>
                                        <td><?php echo esc_html( $i++ ); ?></td>
                                        <td><code><?php echo esc_html( $prod['sku'] ?: '—' ); ?></code></td>
                                        <td>
                                            <?php echo esc_html( $prod['name'] ); ?>
                                            <?php if ( ! empty( $prod['variation'] ) ) : ?>
                                                <br><small style="color:#6b7280;"><?php echo esc_html( $prod['variation'] ); ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ( $prod['is_variable'] ) : ?>
                                                <span class="uaoc-tag-variable"><?php esc_html_e( 'Variable', 'uruamerica-order-consolidator' ); ?></span>
                                            <?php else : ?>
                                                <span class="uaoc-tag-simple"><?php esc_html_e( 'Simple', 'uruamerica-order-consolidator' ); ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td><span class="uaoc-qty-pill"><?php echo esc_html( $prod['qty'] ); ?></span></td>
                                        <td class="uaoc-orders-small">
                                            <?php echo esc_html( implode( ', ', array_map( function( $id ) { return '#' . $id; }, $prod['orders'] ) ) ); ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <!-- Order list — plain text in free version -->
                        <div style="margin-top:20px;">
                            <strong style="font-size:.85rem; color:#6b21a8;">📂 <?php esc_html_e( 'Orders included:', 'uruamerica-order-consolidator' ); ?></strong>
                            <p style="margin:8px 0 0; color:#6b7280; font-size:.88rem;">
                                <?php echo esc_html( implode( ', ', array_map( function( $id ) { return '#' . $id; }, $results['order_ids'] ) ) ); ?>
                            </p>
                        </div>

                        <!-- Pro upsell -->
                        <div style="margin-top:18px; padding:14px 18px; background:#faf5ff; border-radius:8px; border:1px dashed #c4b5fd; display:flex; align-items:center; gap:10px;">
                            <span style="font-size:1.1rem;">🔗</span>
                            <span style="font-size:.85rem; color:#5b21b6;">
                                <?php esc_html_e( 'In the Pro version you can click each order number to open it directly, and select specific orders using checkboxes.', 'uruamerica-order-consolidator' ); ?>
                                <a href="https://uruamerica.com/plugins/wc-consolidado-pedidos" target="_blank" rel="noopener noreferrer" style="font-weight:600;">
                                    <?php esc_html_e( 'See Pro version →', 'uruamerica-order-consolidator' ); ?>
                                </a>
                            </span>
                        </div>
                    </div>

                    <textarea id="uaoc-txt-content" style="display:none;"><?php echo esc_textarea( $txt_content ); ?></textarea>

                <?php endif; ?>
            <?php endif; ?>

        </div>
        <?php
    }
}
