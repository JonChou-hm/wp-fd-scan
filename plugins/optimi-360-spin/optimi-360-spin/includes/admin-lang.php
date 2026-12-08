<?php
/**
 * Copied from Optimi AI Search 1.11.1 and renamed. With the full pack
 * (CLAUDE.md 19) Optimi 360 Spin lists the same seven languages, names and
 * flags as Optimi AI Product Reviews 0.1.1 and Optimi AI Search 1.13.0.
 *
 * The language switch (1.11.0; Carlos, 2026-10-06): the flags at the top of
 * every screen of the plugin - every tab, the setup guide, the first page,
 * Help - with the seven languages the plugin ships (OPTIMI_360_SPIN_LOCALES,
 * includes/languages.php). The same button as the client portal's header: the
 * current language's flag and short code, a menu with every language by its
 * flag and its own name, each one a small form with a button.
 *
 * The choice is stored per WordPress user (user meta
 * optimi_360_spin_admin_lang), never for the whole site, so two admins may
 * read different languages. Nothing chosen: English, whatever language
 * WordPress itself is in.
 *
 * What follows the choice: the locale WordPress determines for this request
 * (the `determine_locale` filter), ONLY on the plugin's own page
 * (admin.php?page=optimi-360-spin), its admin-post and admin-ajax actions
 * (optimi_360_spin_*) and the save of its own settings forms (options.php
 * with our option group) - never on another screen of wp-admin, which keeps
 * the user's WordPress language. The one exception is the product's box on
 * WordPress's product screen: the box itself is drawn in the switch's
 * language (optimi_360_spin_in_admin_locale()), the screen around it is not. Every string, notice and form of the plugin's
 * screens follows it. The visitor side (the 360 on the product page) is
 * untouched: it follows the visited page.
 *
 * Not the `locale` filter: get_locale() is the shop's language, which the
 * plugin sends with every item and reads for "Try it" (includes/languages.php,
 * includes/proof.php); a German admin reading the screens must not make a
 * Dutch shop's products German. WordPress loads every translation, ours and
 * its own, in determine_locale().
 */

defined('ABSPATH') || exit;

const OPTIMI_360_SPIN_ADMIN_LANG_META = 'optimi_360_spin_admin_lang';

/**
 * Every shipped language in its own name and its short code, as the switch
 * shows them. Not translated: a reader finds their own language by its own
 * name.
 */
const OPTIMI_360_SPIN_LANGUAGE_NAMES = [
    'en_US' => ['English', 'EN'],
    'nl_NL' => ['Nederlands', 'NL'],
    'de_DE' => ['Deutsch', 'DE'],
    'es_ES' => ['Español', 'ES'],
    'fr_FR' => ['Français', 'FR'],
    'pt_PT' => ['Português', 'PT'],
    'it_IT' => ['Italiano', 'IT'],
];

function optimi_360_spin_admin_lang_hooks(): void
{
    add_filter('determine_locale', 'optimi_360_spin_admin_determine_locale', 99);
    add_action('admin_post_optimi_360_spin_admin_lang', 'optimi_360_spin_admin_lang_save');
}

/** The locale this user chose in the switch, or '' when they never chose. */
function optimi_360_spin_admin_lang_chosen(): string
{
    if (!function_exists('get_current_user_id') || get_current_user_id() <= 0) {
        return '';
    }
    $chosen = get_user_meta(get_current_user_id(), OPTIMI_360_SPIN_ADMIN_LANG_META, true);

    return is_string($chosen) && in_array($chosen, OPTIMI_360_SPIN_LOCALES, true) ? $chosen : '';
}

/** The locale the plugin's screens are in for this user: their choice, English until they choose. */
function optimi_360_spin_admin_locale(): string
{
    $chosen = optimi_360_spin_admin_lang_chosen();

    return $chosen !== '' ? $chosen : 'en_US';
}

/**
 * The owner's language as two letters, for what the plugin sends or picks for
 * them: the language the plugin's screens are in - the one they chose in the
 * switch, else English (the signup's `language`, includes/onboarding.php; the
 * plan features' labels). As Optimi AI Search since 1.12.4 and Optimi AI
 * Product Reviews since 0.1.1: falling back to their WordPress language gave
 * an owner who read English screens on a German WordPress a German client and
 * German mails (walk A, 2026-10-13), which the full pack would make happen in
 * five more languages.
 */
function optimi_360_spin_owner_language(): string
{
    return optimi_360_spin_lang_code(optimi_360_spin_admin_locale());
}

/**
 * Is this request one of the plugin's own: its page, an admin-post or
 * admin-ajax action of ours, or the save of one of our settings forms.
 * Read once per request; only names are compared, nothing is acted on.
 */
function optimi_360_spin_own_request(): bool
{
    static $own = null;
    if ($own !== null) {
        return $own;
    }
    global $pagenow;
    // phpcs:disable WordPress.Security.NonceVerification -- which screen this is, compared with our own names; nothing is done with it.
    $page   = isset($_GET['page']) ? sanitize_key(wp_unslash((string) $_GET['page'])) : '';
    $action = isset($_REQUEST['action']) && is_string($_REQUEST['action']) ? sanitize_key(wp_unslash($_REQUEST['action'])) : '';
    $group  = isset($_POST['option_page']) && is_string($_POST['option_page']) ? sanitize_key(wp_unslash($_POST['option_page'])) : '';
    // phpcs:enable WordPress.Security.NonceVerification

    $own = is_admin() && (
        ($pagenow === 'admin.php' && ($page === 'optimi-360-spin' || str_starts_with($page, 'optimi-360-spin-')))
        // The product's box refreshes too: the box follows the switch (CLAUDE.md 19; smoke F1, 2026-10-07).
        || (in_array($pagenow, ['admin-post.php', 'admin-ajax.php'], true) && str_starts_with($action, 'optimi_360_spin_'))
        || ($pagenow === 'options.php' && $group === 'optimi_360_spin')
    );

    return $own;
}

/** determine_locale: the user's choice on the plugin's own requests, the locale WordPress determined everywhere else. */
function optimi_360_spin_admin_determine_locale($locale)
{
    if (!optimi_360_spin_own_request()) {
        return $locale;
    }

    return optimi_360_spin_admin_locale();
}

/**
 * Run $fn in the switch's locale: the product's box is ours but sits on
 * WordPress's own product screen, which keeps the user's WordPress language.
 * Only the box and its script strings follow the switch (smoke F1, 2026-10-07).
 */
function optimi_360_spin_in_admin_locale(callable $fn)
{
    // Our domain only, not switch_to_locale(): that one switches only to a
    // locale whose WordPress core pack the site has, so a German owner on an
    // English WordPress would keep an English box (as the reference module).
    return optimi_360_spin_in_locale(optimi_360_spin_admin_locale(), $fn);
}

/** The switch's button: one language, stored for this user, then back to the same screen. */
function optimi_360_spin_admin_lang_save(): void
{
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Only an administrator can do this.', 'optimi-360-spin'));
    }
    check_admin_referer('optimi_360_spin_admin_lang');

    $locale = isset($_POST['locale']) ? sanitize_text_field(wp_unslash((string) $_POST['locale'])) : '';
    if (in_array($locale, OPTIMI_360_SPIN_LOCALES, true)) {
        update_user_meta(get_current_user_id(), OPTIMI_360_SPIN_ADMIN_LANG_META, $locale);
    }

    $back = isset($_POST['back']) ? esc_url_raw(wp_unslash((string) $_POST['back'])) : '';
    wp_safe_redirect(str_starts_with($back, admin_url('admin.php?page=optimi-360-spin')) ? $back : admin_url('admin.php?page=optimi-360-spin'));
    exit;
}

/** The screen the switch was pressed on: our page with its tab and step, nothing else of the address. */
function optimi_360_spin_admin_lang_back(): string
{
    $args = ['page' => 'optimi-360-spin'];
    foreach (['tab', 'step'] as $name) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the screen to come back to, as words.
        $value = isset($_GET[$name]) ? sanitize_key(wp_unslash((string) $_GET[$name])) : '';
        if ($value !== '') {
            $args[$name] = $value;
        }
    }

    return add_query_arg($args, admin_url('admin.php'));
}

/**
 * The switch, at the top right of every screen of the plugin: a <details>,
 * so the browser opens and closes it with JavaScript off too; assets/admin.js
 * closes it on a click elsewhere or on Escape. The button shows the current
 * language's flag and short code; the menu lists every language by flag and
 * own name, the current one ticked, every other one a button.
 */
function optimi_360_spin_render_lang_switch(): void
{
    $current = optimi_360_spin_admin_locale();
    $back    = optimi_360_spin_admin_lang_back();
    [$name, $short] = OPTIMI_360_SPIN_LANGUAGE_NAMES[$current];
    ?>
    <details class="optimi-lang">
        <summary class="optimi-lang-btn" aria-label="<?php
            /* translators: %s: the language these screens are shown in, in its own name, e.g. Nederlands */
            echo esc_attr(sprintf(__('Language of these screens: %s', 'optimi-360-spin'), $name)); ?>">
            <span class="optimi-flag"><?php echo wp_kses(optimi_360_spin_flag_svg($current), optimi_360_spin_kses_allowed()); ?></span>
            <span class="optimi-lang-code" aria-hidden="true"><?php echo esc_html($short); ?></span>
            <svg class="optimi-lang-chev" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 8l5 5 5-5"/></svg>
        </summary>
        <div class="optimi-lang-panel">
            <ul aria-label="<?php esc_attr_e('Choose the language of these screens', 'optimi-360-spin'); ?>">
                <?php foreach (OPTIMI_360_SPIN_LANGUAGE_NAMES as $locale => [$own]) : ?>
                    <li>
                        <?php if ($locale === $current) : ?>
                            <span class="optimi-lang-on" lang="<?php echo esc_attr(substr($locale, 0, 2)); ?>" aria-current="true">
                                <span class="optimi-lang-item"><span class="optimi-flag"><?php echo wp_kses(optimi_360_spin_flag_svg($locale), optimi_360_spin_kses_allowed()); ?></span><?php echo esc_html($own); ?></span>
                                <svg class="optimi-lang-check" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M4.5 10.5l3.5 3.5 7.5-8"/></svg>
                            </span>
                        <?php else : ?>
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                <input type="hidden" name="action" value="optimi_360_spin_admin_lang">
                                <input type="hidden" name="locale" value="<?php echo esc_attr($locale); ?>">
                                <input type="hidden" name="back" value="<?php echo esc_url($back); ?>">
                                <input type="hidden" name="_wpnonce" value="<?php echo esc_attr(wp_create_nonce('optimi_360_spin_admin_lang')); ?>">
                                <button type="submit" lang="<?php echo esc_attr(substr($locale, 0, 2)); ?>">
                                    <span class="optimi-lang-item"><span class="optimi-flag"><?php echo wp_kses(optimi_360_spin_flag_svg($locale), optimi_360_spin_kses_allowed()); ?></span><?php echo esc_html($own); ?></span>
                                </button>
                            </form>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </details>
    <?php
}

/**
 * The flag of a shipped language, inline SVG (no image request, no emoji),
 * the portal's own for English (the United Kingdom's) and Dutch. No ids
 * inside: the same flag stands twice on a screen, in the button and its menu.
 */
function optimi_360_spin_flag_svg(string $locale): string
{
    $open = '<svg viewBox="0 0 %s" preserveAspectRatio="%s" aria-hidden="true" focusable="false">';
    $flags = [
        'en_US' => sprintf($open, '60 30', 'xMidYMid slice')
            . '<path fill="#012169" d="M0 0h60v30H0z"/>'
            . '<path stroke="#fff" stroke-width="6" d="M0 0l60 30M60 0L0 30"/>'
            . '<path fill="#C8102E" d="M0 0l30 15-.9 1.8L-.9 1.8zM60 30L30 15l.9-1.8 30 15zM60 0L30 15l-.9-1.8 30-15zM0 30l30-15 .9 1.8-30 15z"/>'
            . '<path stroke="#fff" stroke-width="10" d="M30 0v30M0 15h60"/>'
            . '<path stroke="#C8102E" stroke-width="6" d="M30 0v30M0 15h60"/>',
        'nl_NL' => sprintf($open, '9 6', 'none')
            . '<path fill="#AE1C28" d="M0 0h9v2H0z"/><path fill="#fff" d="M0 2h9v2H0z"/><path fill="#21468B" d="M0 4h9v2H0z"/>',
        'de_DE' => sprintf($open, '5 3', 'none')
            . '<path fill="#000" d="M0 0h5v1H0z"/><path fill="#DD0000" d="M0 1h5v1H0z"/><path fill="#FFCE00" d="M0 2h5v1H0z"/>',
        'es_ES' => sprintf($open, '3 2', 'none')
            . '<path fill="#AA151B" d="M0 0h3v2H0z"/><path fill="#F1BF00" d="M0 .5h3v1H0z"/>',
        'fr_FR' => sprintf($open, '3 2', 'none')
            . '<path fill="#002395" d="M0 0h1v2H0z"/><path fill="#fff" d="M1 0h1v2H1z"/><path fill="#ED2939" d="M2 0h1v2H2z"/>',
        'pt_PT' => sprintf($open, '30 20', 'none')
            . '<path fill="#006600" d="M0 0h12v20H0z"/><path fill="#FF0000" d="M12 0h18v20H12z"/><circle cx="12" cy="10" r="3.6" fill="#FFCC00"/>',
        'it_IT' => sprintf($open, '3 2', 'none')
            . '<path fill="#009246" d="M0 0h1v2H0z"/><path fill="#fff" d="M1 0h1v2H1z"/><path fill="#CE2B37" d="M2 0h1v2H2z"/>',
    ];

    return ($flags[$locale] ?? sprintf($open, '3 2', 'none') . '<path fill="#d4d4d8" d="M0 0h3v2H0z"/>') . '</svg>';
}
