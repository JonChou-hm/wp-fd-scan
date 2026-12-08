<?php
/**
 * Settings View
 * 
 * @package SFR_Analytics
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Get settings - variables are scoped to this included file
$sfran_retention_days = get_option('sfran_retention_days', 365);
$sfran_bot_retention_days = (int) get_option('sfran_bot_retention_days', 7);
$sfran_store_known_bots = (bool) get_option('sfran_store_known_bots', true);
$sfran_exclude_roles = get_option('sfran_exclude_roles', ['administrator']);
$sfran_exclude_ips = get_option('sfran_exclude_ips', []);
$sfran_session_timeout = get_option('sfran_session_timeout', 1800);
$sfran_anonymize_ip = get_option('sfran_anonymize_ip', false);
$sfran_respect_dnt = get_option('sfran_respect_dnt', true);
$sfran_exclude_countries = get_option('sfran_exclude_countries', []);
$sfran_current_ip = sfran_get_client_ip();
$sfran_ip_is_ignored = sfran_is_ip_excluded($sfran_current_ip, $sfran_exclude_ips);

// Handle quick IP actions (before rendering)
if (isset($_POST['sfran_ignore_my_ip']) && check_admin_referer('sfran_ignore_ip')) {
    if (current_user_can('manage_options') && !sfran_is_ip_excluded($sfran_current_ip, $sfran_exclude_ips)) {
        $sfran_exclude_ips[] = $sfran_current_ip;
        update_option('sfran_exclude_ips', array_values(array_unique($sfran_exclude_ips)));
        $sfran_ip_is_ignored = true;
        echo '<div class="notice notice-success"><p>' . esc_html(sprintf(
            /* translators: %s is the IP address */
            __('Your IP address (%s) is now being ignored.', 'sfr-analytics'),
            $sfran_current_ip
        )) . '</p></div>';
    }
}

if (isset($_POST['sfran_stop_ignoring_my_ip']) && check_admin_referer('sfran_stop_ignore_ip')) {
    if (current_user_can('manage_options')) {
        $sfran_exclude_ips = array_values(array_diff($sfran_exclude_ips, [$sfran_current_ip]));
        update_option('sfran_exclude_ips', $sfran_exclude_ips);
        $sfran_ip_is_ignored = sfran_is_ip_excluded($sfran_current_ip, $sfran_exclude_ips);
        echo '<div class="notice notice-success"><p>' . esc_html(sprintf(
            /* translators: %s is the IP address */
            __('Your IP address (%s) is no longer being ignored.', 'sfr-analytics'),
            $sfran_current_ip
        )) . '</p></div>';
    }
}

if (isset($_POST['sfran_add_ip']) && check_admin_referer('sfran_add_ip')) {
    if (current_user_can('manage_options')) {
        $sfran_new_ip = isset($_POST['sfran_new_ip']) ? sanitize_text_field(wp_unslash($_POST['sfran_new_ip'])) : '';
        // Validate: accept single IP or CIDR notation (IP/prefix)
        $sfran_ip_valid = false;
        if (!empty($sfran_new_ip)) {
            if (strpos($sfran_new_ip, '/') !== false) {
                // CIDR notation - validate the IP part and prefix length
                list($sfran_cidr_ip, $sfran_cidr_prefix) = explode('/', $sfran_new_ip, 2);
                $sfran_cidr_prefix = (int) $sfran_cidr_prefix;
                if (filter_var($sfran_cidr_ip, FILTER_VALIDATE_IP)) {
                    $sfran_max_bits = filter_var($sfran_cidr_ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? 128 : 32;
                    if ($sfran_cidr_prefix >= 0 && $sfran_cidr_prefix <= $sfran_max_bits) {
                        $sfran_ip_valid = true;
                    }
                }
            } else {
                $sfran_ip_valid = (bool) filter_var($sfran_new_ip, FILTER_VALIDATE_IP);
            }
        }
        if ($sfran_ip_valid) {
            if (!in_array($sfran_new_ip, $sfran_exclude_ips, true)) {
                $sfran_exclude_ips[] = $sfran_new_ip;
                update_option('sfran_exclude_ips', array_values(array_unique($sfran_exclude_ips)));
                echo '<div class="notice notice-success"><p>' . esc_html(sprintf(
                    /* translators: %s is the IP address or CIDR range */
                    __('%s added to ignore list.', 'sfr-analytics'),
                    $sfran_new_ip
                )) . '</p></div>';
            } else {
                echo '<div class="notice notice-warning"><p>' . esc_html__('That entry is already in the ignore list.', 'sfr-analytics') . '</p></div>';
            }
        } else {
            echo '<div class="notice notice-error"><p>' . esc_html__('Please enter a valid IP address or CIDR range (e.g. 192.168.1.0/24).', 'sfr-analytics') . '</p></div>';
        }
    }
}

if (isset($_POST['sfran_remove_ip']) && check_admin_referer('sfran_remove_ip')) {
    if (current_user_can('manage_options')) {
        $sfran_remove_ip = isset($_POST['sfran_remove_ip_address']) ? sanitize_text_field(wp_unslash($_POST['sfran_remove_ip_address'])) : '';
        $sfran_exclude_ips = array_values(array_diff($sfran_exclude_ips, [$sfran_remove_ip]));
        update_option('sfran_exclude_ips', $sfran_exclude_ips);
        $sfran_ip_is_ignored = sfran_is_ip_excluded($sfran_current_ip, $sfran_exclude_ips);
        echo '<div class="notice notice-success"><p>' . esc_html(sprintf(
            /* translators: %s is the IP address or CIDR range */
            __('%s removed from ignore list.', 'sfr-analytics'),
            $sfran_remove_ip
        )) . '</p></div>';
    }
}

// Handle country exclusion actions
if (isset($_POST['sfran_add_country']) && check_admin_referer('sfran_add_country')) {
    if (current_user_can('manage_options')) {
        $sfran_new_country = isset($_POST['sfran_new_country']) ? strtoupper(sanitize_text_field(wp_unslash($_POST['sfran_new_country']))) : '';
        if (!empty($sfran_new_country) && preg_match('/^[A-Z]{2}$/', $sfran_new_country)) {
            if (!in_array($sfran_new_country, $sfran_exclude_countries, true)) {
                $sfran_exclude_countries[] = $sfran_new_country;
                update_option('sfran_exclude_countries', array_values(array_unique($sfran_exclude_countries)));
                echo '<div class="notice notice-success"><p>' . esc_html(sprintf(
                    /* translators: %s is the country code */
                    __('Country %s added to ignore list.', 'sfr-analytics'),
                    $sfran_new_country
                )) . '</p></div>';
            } else {
                echo '<div class="notice notice-warning"><p>' . esc_html__('That country is already in the ignore list.', 'sfr-analytics') . '</p></div>';
            }
        } else {
            echo '<div class="notice notice-error"><p>' . esc_html__('Please enter a valid 2-letter ISO country code (e.g. US, GB, DE).', 'sfr-analytics') . '</p></div>';
        }
    }
}

if (isset($_POST['sfran_remove_country']) && check_admin_referer('sfran_remove_country')) {
    if (current_user_can('manage_options')) {
        $sfran_remove_country = isset($_POST['sfran_remove_country_code']) ? sanitize_text_field(wp_unslash($_POST['sfran_remove_country_code'])) : '';
        $sfran_exclude_countries = array_values(array_diff($sfran_exclude_countries, [$sfran_remove_country]));
        update_option('sfran_exclude_countries', $sfran_exclude_countries);
        echo '<div class="notice notice-success"><p>' . esc_html(sprintf(
            /* translators: %s is the country code */
            __('Country %s removed from ignore list.', 'sfr-analytics'),
            $sfran_remove_country
        )) . '</p></div>';
    }
}

// Handle referrer exclusion actions
if (isset($_POST['sfran_add_referrer']) && check_admin_referer('sfran_add_referrer')) {
    if (current_user_can('manage_options')) {
        $sfran_new_referrer = isset($_POST['sfran_new_referrer_domain']) ? strtolower(sanitize_text_field(wp_unslash($_POST['sfran_new_referrer_domain']))) : '';
        // Strip protocol and trailing slashes
        $sfran_new_referrer = preg_replace('#^https?://#', '', $sfran_new_referrer);
        $sfran_new_referrer = preg_replace('#^www\.#', '', $sfran_new_referrer);
        $sfran_new_referrer = rtrim($sfran_new_referrer, '/');

        if (!empty($sfran_new_referrer) && preg_match('/^[a-z0-9]([a-z0-9\-\.]*[a-z0-9])?(\.[a-z]{2,})+$/i', $sfran_new_referrer)) {
            $sfran_exclude_referrers_list = get_option('sfran_exclude_referrers', []);
            if (!in_array($sfran_new_referrer, $sfran_exclude_referrers_list, true)) {
                $sfran_exclude_referrers_list[] = $sfran_new_referrer;
                update_option('sfran_exclude_referrers', array_values(array_unique($sfran_exclude_referrers_list)));
                $sfran_cleaned = function_exists('sfran_cleanup_referrer_spam') ? sfran_cleanup_referrer_spam(array($sfran_new_referrer)) : 0;
                echo '<div class="notice notice-success"><p>';
                echo esc_html(sprintf(
                    /* translators: 1: domain name, 2: number of records cleaned */
                    __('%1$s added to referrer blocklist. %2$d existing record(s) cleaned from the database.', 'sfr-analytics'),
                    $sfran_new_referrer,
                    $sfran_cleaned
                ));
                echo '</p></div>';
            } else {
                echo '<div class="notice notice-warning"><p>' . esc_html__('That domain is already in the blocklist.', 'sfr-analytics') . '</p></div>';
            }
        } else {
            echo '<div class="notice notice-error"><p>' . esc_html__('Please enter a valid domain name (e.g. ghost-rider.site, semalt.com).', 'sfr-analytics') . '</p></div>';
        }
    }
}

if (isset($_POST['sfran_remove_referrer']) && check_admin_referer('sfran_remove_referrer')) {
    if (current_user_can('manage_options')) {
        $sfran_remove_referrer_domain = isset($_POST['sfran_remove_referrer_domain']) ? sanitize_text_field(wp_unslash($_POST['sfran_remove_referrer_domain'])) : '';
        $sfran_exclude_referrers_list = get_option('sfran_exclude_referrers', []);
        $sfran_exclude_referrers_list = array_values(array_diff($sfran_exclude_referrers_list, [$sfran_remove_referrer_domain]));
        update_option('sfran_exclude_referrers', $sfran_exclude_referrers_list);
        echo '<div class="notice notice-success"><p>' . esc_html(sprintf(
            /* translators: %s is the domain name */
            __('%s removed from referrer blocklist. Note: existing data was already cleaned when the domain was added.', 'sfr-analytics'),
            $sfran_remove_referrer_domain
        )) . '</p></div>';
    }
}

// Re-read after actions
$sfran_exclude_ips = get_option('sfran_exclude_ips', []);
$sfran_exclude_countries = get_option('sfran_exclude_countries', []);
$sfran_exclude_referrers = get_option('sfran_exclude_referrers', []);
$sfran_builtin_spam_domains = function_exists('sfran_get_builtin_spam_referrers') ? sfran_get_builtin_spam_referrers() : [];
?>

<div class="wrap">
    <h1><?php esc_html_e('Analytics Settings', 'sfr-analytics'); ?></h1>

    <div class="notice notice-info inline">
        <p>
            <?php esc_html_e('Using SFR Analytics on multiple sites?', 'sfr-analytics'); ?>
            <a href="https://wordpress.org/plugins/sfr-analytics-hub/" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Install SFR Analytics Hub (free, up to 3 sites).', 'sfr-analytics'); ?></a>
            <a href="https://supportfromrichard.co.uk/sfr-analytics/" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Need more than 3 sites?', 'sfr-analytics'); ?></a>
        </p>
    </div>
    
    <form method="post" action="">
        <?php wp_nonce_field('sfran_settings'); ?>
        
        <h2><?php esc_html_e('General Settings', 'sfr-analytics'); ?></h2>
        
        <table class="form-table">
            <tr>
                <th scope="row">
                    <label for="sfran_retention_days"><?php esc_html_e('Data Retention (Days)', 'sfr-analytics'); ?></label>
                </th>
                <td>
                    <input type="number" 
                           id="sfran_retention_days" 
                           name="sfran_retention_days" 
                           value="<?php echo esc_attr($sfran_retention_days); ?>" 
                           min="30" 
                           max="3650">
                    <p class="description">
                        <?php esc_html_e('How long to keep verified human visits before automatic deletion (30-3650 days).', 'sfr-analytics'); ?>
                    </p>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <label for="sfran_bot_retention_days"><?php esc_html_e('Bot & Unverified Retention (Days)', 'sfr-analytics'); ?></label>
                </th>
                <td>
                    <input type="number"
                           id="sfran_bot_retention_days"
                           name="sfran_bot_retention_days"
                           value="<?php echo esc_attr(max(1, min((int) $sfran_retention_days, $sfran_bot_retention_days))); ?>"
                           min="1"
                           max="3650">
                    <p class="description">
                        <?php esc_html_e('Detected bots and unverified requests are deleted sooner than human visits. Default 7 days. Must not be longer than Data Retention.', 'sfr-analytics'); ?>
                    </p>
                </td>
            </tr>

            <tr>
                <th scope="row"><?php esc_html_e('Store Detected Bots', 'sfr-analytics'); ?></th>
                <td>
                    <label>
                        <input type="checkbox"
                               name="sfran_store_known_bots"
                               value="1"
                               <?php checked($sfran_store_known_bots); ?>>
                        <?php esc_html_e('Keep known bot hits in the database (used by the Traffic Filtering banner). Uncheck to save disk space — bots will not be stored at all.', 'sfr-analytics'); ?>
                    </label>
                </td>
            </tr>
            
            <tr>
                <th scope="row">
                    <label for="sfran_exclude_roles"><?php esc_html_e('Exclude User Roles', 'sfr-analytics'); ?></label>
                </th>
                <td>
                    <?php
                    $sfran_roles = wp_roles()->get_names();
                    foreach ($sfran_roles as $sfran_role_key => $sfran_role_name):
                        $sfran_checked = in_array($sfran_role_key, $sfran_exclude_roles);
                    ?>
                        <label>
                            <input type="checkbox" 
                                   name="sfran_exclude_roles[]" 
                                   value="<?php echo esc_attr($sfran_role_key); ?>"
                                   <?php checked($sfran_checked, true); ?>>
                            <?php echo esc_html($sfran_role_name); ?>
                        </label><br>
                    <?php endforeach; ?>
                    <p class="description">
                        <?php esc_html_e('Users with these roles will not be tracked', 'sfr-analytics'); ?>
                    </p>
                </td>
            </tr>
            
            <tr>
                <th scope="row">
                    <label for="sfran_session_timeout"><?php esc_html_e('Session Timeout (Seconds)', 'sfr-analytics'); ?></label>
                </th>
                <td>
                    <input type="number" 
                           id="sfran_session_timeout" 
                           name="sfran_session_timeout" 
                           value="<?php echo esc_attr($sfran_session_timeout); ?>" 
                           min="300" 
                           max="7200">
                    <p class="description">
                        <?php esc_html_e('How long before a session expires (default: 1800 = 30 minutes)', 'sfr-analytics'); ?>
                    </p>
                </td>
            </tr>
            
            <tr>
                <th scope="row">
                    <label for="sfran_anonymize_ip"><?php esc_html_e('Anonymize IP Addresses', 'sfr-analytics'); ?></label>
                </th>
                <td>
                    <label>
                        <input type="checkbox" 
                               id="sfran_anonymize_ip" 
                               name="sfran_anonymize_ip" 
                               value="1"
                               <?php checked($sfran_anonymize_ip, true); ?>>
                        <?php esc_html_e('Remove last octet of IP addresses for privacy', 'sfr-analytics'); ?>
                    </label>
                </td>
            </tr>
            
            <tr>
                <th scope="row">
                    <label for="sfran_respect_dnt"><?php esc_html_e('Respect Do Not Track', 'sfr-analytics'); ?></label>
                </th>
                <td>
                    <label>
                        <input type="checkbox" 
                               id="sfran_respect_dnt" 
                               name="sfran_respect_dnt" 
                               value="1"
                               <?php checked($sfran_respect_dnt, true); ?>>
                        <?php esc_html_e('Do not track visitors who have enabled Do Not Track in their browser', 'sfr-analytics'); ?>
                    </label>
                </td>
            </tr>
        </table>
        
        <p class="submit">
            <input type="submit" 
                   name="sfran_save_settings" 
                   class="button button-primary" 
                   value="<?php esc_attr_e('Save Settings', 'sfr-analytics'); ?>">
        </p>
    </form>
    
    <div class="sfran-content-section" style="margin-top: 30px;">
        <h2><?php esc_html_e('Ignore IP Addresses', 'sfr-analytics'); ?></h2>
        <p><?php esc_html_e('Ignored IP addresses can still access the site, but their activity will not show up in the analytics. Useful for excluding your own visits during development and testing.', 'sfr-analytics'); ?></p>
        
        <div style="margin: 15px 0; padding: 15px; background: <?php echo $sfran_ip_is_ignored ? '#f0f6fc' : '#fcf0f0'; ?>; border-left: 4px solid <?php echo $sfran_ip_is_ignored ? '#2271b1' : '#d63638'; ?>; border-radius: 3px;">
            <p style="margin: 0 0 8px; font-size: 14px;">
                <?php if ($sfran_ip_is_ignored): ?>
                    <strong><?php esc_html_e('Your IP address is ignored:', 'sfr-analytics'); ?></strong>
                    <code style="font-size: 14px; padding: 2px 6px;"><?php echo esc_html($sfran_current_ip); ?></code>
                <?php else: ?>
                    <strong><?php esc_html_e('Your IP address is not ignored:', 'sfr-analytics'); ?></strong>
                    <code style="font-size: 14px; padding: 2px 6px;"><?php echo esc_html($sfran_current_ip); ?></code>
                <?php endif; ?>
            </p>
            <?php if ($sfran_ip_is_ignored): ?>
                <form method="post" action="" style="display: inline;">
                    <?php wp_nonce_field('sfran_stop_ignore_ip'); ?>
                    <input type="hidden" name="sfran_stop_ignoring_my_ip" value="1">
                    <button type="submit" class="button button-small"><?php esc_html_e('Stop Ignoring', 'sfr-analytics'); ?></button>
                </form>
            <?php else: ?>
                <form method="post" action="" style="display: inline;">
                    <?php wp_nonce_field('sfran_ignore_ip'); ?>
                    <input type="hidden" name="sfran_ignore_my_ip" value="1">
                    <button type="submit" class="button button-primary button-small"><?php esc_html_e('Ignore This IP', 'sfr-analytics'); ?></button>
                </form>
            <?php endif; ?>
        </div>
        
        <h3><?php esc_html_e('Add IP Address or Range', 'sfr-analytics'); ?></h3>
        <form method="post" action="" style="display: flex; gap: 10px; align-items: flex-end; flex-wrap: wrap; margin-bottom: 20px;">
            <?php wp_nonce_field('sfran_add_ip'); ?>
            <div>
                <label for="sfran-new-ip" style="display: block; margin-bottom: 5px;"><?php esc_html_e('IP Address or CIDR Range:', 'sfr-analytics'); ?></label>
                <input type="text" 
                       id="sfran-new-ip" 
                       name="sfran_new_ip" 
                       class="regular-text" 
                       placeholder="<?php esc_attr_e('e.g. 192.168.1.100 or 10.0.0.0/8', 'sfr-analytics'); ?>"
                       pattern="[0-9a-fA-F.:/]+">
            </div>
            <div>
                <button type="submit" name="sfran_add_ip" value="1" class="button"><?php esc_html_e('Add', 'sfr-analytics'); ?></button>
            </div>
        </form>
        <p class="description" style="margin-top: -15px; margin-bottom: 20px;">
            <?php esc_html_e('Accepts single IPs (e.g. 98.96.173.59) or CIDR ranges (e.g. 192.168.1.0/24 for 192.168.1.0-255, or 10.0.0.0/8 for the entire 10.x.x.x range).', 'sfr-analytics'); ?>
        </p>
        
        <h3><?php esc_html_e('Ignored IPs', 'sfr-analytics'); ?></h3>
        <?php if (!empty($sfran_exclude_ips)): ?>
            <table class="wp-list-table widefat fixed striped" style="max-width: 600px;">
                <thead>
                    <tr>
                        <th style="width: 50%;"><?php esc_html_e('IP / Range', 'sfr-analytics'); ?></th>
                        <th style="width: 25%;"><?php esc_html_e('Type', 'sfr-analytics'); ?></th>
                        <th style="width: 25%;"><?php esc_html_e('Actions', 'sfr-analytics'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sfran_exclude_ips as $sfran_ignored_ip): ?>
                        <tr>
                            <td>
                                <code><?php echo esc_html($sfran_ignored_ip); ?></code>
                                <?php if ($sfran_ignored_ip === $sfran_current_ip): ?>
                                    <em style="color: #2271b1;"><?php esc_html_e('(you)', 'sfr-analytics'); ?></em>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php echo strpos($sfran_ignored_ip, '/') !== false 
                                    ? esc_html__('CIDR Range', 'sfr-analytics') 
                                    : esc_html__('Single IP', 'sfr-analytics'); ?>
                            </td>
                            <td>
                                <form method="post" action="" style="display: inline;" onsubmit="return confirm('<?php esc_attr_e('Remove this entry from the ignore list?', 'sfr-analytics'); ?>');">
                                    <?php wp_nonce_field('sfran_remove_ip'); ?>
                                    <input type="hidden" name="sfran_remove_ip" value="1">
                                    <input type="hidden" name="sfran_remove_ip_address" value="<?php echo esc_attr($sfran_ignored_ip); ?>">
                                    <button type="submit" class="button button-small" style="color: #d63638;"><?php esc_html_e('Remove', 'sfr-analytics'); ?></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p><em><?php esc_html_e('No ignored IPs', 'sfr-analytics'); ?></em></p>
        <?php endif; ?>
    </div>
    
    <div class="sfran-content-section" style="margin-top: 30px;">
        <h2><?php esc_html_e('Ignore Countries', 'sfr-analytics'); ?></h2>
        <p><?php esc_html_e('Ignore all traffic from specific countries. Visitors from ignored countries can still access the site, but their activity will not be recorded in analytics.', 'sfr-analytics'); ?></p>
        
        <div class="notice notice-info inline" style="margin: 10px 0 20px; padding: 10px 16px; border-left-width: 4px;">
            <p style="margin: 0;">
                <strong><?php esc_html_e('Note:', 'sfr-analytics'); ?></strong>
                <?php esc_html_e('Country detection requires your site to be behind a CDN that provides country headers (e.g. CloudFlare, AWS CloudFront). Without a CDN, country data may not be available and this filter will have no effect on those visitors.', 'sfr-analytics'); ?>
            </p>
        </div>
        
        <h3><?php esc_html_e('Add Country', 'sfr-analytics'); ?></h3>
        <form method="post" action="" style="display: flex; gap: 10px; align-items: flex-end; flex-wrap: wrap; margin-bottom: 20px;">
            <?php wp_nonce_field('sfran_add_country'); ?>
            <div>
                <label for="sfran-new-country" style="display: block; margin-bottom: 5px;"><?php esc_html_e('Country Code (ISO 3166-1 alpha-2):', 'sfr-analytics'); ?></label>
                <input type="text" 
                       id="sfran-new-country" 
                       name="sfran_new_country" 
                       style="width: 100px; text-transform: uppercase;"
                       maxlength="2"
                       placeholder="<?php esc_attr_e('e.g. CN', 'sfr-analytics'); ?>"
                       pattern="[a-zA-Z]{2}">
            </div>
            <div>
                <button type="submit" name="sfran_add_country" value="1" class="button"><?php esc_html_e('Add', 'sfr-analytics'); ?></button>
            </div>
        </form>
        <p class="description" style="margin-top: -15px; margin-bottom: 20px;">
            <?php esc_html_e('Use 2-letter ISO country codes. Common examples: US (United States), GB (United Kingdom), DE (Germany), FR (France), CN (China), RU (Russia), IN (India), BR (Brazil), AU (Australia), CA (Canada).', 'sfr-analytics'); ?>
        </p>
        
        <?php
        // Country names for display (common ones)
        $sfran_country_names = [
            'AD' => 'Andorra', 'AE' => 'United Arab Emirates', 'AF' => 'Afghanistan', 'AG' => 'Antigua and Barbuda', 'AL' => 'Albania',
            'AM' => 'Armenia', 'AO' => 'Angola', 'AR' => 'Argentina', 'AT' => 'Austria', 'AU' => 'Australia',
            'AZ' => 'Azerbaijan', 'BA' => 'Bosnia and Herzegovina', 'BB' => 'Barbados', 'BD' => 'Bangladesh', 'BE' => 'Belgium',
            'BF' => 'Burkina Faso', 'BG' => 'Bulgaria', 'BH' => 'Bahrain', 'BI' => 'Burundi', 'BJ' => 'Benin',
            'BN' => 'Brunei', 'BO' => 'Bolivia', 'BR' => 'Brazil', 'BS' => 'Bahamas', 'BT' => 'Bhutan',
            'BW' => 'Botswana', 'BY' => 'Belarus', 'BZ' => 'Belize', 'CA' => 'Canada', 'CD' => 'DR Congo',
            'CF' => 'Central African Republic', 'CG' => 'Congo', 'CH' => 'Switzerland', 'CI' => 'Ivory Coast', 'CL' => 'Chile',
            'CM' => 'Cameroon', 'CN' => 'China', 'CO' => 'Colombia', 'CR' => 'Costa Rica', 'CU' => 'Cuba',
            'CY' => 'Cyprus', 'CZ' => 'Czech Republic', 'DE' => 'Germany', 'DJ' => 'Djibouti', 'DK' => 'Denmark',
            'DM' => 'Dominica', 'DO' => 'Dominican Republic', 'DZ' => 'Algeria', 'EC' => 'Ecuador', 'EE' => 'Estonia',
            'EG' => 'Egypt', 'ES' => 'Spain', 'ET' => 'Ethiopia', 'FI' => 'Finland', 'FJ' => 'Fiji',
            'FR' => 'France', 'GA' => 'Gabon', 'GB' => 'United Kingdom', 'GE' => 'Georgia', 'GH' => 'Ghana',
            'GR' => 'Greece', 'GT' => 'Guatemala', 'GN' => 'Guinea', 'GY' => 'Guyana', 'HK' => 'Hong Kong',
            'HN' => 'Honduras', 'HR' => 'Croatia', 'HT' => 'Haiti', 'HU' => 'Hungary', 'ID' => 'Indonesia',
            'IE' => 'Ireland', 'IL' => 'Israel', 'IN' => 'India', 'IQ' => 'Iraq', 'IR' => 'Iran',
            'IS' => 'Iceland', 'IT' => 'Italy', 'JM' => 'Jamaica', 'JO' => 'Jordan', 'JP' => 'Japan',
            'KE' => 'Kenya', 'KG' => 'Kyrgyzstan', 'KH' => 'Cambodia', 'KR' => 'South Korea', 'KW' => 'Kuwait',
            'KZ' => 'Kazakhstan', 'LA' => 'Laos', 'LB' => 'Lebanon', 'LK' => 'Sri Lanka', 'LR' => 'Liberia',
            'LT' => 'Lithuania', 'LU' => 'Luxembourg', 'LV' => 'Latvia', 'LY' => 'Libya', 'MA' => 'Morocco',
            'MD' => 'Moldova', 'ME' => 'Montenegro', 'MG' => 'Madagascar', 'MK' => 'North Macedonia', 'ML' => 'Mali',
            'MM' => 'Myanmar', 'MN' => 'Mongolia', 'MX' => 'Mexico', 'MY' => 'Malaysia', 'MZ' => 'Mozambique',
            'NA' => 'Namibia', 'NE' => 'Niger', 'NG' => 'Nigeria', 'NI' => 'Nicaragua', 'NL' => 'Netherlands',
            'NO' => 'Norway', 'NP' => 'Nepal', 'NZ' => 'New Zealand', 'OM' => 'Oman', 'PA' => 'Panama',
            'PE' => 'Peru', 'PG' => 'Papua New Guinea', 'PH' => 'Philippines', 'PK' => 'Pakistan', 'PL' => 'Poland',
            'PR' => 'Puerto Rico', 'PS' => 'Palestine', 'PT' => 'Portugal', 'PY' => 'Paraguay', 'QA' => 'Qatar',
            'RO' => 'Romania', 'RS' => 'Serbia', 'RU' => 'Russia', 'RW' => 'Rwanda', 'SA' => 'Saudi Arabia',
            'SD' => 'Sudan', 'SE' => 'Sweden', 'SG' => 'Singapore', 'SI' => 'Slovenia', 'SK' => 'Slovakia',
            'SL' => 'Sierra Leone', 'SN' => 'Senegal', 'SO' => 'Somalia', 'SS' => 'South Sudan', 'SV' => 'El Salvador',
            'SY' => 'Syria', 'TG' => 'Togo', 'TH' => 'Thailand', 'TJ' => 'Tajikistan', 'TM' => 'Turkmenistan',
            'TN' => 'Tunisia', 'TR' => 'Turkey', 'TT' => 'Trinidad and Tobago', 'TW' => 'Taiwan', 'TZ' => 'Tanzania',
            'UA' => 'Ukraine', 'UG' => 'Uganda', 'US' => 'United States', 'UY' => 'Uruguay', 'UZ' => 'Uzbekistan',
            'VE' => 'Venezuela', 'VN' => 'Vietnam', 'YE' => 'Yemen', 'ZA' => 'South Africa', 'ZM' => 'Zambia',
            'ZW' => 'Zimbabwe',
        ];
        ?>
        
        <h3><?php esc_html_e('Ignored Countries', 'sfr-analytics'); ?></h3>
        <?php if (!empty($sfran_exclude_countries)): ?>
            <table class="wp-list-table widefat fixed striped" style="max-width: 500px;">
                <thead>
                    <tr>
                        <th style="width: 20%;"><?php esc_html_e('Code', 'sfr-analytics'); ?></th>
                        <th style="width: 50%;"><?php esc_html_e('Country', 'sfr-analytics'); ?></th>
                        <th style="width: 30%;"><?php esc_html_e('Actions', 'sfr-analytics'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sfran_exclude_countries as $sfran_ignored_country): ?>
                        <tr>
                            <td><code><?php echo esc_html($sfran_ignored_country); ?></code></td>
                            <td><?php echo esc_html($sfran_country_names[$sfran_ignored_country] ?? __('Unknown', 'sfr-analytics')); ?></td>
                            <td>
                                <form method="post" action="" style="display: inline;" onsubmit="return confirm('<?php esc_attr_e('Remove this country from the ignore list?', 'sfr-analytics'); ?>');">
                                    <?php wp_nonce_field('sfran_remove_country'); ?>
                                    <input type="hidden" name="sfran_remove_country" value="1">
                                    <input type="hidden" name="sfran_remove_country_code" value="<?php echo esc_attr($sfran_ignored_country); ?>">
                                    <button type="submit" class="button button-small" style="color: #d63638;"><?php esc_html_e('Remove', 'sfr-analytics'); ?></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p><em><?php esc_html_e('No ignored countries', 'sfr-analytics'); ?></em></p>
        <?php endif; ?>
    </div>
    
    <div class="sfran-content-section" style="margin-top: 30px;">
        <h2><?php esc_html_e('Referrer Spam Filtering', 'sfr-analytics'); ?></h2>
        
        <div style="background: #f0f6fc; border: 1px solid #c3d4e5; border-radius: 4px; padding: 15px; margin-bottom: 20px;">
            <p style="margin-top: 0;"><strong><?php esc_html_e('What is referrer spam?', 'sfr-analytics'); ?></strong></p>
            <p><?php esc_html_e('Referrer spam (also called "ghost referrals") are fake visits from bots that never actually load your site. They send fake referrer headers to pollute your analytics data, hoping you\'ll visit their URLs out of curiosity. Common examples include ghost-rider, semalt, and buttons-for-website.', 'sfr-analytics'); ?></p>
            
            <p style="margin-bottom: 0;"><strong><?php esc_html_e('How to identify spam referrers:', 'sfr-analytics'); ?></strong></p>
            <ul style="list-style: disc; margin-left: 20px; margin-top: 5px;">
                <li><?php esc_html_e('Go to your Dashboard and check the "Top Referring Sites" section.', 'sfr-analytics'); ?></li>
                <li><?php esc_html_e('Look for domains you don\'t recognise and that have never genuinely linked to your site.', 'sfr-analytics'); ?></li>
                <li><?php esc_html_e('Spam referrers often have odd or promotional-sounding domain names.', 'sfr-analytics'); ?></li>
            </ul>
            
            <p style="margin-bottom: 0;"><strong><?php esc_html_e('What happens when you block a domain:', 'sfr-analytics'); ?></strong></p>
            <ul style="list-style: disc; margin-left: 20px; margin-top: 5px;">
                <li><?php esc_html_e('All existing records with that referrer are immediately cleaned from your database.', 'sfr-analytics'); ?></li>
                <li><?php esc_html_e('Future visits from that domain will still be counted as pageviews, but the referrer will not appear in your reports.', 'sfr-analytics'); ?></li>
                <li><?php esc_html_e('Your pageview, visitor, and session counts are preserved — only the referrer field is cleared.', 'sfr-analytics'); ?></li>
            </ul>
        </div>
        
        <h3><?php esc_html_e('Built-in Spam Domains', 'sfr-analytics'); ?></h3>
        <p class="description"><?php esc_html_e('These known spam domains are automatically blocked. No action needed — this list is maintained with each plugin update.', 'sfr-analytics'); ?></p>
        <div style="background: #f1f1f1; padding: 10px 15px; border-radius: 4px; margin: 10px 0 20px; font-family: monospace; font-size: 12px; max-height: 120px; overflow-y: auto;">
            <?php echo esc_html(implode(', ', $sfran_builtin_spam_domains)); ?>
        </div>
        
        <h3><?php esc_html_e('Add Custom Blocked Domain', 'sfr-analytics'); ?></h3>
        <form method="post" action="" style="display: flex; gap: 10px; align-items: flex-start; flex-wrap: wrap;">
            <?php wp_nonce_field('sfran_add_referrer'); ?>
            <input type="hidden" name="sfran_add_referrer" value="1">
            <div>
                <input type="text" name="sfran_new_referrer_domain" placeholder="<?php esc_attr_e('e.g. spam-domain.com', 'sfr-analytics'); ?>" class="regular-text" style="width: 300px;" />
                <p class="description"><?php esc_html_e('Enter the domain name only (no https:// or paths). Copy it from your Top Referring Sites list.', 'sfr-analytics'); ?></p>
            </div>
            <button type="submit" class="button button-primary"><?php esc_html_e('Block Domain', 'sfr-analytics'); ?></button>
        </form>
        
        <h3 style="margin-top: 20px;"><?php esc_html_e('Custom Blocked Domains', 'sfr-analytics'); ?></h3>
        <?php if (!empty($sfran_exclude_referrers)): ?>
            <table class="wp-list-table widefat fixed striped" style="max-width: 500px;">
                <thead>
                    <tr>
                        <th style="width: 70%;"><?php esc_html_e('Domain', 'sfr-analytics'); ?></th>
                        <th style="width: 30%;"><?php esc_html_e('Actions', 'sfr-analytics'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sfran_exclude_referrers as $sfran_blocked_domain): ?>
                        <tr>
                            <td><code><?php echo esc_html($sfran_blocked_domain); ?></code></td>
                            <td>
                                <form method="post" action="" style="display: inline;" onsubmit="return confirm('<?php esc_attr_e('Remove this domain from the blocklist? Note: this will not restore previously cleaned referrer data.', 'sfr-analytics'); ?>');">
                                    <?php wp_nonce_field('sfran_remove_referrer'); ?>
                                    <input type="hidden" name="sfran_remove_referrer" value="1">
                                    <input type="hidden" name="sfran_remove_referrer_domain" value="<?php echo esc_attr($sfran_blocked_domain); ?>">
                                    <button type="submit" class="button button-small" style="color: #d63638;"><?php esc_html_e('Remove', 'sfr-analytics'); ?></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p><em><?php esc_html_e('No custom blocked domains. The built-in list above is still active.', 'sfr-analytics'); ?></em></p>
        <?php endif; ?>
    </div>
    
    <div class="sfran-content-section" style="margin-top: 30px;">
        <h2><?php esc_html_e('Data Management', 'sfr-analytics'); ?></h2>

        <?php
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- These POST flags are verified in handle_gdpr_actions before this view loads.
        $sfran_refresh_storage = ! empty( $_POST['sfran_minimize_storage'] ) || ! empty( $_POST['sfran_manual_cleanup'] ) || ! empty( $_POST['sfran_optimize_tables'] ) || ! empty( $_POST['sfran_reset_all_data'] );
        $sfran_storage = function_exists('sfran_get_storage_stats') ? sfran_get_storage_stats( $sfran_refresh_storage ) : [];
        $sfran_total_bytes = isset($sfran_storage['total_bytes']) ? (int) $sfran_storage['total_bytes'] : 0;
        $sfran_data_bytes = isset($sfran_storage['data_bytes']) ? (int) $sfran_storage['data_bytes'] : 0;
        $sfran_index_bytes = isset($sfran_storage['index_bytes']) ? (int) $sfran_storage['index_bytes'] : 0;
        $sfran_overhead_bytes = isset($sfran_storage['overhead_bytes']) ? (int) $sfran_storage['overhead_bytes'] : 0;
        $sfran_largest = isset($sfran_storage['largest_share']) ? $sfran_storage['largest_share'] : 'empty';
        $sfran_share_labels = [
            'bots'       => __('Most of the live table size is from detected bot rows.', 'sfr-analytics'),
            'unverified' => __('Most of the live table size is from unverified requests.', 'sfr-analytics'),
            'indexes'    => __('Database indexes currently use more space than the row data itself.', 'sfr-analytics'),
            'verified'   => __('Most of the live table size is from verified human visits.', 'sfr-analytics'),
            'empty'      => __('No analytics rows are stored yet.', 'sfr-analytics'),
        ];
        ?>
        <div id="sfran-database-usage" style="background: #f0f6fc; border: 1px solid #c3d4e5; border-radius: 4px; padding: 15px; margin-bottom: 20px;">
            <h3 style="margin-top: 0;"><?php esc_html_e('Database usage', 'sfr-analytics'); ?></h3>
            <p style="margin-bottom: 8px;">
                <strong><?php echo esc_html(size_format($sfran_total_bytes, 1)); ?></strong>
                <?php esc_html_e('used by', 'sfr-analytics'); ?>
                <code><?php global $wpdb; echo esc_html($wpdb->prefix . 'sfran_analytics'); ?></code>
            </p>
            <p class="description" style="margin-bottom: 12px;">
                <?php
                echo esc_html(
                    sprintf(
                        /* translators: 1: data size, 2: index size, 3: reclaimable overhead size */
                        __('Data: %1$s · Indexes: %2$s · Reclaimable overhead: %3$s', 'sfr-analytics'),
                        size_format($sfran_data_bytes, 1),
                        size_format($sfran_index_bytes, 1),
                        size_format($sfran_overhead_bytes, 1)
                    )
                );
                ?>
            </p>
            <p style="margin-bottom: 8px;">
                <?php
                echo esc_html(
                    sprintf(
                        /* translators: 1: total rows, 2: verified, 3: bots, 4: unverified */
                        __('%1$s rows · %2$s verified human · %3$s bots · %4$s unverified', 'sfr-analytics'),
                        number_format_i18n((int) ($sfran_storage['total_rows'] ?? 0)),
                        number_format_i18n((int) ($sfran_storage['verified_rows'] ?? 0)),
                        number_format_i18n((int) ($sfran_storage['bot_rows'] ?? 0)),
                        number_format_i18n((int) ($sfran_storage['unverified_rows'] ?? 0))
                    )
                );
                ?>
            </p>
            <?php if (!empty($sfran_storage['auto_increment'])): ?>
                <p class="description" style="margin-bottom: 8px;">
                    <?php
                    echo esc_html(
                        sprintf(
                            /* translators: %s is the highest auto-increment ID */
                            __('Highest ID: %s (this does not shrink when rows are deleted).', 'sfr-analytics'),
                            number_format_i18n((int) $sfran_storage['auto_increment'])
                        )
                    );
                    ?>
                </p>
            <?php endif; ?>
            <p style="margin-bottom: 0;">
                <?php echo esc_html($sfran_share_labels[$sfran_largest] ?? $sfran_share_labels['empty']); ?>
                <?php if ($sfran_overhead_bytes > 5 * MB_IN_BYTES): ?>
                    <?php esc_html_e('Overhead is unused space left after deletions — use Reclaim Disk Space to return it to MySQL.', 'sfr-analytics'); ?>
                <?php endif; ?>
            </p>
        </div>
        
        <h3><?php esc_html_e('Retention Cleanup', 'sfr-analytics'); ?></h3>
        <p><?php esc_html_e('Remove data older than your retention period:', 'sfr-analytics'); ?></p>
        <form method="post" action="" onsubmit="return confirm('<?php esc_attr_e('This will permanently delete old analytics data. Are you sure?', 'sfr-analytics'); ?>');">
            <?php wp_nonce_field('sfran_manual_cleanup'); ?>
            <input type="hidden" name="sfran_manual_cleanup" value="1">
            <button type="submit" class="button">
                <?php esc_html_e('Clean Up Old Data Now', 'sfr-analytics'); ?>
            </button>
        </form>
        <p class="description">
            <?php 
            $sfran_retention_days = get_option('sfran_retention_days', 365);
            $sfran_bot_retention_days = (int) get_option('sfran_bot_retention_days', 7);
            echo esc_html(
                sprintf(
                    /* translators: 1: human retention days, 2: bot retention days */
                    __('Verified human visits older than %1$d days, and bots/unverified older than %2$d days, will be deleted. Automatic cleanup runs daily and then reclaims unused disk space when overhead is large.', 'sfr-analytics'),
                    $sfran_retention_days,
                    max(1, min((int) $sfran_retention_days, $sfran_bot_retention_days))
                )
            );
            ?>
        </p>

        <h3 style="margin-top: 25px;"><?php esc_html_e('Minimize Storage', 'sfr-analytics'); ?></h3>
        <p><?php esc_html_e('Delete all detected bots and unverified requests now, keep verified human visits. On a large table this runs in short passes so the page does not time out — click the button again if rows remain. Row counts update after each pass. The MB size only drops after Reclaim Disk Space.', 'sfr-analytics'); ?></p>
        <form method="post" action="" onsubmit="return confirm('<?php esc_attr_e('This will permanently delete bot and unverified rows. Verified human visits are kept. Continue?', 'sfr-analytics'); ?>');">
            <?php wp_nonce_field('sfran_minimize_storage'); ?>
            <input type="hidden" name="sfran_minimize_storage" value="1">
            <button type="submit" class="button">
                <?php esc_html_e('Delete Bots & Unverified Now', 'sfr-analytics'); ?>
            </button>
        </form>

        <h3 style="margin-top: 25px;"><?php esc_html_e('Reclaim Disk Space', 'sfr-analytics'); ?></h3>
        <p><?php esc_html_e('Run table optimization to return unused MySQL space after deletions. This does not delete any remaining analytics rows. On some hosts it can take a moment and briefly lock the table.', 'sfr-analytics'); ?></p>
        <form method="post" action="">
            <?php wp_nonce_field('sfran_optimize_tables'); ?>
            <input type="hidden" name="sfran_optimize_tables" value="1">
            <button type="submit" class="button">
                <?php esc_html_e('Reclaim Disk Space', 'sfr-analytics'); ?>
            </button>
        </form>
        
        <h3 style="margin-top: 25px;"><?php esc_html_e('Reset All Data', 'sfr-analytics'); ?></h3>
        <p><?php esc_html_e('Permanently delete ALL analytics data and start fresh. This is useful for testing or when comparing with other analytics plugins.', 'sfr-analytics'); ?></p>
        <form method="post" action="" onsubmit="return confirm('<?php esc_attr_e('WARNING: This will permanently delete ALL analytics data. This action cannot be undone. Are you absolutely sure?', 'sfr-analytics'); ?>');">
            <?php wp_nonce_field('sfran_reset_all_data'); ?>
            <input type="hidden" name="sfran_reset_all_data" value="1">
            <button type="submit" class="button" style="color: #d63638; border-color: #d63638;">
                <?php esc_html_e('Reset All Analytics Data', 'sfr-analytics'); ?>
            </button>
        </form>
        <p class="description" style="color: #d63638;">
            <?php esc_html_e('This empties all tracking data, buffer data, and clears query caches. Your settings are preserved.', 'sfr-analytics'); ?>
        </p>
    </div>
    
    <div class="sfran-content-section" style="margin-top: 30px;">
        <h2><?php esc_html_e('GDPR Compliance', 'sfr-analytics'); ?></h2>
        <p><?php esc_html_e('SFR Analytics is designed with privacy in mind:', 'sfr-analytics'); ?></p>
        <ul style="list-style: disc; margin-left: 20px;">
            <li><?php esc_html_e('IP addresses are hashed and anonymized (if enabled)', 'sfr-analytics'); ?></li>
            <li><?php esc_html_e('No personally identifiable information (PII) is stored', 'sfr-analytics'); ?></li>
            <li><?php esc_html_e('Data is stored locally on your server (not sent to third parties)', 'sfr-analytics'); ?></li>
            <li><?php esc_html_e('Respects Do Not Track (DNT) browser settings', 'sfr-analytics'); ?></li>
            <li><?php esc_html_e('Automatic data retention and cleanup', 'sfr-analytics'); ?></li>
        </ul>
        <p style="margin-top: 15px;">
            <strong><?php esc_html_e('Privacy Policy Text:', 'sfr-analytics'); ?></strong>
        </p>
        <textarea readonly style="width: 100%; height: 150px; padding: 10px;"><?php 
        echo esc_textarea(__('This website uses SFR Analytics to track pageviews and visitor statistics. Data is stored locally and includes: page URLs, referrer information, device type, browser, operating system, and country (if available). IP addresses are anonymized and no personally identifiable information is collected. Data is retained for a maximum period as configured by the site administrator. You can opt out by enabling Do Not Track in your browser settings.', 'sfr-analytics')); 
        ?></textarea>
        <p class="description">
            <?php esc_html_e('You can copy this text to include in your privacy policy.', 'sfr-analytics'); ?>
        </p>
    </div>
    
</div>
