<?php

require_once('ChatIoHelper.class.php');

class SettingsHelper extends ChatIoHelper
{
	public function render()
	{
?>
	<?php
		ChatIo::get_instance()->get_helper('UpdatedInstalled');
	?>
	<div class="row chatio_container">
		<!--begin column left -->
		<div class="column">
			<div id="chatio">

				<div id="chatio_logo">
					<img class="logo" style="height: 200px;" src="<?php echo ChatIo::get_instance()->get_plugin_url(); ?>images/logo-chatio.svg" alt="chat.io">
				</div>
				<span class="logo-text-span"> <img class="logo-text" src="<?php echo ChatIo::get_instance()->get_plugin_url(); ?>images/logo-chatio-text.svg" alt="chat.io"> &nbsp;&nbsp;for Wordpress</span>
				<div class="clear"></div> 

				<?php
				ChatIo::get_instance()->get_helper('ChangesSaved');
				ChatIo::get_instance()->get_helper('TrackingCodeInfo');
				?>
				<?php if (ChatIo::get_instance()->is_installed() == false) { ?>
					<!-- begin - sign in with chat.io -->
					<div class="container">
						<button id="logout" onclick="javascript:false">Logout</button>
						<iframe id="login-with-chatio" src="https://www.chat.io/integrate/sign-in-with-chatio/" > </iframe>
							<p class="create-one"><span class="or"><?php _e('or', 'chatio'); ?></span><a href="https://www.chat.io/?utm_source=wordpress.org&utm_medium=integration&utm_campaign=wordpress_plugin" target="_blank">
									<?php _e('create an account', 'chatio'); ?>
                                </a>
                            </p>
					</div>
					<!-- end - sign in with chat.io -->
				<?php } else { ?>
					<div class="button-container">
						<p class="button button-primary save">
							<a href="https://app.chat.io?utm_source=wordpress.org&utm_medium=integration&utm_campaign=wordpress_plugin" target="_blank"><?php _e('Open web application', 'chatio'); ?></a>
						</p>
					</div>
				<?php } ?>

				<!-- begin - already have an account, show disconnect button -->
				<?php if (ChatIo::get_instance()->is_installed()) { ?>
					<iframe id="login-with-chatio" class="installed" src="https://www.chat.io/integrate/sign-in-with-chatio/"> </iframe>
					<p id="chatio_reset_settings"><?php _e('Something went wrong?', 'chatio'); ?> <a href="#" onclick="return false;" >
                            <?php _e('Disconect your account.', 'chatio'); ?>
                        </a>
                    </p>
				<?php } ?>
				<!-- end - already have an account -->
			</div>
		</div>
		<!--end column left -->
		<!--begin column right -->
		<div class="column">
			<?php if (ChatIo::get_instance()->is_installed()) { ?>
				<div class="installed_plugin">
					<img class="column-right-apps" src="<?php echo ChatIo::get_instance()->get_plugin_url(); ?>images/feature-apps.png" alt="chat.io">
					<p>
						<?php _e('Check out our apps for', 'chatio'); ?> <br /><a href="https://www.chat.io/features/?utm_source=wordpress.org&utm_medium=integration&utm_campaign=wordpress_plugin#applications" target="_blank"><?php _e('desktop or mobile!', 'chatio'); ?></a>
					</p>
				</div>
			<?php } else { ?>
				<img class="column-right-showcase" style="width: 100%;" src="<?php echo ChatIo::get_instance()->get_plugin_url(); ?>images/intro-bg.png" alt="chat.io">
			<?php } ?>
		</div>
		<!--end column right -->
		<div class="clear"></div>
	</div>
<?php
	}
}