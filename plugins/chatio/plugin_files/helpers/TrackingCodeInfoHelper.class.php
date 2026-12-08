<?php

require_once('ChatIoHelper.class.php');

class TrackingCodeInfoHelper extends ChatIoHelper
{
	public function render()
	{
		$info = "";
		if (ChatIo::get_instance()->is_installed())
		{
			$login = ChatIo::get_instance()->get_login(); ?>
<div class="installed_ok">
<p>
	<?php _e('Currently you are using your', 'chatio'); ?> <span class="login"><?php echo $login; ?></span> <?php _e('chat.io account.', 'chatio'); ?>
</p>
</div>
		<?php }

		return $info;
	}
}