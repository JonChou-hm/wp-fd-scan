<?php

/**
 * Translation file editor — Sidebar panels
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

// Probes the storage directory directly, mirroring editor.php.
// phpcs:disable WordPress.WP.AlternativeFunctions

/**
 * Render the sidebar: Settings and How this works panels.
 *
 * @return void
 */
function fluentor_render_translation_files_sidebar()
{
    // Persistent Fluentor Pro upsell (free build). Hidden on paid installs or
    // when no upgrade URL is configured; see fluentor_render_pro_upsell_card().
    if (function_exists('fluentor_render_pro_upsell_card')) {
        fluentor_render_pro_upsell_card('sidebar');
    }

    // Settings panel
    $backup_count = defined('FLUENTOR_BACKUP_COUNT') ? FLUENTOR_BACKUP_COUNT : 5;
    $fuzziness = defined('FLUENTOR_SYNC_FUZZINESS') ? FLUENTOR_SYNC_FUZZINESS : 80;
    $fs_protect = defined('FLUENTOR_FS_PROTECT') ? FLUENTOR_FS_PROTECT : 1;
    $fs_protect_labels = [0 => __('Off', 'fluentor'), 1 => __('Warn', 'fluentor'), 2 => __('Block', 'fluentor')];
    echo '<div class="postbox fluentor-section"><h2 class="hndle"><span>' . esc_html__('Settings', 'fluentor') . '</span></h2><div class="inside">';
    /* translators: %d: number of backups kept per file */
    echo '<p><strong>' . esc_html__('Backups', 'fluentor') . ':</strong> ' . esc_html(sprintf(__('%d kept per file', 'fluentor'), $backup_count)) . '</p>';
    echo '<p><strong>' . esc_html__('Sync fuzziness', 'fluentor') . ':</strong> ' . esc_html($fuzziness . '%') . '</p>';
    echo '<p><strong>' . esc_html__('PO line width', 'fluentor') . ':</strong> ' . esc_html(defined('FLUENTOR_PO_WIDTH') ? FLUENTOR_PO_WIDTH : '78') . '</p>';
    // AI provider info
    $ai_config = function_exists('fluentor_get_translation_provider_config') ? fluentor_get_translation_provider_config() : [];
    $ai_provider = isset($ai_config['provider']) ? $ai_config['provider'] : '';
    $ai_ready = function_exists('fluentor_is_translation_provider_ready') ? fluentor_is_translation_provider_ready() : false;
    $ai_label = ucfirst($ai_provider);
    if (function_exists('fluentor_get_translation_provider')) {
        $provider_entry = fluentor_get_translation_provider($ai_provider);
        if ($provider_entry && !empty($provider_entry['label'])) {
            $ai_label = (string) $provider_entry['label'];
        }
    }
    if ($ai_ready) {
        echo '<p><strong>' . esc_html__('AI provider', 'fluentor') . ':</strong> <span style="color:#0a7a3d;">✔ ' . esc_html($ai_label) . '</span></p>';
    } else {
        $settings_url = admin_url('admin.php?page=' . (function_exists('fluentor_get_multilingual_settings_page_slug') ? fluentor_get_multilingual_settings_page_slug() : 'fluentor-multilingual-settings'));
        echo '<p><strong>' . esc_html__('AI provider', 'fluentor') . ':</strong> <span style="color:#d63638;">⚠ ' . esc_html__('Not configured', 'fluentor') . '</span></p>';
        echo '<p class="description"><a href="' . esc_url($settings_url) . '">' . esc_html__('Add an API key in Multilingual Settings →', 'fluentor') . '</a></p>';
    }
    echo '<hr style="border-top:1px solid #ddd;margin:8px 0;">';
    echo '<p><strong>' . esc_html__('FS Protection', 'fluentor') . ':</strong> ' . esc_html(isset($fs_protect_labels[$fs_protect]) ? $fs_protect_labels[$fs_protect] : $fs_protect) . '</p>';
    echo '<p class="description">' . esc_html__('Configure via wp-config.php.', 'fluentor') . '</p>';
    echo '<hr style="border-top:1px solid #ddd;margin:8px 0;">';
    // Where these files live and whether routing is on both decide whether the
    // translations keep applying, so surface both here.
    $fluentor_routing_on = function_exists('fluentor_should_route_languages') ? fluentor_should_route_languages() : true;
    echo '<p><strong>' . esc_html__('URL routing', 'fluentor') . ':</strong> ' . esc_html($fluentor_routing_on ? __('On', 'fluentor') : __('Off', 'fluentor')) . '</p>';
    echo '<p class="description">' . esc_html__('Files in the Custom (Fluentor) location are loaded through Fluentor, so they stop applying while the plugin is inactive. Download them here before deactivating, or move them into WordPress with the Pro file locations.', 'fluentor') . '</p>';
    echo '<hr style="border-top:1px solid #ddd;margin:8px 0;">';
    echo '<p class="description" style="font-size:11px;"><code>FLUENTOR_BACKUP_COUNT</code> — ' . esc_html__('Max backups (default 5)', 'fluentor') . '<br>';
    echo '<code>FLUENTOR_SYNC_FUZZINESS</code> — ' . esc_html__('Fuzzy threshold % (default 80)', 'fluentor') . '<br>';
    echo '<code>FLUENTOR_PO_WIDTH</code> — ' . esc_html__('Line wrap width (default 78)', 'fluentor') . '<br>';
    echo '<code>FLUENTOR_FS_PROTECT</code> — ' . esc_html__('File protection (0=off,1=warn,2=block)', 'fluentor') . '</p>';
    echo '</div></div>';
    echo '<div class="postbox fluentor-section"><h2 class="hndle"><span>' . esc_html__('How this works', 'fluentor') . '</span></h2><div class="inside"><p>' . esc_html__('Use the languages tab to focus on the locales from your setup wizard. Switch to themes or plugins to review their availability and create or upload locale-specific translation files.', 'fluentor') . '</p></div></div></div></div></div>';
}
// phpcs:enable WordPress.WP.AlternativeFunctions
