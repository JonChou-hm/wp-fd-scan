<?php
$nonce = isset($_POST['mas_posts_header']) and wp_verify_nonce($_POST['mas_posts_header'], 'mas_posts_header');

if (isset($_POST['submit']) and $nonce) {
    $bgt = isset($_POST['post_header_bgt']) ? true : false;

    $post_header_data = array(
        'bgt' => $bgt,
        'bg' => sanitize_hex_color($_POST['post_header_bg']),
        'pt' => wpmp_number($_POST['post_header_padding']['pt']),
        'pr' => wpmp_number($_POST['post_header_padding']['pr']),
        'pb' => wpmp_number($_POST['post_header_padding']['pb']),
        'pl' => wpmp_number($_POST['post_header_padding']['pl']),
    );

    $change = update_option('mas_post_header', $post_header_data);
}

if (isset($_POST['default_post_header']) and $nonce) {
    $change = delete_option('mas_post_header');
}

$header = wpmp_post_header_options();
?>

<?php if ((isset($_POST['submit']) or isset($_POST['default_post_header'])) and !$nonce): ?>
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
    <h2><?php _e('Post Header Styles','wp-mas-posts'); ?></h2>

    <table class="form-table" style="border-bottom: 1px solid #cccccc;">
        <tbody>
            <tr>
                <th><?php _e('background color', 'wp-mas-posts'); ?></th>
                <td>
                    <input id="wpmp-header-bgt" type="checkbox" name="post_header_bgt" value="1" <?php checked($header['bgt']); ?>/>
                    <label for="wpmp-header-bgt"><?php _e('transparent (disable custom color)', 'wp-mas-posts'); ?></label>&nbsp;&nbsp;
                    <input id="wpmp-header-bg" type="color" name="post_header_bg" value="<?php echo esc_attr($header['bg']); ?>"/>
                    <label for="wpmp-header-bg"><?php _e('custom color', 'wp-mas-posts'); ?></label>
                </td>
            </tr>

            <tr>
                <th><?php _e('padding', 'wp-mas-posts'); ?></th>
                <td>
                    <label><?php _e('top', 'wp-mas-posts'); ?></label>
                    <input class="small-text" type="number" name="post_header_padding[pt]" value="<?php echo esc_attr($header['pt']); ?>" min="0"/>
                    <label><?php _e('right', 'wp-mas-posts'); ?></label>
                    <input class="small-text" type="number" name="post_header_padding[pr]" value="<?php echo esc_attr($header['pr']); ?>" min="0"/>
                    <label><?php _e('bottom', 'wp-mas-posts'); ?></label>
                    <input class="small-text" type="number" name="post_header_padding[pb]" value="<?php echo esc_attr($header['pb']); ?>" min="0"/>
                    <label><?php _e('left', 'wp-mas-posts'); ?></label>
                    <input class="small-text" type="number" name="post_header_padding[pl]" value="<?php echo esc_attr($header['pl']); ?>" min="0"/>
                </td>
            </tr>
        </tbody>
    </table>

    <?php wp_nonce_field('mas_posts_header', 'mas_posts_header'); ?>

    <p>
        <input class="button-primary" type="submit" name="submit" value="<?php esc_attr_e('save settings', 'wp-mas-posts'); ?>"/>
        <input class="button" type="submit" name="default_post_header" value="<?php esc_attr_e('set as default', 'wp-mas-posts'); ?>"/>
    </p>
</form>