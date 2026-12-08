<?php
/**
 * Instant Indexing Page Class
 *
 * @package RuxoSEO\Admin
 * @since 16.1.0
 */

namespace RuxoSEO\Admin;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Instant Indexing Page class
 */
class Instant_Indexing_Page
{
    /**
     * Render page content
     */
    public function render()
    {
        // Enqueue jQuery
        wp_enqueue_script('jquery');

        // Fetch logs
        $logs = get_option('ruxoseo_google_indexing_log', []);
        $logs = array_reverse($logs); // Newest first

        // Nonce
        $nonce = wp_create_nonce('ruxoseo_indexing_nonce');
        
        $oauth = new \RuxoSEO\API\Google_OAuth();
        $is_connected = $oauth->is_authenticated();
        ?>
        <div class="wrap ruxoseo-indexing-page">
            <h1 style="margin-bottom:20px;">⚡ Google Indexing API — Instant Push</h1>
            
            <p class="description" style="margin-bottom:20px; font-size:14px; max-width:900px;">
                Trimite URL-uri noi sau modificate direct în indexul Google în timp real (de obicei indexate în sub 5 minute). Această funcționalitate folosește API-ul oficial de indexare Google și contul tău Google conectat.
            </p>

            <?php if (!$is_connected): ?>
                <div class="notice notice-error inline" style="margin-bottom:25px; padding:15px; border-left-width:4px; max-width:900px;">
                    <h4 style="margin:0 0 5px; font-size:14px; color:#d63638;">⚠️ Contul Google nu este conectat</h4>
                    <p style="margin:0; font-size:13px; color:#1d2327;">
                        Pentru a folosi indexarea instantanee Google, trebuie mai întâi să vă conectați contul Google cu permisiuni de proprietar de site în Search Console.<br>
                        Mergi la <a href="<?php echo esc_url(admin_url('admin.php?page=ruxoseo-settings#google')); ?>" style="font-weight:600; text-decoration:underline;">Setări Ruxo SEO -> Google Integration</a> pentru conectare.
                    </p>
                </div>
            <?php endif; ?>

            <div style="display:grid; grid-template-columns: 1fr 1fr; gap:30px; max-width:1200px; align-items:start;">
                
                <!-- Manual Submission Card -->
                <div style="background:#fff; border:1px solid #c3c4c7; border-radius:8px; padding:25px; box-shadow:0 1px 3px rgba(0,0,0,0.05);">
                    <h3 style="margin-top:0; font-size:16px; font-weight:600; border-bottom:1px solid #eee; padding-bottom:10px; display:flex; align-items:center; gap:8px;">
                        <span class="dashicons dashicons-admin-links" style="color:#2271b1;"></span>
                        Trimite URL-uri manual
                    </h3>

                    <form id="instant-indexing-form" style="margin-top:15px;">
                        <div style="margin-bottom:15px;">
                            <label for="indexing-urls" style="display:block; font-weight:600; margin-bottom:8px; font-size:13px;"><?php echo esc_html__('Enter URLs (one per line):', 'ruxoseo'); ?></label>
                            <textarea id="indexing-urls" rows="6" style="width:100%; font-family:monospace; font-size:12px; padding:10px; border-radius:4px;" placeholder="<?php echo esc_attr__('One URL per line', 'ruxoseo'); ?>" <?php disabled(!$is_connected); ?>></textarea>
                            <p class="description" style="font-size:11.5px; margin-top:5px; color:#646970;"><?php echo esc_html__('You can add multiple URLs by entering them one below the other.', 'ruxoseo'); ?></p>
                        </div>

                        <div style="margin-bottom:20px;">
                            <label for="indexing-action" style="display:block; font-weight:600; margin-bottom:8px; font-size:13px;"><?php echo esc_html__('Action Type:', 'ruxoseo'); ?></label>
                            <select id="indexing-action" style="width:100%; height:32px;" <?php disabled(!$is_connected); ?>>
                                <option value="URL_UPDATED"><?php echo esc_html__('Publish / Update URL (URL_UPDATED)', 'ruxoseo'); ?></option>
                                <option value="URL_DELETED"><?php echo esc_html__('Delete URL from index (URL_DELETED)', 'ruxoseo'); ?></option>
                            </select>
                            <p class="description" style="font-size:11.5px; margin-top:5px; color:#646970;"><?php echo esc_html__('Choose', 'ruxoseo'); ?> <strong>URL_UPDATED</strong> <?php echo esc_html__('for new or modified content, or', 'ruxoseo'); ?> <strong>URL_DELETED</strong> <?php echo esc_html__('if the page has been permanently removed from the site.', 'ruxoseo'); ?></p>
                        </div>

                        <div style="display:flex; align-items:center; gap:15px;">
                            <button type="submit" id="btn-submit-indexing" class="button button-primary button-large" style="height:36px; line-height:34px; font-weight:600;" <?php disabled(!$is_connected); ?>>
                                ⚡ Trimite la Google
                            </button>
                            <span id="indexing-spinner" class="spinner" style="float:none; margin:0;"></span>
                        </div>
                    </form>

                    <div id="indexing-result-box" style="display:none; margin-top:20px; padding:15px; border-radius:6px; border:1px solid #ddd; font-size:13px;">
                        <strong style="display:block; margin-bottom:8px;">Rezultat Trimitere:</strong>
                        <ul id="indexing-result-list" style="margin:0; padding-left:18px; line-height:1.6;"></ul>
                    </div>
                </div>

                <!-- Recent Logs Card -->
                <div style="background:#fff; border:1px solid #c3c4c7; border-radius:8px; padding:25px; box-shadow:0 1px 3px rgba(0,0,0,0.05);">
                    <h3 style="margin-top:0; font-size:16px; font-weight:600; border-bottom:1px solid #eee; padding-bottom:10px; display:flex; align-items:center; gap:8px;">
                        <span class="dashicons dashicons-list-view" style="color:#2271b1;"></span>
                        Jurnal trimiteri recente
                    </h3>
                    
                    <div style="max-height: 430px; overflow-y:auto; margin-top:15px;">
                        <?php if (!empty($logs)): ?>
                            <table class="widefat striped" style="width:100%; border:0; box-shadow:none;">
                                <thead>
                                    <tr>
                                        <th style="padding:8px 5px; width:30%;">Data / Ora</th>
                                        <th style="padding:8px 5px; width:45%;">URL</th>
                                        <th style="padding:8px 5px; width:15%; text-align:center;">Tip</th>
                                        <th style="padding:8px 5px; width:10%; text-align:center;">Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($logs as $log): 
                                        $is_ok = $log['status'] === 'success';
                                        $color = $is_ok ? '#00a32a' : '#d63638';
                                        $icon = $is_ok ? '✅' : '❌';
                                        $title_attr = !$is_ok && !empty($log['error']) ? esc_attr($log['error']) : '';
                                    ?>
                                        <tr title="<?php echo esc_attr($title_attr); ?>">
                                            <td style="padding:8px 5px; font-size:11px;"><?php echo esc_html($log['time']); ?></td>
                                            <td style="padding:8px 5px; font-size:11px; word-break:break-all; font-family:monospace;">
                                                <?php echo esc_html($log['url']); ?>
                                                <?php if (!$is_ok && !empty($log['error'])): ?>
                                                    <br><span style="color:#d63638; font-size:9.5px; font-style:italic;">Eroare: <?php echo esc_html($log['error']); ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td style="padding:8px 5px; font-size:10px; text-align:center; font-weight:600;">
                                                <?php echo ($log['type'] === 'URL_DELETED') ? 'Ștergere' : 'Update'; ?>
                                            </td>
                                            <td style="padding:8px 5px; text-align:center; color:<?php echo esc_attr($color); ?>; font-weight:bold;">
                                                <?php echo esc_html($icon); ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php else: ?>
                            <p style="color:#646970; font-style:italic; text-align:center; padding:30px 0;"><?php echo esc_html__('No records in the indexing log.', 'ruxoseo'); ?></p>
                        <?php endif; ?>
                    </div>
                </div>

            </div>

        </div>
        <?php
    }
}
