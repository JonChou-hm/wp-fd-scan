<?php

if (!defined('ABSPATH'))
    exit;

if (!class_exists('Tricot_WooCommerce')) {
    /**
     * Class of the Tricot plugin.
     */
    class Tricot_WooCommerce
    {
        /** @var Tricot father class */
        private $tricot;
        
        
        /**
         * Constructor.
         */
        function __construct(&$tricot)
        {
            $this->tricot = &$tricot;
            if ($this->tricot->license->can("woocommerce")) {
                add_filter('tricot_allow_json_request', array($this, 'wc_tricot_allow_json_request'), 10, 2);
                add_filter('woocommerce_shared_settings', array($this, 'tricot_woocommerce_shared_settings'), 99, 1);
                add_filter('woocommerce_package_rates', array($this, 'tricot_woocommerce_package_rates'), 99, 2);
                add_action("tricot_switching_language", array($this, 'tricot_switching_language_flush_woocommerce_fragment'), 10, 1);
                add_filter('woocommerce_add_to_cart_redirect', array($this, 'tricot_woocommerce_add_to_cart_redirect'), 99, 1);
                
                
                //add_action( 'wp_print_scripts', array( $this, 'tricot_localize_printed_scripts' ), 5 );
                //add_filter('woocommerce_get_script_data', array($this, 'tricot_woocommerce_get_script_data'), 10, 2);
                //add_filter('load_script_translation_file', array($this, 'tricot_load_script_translation_file'), 10, 4);
                //add_filter('load_script_translations', array($this, 'tricot_load_script_translations'), 10, 4);
            }
            
        }
        
        function wc_tricot_allow_json_request($allow, $request)
        {
            
            //$this->tricot->debug->log_debug("wc_tricot_allow_json_request", [$request], "woocommerce");
            $allow[] = "/wc/store/v1/batch";
            $allow[] = "/wc/store/v1/checkout";
            $allow[] = "/wc/store/v1/cart/select-shipping-rate";
            
            return $allow;
        }
        
        
        function tricot_woocommerce_shared_settings($data)
        {
            if (!$this->tricot->can_translate()) {
                return $data;
            }
            if (isset($data["paymentMethodData"])) {
                foreach ($data["paymentMethodData"] as $key => &$value) {
                    if ($value["title"]) {
                        $string_translate = $this->tricot->translate->string_translate($value["title"], "woocommerce");
                        $value["title"] = $string_translate["translated"];
                    }
                    if ($value["description"]) {
                        $string_translate = $this->tricot->translate->string_translate($value["description"], "woocommerce");
                        $value["description"] = $string_translate["translated"];
                    }
                }
            }
            
            if (isset($data["localPickupText"])) {
                if ($data["localPickupText"]) {
                    $string_translate = $this->tricot->translate->string_translate($data["localPickupText"], "woocommerce");
                    $data["localPickupText"] = $string_translate["translated"];
                }
            }
            
            //localPickupText
            return $data;
        }
        
        function tricot_woocommerce_package_rates($rates, $package)
        {
            if (!$this->tricot->can_translate()) {
                return $rates;
            }
            
            if ($rates) {
                foreach ($rates as $k => &$rate) {
                    
                    if ($rate->label) {
                        $string_translate = $this->tricot->translate->string_translate($rate->label, "woocommerce");
                        $rate->label = $string_translate["translated"];
                    }
                    if ($rate->description) {
                        $string_translate = $this->tricot->translate->string_translate($rate->description, "woocommerce");
                        $rate->description = $string_translate["translated"];
                    }
                    
                    if ($rate->method_id == "pickup_location" && $rate->meta_data) {
                        
                        foreach ($rate->meta_data as $key => $value) {
                            if (in_array($key, ["pickup_location", "pickup_details"])) {
                                $string_translate = $this->tricot->translate->string_translate($value, "woocommerce");
                                $rate->add_meta_data($key, $string_translate["translated"]);
                            }
                        }
                    }
                    
                }
            }
            
            return $rates;
        }
        
        function tricot_switching_language_flush_woocommerce_fragment($request)
        {
            add_action('wp_enqueue_scripts', function () {
                wp_add_inline_script('wc-cart-fragments', 'jQuery(function($) {$(document.body).trigger("wc_fragment_refresh"); });');
            }, 100);
        }
        
        
        function tricot_woocommerce_add_to_cart_redirect($url)
        {
            
            if (!$this->tricot->can_translate()) {
                return $url;
            }
            if (!$url) {
                $url = wc_get_cart_url();
            }
            $url_translated = $this->tricot->translate->url_translate($url);
            if (isset($url_translated["translated"]) && $url_translated["translated"]) {
                return $url_translated["translated"];
            }
            
            return $url;
        }
        
        
        /***
         * CONSERVER POUR RÉFÉRENCE
         *
         * function tricot_localize_printed_scripts()
         * {
         * // $this->tricot->urls->s
         * if (!$this->tricot->can_translate()) {
         * return;
         * }
         *
         * $this->tricot->debug->log_debug("tricot_localize_printed_scripts", [$this->tricot->current_locale()], "woocommerce");
         * //      switch_to_locale($this->tricot->current_locale());
         * }
         *
         * function tricot_woocommerce_get_script_data($params, $handle)
         * {
         * if (!$this->tricot->can_translate()) {
         * return $params;
         * }
         *
         * $this->tricot->debug->log_debug("tricot_woocommerce_get_script_data", [$params, $handle], "woocommerce");
         *
         * switch ($handle) {
         * case 'wc-address-i18n':
         *
         * break;
         * }
         *
         *
         * return $params;
         * }
         *
         *
         * function tricot_load_script_translation_file($file, $handle, $domain)
         * {
         * if (!$this->tricot->can_translate()) {
         * //  return $file;
         * }
         *
         * $this->tricot->debug->log_debug("tricot_load_script_translation_file", [$file, $handle, $domain, get_locale()], "woocommerce");
         * if (!in_array($domain, ["woocommerce"])) {
         * return $file;
         * }
         *
         * if ($this->tricot->current_language === "en") {
         * $file = null;
         * } else {
         * $file = str_replace($this->tricot->default_locale() . "-", $this->tricot->current_locale() . "-", $file);
         * }
         *
         * return $file;
         * }
         *
         * //Conserver comme référence s'il serait souhaité de traduire des textes précis
         * function tricot_load_script_translations($translations, $file, $handle, $domain)
         * {
         *
         * if (!$this->tricot->can_translate()) {
         * return $translations;
         * }
         *
         * switch ($handle) {
         *
         * default:
         *
         * $translations_decoded = json_decode($translations, true);
         * $this->tricot->debug->log_debug("translations", $translations_decoded, "woocommerce");
         * $translations = json_encode($translations_decoded);
         *
         * $translations_decoded = json_decode($translations, true);
         *
         * if (isset($translations_decoded["locale_data"]) && isset($translations_decoded["locale_data"]["messages"]) && $translations_decoded["locale_data"]["messages"]) {
         * $this->tricot->debug->log_debug("translations", $translations_decoded["locale_data"], "woocommerce");
         * foreach ($translations_decoded["locale_data"]["messages"] as $locale => &$translations) {
         * foreach ($translations as &$translation) {
         * if ($locale) {
         * $this->tricot->debug->log_debug("translations", [$locale, $translation], "woocommerce");
         * }
         * }
         * }
         * }
         *
         * $translations = json_encode($translations_decoded);
         *
         * break;
         * }
         *
         * return $translations;
         * }
         ***/
    }
}