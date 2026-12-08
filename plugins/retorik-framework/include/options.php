<?php

if (!defined('ABSPATH')) exit;

global $wpdb;
$retorik_table_name = $wpdb->prefix . "retorik_config";

// Fonction helper pour lire une config avec cache
function retorik_get_config( $table_name, $config_name ) {
  global $wpdb;
  $cache_key = 'retorik_config_' . $config_name;
  $cached    = wp_cache_get( $cache_key, 'retorik' );

  if ( false !== $cached ) {
    return $cached;
  }

  // phpcs:ignore WordPress.DB.DirectDatabaseQuery
  $value = $wpdb->get_var( $wpdb->prepare( 'SELECT config_value FROM %i WHERE config_name = %s', $table_name, $config_name ) );
  wp_cache_set( $cache_key, $value, 'retorik', 300 );
  return $value;
}

// Load agents
$retorik_agentManager = new Retorik_AgentManager();
$retorik_agents       = $retorik_agentManager->getAgents();

// Config
$retorik_renderInDivId   = retorik_get_config( $retorik_table_name, 'renderInDivId' );
$retorik_selectedAgentId = retorik_get_config( $retorik_table_name, 'tenantId' );

$retorik_selectedAgent = null;
if (!empty($retorik_agents)) {
  foreach ($retorik_agents as $retorik_agent) {
    if ($retorik_agent->idAgent == $retorik_selectedAgentId) {
      $retorik_selectedAgent = $retorik_agentManager->getAgentData($retorik_agent->idAgent);
      break;
    }
  }
}

$retorik_version                      = retorik_get_config( $retorik_table_name, 'version' );
$retorik_widget_button_display        = retorik_get_config( $retorik_table_name, 'widget-button-display' );
$retorik_widget_button_text_content   = retorik_get_config( $retorik_table_name, 'widget-button-text-content' );
$retorik_widget_button_text_color     = retorik_get_config( $retorik_table_name, 'widget-button-text-color' );
$retorik_widget_button_text_bold      = retorik_get_config( $retorik_table_name, 'widget-button-text-bold' );
$retorik_widget_button_image_url      = retorik_get_config( $retorik_table_name, 'widget-button-image-url' );
$retorik_widget_button_image_position = retorik_get_config( $retorik_table_name, 'widget-button-image-position' );
$retorik_widget_button_image_height   = retorik_get_config( $retorik_table_name, 'widget-button-image-height' );
$retorik_widget_button_image_marginY  = retorik_get_config( $retorik_table_name, 'widget-button-image-marginY' );
$retorik_widget_button_border_color   = retorik_get_config( $retorik_table_name, 'widget-button-border-color' );
$retorik_widget_button_border_thickness = retorik_get_config( $retorik_table_name, 'widget-button-border-thickness' );
$retorik_widget_button_border_rounded = retorik_get_config( $retorik_table_name, 'widget-button-border-rounded' );
$retorik_widget_button_background_color = retorik_get_config( $retorik_table_name, 'widget-button-background-color' );
$retorik_widget_button_position_top   = retorik_get_config( $retorik_table_name, 'widget-button-position-top' );
$retorik_widget_button_position_bottom = retorik_get_config( $retorik_table_name, 'widget-button-position-bottom' );
$retorik_widget_button_position_left  = retorik_get_config( $retorik_table_name, 'widget-button-position-left' );
$retorik_widget_button_position_right = retorik_get_config( $retorik_table_name, 'widget-button-position-right' );
$retorik_widget_height                = retorik_get_config( $retorik_table_name, 'widget-height' );
$retorik_widget_width                 = retorik_get_config( $retorik_table_name, 'widget-width' );
$retorik_widget_position_top          = retorik_get_config( $retorik_table_name, 'widget-position-top' );
$retorik_widget_position_bottom       = retorik_get_config( $retorik_table_name, 'widget-position-bottom' );
$retorik_widget_position_left         = retorik_get_config( $retorik_table_name, 'widget-position-left' );
$retorik_widget_position_right        = retorik_get_config( $retorik_table_name, 'widget-position-right' );
$retorik_widget_border_color          = retorik_get_config( $retorik_table_name, 'widget-border-color' );
$retorik_widget_border_thickness      = retorik_get_config( $retorik_table_name, 'widget-border-thickness' );
$retorik_widget_border_rounded        = retorik_get_config( $retorik_table_name, 'widget-border-rounded' );
?>

<h1><?php echo esc_html__('Retorik parameters', 'retorik-framework'); ?></h1>
<p class="instruction"><?php echo esc_html__('To add the Retorik widget to a page, use the shortcode', 'retorik-framework'); ?>
  <code>[retorik_widget]</code>.
</p>
<p class="instruction"><?php echo esc_html__('To add the Retorik agent to a page, use the shortcode', 'retorik-framework'); ?>
  <code>[retorik_agent]</code>.
</p>
<p>
  <?php echo esc_html__('The main configuration options are available in your administration space on Retorik Studio', 'retorik-framework'); ?>
  <?php
  if ($retorik_selectedAgent != null) {
    echo '<a href="' . esc_url('https://' . $retorik_selectedAgent->prefixForUrl . 'studio.retorik.ai/' . $retorik_selectedAgent->tenantName) . '" target="_blank" class="button-primary">';
    echo esc_html__('You can go there by using this link', 'retorik-framework');
    echo '</a>';
  } else {
    echo esc_html__('Please select a tenant first', 'retorik-framework');
  }
  ?>
</p>
<ul class="tabs">
  <li id="main-tabs" class="active"><?php echo esc_html__('Connection', 'retorik-framework'); ?></li>
  <li id="widget-tabs"><?php echo esc_html__('Widget parameters', 'retorik-framework'); ?></li>
</ul>

<!-- CONNECTION FORM -->
<form id="connection-form" class="tab_content" method="post" action="<?php echo esc_url(admin_url('admin-post.php')) ?>">
  <?php wp_nonce_field('retorik_connection_action', 'retorik_connection_nonce'); ?>
  <input type="hidden" name="action" value="retorik_set_connection_options">
  <br>

  <div class="field">
    <div class="subtitle"><?php echo esc_html__('Tenant', 'retorik-framework'); ?></div>
    <select id="tenant" name="tenant">
      <?php foreach ($retorik_agents as $retorik_agent) : ?>
        <option value="<?php echo esc_attr($retorik_agent->idAgent); ?>" <?php echo ($retorik_selectedAgent != null && $retorik_agent->idAgent == $retorik_selectedAgent->idAgent) ? 'selected' : ''; ?>><?php echo esc_html($retorik_agent->name); ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <br>

  <div class="field">
    <div class="subtitle"><?php echo esc_html__('Retorik Framework version', 'retorik-framework'); ?></div>
    <input type="text" id="version" name="version" value="<?php echo esc_attr($retorik_version) ?>">
  </div>

  <br>
  <div class="field">
    <div class="subtitle"><?php echo esc_html__('Id of the div element to contain the agent', 'retorik-framework'); ?></div>
    <input type="text" id="renderInDivId" name="renderInDivId" value="<?php echo esc_attr($retorik_renderInDivId) ?>">
  </div>

  <br>
  <button type="submit" class="button-primary"><?php echo esc_html__('Save', 'retorik-framework'); ?></button>
</form>
<br>

<!-- WIDGET FORM -->
<form id="widget-form" class="tab_content" method="post" action="<?php echo esc_url(admin_url('admin-post.php')) ?>">
  <?php wp_nonce_field('retorik_colors_action', 'retorik_colors_nonce'); ?>
  <input type="hidden" name="action" value="retorik_set_colors_options">
  <br>

  <details>
    <summary style="font-size: x-large; margin-bottom:30px;"><?php echo esc_html__('Widget', 'retorik-framework'); ?></summary>
    <div class="field">
      <div class="subtitle"><?php echo esc_html__('Height :', 'retorik-framework'); ?></div>
      <input type="text" id="widget_height" name="widget_height" value="<?php echo esc_attr($retorik_widget_height) ?>">
    </div>
    <div class="field">
      <div class="subtitle"><?php echo esc_html__('Width :', 'retorik-framework'); ?></div>
      <input type="text" id="widget_width" name="widget_width" value="<?php echo esc_attr($retorik_widget_width) ?>">
    </div>
    <div class="field">
      <div class="subtitle"><?php echo esc_html__('Absolute Top :', 'retorik-framework'); ?></div>
      <input type="text" id="widget_position_top" name="widget_position_top" value="<?php echo esc_attr($retorik_widget_position_top) ?>">
    </div>
    <div class="field">
      <div class="subtitle"><?php echo esc_html__('Absolute Bottom :', 'retorik-framework'); ?></div>
      <input type="text" id="widget_position_bottom" name="widget_position_bottom" value="<?php echo esc_attr($retorik_widget_position_bottom) ?>">
    </div>
    <div class="field">
      <div class="subtitle"><?php echo esc_html__('Absolute Left :', 'retorik-framework'); ?></div>
      <input type="text" id="widget_position_left" name="widget_position_left" value="<?php echo esc_attr($retorik_widget_position_left) ?>">
    </div>
    <div class="field">
      <div class="subtitle"><?php echo esc_html__('Absolute Right :', 'retorik-framework'); ?></div>
      <input type="text" id="widget_position_right" name="widget_position_right" value="<?php echo esc_attr($retorik_widget_position_right) ?>">
    </div>
    <div class="field">
      <div class="subtitle"><?php echo esc_html__('Border color :', 'retorik-framework'); ?></div>
      <input type="color" id="widget_border_color" name="widget_border_color" value="<?php echo esc_attr($retorik_widget_border_color) ?>">
    </div>
    <div class="field">
      <div class="subtitle"><?php echo esc_html__('Border width :', 'retorik-framework'); ?></div>
      <input type="text" id="widget_border_thickness" name="widget_border_thickness" value="<?php echo esc_attr($retorik_widget_border_thickness) ?>">
    </div>
    <div class="field">
      <div class="subtitle"><?php echo esc_html__('Border rounded :', 'retorik-framework'); ?></div>
      <input type="checkbox" id="widget_border_rounded" name="widget_border_rounded" <?php echo ($retorik_widget_border_rounded == 'true' ? 'checked' : ''); ?>>
    </div>
  </details>
  <br />
  <details>
    <summary style="font-size: x-large; margin-bottom:30px;"><?php echo esc_html__('Button', 'retorik-framework'); ?></summary>
    <div class="field">
      <div class="subtitle"><?php echo esc_html__('Show button :', 'retorik-framework'); ?></div>
      <input type="checkbox" id="widget_button_display" name="widget_button_display" <?php echo ($retorik_widget_button_display == 'true' ? 'checked' : ''); ?>>
    </div>
    <div class="field">
      <div class="subtitle"><?php echo esc_html__('Text :', 'retorik-framework'); ?></div>
      <input type="text" id="widget_button_text_content" name="widget_button_text_content" value="<?php echo esc_attr($retorik_widget_button_text_content) ?>">
    </div>
    <div class="field">
      <div class="subtitle"><?php echo esc_html__('Text color :', 'retorik-framework'); ?></div>
      <input type="color" id="widget_button_text_color" name="widget_button_text_color" value="<?php echo esc_attr($retorik_widget_button_text_color) ?>">
    </div>
    <div class="field">
      <div class="subtitle"><?php echo esc_html__('Text bold :', 'retorik-framework'); ?></div>
      <input type="checkbox" id="widget_button_text_bold" name="widget_button_text_bold" <?php echo ($retorik_widget_button_text_bold == 'true' ? 'checked' : ''); ?>>
    </div>
    <div class="field">
      <div class="subtitle"><?php echo esc_html__('Image URL :', 'retorik-framework'); ?></div>
      <input type="text" id="widget_button_image_url" name="widget_button_image_url" value="<?php echo esc_attr($retorik_widget_button_image_url) ?>">
    </div>
    <div class="field">
      <div class="subtitle"><?php echo esc_html__('Image position :', 'retorik-framework'); ?></div>
      <span><?php echo esc_html__('Left :', 'retorik-framework'); ?>
        <input value="left" class="widget_button_image_position" type="radio"
          name="widget_button_image_position" <?php echo ($retorik_widget_button_image_position == null || str_contains($retorik_widget_button_image_position, 'left') ? 'checked' : ''); ?>></span>
      <span><?php echo esc_html__('Right :', 'retorik-framework'); ?>
        <input value="right" class="widget_button_image_position" type="radio"
          name="widget_button_image_position" <?php echo ($retorik_widget_button_image_position !== null && str_contains($retorik_widget_button_image_position, 'right') ? 'checked' : ''); ?>></span>
    </div>
    <div class="field">
      <div class="subtitle"><?php echo esc_html__('Image height :', 'retorik-framework'); ?></div>
      <input type="text" id="widget_button_image_height" name="widget_button_image_height" value="<?php echo esc_attr($retorik_widget_button_image_height) ?>">
    </div>
    <div class="field">
      <div class="subtitle"><?php echo esc_html__('Image vertical padding :', 'retorik-framework'); ?></div>
      <input type="text" id="widget_button_image_marginY" name="widget_button_image_marginY" value="<?php echo esc_attr($retorik_widget_button_image_marginY) ?>">
    </div>
    <div class="field">
      <div class="subtitle"><?php echo esc_html__('Border color :', 'retorik-framework'); ?></div>
      <input type="color" id="widget_button_border_color" name="widget_button_border_color" value="<?php echo esc_attr($retorik_widget_button_border_color) ?>">
    </div>
    <div class="field">
      <div class="subtitle"><?php echo esc_html__('Border width :', 'retorik-framework'); ?></div>
      <input type="text" id="widget_button_border_thickness" name="widget_button_border_thickness" value="<?php echo esc_attr($retorik_widget_button_border_thickness) ?>">
    </div>
    <div class="field">
      <div class="subtitle"><?php echo esc_html__('Border rounded :', 'retorik-framework'); ?></div>
      <input type="checkbox" id="widget_button_border_rounded" name="widget_button_border_rounded" <?php echo ($retorik_widget_button_border_rounded == 'true' ? 'checked' : ''); ?>>
    </div>
    <div class="field">
      <div class="subtitle"><?php echo esc_html__('Background color :', 'retorik-framework'); ?></div>
      <input type="color" id="widget_button_background_color" name="widget_button_background_color" value="<?php echo esc_attr($retorik_widget_button_background_color) ?>">
    </div>
    <div class="field">
      <div class="subtitle"><?php echo esc_html__('Absolute Top :', 'retorik-framework'); ?></div>
      <input type="text" id="widget_button_position_top" name="widget_button_position_top" value="<?php echo esc_attr($retorik_widget_button_position_top) ?>">
    </div>
    <div class="field">
      <div class="subtitle"><?php echo esc_html__('Absolute Bottom :', 'retorik-framework'); ?></div>
      <input type="text" id="widget_button_position_bottom" name="widget_button_position_bottom" value="<?php echo esc_attr($retorik_widget_button_position_bottom) ?>">
    </div>
    <div class="field">
      <div class="subtitle"><?php echo esc_html__('Absolute Left :', 'retorik-framework'); ?></div>
      <input type="text" id="widget_button_position_left" name="widget_button_position_left" value="<?php echo esc_attr($retorik_widget_button_position_left) ?>">
    </div>
    <div class="field">
      <div class="subtitle"><?php echo esc_html__('Absolute Right :', 'retorik-framework'); ?></div>
      <input type="text" id="widget_button_position_right" name="widget_button_position_right" value="<?php echo esc_attr($retorik_widget_button_position_right) ?>">
    </div>
  </details>

  <br>
  <button type="submit" class="button-primary"><?php echo esc_html__('Save', 'retorik-framework'); ?></button>
</form>