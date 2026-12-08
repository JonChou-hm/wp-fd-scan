<?php

require_once('ChatIoHelper.class.php');

class TrackingCodeHelper extends ChatIoHelper
{
	public function render()
	{
		if (ChatIo::get_instance()->is_installed())
		{
			$license_number = ChatIo::get_instance()->get_license_number();

			return <<<HTML
<script type="text/javascript">
	(function(c, h, a, t) {
		c[t]=c[t]||function(){(c[t].q=c[t].q||[]).push(arguments)};
		c[t].license = {$license_number};
		c[t].d=+new Date;

		var j = h.createElement(a); j.type = 'text/javascript'; j.async = true;
		j.src = 'https://cdn.chatio-static.com/widget/init/script.' + c[t].license + '.js';
		var s = h.getElementsByTagName(a)[0]; s.parentNode.insertBefore(j, s);
	})(window, document, 'script', '__chatio');
</script>
HTML;
		}

		return '';
	}
}