<?php

namespace Pinecast;

if (!defined('ABSPATH')) exit; // Exit if accessed directly

/**
 * Minimal WebVTT parser and HTML converter.
 *
 * Handles the subset of WebVTT that Pinecast generates for episode
 * transcripts: cues with an optional `<v Speaker>` voice tag and HTML-escaped
 * cue text. Unknown syntax (cue identifiers, cue settings, NOTE/STYLE/REGION
 * blocks, other inline tags) is tolerated and ignored.
 */
class Vtt {

    /**
     * Convert a WebVTT document to transcript HTML.
     *
     * Consecutive cues from the same speaker are merged into a single
     * paragraph, with the speaker name prefixed in bold.
     *
     * @param string $vtt Raw WebVTT document.
     * @return string|null HTML markup, or null if no cues were found.
     */
    public static function to_html($vtt) {
        $cues = self::parse($vtt);

        if (empty($cues)) {
            return null;
        }

        $paragraphs = array();
        $current = null;
        foreach ($cues as $cue) {
            if ($current !== null && $current['speaker'] === $cue['speaker']) {
                $current['text'] .= ' ' . $cue['text'];
            } else {
                if ($current !== null) {
                    $paragraphs[] = $current;
                }
                $current = $cue;
            }
        }
        $paragraphs[] = $current;

        $html = '';
        foreach ($paragraphs as $paragraph) {
            $html .= '<p>';
            if ($paragraph['speaker'] !== null) {
                $html .= '<strong>' . esc_html($paragraph['speaker']) . ':</strong> ';
            }
            $html .= esc_html($paragraph['text']);
            $html .= '</p>';
        }

        return $html;
    }

    /**
     * Parse a WebVTT document into cues.
     *
     * @param string $vtt Raw WebVTT document.
     * @return array[] List of arrays with `speaker` (string|null) and `text`
     *                 (string) keys, in document order.
     */
    public static function parse($vtt) {
        // Strip a UTF-8 BOM, if present.
        $vtt = preg_replace('/^\xEF\xBB\xBF/', '', $vtt);
        $lines = preg_split('/\r\n|\r|\n/', $vtt);

        $cues = array();
        // Lines of the cue currently being read, or null when outside a cue.
        // Only a timing line opens a cue, so the WEBVTT header, cue
        // identifiers, and NOTE/STYLE/REGION block payloads are all skipped.
        $current = null;

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '') {
                self::flush_cue($cues, $current);
                $current = null;
            } elseif (strpos($line, '-->') !== false) {
                self::flush_cue($cues, $current);
                $current = array();
            } elseif ($current !== null) {
                $current[] = $line;
            }
        }
        self::flush_cue($cues, $current);

        return $cues;
    }

    /**
     * Convert accumulated cue text lines into a cue and append it.
     *
     * @param array[] $cues Parsed cues, appended to in place.
     * @param string[]|null $lines Text lines of the cue, or null if no cue is open.
     */
    private static function flush_cue(&$cues, $lines) {
        if (empty($lines)) {
            return;
        }

        $text = implode(' ', $lines);

        $speaker = null;
        // A voice tag at the start of the cue names the speaker. Also accept
        // the spec's class syntax, e.g. `<v.loud Speaker>`.
        if (preg_match('/^<v(?:\.[^ \t>]*)?[ \t]([^>]*)>/', $text, $matches)) {
            $speaker = trim(html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $text = substr($text, strlen($matches[0]));
        }

        // Drop any other inline tags (</v>, <b>, <c>, timestamps, ...).
        $text = preg_replace('/<[^>]*>/', '', $text);

        // Cue text is HTML-escaped in the source document; decode so it can
        // be re-escaped exactly once when building HTML.
        $text = trim(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        if ($text === '') {
            return;
        }

        $cues[] = array(
            'speaker' => $speaker === '' ? null : $speaker,
            'text'    => $text,
        );
    }
}
