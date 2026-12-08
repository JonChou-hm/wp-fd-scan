<?php
if (! defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included admin-template variables are scoped to the render method.
$segmentsListUrl = admin_url('admin.php?page=maildroppa-segments');
$segmentsNewUrl = add_query_arg('segment', 'new', $segmentsListUrl);
?>
<div class="wrap maildroppa-admin-wrap" data-maildroppa-page="segments">
    <div data-segment-view="list">
        <h1 class="wp-heading-inline"><?php echo esc_html__('Subscribers', 'maildroppa'); ?></h1>
    </div>
    <div data-segment-view="editor" hidden>
        <a class="maildroppa-back-link" href="<?php echo esc_url($segmentsListUrl); ?>" data-segment-route="list"><?php echo esc_html__('Segments', 'maildroppa'); ?></a>
        <h1 class="maildroppa-segment-editor-heading" id="maildroppa-segment-editor-title" tabindex="-1"><?php echo esc_html__('Add Segment', 'maildroppa'); ?></h1>
    </div>
    <hr class="wp-header-end" />

    <div data-segment-view="list">
        <?php include MAILDROPPA_PLUGIN_DIR . 'templates/partials/subscribers-tabs.php'; ?>
    </div>

    <div id="maildroppa-segments-result" class="maildroppa-result" aria-live="polite"></div>

    <div data-segment-view="list">
        <div class="maildroppa-segments-intro">
            <p><?php echo esc_html__('Segments are saved filters, like “Customers in Germany”. Use them to send newsletters to exactly the right people.', 'maildroppa'); ?></p>
            <a class="button button-primary" href="<?php echo esc_url($segmentsNewUrl); ?>" id="maildroppa-segment-create-trigger" data-segment-route="new"><?php echo esc_html__('Add Segment', 'maildroppa'); ?></a>
        </div>

        <table class="wp-list-table widefat fixed striped table-view-list maildroppa-audience-table" id="maildroppa-segments-table">
            <caption class="screen-reader-text" id="maildroppa-segments-table-caption" tabindex="-1"><?php echo esc_html__('Saved segments list', 'maildroppa'); ?></caption>
            <thead>
                <tr>
                    <th scope="col" class="column-primary maildroppa-segments-table__name"><?php echo esc_html__('Name', 'maildroppa'); ?></th>
                    <th scope="col"><?php echo esc_html__('Conditions', 'maildroppa'); ?></th>
                <th scope="col"><?php echo esc_html__('Confirmed subscribers', 'maildroppa'); ?></th>
                    </tr>
            </thead>
            <tbody id="maildroppa-segments-table-body">
                <tr class="no-items">
                    <td colspan="3"><?php echo esc_html__('Loading...', 'maildroppa'); ?></td>
                </tr>
            </tbody>
        </table>

        <div class="maildroppa-box maildroppa-empty" id="maildroppa-segments-empty" hidden>
            <span class="dashicons dashicons-filter" aria-hidden="true"></span>
            <h2 class="maildroppa-empty__title"><?php echo esc_html__('No segments yet', 'maildroppa'); ?></h2>
            <p class="maildroppa-empty__text"><?php echo esc_html__('Combine tags and fields to find groups like “Customers in Germany” or “Engaged readers”.', 'maildroppa'); ?></p>
            <a class="button button-primary button-hero" href="<?php echo esc_url($segmentsNewUrl); ?>" data-segment-route="new"><?php echo esc_html__('Create your first segment', 'maildroppa'); ?></a>
        </div>
    </div>

    <form id="maildroppa-segment-editor-form" class="maildroppa-layout-sidebar maildroppa-segment-form" data-segment-view="editor" aria-labelledby="maildroppa-segment-editor-title" hidden>
        <input type="hidden" name="id" value="" />

        <div class="maildroppa-layout-sidebar__main">
            <div class="maildroppa-box">
                <div class="maildroppa-box__body">
                    <label class="maildroppa-audience-form__label" for="maildroppa-segment-name"><?php echo esc_html__('Segment name', 'maildroppa'); ?></label>
                    <input
                        type="text"
                        name="name"
                        id="maildroppa-segment-name"
                        class="regular-text maildroppa-segment-name"
                        placeholder="<?php echo esc_attr__('e.g. Customers in Germany', 'maildroppa'); ?>"
                        required
                    />
                </div>
            </div>

            <div class="maildroppa-segment-builder" id="maildroppa-segment-builder" role="group" aria-labelledby="maildroppa-segment-logic">
                <p class="maildroppa-segment-logic" id="maildroppa-segment-logic"></p>
                <div id="maildroppa-segment-builder-groups" class="maildroppa-segment-groups"></div>
                <button type="button" class="button maildroppa-segment-add-group" id="maildroppa-segment-add-group">
                    <?php echo esc_html__('+ Add an “or” group', 'maildroppa'); ?>
                </button>
            </div>
        </div>

        <div class="maildroppa-layout-sidebar__aside maildroppa-layout-sidebar__aside--sticky">
            <div class="maildroppa-box">
                <div class="maildroppa-box__body maildroppa-segment-count" aria-live="polite">
                    <span class="maildroppa-segment-count__label"><?php echo esc_html__('Matching confirmed subscribers', 'maildroppa'); ?></span>
                    <strong class="maildroppa-segment-count__value" id="maildroppa-segment-preview-count"></strong>
                    <span class="maildroppa-segment-count__meta" id="maildroppa-segment-preview-count-meta"></span>
                </div>
                <div class="maildroppa-box__footer">
                    <button type="button" class="button-link maildroppa-audience-cancel" id="maildroppa-segment-editor-cancel"><?php echo esc_html__('Cancel', 'maildroppa'); ?></button>
                    <button type="submit" class="button button-primary" id="maildroppa-segment-save-button"><?php echo esc_html__('Save segment', 'maildroppa'); ?></button>
                </div>
            </div>
        </div>
    </form>
</div>
