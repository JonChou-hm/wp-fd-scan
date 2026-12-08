<?php

namespace Rma\Helpers;

/**
 * Profile type definitions and helpers
 *
 * Provides available profile types based on regional availability.
 *
 * @package Rma\Helpers
 * @since 1.0.0
 */
class ProfileTypes
{
    /**
     * Get available profile types for a region
     *
     * Returns agent and agency for all regions. Includes mortgage broker only for Australia.
     *
     * @param string|null $region Regional code ('AU', 'NZ', 'US'). Default null.
     * @return array Array of profile type options with 'label' and 'value' keys
     * @since 1.0.0
     */
    public static function get_profile_types($region = null): array
    {
        $types = [
            ['label' => __('Agent', 'ratemyagent-official'), 'value' => 'agent'],
            ['label' =>  __('Agency', 'ratemyagent-official'), 'value' =>  'agency'],
        ];

        if ($region === 'AU') {
            $types[] = ['label' => __('Mortgage Broker', 'ratemyagent-official'), 'value' => 'mortgage-broker'];
        }

        return $types;
    }
}
