<?php
/**
 * DominoPost SEO Suite - AI suggestions for SEO title, meta description and focus keyword.
 *
 * Uses the AI provider configured under DominoPost → Settings (OpenAI-compatible endpoint).
 * Follows the same convention as the other editor AI tools: available with DominoPost PRO.
 * Use the `dominopost_seo_ai_requires_pro` filter to change that.
 *
 * @package DominoPost
 */

if (!defined('ABSPATH')) {
    exit;
}

class DominoPost_SEO_AI
{
    const RATE_LIMIT_PER_HOUR = 40;

    /**
     * Can this install use AI suggestions right now?
     *
     * @return array { ok: bool, code: string, message: string }
     */
    public static function status()
    {
        $requires_pro = apply_filters('dominopost_seo_ai_requires_pro', true);
        if ($requires_pro && !defined('DOMINOPOST_PRO_VERSION')) {
            return array(
                'ok'      => false,
                'code'    => 'dp_pro_required',
                'message' => __('AI suggestions are part of DominoPost PRO.', 'dominopost-advanced-post-editor'),
            );
        }
        $options = get_option('dominopost_ai_options', array());
        if (empty($options['api_key'])) {
            return array(
                'ok'      => false,
                'code'    => 'dp_no_api_key',
                'message' => __('Add your AI API key under DominoPost → Settings to use AI suggestions.', 'dominopost-advanced-post-editor'),
            );
        }
        return array('ok' => true, 'code' => '', 'message' => '');
    }

    /**
     * Generate suggestions.
     *
     * @param string $task     title | description | keyword
     * @param array  $ctx      { title, content, focus_kw, site }
     * @return array|WP_Error  list of { text, length }
     */
    public static function suggest($task, $ctx)
    {
        $status = self::status();
        if (!$status['ok']) {
            return new WP_Error($status['code'], $status['message'], array('status' => $status['code'] === 'dp_pro_required' ? 403 : 400));
        }
        if (!in_array($task, array('title', 'description', 'keyword'), true)) {
            return new WP_Error('dp_bad_task', __('Unknown task.', 'dominopost-advanced-post-editor'), array('status' => 400));
        }

        $content = DominoPost_SEO::plain_text(isset($ctx['content']) ? $ctx['content'] : '');
        $title   = DominoPost_SEO::clean_line(isset($ctx['title']) ? $ctx['title'] : '');
        if (strlen($content) < 40 && strlen($title) < 5) {
            return new WP_Error('dp_empty', __('Write a title or some content first so the AI has something to work with.', 'dominopost-advanced-post-editor'), array('status' => 400));
        }

        if (!self::within_rate_limit()) {
            return new WP_Error('dp_rate_limited', __('Too many AI requests this hour. Please try again later.', 'dominopost-advanced-post-editor'), array('status' => 429));
        }

        $prompt = self::build_prompt($task, array(
            'title'    => $title,
            'content'  => function_exists('mb_substr') ? mb_substr($content, 0, 3500, 'UTF-8') : substr($content, 0, 3500),
            'focus_kw' => DominoPost_SEO::clean_line(isset($ctx['focus_kw']) ? $ctx['focus_kw'] : ''),
            'site'     => get_bloginfo('name'),
        ));

        $raw = self::call_ai($prompt);
        if (is_wp_error($raw)) {
            return $raw;
        }

        $options = self::parse_options($raw, $task);
        if (!$options) {
            return new WP_Error('dp_ai_parse', __('The AI answered in an unexpected format. Please try again.', 'dominopost-advanced-post-editor'), array('status' => 502));
        }
        return $options;
    }

    /* ------------------------------------------------------------------ */

    private static function build_prompt($task, $c)
    {
        $kw_line = $c['focus_kw'] !== '' ? "Focus keyword: {$c['focus_kw']}\n" : '';
        $head    = "Article title: {$c['title']}\n{$kw_line}Website: {$c['site']}\n\nArticle text (excerpt):\n{$c['content']}\n\n";
        $common  = "IMPORTANT: Write in the SAME LANGUAGE as the article. Do not wrap anything in quotes. Output ONLY a valid JSON array of strings, no commentary.";

        switch ($task) {
            case 'title':
                $kw_rule = $c['focus_kw'] !== '' ? "- Include the focus keyword \"{$c['focus_kw']}\" naturally, as close to the beginning as it reads well.\n" : '';
                return $head
                    . "Task: Write 3 different SEO title tags for this article, each from a different angle (clear/informational, benefit-driven, curiosity or number-led).\n"
                    . "Rules:\n- Maximum 58 characters each (hard limit).\n{$kw_rule}- Do NOT include the website name.\n- No clickbait lies, no ALL CAPS, no emojis.\n"
                    . $common;

            case 'description':
                $kw_rule = $c['focus_kw'] !== '' ? "- Include the focus keyword \"{$c['focus_kw']}\" naturally.\n" : '';
                return $head
                    . "Task: Write 3 different meta descriptions for this article that make a searcher want to click.\n"
                    . "Rules:\n- Between 130 and 155 characters each (hard maximum 158).\n{$kw_rule}- Active voice, concrete benefit, end with a soft call to action.\n- No emojis.\n"
                    . $common;

            case 'keyword':
            default:
                return $head
                    . "Task: Suggest 5 focus keyphrases people would actually type into Google to find this article.\n"
                    . "Rules:\n- 2 to 4 words each, lowercase unless proper nouns.\n- Mix of one main head term and more specific long-tail phrases.\n- Must be clearly supported by the article.\n"
                    . $common;
        }
    }

    private static function call_ai($prompt)
    {
        $options = get_option('dominopost_ai_options', array());
        $api_url = !empty($options['api_url']) ? $options['api_url'] : 'https://api.openai.com/v1/chat/completions';
        $model   = !empty($options['model']) ? $options['model'] : 'gpt-3.5-turbo';

        $headers = array('Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $options['api_key']);
        if (strpos($api_url, 'openrouter.ai') !== false) {
            $headers['HTTP-Referer'] = home_url();
            $headers['X-Title']      = 'DominoPost';
        }

        $response = wp_remote_post($api_url, array(
            'timeout' => 90,
            'headers' => $headers,
            'body'    => wp_json_encode(array(
                'model'       => $model,
                'messages'    => array(
                    array('role' => 'system', 'content' => 'You are an expert SEO copywriter. Return ONLY the requested JSON.'),
                    array('role' => 'user', 'content' => $prompt),
                ),
                'temperature' => 0.7,
            )),
        ));
        if (is_wp_error($response)) {
            return new WP_Error('dp_ai_http', $response->get_error_message(), array('status' => 502));
        }
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (isset($data['error'])) {
            $msg = is_array($data['error']) && isset($data['error']['message']) ? $data['error']['message'] : __('The AI provider returned an error.', 'dominopost-advanced-post-editor');
            return new WP_Error('dp_ai_error', $msg, array('status' => 502));
        }
        if (empty($data['choices'][0]['message']['content'])) {
            return new WP_Error('dp_ai_empty', __('The AI returned an empty answer. Please try again.', 'dominopost-advanced-post-editor'), array('status' => 502));
        }
        return (string) $data['choices'][0]['message']['content'];
    }

    /**
     * Turn the model output into a clean, length-checked list.
     */
    private static function parse_options($raw, $task)
    {
        $raw = trim(preg_replace('/^```(?:json|text)?\s*|\s*```$/i', '', trim($raw)));

        $items = json_decode($raw, true);
        if (!is_array($items)) {
            // Try to find a JSON array inside surrounding prose.
            if (preg_match('/\[(?:[^\[\]]|(?R))*\]/s', $raw, $m)) {
                $items = json_decode($m[0], true);
            }
        }
        if (!is_array($items)) {
            // Last resort: one suggestion per line.
            $items = preg_split('/\r\n|\r|\n/', $raw);
        }

        $max = $task === 'title' ? 60 : ($task === 'description' ? 160 : 60);
        $out = array();
        foreach ($items as $item) {
            if (is_array($item)) {
                $item = isset($item['text']) ? $item['text'] : (reset($item) ?: '');
            }
            $text = DominoPost_SEO::clean_line((string) $item);
            $text = trim(preg_replace('/^(?:[-*•]|\d+[.)])\s*/u', '', $text));
            $text = trim($text, " \t\"'“”‘’");
            if ($text === '' || in_array($text, array('[', ']'), true)) {
                continue;
            }
            $len = function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
            if ($len > $max && $task !== 'keyword') {
                // Cut at a word boundary instead of throwing a good idea away.
                $text = rtrim(DominoPost_SEO::truncate($text, $max - 1), '…');
                $len  = function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
            }
            if (!isset($out[strtolower($text)])) {
                $out[strtolower($text)] = array('text' => $text, 'length' => $len);
            }
        }
        return array_slice(array_values($out), 0, $task === 'keyword' ? 6 : 4);
    }

    private static function within_rate_limit()
    {
        $limit = (int) apply_filters('dominopost_seo_ai_rate_limit', self::RATE_LIMIT_PER_HOUR);
        if ($limit <= 0) {
            return true;
        }
        $key   = 'dp_seo_ai_' . get_current_user_id();
        $count = (int) get_transient($key);
        if ($count >= $limit) {
            return false;
        }
        set_transient($key, $count + 1, HOUR_IN_SECONDS);
        return true;
    }

    /* ------------------------------------------------------------------ */
    /* Phase 3 AI Features: Schema Generation & Content Decay            */
    /* ------------------------------------------------------------------ */

    public static function parse_schema_response($raw_json, $type, $canonical = '')
    {
        $raw  = trim(preg_replace('/^```(?:json|text)?\s*|\s*```$/i', '', trim((string) $raw_json)));
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            if (preg_match('/\{(?:[^{}]|(?R))*\}/s', $raw, $m)) {
                $data = json_decode($m[0], true);
            }
        }
        if (!is_array($data)) {
            return null;
        }

        $canonical = $canonical ? (rtrim($canonical, '/') . '/') : '';

        if ($type === 'faq') {
            $items = isset($data['items']) && is_array($data['items']) ? $data['items'] : (isset($data['questions']) ? $data['questions'] : array());
            if (empty($items)) {
                return null;
            }
            $main_entity = array();
            foreach ($items as $item) {
                $q = trim((string) ($item['q'] ?? ($item['question'] ?? ($item['name'] ?? ''))));
                $a = trim((string) ($item['a'] ?? ($item['answer'] ?? ($item['text'] ?? ''))));
                if ($q !== '' && $a !== '') {
                    $main_entity[] = array(
                        '@type'          => 'Question',
                        'name'           => $q,
                        'acceptedAnswer' => array(
                            '@type' => 'Answer',
                            'text'  => $a,
                        ),
                    );
                }
            }
            if (empty($main_entity)) {
                return null;
            }
            return array(
                '@type'      => 'FAQPage',
                '@id'        => $canonical . '#faq',
                'mainEntity' => $main_entity,
            );
        }

        if ($type === 'howto') {
            $name  = trim((string) ($data['name'] ?? ($data['title'] ?? 'How To Guide')));
            $steps = isset($data['steps']) && is_array($data['steps']) ? $data['steps'] : array();
            if (empty($steps)) {
                return null;
            }
            $step_nodes = array();
            foreach ($steps as $s) {
                $sname = trim((string) ($s['name'] ?? ''));
                $stext = trim((string) ($s['text'] ?? ($s['description'] ?? '')));
                if ($stext !== '') {
                    $step_nodes[] = array(
                        '@type' => 'HowToStep',
                        'name'  => $sname ? $sname : substr($stext, 0, 40),
                        'text'  => $stext,
                    );
                }
            }
            if (empty($step_nodes)) {
                return null;
            }
            return array(
                '@type' => 'HowTo',
                '@id'   => $canonical . '#howto',
                'name'  => $name,
                'step'  => $step_nodes,
            );
        }

        return $data;
    }

    public static function calculate_content_staleness($post)
    {
        $modified_date = is_object($post) ? ($post->post_modified ?? '') : ($post['post_modified'] ?? '');
        $timestamp = !empty($modified_date) ? strtotime($modified_date) : 0;
        if ($timestamp <= 0) {
            $timestamp = time();
        }

        $days_old = max(0, (int) round((time() - $timestamp) / 86400));
        $urgency  = 'low';
        if ($days_old >= 180) {
            $urgency = 'high';
        } elseif ($days_old >= 90) {
            $urgency = 'medium';
        }

        return array(
            'days_old'      => $days_old,
            'urgency'       => $urgency,
            'last_modified' => $modified_date,
        );
    }

    public static function build_schema_prompt($type, $content)
    {
        $clean = DominoPost_SEO::plain_text(substr((string) $content, 0, 4000));
        if ($type === 'faq') {
            return "Article text:\n{$clean}\n\nExtract all Frequently Asked Questions and their exact concise answers from the article. If no explicit FAQ section exists, infer 3-5 high-value questions answered in the text.\nOutput ONLY valid JSON with no markdown:\n{\"items\": [{\"q\": \"...\", \"a\": \"...\"}]}";
        }
        return "Article text:\n{$clean}\n\nExtract the step-by-step tutorial or process explained in the article.\nOutput ONLY valid JSON with no markdown:\n{\"name\": \"Title of process\", \"steps\": [{\"name\": \"Step 1 title\", \"text\": \"Description of step 1\"}]}";
    }

    public static function build_decay_audit_prompt($post_title, $content, $focus_kw, $days_old)
    {
        $clean = DominoPost_SEO::plain_text(substr((string) $content, 0, 4000));
        return "You are an expert SEO Content Strategist. This article was last modified {$days_old} days ago.\nTitle: {$post_title}\nFocus keyword: {$focus_kw}\nArticle content:\n{$clean}\n\nAudit this article for content decay and freshness. Output ONLY valid JSON with keys:\n{\n  \"outdated_elements\": [\"List any old years, statistics, or outdated facts\"],\n  \"suggested_subheadings\": [\"3-4 new semantic H2/H3 subheadings to add\"],\n  \"questions_to_answer\": [\"3 high-intent search questions to include\"],\n  \"quick_fixes\": [\"2-3 quick actionable wins\"]\n}";
    }
}
