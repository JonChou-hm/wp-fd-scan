<?php
namespace Zadex\Admin;

defined('ABSPATH') || exit;

/**
 * "Coming from Elementor?" banner on Zadex's own admin screens (settings + Theme Builder), pointing to the Zadex
 * Migrator page on zadex.website. It is a plain link: nothing is downloaded or installed from inside Zadex, and no
 * request leaves the site.
 *
 * Shown only to users who can install plugins, only on sites with Elementor (active, or Elementor-built content
 * left in the database), never once Zadex Migrator is active, and never again after the user dismisses it.
 * Dismissal is a nonce-checked admin-post request stored per user (no JavaScript).
 */
final class MigratorBanner
{
    public const URL = 'https://zadex.website/migrator/';
    public const ACTION = 'zadex_dismiss_migrator_banner';
    public const USER_META = '_zadex_migrator_banner_dismissed';
    public const CACHE = 'zadex_has_elementor_content';
    public const CAPABILITY = 'install_plugins';

    public static function register(): void
    {
        add_action('admin_post_' . self::ACTION, [self::class, 'dismiss']);
    }

    /** Whether the current user should see the banner. */
    public static function should_show(): bool
    {
        if (defined('ZADEX_MIGRATOR_VERSION') || !current_user_can(self::CAPABILITY)) {
            return false;
        }
        if (get_user_meta((int) get_current_user_id(), self::USER_META, true)) {
            return false;
        }
        return self::site_uses_elementor();
    }

    /** Elementor active, or any Elementor-built post left in the database (checked once a day). */
    public static function site_uses_elementor(): bool
    {
        if (defined('ELEMENTOR_VERSION')) {
            return true;
        }
        $cached = get_transient(self::CACHE);
        if ($cached === 'yes' || $cached === 'no') {
            return $cached === 'yes';
        }
        $found = get_posts([
            'post_type'        => 'any',
            'post_status'      => ['publish', 'draft', 'private', 'pending', 'future'],
            'posts_per_page'   => 1,
            'fields'           => 'ids',
            'no_found_rows'    => true,
            'meta_key'         => '_elementor_edit_mode', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one id, cached for a day.
            'meta_value'       => 'builder', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one id, cached for a day.
        ]);
        $yes = !empty($found);
        set_transient(self::CACHE, $yes ? 'yes' : 'no', DAY_IN_SECONDS);
        return $yes;
    }

    /** Prints the banner (when it should show). Called from inside the markup of `$screen`, a Zadex page slug. */
    public static function render(string $screen): void
    {
        if (!self::should_show()) {
            return;
        }
        $dismiss = add_query_arg(
            ['action' => self::ACTION, 'screen' => sanitize_key($screen), '_wpnonce' => wp_create_nonce(self::ACTION)],
            admin_url('admin-post.php')
        );
        ?>
<div class="notice notice-info zadex-migrator-banner" data-testid="zadex-migrator-banner" style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;padding:12px 16px;border-left-color:#7c3aed">
  <span class="dashicons dashicons-migrate" aria-hidden="true" style="font-size:32px;width:32px;height:32px;color:#7c3aed"></span>
  <div style="flex:1;min-width:240px">
    <p style="margin:0 0 2px;font-size:14px"><strong><?php esc_html_e('Coming from Elementor?', 'zadex'); ?></strong></p>
    <p style="margin:0"><?php esc_html_e('Zadex Migrator converts your Elementor pages, templates, popups and global styles into Zadex, with a side-by-side preview and one-click rollback. Your Elementor data is never changed.', 'zadex'); ?></p>
  </div>
  <a class="button button-primary" href="<?php echo esc_url(self::URL); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Get Zadex Migrator', 'zadex'); ?><span class="screen-reader-text"> <?php esc_html_e('(opens in a new tab)', 'zadex'); ?></span></a>
  <a class="zadex-migrator-banner__dismiss" href="<?php echo esc_url($dismiss); ?>" data-testid="zadex-migrator-banner-dismiss"><?php esc_html_e('Dismiss', 'zadex'); ?></a>
</div>
        <?php
    }

    /** admin-post.php handler: nonce + capability, remember the dismissal for this user, go back to the screen. */
    public static function dismiss(): void
    {
        check_admin_referer(self::ACTION);
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('Not allowed.', 'zadex'), 403);
        }
        update_user_meta((int) get_current_user_id(), self::USER_META, 1);
        $screen = isset($_GET['screen']) ? sanitize_key(wp_unslash($_GET['screen'])) : '';
        if ($screen !== 'zadex' && strpos($screen, 'zadex-') !== 0) {
            $screen = 'zadex';
        }
        wp_safe_redirect(add_query_arg(['page' => $screen], admin_url('admin.php')));
        exit;
    }
}
