<?php
/**
 * Where the 360 shows on the product page (presentation plan 9): the
 * Placement tab and the guide's step 4 draw the same cards. NOTHING IS
 * PLACED UNTIL THE OWNER CHOOSES (9.1): a new install shows no 360 on any
 * product page until a card is on. An install from before 0.3.0 keeps the
 * gallery slide it had (optimi_360_spin_upgrade()).
 *
 *   gallery   A. a slide in the classic product gallery (woocommerce_product_thumbnails 19:
 *                the 2nd image, before WooCommerce's own at 20). Can be blocked by a theme.
 *   details   B. in the product details, under the add-to-cart button
 *                (woocommerce_single_product_summary 35). Classic templates only.
 *   below     C. below the product, above the tabs (woocommerce_after_single_product_summary 5).
 *                Classic templates only.
 *   block     D. on a block theme: the block after the product gallery block in the Single
 *                Product template (block.json blockHooks), only while this is chosen.
 *   own       the owner placed the block, the widget or the shortcode themselves (E, F, or D by hand).
 *
 * A, B, C and D are one choice at a time; the block, the widget and the
 * shortcode the owner put somewhere themselves always render (their own
 * placing). The plugin never hides or changes the theme's gallery, and no
 * code names a theme (9, architect decisions 4 and 5).
 *
 * Stored as one option, optimi_360_spin_placement: ['where' => one of the
 * above or '', 'at' => when it was chosen]. A setting of the module (it
 * changes nothing that is sent to Optimi; CLAUDE.md 15), listed for Carlos.
 */

defined('ABSPATH') || exit;

const OPTIMI_360_SPIN_PLACEMENT_OPTION = 'optimi_360_spin_placement';
const OPTIMI_360_SPIN_PLACEMENTS       = ['gallery', 'details', 'below', 'block', 'own'];

function optimi_360_spin_placement_hooks(): void
{
    $where = optimi_360_spin_placement();
    if ($where === 'gallery') {
        add_action('woocommerce_product_thumbnails', 'optimi_360_spin_gallery_slide', 19);
    } elseif ($where === 'details') {
        add_action('woocommerce_single_product_summary', 'optimi_360_spin_place_details', 35);
    } elseif ($where === 'below') {
        add_action('woocommerce_after_single_product_summary', 'optimi_360_spin_place_below', 5);
    }
    // The block's own hook (after the product gallery block) inserts it only while D is chosen.
    add_filter('hooked_block_types', 'optimi_360_spin_hooked_blocks', 10, 4);
    add_action('widgets_init', static function (): void {
        register_widget('Optimi_360_Spin_Widget');
    });
    if (is_admin()) {
        add_action('admin_post_optimi_360_spin_placement', 'optimi_360_spin_placement_action');
    }
}

/** The chosen placement, or '' when none is chosen yet. */
function optimi_360_spin_placement(): string
{
    $p = get_option(OPTIMI_360_SPIN_PLACEMENT_OPTION, []);
    $w = is_array($p) ? (string) ($p['where'] ?? '') : '';

    return in_array($w, OPTIMI_360_SPIN_PLACEMENTS, true) ? $w : '';
}

function optimi_360_spin_placement_set(string $where): void
{
    // A site-wide change, not a per-product event: nothing is purged here. The store check's page-cache row and the
    // Placement tab's "View on my store" tell the owner when an old page is served.
    update_option(OPTIMI_360_SPIN_PLACEMENT_OPTION, ['where' => in_array($where, OPTIMI_360_SPIN_PLACEMENTS, true) ? $where : '', 'at' => time()], true);
}

/** The block theme's Single Product template inserts the block after the gallery only while D is chosen. */
function optimi_360_spin_hooked_blocks($types, $position = '', $anchor = '', $context = null)
{
    if (!is_array($types) || optimi_360_spin_placement() === 'block') {
        return $types;
    }

    return array_values(array_filter($types, static fn ($t): bool => $t !== 'optimi-360-spin/viewer'));
}

function optimi_360_spin_place_details(): void
{
    global $product;
    if ($product instanceof WC_Product) {
        echo wp_kses(optimi_360_spin_viewer_html($product->get_id(), 'details'), optimi_360_spin_kses_allowed());
    }
}

function optimi_360_spin_place_below(): void
{
    global $product;
    if ($product instanceof WC_Product) {
        echo wp_kses(optimi_360_spin_viewer_html($product->get_id(), 'below'), optimi_360_spin_kses_allowed());
    }
}

/** Is the theme a block theme (its Single Product template is blocks)? */
function optimi_360_spin_block_theme(): bool
{
    return function_exists('wp_is_block_theme') && wp_is_block_theme();
}

/** Is a page builder active that usually draws the product page itself? Never named on screen. */
function optimi_360_spin_builder_active(): bool
{
    $active = (array) get_option('active_plugins', []);
    foreach (['elementor-pro/elementor-pro.php', 'bb-theme-builder/bb-theme-builder.php', 'oxygen/functions.php', 'divi-builder/divi-builder.php'] as $plugin) {
        if (in_array($plugin, $active, true)) {
            return true;
        }
    }

    return in_array(get_template(), ['Divi', 'bricks'], true);
}

/** Where the 360 shows, in one sentence: the guide's tick and the product box ("Shown below the product, above the tabs."). */
function optimi_360_spin_placement_where(?string $where = null): string
{
    switch ($where ?? optimi_360_spin_placement()) {
        case 'gallery':
            return __('Shown as a slide in the product gallery.', 'optimi-360-spin');
        case 'details':
            return __('Shown in the product details, under the add-to-cart button.', 'optimi-360-spin');
        case 'below':
            return __('Shown below the product, above the tabs.', 'optimi-360-spin');
        case 'block':
            return __('Shown after the product gallery of your block theme.', 'optimi-360-spin');
        case 'own':
            return __('Shown where you put the block, the widget or the shortcode.', 'optimi-360-spin');
    }

    return __('Not placed yet. Nothing shows on your store until you choose where.', 'optimi-360-spin');
}

/** The cards in the order they are offered: the recommended one first. [key => [title, where, label, always]] */
function optimi_360_spin_placement_cards(): array
{
    $block = optimi_360_spin_block_theme();
    $cards = [
        'gallery' => [__('A slide in the gallery', 'optimi-360-spin'), __('The 2nd image of your product gallery. Shoppers swipe or click to it.', 'optimi-360-spin'),
            __('Can be blocked by your theme. A theme with its own gallery may not show it; the store check tells you.', 'optimi-360-spin'), false],
        'details' => [__('In the product details', 'optimi-360-spin'), __('Under the add-to-cart button, above the product details.', 'optimi-360-spin'),
            __('Works on most classic themes. Not shown when your product page is built with a page builder or with blocks: use the block or the shortcode.', 'optimi-360-spin'), false],
        'below'   => [__('Below the product', 'optimi-360-spin'), __('Full width, under the gallery and the details, above the tabs.', 'optimi-360-spin'),
            __('Works on most classic themes. Not shown when your product page is built with a page builder or with blocks: use the block or the shortcode.', 'optimi-360-spin'), false],
        'block'   => [__('A block', 'optimi-360-spin'), $block ? __('After the product gallery in your product template. Or anywhere you put the block in the site editor.', 'optimi-360-spin')
            : __('In any page or post you edit with blocks: the block "Optimi 360 Spin view".', 'optimi-360-spin'),
            __('Always works on a block theme.', 'optimi-360-spin'), true],
        'widget'  => [__('A widget', 'optimi-360-spin'), __('In a sidebar or footer, on the product page.', 'optimi-360-spin'),
            $block ? __('Not on a block theme: it has no widget areas. Use the block.', 'optimi-360-spin')
                : __('Always works on themes with a sidebar or footer area. Not the best spot for a product.', 'optimi-360-spin'), !$block],
        'code'    => [__('A shortcode', 'optimi-360-spin'), __('Anywhere: a product\'s description, a page, a page builder\'s text block.', 'optimi-360-spin'),
            __('Always works.', 'optimi-360-spin'), true],
    ];
    $first = optimi_360_spin_builder_active() ? 'code' : ($block ? 'block' : 'below');

    return [$first => $cards[$first]] + $cards;
}

/** The sentence that says why the first card is first. */
function optimi_360_spin_placement_why(string $first): string
{
    if ($first === 'code') {
        return __('Your product page is built with a page builder. Paste the shortcode where you want the 360.', 'optimi-360-spin');
    }
    if ($first === 'block') {
        return __('Recommended for your theme: it is a block theme, and the block goes right after the product gallery.', 'optimi-360-spin');
    }

    return __('Recommended for your theme: works without touching your gallery.', 'optimi-360-spin');
}

/** A small drawing of a product page with the 360's place marked in colour. */
function optimi_360_spin_placement_drawing(string $card): string
{
    $mark = [
        'gallery' => '<rect x="10" y="22" width="56" height="44" rx="3" class="m"/><rect x="10" y="70" width="12" height="8" rx="1" class="g"/><rect x="25" y="70" width="12" height="8" rx="1" class="m"/>',
        'details' => '<rect x="10" y="22" width="56" height="56" rx="3" class="g"/><rect x="74" y="52" width="46" height="26" rx="3" class="m"/>',
        'below'   => '<rect x="10" y="22" width="56" height="44" rx="3" class="g"/><rect x="10" y="72" width="110" height="20" rx="3" class="m"/>',
        'block'   => '<rect x="10" y="22" width="56" height="34" rx="3" class="g"/><rect x="10" y="60" width="56" height="32" rx="3" class="m"/>',
        'widget'  => '<rect x="10" y="22" width="56" height="44" rx="3" class="g"/><rect x="100" y="22" width="20" height="30" rx="2" class="m"/>',
        'code'    => '<rect x="10" y="22" width="56" height="44" rx="3" class="g"/><rect x="10" y="72" width="70" height="20" rx="3" class="m"/><path d="M14 82h14M32 82h10" class="t"/>',
    ][$card] ?? '';
    $text = $card === 'widget'
        ? '<rect x="72" y="22" width="24" height="6" rx="2" class="t2"/><rect x="72" y="32" width="18" height="4" rx="2" class="t2"/><rect x="72" y="40" width="22" height="8" rx="2" class="b"/>'
        : '<rect x="74" y="22" width="40" height="6" rx="2" class="t2"/><rect x="74" y="32" width="28" height="4" rx="2" class="t2"/><rect x="74" y="40" width="34" height="8" rx="2" class="b"/>';

    return '<svg class="optimi-place-art" viewBox="0 0 130 100" aria-hidden="true" focusable="false"><rect x="1" y="1" width="128" height="98" rx="6" class="f"/><rect x="1" y="1" width="128" height="12" rx="6" class="h"/>'
        . $text . $mark . '</svg>';
}

/** One small form with one placement button. */
function optimi_360_spin_placement_button(string $do, string $where, string $label, string $class, string $back): void
{
    ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="optimi-inline-form">
        <?php wp_nonce_field('optimi_360_spin_placement'); ?>
        <input type="hidden" name="action" value="optimi_360_spin_placement">
        <input type="hidden" name="do" value="<?php echo esc_attr($do); ?>">
        <input type="hidden" name="where" value="<?php echo esc_attr($where); ?>">
        <input type="hidden" name="back" value="<?php echo esc_attr($back); ?>">
        <button type="submit" class="<?php echo esc_attr($class); ?>"><?php echo esc_html($label); ?></button>
    </form>
    <?php
}

/** Use this placement / Remove / I placed it myself. Back to the tab or the guide step the press came from. */
function optimi_360_spin_placement_action(): void
{
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Only an administrator can do this.', 'optimi-360-spin'));
    }
    check_admin_referer('optimi_360_spin_placement');
    $do    = isset($_POST['do']) ? sanitize_key(wp_unslash((string) $_POST['do'])) : '';
    $where = isset($_POST['where']) ? sanitize_key(wp_unslash((string) $_POST['where'])) : '';
    $back  = isset($_POST['back']) ? sanitize_key(wp_unslash((string) $_POST['back'])) : 'placement';
    if ($do === 'use' && in_array($where, OPTIMI_360_SPIN_PLACEMENTS, true)) {
        optimi_360_spin_placement_set($where);
    } elseif ($do === 'remove') {
        optimi_360_spin_placement_set('');
    }
    $url = $back === 'guide' ? optimi_360_spin_tab_url('guide', ['step' => 'place', 'placed' => $do]) : optimi_360_spin_tab_url('placement', ['placed' => $do]);
    wp_safe_redirect($url);
    exit;
}

/** A product of the store that shows its 360 now, for "View on my store"; '' when none. */
function optimi_360_spin_view_url(): string
{
    foreach (optimi_360_spin_products_by('live', 1) as $id) {
        $url = get_permalink((int) $id);
        if (is_string($url) && $url !== '') {
            return $url;
        }
    }

    return '';
}

/** The cards. $back: 'placement' (the tab) or 'guide' (step 4). */
function optimi_360_spin_render_placement(string $back): void
{
    $where  = optimi_360_spin_placement();
    $cards  = optimi_360_spin_placement_cards();
    $first  = (string) array_key_first($cards);
    $view   = optimi_360_spin_view_url();
    $live   = optimi_360_spin_counts()['live'];
    $block  = optimi_360_spin_block_theme();
    $exclusive = ['gallery', 'details', 'below', 'block'];
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only: which press just happened.
    $placed = isset($_GET['placed']) ? sanitize_key(wp_unslash((string) $_GET['placed'])) : '';
    ?>
    <div class="optimi-card">
        <?php if ($back !== 'guide') : ?>
            <h2><?php esc_html_e('Where does the 360 show?', 'optimi-360-spin'); ?></h2>
            <p class="optimi-under"><?php esc_html_e('Nothing shows until you choose. Three places always work; three depend on your theme, and we say which.', 'optimi-360-spin'); ?></p>
        <?php else : ?>
            <p class="optimi-under"><?php esc_html_e('Three places always work; three depend on your theme, and we say which.', 'optimi-360-spin'); ?></p>
        <?php endif; ?>
        <?php if ($placed === 'use' && $where !== '') : ?>
            <p class="optimi-inline-result is-good" role="status"><span aria-hidden="true">&#10003;</span> <?php echo esc_html(optimi_360_spin_placement_where($where)); ?>
                <?php if ($view !== '') : ?><a href="<?php echo esc_url($view); ?>" target="_blank" rel="noopener"><?php esc_html_e('View on my store', 'optimi-360-spin'); ?><span class="optimi-sr"> <?php esc_html_e('(opens in a new tab)', 'optimi-360-spin'); ?></span></a><?php endif; ?></p>
        <?php elseif ($placed === 'remove') : ?>
            <p class="optimi-inline-result" role="status"><?php esc_html_e('Removed. The 360 no longer shows there. Nothing of your theme was changed.', 'optimi-360-spin'); ?></p>
        <?php endif; ?>
        <div class="optimi-places">
            <?php foreach ($cards as $key => [$title, $line, $label, $always]) :
                $on     = $key === $where;
                $choose = in_array($key, $exclusive, true) && ($key !== 'block' || $block);
                ?>
                <div class="optimi-place<?php echo $on ? ' is-on' : ''; ?><?php echo $key === $first ? ' is-first' : ''; ?>">
                    <?php echo wp_kses(optimi_360_spin_placement_drawing($key), optimi_360_spin_kses_allowed()); ?>
                    <div class="optimi-place-t">
                        <?php if ($key === $first) : ?><p class="optimi-place-rec"><?php esc_html_e('Recommended for your theme', 'optimi-360-spin'); ?></p><?php endif; ?>
                        <h3><?php echo esc_html($title); ?><?php if ($on) : ?> <span class="optimi-chip is-good"><span aria-hidden="true">&#10003;</span> <?php esc_html_e('On', 'optimi-360-spin'); ?></span><?php endif; ?></h3>
                        <p><?php echo esc_html($line); ?></p>
                        <p class="optimi-place-label<?php echo $always ? ' is-always' : ''; ?>"><?php echo esc_html($label); ?></p>
                        <?php if ($key === $first) : ?><p class="optimi-place-why"><?php echo esc_html(optimi_360_spin_placement_why($first)); ?></p><?php endif; ?>
                        <div class="optimi-button-row">
                            <?php if ($on && $key !== 'own') : ?>
                                <?php if ($view !== '') : ?>
                                    <a class="button" href="<?php echo esc_url($view); ?>" target="_blank" rel="noopener"><?php esc_html_e('View on my store', 'optimi-360-spin'); ?><span class="optimi-sr"> <?php esc_html_e('(opens in a new tab)', 'optimi-360-spin'); ?></span></a>
                                <?php endif; ?>
                                <?php optimi_360_spin_placement_button('remove', $key, __('Remove', 'optimi-360-spin'), 'button optimi-btn-quiet', $back); ?>
                            <?php elseif ($choose) : ?>
                                <?php optimi_360_spin_placement_button('use', $key, __('Use this placement', 'optimi-360-spin'), $key === $first && $where === '' ? 'button button-primary' : 'button', $back); ?>
                            <?php endif; ?>
                            <?php if ($key === 'block') : ?>
                                <?php if ($block) : ?>
                                    <a class="button optimi-btn-quiet" href="<?php echo esc_url(admin_url('site-editor.php?postType=wp_template')); ?>"><?php esc_html_e('Open the site editor', 'optimi-360-spin'); ?></a>
                                <?php endif; ?>
                            <?php elseif ($key === 'widget' && !$block) : ?>
                                <a class="button optimi-btn-quiet" href="<?php echo esc_url(admin_url('widgets.php')); ?>"><?php esc_html_e('Open Widgets', 'optimi-360-spin'); ?></a>
                            <?php elseif ($key === 'code') : ?>
                                <span class="optimi-copy"><code class="optimi-code" id="optimi-360-spin-shortcode-<?php echo esc_attr($back); ?>">[optimi_360_spin]</code>
                                    <button type="button" class="button optimi-btn-quiet" data-optimi-copy="optimi-360-spin-shortcode-<?php echo esc_attr($back); ?>" data-optimi-copied="<?php esc_attr_e('Copied', 'optimi-360-spin'); ?>"><?php esc_html_e('Copy', 'optimi-360-spin'); ?></button></span>
                            <?php endif; ?>
                            <?php if (in_array($key, ['block', 'widget', 'code'], true) && $where === '' && !($key === 'widget' && $block)) : ?>
                                <?php optimi_360_spin_placement_button('use', 'own', __('I placed it myself', 'optimi-360-spin'), 'button optimi-btn-quiet', $back); ?>
                            <?php endif; ?>
                        </div>
                        <?php if ($key === 'block' && !$block) : ?>
                            <details class="optimi-fold"><summary><?php esc_html_e('Show me how', 'optimi-360-spin'); ?></summary>
                                <ol class="optimi-fold-body optimi-how">
                                    <li><?php esc_html_e('Open the page, post or product description where you want the 360, in the block editor.', 'optimi-360-spin'); ?></li>
                                    <li><?php esc_html_e('Add the block "Optimi 360 Spin view". On a product it shows that product\'s 360; elsewhere, choose the product in the block\'s settings.', 'optimi-360-spin'); ?></li>
                                    <li><?php esc_html_e('Save. The 360 shows once the product has one in use.', 'optimi-360-spin'); ?></li>
                                </ol></details>
                        <?php endif; ?>
                        <?php if ($key === 'code') : ?>
                            <p class="optimi-under"><?php esc_html_e('On a product page it shows that product. Anywhere else, name the product:', 'optimi-360-spin'); ?> <code class="optimi-code">[optimi_360_spin id="123"]</code>.
                                <?php esc_html_e('Remove the shortcode before you deactivate the plugin. Otherwise WordPress shows it as text.', 'optimi-360-spin'); ?></p>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if ($where === 'own') : ?>
            <p class="optimi-under"><?php echo esc_html(optimi_360_spin_placement_where('own')); ?>
                <?php optimi_360_spin_placement_button('remove', 'own', __('Choose again', 'optimi-360-spin'), 'button-link', $back); ?></p>
        <?php endif; ?>
        <?php if ($where !== '') : ?>
            <p class="optimi-under optimi-place-count"><?php
                $only = __('A 360 shows only on products where you pressed Use this 360.', 'optimi-360-spin');
                /* translators: %s: number of products whose 360 is in use and shown */
                $shown = sprintf(_n('%s product shows one now.', '%s products show one now.', $live, 'optimi-360-spin'), optimi_360_spin_number($live));
                echo esc_html($only . ' ' . $shown); ?></p>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * Placement E: the widget "Optimi 360 Spin view". On a product page it shows that
 * product's 360; anywhere else nothing (a widget has no product of its own).
 */
class Optimi_360_Spin_Widget extends WP_Widget
{
    public function __construct()
    {
        parent::__construct('optimi_360_spin', __('Optimi 360 Spin view', 'optimi-360-spin'), [
            'description' => __('The 360 of the product on the page. Shows nothing on other pages.', 'optimi-360-spin'),
            'customize_selective_refresh' => true,
        ]);
    }

    public function widget($args, $instance): void
    {
        if (!is_singular('product')) {
            return;
        }
        $html = optimi_360_spin_viewer_html((int) get_queried_object_id(), 'widget');
        if ($html === '') {
            return;
        }
        $title = is_array($instance) && isset($instance['title']) ? (string) $instance['title'] : '';
        echo wp_kses_post($args['before_widget'] ?? '');
        if ($title !== '') {
            echo wp_kses_post($args['before_title'] ?? '') . esc_html($title) . wp_kses_post($args['after_title'] ?? '');
        }
        echo wp_kses($html, optimi_360_spin_kses_allowed());
        echo wp_kses_post($args['after_widget'] ?? '');
    }

    public function form($instance): string
    {
        $title = is_array($instance) && isset($instance['title']) ? (string) $instance['title'] : '';
        ?>
        <p><label for="<?php echo esc_attr($this->get_field_id('title')); ?>"><?php esc_html_e('Title (optional)', 'optimi-360-spin'); ?></label>
            <input class="widefat" type="text" id="<?php echo esc_attr($this->get_field_id('title')); ?>" name="<?php echo esc_attr($this->get_field_name('title')); ?>" value="<?php echo esc_attr($title); ?>"></p>
        <p class="description"><?php esc_html_e('Shows the 360 of the product on the page, once it has one in use.', 'optimi-360-spin'); ?></p>
        <?php

        return '';
    }

    public function update($new, $old): array
    {
        return ['title' => sanitize_text_field((string) ($new['title'] ?? ''))];
    }
}
