<?php
/**
 * Optional starter content for EventQora.
 *
 * @package EventQora
 */
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Adds opt-in, identifiable demo content without overwriting customer records.
 */
final class EVQRA_Demo_Content {
    const META_KEY = '_evqra_demo_content_key';
    const IMPORTED_OPTION = 'evqra_demo_content_imported';
    const DISMISSED_OPTION = 'evqra_demo_content_dismissed';

    public function __construct() {
        add_action('admin_notices', [$this, 'render_notice']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('admin_notices', [$this, 'render_result_notice']);
        add_action('admin_menu', [$this, 'register_admin_page']);
        add_action('admin_post_evqra_import_demo_content', [$this, 'handle_import']);
        add_action('admin_post_evqra_remove_demo_content', [$this, 'handle_remove']);
        add_action('admin_post_evqra_dismiss_demo_content', [$this, 'handle_dismiss']);
    }

    /**
     * Keep demo content management available after transient admin notices disappear.
     */
    public function register_admin_page() {
        add_submenu_page(
            'edit.php?post_type=evqra_event',
            __('Setup & Demo', 'eventqora'),
            __('Setup & Demo', 'eventqora'),
            'manage_options',
            'evqra-demo-content',
            [$this, 'render_management_page']
        );
    }

    public function render_management_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to manage demo content.', 'eventqora'), '', ['response' => 403]);
        }

        $counts = [
            'events' => $this->count_owned_posts('evqra_event'),
            'venues' => $this->count_owned_posts('evqra_venue'),
            'organizers' => $this->count_owned_posts('evqra_organizer'),
            'categories' => $this->count_owned_terms(),
            'legacy_bookings' => $this->count_owned_posts('evqra_booking'),
        ];
        $has_content = array_sum($counts) > 0;
        $imported = (bool) get_option(self::IMPORTED_OPTION);
        echo '<div class="wrap evqra-demo-page">';
        echo '<div class="evqra-demo-hero"><div class="evqra-demo-hero-copy"><span class="evqra-demo-kicker">' . esc_html__('EVENTQORA · SETUP TOOLS', 'eventqora') . '</span>';
        echo '<h1>' . esc_html__('Setup & Demo Studio', 'eventqora') . '</h1>';
        echo '<p>' . esc_html__('Explore EventQora with ready-made examples. Import sample content when you need it, and remove it when you are done.', 'eventqora') . '</p></div>';
        echo '<div class="evqra-demo-hero-mark" aria-hidden="true">&#10022;</div></div>';
        echo '<div class="evqra-demo-stat-grid">';
        $stat_items = [
            'events' => ['&#128197;', __('Events', 'eventqora')],
            'categories' => ['&#127991;', __('Categories', 'eventqora')],
            'venues' => ['&#128205;', __('Venues', 'eventqora')],
            'organizers' => ['&#128100;', __('Organizers', 'eventqora')],
        ];
        foreach ($stat_items as $key => $item) {
            echo '<div class="evqra-demo-stat-card"><span class="evqra-demo-stat-icon" aria-hidden="true">' . $item[0] . '</span><div><span class="evqra-demo-stat-label">' . esc_html($item[1]) . '</span><strong>' . esc_html(number_format_i18n($counts[$key])) . '</strong><small>' . esc_html($counts[$key] ? __('Sample items found', 'eventqora') : __('No sample items', 'eventqora')) . '</small></div></div>';
        }
        echo '</div><div class="evqra-demo-content-grid"><section class="evqra-demo-panel evqra-demo-panel-main">';
        echo '<div class="evqra-demo-panel-heading"><div><h2>' . esc_html__('Starter content', 'eventqora') . '</h2><p>' . esc_html__('A small, safe set of examples to help you explore the plugin.', 'eventqora') . '</p></div><span class="evqra-demo-pill">' . esc_html__('Optional', 'eventqora') . '</span></div>';
        echo '<div class="evqra-demo-preview-list">';
        echo '<div><span class="evqra-demo-preview-icon">&#128197;</span><span><strong>' . esc_html__('5 sample events', 'eventqora') . '</strong><small>' . esc_html__('Upcoming events with ticket examples', 'eventqora') . '</small></span></div>';
        echo '<div><span class="evqra-demo-preview-icon">&#127991;</span><span><strong>' . esc_html__('3 event categories', 'eventqora') . '</strong><small>' . esc_html__('Keep sample events organized', 'eventqora') . '</small></span></div>';
        echo '<div><span class="evqra-demo-preview-icon">&#128205;</span><span><strong>' . esc_html__('2 venues', 'eventqora') . '</strong><small>' . esc_html__('Example locations and addresses', 'eventqora') . '</small></span></div>';
        echo '<div><span class="evqra-demo-preview-icon">&#128100;</span><span><strong>' . esc_html__('2 organizers', 'eventqora') . '</strong><small>' . esc_html__('Example organizer profiles', 'eventqora') . '</small></span></div>';
        echo '</div><div class="evqra-demo-safe-note"><strong>' . esc_html__('Safe by design', 'eventqora') . '</strong><p>' . esc_html__('No demo bookings, attendees, payment records, emails, or transactions are created. Your existing content is not overwritten.', 'eventqora') . '</p></div>';
        if (!$has_content) {
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="evqra-demo-primary-action">';
            echo '<input type="hidden" name="action" value="evqra_import_demo_content">';
            wp_nonce_field('evqra_import_demo_content');
            echo '<button type="submit" class="button button-primary button-hero"><span aria-hidden="true">&#10024;</span> ' . esc_html__('Import Demo Content', 'eventqora') . '</button>';
            echo '<p>' . esc_html__('You can remove these examples from this page at any time.', 'eventqora') . '</p></form>';
        } elseif ($has_content) {
            echo '<div class="evqra-demo-state"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><div><strong>' . esc_html__('Starter content is already set up', 'eventqora') . '</strong><p>' . esc_html__('To avoid duplicate examples, remove the current demo content before importing it again.', 'eventqora') . '</p></div></div>';
        }
        echo '</section><aside class="evqra-demo-panel evqra-demo-panel-side"><h2>' . esc_html__('Manage sample data', 'eventqora') . '</h2>';
        echo '<p>' . esc_html__('Keep your site tidy. You are always in control of the sample content.', 'eventqora') . '</p>';
        if ($has_content || $counts['legacy_bookings']) {
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" data-evqra-confirm-remove>';
            echo '<input type="hidden" name="action" value="evqra_remove_demo_content">';
            wp_nonce_field('evqra_remove_demo_content');
            echo '<button type="submit" class="button button-secondary evqra-demo-remove-button"><span class="dashicons dashicons-trash" aria-hidden="true"></span> ' . esc_html__('Remove Demo Content', 'eventqora') . '</button></form>';
        } else {
            echo '<div class="evqra-demo-empty-state"><span class="dashicons dashicons-shield-alt" aria-hidden="true"></span><p>' . esc_html__('Nothing to clean up yet. Import the starter content to try it out.', 'eventqora') . '</p></div>';
        }
        echo '<p class="evqra-demo-footnote">' . esc_html__('Removal only targets records marked as created by the EventQora importer. Your own content is left untouched.', 'eventqora') . '</p>';
        if ($counts['legacy_bookings']) {
            echo '<p class="notice notice-warning inline">' . esc_html(sprintf(__('Includes %d legacy demo bookings from an earlier importer version.', 'eventqora'), $counts['legacy_bookings'])) . '</p>';
        }
        echo '</aside></div></div>';
    }

    private function count_owned_posts($post_type) {
        $ids = get_posts([
            'post_type' => $post_type,
            'post_status' => ['publish', 'draft', 'pending', 'private', 'trash'],
            'posts_per_page' => -1,
            'fields' => 'ids',
            'meta_key' => self::META_KEY,
        ]);
        return count($ids);
    }

    private function count_owned_terms() {
        $terms = get_terms([
            'taxonomy' => 'evqra_event_category',
            'hide_empty' => false,
            'meta_key' => self::META_KEY,
        ]);
        return is_wp_error($terms) ? 0 : count($terms);
    }

    public function enqueue_assets() {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        $demo_page = isset($_GET['page']) && 'evqra-demo-content' === sanitize_key(wp_unslash($_GET['page']));
        if (!current_user_can('manage_options') || (!$demo_page && (!$screen || !in_array($screen->base, ['dashboard', 'edit', 'post'], true)))) {
            return;
        }
        wp_register_style('evqra-demo-content', false, [], EVQRA_PLUGIN_VERSION);
        wp_enqueue_style('evqra-demo-content');
        wp_add_inline_style('evqra-demo-content', '
            .evqra-demo-page{max-width:1240px;margin:24px 20px 0 0;color:#1d2433}
            .evqra-demo-hero{display:flex;justify-content:space-between;align-items:center;gap:24px;padding:32px 36px;border-radius:16px;background:linear-gradient(115deg,#29205f,#5542a8 58%,#7b65d6);color:#fff;box-shadow:0 8px 24px rgba(41,32,95,.13)}
            .evqra-demo-page .notice{box-sizing:border-box;max-width:100%;margin:12px 0;padding:12px 16px;background:#fff!important;border:1px solid #dfe3eb;border-left:4px solid #2271b1;box-shadow:0 2px 8px rgba(20,30,55,.06);color:#1d2433!important}
            .evqra-demo-page .notice.notice-success{border-left-color:#16834a}
            .evqra-demo-page .notice.notice-error{border-left-color:#d63638}
            .evqra-demo-page .notice p,.evqra-demo-page .notice strong,.evqra-demo-page .notice a{color:#1d2433!important;font-size:13px;line-height:1.55}
            .evqra-demo-page .notice p{margin:4px 0 8px}
            .evqra-demo-page .notice .button{color:#1d2433!important;background:#fff!important;border-color:#8c8f94!important;box-shadow:none}
            .evqra-demo-page .notice .button-primary{color:#fff!important;background:#5b43b5!important;border-color:#5b43b5!important}
            .evqra-demo-hero-copy{max-width:760px}.evqra-demo-kicker{font-size:11px;font-weight:700;letter-spacing:.14em;color:#d7d0ff}
            .evqra-demo-hero h1{margin:10px 0 8px;color:#fff;font-size:30px;line-height:1.2}.evqra-demo-hero p{margin:0;color:#efedff;font-size:14px;line-height:1.65}
            .evqra-demo-hero-mark{display:grid;place-items:center;flex:0 0 84px;width:84px;height:84px;border:1px solid rgba(255,255,255,.28);border-radius:24px;background:rgba(255,255,255,.12);font-size:44px;color:#fff}
            .evqra-demo-stat-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px;margin:20px 0}
            .evqra-demo-stat-card{display:flex;align-items:center;gap:14px;padding:20px;background:#fff;border:1px solid #e5e7ef;border-radius:12px;box-shadow:0 2px 8px rgba(24,32,56,.035)}
            .evqra-demo-stat-icon{display:grid;place-items:center;flex:0 0 46px;width:46px;height:46px;border-radius:13px;background:#f0edff;color:#5b43b5;font-size:22px}
            .evqra-demo-stat-label,.evqra-demo-stat-card small{display:block;color:#697386;font-size:12px}.evqra-demo-stat-card strong{display:block;margin:2px 0;font-size:25px;line-height:1.2;color:#20283a}.evqra-demo-stat-card small{font-size:11px}
            .evqra-demo-content-grid{display:grid;grid-template-columns:minmax(0,1.7fr) minmax(260px,1fr);gap:20px;align-items:start}
            .evqra-demo-panel{background:#fff;border:1px solid #e5e7ef;border-radius:14px;padding:24px;box-shadow:0 2px 8px rgba(24,32,56,.035)}
            .evqra-demo-panel h2{margin:0 0 7px;font-size:18px;color:#20283a}.evqra-demo-panel p{color:#697386;line-height:1.6}
            .evqra-demo-panel-heading{display:flex;justify-content:space-between;align-items:start;gap:16px}.evqra-demo-panel-heading p{margin:0 0 18px;font-size:13px}
            .evqra-demo-pill{padding:5px 10px;border-radius:20px;background:#f0edff;color:#5b43b5;font-size:11px;font-weight:700}
            .evqra-demo-preview-list{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
            .evqra-demo-preview-list>div{display:flex;align-items:center;gap:12px;padding:13px;border:1px solid #eceef4;border-radius:10px;background:#fcfcfe}
            .evqra-demo-preview-list strong,.evqra-demo-preview-list small{display:block}.evqra-demo-preview-list strong{font-size:13px;color:#20283a}.evqra-demo-preview-list small{margin-top:4px;font-size:11px;line-height:1.45;color:#697386}
            .evqra-demo-preview-icon{display:grid;place-items:center;flex:0 0 36px;width:36px;height:36px;border-radius:10px;background:#f0edff;color:#5b43b5;font-size:18px}
            .evqra-demo-safe-note{margin-top:18px;padding:14px 16px;border-left:3px solid #7560cf;border-radius:8px;background:#f8f7ff}.evqra-demo-safe-note strong{font-size:13px;color:#35276e}.evqra-demo-safe-note p{margin:4px 0 0;font-size:12px}
            .evqra-demo-primary-action{margin-top:20px;padding-top:18px;border-top:1px solid #eceef4}.evqra-demo-primary-action .button-hero{display:inline-flex;align-items:center;gap:7px;min-height:44px;padding:0 18px;border-radius:8px;background:#5b43b5;border-color:#5b43b5;box-shadow:none}.evqra-demo-primary-action .button-hero:hover{background:#493493;border-color:#493493}.evqra-demo-primary-action p{margin:10px 0 0;font-size:11px}
            .evqra-demo-panel-side>p{font-size:13px}.evqra-demo-remove-button{display:inline-flex;align-items:center;gap:6px;margin-top:8px!important;border-color:#d63638!important;color:#b32d2e!important;background:#fff!important}.evqra-demo-remove-button:hover{background:#fff5f5!important}
            .evqra-demo-empty-state{display:flex;align-items:start;gap:10px;margin:18px 0;padding:14px;border-radius:10px;background:#f7f8fb;color:#697386}.evqra-demo-empty-state .dashicons{color:#5b43b5}.evqra-demo-empty-state p{margin:0;font-size:12px}
            .evqra-demo-footnote{padding-top:14px;border-top:1px solid #eceef4;font-size:11px!important}
            .evqra-demo-state{display:flex;gap:12px;margin-top:20px;padding:15px;border-radius:10px;background:#f1faf5;color:#17663a}.evqra-demo-state .dashicons{font-size:22px}.evqra-demo-state strong{font-size:13px}.evqra-demo-state p{margin:4px 0 0;font-size:12px}
            .evqra-demo-dialog{width:min(620px,calc(100% - 32px));max-width:620px;padding:0;border:0;border-radius:18px;box-shadow:0 24px 80px rgba(15,23,42,.28);color:#172033}
            .evqra-demo-dialog::backdrop{background:rgba(15,23,42,.62);backdrop-filter:blur(3px)}
            .evqra-demo-modal-head{padding:28px 30px 22px;color:#fff;background:linear-gradient(135deg,#34236d,#6750c8 62%,#9477ed)}
            .evqra-demo-eyebrow{margin:0 0 8px;font-size:11px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;opacity:.85}
            .evqra-demo-modal-head h2{margin:0 0 8px;color:#fff;font-size:24px;line-height:1.25}.evqra-demo-modal-head p{margin:0;color:#f0edff;font-size:14px}
            .evqra-demo-modal-body{padding:24px 30px 28px}.evqra-demo-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin:0 0 18px}
            .evqra-demo-item{display:flex;align-items:center;gap:12px;padding:13px;border:1px solid #e5e7ef;border-radius:12px;background:#fbfbfe}
            .evqra-demo-item strong{display:block;font-size:14px;color:#20283a}.evqra-demo-item span{display:block;margin-top:2px;font-size:12px;color:#697386}
            .evqra-demo-icon{display:grid;place-items:center;flex:0 0 38px;width:38px;height:38px;border-radius:10px;background:#eee9ff;color:#5b43b5;font-size:18px}
            .evqra-demo-note{padding:12px 14px;border-radius:10px;background:#f5f7fb;color:#536074;font-size:13px;line-height:1.5}
            .evqra-demo-actions{display:flex;align-items:center;justify-content:flex-end;flex-wrap:wrap;gap:10px;margin-top:20px}.evqra-demo-actions .button-primary{background:#5b43b5;border-color:#5b43b5}
            .evqra-demo-close{float:right;border:0;background:transparent;color:#fff;font-size:24px;cursor:pointer;line-height:1}
            @media(max-width:1000px){.evqra-demo-stat-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.evqra-demo-content-grid{grid-template-columns:1fr}}
            @media(max-width:600px){.evqra-demo-page{margin-right:10px}.evqra-demo-hero{padding:24px}.evqra-demo-hero-mark{display:none}.evqra-demo-hero h1{font-size:24px}.evqra-demo-stat-grid{gap:10px}.evqra-demo-stat-card{padding:13px;gap:9px}.evqra-demo-stat-icon{flex-basis:36px;width:36px;height:36px}.evqra-demo-preview-list,.evqra-demo-grid{grid-template-columns:1fr}.evqra-demo-panel,.evqra-demo-modal-head,.evqra-demo-modal-body{padding:18px}.evqra-demo-actions{align-items:stretch;flex-direction:column}}
        ');
        wp_register_script('evqra-demo-content', false, [], EVQRA_PLUGIN_VERSION, true);
        wp_enqueue_script('evqra-demo-content');
        wp_add_inline_script('evqra-demo-content', '
            document.addEventListener("DOMContentLoaded",function(){
                var dialog=document.getElementById("evqra-demo-dialog");
                var open=document.getElementById("evqra-demo-open");
                if(dialog&&open&&typeof dialog.showModal==="function"){
                    open.addEventListener("click",function(){dialog.showModal();});
                    if(dialog.getAttribute("data-auto-open")==="1"){dialog.showModal();}
                    dialog.querySelectorAll("[data-evqra-close]").forEach(function(button){button.addEventListener("click",function(){dialog.close();});});
                    dialog.addEventListener("click",function(event){if(event.target===dialog){dialog.close();}});
                }
                document.querySelectorAll("form[data-evqra-confirm-remove]").forEach(function(form){
                    form.addEventListener("submit",function(event){
                        if(!window.confirm("Remove only the sample content created by EventQora demo setup? This cannot be undone.")){event.preventDefault();}
                    });
                });
            });
        ');
    }

    public function render_notice() {
        if (!current_user_can('manage_options') || get_option(self::DISMISSED_OPTION) || get_option(self::IMPORTED_OPTION)) {
            return;
        }
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || !in_array($screen->base, ['dashboard', 'edit', 'post'], true)) {
            return;
        }
        echo '<div class="notice notice-info"><p><strong>' . esc_html__('Welcome to EventQora!', 'eventqora') . '</strong> ';
        echo esc_html__('Want to explore the plugin with realistic sample content? Preview what will be added before importing.', 'eventqora') . ' ';
        echo '<button type="button" id="evqra-demo-open" class="button button-primary">' . esc_html__('Explore demo content', 'eventqora') . '</button> ';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline-block;">';
        echo '<input type="hidden" name="action" value="evqra_dismiss_demo_content">';
        wp_nonce_field('evqra_dismiss_demo_content');
        echo '<button type="submit" class="button">' . esc_html__('Not now', 'eventqora') . '</button></form></p></div>';
        $auto_open = (bool) get_option('evqra_demo_content_welcome_pending');
        echo '<dialog id="evqra-demo-dialog" class="evqra-demo-dialog" data-auto-open="' . esc_attr($auto_open ? '1' : '0') . '" aria-labelledby="evqra-demo-title" aria-describedby="evqra-demo-description">';
        echo '<div class="evqra-demo-modal-head"><button type="button" class="evqra-demo-close" data-evqra-close aria-label="' . esc_attr__('Close dialog', 'eventqora') . '">&times;</button>';
        echo '<p class="evqra-demo-eyebrow">' . esc_html__('A quick tour of EventQora', 'eventqora') . '</p>';
        echo '<h2 id="evqra-demo-title">' . esc_html__('Bring your events dashboard to life', 'eventqora') . '</h2>';
        echo '<p id="evqra-demo-description">' . esc_html__('Add a small set of editable examples to see how EventQora works.', 'eventqora') . '</p></div>';
        echo '<div class="evqra-demo-modal-body"><div class="evqra-demo-grid">';
        echo '<div class="evqra-demo-item"><span class="evqra-demo-icon" aria-hidden="true">&#128197;</span><div><strong>' . esc_html__('5 sample events', 'eventqora') . '</strong><span>' . esc_html__('Upcoming dates and ticket examples', 'eventqora') . '</span></div></div>';
        echo '<div class="evqra-demo-item"><span class="evqra-demo-icon" aria-hidden="true">&#127991;</span><div><strong>' . esc_html__('3 categories', 'eventqora') . '</strong><span>' . esc_html__('Organize your event listings', 'eventqora') . '</span></div></div>';
        echo '<div class="evqra-demo-item"><span class="evqra-demo-icon" aria-hidden="true">&#128205;</span><div><strong>' . esc_html__('2 venues', 'eventqora') . '</strong><span>' . esc_html__('Example places and addresses', 'eventqora') . '</span></div></div>';
        echo '<div class="evqra-demo-item"><span class="evqra-demo-icon" aria-hidden="true">&#128101;</span><div><strong>' . esc_html__('2 organizers', 'eventqora') . '</strong><span>' . esc_html__('Sample organizer profiles', 'eventqora') . '</span></div></div>';
        echo '</div><div class="evqra-demo-note">' . esc_html__('No demo bookings, attendees, payment records, emails, or transactions will be created. Existing content will not be overwritten. You can remove importer-created examples later.', 'eventqora') . '</div>';
        echo '<div class="evqra-demo-actions"><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="evqra_dismiss_demo_content">';
        wp_nonce_field('evqra_dismiss_demo_content');
        echo '<button type="submit" class="button">' . esc_html__('Maybe later', 'eventqora') . '</button></form>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="evqra_import_demo_content">';
        wp_nonce_field('evqra_import_demo_content');
        echo '<button type="submit" class="button button-primary">' . esc_html__('Import sample content', 'eventqora') . '</button></form></div></div></dialog>';
    }

    public function render_result_notice() {
        if (!current_user_can('manage_options')) {
            return;
        }
        $status = isset($_GET['evqra_demo_status']) ? sanitize_key(wp_unslash($_GET['evqra_demo_status'])) : '';
        $messages = [
            'imported' => ['success', __('Starter sample content was imported. No demo bookings, attendees, or payment records were created.', 'eventqora')],
            'removed' => ['success', __('EventQora demo content created by the importer was removed.', 'eventqora')],
            'dismissed' => ['info', __('Demo content prompt dismissed. You can continue using EventQora normally.', 'eventqora')],
            'already_imported' => ['info', __('Demo content has already been imported. Use the remove action before importing again.', 'eventqora')],
            'failed' => ['error', __('Demo import did not complete. Review the PHP error log and try again.', 'eventqora')],
        ];
        if (!$status || !isset($messages[$status])) {
            return;
        }
        echo '<div class="notice notice-' . esc_attr($messages[$status][0]) . ' is-dismissible"><p>' . esc_html($messages[$status][1]) . '</p>';
        if ($status === 'imported') {
            $counts = get_option('evqra_demo_content_last_result', []);
            if (is_array($counts)) {
                echo '<p><strong>' . esc_html__('Added by the importer:', 'eventqora') . '</strong> ';
                echo esc_html(sprintf(__('%1$d events, %2$d categories, %3$d venues, %4$d organizers.', 'eventqora'), absint($counts['events'] ?? 0), absint($counts['categories'] ?? 0), absint($counts['venues'] ?? 0), absint($counts['organizers'] ?? 0))) . '</p>';
            }
        }
        echo '</div>';
    }

    public function handle_import() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to import demo content.', 'eventqora'), '', ['response' => 403]);
        }
        check_admin_referer('evqra_import_demo_content');
        if (get_option(self::IMPORTED_OPTION) && (
            $this->count_owned_posts('evqra_event') +
            $this->count_owned_posts('evqra_venue') +
            $this->count_owned_posts('evqra_organizer') +
            $this->count_owned_terms() +
            $this->count_owned_posts('evqra_booking')
        ) > 0) {
            $this->redirect('already_imported');
        }
        delete_option(self::IMPORTED_OPTION);

        $result = $this->import_content();
        if (is_wp_error($result)) {
            update_option('evqra_demo_content_last_error', $result->get_error_message(), false);
            $this->redirect('failed');
        }
        update_option(self::IMPORTED_OPTION, 1, false);
        update_option('evqra_demo_content_last_result', $result, false);
        update_option(self::DISMISSED_OPTION, 1, false);
        delete_option('evqra_demo_content_welcome_pending');
        do_action('evqra_demo_content_imported', $result);
        $this->redirect('imported');
    }

    private function import_content() {
        $category_data = [
            ['name' => __('Community (Demo)', 'eventqora'), 'slug' => 'evqra-demo-community'],
            ['name' => __('Workshops (Demo)', 'eventqora'), 'slug' => 'evqra-demo-workshops'],
            ['name' => __('Music & Culture (Demo)', 'eventqora'), 'slug' => 'evqra-demo-culture'],
        ];
        $categories = [];
        foreach ($category_data as $item) {
            $existing = term_exists($item['slug'], 'evqra_event_category');
            if ($existing) {
                $term_id = is_array($existing) ? absint($existing['term_id']) : absint($existing);
            } else {
                $created = wp_insert_term($item['name'], 'evqra_event_category', ['slug' => $item['slug']]);
                if (is_wp_error($created)) {
                    return $created;
                }
                $term_id = absint($created['term_id']);
                update_term_meta($term_id, self::META_KEY, 'category-' . $item['slug']);
            }
            $categories[] = $term_id;
        }

        $venues = [];
        foreach ([
            ['title' => __('Riverside Community Hall (Demo)', 'eventqora'), 'address' => __('12 River Road', 'eventqora')],
            ['title' => __('Creative Studio (Demo)', 'eventqora'), 'address' => __('24 Market Street', 'eventqora')],
        ] as $i => $item) {
            $id = $this->insert_demo_post('evqra_venue', $item['title'], __('Sample venue for exploring EventQora. This is demo content.', 'eventqora'), 'venue-' . ($i + 1));
            if (is_wp_error($id)) {
                return $id;
            }
            update_post_meta($id, '_evqra_venue_address', $item['address']);
            update_post_meta($id, '_evqra_venue_city', __('Example City', 'eventqora'));
            update_post_meta($id, '_evqra_venue_state', __('Example State', 'eventqora'));
            update_post_meta($id, '_evqra_venue_country', __('Example Country', 'eventqora'));
            $venues[] = $id;
        }

        $organizers = [];
        foreach ([
            ['title' => __('EventQora Community Team (Demo)', 'eventqora'), 'email' => 'community@example.invalid'],
            ['title' => __('Creative Events Team (Demo)', 'eventqora'), 'email' => 'events@example.invalid'],
        ] as $i => $item) {
            $id = $this->insert_demo_post('evqra_organizer', $item['title'], __('Sample organizer profile for exploring EventQora. This is demo content.', 'eventqora'), 'organizer-' . ($i + 1));
            if (is_wp_error($id)) {
                return $id;
            }
            update_post_meta($id, '_evqra_organizer_email', $item['email']);
            $organizers[] = $id;
        }

        $definitions = [
             [__('Community Networking Meetup (Demo)', 'eventqora'), 7, '10:00', 0, 0, 0, 0, __('Free RSVP', 'eventqora')],
            [__('Hands-on WordPress Workshop (Demo)', 'eventqora'), 12, '11:00', 1, 1, 1, 0, __('Workshop Pass', 'eventqora')],
            [__('Live Music Evening (Demo)', 'eventqora'), 18, '18:30', 2, 0, 1, 15, __('General Admission', 'eventqora')],
            [__('Creative Skills Session (Demo)', 'eventqora'), 24, '14:00', 1, 1, 0, 10, __('Session Ticket', 'eventqora')],
            [__('Local Culture Showcase (Demo)', 'eventqora'), 30, '16:00', 2, 0, 1, 0, __('Community Entry', 'eventqora')],
        ];
        $event_ids = [];
        foreach ($definitions as $i => $row) {
            $start = new DateTimeImmutable('+' . absint($row[1]) . ' days ' . $row[2], wp_timezone());
            $end = $start->modify('+2 hours');
            $id = $this->insert_demo_post('evqra_event', $row[0], __('Sample event created by EventQora demo setup. Edit or delete it after exploring the plugin.', 'eventqora'), 'event-' . ($i + 1));
            if (is_wp_error($id)) {
                return $id;
            }
            update_post_meta($id, '_evqra_event_date', $start->format('Y-m-d'));
            update_post_meta($id, '_evqra_event_time', $start->format('H:i'));
            update_post_meta($id, '_evqra_event_end_date', $end->format('Y-m-d'));
            update_post_meta($id, '_evqra_event_end_time', $end->format('H:i'));
            update_post_meta($id, '_evqra_event_timezone', wp_timezone_string());
            update_post_meta($id, '_evqra_booking_mode', 'ticket');
            update_post_meta($id, '_evqra_booking_start', $start->modify('-30 days')->format('Y-m-d\\TH:i'));
            update_post_meta($id, '_evqra_booking_end', $start->format('Y-m-d\\TH:i'));
            update_post_meta($id, '_evqra_allow_cancellation', '0');
            update_post_meta($id, '_evqra_event_venue_id', $venues[$row[4]]);
            update_post_meta($id, '_evqra_event_organizer_id', $organizers[$row[5]]);
            wp_set_object_terms($id, [$categories[$row[3]]], 'evqra_event_category');

            $tickets = [[
                'category_name' => $row[7],
                'types' => [[
                    'key' => 'demo-ticket-' . ($i + 1),
                    'name' => $row[7],
                    'price' => (float) $row[6],
                    'qty' => 100,
                    'start' => '',
                    'end' => '',
                    'visibility' => 'always_visible',
                    'collect_attendee_details' => '1',
                    'min_qty' => 1,
                    'max_qty' => 10,
                ]],
            ]];
            update_post_meta($id, '_evqra_ticket_data', wp_json_encode($tickets));
            if (class_exists('EVQRA_Ticket_Inventory')) {
                EVQRA_Ticket_Inventory::sync_event($id, $tickets);
            }
            if (class_exists('EVQRA_Occurrence_Engine')) {
                EVQRA_Occurrence_Engine::invalidate_event($id);
            }
            $event_ids[] = $id;
        }

        $result = [
            'categories' => count($categories),
            'venues' => count($venues),
            'organizers' => count($organizers),
            'events' => count($event_ids),
        ];
        return apply_filters('evqra_demo_content_import_result', $result);
    }

    private function insert_demo_post($post_type, $title, $content, $key) {
        $existing = get_posts([
            'post_type' => $post_type,
            'post_status' => ['publish', 'draft', 'pending', 'private', 'trash'],
            'posts_per_page' => 1,
            'fields' => 'ids',
            'meta_key' => self::META_KEY,
            'meta_value' => $key,
        ]);
        if ($existing) {
            return absint($existing[0]);
        }
        $id = wp_insert_post([
            'post_type' => $post_type,
            'post_status' => 'publish',
            'post_title' => $title,
            'post_content' => $content,
        ], true);
        if (!is_wp_error($id)) {
            update_post_meta($id, self::META_KEY, $key);
        }
        return $id;
    }


    public function handle_remove() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to remove demo content.', 'eventqora'), '', ['response' => 403]);
        }
        check_admin_referer('evqra_remove_demo_content');
        foreach (['evqra_event', 'evqra_venue', 'evqra_organizer'] as $post_type) {
            $ids = get_posts([
                'post_type' => $post_type,
                'post_status' => ['publish', 'draft', 'pending', 'private', 'trash'],
                'posts_per_page' => -1,
                'fields' => 'ids',
                'meta_key' => self::META_KEY,
            ]);
            foreach ($ids as $id) {
                if ($post_type === 'evqra_event' && class_exists('EVQRA_Ticket_Inventory')) {
                    global $wpdb;
                    $wpdb->delete(EVQRA_Ticket_Inventory::table(), ['event_id' => absint($id)], ['%d']);
                }
                wp_delete_post($id, true);
            }
        }
        // Remove demo bookings left by earlier versions of the importer, but never create new ones.
        $legacy_booking_ids = get_posts([
            'post_type' => 'evqra_booking',
            'post_status' => ['publish', 'draft', 'pending', 'private', 'trash'],
            'posts_per_page' => -1,
            'fields' => 'ids',
            'meta_key' => self::META_KEY,
        ]);
        foreach ($legacy_booking_ids as $booking_id) {
            if (class_exists('EVQRA_Booking_Item_Manager')) {
                EVQRA_Booking_Item_Manager::delete_by_booking($booking_id);
            }
            if (class_exists('EVQRA_Registration_Manager') && method_exists('EVQRA_Registration_Manager', 'table')) {
                global $wpdb;
                $wpdb->delete(EVQRA_Registration_Manager::table(), ['source_type' => 'booking', 'source_id' => absint($booking_id)], ['%s', '%d']);
            }
            wp_delete_post($booking_id, true);
        }

        $terms = get_terms([
            'taxonomy' => 'evqra_event_category',
            'hide_empty' => false,
            'meta_key' => self::META_KEY,
        ]);
        if (!is_wp_error($terms)) {
            foreach ($terms as $term) {
                if (!get_objects_in_term($term->term_id, 'evqra_event_category')) {
                    wp_delete_term($term->term_id, 'evqra_event_category');
                }
            }
        }
        delete_option(self::IMPORTED_OPTION);
        delete_option('evqra_demo_content_last_error');
        delete_option('evqra_demo_content_last_result');
        update_option(self::DISMISSED_OPTION, 1, false);
        do_action('evqra_demo_content_removed');
        $this->redirect('removed');
    }

    public function handle_dismiss() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to dismiss this notice.', 'eventqora'), '', ['response' => 403]);
        }
        check_admin_referer('evqra_dismiss_demo_content');
        update_option(self::DISMISSED_OPTION, 1, false);
        delete_option('evqra_demo_content_welcome_pending');
        $this->redirect('dismissed');
    }

    private function redirect($status) {
        $url = add_query_arg([
            'post_type' => 'evqra_event',
            'page' => 'evqra-demo-content',
            'evqra_demo_status' => sanitize_key($status),
        ], admin_url('edit.php'));
        wp_safe_redirect($url);
        exit;
    }
}
