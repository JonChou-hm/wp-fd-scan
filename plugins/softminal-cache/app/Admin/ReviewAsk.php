<?php

namespace SoftminalCache\App\Admin;

use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Core\Compat;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The review card on the plugin's own screen: a polite ask for a wordpress.org review, a week after
 * the plugin was first used. Each admin answers for themselves: "Maybe later" (or closing it) asks
 * again in two weeks, "Write a review" and "I already did" never ask again. Not shown while another
 * cache keeps ours off.
 */
final class ReviewAsk
{
    const META_KEY = 'softminal_cache_review';

    const AFTER_DAYS = 7;

    const LATER_DAYS = 14;

    /** @return array{show: bool} */
    public static function status(int $userId): array
    {
        $state = Config::state();
        if (!isset($state['first_use'])) {
            Config::updateState(['first_use' => time()]);
            $state['first_use'] = time();
        }

        $show = $userId > 0 && self::shouldShow(time(), (int) $state['first_use'], get_user_meta($userId, self::META_KEY, true), Compat::pageCacheBlocker() === null);

        return ['show' => $show];
    }

    /**
     * @param mixed $answer What the user answered before (user meta), if anything.
     */
    public static function shouldShow(int $now, int $firstUse, $answer, bool $cacheWorks): bool
    {
        if (!$cacheWorks || $now - $firstUse < self::AFTER_DAYS * DAY_IN_SECONDS) {
            return false;
        }
        if (!is_array($answer)) {
            return true;
        }
        if (($answer['answer'] ?? '') === 'done') {
            return false;
        }

        return $now >= (int) ($answer['until'] ?? 0);
    }

    /** @param 'later'|'done' $answer */
    public static function answer(int $userId, string $answer): void
    {
        $value = $answer === 'done' ? ['answer' => 'done'] : ['answer' => 'later', 'until' => time() + self::LATER_DAYS * DAY_IN_SECONDS];
        update_user_meta($userId, self::META_KEY, $value);
    }

    /** Uninstall. */
    public static function removeAll(): void
    {
        delete_metadata('user', 0, self::META_KEY, '', true);
    }
}
