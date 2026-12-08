<?php
/**
 * Option helpers.
 *
 * @package ClientCrafter
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Canonical option names for AIX Agency CRM.
 */
class ClientCrafter_Settings {

    public const SITE_TOKEN             = 'clientcrafter_site_token';
    public const API_BASE_URL           = 'clientcrafter_api_base_url';
    public const FOCUS_MODE             = 'clientcrafter_focus_mode';
    public const MONTHLY_USAGE          = 'clientcrafter_monthly_usage';
    public const NETWORK_INHERIT        = 'clientcrafter_network_inherit';
    public const WHITE_LABEL            = 'clientcrafter_white_label';
    public const WHITE_LABEL_NAME       = 'clientcrafter_white_label_name';
    public const WEEKLY_DIGEST          = 'clientcrafter_weekly_digest';
    public const WEBHOOKS               = 'clientcrafter_webhooks';
    public const DELETE_ON_UNINSTALL    = 'clientcrafter_delete_on_uninstall';
    public const DB_VERSION             = 'clientcrafter_db_version';
    public const WOO_CAPTURE            = 'clientcrafter_woo_capture';
    public const ROLE_CAPS              = 'clientcrafter_role_caps';
    public const SUBMISSION_RETENTION   = 'clientcrafter_submission_retention';
    public const ONBOARDING_DONE        = 'clientcrafter_onboarding_done';
    public const SAMPLE_DATA_MARKER     = 'clientcrafter_sample_data_ids';
    public const PRUNE_SUBMISSIONS_HOOK = 'clientcrafter_prune_form_submissions';

    public const DEFAULT_API_BASE_URL = 'https://api.aixplugins.com';

    /** Allowed retention day values; 0 = forever. */
    public const RETENTION_CHOICES = array( 30, 90, 365, 0 );

    /** Product docs on aixplugins.com. */
    public const DOCS_URL      = 'https://aixplugins.com/clientcrafter/docs';
    public const CHANGELOG_URL = 'https://aixplugins.com/clientcrafter/changelog';
    public const SUPPORT_EMAIL = 'hello@aixplugins.com';
    public const FEEDBACK_EMAIL = 'hello@aixplugins.com';

    /**
     * Option names subsites may inherit from the network (Agency).
     *
     * @var string[]
     */
    private const INHERITABLE = array(
        self::WHITE_LABEL,
        self::WHITE_LABEL_NAME,
        self::WEEKLY_DIGEST,
    );

    /**
     * Site-local option value.
     *
     * @param string $name    Option name.
     * @param mixed  $default Default when missing.
     * @return mixed
     */
    public static function get_local( $name, $default = false ) {
        return get_option( $name, $default );
    }

    /**
     * Effective option value (local wins, else network when Agency inherit is on).
     *
     * @param string $name    Option name.
     * @param mixed  $default Default when missing.
     * @return mixed
     */
    public static function get( $name, $default = false ) {
        $local = get_option( $name, null );
        if ( null !== $local && false !== $local && '' !== $local ) {
            return $local;
        }

        if ( ! self::should_inherit( $name ) ) {
            return ( null === $local ) ? $default : $local;
        }

        $network = get_site_option( $name, $default );
        if ( false !== $network && '' !== $network ) {
            return $network;
        }

        return ( null === $local ) ? $default : $local;
    }

    /**
     * @param mixed $value Stored or submitted value.
     * @return bool
     */
    public static function is_truthy( $value ) {
        return '1' === $value || 1 === $value || true === $value;
    }

    public static function is_enabled( $name, $default = '0' ) {
        return self::is_truthy( self::get( $name, $default ) );
    }

    /**
     * @return string[]
     */
    public static function inheritable_options() {
        return self::INHERITABLE;
    }

    /**
     * Whether network inheritance applies for this option.
     *
     * @param string $name Option name.
     * @return bool
     */
    public static function should_inherit( $name ) {
        if ( ! is_multisite() || ! class_exists( 'ClientCrafter_Features' ) || ! ClientCrafter_Features::multisite_inherit() ) {
            return false;
        }
        if ( ! in_array( $name, self::INHERITABLE, true ) ) {
            return false;
        }

        return self::is_truthy( get_site_option( self::NETWORK_INHERIT, '0' ) );
    }

    /**
     * Hosted API base URL (no trailing slash).
     *
     * @return string
     */
    public static function api_base_url() {
        $url = get_option( self::API_BASE_URL, '' );
        if ( ! is_string( $url ) || '' === trim( $url ) ) {
            $url = self::DEFAULT_API_BASE_URL;
        }

        return rtrim( trim( $url ), '/' );
    }

    /**
     * Form submission log retention in days (0 = forever). Default 90.
     *
     * @return int
     */
    public static function submission_retention_days() {
        $raw = (int) get_option( self::SUBMISSION_RETENTION, 90 );
        if ( ! in_array( $raw, self::RETENTION_CHOICES, true ) ) {
            return 90;
        }
        return $raw;
    }

    /**
     * Sanitize a retention setting value.
     *
     * @param mixed $value Submitted value.
     * @return int
     */
    public static function sanitize_retention_days( $value ) {
        $days = (int) $value;
        if ( ! in_array( $days, self::RETENTION_CHOICES, true ) ) {
            return 90;
        }
        return $days;
    }

    /**
     * Network-level options removed on multisite uninstall.
     *
     * @return string[]
     */
    public static function deletable_network_option_names() {
        return array_merge(
            array( self::NETWORK_INHERIT ),
            self::INHERITABLE
        );
    }

    public static function deletable_option_names() {
        return array(
            self::SITE_TOKEN,
            self::API_BASE_URL,
            self::FOCUS_MODE,
            self::MONTHLY_USAGE,
            self::WHITE_LABEL,
            self::WHITE_LABEL_NAME,
            self::WEEKLY_DIGEST,
            self::WEBHOOKS,
            self::NETWORK_INHERIT,
            self::DELETE_ON_UNINSTALL,
            self::DB_VERSION,
            self::WOO_CAPTURE,
            self::ROLE_CAPS,
            self::SUBMISSION_RETENTION,
            self::ONBOARDING_DONE,
            self::SAMPLE_DATA_MARKER,
            'clientcrafter_connect_seq',
        );
    }

    /**
     * Whether uninstall should drop CRM tables and options.
     *
     * Defaults to true (full cleanup) so uninstall matches the product FAQ.
     * Admins can turn this off in Settings before deleting the plugin.
     *
     * @return bool
     */
    public static function should_delete_on_uninstall() {
        $stored = get_option( self::DELETE_ON_UNINSTALL, '1' );
        return self::is_truthy( $stored );
    }
}
