<?php
if (! defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included admin-template variables are scoped to the render method.

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page state; all mutations use nonce-protected REST routes.
$subscriberId = isset($_GET['subscriber_id']) && is_string($_GET['subscriber_id']) ? sanitize_text_field(wp_unslash((string) $_GET['subscriber_id'])) : '';
$isNewSubscriber = $subscriberId === '';
$listPageUrl = admin_url('admin.php?page=maildroppa');
$statusOptions = [
    'CONFIRMED'    => __('Confirmed', 'maildroppa'),
    'PENDING'      => __('Pending', 'maildroppa'),
    'UNSUBSCRIBED' => __('Unsubscribed', 'maildroppa'),
    'COLD'         => __('Cold', 'maildroppa'),
    'BOUNCED'      => __('Bounced', 'maildroppa'),
    'SOFT_BOUNCED' => __('Soft bounced', 'maildroppa'),
    'BLOCKED'      => __('Blocked', 'maildroppa'),
];
?>
<div
    class="wrap maildroppa-admin-wrap"
    data-maildroppa-page="subscriber-detail"
    data-subscriber-id="<?php echo esc_attr($subscriberId); ?>"
>
    <a class="maildroppa-back-link" href="<?php echo esc_url($listPageUrl); ?>"><?php echo esc_html__('Subscribers', 'maildroppa'); ?></a>

    <div class="maildroppa-subscriber-header">
        <span class="maildroppa-subscriber-avatar" id="maildroppa-subscriber-avatar" aria-hidden="true">?</span>
        <div class="maildroppa-subscriber-identity">
            <div class="maildroppa-subscriber-title">
                <h1 id="maildroppa-subscriber-header-email">
                    <?php echo $isNewSubscriber ? esc_html__('Add Subscriber', 'maildroppa') : esc_html__('Edit Subscriber', 'maildroppa'); ?>
                </h1>
                <span id="maildroppa-subscriber-header-status" hidden></span>
            </div>
            <?php if ($isNewSubscriber) : ?>
                <p class="maildroppa-subscriber-meta"><?php echo esc_html__('Add someone who has agreed to receive your emails.', 'maildroppa'); ?></p>
            <?php else : ?>
                <p class="maildroppa-subscriber-meta">
                    <span id="maildroppa-subscriber-meta-name" hidden></span>
                    <span id="maildroppa-subscriber-meta-signed-up" hidden></span>
                    <span id="maildroppa-subscriber-meta-last-activity" hidden></span>
                </p>
            <?php endif; ?>
        </div>
    </div>
    <hr class="wp-header-end" />

    <div id="maildroppa-subscriber-detail-result" class="maildroppa-result" aria-live="polite"></div>

    <?php if (! $isNewSubscriber) : ?>
        <section class="maildroppa-subscriber-stats" id="maildroppa-subscriber-stats" aria-labelledby="maildroppa-subscriber-stats-title">
            <h2 class="screen-reader-text" id="maildroppa-subscriber-stats-title"><?php echo esc_html__('Subscriber statistics', 'maildroppa'); ?></h2>
            <div class="maildroppa-kpis maildroppa-subscriber-kpis">
                <div class="maildroppa-kpi">
                    <div class="maildroppa-kpi__label"><?php echo esc_html__('Send status', 'maildroppa'); ?></div>
                    <div class="maildroppa-kpi__value" data-subscriber-kpi="send-status">—</div>
                    <div class="maildroppa-kpi__detail" data-subscriber-kpi="send-status-detail"></div>
                </div>
                <div class="maildroppa-kpi">
                    <div class="maildroppa-kpi__label"><?php echo esc_html__('Emails', 'maildroppa'); ?></div>
                    <div class="maildroppa-kpi__value" data-subscriber-kpi="emails">—</div>
                    <div class="maildroppa-kpi__detail" data-subscriber-kpi="emails-detail"></div>
                </div>
                <div class="maildroppa-kpi">
                    <div class="maildroppa-kpi__label"><?php echo esc_html__('Engagement', 'maildroppa'); ?></div>
                    <div class="maildroppa-kpi__value" data-subscriber-kpi="engagement">—</div>
                    <div class="maildroppa-kpi__detail" data-subscriber-kpi="engagement-detail"></div>
                </div>
                <div class="maildroppa-kpi">
                    <div class="maildroppa-kpi__label"><?php echo esc_html__('Delivery issues', 'maildroppa'); ?></div>
                    <div class="maildroppa-kpi__value" data-subscriber-kpi="problems">—</div>
                    <div class="maildroppa-kpi__detail" data-subscriber-kpi="problems-detail"></div>
                </div>
                <div class="maildroppa-kpi maildroppa-subscriber-kpis__refresh">
                    <button
                        type="button"
                        class="button button-compact maildroppa-subscriber-stats-refresh"
                        id="maildroppa-subscriber-stats-refresh"
                        aria-label="<?php echo esc_attr__('Refresh statistics', 'maildroppa'); ?>"
                        title="<?php echo esc_attr__('Refresh statistics', 'maildroppa'); ?>"
                    >
                        <span class="dashicons dashicons-update" aria-hidden="true"></span>
                    </button>
                </div>
            </div>
            <p class="description maildroppa-subscriber-stats-status" id="maildroppa-subscriber-stats-status" aria-live="polite"><?php echo esc_html__('Loading subscriber statistics...', 'maildroppa'); ?></p>
        </section>
    <?php endif; ?>

    <form id="maildroppa-subscriber-detail-form" class="maildroppa-layout-sidebar maildroppa-subscriber-form">
        <input type="hidden" name="subscriberId" value="<?php echo esc_attr($subscriberId); ?>" />

        <div class="maildroppa-layout-sidebar__main">
            <section class="maildroppa-box" aria-labelledby="maildroppa-subscriber-profile-title">
                <div class="maildroppa-box__header">
                    <h2 class="maildroppa-box__title" id="maildroppa-subscriber-profile-title"><?php echo esc_html__('Profile', 'maildroppa'); ?></h2>
                </div>
                <div class="maildroppa-box__body maildroppa-subscriber-field-grid" id="maildroppa-subscriber-profile-fields">
                    <div class="maildroppa-subscriber-field maildroppa-subscriber-email-field">
                        <div class="maildroppa-subscriber-field__label-row">
                            <label class="maildroppa-subscriber-field__label" for="maildroppa-subscriber-email">
                                <?php echo esc_html__('Email', 'maildroppa'); ?>
                                <span class="maildroppa-subscriber-required" aria-hidden="true">*</span>
                            </label>
                        </div>
                        <input type="text" inputmode="email" id="maildroppa-subscriber-email" name="email" required autocomplete="off" />
                    </div>
                </div>
            </section>

            <section class="maildroppa-box" id="maildroppa-subscriber-custom-fields" aria-labelledby="maildroppa-subscriber-custom-fields-title" hidden>
                <div class="maildroppa-box__header">
                    <h2 class="maildroppa-box__title" id="maildroppa-subscriber-custom-fields-title">
                        <?php echo esc_html__('Custom fields', 'maildroppa'); ?>
                        <span class="maildroppa-box__meta" id="maildroppa-subscriber-custom-fields-meta"></span>
                    </h2>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=maildroppa-fields')); ?>"><?php echo esc_html__('Manage fields', 'maildroppa'); ?></a>
                </div>
                <p class="maildroppa-box__body"><label><input type="checkbox" id="maildroppa-hide-empty-fields" <?php checked((bool) get_user_meta(get_current_user_id(), 'maildroppa_hide_empty_fields', true)); ?> /> <?php echo esc_html__('Hide empty fields', 'maildroppa'); ?></label></p>
                <div class="maildroppa-box__body maildroppa-subscriber-field-grid" id="maildroppa-subscriber-fields-grid"></div>
            </section>

            <section class="maildroppa-box" id="maildroppa-subscriber-consent" aria-labelledby="maildroppa-subscriber-consent-title" hidden>
                <div class="maildroppa-box__header">
                    <h2 class="maildroppa-box__title" id="maildroppa-subscriber-consent-title"><?php echo esc_html__('Consent', 'maildroppa'); ?></h2>
                </div>
                <div class="maildroppa-box__body">
                    <p class="maildroppa-subscriber-consent-text" id="maildroppa-subscriber-consent-text"></p>
                    <dl id="maildroppa-subscriber-evidence"></dl>
                </div>
            </section>
        </div>

        <div class="maildroppa-layout-sidebar__aside maildroppa-layout-sidebar__aside--sticky">
            <section class="maildroppa-box" aria-labelledby="maildroppa-subscriber-subscription-title">
                <div class="maildroppa-box__header">
                    <h2 class="maildroppa-box__title" id="maildroppa-subscriber-subscription-title"><?php echo esc_html__('Subscription', 'maildroppa'); ?></h2>
                </div>
                <div class="maildroppa-box__body">
                    <label class="maildroppa-subscriber-field__label" for="maildroppa-subscriber-status"><?php echo esc_html__('Status', 'maildroppa'); ?></label>
                    <select name="subscriberStatus" id="maildroppa-subscriber-status" aria-describedby="maildroppa-subscriber-status-help">
                        <?php foreach ($statusOptions as $statusValue => $statusLabel) : ?>
                            <option value="<?php echo esc_attr($statusValue); ?>"><?php echo esc_html($statusLabel); ?></option>
                        <?php endforeach; ?>
                        <option value="DELETED" disabled><?php echo esc_html__('Deleted (read-only)', 'maildroppa'); ?></option>
                    </select>
                    <p class="maildroppa-subscriber-help" id="maildroppa-subscriber-status-help"></p>
                </div>
                <?php if ($isNewSubscriber) : ?>
                    <div class="maildroppa-box__body">
                        <p><label><input type="checkbox" name="consentConfirmed" required /> <?php echo esc_html__('This person agreed to receive emails from me.', 'maildroppa'); ?></label></p>
                        <p><button type="submit" class="button" name="sendConfirmation" value="1"><?php echo esc_html__('Send confirmation email (double opt-in)', 'maildroppa'); ?></button></p>
                        <p class="description"><?php echo esc_html__('Double opt-in asks the person to confirm by email. The selected status is only used by Add subscriber.', 'maildroppa'); ?></p>
                    </div>
                <?php endif; ?>
                <div class="maildroppa-box__footer maildroppa-box__footer--split">
                    <?php if (! $isNewSubscriber) : ?>
                        <button type="button" class="button-link maildroppa-danger-link" id="maildroppa-subscriber-detail-delete"><?php echo esc_html__('Delete', 'maildroppa'); ?></button>
                    <?php endif; ?>
                    <span class="maildroppa-subscriber-save-actions">
                        <button type="button" class="button-link maildroppa-subscriber-discard" id="maildroppa-subscriber-detail-discard" hidden><?php echo esc_html__('Discard', 'maildroppa'); ?></button>
                        <button type="submit" class="button button-primary">
                            <?php echo $isNewSubscriber ? esc_html__('Add subscriber', 'maildroppa') : esc_html__('Save changes', 'maildroppa'); ?>
                        </button>
                    </span>
                </div>
                <p class="maildroppa-subscriber-unsaved" id="maildroppa-subscriber-unsaved" hidden><?php echo esc_html__('You have unsaved changes.', 'maildroppa'); ?></p>
            </section>

            <section class="maildroppa-box" aria-labelledby="maildroppa-subscriber-tags-title">
                <div class="maildroppa-box__header">
                    <h2 class="maildroppa-box__title" id="maildroppa-subscriber-tags-title"><?php echo esc_html__('Tags', 'maildroppa'); ?></h2>
                </div>
                <div class="maildroppa-box__body">
                    <div class="maildroppa-subscriber-tag-search" id="maildroppa-subscriber-tag-search-row">
                        <label class="screen-reader-text" for="maildroppa-subscriber-tag-search"><?php echo esc_html__('Add a tag', 'maildroppa'); ?></label>
                        <input type="text" id="maildroppa-subscriber-tag-search" placeholder="<?php echo esc_attr__('Add a tag', 'maildroppa'); ?>" autocomplete="off" aria-describedby="maildroppa-subscriber-tag-feedback" />
                        <button type="button" class="button" id="maildroppa-subscriber-tag-add"><?php echo esc_html__('Add', 'maildroppa'); ?></button>
                    </div>
                    <p class="maildroppa-subscriber-help" id="maildroppa-subscriber-tag-feedback" aria-live="polite"></p>
                    <div class="maildroppa-subscriber-tags" id="maildroppa-subscriber-tags" aria-live="polite"></div>
                    <div class="maildroppa-subscriber-tag-suggestions" id="maildroppa-subscriber-tag-suggestions" hidden></div>
                </div>
            </section>

            <?php if (! $isNewSubscriber) : ?>
                <div class="maildroppa-subscriber-links">
                    <a class="maildroppa-external-link" id="maildroppa-subscriber-app-link" href="#" target="_blank" rel="noopener noreferrer" hidden>
                        <?php echo esc_html__('See full email history in Maildroppa', 'maildroppa'); ?>
                        <span class="screen-reader-text"><?php echo esc_html__('(opens in a new tab)', 'maildroppa'); ?></span>
                    </a>
                    <p class="maildroppa-subscriber-id" id="maildroppa-subscriber-id" hidden>
                        <span><?php echo esc_html__('Subscriber ID', 'maildroppa'); ?></span>
                        <code id="maildroppa-subscriber-id-value"></code>
                        <button
                            type="button"
                            class="button-link"
                            id="maildroppa-subscriber-id-copy"
                            aria-label="<?php echo esc_attr__('Copy subscriber ID', 'maildroppa'); ?>"
                            data-keep-enabled
                        ><?php echo esc_html__('Copy', 'maildroppa'); ?></button>
                    </p>
                </div>
            <?php endif; ?>
        </div>
    </form>
</div>
