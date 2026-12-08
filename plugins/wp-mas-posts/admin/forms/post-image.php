<?php
$nonce = isset($_POST['mas_posts_image']) and wp_verify_nonce($_POST['mas_posts_image'], 'mas_posts_image');

if (isset($_POST['submit']) and $nonce) {
    $display = isset($_POST['post_image_display']) ? true : false;
    $valid_size = array('thumbnail', 'medium', 'large');

    if (in_array($_POST['post_image_size'], $valid_size)) {
        $image_size = sanitize_text_field($_POST['post_image_size']);
    } else {
        $image_size = 'medium';
    }

    if ($_POST['post_image_height'] == 'auto') {
        $height = sanitize_text_field($_POST['post_image_height']);
    } else {
        $height = 'equal';
    }

    $post_image_data = array(
        'display' => $display,
        'size' => $image_size,
        'height' => $height,
        'equal_size' => wpmp_number($_POST['post_image_equal_size']),
        'br' => wpmp_number($_POST['post_image_border'])
    );

    $change = update_option('mas_post_image', $post_image_data);
}

if (isset($_POST['default_post_image']) and $nonce) {
    $change = delete_option('mas_post_image');
}

$image = wpmp_post_image_options();
?>

<?php if ((isset($_POST['submit']) or isset($_POST['default_post_image'])) and !$nonce): ?>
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
    <h2><?php _e('Post Image Settings','wp-mas-posts'); ?></h2>

    <table class="form-table" style="border-bottom: 1px solid #cccccc;">
        <tbody>
            <tr>
                <th><label><?php _e('image display','wp-mas-posts'); ?></label></th>
                <td>
                    <input id="wpmp-image-display" type="checkbox" name="post_image_display" value="1" <?php checked($image['display']); ?>/>
                    <label for="wpmp-image-display"><?php _e('display', 'wp-mas-posts'); ?></label>
                </td>
            </tr>

            <tr>
                <th><?php _e('image size','wp-mas-posts'); ?></th>
                <td>
                    <select name="post_image_size">
                        <option value="<?php echo esc_attr('thumbnail'); ?>" <?php echo ($image['size'] == 'thumbnail') ? 'selected' : ''; ?>><?php _e('small', 'wp-mas-posts'); ?></option>
                        <option value="<?php echo esc_attr('medium'); ?>" <?php echo ($image['size'] == 'medium') ? 'selected' : ''; ?>><?php _e('medium', 'wp-mas-posts'); ?></option>
                        <option value="<?php echo esc_attr('large'); ?>" <?php echo ($image['size'] == 'large') ? 'selected' : ''; ?>><?php _e('large', 'wp-mas-posts'); ?></option>
                    </select>
                </td>
            </tr>
        </tbody>
    </table>

    <h2><?php _e('Post Image Styles','wp-mas-posts'); ?></h2>

    <table class="form-table" style="border-bottom: 1px solid #cccccc;">
        <tbody>
            <tr>
                <th><?php _e('height', 'wp-mas-posts'); ?></th>
                <td>
                    <fieldset>
                        <label>
                            <input id="wpmp-image-equal" type="radio" name="post_image_height" value="<?php echo esc_attr('equal'); ?>" <?php echo ($image['height'] == 'equal') ? 'checked' : ''; ?>/>
                            <label for="wpmp-image-equal"><?php _e('equal', 'wp-mas-posts'); ?></label><br/>
                            <input id="wpmp-image-auto" type="radio" name="post_image_height" value="<?php echo esc_attr('auto'); ?>" <?php echo ($image['height'] == 'auto') ? 'checked' : ''; ?>/>
                            <label for="wpmp-image-auto"><?php _e('auto', 'wp-mas-posts'); ?></label>
                        </label>
                    </fieldset>
                </td>
            </tr>

            <tr>
                <th><label for="wpmp-image-equal-size"><?php _e('equal image size', 'wp-mas-posts'); ?></label></th>
                <td>
                    <input id="wpmp-image-equal-size" class="small-text" type="number" name="post_image_equal_size" value="<?php echo esc_attr($image['equal_size']); ?>" min="0"/>
                </td>
            </tr>

            <tr>
                <th><label for="wpmp-image-border"><?php _e('border radius', 'wp-mas-posts'); ?></label></th>
                <td>
                    <input id="wpmp-image-border" class="small-text" type="number" name="post_image_border" value="<?php echo esc_attr($image['br']); ?>" min="0"/>
                </td>
            </tr>
        </tbody>
    </table>

    <?php wp_nonce_field('mas_posts_image', 'mas_posts_image'); ?>

    <p>
        <input class="button-primary" type="submit" name="submit" value="<?php esc_attr_e('save settings', 'wp-mas-posts'); ?>"/>
        <input class="button" type="submit" name="default_post_image" value="<?php esc_attr_e('set as default', 'wp-mas-posts'); ?>"/>
    </p>
</form>
