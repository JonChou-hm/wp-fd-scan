<?php
namespace OwnerTrail\Admin;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Integrity\SearchViewCheck;
use OwnerTrail\Model\Event;

/**
 * R11 on the Code screen: each page as a visitor got it, as Googlebot got
 * it and as a visitor from a Google search got it, side by side: status,
 * size, title and language. Never the page itself.
 */
final class SearchViewPanel
{
    /** @param mixed $stored SearchViewCheck::RESULT_OPTION */
    public static function html($stored, bool $canWrite): string
    {
        $button = '';
        if ($canWrite) {
            $button = '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="ownertrail-inline-form">'
                . '<input type="hidden" name="action" value="' . esc_attr(Actions::ACTION_TEST_SEARCH_VIEW) . '">'
                . wp_nonce_field(Actions::ACTION_TEST_SEARCH_VIEW, '_wpnonce', true, false)
                . '<button type="submit" class="button">' . esc_html__('Test now', 'ownertrail') . '</button></form>';
        }
        $open = '<div class="postbox ownertrail-section ownertrail-search-view"><h2 class="hndle is-non-sortable"><span>' . esc_html__('What search engines see', 'ownertrail') . '</span></h2><div class="inside">';
        $close = '</div></div>';
        if (!is_array($stored) || !isset($stored['verdict'], $stored['pages']) || !is_array($stored['pages'])) {
            return $open . '<p>' . esc_html__('Not tested yet. Once a day this site asks itself for a few pages as a browser, as Googlebot and as a visitor from a Google search, to catch SEO spam that only search engines are shown.', 'ownertrail') . '</p>' . $button . $close;
        }
        $verdicts = array(
            'clean' => array('ok', __('Search engines are shown the same pages as visitors.', 'ownertrail')),
            'cloaking' => array('risk', __('Search engines are shown something visitors are not.', 'ownertrail')),
            'inconclusive' => array('watch', __('Not conclusive: a firewall or cache answered the test differently, or it ran out of time. Nothing suggests spam.', 'ownertrail')),
            'unavailable' => array('watch', __('This server could not reach its own pages, so the test could not run.', 'ownertrail')),
        );
        $verdict = isset($verdicts[$stored['verdict']]) ? $verdicts[$stored['verdict']] : $verdicts['inconclusive'];
        $signals = isset($stored['signals']) && is_array($stored['signals']) ? $stored['signals'] : array();
        $rows = array();
        foreach ($stored['pages'] as $page => $seen) {
            if (!is_array($seen)) {
                continue;
            }
            $found = isset($signals[$page]) && is_array($signals[$page]) ? $signals[$page] : array();
            if ($found === array()) {
                $chip = '<span class="ownertrail-chip ownertrail-chip-ok">' . esc_html__('Same', 'ownertrail') . '</span>';
            } else {
                $chip = '<span class="ownertrail-chip ownertrail-chip-' . (SearchViewCheck::pageSeverity($found) === Event::SEVERITY_HIGH ? 'risk' : 'watch') . '">'
                    . esc_html(implode('; ', array_map(array(SearchViewCheck::class, 'label'), array_map('strval', array_keys($found)))))
                    . '</span>';
            }
            $rows[] = sprintf(
                '<tr><td data-label="%6$s"><code>%1$s</code></td><td data-label="%7$s">%2$s</td><td data-label="%8$s">%3$s</td><td data-label="%9$s">%4$s</td><td>%5$s</td></tr>',
                esc_html(SearchViewCheck::pageLabel((string) $page)),
                self::cell(isset($seen['browser']) ? $seen['browser'] : null),
                self::cell(isset($seen['googlebot']) ? $seen['googlebot'] : null),
                self::cell(isset($seen['from_google']) ? $seen['from_google'] : null),
                $chip,
                esc_attr(__('Page', 'ownertrail')),
                esc_attr(__('A visitor', 'ownertrail')),
                esc_attr(__('Googlebot', 'ownertrail')),
                esc_attr(__('From a Google search', 'ownertrail'))
            );
        }

        return $open
            . '<p><span class="ownertrail-chip ownertrail-chip-' . esc_attr($verdict[0]) . '">' . esc_html($verdict[1]) . '</span></p>'
            . ($stored['verdict'] === 'cloaking' ? ProMoments::serviceNote() : '')
            . '<table class="widefat striped ownertrail-events-table ownertrail-search-view-table"><thead><tr>'
            . '<th scope="col">' . esc_html__('Page', 'ownertrail') . '</th>'
            . '<th scope="col">' . esc_html__('A visitor', 'ownertrail') . '</th>'
            . '<th scope="col">' . esc_html__('Googlebot', 'ownertrail') . '</th>'
            . '<th scope="col">' . esc_html__('From a Google search', 'ownertrail') . '</th>'
            . '<th scope="col"></th></tr></thead><tbody>' . implode('', $rows) . '</tbody></table>'
            . '<p class="description">' . esc_html(sprintf(
                /* translators: %s: how long ago */
                __('Tested %s. Spam aimed only at Google\'s own network addresses cannot be seen from here; Search Console\'s URL inspection can.', 'ownertrail'),
                Formatter::relativeAge(isset($stored['checked']) ? (int) $stored['checked'] : null, time())
            )) . '</p>'
            . $button . $close;
    }

    /** One answer: status, size, where it redirects, its title and language. Escaped here. */
    private static function cell($seen): string
    {
        if (!is_array($seen)) {
            return '<span class="description">' . esc_html__('not asked', 'ownertrail') . '</span>';
        }
        $status = isset($seen['status']) ? (int) $seen['status'] : 0;
        $line = $status > 0
            /* translators: %s: size, e.g. "34 KB" */
            ? sprintf('%d · %s', $status, sprintf(__('%s KB', 'ownertrail'), number_format_i18n((int) ceil((isset($seen['bytes']) ? (int) $seen['bytes'] : 0) / 1024))))
            : __('no answer', 'ownertrail');
        if (!empty($seen['redirect'])) {
            /* translators: %s: address redirected to */
            $line .= ' · ' . sprintf(__('to %s', 'ownertrail'), (string) $seen['redirect']);
        }
        if (!empty($seen['lang'])) {
            $line .= ' · ' . (string) $seen['lang'];
        }
        $title = isset($seen['title']) ? (string) $seen['title'] : '';

        return esc_html($line) . ($title !== '' ? '<br><span class="description">' . esc_html($title) . '</span>' : '');
    }
}
