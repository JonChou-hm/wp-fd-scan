<?php
/**
 * Claude API handler class
 */

if (!defined('ABSPATH')) {
    exit;
}

class PowArticle_Claude {
    
    /**
     * Key of the provider selected in the settings (kept for the settings page).
     */
    public static function resolve_api_key() {
        return PowArticle_Providers::resolve_key(PowArticle_Providers::selected());
    }

    /**
     * Key provided by the WordPress connector of the selected provider.
     */
    public static function get_connector_api_key() {
        return PowArticle_Providers::connector_key(PowArticle_Providers::selected());
    }
    
    /**
     * Generate article ideas with context
     */
    public function generate_ideas_with_context($activity, $keywords = '', $website = '', $country = 'France', $language = 'Français') {
        $context = "Business Activity: {$activity}";
        if ($keywords) $context .= "\nTarget Keywords: {$keywords}";
        if ($website) $context .= "\nWebsite: {$website}";
        $context .= "\nTarget Country: {$country}";
        $context .= "\nLanguage: {$language}";
        $context .= "\nCurrent date: " . gmdate('F Y');
        
        $prompt = "Based on the following context, generate 5 article ideas:
                   
                   {$context}
                   
                   Requirements:
                   - Write in {$language}
                   - Focus on the {$activity} industry
                   - Target audience in {$country}
                   - Include relevant keywords naturally
                   - Create SEO-friendly, engaging topics
                   - Each idea should be actionable and valuable for the target audience
                   
                   For each idea provide:
                   - A compelling title that would rank well in search
                   - The main SEO keyword to target (2 to 4 words, lowercase, in {$language})
                   - A brief 1-2 sentence description explaining what the article will cover
                   
                   Return the response as a JSON array with 'title', 'keyword' and 'description' fields.";
        
        $response = $this->call_api($prompt, 4000);
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        $ideas = $this->parse_json_response($response);
        
        if (empty($ideas)) {
            return new WP_Error('unreadable_response', __('The AI answer could not be read. Please try again.', 'powarticle'));
        }
        
        return $ideas;
    }
    
    /**
     * Generate article ideas (backward compatibility)
     */
    public function generate_ideas($keyword) {
        return $this->generate_ideas_with_context($keyword, $keyword);
    }
    
    /**
     * Generate full article
     */
    public function generate_article($keyword, $title, $description, $length = 1500, $tone = 'professional', $links = array()) {
        $today = gmdate('F Y');
        $links_line = $links ? "\n                   Include natural HTML links (<a href=\"...\">) to these internal pages where relevant: " . implode(', ', $links) : '';
        $prompt = "Write a comprehensive, SEO-optimized article with the following specifications:
                   
                   Title: {$title}
                   Description: {$description}
                   Target Keyword: {$keyword}
                   Target Length: {$length} words
                   Tone: {$tone}
                   Current date: {$today}
                   
                   Requirements:
                   1. Use proper HTML formatting with <h2>, <h3>, <p>, <ul>, <li> tags
                   2. Include the keyword naturally throughout the content (1-2% density)
                   3. Create an engaging introduction that hooks the reader
                   4. Use subheadings to break up the content
                   5. Include a compelling conclusion with a call-to-action
                   6. Write in a {$tone} tone that engages the reader
                   7. Ensure the content is informative, valuable, and original
                   8. Format for web readability with short paragraphs{$links_line}
                   
                   Return ONLY the HTML content without any wrapper or explanation.";
        
        // Reasoning models share this budget with the article itself; keep room for long pieces.
        $max_tokens = min(8000, max(4000, intval($length * 4)));
        $response = $this->call_api($prompt, $max_tokens);
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        // Clean and format the content
        $content = $this->clean_html_content($response);
        
        // Extract tags from the content
        $tags = $this->extract_tags($content, $keyword);
        
        return array(
            'title' => $title,
            'content' => $content,
            'tags' => $tags,
            'word_count' => str_word_count(wp_strip_all_tags($content))
        );
    }
    
    /**
     * Send the prompt to the provider selected in the settings.
     */
    private function call_api($prompt, $max_tokens = 2000) {
        return PowArticle_Providers::complete(PowArticle_Providers::selected(), $prompt, $max_tokens);
    }
    
    /**
     * Parse JSON response
     */
    private function parse_json_response($text) {
        // Models often wrap JSON in markdown code fences.
        $text = preg_replace('/```(?:json)?/i', '', (string) $text);
        
        preg_match('/\[[\s\S]*\]/m', $text, $matches);
        
        $json = !empty($matches[0]) ? json_decode($matches[0], true) : null;
        if (!is_array($json)) {
            $json = json_decode(trim($text), true);
        }
        if (!is_array($json)) {
            return null;
        }
        
        $ideas = array();
        foreach ($json as $item) {
            if (is_array($item) && !empty($item['title'])) {
                $ideas[] = array(
                    'title'       => trim((string) $item['title']),
                    'keyword'     => isset($item['keyword']) ? mb_substr(trim((string) $item['keyword']), 0, 80) : '',
                    'description' => isset($item['description']) ? trim((string) $item['description']) : '',
                );
            }
        }
        
        return $ideas ? $ideas : null;
    }
    
    /**
     * Parse text response to ideas format
     */
    private function parse_text_to_ideas($text) {
        $ideas = array();
        
        // Split by numbers or bullet points
        $lines = preg_split('/\n(?=\d\.|\*|-)/m', $text);
        
        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line)) continue;
            
            // Remove numbering or bullets
            $line = preg_replace('/^[\d\.\*\-\s]+/', '', $line);
            
            // Try to split title and description
            if (preg_match('/^([^:\.]+)[:\.]\s*(.+)$/s', $line, $matches)) {
                $ideas[] = array(
                    'title' => trim($matches[1]),
                    'description' => trim($matches[2])
                );
            } else if (strlen($line) > 20) {
                // Use the line as title and generate a description
                $ideas[] = array(
                    'title' => $line,
                    'description' => __('Explore this topic in detail with expert insights and practical tips.', 'powarticle')
                );
            }
            
            // Limit to 5 ideas
            if (count($ideas) >= 5) break;
        }
        
        // If we couldn't parse any ideas, create some defaults
        if (empty($ideas)) {
            $ideas[] = array(
                /* translators: %s: keyword */
                'title' => sprintf(__('Complete Guide to %s', 'powarticle'), ucfirst($keyword)),
                'description' => __('Everything you need to know about this topic in one comprehensive guide.', 'powarticle')
            );
        }
        
        return $ideas;
    }
    
    /**
     * Clean HTML content
     */
    private function clean_html_content($content) {
        // Remove any markdown formatting
        $content = preg_replace('/```html?\s*/', '', $content);
        $content = preg_replace('/```\s*$/', '', $content);
        
        // Ensure proper HTML structure
        if (strpos($content, '<h') === false && strpos($content, '<p>') === false) {
            // Content is plain text, convert to HTML
            $paragraphs = explode("\n\n", $content);
            $html = '';
            
            foreach ($paragraphs as $i => $paragraph) {
                $paragraph = trim($paragraph);
                if (empty($paragraph)) continue;
                
                // First paragraph might be a heading
                if ($i === 0 && strlen($paragraph) < 100 && !preg_match('/[.!?]$/', $paragraph)) {
                    $html .= '<h2>' . esc_html($paragraph) . '</h2>' . "\n";
                } else if (preg_match('/^#+\s+(.+)/', $paragraph, $matches)) {
                    // Markdown heading
                    $level = min(strlen($matches[0]) - strlen($matches[1]), 6);
                    $html .= '<h' . $level . '>' . esc_html($matches[1]) . '</h' . $level . '>' . "\n";
                } else {
                    $html .= '<p>' . esc_html($paragraph) . '</p>' . "\n";
                }
            }
            
            $content = $html;
        }
        
        // Allow only safe HTML tags
        $allowed_tags = array(
            'h1' => array(),
            'h2' => array(),
            'h3' => array(),
            'h4' => array(),
            'h5' => array(),
            'h6' => array(),
            'p' => array(),
            'br' => array(),
            'strong' => array(),
            'b' => array(),
            'em' => array(),
            'i' => array(),
            'u' => array(),
            'ul' => array(),
            'ol' => array(),
            'li' => array(),
            'blockquote' => array(),
            'a' => array('href' => array(), 'title' => array(), 'target' => array()),
            'img' => array('src' => array(), 'alt' => array(), 'width' => array(), 'height' => array()),
            'table' => array(),
            'tr' => array(),
            'td' => array(),
            'th' => array(),
            'thead' => array(),
            'tbody' => array(),
            'span' => array('style' => array()),
            'div' => array('style' => array())
        );
        
        return wp_kses($content, $allowed_tags);
    }
    
    /**
     * Extract tags from content
     */
    private function extract_tags($content, $keyword) {
        $tags = array();
        
        // Add the main keyword as a tag
        $tags[] = $keyword;
        
        // Extract important words from headings
        preg_match_all('/<h[23][^>]*>(.*?)<\/h[23]>/i', $content, $headings);
        
        foreach ($headings[1] as $heading) {
            $heading = wp_strip_all_tags($heading);
            $words = preg_split('/\s+/', $heading);
            
            foreach ($words as $word) {
                $word = strtolower(trim($word, '.,!?;:'));
                
                // Add significant words as tags (4+ characters, not common words)
                if (strlen($word) >= 4 && !in_array($word, $this->get_stop_words())) {
                    $tags[] = $word;
                }
            }
        }
        
        // Remove duplicates and limit to 10 tags
        $tags = array_unique($tags);
        $tags = array_slice($tags, 0, 10);
        
        return $tags;
    }
    
    /**
     * Get stop words
     */
    private function get_stop_words() {
        return array(
            'about', 'after', 'before', 'being', 'between', 'both', 'could',
            'each', 'from', 'have', 'here', 'into', 'just', 'like', 'make',
            'many', 'most', 'other', 'over', 'same', 'should', 'some', 'such',
            'than', 'that', 'their', 'then', 'there', 'these', 'they', 'this',
            'those', 'through', 'under', 'very', 'well', 'what', 'when', 'where',
            'which', 'while', 'with', 'would', 'your', 'guide', 'complete', 'best'
        );
    }
    
    /**
     * Test API connection
     */
    public function test_connection() {
        $response = $this->call_api('Hello, please respond with "API connection successful"', 50);
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        return true;
    }
}