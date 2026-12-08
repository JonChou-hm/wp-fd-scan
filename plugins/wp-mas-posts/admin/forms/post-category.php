<?php
$nonce = isset($_POST['mas_posts_cat']) and wp_verify_nonce($_POST['mas_posts_cat'], 'mas_posts_cat');

if (isset($_POST['submit']) and $nonce) {
    $display = isset($_POST['post_cat_display']) ? true : false;
    $bgt = isset($_POST['post_cat_bgt']) ? true : false;
    $mta = isset($_POST['post_cat_mta']) ? true : false;
    $mba = isset($_POST['post_cat_mba']) ? true : false;
    $valid_align = array('left', 'center', 'right');

    if (in_array($_POST['post_cat_align'], $valid_align)) {
        $align_value = sanitize_text_field($_POST['post_cat_align']);
    } else {
        $align_value = 'left';
    }

    $more_data = array(
        'display' => $display,
        'bgt' => $bgt,
        'mt' => wpmp_number($_POST['post_cat_mt']),
        'mta' => $mta,
        'mb' => wpmp_number($_POST['post_cat_mb']),
        'mba' => $mba,
        'bg' => sanitize_hex_color($_POST['post_cat_bg']),
        'py' => wpmp_number($_POST['post_cat_padding']['py']),
        'px' => wpmp_number($_POST['post_cat_padding']['px']),
        'align' => $align_value,
        'color' => sanitize_hex_color($_POST['post_cat_text_color']),
        'font_size' => wpmp_number($_POST['post_cat_font_size']),
        'br' => wpmp_number($_POST['post_cat_br']),
        'sep' => sanitize_text_field(wp_strip_all_tags($_POST['post_cat_sep'])),
        'sep_color' => sanitize_hex_color($_POST['post_cat_sep_color'])
    );

    $change = update_option('mas_post_cat', $more_data);
}

if (isset($_POST['default_post_cat']) and $nonce) {
    $change = delete_option('mas_post_cat');
}

$cat = wpmp_category_options();
?>

<?php if ((isset($_POST['submit']) or isset($_POST['default_post_cat'])) and !$nonce): ?>
    <div class="notice error is-dismissible">
        <p><strong><?php _e('invalid request.', 'wp-mas-posts'); ?></strong></p>
    </div>
<?php endif; ?>

<?php if (isset($change) and $change): ?>
    <div class="notice updated is-dismissible">
        <p><strong><?php _e('settings saved.', 'wp-mas-posts'); ?></strong></p>
    </div>
<?php endif; ?>

<form action="" method="post">
    <h2><?php _e('Category Settings','wp-mas-posts'); ?></h2>

    <table class="form-table" style="border-bottom: 1px solid #cccccc;">
        <tbody>
            <tr>
                <th><?php _e('category display','wp-mas-posts'); ?></th>
                <td>
                    <input id="wpmp-cat-display" type="checkbox" name="post_cat_display" value="1" <?php checked($cat['display']); ?>/>
                    <label for="wpmp-cat-display"><?php _e('display', 'wp-mas-posts'); ?></label>
                </td>
            </tr>
        </tbody>
    </table>

    <h2><?php _e('Category Styles','wp-mas-posts'); ?></h2>

    <table class="form-table" style="border-bottom: 1px solid #cccccc;">
        <tbody>
            <tr>
                <th><label><?php _e('background color', 'wp-mas-posts'); ?></label></th>
                <td>
                    <input id="wpmp-cat-bgt" type="checkbox" name="post_cat_bgt" value="1" <?php checked($cat['bgt']); ?>/>
                    <label for="wpmp-cat-bgt"><?php _e('transparent (disable custom color)', 'wp-mas-posts'); ?></label>&nbsp;&nbsp;
                    <input id="wpmp-cat-bg" type="color" name="post_cat_bg" value="<?php echo esc_attr($cat['bg']); ?>"/>
                    <label for="wpmp-cat-bg"><?php _e('custom color', 'wp-mas-posts'); ?></label>
                </td>
            </tr>

            <tr>
                <th><?php _e('margin', 'wp-mas-posts'); ?></th>
                <td>
                    <label for="wpmp-cat-mt"><?php _e('top', 'wp-mas-posts'); ?></label></th>
                    <input id="wpmp-cat-mt" class="small-text" type="number" name="post_cat_mt" value="<?php echo esc_attr($cat['mt']); ?>" min="0"/>
                    <label for="wpmp-cat-mb"><?php _e('bottom', 'wp-mas-posts'); ?></label></th>
                    <input id="wpmp-cat-mb" class="small-text" type="number" name="post_cat_mb" value="<?php echo esc_attr($cat['mb']); ?>" min="0"/>
                    <p class="description"><?php _e('These margins apply if margin auto is not checked.', 'wp-mas-posts'); ?></p>
                </td>
            </tr>

            <tr>
                <th><?php _e('margin auto', 'wp-mas-posts'); ?></th>
                <td>
                    <input id="wpmp-cat-mta" type="checkbox" name="post_cat_mta" value="1" min="0"/ <?php checked($cat['mta']); ?>>
                    <label for="wpmp-cat-mta"><?php _e('top', 'wp-mas-posts'); ?></label></th>&nbsp;&nbsp;
                    <input id="wpmp-cat-mba" type="checkbox" name="post_cat_mba" value="1" min="0" <?php checked($cat['mba']); ?>/>
                    <label for="wpmp-cat-mba"><?php _e('bottom', 'wp-mas-posts'); ?></label></th>
                </td>
            </tr>

            <tr>
                <th><?php _e('padding', 'wp-mas-posts'); ?></th>
                <td>
                    <label><?php _e('padding-y', 'wp-mas-posts'); ?></label>
                    <input class="small-text" type="number" name="post_cat_padding[py]" value="<?php echo esc_attr($cat['py']); ?>" min="0"/>
                    <label><?php _e('padding-x', 'wp-mas-posts'); ?></label>
                    <input class="small-text" type="number" name="post_cat_padding[px]" value="<?php echo esc_attr($cat['px']) ;?>" min="0"/>
                </td>
            </tr>

            <tr>
                <th><label for="wpmp-cat-text-color"><?php _e('text color', 'wp-mas-posts'); ?></label></th>
                <td><input id="wpmp-cat-text-color" type="color" name="post_cat_text_color" value="<?php echo esc_attr($cat['color']); ?>"/></td>
            </tr>

            <tr>
                <th><?php _e('align', 'wp-mas-posts'); ?></th>
                <td>
                    <fieldset>
                        <label>
                            <input id="wpmp-cat-align-left" type="radio" name="post_cat_align" value="left" <?php echo ($cat['align'] == 'left') ? 'checked' : ''; ?>/>
                            <label for="wpmp-cat-align-left"><?php _e('left', 'wp-mas-posts'); ?></label><br/>
                            <input id="wpmp-cat-align-center" type="radio" name="post_cat_align" value="center" <?php echo ($cat['align'] == 'center') ? 'checked' : ''; ?>/>
                            <label for="wpmp-cat-align-center"><?php _e('center', 'wp-mas-posts'); ?></label><br/>
                            <input id="wpmp-cat-align-right" type="radio" name="post_cat_align" value="right" <?php echo ($cat['align'] == 'right') ? 'checked' : ''; ?>/>
                            <label for="wpmp-cat-align-right"><?php _e('right', 'wp-mas-posts'); ?></label>
                        </label>
                    </fieldset>
                </td>
            </tr>

            <tr>
                <th><label for="wpmp-cat-font-size"><?php _e('font size', 'wp-mas-posts'); ?></label></th>
                <td><input id="wpmp-cat-font-size" class="small-text" type="number" name="post_cat_font_size" value="<?php echo esc_attr($cat['font_size']); ?>" min="0"/></td>
            </tr>

            <tr>
                <th><label for="wpmp-cat-br"><?php _e('border radius', 'wp-mas-posts'); ?></label></th>
                <td><input id="wpmp-cat-br" class="small-text" type="number" name="post_cat_br" value="<?php echo esc_attr($cat['br']); ?>" min="0"/></td>
            </tr>

            <tr>
                <th><label for="wpmp-cat-sep"><?php _e('separator', 'wp-mas-posts'); ?></label></th>
                <td>
                    <input id="wpmp-cat-sep" class="small-text" type="text" name="post_cat_sep" value="<?php echo esc_attr($cat['sep']); ?>" min="0"/>
                    <p class="description"><?php _e('If empty, the category will be without a separator.', 'wp-mas-posts'); ?></p>
                </td>
            </tr>

            <tr>
                <th><label for="wpmp-cat-sep-color"><?php _e('separator color', 'wp-mas-posts'); ?></label></th>
                <td><input id="wpmp-cat-sep-color" type="color" name="post_cat_sep_color" value="<?php echo esc_attr($cat['sep_color']); ?>"/></td>
            </tr>
        </tbody>
    </table>

    <?php wp_nonce_field('mas_posts_cat', 'mas_posts_cat'); ?>

    <p>
        <input class="button-primary" type="submit" name="submit" value="<?php esc_attr_e('save settings', 'wp-mas-posts'); ?>"/>
        <input class="button" type="submit" name="default_post_cat" value="<?php esc_attr_e('set as default', 'wp-mas-posts'); ?>"/>
    </p>
</form>