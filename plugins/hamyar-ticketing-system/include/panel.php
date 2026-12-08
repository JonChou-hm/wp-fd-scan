<?php
//check access
if (!function_exists('is_admin')) {
	header('Status: 403 Forbidden');
	header('HTTP/1.1 403 Forbidden');
	exit();
}
?>
<style>#right {width: 29%;}#left {margin: 5px;margin-top: 0px;width: 70%;}</style>
<script type="text/javascript"> function hamyar_delete(x) { var r = confirm("<?php _e('Are you sure?','hts') ?>");if (r == true) {window.location = (location.href + '&hamyar_do=del&hamyar_id=' + x);}}</script>
<div id="icon-options-general" class="icon32"> <br />
</div>
<h2>
  <?php _e('Tickets','hts') ?>
</h2>
<div class="postbox-container" id="right">
  <div class="metabox-holder">
    <div class="meta-box-sortables">
      <div class="postbox">
      	<div class="handlediv"><br /></div>
        <h3 class="hndle"><span>
          <?php _e('Setting','hts') ?>
          </span></h3>
        <div class="inside"> <?php echo '<form action="" method="post">';
					echo '<p>' . __('Choose the page which has shortcode', 'hts'); ?>
          <select size='1'  name="hamyar_url">
            <?php $mypages = get_pages( array( 'child_of' => $post->ID, 'sort_column' => 'post_date', 'sort_order' => 'desc' ) ); foreach( $mypages as $page ) {if(!empty($page -> post_title)){ ?>
            <option value='<?php echo get_page_link($page -> ID); ?>' <?php $hamyar_now=get_permalink($page -> ID); if($hamyar_url==$hamyar_now) echo'selected="selected"' ?>><?php echo $page -> post_title; ?></option>
            <?php } } echo '</p>'; ?>
          </select>
          <p>
            <?php _e('Use jalali date?','hts') ?>
            <select size='1'  name="hamyar_date">
              <option <?php if($hamyar_date=='yes') echo'selected="selected"' ?> value='yes'>
              <?php _e('Yes','hts') ?>
              </option>
              <option <?php if($hamyar_date=='no') echo'selected="selected"' ?> value='no'>
              <?php _e('No','hts')?>
              </option>
            </select>
           </p>
            <p>
            <?php _e('Include jQuery?','hts') ?>
            <select size='1'  name="hamyar_jquery">
              <option <?php if($hamyar_jquery=='yes') echo'selected="selected"' ?> value='yes'>
              <?php _e('Yes','hts') ?>
              </option>
              <option <?php if($hamyar_jquery=='no') echo'selected="selected"' ?> value='no'>
              <?php _e('No','hts')?>
              </option>
            </select>
           </p>
            <?php echo '</p>'; echo '<p align="center"><input type="submit" name="Hamyar_Submit" class="button-primary" value="' . __('GO!', 'hts') . '"<hr/></form>'; ?> 
        </div>
      </div>
      <div class="postbox">
      	<div class="handlediv"><br /></div>
        <h3 class="hndle"><span>
          <?php _e('Hamyar news','hts') ?>
          </span></h3>
        <div class="inside">
          <?php hamyar_news() ?>
        </div>
      </div>
      <div class="postbox">
      	<div class="handlediv"><br /></div>
        <h3 class="hndle"><span>
          <?php _e('Links','hts') ?>
          </span></h3>
        <div class="inside">
          <ul>
            <li><a href="http://forum.hamyar.org/forum.php">
              <?php _e('Forum','hts') ?>
              </a></li>
            <li><a href="http://facebook.com/hamyar.org">
              <?php _e('Facebook','hts') ?>
              </a></li>
            <li><a href="http://hamyar.org/%DA%AF%D8%B2%D8%A7%D8%B1%D8%B4-%D8%A8%D8%A7%DA%AF/">
              <?php _e('Report bug','hts') ?>
              </a></li>
            <li><a href="http://donate.hamyar.org/">
              <?php _e('Donate Hamyar','hts') ?>
              </a></li>
          </ul>
        </div>
      </div>
    </div>
  </div>
</div>
<div class="postbox-container" id="left">
<div class="metabox-holder">
  <div class="meta-box-sortables">
    <div class="postbox">
    	<div class="handlediv"><br /></div>
      <h3 class="hndle"><span>
        <?php _e('Tickets','hts') ?> </span></h3>
      <div class="inside">
        <?php hamyar_admin_ticket() ?>
      </div>
    </div>
    
  </div>
</div>