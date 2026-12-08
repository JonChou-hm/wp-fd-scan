<?php

require_once('ChatIoHelper.class.php');

class UpdatedInstalledHelper extends ChatIoHelper
{
	public function render()
	{
		if (ChatIo::get_instance()->is_installed() && isset($_GET['installed']))
		{ ?>
<div class="updated installed_ok">
	<p>
		<?php _e('chat.io is now on your website!', 'chatio'); ?>
	</p>
	<span id="close_installed_ok" title="close" style="display: block;position: absolute;right: -5px;top: -5px;font-size: 10px;cursor: pointer;background: black;color: white;width: 12px;height: 12px;line-height: 10px;text-align: center;border-radius: 6px;">x</span>
</div>
		<?php }

		return '';
	}
}