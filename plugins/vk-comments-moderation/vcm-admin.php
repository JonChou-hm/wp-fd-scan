 <div id="all-content">
 <div id="left-content">
 <h2><?php echo __('Moderation Comments VKontakte','vk-comments-moderation'); ?></h2>
 <div id="vk_comments1"></div>
<script type="text/javascript">
window.onload = function () {
 VK.init({apiId: <?php $val = get_option('app_id'); echo trim($val) ?>, onlyWidgets: false});
 VK.Widgets.CommentsBrowse('vk_comments1', {width: "auto", limit: 50, mini: 0});
}
</script>
 </div>
 </div>


