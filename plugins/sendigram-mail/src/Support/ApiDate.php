<?php
/**
 * @package SendigramMail
 */

declare(strict_types=1);

namespace SendigramMail\Support;

/**
 * Renders a WordPress GMT datetime as the date format the Sendigram API accepts.
 *
 * Sendigram has no datetime attribute type: both the system `date_of_birth`
 * column and every custom DATE field are validated with `date_format:Y-m-d`, so
 * a MySQL datetime such as `2026-06-24 10:23:45` is rejected with HTTP 422.
 * Anything sourced from a WP datetime column must therefore be reduced to a
 * bare date before it travels to the import endpoint.
 */
class ApiDate
{
    /**
     * Converts a GMT datetime (as stored in columns like `user_registered`) into
     * a `Y-m-d` date in the site timezone — the same day wp-admin displays.
     *
     * Returns an empty string when there is no usable date, which both the
     * top-level and the custom-field paths of the import endpoint accept as
     * "no value" (their rules are `nullable`, and the endpoint normalizes an
     * empty string to null). That matters for the MySQL zero date WordPress
     * writes when a registration time was never recorded: parsing it yields
     * year -0001, which the API would reject just as hard as the datetime did.
     */
    public static function fromGmt(string $gmtDatetime): string
    {
        $gmtDatetime = trim($gmtDatetime);
        if ($gmtDatetime === '') {
            return '';
        }

        // Guards the zero date and any other unparseable value. The ' UTC'
        // suffix is what makes strtotime() read the string as GMT rather than
        // as server-local time; an empty string is already handled above, so it
        // cannot degrade into "now" here.
        $timestamp = strtotime($gmtDatetime . ' UTC');
        if ($timestamp === false || $timestamp <= 0) {
            return '';
        }

        return get_date_from_gmt($gmtDatetime, 'Y-m-d');
    }
}
