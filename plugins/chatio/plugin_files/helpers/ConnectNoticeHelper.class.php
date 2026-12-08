<?php

require_once('ChatIoHelper.class.php');

class ConnectNoticeHelper extends ChatIoHelper
{
  public function render()
  {
    ?>
    <div class="notice notice-info" id="lc-connect-notice">
      <p>
        <?php _e('Please connect your chat.io account to start chatting with your customers.', 'chatio'); ?> <a href="admin.php?page=chatio_settings">
          <?php _e('Connect', 'chatio'); ?> &rarr;
        </a>
      </p>
    </div>
    <?php
  }
}