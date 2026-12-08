<?php
if (! defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included admin-template variables are scoped to the render method.

$subscriberPageUrl = admin_url('admin.php?page=maildroppa-subscriber');
$statusOptions = [
    'CONFIRMED'    => __('Confirmed', 'maildroppa'),
    'PENDING'      => __('Pending', 'maildroppa'),
    'UNSUBSCRIBED' => __('Unsubscribed', 'maildroppa'),
    'COLD'         => __('Cold', 'maildroppa'),
    'BOUNCED'      => __('Bounced', 'maildroppa'),
    'SOFT_BOUNCED' => __('Soft bounced', 'maildroppa'),
    'BLOCKED'      => __('Blocked', 'maildroppa'),
    'DELETED'      => __('Deleted', 'maildroppa'),
];
?>
<div class="wrap maildroppa-admin-wrap" data-maildroppa-page="subscribers">
    <?php if (isset($_GET['setup']) && $_GET['setup'] === 'done') : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Presentation only. ?>
        <div class="notice notice-success inline">
            <h2><?php echo esc_html__('Connection successful.', 'maildroppa'); ?></h2>
            <p><a class="button" href="<?php echo esc_url(admin_url('admin.php?page=maildroppa-forms')); ?>"><?php echo esc_html__('Signup Forms', 'maildroppa'); ?></a>
            <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=maildroppa-rss-newsletters')); ?>"><?php echo esc_html__('RSS Newsletters', 'maildroppa'); ?></a> <span class="description"><?php echo esc_html__('Optional', 'maildroppa'); ?></span></p>
        </div>
    <?php endif; ?>
    <h1 class="wp-heading-inline"><?php echo esc_html__('Subscribers', 'maildroppa'); ?></h1>
    <a href="<?php echo esc_url($subscriberPageUrl); ?>" class="page-title-action"><?php echo esc_html__('Add Subscriber', 'maildroppa'); ?></a>
    <span class="subtitle" id="maildroppa-subscribers-search-subtitle" hidden></span>
    <hr class="wp-header-end" />
    <?php include MAILDROPPA_PLUGIN_DIR . 'templates/partials/subscribers-tabs.php'; ?>
    <?php include MAILDROPPA_PLUGIN_DIR . 'templates/partials/subscriber-report.php'; ?>

    <div id="maildroppa-subscribers-result" class="maildroppa-result" aria-live="polite"></div>

    <div class="maildroppa-box maildroppa-empty" id="maildroppa-subscribers-empty" hidden>
        <span class="dashicons dashicons-groups" aria-hidden="true"></span>
        <h2 class="maildroppa-empty__title"><?php echo esc_html__('No subscribers yet', 'maildroppa'); ?></h2>
        <p class="maildroppa-empty__text"><?php echo esc_html__('Add a signup form to your site and new subscribers appear here automatically. You can also add people by hand if you have their permission.', 'maildroppa'); ?></p>
        <p class="maildroppa-subscribers-empty-actions">
            <a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=maildroppa-forms')); ?>"><?php echo esc_html__('Add a signup form', 'maildroppa'); ?></a>
            <a class="button" href="<?php echo esc_url($subscriberPageUrl); ?>"><?php echo esc_html__('Add subscriber', 'maildroppa'); ?></a>
        </p>
    </div>

    <div id="maildroppa-subscribers-list">
        <ul class="subsubsub" id="maildroppa-subscribers-views"></ul>

        <form id="maildroppa-subscribers-filter" method="get">
            <input type="hidden" name="page" value="maildroppa" />
            <p class="search-box">
                <label class="screen-reader-text" for="maildroppa-subscriber-search-input"><?php echo esc_html__('Search Subscribers', 'maildroppa'); ?></label>
                <input type="search" id="maildroppa-subscriber-search-input" name="s" placeholder="<?php echo esc_attr__('Search by name or email address', 'maildroppa'); ?>" />
                <input type="submit" class="button" value="<?php echo esc_attr__('Search Subscribers', 'maildroppa'); ?>" />
            </p>

            <div class="tablenav top">
                <div class="alignleft actions">
                    <label class="screen-reader-text" for="maildroppa-subscribers-status-filter"><?php echo esc_html__('Filter by status', 'maildroppa'); ?></label>
                    <select name="status" id="maildroppa-subscribers-status-filter">
                        <option value=""><?php echo esc_html__('All statuses', 'maildroppa'); ?></option>
                        <?php foreach ($statusOptions as $statusValue => $statusLabel) : ?>
                            <option value="<?php echo esc_attr($statusValue); ?>"><?php echo esc_html($statusLabel); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <label class="screen-reader-text" for="maildroppa-subscribers-tag-filter"><?php echo esc_html__('Tags', 'maildroppa'); ?></label>
                    <select name="tag" id="maildroppa-subscribers-tag-filter" disabled><option value=""><?php echo esc_html__('All tags', 'maildroppa'); ?></option></select>
                    <input type="submit" class="button" value="<?php echo esc_attr__('Filter', 'maildroppa'); ?>" />
                </div>
                <div class="tablenav-pages no-pages" data-subscribers-pagination="top"></div>
                <br class="clear" />
            </div>

            <fieldset class="maildroppa-bulk-actions" id="maildroppa-bulk-actions">
                <legend><?php echo esc_html__('Bulk actions', 'maildroppa'); ?></legend>
                <p id="maildroppa-selection-count" role="status"></p>
                <p class="description"><?php echo esc_html__('Selection applies to this page only and clears when you change pages or filters.', 'maildroppa'); ?></p>
                <label for="maildroppa-bulk-action"><?php echo esc_html__('Action', 'maildroppa'); ?></label>
                <select id="maildroppa-bulk-action">
                    <option value="add-tags"><?php echo esc_html__('Add tags', 'maildroppa'); ?></option>
                    <option value="remove-tags"><?php echo esc_html__('Remove tags', 'maildroppa'); ?></option>
                    <option value="delete"><?php echo esc_html__('Delete subscribers', 'maildroppa'); ?></option>
                </select>
                <label for="maildroppa-bulk-tags" id="maildroppa-bulk-tags-label"><?php echo esc_html__('Tags', 'maildroppa'); ?></label>
                <select id="maildroppa-bulk-tags" multiple disabled></select>
                <button type="button" class="button" id="maildroppa-bulk-apply" disabled><?php echo esc_html__('Apply to selection', 'maildroppa'); ?></button>
            </fieldset>

            <table class="wp-list-table widefat fixed striped table-view-list maildroppa-subscribers-table">
                <thead>
                    <tr>
                        <td class="manage-column column-cb check-column"><input type="checkbox" id="maildroppa-select-page" aria-label="<?php echo esc_attr__('Select all subscribers on this page', 'maildroppa'); ?>" /></td>
                        <th scope="col" class="manage-column column-email column-primary"><?php echo esc_html__('Email', 'maildroppa'); ?></th>
                        <th scope="col" class="manage-column column-name"><?php echo esc_html__('Name', 'maildroppa'); ?></th>
                        <th scope="col" class="manage-column column-status"><?php echo esc_html__('Status', 'maildroppa'); ?></th>
                        <th scope="col" class="manage-column column-tags"><?php echo esc_html__('Tags', 'maildroppa'); ?></th>
                        <th scope="col" class="manage-column column-signed-up"><?php echo esc_html__('Signed up', 'maildroppa'); ?></th>
                    </tr>
                </thead>
                <tbody id="maildroppa-subscribers-table-body">
                    <tr class="no-items">
                        <td class="colspanchange" colspan="6"><span class="spinner is-active"></span> <?php echo esc_html__('Loading...', 'maildroppa'); ?></td>
                    </tr>
                </tbody>
            </table>

            <div class="tablenav bottom">
                <div class="tablenav-pages no-pages" data-subscribers-pagination="bottom"></div>
                <br class="clear" />
            </div>
        </form>
    </div>
</div>
