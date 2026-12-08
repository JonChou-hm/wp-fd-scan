<?php
/**
 * Plan selector: accordion (the chosen option opens to show its terms and benefits).
 *
 * Override: yourtheme/reordere-lite/plan-selector/accordion.php
 *
 * @var WC_Product $product  Product or variation.
 * @var array[]    $options  Purchase options (key, type, title, badge, price_html, per, was_html, save, terms, benefits, label).
 * @var string     $selected Preselected option key.
 * @var string     $heading  Group heading.
 * @var string     $uid      Unique id prefix.
 * @var string     $name     Input name (must stay selected_subscription).
 * @var bool       $disabled Inputs start disabled (variation groups).
 */
if (!defined('ABSPATH')) {
    exit;
}
?>
<fieldset class="rorder-ps__set">
    <legend class="rorder-ps__legend"><?php echo esc_html($heading); ?></legend>
    <div class="rorder-ps__list">
        <?php foreach ($options as $i => $o) : ?>
            <label class="rorder-ps__opt rorder-ps__opt--<?php echo esc_attr($o['type']); ?><?php echo '' !== $o['badge'] ? ' has-badge' : ''; ?>" for="<?php echo esc_attr($uid . '-' . $i); ?>">
                <input type="radio" class="rorder-ps__input" id="<?php echo esc_attr($uid . '-' . $i); ?>" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr($o['key']); ?>" <?php checked($selected, $o['key']); ?> <?php disabled($disabled); ?>>
                <span class="rorder-ps__box">
                    <span class="rorder-ps__dot" aria-hidden="true"></span>
                    <span class="rorder-ps__content"><?php rorder_lite_sf_option_body($o); ?></span>
                </span>
            </label>
        <?php endforeach; ?>
    </div>
</fieldset>
