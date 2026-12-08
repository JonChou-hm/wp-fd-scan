<?php

namespace Builderius\Bundle\ComponentBundle\Helper;

class ComponentNameHelper
{
    /**
     * Sanitize component name/title for use as post_name
     * Removes % and other problematic characters consistently
     * 
     * @param string $title
     * @return string
     */
    public static function sanitizeComponentName(string $title): string
    {
        // Remove % characters first
        $title = str_replace('%', '', $title);
        
        // Use WordPress sanitize_title to handle other characters
        $sanitized = sanitize_title($title);
        
        // Replace hyphens with underscores (Builderius convention)
        $sanitized = str_replace('-', '_', $sanitized);
        
        return $sanitized;
    }
}