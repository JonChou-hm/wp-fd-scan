<?php
if (! defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included admin-template variables are scoped to the render method.
global $wp_locale;

$listUrl = admin_url('admin.php?page=maildroppa-rss-newsletters');
$newUrl = add_query_arg('view', 'new', $listUrl);
$siteFeedUrl = get_feed_link();
$categoryFeeds = get_categories(['hide_empty' => false]);
$timeZones = array_values(array_unique(array_merge([wp_timezone_string()], \DateTimeZone::listIdentifiers())));
$reviewPeriodPresets = [
    30   => __('30 minutes', 'maildroppa'),
    60   => __('1 hour', 'maildroppa'),
    120  => __('2 hours', 'maildroppa'),
    180  => __('3 hours', 'maildroppa'),
    360  => __('6 hours', 'maildroppa'),
    720  => __('12 hours', 'maildroppa'),
    1440 => __('24 hours', 'maildroppa'),
];
$subjectTokens = [
    '{{feed.title}}'  => __('Feed name', 'maildroppa'),
    '{{first.title}}' => __('Newest post title', 'maildroppa'),
    '{{count}}'       => __('Number of posts', 'maildroppa'),
    '{{date}}'        => __('Date', 'maildroppa'),
];
?>
<div class="wrap maildroppa-admin-wrap maildroppa-rss-page" data-maildroppa-page="rss-newsletters">
    <div id="maildroppa-rss-result" class="maildroppa-result" aria-live="polite"></div>

    <section class="maildroppa-rss-view" id="maildroppa-rss-list" data-rss-view="list" aria-labelledby="maildroppa-rss-list-title">
        <h1 class="wp-heading-inline" id="maildroppa-rss-list-title" tabindex="-1"><?php echo esc_html__('RSS Newsletters', 'maildroppa'); ?></h1>
        <a href="<?php echo esc_url($newUrl); ?>" class="page-title-action" data-rss-nav="new"><?php echo esc_html__('Add RSS Newsletter', 'maildroppa'); ?></a>
        <hr class="wp-header-end" />

        <ul class="subsubsub" aria-label="<?php echo esc_attr__('RSS Newsletters', 'maildroppa'); ?>">
            <li><a href="<?php echo esc_url($listUrl); ?>" data-rss-nav="list" data-rss-list-view="current"><?php echo esc_html__('Current', 'maildroppa'); ?></a> |</li>
            <li><a href="<?php echo esc_url(add_query_arg('view', 'archived', $listUrl)); ?>" data-rss-nav="archived" data-rss-list-view="archived"><?php echo esc_html__('Archived', 'maildroppa'); ?></a></li>
        </ul>
        <div class="clear"></div>

        <div class="maildroppa-rss-intro">
            <p class="maildroppa-rss-intro__text"><?php echo esc_html__('Turn new blog posts — or any RSS feed — into a newsletter that sends itself.', 'maildroppa'); ?></p>
            <div class="maildroppa-rss-site-feed">
                <span><?php echo esc_html__('Your blog feed:', 'maildroppa'); ?></span>
                <code id="maildroppa-rss-site-feed-url"><?php echo esc_html($siteFeedUrl); ?></code>
                <button type="button" class="button" id="maildroppa-rss-copy-feed" aria-label="<?php echo esc_attr__('Copy your blog feed URL', 'maildroppa'); ?>"><?php echo esc_html__('Copy', 'maildroppa'); ?></button>
            </div>
        </div>

        <div data-rss-result-slot></div>

        <table class="wp-list-table widefat fixed striped table-view-list maildroppa-rss-table" id="maildroppa-rss-table">
            <thead>
                <tr>
                    <th scope="col" class="manage-column column-primary column-newsletter"><?php echo esc_html__('Newsletter', 'maildroppa'); ?></th>
                    <th scope="col" class="manage-column column-sends"><?php echo esc_html__('Sends', 'maildroppa'); ?></th>
                    <th scope="col" class="manage-column column-approval"><?php echo esc_html__('Approval', 'maildroppa'); ?></th>
                    <th scope="col" class="manage-column column-next-send"><?php echo esc_html__('Next send', 'maildroppa'); ?></th>
                    <th scope="col" class="manage-column column-status"><?php echo esc_html__('Status', 'maildroppa'); ?></th>
                </tr>
            </thead>
            <tbody id="maildroppa-rss-table-body">
                <tr class="no-items"><td colspan="5"><?php echo esc_html__('Loading...', 'maildroppa'); ?></td></tr>
            </tbody>
        </table>

        <div class="maildroppa-box maildroppa-empty" id="maildroppa-rss-empty" hidden>
            <span class="dashicons dashicons-rss" aria-hidden="true"></span>
            <h2 class="maildroppa-empty__title"><?php echo esc_html__('Send your new posts automatically', 'maildroppa'); ?></h2>
            <p class="maildroppa-empty__text"><?php echo esc_html__('Pick a schedule, and Maildroppa turns your newest blog posts into a newsletter. The first issue always waits for your approval.', 'maildroppa'); ?></p>
            <a class="button button-primary button-hero" href="<?php echo esc_url($newUrl); ?>" data-rss-nav="new"><?php echo esc_html__('Create RSS newsletter', 'maildroppa'); ?></a>
        </div>
    </section>

    <section class="maildroppa-rss-view" id="maildroppa-rss-activity" data-rss-view="activity" hidden aria-labelledby="maildroppa-rss-activity-title">
        <a class="maildroppa-back-link" href="<?php echo esc_url($listUrl); ?>" data-rss-nav="list"><?php echo esc_html__('RSS Newsletters', 'maildroppa'); ?></a>
        <div class="maildroppa-rss-view-header">
            <div class="maildroppa-rss-view-header__main">
                <div class="maildroppa-rss-view-header__title">
                    <h1 id="maildroppa-rss-activity-title" tabindex="-1"></h1>
                    <span id="maildroppa-rss-activity-status"></span>
                </div>
                <p class="maildroppa-rss-view-header__meta" id="maildroppa-rss-activity-meta"></p>
            </div>
            <div class="maildroppa-rss-view-header__actions" id="maildroppa-rss-activity-actions"></div>
        </div>

        <div data-rss-result-slot></div>

        <div id="maildroppa-rss-pending-issues" aria-live="polite"></div>

        <section class="maildroppa-box maildroppa-rss-activity-box" aria-labelledby="maildroppa-rss-issues-title">
            <div class="maildroppa-box__header">
                <h2 class="maildroppa-box__title" id="maildroppa-rss-issues-title"><?php echo esc_html__('Newsletter issues', 'maildroppa'); ?></h2>
            </div>
            <div class="maildroppa-rss-table-scroll">
                <table class="widefat striped maildroppa-rss-issues-table">
                    <thead>
                        <tr>
                            <th scope="col"><?php echo esc_html__('Issue', 'maildroppa'); ?></th>
                            <th scope="col"><?php echo esc_html__('Posts', 'maildroppa'); ?></th>
                            <th scope="col"><?php echo esc_html__('Status', 'maildroppa'); ?></th>
                            <th scope="col"><?php echo esc_html__('Created', 'maildroppa'); ?></th>
                            <th scope="col"><span class="screen-reader-text"><?php echo esc_html__('Report', 'maildroppa'); ?></span></th>
                        </tr>
                    </thead>
                    <tbody id="maildroppa-rss-issues-body">
                        <tr><td colspan="5"><?php echo esc_html__('Loading...', 'maildroppa'); ?></td></tr>
                    </tbody>
                </table>
            </div>
            <nav class="maildroppa-pagination" id="maildroppa-rss-issues-pagination" aria-label="<?php echo esc_attr__('Generated issues pages', 'maildroppa'); ?>"></nav>
        </section>

        <section class="maildroppa-box maildroppa-rss-activity-box" aria-labelledby="maildroppa-rss-checks-title">
            <div class="maildroppa-box__header">
                <h2 class="maildroppa-box__title" id="maildroppa-rss-checks-title"><?php echo esc_html__('Recent feed checks', 'maildroppa'); ?></h2>
            </div>
            <div class="maildroppa-rss-table-scroll">
                <table class="widefat striped maildroppa-rss-checks-table">
                    <thead>
                        <tr>
                            <th scope="col"><?php echo esc_html__('Checked', 'maildroppa'); ?></th>
                            <th scope="col"><?php echo esc_html__('Result', 'maildroppa'); ?></th>
                            <th scope="col"><?php echo esc_html__('New items', 'maildroppa'); ?></th>
                            <th scope="col"><?php echo esc_html__('Details', 'maildroppa'); ?></th>
                        </tr>
                    </thead>
                    <tbody id="maildroppa-rss-checks-body">
                        <tr><td colspan="4"><?php echo esc_html__('Loading...', 'maildroppa'); ?></td></tr>
                    </tbody>
                </table>
            </div>
            <nav class="maildroppa-pagination" id="maildroppa-rss-checks-pagination" aria-label="<?php echo esc_attr__('Feed check pages', 'maildroppa'); ?>"></nav>
        </section>
    </section>

    <section class="maildroppa-rss-view" id="maildroppa-rss-editor" data-rss-view="editor" hidden aria-labelledby="maildroppa-rss-editor-title">
        <a class="maildroppa-back-link" href="<?php echo esc_url($listUrl); ?>" data-rss-nav="list"><?php echo esc_html__('RSS Newsletters', 'maildroppa'); ?></a>
        <h1 id="maildroppa-rss-editor-title"><?php echo esc_html__('Add RSS Newsletter', 'maildroppa'); ?></h1>

        <div data-rss-result-slot></div>

        <form id="maildroppa-rss-form" class="maildroppa-layout-sidebar maildroppa-rss-form">
            <input type="hidden" name="id" value="" />

            <div class="maildroppa-layout-sidebar__main">
                <div class="maildroppa-box">
                    <div class="maildroppa-box__body">
                        <label class="maildroppa-rss-label" for="maildroppa-rss-name"><?php echo esc_html__('Newsletter name', 'maildroppa'); ?></label>
                        <input type="text" id="maildroppa-rss-name" name="name" class="maildroppa-rss-name" placeholder="<?php echo esc_attr__('e.g. Weekly journal digest', 'maildroppa'); ?>" required />
                    </div>
                </div>

                <section class="maildroppa-box" aria-labelledby="maildroppa-rss-step-source">
                    <div class="maildroppa-box__header">
                        <h2 class="maildroppa-box__title" id="maildroppa-rss-step-source"><?php echo esc_html__('1. What should it send?', 'maildroppa'); ?></h2>
                    </div>
                    <div class="maildroppa-box__body">
                        <fieldset class="maildroppa-choice-cards maildroppa-choice-cards--columns">
                            <legend class="screen-reader-text"><?php echo esc_html__('Feed source', 'maildroppa'); ?></legend>
                            <label class="maildroppa-choice-card">
                                <input type="radio" name="feedSource" value="site" checked />
                                <span>
                                    <span class="maildroppa-choice-card__title"><?php echo esc_html__('My blog posts', 'maildroppa'); ?></span>
                                    <span class="maildroppa-choice-card__text maildroppa-rss-site-feed-text"><?php echo esc_html(sprintf(/* translators: %s: URL of the WordPress site feed. */ __('%s — always up to date', 'maildroppa'), $siteFeedUrl)); ?></span>
                                </span>
                            </label>
                            <label class="maildroppa-choice-card">
                                <input type="radio" name="feedSource" value="other" />
                                <span>
                                    <span class="maildroppa-choice-card__title"><?php echo esc_html__('Another RSS feed', 'maildroppa'); ?></span>
                                    <span class="maildroppa-choice-card__text"><?php echo esc_html__('Any RSS or Atom feed address', 'maildroppa'); ?></span>
                                </span>
                            </label>
                        </fieldset>

                        <div class="maildroppa-rss-field" data-rss-fields="category-feed">
                            <label for="maildroppa-rss-category"><?php echo esc_html__('Blog category', 'maildroppa'); ?></label>
                            <select id="maildroppa-rss-category" name="categoryFeed">
                                <option value="<?php echo esc_url($siteFeedUrl); ?>"><?php echo esc_html__('All categories', 'maildroppa'); ?></option>
                                <?php foreach ($categoryFeeds as $category) : ?>
                                    <option value="<?php echo esc_url(get_category_feed_link($category->term_id)); ?>"><?php echo esc_html($category->name); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="maildroppa-rss-feed-check">
                            <div class="maildroppa-rss-field maildroppa-rss-feed-url" data-rss-fields="feed-url">
                                <label class="maildroppa-rss-label" for="maildroppa-rss-feed-url"><?php echo esc_html__('Feed URL', 'maildroppa'); ?></label>
                                <input type="url" id="maildroppa-rss-feed-url" name="feedUrl" class="code" placeholder="https://example.com/feed" required />
                            </div>
                            <button type="button" class="button" id="maildroppa-rss-preview-feed"><?php echo esc_html__('Preview feed', 'maildroppa'); ?></button>
                        </div>
                        <div id="maildroppa-rss-feed-preview" class="maildroppa-rss-feed-preview" aria-live="polite" hidden></div>
                    </div>
                </section>

                <section class="maildroppa-box" aria-labelledby="maildroppa-rss-step-trigger">
                    <div class="maildroppa-box__header">
                        <h2 class="maildroppa-box__title" id="maildroppa-rss-step-trigger"><?php echo esc_html__('2. When should it send?', 'maildroppa'); ?></h2>
                    </div>
                    <div class="maildroppa-box__body">
                        <fieldset class="maildroppa-choice-cards">
                            <legend class="screen-reader-text"><?php echo esc_html__('Send when', 'maildroppa'); ?></legend>
                            <label class="maildroppa-choice-card">
                                <input type="radio" name="triggerMode" value="INSTANT" />
                                <span class="maildroppa-choice-card__title"><?php echo esc_html__('As soon as there’s a new post', 'maildroppa'); ?></span>
                            </label>
                            <label class="maildroppa-choice-card">
                                <input type="radio" name="triggerMode" value="SCHEDULE" checked />
                                <span class="maildroppa-choice-card__title"><?php echo esc_html__('On a schedule', 'maildroppa'); ?></span>
                            </label>
                            <label class="maildroppa-choice-card">
                                <input type="radio" name="triggerMode" value="THRESHOLD" />
                                <span class="maildroppa-choice-card__title"><?php echo esc_html__('When enough new posts have come in', 'maildroppa'); ?></span>
                            </label>
                        </fieldset>

                        <div class="maildroppa-rss-schedule" data-rss-fields="schedule">
                            <div class="maildroppa-rss-inline">
                                <label class="screen-reader-text" for="maildroppa-rss-frequency"><?php echo esc_html__('Frequency', 'maildroppa'); ?></label>
                                <select id="maildroppa-rss-frequency" name="scheduleFrequency">
                                    <option value="DAILY"><?php echo esc_html__('Every day', 'maildroppa'); ?></option>
                                    <option value="WEEKLY"><?php echo esc_html__('Every week', 'maildroppa'); ?></option>
                                    <option value="MONTHLY"><?php echo esc_html__('Every month', 'maildroppa'); ?></option>
                                </select>
                                <span class="maildroppa-rss-inline" data-rss-field="monthday">
                                    <label for="maildroppa-rss-day-of-month"><?php echo esc_html__('on day', 'maildroppa'); ?></label>
                                    <input type="number" id="maildroppa-rss-day-of-month" name="scheduleDayOfMonth" class="small-text" min="1" max="31" value="1" required />
                                </span>
                                <label for="maildroppa-rss-time"><?php echo esc_html__('at', 'maildroppa'); ?></label>
                                <input type="time" id="maildroppa-rss-time" name="scheduleTime" value="08:00" required />
                                <label for="maildroppa-rss-timezone"><?php echo esc_html__('Time zone', 'maildroppa'); ?></label>
                                <select id="maildroppa-rss-timezone" name="scheduleTimeZone" required>
                                    <?php foreach ($timeZones as $timeZone) : ?>
                                        <option value="<?php echo esc_attr($timeZone); ?>"><?php echo esc_html($timeZone); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <fieldset class="maildroppa-rss-weekdays" data-rss-field="weekday">
                                <legend class="maildroppa-rss-label"><?php echo esc_html__('On these days', 'maildroppa'); ?></legend>
                                <div class="maildroppa-rss-weekdays__options">
                                    <?php foreach (range(1, 7) as $weekday) : ?>
                                        <?php $weekdayName = $wp_locale->get_weekday($weekday % 7); ?>
                                        <label class="maildroppa-rss-weekday" title="<?php echo esc_attr($weekdayName); ?>">
                                            <input type="checkbox" name="scheduleWeekday" value="<?php echo esc_attr((string) $weekday); ?>" />
                                            <span aria-hidden="true"><?php echo esc_html($wp_locale->get_weekday_abbrev($weekdayName)); ?></span>
                                            <span class="screen-reader-text"><?php echo esc_html($weekdayName); ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </fieldset>
                        </div>

                        <div class="maildroppa-rss-inline" data-rss-field="minItems">
                            <label for="maildroppa-rss-min-items">
                                <span data-rss-trigger-text="SCHEDULE"><?php echo esc_html__('Only send if there are at least', 'maildroppa'); ?></span>
                                <span data-rss-trigger-text="THRESHOLD"><?php echo esc_html__('Send once there are at least', 'maildroppa'); ?></span>
                            </label>
                            <input type="number" id="maildroppa-rss-min-items" name="minItems" class="small-text" min="1" max="20" value="1" required />
                            <span><?php echo esc_html__('new posts', 'maildroppa'); ?></span>
                        </div>
                        <div class="maildroppa-rss-inline" data-rss-fields="threshold-age">
                            <label for="maildroppa-rss-max-age"><?php echo esc_html__('Ignore posts older than', 'maildroppa'); ?></label>
                            <input type="number" id="maildroppa-rss-max-age" name="thresholdMaxAgeDays" class="small-text" min="1" max="365" value="14" required />
                            <span><?php echo esc_html__('days', 'maildroppa'); ?></span>
                        </div>
                    </div>
                </section>

                <section class="maildroppa-box" aria-labelledby="maildroppa-rss-step-audience">
                    <div class="maildroppa-box__header">
                        <h2 class="maildroppa-box__title" id="maildroppa-rss-step-audience"><?php echo esc_html__('3. Who gets it, and from whom?', 'maildroppa'); ?></h2>
                    </div>
                    <div class="maildroppa-box__body maildroppa-rss-grid">
                        <div class="maildroppa-rss-field">
                            <label class="maildroppa-rss-label" for="maildroppa-rss-segment"><?php echo esc_html__('Recipients', 'maildroppa'); ?></label>
                            <select id="maildroppa-rss-segment" name="segmentId"><option value=""><?php echo esc_html__('All confirmed subscribers', 'maildroppa'); ?></option></select>
                        </div>
                        <div class="maildroppa-rss-field">
                            <label class="maildroppa-rss-label" for="maildroppa-rss-topic"><?php echo esc_html__('Topic', 'maildroppa'); ?></label>
                            <select id="maildroppa-rss-topic" name="topicId" aria-describedby="maildroppa-rss-topic-help" required><option value=""><?php echo esc_html__('Loading topics...', 'maildroppa'); ?></option></select>
                            <p class="description" id="maildroppa-rss-topic-help"><?php echo esc_html__('Subscribers who opt out of this topic won’t get it.', 'maildroppa'); ?></p>
                        </div>
                        <div class="maildroppa-rss-field">
                            <label class="maildroppa-rss-label" for="maildroppa-rss-sender"><?php echo esc_html__('Sender', 'maildroppa'); ?></label>
                            <select id="maildroppa-rss-sender" name="senderProfileId" required><option value=""><?php echo esc_html__('Loading sender profiles...', 'maildroppa'); ?></option></select>
                            <p class="description" id="maildroppa-rss-sender-profile-details" aria-live="polite"></p>
                            <p class="description">
                                <?php echo esc_html__('Senders are managed in Maildroppa.', 'maildroppa'); ?>
                                <a class="maildroppa-external-link" id="maildroppa-rss-manage-senders" href="#" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Manage senders', 'maildroppa'); ?><span class="screen-reader-text"> <?php echo esc_html__('(opens in a new tab)', 'maildroppa'); ?></span></a>
                            </p>
                        </div>
                    </div>
                </section>

                <section class="maildroppa-box" aria-labelledby="maildroppa-rss-step-email">
                    <div class="maildroppa-box__header">
                        <h2 class="maildroppa-box__title" id="maildroppa-rss-step-email"><?php echo esc_html__('4. Email', 'maildroppa'); ?></h2>
                    </div>
                    <div class="maildroppa-box__body">
                        <div class="maildroppa-rss-field">
                            <label class="maildroppa-rss-label" for="maildroppa-rss-subject"><?php echo esc_html__('Subject line', 'maildroppa'); ?></label>
                            <input type="text" id="maildroppa-rss-subject" name="subjectPattern" class="large-text" value="{{feed.title}}: {{first.title}}" aria-describedby="maildroppa-rss-subject-example" required />
                            <div class="maildroppa-rss-tokens" role="group" aria-labelledby="maildroppa-rss-tokens-label">
                                <span id="maildroppa-rss-tokens-label"><?php echo esc_html__('Insert:', 'maildroppa'); ?></span>
                                <?php foreach ($subjectTokens as $token => $tokenLabel) : ?>
                                    <button type="button" class="maildroppa-rss-token" data-rss-token="<?php echo esc_attr($token); ?>" title="<?php echo esc_attr($token); ?>">+ <?php echo esc_html($tokenLabel); ?></button>
                                <?php endforeach; ?>
                            </div>
                            <p class="description" id="maildroppa-rss-subject-example"></p>
                        </div>
                        <div id="maildroppa-rss-content-notice" class="maildroppa-callout maildroppa-rss-locked" hidden>
                            <span>
                                <?php echo esc_html__('This email was designed in Maildroppa. Your design stays as it is when you save here.', 'maildroppa'); ?>
                                <a class="maildroppa-external-link" href="#" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Edit email in Maildroppa', 'maildroppa'); ?><span class="screen-reader-text"> <?php echo esc_html__('(opens in a new tab)', 'maildroppa'); ?></span></a>
                            </span>
                        </div>
                        <div class="maildroppa-rss-field">
                            <label class="maildroppa-rss-label" for="maildroppa-rss-intro"><?php echo esc_html__('Opening text', 'maildroppa'); ?> <span class="maildroppa-rss-optional"><?php echo esc_html__('(optional)', 'maildroppa'); ?></span></label>
                            <textarea id="maildroppa-rss-intro" name="introText" rows="2" placeholder="<?php echo esc_attr__('e.g. Hi! Here’s what’s new on the blog.', 'maildroppa'); ?>"></textarea>
                        </div>
                        <div class="maildroppa-rss-field">
                            <label class="maildroppa-rss-label" for="maildroppa-rss-outro"><?php echo esc_html__('Closing text', 'maildroppa'); ?> <span class="maildroppa-rss-optional"><?php echo esc_html__('(optional)', 'maildroppa'); ?></span></label>
                            <textarea id="maildroppa-rss-outro" name="outroText" rows="2" placeholder="<?php echo esc_attr__('e.g. Happy reading!', 'maildroppa'); ?>"></textarea>
                        </div>
                        <fieldset id="maildroppa-rss-card-options" class="maildroppa-rss-field">
                            <legend class="maildroppa-rss-label"><?php echo esc_html__('Post appearance', 'maildroppa'); ?></legend>
                            <?php foreach (['Image' => __('Image', 'maildroppa'), 'Excerpt' => __('Excerpt', 'maildroppa'), 'Date' => __('Date', 'maildroppa'), 'Author' => __('Author', 'maildroppa'), 'Button' => __('Read more button', 'maildroppa')] as $option => $label) : ?>
                                <label><input type="checkbox" name="rssShow<?php echo esc_attr($option); ?>"<?php checked($option !== 'Author'); ?> /> <?php echo esc_html($label); ?></label>
                            <?php endforeach; ?>
                            <label for="maildroppa-rss-button-label"><?php echo esc_html__('Button label', 'maildroppa'); ?></label>
                            <input type="text" id="maildroppa-rss-button-label" name="rssButtonLabel" maxlength="100" value="<?php echo esc_attr__('Read more', 'maildroppa'); ?>" required />
                        </fieldset>
                        <div class="maildroppa-rss-inline">
                            <label for="maildroppa-rss-max-items"><?php echo esc_html__('Show up to', 'maildroppa'); ?></label>
                            <input type="number" id="maildroppa-rss-max-items" name="maxItemsPerIssue" class="small-text" min="1" max="20" value="10" required />
                            <span><?php echo esc_html__('posts per email', 'maildroppa'); ?></span>
                        </div>
                    </div>
                </section>

                <section class="maildroppa-box" aria-labelledby="maildroppa-rss-step-approval">
                    <div class="maildroppa-box__header">
                        <h2 class="maildroppa-box__title" id="maildroppa-rss-step-approval"><?php echo esc_html__('5. Approval', 'maildroppa'); ?></h2>
                    </div>
                    <div class="maildroppa-box__body">
                        <fieldset class="maildroppa-choice-cards">
                            <legend class="screen-reader-text"><?php echo esc_html__('Approval policy', 'maildroppa'); ?></legend>
                            <label class="maildroppa-choice-card">
                                <input type="radio" name="approvalMode" value="manual" />
                                <span>
                                    <span class="maildroppa-choice-card__title"><?php echo esc_html__('I approve every issue', 'maildroppa'); ?></span>
                                    <span class="maildroppa-choice-card__text"><?php echo esc_html__('Nothing is sent until you approve the issue.', 'maildroppa'); ?></span>
                                </span>
                            </label>
                            <label class="maildroppa-choice-card">
                                <input type="radio" name="approvalMode" value="window" checked />
                                <span>
                                    <span class="maildroppa-choice-card__title"><?php echo esc_html__('Send after a review period', 'maildroppa'); ?></span>
                                    <span class="maildroppa-choice-card__text"><?php echo esc_html__('Each issue goes out when the review period ends, unless you stop it.', 'maildroppa'); ?></span>
                                </span>
                            </label>
                            <label class="maildroppa-choice-card">
                                <input type="radio" name="approvalMode" value="auto" />
                                <span>
                                    <span class="maildroppa-choice-card__title"><?php echo esc_html__('Send automatically', 'maildroppa'); ?></span>
                                    <span class="maildroppa-choice-card__text"><?php echo esc_html__('Issues go out as soon as they’re ready.', 'maildroppa'); ?></span>
                                </span>
                            </label>
                        </fieldset>

                        <div class="maildroppa-rss-inline maildroppa-rss-review-period" data-rss-fields="review-period">
                            <label for="maildroppa-rss-review-preset"><?php echo esc_html__('Review period:', 'maildroppa'); ?></label>
                            <select id="maildroppa-rss-review-preset" name="reviewPeriodPreset">
                                <?php foreach ($reviewPeriodPresets as $minutes => $presetLabel) : ?>
                                    <option value="<?php echo esc_attr((string) $minutes); ?>"<?php selected($minutes, 120); ?>><?php echo esc_html($presetLabel); ?></option>
                                <?php endforeach; ?>
                                <option value="custom"><?php echo esc_html__('Custom…', 'maildroppa'); ?></option>
                            </select>
                            <span class="maildroppa-rss-inline" data-rss-fields="review-custom">
                                <input type="number" id="maildroppa-rss-review-minutes" name="reviewAutoReleaseMinutes" class="small-text" min="15" max="10080" value="120" aria-describedby="maildroppa-rss-review-minutes-help" required />
                                <label for="maildroppa-rss-review-minutes"><?php echo esc_html__('minutes', 'maildroppa'); ?></label>
                            </span>
                        </div>
                        <p class="description" id="maildroppa-rss-review-minutes-help" data-rss-fields="review-custom"><?php echo esc_html__('Any value from 15 minutes to 7 days (10080 minutes).', 'maildroppa'); ?></p>

                        <p class="maildroppa-rss-safety" id="maildroppa-rss-first-issue-note"><?php echo esc_html__('The very first issue always waits for your approval — even with automatic sending — so you can check how it looks.', 'maildroppa'); ?></p>
                    </div>
                </section>
            </div>

            <div class="maildroppa-layout-sidebar__aside maildroppa-layout-sidebar__aside--sticky">
                <section class="maildroppa-box" aria-labelledby="maildroppa-rss-summary-title">
                    <div class="maildroppa-box__header">
                        <h2 class="maildroppa-box__title" id="maildroppa-rss-summary-title"><?php echo esc_html__('Summary', 'maildroppa'); ?></h2>
                    </div>
                    <div class="maildroppa-box__body">
                        <ul class="maildroppa-rss-summary" id="maildroppa-rss-summary"></ul>
                        <div class="maildroppa-rss-summary-test" id="maildroppa-rss-editor-test" hidden>
                            <button type="button" class="button" id="maildroppa-rss-editor-test-button" data-action="test-email" data-newsletter-id=""><?php echo esc_html__('Send test email', 'maildroppa'); ?></button>
                            <p class="description"><?php echo esc_html__('Uses the saved settings.', 'maildroppa'); ?></p>
                        </div>
                    </div>
                    <div class="maildroppa-box__footer maildroppa-rss-editor-actions">
                        <button type="submit" class="button button-large" id="maildroppa-rss-save-paused"><?php echo esc_html__('Save as paused', 'maildroppa'); ?></button>
                        <button type="submit" class="button button-primary button-large" id="maildroppa-rss-save"><?php echo esc_html__('Create and activate', 'maildroppa'); ?></button>
                        <a class="button button-large" href="<?php echo esc_url($listUrl); ?>" id="maildroppa-rss-cancel" data-rss-nav="list"><?php echo esc_html__('Cancel', 'maildroppa'); ?></a>
                    </div>
                </section>
            </div>
        </form>
    </section>
</div>
