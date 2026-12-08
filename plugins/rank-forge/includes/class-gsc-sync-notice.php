<?php
/**
 * Says where the background load of Search Console data stands.
 *
 * The Performance and Content Decay screens read tables that the Rank Forge Pro
 * add-on loads in the background. The add-on reports the state of that load
 * (RANKFORGE_GSC::get_sync_state); this class turns the report into what the
 * administrator sees: "loading" (the page asks again on its own and reloads when
 * the data is in), "failed" with the reason and a button, "choose a property", or
 * "unavailable" (the add-on is active but does not load the data on this site, so
 * nothing here would start a load: the reason it gives and the page to fix it on).
 *
 * An add-on from before that method reports nothing. view then returns null and
 * every method here treats null as "draw the screen the way it was".
 *
 * @package RankForge
 */

if (!defined('ABSPATH')) {
    exit;
}

class RANKFORGE_Gsc_Sync_Notice {

    /**
 * What the add-on reports, in the shape the screens use.
 *
 * @param object|null $gsc The add-on's RANKFORGE_GSC instance, or null when Google is not connected.
 * @return array{status:string, error:string, has_data:bool}|null Null when there is nothing to report.
 */
    public static function view($gsc): ?array {
        if (!is_object($gsc) || !method_exists($gsc, 'get_sync_state')) {
            return null;
        }
        $state = $gsc->get_sync_state();
        if (!is_array($state)) {
            return null;
        }
        $status = isset($state['status']) ? (string) $state['status'] : 'idle';
        if (!in_array($status, ['syncing', 'failed', 'no_property', 'unavailable'], true)) {
            $status = 'idle';
        }
        return [
            'status'   => $status,
            'error'    => isset($state['error']) ? (string) $state['error'] : '',
            'has_data' => !array_key_exists('has_data', $state) || !empty($state['has_data']),
        ];
    }

    /**
 * What the add-on reports, for a screen that also has a state for "Google is not connected".
 *
 * With Google connected this is view. Without it a report of a load says nothing true (it belongs to a connection that
 * is gone), so the screen keeps its "connect Google" card, with one exception: "unavailable" (the licence does not include
 * the data) holds whether or not Google is connected, and connecting Google would load nothing. The add-on has no Google
 * sign-in link without a Pro plan; the step that is open there is "Connect to Avakode", which is how a bought licence is
 * activated (the add-on's licence page). So the screen gives the reason and the licence page, not "Connect Google".
 *
 * @param object|null $gsc The add-on's RANKFORGE_GSC instance.
 * @param bool $connected Whether the add-on says Google is connected.
 * @return array{status:string, error:string, has_data:bool}|null
 */
    public static function view_for_screen($gsc, bool $connected): ?array {
        $view = self::view($gsc);
        if ($connected || $view === null) {
            return $view;
        }
        return $view['status'] === 'unavailable' ? $view : null;
    }

    /**
 * Whether the tables on disk belong to the selected property and may be drawn.
 */
    public static function has_data(?array $view): bool {
        return $view === null || !empty($view['has_data']);
    }

    /**
 * Whether the notice already explains an empty screen, so the screen's own
 * "no data yet, click Refresh" card would only contradict it.
 */
    public static function explains_empty(?array $view): bool {
        return $view !== null && $view['status'] !== 'idle';
    }

    /**
 * Print the notice for the current state. Prints nothing at rest.
 */
    public static function render(?array $view): void {
        if ($view === null || $view['status'] === 'idle') {
            return;
        }
        $picker = admin_url('admin.php?page=rankforge-settings#sf-tab-integrations');
        $box    = 'background:#fff;border:1px solid #e2e8f0;border-left-width:4px;border-radius:10px;padding:14px 18px;margin:16px 0;max-width:760px;';

        if ($view['status'] === 'syncing') {
            ?>
            <div class="sf-gsc-sync sf-gsc-sync--loading" role="status" style="<?php echo esc_attr($box . 'border-left-color:#FF6B35;'); ?>">
                <p style="margin:0 0 4px;font-size:14px;color:#0f172a;">
                    <span class="spinner is-active" style="float:none;margin:0 8px 0 0;vertical-align:text-bottom;"></span>
                    <strong><?php esc_html_e('Loading your Search Console data…', 'rank-forge'); ?></strong>
                </p>
                <p style="margin:0;color:#64748b;font-size:13px;"><?php esc_html_e('This runs in the background and usually takes under a minute. You can leave this page: the data will be here when you come back.', 'rank-forge'); ?></p>
                <p class="sf-gsc-sync-late" style="display:none;margin:6px 0 0;color:#64748b;font-size:13px;"><?php esc_html_e('This is taking longer than usual. Reload this page in a few minutes.', 'rank-forge'); ?></p>
            </div>
            <?php
            RANKFORGE_Inline_Assets::script('rankforge-gsc-sync-notice',
                <<<'JS'
            (function($){
                if (!window.rankforgeAdmin || !$('.sf-gsc-sync--loading').length) { return; }
                var tries = 0, busy = false;
                var timer = setInterval(function(){
                    if (busy) { return; }
                    if (++tries > 60) {
                        clearInterval(timer);
                        $('.sf-gsc-sync--loading .spinner').removeClass('is-active');
                        $('.sf-gsc-sync-late').show();
                        return;
                    }
                    busy = true;
                    $.post(rankforgeAdmin.ajaxUrl, {action:'rankforge_gsc_sync_status',nonce:rankforgeAdmin.nonce})
                        .done(function(r){
                            if (r && r.success && r.data && r.data.status !== 'syncing') {
                                clearInterval(timer);
                                location.reload();
                            }
                        })
                        .always(function(){ busy = false; });
                }, 4000);
            })(jQuery);
JS
            );
            return;
        }

        if ($view['status'] === 'unavailable') {
            // Refresh, Try again and the property picker are handlers of the add-on's load: none of them exists here, so
            // none is offered. The licence page is linked only when the add-on has registered it.
            $reason      = $view['error'] !== '' ? $view['error'] : __('Rank Forge Pro is not loading Search Console data on this site.', 'rank-forge');
            $licence_url = (function_exists('get_plugin_page_hook') && get_plugin_page_hook('rankforge-license', 'rankforge'))
                ? admin_url('admin.php?page=rankforge-license')
                : '';
            ?>
            <div class="sf-gsc-sync sf-gsc-sync--unavailable" role="status" style="<?php echo esc_attr($box . 'border-left-color:#d97706;'); ?>">
                <p style="margin:0 0 4px;font-size:14px;color:#0f172a;"><strong><?php esc_html_e('Search Console data is not being loaded.', 'rank-forge'); ?></strong></p>
                <p style="margin:0 0 <?php echo $licence_url !== '' ? '10' : '0'; ?>px;color:#64748b;font-size:13px;"><?php echo esc_html($reason); ?></p>
                <?php if ($licence_url !== ''): ?>
                <p style="margin:0;"><a href="<?php echo esc_url($licence_url); ?>" class="button button-primary"><?php esc_html_e('Open the licence page', 'rank-forge'); ?></a></p>
                <?php endif; ?>
            </div>
            <?php
            return;
        }

        if ($view['status'] === 'failed') {
            ?>
            <div class="sf-gsc-sync sf-gsc-sync--failed" role="alert" style="<?php echo esc_attr($box . 'border-left-color:#dc2626;'); ?>">
                <p style="margin:0 0 4px;font-size:14px;color:#0f172a;"><strong><?php esc_html_e('Search Console data could not be loaded.', 'rank-forge'); ?></strong></p>
                <?php if ($view['error'] !== ''): ?>
                <p style="margin:0 0 10px;color:#64748b;font-size:13px;"><?php echo esc_html($view['error']); ?></p>
                <?php endif; ?>
                <p style="margin:0;">
                    <button type="button" class="button button-primary" id="sf-gsc-sync-retry"><?php esc_html_e('Try again', 'rank-forge'); ?></button>
                    <a href="<?php echo esc_url($picker); ?>" style="margin-left:10px;font-size:13px;"><?php esc_html_e('Check the selected property', 'rank-forge'); ?></a>
                </p>
            </div>
            <?php
            RANKFORGE_Inline_Assets::script('rankforge-gsc-sync-notice',
                <<<'JS'
            jQuery(document).on('click', '#sf-gsc-sync-retry', function(){
                if (!window.rankforgeAdmin) { return; }
                jQuery(this).prop('disabled', true);
                jQuery.post(rankforgeAdmin.ajaxUrl, {action:'rankforge_gsc_fetch',nonce:rankforgeAdmin.nonce})
                    .always(function(){ location.reload(); });
            });
JS
            );
            return;
        }

        // no_property: Google is connected, nothing is selected to load from.
        ?>
        <div class="sf-gsc-sync sf-gsc-sync--no-property" style="<?php echo esc_attr($box . 'border-left-color:#d97706;'); ?>">
            <p style="margin:0 0 4px;font-size:14px;color:#0f172a;"><strong><?php esc_html_e('Choose a Search Console property', 'rank-forge'); ?></strong></p>
            <p style="margin:0 0 10px;color:#64748b;font-size:13px;"><?php esc_html_e('Google is connected, but no property is selected yet, so there is nothing to load. The data starts loading as soon as you choose one.', 'rank-forge'); ?></p>
            <p style="margin:0;"><a href="<?php echo esc_url($picker); ?>" class="button button-primary"><?php esc_html_e('Choose a property', 'rank-forge'); ?></a></p>
        </div>
        <?php
    }
}
