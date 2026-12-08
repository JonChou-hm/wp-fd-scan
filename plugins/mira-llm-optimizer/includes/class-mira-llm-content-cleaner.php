<?php
/**
 * Content Cleaner for Mira LLM Optimizer
 */

if (!defined('ABSPATH')) {
    exit;
}

class Mirallmopt_Content_Cleaner {
    /**
     * List of regex builder/shortcode patterns to clean.
     */
    private $builder_patterns = [
        // Standard layout shortcodes
        '/\[([^\]]*)\](.*?)\[\/\1\]/s',  // Match paired shortcodes
        '/\[[^\]]+\]/',                   // Match any remaining single shortcodes
        '/\[row[^\]]*\].*?\[\/row\]/s',
        '/\[col[^\]]*\].*?\[\/col\]/s',
        '/\[column[s]?[^\]]*\].*?\[\/column[s]?\]/s',
        '/\[section[^\]]*\].*?\[\/section[^\]]*\]/s',
        '/\[container[^\]]*\].*?\[\/container[^\]]*\]/s',

        // Gutenberg Block markup
        '/<!-- wp:.*?\/-->/s',
        '/<!-- wp:.*?-->.*?<!-- \/wp:.*?-->/s',

        // WPBakery
        '/\[vc_[^\]]*\].*?\[\/vc_[^\]]*\]/s',

        // Elementor
        '/<!-- elementor.*?-->/s',
        '/data-elementor-[^\"]*=\"[^\"]*\"/',
        '/class=\"elementor-.*?\"/',

        // Beaver Builder
        '/<!-- wp:fl-builder\/layout.*?-->/s',
        '/class=\"fl-builder-content.*?\"/',

        // Divi
        '/\[et_pb_[^\]]*\].*?\[\/et_pb_[^\]]*\]/s',

        // Oxygen
        '/<!-- wp:oxygen.*?-->/s',
        '/\[oxygen.*?\].*?\[\/oxygen\]/s',

        // Common HTML attribute cleanup
        '/class="[^"]*"/i',
        '/style="[^"]*"/i',
        '/id="[^"]*"/i',
        '/data-[^=]*="[^"]*"/i',

        // Clean redundant divs & spans
        '/\s*<div[^>]*>\s*/',
        '/\s*<\/div>\s*/',
        '/\s*<span[^>]*>\s*/',
        '/\s*<\/span>\s*/'
    ];

    /**
     * Clean the post content.
     *
     * @param string $content Post content.
     * @return string Cleaned text.
     */
    public function clean($content) {
        if (empty($content)) {
            return '';
        }

        $original = $content;

        // Process shortcodes to run their underlying filters/renders
        $content = do_shortcode($content);

        // Remove residual shortcodes
        $content = preg_replace('/\[[^\]]*\]/', '', $content);

        // Decode HTML entities
        $content = html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        
        // Map common HTML entities to equivalents
        $replacements = [
            '&hellip;' => '...',
            '&ndash;'  => '-',
            '&mdash;'  => '-',
            '&nbsp;'   => ' ',
            '…'        => '...',
            '...'      => '...',
            '&quot;'   => '"',
            '&apos;'   => "'",
            '&lt;'     => '<',
            '&gt;'     => '>',
            '&amp;'    => '&'
        ];
        $content = str_replace(array_keys($replacements), array_values($replacements), $content);

        // Remove any other numeric/named entities
        $content = preg_replace('/&[a-z0-9#]+;/i', '', $content);

        // Strip builder patterns
        $content = $this->remove_builder_content($content);

        // Remove Gutenberg comments, script & style blocks
        $content = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $content);
        $content = preg_replace('/<style\b[^>]*>.*?<\/style>/is', '', $content);

        // Strip tags completely but convert paragraphs/breaks into newlines
        $content = wp_strip_all_tags($content, true);

        // Normalize endings, remove double carriage returns
        $content = preg_replace('/\r\n|\r/', "\n", $content);

        // Final trimming, white space consolidation, etc.
        $content = $this->final_tidy($content);

        if (trim($content) === '') {
            return wp_strip_all_tags($original, true);
        }

        return $content;
    }

    private function remove_builder_content($content) {
        // Strip HTML comments
        $content = preg_replace('/<!--[\s\S]*?-->/', '', $content);

        foreach ($this->builder_patterns as $pattern) {
            $content = preg_replace($pattern, '', $content);
        }

        return $content;
    }

    private function final_tidy($content) {
        // Replace multiple spaces with a single space
        $content = preg_replace('/\s+/', ' ', $content);

        // Add space after punctuation if missing
        $content = preg_replace('/([.!?])(?! |\n)/', '$1 ', $content);

        // Remove empty containers
        $content = preg_replace('/\(\s*\)|\[\s*\]/', '', $content);

        // Clean lines of just spaces/punctuation
        $content = preg_replace('/^\s*[\p{P}\s]*\s*$/m', '', $content);

        // Limit maximum successive newlines to 2
        $content = preg_replace('/\n{3,}/', "\n\n", $content);

        // Standardize ellipsis
        $content = str_replace(['...', '. . .', '…'], '...', $content);

        return trim($content);
    }
}
