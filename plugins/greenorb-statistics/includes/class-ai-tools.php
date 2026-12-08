<?php
/**
 * GreenOrbStatistics_AI_Tools
 *
 * Central authority for AI assistant / chatbot identification.
 * Maps referrer host names to canonical tool names and metadata.
 *
 * Used by:
 *   - page-views module (classify_referrer / resolve_referrer) to store tool name
 *   - database class (get_ai_tool_breakdown) for reporting queries
 *   - referrers template for display labels and colours
 *
 * Design notes:
 *   - Exact host matches are tried first (highest precision)
 *   - Substring patterns handle subdomain variants (e.g. chat.openai.com)
 *   - Returns '' when the host is not a recognised AI tool
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class GreenOrbStatistics_AI_Tools {

    /**
     * Exact host → tool name.
     */
    private static array $exact = array(
        // OpenAI / ChatGPT
        'chat.openai.com'         => 'ChatGPT',
        'chatgpt.com'             => 'ChatGPT',
        'openai.com'              => 'ChatGPT',
        'www.chatgpt.com'         => 'ChatGPT',
        // Anthropic / Claude
        'claude.ai'               => 'Claude',
        'www.claude.ai'           => 'Claude',
        'anthropic.com'           => 'Claude',
        // Google Gemini
        'gemini.google.com'       => 'Gemini',
        'bard.google.com'         => 'Gemini',
        'aistudio.google.com'     => 'Gemini',
        // Microsoft Copilot (standalone product only — www.bing.com is NOT listed here
        // because it serves regular Bing search too and can't be reliably distinguished)
        'copilot.microsoft.com'   => 'Copilot',
        // Perplexity
        'perplexity.ai'           => 'Perplexity',
        'www.perplexity.ai'       => 'Perplexity',
        // You.com
        'you.com'                 => 'You.com',
        'www.you.com'             => 'You.com',
        // Phind (developer search)
        'phind.com'               => 'Phind',
        'www.phind.com'           => 'Phind',
        // Character.AI
        'character.ai'            => 'Character.AI',
        'www.character.ai'        => 'Character.AI',
        // Poe (Quora)
        'poe.com'                 => 'Poe',
        'www.poe.com'             => 'Poe',
        // Meta AI
        'meta.ai'                 => 'Meta AI',
        'www.meta.ai'             => 'Meta AI',
        // Mistral / Le Chat
        'chat.mistral.ai'         => 'Mistral',
        'mistral.ai'              => 'Mistral',
        // Grok / xAI
        'grok.com'                => 'Grok',
        'grok.x.ai'               => 'Grok',
        'x.ai'                    => 'Grok',
        // DeepSeek
        'chat.deepseek.com'       => 'DeepSeek',
        'deepseek.com'            => 'DeepSeek',
        // HuggingFace Chat
        'huggingface.co'          => 'HuggingFace',
        // Cohere Coral
        'coral.cohere.com'        => 'Cohere',
        'cohere.com'              => 'Cohere',
        // Inflection / Pi
        'pi.ai'                   => 'Pi',
        'www.pi.ai'               => 'Pi',
        // Consensus (AI research)
        'consensus.app'           => 'Consensus',
        // Elicit (AI research)
        'elicit.com'              => 'Elicit',
        'www.elicit.com'          => 'Elicit',
        // Scite (AI citations)
        'scite.ai'                => 'Scite',
        // Liner (AI highlights)
        'getliner.com'            => 'Liner',
        // Writesonic / Chatsonic
        'writesonic.com'          => 'Writesonic',
        // Jasper AI
        'jasper.ai'               => 'Jasper',
        // Copy.ai
        'copy.ai'                 => 'Copy.ai',
        'www.copy.ai'             => 'Copy.ai',
        // Forefront
        'forefront.ai'            => 'Forefront',
        // Neeva (AI search, now sunset — legacy)
        'neeva.com'               => 'Neeva',
    );

    /**
     * Substring patterns for tool families that appear on multiple subdomains.
     * Checked only if exact-match fails. Order: most specific first.
     *
     * Each entry: [ needle, tool_name ]
     */
    private static array $patterns = array(
        array( 'gemini.google.',  'Gemini' ),
        array( 'perplexity.',     'Perplexity' ),
        array( 'claude.',         'Claude' ),
        array( 'deepseek.',       'DeepSeek' ),
        array( 'mistral.',        'Mistral' ),
        array( 'chatgpt.',        'ChatGPT' ),
        array( 'openai.',         'ChatGPT' ),
        array( 'character.ai',    'Character.AI' ),
    );

    /**
     * Brand colours for charts — keyed by canonical tool name.
     */
    private static array $colors = array(
        'ChatGPT'      => '#10A37F',
        'Claude'       => '#CC785C',
        'Gemini'       => '#4285F4',
        'Copilot'      => '#0078D4',
        'Perplexity'   => '#20808D',
        'You.com'      => '#9333EA',
        'Phind'        => '#6366F1',
        'Character.AI' => '#5865F2',
        'Poe'          => '#8B5CF6',
        'Meta AI'      => '#0082FB',
        'Mistral'      => '#FF7000',
        'Grok'         => '#1A8CD8',
        'DeepSeek'     => '#4D6BFF',
        'HuggingFace'  => '#FF9D00',
        'Cohere'       => '#39594D',
        'Pi'           => '#FF6B6B',
        'Consensus'    => '#2563EB',
        'Elicit'       => '#7C3AED',
        'Scite'        => '#0EA5E9',
        'Liner'        => '#F59E0B',
        'Writesonic'   => '#9333EA',
        'Jasper'       => '#FF5733',
        'Copy.ai'      => '#7C3AED',
        'Forefront'    => '#4F46E5',
        'Neeva'        => '#00C2CB',
    );


    // ── Public API ────────────────────────────────────────────────────────

    /**
     * Return the canonical tool name for a referrer host, or '' if not a
     * recognised AI assistant / chatbot.
     *
     * @param  string $host  Referrer hostname (case-insensitive)
     * @return string        Tool name ('ChatGPT', 'Claude', …) or ''
     */
    public static function get_name( string $host ): string {
        $host = strtolower( trim( $host ) );
        if ( $host === '' ) return '';

        if ( isset( self::$exact[ $host ] ) ) {
            return self::$exact[ $host ];
        }

        // Any subdomain of a listed host is the same tool. Meta AI, for one,
        // sends its outbound links through l.meta.ai.
        foreach ( self::$exact as $domain => $name ) {
            if ( substr( $host, -( strlen( $domain ) + 1 ) ) === '.' . $domain ) {
                return $name;
            }
        }

        foreach ( self::$patterns as [ $needle, $name ] ) {
            if ( strpos( $host, $needle ) !== false ) {
                return $name;
            }
        }

        return '';
    }

    /**
     * Whether a host belongs to any known AI tool.
     */
    public static function is_ai_tool( string $host ): bool {
        return self::get_name( $host ) !== '';
    }

    /**
     * Hex brand colour for a tool name.
     */
    public static function get_color( string $tool_name ): string {
        return self::$colors[ $tool_name ] ?? '#888888';
    }

    /**
     * All tool names that have an assigned brand colour.
     */
    public static function get_known_tool_names(): array {
        return array_keys( self::$colors );
    }
}
