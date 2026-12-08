<?php

if ( ! defined( 'ABSPATH' ) ) {

    exit;

}

class EZAU_Date_Time {

    /**
     * Parse an EZ Auditions datetime as a WordPress-site-local datetime.
     *
     * EZ Auditions stores its DATETIME values as site-local wall-clock
     * values. Always provide the WordPress timezone explicitly when parsing
     * those values so display does not depend on PHP's server timezone.
     *
     * @param string $datetime Datetime in EZ Auditions database format.
     *
     * @return DateTimeImmutable|false
     */
    public static function parse( $datetime ) {

        $datetime = trim( (string) $datetime );

        if ( '' === $datetime ) {

            return false;

        }

        $timezone = wp_timezone();

        $formats = array(
            'Y-m-d H:i:s',
            'Y-m-d H:i',
            'Y-m-d\\TH:i:s',
            'Y-m-d\\TH:i',
        );

        foreach ( $formats as $format ) {

            $date = DateTimeImmutable::createFromFormat(
                $format,
                $datetime,
                $timezone
            );

            $errors = DateTimeImmutable::getLastErrors();

            if (
                false !== $date &&
                (
                    false === $errors ||
                    (
                        0 === $errors['warning_count'] &&
                        0 === $errors['error_count']
                    )
                )
            ) {

                return $date;

            }

        }

        return false;

    }

    /**
     * Convert an EZ Auditions datetime to a Unix timestamp using the
     * WordPress site timezone.
     *
     * @param string $datetime Datetime in EZ Auditions database format.
     *
     * @return int|false
     */
    public static function timestamp( $datetime ) {

        $date = self::parse( $datetime );

        if ( false === $date ) {

            return false;

        }

        return $date->getTimestamp();

    }

    /**
     * Format a slot date using the site's WordPress date format.
     *
     * @param string $datetime
     *
     * @return string
     */
    public static function format_slot_date(
        $datetime
    ) {

        $timestamp = self::timestamp( $datetime );

        if ( false === $timestamp ) {

            return '';

        }

        return wp_date(
            'l, ' . get_option( 'date_format' ),
            $timestamp
        );

    }

    /**
     * Format a slot time using the site's WordPress time format.
     *
     * @param string $datetime
     *
     * @return string
     */
    public static function format_slot_time(
        $datetime
    ) {

        $timestamp = self::timestamp( $datetime );

        if ( false === $timestamp ) {

            return '';

        }

        return wp_date(
            get_option( 'time_format' ),
            $timestamp
        );

    }

}
