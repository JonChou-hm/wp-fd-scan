<?php
/**
 * Advanced Schema Generator Class
 *
 * @package RuxoSEO\Generators
 * @since 16.1.0
 */

namespace RuxoSEO\Generators;

use RuxoSEO\API\AI_Factory;
use RuxoSEO\Includes\Logger;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Advanced Schema Generator class
 *
 * Uses AI to generate complex Schema.org properties based on content analysis.
 */
class Schema_Generator
{
    /**
     * AI Factory instance
     *
     * @var AI_Factory
     */
    private $ai;

    /**
     * Logger instance
     *
     * @var Logger
     */
    private $logger;

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->ai = new AI_Factory();
        $this->logger = Logger::instance();
    }

    /**
     * Generate Schema based on type
     *
     * @param int $post_id Post ID
     * @param string $type Schema type (Article, HowTo, FAQ, Review, etc.)
     * @return array|null Generated Schema
     */
    public function generate($post_id, $type = 'Article')
    {
        $post = get_post($post_id);
        if (!$post) {
            return null;
        }

        $content = wp_strip_all_tags($post->post_content);
        // Limit content to first 4000 chars for efficiency
        $content_snippet = substr($content, 0, 4000);

        switch ($type) {
            case 'Article':
                return $this->generate_article_schema($post);
            case 'HowTo':
                return $this->generate_howto_schema($content_snippet);
            case 'FAQ':
                // We have a dedicated FAQ generator, but can fallback here
                return $this->generate_faq_schema($content_snippet);
            case 'Review':
                return $this->generate_review_schema($content_snippet);
            default:
                return null;
        }
    }

    /**
     * Generate Article Schema (Structured Data)
     *
     * @param \WP_Post $post
     * @return array
     */
    private function generate_article_schema($post)
    {
        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => get_the_title($post),
            'image' => get_the_post_thumbnail_url($post, 'full') ?: '',
            'datePublished' => get_the_date('c', $post),
            'dateModified' => get_the_modified_date('c', $post),
            'author' => [
                '@type' => 'Person',
                'name' => get_the_author_meta('display_name', $post->post_author),
                'url' => get_author_posts_url($post->post_author)
            ],
            'publisher' => [
                '@type' => 'Organization',
                'name' => get_bloginfo('name'),
                'logo' => [
                    '@type' => 'ImageObject',
                    'url' => get_site_icon_url(512)
                ]
            ],
            'description' => get_post_meta($post->ID, '_ruxoseo_desc', true) ?: wp_trim_words($post->post_content, 25)
        ];

        return $schema;
    }

    /**
     * Generate HowTo Schema using AI
     *
     * @param string $content
     * @return array|null
     */
    private function generate_howto_schema($content)
    {
        $prompt = "Analyze the following text and extract a valid Schema.org 'HowTo' JSON-LD structure. 
        If the text does not contain instructions, return null.
        
        The JSON should include:
        - name (title of the how-to)
        - step (array of HowToStep)
        - totalTime (ISO 8601 duration, e.g., PT30M, estimate if not present)
        - supply (array of HowToSupply, check context)
        - tool (array of HowToTool, check context)
        
        Return ONLY valid JSON.
        
        Text:
        " . $content;

        try {
            $response = $this->ai->generate_text($prompt); // Assume returns string
            // Clean markdown if present
            $json_str = $this->clean_json($response);
            $data = json_decode($json_str, true);

            if (json_last_error() === JSON_ERROR_NONE && isset($data['@type']) && $data['@type'] === 'HowTo') {
                return $data;
            }
        } catch (\Exception $e) {
            $this->logger->error('Failed to generate HowTo Schema: ' . $e->getMessage());
        }

        return null;
    }

    /**
     * Generate FAQ Schema using AI (Fallback)
     */
    private function generate_faq_schema($content)
    {
        // ... Similar to existing FAQ generator but part of this class
        $prompt = "Extract Frequently Asked Questions from the text below and format as Schema.org FAQPage JSON-LD.
         Return ONLY JSON.
         
         Text: " . $content;

        try {
            $response = $this->ai->generate_text($prompt);
            $json_str = $this->clean_json($response);
            return json_decode($json_str, true);
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Generate Review Schema (for aggregate ratings mentions in text)
     */
    private function generate_review_schema($content)
    {
        $prompt = "Analyze text and extract a 'Review' or 'AggregateRating' Schema.org JSON if specific product reviews are mentioned.
         If no reviews found, return null.
         
         Text: " . $content;

        try {
            $response = $this->ai->generate_text($prompt);
            $json_str = $this->clean_json($response);
            return json_decode($json_str, true);
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Helper to clean JSON string from Markdown code blocks
     */
    private function clean_json($text)
    {
        $text = trim($text);
        if (strpos($text, '```json') !== false) {
            $text = str_replace(['```json', '```'], '', $text);
        }
        return trim($text);
    }
}
