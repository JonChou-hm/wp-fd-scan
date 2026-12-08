<?php
/**
 * The calculator functionality of the plugin.
 *
 * @since      1.0.0
 * @package    TripPlan
 */

class TripPlan_Calculator {

    /**
     * The types of calculators available.
     *
     * @since    1.0.0
     * @access   private
     * @var      array    $calculator_types    The types of calculators.
     */
    private $calculator_types;

    /**
     * Initialize the class and set its properties.
     *
     * @since    1.0.0
     */
    public function __construct() {
        $this->init_calculator_types();
    }

    /**
     * Initialize the calculator types.
     *
     * @since    1.0.0
     * @access   private
     */
    private function init_calculator_types() {
        $this->calculator_types = array(
            array(
                'value' => '',
                'slug' => 'calculators',
                'title' => 'Choose a Calculator',
                'label' => 'Select a Calculator',
                'icon' => 'dashicons-calculator',
                'readMore' => 'Get a <a href="https://tripplan.com" title="Trip Plan" target="_blank">Trip Plan</a> for your next trip.'
            ),
            array(
                'value' => 'flyingTime',
                'slug' => 'flying-time',
                'title' => 'Flying time calculator',
                'label' => 'Flying Time',
                'labelA' => 'Departure',
                'labelB' => 'Destination',
                'fieldAType' => 'airport',
                'fieldBType' => 'airport',
                'icon' => 'dashicons-airplane',
                'readMore' => 'How our <a href="https://tripplan.com/flying-time" title="Flying Time Calculator" target="_blank">Flying Time Calculator</a> works'
            ),
            array(
                'value' => 'nearestAirport',
                'slug' => 'nearest-airport',
                'title' => 'Nearest Airport Finder',
                'label' => 'Nearest Airport',
                'labelA' => 'Location',
                'fieldAType' => 'place',
                'icon' => 'dashicons-location',
                'readMore' => 'How our <a href="https://tripplan.com/nearest-airport" title="Nearest Airport Finder" target="_blank">Nearest Airport Finder</a> works'
            ),
            array(
                'value' => 'distance',
                'slug' => 'trip-distance',
                'title' => 'Trip Distance',
                'label' => 'Trip Distance',
                'labelA' => 'From',
                'labelB' => 'To',
                'fieldAType' => 'place',
                'fieldBType' => 'place',
                'icon' => 'dashicons-location-alt',
                'readMore' => 'How our <a href="https://tripplan.com/trip-distance" title="Trip Distance Calculator" target="_blank">Trip Distance Calculator</a> works'
            ),
            array(
                'value' => 'timeDifference',
                'slug' => 'time-difference',
                'title' => 'Time Difference',
                'label' => 'Time Difference',
                'labelA' => 'Origin',
                'labelB' => 'Destination',
                'fieldAType' => 'place',
                'fieldBType' => 'place',
                'icon' => 'dashicons-clock',
                'readMore' => 'How our <a href="https://tripplan.com/time-difference" title="Time Difference Calculator" target="_blank">Time Difference Calculator</a> works'
            ),
            array(
                'value' => 'coordinates',
                'slug' => 'location-coordinates',
                'title' => 'Location Coordinates',
                'label' => 'Location Coordinates',
                'labelA' => 'Place',
                'fieldAType' => 'place',
                'icon' => 'dashicons-location',
                'readMore' => 'How our <a href="https://tripplan.com/location-coordinates" title="Location Coordinates Calculator" target="_blank">Location Coordinates Calculator</a> works'
            ),
            array(
                'value' => 'drivingTime',
                'slug' => 'driving-time',
                'title' => 'Driving time',
                'label' => 'Driving time',
                'labelA' => 'From',
                'labelB' => 'To',
                'fieldAType' => 'place',
                'fieldBType' => 'place',
                'icon' => 'dashicons-car',
                'readMore' => 'How our <a href="https://tripplan.com/driving-time" title="Driving Time Calculator" target="_blank">Driving Time Calculator</a> works'
            ),
            array(
                'value' => 'currencyConverter',
                'slug' => 'currency-converter',
                'title' => 'Currency Converter',
                'label' => 'Currency Converter',
                'labelA' => 'From Currency',
                'labelB' => 'To Currency',
                'labelC' => 'Amount',
                'fieldAType' => 'currency',
                'fieldBType' => 'currency',
                'fieldCType' => 'amount',
                'icon' => 'dashicons-money-alt',
                'readMore' => 'How our <a href="https://tripplan.com/currency-converter" title="Currency Converter" target="_blank">Currency Converter</a> works'
            ),
        );
    }

    /**
     * Get all calculator types.
     *
     * @since    1.0.0
     * @return   array    The calculator types.
     */
    public function get_calculator_types() {
        return $this->calculator_types;
    }

    /**
     * Get a specific calculator type by slug.
     *
     * @since    1.0.0
     * @param    string    $slug    The calculator slug.
     * @return   array|null    The calculator type or null if not found.
     */
    public function get_calculator_by_slug($slug) {
        foreach ($this->calculator_types as $type) {
            if ($type['slug'] === $slug) {
                return $type;
            }
        }
        return null;
    }

    /**
     * Get a specific calculator type by value.
     *
     * @since    1.0.0
     * @param    string    $value    The calculator value.
     * @return   array|null    The calculator type or null if not found.
     */
    public function get_calculator_by_value($value) {
        foreach ($this->calculator_types as $type) {
            if ($type['value'] === $value) {
                return $type;
            }
        }
        return null;
    }

    /**
     * Get calculator API endpoint URL.
     *
     * @since    1.0.0
     * @param    string    $endpoint    The API endpoint.
     * @return   string    The full API URL.
     */
    public function get_api_url($endpoint) {
        return TRIPPLAN_API_URL . '/' . $endpoint;
    }

    /**
     * Get "read more" HTML for a calculator type.
     *
     * @since    1.0.0
     * @param    string    $calculator_slug    The calculator slug.
     * @return   string    The read more HTML or empty string.
     */
    public function get_read_more_html($calculator_slug) {
        $calculator = $this->get_calculator_by_slug($calculator_slug);
        if (!$calculator || empty($calculator['readMore'])) {
            return '';
        }
        
        $html = '<div class="tripplan-read-more">';
        $html .= wp_kses_post($calculator['readMore']);
        $html .= '</div>';
        
        return $html;
    }
}
