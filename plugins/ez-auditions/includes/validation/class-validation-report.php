<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Validation report.
 *
 * Collects validation results from validators
 * throughout EZ Auditions.
 */
class EZAU_Validation_Report {

    /**
     * Validation passed.
     */
    const PASS = 'pass';

    /**
     * Informational message.
     */
    const INFO = 'info';

    /**
     * Validation warning.
     */
    const WARNING = 'warning';

    /**
     * Validation error.
     */
    const ERROR = 'error';

    /**
     * Validation checks.
     *
     * @var array
     */
    protected $checks = array();

    /**
     * Generated timestamp.
     *
     * @var int
     */
    protected $generated_at;

    /**
     * Constructor.
     */
    public function __construct() {

        $this->generated_at = time();

    }

    /**
     * Add a validation check.
     *
     * @param string $id
     * @param string $severity
     * @param string $message
     * @param string $recommendation
     */
    public function add(
        $id,
        $severity,
        $message,
        $recommendation = ''
    ) {

        $this->checks[] = array(

            'id' => $id,

            'severity' => $severity,

            'message' => $message,

            'recommendation' => $recommendation,

        );

    }

    /**
     * Add a passing check.
     *
     * @param string $id
     * @param string $message
     */
    public function pass(
        $id,
        $message
    ) {

        $this->add(
            $id,
            self::PASS,
            $message
        );

    }

    /**
     * Add an informational check.
     *
     * @param string $id
     * @param string $message
     * @param string $recommendation
     */
    public function info(
        $id,
        $message,
        $recommendation = ''
    ) {

        $this->add(
            $id,
            self::INFO,
            $message,
            $recommendation
        );

    }

    /**
     * Add a warning.
     *
     * @param string $id
     * @param string $message
     * @param string $recommendation
     */
    public function warning(
        $id,
        $message,
        $recommendation = ''
    ) {

        $this->add(
            $id,
            self::WARNING,
            $message,
            $recommendation
        );

    }

    /**
     * Add an error.
     *
     * @param string $id
     * @param string $message
     * @param string $recommendation
     */
    public function error(
        $id,
        $message,
        $recommendation = ''
    ) {

        $this->add(
            $id,
            self::ERROR,
            $message,
            $recommendation
        );

    }

    /**
     * Get all validation checks.
     *
     * @return array
     */
    public function checks() {

        return $this->checks;

    }

    /**
     * Get a validation check by ID.
     *
     * @param string $id
     * @return array|null
     */
    public function get_check(
        $id
    ) {

        foreach ( $this->checks as $check ) {

            if ( $check['id'] === $id ) {

                return $check;

            }

        }

        return null;

    }

    /**
     * Determine whether a check exists.
     *
     * @param string $id
     * @return bool
     */
    public function has_check(
        $id
    ) {

        return null !== $this->get_check(
            $id
        );

    }

    /**
     * Determine whether a check passed.
     *
     * @param string $id
     * @return bool
     */
    public function passed(
        $id
    ) {

        $check = $this->get_check(
            $id
        );

        return (
            $check &&
            self::PASS ===
                $check['severity']
        );

    }

    /**
     * Determine whether a check failed.
     *
     * @param string $id
     * @return bool
     */
    public function failed(
        $id
    ) {

        $check = $this->get_check(
            $id
        );

        return (
            $check &&
            in_array(
                $check['severity'],
                array(
                    self::WARNING,
                    self::ERROR,
                ),
                true
            )
        );

    }

    /**
     * Determine whether any errors exist.
     *
     * @return bool
     */
    public function has_errors() {

        foreach ( $this->checks as $check ) {

            if (
                self::ERROR ===
                $check['severity']
            ) {

                return true;

            }

        }

        return false;

    }

    /**
     * Determine whether any warnings exist.
     *
     * @return bool
     */
    public function has_warnings() {

        foreach ( $this->checks as $check ) {

            if (
                self::WARNING ===
                $check['severity']
            ) {

                return true;

            }

        }

        return false;

    }

    /**
     * Determine whether the report is healthy.
     *
     * @return bool
     */
    public function is_healthy() {

        return ! $this->has_errors();

    }

    /**
     * Get the overall status.
     *
     * @return string
     */
    public function overall_status() {

        if ( $this->has_errors() ) {

            return self::ERROR;

        }

        if ( $this->has_warnings() ) {

            return self::WARNING;

        }

        return self::PASS;

    }

    /**
     * Get the overall title.
     *
     * @return string
     */
    public function overall_title() {

        switch ( $this->overall_status() ) {

            case self::ERROR:

                return 'Configuration Problems';

            case self::WARNING:

                return 'Needs Attention';

            default:

                return 'Healthy';

        }

    }

    /**
     * Get the overall description.
     *
     * @return string
     */
    public function overall_description() {

        switch ( $this->overall_status() ) {

            case self::ERROR:

                return 'One or more problems may prevent auditioners from reserving audition times.';

            case self::WARNING:

                return 'One or more items should be reviewed before opening reservations.';

            default:

                return 'Everything required for auditioners to reserve audition times is correctly configured.';

        }

    }

    /**
     * Get the number of errors.
     *
     * @return int
     */
    public function error_count() {

        $count = 0;

        foreach ( $this->checks as $check ) {

            if (
                self::ERROR ===
                $check['severity']
            ) {

                $count++;

            }

        }

        return $count;

    }

    /**
     * Get the number of warnings.
     *
     * @return int
     */
    public function warning_count() {

        $count = 0;

        foreach ( $this->checks as $check ) {

            if (
                self::WARNING ===
                $check['severity']
            ) {

                $count++;

            }

        }

        return $count;

    }

    /**
     * Get the generated timestamp.
     *
     * @return int
     */
    public function generated_at() {

        return $this->generated_at;

    }
    
    /**
     * Get the first warning or error.
     *
     * @return array|null
     */
    public function first_issue() {

        foreach ( $this->checks as $check ) {

            if (
                self::ERROR ===
                $check['severity']
            ) {

                return $check;

            }

        }

        foreach ( $this->checks as $check ) {

            if (
                self::WARNING ===
                $check['severity']
            ) {

                return $check;

            }

        }

        return null;

    }

}