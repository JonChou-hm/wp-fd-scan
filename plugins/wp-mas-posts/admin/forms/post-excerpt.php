<?php
$nonce = isset($_POST['mas_posts_excerpt']) and wp_verify_nonce($_POST['mas_posts_excerpt'], 'excerpt');

if (isset($_POST['submit']) and $nonce) {
    $display = isset($_POST['post_excerpt_display']) ? true : false;
    $mta = isset($_POST['post_excerpt_mta']) ? true : false;
    $mba = isset($_POST['post_excerpt_mba']) ? true : false;
    $valid_excerpt_align_value = array('left', 'center', 'right');

    if (in_array($_POST['post_excerpt_align'], $valid_excerpt_align_value)) {
        $align_value = sanitize_text_field($_POST['post_excerpt_align']);
    } else {
        $align_value = 'left';
    }

    $post_excerpt_data = array(
        'display' => $display,
        'words_limit' => wpmp_number($_POST['post_excerpt_wl']),
        'mt' => wpmp_number($_POST['post_excerpt_mt']),
        'mta' => $mta,
        'mb' => wpmp_number($_POST['post_excerpt_mb']),
        'mba' => $mba,
        'color' => sanitize_hex_color($_POST['post_excerpt_color']),
        'align' => $align_value,
        'font_size' => wpmp_number($_POST['post_excerpt_font_size'])
    );

    $change = update_option('mas_post_excerpt', $post_excerpt_data);
}

if (isset($_POST['default_post_excerpt']) and $nonce) {
    $change = delete_option('mas_post_excerpt');
}

$excerpt = wpmp_excerpt_options();
?>

<?php if ((isset($_POST['submit']) or isset($_POST['default_post_excerpt'])) and !$nonce): ?>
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
    <h2><?php _e('Post Excerpt Settings','wp-mas-posts'); ?></h2>

    <table class="form-table" style="border-bottom: 1px solid #cccccc;">
        <tbody>
            <tr>
                <th><label><?php _e('post excerpt display','wp-mas-posts'); ?></label></th>
                <td>
                    <input id="wpmp-excerpt-display" type="checkbox" name="post_excerpt_display" value="1" <?php checked($excerpt['display']); ?>/>
                    <label for="wpmp-excerpt-display"><?php _e('display', 'wp-mas-posts'); ?></label>
                </td>
            </tr>

            <tr>
                <th><label for="wpmp-excerpt-wl"><?php _e('excerpt words limit', 'wp-mas-posts'); ?></label></th>
                <td><input id="wpmp-excerpt-wl" class="small-text" type="number" name="post_excerpt_wl" value="<?php echo esc_attr($excerpt['words_limit']); ?>" min="0"/></td>
            </tr>
        </tbody>
    </table>

    <h2><?php _e('Post Excerpt Styles','wp-mas-posts'); ?></h2>

    <table class="form-table" style="border-bottom: 1px solid #cccccc;">
        <tbody>
            <tr>
                <th><?php _e('margin', 'wp-mas-posts'); ?></th>
                <td>
                    <label for="wpmp-excerpt-mt"><?php _e('top', 'wp-mas-posts'); ?></label></th>
                    <input id="wpmp-excerpt-mt" class="small-text" type="number" name="post_excerpt_mt" value="<?php echo esc_attr($excerpt['mt']); ?>" min="0"/>
                    <label for="wpmp-excerpt-mb"><?php _e('bottom', 'wp-mas-posts'); ?></label></th>
                    <input id="wpmp-excerpt-mb" class="small-text" type="number" name="post_excerpt_mb" value="<?php echo esc_attr($excerpt['mb']); ?>" min="0"/>
                    <p class="description"><?php _e('These margins apply if margin auto is not checked.', 'wp-mas-posts'); ?></p>
                </td>
            </tr>

            <tr>
                <th><?php _e('margin auto', 'wp-mas-posts'); ?></th>
                <td>
                    <input id="wpmp-excerpt-mta" type="checkbox" name="post_excerpt_mta" value="1" min="0"/ <?php checked($excerpt['mta']); ?>>
                    <label for="wpmp-excerpt-mta"><?php _e('top', 'wp-mas-posts'); ?></label></th>&nbsp;&nbsp;
                    <input id="wpmp-excerpt-mba" type="checkbox" name="post_excerpt_mba" value="1" min="0" <?php checked($excerpt['mba']); ?>/>
                    <label for="wpmp-excerpt-mba"><?php _e('bottom', 'wp-mas-posts'); ?></label></th>
                </td>
            </tr>

            <tr>
                <th><label for="wpmp-excerpt-color"><?php _e('text color', 'wp-mas-posts'); ?></label></th>
                <td><input id="wpmp-excerpt-color" type="color" name="post_excerpt_color" value="<?php echo esc_attr($excerpt['color']); ?>"/></td>
            </tr>

            <tr>
                <th><label><?php _e('align', 'wp-mas-posts'); ?></label></th>
                <td>
                    <fieldset>
                        <label>
                            <input id="wpmp-excerpt-align-left" type="radio" name="post_excerpt_align" value="<?php echo esc_attr('left'); ?>" <?php echo ($excerpt['align'] == 'left') ? 'checked' : ''; ?>/>
                            <label for="wpmp-excerpt-align-left"><?php _e('left', 'wp-mas-posts'); ?></label><br/>
                            <input id="wpmp-excerpt-align-center" type="radio" name="post_excerpt_align" value="<?php echo esc_attr('center'); ?>" <?php echo ($excerpt['align'] == 'center') ? 'checked' : ''; ?>/>
                            <label for="wpmp-excerpt-align-center"><?php _e('center', 'wp-mas-posts'); ?></label><br/>
                            <input id="wpmp-excerpt-align-right" type="radio" name="post_excerpt_align" value="<?php echo esc_attr('right'); ?>" <?php echo ($excerpt['align'] == 'right') ? 'checked' : ''; ?>/>
                            <label for="wpmp-excerpt-align-right"><?php _e('right', 'wp-mas-posts'); ?></label>
                        </label>
                    </fieldset>
                </td>
            </tr>

            <tr>
                <th><label for="wpmp-excerpt-font-size"><?php _e('font size', 'wp-mas-posts'); ?></label></th>
                <td><input id="wpmp-excerpt-font-size" class="small-text" type="number" name="post_excerpt_font_size" value="<?php echo esc_attr($excerpt['font_size']); ?>" min="0"/></td>
            </tr>
        </tbody>
    </table>

    <?php wp_nonce_field('mas_posts_excerpt', 'mas_posts_excerpt'); ?>

    <p>
        <input class="button-primary" type="submit" name="submit" value="<?php esc_attr_e('save settings', 'wp-mas-posts'); ?>"/>
        <input class="button" type="submit" name="default_post_excerpt" value="<?php esc_attr_e('set as default', 'wp-mas-posts'); ?>"/>
    </p>
</form>