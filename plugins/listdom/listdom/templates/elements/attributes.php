<?php
// no direct access
defined('ABSPATH') || die();

/** @var int $post_id */

$post_attributes = get_post_meta($post_id, 'lsd_attributes', true);
$layout = isset($layout) && in_array($layout, ['column', 'row', 'table'], true) ? $layout : 'column';

if (!is_array($post_attributes)) $post_attributes = [];
if ($hide_empty && !count($post_attributes)) return '';

// Attributes
$terms = LSD_Main::get_attributes();

$listing_scope = LSD_Taxonomies_Attribute::context([
    'post_id' => (int) $post_id,
]);

$attributes = [];
$field_options = [];
if ($field_rows === null)
{
    foreach ($terms as $term)
    {
        if ($hide_empty && !LSD_Taxonomies_Attribute::applies((int) $term->term_id, $listing_scope)) continue;
        $attributes[$term->slug] = $term;
    }
}
else
{
    $terms_by_key = [];
    foreach ($terms as $term)
    {
        $terms_by_key[(string) $term->term_id] = $term;
        $terms_by_key[$term->slug] = $term;
    }
    foreach ($field_rows as $index => $field)
    {
        $field_id = (string) $field['field_id'];
        $term = $terms_by_key[$field_id] ?? null;
        if (!$term || ($hide_empty && !LSD_Taxonomies_Attribute::applies((int) $term->term_id, $listing_scope))) continue;
        $attributes[$index] = $term;
        $field_options[$index] = $field;
    }
}
if (!$attributes) return '';

$render_attribute_items = static function (LSD_Entity_Attribute $att, $raw_value, string $class): string
{
    $items = [];

    if ($att->type === 'checkbox')
    {
        $items = is_array($raw_value) ? $raw_value : array_map('trim', explode(',', (string) $raw_value));
    }
    else if ($att->type === 'dropdown')
    {
        $items = is_array($raw_value) ? $raw_value : [(string) $raw_value];
    }

    $items = array_values(array_filter($items, static function ($item)
    {
        return trim((string) $item) !== '';
    }));

    if (!count($items)) return '';

    $output = [];
    foreach ($items as $item) $output[] = '<span class="' . esc_attr($class) . '">' . esc_html((string) $item) . '</span>';

    return implode(' ', $output);
};
?>
<div class="lsd-listing-attributes lsd-layout-<?php echo esc_attr($layout); ?>">
<?php $i = 0; $pending_separator = null; foreach ($attributes as $index => $attribute): $key = $attribute->slug; $att = new LSD_Entity_Attribute($attribute->term_id); ?>
    <?php
    $field = $field_options[$index] ?? [];
    $is_separator = $att->type === 'separator';
    $value_exists = isset($post_attributes[$key])
        && !((is_string($post_attributes[$key]) && trim($post_attributes[$key]) === '') || (is_array($post_attributes[$key]) && count(array_filter($post_attributes[$key])) === 0));

    if ($is_separator)
    {
        if (isset($show_separator) && $show_separator) $pending_separator = $attribute;
        continue;
    }

    if (!$value_exists && $hide_empty) continue;
    ?>
    <?php
    $value_tag = $att->is_rich_editor() ? 'div' : 'span';
    $raw_value = $post_attributes[$key] ?? '';
    $value = !$value_exists ? '' : (in_array($att->type, ['checkbox', 'dropdown'], true)
        ? $render_attribute_items($att, $raw_value, 'lsd-attr-value-item')
        : LSD_Kses::element($att->render($raw_value, ['listing_id' => $post_id])));
    if (trim($value) === '' && $hide_empty) continue;

    $show_name = $show_attribute_title && ($field_rows === null || !array_key_exists('field_display_name', $field) || !empty($field['field_display_name']));
    $show_value = $field_rows === null || !array_key_exists('field_display_value', $field) || !empty($field['field_display_value']);
    $icon = $show_icons ? LSD_Kses::element($att->icon()) : '';
    if ($field_rows !== null && $show_icons && array_key_exists('field_global_icon', $field) && !$field['field_global_icon'])
    {
        $icon = LSD_Controls::replace_icon('<i></i>', $field['field_icon'] ?? '');
        if ($icon === '<i></i>') $icon = '';
    }
    $name = $show_name ? esc_html($attribute->name) : '';
    if ($att->type === 'url' && $field_rows !== null)
    {
        $url = esc_url(trim((string) $raw_value));
        if ($url !== '' && $icon !== '' && !empty($field['field_link_icon'])) $icon = '<a href="' . $url . '">' . $icon . '</a>';
        if ($url !== '' && $name !== '' && !empty($field['field_link_name'])) $name = '<a href="' . $url . '">' . $name . '</a>';
    }
    if ($icon === '' && $name === '' && (!$show_value || trim($value) === '')) continue;
    ?>
    <?php if ($pending_separator): ?>
        <?php
            if ($layout === 'column' && $i != 0)
            {
                echo '</div>';
                $i = 0;
            }
        ?>
        <div class="lsd-attributes-separator-wrap">
            <div class="lsd-separator"><?php echo esc_html($pending_separator->name); ?></div>
        </div>
        <?php $pending_separator = null; ?>
    <?php endif; ?>
    <?php if ($layout === 'column' && $i == 0): ?><div class="lsd-row"><?php endif; ?>
    <div class="<?php echo $layout === 'column' ? 'lsd-col-6 ' : ''; ?>lsd-attr lsd-attr-<?php echo esc_attr($att->type); ?>" <?php echo LSD_Entity_Attribute::schema($attribute->term_id); ?>>
        <span class="lsd-attr-key">
            <?php if ($icon !== ''): ?><span class="lsd-attr-icon"><?php echo $icon; ?></span><?php endif; ?>
            <?php if ($name !== ''): ?>
                <span class="lsd-attr-label"><?php echo $name; ?></span><?php if ($layout !== 'table'): ?>:<?php endif; ?>
            <?php endif; ?>
        </span>
        <?php if ($show_value): ?><<?php echo esc_attr($value_tag); ?> class="lsd-attr-value"><?php echo LSD_Kses::element($value); ?></<?php echo esc_attr($value_tag); ?>><?php endif; ?>
    </div>
    <?php if ($layout === 'column' && $i == 1): ?></div><?php endif; ?>
    <?php if ($layout === 'column'): $i++; if ($i == 2) $i = 0; endif; ?>
<?php endforeach; ?>
<?php if ($layout === 'column' && $i != 0) echo '</div>'; ?>
</div>
