<?php
if (! defined('ABSPATH')) {
    exit;
}
?>
<div class="wrap maildroppa-admin-wrap" data-maildroppa-page="tags">
    <h1 class="wp-heading-inline"><?php echo esc_html__('Subscribers', 'maildroppa'); ?></h1>
    <hr class="wp-header-end" />
    <?php include MAILDROPPA_PLUGIN_DIR . 'templates/partials/subscribers-tabs.php'; ?>

    <div id="maildroppa-tags-result" class="maildroppa-result" aria-live="polite"></div>

    <div class="maildroppa-layout-form-table">
        <div class="maildroppa-layout-form-table__form">
            <div class="maildroppa-box" id="maildroppa-tag-editor-panel">
                <div class="maildroppa-box__body">
                    <h2 class="maildroppa-audience-form-title" id="maildroppa-tag-editor-title"><?php echo esc_html__('Add New Tag', 'maildroppa'); ?></h2>
                    <p class="maildroppa-box__intro"><?php echo esc_html__('Tags group subscribers, e.g. by interest or where they signed up.', 'maildroppa'); ?></p>

                    <form id="maildroppa-tag-editor-form" class="maildroppa-audience-form" aria-labelledby="maildroppa-tag-editor-title">
                        <input type="hidden" name="id" value="" />
                        <div class="maildroppa-audience-form__field">
                            <label for="maildroppa-tag-name"><?php echo esc_html__('Name', 'maildroppa'); ?></label>
                            <input type="text" name="name" id="maildroppa-tag-name" class="widefat" placeholder="<?php echo esc_attr__('e.g. Webinar attendee', 'maildroppa'); ?>" required />
                        </div>

                        <div class="maildroppa-audience-form__actions">
                            <button type="submit" class="button button-primary"><?php echo esc_html__('Add New Tag', 'maildroppa'); ?></button>
                            <button type="button" class="button-link maildroppa-audience-cancel" id="maildroppa-tag-editor-cancel" hidden><?php echo esc_html__('Cancel', 'maildroppa'); ?></button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="maildroppa-audience-list">
            <div class="maildroppa-audience-list__top">
                <ul class="subsubsub maildroppa-audience-views" id="maildroppa-tags-views" hidden>
                    <li>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=maildroppa-tags')); ?>" data-tag-view="active" class="current" aria-current="page">
                            <?php echo esc_html__('Active', 'maildroppa'); ?>
                            <span class="count">(<span data-tag-view-count="active">0</span>)</span>
                        </a> |
                    </li>
                    <li>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=maildroppa-tags&status=archived')); ?>" data-tag-view="archived">
                            <?php echo esc_html__('Archived', 'maildroppa'); ?>
                            <span class="count">(<span data-tag-view-count="archived">0</span>)</span>
                        </a>
                    </li>
                </ul>
                <p class="search-box maildroppa-audience-search">
                    <label class="screen-reader-text" for="maildroppa-tags-search"><?php echo esc_html__('Search tags', 'maildroppa'); ?></label>
                    <input type="search" id="maildroppa-tags-search" placeholder="<?php echo esc_attr__('Search tags', 'maildroppa'); ?>" aria-controls="maildroppa-tags-table-body" />
                </p>
            </div>
            <table class="wp-list-table widefat fixed striped table-view-list maildroppa-audience-table">
                <caption class="screen-reader-text" id="maildroppa-tags-table-caption" tabindex="-1"><?php echo esc_html__('Tags list', 'maildroppa'); ?></caption>
                <thead>
                    <tr>
                        <th scope="col" class="column-primary"><?php echo esc_html__('Name', 'maildroppa'); ?></th>
                        <th scope="col" class="maildroppa-audience-table__status"><?php echo esc_html__('Status', 'maildroppa'); ?></th>
                    <th scope="col"><?php echo esc_html__('Subscribers (all statuses)', 'maildroppa'); ?></th>
                    </tr>
                </thead>
                <tbody id="maildroppa-tags-table-body">
                    <tr class="no-items">
                        <td colspan="3"><?php echo esc_html__('Loading...', 'maildroppa'); ?></td>
                    </tr>
                </tbody>
            </table>
            <p class="maildroppa-audience-footnote"><?php echo esc_html__('Archived tags can’t be newly assigned. Subscribers who already have an archived tag keep it, and you can restore the tag anytime.', 'maildroppa'); ?></p>
        </div>
    </div>
</div>
