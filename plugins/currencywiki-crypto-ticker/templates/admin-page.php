<?php
/**
 * Currency.Wiki Crypto Price Ticker — help / settings page.
 *
 * Light and mostly read-only. Visual configuration happens either in the
 * Gutenberg block (live preview) or in the online builder ($builder). The one
 * setting here is the attribution opt-in.
 *
 * @var string $builder Localized online-builder URL.
 * @var array  $styles  Rows for the live style gallery. Each row:
 *                       key, name, desc, shortcode, url (embed preview),
 *                       width, height, wide (span the full row).
 */
if (!defined('ABSPATH')) {
    exit;
}

$cwcr_opts = get_option(CWCR_OPTION, array());
$cwcr_branding_on = !empty($cwcr_opts['show_branding']);
?>
<div class="wrap cwcr-admin">
    <h1><?php esc_html_e('Currency.Wiki Crypto Price Ticker', 'currencywiki-crypto-ticker'); ?></h1>
    <p class="cwcr-lead">
        <?php esc_html_e('Free live crypto prices for your site — a scrolling ticker, coin card, market list, and converter. 200+ coins, 9 fiat currencies, no API key, no tracking. Prices refresh automatically in the visitor\'s browser.', 'currencywiki-crypto-ticker'); ?>
    </p>

    <p>
        <a class="button button-primary button-hero" href="<?php echo esc_url($builder); ?>" target="_blank" rel="noopener">
            <?php esc_html_e('Open the Visual Builder', 'currencywiki-crypto-ticker'); ?>
        </a>
    </p>

    <div class="cwcr-card">
        <h2><?php esc_html_e('Two ways to add it', 'currencywiki-crypto-ticker'); ?></h2>
        <ol>
            <li>
                <strong><?php esc_html_e('Block editor (recommended):', 'currencywiki-crypto-ticker'); ?></strong>
                <?php esc_html_e('Add a block, search for "Crypto Price Ticker", and configure it with a live preview.', 'currencywiki-crypto-ticker'); ?>
            </li>
            <li>
                <strong><?php esc_html_e('Shortcode:', 'currencywiki-crypto-ticker'); ?></strong>
                <?php esc_html_e('Paste a shortcode into any post, page, or text widget.', 'currencywiki-crypto-ticker'); ?>
                <code>[cwiki_crypto]</code>
            </li>
        </ol>
    </div>

    <div class="cwcr-card">
        <h2><?php esc_html_e('Styles', 'currencywiki-crypto-ticker'); ?></h2>
        <p class="cwcr-note">
            <?php esc_html_e('Live previews with real prices, updating right here in your browser. The ticker automatically stretches to the full width of its container — perfect for site headers.', 'currencywiki-crypto-ticker'); ?>
        </p>

        <div class="cwcr-previews">
            <?php foreach ($styles as $cwcr_style) : ?>
                <?php
                $cwcr_is_fluid = ($cwcr_style['width'] === '100%');
                $cwcr_frame_w  = $cwcr_is_fluid ? '100%' : (int) $cwcr_style['width'] . 'px';
                $cwcr_frame_h  = (int) $cwcr_style['height'];
                ?>
                <div class="cwcr-preview-card<?php echo !empty($cwcr_style['wide']) ? ' is-wide' : ''; ?>">
                    <div class="cwcr-preview-frame">
                        <iframe
                            src="<?php echo esc_url($cwcr_style['url']); ?>"
                            title="<?php echo esc_attr($cwcr_style['name']); ?>"
                            width="<?php echo $cwcr_is_fluid ? '100%' : (int) $cwcr_style['width']; ?>"
                            height="<?php echo esc_attr($cwcr_frame_h); ?>"
                            loading="lazy"
                            scrolling="no"
                            style="width:<?php echo esc_attr($cwcr_frame_w); ?>;height:<?php echo esc_attr($cwcr_frame_h); ?>px;"
                        ></iframe>
                    </div>
                    <h3><?php echo esc_html($cwcr_style['name']); ?></h3>
                    <p><?php echo esc_html($cwcr_style['desc']); ?></p>
                    <code><?php echo esc_html($cwcr_style['shortcode']); ?></code>
                </div>
            <?php endforeach; ?>
        </div>

        <p class="description">
            <?php
            printf(
                /* translators: %s: link to the online widget builder */
                esc_html__('Want to fine-tune the coins, colors, and currency? %s lets you set every option and copy the exact shortcode.', 'currencywiki-crypto-ticker'),
                '<a href="' . esc_url($builder) . '" target="_blank" rel="noopener">' . esc_html__('The visual builder', 'currencywiki-crypto-ticker') . '</a>'
            );
            ?>
        </p>
    </div>

    <div class="cwcr-card">
        <h2><?php esc_html_e('Shortcode reference', 'currencywiki-crypto-ticker'); ?></h2>
        <p><?php esc_html_e('Examples:', 'currencywiki-crypto-ticker'); ?></p>
        <ul class="cwcr-examples">
            <li><code>[cwiki_crypto style="ticker" coins="BTC,ETH,SOL,XRP" theme="dark"]</code></li>
            <li><code>[cwiki_crypto style="coin" coin="BTC" quote="EUR" accent="f7931a"]</code></li>
            <li><code>[cwiki_crypto style="list" coins="BTC,ETH,SOL,XRP,ADA" quote="USD"]</code></li>
            <li><code>[cwiki_crypto style="converter" from="BTC" to="USD" amount="0.5"]</code></li>
        </ul>

        <table class="widefat striped cwcr-attrs">
            <thead>
                <tr>
                    <th><?php esc_html_e('Attribute', 'currencywiki-crypto-ticker'); ?></th>
                    <th><?php esc_html_e('Values', 'currencywiki-crypto-ticker'); ?></th>
                    <th><?php esc_html_e('Default', 'currencywiki-crypto-ticker'); ?></th>
                    <th><?php esc_html_e('Description', 'currencywiki-crypto-ticker'); ?></th>
                </tr>
            </thead>
            <tbody>
                <tr><td><code>style</code></td><td>ticker, coin, list, converter</td><td>ticker</td><td><?php esc_html_e('Widget style.', 'currencywiki-crypto-ticker'); ?></td></tr>
                <tr><td><code>theme</code></td><td>auto, light, dark</td><td>auto</td><td><?php esc_html_e('Color theme.', 'currencywiki-crypto-ticker'); ?></td></tr>
                <tr><td><code>accent</code></td><td><?php esc_html_e('hex (no #)', 'currencywiki-crypto-ticker'); ?></td><td>6d5efc</td><td><?php esc_html_e('Accent color.', 'currencywiki-crypto-ticker'); ?></td></tr>
                <tr><td><code>coins</code></td><td>BTC,ETH,SOL,…</td><td><?php esc_html_e('top coins', 'currencywiki-crypto-ticker'); ?></td><td><?php esc_html_e('Coins for ticker / list styles (up to 20).', 'currencywiki-crypto-ticker'); ?></td></tr>
                <tr><td><code>coin</code></td><td><?php esc_html_e('symbol, e.g. BTC', 'currencywiki-crypto-ticker'); ?></td><td>BTC</td><td><?php esc_html_e('Coin for the single-coin card.', 'currencywiki-crypto-ticker'); ?></td></tr>
                <tr><td><code>quote</code></td><td>USD, EUR, GBP, JPY, INR, BRL, RUB, TRY, IDR</td><td>USD</td><td><?php esc_html_e('Display currency for prices.', 'currencywiki-crypto-ticker'); ?></td></tr>
                <tr><td><code>from</code></td><td><?php esc_html_e('crypto or fiat symbol', 'currencywiki-crypto-ticker'); ?></td><td>BTC</td><td><?php esc_html_e('Converter "from" currency.', 'currencywiki-crypto-ticker'); ?></td></tr>
                <tr><td><code>to</code></td><td><?php esc_html_e('crypto or fiat symbol', 'currencywiki-crypto-ticker'); ?></td><td>USD</td><td><?php esc_html_e('Converter "to" currency.', 'currencywiki-crypto-ticker'); ?></td></tr>
                <tr><td><code>amount</code></td><td><?php esc_html_e('number', 'currencywiki-crypto-ticker'); ?></td><td>1</td><td><?php esc_html_e('Converter default amount.', 'currencywiki-crypto-ticker'); ?></td></tr>
                <tr><td><code>scroll</code></td><td>1, 0</td><td>1</td><td><?php esc_html_e('Ticker auto-scroll (marquee).', 'currencywiki-crypto-ticker'); ?></td></tr>
                <tr><td><code>lang</code></td><td><?php esc_html_e('language code', 'currencywiki-crypto-ticker'); ?></td><td><?php esc_html_e('site language', 'currencywiki-crypto-ticker'); ?></td><td><?php esc_html_e('Localizes the in-widget labels.', 'currencywiki-crypto-ticker'); ?></td></tr>
            </tbody>
        </table>
    </div>

    <div class="cwcr-card">
        <h2><?php esc_html_e('Settings', 'currencywiki-crypto-ticker'); ?></h2>
        <form method="post" action="options.php">
            <?php settings_fields('cwcr_settings_group'); ?>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><?php esc_html_e('Credit link', 'currencywiki-crypto-ticker'); ?></th>
                    <td>
                        <input
                            type="hidden"
                            name="<?php echo esc_attr(CWCR_OPTION); ?>[show_branding]"
                            value="0"
                        />
                        <label for="cwcr_show_branding">
                            <input
                                type="checkbox"
                                id="cwcr_show_branding"
                                name="<?php echo esc_attr(CWCR_OPTION); ?>[show_branding]"
                                value="1"
                                <?php checked($cwcr_branding_on); ?>
                            />
                            <?php esc_html_e('Show a small "Powered by Currency.Wiki" link under the widget', 'currencywiki-crypto-ticker'); ?>
                        </label>
                        <p class="description">
                            <?php esc_html_e('Off by default. Nothing is added to your pages unless you turn this on. It is entirely optional — the widget works exactly the same either way — but it does help other people find the plugin.', 'currencywiki-crypto-ticker'); ?>
                        </p>
                    </td>
                </tr>
            </table>
            <?php submit_button(); ?>
        </form>
    </div>
</div>
