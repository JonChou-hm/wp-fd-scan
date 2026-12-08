<?php defined('ABSPATH') || exit;
?>
<div class="wrap lflister-wrap">

    <!-- Page Header -->
    <div class="lflister-page-header">
        <div class="lflister-page-header-left">
            <div class="lflister-page-icon" style="background:linear-gradient(135deg,var(--lflister-primary),var(--lflister-accent));">
                <span class="dashicons dashicons-email-alt"></span>
            </div>
            <div>
                <h1 class="lflister-page-title"><?php esc_html_e('eBay Messages', 'lafactory-lister-for-ebay'); ?></h1>
                <p class="lflister-page-subtitle">
                    <?php if (!empty($data['total'])): ?>
                        <?php /* translators: %d: number of messages */ printf(esc_html(_n('%d message from buyers', '%d messages from buyers', (int)$data['total'], 'lafactory-lister-for-ebay')), (int)$data['total']); ?>
                    <?php else: ?>
                        <?php esc_html_e('Buyer messages from your eBay account', 'lafactory-lister-for-ebay'); ?>
                    <?php endif; ?>
                </p>
            </div>
        </div>
        <?php
        // "replied" is MessageStatus Answered: this counts the messages of
        // the page still awaiting a reply. "read" (the unread dot and the
        // Mark as read button) also takes the flag Mark as read wrote.
        $unread_count = 0;
        if (!empty($data['items'])) {
            foreach ($data['items'] as $m) { if (empty($m['replied'])) $unread_count++; }
        }
        ?>
        <?php if ($unread_count > 0): ?>
        <div class="lflister-page-header-right">
            <span class="lflister-badge lflister-badge-info" style="font-size:12px;padding:5px 12px;">
                <span class="dashicons dashicons-email" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                <?php /* translators: %d: number of messages */ printf(esc_html(_n('%d awaiting reply', '%d awaiting reply', (int)$unread_count, 'lafactory-lister-for-ebay')), (int)$unread_count); ?>
            </span>
        </div>
        <?php endif; ?>
    </div>

    <!-- Inbox summary: what eBay returned for the period and account below -->
    <div class="lflister-card" style="margin-bottom:16px;padding:12px 20px;">
        <div style="display:flex;align-items:center;gap:24px;flex-wrap:wrap;">
            <div style="display:flex;align-items:center;gap:8px;">
                <span class="dashicons dashicons-email-alt" style="color:var(--lflister-primary);font-size:18px;width:18px;height:18px;"></span>
                <div>
                    <div style="font-size:18px;font-weight:800;color:var(--lflister-text);"><?php echo esc_html(number_format_i18n((int)($data['total'] ?? 0))); ?></div>
                    <div style="font-size:10px;color:var(--lflister-text-muted);font-weight:600;"><?php esc_html_e('Messages in the period', 'lafactory-lister-for-ebay'); ?></div>
                </div>
            </div>
            <?php if ($unread_count > 0): ?>
            <div style="display:flex;align-items:center;gap:8px;">
                <span class="dashicons dashicons-marker" style="color:var(--lflister-danger);font-size:18px;width:18px;height:18px;"></span>
                <div>
                    <div style="font-size:18px;font-weight:800;color:var(--lflister-danger);"><?php echo esc_html(number_format_i18n($unread_count)); ?></div>
                    <div style="font-size:10px;color:var(--lflister-text-muted);font-weight:600;"><?php esc_html_e('Awaiting reply on this page', 'lafactory-lister-for-ebay'); ?></div>
                </div>
            </div>
            <?php endif; ?>
            <div style="margin-left:auto;display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                <button type="button" id="lflister-check-messages-btn" class="lflister-btn lflister-btn-ghost lflister-btn-sm lflister-check-messages">
                    <span class="dashicons dashicons-update" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                    <?php esc_html_e('Check for Messages', 'lafactory-lister-for-ebay'); ?>
                </button>
            </div>
        </div>
    </div>
    <div class="lflister-test-result" style="margin-bottom:10px;"></div>

    <?php LFLISTER_Admin::show_notice(); ?>

    <?php // The environment of the account shown, not the global mode: a production account's messages are real. ?>
    <?php if (!empty($data['lflister_account_sandbox'])): ?>
    <div style="background:linear-gradient(135deg,#fef3c7,#fef9c3);border:1px solid #fcd34d;border-radius:12px;padding:14px 20px;margin-bottom:16px;display:flex;align-items:center;gap:14px;">
        <span class="dashicons dashicons-info" style="color:#d97706;font-size:20px;width:20px;height:20px;flex-shrink:0;"></span>
        <div style="font-size:12px;color:#78350f;line-height:1.5;">
            <strong><?php esc_html_e('Sandbox Mode:', 'lafactory-lister-for-ebay'); ?></strong>
            <?php esc_html_e('Messages shown are from your sandbox seller account.', 'lafactory-lister-for-ebay'); ?>
        </div>
    </div>
    <?php endif; ?>

    <?php if (!empty($data['error'])): ?>
        <?php $is_auth_err = stripos($data['error'], 'auth') !== false || stripos($data['error'], 'token') !== false; ?>
        <div class="lflister-card" style="border-left:4px solid var(--lflister-danger);background:var(--lflister-danger-bg);padding:16px 22px;margin-bottom:20px;">
            <div style="display:flex;align-items:flex-start;gap:14px;">
                <div style="width:38px;height:38px;background:#fecaca;border-radius:9px;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                    <span class="dashicons dashicons-dismiss" style="color:var(--lflister-danger);font-size:19px;width:19px;height:19px;"></span>
                </div>
                <div style="flex:1;">
                    <div style="font-weight:700;font-size:14px;color:#991b1b;margin-bottom:3px;">
                        <?php echo $is_auth_err ? esc_html__('Authentication Error', 'lafactory-lister-for-ebay') : esc_html__('Could Not Load Messages', 'lafactory-lister-for-ebay'); ?>
                    </div>
                    <div style="font-size:12px;color:#7f1d1d;margin-bottom:10px;"><?php echo esc_html(mb_substr($data['error'], 0, 180)); ?></div>
                    <div style="display:flex;gap:8px;flex-wrap:wrap;">
                        <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-settings&tab=accounts')); ?>"
                           class="lflister-btn lflister-btn-danger lflister-btn-sm">
                            <span class="dashicons dashicons-admin-network" style="font-size:12px;width:12px;height:12px;margin-top:1px;"></span>
                            <?php esc_html_e('Reconnect eBay Account', 'lafactory-lister-for-ebay'); ?>
                        </a>
                        <a href="https://messages.ebay.com/" target="_blank" rel="noopener noreferrer" class="lflister-btn lflister-btn-ghost lflister-btn-sm">
                            <span class="dashicons dashicons-external" style="font-size:12px;width:12px;height:12px;margin-top:1px;"></span>
                            <?php esc_html_e('Open eBay Messages', 'lafactory-lister-for-ebay'); ?>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php
    // The criteria of the API request (period, status, account) are displayed
    // AND editable, above the list they produce: a hidden filter would make an
    // empty list impossible to explain.
    $lflister_windows  = (array) ($data['lflister_windows'] ?? [7, 30, 90, 180]);
    $lflister_days_sel = (int) ($data['lflister_days'] ?? 90);
    $lflister_stat_sel = (string) ($data['lflister_status'] ?? '');
    $lflister_accts    = (array) ($data['lflister_accounts'] ?? []);
    $lflister_acct_sel = (int) ($data['lflister_account_id'] ?? 0);
    ?>
    <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" class="lflister-card"
          style="margin-bottom:16px;padding:12px 20px;display:flex;gap:14px;align-items:flex-end;flex-wrap:wrap;"><?php LFLISTER_View_Args::field(); ?>
        <input type="hidden" name="page" value="<?php echo esc_attr(LFLISTER_View_Args::page('lflister-messages')); ?>">
        <?php if (count($lflister_accts) > 1): ?>
        <div>
            <label for="lflister-msg-account" style="display:block;font-size:11px;font-weight:600;color:var(--lflister-text-muted);margin-bottom:3px;"><?php esc_html_e('Account', 'lafactory-lister-for-ebay'); ?></label>
            <select name="lflister_account_id" id="lflister-msg-account">
                <?php foreach ($lflister_accts as $acct): ?>
                <option value="<?php echo (int)$acct['account_id']; ?>" <?php selected($lflister_acct_sel, (int)$acct['account_id']); ?>>
                    <?php echo esc_html(((string)($acct['listing_mode'] ?? 'P') === 'S' ? '[' . __('Sandbox', 'lafactory-lister-for-ebay') . '] ' : '') . ($acct['seller_id'] ?: $acct['label'])); ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php else: ?>
            <input type="hidden" name="lflister_account_id" value="<?php echo (int)$lflister_acct_sel; ?>">
        <?php endif; ?>
        <div>
            <label for="lflister-msg-days" style="display:block;font-size:11px;font-weight:600;color:var(--lflister-text-muted);margin-bottom:3px;"><?php esc_html_e('Period', 'lafactory-lister-for-ebay'); ?></label>
            <select name="days" id="lflister-msg-days">
                <?php foreach ($lflister_windows as $w): ?>
                <option value="<?php echo (int)$w; ?>" <?php selected($lflister_days_sel, (int)$w); ?>>
                    <?php /* translators: %d: number of days */ printf(esc_html(_n('Last %d day', 'Last %d days', (int)$w, 'lafactory-lister-for-ebay')), (int)$w); ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="lflister-msg-status" style="display:block;font-size:11px;font-weight:600;color:var(--lflister-text-muted);margin-bottom:3px;"><?php esc_html_e('Status', 'lafactory-lister-for-ebay'); ?></label>
            <select name="msg_status" id="lflister-msg-status">
                <option value="" <?php selected($lflister_stat_sel, ''); ?>><?php esc_html_e('All messages', 'lafactory-lister-for-ebay'); ?></option>
                <option value="Unanswered" <?php selected($lflister_stat_sel, 'Unanswered'); ?>><?php esc_html_e('Awaiting reply', 'lafactory-lister-for-ebay'); ?></option>
                <option value="Answered" <?php selected($lflister_stat_sel, 'Answered'); ?>><?php esc_html_e('Already answered', 'lafactory-lister-for-ebay'); ?></option>
            </select>
        </div>
        <button type="submit" class="lflister-btn lflister-btn-primary lflister-btn-sm"><?php esc_html_e('Apply', 'lafactory-lister-for-ebay'); ?></button>
        <div style="font-size:11px;color:var(--lflister-text-muted);margin-left:auto;">
            <?php
            echo wp_kses(sprintf(
                /* translators: 1: number of days, 2: eBay seller account, 3: date */
                esc_html__('Last %1$d days for %2$s, since %3$s. eBay is queried live on every page load.', 'lafactory-lister-for-ebay'), (int)$lflister_days_sel,
                '<strong>' . esc_html((string)($data['lflister_account_name'] ?? '')) . '</strong>',
                esc_html((string)($data['lflister_since'] ?? ''))
            ), ['strong' => []]);
            ?>
            <?php if (!empty($data['lflister_account_sandbox'])): ?>
                <span class="lflister-badge"><?php esc_html_e('Sandbox', 'lafactory-lister-for-ebay'); ?></span>
            <?php endif; ?>
        </div>
    </form>

    <?php // The account being consulted, readable by the JS. Replying or
          // marking as read from the default account while the list comes from
          // another would be a write signed by the wrong seller.?>
    <input type="hidden" id="lflister-msg-current-account" value="<?php echo (int)$lflister_acct_sel; ?>">

    <!-- Messages toolbar -->
    <?php if (!empty($data['items'])): ?>
    <div class="lflister-toolbar" style="padding:10px 0;margin-bottom:4px;">
        <div class="lflister-toolbar-right">
            <button type="button" class="lflister-filter-pill active" data-msg-filter="all"><?php esc_html_e('All', 'lafactory-lister-for-ebay'); ?></button>
            <button type="button" class="lflister-filter-pill" data-msg-filter="unread"><?php esc_html_e('Awaiting reply', 'lafactory-lister-for-ebay'); ?></button>
        </div>
    </div>
    <?php endif; ?>

    <?php
    // The empty panel requires both no items AND no error. When the eBay call
    // failed, "Inbox is empty" would be a false answer under the error banner:
    // when we could not ask, we conclude nothing.
    ?>
    <?php if (empty($data['items']) && empty($data['error'])): ?>
        <!-- Empty state -->
        <div class="lflister-inbox-shell">
            <!-- Sidebar skeleton -->
            <div class="lflister-inbox-sidebar">
                <div class="lflister-inbox-sidebar-header">
                    <span class="dashicons dashicons-email-alt" style="font-size:15px;width:15px;height:15px;color:var(--lflister-primary);"></span>
                    <?php esc_html_e('Inbox', 'lafactory-lister-for-ebay'); ?>
                    <?php if ($unread_count > 0): ?>
                        <span class="lflister-inbox-unread-badge"><?php echo esc_html($unread_count); ?></span>
                    <?php endif; ?>
                </div>
                <?php
                // No skeleton rows here: this block only renders when the inbox
                // is known to be EMPTY, and grey placeholder cards next to "Inbox is
                // empty" would look like messages on their way. A skeleton belongs
                // to a load in progress (hidden, aria-hidden, shown by the JS for
                // the duration of the request).
                ?>
                <div class="lflister-inbox-empty-list">
                    <p style="margin:0;padding:14px 12px;font-size:12px;color:#94a3b8;">
                        <?php esc_html_e('No conversations yet.', 'lafactory-lister-for-ebay'); ?>
                    </p>
                </div>
            </div>
            <!-- Main panel -->
            <div class="lflister-inbox-panel">
                <div class="lflister-empty" style="padding:40px 20px;">
                    <div class="lflister-empty-icon">
                        <span class="dashicons dashicons-email-alt" style="margin:0;color:#94a3b8;font-size:28px;width:28px;height:28px;"></span>
                    </div>
                    <h3><?php esc_html_e('Inbox is empty', 'lafactory-lister-for-ebay'); ?></h3>
                    <p>
                        <?php
                        // The empty state says FOR WHOM and OVER WHAT PERIOD.
                        // Without those two pieces of information, "Inbox is empty"
                        // does not let anyone tell a genuinely empty inbox from a
                        // request addressed to the wrong account.
                        $lflister_msg_acct  = (string) ($data['lflister_account_name'] ?? '');
                        $lflister_msg_since = (string) ($data['lflister_since'] ?? '');
                        if ($lflister_msg_acct !== '' && $lflister_msg_since !== '') {
                            echo wp_kses(sprintf(
                                /* translators: 1: eBay seller account, 2: number of days, 3: date */
                                esc_html__('eBay returned no message for %1$s over the last %2$d days, since %3$s. Widen the period or pick another account above if you expected one.', 'lafactory-lister-for-ebay'),
                                '<strong>' . esc_html($lflister_msg_acct) . '</strong>',
                                (int) ($data['lflister_days'] ?? 90),
                                esc_html($lflister_msg_since)
                            ), ['strong' => []]);
                            if (!empty($data['lflister_account_sandbox'])) {
                                echo ' <span class="lflister-badge">' . esc_html__('Sandbox', 'lafactory-lister-for-ebay') . '</span>';
                            }
                        } else {
                            esc_html_e('Buyer messages from your eBay account will appear here. Click below to check for new messages.', 'lafactory-lister-for-ebay');
                        }
                        ?>
                    </p>
                    <button type="button" class="lflister-btn lflister-btn-primary lflister-check-messages" style="margin-top:4px;">
                        <span class="lflister-btn-label">
                            <span class="dashicons dashicons-update" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                            <?php esc_html_e('Check for Messages', 'lafactory-lister-for-ebay'); ?>
                        </span>
                        <span class="lflister-btn-loading" style="display:none;">
                            <span class="lflister-spinner"></span>
                            <?php esc_html_e('Checking...', 'lafactory-lister-for-ebay'); ?>
                        </span>
                    </button>
                </div>
            </div>
        </div>
    <?php elseif (!empty($data['items'])): ?>

        <!-- Inbox-style layout -->
        <?php
        // Both branches name their condition: on a failure neither of them
        // speaks, the error banner above is enough, and `$data['items'][$active_idx]`
        // is never read on an empty list.
        // Pick first unread or first message for initial display
        $active_idx = 0;
        foreach ($data['items'] as $ki => $m) { if (empty($m['replied'])) { $active_idx = $ki; break; } }
        $active_msg = $data['items'][$active_idx];
        ?>
        <div class="lflister-inbox-shell">
            <!-- Sidebar: conversation list -->
            <div class="lflister-inbox-sidebar">
                <div class="lflister-inbox-sidebar-header">
                    <span class="dashicons dashicons-email-alt" style="font-size:15px;width:15px;height:15px;color:var(--lflister-primary);"></span>
                    <?php esc_html_e('Inbox', 'lafactory-lister-for-ebay'); ?>
                    <?php if ($unread_count > 0): ?>
                        <span class="lflister-inbox-unread-badge"><?php echo esc_html($unread_count); ?></span>
                    <?php endif; ?>
                </div>
                <div class="lflister-inbox-search">
                    <input type="text" id="lflister-inbox-search" aria-label="<?php esc_attr_e('Search messages, buyers...', 'lafactory-lister-for-ebay'); ?>" placeholder="<?php esc_attr_e('Search messages, buyers...', 'lafactory-lister-for-ebay'); ?>">
                </div>
                <div class="lflister-inbox-list">
                <?php foreach ($data['items'] as $idx => $msg): ?>
                    <div class="lflister-inbox-row<?php echo $idx === $active_idx ? ' active' : ''; ?><?php echo empty($msg['replied']) ? ' unread' : ''; ?>"
                         data-idx="<?php echo esc_attr($idx); ?>">
                        <div class="lflister-inbox-avatar">
                            <?php echo esc_html(strtoupper(mb_substr($msg['sender'], 0, 1, 'UTF-8'))); ?>
                        </div>
                        <div class="lflister-inbox-row-body">
                            <div class="lflister-inbox-row-top">
                                <span class="lflister-inbox-sender"><?php echo esc_html($msg['sender']); ?></span>
                                <span class="lflister-inbox-time"><?php echo $msg['created'] ? esc_html(wp_date('M j', (int)strtotime($msg['created']))) : esc_html__('no date', 'lafactory-lister-for-ebay'); ?></span>
                            </div>
                            <div class="lflister-inbox-subject"><?php echo esc_html($msg['subject'] ?: __('(no subject)', 'lafactory-lister-for-ebay')); ?></div>
                            <div class="lflister-inbox-preview"><?php echo esc_html(mb_strlen($msg['body']) > 60 ? mb_substr($msg['body'], 0, 60) . '...' : $msg['body']); ?></div>
                        </div>
                        <?php if (!$msg['read']): ?>
                            <div class="lflister-inbox-unread-dot"></div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
                </div>
                <?php if (($data['pages'] ?? 1) > 1): ?>
                    <div class="lflister-inbox-pagination">
                        <?php for ($i = 1; $i <= $data['pages']; $i++): ?>
                            <?php if ($i === $page): ?>
                                <span class="current"><?php echo esc_html($i); ?></span>
                            <?php else: ?>
                                <a href="<?php echo esc_url(LFLISTER_View_Args::sign(add_query_arg('paged', $i))); ?>"><?php echo esc_html($i); ?></a>
                            <?php endif; ?>
                        <?php endfor; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Right panel: message content -->
            <div class="lflister-inbox-panel">
                <?php foreach ($data['items'] as $idx => $msg): ?>
                <div class="lflister-inbox-message<?php echo $idx === $active_idx ? ' active' : ''; ?>" data-idx="<?php echo esc_attr($idx); ?>">
                    <!-- Message header -->
                    <div class="lflister-inbox-msg-header">
                        <div style="display:flex;align-items:flex-start;gap:12px;">
                            <div class="lflister-inbox-avatar-lg">
                                <?php echo esc_html(strtoupper(mb_substr($msg['sender'], 0, 1, 'UTF-8'))); ?>
                            </div>
                            <div style="flex:1;">
                                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                                    <span style="font-weight:700;font-size:15px;color:var(--lflister-text);"><?php echo esc_html($msg['sender']); ?></span>
                                    <?php if (empty($msg['replied'])): ?>
                                        <span class="lflister-badge lflister-badge-info"><?php esc_html_e('Awaiting reply', 'lafactory-lister-for-ebay'); ?></span>
                                    <?php endif; ?>
                                </div>
                                <?php if ($msg['subject']): ?>
                                    <div style="font-size:13px;font-weight:600;color:var(--lflister-text);margin-top:2px;"><?php echo esc_html($msg['subject']); ?></div>
                                <?php endif; ?>
                                <?php // `created` can be empty: strtotime('') returns false, which would paint the CURRENT time onto the message.?>
                                <div style="font-size:11px;color:var(--lflister-text-muted);margin-top:2px;"><?php echo $msg['created'] ? esc_html(wp_date(get_option('date_format') . ' ' . get_option('time_format'), (int)strtotime($msg['created']))) : esc_html__('no date', 'lafactory-lister-for-ebay'); ?></div>
                            </div>
                        </div>
                    </div>
                    <!-- Message body -->
                    <?php // The body keeps its line breaks through the panel's white-space:pre-wrap, so it touches the tags.?>
                    <div class="lflister-inbox-msg-body"><?php echo esc_html($msg['body']); ?></div>
                    <!-- Related item -->
                    <?php if ($msg['item_title']): ?>
                        <div class="lflister-inbox-msg-item">
                            <span class="dashicons dashicons-tag" style="font-size:13px;width:13px;height:13px;color:var(--lflister-text-muted);"></span>
                            <span style="font-size:12px;color:var(--lflister-text-muted);"><?php esc_html_e('Item:', 'lafactory-lister-for-ebay'); ?></span>
                            <span style="font-size:12px;font-weight:500;"><?php echo esc_html($msg['item_title']); ?></span>
                            <?php if ($msg['item_id']): ?>
                                <a href="<?php echo esc_url(LFLISTER_Export::item_url((string)$msg['item_id'], (int)($msg['site_id'] ?? 0))); ?>" target="_blank" rel="noopener noreferrer" style="font-size:11px;color:var(--lflister-primary);font-family:monospace;">#<?php echo esc_html($msg['item_id']); ?> <span class="dashicons dashicons-external" style="font-size:10px;width:10px;height:10px;"></span></a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <!-- Actions -->
                    <div class="lflister-inbox-msg-actions">
                        <button type="button" class="lflister-btn lflister-btn-primary lflister-btn-sm lflister-reply-msg"
                                data-parent-id="<?php echo esc_attr($msg['message_id']); ?>"
                                data-recipient="<?php echo esc_attr($msg['sender']); ?>">
                            <span class="dashicons dashicons-email-alt" style="font-size:12px;width:12px;height:12px;margin-top:1px;"></span>
                            <?php esc_html_e('Reply', 'lafactory-lister-for-ebay'); ?>
                        </button>
                        <?php if (!$msg['read']): ?>
                            <button type="button" class="lflister-btn lflister-btn-ghost lflister-btn-sm lflister-mark-read"
                                    data-message-id="<?php echo esc_attr($msg['message_id']); ?>">
                                <?php esc_html_e('Mark as read on eBay', 'lafactory-lister-for-ebay'); ?>
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <?php lflister_view_script('messages-1'); ?>

    <?php endif; ?>
</div>

<!-- Reply Modal (improved with character counter + recipient display) -->
<div id="lflister-reply-modal" class="lflister-modal" role="dialog" aria-modal="true" aria-labelledby="lflister-reply-title">
    <div class="lflister-modal-dialog" style="max-width:560px;">
        <div class="lflister-modal-header">
            <div>
                <h3 id="lflister-reply-title" class="lflister-modal-title" style="display:flex;align-items:center;gap:8px;">
                    <span class="dashicons dashicons-email-alt" style="color:var(--lflister-primary);font-size:18px;width:18px;height:18px;"></span>
                    <?php esc_html_e('Reply to Message', 'lafactory-lister-for-ebay'); ?>
                </h3>
                <div id="lflister-reply-to-label" style="font-size:12px;color:var(--lflister-text-muted);margin-top:2px;"></div>
            </div>
            <button type="button" class="lflister-modal-close" aria-label="<?php esc_attr_e('Close', 'lafactory-lister-for-ebay'); ?>">
                <span class="dashicons dashicons-no-alt" style="font-size:18px;width:18px;height:18px;"></span>
            </button>
        </div>
        <div class="lflister-modal-body">
            <!-- Quick Reply Templates -->
            <div style="margin-bottom:14px;">
                <div style="font-size:11px;font-weight:700;color:var(--lflister-text-muted);text-transform:uppercase;letter-spacing:.5px;margin-bottom:8px;">
                    <?php esc_html_e('Quick Templates', 'lafactory-lister-for-ebay'); ?>
                </div>
                <div style="display:flex;flex-wrap:wrap;gap:6px;">
                    <?php
                    $quick_templates = [
                        'shipping'   => __('Shipping update', 'lafactory-lister-for-ebay'),
                        'tracking'   => __('Tracking info', 'lafactory-lister-for-ebay'),
                        'return'     => __('Return guidance', 'lafactory-lister-for-ebay'),
                        'thanks'     => __('Thank you', 'lafactory-lister-for-ebay'),
                        'delay'      => __('Delay notice', 'lafactory-lister-for-ebay'),
                    ];
                    $template_bodies = [
                        'shipping' => __("Hi,\n\nThank you for your order! Your item has been shipped and is on its way. You'll receive a tracking number shortly.\n\nPlease don't hesitate to contact me if you have any questions.\n\nBest regards", 'lafactory-lister-for-ebay'),
                        'tracking' => __("Hi,\n\nYour tracking number is: [TRACKING_NUMBER]\n\nYou can track your package at: [CARRIER_WEBSITE]\n\nEstimated delivery: [DATE]\n\nBest regards", 'lafactory-lister-for-ebay'),
                        'return'   => __("Hi,\n\nI'm sorry the item did not work out for you. Please open a return request from your eBay purchase history: eBay gives you the return steps and the shipping details.\n\nI will process your refund as soon as the item is back.\n\nBest regards", 'lafactory-lister-for-ebay'),
                        'thanks'   => __("Hi,\n\nThank you so much for your purchase! It was a pleasure doing business with you.\n\nI hope to see you again soon!\n\nBest regards", 'lafactory-lister-for-ebay'),
                        'delay'    => __("Hi,\n\nI wanted to let you know that your order is experiencing a short delay due to [REASON]. I expect it to ship within [TIMEFRAME].\n\nI sincerely apologize for any inconvenience and appreciate your patience.\n\nBest regards", 'lafactory-lister-for-ebay'),
                    ];
                    foreach ($quick_templates as $key => $label):
                    ?>
                    <button type="button" class="lflister-filter-chip lflister-quick-reply-tpl" data-tpl="<?php echo esc_attr($key); ?>"
                            style="cursor:pointer;">
                        <?php echo esc_html($label); ?>
                    </button>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="lflister-form-group">
                <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:5px;">
                    <label class="lflister-form-label" for="lflister-reply-body" style="margin:0;"><?php esc_html_e('Your message', 'lafactory-lister-for-ebay'); ?></label>
                    <!-- eBay hard limit is 1000 chars for buyer replies -->
                    <span id="lflister-reply-char-count" style="font-size:11px;color:var(--lflister-text-muted);">0 / 1000</span>
                </div>
                <textarea id="lflister-reply-body" rows="7" class="lflister-form-control"
                          style="resize:vertical;line-height:1.6;"
                          placeholder="<?php esc_attr_e('Write a professional response to your buyer...', 'lafactory-lister-for-ebay'); ?>"
                          maxlength="1000"></textarea>
                <div style="display:flex;align-items:center;justify-content:space-between;margin-top:4px;">
                    <span style="font-size:11px;color:var(--lflister-text-muted);"><?php esc_html_e('Be professional and courteous. eBay recommends responding within 24 hours.', 'lafactory-lister-for-ebay'); ?></span>
                    <span id="lflister-reply-char-warn" style="font-size:11px;font-weight:600;color:var(--lflister-danger);display:none;">
                        <?php esc_html_e('Approaching eBay 1000-char limit', 'lafactory-lister-for-ebay'); ?>
                    </span>
                </div>
            </div>
            <?php lflister_view_script('messages-2', [
    'v0' => $template_bodies,
]); ?>
        </div>
        <div class="lflister-modal-footer">
            <button type="button" class="lflister-btn lflister-btn-ghost lflister-modal-close"><?php esc_html_e('Cancel', 'lafactory-lister-for-ebay'); ?></button>
            <button type="button" class="lflister-btn lflister-btn-primary" id="lflister-send-reply">
                <span class="dashicons dashicons-email-alt" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                <?php esc_html_e('Send Reply', 'lafactory-lister-for-ebay'); ?>
            </button>
        </div>
    </div>
</div>

