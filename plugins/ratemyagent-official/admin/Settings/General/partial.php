<?php defined( 'ABSPATH' ) || exit; ?>
<div class="wrap">
	<header class="rma-page-header">
		<h1>
			<span class="rma-page-header-logo"><?php esc_html_e('RateMyAgent', 'ratemyagent-official') ?></span>
			<span class="rma-page-header-text"><?php esc_html_e('WordPress tools', 'ratemyagent-official') ?> </span>
		</h1>
	</header>
	<nav class="nav-tab-wrapper">

		<a href="<?php echo esc_attr(wp_nonce_url(admin_url('admin.php?page=' . $page ), $nonce_key)); ?>"
			class="nav-tab 
            <?php
            if ($tab === null) :
				?>
                nav-tab-active<?php endif; ?>"><?php esc_html_e('Settings', 'ratemyagent-official') ?></a>
		<a href="<?php echo esc_attr(wp_nonce_url(admin_url('admin.php?page=' . $page . '&tab=advanced'), $nonce_key)); ?>"
			class="nav-tab 
            <?php
            if ($tab === 'advanced') :
				?>
                nav-tab-active<?php endif; ?>"><?php esc_html_e('Advanced Settings', 'ratemyagent-official') ?></a>
	</nav>
	<div class="tab-content">
		<h1> <?php esc_attr($page) ?></h1>
		<?php echo wp_kses($content, \Rma\Helpers\TemplateHelpers::allowed_html()) ?>
	</div>
</div>
