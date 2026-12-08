<?php

// Requires file of widget

require_once 'widget/text.php';
require_once 'widget/html.php';

// Add widget with sidebar to dashboard

function dashboard_info() {
	
	$current_user = wp_get_current_user();

// Register widger place at dashboard
		
	wp_add_dashboard_widget('dashboard_widget', __('Dashboard Info', 'dashboard-wiget'), 'dashboard_widget_function');{

// Widget for all users	
	
		function dashboard_widget_function() {
			if ( ! is_active_sidebar( 'Dashboard' ) ) {
				dynamic_sidebar( 'Dashboard' );
			}	
			else{ printf( esc_html( _n( 'There is no widget set for you', 'dashboard-wiget' )));}
		}
	}
		
// Widget for author		
		
	if ($current_user->roles[0]=='author' || $current_user->roles[0]=='administrator'){
	wp_add_dashboard_widget('dashboard_widget_author', __('Dashboard for Author', 'dashboard-wiget'), 'dashboard_widget_function_author');{
		function dashboard_widget_function_author() {
				if ( ! is_active_sidebar( 'Dashboard for Author' )){
                    dynamic_sidebar( 'Dashboard for Author' );                       
                }
                else{ printf( esc_html( _n( 'There is no widget set for you', 'dashboard-wiget' )));}
		}
	}
	}
	else{ return;}

// Widget for editor
	
	if ($current_user->roles[0]=='editor' || $current_user->roles[0]=='administrator'){
	wp_add_dashboard_widget('dashboard_widget_editor', __('Dashboard for Editor', 'dashboard-wiget'), 'dashboard_widget_function_editor');{
		function dashboard_widget_function_editor() {
				if ( ! is_active_sidebar( 'Dashboard for Editor' )){
                    dynamic_sidebar( 'Dashboard for Editor' );                       
                }
                else{ printf( esc_html( _n( 'There is no widget set for you', 'dashboard-wiget' )));}
		}
	}
	}
	else{ return;}
	
}
add_action( 'wp_dashboard_setup', 'dashboard_info' );

?>