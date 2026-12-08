<?php
/**
 * Plan selector: button row. Each option is a pill; the chosen option's terms show below.
 *
 * Override: yourtheme/reordere-lite/plan-selector/buttons.php
 *
 * @var WC_Product $product
 * @var array[]    $options
 * @var string     $selected
 * @var string     $heading
 * @var string     $uid
 * @var string     $name
 * @var bool       $disabled
 */
if (!defined('ABSPATH')) {
    exit;
}
?>
<fieldset class="rorder-ps__set">
    <legend class="rorder-ps__legend"><?php echo esc_html($heading); ?></legend>
    <div class="rorder-ps__row">
        <?php foreach ($options as $i => $o) : ?>
            <label class="rorder-ps__pill" for="<?php echo esc_attr($uid . '-' . $i); ?>">
                <input type="radio" class="rorder-ps__input" id="<?php echo esc_attr($uid . '-' . $i); ?>" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr($o['key']); ?>" aria-describedby="<?php echo esc_attr($uid . '-d' . $i); ?>" <?php checked($selected, $o['key']); ?> <?php disabled($disabled); ?>>
                <span class="rorder-ps__box">
                    <span class="rorder-ps__title"><?php echo esc_html($o['title']); ?></span>
                    <?php if ($o['save'] > 0) : ?>
                        <?php /* translators: %d: percent */ ?>
                        <span class="rorder-ps__save"><?php echo esc_html(sprintf(__('Save %d%%', 'reordere-lite-subcriptions-for-woocommerce'), $o['save'])); ?></span>
                    <?php elseif ('' !== $o['badge']) : ?>
                        <span class="rorder-ps__badge"><?php echo esc_html($o['badge']); ?></span>
                    <?php endif; ?>
                </span>
            </label>
        <?php endforeach; ?>
    </div>
    <div class="rorder-ps__details" aria-live="polite">
        <?php foreach ($options as $i => $o) : ?>
            <div class="rorder-ps__detail" id="<?php echo esc_attr($uid . '-d' . $i); ?>" data-key="<?php echo esc_attr($o['key']); ?>"<?php echo $selected === $o['key'] ? '' : ' hidden'; ?>>
                <?php rorder_lite_sf_option_body($o); ?>
            </div>
        <?php endforeach; ?>
    </div>
</fieldset>
