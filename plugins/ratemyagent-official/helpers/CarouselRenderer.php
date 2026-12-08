<?php

namespace Rma\Helpers;

use Rma\DataAccess\Exceptions\MissingCredentialsException;
use Rma\DataAccess\Exceptions\MissingProfileCodeException;
use Rma\DataAccess\ProfileApi;

/**
 * Shared rendering logic for carousel shortcodes
 *
 * Provides common functionality for ReviewCarousel and ListingCarousel to avoid code duplication.
 * Uses composition pattern instead of inheritance.
 *
 * @package Rma\Helpers
 * @since 1.7.0
 */
class CarouselRenderer
{
    private ProfileApi $profile_api;

    /**
     * Initialize the carousel renderer
     *
     * @param ProfileApi|null $profile_api Optional ProfileApi instance for testing
     * @since 1.7.0
     */
    public function __construct(?ProfileApi $profile_api = null)
    {
        $this->profile_api = $profile_api ?? new ProfileApi();
    }

    /**
     * Fetch profile with error handling
     *
     * @param string $profile_code Profile identifier code
     * @param string $profile_type Profile type ('agent', 'agency', 'mortgage-broker')
     * @param string $context      Context for error logging (e.g., 'review carousel')
     * @return mixed|null Profile data or null on error
     * @since 1.7.0
     */
    public function fetch_profile(string $profile_code, string $profile_type, string $context = 'carousel')
    {
        try {
            return $this->profile_api->get_profile($profile_code, $profile_type);
        } catch (MissingCredentialsException | MissingProfileCodeException $e) {
            RmaLogger::exception($e, "Failed to get profile for {$context}");
            return null;
        }
    }

    /**
     * Render error message for missing profile
     *
     * Shows detailed error to logged-in users, nothing to public.
     *
     * @param string $message Error message to show
     * @return string HTML error message or empty string
     * @since 1.7.0
     */
    public function render_error(string $message): string
    {
        if (is_user_logged_in()) {
            return '<p>' . esc_html($message) . '</p>';
        }
        return '';
    }

    /**
     * Render missing profile error
     *
     * @return string HTML error message or empty string
     * @since 1.7.0
     */
    public function render_missing_profile_error(): string
    {
        if (is_user_logged_in()) {
            return '<p>' . __('There was an error getting you data. This will not been displayed to the public.', 'ratemyagent-official') . '</p>';
        }
        return '';
    }

    /**
     * Get profile URL based on profile type
     *
     * @param mixed $profile   Profile object
     * @param bool  $is_agency Whether profile is an agency
     * @return string Profile URL
     * @throws \InvalidArgumentException If profile is null or missing required properties.
     * @since 1.7.0
     */
    public function get_profile_url($profile, bool $is_agency): string
    {
        // Null safety check
        if ($profile === null) {
            RmaLogger::error('Cannot get profile URL: profile is null');
            return '';
        }

        // Type safety - ensure it's an object
        if (!is_object($profile)) {
            RmaLogger::error('Cannot get profile URL: profile is not an object', [
                'type' => gettype($profile)
            ]);
            return '';
        }

        // Property existence check
        $required_property = $is_agency ? 'RmaAgencyProfileUrl' : 'RmaAgentProfileUrl';

        if (!property_exists($profile, $required_property)) {
            RmaLogger::error("Cannot get profile URL: property {$required_property} does not exist", [
                'is_agency' => $is_agency,
                'available_properties' => array_keys(get_object_vars($profile))
            ]);
            return '';
        }

        $url = $is_agency ? $profile->RmaAgencyProfileUrl : $profile->RmaAgentProfileUrl;

        // Ensure URL is a string
        if (!is_string($url)) {
            RmaLogger::error("Profile URL is not a string", [
                'is_agency' => $is_agency,
                'url_type' => gettype($url)
            ]);
            return '';
        }

        return $url;
    }

    /**
     * Build common carousel data array
     *
     * @param array  $custom_data Custom data specific to carousel type
     * @param string $id_prefix   Prefix for carousel ID (e.g., 'rma-review-')
     * @param array  $attributes  Shortcode attributes
     * @return array Complete data array for template
     * @since 1.7.0
     */
    public function build_carousel_data(array $custom_data, string $id_prefix, array $attributes = []): array
    {
        $base_data = [
            'carousel_id' => TemplateHelpers::generate_id(6, $id_prefix),
            'classname'   => $attributes['classname'] ?? '',
            'rma_url'     => UrlHelpers::get_rma_url(),
        ];

        return array_merge($base_data, $custom_data);
    }

    /**
     * Get partial file path from template type
     *
     * @param string $template_type Template type identifier
     * @param string $partials_dir  Directory containing partial files
     * @param array  $template_map  Map of template_type => partial_name
     * @return string Full path to partial file
     * @since 1.7.0
     */
    public function get_partial_file(string $template_type, string $partials_dir, array $template_map = []): string
    {
        $partial_name = $template_map[$template_type] ?? 'multi-card-template';
        return $partials_dir . '/' . $partial_name . '.partial.php';
    }

    /**
     * Merge attributes with defaults
     *
     * @param array $attributes Provided attributes
     * @param array $defaults   Default values
     * @return array Merged attributes
     * @since 1.7.0
     */
    public function get_attributes(array $attributes, array $defaults): array
    {
        return shortcode_atts($defaults, $attributes);
    }
}
