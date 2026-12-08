<?php

declare(strict_types=1);

namespace Pagemachine\WordPress\MatomoTracking\Tracking;

use function apply_filters;

final class AiBotDetector
{
    /**
     * User-Agent substrings confirmed by Matomo's AI chatbot tracking documentation.
     *
     * @var string[]
     */
    private const BOT_SUBSTRINGS = [
        'ChatGPT-User',
        'Claude-User',
        'Perplexity-User',
        'MistralAI-User',
        'Gemini-Deep-Research',
        'GoogleAgent',
        'NovaAct',
    ];

    public function isAiBot(string $userAgent): bool
    {
        if ($userAgent === '') {
            return false;
        }

        /** @var string[] $substrings */
        $substrings = apply_filters('pm_matomo_tracking_ai_bot_user_agents', self::BOT_SUBSTRINGS);

        foreach ($substrings as $substring) {
            if (str_contains($userAgent, $substring)) {
                return true;
            }
        }

        return false;
    }
}
