<?php
/**
 * OAIB_Activator — handles plugin activation, deactivation and default seeding.
 *
 * Lite version: no queue table, no cron jobs, no license check, no migration
 * runner. Logger table only.
 *
 * @package MrNiche_Autoblogger_AI
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class OAIB_Activator {

    public static function activate() {
        OAIB_Logger::create_table();
        self::seed_defaults();
        OAIB_Logger::info( 'MrNiche Autoblogger AI activated — v' . OAIB_VERSION );
    }

    public static function deactivate() {
        // Nothing to clear — no scheduled events.
    }

    public static function seed_defaults() {
        $defaults = [
            'oaib_openai_title_prompt' =>
                "Generate exactly 10 engaging, SEO-optimized article titles for the WordPress category '[CATEGORY]'.\n\nRequirements:\n- Maximum 65 characters per title.\n- Each title must be evergreen and clearly stated.\n- Optimize for search intent; avoid clickbait phrasing.\n- Vary title shapes across the set: at most 3 may contain a colon, at most 2 may start with 'How to', and include at least one question title. Mix short and long titles.\n- Never use: 'Ultimate Guide', 'Comprehensive Guide', 'Complete Guide', 'Everything You Need to Know', 'Top 10', 'Unlock', 'Master', 'Deep Dive'.\n- Write each title on its own numbered line:\n1. Title Here\n2. Title Here",

            'oaib_openai_article_generation_prompt' =>
                "Write an SEO-optimized article about '[TITLE]'.\n\n- Length: 800–1200 words.\n- Use H2 for main sections; use H3 only when sections genuinely have sub-points.\n- Open with a concrete observation, statistic, or question — never with 'In today's world' or similar filler.\n- Do not add headings called 'Introduction' or 'Conclusion' — just write the opening and closing paragraphs without labels.\n- Vary sentence length noticeably: mix short, punchy sentences with longer ones.\n- Never use these words or phrases: delve, leverage, robust, elevate, harness, seamless, cutting-edge, game-changer, navigate the landscape, unlock the potential, embark on, in a world where, transformative journey, ever-changing, fast-paced, tapestry, realm, vibrant, valuable insights, shed light on, stark reminder, myriad of.\n- Avoid the 'X isn't just Y, it's Z' sentence pattern. Use at most 2 em-dashes in the whole article.\n- Do not invent statistics, studies, prices, dates, or personal anecdotes. If you don't have a verified specific, stay general.\n- Output clean HTML only: <h2>, <h3>, <p>, <ul>, <ol>, <strong>, <em>.\n- Do NOT include the title as a heading. No markdown, no code fences.",

            'oaib_openai_image_prompt' =>
                "A professional, high-quality blog header image representing '[TITLE]'. One single scene, clean composition, modern aesthetic, no text overlay.",

            'oaib_openai_system_prompt' =>
                "You are an expert content writer. Write clear, accurate, engaging content that sounds naturally human. Vary sentence length and paragraph length. Use contractions occasionally. Never fabricate facts, statistics, or personal experiences.",

            'oaib_openai_gpt_model'         => 'gpt-5.4-mini',
            'oaib_image_generation_api'     => 'none',
            'oaib_publish_mode'             => 'draft',
            'oaib_openai_selected_author'   => 1,
        ];

        foreach ( $defaults as $key => $value ) {
            if ( get_option( $key ) === false ) {
                update_option( $key, $value, false );
            }
        }
    }
}
