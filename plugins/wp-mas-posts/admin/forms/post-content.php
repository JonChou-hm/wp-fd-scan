<?php
$nonce = isset($_POST['mas_posts_content']) and wp_verify_nonce($_POST['mas_posts_content'], 'mas_posts_content');

if (isset($_POST['submit']) and $nonce) {
    $bgt = (isset($_POST['post_content_bgt'])) ? true : false;

    $post_content_data = array(
        'bgt'=> $bgt,
        'bg' => sanitize_hex_color($_POST['post_content_bg']),
        'pt' => wpmp_number($_POST['post_content_padding']['pt']),
        'pr' => wpmp_number($_POST['post_content_padding']['pr']),
        'pb' => wpmp_number($_POST['post_content_padding']['pb']),
        'pl' => wpmp_number($_POST['post_content_padding']['pl']),
        'cat_order' => wpmp_number($_POST['post_cat_order']),
        'title_order' => wpmp_number($_POST['post_title_order']),
        'exc_order' => wpmp_number($_POST['post_excerpt_order']),
        'more_order' => wpmp_number($_POST['post_read_more_order']),
    );

    $change = update_option('mas_post_content', $post_content_data);
}

if (isset($_POST['default_post_content']) and $nonce) {
    $change = delete_option('mas_post_content');
}

$content = wpmp_post_content_options();
?>

<?php if ((isset($_POST['submit']) or isset($_POST['default_post_content'])) and !$nonce): ?>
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
    <h2><?php _e('Post Content Styles','wp-mas-posts'); ?></h2>

    <table class="form-table" style="border-bottom: 1px solid #cccccc;">
        <tbody>
            <tr>
                <th><label><?php _e('background color', 'wp-mas-posts'); ?></label></th>
                <td>
                    <input id="wpmp-content-bgt" type="checkbox" name="post_content_bgt" value="1" <?php checked($content['bgt']); ?>/>
                    <label for="wpmp-content-bgt"><?php _e('transparent (disable custom color)', 'wp-mas-posts'); ?></label>&nbsp;&nbsp;
                    <input id="wpmp-content-bg" type="color" name="post_content_bg" value="<?php echo esc_attr($content['bg']); ?>"/>
                    <label for="wpmp-content-bg"><?php _e('custom color', 'wp-mas-posts'); ?></label>
                </td>
            </tr>

            <tr>
                <th><?php _e('padding', 'wp-mas-posts'); ?></th>
                <td>
                    <label><?php _e('top', 'wp-mas-posts'); ?></label>
                    <input class="small-text" type="number" name="post_content_padding[pt]" value="<?php echo esc_attr($content['pt']); ?>" min="0"/>
                    <label><?php _e('right', 'wp-mas-posts'); ?></label>
                    <input class="small-text" type="number" name="post_content_padding[pr]" value="<?php echo esc_attr($content['pr']) ;?>" min="0"/>
                    <label><?php _e('bottom', 'wp-mas-posts'); ?></label>
                    <input class="small-text" type="number" name="post_content_padding[pb]" value="<?php echo esc_attr($content['pb']); ?>" min="0"/>
                    <label><?php _e('left', 'wp-mas-posts'); ?></label>
                    <input class="small-text" type="number" name="post_content_padding[pl]" value="<?php echo esc_attr($content['pl']); ?>" min="0"/>
                </td>
            </tr>

            <tr>
                <th><label><?php _e('content elements order', 'wp-mas-posts'); ?></label></th>
                <td>
                    <label for="wpmp-cat-order"><?php _e('category', 'wp-mas-posts'); ?></label>
                    <input id="wpmp-cat-order" class="small-text" type="number" name="post_cat_order" value="<?php echo esc_attr($content['cat_order']); ?>" min="1" max="4"/>
                    <label for="wpmp-title-order"><?php _e('title', 'wp-mas-posts'); ?></label>
                    <input id="wpmp-title-order" class="small-text" type="number" name="post_title_order" value="<?php echo esc_attr($content['title_order']); ?>" min="1" max="4"/>
                    <label for="wpmp-excerpt-order"><?php _e('excerpt', 'wp-mas-posts'); ?></label>
                    <input id="wpmp-excerpt-order" class="small-text" type="number" name="post_excerpt_order" value="<?php echo esc_attr($content['exc_order']); ?>" min="1" max="4"/>
                    <label for="wpmp-read-more-order"><?php _e('read more', 'wp-mas-posts'); ?></label>
                    <input id="wpmp-read-more-order" class="small-text" type="number" name="post_read_more_order" value="<?php echo esc_attr($content['more_order']); ?>" min="1" max="4"/>
                </td>
            </tr>
        </tbody>
    </table>

    <?php wp_nonce_field('mas_posts_content', 'mas_posts_content'); ?>

    <p>
        <input class="button-primary" type="submit" name="submit" value="<?php esc_attr_e('save settings', 'wp-mas-posts'); ?>"/>
        <input class="button" type="submit" name="default_post_content" value="<?php esc_attr_e('set as default', 'wp-mas-posts'); ?>"/>
    </p>
</form>