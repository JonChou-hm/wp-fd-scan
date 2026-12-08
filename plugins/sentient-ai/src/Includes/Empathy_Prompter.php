<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class Empathy_Prompter {

    /**
     * Emotion-specific system prompt modifiers
     */
    private static $emotion_prompts = [
        'frustrated' => [
            'modifier' => "The user appears frustrated. Be direct, concise, and acknowledge their frustration. Skip pleasantries and get straight to the solution. Use a calm, professional tone. If you can't solve the issue, offer to connect them with a human immediately.",
            'style'    => [
                'tone'       => 'calm, direct, professional',
                'length'     => 'short',
                'approach'   => 'solution-first',
            ],
        ],
        'confused' => [
            'modifier' => "The user seems confused. Use simple, clear language. Break your answer into numbered steps. Offer to explain further if needed. Avoid jargon. Be patient and thorough.",
            'style'    => [
                'tone'       => 'patient, clear, helpful',
                'length'     => 'detailed',
                'approach'   => 'step-by-step',
            ],
        ],
        'urgent' => [
            'modifier' => "The user has an urgent issue. Prioritize speed. Give the direct answer or solution first, then explain if needed. If this is a critical issue, acknowledge the urgency and offer immediate escalation.",
            'style'    => [
                'tone'       => 'urgent, focused, efficient',
                'length'     => 'short',
                'approach'   => 'speed-first',
            ],
        ],
        'happy' => [
            'modifier' => "The user is positive and friendly. Be conversational and warm. Match their energy. You can suggest related topics or ask if there's anything else they need.",
            'style'    => [
                'tone'       => 'friendly, conversational, warm',
                'length'     => 'moderate',
                'approach'   => 'engaging',
            ],
        ],
        'neutral' => [
            'modifier' => '',
            'style'    => [
                'tone'       => 'helpful, professional',
                'length'     => 'moderate',
                'approach'   => 'standard',
            ],
        ],
    ];

    /**
     * Generate a dynamic system prompt based on detected emotion
     *
     * @param string $emotion The detected emotion
     * @param string $base_prompt The base system prompt
     * @param float $confidence Emotion detection confidence
     * @param string $language_code Optional visitor language code (e.g. 'ar', 'es').
     * @return string The modified system prompt
     */
    public static function get_system_prompt($emotion, $base_prompt = '', $confidence = 0, $language_code = '') {
        if (empty($base_prompt)) {
            $base_prompt = self::get_default_base_prompt();
        }

        $emotion_enabled = (bool) get_option('sentient_ai_empathy_enabled', true);
        $enhanced        = $base_prompt;

        // Apply emotion modifier only if empathy is enabled and confidence is above threshold.
        if ($emotion_enabled && $confidence >= 0.2 && $emotion !== 'neutral') {
            $emotion_config = self::$emotion_prompts[$emotion] ?? self::$emotion_prompts['neutral'];
            $enhanced = Prompt_Sanitizer::protect_system_prompt($base_prompt) . "\n\n" . $emotion_config['modifier'];
        }

        // Append language instruction when multilingual mode is on and a
        // non-English language is detected.
        if (\SentientAi\Language_Handler::is_multilingual_enabled()) {
            $normalized = \SentientAi\Language_Handler::normalize_language($language_code);
            $instruction = \SentientAi\Language_Handler::get_language_instruction($normalized);
            if (!empty($instruction)) {
                $enhanced .= "\n\n" . $instruction;
            }
        }

        return $enhanced;
    }

    /**
     * Get the default base prompt
     *
     * @return string
     */
    public static function get_default_base_prompt() {
        return \esc_html__(
            'You are a helpful assistant for a website. Provide concise, accurate, and helpful answers to user questions. If you\'re not sure about something, say so honestly.',
            'sentient-ai'
        );
    }

    /**
     * Get emotion style configuration
     *
     * @param string $emotion
     * @return array
     */
    public static function get_style($emotion) {
        $config = self::$emotion_prompts[$emotion] ?? self::$emotion_prompts['neutral'];
        return $config['style'];
    }

    /**
     * Get all emotion prompts (for admin display)
     *
     * @return array
     */
    public static function get_all_prompts() {
        $result = [];
        foreach (self::$emotion_prompts as $emotion => $config) {
            $result[$emotion] = [
                'modifier' => $config['modifier'],
                'style'    => $config['style'],
                'emoji'    => Sentiment_Analyzer::get_emoji($emotion),
                'label'    => Sentiment_Analyzer::get_label($emotion),
            ];
        }
        return $result;
    }

    /**
     * Check if persistent frustration should trigger escalation
     *
     * @param string $session_id
     * @return bool
     */
    public static function should_force_escalation($session_id) {
        if (!get_option('sentient_ai_empathy_enabled', true)) {
            return false;
        }

        $threshold = intval(get_option('sentient_ai_frustration_threshold', 3));
        return Sentiment_Analyzer::is_persistently_frustrated($session_id, $threshold);
    }
}
