<?php

namespace Builderius\Bundle\TemplateBundle\Helper;

/**
 * Helper class for handling WordPress shortcode HTML entity unescaping
 */
class ShortcodeUnescapeHelper
{
    /**
     * Unescape HTML entities in WordPress shortcodes before processing with do_shortcode()
     * 
     * This fixes issues where shortcode attributes contain HTML entities like &quot; that prevent
     * proper shortcode processing. Only unescapes actual WordPress shortcodes, avoiding
     * data variables like [[wp.variable]] and [[[wp.variable]]].
     * 
     * @param string $content Content that may contain escaped shortcodes
     * @return string Content with unescaped shortcode attributes
     */
    public static function unescapeShortcodes(string $content): string
    {
        return preg_replace_callback(
            '/(?<!\\[)\\[([a-zA-Z_][a-zA-Z0-9_-]*(?:\\s[^\\[\\]]*?)?)\\](?!\\])/',
            function ($matches) {
                // Unescape HTML entities in the shortcode content
                $unescaped = html_entity_decode($matches[1], ENT_QUOTES);
                return '[' . $unescaped . ']';
            },
            $content
        );
    }
    
    /**
     * Process shortcodes with proper unescaping
     * 
     * Convenience method that unescapes HTML entities and then processes shortcodes
     * 
     * @param string $content Content to process
     * @return string Processed content
     */
    public static function doShortcode(string $content): string
    {
        $unescaped = self::unescapeShortcodes($content);
        return do_shortcode($unescaped);
    }
    
    /**
     * Process shortcodes and blocks with proper unescaping
     * 
     * Convenience method that unescapes HTML entities and then processes both blocks and shortcodes
     * 
     * @param string $content Content to process
     * @return string Processed content
     */
    public static function doBlocksAndShortcode(string $content): string
    {
        $unescaped = self::unescapeShortcodes($content);
        return do_blocks(do_shortcode($unescaped));
    }
}