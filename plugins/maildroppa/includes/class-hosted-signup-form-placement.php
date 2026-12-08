<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

final class Hosted_Signup_Form_Placement
{
    public const BLOCK = 'BLOCK';

    public const SHORTCODE = 'SHORTCODE';

    public const WIDGET = 'WIDGET';

    public const GLOBAL_WEBSITE = 'GLOBAL_WEBSITE';

    public const PUBLISHED_LANDING_PAGE = 'PUBLISHED_LANDING_PAGE';

    /**
     * @return string[]
     */
    public static function for_form(string $formType, ?string $publishedStatus, ?string $publicUrl): array
    {
        return match ($formType) {
            'INLINE' => [self::BLOCK, self::SHORTCODE, self::WIDGET],
            'POPUP', 'SLIDER' => [self::GLOBAL_WEBSITE],
            'PAGE' => self::landing_page_placements($publishedStatus, $publicUrl),
            'DEFAULT' => [],
            default => throw new \UnexpectedValueException('Maildroppa signup form type is unsupported.'),
        };
    }

    public static function ensure_known(string $placement): void
    {
        if (! in_array($placement, [
            self::BLOCK,
            self::SHORTCODE,
            self::WIDGET,
            self::GLOBAL_WEBSITE,
            self::PUBLISHED_LANDING_PAGE,
        ], true)) {
            throw new \UnexpectedValueException('Maildroppa signup form placement is unsupported.');
        }
    }

    /**
     * @param string[] $placements
     */
    public static function includes(array $placements, string $placement): bool
    {
        self::ensure_known($placement);

        return in_array($placement, $placements, true);
    }

    /**
     * @return string[]
     */
    private static function landing_page_placements(?string $publishedStatus, ?string $publicUrl): array
    {
        if (! in_array($publishedStatus, ['DRAFT', 'PUBLISHED', 'UNPUBLISHED'], true)) {
            throw new \UnexpectedValueException('PAGE signup forms require a supported publishedStatus.');
        }

        if ($publishedStatus !== 'PUBLISHED') {
            return [];
        }

        if ($publicUrl === null || trim($publicUrl) === '') {
            return [];
        }

        self::published_landing_page_url($publicUrl);

        return [self::PUBLISHED_LANDING_PAGE];
    }

    public static function published_landing_page_url(?string $publicUrl): string
    {
        if ($publicUrl === null || trim($publicUrl) === '') {
            throw new \UnexpectedValueException('Published PAGE signup forms require publicUrl.');
        }

        $normalizedUrl = esc_url_raw(trim($publicUrl), ['http', 'https']);
        $urlParts = wp_parse_url($normalizedUrl);

        if (
            $normalizedUrl === ''
            || ! is_array($urlParts)
            || ! isset($urlParts['scheme'], $urlParts['host'])
            || ! in_array($urlParts['scheme'], ['http', 'https'], true)
            || $urlParts['host'] === ''
        ) {
            throw new \UnexpectedValueException('Published PAGE signup form publicUrl is invalid.');
        }

        return $normalizedUrl;
    }
}
