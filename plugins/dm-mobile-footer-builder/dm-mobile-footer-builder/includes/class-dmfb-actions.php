<?php
/**
 * Navigation Actions & Dynamic URL Resolution System.
 *
 * Implements centralized dynamic destination resolution for WordPress and WooCommerce,
 * respecting site URL configuration, HTTPS, and action triggers for future modals/drawers.
 *
 * @package    Mobile_Footer_Builder
 * @subpackage Mobile_Footer_Builder/includes
 */

defined('ABSPATH') || exit;

class DesignMatra_Mobile_Footer_Builder_Actions {

    /**
     * Canonical registered action types and their metadata.
     *
     * @return array<string, array{label: string, group: string, is_dynamic: bool, default_icon: string, trigger: ?string}>
     */
    public static function get_registry(): array {
        static $registry = null;

        if (null !== $registry) {
            return $registry;
        }

        $registry = [
            // 1. Home
            'home' => [
                'label'        => __('Homepage', 'dm-mobile-footer-builder'),
                'group'        => 'core',
                'is_dynamic'   => true,
                'default_icon' => 'home',
                'trigger'      => null,
            ],

            // 2. Shop
            'shop' => [
                'label'        => __('Shop (WooCommerce)', 'dm-mobile-footer-builder'),
                'group'        => 'ecommerce',
                'is_dynamic'   => true,
                'default_icon' => 'shop',
                'trigger'      => null,
            ],

            // 3. Cart
            'cart' => [
                'label'        => __('Cart (WooCommerce)', 'dm-mobile-footer-builder'),
                'group'        => 'ecommerce',
                'is_dynamic'   => true,
                'default_icon' => 'cart',
                'trigger'      => null,
            ],

            // 4. Checkout
            'checkout' => [
                'label'        => __('Checkout (WooCommerce)', 'dm-mobile-footer-builder'),
                'group'        => 'ecommerce',
                'is_dynamic'   => true,
                'default_icon' => 'orders',
                'trigger'      => null,
            ],

            // 5. My Account
            'account' => [
                'label'        => __('My Account', 'dm-mobile-footer-builder'),
                'group'        => 'core',
                'is_dynamic'   => true,
                'default_icon' => 'account',
                'trigger'      => null,
            ],

            // 6. Search
            'search' => [
                'label'        => __('Search (Action)', 'dm-mobile-footer-builder'),
                'group'        => 'interactive',
                'is_dynamic'   => true,
                'default_icon' => 'search',
                'trigger'      => 'search',
            ],

            // 7. Menu
            'menu' => [
                'label'        => __('Menu (Action)', 'dm-mobile-footer-builder'),
                'group'        => 'interactive',
                'is_dynamic'   => false,
                'default_icon' => 'menu',
                'trigger'      => 'menu',
            ],

            // 8. Product Categories
            'categories' => [
                'label'        => __('Product Categories', 'dm-mobile-footer-builder'),
                'group'        => 'ecommerce',
                'is_dynamic'   => true,
                'default_icon' => 'categories',
                'trigger'      => 'categories',
            ],

            // 9. Custom URL
            'custom_url' => [
                'label'        => __('Custom URL', 'dm-mobile-footer-builder'),
                'group'        => 'custom',
                'is_dynamic'   => false,
                'default_icon' => 'link',
                'trigger'      => null,
            ],

            // Optional utility: Scroll to top
            'scroll_top' => [
                'label'        => __('Scroll to Top', 'dm-mobile-footer-builder'),
                'group'        => 'interactive',
                'is_dynamic'   => false,
                'default_icon' => 'scroll_top',
                'trigger'      => 'scroll_top',
            ],
        ];

        // Legacy alias mappings for backward compatibility
        $aliases = [
            'wc_shop'       => 'shop',
            'wc_cart'       => 'cart',
            'wc_checkout'   => 'checkout',
            'wc_account'    => 'account',
            'wc_orders'     => 'checkout',
            'wc_categories' => 'categories',
        ];

        foreach ($aliases as $legacy_key => $target_key) {
            if (isset($registry[$target_key])) {
                $registry[$legacy_key] = $registry[$target_key];
            }
        }

        $filtered = apply_filters('designmatra_mobile_footer_builder_navigation_actions_registry', $registry);
        return is_array($filtered) ? $filtered : $registry;
    }

    /**
     * Retrieve list of all allowed action identifiers for sanitization.
     *
     * @return array<string>
     */
    public static function get_allowed_action_types(): array {
        return array_keys(self::get_registry());
    }

    /**
     * Dynamically resolve destination URL respecting HTTPS, dynamic configurations,
     * and graceful fallbacks when WooCommerce is deactivated.
     *
     * @param string $action_type
     * @param string $custom_url
     * @return string
     */
    public static function resolve_url(string $action_type, string $custom_url = ''): string {
        $resolved = '';

        switch ($action_type) {
            // 1. Home
            case 'home':
                $resolved = home_url('/');
                break;

            // 2. Shop
            case 'shop':
            case 'wc_shop':
                if (class_exists('DesignMatra_Mobile_Footer_Builder_WooCommerce') && DesignMatra_Mobile_Footer_Builder_WooCommerce::is_active()) {
                    $resolved = DesignMatra_Mobile_Footer_Builder_WooCommerce::resolve_url('wc_shop');
                } else {
                    $resolved = home_url('/');
                }
                break;

            // 3. Cart
            case 'cart':
            case 'wc_cart':
                if (class_exists('DesignMatra_Mobile_Footer_Builder_WooCommerce') && DesignMatra_Mobile_Footer_Builder_WooCommerce::is_active()) {
                    $resolved = DesignMatra_Mobile_Footer_Builder_WooCommerce::resolve_url('wc_cart');
                } else {
                    $resolved = home_url('/');
                }
                break;

            // 4. Checkout
            case 'checkout':
            case 'wc_checkout':
                if (class_exists('DesignMatra_Mobile_Footer_Builder_WooCommerce') && DesignMatra_Mobile_Footer_Builder_WooCommerce::is_active()) {
                    $resolved = DesignMatra_Mobile_Footer_Builder_WooCommerce::resolve_url('wc_checkout');
                } else {
                    $resolved = home_url('/');
                }
                break;

            // 5. My Account
            case 'account':
            case 'wc_account':
                if (class_exists('DesignMatra_Mobile_Footer_Builder_WooCommerce') && DesignMatra_Mobile_Footer_Builder_WooCommerce::is_active()) {
                    $resolved = DesignMatra_Mobile_Footer_Builder_WooCommerce::resolve_url('wc_account');
                } elseif (is_user_logged_in()) {
                    $resolved = admin_url('profile.php');
                } else {
                    $resolved = wp_login_url();
                }
                break;

            // 6. Search (Progressive enhancement: link to search page, modal triggered via JS)
            case 'search':
                $resolved = home_url('/?s=');
                break;

            // 7. Menu (anchors to mobile menu panel)
            case 'menu':
                $resolved = '#mfb-menu-panel';
                break;

            // 8. Categories (anchors to product categories panel, or shop fallback)
            case 'categories':
            case 'wc_categories':
                if (class_exists('DesignMatra_Mobile_Footer_Builder_WooCommerce') && DesignMatra_Mobile_Footer_Builder_WooCommerce::is_active()) {
                    $resolved = '#mfb-categories-panel';
                } else {
                    $resolved = home_url('/');
                }
                break;

            // Scroll to top
            case 'scroll_top':
                $resolved = '#top';
                break;

            // 9. Custom URL
            case 'custom_url':
            default:
                if (! empty($custom_url)) {
                    $clean = trim($custom_url);
                    if ($clean === '#' || str_starts_with($clean, '#')) {
                        $resolved = $clean;
                        break;
                    }
                    if (str_starts_with($clean, 'tel:') || str_starts_with($clean, 'mailto:') || str_starts_with($clean, 'sms:')) {
                        $resolved = esc_attr($clean);
                        break;
                    }
                    if (str_starts_with($clean, '/')) {
                        $resolved = esc_url(home_url($clean));
                        break;
                    }
                    $resolved = esc_url($clean) ?: home_url('/');
                    break;
                }
                $resolved = home_url('/');
                break;
        }

        $resolved = apply_filters('designmatra_mobile_footer_builder_resolve_action_url', $resolved, $action_type, $custom_url);
        return $resolved;
    }

    /**
     * Get HTML attributes for action triggers (e.g. data-mfb-action="search" or "menu").
     *
     * @param string $action_type
     * @return array<string, string>
     */
    public static function get_action_attributes(string $action_type): array {
        $registry    = self::get_registry();
        $action_data = $registry[$action_type] ?? null;

        $attrs = [];

        if ($action_data && ! empty($action_data['trigger'])) {
            $trigger = sanitize_html_class($action_data['trigger']);
            $attrs['data-mfb-action'] = $trigger;
            $attrs['role']            = 'button';

            if (in_array($trigger, ['menu', 'categories', 'search'], true)) {
                $attrs['aria-haspopup'] = 'dialog';
                $attrs['aria-expanded'] = 'false';
                $attrs['aria-controls'] = 'mfb-' . $trigger . '-panel';
            }
        }

        $attrs = apply_filters('designmatra_mobile_footer_builder_action_attributes', $attrs, $action_type);
        return $attrs;
    }
}
