<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

class CustomWishlistButtonElement extends OxyEl {
    function init() {
        // Do some initial things here.
    }

    function afterInit() {
        // Do things after init, like remove apply params button and remove the add button.
        $this->removeApplyParamsButton();
        // $this->removeAddButton();
    }

    function name() {
        return 'Light Wishlist Button';
    }

    function slug() {
        return "light-wishlist-button";
    }

    function icon() {
        return site_url('/wp-content/plugins/oxygen/component-framework/toolbar/UI/oxygen-icons/add-icons/icon.svg');
    }

    function button_place() {
        // return "interactive";
    }

    function button_priority() {
        // return 9;
    }

    function render($options, $defaults, $content) {
        $hide_icon = (isset($options['hide_icon']) && $options['hide_icon'] === 'true');
        $hide_text = (isset($options['hide_text']) && $options['hide_text'] === 'true');

        $shortcode_atts = [];

        if ($hide_icon) {
            $shortcode_atts[] = 'show_icon=false';
        } else {
            $shortcode_atts[] = 'show_icon=true';
        }

        if ($hide_text) {
            $shortcode_atts[] = 'show_text=false';
        } else {
            $shortcode_atts[] = 'show_text=true';
        }

        $shortcode_string = '[light-wishlist-add-item ' . implode(' ', $shortcode_atts) . ']';

        echo do_shortcode($shortcode_string);
    }


    function controls() {
        // Controllo per 'hide_icon' - ora per nascondere l'icona
        $this->addOptionControl(
            array(
                'type'    => 'checkbox',
                'name'    => __('Hide Icon', 'light-wishlist'), // Nuova etichetta
                'slug'    => 'hide_icon', // Nuovo slug per chiarezza
                'default' => 'false', // Default: l'icona è visibile
            )
        );

        // Controllo per 'hide_text' - ora per nascondere il testo
        $this->addOptionControl(
            array(
                'type'    => 'checkbox',
                'name'    => __('Hide Text', 'light-wishlist'), // Nuova etichetta
                'slug'    => 'hide_text', // Nuovo slug per chiarezza
                'default' => 'false', // Default: il testo è visibile
            )
        );
    }

    function defaultCSS() {
        return file_get_contents(__DIR__.'/'.basename(__FILE__, '.php').'.css');
    }

}
new CustomWishlistButtonElement();