<?php
/**
 * Plugin Name: Sentient AI
 * Description: AI-powered SEO plugin for WordPress with GEO, AEO, schema markup, semantic search, and chatbot.
 * Version: 2.50.1
 * Author: Maidul
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: sentient-ai
 * Domain Path: /languages
 */

defined('ABSPATH') || exit;

// Define constants
define('SENTIENTAI_ASSISTANT_VERSION', '2.50.1');
define('SENTIENTAI_ASSISTANT_DIR', plugin_dir_path(__FILE__));
define('SENTIENTAI_ASSISTANT_URL', plugin_dir_url(__FILE__));
define('SENTIENTAI_ASSISTANT_BASENAME', plugin_basename(__FILE__));

// Composer autoload
if (file_exists(SENTIENTAI_ASSISTANT_DIR . 'vendor/autoload.php')) {
    require_once SENTIENTAI_ASSISTANT_DIR . 'vendor/autoload.php';
}

// Activation & Deactivation Hooks
register_activation_hook(__FILE__, 'sentient_ai_assistant_activate');
register_deactivation_hook(__FILE__, 'sentient_ai_assistant_deactivate');

function sentient_ai_assistant_activate() {
    flush_rewrite_rules(); // for CPT
    if (class_exists('\SentientAi\Logger')) {
        \SentientAi\Logger::create_log_table();
    }
    if (class_exists('\SentientAi\Conversation_Handler')) {
        \SentientAi\Conversation_Handler::create_table();
    }
    if (class_exists('\SentientAi\Memory_Handler')) {
        \SentientAi\Memory_Handler::create_tables();
    }
    if (class_exists('\SentientAi\Autopilot_Agent')) {
        \SentientAi\Autopilot_Agent::ensure_log_table();
    }

    // First activation: send the owner to the key-free setup screen once.
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- core bulk-activate flag, read only.
    if (!isset($_GET['activate-multi'])) {
        set_transient('sentient_ai_do_welcome', 1, 60);
    }

    // Migration: fix deprecated Gemini model names
    $deprecated_models = ['gemini-pro', 'gemini-pro-vision'];
    $current_model = get_option('sentient_ai_gemini_model', '');
    if (in_array($current_model, $deprecated_models, true)) {
        update_option('sentient_ai_gemini_model', 'gemini-2.0-flash');
    }
}

function sentient_ai_assistant_deactivate() {
    flush_rewrite_rules();
}

// Text domain is automatically loaded by WordPress for plugins hosted on WordPress.org
// No need to call load_plugin_textdomain() since WordPress 4.6+

// Initialize plugin
add_action('plugins_loaded', 'sentient_ai_assistant_init');

function sentient_ai_assistant_init() {
    // Manual class loading since we don't have composer autoloader in production
    // Core files — always loaded
    require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/Logger.php';
    require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/Options_Cache.php';
    require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/Conversation_Handler.php';
    require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/API_Handler.php';
    require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/Shortcodes.php';
    require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/Chatbot_Loader.php';
    require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/Confidence_Scorer.php';
    require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/Sentiment_Analyzer.php';
    require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/Empathy_Prompter.php';
    require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/Prompt_Sanitizer.php';
    require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/Memory_Handler.php';
    require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/Topic_Clusterer.php';
    require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/Source_Tracker.php';
    require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/Site_Brain.php';
    // The MCP routes must exist on REST requests, not only in the admin.
    require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/MCP_Server.php';

    // AI provider clients — always loaded (needed by API_Handler)
    require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/Claude_Client.php';
    require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/Gemini_Client.php';
    require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/HuggingFace_Client.php';
    require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/OpenAI_Client.php';
    require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/OpenRouter_Client.php';

    // Files needed on both frontend and admin
    require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/WooCommerce_Integration.php';
    require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/Vector_DB.php';
    require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/Commerce_Engine.php';
    require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/Contact_Manager.php';
    require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/Schema_Generator.php';
    require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/Failover_Handler.php';
    require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/Log_Cleanup.php';
    require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/KB_Handler.php';
    require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/Language_Handler.php';

    // Frontend-only files
    if (!is_admin()) {
        // No additional frontend-only files needed here
    }

    // Admin-only files
    if (is_admin()) {
        require_once SENTIENTAI_ASSISTANT_DIR . 'src/Admin/Admin_UI.php';
        require_once SENTIENTAI_ASSISTANT_DIR . 'src/Admin/Admin_Train.php';
        require_once SENTIENTAI_ASSISTANT_DIR . 'src/Admin/Admin_Import.php';
        require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/File_Parser.php';
        require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/Web_Scraper.php';
        require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/FAQ_Manager.php';
        require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/WP_Actions.php';
        require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/Site_Health_Checker.php';
        require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/Sentient_Insights.php';
        require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/Usage_Stats.php';
        require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/Setup_Wizard.php';
        require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/GEO_Scanner.php';
        require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/Auto_FAQ.php';
        require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/Autopilot_Agent.php';
        require_once SENTIENTAI_ASSISTANT_DIR . 'src/Includes/System_Info.php';
    }

    // Initialize components
    \SentientAi\Logger::init();
    \SentientAi\API_Handler::init();
    \SentientAi\Shortcodes::init();
    \SentientAi\Chatbot_Loader::init();
    \SentientAi\Conversation_Handler::init();
    \SentientAi\Memory_Handler::init();
    if (class_exists('\SentientAi\Language_Handler')) {
        \SentientAi\Language_Handler::init();
    }
    if (class_exists('\SentientAi\KB_Handler')) {
        \SentientAi\KB_Handler::init();
    }

    // One-time migration: fix deprecated Gemini model names saved in DB
    $migration_key = 'sentientai_model_migration_v3';
    if (!get_transient($migration_key)) {
        $deprecated_models = ['gemini-pro', 'gemini-pro-vision', 'gemini-2.0-flash', 'gemini-2.0-flash-lite', 'gemini-1.5-flash', 'gemini-1.5-pro', 'gemini-2.5-flash', 'gemini-2.5-pro'];
        $current_model = get_option('sentient_ai_gemini_model', '');
        if (in_array($current_model, $deprecated_models, true)) {
            update_option('sentient_ai_gemini_model', 'gemini-2.0-flash');
        }
        set_transient($migration_key, true, YEAR_IN_SECONDS);
    }

    // Initialize components that work on both frontend and admin
    if (class_exists('\SentientAi\WooCommerce_Integration')) {
        \SentientAi\WooCommerce_Integration::init();
    }
    if (class_exists('\SentientAi\Vector_DB')) {
        \SentientAi\Vector_DB::init();
    }
    if (class_exists('\SentientAi\Commerce_Engine')) {
        \SentientAi\Commerce_Engine::init();
    }
    if (class_exists('\SentientAi\Contact_Manager')) {
        \SentientAi\Contact_Manager::init();
    }
    if (class_exists('\SentientAi\Schema_Generator')) {
        \SentientAi\Schema_Generator::init();
    }
    if (class_exists('\SentientAi\Log_Cleanup')) {
        \SentientAi\Log_Cleanup::init();
    }

    if (class_exists('\SentientAi\MCP_Server')) {
        \SentientAi\MCP_Server::init();
    }

    // Frontend-only initializations
    if (!is_admin()) {
        // Frontend-only init handled above
    }

    // Admin-only initializations
    if (is_admin()) {
        if (class_exists('\SentientAi\Admin_UI')) {
            \SentientAi\Admin_UI::init();
        }
        if (class_exists('\SentientAi\Admin_Train')) {
            \SentientAi\Admin_Train::init();
        }
        if (class_exists('\SentientAi\Admin_Import')) {
            \SentientAi\Admin_Import::init();
        }
        if (class_exists('\SentientAi\FAQ_Manager')) {
            \SentientAi\FAQ_Manager::init();
        }
        \SentientAi\Usage_Stats::init();
        if (class_exists('\SentientAi\Setup_Wizard')) {
            \SentientAi\Setup_Wizard::init();
        }
        if (class_exists('\SentientAi\GEO_Scanner')) {
            \SentientAi\GEO_Scanner::init();
        }
        if (class_exists('\SentientAi\System_Info')) {
            \SentientAi\System_Info::init();
        }
    }
}
