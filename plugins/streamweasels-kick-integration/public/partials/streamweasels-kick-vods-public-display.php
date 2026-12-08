<?php
$options            = get_option('swki_options');
$optionsVods        = get_option('swki_options_vods');

$layout             = sanitize_text_field($args['layout'] ?? $options['swki_layout']);
$vodsChannel        = sanitize_text_field($args['vods-channel'] ?? $args['channels'] ?? $args['channel'] ?? $options['swki_channels'] ?? 'xqc');
if (isset($vodsChannel)) {
    $channels = explode(',', $vodsChannel);
    $vodsChannel = $channels[0];
}
$tileColumnCount    = sanitize_text_field($args['vods-column-count'] ?? $optionsVods['swki_vods_column_count'] ?? '4');
$tileColumnSpacing  = sanitize_text_field($args['vods-column-spacing'] ?? $optionsVods['swki_vods_column_spacing'] ?? '10');
$clipPeriod         = sanitize_text_field($args['vods-clip-period'] ?? $optionsVods['swki_vods_clip_period'] ?? 'all');

$titleMarkup        = '';
$subtitleMarkup     = '';

if (ski_fs()->can_use_premium_code()) {
    $tileLayout         = sanitize_text_field($args['tile-layout'] ?? $options['swki_tile_layout'] ?? 'detailed');
    $hoverEffect        = sanitize_text_field($args['hover-effect'] ?? $options['swki_hover_effect'] ?? 'play');
    $title              = sanitize_text_field($args['title'] ?? $options['swki_title'] ?? '');
    $subtitle           = sanitize_text_field($args['subtitle'] ?? $options['swki_subtitle'] ?? '');
    $embedTitlePosition = sanitize_text_field($args['title-position'] ?? $options['swki_embed_title_position'] ?? '');
    $showTitleTop       = ($embedTitlePosition === 'top') ? '<div class="cp-streamweasels-kick__title"></div>' : '';
    $showTitleBottom    = ($embedTitlePosition === 'bottom') ? '<div class="cp-streamweasels-kick__title"></div>' : '';
    $maxWidth           = sanitize_text_field($args['max-width'] ?? $options['swki_max_width'] ?? '1440');
} else {
    $tileLayout         = 'detailed';
    $hoverEffect        = 'play';
    $title              = '';
    $subtitle           = '';
    $embedTitlePosition = '';
    $showTitleTop       = '';
    $showTitleBottom    = '';
    $maxWidth           = '1440';
}
if ($title !== '') {
    $titleMarkup = '<h2 class="cp-streamweasels-kick__heading">'.$title.'</h2>';
}
if ($subtitle !== '') {
    $subtitleMarkup = '<h3 class="cp-streamweasels-kick__subheading">'.$subtitle.'</h3>';
}
?>
<div class="cp-streamweasels-kick cp-streamweasels-kick--vods cp-streamweasels-kick--<?php echo esc_attr($uuid); ?> cp-streamweasels-kick--<?php echo esc_attr($layout); ?>" data-uuid="<?php echo esc_attr($uuid); ?>" data-vods-channel="<?php echo esc_attr($vodsChannel); ?>" data-clip-period="<?php echo esc_attr($clipPeriod); ?>" data-channel-count="0" data-online="0" data-offline="0">
    <div class="cp-streamweasels-kick__inner" style="<?php echo (($maxWidth !== 'none') ? 'max-width:'.esc_attr($maxWidth).'px' : ''); ?>">
    <?php echo wp_kses_post($titleMarkup); ?>
    <?php echo wp_kses_post($subtitleMarkup); ?>
        <div class="cp-streamweasels-kick__loader">
            <div class="spinner-item"></div>
            <div class="spinner-item"></div>
            <div class="spinner-item"></div>
            <div class="spinner-item"></div>
            <div class="spinner-item"></div>
        </div>
        <?php echo $showTitleTop; ?>
        <div class="cp-streamweasels-kick__player"></div>
        <?php echo $showTitleBottom; ?>
        <div class="cp-streamweasels-kick__offline-wrapper"></div>
        <div class="cp-streamweasels-kick__streams cp-streamweasels-kick__streams--<?php echo esc_attr($tileLayout); ?> cp-streamweasels-kick__streams--hover-<?php echo esc_attr($hoverEffect); ?>" style="<?php echo (($tileColumnSpacing) ? 'grid-gap:'.esc_attr($tileColumnSpacing).'px;' : '').(($tileColumnCount) ? 'grid-template-columns: repeat('.esc_attr($tileColumnCount).',minmax(100px,1fr))' : '') ?>"></div>
    </div>
</div>