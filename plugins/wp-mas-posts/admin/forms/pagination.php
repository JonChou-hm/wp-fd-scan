<?php
$nonce = isset($_POST['mas_posts_pagination']) and wp_verify_nonce($_POST['mas_posts_pagination'], 'mas_posts_pagination');
$change = array();

if (isset($_POST['submit']) and $nonce) {
    $p_display = isset($_POST['posts_p_display']) ? true : false;
    $p_wrap_bgt = isset($_POST['posts_pw_bgt']) ? true : false;
    $valid_align = array('left', 'center', 'right');

    if (in_array($_POST['posts_p_align'], $valid_align)) {
        $align_value = sanitize_text_field($_POST['posts_p_align']);
    } else {
        $align_value = 'center';
    }

    $pw_data = array(
        'display' => $p_display,
        'bgt' => $p_wrap_bgt,
        'bg' => sanitize_hex_color($_POST['posts_pw_bg']),
        'mt' => intval($_POST['posts_pw_margin']['mt']),
        'mb' => intval($_POST['posts_pw_margin']['mb']),
        'pt' => wpmp_number($_POST['posts_pw_padding']['pt']),
        'pr' => wpmp_number($_POST['posts_pw_padding']['pr']),
        'pb' => wpmp_number($_POST['posts_pw_padding']['pb']),
        'pl' => wpmp_number($_POST['posts_pw_padding']['pl']),
        'align' => $align_value,
        'br' => wpmp_number($_POST['posts_pw_br']),
    );

    $change['mas_posts_p_wrap'] = update_option('mas_posts_p_wrap', $pw_data);

    $ppn_display = isset($_POST['posts_ppn_display']) ? true : false;
    $ppn_bgt = isset($_POST['posts_ppn_bgt']) ? true : false;

    $ppn_default = array(
        'display' => $ppn_display,
        'prev_text' => sanitize_text_field($_POST['posts_p_prev_text']),
        'next_text' => sanitize_text_field($_POST['posts_p_next_text']),
        'bgt' => $ppn_bgt,
        'bg' => sanitize_hex_color($_POST['posts_ppn_bg']),
        'py' => wpmp_number($_POST['posts_ppn_padding']['py']),
        'px' => wpmp_number($_POST['posts_ppn_padding']['px']),
        'color' => sanitize_hex_color($_POST['posts_ppn_text_color']),
        'font_size' => wpmp_number($_POST['posts_ppn_font_size']),
        'br' => wpmp_number($_POST['posts_ppn_br'])
    );

    $change['mas_posts_ppn'] = update_option('mas_posts_ppn', $ppn_default);

    $pn_display = isset($_POST['posts_pn_display']) ? true : false;
    $pn_bgt = isset($_POST['posts_pn_bgt']) ? true : false;

    $pn_default = array(
        'display' => $pn_display,
        'bgt' => $pn_bgt,
        'bg' => sanitize_hex_color($_POST['posts_pn_bg']),
        'py' => wpmp_number($_POST['posts_pn_padding']['py']),
        'px' => wpmp_number($_POST['posts_pn_padding']['px']),
        'color' => sanitize_hex_color($_POST['posts_pn_text_color']),
        'font_size' => wpmp_number($_POST['posts_pn_font_size']),
        'br' => wpmp_number($_POST['posts_pn_br']),
    );

    $change['mas_posts_p_numbers'] = update_option('mas_posts_p_numbers', $pn_default);

    $pd_display = isset($_POST['posts_pd_display']) ? true : false;
    $pd_bgt = isset($_POST['posts_pd_bgt']) ? true : false;

    $pd_default = array(
        'display' => $pd_display,
        'bgt' => $pd_bgt,
        'bg' => sanitize_hex_color($_POST['posts_pd_bg']),
        'py' => wpmp_number($_POST['posts_pd_padding']['py']),
        'px' => wpmp_number($_POST['posts_pd_padding']['px']),
        'color' => sanitize_hex_color($_POST['posts_pd_text_color']),
        'br' => wpmp_number($_POST['posts_pd_br']),
    );

    $change['mas_posts_p_dots'] = update_option('mas_posts_p_dots', $pd_default);

    $pc_bgt = isset($_POST['posts_pc_bgt']) ? true : false;

    $pc_default = array(
        'bgt' => $pc_bgt,
        'bg' => sanitize_hex_color($_POST['posts_pc_bg']),
        'color' => sanitize_hex_color($_POST['posts_pc_text_color'])
    );

    $change['mas_posts_p_current'] = update_option('mas_posts_p_current', $pc_default);
}

if (isset($_POST['default_post_pagination']) and $nonce) {
    $change['mas_posts_p_wrap'] = delete_option('mas_posts_p_wrap');
    $change['mas_posts_ppn'] = delete_option('mas_posts_ppn');
    $change['mas_posts_p_dots'] = delete_option('mas_posts_p_dots');
    $change['mas_posts_p_numbers'] = delete_option('mas_posts_p_numbers');
    $change['mas_posts_p_current'] = delete_option('mas_posts_p_current');
}

$pw = wpmp_pagination_options('pw');
$ppn = wpmp_pagination_options('ppn');
$pn = wpmp_pagination_options('pn');
$pd = wpmp_pagination_options('pd');
$pc = wpmp_pagination_options('pc');
?>

<?php if ((isset($_POST['submit']) or isset($_POST['default_post_pagination'])) and !$nonce): ?>
    <div class="notice error is-dismissible">
        <p><strong><?php _e('invalid request.', 'wp-mas-posts'); ?></strong></p>
    </div>
<?php endif; ?>

<?php if (in_array(true, $change)): ?>
    <div class="notice updated is-dismissible">
        <p><strong><?php _e('settings saved.', 'wp-mas-posts'); ?></strong></p>
    </div>
<?php endif; ?>

<form action="" method="post">
    <h2><?php _e('Pagination Settings','wp-mas-posts'); ?></h2>

    <table class="form-table" style="border-bottom: 1px solid #cccccc;">
        <tbody>
            <tr>
                <th><label><?php _e('pagination display','wp-mas-posts'); ?></label></th>
                <td>
                    <input id="wpmp-p-display" type="checkbox" name="posts_p_display" value="1" <?php checked($pw['display']); ?>/>
                    <label for="wpmp-p-display"><?php _e('display', 'wp-mas-posts'); ?></label>
                </td>
            </tr>

            <tr>
                <th><label><?php _e('prev & next display','wp-mas-posts'); ?></label></th>
                <td>
                    <input id="wpmp-ppn-display" type="checkbox" name="posts_ppn_display" value="1" <?php checked($ppn['display']); ?>/>
                    <label for="wpmp-ppn-display"><?php _e('display', 'wp-mas-posts'); ?></label>
                </td>
            </tr>

            <tr>
                <th><label><?php _e('pagination dots','wp-mas-posts'); ?></label></th>
                <td>
                    <input id="wpmp-pd-display" type="checkbox" name="posts_pd_display" value="1" <?php checked($pd['display']); ?>/>
                    <label for="wpmp-pd-display"><?php _e('display', 'wp-mas-posts'); ?></label>
                </td>
            </tr>

            <tr>
                <th><label><?php _e('previous text','wp-mas-posts'); ?></label></th>
                <td>
                    <input id="wpmp-p-prev-text" type="text" name="posts_p_prev_text" value="<?php echo esc_attr($ppn['prev_text']); ?>"/>
                </td>
            </tr>

            <tr>
                <th><label><?php _e('next text','wp-mas-posts'); ?></label></th>
                <td>
                    <input id="wpmp-p-next-text" type="text" name="posts_p_next_text" value="<?php echo esc_attr($ppn['next_text']); ?>"/>
                </td>
            </tr>
        </tbody>
    </table>

    <h2><?php _e('Pagination Wrap Styles','wp-mas-posts'); ?></h2>

    <table class="form-table" style="border-bottom: 1px solid #cccccc;">
        <tbody>
            <tr>
                <th><label><?php _e('background color', 'wp-mas-posts'); ?></label></th>
                <td>
                    <input id="wpmp-pw-bgt" type="checkbox" name="posts_pw_bgt" value="1" <?php checked($pw['bgt']); ?>/>
                    <label for="wpmp-pw-bgt"><?php _e('transparent (disable custom color)', 'wp-mas-posts'); ?></label>&nbsp;&nbsp;
                    <input id="wpmp-pw-bg" type="color" name="posts_pw_bg" value="<?php echo esc_attr($pw['bg']); ?>"/>
                    <label for="wpmp-pw-bg"><?php _e('custom color', 'wp-mas-posts'); ?></label>
                </td>
            </tr>

            <tr>
                <th><?php _e('margin', 'wp-mas-posts'); ?></th>
                <td>
                    <label><?php _e('top', 'wp-mas-posts'); ?></label>
                    <input class="small-text" type="number" name="posts_pw_margin[mt]" value="<?php echo esc_attr($pw['mt']); ?>" min="0"/>
                    <label><?php _e('bottom', 'wp-mas-posts'); ?></label>
                    <input class="small-text" type="number" name="posts_pw_margin[mb]" value="<?php echo esc_attr($pw['mb']) ;?>" min="0"/>
                </td>
            </tr>

            <tr>
                <th><?php _e('padding', 'wp-mas-posts'); ?></th>
                <td>
                    <label><?php _e('top', 'wp-mas-posts'); ?></label>
                    <input class="small-text" type="number" name="posts_pw_padding[pt]" value="<?php echo esc_attr($pw['pt']); ?>" min="0"/>
                    <label><?php _e('right', 'wp-mas-posts'); ?></label>
                    <input class="small-text" type="number" name="posts_pw_padding[pr]" value="<?php echo esc_attr($pw['pr']) ;?>" min="0"/>
                    <label><?php _e('bottom', 'wp-mas-posts'); ?></label>
                    <input class="small-text" type="number" name="posts_pw_padding[pb]" value="<?php echo esc_attr($pw['pb']); ?>" min="0"/>
                    <label><?php _e('left', 'wp-mas-posts'); ?></label>
                    <input class="small-text" type="number" name="posts_pw_padding[pl]" value="<?php echo esc_attr($pw['pl']) ;?>" min="0"/>
                </td>
            </tr>

            <tr>
                <th><label><?php _e('align', 'wp-mas-posts'); ?></label></th>
                <td>
                    <fieldset>
                        <label>
                            <input id="wpmp-p-align-left" type="radio" name="posts_p_align" value="left" <?php echo ($pw['align'] == 'left') ? 'checked' : ''; ?>/>
                            <label for="wpmp-p-align-left"><?php _e('left', 'wp-mas-posts'); ?></label><br/>
                            <input id="wpmp-p-align-center" type="radio" name="posts_p_align" value="center" <?php echo ($pw['align'] == 'center') ? 'checked' : ''; ?>/>
                            <label for="wpmp-p-align-center"><?php _e('center', 'wp-mas-posts'); ?></label><br/>
                            <input id="wpmp-p-align-right" type="radio" name="posts_p_align" value="right" <?php echo ($pw['align'] == 'right') ? 'checked' : ''; ?>/>
                            <label for="wpmp-p-align-right"><?php _e('right', 'wp-mas-posts'); ?></label>
                        </label>
                    </fieldset>
                </td>
            </tr>

            <tr>
                <th><label for="wpmp-pw-br"><?php _e('border radius', 'wp-mas-posts'); ?></label></th>
                <td><input id="wpmp-pw-br" class="small-text" type="number" name="posts_pw_br" value="<?php echo esc_attr($pw['br']); ?>" min="0"/></td>
            </tr>
        </tbody>
    </table>

    <h2><?php _e('Prev & Next Styles','wp-mas-posts'); ?></h2>

    <table class="form-table" style="border-bottom: 1px solid #cccccc;">
        <tbody>
            <tr>
                <th><label><?php _e('background color', 'wp-mas-posts'); ?></label></th>
                <td>
                    <input id="wpmp-ppn-bgt" type="checkbox" name="posts_ppn_bgt" value="1" <?php checked($ppn['bgt']); ?>/>
                    <label for="wpmp-ppn-bgt"><?php _e('transparent (disable custom color)', 'wp-mas-posts'); ?></label>&nbsp;&nbsp;
                    <input id="wpmp-ppn-bg" type="color" name="posts_ppn_bg" value="<?php echo esc_attr($ppn['bg']); ?>"/>
                    <label for="wpmp-ppn-bg"><?php _e('custom color', 'wp-mas-posts'); ?></label>
                </td>
            </tr>

            <tr>
                <th><?php _e('padding', 'wp-mas-posts'); ?></th>
                <td>
                    <label><?php _e('paddind-y', 'wp-mas-posts'); ?></label>
                    <input class="small-text" type="number" name="posts_ppn_padding[py]" value="<?php echo esc_attr($ppn['py']); ?>" min="0"/>
                    <label><?php _e('paddind-x', 'wp-mas-posts'); ?></label>
                    <input class="small-text" type="number" name="posts_ppn_padding[px]" value="<?php echo esc_attr($ppn['px']) ;?>" min="0"/>
                </td>
            </tr>

            <tr>
                <th><?php _e('text color', 'wp-mas-posts'); ?></th>
                <td>
                    <input id="wpmp-ppn-text-color" type="color" name="posts_ppn_text_color" value="<?php echo esc_attr($ppn['color']); ?>"/>
                </td>
            </tr>

            <tr>
                <th><label for="wpmp-ppn-font-size"><?php _e('font size', 'wp-mas-posts'); ?></label></th>
                <td><input id="wpmp-ppn-font-size" class="small-text" type="number" name="posts_ppn_font_size" value="<?php echo esc_attr($ppn['font_size']); ?>" min="0"/></td>
            </tr>

            <tr>
                <th><label for="wpmp-ppn-br"><?php _e('border radius', 'wp-mas-posts'); ?></label></th>
                <td><input id="wpmp-ppn-br" class="small-text" type="number" name="posts_ppn_br" value="<?php echo esc_attr($ppn['br']); ?>" min="0"/></td>
            </tr>
        </tbody>
    </table>

    <h2><?php _e('Dots Styles','wp-mas-posts'); ?></h2>

    <table class="form-table" style="border-bottom: 1px solid #cccccc;">
        <tbody>
            <tr>
                <th><label><?php _e('background color', 'wp-mas-posts'); ?></label></th>
                <td>
                    <input id="wpmp-pd-bgt" type="checkbox" name="posts_pd_bgt" value="1" <?php checked($pd['bgt']); ?>/>
                    <label for="wpmp-pd-bgt"><?php _e('transparent (disable custom color)', 'wp-mas-posts'); ?></label>&nbsp;&nbsp;
                    <input id="wpmp-pd-bg" type="color" name="posts_pd_bg" value="<?php echo esc_attr($pd['bg']); ?>"/>
                    <label for="wpmp-pd-bg"><?php _e('custom color', 'wp-mas-posts'); ?></label>
                </td>
            </tr>

            <tr>
                <th><?php _e('padding', 'wp-mas-posts'); ?></th>
                <td>
                    <label><?php _e('paddind-y', 'wp-mas-posts'); ?></label>
                    <input class="small-text" type="number" name="posts_pd_padding[py]" value="<?php echo esc_attr($pd['py']); ?>" min="0"/>
                    <label><?php _e('paddind-x', 'wp-mas-posts'); ?></label>
                    <input class="small-text" type="number" name="posts_pd_padding[px]" value="<?php echo esc_attr($pd['px']) ;?>" min="0"/>
                </td>
            </tr>

            <tr>
                <th><?php _e('text color', 'wp-mas-posts'); ?></th>
                <td>
                    <input id="wpmp-pd-text-color" type="color" name="posts_pd_text_color" value="<?php echo esc_attr($pd['color']); ?>"/>
                </td>
            </tr>

            <tr>
                <th><label for="wpmp-pd-br"><?php _e('border radius', 'wp-mas-posts'); ?></label></th>
                <td><input id="wpmp-pd-br" class="small-text" type="number" name="posts_pd_br" value="<?php echo esc_attr($pd['br']); ?>" min="0"/></td>
            </tr>
        </tbody>
    </table>

    <h2><?php _e('Page Numbers Styles','wp-mas-posts'); ?></h2>

    <table class="form-table" style="border-bottom: 1px solid #cccccc;">
        <tbody>
            <tr>
                <th><label><?php _e('background color', 'wp-mas-posts'); ?></label></th>
                <td>
                    <input id="wpmp-pn-bgt" type="checkbox" name="posts_pn_bgt" value="1" <?php checked($pn['bgt']); ?>/>
                    <label for="wpmp-pn-bgt"><?php _e('transparent (disable custom color)', 'wp-mas-posts'); ?></label>&nbsp;&nbsp;
                    <input id="wpmp-pn-bg" type="color" name="posts_pn_bg" value="<?php echo esc_attr($pn['bg']); ?>"/>
                    <label for="wpmp-pn-bg"><?php _e('custom color', 'wp-mas-posts'); ?></label>
                </td>
            </tr>

            <tr>
                <th><?php _e('padding', 'wp-mas-posts'); ?></th>
                <td>
                    <label><?php _e('paddind-y', 'wp-mas-posts'); ?></label>
                    <input class="small-text" type="number" name="posts_pn_padding[py]" value="<?php echo esc_attr($pn['py']); ?>" min="0"/>
                    <label><?php _e('paddind-x', 'wp-mas-posts'); ?></label>
                    <input class="small-text" type="number" name="posts_pn_padding[px]" value="<?php echo esc_attr($pn['px']) ;?>" min="0"/>
                </td>
            </tr>

            <tr>
                <th><?php _e('text color', 'wp-mas-posts'); ?></th>
                <td>
                    <input id="wpmp-pn-text-color" type="color" name="posts_pn_text_color" value="<?php echo esc_attr($pn['color']); ?>"/>
                </td>
            </tr>

            <tr>
                <th><label for="wpmp-pn-font-size"><?php _e('font size', 'wp-mas-posts'); ?></label></th>
                <td><input id="wpmp-pn-font-size" class="small-text" type="number" name="posts_pn_font_size" value="<?php echo esc_attr($pn['font_size']); ?>" min="0"/></td>
            </tr>

            <tr>
                <th><label for="wpmp-pn-br"><?php _e('border radius', 'wp-mas-posts'); ?></label></th>
                <td><input id="wpmp-pn-br" class="small-text" type="number" name="posts_pn_br" value="<?php echo esc_attr($pn['br']); ?>" min="0"/></td>
            </tr>
        </tbody>
    </table>

    <h2><?php _e('Current Page Styles','wp-mas-posts'); ?></h2>

    <table class="form-table" style="border-bottom: 1px solid #cccccc;">
        <tbody>
            <tr>
                <th><label><?php _e('background color', 'wp-mas-posts'); ?></label></th>
                <td>
                    <input id="wpmp-pc-bgt" type="checkbox" name="posts_pc_bgt" value="1" <?php checked($pc['bgt']); ?>/>
                    <label for="wpmp-pc-bgt"><?php _e('transparent (disable custom color)', 'wp-mas-posts'); ?></label>&nbsp;&nbsp;
                    <input id="wpmp-pc-bg" type="color" name="posts_pc_bg" value="<?php echo esc_attr($pc['bg']); ?>"/>
                    <label for="wpmp-pc-bg"><?php _e('custom color', 'wp-mas-posts'); ?></label>
                </td>
            </tr>

            <tr>
                <th><?php _e('text color', 'wp-mas-posts'); ?></th>
                <td>
                    <input id="wpmp-pc-text-color" type="color" name="posts_pc_text_color" value="<?php echo esc_attr($pc['color']); ?>"/>
                </td>
            </tr>
        </tbody>
    </table>

    <?php wp_nonce_field('mas_posts_pagination', 'mas_posts_pagination'); ?>

    <p>
        <input class="button-primary" type="submit" name="submit" value="<?php esc_attr_e('save settings', 'wp-mas-posts'); ?>"/>
        <input class="button" type="submit" name="default_post_pagination" value="<?php esc_attr_e('set as default', 'wp-mas-posts'); ?>"/>
    </p>
</form>
