<?php

namespace OCMPulse;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Plugin {

	public function init() {
		( new Settings() )->init();
		( new Sdk() )->init();
		( new RestApi() )->init();
		( new Gutenberg() )->init();
		( new ClassicEditor() )->init();
	}
}
