<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly

use Elementor\Widget_Base;
use Elementor\Controls_Manager;

class HFADC_Elementor_Domain_Checker_Widget extends Widget_Base {

    public function get_name() {
        return 'hfadc_domain_checker';
    }

    public function get_title() {
        return __('Hostingforall Domein Checker', 'hostingforall-domain-checker');
    }

    public function get_icon() {
        return 'eicon-search';
    }

    public function get_categories() {
        return ['general'];
    }

    public function get_keywords() {
        return ['domain', 'check', 'hosting', 'hostingforall'];
    }

    protected function render() {
        ?>
        <form id="hdc-domain-checker-form">
            <input type="text" name="domain_input" placeholder="Jouw domein..." />
            <button type="submit" class="hdc-submit-btn">Check!</button>
        </form>
        <div id="hdc-results-container"></div>
        <?php
    }
}