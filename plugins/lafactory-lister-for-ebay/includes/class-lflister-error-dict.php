<?php defined('ABSPATH') || exit;

/**
 * eBay API Error Code Dictionary
 * Maps numeric error codes and known error patterns to human-readable fixes.
 *
 * The entries are built by methods, not static properties: a property
 * initialiser cannot call __(), and these sentences are shown to the
 * merchant on the Listings and Sync log screens.
 */
class LFLISTER_Error_Dict {

    /** @var array<string, array>|null */
    private static $codes_cache = null;
    /** @var array<string, array>|null */
    private static $patterns_cache = null;

    private static function entry(string $title, string $desc, string $action, string $severity): array {
        return ['title' => $title, 'desc' => $desc, 'action' => $action, 'severity' => $severity];
    }

    // Common eBay API error codes with plain-language explanations
    private static function codes(): array {
        if (self::$codes_cache !== null) return self::$codes_cache;
        $reconnect = __('Reconnect in Settings - Accounts', 'lafactory-lister-for-ebay');
        $ended_action = __('The listing is marked Ended. Publish the product again to list it anew.', 'lafactory-lister-for-ebay');
        $ended_title = __('Listing Ended on eBay', 'lafactory-lister-for-ebay');
        self::$codes_cache = [
            // Auth errors
            '931'  => self::entry(__('Auth Token Expired', 'lafactory-lister-for-ebay'), __('Your eBay OAuth token has expired. Reconnect your eBay account.', 'lafactory-lister-for-ebay'), $reconnect, 'critical'),
            '932'  => self::entry(__('Auth Token Revoked', 'lafactory-lister-for-ebay'), __('eBay revoked access. This happens if you changed your eBay password or disconnected the app.', 'lafactory-lister-for-ebay'), $reconnect, 'critical'),
            '16110' => self::entry(__('Invalid Token', 'lafactory-lister-for-ebay'), __('The auth token is malformed or for the wrong environment.', 'lafactory-lister-for-ebay'), __('Clear token and reconnect in Settings - Accounts', 'lafactory-lister-for-ebay'), 'critical'),
            '16111' => self::entry(__('Token Mismatch', 'lafactory-lister-for-ebay'), __('Token belongs to a different eBay site or app.', 'lafactory-lister-for-ebay'), $reconnect, 'critical'),
            // OAuth access token refused: the Trading API's answer to an
            // expired or invalid OAuth token (ApiClient refreshes on it).
            // The throttle is 218050.
            '21917053' => self::entry(__('Access Token Invalid', 'lafactory-lister-for-ebay'), __('eBay refused the access token of this account: it has expired or is no longer valid.', 'lafactory-lister-for-ebay'), __('Reconnect the eBay account in Settings - Accounts if the error persists.', 'lafactory-lister-for-ebay'), 'critical'),
            // Category errors
            '107'  => self::entry(__('Invalid Category', 'lafactory-lister-for-ebay'), __('The eBay category ID is not valid or has been retired.', 'lafactory-lister-for-ebay'), __('Edit template and select a valid category. Run Sync Categories in Tools.', 'lafactory-lister-for-ebay'), 'error'),
            '576'  => self::entry(__('Category Not Supported', 'lafactory-lister-for-ebay'), __('This category is not available for listing.', 'lafactory-lister-for-ebay'), __('Choose a different eBay category in the template.', 'lafactory-lister-for-ebay'), 'error'),
            // Pricing errors
            '57'   => self::entry(__('Start Price Too Low', 'lafactory-lister-for-ebay'), __("The listing price is below eBay's minimum.", 'lafactory-lister-for-ebay'), __('Increase the price in the template pricing settings.', 'lafactory-lister-for-ebay'), 'error'),
            '58'   => self::entry(__('Start Price Too High', 'lafactory-lister-for-ebay'), __("The listing price exceeds eBay's maximum for this category.", 'lafactory-lister-for-ebay'), __('Reduce the price in the template.', 'lafactory-lister-for-ebay'), 'error'),
            // Inventory errors
            '942'  => self::entry(__('Zero Quantity Not Allowed', 'lafactory-lister-for-ebay'), __('At least one variation must have a quantity greater than 0.', 'lafactory-lister-for-ebay'), __('Update WooCommerce stock for this product.', 'lafactory-lister-for-ebay'), 'error'),
            '1191' => self::entry(__('Quantity Too High', 'lafactory-lister-for-ebay'), __('Quantity exceeds allowed limit for this category.', 'lafactory-lister-for-ebay'), __('Reduce stock quantity or use "cap quantity" setting in the template.', 'lafactory-lister-for-ebay'), 'warning'),
            // Image errors
            '21916585' => self::entry(__('Image Too Small', 'lafactory-lister-for-ebay'), __('Product images must be at least 500px on the longest side.', 'lafactory-lister-for-ebay'), __('Upload larger product images in WooCommerce.', 'lafactory-lister-for-ebay'), 'warning'),
            '21916586' => self::entry(__('Too Many Images', 'lafactory-lister-for-ebay'), __('Maximum 12 images per listing.', 'lafactory-lister-for-ebay'), __('Reduce product gallery images to 12 or fewer.', 'lafactory-lister-for-ebay'), 'warning'),
            '21916587' => self::entry(__('Image Watermark Detected', 'lafactory-lister-for-ebay'), __('eBay detected a watermark or text overlay on an image.', 'lafactory-lister-for-ebay'), __('Use clean product photos without watermarks.', 'lafactory-lister-for-ebay'), 'warning'),
            // Shipping errors
            '10101' => self::entry(__('Invalid Shipping Service', 'lafactory-lister-for-ebay'), __('The shipping service is not available for this listing.', 'lafactory-lister-for-ebay'), __('Update shipping services in Settings. Run Sync Shipping in Tools.', 'lafactory-lister-for-ebay'), 'error'),
            // Rate limiting
            '218050' => self::entry(__('Rate Limit Exceeded', 'lafactory-lister-for-ebay'), __('Too many API calls in a short period. eBay is throttling requests.', 'lafactory-lister-for-ebay'), __('Reduce sync frequency in Settings. The next sync run tries again.', 'lafactory-lister-for-ebay'), 'warning'),
            '1'    => self::entry(__('General API Error', 'lafactory-lister-for-ebay'), __('An unspecified API error occurred.', 'lafactory-lister-for-ebay'), __('Check eBay Seller Hub for more details. Try again later.', 'lafactory-lister-for-ebay'), 'warning'),
            '10083' => self::entry(__('Item Condition Required', 'lafactory-lister-for-ebay'), __('This category requires an item condition (New, Used, etc.).', 'lafactory-lister-for-ebay'), __("Set item condition in the template's item specifics.", 'lafactory-lister-for-ebay'), 'error'),
            '291' => self::entry($ended_title, __('eBay refuses to revise this listing because it holds it as ended.', 'lafactory-lister-for-ebay'), $ended_action, 'warning'),
            '21916750' => self::entry($ended_title, __('eBay refuses to update the stock or price of this listing because it holds it as ended.', 'lafactory-lister-for-ebay'), $ended_action, 'warning'),
            '21916333' => self::entry($ended_title, __('eBay refuses to update the stock of a variation of this listing because it holds the listing as ended.', 'lafactory-lister-for-ebay'), $ended_action, 'warning'),
            '1047' => self::entry(__('Listing Already Closed', 'lafactory-lister-for-ebay'), __('eBay has already closed this listing.', 'lafactory-lister-for-ebay'), __('Nothing to do: the listing is marked Ended.', 'lafactory-lister-for-ebay'), 'warning'),
            '240' => self::entry(__('Item Not Found', 'lafactory-lister-for-ebay'), __('The eBay item ID no longer exists (may have been deleted).', 'lafactory-lister-for-ebay'), __('Re-export this product from the Products page.', 'lafactory-lister-for-ebay'), 'error'),
            '523' => self::entry(__('Policy Violation', 'lafactory-lister-for-ebay'), __('The listing violates an eBay selling policy.', 'lafactory-lister-for-ebay'), __('Review listing content. Check restricted items policy.', 'lafactory-lister-for-ebay'), 'critical'),
        ];
        return self::$codes_cache;
    }

    // Keyword pattern matches for messages without numeric codes
    private static function patterns(): array {
        if (self::$patterns_cache !== null) return self::$patterns_cache;
        self::$patterns_cache = [
            'hard expired'    => self::entry(__('Auth Token Hard Expired', 'lafactory-lister-for-ebay'), __('Your eBay OAuth token has permanently expired.', 'lafactory-lister-for-ebay'), __('Go to Settings - Accounts and reconnect eBay.', 'lafactory-lister-for-ebay'), 'critical'),
            'rate limit'      => self::entry(__('API Rate Limit', 'lafactory-lister-for-ebay'), __('eBay is throttling API requests.', 'lafactory-lister-for-ebay'), __('Reduce sync frequency. The next sync run tries again.', 'lafactory-lister-for-ebay'), 'warning'),
            'token'           => self::entry(__('Authentication Issue', 'lafactory-lister-for-ebay'), __('There is a problem with your eBay authentication.', 'lafactory-lister-for-ebay'), __('Go to Settings - Accounts to verify token status.', 'lafactory-lister-for-ebay'), 'critical'),
            'connection'      => self::entry(__('Connection Failed', 'lafactory-lister-for-ebay'), __('Could not connect to eBay servers.', 'lafactory-lister-for-ebay'), __("Check your server's internet connection. Try again in a few minutes.", 'lafactory-lister-for-ebay'), 'warning'),
            'curl error 52'   => self::entry(__('Server Connection Error', 'lafactory-lister-for-ebay'), __('eBay sandbox returned an empty response. This is a known sandbox issue.', 'lafactory-lister-for-ebay'), __('If this is sandbox, ignore. In production, check server firewall.', 'lafactory-lister-for-ebay'), 'warning'),
            'out of stock'    => self::entry(__('Out of Stock', 'lafactory-lister-for-ebay'), __('Product is out of stock in WooCommerce.', 'lafactory-lister-for-ebay'), __('Update stock in WooCommerce or end the eBay listing.', 'lafactory-lister-for-ebay'), 'warning'),
            'permission'      => self::entry(__('Insufficient Permissions', 'lafactory-lister-for-ebay'), __('Your eBay account does not have permission for this action.', 'lafactory-lister-for-ebay'), __('Verify account type and enabled features in eBay Seller Hub.', 'lafactory-lister-for-ebay'), 'error'),
        ];
        return self::$patterns_cache;
    }

    /**
     * Look up an error code or message and return explanation.
     * @param string $code    Numeric error code or empty string
     * @param string $message Raw error message
     * @return array|null ['title', 'desc', 'action', 'severity'] or null if not found
     */
    public static function lookup($code = '', $message = '') {
        $codes = self::codes();
        // 1. Try exact code match
        $code = (string)$code;
        if (!empty($code) && isset($codes[$code])) {
            return $codes[$code];
        }

        // 2. Try to extract numeric code from message
        if (!empty($message)) {
            if (preg_match('/\bError\s+(\d+)\b/i', $message, $m)) {
                $extracted = $m[1];
                if (isset($codes[$extracted])) {
                    return $codes[$extracted];
                }
            }
        }

        // 3. Try pattern matching on message
        $msg_lower = strtolower($message ?? '');
        foreach (self::patterns() as $pattern => $result) {
            if (strpos($msg_lower, $pattern) !== false) {
                return $result;
            }
        }

        return null;
    }

    /**
     * Render an HTML badge + explanation for use in admin views.
     */
    public static function render_badge($code = '', $message = '', $echo = true) {
        $info = self::lookup($code, $message);
        if (!$info) return '';

        $colors = [
            'critical' => ['bg' => '#fef2f2', 'fg' => '#dc2626', 'border' => '#fca5a5'],
            'error'    => ['bg' => '#fef2f2', 'fg' => '#ef4444', 'border' => '#fca5a5'],
            'warning'  => ['bg' => '#fffbeb', 'fg' => '#d97706', 'border' => '#fde68a'],
            'info'     => ['bg' => '#eff6ff', 'fg' => '#2563eb', 'border' => '#bfdbfe'],
        ];
        $c = $colors[$info['severity']] ?? $colors['warning'];

        $html = '<div class="lflister-error-explanation" style="margin-top:8px;padding:10px 12px;background:' . $c['bg'] . ';border:1px solid ' . $c['border'] . ';border-radius:8px;font-size:11px;">'
              . '<div style="font-weight:700;color:' . $c['fg'] . ';margin-bottom:3px;">' . esc_html($info['title']) . '</div>'
              . '<div style="color:#374151;line-height:1.5;margin-bottom:4px;">' . esc_html($info['desc']) . '</div>'
              . '<div style="color:#6b7280;"><strong>' . esc_html__('Fix:', 'lafactory-lister-for-ebay') . '</strong> ' . esc_html($info['action']) . '</div>'
              . '</div>';

        // Every dynamic part above went through esc_html() as it was built; what
        // remains is our own markup. `wp_kses_post` is the escape that keeps it
        // markup instead of printing the tags, and it is what the directory
        // expects at the echo.
        if ($echo) { echo wp_kses_post($html); return ''; }
        return $html;
    }
}
