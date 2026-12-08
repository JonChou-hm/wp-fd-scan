<?php
declare(strict_types=1);

namespace SlopeWidgets\Settings;

use SlopeWidgets\Enums\CardLayout;
use SlopeWidgets\Enums\FontWeight;
use SlopeWidgets\Enums\TextAlignment;

/**
 * Provides settings for the promotions section of the widget. It returns default settings when there is no user-defined
 * setting.
 */
final class PromotionsSettingsProvider
{
    const DEFAULT_CARD_BACKGROUND_COLOR = '#F0F3FF';
    const DEFAULT_CARD_BORDER_RADIUS = 8;

    const DEFAULT_TITLE_COLOR = '#1D4A90';
    const DEFAULT_TITLE_SIZE = 24;
    const DEFAULT_TITLE_WEIGHT = FontWeight::SEMIBOLD;
    const DEFAULT_TITLE_ALIGN = TextAlignment::LEFT;

    const DEFAULT_TEXT_COLOR = '#111111';
    const DEFAULT_DESCRIPTION_SIZE = 14;
    const DEFAULT_DESCRIPTION_WEIGHT = FontWeight::LIGHT;
    const DEFAULT_DESCRIPTION_ALIGN = TextAlignment::LEFT;


    const DEFAULT_BUTTON_BACKGROUND_COLOR = '#1D4A90';
    const DEFAULT_BUTTON_TEXT_COLOR = '#FFFFFF';
    const DEFAULT_BUTTON_TEXT_WEIGHT = FontWeight::SEMIBOLD;

    const DEFAULT_CARD_LAYOUT_OPTION = CardLayout::VERTICAL_ALIGN;
    const DEFAULT_PROMOTIONS_PER_ROW = 2;
    const DEFAULT_DESCRIPTION_MAX_ROWS = 5;

    private static $cache = null;

    public static function getButtonBackgroundColor(): string
    {
        return self::get('button_background_color', self::DEFAULT_BUTTON_BACKGROUND_COLOR);
    }

    public static function getButtonTextColor(): string
    {
        return self::get('button_text_color', self::DEFAULT_BUTTON_TEXT_COLOR);
    }

    public static function getButtonFontWeight(): string
    {
        return self::get('button_font_weight', self::DEFAULT_BUTTON_TEXT_WEIGHT);
    }

    public static function getCardBackgroundColor(): string
    {
        return self::get('container_background_color', self::DEFAULT_CARD_BACKGROUND_COLOR);
    }

    public static function getCardBorderRadius(): int
    {
        return (int) self::get('container_border_radius', self::DEFAULT_CARD_BORDER_RADIUS);
    }

    public static function getCardLayoutAlignment(): string
    {
        return self::get('card_layout_alignment', self::DEFAULT_CARD_LAYOUT_OPTION);
    }

    public static function getTextColor(): string
    {
        return self::get('text_color', self::DEFAULT_TEXT_COLOR);
    }

    public static function getTitleAlignment(): string
    {
        return self::get('title_alignment', self::DEFAULT_TITLE_ALIGN);
    }

    public static function getDescriptionTextAlignment(): string
    {
        return self::get('description_text_alignment', self::DEFAULT_DESCRIPTION_ALIGN);
    }

    public static function getTitleColor(): string
    {
        return self::get('title_color', self::DEFAULT_TITLE_COLOR);
    }

    public static function getTitleSize(): int
    {
        return (int) self::get('title_size', self::DEFAULT_TITLE_SIZE);
    }

    public static function getDescriptionFontSize(): int
    {
        return (int) self::get('description_font_size', self::DEFAULT_DESCRIPTION_SIZE);
    }

    public static function getTitleWeight(): string
    {
        return self::get('title_weight', self::DEFAULT_TITLE_WEIGHT);
    }

    public static function getDescriptionFontWeight(): string
    {
        return self::get('description_font_weight', self::DEFAULT_DESCRIPTION_WEIGHT);
    }

    public static function getNumberOfPromotionsPerRow(): int
    {
        return (int) self::get('number_of_promotions_per_row', self::DEFAULT_PROMOTIONS_PER_ROW);
    }

    public static function getDescriptionMaxRows(): int
    {
        return (int) self::get('description_max_rows', self::DEFAULT_DESCRIPTION_MAX_ROWS);
    }

    public static function isDescriptionHidden(): bool
    {
        return self::get('hide_description', false);
    }

    private static function get($key, $defaultValue = null)
    {
        if (self::$cache == null) {
            self::$cache = get_option('slope_promo');
        }

        $options = self::$cache;

        return (isset($options[$key]) && $options[$key] != '') ? $options[$key] : $defaultValue;
    }
}
