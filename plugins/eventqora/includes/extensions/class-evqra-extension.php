<?php
/**
 * Minimal public contract for EventQora Core extensions.
 */
if (!defined('ABSPATH')) {
    exit;
}

abstract class EVQRA_Extension {
    /**
     * Return the immutable machine-readable extension ID.
     *
     * @return string
     */
    abstract public function get_id();

    /**
     * Return the human-readable extension name.
     *
     * @return string
     */
    abstract public function get_name();

    /**
     * Return the extension version.
     *
     * @return string
     */
    abstract public function get_version();

    /**
     * Return a short extension description for admin discovery.
     *
     * @return string
     */
    public function get_description() {
        return '';
    }

    /**
     * Return extension category, for example events, commerce, integrations.
     *
     * @return string
     */
    public function get_category() {
        return 'other';
    }

    /**
     * Return distribution type: free or pro.
     *
     * @return string
     */
    public function get_type() {
        return 'free';
    }

    /**
     * Return an optional settings URL/slug for the extension.
     *
     * @return string
     */
    public function get_settings_url() {
        return '';
    }

    /**
     * Return compatibility requirements.
     * Supported keys: eventqora, php, wp.
     *
     * @return array
     */
    public function get_requirements() {
        return [];
    }

    /**
     * Return optional extension dependencies as ID => version constraint.
     *
     * @return array
     */
    public function get_dependencies() {
        return [];
    }

    /**
     * Bootstrap the extension after validation and dependency checks succeed.
     *
     * @return void
     */
    abstract public function boot();
}
