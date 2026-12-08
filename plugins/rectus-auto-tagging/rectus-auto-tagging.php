<?php
/**
  Plugin Name: Rectus Auto Tagging
  Plugin URI: https://wordpress.org/plugins/rectus-auto-tagging/
  Description: You can add or remove tags when they already exist on all past pages. Additionally, you can set it to automatically add words registered as tags to a page when creating a new page.
  Version: 1.18.1
  Requires at least: 6.8
  Requires PHP: 7.2.24
  Author: Rectus Inc.
  Author URI: https://www.rectus.co.jp/
  License: GPLv2
  Text Domain: rectus-auto-tagging
 */
if (!defined('ABSPATH')) { exit;
}

function recautotag_set_post_tags($post_id = null, $post = null, $update = null, $post_tags = null)
{
    // Not setting
    if (empty($post_id)) {
        $post_id = get_the_ID();
    }
    if (empty($post)) {
        $post = get_post($post_id);
    }
    if (!$post instanceof WP_Post) {
        return new WP_Error('recautotag_post_not_found', __('Post not found.', 'rectus-auto-tagging'));
    }
    if ($post_tags === null) {
        $post_tags = get_terms(array('taxonomy' => 'post_tag', 'hide_empty' => false));
    }

    if (is_wp_error($post_tags)) {
        return $post_tags;
    }
    if (empty($post_tags)) {
        return true;
    }

    $arrTags = array();
    $post_text = $post->post_title . $post->post_content;
    foreach ($post_tags as $post_tag) {
        if ($post_tag && !empty($post_tag->name)) {
            if(strpos($post_text, $post_tag->name) !== false) {
                $arrTags[] = $post_tag->term_id;
            }
        }
    }
    if(count($arrTags) > 0) {
        $result = wp_set_object_terms($post_id, $arrTags, 'post_tag', true);
        if (is_wp_error($result)) {
            return $result;
        }
    }
    return true;
}

function recautotag_del_post_tags($post_id = null)
{
    if (empty($post_id)) {
        $post_id = get_the_ID();
    }
    return wp_set_object_terms($post_id, array(), 'post_tag');
}

function recautotag_enqueue_scripts($hook_suffix)
{
  if($hook_suffix == 'toplevel_page_rectus-auto-tagging') {
    wp_enqueue_style('recautotag-css', plugin_dir_url(__FILE__) . 'rectus-auto-tagging.css', array(), filemtime(WP_PLUGIN_DIR . '/' . dirname(plugin_basename(__FILE__)) . '/rectus-auto-tagging.css'));
  }
}
add_action('admin_enqueue_scripts', 'recautotag_enqueue_scripts');

function recautotag_admin_script()
{
    $screen = get_current_screen();
    if (!$screen || $screen->id !== 'toplevel_page_rectus-auto-tagging') {
        return;
    }

    $nonce_auto_tags = wp_create_nonce('recautotag-auto-tags');
    $nonce_add_all_tags = wp_create_nonce('recautotag-add-all-tags');
    $nonce_del_all_tags = wp_create_nonce('recautotag-del-all-tags');
    $url_admin_ajax = admin_url('admin-ajax.php');
    $complete = __('Complete', 'rectus-auto-tagging');
    $tag = esc_html(__('tags', 'rectus-auto-tagging'));
    $failed = __('Processing failed. Please try again.', 'rectus-auto-tagging');
    echo "<script>
async function recautotagFetch(fd) {
  const response = await fetch('";
    echo esc_url($url_admin_ajax);
    echo "', {
    method: 'POST',
    body: fd,
    credentials: 'same-origin'
  });
  let payload;
  try {
    payload = await response.json();
  } catch (error) {
    throw new Error('";
    echo esc_js($failed);
    echo "');
  }
  if (!response.ok || !payload.success) {
    const message = payload && payload.data && payload.data.message
      ? payload.data.message
      : '";
    echo esc_js($failed);
    echo "';
    throw new Error(message);
  }
  return payload.data;
}
function setProgress(percent) {
  const safePercent = Math.max(0, Math.min(100, Number(percent) || 0));
  document.getElementById('progress-bar').style.width = safePercent + '%';
  document.getElementById('progress-bar').setAttribute('percent', safePercent + '%');
}
function setMessage(message) {
  document.getElementById('message').textContent = message;
}
async function chgAutoTags() {
  const oAutoTag = document.getElementById('autotag');
  const checked = oAutoTag.checked;
  const fd = new FormData();
  fd.append('action', 'recautotag-auto-tags');
  fd.append('nonce', '";
    echo esc_attr($nonce_auto_tags);
    echo "');
  fd.append('autotag', checked);
  oAutoTag.disabled = true;
  try {
    await recautotagFetch(fd);
  } catch (error) {
    oAutoTag.checked = !checked;
    setMessage(error.message);
  } finally {
    oAutoTag.disabled = false;
  }
}
function disableButton(bool) {
  document.getElementById('addtags').disabled = bool;
  document.getElementById('deltags').disabled = bool;
}
function initState() {
  setMessage('');
  setProgress(0);
}
async function runTagging(action, nonce) {
  initState();
  disableButton(true);
  let offset = 0;
  try {
    while (true) {
      const fd = new FormData();
      fd.append('action', action);
      fd.append('nonce', nonce);
      fd.append('offset', offset);
      const data = await recautotagFetch(fd);
      setProgress(data.percent);
      if (data.done) {
        setMessage('";
    echo esc_js($complete);
    echo "' + data.total + ' ";
    echo esc_js($tag);
    echo "');
        break;
      }
      if (data.next_offset <= offset) {
        throw new Error('";
    echo esc_js($failed);
    echo "');
      }
      offset = data.next_offset;
    }
  } catch (error) {
    setMessage(error.message);
  } finally {
    disableButton(false);
  }
}
function startAddTags() {
  runTagging('recautotag-add-all-tags', '";
    echo esc_attr($nonce_add_all_tags);
    echo "');
}
function startDelTags() {
  runTagging('recautotag-del-all-tags', '";
    echo esc_attr($nonce_del_all_tags);
    echo "');
}</script>".PHP_EOL;
}
add_action('admin_print_scripts', 'recautotag_admin_script');

$oAddTags = new recautotag_addTags();
$chkAutoTag = get_option(recautotag_addTags::DB_AUTOTAG);
if ($chkAutoTag == 'checked') {
    add_action('save_post', 'recautotag_set_post_tags', 10, 3);
}

class recautotag_addTags
{
    const PLUGIN_ID     = 'rectus-auto-tagging';
    const DB_AUTOTAG    = self::PLUGIN_ID . '_autotag';
    const BATCH_SIZE     = 20;

    function __construct()
    {
        if (is_admin()) {
            add_action('admin_menu', [$this, 'set_plugin_menu']);
        }
    }

    function set_plugin_menu()
    {
        add_menu_page(
            __('Rectus Auto Tagging', 'rectus-auto-tagging'),
            __('Rectus Auto Tagging', 'rectus-auto-tagging'),
            'manage_options',
            'rectus-auto-tagging',
            [$this, 'recautotag_add_tags_all'],
            'dashicons-update',
            99
        );
    }

    function recautotag_add_tags_all()
    {
        $chkAutoTag = get_option(self::DB_AUTOTAG);
        ?>
<div class="wrap">
  <h1><?php echo esc_html(__('Rectus Auto Tagging', 'rectus-auto-tagging')); ?></h1>
  <p>
    <input type="checkbox" id="autotag" onClick="chgAutoTags();" <?php echo esc_attr($chkAutoTag); ?>><label for="autotag"><?php echo esc_html(__('Automatically tag pages when you submit them.', 'rectus-auto-tagging')); ?></label>
  </p>
  <p>
        <?php echo esc_html(__('Add tags to all pages.', 'rectus-auto-tagging')); ?>
    <input type='button' id='addtags' value="<?php echo esc_attr(__('Add all tags', 'rectus-auto-tagging')); ?>" class='button button-primary button-large' onClick="startAddTags();">
  </p>
  <p>
        <?php echo esc_html(__('Remove tags from all pages.', 'rectus-auto-tagging')); ?>
    <input type='button' id='deltags' value="<?php echo esc_attr(__('Delete all tags', 'rectus-auto-tagging')); ?>" class='button button-primary button-large' onClick="startDelTags();">
  </p>
  <div id="progress-bar-wrapper">
    <div id="progress-bar"></div>
  </div>
  <div id="message"></div>
</div>
        <?php
    }
    function get_all_post_types()
    {
        $args = [
          'public' => true,
          '_builtin' => false
        ];
        $post_types = get_post_types($args);
        $post_types = array_merge(['post', 'page'], array_values($post_types));
        return $post_types;
    }
    private function verify_ajax_request($action)
    {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(
                array('message' => __('You do not have permission to perform this action.', 'rectus-auto-tagging')),
                403
            );
        }
        if (!check_ajax_referer($action, 'nonce', false)) {
            wp_send_json_error(
                array('message' => __('The request has expired. Please reload the page.', 'rectus-auto-tagging')),
                403
            );
        }
    }

    function recautotag_update_tags_batch($bAdd)
    {
        $offset = isset($_POST['offset']) ? absint(wp_unslash($_POST['offset'])) : 0;
        $args = [
          'post_type' => $this->get_all_post_types(),
          'post_status' => 'publish',
          'posts_per_page' => self::BATCH_SIZE,
          'offset' => $offset,
          'orderby' => 'ID',
          'order' => 'ASC',
          'fields' => 'ids',
          'ignore_sticky_posts' => true,
        ];
        $query = new WP_Query($args);
        $total = (int) $query->found_posts;
        $post_tags = null;

        if ($bAdd) {
            $post_tags = get_terms(array('taxonomy' => 'post_tag', 'hide_empty' => false));
            if (is_wp_error($post_tags)) {
                wp_send_json_error(array('message' => $post_tags->get_error_message()), 500);
            }
        }

        foreach ($query->posts as $post_id) {
            if ($bAdd) {
                $result = recautotag_set_post_tags($post_id, null, null, $post_tags);
            } else {
                $result = recautotag_del_post_tags($post_id);
            }
            if (is_wp_error($result)) {
                wp_send_json_error(
                    array(
                      'message' => sprintf(
                          /* translators: 1: post ID, 2: error message */
                          __('Post %1$d could not be processed: %2$s', 'rectus-auto-tagging'),
                          $post_id,
                          $result->get_error_message()
                      ),
                    ),
                    500
                );
            }
        }

        $processed = min($offset + count($query->posts), $total);
        $done = ($total === 0 || $processed >= $total || empty($query->posts));
        $percent = $done ? 100 : (int) floor($processed * 100 / $total);

        wp_send_json_success(
            array(
              'total' => $total,
              'processed' => $processed,
              'next_offset' => $processed,
              'percent' => $percent,
              'done' => $done,
            )
        );
    }

    function recautotag_autoTags()
    {
        $action = "recautotag-auto-tags";
        $this->verify_ajax_request($action);
        $autotag = isset($_POST['autotag'])
          ? sanitize_text_field(wp_unslash($_POST['autotag']))
          : '';
        if ($autotag === 'true') {
            update_option(self::DB_AUTOTAG, 'checked');
        } else {
            update_option(self::DB_AUTOTAG, '');
        }
        wp_send_json_success(array('enabled' => $autotag === 'true'));
    }

    function recautotag_addAllTags()
    {
        $action = "recautotag-add-all-tags";
        $this->verify_ajax_request($action);
        $this->recautotag_update_tags_batch(true);
    }

    function recautotag_delAllTags()
    {
        $action = "recautotag-del-all-tags";
        $this->verify_ajax_request($action);
        $this->recautotag_update_tags_batch(false);
    }
    static function recautotag_myPluginUninstall()
    {
        delete_option(self::DB_AUTOTAG);
    }
}

add_action('wp_ajax_recautotag-auto-tags', array($oAddTags, 'recautotag_autoTags'));
add_action(
    'wp_ajax_recautotag-add-all-tags',
    array($oAddTags, 'recautotag_addAllTags')
);
add_action(
    'wp_ajax_recautotag-del-all-tags',
    array($oAddTags, 'recautotag_delAllTags')
);

register_uninstall_hook(
    __FILE__, array('recautotag_addTags',
    'recautotag_myPluginUninstall')
);
