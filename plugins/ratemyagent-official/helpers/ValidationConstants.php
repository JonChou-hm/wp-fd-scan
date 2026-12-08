<?php

namespace Rma\Helpers;

/**
 * Validation constants for the RateMyAgent plugin
 *
 * Centralized constants for validation rules, limits, and defaults.
 *
 * @package Rma\Helpers
 * @since 1.7.0
 */
class ValidationConstants
{
    // Cache durations
    const MIN_CACHE_DURATION = 0;           // No cache (disabled)
    const MAX_CACHE_DURATION = 2592000;     // 30 days in seconds
    const DEFAULT_CACHE_DURATION = 604800;  // 7 days (weekly)

    // Named cache duration presets
    const CACHE_DISABLED = 0;
    const CACHE_HOURLY = 3600;              // 1 hour
    const CACHE_DAILY = 86400;              // 1 day
    const CACHE_WEEKLY = 604800;            // 7 days
    const CACHE_MONTHLY = 2419200;          // 28 days

    // Ratings
    const MIN_STAR_RATING = 1;
    const MAX_STAR_RATING = 5;
    const DEFAULT_RATING_LIMIT = 1;

    // Credentials - minimum length requirements
    const MIN_CLIENT_ID_LENGTH = 10;
    const MIN_CLIENT_SECRET_LENGTH = 10;
    const MIN_PROFILE_CODE_LENGTH = 4;

    // HTTP settings
    const HTTP_TIMEOUT = 30;                // seconds
    const HTTP_SUCCESS_MIN = 200;
    const HTTP_SUCCESS_MAX = 299;
    const HTTP_FORBIDDEN = 403;

    // API pagination
    const DEFAULT_PAGE_SIZE = 9;
    const DEFAULT_PAGE_OFFSET = 0;

    // UI
    const DEFAULT_ID_LENGTH = 6;
    const BLOCK_CATEGORY_POSITION = 3;

    /**
     * Get human-readable label for cache duration
     *
     * @param int $duration Duration in seconds
     * @return string Human-readable label
     * @since 1.7.0
     */
    public static function get_cache_duration_label(int $duration): string
    {
        switch ($duration) {
            case self::CACHE_DISABLED:
                return __('Disabled', 'ratemyagent-official');
            case self::CACHE_HOURLY:
                return __('1 Hour', 'ratemyagent-official');
            case self::CACHE_DAILY:
                return __('1 Day', 'ratemyagent-official');
            case self::CACHE_WEEKLY:
                return __('1 Week', 'ratemyagent-official');
            case self::CACHE_MONTHLY:
                return __('1 Month', 'ratemyagent-official');
            default:
                return sprintf(
                    /* translators: %s: duration in seconds */
                    __('%s seconds', 'ratemyagent-official'),
                    number_format($duration)
                );
        }
    }

    /**
     * Validate cache duration is within acceptable range
     *
     * @param int $duration Duration in seconds
     * @return bool True if valid
     * @since 1.7.0
     */
    public static function is_valid_cache_duration(int $duration): bool
    {
        return $duration >= self::MIN_CACHE_DURATION && $duration <= self::MAX_CACHE_DURATION;
    }

    /**
     * Validate star rating is within acceptable range
     *
     * @param int $rating Star rating (1-5)
     * @return bool True if valid
     * @since 1.7.0
     */
    public static function is_valid_star_rating(int $rating): bool
    {
        return $rating >= self::MIN_STAR_RATING && $rating <= self::MAX_STAR_RATING;
    }
}
