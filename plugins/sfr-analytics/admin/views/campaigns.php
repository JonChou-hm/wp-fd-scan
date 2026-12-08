<?php
/**
 * Campaigns View -- Campaign Manager + UTM Link Builder
 * 
 * @package SFR_Analytics
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

global $wpdb;
$sfran_campaigns_table = $wpdb->prefix . 'sfran_campaigns';
$sfran_analytics_table = $wpdb->prefix . 'sfran_analytics';

// Get all campaigns with their stats (last 30 days)
$sfran_thirty_days_ago = gmdate('Y-m-d H:i:s', strtotime('-30 days'));
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom tables, table names from $wpdb->prefix
$sfran_campaigns = $wpdb->get_results($wpdb->prepare(
    "SELECT c.*, 
        COALESCE(stats.views, 0) as views,
        COALESCE(stats.visitors, 0) as visitors
    FROM {$sfran_campaigns_table} c
    LEFT JOIN (
        SELECT utm_campaign, 
            COUNT(*) as views,
            COUNT(DISTINCT visitor_hash) as visitors
        FROM {$sfran_analytics_table}
        WHERE is_verified = 1 AND is_bot = 0 
            AND viewed_at >= %s
            AND utm_campaign IS NOT NULL AND utm_campaign != ''
        GROUP BY utm_campaign
    ) stats ON stats.utm_campaign = c.campaign_name
    ORDER BY c.created_at DESC",
    $sfran_thirty_days_ago
));
// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter

// Get preset and custom sources/mediums for the UTM builder
$sfran_preset_sources = [
    'facebook', 'google', 'youtube', 'twitter', 'linkedin', 'instagram',
    'tiktok', 'pinterest', 'reddit', 'slack', 'vimeo', 'whatsapp',
    'telegram', 'snapchat', 'quora', 'bing', 'threads',
    'newsletter', 'email',
];
$sfran_preset_mediums = [
    'social'   => __('Social — organic posts on social media', 'sfr-analytics'),
    'email'    => __('Email — newsletters, drip campaigns', 'sfr-analytics'),
    'cpc'      => __('CPC — paid cost-per-click ads', 'sfr-analytics'),
    'cpm'      => __('CPM — paid display/impression ads', 'sfr-analytics'),
    'referral' => __('Referral — link from another website', 'sfr-analytics'),
    'organic'  => __('Organic — search engine result', 'sfr-analytics'),
    'video'    => __('Video — video content links', 'sfr-analytics'),
    'banner'   => __('Banner — display/banner ads', 'sfr-analytics'),
    'partner'  => __('Partner — affiliate or partner link', 'sfr-analytics'),
    'qr'       => __('QR — QR code scans', 'sfr-analytics'),
];
$sfran_custom_sources = get_option('sfran_custom_sources', []);
$sfran_custom_mediums = get_option('sfran_custom_mediums', []);

// Get saved UTM links
$sfran_utm_links_table = $wpdb->prefix . 'sfran_utm_links';
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table, table name from $wpdb->prefix
$sfran_saved_links = $wpdb->get_results(
    "SELECT * FROM {$sfran_utm_links_table} ORDER BY created_at DESC"
);
// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter

// Editing a campaign?
$sfran_editing_id = 0;
$sfran_editing_campaign = null;
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET parameter for read-only page state
if (isset($_GET['edit']) && absint($_GET['edit']) > 0) {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET parameter for read-only page state
    $sfran_editing_id = absint($_GET['edit']);
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table, table name from $wpdb->prefix
    $sfran_editing_campaign = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$sfran_campaigns_table} WHERE id = %d",
        $sfran_editing_id
    ));
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
}
?>

<div class="wrap">
    <h1><?php esc_html_e('Campaigns', 'sfr-analytics'); ?></h1>
    <p><?php esc_html_e('Create campaigns, build UTM-tagged links, and track their performance. All in one place.', 'sfr-analytics'); ?></p>
    
    <!-- Campaign Manager Section -->
    <div class="sfran-content-section" style="margin-top: 20px;">
        <h2><?php esc_html_e('Your Campaigns', 'sfr-analytics'); ?></h2>
        
        <?php if ($sfran_editing_campaign): ?>
            <!-- Edit Campaign Form -->
            <div style="margin: 15px 0; padding: 15px; background: #f0f6fc; border-left: 4px solid #2271b1; border-radius: 3px;">
                <h3 style="margin-top: 0;"><?php esc_html_e('Edit Campaign', 'sfr-analytics'); ?>: <code><?php echo esc_html($sfran_editing_campaign->campaign_name); ?></code></h3>
                <form method="post" action="<?php echo esc_url(admin_url('admin.php?page=sfran-campaigns')); ?>">
                    <?php wp_nonce_field('sfran_edit_campaign'); ?>
                    <input type="hidden" name="campaign_id" value="<?php echo esc_attr($sfran_editing_campaign->id); ?>">
                    <div style="margin-bottom: 10px;">
                        <label for="sfran-edit-note" style="display: block; margin-bottom: 5px; font-weight: 600;"><?php esc_html_e('Note:', 'sfr-analytics'); ?></label>
                        <textarea id="sfran-edit-note" name="campaign_note" rows="3" style="width: 100%; max-width: 600px;"><?php echo esc_textarea($sfran_editing_campaign->note); ?></textarea>
                    </div>
                    <button type="submit" name="sfran_edit_campaign" value="1" class="button button-primary"><?php esc_html_e('Save Changes', 'sfr-analytics'); ?></button>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=sfran-campaigns')); ?>" class="button"><?php esc_html_e('Cancel', 'sfr-analytics'); ?></a>
                </form>
            </div>
        <?php else: ?>
            <!-- Create Campaign Form -->
            <form method="post" action="" style="margin-bottom: 20px;">
                <?php wp_nonce_field('sfran_create_campaign'); ?>
                <div style="display: flex; gap: 10px; align-items: flex-start; flex-wrap: wrap;">
                    <div>
                        <label for="sfran-campaign-name" style="display: block; margin-bottom: 5px; font-weight: 600;"><?php esc_html_e('Campaign Name:', 'sfr-analytics'); ?></label>
                        <input type="text" 
                               id="sfran-campaign-name" 
                               name="campaign_name" 
                               class="regular-text" 
                               required
                               style="text-transform: lowercase;"
                               placeholder="<?php esc_attr_e('e.g. spring-sale', 'sfr-analytics'); ?>"
                               pattern="[a-zA-Z0-9\-_]+"
                               title="<?php esc_attr_e('Lowercase letters, numbers, hyphens and underscores only', 'sfr-analytics'); ?>">
                        <p class="description"><?php esc_html_e('Lowercase letters, numbers, hyphens and underscores. Auto-converted to lowercase. This becomes the utm_campaign value.', 'sfr-analytics'); ?></p>
                    </div>
                    <div style="flex: 1; min-width: 250px;">
                        <label for="sfran-campaign-note" style="display: block; margin-bottom: 5px; font-weight: 600;"><?php esc_html_e('Note (what is this campaign for?):', 'sfr-analytics'); ?></label>
                        <input type="text" 
                               id="sfran-campaign-note" 
                               name="campaign_note" 
                               class="large-text" 
                               placeholder="<?php esc_attr_e('e.g. Facebook ads for accommodation deals in February 2026', 'sfr-analytics'); ?>">
                    </div>
                    <div style="padding-top: 24px;">
                        <button type="submit" name="sfran_create_campaign" value="1" class="button button-primary"><?php esc_html_e('Create Campaign', 'sfr-analytics'); ?></button>
                    </div>
                </div>
            </form>
        <?php endif; ?>
        
        <!-- Campaigns Table -->
        <?php if (!empty($sfran_campaigns)): ?>
            <table class="wp-list-table widefat fixed striped" style="margin-top: 15px;">
                <thead>
                    <tr>
                        <th style="width: 20%;"><?php esc_html_e('Campaign', 'sfr-analytics'); ?></th>
                        <th style="width: 35%;"><?php esc_html_e('Note', 'sfr-analytics'); ?></th>
                        <th style="width: 12%;"><?php esc_html_e('Created', 'sfr-analytics'); ?></th>
                        <th style="width: 8%;"><?php esc_html_e('Views (30d)', 'sfr-analytics'); ?></th>
                        <th style="width: 10%;"><?php esc_html_e('Visitors (30d)', 'sfr-analytics'); ?></th>
                        <th style="width: 15%;"><?php esc_html_e('Actions', 'sfr-analytics'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sfran_campaigns as $sfran_campaign): ?>
                        <tr>
                            <td><strong><code><?php echo esc_html($sfran_campaign->campaign_name); ?></code></strong></td>
                            <td><?php echo esc_html($sfran_campaign->note ?: '—'); ?></td>
                            <td><?php echo esc_html(wp_date(get_option('date_format'), strtotime($sfran_campaign->created_at))); ?></td>
                            <td><?php echo esc_html(number_format($sfran_campaign->views)); ?></td>
                            <td><?php echo esc_html(number_format($sfran_campaign->visitors)); ?></td>
                            <td>
                                <a href="<?php echo esc_url(add_query_arg(['page' => 'sfran-campaigns', 'edit' => $sfran_campaign->id], admin_url('admin.php'))); ?>" class="button button-small"><?php esc_html_e('Edit', 'sfr-analytics'); ?></a>
                                <form method="post" action="" style="display: inline;" onsubmit="return confirm('<?php esc_attr_e('Delete this campaign? The campaign data in your analytics will not be affected.', 'sfr-analytics'); ?>');">
                                    <?php wp_nonce_field('sfran_delete_campaign'); ?>
                                    <input type="hidden" name="campaign_id" value="<?php echo esc_attr($sfran_campaign->id); ?>">
                                    <button type="submit" name="sfran_delete_campaign" value="1" class="button button-small" style="color: #d63638;"><?php esc_html_e('Delete', 'sfr-analytics'); ?></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p><em><?php esc_html_e('No campaigns yet. Create one above to get started.', 'sfr-analytics'); ?></em></p>
        <?php endif; ?>
    </div>
    
    <!-- UTM Link Builder Section -->
    <div class="sfran-content-section" style="margin-top: 30px;">
        <h2><?php esc_html_e('UTM Link Builder', 'sfr-analytics'); ?></h2>
        <p><?php esc_html_e('Build tagged URLs to track where your traffic comes from. Share the generated URL on social media, email, ads, or anywhere else.', 'sfr-analytics'); ?></p>
        
        <div style="padding: 20px; background: #f9f9f9; border: 1px solid #ddd; border-radius: 4px;">
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px; max-width: 800px;">
                
                <!-- Page URL Picker -->
                <div style="grid-column: 1 / -1;">
                    <label style="display: block; margin-bottom: 5px; font-weight: 600;"><?php esc_html_e('Page URL:', 'sfr-analytics'); ?></label>
                    
                    <!-- Filter row: Post Type + Category -->
                    <div style="display: flex; gap: 10px; margin-bottom: 8px; flex-wrap: wrap;">
                        <select id="sfran-utm-posttype" style="min-width: 180px;">
                            <option value="any"><?php esc_html_e('All content types', 'sfr-analytics'); ?></option>
                            <?php
                            $sfran_frontend_type_names = SFRAN_Admin::get_frontend_post_types();
                            $sfran_public_types = [];
                            foreach ($sfran_frontend_type_names as $sfran_type_name) {
                                $sfran_type_obj = get_post_type_object($sfran_type_name);
                                if ($sfran_type_obj) {
                                    $sfran_public_types[$sfran_type_name] = $sfran_type_obj;
                                }
                            }
                            foreach ($sfran_public_types as $sfran_pt) {
                                printf(
                                    '<option value="%s">%s</option>',
                                    esc_attr($sfran_pt->name),
                                    esc_html($sfran_pt->labels->name)
                                );
                            }
                            ?>
                        </select>
                        <select id="sfran-utm-category" style="min-width: 200px; display: none;">
                            <option value=""><?php esc_html_e('All categories', 'sfr-analytics'); ?></option>
                        </select>
                    </div>
                    
                    <!-- Search input with results -->
                    <div style="position: relative;">
                        <input type="text" 
                               id="sfran-utm-search" 
                               class="large-text" 
                               autocomplete="off"
                               placeholder="<?php esc_attr_e('Type at least 2 characters to search pages, posts, products...', 'sfr-analytics'); ?>">
                        <span id="sfran-utm-search-spinner" style="display: none; position: absolute; right: 10px; top: 50%; transform: translateY(-50%); color: #999;"><?php esc_html_e('Searching...', 'sfr-analytics'); ?></span>
                        <div id="sfran-utm-search-results" style="display: none; position: absolute; z-index: 100; width: 100%; max-height: 300px; overflow-y: auto; background: #fff; border: 1px solid #8c8f94; border-top: none; box-shadow: 0 4px 8px rgba(0,0,0,0.1);"></div>
                    </div>
                    
                    <!-- Selected page or manual URL -->
                    <div id="sfran-utm-selected" style="display: none; margin-top: 6px; padding: 8px 12px; background: #f0f6fc; border: 1px solid #c3c4c7; border-radius: 3px;">
                        <span id="sfran-utm-selected-text" style="font-weight: 500;"></span>
                        <button type="button" id="sfran-utm-clear" style="float: right; background: none; border: none; color: #d63638; cursor: pointer; text-decoration: underline; padding: 0;"><?php esc_html_e('Clear', 'sfr-analytics'); ?></button>
                    </div>
                    <input type="url" 
                           id="sfran-utm-url" 
                           class="large-text" 
                           style="margin-top: 5px;"
                           placeholder="<?php esc_attr_e('Or paste an external URL here, e.g. https://yoursite.com/page/', 'sfr-analytics'); ?>">
                </div>
                
                <!-- Campaign -->
                <div>
                    <label for="sfran-utm-campaign" style="display: block; margin-bottom: 5px; font-weight: 600;"><?php esc_html_e('Campaign:', 'sfr-analytics'); ?> <span style="color: #d63638;">*</span></label>
                    <select id="sfran-utm-campaign-select" style="width: 100%;">
                        <option value=""><?php esc_html_e('-- Select a campaign --', 'sfr-analytics'); ?></option>
                        <?php foreach ($sfran_campaigns as $sfran_campaign): ?>
                            <option value="<?php echo esc_attr($sfran_campaign->campaign_name); ?>"><?php echo esc_html($sfran_campaign->campaign_name); ?><?php echo $sfran_campaign->note ? ' — ' . esc_html(wp_trim_words($sfran_campaign->note, 8)) : ''; ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="text" 
                           id="sfran-utm-campaign" 
                           style="width: 100%; margin-top: 5px;"
                           placeholder="<?php esc_attr_e('or type a campaign name', 'sfr-analytics'); ?>">
                </div>
                
                <!-- Source -->
                <div>
                    <label for="sfran-utm-source" style="display: block; margin-bottom: 5px; font-weight: 600;"><?php esc_html_e('Source:', 'sfr-analytics'); ?> <span style="color: #d63638;">*</span></label>
                    <select id="sfran-utm-source-select" style="width: 100%;">
                        <option value=""><?php esc_html_e('-- Select or type below --', 'sfr-analytics'); ?></option>
                        <?php foreach ($sfran_preset_sources as $sfran_src): ?>
                            <option value="<?php echo esc_attr($sfran_src); ?>"><?php echo esc_html($sfran_src); ?></option>
                        <?php endforeach; ?>
                        <?php if (!empty($sfran_custom_sources)): ?>
                            <optgroup label="<?php esc_attr_e('Your Custom Sources', 'sfr-analytics'); ?>">
                                <?php foreach ($sfran_custom_sources as $sfran_src): ?>
                                    <option value="<?php echo esc_attr($sfran_src); ?>"><?php echo esc_html($sfran_src); ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                    </select>
                    <input type="text" 
                           id="sfran-utm-source" 
                           style="width: 100%; margin-top: 5px;"
                           placeholder="<?php esc_attr_e('or type custom source e.g. FacebookPage-MyBrand', 'sfr-analytics'); ?>">
                </div>
                
                <!-- Medium -->
                <div>
                    <label for="sfran-utm-medium" style="display: block; margin-bottom: 5px; font-weight: 600;"><?php esc_html_e('Medium:', 'sfr-analytics'); ?> <span style="color: #d63638;">*</span></label>
                    <select id="sfran-utm-medium-select" style="width: 100%;">
                        <option value=""><?php esc_html_e('-- Select or type below --', 'sfr-analytics'); ?></option>
                        <?php foreach ($sfran_preset_mediums as $sfran_med_key => $sfran_med_desc): ?>
                            <option value="<?php echo esc_attr($sfran_med_key); ?>"><?php echo esc_html($sfran_med_desc); ?></option>
                        <?php endforeach; ?>
                        <?php if (!empty($sfran_custom_mediums)): ?>
                            <optgroup label="<?php esc_attr_e('Your Custom Mediums', 'sfr-analytics'); ?>">
                                <?php foreach ($sfran_custom_mediums as $sfran_med): ?>
                                    <option value="<?php echo esc_attr($sfran_med); ?>"><?php echo esc_html($sfran_med); ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                    </select>
                    <input type="text" 
                           id="sfran-utm-medium" 
                           style="width: 100%; margin-top: 5px;"
                           placeholder="<?php esc_attr_e('or type custom medium', 'sfr-analytics'); ?>">
                </div>
            </div>
            
            <!-- Generated URL -->
            <div style="margin-top: 20px; padding: 15px; background: #fff; border: 2px solid #2271b1; border-radius: 4px;">
                <label style="display: block; margin-bottom: 5px; font-weight: 600; color: #2271b1;"><?php esc_html_e('Generated URL:', 'sfr-analytics'); ?></label>
                <div style="display: flex; gap: 10px; align-items: center;">
                    <input type="text" id="sfran-utm-result" class="large-text" readonly style="font-family: monospace; font-size: 13px; background: #f9f9f9;">
                    <button type="button" id="sfran-utm-copy" class="button button-primary" disabled><?php esc_html_e('Copy', 'sfr-analytics'); ?></button>
                </div>
                <p id="sfran-utm-copy-feedback" style="margin: 5px 0 0; color: #00a32a; display: none;"><?php esc_html_e('Copied to clipboard!', 'sfr-analytics'); ?></p>
                <p id="sfran-utm-validation" style="margin: 5px 0 0; color: #d63638; display: none;"></p>
            </div>
            
            <!-- Save link + save custom source/medium -->
            <div style="margin-top: 10px; display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
                <form method="post" action="" id="sfran-save-link-form" style="display: none;">
                    <?php wp_nonce_field('sfran_build_utm'); ?>
                    <input type="hidden" id="sfran-save-link-full-url" name="utm_full_url" value="">
                    <input type="hidden" id="sfran-save-link-page-url" name="utm_page_url" value="">
                    <input type="hidden" id="sfran-save-link-campaign" name="utm_campaign_name" value="">
                    <input type="hidden" id="sfran-save-link-source" name="utm_source_name" value="">
                    <input type="hidden" id="sfran-save-link-medium" name="utm_medium_name" value="">
                    <input type="text" id="sfran-save-link-label" name="utm_link_label" value="" placeholder="<?php esc_attr_e('Label (optional, e.g. Facebook post Feb 7)', 'sfr-analytics'); ?>" style="width: 280px;">
                    <button type="submit" name="sfran_save_utm_link" value="1" class="button button-secondary">
                        <?php esc_html_e('Save Link', 'sfr-analytics'); ?>
                    </button>
                </form>
                <div id="sfran-save-custom" style="display: none;">
                    <form method="post" action="" style="display: inline;">
                        <?php wp_nonce_field('sfran_build_utm'); ?>
                        <input type="hidden" id="sfran-save-source-val" name="utm_source_custom" value="">
                        <input type="hidden" id="sfran-save-medium-val" name="utm_medium_custom" value="">
                        <button type="submit" name="sfran_save_custom_source" value="1" class="button button-small">
                            <?php esc_html_e('Save custom source/medium for future use', 'sfr-analytics'); ?>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Saved UTM Links Section -->
    <?php if (!empty($sfran_saved_links)): ?>
    <div class="sfran-content-section" style="margin-top: 30px;">
        <h2><?php esc_html_e('Saved UTM Links', 'sfr-analytics'); ?></h2>
        <p><?php esc_html_e('Previously generated links for quick reference. Click a URL to copy it.', 'sfr-analytics'); ?></p>
        <table class="wp-list-table widefat fixed striped" style="margin-top: 10px;">
            <thead>
                <tr>
                    <th style="width: 14%;"><?php esc_html_e('Campaign', 'sfr-analytics'); ?></th>
                    <th style="width: 10%;"><?php esc_html_e('Source', 'sfr-analytics'); ?></th>
                    <th style="width: 10%;"><?php esc_html_e('Medium', 'sfr-analytics'); ?></th>
                    <th style="width: 15%;"><?php esc_html_e('Label', 'sfr-analytics'); ?></th>
                    <th style="width: 36%;"><?php esc_html_e('URL', 'sfr-analytics'); ?></th>
                    <th style="width: 10%;"><?php esc_html_e('Created', 'sfr-analytics'); ?></th>
                    <th style="width: 5%;"><?php esc_html_e('Actions', 'sfr-analytics'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($sfran_saved_links as $sfran_link): ?>
                <tr>
                    <td><code><?php echo esc_html($sfran_link->campaign_name); ?></code></td>
                    <td><?php echo esc_html($sfran_link->utm_source); ?></td>
                    <td><?php echo esc_html($sfran_link->utm_medium); ?></td>
                    <td><?php echo esc_html($sfran_link->label ?: '—'); ?></td>
                    <td>
                        <code class="sfran-copy-on-click" style="cursor: pointer; word-break: break-all; font-size: 12px;" title="<?php esc_attr_e('Click to copy', 'sfr-analytics'); ?>"><?php echo esc_html($sfran_link->full_url); ?></code>
                    </td>
                    <td><?php echo esc_html(wp_date(get_option('date_format'), strtotime($sfran_link->created_at))); ?></td>
                    <td>
                        <form method="post" action="" style="display: inline;" onsubmit="return confirm('<?php esc_attr_e('Delete this saved link?', 'sfr-analytics'); ?>');">
                            <?php wp_nonce_field('sfran_delete_utm_link'); ?>
                            <input type="hidden" name="utm_link_id" value="<?php echo esc_attr($sfran_link->id); ?>">
                            <button type="submit" name="sfran_delete_utm_link" value="1" class="button button-small" style="color: #d63638;" title="<?php esc_attr_e('Delete', 'sfr-analytics'); ?>">&times;</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
    
    <!-- Help Section -->
    <div class="sfran-content-section" style="margin-top: 30px;">
        <h2><?php esc_html_e('How UTM Tracking Works', 'sfr-analytics'); ?></h2>
        <div style="padding: 15px; background: #f0f6fc; border-left: 4px solid #2271b1; border-radius: 3px;">
            <ol style="margin: 0; padding-left: 20px;">
                <li><strong><?php esc_html_e('Create a campaign', 'sfr-analytics'); ?></strong> — <?php esc_html_e('Give it a name and a note so you remember what it\'s for.', 'sfr-analytics'); ?></li>
                <li><strong><?php esc_html_e('Build tagged links', 'sfr-analytics'); ?></strong> — <?php esc_html_e('Use the UTM Link Builder above to generate URLs for each channel (Facebook, email, etc.).', 'sfr-analytics'); ?></li>
                <li><strong><?php esc_html_e('Share the links', 'sfr-analytics'); ?></strong> — <?php esc_html_e('Paste the generated URL wherever you\'re promoting your content.', 'sfr-analytics'); ?></li>
                <li><strong><?php esc_html_e('See the results', 'sfr-analytics'); ?></strong> — <?php esc_html_e('Check the Campaign Performance section on your dashboard to see which campaigns and channels drive the most traffic.', 'sfr-analytics'); ?></li>
            </ol>
            <p style="margin: 10px 0 0;">
                <strong><?php esc_html_e('Tip:', 'sfr-analytics'); ?></strong> 
                <?php esc_html_e('Many tools (Facebook Ads, Google Ads, Mailchimp, etc.) automatically add UTM parameters. Those will show up in your campaign stats too, even without using this builder.', 'sfr-analytics'); ?>
            </p>
        </div>
    </div>
</div>

<?php
// Pass campaign PHP data to JavaScript via wp_add_inline_script
$sfran_campaigns_data_js = 'var sfranCampaigns = ' . wp_json_encode( array(
    'presetSources' => $sfran_preset_sources,
    'presetMediums' => $sfran_preset_mediums,
    'customSources' => $sfran_custom_sources,
    'customMediums' => $sfran_custom_mediums,
    'strings'       => array(
        'allCategories'    => __( 'All categories', 'sfr-analytics' ),
        'all'              => __( 'All', 'sfr-analytics' ),
        'noResults'        => __( 'No results found.', 'sfr-analytics' ),
        'urlRequired'      => __( 'Page URL is required', 'sfr-analytics' ),
        'campaignRequired' => __( 'Campaign is required', 'sfr-analytics' ),
        'sourceRequired'   => __( 'Source is required', 'sfr-analytics' ),
        'mediumRequired'   => __( 'Medium is required', 'sfr-analytics' ),
    ),
) ) . ';';

wp_add_inline_script( 'sfran-campaigns', $sfran_campaigns_data_js, 'before' );
?>
