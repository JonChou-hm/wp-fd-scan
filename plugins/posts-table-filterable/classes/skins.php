<?php

/**
 * TABLEON Skins
 *
 * Handles skins for [tableon] shortcodes
 *
 * @since   1.0.0
 */
if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

class TABLEON_Skins {

    private $skin_folder = null;

    public function __construct() {
        $this->skin_folder = TABLEON_PATH . 'skins/';
    }

    /**
     * Get system skins
     *
     * @since 1.0.0
     * 
     * @return array
     */
    public function get_skins() {
        static $cache = null;

        if ($cache !== null) {
            return $cache;
        }

        $skins = [
            'default' => esc_html__('Default', 'posts-table-filterable'),
        ];

        $results = $this->get_css_files($this->skin_folder);
        sort($results, SORT_NATURAL);

        if ($results) {
            foreach ($results as $key => $value) {
                $skins[basename($value, '.css')] = basename($value, '.css');
            }
        }

        //***

        if (is_dir($this->get_wp_theme_dir())) {
            $results = $this->get_css_files($this->get_wp_theme_dir());
            if ($results) {
                foreach ($results as $key => $value) {
                    $skins[basename($value, '.css')] = basename($value, '.css');
                }
            }
        }

        $cache = $skins;
        return $skins;
    }

    /**
     * Skin name checked against the existing skins, unknown names fall back to default
     *
     * @since 1.0.8
     * @param string $skin
     * @return string empty string if skin is not set
     */
    public function sanitize_skin($skin) {
        if (!is_scalar($skin)) {
            return 'default';
        }

        $skin = trim(strval($skin));

        if ($skin === '') {
            return '';
        }

        if (array_key_exists($skin, $this->get_skins())) {
            return $skin;
        }

        return 'default';
    }

    /**
     * Get css files for skins
     *
     * @since 1.0.0
     * 
     * @return array
     */
    private function get_css_files($folder) {
        return glob("{{$folder}*.css}", GLOB_BRACE);
    }

    /**
     * Get table skin $table_id
     *
     * @since 1.0.0
     * 
     * @return string
     */
    public function get($table_id) {
        $skin = 'default';

        if (tableon()->tables->get($table_id)) {
            $skin = tableon()->tables->get($table_id)['skin'];

            if (!$skin) {
                $skin = 'default';
            }
        }

        return $skin;
    }

    /**
     * Get custom skins dir path
     *
     * @since 1.0.0
     * 
     * @return string
     */
    private function get_wp_theme_dir() {
        return get_stylesheet_directory() . '/tableon-skins/';
    }

    /**
     * Get selected skin CSS
     *
     * @since 1.0.0
     * @param int|string $table_id_or_skin table ID or skin
     * @param string $table_html_id table HTML id
     * @return string
     */
    public function get_theme_css($table_id_or_skin, $table_html_id) {
        if (!empty($table_id_or_skin)) {
            $css = '';
            if (is_int($table_id_or_skin)) {
                $skin = $this->get($table_id_or_skin);
            } else {
                $skin = $table_id_or_skin;
            }

            $skin = $this->sanitize_skin($skin);

            if ($skin !== 'default' AND $skin !== '') {
                $file = $this->get_wp_theme_dir() . $skin . '.css';
                if (is_file($file)) {
                    $css = file_get_contents($file);
                } else {
                    $file = $this->skin_folder . $skin . '.css';
                    if (is_file($file)) {
                        $css = file_get_contents($file);
                    }
                }

                if (!empty($css)) {
                    $css = str_replace('tid', $table_html_id, $css);
                    $css = preg_replace('/\/\*((?!\*\/).)*\*\//', '', $css); // negative look ahead
                    $css = preg_replace('/\s{2,}/', ' ', $css);
                    $css = preg_replace('/\s*([:;{}])\s*/', '$1', $css);
                    $css = preg_replace('/}/', '} ', $css);
                    return $css;
                }
            }
        }

        return '';
    }

}
