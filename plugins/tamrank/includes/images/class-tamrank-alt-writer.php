<?php
/**
 * TamRank alt writer: the one write path for a single image description.
 *
 * Used by the Content tab (source content_tab) and, from PRO 1.0, by Describe
 * (describe_vision, describe_basic); later by MCP (mcp). The upload templates
 * and the bulk filler keep their own route and markers, and only fill an empty
 * field. This helper overwrites what is there: the caller acts on behalf of a
 * user who typed or accepted the text.
 *
 * Contract: docs/content-analyse-v8-contract.md section 5.
 *
 * @package TamRank
 * @since 1.3.12
 */

if (!defined('ABSPATH')) {
    exit;
}

class TamRank_Alt_Writer
{
    /** Attachment meta that records who wrote the alt and when. */
    const SOURCE_META = '_tamrank_alt_source';

    /** Longest description accepted, in characters. */
    const MAX_LENGTH = 125;

    /** Sources a caller may pass. */
    const SOURCES = array('content_tab', 'describe_vision', 'describe_basic', 'mcp');

    /**
     * Write the alt text of one attachment.
     *
     * Checks no capability: the caller checks edit_post on the post and on the
     * attachment, plus its nonce.
     *
     * @param int    $attachment_id Attachment post ID.
     * @param string $alt           The description, plain text.
     * @param string $source        One of self::SOURCES.
     * @return true|WP_Error
     */
    public static function write($attachment_id, $alt, $source)
    {
        $attachment_id = (int) $attachment_id;
        if ($attachment_id <= 0 || 'attachment' !== get_post_type($attachment_id) || !wp_attachment_is_image($attachment_id)) {
            return new WP_Error('tamrank_alt_no_image', tamrank__('ct8_alt_err_image', 'This image is not in your media library.'));
        }
        if (!in_array($source, self::SOURCES, true)) {
            return new WP_Error('tamrank_alt_source', 'Unknown alt source.');
        }

        $alt = self::clean($alt);
        if ('' === $alt) {
            return new WP_Error('tamrank_alt_empty', tamrank__('ct8_alt_err_empty', 'Type a description first.'));
        }

        update_post_meta($attachment_id, '_wp_attachment_image_alt', $alt);
        update_post_meta($attachment_id, self::SOURCE_META, array(
            'source' => $source,
            'time'   => time(),
        ));

        return true;
    }

    /**
     * Plain text, trimmed, at most MAX_LENGTH characters.
     *
     * @param string $alt Raw input.
     * @return string
     */
    public static function clean($alt)
    {
        $alt = trim(sanitize_text_field((string) $alt));
        if (function_exists('mb_substr')) {
            return trim(mb_substr($alt, 0, self::MAX_LENGTH));
        }
        return trim(substr($alt, 0, self::MAX_LENGTH));
    }
}
