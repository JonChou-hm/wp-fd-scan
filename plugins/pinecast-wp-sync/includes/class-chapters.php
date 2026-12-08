<?php

namespace Pinecast;

if (!defined('ABSPATH')) exit; // Exit if accessed directly

/**
 * Minimal Podcasting 2.0 JSON chapters parser and HTML converter.
 *
 * Handles the subset of the format that Pinecast generates for episodes: a
 * `chapters` list of objects with a `startTime` in seconds (possibly
 * fractional), a `title`, and an optional `url`. Anything else (`endTime`,
 * images, locations, ...) is ignored, and so is a chapter that has no usable
 * start time or title.
 */
class Chapters {

    /**
     * Convert chapters to list HTML: one `HH:MM:SS Title` item per chapter,
     * with the title linked when the chapter has a link.
     *
     * @param array[]|null $chapters Chapters as returned by parse().
     * @return string|null HTML markup, or null if there are no chapters.
     */
    public static function to_html($chapters) {
        if (empty($chapters)) {
            return null;
        }

        $html = '<ul aria-label="' . esc_attr__('Chapters', 'pinecast') . '">';
        foreach ($chapters as $chapter) {
            $title = esc_html($chapter['title']);
            if ($chapter['url'] !== null) {
                // Only web links; esc_url() returns '' for anything else.
                $url = esc_url($chapter['url'], array('http', 'https'));
                if ($url !== '') {
                    $title = '<a href="' . $url . '">' . $title . '</a>';
                }
            }
            $html .= '<li>' . esc_html(self::format_time($chapter['start'])) . ' ' . $title . '</li>';
        }
        $html .= '</ul>';

        return $html;
    }

    /**
     * Parse a JSON chapters document.
     *
     * @param string $json Raw JSON chapters document.
     * @return array[]|null List of arrays with `start` (float, seconds),
     *                      `title` (string) and `url` (string|null) keys,
     *                      ordered by start time; null if the document is not
     *                      JSON chapters.
     */
    public static function parse($json) {
        $document = json_decode($json);
        if (!is_object($document) || !isset($document->chapters) || !is_array($document->chapters)) {
            return null;
        }

        $chapters = array();
        foreach ($document->chapters as $index => $chapter) {
            if (!is_object($chapter)) {
                continue;
            }

            $start = isset($chapter->startTime) ? $chapter->startTime : null;
            if ((!is_int($start) && !is_float($start)) || !is_finite($start) || $start < 0) {
                continue;
            }

            $title = isset($chapter->title) && is_string($chapter->title)
                ? trim(preg_replace('/\s+/u', ' ', $chapter->title))
                : '';
            if ($title === '') {
                continue;
            }

            $url = isset($chapter->url) && is_string($chapter->url) ? trim($chapter->url) : '';

            $chapters[] = array(
                'start' => (float) $start,
                'title' => $title,
                'url'   => $url === '' ? null : $url,
                // Keeps chapters with the same start in document order, as
                // usort() is not stable before PHP 8.
                'index' => $index,
            );
        }

        usort($chapters, function ($a, $b) {
            if ($a['start'] === $b['start']) {
                return $a['index'] - $b['index'];
            }
            return $a['start'] < $b['start'] ? -1 : 1;
        });

        return $chapters;
    }

    /**
     * Format a start time as HH:MM:SS, dropping the fraction of a second.
     *
     * @param float $seconds Start time in seconds.
     * @return string The time, with at least two digits of hours.
     */
    public static function format_time($seconds) {
        $seconds = floor($seconds);

        return sprintf(
            '%02.0f:%02.0f:%02.0f',
            floor($seconds / 3600),
            floor(fmod($seconds, 3600) / 60),
            fmod($seconds, 60)
        );
    }
}
