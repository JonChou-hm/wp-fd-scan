<?php
/**
 * ReordeRe Lite subscription email (HTML), used by every ReordeRe Lite email.
 * Override: copy to yourtheme/woocommerce/emails/rorder-lite-subscription-email.php.
 *
 * @var Rorder_Lite_Email $email
 * @var string $email_heading
 * @var string $body               Main message, placeholders replaced and escaped.
 * @var array  $details            Label => value rows.
 * @var array  $button             url, text (may be empty).
 * @var string $additional_content
 * @package ReordereLite
 */

if (!defined('ABSPATH')) {
    exit;
}

do_action('woocommerce_email_header', $email_heading, $email);

echo wp_kses_post(wpautop(wptexturize(make_clickable($body))));

if ($details) : ?>
<table class="td" cellspacing="0" cellpadding="6" border="1" style="width:100%; margin:0 0 24px;">
    <tbody>
    <?php foreach ($details as $label => $value) : ?>
        <tr>
            <th class="td" scope="row" style="text-align:left; width:40%;"><?php echo esc_html($label); ?></th>
            <td class="td" style="text-align:left;"><?php echo esc_html($value); ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php endif;

if ($button) :
    $rorder_lite_bg = get_option('woocommerce_email_base_color', '#7f54b3');
    ?>
<p style="margin:0 0 24px;">
    <a href="<?php echo esc_url($button['url']); ?>" style="display:inline-block; padding:12px 24px; border-radius:4px; text-decoration:none; font-weight:bold; background:<?php echo esc_attr($rorder_lite_bg); ?>; color:<?php echo esc_attr(wc_light_or_dark($rorder_lite_bg, '#202020', '#ffffff')); ?>;"><?php echo esc_html($button['text']); ?></a>
</p>
<?php endif;

if ($additional_content) {
    echo wp_kses_post(wpautop(wptexturize($additional_content)));
}

do_action('woocommerce_email_footer', $email);
