<?php
use Elementor\Base_Data_Control;

class VB_Control_Toggle_End extends Base_Data_Control {

    public function get_type() {
        return 'toggle_end';
    }

    public function content_template() {
        ?>
        <div class="vb-toggle-end"></div>
        <?php
    }
}