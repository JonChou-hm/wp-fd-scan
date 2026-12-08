<?php
/**
 * Plan selector: dropdown (native select), with the chosen option's details below it.
 *
 * Override: yourtheme/reordere-lite/plan-selector/dropdown.php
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
<div class="rorder-ps__set">
    <label class="rorder-ps__legend" for="<?php echo esc_attr($uid); ?>"><?php echo esc_html($heading); ?></label>
    <select class="rorder-ps__select" id="<?php echo esc_attr($uid); ?>" name="<?php echo esc_attr($name); ?>" aria-describedby="<?php echo esc_attr($uid . '-details'); ?>" <?php disabled($disabled); ?>>
        <?php foreach ($options as $o) : ?>
            <option value="<?php echo esc_attr($o['key']); ?>" <?php selected($selected, $o['key']); ?>>
                <?php
                /* translators: %d: percent */
                echo esc_html($o['label'] . ($o['save'] > 0 ? ' (' . sprintf(__('Save %d%%', 'reordere-lite-subcriptions-for-woocommerce'), $o['save']) . ')' : ''));
                ?>
            </option>
        <?php endforeach; ?>
    </select>
    <div class="rorder-ps__details" id="<?php echo esc_attr($uid . '-details'); ?>" aria-live="polite">
        <?php foreach ($options as $o) : ?>
            <div class="rorder-ps__detail" data-key="<?php echo esc_attr($o['key']); ?>"<?php echo $selected === $o['key'] ? '' : ' hidden'; ?>>
                <?php rorder_lite_sf_option_body($o); ?>
            </div>
        <?php endforeach; ?>
    </div>
</div>
