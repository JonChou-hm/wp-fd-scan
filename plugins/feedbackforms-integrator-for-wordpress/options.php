<?php
if (function_exists('load_plugin_textdomain')) {
    load_plugin_textdomain('feedbackforms-integrator', 'wp-content/plugins/feedbackforms-integrator');
}

function feedbackforms_request($name, $default=null) 
{
	if (!isset($_REQUEST[$name])) return $default;
	return stripslashes_deep($_REQUEST[$name]);
}
	
function feedbackforms_field_checkbox($name, $label='', $tips='', $attrs='')
{
  global $options;
  echo '<th scope="row">';
  echo '<label for="options[' . $name . ']">' . $label . '</label></th>';
  echo '<td><input type="checkbox" ' . $attrs . ' name="options[' . $name . ']" value="1" ' . 
    ($options[$name]!= null?'checked':'') . '/>';
  echo ' ' . $tips;
  echo '</td>';
}

function feedbackforms_field_textarea($name, $label='', $tips='', $attrs='')
{
  global $options;
  
  if (strpos($attrs, 'cols') === false) $attrs .= 'cols="70"';
  if (strpos($attrs, 'rows') === false) $attrs .= 'rows="5"';
  
  echo '<th scope="row">';
  echo '<label for="options[' . $name . ']">' . $label . '</label></th>';
  echo '<td><textarea wrap="off" ' . $attrs . ' name="options[' . $name . ']">' . 
    htmlspecialchars($options[$name]) . '</textarea>';
  echo '<br /> ' . $tips;
  echo '</td>';
}	

if (isset($_POST['save']))
{
    if (!wp_verify_nonce($_POST['_wpnonce'], 'save')) die('Securety violated');
    $options = feedbackforms_request('options');
    update_option('feedbackforms', $options);
}
else 
{
    $options = get_option('feedbackforms');
}
?>	

<div class="wrap">

<form method="post">
<?php wp_nonce_field('save') ?>
<h2>FeedbackForms Integrator for WordPress</h2>

<img src="http://www.feedbackforms.com/images/popup_01.png" alt="FeedbackForms.com Logo" style="float: left; margin-right: 10px;" height="45" width="110">
<p>This plugin allows for insertion of the FeedbackForms HTML and JavaScript into your WordPress website. <br><br>You will also need a <a href="https://www.feedbackforms.com/?how=wordpress" title="FeedbackForms Account Signup" target="_blank">FeedbackForms</a> account to integrate with this plugin. <br><br>More information can be obtained from: <br>
  <a href="https://www.feedbackforms.com/?how=wordpress" title="FeedbackForms Account Signup" target="_blank">https://www.feedbackforms.com/?how=wordpress</a> <br>
  <br>Please also view the <a href="http://www.feedbackforms.com/WordPressPlugin.aspx" title="link to documentation" target="_blank">documentation</a> on our document support page.</p>

<table class="form-table">
<tr valign="top"><?php feedbackforms_field_textarea('code', __('code', 'feedbackforms-integrator'), __('code hint', 'feedbackforms-integrator'), 'rows="1"'); ?></tr>
</table>

<p class="submit"><input type="submit" name="save" value="<?php _e('save', 'feedbackforms-integrator'); ?>"></p>

</form>
</div>
