<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class Multixor_Admin {
    public static function init(){
        add_action('network_admin_menu',array(__CLASS__,'menu'));
        add_action('admin_bar_menu',array(__CLASS__,'admin_bar_menu'),90);
        add_action('admin_enqueue_scripts',array(__CLASS__,'assets'));
        add_action('wp_ajax_multixor_get_post_types',array(__CLASS__,'ajax_get_post_types'));
        add_action('wp_ajax_multixor_search_content',array(__CLASS__,'ajax_search_content'));
        add_action('wp_ajax_multixor_get_taxonomies',array(__CLASS__,'ajax_get_taxonomies'));
        add_action('wp_ajax_multixor_get_terms',array(__CLASS__,'ajax_get_terms'));
        add_action('wp_ajax_multixor_job_status',array(__CLASS__,'ajax_job_status'));
        add_action('wp_ajax_multixor_full_preflight',array(__CLASS__,'ajax_full_preflight'));
        add_action('wp_ajax_multixor_repair_verification',array(__CLASS__,'ajax_repair_verification'));
        add_action('network_admin_edit_multixor_copy',array(__CLASS__,'handle_copy'));
        add_action('network_admin_edit_multixor_full_clone',array(__CLASS__,'handle_full_clone'));
        add_action('network_admin_edit_multixor_save_settings',array(__CLASS__,'handle_save_settings'));
        add_action('network_admin_edit_multixor_clear_logs',array(__CLASS__,'handle_clear_logs'));
        add_action('network_admin_edit_multixor_purge_jobs',array(__CLASS__,'handle_purge_jobs'));
    }
    public static function menu(){
        add_menu_page(
            'Multixor – Multisite Sync & Manager',
            'Multixor',
            'manage_network',
            'multixor-multisite-sync',
            array(__CLASS__,'render'),
            'dashicons-admin-multisite',
            35
        );

        /*
         * Network Admin submenu mirrors the horizontal tabs inside the plugin.
         * Keeping both makes each section directly accessible while preserving
         * the single-page workflow inside Multixor – Multisite Sync & Manager.
         */
        add_submenu_page(
            'multixor-multisite-sync',
            'Sync',
            'Sync',
            'manage_network',
            'multixor-multisite-sync',
            array(__CLASS__,'render')
        );
        add_submenu_page(
            'multixor-multisite-sync',
            'Full Site Copy',
            'Full Site Copy',
            'manage_network',
            'multixor-full-site',
            array(__CLASS__,'render_full_site_page')
        );
        add_submenu_page(
            'multixor-multisite-sync',
            'Settings & Auto Sync',
            'Settings & Auto Sync',
            'manage_network',
            'multixor-settings',
            array(__CLASS__,'render_settings_page')
        );
        add_submenu_page(
            'multixor-multisite-sync',
            'Network Orders',
            'Network Orders',
            'manage_network',
            'multixor-orders',
            array(__CLASS__,'render_orders_page')
        );
        add_submenu_page(
            'multixor-multisite-sync',
            'Customers',
            'Customers',
            'manage_network',
            'multixor-customers',
            array(__CLASS__,'render_customers_page')
        );
        add_submenu_page(
            'multixor-multisite-sync',
            'Jobs',
            'Jobs',
            'manage_network',
            'multixor-jobs',
            array(__CLASS__,'render_jobs_page')
        );
        add_submenu_page(
            'multixor-multisite-sync',
            'Logs',
            'Logs',
            'manage_network',
            'multixor-logs',
            array(__CLASS__,'render_logs_page')
        );
    }

    public static function admin_bar_menu( $wp_admin_bar ){
        if ( ! is_multisite() || ! current_user_can( 'manage_network' ) || ! is_object( $wp_admin_bar ) ) {
            return;
        }

        $root_url = network_admin_url( 'admin.php?page=multixor-multisite-sync' );

        $wp_admin_bar->add_node(
            array(
                'id'    => 'multixor-multisite-sync',
                'title' => '<span class="ab-icon dashicons dashicons-admin-multisite" aria-hidden="true"></span><span class="ab-label">Multixor</span>',
                'href'  => $root_url,
                'meta'  => array(
                    'class' => 'multixor-admin-bar',
                    'title' => 'Multixor – Multisite Sync & Manager',
                ),
            )
        );

        $links = array(
            'sync'       => array( 'Sync', 'multixor-multisite-sync' ),
            'full-site'  => array( 'Full Site Copy', 'multixor-full-site' ),
            'settings'   => array( 'Settings & Auto Sync', 'multixor-settings' ),
            'orders'     => array( 'Network Orders', 'multixor-orders' ),
            'customers'  => array( 'Customers', 'multixor-customers' ),
            'jobs'       => array( 'Jobs', 'multixor-jobs' ),
            'logs'       => array( 'Logs', 'multixor-logs' ),
        );

        foreach ( $links as $key => $link ) {
            $wp_admin_bar->add_node(
                array(
                    'id'     => 'multixor-multisite-sync-' . $key,
                    'parent' => 'multixor-multisite-sync',
                    'title'  => $link[0],
                    'href'   => network_admin_url( 'admin.php?page=' . $link[1] ),
                )
            );
        }
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin routing value.
    private static function page_slug(){ return isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : ''; }
    private static function is_plugin_page(){
        if ( ! is_network_admin() ) {
            return false;
        }

        $page = self::page_slug();
        $pages = array(
            'multixor-multisite-sync',
            'multixor-full-site',
            'multixor-settings',
            'multixor-orders',
            'multixor-customers',
            'multixor-jobs',
            'multixor-logs',
        );

        return in_array( $page, $pages, true );
    }
    private static function sites(){
        return get_sites(
            array(
                'number'   => 0,
                'deleted'  => 0,
                'archived' => 0,
                'spam'     => 0,
            )
        );
    }

    private static function site_label( $site ){
        if ( $site instanceof WP_Site ) {
            $blog_id = (int) $site->blog_id;
            $details = get_blog_details( $blog_id );
        } else {
            $blog_id = absint( $site );
            $details = $blog_id ? get_blog_details( $blog_id ) : false;
        }

        if ( ! $details ) {
            return 'Site #' . $blog_id;
        }

        $name = trim( (string) $details->blogname );
        return $name ? $name . ' (#' . $blog_id . ')' : 'Site #' . $blog_id;
    }

    private static function resolve_tab(){
        $page = self::page_slug();
        $map = array(
            'multixor-multisite-sync'           => 'sync',
            'multixor-full-site' => 'full-site',
            'multixor-settings'  => 'settings',
            'multixor-orders'    => 'orders',
            'multixor-customers' => 'customers',
            'multixor-jobs'      => 'jobs',
            'multixor-logs'      => 'logs',
        );

        return isset( $map[ $page ] ) ? $map[ $page ] : 'sync';
    }
    public static function assets( $hook = '' ){
        if ( ! self::is_plugin_page() ) {
            return;
        }

        wp_enqueue_style(
            'multixor-admin',
            MULTIXOR_URL . 'assets/admin.css',
            array(),
            MULTIXOR_VERSION
        );

        wp_enqueue_script(
            'multixor-admin',
            MULTIXOR_URL . 'assets/admin.js',
            array( 'jquery' ),
            MULTIXOR_VERSION,
            true
        );

        wp_localize_script(
            'multixor-admin',
            'MultixorData',
            array(
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce'   => wp_create_nonce( 'multixor_admin_ajax' ),
            )
        );
    }
    private static function tab_url($tab){
        $slugs=array('sync'=>'multixor-multisite-sync','full-site'=>'multixor-full-site','settings'=>'multixor-settings','orders'=>'multixor-orders','customers'=>'multixor-customers','jobs'=>'multixor-jobs','logs'=>'multixor-logs');
        return add_query_arg(array('page'=>$slugs[$tab]??'multixor-multisite-sync'),network_admin_url('admin.php'));
    }
    public static function render_full_site_page(){ self::render(); }
    public static function render_settings_page(){ self::render(); }
    public static function render_orders_page(){ self::render(); }
    public static function render_customers_page(){ self::render(); }
    public static function render_jobs_page(){ self::render(); }
    public static function render_logs_page(){ self::render(); }

    public static function render(){
        if(!current_user_can('manage_network'))return;
        $tab=self::resolve_tab();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only success notice.
        $message=isset($_GET['multixor_message'])?sanitize_text_field(wp_unslash($_GET['multixor_message'])):'';
        ?>
        <div class="wrap multixor-wrap">
            <div class="multixor-hero">
                <div><span class="multixor-eyebrow">WORDPRESS MULTISITE · BY THELEOPRESS</span><h1>Multixor – Multisite Sync & Manager</h1><p>Copy content, clone complete sites, automate one-way synchronization, and audit every operation from one network dashboard.</p></div>
                <span class="multixor-version">v<?php echo esc_html(MULTIXOR_VERSION); ?></span>
            </div>
            <?php if($message): ?><div class="notice notice-success is-dismissible"><p><?php echo esc_html($message); ?></p></div><?php endif; ?>
            <nav class="multixor-tabs" aria-label="Multixor – Multisite Sync & Manager sections">
                <a class="<?php echo 'sync'===$tab?'is-active':''; ?>" href="<?php echo esc_url(self::tab_url('sync')); ?>"><span class="dashicons dashicons-randomize"></span> Sync</a>
                <a class="<?php echo 'full-site'===$tab?'is-active':''; ?>" href="<?php echo esc_url(self::tab_url('full-site')); ?>"><span class="dashicons dashicons-admin-site-alt3"></span> Full Site Copy</a>
                <a class="<?php echo 'settings'===$tab?'is-active':''; ?>" href="<?php echo esc_url(self::tab_url('settings')); ?>"><span class="dashicons dashicons-admin-generic"></span> Settings</a>
                <a class="<?php echo 'orders'===$tab?'is-active':''; ?>" href="<?php echo esc_url(self::tab_url('orders')); ?>"><span class="dashicons dashicons-cart"></span> Network Orders</a>
                <a class="<?php echo 'customers'===$tab?'is-active':''; ?>" href="<?php echo esc_url(self::tab_url('customers')); ?>"><span class="dashicons dashicons-groups"></span> Customers</a>
                <a class="<?php echo 'jobs'===$tab?'is-active':''; ?>" href="<?php echo esc_url(self::tab_url('jobs')); ?>"><span class="dashicons dashicons-controls-repeat"></span> Jobs</a>
                <a class="<?php echo 'logs'===$tab?'is-active':''; ?>" href="<?php echo esc_url(self::tab_url('logs')); ?>"><span class="dashicons dashicons-list-view"></span> Logs</a>
            </nav>
            <?php
            if('sync'===$tab)self::render_sync(); elseif('full-site'===$tab)self::render_full_site(); elseif('settings'===$tab)self::render_settings(); elseif('orders'===$tab)self::render_network_orders(); elseif('customers'===$tab)self::render_network_customers(); elseif('jobs'===$tab)self::render_jobs(); else self::render_logs();
            ?>
        </div><?php
    }

    private static function render_sync(){ $sites=self::sites(); ?>
        <form id="multixor-copy-form" method="post" action="<?php echo esc_url(network_admin_url('edit.php?action=multixor_copy')); ?>">
            <?php wp_nonce_field('multixor_copy_action','multixor_nonce'); ?>
            <?php
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only job display selector.
            $active_job_id=isset($_GET['multixor_job'])?sanitize_text_field(wp_unslash($_GET['multixor_job'])):'';
            $active_job=$active_job_id?Multixor_Background::get_job($active_job_id):null;
            if($active_job):
                $total=max(1,(int)($active_job['total_items']??0));
                $done=min($total,(int)($active_job['done_items']??0));
                $remain=max(0,$total-$done);
                $pct=(int)round(($done/$total)*100);
            ?>
            <section class="multixor-card multixor-live-progress" id="multixor-live-progress" data-job-id="<?php echo esc_attr($active_job_id); ?>">
                <div class="multixor-live-head">
                    <div class="multixor-loader-ring" aria-hidden="true"></div>
                    <div>
                        <h2>Sync in progress</h2>
                        <p id="multixor-live-status"><?php echo esc_html(ucfirst((string)($active_job['status']??'queued'))); ?> · Safe background processing in groups of <?php echo esc_html((int)($active_job['batch_size']??Multixor_Background::CHUNK_SIZE)); ?>.</p>
                    </div>
                    <div class="multixor-live-actions">
                        <strong id="multixor-live-percent"><?php echo esc_html($pct); ?>%</strong>
                        <?php if('completed'!==(string)($active_job['status']??'')): ?>
                            <button type="button" class="button button-secondary multixor-resume-job" data-job-id="<?php echo esc_attr($active_job_id); ?>">Refresh / Resume</button>
                            <?php if('cancelled'!==(string)($active_job['status']??'')): ?>
                                <button type="button" class="button multixor-cancel-job" id="multixor-cancel-active-job">Stop Sync</button>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="multixor-live-bar"><span id="multixor-live-bar-fill" style="width:<?php echo esc_attr($pct); ?>%"></span></div>
                <div class="multixor-live-stats">
                    <div><span>Synced</span><strong id="multixor-live-done"><?php echo esc_html($done); ?></strong></div>
                    <div><span>Left</span><strong id="multixor-live-left"><?php echo esc_html($remain); ?></strong></div>
                    <div><span>Successful</span><strong id="multixor-live-success"><?php echo esc_html((int)($active_job['successful']??0)); ?></strong></div>
                    <div><span>Failed</span><strong id="multixor-live-failed"><?php echo esc_html((int)($active_job['failed']??0)); ?></strong></div>
                    <div><span>Batches</span><strong><span id="multixor-live-batches-done"><?php echo esc_html((int)($active_job['done_batches']??0)); ?></span>/<span id="multixor-live-batches-total"><?php echo esc_html((int)($active_job['total_batches']??0)); ?></span></strong></div>
                </div>
            </section>
            <?php endif; ?>
            <section class="multixor-card">
                <div class="multixor-card-head"><span class="multixor-step">1</span><div><h2>Choose content</h2><p>Select one or many posts, pages, products, categories, tags or other public content.</p></div></div>
                <div class="multixor-grid multixor-grid-3">
                    <label class="multixor-field"><span>Source Site</span><select name="source_blog" id="multixor-source-blog" required><option value="">Choose a site…</option><?php foreach($sites as $site): ?><option value="<?php echo esc_attr($site->blog_id); ?>"><?php echo esc_html(self::site_label($site).' — '.$site->domain.$site->path); ?></option><?php endforeach; ?></select></label>
                    <label class="multixor-field"><span>Content Type</span><select name="source_post_type" id="multixor-source-post-type" disabled required><option value="">Choose a site first…</option></select></label>
                    <label class="multixor-field"><span>Search</span><input type="search" id="multixor-content-search" placeholder="Search title, ID or SKU…" disabled></label>
                </div>
                <div id="multixor-tax-filter-wrap" class="multixor-filter-panel" hidden>
                    <div class="multixor-subhead"><div><h3>Filter products</h3><p>Filters combine with AND. Multiple terms inside one taxonomy use OR.</p></div><button type="button" class="button" id="multixor-clear-filters">Clear filters</button></div>
                    <div id="multixor-tax-filters" class="multixor-grid multixor-grid-3"></div>
                </div>
                <div class="multixor-picker-tabs"><button type="button" class="multixor-picker-tab is-active" data-picker-tab="all">All Items</button><button type="button" class="multixor-picker-tab" data-picker-tab="selected">Selected <span id="multixor-selected-count">0</span></button></div>
                <div class="multixor-picker-panel" data-picker-panel="all">
                    <div class="multixor-picker-tools"><button type="button" class="button" id="multixor-select-filtered">Select All Filtered</button><span id="multixor-result-count">0 results</span></div>
                    <select id="multixor-source-post" size="10" multiple disabled aria-label="Available content"></select>
                </div>
                <div class="multixor-picker-panel" data-picker-panel="selected" hidden><div id="multixor-selected-items" class="multixor-selected-list"><div class="multixor-empty">No items selected yet.</div></div><button type="button" class="button" id="multixor-clear-selected">Clear All</button></div>
                <div id="multixor-hidden-selections"></div>
            </section>
            <section class="multixor-card">
                <div class="multixor-card-head"><span class="multixor-step">2</span><div><h2>Destination sites</h2><p>The source site is automatically disabled.</p></div></div>
                <div class="multixor-toolbar"><label><input type="checkbox" id="multixor-select-all"> Select all available sites</label><strong id="multixor-destination-count">0 selected</strong></div>
                <div class="multixor-sites"><?php foreach($sites as $site): ?><label class="multixor-site" data-blog-id="<?php echo esc_attr($site->blog_id); ?>"><input type="checkbox" name="destination_blogs[]" value="<?php echo esc_attr($site->blog_id); ?>"><span><strong><?php echo esc_html(self::site_label($site)); ?></strong><small><?php echo esc_html($site->domain.$site->path); ?></small></span></label><?php endforeach; ?></div>
            </section>
            <section class="multixor-card">
                <div class="multixor-card-head"><span class="multixor-step">3</span><div><h2>Copy options</h2><p>Choose how destination content, media and Elementor data are handled.</p></div></div>
                <div class="multixor-grid multixor-grid-options">
                    <label class="multixor-field"><span>Existing Copy</span><select name="existing"><option value="update">Update existing</option><option value="skip">Skip existing</option><option value="create">Create another copy</option></select></label>
                    <label class="multixor-field"><span>Post Status</span><select name="status"><option value="same">Same as source</option><option value="draft">Draft</option><option value="publish">Publish</option></select></label>
                    <label class="multixor-field"><span>Slug</span><select name="slug_mode"><option value="source">Keep source slug</option><option value="existing">Keep destination slug when updating</option><option value="title">Generate from title</option></select></label>
                    <label class="multixor-field"><span>Media Handling</span><select name="media_mode"><option value="duplicate">Duplicate media to destination</option><option value="shared">Share media from source</option><option value="original">Keep original media URLs</option></select></label>
                    <label class="multixor-field multixor-batch-field"><span>Items per Batch</span><select name="batch_size"><option value="1">1 item — safest</option><option value="2">2 items — balanced</option><option value="3" selected>3 items — faster</option></select><small>Controls how many selected items run in each background batch.</small></label>
                </div>
                <div class="multixor-options-grid">
                    <div class="multixor-option-box"><h3>Content</h3><label><input type="checkbox" name="featured" value="1" checked> Featured images</label><label><input type="checkbox" name="taxonomies" value="1" checked> Categories, tags & taxonomies</label><label><input type="checkbox" name="meta" value="1" checked> Custom fields / post meta</label><label><input type="checkbox" name="keep_date" value="1" checked> Original publish date</label></div>
                    <div class="multixor-option-box"><h3>Elementor</h3><label class="multixor-field"><span>Handling</span><select name="elementor"><option value="auto">Auto detect</option><option value="force">Force Elementor</option><option value="standard">Standard WordPress</option></select></label><label><input type="checkbox" name="elementor_dynamic" value="1" checked> Remap dynamic query references</label><label><input type="checkbox" name="elementor_regenerate" value="1" checked> Regenerate Elementor CSS/data</label></div>
                </div>
            </section>
            <section class="multixor-card multixor-background-card">
                <div class="multixor-card-head"><span class="multixor-step"><span class="dashicons dashicons-update"></span></span><div><h2>Background queue</h2><p>Large copies run in independent batches of up to 3 selected items. Closing the browser does not cancel queued work.</p></div></div>
                <?php $jobs=array_values(array_filter(
                    Multixor_Background::recent_jobs(25),
                    static function($job){
                        return in_array((string)($job['status']??''),array('queued','running','processing'),true);
                    }
                ));
                $jobs=array_slice($jobs,0,5);
                if(!$jobs): ?>
                    <div class="multixor-empty">No active background jobs.</div>
                <?php else: ?>
                    <div class="multixor-job-list">
                    <?php foreach($jobs as $job):
                        $total=max(1,(int)($job['total_items']??0));
                        $done=min($total,(int)($job['done_items']??0));
                        $pct=(int)round(($done/$total)*100);
                    ?>
                        <div class="multixor-job">
                            <div class="multixor-job-top">
                                <div><strong><?php echo esc_html(ucfirst((string)($job['status']??'queued'))); ?></strong><span><?php echo esc_html($done.' / '.$total.' items'); ?></span></div>
                                <button type="button" class="button button-small multixor-cancel-job" data-job-id="<?php echo esc_attr($job['id']); ?>">Stop</button>
                            </div>
                            <div class="multixor-progress"><span style="width:<?php echo esc_attr($pct); ?>%"></span></div>
                            <small><?php echo esc_html('Job '.substr((string)$job['id'],0,8).' · '.(int)($job['done_batches']??0).'/'.(int)($job['total_batches']??0).' batches · '.(int)($job['successful']??0).' successful · '.(int)($job['failed']??0).' failed'); ?></small>
                        </div>
                    <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
            <section class="multixor-actionbar multixor-fixed-action"><div class="multixor-action-summary"><div><h2>Sync selected items</h2><p>Sync runs safely in background batches using the batch size you choose above. You can leave this page while it continues.</p></div><div class="multixor-action-stats"><span><strong id="multixor-action-item-count">0</strong> items</span><span><strong id="multixor-action-dest-count">0</strong> destinations</span></div></div><button id="multixor-copy-now" class="button button-primary button-hero" disabled>Sync Now</button></section>
        </form><?php }

    private static function render_full_site(){ $sites=self::sites();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only job display selector.
        $active_full_job_id=isset($_GET['multixor_full_job'])?sanitize_text_field(wp_unslash($_GET['multixor_full_job'])):'';
        $active_full_job=$active_full_job_id?Multixor_Full_Site_Background::get_job($active_full_job_id):null;
        ?>

        <?php if($active_full_job):
            $db_total=max(0,(int)($active_full_job['db_total']??0));
            $db_done=min($db_total,(int)($active_full_job['db_done']??0));
            $setup_weight=10;
            $menus_weight=!empty($active_full_job['components']['menus'])?5:0;
            $verify_weight=5;
            $work_weight=max(1,100-$setup_weight-$menus_weight-$verify_weight);
            $work_pct=$db_total>0?($db_done/$db_total):1;
            $pct=!empty($active_full_job['setup_done'])?$setup_weight:2;
            $pct+=(int)round($work_pct*$work_weight);
            if(!empty($active_full_job['menus_done']))$pct+=$menus_weight;
            $verify_total=max(0,(int)($active_full_job['verification_total']??0));
            $verify_done=min($verify_total,max(0,(int)($active_full_job['verification_cursor']??0)));
            if($verify_total>0)$pct+=(int)round(($verify_done/$verify_total)*$verify_weight);
            elseif($db_done>=$db_total)$pct+=$verify_weight;
            if('completed'===($active_full_job['status']??''))$pct=100;
            $pct=max(0,min(100,$pct));
        ?>
        <section class="multixor-card multixor-full-progress" id="multixor-full-live-progress" data-job-id="<?php echo esc_attr($active_full_job_id); ?>">
            <div class="multixor-live-head">
                <div class="multixor-loader-ring" aria-hidden="true"></div>
                <div>
                    <h2>Full site copy in progress</h2>
                    <p id="multixor-full-stage"><?php echo esc_html($active_full_job['stage']??'Preparing'); ?> · This continues in background even if you leave the page.</p>
                </div>
                <div class="multixor-live-actions">
                    <strong id="multixor-full-percent"><?php echo esc_html($pct); ?>%</strong>
                    <?php if(in_array((string)($active_full_job['status']??''),array('cancelled','failed'),true)): ?>
                        <button type="button" class="button button-primary multixor-resume-full-site" data-job-id="<?php echo esc_attr($active_full_job_id); ?>">Continue Copy</button>
                    <?php elseif('completed'!==(string)($active_full_job['status']??'')): ?>
                        <button type="button" class="button multixor-cancel-full-site" data-job-id="<?php echo esc_attr($active_full_job_id); ?>">Stop Copy</button>
                    <?php endif; ?>
                </div>
            </div>

            <div class="multixor-live-bar"><span id="multixor-full-bar-fill" style="width:<?php echo esc_attr($pct); ?>%"></span></div>

            <div class="multixor-full-progress-grid">
                <div class="multixor-progress-metric"><span>Database</span><strong><b id="multixor-full-db-done"><?php echo esc_html($db_done); ?></b> / <b id="multixor-full-db-total"><?php echo esc_html($db_total); ?></b></strong><small><b id="multixor-full-db-left"><?php echo esc_html(max(0,$db_total-$db_done)); ?></b> items left</small></div>
                <div class="multixor-progress-metric"><span>Media files created</span><strong id="multixor-full-files-synced"><?php echo esc_html((int)($active_full_job['files_synced']??0)); ?></strong><small><span id="multixor-full-files-total"><?php echo esc_html((int)($active_full_job['files_total']??0)); ?></span> source attachments detected</small></div>
                <div class="multixor-progress-metric"><span>Successful items</span><strong id="multixor-full-success"><?php echo esc_html((int)($active_full_job['success']??0)); ?></strong><small>Copied or updated</small></div>
                <div class="multixor-progress-metric"><span>Failed items</span><strong id="multixor-full-failed"><?php echo esc_html((int)($active_full_job['failed']??0)); ?></strong><small>Review logs if non-zero</small></div>
                <div class="multixor-progress-metric"><span>Destination</span><strong id="multixor-full-destination"><?php echo esc_html(!empty($active_full_job['destination_blog'])?'#'.(int)$active_full_job['destination_blog']:'Creating…'); ?></strong><small>Destination site ID</small></div>
            </div>

            <div class="multixor-copy-stages">
                <span class="<?php echo !empty($active_full_job['setup_done'])?'is-done':'is-active'; ?>">1. Site & settings</span>
                <?php $multixor_term_total=(int)($active_full_job['manifest_counts']['terms']??count((array)($active_full_job['manifest']['terms']??array()))); $multixor_content_total=(int)($active_full_job['manifest_counts']['content']??count((array)($active_full_job['manifest']['content']??array()))); ?>
                <span class="<?php echo ($active_full_job['term_cursor']??0)>=$multixor_term_total?'is-done':(!empty($active_full_job['setup_done'])?'is-active':''); ?>">2. Taxonomies</span>
                <span class="<?php echo ($active_full_job['content_cursor']??0)>=$multixor_content_total?'is-done':(($active_full_job['term_cursor']??0)>=$multixor_term_total?'is-active':''); ?>">3. Content & media</span>
                <span class="<?php echo !empty($active_full_job['menus_done'])?'is-done':''; ?>">4. Menus</span>
                <span class="<?php echo 'completed'===($active_full_job['status']??'')?'is-done':((int)($active_full_job['verification_cursor']??0)>0?'is-active':''); ?>">5. Verify & finish</span>
            </div>
        </section>
        <?php endif; ?>

        <form id="multixor-full-site-form" method="post" action="<?php echo esc_url(network_admin_url('edit.php?action=multixor_full_clone')); ?>">
            <?php wp_nonce_field('multixor_full_clone_action','multixor_clone_nonce'); ?>

            <section class="multixor-card">
                <div class="multixor-card-head"><span class="multixor-step">1</span><div><h2>Full Site Copy</h2><p>Create a new subsite from an existing site, or synchronize selected components into an existing destination.</p></div></div>
                <div class="multixor-grid multixor-grid-3">
                    <label class="multixor-field"><span>Source Site / ID</span><select name="source_blog" required><option value="">Choose source…</option><?php foreach($sites as $site): ?><option value="<?php echo esc_attr($site->blog_id); ?>">#<?php echo esc_html($site->blog_id.' — '.self::site_label($site).' — '.$site->domain.$site->path); ?></option><?php endforeach; ?></select></label>
                    <label class="multixor-field"><span>Destination Mode</span><select name="destination_mode" id="multixor-clone-mode"><option value="new">Create new subsite</option><option value="existing">Copy into existing subsite</option></select></label>
                    <label class="multixor-field" id="multixor-existing-dest" hidden><span>Existing Destination</span><select name="destination_blog"><option value="">Choose destination…</option><?php foreach($sites as $site): ?><option value="<?php echo esc_attr($site->blog_id); ?>">#<?php echo esc_html($site->blog_id.' — '.self::site_label($site)); ?></option><?php endforeach; ?></select></label>
                </div>

                <div id="multixor-new-site-fields" class="multixor-grid multixor-grid-3 multixor-top-gap">
                    <label class="multixor-field"><span>New Site Title</span><input type="text" name="site_title" placeholder="USA Store"></label>
                    <label class="multixor-field"><span>URL / Path</span><input type="text" name="site_slug" placeholder="us"></label>
                    <label class="multixor-field"><span>Administrator Email</span><input type="email" name="admin_email" value="<?php echo esc_attr(get_site_option('admin_email')); ?>"></label>
                </div>
            </section>

            <section class="multixor-card">
                <div class="multixor-card-head"><span class="multixor-step">2</span><div><h2>What should be copied?</h2><p>Choose exactly which site components should be recreated or synchronized.</p></div></div>

                <div class="multixor-options-grid multixor-options-grid-3">
                    <div class="multixor-option-box">
                        <h3>Content</h3>
                        <label><input type="checkbox" name="components[content]" value="1" checked> Posts, pages & public post types</label>
                        <label><input type="checkbox" name="components[products]" value="1" checked> WooCommerce products + variations</label>
                        <label><input type="checkbox" name="components[taxonomies]" value="1" checked> Categories, tags & taxonomies</label>
                        <label><input type="checkbox" name="components[elementor_templates]" value="1" checked> Elementor templates</label>
                        <label><input type="checkbox" name="components[menus]" value="1" checked> Navigation menus</label>
                    </div>

                    <div class="multixor-option-box">
                        <h3>Design & Settings</h3>
                        <label><input type="checkbox" name="components[theme]" value="1" checked> Active theme + Customizer/theme mods</label>
                        <label><input type="checkbox" name="components[site_options]" value="1" checked> Safe site/WooCommerce settings</label>
                        <label><input type="checkbox" name="components[users]" value="1"> Users and site roles</label>
                    </div>

                    <div class="multixor-option-box">
                        <h3>Media & Audit</h3>
                        <label class="multixor-field"><span>Media Handling</span><select name="components[media_mode]"><option value="duplicate">Duplicate media</option><option value="shared">Share source media</option><option value="original">Keep original URLs</option></select></label>
                        <label><input type="checkbox" name="components[show_logs]" value="1" checked> Record detailed operation logs</label>
                    </div>
                </div>
            </section>

            <section class="multixor-card multixor-preflight-card">
                <div class="multixor-card-head multixor-card-head-between">
                    <div class="multixor-card-head"><span class="multixor-step">3</span><div><h2>Pre-Flight Check</h2><p>Validate the source, destination, plugins, content volume and available storage before starting a large copy.</p></div></div>
                    <button type="button" class="button button-secondary" id="multixor-run-preflight">Run Pre-Flight Check</button>
                </div>
                <div id="multixor-preflight-result" class="multixor-preflight-result"><span>Not checked yet.</span></div>
            </section>

            <section class="multixor-warning"><strong>Safe background copy:</strong> The browser only starts the job. Database/content/media processing continues independently in small background chunks, so closing the tab or receiving a browser/proxy 504 does not cancel the queued work.</section>

            <section class="multixor-actionbar multixor-fixed-action multixor-full-fixed-action">
                <div><h2>Start full site copy</h2><p>The progress panel will show the current stage, percentage, database items and media files copied.</p></div>
                <button class="button button-primary button-hero">Start Full Site Copy</button>
            </section>
        </form>
        <?php
    }

    private static function discover_source_meta_keys( $blog_id ) {
        global $wpdb;
        $blog_id = absint( $blog_id );
        if ( ! $blog_id || ! get_site( $blog_id ) ) return array();

        switch_to_blog( $blog_id );
        global $wpdb;

        // Read distinct post meta actually present on the selected master site.
        // Limit is deliberately high enough for plugin-heavy WooCommerce installations.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            "SELECT pm.meta_key, COUNT(*) AS uses_count
             FROM {$wpdb->postmeta} pm
             INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE p.post_type NOT IN ('revision','nav_menu_item')
               AND pm.meta_key <> ''
             GROUP BY pm.meta_key
             ORDER BY pm.meta_key ASC
             LIMIT 5000"
        );

        $keys = array();
        foreach ( (array) $rows as $row ) {
            $key = (string) $row->meta_key;
            if ( in_array( $key, array('_edit_lock','_edit_last','_wp_old_slug'), true ) ) continue;
            $keys[$key] = (int) $row->uses_count;
        }
        restore_current_blog();
        return $keys;
    }

    private static function render_settings(){ $s=Multixor_Sync::get(); $sites=self::sites(); $source=(int)$s['source_blog']; $available_types=array(); if($source){ switch_to_blog($source); $available_types=get_post_types(array('public'=>true),'objects'); restore_current_blog(); } ?>
        <form method="post" action="<?php echo esc_url(network_admin_url('edit.php?action=multixor_save_settings')); ?>">
            <?php wp_nonce_field('multixor_settings_action','multixor_settings_nonce'); ?>
            <section class="multixor-card"><div class="multixor-card-head"><span class="multixor-step">A</span><div><h2>Automatic Sync Workflow</h2><p>One-way source → destination synchronization. Nothing syncs until you explicitly enable it.</p></div></div>
                <div class="multixor-import-compat">
                    <strong>Import-safe Auto Sync</strong>
                    <p>Product imports are deferred and deduplicated before syncing, so destination sites receive the final saved product state. Supported workflows include WooCommerce's native CSV importer, WP All Import / WooCommerce Add-On, WebToffee Product Import Export, and other importers that save through standard WordPress/WooCommerce post and meta APIs.</p>
                </div>
                <div class="multixor-master-toggle"><label><input type="checkbox" name="sync[enabled]" value="1" <?php checked(!empty($s['enabled'])); ?>> <strong>Enable automatic sync</strong></label><span>Changes saved on the source can automatically update tracked copies.</span></div>
                <div class="multixor-grid multixor-grid-3 multixor-top-gap"><label class="multixor-field"><span>Master Source Site</span><select name="sync[source_blog]"><option value="">Choose source…</option><?php foreach($sites as $site): ?><option value="<?php echo esc_attr($site->blog_id); ?>" <?php selected($source,$site->blog_id); ?>>#<?php echo esc_html($site->blog_id.' — '.self::site_label($site)); ?></option><?php endforeach; ?></select></label><label class="multixor-field"><span>Media Strategy</span><select name="sync[media_mode]"><option value="duplicate" <?php selected($s['media_mode'],'duplicate'); ?>>Duplicate media</option><option value="shared" <?php selected($s['media_mode'],'shared'); ?>>Share source media</option><option value="original" <?php selected($s['media_mode'],'original'); ?>>Keep original URLs</option></select></label><label class="multixor-field"><span>Conflict Policy</span><select name="sync[conflict]"><option value="source_wins" <?php selected($s['conflict'],'source_wins'); ?>>Source always wins</option><option value="skip_modified" <?php selected($s['conflict'],'skip_modified'); ?>>Skip manually modified destination</option></select></label></div>
                <div class="multixor-subsection"><h3>Destination sites</h3><div class="multixor-sites"><?php foreach($sites as $site): ?><label class="multixor-site"><input type="checkbox" name="sync[destinations][]" value="<?php echo esc_attr($site->blog_id); ?>" <?php checked(in_array((int)$site->blog_id,array_map('intval',(array)$s['destinations']),true)); ?>><span><strong><?php echo esc_html(self::site_label($site)); ?></strong><small><?php echo esc_html($site->domain.$site->path); ?></small></span></label><?php endforeach; ?></div></div>
                <div class="multixor-subsection"><h3>Content types to sync</h3><div class="multixor-chip-grid"><?php $types=$available_types?:array('post'=>(object)array('labels'=>(object)array('name'=>'Posts')),'page'=>(object)array('labels'=>(object)array('name'=>'Pages')),'product'=>(object)array('labels'=>(object)array('name'=>'Products'))); foreach($types as $name=>$obj): if('attachment'===$name)continue; ?><label><input type="checkbox" name="sync[post_types][]" value="<?php echo esc_attr($name); ?>" <?php checked(in_array($name,(array)$s['post_types'],true)); ?>> <?php echo esc_html($obj->labels->name); ?></label><?php endforeach; ?></div></div>
            </section>
            <section class="multixor-card"><div class="multixor-card-head"><span class="multixor-step">B</span><div><h2>Sync components</h2><p>Choose exactly what is allowed to overwrite destination copies.</p></div></div><div class="multixor-options-grid multixor-options-grid-3">
                <div class="multixor-option-box"><h3>Core Content</h3><?php foreach(array('sync_title'=>'Title','sync_content'=>'Content','sync_excerpt'=>'Excerpt','sync_status'=>'Status','sync_slug'=>'Slug','sync_date'=>'Publish date') as $k=>$label): ?><label><input type="checkbox" name="sync[<?php echo esc_attr($k); ?>]" value="1" <?php checked(!empty($s[$k])); ?>> <?php echo esc_html($label); ?></label><?php endforeach; ?></div>
                <div class="multixor-option-box"><h3>Relationships & Media</h3><?php foreach(array('featured'=>'Featured image','taxonomies'=>'Taxonomies','meta'=>'Custom fields/meta','elementor'=>'Elementor data + CSS') as $k=>$label): ?><label><input type="checkbox" name="sync[<?php echo esc_attr($k); ?>]" value="1" <?php checked(!empty($s[$k])); ?>> <?php echo esc_html($label); ?></label><?php endforeach; ?></div>
                <div class="multixor-option-box"><h3>WooCommerce</h3><label><input type="checkbox" name="sync[products]" value="1" <?php checked(!empty($s['products'])); ?>> Product data, prices, stock, gallery</label><label><input type="checkbox" name="sync[variations]" value="1" <?php checked(!empty($s['variations'])); ?>> Variable product variations</label></div>
                <div class="multixor-option-box multixor-delete-box"><h3>Deletion Sync</h3>
                    <label><input type="checkbox" name="sync[deletions]" value="1" <?php checked(!empty($s['deletions'])); ?>> Sync source deletions to destination sites</label>
                    <label><input type="checkbox" name="sync[delete_taxonomies]" value="1" <?php checked(!empty($s['delete_taxonomies'])); ?>> Also delete copied categories &amp; tags</label>
                    <label class="multixor-field multixor-inline-select"><span>Destination deletion mode</span><select name="sync[deletion_mode]"><option value="trash" <?php selected(($s['deletion_mode']??'trash'),'trash'); ?>>Move to Trash (recommended)</option><option value="delete" <?php selected(($s['deletion_mode']??'trash'),'delete'); ?>>Permanently Delete</option></select></label>
                    <small>Applies to enabled post types: products, pages, posts and other selected content. Product variations are handled with the parent product.</small>
                </div>
            </div>
            <div class="multixor-subsection multixor-integration-section">
                <div class="multixor-subhead"><div><h3>Custom fields & plugin data</h3><p>Choose which plugin-specific post meta is allowed to synchronize. Use Selected integrations when you do not want every custom meta field overwritten.</p></div></div>
                <div class="multixor-grid multixor-grid-3 multixor-top-gap">
                    <label class="multixor-field"><span>Custom Meta Mode</span><select name="sync[meta_mode]"><option value="all" <?php selected(($s['meta_mode']??'all'),'all'); ?>>All custom fields / post meta</option><option value="selected" <?php selected(($s['meta_mode']??'all'),'selected'); ?>>Selected integrations only</option></select></label>
                    <div class="multixor-integration-note"><strong>Recommended:</strong><span>Use “Selected integrations only” on complex production stores so unrelated plugin state is not overwritten.</span></div>
                </div>
                <div class="multixor-integration-grid">
                    <label class="multixor-integration-card"><input type="checkbox" name="sync[sync_acf]" value="1" <?php checked(!empty($s['sync_acf'])); ?>><span><strong>Advanced Custom Fields (ACF)</strong><small>Field values and ACF field-reference metadata.</small></span></label>
                    <label class="multixor-integration-card"><input type="checkbox" name="sync[sync_jet]" value="1" <?php checked(!empty($s['sync_jet'])); ?>><span><strong>JetEngine / JetWooBuilder / Crocoblock</strong><small>Jet custom meta such as product videos and builder-specific fields.</small></span></label>
                    <label class="multixor-integration-card"><input type="checkbox" name="sync[sync_rank_math]" value="1" <?php checked(!empty($s['sync_rank_math'])); ?>><span><strong>Rank Math SEO</strong><small>SEO titles, descriptions, schema and Rank Math post metadata.</small></span></label>
                    <label class="multixor-integration-card"><input type="checkbox" name="sync[sync_yoast]" value="1" <?php checked(!empty($s['sync_yoast'])); ?>><span><strong>Yoast SEO</strong><small>Yoast titles, descriptions, canonical and social metadata.</small></span></label>
                    <label class="multixor-integration-card"><input type="checkbox" name="sync[sync_woo_extra]" value="1" <?php checked(!empty($s['sync_woo_extra'])); ?>><span><strong>WooCommerce Extended Meta</strong><small>Extra product/variation pricing, stock, dimensions and WooCommerce plugin meta.</small></span></label>
                </div>
                <?php
                $meta_source = absint($s['source_blog'] ?? 0);
                $discovered_meta = self::discover_source_meta_keys($meta_source);
                $selected_meta = array_map('strval', (array)($s['selected_meta_keys'] ?? array()));
                ?>
                <div class="multixor-meta-browser">
                    <div class="multixor-subhead">
                        <div>
                            <h3>Detected metadata on master source</h3>
                            <p><?php echo $meta_source ? esc_html(count($discovered_meta).' unique meta keys detected on Site #'.$meta_source.'. Select individual keys that should be allowed to auto sync.') : 'Choose a Master Source Site and save once to scan its metadata.'; ?></p>
                        </div>
                        <?php if($discovered_meta): ?><input type="search" id="multixor-meta-search" placeholder="Search meta keys..." class="multixor-meta-search"><?php endif; ?>
                    </div>
                    <?php if($discovered_meta): ?>
                    <div class="multixor-meta-actions"><button type="button" class="button" id="multixor-meta-select-visible">Select visible</button><button type="button" class="button" id="multixor-meta-clear">Clear selected</button><span><strong id="multixor-meta-selected-count"><?php echo esc_html(count($selected_meta)); ?></strong> selected</span></div>
                    <div class="multixor-meta-key-grid" id="multixor-meta-key-grid">
                        <?php foreach($discovered_meta as $meta_key=>$uses): ?>
                        <label class="multixor-meta-key" data-key="<?php echo esc_attr(strtolower($meta_key)); ?>">
                            <input type="checkbox" name="sync[selected_meta_keys][]" value="<?php echo esc_attr($meta_key); ?>" <?php checked(in_array($meta_key,$selected_meta,true)); ?>>
                            <span><code><?php echo esc_html($meta_key); ?></code><small><?php echo esc_html(number_format_i18n($uses).' record'.($uses===1?'':'s')); ?></small></span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?><div class="multixor-empty multixor-meta-empty">No source metadata loaded yet.</div><?php endif; ?>
                </div>
                <label class="multixor-field multixor-custom-meta-field"><span>Additional Meta Keys / Prefixes</span><textarea name="sync[custom_meta_patterns]" rows="5" placeholder="_my_custom_field&#10;custom_prefix_*&#10;another_exact_key"><?php echo esc_textarea($s['custom_meta_patterns']??''); ?></textarea><small>Optional. Add exact meta keys or prefixes ending with <code>*</code>. Use one per line or separate with commas.</small></label>
            </div>
            </section>
            <section class="multixor-card"><div class="multixor-card-head"><span class="multixor-step">C</span><div><h2>Reconciliation & Logs</h2><p>Optional scheduled sweep catches changes missed by hooks or imports.</p></div></div><div class="multixor-grid multixor-grid-3"><label class="multixor-field"><span>Scheduled Reconciliation</span><select name="sync[scheduled_reconcile]"><option value="0" <?php selected(empty($s['scheduled_reconcile']),true); ?>>Off</option><option value="1" <?php selected(!empty($s['scheduled_reconcile']),true); ?>>On</option></select></label><label class="multixor-field"><span>Frequency</span><select name="sync[schedule]"><option value="hourly" <?php selected($s['schedule'],'hourly'); ?>>Hourly</option><option value="twicedaily" <?php selected($s['schedule'],'twicedaily'); ?>>Twice daily</option><option value="daily" <?php selected($s['schedule'],'daily'); ?>>Daily</option></select></label><label class="multixor-field"><span>Logging</span><select name="sync[logs]"><option value="1" <?php selected(!empty($s['logs']),true); ?>>Keep logs</option><option value="0" <?php selected(empty($s['logs']),true); ?>>Minimal logging</option></select></label></div></section>
            <section class="multixor-card"><div class="multixor-card-head"><span class="multixor-step">D</span><div><h2>Data & Privacy</h2><p>Multixor – Multisite Sync & Manager does not send telemetry or job data to external services.</p></div></div><div class="multixor-option-box"><label><input type="checkbox" name="sync[delete_data_on_uninstall]" value="1" <?php checked(!empty($s['delete_data_on_uninstall'])); ?>> Delete plugin settings, logs, job history, mapping metadata and custom tables when uninstalled</label><small>Disabled by default. Leave it off to preserve data for a future reinstall.</small></div></section>
            <section class="multixor-actionbar multixor-fixed-action multixor-settings-fixed"><div><h2>Save workflow</h2><p>Automatic synchronization remains one-way from the selected master source site.</p></div><button class="button button-primary button-hero">Save Settings</button></section>
        </form><?php }

    private static function render_network_orders(){
        $sites=self::sites();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
        $site_filter=isset($_GET['order_site'])?absint(wp_unslash($_GET['order_site'])):0;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
        $status_filter=isset($_GET['order_status'])?sanitize_key(wp_unslash($_GET['order_status'])):'';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
        $search=isset($_GET['order_search'])?sanitize_text_field(wp_unslash($_GET['order_search'])):'';

        $rows=array();
        $stores_scanned=0;
        if(function_exists('wc_get_orders')){
            $allowed=array_keys((array)wc_get_order_statuses());
            if($status_filter && !in_array('wc-'.$status_filter,$allowed,true))$status_filter='';
            foreach($sites as $site){
                $blog_id=(int)$site->blog_id;
                if($site_filter && $blog_id!==$site_filter)continue;
                switch_to_blog($blog_id);
                try{
                    $args=array('limit'=>75,'orderby'=>'date','order'=>'DESC','return'=>'objects');
                    if($status_filter)$args['status']=$status_filter;
                    $orders=wc_get_orders($args);
                    $stores_scanned++;
                    foreach((array)$orders as $order){
                        if(!is_object($order)||!method_exists($order,'get_id'))continue;
                        $id=(int)$order->get_id();
                        $name=trim((string)$order->get_formatted_billing_full_name());
                        $email=sanitize_email((string)$order->get_billing_email());
                        if($search){
                            $haystack=strtolower($id.' '.$name.' '.$email);
                            if(false===strpos($haystack,strtolower($search)))continue;
                        }
                        $created=$order->get_date_created();
                        $edit=method_exists($order,'get_edit_order_url')?$order->get_edit_order_url():admin_url('post.php?post='.$id.'&action=edit');
                        $rows[]=array(
                            'id'=>$id,'site'=>self::site_label($site),'site_url'=>get_home_url($blog_id),
                            'date'=>$created?$created->date_i18n('Y-m-d H:i'):'','ts'=>$created?(int)$created->getTimestamp():0,
                            'customer'=>$name?:'Guest','email'=>$email,'status'=>(string)$order->get_status(),
                            'total'=>(string)$order->get_formatted_order_total(),'payment'=>(string)$order->get_payment_method_title(),
                            'edit_url'=>$edit,
                        );
                    }
                }catch(Throwable $e){}
                restore_current_blog();
            }
            usort($rows,static function($a,$b){return (int)$b['ts']<=>(int)$a['ts'];});
            $rows=array_slice($rows,0,100);
        }
        ?>
        <section class="multixor-card">
            <div class="multixor-card-head multixor-card-head-between">
                <div class="multixor-card-head"><span class="multixor-step"><span class="dashicons dashicons-cart"></span></span><div><h2>Network Orders</h2><p>View recent WooCommerce orders across the network from one dashboard.</p></div></div>
                <div class="multixor-order-summary"><strong><?php echo esc_html(count($rows)); ?> shown</strong><span><?php echo esc_html($stores_scanned); ?> store(s) scanned</span></div>
            </div>
            <?php if(!function_exists('wc_get_orders')): ?>
                <div class="multixor-warning"><strong>WooCommerce is unavailable in Network Admin.</strong> Network Orders requires WooCommerce to be active.</div>
            <?php else: ?>
                <form method="get" action="<?php echo esc_url(network_admin_url('admin.php')); ?>" class="multixor-order-filters">
                    <input type="hidden" name="page" value="multixor-orders">
                    <label class="multixor-field"><span>Store</span><select name="order_site"><option value="0">All stores</option><?php foreach($sites as $site): ?><option value="<?php echo esc_attr((int)$site->blog_id); ?>" <?php selected($site_filter,(int)$site->blog_id); ?>><?php echo esc_html(self::site_label($site)); ?></option><?php endforeach; ?></select></label>
                    <label class="multixor-field"><span>Status</span><select name="order_status"><option value="">All statuses</option><?php foreach((array)wc_get_order_statuses() as $key=>$label): $value=preg_replace('/^wc-/','',(string)$key); ?><option value="<?php echo esc_attr($value); ?>" <?php selected($status_filter,$value); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?></select></label>
                    <label class="multixor-field multixor-order-search"><span>Search</span><input type="search" name="order_search" value="<?php echo esc_attr($search); ?>" placeholder="Order ID, customer or email"></label>
                    <div class="multixor-order-filter-actions"><button class="button button-primary" type="submit">Filter Orders</button><a class="button" href="<?php echo esc_url(self::tab_url('orders')); ?>">Reset</a></div>
                </form>
                <?php if(!$rows): ?><div class="multixor-empty">No matching orders found.</div><?php else: ?>
                <div class="multixor-log-table-wrap"><table class="widefat striped multixor-log-table multixor-orders-table"><thead><tr><th>Order</th><th>Store</th><th>Date</th><th>Customer</th><th>Status</th><th>Total</th><th>Payment</th><th>Manage</th></tr></thead><tbody>
                <?php foreach($rows as $row): ?><tr>
                    <td><strong>#<?php echo esc_html($row['id']); ?></strong></td>
                    <td><a href="<?php echo esc_url($row['site_url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($row['site']); ?></a></td>
                    <td><?php echo esc_html($row['date']); ?></td>
                    <td><strong><?php echo esc_html($row['customer']); ?></strong><?php if($row['email']): ?><small class="multixor-order-email"><?php echo esc_html($row['email']); ?></small><?php endif; ?></td>
                    <td><span class="multixor-order-status multixor-order-status-<?php echo esc_attr(sanitize_html_class($row['status'])); ?>"><?php echo esc_html(ucfirst($row['status'])); ?></span></td>
                    <td><?php echo wp_kses_post($row['total']); ?></td>
                    <td><?php echo esc_html($row['payment']?:'—'); ?></td>
                    <td><a class="button button-small" href="<?php echo esc_url($row['edit_url']); ?>">Open Order</a></td>
                </tr><?php endforeach; ?></tbody></table></div>
                <?php endif; ?>
            <?php endif; ?>
        </section><?php
    }

    private static function render_network_customers(){
        $sites=self::sites();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
        $site_filter=isset($_GET['customer_site'])?absint(wp_unslash($_GET['customer_site'])):0;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
        $search=isset($_GET['customer_search'])?sanitize_text_field(wp_unslash($_GET['customer_search'])):'';

        $rows=array();
        $stores_scanned=0;
        if(function_exists('wc_get_customer_order_count') && function_exists('wc_get_customer_total_spent')){
            foreach($sites as $site){
                $blog_id=(int)$site->blog_id;
                if($site_filter && $blog_id!==$site_filter)continue;
                switch_to_blog($blog_id);
                try{
                    $query=array(
                        'number'=>75,
                        'orderby'=>'registered',
                        'order'=>'DESC',
                        'fields'=>'all',
                    );
                    if($search)$query['search']='*'.$search.'*';
                    $users=get_users($query);
                    $stores_scanned++;
                    foreach((array)$users as $user){
                        if(!$user instanceof WP_User)continue;
                        $roles=(array)$user->roles;
                        if(!in_array('customer',$roles,true) && !in_array('subscriber',$roles,true))continue;
                        $count=(int)wc_get_customer_order_count($user->ID);
                        if($count<1)continue;
                        $name=trim((string)$user->display_name);
                        $rows[]=array(
                            'user_id'=>(int)$user->ID,
                            'site'=>self::site_label($site),
                            'email'=>sanitize_email((string)$user->user_email),
                            'name'=>$name?:$user->user_login,
                            'orders'=>$count,
                            'spent'=>(float)wc_get_customer_total_spent($user->ID),
                            'registered'=>(string)$user->user_registered,
                            'manage_url'=>network_admin_url('user-edit.php?user_id='.(int)$user->ID),
                        );
                    }
                }catch(Throwable $e){}
                restore_current_blog();
            }
            usort($rows,static function($a,$b){
                return strcmp((string)$b['registered'],(string)$a['registered']);
            });
            $rows=array_slice($rows,0,100);
        }
        ?>
        <section class="multixor-card">
            <div class="multixor-card-head multixor-card-head-between">
                <div class="multixor-card-head"><span class="multixor-step"><span class="dashicons dashicons-groups"></span></span><div><h2>Network Customers</h2><p>View customers who have placed orders across the multisite network.</p></div></div>
                <div class="multixor-order-summary"><strong><?php echo esc_html(count($rows)); ?> shown</strong><span><?php echo esc_html($stores_scanned); ?> store(s) scanned</span></div>
            </div>

            <?php if(!function_exists('wc_get_customer_order_count')): ?>
                <div class="multixor-warning"><strong>WooCommerce is unavailable in Network Admin.</strong> Customers requires WooCommerce to be active.</div>
            <?php else: ?>
                <form method="get" action="<?php echo esc_url(network_admin_url('admin.php')); ?>" class="multixor-order-filters multixor-customer-filters">
                    <input type="hidden" name="page" value="multixor-customers">
                    <label class="multixor-field"><span>Store</span><select name="customer_site"><option value="0">All stores</option><?php foreach($sites as $site): ?><option value="<?php echo esc_attr((int)$site->blog_id); ?>" <?php selected($site_filter,(int)$site->blog_id); ?>><?php echo esc_html(self::site_label($site)); ?></option><?php endforeach; ?></select></label>
                    <label class="multixor-field multixor-order-search"><span>Search</span><input type="search" name="customer_search" value="<?php echo esc_attr($search); ?>" placeholder="Name, username or email"></label>
                    <div class="multixor-order-filter-actions"><button type="submit" class="button button-primary">Filter Customers</button><a class="button" href="<?php echo esc_url(self::tab_url('customers')); ?>">Reset</a></div>
                </form>

                <?php if(!$rows): ?><div class="multixor-empty">No matching customers found.</div><?php else: ?>
                <div class="multixor-log-table-wrap"><table class="widefat striped multixor-log-table multixor-orders-table"><thead><tr><th>Customer</th><th>Store</th><th>Email</th><th>Orders</th><th>Total Spent</th><th>Registered</th><th>Manage</th></tr></thead><tbody>
                <?php foreach($rows as $row): ?><tr>
                    <td><strong><?php echo esc_html($row['name']); ?></strong><small class="multixor-order-email">User #<?php echo esc_html($row['user_id']); ?></small></td>
                    <td><?php echo esc_html($row['site']); ?></td>
                    <td><?php echo esc_html($row['email']); ?></td>
                    <td><?php echo esc_html($row['orders']); ?></td>
                    <td><?php echo wp_kses_post(function_exists('wc_price')?wc_price($row['spent']):esc_html(number_format_i18n($row['spent'],2))); ?></td>
                    <td><?php echo esc_html($row['registered']); ?></td>
                    <td><a class="button button-small" href="<?php echo esc_url($row['manage_url']); ?>">Manage Customer</a></td>
                </tr><?php endforeach; ?></tbody></table></div>
                <?php endif; ?>
            <?php endif; ?>
        </section><?php
    }

    private static function render_jobs(){
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only jobs filter.
        $filter=isset($_GET['job_status'])?sanitize_key(wp_unslash($_GET['job_status'])):'';
        if(!in_array($filter,array('','queued','running','completed','cancelled','failed'),true))$filter='';
        $manual = Multixor_Background::recent_jobs( 50, $filter );
        $full   = Multixor_Full_Site_Background::recent_jobs( 50, $filter );
        $jobs   = array();

        foreach ( $manual as $j ) {
            $total = max( 0, (int) ( $j['total_items'] ?? 0 ) );
            $done  = min( $total, max( 0, (int) ( $j['done_items'] ?? 0 ) ) );
            $jobs[] = array(
                'kind' => 'sync', 'id' => (string)($j['id']??''), 'status' => (string)($j['status']??'queued'),
                'source' => (int)($j['source_blog']??0), 'destinations' => array_map('intval',(array)($j['destinations']??array())),
                'label' => (string)($j['type']??'content'), 'created' => (string)($j['created']??''), 'updated' => (string)($j['updated']??''),
                'done' => $done, 'total' => $total, 'percent' => $total ? (int)round(($done/$total)*100) : 0,
                'success' => (int)($j['successful']??0), 'failed' => (int)($j['failed']??0), 'failed_items'=>(array)($j['failed_items']??array()), 'verification'=>(array)($j['verification']??array()),
                'url' => add_query_arg(array('page'=>'multixor-multisite-sync','multixor_job'=>(string)($j['id']??'')),network_admin_url('admin.php')),
            );
        }

        foreach ( $full as $j ) {
            $total = max( 0, (int)($j['db_total']??0) );
            $done  = min( $total, max(0,(int)($j['db_done']??0)) );
            $setup_weight=10; $menus_weight=!empty($j['components']['menus'])?5:0; $verify_weight=5; $work_weight=max(1,100-$setup_weight-$menus_weight-$verify_weight);
            $pct=!empty($j['setup_done'])?$setup_weight:2;
            $pct+=(int)round(($total ? $done/$total : 1)*$work_weight);
            if(!empty($j['menus_done']))$pct+=$menus_weight;
            $vt=max(0,(int)($j['verification_total']??0)); $vd=min($vt,max(0,(int)($j['verification_cursor']??0)));
            if($vt>0)$pct+=(int)round(($vd/$vt)*$verify_weight); elseif($done>=$total)$pct+=$verify_weight;
            if('completed'===($j['status']??''))$pct=100;
            $jobs[] = array(
                'kind'=>'full','id'=>(string)($j['id']??''),'status'=>(string)($j['status']??'queued'),
                'source'=>(int)($j['source_blog']??0),'destinations'=>array_filter(array((int)($j['destination_blog']??0))),
                'label'=>(string)($j['stage']??'Full Site Copy'),'created'=>(string)($j['created']??''),'updated'=>(string)($j['updated']??''),
                'done'=>$done,'total'=>$total,'percent'=>max(0,min(100,$pct)),
                'success'=>(int)($j['success']??0),'failed'=>(int)($j['failed']??0),'failed_items'=>array(),'verification'=>(array)($j['verification']??array()),
                'url'=>add_query_arg(array('page'=>'multixor-full-site','multixor_full_job'=>(string)($j['id']??'')),network_admin_url('admin.php')),
            );
        }

        usort($jobs,function($a,$b){ return strcmp((string)$b['created'],(string)$a['created']); });
        ?>
        <section class="multixor-card">
            <div class="multixor-card-head multixor-card-head-between">
                <div class="multixor-card-head"><span class="multixor-step">J</span><div><h2>Background Jobs</h2><p>Monitor, resume or stop manual syncs and full-site copies from one place.</p></div></div>
                <div class="multixor-job-tools">
                    <form method="get" action="<?php echo esc_url(network_admin_url('admin.php')); ?>">
                        <input type="hidden" name="page" value="multixor-jobs">
                        <select name="job_status" onchange="this.form.submit()">
                            <option value="" <?php selected($filter,''); ?>>All statuses</option>
                            <?php foreach(array('queued'=>'Queued','running'=>'Running','completed'=>'Completed','cancelled'=>'Cancelled','failed'=>'Failed') as $v=>$label): ?>
                                <option value="<?php echo esc_attr($v); ?>" <?php selected($filter,$v); ?>><?php echo esc_html($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                    <span class="multixor-job-summary"><?php echo esc_html(count($jobs)); ?> jobs shown</span>
                    <form method="post" action="<?php echo esc_url(network_admin_url('edit.php?action=multixor_purge_jobs')); ?>" onsubmit="return confirm('Delete completed, cancelled and failed job history older than 30 days?');">
                        <?php wp_nonce_field('multixor_purge_jobs','multixor_purge_jobs_nonce'); ?>
                        <button class="button">Clean Old Jobs</button>
                    </form>
                </div>
            </div>
            <?php if(!$jobs): ?>
                <div class="multixor-empty">No background jobs yet.</div>
            <?php else: ?>
                <div class="multixor-jobs-grid">
                <?php foreach($jobs as $job):
                    $active=!in_array($job['status'],array('completed','cancelled','failed'),true);
                    $dest=$job['destinations'] ? implode(', ',array_map(fn($id)=>'#'.$id,$job['destinations'])) : 'Pending';
                ?>
                    <article class="multixor-job-card <?php echo $active?'is-active':''; ?>" data-job-kind="<?php echo esc_attr($job['kind']); ?>" data-job-id="<?php echo esc_attr($job['id']); ?>">
                        <div class="multixor-job-top">
                            <div>
                                <span class="multixor-job-kind"><?php echo 'full'===$job['kind']?'FULL SITE COPY':'MANUAL SYNC'; ?></span>
                                <h3><?php echo esc_html($job['label']); ?></h3>
                                <p>Source #<?php echo esc_html($job['source']); ?> → <?php echo esc_html($dest); ?></p>
                            </div>
                            <span class="multixor-job-status multixor-status-<?php echo esc_attr(sanitize_html_class($job['status'])); ?>"><?php echo esc_html(ucfirst($job['status'])); ?></span>
                        </div>
                        <div class="multixor-job-progress"><span style="width:<?php echo esc_attr($job['percent']); ?>%"></span></div>
                        <div class="multixor-job-numbers">
                            <strong><?php echo esc_html($job['percent']); ?>%</strong>
                            <span><?php echo esc_html($job['done'].' / '.$job['total']); ?> database/items</span>
                            <span><?php echo esc_html($job['success']); ?> success · <?php echo esc_html($job['failed']); ?> failed</span>
                        </div>
                        <div class="multixor-job-meta"><span>Started <?php echo esc_html($job['created']); ?> UTC</span><span>Last activity <?php echo esc_html($job['updated']); ?> UTC</span><code><?php echo esc_html(substr($job['id'],0,8)); ?></code></div>
                        <?php if(!empty($job['verification'])): $vr=$job['verification']; ?>
                        <div class="multixor-verification <?php echo 'verified'===($vr['status']??'')?'is-verified':'has-issues'; ?>">
                            <strong><?php echo 'verified'===($vr['status']??'')?'Verified ✓':'Verification issues'; ?></strong>
                            <span><?php echo esc_html((int)($vr['checked']??0)); ?> checks · <?php echo esc_html((int)($vr['verified']??0)); ?> verified · <?php echo esc_html((int)($vr['issue_count']??0)); ?> issue(s)</span>
                        </div>
                        <?php if(!empty($vr['issues'])): ?><details class="multixor-failed-details"><summary>View verification details</summary><ul><?php foreach(array_slice((array)$vr['issues'],0,30) as $issue): ?><li><code>#<?php echo esc_html((int)($issue['source_id']??0)); ?></code> site #<?php echo esc_html((int)($issue['destination_blog']??0)); ?> — <?php echo esc_html(implode('; ',(array)($issue['issues']??array()))); ?></li><?php endforeach; ?></ul></details><?php endif; ?>
                        <?php endif; ?>
                        <?php if(!empty($job['failed_items'])): ?>
                        <details class="multixor-failed-details"><summary><?php echo esc_html(count($job['failed_items'])); ?> failed source item(s)</summary>
                            <ul><?php foreach($job['failed_items'] as $fid=>$fmsg): ?><li><code>#<?php echo esc_html((int)$fid); ?></code> <?php echo esc_html($fmsg); ?></li><?php endforeach; ?></ul>
                        </details>
                        <?php endif; ?>
                        <div class="multixor-job-actions">
                            <a class="button button-secondary" href="<?php echo esc_url($job['url']); ?>">Open Progress</a>
                            <?php if('completed'!==$job['status']): ?>
                                <button type="button" class="button button-primary multixor-job-resume" data-kind="<?php echo esc_attr($job['kind']); ?>" data-job-id="<?php echo esc_attr($job['id']); ?>">Refresh / Resume</button>
                            <?php endif; ?>
                            <?php if('sync'===$job['kind'] && !empty($job['failed_items'])): ?>
                                <button type="button" class="button multixor-retry-failed" data-job-id="<?php echo esc_attr($job['id']); ?>">Retry Failed Only</button>
                            <?php endif; ?>
                            <?php if(!empty($job['verification']['issue_count'])): ?>
                                <button type="button" class="button multixor-repair-verification" data-kind="<?php echo esc_attr($job['kind']); ?>" data-job-id="<?php echo esc_attr($job['id']); ?>">Repair Verification Issues</button>
                            <?php endif; ?>
                            <?php if($active): ?>
                                <button type="button" class="button multixor-job-stop" data-kind="<?php echo esc_attr($job['kind']); ?>" data-job-id="<?php echo esc_attr($job['id']); ?>">Stop</button>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
        <?php
    }

    private static function render_logs(){ $logs=Multixor_Logger::all(); ?>
        <section class="multixor-card"><div class="multixor-card-head multixor-card-head-between"><div class="multixor-card-head"><span class="multixor-step">L</span><div><h2>Operation Logs</h2><p>Recent manual copies, automatic sync operations and full-site copies.</p></div></div><form method="post" action="<?php echo esc_url(network_admin_url('edit.php?action=multixor_clear_logs')); ?>" onsubmit="return confirm('Clear all Multixor – Multisite Sync & Manager logs?');"><?php wp_nonce_field('multixor_clear_logs','multixor_clear_logs_nonce'); ?><button class="button">Clear Logs</button></form></div>
        <?php if(!$logs): ?><div class="multixor-empty">No operations logged yet.</div><?php else: ?><div class="multixor-log-table-wrap"><table class="widefat striped multixor-log-table"><thead><tr><th>Time (UTC)</th><th>Type</th><th>Batch</th><th>Source</th><th>Results</th></tr></thead><tbody><?php foreach($logs as $log): ?><tr><td><?php echo esc_html($log['time']??''); ?></td><td><span class="multixor-log-type"><?php echo esc_html($log['type']??'sync'); ?></span></td><td><code><?php echo esc_html(substr($log['batch_id']??'',0,8)); ?></code></td><td>Site #<?php echo esc_html((int)($log['source_blog']??0)); ?><?php if(!empty($log['source_post']))echo ' · Item #'.esc_html((int)$log['source_post']); ?></td><td><?php $ok=0;$fail=0; foreach((array)($log['results']??array()) as $r){ if(isset($r['ok'])){!empty($r['ok'])?$ok++:$fail++;} elseif(is_array($r)){foreach($r as $rr){if(!empty($rr['ok']))$ok++;else$fail++;}} } echo esc_html($ok.' success · '.$fail.' failed'); ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section><?php }

    public static function ajax_get_post_types(){ check_ajax_referer('multixor_admin_ajax','nonce'); if(!current_user_can('manage_network'))wp_send_json_error('Forbidden',403); $blog=absint( wp_unslash( $_REQUEST['blog_id'] ?? 0 ) ); if(!$blog||!get_site($blog))wp_send_json_success(array()); switch_to_blog($blog); $items=array(); foreach(get_post_types(array('public'=>true),'objects') as $o){ if('attachment'===$o->name)continue; $items[]=array('name'=>'post:'.$o->name,'label'=>$o->labels->name); } foreach(get_taxonomies(array('public'=>true),'objects') as $t){ if(in_array($t->name,array('post_format','nav_menu','link_category'),true))continue; $items[]=array('name'=>'term:'.$t->name,'label'=>$t->labels->name.' (taxonomy)'); } restore_current_blog(); usort($items,fn($a,$b)=>strcasecmp($a['label'],$b['label'])); wp_send_json_success($items); }
    public static function ajax_get_taxonomies(){ check_ajax_referer('multixor_admin_ajax','nonce'); if(!current_user_can('manage_network'))wp_send_json_error('Forbidden',403); $blog=absint( wp_unslash( $_REQUEST['blog_id'] ?? 0 ) ); $pt=sanitize_key( wp_unslash( $_REQUEST['post_type'] ?? 'product' ) ); if(!$blog||!get_site($blog))wp_send_json_success(array()); switch_to_blog($blog); $items=array(); foreach(get_object_taxonomies($pt,'objects') as $t){ if(!$t->public||in_array($t->name,array('product_type','product_visibility'),true))continue; $items[]=array('name'=>$t->name,'label'=>$t->labels->singular_name?:$t->label); } restore_current_blog(); wp_send_json_success($items); }
    public static function ajax_get_terms(){ check_ajax_referer('multixor_admin_ajax','nonce'); if(!current_user_can('manage_network'))wp_send_json_error('Forbidden',403); $blog=absint( wp_unslash( $_REQUEST['blog_id'] ?? 0 ) ); $tax=sanitize_key( wp_unslash( $_REQUEST['taxonomy'] ?? '' ) ); if(!$blog||!$tax||!get_site($blog))wp_send_json_success(array()); switch_to_blog($blog); $terms=taxonomy_exists($tax)?get_terms(array('taxonomy'=>$tax,'hide_empty'=>false,'number'=>250,'orderby'=>'name')):array(); restore_current_blog(); $out=array(); if(!is_wp_error($terms))foreach($terms as $t)$out[]=array('id'=>$t->term_id,'text'=>$t->name,'count'=>$t->count); wp_send_json_success($out); }
    public static function ajax_search_content(){ check_ajax_referer('multixor_admin_ajax','nonce'); if(!current_user_can('manage_network'))wp_send_json_error('Forbidden',403); $blog=absint( wp_unslash( $_REQUEST['blog_id'] ?? 0 ) ); $type=sanitize_text_field(wp_unslash($_REQUEST['post_type']??'')); $q=sanitize_text_field(wp_unslash($_REQUEST['q']??'')); if(!$blog||!$type||!get_site($blog))wp_send_json_success(array()); switch_to_blog($blog); $items=array(); if(0===strpos($type,'term:')){ $tax=sanitize_key(substr($type,5)); $terms=taxonomy_exists($tax)?get_terms(array('taxonomy'=>$tax,'hide_empty'=>false,'number'=>250,'search'=>$q)):array(); if(!is_wp_error($terms))foreach($terms as $t)$items[]=array('id'=>$t->term_id,'text'=>'#'.$t->term_id.' — '.$t->name,'status'=>'','meta'=>$t->count.' items'); } else { $pt=0===strpos($type,'post:')?sanitize_key(substr($type,5)):sanitize_key($type); $args=array('post_type'=>$pt,'post_status'=>array('publish','draft','private','pending','future'),'posts_per_page'=>250,'orderby'=>'modified','order'=>'DESC'); if($q){ if(ctype_digit($q))$args['p']=absint($q); else $args['s']=$q; } $filters = filter_input( INPUT_POST, 'filters', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY );
if ( null === $filters || false === $filters ) {
    $filters = filter_input( INPUT_GET, 'filters', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY );
}
$filters = is_array( $filters ) ? map_deep( $filters, 'sanitize_text_field' ) : array(); $tax_query=array('relation'=>'AND'); foreach($filters as $tax=>$ids){ $tax=sanitize_key($tax); $ids=array_filter(array_map('absint',(array)$ids)); if($ids&&taxonomy_exists($tax))$tax_query[]=array('taxonomy'=>$tax,'field'=>'term_id','terms'=>$ids,'operator'=>'IN'); } /* phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- only added when the administrator requests taxonomy filtering. */ if(count($tax_query)>1)$args['tax_query']=$tax_query; foreach(get_posts($args) as $p){ $meta=''; if('product'===$pt&&function_exists('wc_get_product')){ $prod=wc_get_product($p->ID); if($prod){ $bits=array_filter(array($prod->get_sku()?'SKU '.$prod->get_sku():'',$prod->get_type(),$prod->is_type('variable')?count($prod->get_children()).' variations':'')); $meta=implode(' · ',$bits); } } $items[]=array('id'=>$p->ID,'text'=>'#'.$p->ID.' — '.($p->post_title?:'(no title)'),'status'=>$p->post_status,'meta'=>$meta); } } restore_current_blog(); wp_send_json_success($items); }

    
    public static function ajax_job_status(){
        if(!current_user_can('manage_network'))wp_send_json_error(array('message'=>'Forbidden'),403);
        check_ajax_referer('multixor_admin_ajax','nonce');
        $job_id=sanitize_text_field(wp_unslash($_GET['job_id']??''));
        $job=Multixor_Background::get_job($job_id);
        if(!$job)wp_send_json_error(array('message'=>'Job not found'),404);

        $total=max(0,(int)($job['total_items']??0));
        $done=min($total,max(0,(int)($job['done_items']??0)));
        $remaining=max(0,$total-$done);
        $pct=$total>0?(int)round(($done/$total)*100):0;

        wp_send_json_success(array(
            'id'=>(string)($job['id']??''),
            'status'=>(string)($job['status']??'queued'),
            'total_items'=>$total,
            'done_items'=>$done,
            'remaining_items'=>$remaining,
            'percent'=>$pct,
            'total_batches'=>(int)($job['total_batches']??0),
            'done_batches'=>(int)($job['done_batches']??0),
            'successful'=>(int)($job['successful']??0),
            'failed'=>(int)($job['failed']??0),
            'updated'=>(string)($job['updated']??''),
        ));
    }

    public static function ajax_full_preflight(){
        check_ajax_referer('multixor_admin_ajax','nonce');
        if(!current_user_can('manage_network')) wp_send_json_error(array('message'=>'Forbidden'),403);
        $source=absint( wp_unslash( $_POST['source_blog'] ?? 0 ) );
        $mode=sanitize_key( wp_unslash( $_POST['destination_mode'] ?? 'new' ) );
        $dest='existing'===$mode?absint( wp_unslash( $_POST['destination_blog'] ?? 0 ) ):0;
        /* phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- keys are whitelisted below. */ $raw=(array) wp_unslash( $_POST['components'] ?? array() );
        $components=array();
        foreach(array('content','products','taxonomies','elementor_templates','menus','theme','site_options','users','show_logs') as $key)$components[$key]=!empty($raw[$key])?1:0;
        $components['media_mode']=in_array(($raw['media_mode']??'duplicate'),array('duplicate','shared','original'),true)?sanitize_key($raw['media_mode']):'duplicate';
        wp_send_json_success(Multixor_Preflight::run($source,$mode,$dest,$components));
    }

    public static function ajax_repair_verification(){
        check_ajax_referer('multixor_admin_ajax','nonce');
        if(!current_user_can('manage_network'))wp_send_json_error(array('message'=>'Forbidden'),403);
        $kind=sanitize_key( wp_unslash( $_POST['kind'] ?? 'sync' ) );
        $job_id=sanitize_text_field(wp_unslash($_POST['job_id']??''));
        $job='full'===$kind?Multixor_Full_Site_Background::get_job($job_id):Multixor_Background::get_job($job_id);
        if(!$job)wp_send_json_error(array('message'=>'Job not found.'),404);
        $ids=array();
        foreach((array)($job['verification']['issues']??array()) as $issue){
            $sid=absint($issue['source_id']??0); if($sid)$ids[]=$sid;
        }
        $ids=array_values(array_unique($ids));
        if(!$ids)wp_send_json_error(array('message'=>'No verification issue items are available to repair.'),400);
        $dests='full'===$kind?array(absint($job['destination_blog']??0)):array_map('absint',(array)($job['destinations']??array()));
        $opts='full'===$kind?Multixor_Full_Site_Background::copy_options($job):(array)($job['options']??array());
        $new=Multixor_Background::enqueue((int)$job['source_blog'],'post:any',$ids,array_values(array_filter($dests)),$opts,Multixor_Background::CHUNK_SIZE);
        if(is_wp_error($new))wp_send_json_error(array('message'=>$new->get_error_message()),400);
        wp_send_json_success(array('message'=>'Verification issue items queued for repair.','job_id'=>$new));
    }

    public static function handle_purge_jobs(){
        if(!current_user_can('manage_network'))wp_die(esc_html__('Forbidden','multixor-multisite-sync'));
        check_admin_referer('multixor_purge_jobs','multixor_purge_jobs_nonce');
        $count=Multixor_Storage::purge_finished(30);
        self::redirect('jobs',sprintf('%d old job(s) cleaned.',$count));
    }

    public static function handle_copy(){
        if(!current_user_can('manage_network'))wp_die('Forbidden');
        check_admin_referer('multixor_copy_action','multixor_nonce');

        $source=absint( wp_unslash( $_POST['source_blog'] ?? 0 ) );
        $type=sanitize_text_field(wp_unslash($_POST['source_post_type']??''));
        $items=array_values(array_unique(array_filter(array_map('absint',(array) wp_unslash( $_POST['source_items'] ?? array() )))));
        $dests=array_values(array_diff(array_unique(array_filter(array_map('absint',(array) wp_unslash( $_POST['destination_blogs'] ?? array() )))),array($source)));
        $existing=sanitize_key( wp_unslash( $_POST['existing'] ?? 'update' ) ); if(!in_array($existing,array('update','skip','create'),true))$existing='update';
        $status=sanitize_key( wp_unslash( $_POST['status'] ?? 'same' ) ); if(!in_array($status,array('same','publish','draft','private','pending'),true))$status='same';
        $slug_mode=sanitize_key( wp_unslash( $_POST['slug_mode'] ?? 'source' ) ); if(!in_array($slug_mode,array('source','title','existing'),true))$slug_mode='source';
        $media_mode=sanitize_key( wp_unslash( $_POST['media_mode'] ?? 'duplicate' ) ); if(!in_array($media_mode,array('duplicate','shared','original'),true))$media_mode='duplicate';
        $elementor=sanitize_key( wp_unslash( $_POST['elementor'] ?? 'auto' ) ); if(!in_array($elementor,array('auto','force','standard'),true))$elementor='auto';
        $o=array(
            'existing'=>$existing,
            'status'=>$status,
            'slug_mode'=>$slug_mode,
            'media_mode'=>$media_mode,
            'elementor'=>$elementor,
            'featured'=>!empty($_POST['featured']),
            'taxonomies'=>!empty($_POST['taxonomies']),
            'meta'=>!empty($_POST['meta']),
            'keep_date'=>!empty($_POST['keep_date']),
            'elementor_regenerate'=>!empty($_POST['elementor_regenerate']),
            'elementor_dynamic'=>!empty($_POST['elementor_dynamic'])
        );

        if(!$source||!$type||!$items||!$dests)wp_die('Choose a source, one or more items and at least one destination.');

        $batch_size=max(1,min(Multixor_Background::CHUNK_SIZE,absint( wp_unslash( $_POST['batch_size'] ?? Multixor_Background::CHUNK_SIZE ) )));
        $job_id=Multixor_Background::enqueue($source,$type,$items,$dests,$o,$batch_size);
        if(is_wp_error($job_id)){
            self::redirect('sync','Could not queue copy: '.$job_id->get_error_message());
        }

        $batches=(int)ceil(count($items)/$batch_size);
        $url=add_query_arg(array(
            'multixor_message'=>rawurlencode(sprintf('Sync started in background: %d item(s), %d batch(es) of up to %d.',count($items),$batches,$batch_size)),
            'multixor_job'=>$job_id
        ),self::tab_url('sync'));
        wp_safe_redirect($url);
        exit;
    }
    public static function handle_full_clone(){
        if(!current_user_can('manage_network'))wp_die('Forbidden');
        check_admin_referer('multixor_full_clone_action','multixor_clone_nonce');

        $source=absint( wp_unslash( $_POST['source_blog'] ?? 0 ) );
        $mode=sanitize_key( wp_unslash( $_POST['destination_mode'] ?? 'new' ) );
        /* phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- keys are whitelisted below. */ $raw_components=(array) wp_unslash( $_POST['components'] ?? array() );
        $components=array();
        foreach(array('content','products','taxonomies','elementor_templates','menus','theme','site_options','users','show_logs') as $key) $components[$key]=!empty($raw_components[$key])?1:0;
        $components['media_mode']=in_array(($raw_components['media_mode']??'duplicate'),array('duplicate','shared','original'),true)?sanitize_key($raw_components['media_mode']):'duplicate';

        $site_data=array(
            'title'=>sanitize_text_field( wp_unslash( $_POST['site_title'] ?? '' ) ),
            'slug'=>sanitize_title( wp_unslash( $_POST['site_slug'] ?? '' ) ),
            'admin_email'=>sanitize_email( wp_unslash( $_POST['admin_email'] ?? '' ) )
        );

        $destination_blog='existing'===$mode?absint( wp_unslash( $_POST['destination_blog'] ?? 0 ) ):0;
        $mode=in_array($mode,array('new','existing'),true)?$mode:'new';

        $preflight=Multixor_Preflight::run($source,$mode,$destination_blog,$components);
        if(empty($preflight['ready'])) self::redirect('full-site','Pre-flight failed: '.implode(' ',(array)$preflight['fatal']));

        $job_id=Multixor_Full_Site_Background::enqueue($source,$mode,$site_data,$destination_blog,$components);

        if(is_wp_error($job_id)){
            self::redirect('full-site','Full site copy could not start: '.$job_id->get_error_message());
        }

        $url=add_query_arg(array(
            'multixor_message'=>rawurlencode('Full site copy started in background. You can leave this page while it continues.'),
            'multixor_full_job'=>$job_id
        ),self::tab_url('full-site'));

        wp_safe_redirect($url);
        exit;
    }
    public static function handle_save_settings(){
        if(!current_user_can('manage_network'))wp_die('Forbidden');
        check_admin_referer('multixor_settings_action','multixor_settings_nonce');

        /* phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every setting is sanitized by type below. */ $in=(array) wp_unslash( $_POST['sync'] ?? array() );
        $defaults=Multixor_Sync::defaults();
        $s=array();

        foreach($defaults as $k=>$v){
            if(is_array($v)){
                if($k==='post_types'){
                    $s[$k]=array_values(array_filter(array_map('sanitize_key',(array)($in[$k]??array()))));
                } elseif($k==='selected_meta_keys'){
                    $s[$k]=array_values(array_unique(array_filter(array_map(function($value){ return sanitize_text_field($value); },(array)($in[$k]??array())))));
                } else {
                    $s[$k]=array_values(array_filter(array_map('absint',(array)($in[$k]??array()))));
                }
            } elseif(is_int($v)){
                $s[$k]=!empty($in[$k])?1:0;
            } elseif('custom_meta_patterns'===$k){
                $s[$k]=sanitize_textarea_field($in[$k]??'');
            } else {
                $s[$k]=sanitize_key($in[$k]??$v);
            }
        }

        $s['source_blog']=absint($in['source_blog']??0);
        $s['destinations']=array_values(array_diff(array_unique(array_filter(array_map('absint',(array)($in['destinations']??array())))),array($s['source_blog'])));

        Multixor_Sync::save($s);
        self::redirect('settings','Settings saved.');
    }
    public static function handle_clear_logs(){ if(!current_user_can('manage_network'))wp_die('Forbidden'); check_admin_referer('multixor_clear_logs','multixor_clear_logs_nonce'); Multixor_Logger::clear(); self::redirect('logs','Logs cleared.'); }
    private static function redirect($tab,$message){ wp_safe_redirect(add_query_arg('multixor_message',rawurlencode($message),self::tab_url($tab))); exit; }
}
