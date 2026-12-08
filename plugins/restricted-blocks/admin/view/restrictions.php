<?php
/**
 * The file used to display the "Restrictions" menu in the admin area.
 *
 * @package restricted-blocks
 */

$this->menu_elements->capability = 'manage_options';
$this->menu_elements->context    = 'crud';
$this->menu_elements->display_menu_content();
