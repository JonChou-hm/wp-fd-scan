<?php

	/**
	 *	Gourmand Pro Template
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand Pro
	 *  @since      Gourmand Pro 0.0.1
	 *  @version    0.0.1
	 */

	/**
	 *  Include Template Action
	 *  Before include templates from theme(s) directory
	 *  this action check and change the path if exists in plugin directory
	 */

	/*function zeon_template_include( $template )
	{
		$theme          = wp_get_theme();
		$pack           = $theme -> get( 'TextDomain' );
		$new_template   = apply_filters( 'zeon_template_include', $template );

		if( $new_template === $template ){

			$file = pathinfo( $template, PATHINFO_BASENAME );

			if ( file_exists( zeon_plugin_dir() . '/includes/' . $pack . '/' . $file ) ) {
				$new_template = zeon_plugin_dir() . '/includes/' . $pack . '/' . $file;
			}

			else if ( file_exists( zeon_plugin_dir() . '/includes/tempo/' . $file ) ) {
				$new_template = zeon_plugin_dir() . '/includes/tempo/' . $file;
			}
		}

		return $new_template;
	}

	add_filter( 'template_include', 'zeon_template_include' );*/

	if( !class_exists( 'gourmand_light_template' ) ){

		class gourmand_light_template
		{
			/**
			 *  Gourmand Load Custom Sections
			 */

			public static function load_sections( $template, $partial )
			{
				$sections 	= (array)gourmand_config::get( "{$template}-sections" );

				$slug		= str_replace( '-', '_', "{$template}_{$partial}" );

				$sections 	= apply_filters( "gourmand_template_load_sections_{$slug}", $sections );

				foreach( $sections as $section => $args ){
					gourmand_template::partial( "templates/{$partial}/sections/{$section}" );
				}
			}

			/**
			 *  Gourmand Locate Template
			 *  Before locate templates from theme(s) directory
			 *  check and change the path if exists in plugin directory
			 */

			public static function locate( $templates )
			{
				$located    = false;
				$theme      = wp_get_theme();
				$pack       = $theme -> get( 'TextDomain' );

				// Try to find a template file
				foreach ( (array)$templates as $template ) {

					// Continue if template is empty
					if ( empty( $template ) )
						continue;

					// Trim off any slashes from the template name
					$template   = ltrim( $template, '/' );
					$located    = apply_filters( 'gourmand_light_locate_template', $located, $template );

					if ( file_exists( $located ) )
						break;

					// Check child theme template from plugin directory
					if ( file_exists( gourmand_light::plugin_dir() . '/' . $template ) ) {
						$located = gourmand_light::plugin_dir() . '/' . $template;
						break;
					}
				}

				return $located;
			}

			public static function header( $located, $name = null )
			{
				do_action( 'get_header', $name ); // Core WordPress hook

				$templates = array();

				if ( $name )
					$templates[] = "header-{$name}.php";

				$templates[] = 'header.php';

				$located = self::locate( $templates );

				if ( $located )
					include( $located );

				return $located;
			}

			/**
			 *  Gourmand Light Filter Partial
			 *  Before get templates from theme(s) directory
			 *  get templates if exists in plugin directory
			 */

			public static function partial( $located, $slug, $name )
			{
				do_action( "get_template_part_{$slug}", $slug, $name );

				$templates = array();

				if ( $name )
					$templates[] = "{$slug}-{$name}.php";

				$templates[] = "{$slug}.php";

				$located = self::locate( $templates );

				if( $located )
					include( $located );

				return $located;
			}

			public static function sidebar( $name = null )
			{
				do_action( 'get_sidebar', $name ); // Core WordPress hook

				$templates = array();

				if ( $name )
					$templates[] = "sidebar-{$name}.php";

				$templates[] = 'sidebar.php';

				$located = self::locate( $templates );

				if ( $located )
					include( $located );

				return $located;
			}

			public static function footer( $located, $name = null )
			{
				do_action( 'get_footer', $name ); // Core WordPress hook

				$templates = array();

				if ( $name )
					$templates[] = "footer-{$name}.php";

				$templates[] = 'footer.php';

				$located = self::locate( $templates );

				if ( $located )
					include( $located );

				return $located;
			}
		}
	}
?>
