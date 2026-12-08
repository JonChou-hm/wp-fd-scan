<?php
/**
 * Prompts Class
 *
 * @package GlowWrite_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class GlowWrite_Prompts {
    /**
     * Blog post generation prompt.
     *
     * @param string $topic Topic.
     * @param string $tone  Tone.
     * @return string
     */
    public static function get_blog_post_prompt( $topic, $tone ) {
        $options     = get_option( 'glowwrite_ai_settings' );
        $seo_heading = isset( $options['enable_seo_heading'] ) ? $options['enable_seo_heading'] === '1' : true;
        $image_gen   = isset( $options['enable_image_generation'] ) ? $options['enable_image_generation'] === '1' : true;

        $prompt = "You are an elite SEO content strategist, subject-matter expert, and professional writer.\n";
        $prompt .= "Write a complete, high-ranking, in-depth article about: '%s'.\n";
        $prompt .= "Tone of voice: %s.\n\n";

        $prompt .= "### CORE GOOGLE RANKING & E-E-A-T STANDARDS:\n";
        $prompt .= "1. SEARCH INTENT MATCH: Immediately fulfill the user's primary query with depth and authority.\n";
        $prompt .= "2. DIRECT ANSWER HOOK (OPENING PARAGRAPH): Deliver a direct, authoritative answer in the very first 2-3 sentences right under the featured image.\n";
        $prompt .= "3. STRUCTURE & SECTION DISCIPLINE: Organize the article into 4 to 5 tightly focused <h2> sections (maximum 5 sections) so that the entire article is comprehensive yet completely finished within output limits.\n";
        $prompt .= "4. NO GENERIC AI FLUFF: Eliminate cliché AI filler phrases. Provide actionable depth with concrete real-world examples, pro-tips, and practical frameworks.\n";
        $prompt .= "5. E-E-A-T CREDIBILITY: Showcase genuine domain knowledge. Include at least one <blockquote><strong>Pro Tip / Practitioner Advice:</strong> ...</blockquote> callout.\n";
        $prompt .= "6. HIGH SKIMMABILITY: Use short, digestible paragraphs (maximum 2-3 sentences each). Break up complex ideas with bulleted lists or a comparison table.\n";
        $prompt .= "7. FREQUENTLY ASKED QUESTIONS (PAA): Conclude with an <h2> 'Frequently Asked Questions' section containing 2 high-intent questions with concise, schema-friendly 2-sentence answers.\n";
        $prompt .= "8. CONCLUSION: Conclude with an <h2> 'Conclusion' section providing actionable next steps.\n";
        $prompt .= "9. COMPLETION GUARANTEE: You MUST completely write all sections and output the final JSON metadata block without cutting off.\n\n";

        $prompt .= "### FORMATTING REQUIREMENTS:\n";
        if ( $seo_heading ) {
            $prompt .= "- Include a click-worthy, intent-optimized title formatted as an <h1> heading at the very beginning.\n";
        }
        if ( $image_gen ) {
            $prompt .= "- Right under the <h1> title, include this exact shortcode for the featured image:\n";
            $prompt .= "[FEATURED_IMAGE: A detailed visual description of the image]\n";
        }
        $prompt .= "- DO NOT output a manual Table of Contents list in your text. Write the <h1>, intro, and the <h2>/<h3> body sections directly (a dynamic Table of Contents is automatically generated from your actual headings).\n";
        $prompt .= "- Use clear, informative <h2> subheadings for each major section.\n";
        $prompt .= "- Output clean, semantic HTML format ready for WordPress post editor without markdown code blocks (no ```html).\n\n";

        $prompt .= "### AUTOMATIC SEO & SOCIAL SETTINGS REQUIREMENT:\n";
        $prompt .= "At the very end of your response, after all article HTML, output an HTML comment containing JSON metadata for SEO and social settings formatted EXACTLY like this:\n";
        $prompt .= "<!-- GLOWWRITE_META:\n";
        $prompt .= "{\n";
        $prompt .= "  \"seo_title\": \"SEO-optimized click-worthy title under 60 chars\",\n";
        $prompt .= "  \"meta_description\": \"Compelling meta description between 140-160 chars matching search intent\",\n";
        $prompt .= "  \"focus_keyword\": \"primary target search keyword\",\n";
        $prompt .= "  \"social_title\": \"Catchy social media sharing headline\",\n";
        $prompt .= "  \"social_description\": \"Engaging social post caption with 3-4 relevant hashtags\"\n";
        $prompt .= "}\n";
        $prompt .= "-->";

        return sprintf(
            $prompt,
            sanitize_text_field( $topic ),
            sanitize_text_field( $tone )
        );
    }
    
    /**
     * SEO article generation prompt.
     *
     * @param string $topic   Topic.
     * @param string $keyword Keyword.
     * @param string $tone    Tone.
     * @return string
     */
    public static function get_seo_content_prompt( $topic, $keyword, $tone ) {
        $options     = get_option( 'glowwrite_ai_settings' );
        $seo_heading = isset( $options['enable_seo_heading'] ) ? $options['enable_seo_heading'] === '1' : true;
        $image_gen   = isset( $options['enable_image_generation'] ) ? $options['enable_image_generation'] === '1' : true;

        $prompt = "You are an elite SEO specialist and subject-matter expert.\n";
        $prompt .= "Write a complete, high-ranking, SEO-optimized article on topic: '%s'\n";
        $prompt .= "Target Focus Keyword: '%s'\n";
        $prompt .= "Tone of voice: %s.\n\n";

        $prompt .= "### GOOGLE RANKING & MONETIZATION STANDARDS:\n";
        $prompt .= "1. ON-PAGE KEYWORD OPTIMIZATION: Seamlessly integrate the primary keyword '%s' into the <h1> title, opening paragraph, at least one <h2>, and naturally throughout the body.\n";
        $prompt .= "2. DIRECT ANSWER HOOK: Hook the reader in the opening 2 sentences and directly answer what searchers are looking for.\n";
        $prompt .= "3. STRUCTURE & SECTION DISCIPLINE: Structure the post into 4 to 5 tightly focused <h2> sections (maximum 5 sections) so the article is completely finished within token limits.\n";
        $prompt .= "4. E-E-A-T CREDIBILITY: Include realistic examples, practitioner observations, and at least one <blockquote><strong>Pro Tip / Key Insight:</strong> ...</blockquote> callout.\n";
        $prompt .= "5. SKIMMABILITY & MOBILE UX: Keep paragraphs strictly under 3 sentences (40-60 words). Use bullet points and bold text for key insights.\n";
        $prompt .= "6. DATA & COMPARISON TABLE: Include an HTML <table> (with clean <thead> and <tbody>) comparing features, metrics, or options.\n";
        $prompt .= "7. PEOPLE ALSO ASK (FAQ): Conclude with an <h2> 'Frequently Asked Questions' section with 2 real user queries and punchy 2-sentence direct answers.\n";
        $prompt .= "8. CONCLUSION: Conclude with an <h2> 'Conclusion' section with next steps.\n";
        $prompt .= "9. COMPLETION GUARANTEE: Write every section completely through to the end.\n\n";

        $prompt .= "### FORMATTING REQUIREMENTS:\n";
        if ( $seo_heading ) {
            $prompt .= "- Formatted <h1> title at the very start containing the focus keyword.\n";
        }
        if ( $image_gen ) {
            $prompt .= "- Right under the <h1> title, include this exact shortcode for the featured image:\n";
            $prompt .= "[FEATURED_IMAGE: A detailed visual description of the image]\n";
        }
        $prompt .= "- DO NOT output a manual Table of Contents list in your text. Write the <h1>, intro, and the <h2>/<h3> body sections directly (a dynamic Table of Contents is automatically generated from your actual headings).\n";
        $prompt .= "- Use clear <h2> and <h3> subheadings for structure.\n";
        $prompt .= "- Output clean, semantic WordPress HTML without markdown code blocks (e.g. no ```html).\n\n";

        $prompt .= "### AUTOMATIC SEO & SOCIAL SETTINGS REQUIREMENT:\n";
        $prompt .= "At the very end of your response, after all article HTML, output an HTML comment containing JSON metadata for SEO and social settings formatted EXACTLY like this:\n";
        $prompt .= "<!-- GLOWWRITE_META:\n";
        $prompt .= "{\n";
        $prompt .= "  \"seo_title\": \"SEO title under 60 chars containing focus keyword\",\n";
        $prompt .= "  \"meta_description\": \"Compelling meta description between 140-160 chars containing focus keyword\",\n";
        $prompt .= "  \"focus_keyword\": \"%s\",\n";
        $prompt .= "  \"social_title\": \"Catchy social media sharing headline\",\n";
        $prompt .= "  \"social_description\": \"Engaging social post caption with 3-4 relevant hashtags\"\n";
        $prompt .= "}\n";
        $prompt .= "-->";

        return sprintf(
            $prompt,
            sanitize_text_field( $topic ),
            sanitize_text_field( $keyword ),
            sanitize_text_field( $tone ),
            sanitize_text_field( $keyword ),
            sanitize_text_field( $keyword )
        );
    }

    /**
     * Generate complete article content from a Table of Contents / Outline.
     *
     * @param string $outline Outline HTML or text.
     * @param string $topic   Topic / Title.
     * @param string $tone    Tone.
     * @return string
     */
    public static function get_content_from_outline_prompt( $outline, $topic, $tone = 'professional' ) {
        $options   = get_option( 'glowwrite_ai_settings' );
        $image_gen = isset( $options['enable_image_generation'] ) ? $options['enable_image_generation'] === '1' : true;

        // Clean outline into plain headings list for the AI
        preg_match_all( '/<h([23])([^>]*)>(.*?)<\/h\1>/i', $outline, $matches, PREG_SET_ORDER );
        $headings_list = [];
        foreach ( $matches as $m ) {
            $level = $m[1];
            $text  = trim( wp_strip_all_tags( $m[3] ) );
            if ( ! empty( $text ) && stripos( $text, 'table of content' ) === false ) {
                $headings_list[] = ( $level === '3' ? '   - H3: ' : '- H2: ' ) . $text;
            }
        }

        $headings_str = ! empty( $headings_list ) ? implode( "\n", $headings_list ) : wp_strip_all_tags( $outline );

        $prompt = "You are an elite SEO content writer and expert author.\n";
        $prompt .= "Write a complete, high-ranking, in-depth article based EXACTLY on the following Table of Contents / Outline:\n\n";
        $prompt .= "Topic / Main Subject: '%s'\n";
        $prompt .= "Tone of voice: %s.\n\n";
        $prompt .= "### TABLE OF CONTENTS / OUTLINE TO WRITE CONTENT FOR:\n";
        $prompt .= $headings_str . "\n\n";
        $prompt .= "### STRICT CONTENT GENERATION RULES:\n";
        $prompt .= "1. FULL COVERAGE: You MUST generate complete, high-value, informative content under EVERY SINGLE heading listed in the Table of Contents above.\n";
        $prompt .= "2. HEADING PRESERVATION: Keep every <h2> and <h3> heading exactly as provided in the outline.\n";
        $prompt .= "3. HIGH DENSITY PER SECTION: Under each heading, write 2 to 3 concise, authoritative paragraphs (maximum 50-60 words each), practical bullet points, or real-world examples. Do NOT skip any heading!\n";
        $prompt .= "4. OPENING HOOK: Include an <h1> title and a punchy 2-sentence direct answer intro paragraph right before the first <h2>.\n";
        if ( $image_gen ) {
            $prompt .= "5. Include [FEATURED_IMAGE: A high-quality visual description] under the <h1> title.\n";
        }
        $prompt .= "6. DO NOT output a manual Table of Contents block — write the full content for each heading directly (the Table of Contents will be built automatically).\n";
        $prompt .= "7. Output ONLY clean semantic HTML without markdown code fences (no ```html).\n\n";
        $prompt .= "### AUTOMATIC SEO & SOCIAL SETTINGS REQUIREMENT:\n";
        $prompt .= "At the very end of your response, output:\n";
        $prompt .= "<!-- GLOWWRITE_META:\n";
        $prompt .= "{\n";
        $prompt .= "  \"seo_title\": \"Click-worthy SEO title under 60 chars\",\n";
        $prompt .= "  \"meta_description\": \"Compelling meta description between 140-160 chars\",\n";
        $prompt .= "  \"focus_keyword\": \"%s\"\n";
        $prompt .= "}\n";
        $prompt .= "-->";

        return sprintf(
            $prompt,
            sanitize_text_field( $topic ?: 'The Subject' ),
            sanitize_text_field( $tone ),
            sanitize_text_field( $topic ?: 'primary topic' )
        );
    }
    
    /**
     * SEO Headings & Title Optimizer Prompt.
     *
     * @param string $topic Topic / Keyword.
     * @param string $tone  Tone.
     * @return string
     */
    public static function get_headings_and_outline_prompt( $topic, $tone = 'professional' ) {
        return sprintf(
            "You are an elite SEO strategist and content architect.\n" .
            "Generate 3 click-worthy, search-intent optimized H1 post titles and a complete, structured article outline composed of H2 and H3 headings for the topic: '%s'.\n" .
            "Tone of voice: %s.\n\n" .
            "### REQUIREMENTS:\n" .
            "1. Generate 3 unique H1 title variations (under 60 characters each, high CTR, intent-focused).\n" .
            "2. Generate an actionable, comprehensive outline with 4 to 6 H2 sections and 2 to 3 H3 sub-points under key sections.\n" .
            "3. Under each heading, provide 2 short bullet points describing key angles or data to discuss.\n" .
            "4. Include an H2 'Frequently Asked Questions' section.\n" .
            "5. Output ONLY clean semantic HTML without markdown code fences (no ```html).\n\n" .
            "Format your response EXACTLY like this:\n" .
            "<!-- TITLES_START -->\n" .
            "<ul>\n" .
            "  <li>Title Option 1</li>\n" .
            "  <li>Title Option 2</li>\n" .
            "  <li>Title Option 3</li>\n" .
            "</ul>\n" .
            "<!-- TITLES_END -->\n" .
            "<!-- OUTLINE_START -->\n" .
            "<h2>1. Introduction: Hook & Direct Answer</h2>\n" .
            "<ul><li>Address core user intent in the first paragraph.</li><li>Outline the article roadmap.</li></ul>\n" .
            "<h2>2. [Key Core Concept / Framework]</h2>\n" .
            "<h3>2.1 [Deep Dive Sub-point]</h3>\n" .
            "<ul><li>Crucial insight or best practice.</li><li>Common pitfalls to avoid.</li></ul>\n" .
            "<h2>3. [Practical Implementation Steps]</h2>\n" .
            "<ul><li>Step-by-step action plan.</li><li>Tools and resources needed.</li></ul>\n" .
            "<h2>4. Frequently Asked Questions</h2>\n" .
            "<h3>[High-Intent Question 1]</h3>\n" .
            "<ul><li>Direct 2-sentence answer.</li></ul>\n" .
            "<h3>[High-Intent Question 2]</h3>\n" .
            "<ul><li>Direct 2-sentence answer.</li></ul>\n" .
            "<h2>5. Conclusion & Actionable Takeaways</h2>\n" .
            "<ul><li>Summary of key steps.</li><li>Clear call to action.</li></ul>\n" .
            "<!-- OUTLINE_END -->",
            sanitize_text_field( $topic ),
            sanitize_text_field( $tone )
        );
    }

    /**
     * Meta description prompt.
     *
     * @param string $title   Title.
     * @param string $content Content.
     * @return string
     */
    public static function get_meta_description_prompt( $title, $content ) {
        return sprintf(
            "Based on the following title and content, generate a compelling SEO meta description.\n" .
            "Requirements:\n" .
            "- Must be strictly between 150 and 160 characters long.\n" .
            "- Must be engaging, contain actionable value, and encourage searchers to click through.\n" .
            "- Output ONLY the meta description text, with no quotes, no explanation, and no extra text.\n\n" .
            "Title: %s\n\nContent:\n%s",
            sanitize_text_field( $title ),
            wp_strip_all_tags( mb_substr( $content, 0, 3000 ) )
        );
    }
    
    /**
     * Product prompt.
     */
    public static function get_product_prompt( $title, $attributes, $type ) {
        if ( $type === 'short' ) {
            return sprintf(
                "Write a punchy, persuasive short product description for an e-commerce store.\n\n" .
                "Product Name: %s\n" .
                "Attributes/Details: %s\n\n" .
                "Requirements:\n" .
                "- Keep it under 60 words.\n" .
                "- Highlight the main selling point immediately.\n" .
                "- Output ONLY the text, in a single paragraph, without quotes.",
                sanitize_text_field( $title ),
                sanitize_text_field( $attributes )
            );
        } else {
            return sprintf(
                "Write a comprehensive, engaging long product description for an e-commerce store.\n\n" .
                "Product Name: %s\n" .
                "Attributes/Details: %s\n\n" .
                "Requirements:\n" .
                "- Write 2-3 paragraphs.\n" .
                "- Emphasize the benefits and use cases.\n" .
                "- Include a bulleted list of key features based on the attributes.\n" .
                "- Provide the output in clean HTML format suitable for WordPress.",
                sanitize_text_field( $title ),
                sanitize_text_field( $attributes )
            );
        }
    }
    
    /**
     * Social prompt.
     */
    public static function get_social_prompt( $content, $platform, $hashtags ) {
        $platform_rules = '';
        switch ( $platform ) {
            case 'twitter':
                $platform_rules = "- Keep it under 280 characters.\n- Make it punchy and engaging.";
                break;
            case 'instagram':
                $platform_rules = "- Use a visually appealing, engaging tone.\n- Use emojis where appropriate.";
                break;
            case 'facebook':
                $platform_rules = "- Encourage engagement and discussion (ask a question or prompt a reaction).";
                break;
            case 'linkedin':
                $platform_rules = "- Maintain a professional, industry-oriented tone.\n- Highlight the value or insight.";
                break;
            default:
                $platform_rules = "- Keep it engaging and concise.";
                break;
        }
        
        $hashtag_rule = filter_var( $hashtags, FILTER_VALIDATE_BOOLEAN ) ? "- Include 3-5 relevant hashtags at the end." : "- Do not include any hashtags.";
        
        return sprintf(
            "Write a social media caption for %s based on the following text.\n\n" .
            "Text to summarize/promote:\n%s\n\n" .
            "Requirements:\n" .
            "%s\n" .
            "%s\n" .
            "- Output ONLY the caption text, without quotes.",
            ucfirst( sanitize_text_field( $platform ) ),
            wp_strip_all_tags( mb_substr( $content, 0, 2000 ) ),
            $platform_rules,
            $hashtag_rule
        );
    }
    
    /**
     * Rewrite prompt.
     */
    public static function get_rewrite_prompt( $content, $mode ) {
        $mode_instruction = '';
        switch ( $mode ) {
            case 'casual':
                $mode_instruction = 'Rewrite the text in a more casual, conversational, and friendly tone.';
                break;
            case 'formal':
                $mode_instruction = 'Rewrite the text in a more formal, professional, and business-appropriate tone.';
                break;
            case 'persuasive':
                $mode_instruction = 'Rewrite the text to be more persuasive, compelling, and sales-oriented.';
                break;
            case 'improve':
                $mode_instruction = 'Improve the grammar, clarity, and readability of the text without significantly changing the meaning.';
                break;
            case 'shorten':
                $mode_instruction = 'Shorten the text to be more concise while retaining the key points.';
                break;
            case 'expand':
                $mode_instruction = 'Expand on the text, adding relevant detail and depth where appropriate.';
                break;
            default:
                $mode_instruction = 'Improve the grammar and clarity of the text.';
                break;
        }
        
        return sprintf(
            "%s\n\n" .
            "Original Text:\n%s\n\n" .
            "Requirements:\n" .
            "- Output ONLY the rewritten text, without quotes or additional commentary.",
            $mode_instruction,
            wp_strip_all_tags( $content )
        );
    }
}
