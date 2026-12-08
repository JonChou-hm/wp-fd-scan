<?php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

function lemovecata_admin_page(): void {
    if (!current_user_can('edit_posts')) {
        wp_die(esc_html__('您没有足够的权限访问此页面。', 'lemovecata'));
    }

    $supported = lemovecata_get_supported_post_types();
    if (empty($supported)) {
        echo '<div class="wrap"><h1>' . esc_html(get_admin_page_title()) . '</h1>';
        echo '<p>' . esc_html__('当前没有可用的文章类型或分类法，无法使用此功能。', 'lemovecata') . '</p></div>';
        return;
    }

    $default = lemovecata_get_default_context();
    ?>
    <div class="wrap">
        <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
        <p class="lemovecata-nav-links">
            <?php esc_html_e('可将多篇内容批量移动到指定分类。', 'lemovecata'); ?>
            <a href="https://www.laojiang.me/lemovecata.html" target="_blank" rel="noopener noreferrer"><?php esc_html_e('插件介绍', 'lemovecata'); ?></a>
        </p>
        <div class="lemovecata-container">
            <form id="lemovecata-form">
                <div class="lemovecata-filters">
                    <select name="post_type" id="lemovecata-post-type" class="postform">
                        <?php foreach ($supported as $post_type => $data) : ?>
                        <option value="<?php echo esc_attr($post_type); ?>" <?php selected($default['post_type'], $post_type); ?>>
                            <?php echo esc_html($data['label']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <select name="taxonomy" id="lemovecata-taxonomy" class="postform"></select>
                    <input type="text" name="search" placeholder="<?php esc_attr_e('搜索...', 'lemovecata'); ?>" class="regular-text">
                    <select name="category" id="lemovecata-filter-term" class="postform">
                        <option value=""><?php esc_html_e('所有分类', 'lemovecata'); ?></option>
                    </select>
                    <button type="button" class="button" id="lemovecata-search"><?php esc_html_e('搜索', 'lemovecata'); ?></button>
                </div>

                <div class="lemovecata-posts-container">
                    <div class="lemovecata-loading" style="display: none;">
                        <span class="spinner is-active"></span>
                        <span class="loading-text"><?php esc_html_e('加载中...', 'lemovecata'); ?></span>
                    </div>
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <td class="manage-column column-cb check-column">
                                    <input type="checkbox" id="lemovecata-select-all">
                                </td>
                                <th><?php esc_html_e('标题', 'lemovecata'); ?></th>
                                <th id="lemovecata-terms-column"><?php esc_html_e('当前分类', 'lemovecata'); ?></th>
                                <th><?php esc_html_e('作者', 'lemovecata'); ?></th>
                                <th><?php esc_html_e('日期', 'lemovecata'); ?></th>
                            </tr>
                        </thead>
                        <tbody id="lemovecata-posts-list"></tbody>
                    </table>
                    <div class="tablenav bottom">
                        <div class="tablenav-pages" id="lemovecata-pagination"></div>
                    </div>
                </div>

                <div class="lemovecata-target">
                    <select name="target_category" id="lemovecata-target-term" class="postform" required>
                        <option value=""><?php esc_html_e('选择目标分类...', 'lemovecata'); ?></option>
                    </select>
                    <label class="lemovecata-keep-original">
                        <input type="checkbox" name="keep_original" value="1" checked>
                        <?php esc_html_e('保留原有分类', 'lemovecata'); ?>
                    </label>
                    <button type="submit" class="button button-primary" id="lemovecata-move" disabled>
                        <?php esc_html_e('移动到选定分类', 'lemovecata'); ?>
                    </button>
                </div>
            </form>
        </div>

        <div id="lemovecata-notice" class="notice" style="display: none;"><p></p></div>

        <footer class="lemovecata-footer">
            <div class="lemovecata-footer-follow">
                <img
                    class="lemovecata-footer-qr-img"
                    src="<?php echo esc_url(LEMOVECATA_PLUGIN_URL . 'assets/images/wechat.png'); ?>"
                    width="150"
                    height="150"
                    alt="<?php esc_attr_e('老蒋朋友圈二维码', 'lemovecata'); ?>"
                />
                <p class="lemovecata-footer-tip"><?php esc_html_e('关注「老蒋朋友圈」聊 网站、运营、创业、AI。', 'lemovecata'); ?></p>
            </div>
            <p class="lemovecata-footer-copy">
                2026 ©
                <a href="https://www.laojiang.me/" target="_blank" rel="noopener noreferrer"><?php esc_html_e('老蒋工作室', 'lemovecata'); ?></a>
                <span class="lemovecata-footer-sep" aria-hidden="true">·</span>
                <?php esc_html_e('公众号：老蒋朋友圈 / QQ群：747209849', 'lemovecata'); ?>
            </p>
        </footer>
    </div>
    <?php
}
