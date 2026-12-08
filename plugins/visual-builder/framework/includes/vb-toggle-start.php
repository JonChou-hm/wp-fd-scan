<?php
use Elementor\Controls_Manager;
use Elementor\Base_Data_Control;

class VB_Control_Toggle_Start extends Base_Data_Control {

    public function get_type() {
        return 'toggle_start';
    }

    public function content_template() {
        ?>
          
            <div class="elementor-control-field">
            <label class="elementor-control-title {{ data.icon }}">{{ data.label }}</label>
            </div>
            
             <div class="vb-toggle-content">
			</div>
        <?php
    }

    public function enqueue() {
        // optional js/css
    }
}