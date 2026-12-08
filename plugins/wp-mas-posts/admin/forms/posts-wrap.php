<?php
$nonce = isset($_POST['mas_posts_wrap']) and wp_verify_nonce($_POST['mas_posts_wrap'], 'mas_posts_wrap');

if (isset($_POST['submit']) and $nonce) {
    $bgt = isset($_POST['posts_wrap_bgt']) ? true : false;

    $posts_wrap_data = array(
        'bgt' => $bgt,
        'bg' => sanitize_hex_color($_POST['posts_wrap_bg']),
        'pt' => wpmp_number($_POST['posts_wrap_padding']['pt']),
        'pr' => wpmp_number($_POST['posts_wrap_padding']['pr']),
        'pb' => wpmp_number($_POST['posts_wrap_padding']['pb']),
        'pl' => wpmp_number($_POST['posts_wrap_padding']['pl']),
    );

    $change = update_option('mas_post_wrap', $posts_wrap_data);
}

if (isset($_POST['default_post_wrap']) and $nonce) {
    $change = delete_option('mas_post_wrap');
}

$wrap = wpmp_wrap_options();
?>

<?php if ((isset($_POST['submit']) or isset($_POST['default_post_wrap'])) and !$nonce): ?>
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
    <h2><?php _e('Posts Wrap Styles','wp-mas-posts'); ?></h2>

    <table class="form-table" style="border-bottom: 1px solid #cccccc;">
        <tbody>
            <tr>
                <th><label><?php _e('background color', 'wp-mas-posts'); ?></label></th>
                <td>
                    <input id="wpmp-wrap-bgt" type="checkbox" name="posts_wrap_bgt" value="1" <?php checked($wrap['bgt']); ?>/>
                    <label for="wpmp-wrap-bgt"><?php _e('transparent (disable custom color)', 'wp-mas-posts'); ?></label>&nbsp;&nbsp;
                    <input id="wpmp-wrap-bg" type="color" name="posts_wrap_bg" value="<?php echo esc_attr($wrap['bg']); ?>"/>
                    <label for="wpmp-wrap-bg"><?php _e('custom color', 'wp-mas-posts'); ?></label>
                </td>
            </tr>

            <tr>
                <th><label><?php _e('padding', 'wp-mas-posts'); ?></label></th>
                <td>
                    <label><?php _e('top', 'wp-mas-posts'); ?></label>
                    <input id="wpmp-wrap-padding-top" class="small-text" type="number" name="posts_wrap_padding[pt]" value="<?php echo esc_attr($wrap['pt']); ?>" min="0"/>
                    <label><?php _e('right', 'wp-mas-posts'); ?></label>
                    <input id="wpmp-wrap-padding-right" class="small-text" type="number" name="posts_wrap_padding[pr]" value="<?php echo esc_attr($wrap['pr']); ?>" min="0"/>
                    <label><?php _e('bottom', 'wp-mas-posts'); ?></label>
                    <input id="wpmp-wrap-padding-bottom" class="small-text" type="number" name="posts_wrap_padding[pb]" value="<?php echo esc_attr($wrap['pb']); ?>" min="0"/>
                    <label><?php _e('left', 'wp-mas-posts'); ?></label>
                    <input id="wpmp-wrap-padding-left" class="small-text" type="number" name="posts_wrap_padding[pl]" value="<?php echo esc_attr($wrap['pl']); ?>" min="0"/>
                </td>
            </tr>
        </tbody>
    </table>

    <?php wp_nonce_field('mas_posts_wrap', 'mas_posts_wrap'); ?>

    <p>
        <input class="button-primary" type="submit" name="submit" value="<?php esc_attr_e('save settings', 'wp-mas-posts'); ?>"/>
        <input class="button" type="submit" name="default_post_wrap" value="<?php esc_attr_e('set as default', 'wp-mas-posts'); ?>"/>
    </p>
</form>