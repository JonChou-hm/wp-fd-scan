<?php

namespace Neuroon\Connector\Connect;

use Neuroon\Connector\Admin\Admin;
use Neuroon\Connector\Admin\Menu;

defined( 'ABSPATH' ) || exit;

final class Outcome {
	public static function finish( array $notice ): void {
		set_transient( Admin::NOTICE, $notice, 45 );
		wp_safe_redirect( Menu::gem_url( Menu::PARENT ), 303 );
		exit;
	}
}
