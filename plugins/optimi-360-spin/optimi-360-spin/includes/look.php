<?php
/**
 * The Look tab (presentation plan 10): what the owner adjusts so the 360 fits
 * the store - its width on the product page, the background behind it, the
 * buttons light or dark, one accent colour, round or square corners, and the
 * disclosure note - with a live preview and defaults that look good
 * untouched. Everything here is done by the plugin on the store itself and
 * is free on every plan (CLAUDE.md 15); nothing of it is sent to Optimi.
 *
 * Stored as one option, optimi_360_spin_look (the note stays in
 * optimi_360_spin_settings['note'], where 0.2.0 kept it). Printed once per
 * page that carries a viewer, as a few custom properties on our own classes,
 * attached to viewer.css with wp_add_inline_style() (no style attributes, no
 * inline script). With nothing saved nothing is printed: the viewer's own
 * defaults are the look.
 */

defined('ABSPATH') || exit;

const OPTIMI_360_SPIN_LOOK_OPTION = 'optimi_360_spin_look';
const OPTIMI_360_SPIN_LOOK_WIDTHS = ['fit', '480', '640', '960'];
const OPTIMI_360_SPIN_INK         = '#1d2327';   // the viewer's own default ink (assets/viewer.css)

function optimi_360_spin_look_hooks(): void
{
    add_action('admin_post_optimi_360_spin_look', 'optimi_360_spin_look_action');
}

/** The look with every key present; 'saved_at' 0 and 'how' '' until the owner saved it once. */
function optimi_360_spin_look(): array
{
    $l = get_option(OPTIMI_360_SPIN_LOOK_OPTION, []);
    $l = is_array($l) ? $l : [];
    $hex = static fn ($v, string $d): string => is_string($v) && preg_match('/^#[0-9a-f]{6}$/i', $v) === 1 ? strtolower($v) : $d;

    return [
        'width'      => in_array($l['width'] ?? null, OPTIMI_360_SPIN_LOOK_WIDTHS, true) ? $l['width'] : 'fit',
        'background' => in_array($l['background'] ?? null, ['none', 'white', 'color'], true) ? $l['background'] : 'none',
        'bg_color'   => $hex($l['bg_color'] ?? null, '#ffffff'),
        'buttons'    => in_array($l['buttons'] ?? null, ['light', 'dark'], true) ? $l['buttons'] : 'light',
        'accent'     => $hex($l['accent'] ?? null, OPTIMI_360_SPIN_INK),
        'corners'    => in_array($l['corners'] ?? null, ['round', 'square'], true) ? $l['corners'] : 'round',
        'saved_at'   => (int) ($l['saved_at'] ?? 0),
        'how'        => in_array($l['how'] ?? null, ['match', 'hand', 'asis'], true) ? $l['how'] : '',
    ];
}

/** Relative luminance and contrast (WCAG 2), for the text colour on the accent and the contrast guard. */
function optimi_360_spin_luminance(string $hex): float
{
    $c = array_map(static function (string $p): float {
        $v = hexdec($p) / 255;

        return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
    }, str_split(ltrim($hex, '#'), 2));

    return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
}

function optimi_360_spin_contrast(string $a, string $b): float
{
    $x = optimi_360_spin_luminance($a);
    $y = optimi_360_spin_luminance($b);

    return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
}

/** The custom properties of a look, or '' for the untouched defaults. */
function optimi_360_spin_look_css(?array $look = null): string
{
    $look ??= optimi_360_spin_look();
    if ($look['saved_at'] === 0 || $look['how'] === 'asis') {
        return '';
    }
    $vars = [];
    if ($look['buttons'] === 'dark') {
        $vars['--optimi-360-spin-ink']    = '#ffffff';
        $vars['--optimi-360-spin-ink-fg'] = OPTIMI_360_SPIN_INK;
        $vars['--optimi-360-spin-paper']  = 'rgba(29, 35, 39, .88)';
        $vars['--optimi-360-spin-ring']   = $look['accent'];
    } else {
        $vars['--optimi-360-spin-ink']    = $look['accent'];
        $vars['--optimi-360-spin-ink-fg'] = optimi_360_spin_contrast($look['accent'], '#ffffff') >= 3 ? '#ffffff' : OPTIMI_360_SPIN_INK;
        $vars['--optimi-360-spin-ring']   = $look['accent'];
        $vars['--optimi-360-spin-focus']  = $look['accent'];
    }
    if ($look['corners'] === 'square') {
        $vars['--optimi-360-spin-radius'] = '4px';
    }
    $css = '.optimi-360-spin-viewer,.optimi-360-spin-modal{';
    foreach ($vars as $k => $v) {
        $css .= $k . ':' . $v . ';';
    }
    $css .= '}';
    if ($look['background'] !== 'none') {
        $css .= '.optimi-360-spin-viewer{background:' . ($look['background'] === 'white' ? '#ffffff' : $look['bg_color']) . ';}';
    }
    if ($look['width'] !== 'fit') {
        // A gallery slide keeps the gallery's width; every other place gets the owner's.
        $css .= '.optimi-360-spin-viewer:not(.optimi-360-spin-viewer--slide):not(.optimi-360-spin-viewer--preview){max-width:' . (int) $look['width'] . 'px;margin-left:auto;margin-right:auto;}';
    }

    return $css;
}

/**
 * What "Match my site" sets, read from the theme: its accent (a block theme's
 * palette, a classic theme's accent setting) and its page background. Only
 * colours that are really there; the rest stays as it is.
 */
function optimi_360_spin_look_match(): array
{
    $hex   = static fn ($v): ?string => is_string($v) && preg_match('/^#?([0-9a-f]{6})$/i', trim($v), $m) === 1 ? '#' . strtolower($m[1]) : null;
    // The accent colours the viewer's pill text and icons on a white pill: a theme colour under 3:1 there (Twenty
    // Twenty-Five's yellow accent-1 is 1.2:1) is passed over for the next one, so one press never makes it unreadable.
    $readable = static fn (?string $c): ?string => $c !== null && optimi_360_spin_contrast($c, '#ffffff') >= 3 ? $c : null;
    $out   = ['accent' => null, 'page' => null];
    if (function_exists('wp_get_global_settings')) {
        $palette = wp_get_global_settings(['color', 'palette', 'theme']);
        foreach (['primary', 'accent', 'accent-1', 'vivid-cyan-blue', 'contrast'] as $slug) {
            foreach (is_array($palette) ? $palette : [] as $c) {
                if (is_array($c) && ($c['slug'] ?? '') === $slug && $out['accent'] === null) {
                    $out['accent'] = $readable($hex($c['color'] ?? null));
                }
            }
        }
    }
    if (function_exists('wp_get_global_styles')) {
        $bg = wp_get_global_styles(['color', 'background']);
        if (is_string($bg) && str_starts_with($bg, 'var:preset|color|') && function_exists('wp_get_global_settings')) {
            $slug = substr($bg, strlen('var:preset|color|'));
            foreach ((array) wp_get_global_settings(['color', 'palette', 'theme']) as $c) {
                if (is_array($c) && ($c['slug'] ?? '') === $slug) {
                    $bg = $c['color'] ?? null;
                }
            }
        }
        $out['page'] = $hex($bg);
    }
    foreach (['accent_color', 'primary_color', 'storefront_accent_color', 'link_color'] as $mod) {
        if ($out['accent'] === null) {
            $out['accent'] = $readable($hex(get_theme_mod($mod)));
        }
    }
    if ($out['page'] === null) {
        $out['page'] = $hex(get_theme_mod('background_color'));
    }

    return $out;
}

/** Save: the look and the note together; or "It looks good as it is" (the guide's tick, nothing changed). */
function optimi_360_spin_look_action(): void
{
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Only an administrator can do this.', 'optimi-360-spin'));
    }
    check_admin_referer('optimi_360_spin_look');
    $back = isset($_POST['back']) ? sanitize_key(wp_unslash((string) $_POST['back'])) : 'look';
    $do   = isset($_POST['do']) ? sanitize_key(wp_unslash((string) $_POST['do'])) : 'save';
    $look = optimi_360_spin_look();
    if ($do === 'asis') {
        $look['how']      = 'asis';
        $look['saved_at'] = $look['saved_at'] ?: time();
        update_option(OPTIMI_360_SPIN_LOOK_OPTION, $look, true);
        optimi_360_spin_guide_mark('look');
    } elseif ($do === 'reset') {
        delete_option(OPTIMI_360_SPIN_LOOK_OPTION);
    } else {
        $in = isset($_POST['look']) && is_array($_POST['look']) ? map_deep(wp_unslash($_POST['look']), 'sanitize_text_field') : [];
        $look = [
            'width'      => (string) ($in['width'] ?? 'fit'),
            'background' => (string) ($in['background'] ?? 'none'),
            'bg_color'   => (string) ($in['bg_color'] ?? '#ffffff'),
            'buttons'    => (string) ($in['buttons'] ?? 'light'),
            'accent'     => (string) ($in['accent'] ?? OPTIMI_360_SPIN_INK),
            'corners'    => (string) ($in['corners'] ?? 'round'),
            'saved_at'   => time(),
            'how'        => ($in['how'] ?? '') === 'match' ? 'match' : 'hand',
        ];
        update_option(OPTIMI_360_SPIN_LOOK_OPTION, $look, true);
        $look = optimi_360_spin_look();   // read back through the checks
        update_option(OPTIMI_360_SPIN_LOOK_OPTION, $look, true);
        $settings         = get_option('optimi_360_spin_settings', []);
        $settings         = is_array($settings) ? $settings : [];
        $settings['note'] = !empty($_POST['note']);
        update_option('optimi_360_spin_settings', $settings);
        optimi_360_spin_guide_mark('look');
        // A site-wide change: nothing is purged per product (the store check's page-cache row tells the owner).
    }
    wp_safe_redirect($back === 'guide' ? optimi_360_spin_tab_url('guide', ['step' => 'look', 'saved' => $do]) : optimi_360_spin_tab_url('look', ['saved' => $do]));
    exit;
}

/** The guide's tick for step 5. */
function optimi_360_spin_look_line(): string
{
    $look = optimi_360_spin_look();
    if ($look['how'] === 'match') {
        return __('Matched to your store.', 'optimi-360-spin');
    }
    if ($look['how'] === 'asis') {
        return __('Left as it comes. It looks good that way.', 'optimi-360-spin');
    }

    return __('Your own look.', 'optimi-360-spin');
}

/** The preview: the owner's own 360 when there is one, else our sample. [html, is_sample] */
function optimi_360_spin_look_preview(): array
{
    foreach (optimi_360_spin_products_by('live', 1) as $id) {
        $live = optimi_360_spin_live((int) $id);
        if ($live !== null) {
            $html = optimi_360_spin_viewer_html((int) $id, 'preview', ['path' => $live['path'], 'viewer' => $live['viewer']]);
            if ($html !== '') {
                return [$html, false];
            }
        }
    }
    foreach (optimi_360_spin_products_by('wait', 1) as $id) {
        $results = optimi_360_spin_results((int) $id);
        if ($results !== []) {
            $html = optimi_360_spin_viewer_html((int) $id, 'preview', ['path' => $results[0]['path'], 'viewer' => $results[0]['viewer']]);
            if ($html !== '') {
                return [$html, false];
            }
        }
    }

    return [optimi_360_spin_sample_viewer_html(), true];
}

/** The Look screen. $back: 'look' (the tab) or 'guide' (step 5). */
function optimi_360_spin_render_look(string $back): void
{
    $look     = optimi_360_spin_look();
    $note     = optimi_360_spin_settings()['note'];
    $match    = optimi_360_spin_look_match();
    [$preview, $sample] = optimi_360_spin_look_preview();
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only: which press just happened.
    $saved    = isset($_GET['saved']) ? sanitize_key(wp_unslash((string) $_GET['saved'])) : '';
    $widths   = ['fit' => __('Fill the space', 'optimi-360-spin'), '480' => '480 px', '640' => '640 px', '960' => '960 px'];
    $radio    = static function (string $name, string $value, string $current, string $label): void {
        echo '<label class="optimi-seg-opt"><input type="radio" name="look[' . esc_attr($name) . ']" value="' . esc_attr($value) . '"' . checked($current, $value, false) . '> <span>' . esc_html($label) . '</span></label>';
    };
    ?>
    <div class="optimi-card optimi-look" data-optimi-look data-match="<?php echo esc_attr((string) wp_json_encode($match)); ?>"
         data-ink="<?php echo esc_attr(OPTIMI_360_SPIN_INK); ?>">
        <div class="optimi-card-h">
            <h2><?php echo $back === 'guide' ? esc_html__('Preview and controls', 'optimi-360-spin') : esc_html__('Make it look like your store.', 'optimi-360-spin'); ?></h2>
            <?php if ($match['accent'] !== null || $match['page'] !== null) : ?>
                <button type="button" class="button" data-optimi-match><?php esc_html_e('Match my store', 'optimi-360-spin'); ?></button>
            <?php endif; ?>
        </div>
        <?php if ($saved === 'save') : ?>
            <p class="optimi-inline-result is-good" role="status"><span aria-hidden="true">&#10003;</span> <?php esc_html_e('Saved. Your product pages show the new look.', 'optimi-360-spin'); ?></p>
        <?php elseif ($saved === 'reset') : ?>
            <p class="optimi-inline-result" role="status"><?php esc_html_e('Back to how the 360 looks out of the box.', 'optimi-360-spin'); ?></p>
        <?php endif; ?>
        <p class="optimi-under"><?php esc_html_e('The preview changes as you choose. Nothing changes on your store until you press Save.', 'optimi-360-spin'); ?></p>
        <p class="optimi-under optimi-look-matched" data-optimi-matched hidden><?php esc_html_e('We took the colors from your theme. Look at the preview, then press Save.', 'optimi-360-spin'); ?></p>
        <div class="optimi-look-grid">
            <div class="optimi-look-preview">
                <div class="optimi-seg" role="group" aria-label="<?php esc_attr_e('Preview', 'optimi-360-spin'); ?>">
                    <button type="button" class="button button-small" data-optimi-device="desktop" aria-pressed="true"><?php esc_html_e('Desktop', 'optimi-360-spin'); ?></button>
                    <button type="button" class="button button-small" data-optimi-device="phone" aria-pressed="false"><?php esc_html_e('Phone', 'optimi-360-spin'); ?></button>
                    <button type="button" class="button button-small" data-optimi-page="light" aria-pressed="true"><?php esc_html_e('Light page', 'optimi-360-spin'); ?></button>
                    <button type="button" class="button button-small" data-optimi-page="dark" aria-pressed="false"><?php esc_html_e('Dark page', 'optimi-360-spin'); ?></button>
                </div>
                <div class="optimi-look-stage is-light" data-optimi-stage>
                    <div class="optimi-look-frame" data-optimi-frame><?php echo wp_kses($preview, optimi_360_spin_kses_allowed()); ?>
                        <p class="optimi-360-spin__note optimi-look-note" data-optimi-note<?php echo $note ? '' : ' hidden'; ?>><?php
                            /* translators: the note under the 360° view on the product page, read by shoppers */
                            esc_html_e('360° view created from this product\'s photos', 'optimi-360-spin'); ?></p></div>
                </div>
                <?php if ($sample) : ?>
                    <p class="optimi-under"><?php esc_html_e('This is our sample product. Yours shows here once you have a 360.', 'optimi-360-spin'); ?></p>
                <?php endif; ?>
            </div>
            <form class="optimi-look-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('optimi_360_spin_look'); ?>
                <input type="hidden" name="action" value="optimi_360_spin_look">
                <input type="hidden" name="back" value="<?php echo esc_attr($back); ?>">
                <input type="hidden" name="look[how]" value="hand" data-optimi-how>
                <fieldset><legend><?php esc_html_e('Width on the product page', 'optimi-360-spin'); ?></legend>
                    <div class="optimi-seg-row"><?php foreach ($widths as $v => $label) { $radio('width', $v, $look['width'], $label); } ?></div>
                    <p class="optimi-help"><?php esc_html_e('Fill the space uses the full width of the place you chose. A slide in the gallery always takes the gallery\'s size.', 'optimi-360-spin'); ?></p>
                </fieldset>
                <fieldset><legend><?php esc_html_e('Background behind the 360', 'optimi-360-spin'); ?></legend>
                    <div class="optimi-seg-row"><?php
                        $radio('background', 'none', $look['background'], __('Transparent', 'optimi-360-spin'));
                        $radio('background', 'white', $look['background'], __('White', 'optimi-360-spin'));
                        $radio('background', 'color', $look['background'], __('A color', 'optimi-360-spin')); ?>
                        <label class="optimi-color"><span class="optimi-sr"><?php esc_html_e('Background color', 'optimi-360-spin'); ?></span><input type="color" name="look[bg_color]" value="<?php echo esc_attr($look['bg_color']); ?>"></label></div>
                </fieldset>
                <fieldset><legend><?php esc_html_e('Buttons', 'optimi-360-spin'); ?></legend>
                    <div class="optimi-seg-row"><?php
                        $radio('buttons', 'light', $look['buttons'], __('Light', 'optimi-360-spin'));
                        $radio('buttons', 'dark', $look['buttons'], __('Dark', 'optimi-360-spin')); ?></div>
                    <p class="optimi-help"><?php esc_html_e('The round buttons on the 360: turn left, turn right, full screen.', 'optimi-360-spin'); ?></p>
                </fieldset>
                <fieldset><legend><?php esc_html_e('Accent color', 'optimi-360-spin'); ?></legend>
                    <div class="optimi-seg-row"><label class="optimi-color"><span class="optimi-sr"><?php esc_html_e('Accent color', 'optimi-360-spin'); ?></span><input type="color" name="look[accent]" value="<?php echo esc_attr($look['accent']); ?>"></label>
                        <code class="optimi-code" data-optimi-accent-hex><?php echo esc_html($look['accent']); ?></code></div>
                    <p class="optimi-help"><?php esc_html_e('The icons on light buttons, the active 360, and the focus ring.', 'optimi-360-spin'); ?></p>
                    <p class="optimi-guard" data-optimi-guard hidden><span data-optimi-guard-text><?php esc_html_e('Hard to see on these buttons.', 'optimi-360-spin'); ?></span>
                        <button type="button" class="button-link" data-optimi-guard-fix><?php
                            /* translators: %s: a color, "#1d2327" */
                            echo esc_html(sprintf(__('Use %s', 'optimi-360-spin'), OPTIMI_360_SPIN_INK)); ?></button></p>
                </fieldset>
                <fieldset><legend><?php esc_html_e('Corners of the buttons', 'optimi-360-spin'); ?></legend>
                    <div class="optimi-seg-row"><?php
                        $radio('corners', 'round', $look['corners'], __('Round', 'optimi-360-spin'));
                        $radio('corners', 'square', $look['corners'], __('Square', 'optimi-360-spin')); ?></div>
                </fieldset>
                <fieldset><legend><?php esc_html_e('The note under the 360', 'optimi-360-spin'); ?></legend>
                    <label class="optimi-check"><input type="checkbox" name="note" value="1" <?php checked($note); ?> data-optimi-note-box>
                        <span><?php
                            printf(
                                /* translators: %s: the note shoppers read under the 360 */
                                esc_html__('Show "%s" under the 360', 'optimi-360-spin'),
                                /* translators: the note under the 360° view on the product page, read by shoppers */
                                esc_html__('360° view created from this product\'s photos', 'optimi-360-spin')
                            ); ?>
                            <span class="optimi-help"><?php esc_html_e('On unless you switch it off. When this is off, shoppers no longer see that this view was created from your photos. Every frame still carries its machine-readable "generated" mark.', 'optimi-360-spin'); ?></span></span></label>
                </fieldset>
                <div class="optimi-button-row">
                    <button type="submit" class="button button-primary" name="do" value="save"><?php esc_html_e('Save', 'optimi-360-spin'); ?></button>
                    <?php if ($look['saved_at'] > 0) : ?>
                        <button type="submit" class="button optimi-btn-quiet" name="do" value="reset"><?php esc_html_e('Start over', 'optimi-360-spin'); ?></button>
                    <?php elseif ($back === 'guide') : ?>
                        <button type="submit" class="button optimi-btn-quiet" name="do" value="asis"><?php esc_html_e('It looks good as it is', 'optimi-360-spin'); ?></button>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>
    <?php
}
