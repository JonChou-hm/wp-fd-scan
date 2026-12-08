<?php
$nonce = isset($_POST['mas_posts_footer']) and wp_verify_nonce($_POST['mas_posts_footer'], 'mas_posts_footer');

if (isset($_POST['submit']) and $nonce) {
    $footer_display = isset($_POST['post_footer_display']) ? true : false;
    $author_display = isset($_POST['post_author_display']) ? true : false;
    $date_display = isset($_POST['post_date_display']) ? true : false;
    $bgt = isset($_POST['post_footer_bgt']) ? true : false;

    $valid_footer_align_value = array('left', 'center', 'right');

    if (in_array($_POST['post_footer_align'], $valid_footer_align_value)) {
        $align_value = sanitize_text_field($_POST['post_footer_align']);
    } else {
        $align_value = 'left';
    }

    $post_footer_data = array(
        'footer_display' => $footer_display,
        'author_display' => $author_display,
        'date_display' => $date_display,
        'bgt' => $bgt,
        'bg' => sanitize_hex_color($_POST['post_footer_bg']),
        'pt' => wpmp_number($_POST['post_footer_padding']['pt']),
        'pr' => wpmp_number($_POST['post_footer_padding']['pr']),
        'pb' => wpmp_number($_POST['post_footer_padding']['pb']),
        'pl' => wpmp_number($_POST['post_footer_padding']['pl']),
        'text_color' => sanitize_hex_color($_POST['post_footer_text_color']),
        'text_align' => $align_value,
        'font_size' => wpmp_number($_POST['post_footer_font_size']),
        'bw' => wpmp_number($_POST['post_footer_bw']),
        'bc' => sanitize_hex_color($_POST['post_footer_bc']),
    );

    $change = update_option('mas_post_footer', $post_footer_data);
}

if (isset($_POST['default_post_footer']) and $nonce) {
    $change = delete_option('mas_post_footer');
}

$footer = wpmp_footer_options();
?>

<?php if ((isset($_POST['submit']) or isset($_POST['default_post_footer'])) and !$nonce): ?>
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
    <h2><?php _e('Post Footer Settings','wp-mas-posts'); ?></h2>

    <table class="form-table" style="border-bottom: 1px solid #cccccc;">
        <tbody>
            <tr>
                <th><label><?php _e('post footer display','wp-mas-posts'); ?></label></th>
                <td>
                    <input id="wpmp-footer-display" type="checkbox" name="post_footer_display" value="1" <?php checked($footer['footer_display']); ?>/>
                    <label for="wpmp-footer-display"><?php _e('display', 'wp-mas-posts'); ?></label>
                </td>
            </tr>

            <tr>
                <th><label><?php _e('post author display','wp-mas-posts'); ?></label></th>
                <td>
                    <input id="wpmp-author-display" type="checkbox" name="post_author_display" value="1" <?php checked($footer['author_display']); ?>/>
                    <label for="wpmp-author-display"><?php _e('display', 'wp-mas-posts'); ?></label>
                </td>
            </tr>

            <tr>
                <th><label><?php _e('post date display','wp-mas-posts'); ?></label></th>
                <td>
                    <input id="wpmp-date-display" type="checkbox" name="post_date_display" value="1" <?php checked($footer['date_display']); ?>/>
                    <label for="wpmp-date-display"><?php _e('display', 'wp-mas-posts'); ?></label>
                </td>
            </tr>
        </tbody>
    </table>

    <h2><?php _e('Post Footer Styles','wp-mas-posts'); ?></h2>

    <table class="form-table" style="border-bottom: 1px solid #cccccc;">
        <tbody>
            <tr>
                <th><label><?php _e('background color', 'wp-mas-posts'); ?></label></th>
                <td>
                    <input id="wpmp-footer-bgt" type="checkbox" name="post_footer_bgt" value="1" <?php checked($footer['bgt']); ?>/>
                    <label for="wpmp-footer-bgt"><?php _e('transparent (disable custom color)', 'wp-mas-posts'); ?></label>&nbsp;&nbsp;
                    <input id="wpmp-footer-bg" type="color" name="post_footer_bg" value="<?php echo esc_attr($footer['bg']); ?>"/>
                    <label for="wpmp-footer-bg"><?php _e('custom color', 'wp-mas-posts'); ?></label>
                </td>
            </tr>

            <tr>
                <th><?php _e('padding', 'wp-mas-posts'); ?></th>
                <td>
                    <label><?php _e('top', 'wp-mas-posts'); ?></label>
                    <input class="small-text" type="number" name="post_footer_padding[pt]" value="<?php echo esc_attr($footer['pt']); ?>" min="0"/>
                    <label><?php _e('right', 'wp-mas-posts'); ?></label>
                    <input class="small-text" type="number" name="post_footer_padding[pr]" value="<?php echo esc_attr($footer['pr']) ;?>" min="0"/>
                    <label><?php _e('bottom', 'wp-mas-posts'); ?></label>
                    <input class="small-text" type="number" name="post_footer_padding[pb]" value="<?php echo esc_attr($footer['pb']); ?>" min="0"/>
                    <label><?php _e('left', 'wp-mas-posts'); ?></label>
                    <input class="small-text" type="number" name="post_footer_padding[pl]" value="<?php echo esc_attr($footer['pl']); ?>" min="0"/>
                </td>
            </tr>

            <tr>
                <th><label for="wpmp-footer-text-color"><?php _e('text color', 'wp-mas-posts'); ?></label></th>
                <td><input id="wpmp-footer-text-color" type="color" name="post_footer_text_color" value="<?php echo esc_attr($footer['text_color']); ?>"/></td>
            </tr>

            <tr>
                <th><label><?php _e('text align', 'wp-mas-posts'); ?></label></th>
                <td>
                    <fieldset>
                        <label>
                            <input id="wpmp-footer-align-left" type="radio" name="post_footer_align" value="<?php echo esc_attr('left'); ?>" <?php echo ($footer['text_align'] == 'left') ? 'checked' : ''; ?>/>
                            <label for="wpmp-footer-align-left"><?php _e('left', 'wp-mas-posts'); ?></label><br/>
                            <input id="wpmp-footer-align-center" type="radio" name="post_footer_align" value="<?php echo esc_attr('center'); ?>" <?php echo ($footer['text_align'] == 'center') ? 'checked' : ''; ?>/>
                            <label for="wpmp-footer-align-center"><?php _e('center', 'wp-mas-posts'); ?></label><br/>
                            <input id="wpmp-footer-align-right" type="radio" name="post_footer_align" value="<?php echo esc_attr('right'); ?>" <?php echo ($footer['text_align'] == 'right') ? 'checked' : ''; ?>/>
                            <label for="wpmp-footer-align-right"><?php _e('right', 'wp-mas-posts'); ?></label>
                        </label>
                    </fieldset>
                </td>
            </tr>

            <tr>
                <th><label for="wpmp-footer-font-size"><?php _e('font size', 'wp-mas-posts'); ?></label></th>
                <td><input id="wpmp-footer-font-size" class="small-text" type="number" name="post_footer_font_size" value="<?php echo esc_attr($footer['font_size']); ?>" min="0"/></td>
            </tr>

            <tr>
                <th><label for="wpmp-footer-bw"><?php _e('border width', 'wp-mas-posts'); ?></label></th>
                <td><input id="wpmp-footer-bw" class="small-text" type="number" name="post_footer_bw" value="<?php echo esc_attr($footer['bw']); ?>" min="0"/></td>
            </tr>

            <tr>
                <th><label for="wpmp-footer-bc"><?php _e('border color', 'wp-mas-posts'); ?></label></th>
                <td><input id="wpmp-footer-bc" type="color" name="post_footer_bc" value="<?php echo esc_attr($footer['bc']); ?>"/></td>
            </tr>
        </tbody>
    </table>

    <?php wp_nonce_field('mas_posts_footer', 'mas_posts_footer'); ?>

    <p>
        <input class="button-primary" type="submit" name="submit" value="<?php esc_attr_e('save settings', 'wp-mas-posts'); ?>"/>
        <input class="button" type="submit" name="default_post_footer" value="<?php esc_attr_e('set as default', 'wp-mas-posts'); ?>"/>
    </p>
</form>