<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Services;

use AIST\Core\AdminLanguage;

if (!defined('ABSPATH')) {
    exit;
}

final class SearchConsole
{
    /**
     * @return array<mixed>
     */
    public static function status(): array
    {
        return [
            'enabled' => (int) get_option('aist_gsc_enabled', 0) === 1,
            'property' => (string) get_option('aist_gsc_property', home_url('/')),
            'manual_url' => 'https://search.google.com/search-console',
            'api_ready' => trim((string) get_option('aist_gsc_property', '')) !== '',
            'note' => AdminLanguage::text('google_api_oauth_note'),
        ];
    }
}
