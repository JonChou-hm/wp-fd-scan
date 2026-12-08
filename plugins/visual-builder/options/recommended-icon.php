<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																  Metrizeicon
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////	 
 if ( !function_exists ( "vb_recommended_icon" )){

add_filter( 'vb_icon_recommended','vb_recommended_icon');
function vb_recommended_icon($recommended) {
	/*************************************************************************************************************************************************************************
																				Menu
	**************************************************************************************************************************************************************************/
	$menu =[];
	$menu_array =[];
 
	for ($i = 1; $i <= 32; $i++) {
		 
		$icon = ($i<= 6)? 'vbicon':'vbex-1';
 
		$menu_array["{$icon}-menu-{$i}"] = 'Menu '. $i;
 		 
	}
	
		/* bootstrap - bo20 */
		$menu_array["vbbo-20-list"] = 'List';
		$menu_array["vbbo-20-list-check"] = 'List Check';
		$menu_array["vbbo-20-list-nested"] = 'List Nested';
		$menu_array["vbbo-20-list-ol"] = 'List Ol';
		$menu_array["vbbo-20-list-stars"] = 'List Stars';
		$menu_array["vbbo-20-list-task"] = 'List Task';
		$menu_array["vbbo-20-list-ul"] = 'List Ul';
		$menu_array["vbbo-20-menu-app"] = 'Menu App';
		$menu_array["vbbo-20-menu-app-fill"] = 'Menu App Fill';
		$menu_array["vbbo-20-menu-button"] = 'Menu Button';
		$menu_array["vbbo-20-menu-button-fill"] = 'Menu Button Fill';
		$menu_array["vbbo-20-menu-button-wide"] = 'Menu Button Wide';
		$menu_array["vbbo-20-menu-button-wide-fill"] = 'Menu Button Wide Fill';
		$menu_array["vbbo-20-menu-down"] = 'Menu Down';
		$menu_array["vbbo-20-menu-up"] = 'Menu Up';
		/* bootstrap - bo21 */
		$menu_array["vbbo-21-music-note-list"] = 'Music Note List';
		/* bootstrap - bo30 */
		$menu_array["vbbo-30-view-list"] = 'View List';
		/* flaticon - fi2 */
		$menu_array["vbfl-2-list"] = 'List';
		$menu_array["vbfl-2-menu"] = 'Menu';
		$menu_array["vbfl-2-menu-1"] = 'Menu 1';
		$menu_array["vbfl-2-menu-3"] = 'Menu 3';
		/* flaticon - fi20 */
		$menu_array["vbfl-20-menu"] = 'Menu';
		$menu_array["vbfl-20-menu-1"] = 'Menu 1';
		$menu_array["vbfl-20-menu-3"] = 'Menu 3';
		$menu_array["vbfl-20-menu-4"] = 'Menu 4';
		/* flaticon - fi42 */
		$menu_array["vbfl-42-list"] = 'List';
		$menu_array["vbfl-42-menu"] = 'Menu';
		/* fontawesome - fa2 */
		$menu_array["vbfo-2-list"] = 'List';
		$menu_array["vbfo-2-list-alt"] = 'List Alt';
		/* fontawesome - fa7 */
		$menu_array["vbfo-7-bars"] = 'Bars';
		$menu_array["vbfo-7-navicon"] = 'Navicon';
		/* lucide - lu36 */
		$menu_array["vblu-36-clipboard-list"] = 'Clipboard List';
		/* lucide - lu70 */
		$menu_array["vblu-70-hamburger"] = 'Hamburger';
		/* lucide - lu78 */
		$menu_array["vblu-78-list-indent-decrease"] = 'List Indent Decrease';
		$menu_array["vblu-78-list-indent-increase"] = 'List Indent Increase';
		/* lucide - lu85 */
		$menu_array["vblu-85-list-chevrons-up-down"] = 'List Chevrons Up Down';
		$menu_array["vblu-85-list-clock"] = 'List Clock';
		$menu_array["vblu-85-list-collapse"] = 'List Collapse';
		$menu_array["vblu-85-list-end"] = 'List End';
		$menu_array["vblu-85-list-filter"] = 'List Filter';
		$menu_array["vblu-85-list-filter-plus"] = 'List Filter Plus';
		$menu_array["vblu-85-list-minus"] = 'List Minus';
		$menu_array["vblu-85-list-music"] = 'List Music';
		$menu_array["vblu-85-list-ordered"] = 'List Ordered';
		$menu_array["vblu-85-list-plus"] = 'List Plus';
		$menu_array["vblu-85-list-restart"] = 'List Restart';
		$menu_array["vblu-85-list-sort-ascending"] = 'List Sort Ascending';
		$menu_array["vblu-85-list-sort-descending"] = 'List Sort Descending';
		$menu_array["vblu-85-list-start"] = 'List Start';
		$menu_array["vblu-85-list-todo"] = 'List Todo';
		$menu_array["vblu-85-list-tree"] = 'List Tree';
		$menu_array["vblu-85-list-video"] = 'List Video';
		$menu_array["vblu-85-list-x"] = 'List X';
		/* lucide - lu90 */
		$menu_array["vblu-90-menu"] = 'Menu';
		$menu_array["vblu-90-menu-square"] = 'Menu Square';
		$menu_array["vblu-90-square-menu"] = 'Square Menu';
		/* phosphor - pht39 */
		$menu_array["vbpht-39-hamburger"] = 'Hamburger';
		/* remixicon - re17 */
		$menu_array["vbre-17-file-list-2-fill"] = 'File List 2 Fill';
		$menu_array["vbre-17-file-list-2-line"] = 'File List 2 Line';
		$menu_array["vbre-17-file-list-3-fill"] = 'File List 3 Fill';
		$menu_array["vbre-17-file-list-3-line"] = 'File List 3 Line';
		$menu_array["vbre-17-file-list-fill"] = 'File List Fill';
		$menu_array["vbre-17-file-list-line"] = 'File List Line';
		/* remixicon - re30 */
		$menu_array["vbre-30-menu-3-fill"] = 'Menu 3 Fill';
		$menu_array["vbre-30-menu-3-line"] = 'Menu 3 Line';
		$menu_array["vbre-30-menu-4-fill"] = 'Menu 4 Fill';
		$menu_array["vbre-30-menu-4-line"] = 'Menu 4 Line';
		$menu_array["vbre-30-menu-5-fill"] = 'Menu 5 Fill';
		$menu_array["vbre-30-menu-5-line"] = 'Menu 5 Line';
		$menu_array["vbre-30-menu-add-fill"] = 'Menu Add Fill';
		$menu_array["vbre-30-menu-add-line"] = 'Menu Add Line';
		$menu_array["vbre-30-menu-fill"] = 'Menu Fill';
		$menu_array["vbre-30-menu-fold-fill"] = 'Menu Fold Fill';
		$menu_array["vbre-30-menu-fold-line"] = 'Menu Fold Line';
		$menu_array["vbre-30-menu-line"] = 'Menu Line';
		$menu_array["vbre-30-menu-unfold-fill"] = 'Menu Unfold Fill';
		$menu_array["vbre-30-menu-unfold-line"] = 'Menu Unfold Line';
		/* remixicon - re35 */
		$menu_array["vbre-35-play-list-2-fill"] = 'Play List 2 Fill';
		$menu_array["vbre-35-play-list-2-line"] = 'Play List 2 Line';
		$menu_array["vbre-35-play-list-add-fill"] = 'Play List Add Fill';
		$menu_array["vbre-35-play-list-add-line"] = 'Play List Add Line';
		$menu_array["vbre-35-play-list-fill"] = 'Play List Fill';
		$menu_array["vbre-35-play-list-line"] = 'Play List Line';
		/* remixicon - re59 */
		$menu_array["vbre-59-list-check-3"] = 'List Check 3';
		$menu_array["vbre-59-list-indefinite"] = 'List Indefinite';
		$menu_array["vbre-59-list-ordered-2"] = 'List Ordered 2';
		$menu_array["vbre-59-list-radio"] = 'List Radio';
		/* remixicon - re69 */
		$menu_array["vbre-69-menu-fold-2-fill"] = 'Menu Fold 2 Fill';
		$menu_array["vbre-69-menu-fold-2-line"] = 'Menu Fold 2 Line';
		$menu_array["vbre-69-menu-fold-3-fill"] = 'Menu Fold 3 Fill';
		$menu_array["vbre-69-menu-fold-3-line"] = 'Menu Fold 3 Line';
		$menu_array["vbre-69-menu-fold-4-fill"] = 'Menu Fold 4 Fill';
		$menu_array["vbre-69-menu-fold-4-line"] = 'Menu Fold 4 Line';
		$menu_array["vbre-69-menu-unfold-2-fill"] = 'Menu Unfold 2 Fill';
		$menu_array["vbre-69-menu-unfold-2-line"] = 'Menu Unfold 2 Line';
		$menu_array["vbre-69-menu-unfold-3-fill"] = 'Menu Unfold 3 Fill';
		$menu_array["vbre-69-menu-unfold-3-line"] = 'Menu Unfold 3 Line';
		$menu_array["vbre-69-menu-unfold-4-fill"] = 'Menu Unfold 4 Fill';
		$menu_array["vbre-69-menu-unfold-4-line"] = 'Menu Unfold 4 Line';
		/* tabler - vbtad-2 */
		$menu_array["vbtad-2-list"] = 'List';
		$menu_array["vbtad-2-list-check"] = 'List Check';
		$menu_array["vbtad-2-list-details"] = 'List Details';
		$menu_array["vbtad-2-list-letters"] = 'List Letters';
		$menu_array["vbtad-2-list-numbers"] = 'List Numbers';
		$menu_array["vbtad-2-list-tree"] = 'List Tree';
		/* tabler - tia6 */
		$menu_array["vbtaa-6-antenna-bars-1"] = 'Antenna Bars 1';
		$menu_array["vbtaa-6-antenna-bars-2"] = 'Antenna Bars 2';
		$menu_array["vbtaa-6-antenna-bars-3"] = 'Antenna Bars 3';
		$menu_array["vbtaa-6-antenna-bars-4"] = 'Antenna Bars 4';
		$menu_array["vbtaa-6-antenna-bars-5"] = 'Antenna Bars 5';
		$menu_array["vbtaa-6-antenna-bars-off"] = 'Antenna Bars Off';
		/* tabler - tif11 */
		$menu_array["vbtaf-11-clipboard-list"] = 'Clipboard List';
		/* tabler - vbtad-12 */
		$menu_array["vbtad-12-menu"] = 'Menu';
		$menu_array["vbtad-12-menu-3"] = 'Menu 3';
		$menu_array["vbtad-12-menu-4"] = 'Menu 4';
		$menu_array["vbtad-12-menu-deep"] = 'Menu Deep';
		$menu_array["vbtad-12-menu-order"] = 'Menu Order';
		/* tabler - tif20 */
		$menu_array["vbtaf-20-list"] = 'List';
		$menu_array["vbtaf-20-list-check"] = 'List Check';
		$menu_array["vbtaf-20-list-details"] = 'List Details';
		/* tabler - tib22 */
		$menu_array["vbtab-22-checkup-list"] = 'Checkup List';
		/* typcn - ty17 */
		$menu_array["vbty-17-th-list"] = 'Th List';
		$menu_array["vbty-17-th-list-outline"] = 'Th List Outline';
		$menu_array["vbty-17-th-menu"] = 'Th Menu';
		$menu_array["vbty-17-th-menu-outline"] = 'Th Menu Outline';
	$menu[__('Menu','visual-builder')]=$menu_array;
	/*************************************************************************************************************************************************************************
																				Category
	**************************************************************************************************************************************************************************/ 
	$category =[];	
	$category_array =[];	
	for ($i = 1; $i <=34; $i++) {
		$icon = ($i<= 4)? 'vbicon':'vbex-2';
		$category_array["{$icon}-category-{$i}"] =  'Category '. $i;
 	}
		/* bootstrap - bo16 */
		$category_array["vbbo-16-grid-1x2"] = 'Grid 1x2';
		$category_array["vbbo-16-grid-1x2-fill"] = 'Grid 1x2 Fill';
		$category_array["vbbo-16-grid-3x2-gap-fill"] = 'Grid 3x2 Gap Fill';
		/* bootstrap - bo17 */
		$category_array["vbbo-17-grid"] = 'Grid';
		$category_array["vbbo-17-grid-3x2"] = 'Grid 3x2';
		$category_array["vbbo-17-grid-3x2-gap"] = 'Grid 3x2 Gap';
		$category_array["vbbo-17-grid-3x3"] = 'Grid 3x3';
		$category_array["vbbo-17-grid-3x3-gap"] = 'Grid 3x3 Gap';
		$category_array["vbbo-17-grid-3x3-gap-fill"] = 'Grid 3x3 Gap Fill';
		$category_array["vbbo-17-grid-fill"] = 'Grid Fill';
		/* lucide - lu69 */
		$category_array["vblu-69-grid"] = 'Grid';
		$category_array["vblu-69-grid-2-x-2"] = 'Grid 2 X 2';
		$category_array["vblu-69-grid-2-x-2-check"] = 'Grid 2 X 2 Check';
		$category_array["vblu-69-grid-2-x-2-plus"] = 'Grid 2 X 2 Plus';
		$category_array["vblu-69-grid-2-x-2-x"] = 'Grid 2 X 2 X';
		$category_array["vblu-69-grid-2x2"] = 'Grid 2x2';
		$category_array["vblu-69-grid-2x2-check"] = 'Grid 2x2 Check';
		$category_array["vblu-69-grid-2x2-plus"] = 'Grid 2x2 Plus';
		$category_array["vblu-69-grid-2x2-x"] = 'Grid 2x2 X';
		$category_array["vblu-69-grid-3-x-3"] = 'Grid 3 X 3';
		$category_array["vblu-69-grid-3x2"] = 'Grid 3x2';
		$category_array["vblu-69-grid-3x3"] = 'Grid 3x3';
		/* lucide - lu82 */
		$category_array["vblu-82-layout-grid"] = 'Layout Grid';
		$category_array["vblu-82-layout-grid-circles"] = 'Layout Grid Circles';
		/* phosphor - phf32 */
		$category_array["vbphf-32-grid-four"] = 'Grid Four';
		$category_array["vbphf-32-grid-nine"] = 'Grid Nine';
		/* remixicon - re3 */
		$category_array["vbre-3-apps-2-fill"] = 'Apps 2 Fill';
		$category_array["vbre-3-apps-2-line"] = 'Apps 2 Line';
		$category_array["vbre-3-apps-fill"] = 'Apps Fill';
		$category_array["vbre-3-apps-line"] = 'Apps Line';
		/* remixicon - re67 */
		$category_array["vbre-67-apps-2-add-fill"] = 'Apps 2 Add Fill';
		$category_array["vbre-67-apps-2-add-line"] = 'Apps 2 Add Line';
		/* remixicon - re74 */
		$category_array["vbre-74-apps-2-ai-fill"] = 'Apps 2 Ai Fill';
		$category_array["vbre-74-apps-2-ai-line"] = 'Apps 2 Ai Line';
		/* remixicon - re77 */
		$category_array["vbre-77-apps-ai-fill"] = 'Apps Ai Fill';
		$category_array["vbre-77-apps-ai-line"] = 'Apps Ai Line';
		/* tabler - tia7 */
		$category_array["vbtaa-7-apps"] = 'Apps';
		$category_array["vbtaa-7-apps-off"] = 'Apps Off';
		/* tabler - tif8 */
		$category_array["vbtaf-8-category"] = 'Category';
		/* tabler - tif9 */
		$category_array["vbtaf-9-chart-grid-dots"] = 'Chart Grid Dots';
		/* tabler - tib19 */
		$category_array["vbtab-19-category"] = 'Category';
		$category_array["vbtab-19-category-2"] = 'Category 2';
		$category_array["vbtab-19-category-minus"] = 'Category Minus';
		$category_array["vbtab-19-category-plus"] = 'Category Plus';
		/* tabler - tib21 */
		$category_array["vbtab-21-chart-grid-dots"] = 'Chart Grid Dots';
		/* tabler - tic30 */
		$category_array["vbtac-30-grid-3x3"] = 'Grid 3x3';
		$category_array["vbtac-30-grid-4x4"] = 'Grid 4x4';
		$category_array["vbtac-30-grid-dots"] = 'Grid Dots';
		$category_array["vbtac-30-grid-goldenratio"] = 'Grid Goldenratio';
		$category_array["vbtac-30-grid-pattern"] = 'Grid Pattern';
		$category_array["vbtac-30-grid-scan"] = 'Grid Scan';
		/* tabler - tic47 */
		$category_array["vbtac-47-layout-grid"] = 'Layout Grid';
		$category_array["vbtac-47-layout-grid-add"] = 'Layout Grid Add';
		$category_array["vbtac-47-layout-grid-remove"] = 'Layout Grid Remove';
		/* vbicon - vbicon */
		$category_array["vbicon-meta-category-1"] = 'Category 1';
		$category_array["vbicon-meta-category-2"] = 'Category 2';
	$category[__('Category','visual-builder')]=$category_array;

	/*************************************************************************************************************************************************************************
																				Login
	**************************************************************************************************************************************************************************/ 
	$login =[];
	$login_array =[];	
	for ($i = 1; $i <=32; $i++) {
		$icon = ($i<= 5)? 'vbicon':'vbex-3';
		$login_array["{$icon}-login-{$i}"] =  'Login '. $i;
 	}
		/* bootstrap - bo47 */
		$login_array["vbbo-47-sign-do-not-enter"] = 'Sign Do Not Enter';
		$login_array["vbbo-47-sign-do-not-enter-fill"] = 'Sign Do Not Enter Fill';
		/* flaticon - fi49 */
		$login_array["vbfl-49-login"] = 'Login';
		/* fontawesome - fa5 */
		$login_array["vbfo-5-sign-in"] = 'Sign In';
		$login_array["vbfo-5-sign-out"] = 'Sign Out';
		/* lucide - lu87 */
		$login_array["vblu-87-log-in"] = 'Log In';
		$login_array["vblu-87-log-out"] = 'Log Out';
		/* lucide - lu130 */
		$login_array["vblu-130-square-arrow-right-enter"] = 'Square Arrow Right Enter';
		/* remixicon - re28 */
		$login_array["vbre-28-login-box-fill"] = 'Login Box Fill';
		$login_array["vbre-28-login-box-line"] = 'Login Box Line';
		$login_array["vbre-28-login-circle-fill"] = 'Login Circle Fill';
		$login_array["vbre-28-login-circle-line"] = 'Login Circle Line';
		$login_array["vbre-28-logout-box-fill"] = 'Logout Box Fill';
		$login_array["vbre-28-logout-box-line"] = 'Logout Box Line';
		$login_array["vbre-28-logout-box-r-fill"] = 'Logout Box R Fill';
		$login_array["vbre-28-logout-box-r-line"] = 'Logout Box R Line';
		$login_array["vbre-28-logout-circle-fill"] = 'Logout Circle Fill';
		$login_array["vbre-28-logout-circle-line"] = 'Logout Circle Line';
		$login_array["vbre-28-logout-circle-r-fill"] = 'Logout Circle R Fill';
		$login_array["vbre-28-logout-circle-r-line"] = 'Logout Circle R Line';
		/* tabler - vbtad-5 */
		$login_array["vbtad-5-login"] = 'Login';
		$login_array["vbtad-5-login-2"] = 'Login 2';
		$login_array["vbtad-5-logout"] = 'Logout';
		$login_array["vbtad-5-logout-2"] = 'Logout 2';
		/* tabler - tic9 */
		$login_array["vbtac-9-door-enter"] = 'Door Enter';
	$login[__('Login','visual-builder')]=$login_array;
	/*************************************************************************************************************************************************************************
																				account
	**************************************************************************************************************************************************************************/ 
	$account =[];
	$account_array =[];		
	for ($i = 1; $i <=40; $i++) {
		$icon = ($i<= 6)? 'vbicon':'vbex-4';
		$account_array["{$icon}-account-{$i}"] = 'Account '. $i;
	}
		/* bootstrap - bo22 */
		$account_array["vbbo-22-person-bounding-box"] = 'Person Bounding Box';
		$account_array["vbbo-22-person-check"] = 'Person Check';
		$account_array["vbbo-22-person-check-fill"] = 'Person Check Fill';
		$account_array["vbbo-22-person-circle"] = 'Person Circle';
		$account_array["vbbo-22-person-dash"] = 'Person Dash';
		$account_array["vbbo-22-person-dash-fill"] = 'Person Dash Fill';
		$account_array["vbbo-22-person-fill"] = 'Person Fill';
		$account_array["vbbo-22-person-lines-fill"] = 'Person Lines Fill';
		$account_array["vbbo-22-person-plus"] = 'Person Plus';
		$account_array["vbbo-22-person-plus-fill"] = 'Person Plus Fill';
		$account_array["vbbo-22-person-square"] = 'Person Square';
		$account_array["vbbo-22-person-x-fill"] = 'Person X Fill';
		/* bootstrap - bo34 */
		$account_array["vbbo-34-person-rolodex"] = 'Person Rolodex';
		$account_array["vbbo-34-person-video"] = 'Person Video';
		$account_array["vbbo-34-person-video2"] = 'Person Video2';
		$account_array["vbbo-34-person-video3"] = 'Person Video3';
		$account_array["vbbo-34-person-workspace"] = 'Person Workspace';
		/* bootstrap - bo49 */
		$account_array["vbbo-49-person-add"] = 'Person Add';
		$account_array["vbbo-49-person-down"] = 'Person Down';
		$account_array["vbbo-49-person-exclamation"] = 'Person Exclamation';
		$account_array["vbbo-49-person-fill-add"] = 'Person Fill Add';
		$account_array["vbbo-49-person-fill-check"] = 'Person Fill Check';
		$account_array["vbbo-49-person-fill-dash"] = 'Person Fill Dash';
		$account_array["vbbo-49-person-fill-down"] = 'Person Fill Down';
		$account_array["vbbo-49-person-fill-exclamation"] = 'Person Fill Exclamation';
		$account_array["vbbo-49-person-fill-gear"] = 'Person Fill Gear';
		$account_array["vbbo-49-person-fill-slash"] = 'Person Fill Slash';
		$account_array["vbbo-49-person-fill-up"] = 'Person Fill Up';
		$account_array["vbbo-49-person-fill-x"] = 'Person Fill X';
		$account_array["vbbo-49-person-gear"] = 'Person Gear';
		$account_array["vbbo-49-person-slash"] = 'Person Slash';
		$account_array["vbbo-49-person-up"] = 'Person Up';
		/* bootstrap - bo54 */
		$account_array["vbbo-54-person-arms-up"] = 'Person Arms Up';
		$account_array["vbbo-54-person-raised-hand"] = 'Person Raised Hand';
		$account_array["vbbo-54-person-standing"] = 'Person Standing';
		$account_array["vbbo-54-person-standing-dress"] = 'Person Standing Dress';
		$account_array["vbbo-54-person-walking"] = 'Person Walking';
		$account_array["vbbo-54-person-wheelchair"] = 'Person Wheelchair';
		/* flaticon - fi30 */
		$account_array["vbfl-30-user"] = 'User';
		$account_array["vbfl-30-user-1"] = 'User 1';
		$account_array["vbfl-30-user-2"] = 'User 2';
		$account_array["vbfl-30-user-3"] = 'User 3';
		$account_array["vbfl-30-user-4"] = 'User 4';
		/* flaticon - fi31 */
		$account_array["vbfl-31-user-5"] = 'User 5';
		$account_array["vbfl-31-user-6"] = 'User 6';
		$account_array["vbfl-31-user-7"] = 'User 7';
		$account_array["vbfl-31-users"] = 'Users';
		$account_array["vbfl-31-users-1"] = 'Users 1';
		/* flaticon - fi45 */
		$account_array["vbfl-45-avatar"] = 'Avatar';
		$account_array["vbfl-45-avatar-1"] = 'Avatar 1';
		$account_array["vbfl-45-user"] = 'User';
		$account_array["vbfl-45-user-1"] = 'User 1';
		/* fontawesome - fa24 */
		$account_array["vbfo-24-user-plus"] = 'User Plus';
		$account_array["vbfo-24-user-times"] = 'User Times';
		/* lucide - lu19 */
		$account_array["vblu-19-book-user"] = 'Book User';
		/* lucide - lu35 */
		$account_array["vblu-35-circle-user"] = 'Circle User';
		$account_array["vblu-35-circle-user-round"] = 'Circle User Round';
		$account_array["vblu-35-user-circle"] = 'User Circle';
		$account_array["vblu-35-user-circle-2"] = 'User Circle 2';
		/* lucide - lu42 */
		$account_array["vblu-42-contact"] = 'Contact';
		$account_array["vblu-42-contact-2"] = 'Contact 2';
		$account_array["vblu-42-contact-round"] = 'Contact Round';
		/* lucide - lu57 */
		$account_array["vblu-57-file-user"] = 'File User';
		/* lucide - lu63 */
		$account_array["vblu-63-folder-user"] = 'Folder User';
		$account_array["vblu-63-folder-users"] = 'Folder Users';
		/* lucide - lu132 */
		$account_array["vblu-132-square-user"] = 'Square User';
		$account_array["vblu-132-square-user-round"] = 'Square User Round';
		$account_array["vblu-132-user-square"] = 'User Square';
		$account_array["vblu-132-user-square-2"] = 'User Square 2';
		/* lucide - lu146 */
		$account_array["vblu-146-user-2"] = 'User 2';
		$account_array["vblu-146-user-check"] = 'User Check';
		$account_array["vblu-146-user-check-2"] = 'User Check 2';
		$account_array["vblu-146-user-cog"] = 'User Cog';
		$account_array["vblu-146-user-cog-2"] = 'User Cog 2';
		$account_array["vblu-146-user-round"] = 'User Round';
		$account_array["vblu-146-user-round-check"] = 'User Round Check';
		$account_array["vblu-146-user-round-cog"] = 'User Round Cog';
		/* lucide - lu147 */
		$account_array["vblu-147-user-group"] = 'User Group';
		$account_array["vblu-147-user-key"] = 'User Key';
		$account_array["vblu-147-user-minus"] = 'User Minus';
		$account_array["vblu-147-user-minus-2"] = 'User Minus 2';
		$account_array["vblu-147-user-pen"] = 'User Pen';
		$account_array["vblu-147-user-plus"] = 'User Plus';
		$account_array["vblu-147-user-plus-2"] = 'User Plus 2';
		$account_array["vblu-147-user-round-arrow-left"] = 'User Round Arrow Left';
		$account_array["vblu-147-user-round-group"] = 'User Round Group';
		$account_array["vblu-147-user-round-key"] = 'User Round Key';
		$account_array["vblu-147-user-round-minus"] = 'User Round Minus';
		$account_array["vblu-147-user-round-pen"] = 'User Round Pen';
		$account_array["vblu-147-user-round-plus"] = 'User Round Plus';
		/* lucide - lu148 */
		$account_array["vblu-148-user"] = 'User';
		$account_array["vblu-148-user-round-search"] = 'User Round Search';
		$account_array["vblu-148-user-round-star"] = 'User Round Star';
		$account_array["vblu-148-user-round-x"] = 'User Round X';
		$account_array["vblu-148-user-search"] = 'User Search';
		$account_array["vblu-148-user-star"] = 'User Star';
		$account_array["vblu-148-user-x"] = 'User X';
		$account_array["vblu-148-user-x-2"] = 'User X 2';
		$account_array["vblu-148-users-2"] = 'Users 2';
		$account_array["vblu-148-users-collaboration"] = 'Users Collaboration';
		$account_array["vblu-148-users-round"] = 'Users Round';
		/* lucide - lu149 */
		$account_array["vblu-149-users"] = 'Users';
		$account_array["vblu-149-users-round-collaboration"] = 'Users Round Collaboration';
		/* metrizeicon - me3 */
		$account_array["vbme-3-user"] = 'User';
		$account_array["vbme-3-user-add"] = 'User Add';
		$account_array["vbme-3-user-ban"] = 'User Ban';
		$account_array["vbme-3-user-remove"] = 'User Remove';
		/* phosphor - phf12 */
		$account_array["vbphf-12-car-profile"] = 'Car Profile';
		/* phosphor - phf15 */
		$account_array["vbphf-15-clock-user"] = 'Clock User';
		/* phosphor - pht18 */
		$account_array["vbpht-18-clock-user"] = 'Clock User';
		/* phosphor - phf42 */
		$account_array["vbphf-42-not-member-of"] = 'Not Member Of';
		/* phosphor - phf46 */
		$account_array["vbphf-46-person"] = 'Person';
		$account_array["vbphf-46-person-arms-spread"] = 'Person Arms Spread';
		$account_array["vbphf-46-person-simple"] = 'Person Simple';
		$account_array["vbphf-46-person-simple-bike"] = 'Person Simple Bike';
		$account_array["vbphf-46-person-simple-circle"] = 'Person Simple Circle';
		$account_array["vbphf-46-person-simple-hike"] = 'Person Simple Hike';
		$account_array["vbphf-46-person-simple-run"] = 'Person Simple Run';
		$account_array["vbphf-46-person-simple-ski"] = 'Person Simple Ski';
		$account_array["vbphf-46-person-simple-snowboard"] = 'Person Simple Snowboard';
		$account_array["vbphf-46-person-simple-swim"] = 'Person Simple Swim';
		$account_array["vbphf-46-person-simple-tai-chi"] = 'Person Simple Tai Chi';
		/* phosphor - pht52 */
		$account_array["vbpht-52-not-member-of"] = 'Not Member Of';
		/* phosphor - pht57 */
		$account_array["vbpht-57-person"] = 'Person';
		$account_array["vbpht-57-person-arms-spread"] = 'Person Arms Spread';
		$account_array["vbpht-57-person-simple"] = 'Person Simple';
		$account_array["vbpht-57-person-simple-bike"] = 'Person Simple Bike';
		$account_array["vbpht-57-person-simple-circle"] = 'Person Simple Circle';
		$account_array["vbpht-57-person-simple-hike"] = 'Person Simple Hike';
		$account_array["vbpht-57-person-simple-run"] = 'Person Simple Run';
		$account_array["vbpht-57-person-simple-ski"] = 'Person Simple Ski';
		$account_array["vbpht-57-person-simple-snowboard"] = 'Person Simple Snowboard';
		$account_array["vbpht-57-person-simple-swim"] = 'Person Simple Swim';
		$account_array["vbpht-57-person-simple-tai-chi"] = 'Person Simple Tai Chi';
		/* phosphor - phf64 */
		$account_array["vbphf-64-user"] = 'User';
		$account_array["vbphf-64-user-check"] = 'User Check';
		$account_array["vbphf-64-user-circle"] = 'User Circle';
		$account_array["vbphf-64-user-circle-check"] = 'User Circle Check';
		$account_array["vbphf-64-user-circle-dashed"] = 'User Circle Dashed';
		$account_array["vbphf-64-user-circle-gear"] = 'User Circle Gear';
		$account_array["vbphf-64-user-circle-minus"] = 'User Circle Minus';
		$account_array["vbphf-64-user-circle-plus"] = 'User Circle Plus';
		$account_array["vbphf-64-user-focus"] = 'User Focus';
		/* phosphor - phf65 */
		$account_array["vbphf-65-user-gear"] = 'User Gear';
		$account_array["vbphf-65-user-list"] = 'User List';
		$account_array["vbphf-65-user-minus"] = 'User Minus';
		$account_array["vbphf-65-user-plus"] = 'User Plus';
		$account_array["vbphf-65-user-rectangle"] = 'User Rectangle';
		$account_array["vbphf-65-user-sound"] = 'User Sound';
		$account_array["vbphf-65-user-square"] = 'User Square';
		$account_array["vbphf-65-user-switch"] = 'User Switch';
		$account_array["vbphf-65-users"] = 'Users';
		$account_array["vbphf-65-users-four"] = 'Users Four';
		$account_array["vbphf-65-users-three"] = 'Users Three';
		/* phosphor - pht79 */
		$account_array["vbpht-79-user"] = 'User';
		$account_array["vbpht-79-user-check"] = 'User Check';
		/* phosphor - pht80 */
		$account_array["vbpht-80-user-circle"] = 'User Circle';
		$account_array["vbpht-80-user-circle-check"] = 'User Circle Check';
		$account_array["vbpht-80-user-circle-dashed"] = 'User Circle Dashed';
		$account_array["vbpht-80-user-circle-gear"] = 'User Circle Gear';
		$account_array["vbpht-80-user-circle-minus"] = 'User Circle Minus';
		$account_array["vbpht-80-user-circle-plus"] = 'User Circle Plus';
		$account_array["vbpht-80-user-focus"] = 'User Focus';
		$account_array["vbpht-80-user-gear"] = 'User Gear';
		$account_array["vbpht-80-user-list"] = 'User List';
		$account_array["vbpht-80-user-minus"] = 'User Minus';
		$account_array["vbpht-80-user-plus"] = 'User Plus';
		$account_array["vbpht-80-user-rectangle"] = 'User Rectangle';
		$account_array["vbpht-80-user-sound"] = 'User Sound';
		$account_array["vbpht-80-user-square"] = 'User Square';
		$account_array["vbpht-80-user-switch"] = 'User Switch';
		/* phosphor - pht81 */
		$account_array["vbpht-81-users"] = 'Users';
		$account_array["vbpht-81-users-four"] = 'Users Four';
		$account_array["vbpht-81-users-three"] = 'Users Three';
		/* remixicon - re1 */
		$account_array["vbre-1-account-box-fill"] = 'Account Box Fill';
		$account_array["vbre-1-account-box-line"] = 'Account Box Line';
		$account_array["vbre-1-account-circle-fill"] = 'Account Circle Fill';
		$account_array["vbre-1-account-circle-line"] = 'Account Circle Line';
		$account_array["vbre-1-account-pin-box-fill"] = 'Account Pin Box Fill';
		$account_array["vbre-1-account-pin-box-line"] = 'Account Pin Box Line';
		$account_array["vbre-1-account-pin-circle-fill"] = 'Account Pin Circle Fill';
		$account_array["vbre-1-account-pin-circle-line"] = 'Account Pin Circle Line';
		$account_array["vbre-1-admin-fill"] = 'Admin Fill';
		$account_array["vbre-1-admin-line"] = 'Admin Line';
		/* remixicon - re36 */
		$account_array["vbre-36-profile-fill"] = 'Profile Fill';
		$account_array["vbre-36-profile-line"] = 'Profile Line';
		/* remixicon - re50 */
		$account_array["vbre-50-user-2-fill"] = 'User 2 Fill';
		$account_array["vbre-50-user-2-line"] = 'User 2 Line';
		$account_array["vbre-50-user-3-fill"] = 'User 3 Fill';
		$account_array["vbre-50-user-3-line"] = 'User 3 Line';
		$account_array["vbre-50-user-4-fill"] = 'User 4 Fill';
		$account_array["vbre-50-user-4-line"] = 'User 4 Line';
		$account_array["vbre-50-user-5-fill"] = 'User 5 Fill';
		$account_array["vbre-50-user-5-line"] = 'User 5 Line';
		$account_array["vbre-50-user-6-fill"] = 'User 6 Fill';
		$account_array["vbre-50-user-6-line"] = 'User 6 Line';
		$account_array["vbre-50-user-add-fill"] = 'User Add Fill';
		$account_array["vbre-50-user-add-line"] = 'User Add Line';
		$account_array["vbre-50-user-fill"] = 'User Fill';
		$account_array["vbre-50-user-follow-fill"] = 'User Follow Fill';
		$account_array["vbre-50-user-follow-line"] = 'User Follow Line';
		$account_array["vbre-50-user-line"] = 'User Line';
		$account_array["vbre-50-user-location-fill"] = 'User Location Fill';
		$account_array["vbre-50-user-location-line"] = 'User Location Line';
		$account_array["vbre-50-user-received-2-fill"] = 'User Received 2 Fill';
		$account_array["vbre-50-user-received-2-line"] = 'User Received 2 Line';
		$account_array["vbre-50-user-received-fill"] = 'User Received Fill';
		$account_array["vbre-50-user-received-line"] = 'User Received Line';
		/* remixicon - re51 */
		$account_array["vbre-51-user-search-fill"] = 'User Search Fill';
		$account_array["vbre-51-user-search-line"] = 'User Search Line';
		$account_array["vbre-51-user-settings-fill"] = 'User Settings Fill';
		$account_array["vbre-51-user-settings-line"] = 'User Settings Line';
		$account_array["vbre-51-user-shared-2-fill"] = 'User Shared 2 Fill';
		$account_array["vbre-51-user-shared-2-line"] = 'User Shared 2 Line';
		$account_array["vbre-51-user-shared-fill"] = 'User Shared Fill';
		$account_array["vbre-51-user-shared-line"] = 'User Shared Line';
		$account_array["vbre-51-user-smile-fill"] = 'User Smile Fill';
		$account_array["vbre-51-user-smile-line"] = 'User Smile Line';
		$account_array["vbre-51-user-star-fill"] = 'User Star Fill';
		$account_array["vbre-51-user-star-line"] = 'User Star Line';
		$account_array["vbre-51-user-unfollow-fill"] = 'User Unfollow Fill';
		$account_array["vbre-51-user-unfollow-line"] = 'User Unfollow Line';
		$account_array["vbre-51-user-voice-fill"] = 'User Voice Fill';
		$account_array["vbre-51-user-voice-line"] = 'User Voice Line';
		/* remixicon - re61 */
		$account_array["vbre-61-user-forbid-fill"] = 'User Forbid Fill';
		$account_array["vbre-61-user-forbid-line"] = 'User Forbid Line';
		/* tabler - tie33 */
		$account_array["vbtae-33-user"] = 'User';
		$account_array["vbtae-33-user-bitcoin"] = 'User Bitcoin';
		$account_array["vbtae-33-user-bolt"] = 'User Bolt';
		$account_array["vbtae-33-user-cancel"] = 'User Cancel';
		$account_array["vbtae-33-user-check"] = 'User Check';
		$account_array["vbtae-33-user-circle"] = 'User Circle';
		$account_array["vbtae-33-user-code"] = 'User Code';
		$account_array["vbtae-33-user-cog"] = 'User Cog';
		$account_array["vbtae-33-user-dollar"] = 'User Dollar';
		$account_array["vbtae-33-user-down"] = 'User Down';
		$account_array["vbtae-33-user-edit"] = 'User Edit';
		$account_array["vbtae-33-user-exclamation"] = 'User Exclamation';
		$account_array["vbtae-33-user-hexagon"] = 'User Hexagon';
		/* tabler - tie34 */
		$account_array["vbtae-34-user-key"] = 'User Key';
		$account_array["vbtae-34-user-minus"] = 'User Minus';
		$account_array["vbtae-34-user-off"] = 'User Off';
		$account_array["vbtae-34-user-pause"] = 'User Pause';
		$account_array["vbtae-34-user-pentagon"] = 'User Pentagon';
		$account_array["vbtae-34-user-pin"] = 'User Pin';
		$account_array["vbtae-34-user-plus"] = 'User Plus';
		$account_array["vbtae-34-user-scan"] = 'User Scan';
		$account_array["vbtae-34-user-screen"] = 'User Screen';
		$account_array["vbtae-34-user-search"] = 'User Search';
		$account_array["vbtae-34-user-share"] = 'User Share';
		$account_array["vbtae-34-user-square"] = 'User Square';
		$account_array["vbtae-34-user-square-rounded"] = 'User Square Rounded';
		$account_array["vbtae-34-user-star"] = 'User Star';
		$account_array["vbtae-34-user-up"] = 'User Up';
		$account_array["vbtae-34-user-x"] = 'User X';
		$account_array["vbtae-34-users"] = 'Users';
		$account_array["vbtae-34-users-group"] = 'Users Group';
		$account_array["vbtae-34-users-minus"] = 'Users Minus';
		$account_array["vbtae-34-users-plus"] = 'Users Plus';
		/* tabler - vbtad-45 */
		$account_array["vbtad-45-replace-user"] = 'Replace User';
		/* typcn - ty19 */
		$account_array["vbty-19-user"] = 'User';
		$account_array["vbty-19-user-add"] = 'User Add';
		$account_array["vbty-19-user-add-outline"] = 'User Add Outline';
		$account_array["vbty-19-user-delete"] = 'User Delete';
		$account_array["vbty-19-user-delete-outline"] = 'User Delete Outline';
		$account_array["vbty-19-user-outline"] = 'User Outline';
	$account[__('Account','visual-builder')]=$account_array;
	/*************************************************************************************************************************************************************************
																				Search
	**************************************************************************************************************************************************************************/
	$search =[];
	$search_array =[];		
	for ($i = 1; $i <=37; $i++) {
		$icon = ($i<= 6)? 'vbicon':'vbex-5';
		$search_array["{$icon}-search-{$i}"] =  'Search '.$i;
	}
		/* flaticon - fi23 */
		$search_array["vbfl-23-search"] = 'Search';
		$search_array["vbfl-23-search-1"] = 'Search 1';
		/* flaticon - fi86 */
		$search_array["vbfl-86-loupe"] = 'Loupe';
		/* flaticon - fi95 */
		$search_array["vbfl-95-search"] = 'Search';
		/* lucide - lu45 */
		$search_array["vblu-45-database-search"] = 'Database Search';
		/* lucide - lu56 */
		$search_array["vblu-56-file-search"] = 'File Search';
		$search_array["vblu-56-file-search-2"] = 'File Search 2';
		$search_array["vblu-56-file-search-corner"] = 'File Search Corner';
		/* lucide - lu62 */
		$search_array["vblu-62-folder-search"] = 'Folder Search';
		$search_array["vblu-62-folder-search-2"] = 'Folder Search 2';
		/* lucide - lu121 */
		$search_array["vblu-121-search"] = 'Search';
		$search_array["vblu-121-search-alert"] = 'Search Alert';
		$search_array["vblu-121-search-check"] = 'Search Check';
		$search_array["vblu-121-search-code"] = 'Search Code';
		$search_array["vblu-121-search-slash"] = 'Search Slash';
		$search_array["vblu-121-search-x"] = 'Search X';
		/* lucide - lu138 */
		$search_array["vblu-138-text-search"] = 'Text Search';
		/* remixicon - re40 */
		$search_array["vbre-40-search-2-fill"] = 'Search 2 Fill';
		$search_array["vbre-40-search-2-line"] = 'Search 2 Line';
		$search_array["vbre-40-search-eye-fill"] = 'Search Eye Fill';
		$search_array["vbre-40-search-eye-line"] = 'Search Eye Line';
		$search_array["vbre-40-search-fill"] = 'Search Fill';
		$search_array["vbre-40-search-line"] = 'Search Line';
		/* remixicon - re70 */
		$search_array["vbre-70-chat-search-fill"] = 'Chat Search Fill';
		$search_array["vbre-70-chat-search-line"] = 'Chat Search Line';
		/* remixicon - re79 */
		$search_array["vbre-79-search-ai-2-fill"] = 'Search Ai 2 Fill';
		$search_array["vbre-79-search-ai-2-line"] = 'Search Ai 2 Line';
		$search_array["vbre-79-search-ai-3-fill"] = 'Search Ai 3 Fill';
		$search_array["vbre-79-search-ai-3-line"] = 'Search Ai 3 Line';
		$search_array["vbre-79-search-ai-4-fill"] = 'Search Ai 4 Fill';
		$search_array["vbre-79-search-ai-4-line"] = 'Search Ai 4 Line';
		$search_array["vbre-79-search-ai-fill"] = 'Search Ai Fill';
		$search_array["vbre-79-search-ai-line"] = 'Search Ai Line';
		/* tabler - tie4 */
		$search_array["vbtae-4-search"] = 'Search';
		$search_array["vbtae-4-search-off"] = 'Search Off';
		/* tabler - tib29 */
		$search_array["vbtab-29-clipboard-search"] = 'Clipboard Search';
		/* tabler - tie37 */
		$search_array["vbtae-37-virus-search"] = 'Virus Search';
		/* tabler - tic43 */
		$search_array["vbtac-43-input-search"] = 'Input Search';
		/* tabler - tib46 */
		$search_array["vbtab-46-device-desktop-search"] = 'Device Desktop Search';
	$search[__('Search','visual-builder')]=$search_array;
 	/*************************************************************************************************************************************************************************
																				Social
	**************************************************************************************************************************************************************************/
	$social =[];
	$social_array =[];		
	
	for ($i = 1; $i <=26; $i++) {
		$icon = ($i<= 6)? 'vbicon':'vbex-6';
		$social_array["{$icon}-social-{$i}"] =  'Social '.$i;
 	}
		/* flaticon - fi11 */
		$social_array["vbfl-11-broken-link"] = 'Broken Link';
		/* flaticon - fi26 */
		$social_array["vbfl-26-share"] = 'Share';
		$social_array["vbfl-26-share-1"] = 'Share 1';
		$social_array["vbfl-26-share-2"] = 'Share 2';
		/* flaticon - fi91 */
		$social_array["vbfl-91-link"] = 'Link';
		/* fontawesome - fa3 */
		$social_array["vbfo-3-share"] = 'Share';
		$social_array["vbfo-3-share-square-o"] = 'Share Square O';
		/* fontawesome - fa12 */
		$social_array["vbfo-12-external-link-square"] = 'External Link Square';
		$social_array["vbfo-12-share-square"] = 'Share Square';
		/* fontawesome - fa19 */
		$social_array["vbfo-19-share-alt"] = 'Share Alt';
		$social_array["vbfo-19-share-alt-square"] = 'Share Alt Square';
		/* lucide - lu52 */
		$social_array["vblu-52-external-link"] = 'External Link';
		/* lucide - lu84 */
		$social_array["vblu-84-link"] = 'Link';
		$social_array["vblu-84-link-2"] = 'Link 2';
		$social_array["vblu-84-link-2-off"] = 'Link 2 Off';
		/* lucide - lu120 */
		$social_array["vblu-120-screen-share"] = 'Screen Share';
		$social_array["vblu-120-screen-share-off"] = 'Screen Share Off';
		/* metrizeicon - me4 */
		$social_array["vbme-4-social-forrst"] = 'Social Forrst';
		$social_array["vbme-4-social-github"] = 'Social Github';
		$social_array["vbme-4-social-google-plus"] = 'Social Google Plus';
		$social_array["vbme-4-social-grooveshark"] = 'Social Grooveshark';
		$social_array["vbme-4-social-last-fm"] = 'Social Last Fm';
		$social_array["vbme-4-social-linkedin"] = 'Social Linkedin';
		$social_array["vbme-4-social-myspace"] = 'Social Myspace';
		$social_array["vbme-4-social-paypal"] = 'Social Paypal';
		$social_array["vbme-4-social-photobucket"] = 'Social Photobucket';
		$social_array["vbme-4-social-pinterest"] = 'Social Pinterest';
		$social_array["vbme-4-social-quora"] = 'Social Quora';
		$social_array["vbme-4-social-sharethis"] = 'Social Sharethis';
		$social_array["vbme-4-social-skype"] = 'Social Skype';
		$social_array["vbme-4-social-soundcloud"] = 'Social Soundcloud';
		$social_array["vbme-4-social-stumbleupon"] = 'Social Stumbleupon';
		$social_array["vbme-4-social-tumblr"] = 'Social Tumblr';
		$social_array["vbme-4-social-twitter"] = 'Social Twitter';
		$social_array["vbme-4-social-viddler"] = 'Social Viddler';
		$social_array["vbme-4-social-vimeo"] = 'Social Vimeo';
		$social_array["vbme-4-social-virb"] = 'Social Virb';
		$social_array["vbme-4-social-wordpress"] = 'Social Wordpress';
		$social_array["vbme-4-social-yahoo"] = 'Social Yahoo';
		$social_array["vbme-4-social-yelp"] = 'Social Yelp';
		$social_array["vbme-4-social-youtube"] = 'Social Youtube';
		$social_array["vbme-4-social-zerply"] = 'Social Zerply';
		/* metrizeicon - me5 */
		$social_array["vbme-5-social-500px"] = 'Social 500px';
		$social_array["vbme-5-social-addthis"] = 'Social Addthis';
		$social_array["vbme-5-social-bebo"] = 'Social Bebo';
		$social_array["vbme-5-social-behance"] = 'Social Behance';
		$social_array["vbme-5-social-blogger"] = 'Social Blogger';
		$social_array["vbme-5-social-deviantart"] = 'Social Deviantart';
		$social_array["vbme-5-social-digg"] = 'Social Digg';
		$social_array["vbme-5-social-dribbble"] = 'Social Dribbble';
		$social_array["vbme-5-social-email"] = 'Social Email';
		$social_array["vbme-5-social-envato"] = 'Social Envato';
		$social_array["vbme-5-social-evernote"] = 'Social Evernote';
		$social_array["vbme-5-social-facebook"] = 'Social Facebook';
		$social_array["vbme-5-social-flickr"] = 'Social Flickr';
		/* phosphor - pht46 */
		$social_array["vbpht-46-link"] = 'Link';
		$social_array["vbpht-46-link-break"] = 'Link Break';
		$social_array["vbpht-46-link-simple"] = 'Link Simple';
		$social_array["vbpht-46-link-simple-break"] = 'Link Simple Break';
		$social_array["vbpht-46-link-simple-horizontal"] = 'Link Simple Horizontal';
		$social_array["vbpht-46-link-simple-horizontal-break"] = 'Link Simple Horizontal Break';
		/* remixicon - re27 */
		$social_array["vbre-27-link"] = 'Link';
		$social_array["vbre-27-link-m"] = 'Link M';
		$social_array["vbre-27-link-unlink"] = 'Link Unlink';
		$social_array["vbre-27-link-unlink-m"] = 'Link Unlink M';
		$social_array["vbre-27-links-fill"] = 'Links Fill';
		$social_array["vbre-27-links-line"] = 'Links Line';
		/* remixicon - re41 */
		$social_array["vbre-41-share-box-fill"] = 'Share Box Fill';
		$social_array["vbre-41-share-box-line"] = 'Share Box Line';
		$social_array["vbre-41-share-circle-fill"] = 'Share Circle Fill';
		$social_array["vbre-41-share-circle-line"] = 'Share Circle Line';
		/* remixicon - re63 */
		$social_array["vbre-63-share-2-fill"] = 'Share 2 Fill';
		$social_array["vbre-63-share-2-line"] = 'Share 2 Line';
		/* tabler - tie3 */
		$social_array["vbtae-3-screen-share"] = 'Screen Share';
		$social_array["vbtae-3-screen-share-off"] = 'Screen Share Off';
		/* tabler - tib9 */
		$social_array["vbtab-9-browser-share"] = 'Browser Share';
		/* tabler - tie12 */
		$social_array["vbtae-12-social"] = 'Social';
		$social_array["vbtae-12-social-off"] = 'Social Off';
		/* tabler - tic14 */
		$social_array["vbtac-14-external-link"] = 'External Link';
		$social_array["vbtac-14-external-link-off"] = 'External Link Off';
		/* tabler - tib16 */
		$social_array["vbtab-16-camera-share"] = 'Camera Share';
		/* tabler - tif19 */
		$social_array["vbtaf-19-link"] = 'Link';
		/* tabler - vbtad-20 */
		$social_array["vbtad-20-mood-share"] = 'Mood Share';
		/* typcn - ty14 */
		$social_array["vbty-14-social-at-circular"] = 'Social At Circular';
		$social_array["vbty-14-social-dribbble"] = 'Social Dribbble';
		$social_array["vbty-14-social-dribbble-circular"] = 'Social Dribbble Circular';
		$social_array["vbty-14-social-facebook"] = 'Social Facebook';
		$social_array["vbty-14-social-facebook-circular"] = 'Social Facebook Circular';
		$social_array["vbty-14-social-flickr"] = 'Social Flickr';
		$social_array["vbty-14-social-flickr-circular"] = 'Social Flickr Circular';
		$social_array["vbty-14-social-github"] = 'Social Github';
		$social_array["vbty-14-social-github-circular"] = 'Social Github Circular';
		$social_array["vbty-14-social-google-plus"] = 'Social Google Plus';
		$social_array["vbty-14-social-google-plus-circular"] = 'Social Google Plus Circular';
		$social_array["vbty-14-social-instagram-circular"] = 'Social Instagram Circular';
		/* typcn - ty15 */
		$social_array["vbty-15-social-instagram"] = 'Social Instagram';
		$social_array["vbty-15-social-last-fm"] = 'Social Last Fm';
		$social_array["vbty-15-social-last-fm-circular"] = 'Social Last Fm Circular';
		$social_array["vbty-15-social-linkedin"] = 'Social Linkedin';
		$social_array["vbty-15-social-linkedin-circular"] = 'Social Linkedin Circular';
		$social_array["vbty-15-social-pinterest"] = 'Social Pinterest';
		$social_array["vbty-15-social-pinterest-circular"] = 'Social Pinterest Circular';
		$social_array["vbty-15-social-skype"] = 'Social Skype';
		$social_array["vbty-15-social-skype-outline"] = 'Social Skype Outline';
		$social_array["vbty-15-social-tumbler"] = 'Social Tumbler';
		$social_array["vbty-15-social-tumbler-circular"] = 'Social Tumbler Circular';
		$social_array["vbty-15-social-twitter"] = 'Social Twitter';
		$social_array["vbty-15-social-twitter-circular"] = 'Social Twitter Circular';
		$social_array["vbty-15-social-vimeo"] = 'Social Vimeo';
		$social_array["vbty-15-social-vimeo-circular"] = 'Social Vimeo Circular';
		/* typcn - ty16 */
		$social_array["vbty-16-social-youtube"] = 'Social Youtube';
		$social_array["vbty-16-social-youtube-circular"] = 'Social Youtube Circular';
		/* vbicon - vbicon */
		$social_array["vbicon-link"] = 'Link';
		$social_array["vbicon-share-1"] = 'Share';
	$social[__('Social','visual-builder')]=$social_array;
	
	/*************************************************************************************************************************************************************************
																				Call
	**************************************************************************************************************************************************************************/
	$call =[];
	$call_array =[];		
	for ($i = 1; $i <=28; $i++) {
		$icon = ($i<= 4)? 'vbicon':'vbex-7';
		$call_array["{$icon}-call-{$i}"] =  'Call '.$i;
 	}
		/* bootstrap - bo23 */
		$call_array["vbbo-23-phone"] = 'Phone';
		$call_array["vbbo-23-phone-fill"] = 'Phone Fill';
		$call_array["vbbo-23-phone-landscape"] = 'Phone Landscape';
		$call_array["vbbo-23-phone-landscape-fill"] = 'Phone Landscape Fill';
		$call_array["vbbo-23-phone-vibrate"] = 'Phone Vibrate';
		$call_array["vbbo-23-phone-vibrate-fill"] = 'Phone Vibrate Fill';
		/* bootstrap - bo27 */
		$call_array["vbbo-27-telephone-fill"] = 'Telephone Fill';
		$call_array["vbbo-27-telephone-forward"] = 'Telephone Forward';
		$call_array["vbbo-27-telephone-forward-fill"] = 'Telephone Forward Fill';
		$call_array["vbbo-27-telephone-inbound-fill"] = 'Telephone Inbound Fill';
		/* bootstrap - bo28 */
		$call_array["vbbo-28-telephone"] = 'Telephone';
		$call_array["vbbo-28-telephone-inbound"] = 'Telephone Inbound';
		$call_array["vbbo-28-telephone-minus"] = 'Telephone Minus';
		$call_array["vbbo-28-telephone-minus-fill"] = 'Telephone Minus Fill';
		$call_array["vbbo-28-telephone-outbound"] = 'Telephone Outbound';
		$call_array["vbbo-28-telephone-outbound-fill"] = 'Telephone Outbound Fill';
		$call_array["vbbo-28-telephone-plus"] = 'Telephone Plus';
		$call_array["vbbo-28-telephone-plus-fill"] = 'Telephone Plus Fill';
		$call_array["vbbo-28-telephone-x"] = 'Telephone X';
		$call_array["vbbo-28-telephone-x-fill"] = 'Telephone X Fill';
		/* flaticon - fi52 */
		$call_array["vbfl-52-global-conference-call"] = 'Global Conference Call';
		/* flaticon - fi79 */
		$call_array["vbfl-79-phone-call"] = 'Phone Call';
		$call_array["vbfl-79-phone-call-1"] = 'Phone Call 1';
		/* flaticon - fi80 */
		$call_array["vbfl-80-video-call"] = 'Video Call';
		$call_array["vbfl-80-video-call-1"] = 'Video Call 1';
		/* lucide - lu105 */
		$call_array["vblu-105-phone"] = 'Phone';
		$call_array["vblu-105-phone-call"] = 'Phone Call';
		$call_array["vblu-105-phone-forwarded"] = 'Phone Forwarded';
		$call_array["vblu-105-phone-incoming"] = 'Phone Incoming';
		$call_array["vblu-105-phone-log"] = 'Phone Log';
		$call_array["vblu-105-phone-missed"] = 'Phone Missed';
		$call_array["vblu-105-phone-off"] = 'Phone Off';
		$call_array["vblu-105-phone-outgoing"] = 'Phone Outgoing';
		/* phosphor - phf47 */
		$call_array["vbphf-47-phone"] = 'Phone';
		$call_array["vbphf-47-phone-call"] = 'Phone Call';
		$call_array["vbphf-47-phone-disconnect"] = 'Phone Disconnect';
		$call_array["vbphf-47-phone-incoming"] = 'Phone Incoming';
		$call_array["vbphf-47-phone-list"] = 'Phone List';
		$call_array["vbphf-47-phone-outgoing"] = 'Phone Outgoing';
		$call_array["vbphf-47-phone-pause"] = 'Phone Pause';
		$call_array["vbphf-47-phone-plus"] = 'Phone Plus';
		$call_array["vbphf-47-phone-slash"] = 'Phone Slash';
		$call_array["vbphf-47-phone-x"] = 'Phone X';
		/* phosphor - pht58 */
		$call_array["vbpht-58-phone"] = 'Phone';
		$call_array["vbpht-58-phone-call"] = 'Phone Call';
		$call_array["vbpht-58-phone-disconnect"] = 'Phone Disconnect';
		$call_array["vbpht-58-phone-incoming"] = 'Phone Incoming';
		$call_array["vbpht-58-phone-list"] = 'Phone List';
		$call_array["vbpht-58-phone-outgoing"] = 'Phone Outgoing';
		$call_array["vbpht-58-phone-pause"] = 'Phone Pause';
		$call_array["vbpht-58-phone-plus"] = 'Phone Plus';
		$call_array["vbpht-58-phone-slash"] = 'Phone Slash';
		$call_array["vbpht-58-phone-x"] = 'Phone X';
		/* remixicon - re34 */
		$call_array["vbre-34-phone-camera-fill"] = 'Phone Camera Fill';
		$call_array["vbre-34-phone-camera-line"] = 'Phone Camera Line';
		$call_array["vbre-34-phone-fill"] = 'Phone Fill';
		$call_array["vbre-34-phone-line"] = 'Phone Line';
		/* tabler - tif15 */
		$call_array["vbtaf-15-file-phone"] = 'File Phone';
		/* tabler - tif22 */
		$call_array["vbtaf-22-phone"] = 'Phone';
		$call_array["vbtaf-22-phone-call"] = 'Phone Call';
		$call_array["vbtaf-22-phone-calling"] = 'Phone Calling';
		$call_array["vbtaf-22-phone-check"] = 'Phone Check';
		$call_array["vbtaf-22-phone-x"] = 'Phone X';
		/* tabler - vbtad-31 */
		$call_array["vbtad-31-phone"] = 'Phone';
		$call_array["vbtad-31-phone-call"] = 'Phone Call';
		$call_array["vbtad-31-phone-calling"] = 'Phone Calling';
		$call_array["vbtad-31-phone-check"] = 'Phone Check';
		$call_array["vbtad-31-phone-done"] = 'Phone Done';
		$call_array["vbtad-31-phone-end"] = 'Phone End';
		/* tabler - vbtad-32 */
		$call_array["vbtad-32-phone-incoming"] = 'Phone Incoming';
		$call_array["vbtad-32-phone-off"] = 'Phone Off';
		$call_array["vbtad-32-phone-outgoing"] = 'Phone Outgoing';
		$call_array["vbtad-32-phone-pause"] = 'Phone Pause';
		$call_array["vbtad-32-phone-plus"] = 'Phone Plus';
		$call_array["vbtad-32-phone-ringing"] = 'Phone Ringing';
		$call_array["vbtad-32-phone-spark"] = 'Phone Spark';
		$call_array["vbtad-32-phone-x"] = 'Phone X';
		/* typcn - ty6 */
		$call_array["vbty-6-device-phone"] = 'Device Phone';
		/* typcn - ty11 */
		$call_array["vbty-11-phone-outline"] = 'Phone Outline';
	$call[__('Call','visual-builder')]=$call_array;
 	/*************************************************************************************************************************************************************************
																				Email
	**************************************************************************************************************************************************************************/
	$email =[];
	$email_array =[];		
	
	for ($i = 1; $i <=21; $i++) {
		$icon = ($i<= 5)? 'vbicon':'vbex-8';
		$email_array["{$icon}-email-{$i}"] =  'Email '.$i;
 	}
		/* bootstrap - bo12 */
		$email_array["vbbo-12-envelope"] = 'Envelope';
		$email_array["vbbo-12-envelope-fill"] = 'Envelope Fill';
		$email_array["vbbo-12-envelope-open"] = 'Envelope Open';
		$email_array["vbbo-12-envelope-open-fill"] = 'Envelope Open Fill';
		/* bootstrap - bo35 */
		$email_array["vbbo-35-envelope-check"] = 'Envelope Check';
		$email_array["vbbo-35-envelope-check-fill"] = 'Envelope Check Fill';
		$email_array["vbbo-35-envelope-dash"] = 'Envelope Dash';
		$email_array["vbbo-35-envelope-dash-fill"] = 'Envelope Dash Fill';
		$email_array["vbbo-35-envelope-exclamation"] = 'Envelope Exclamation';
		$email_array["vbbo-35-envelope-exclamation-fill"] = 'Envelope Exclamation Fill';
		$email_array["vbbo-35-envelope-plus"] = 'Envelope Plus';
		$email_array["vbbo-35-envelope-plus-fill"] = 'Envelope Plus Fill';
		$email_array["vbbo-35-envelope-slash"] = 'Envelope Slash';
		$email_array["vbbo-35-envelope-slash-fill"] = 'Envelope Slash Fill';
		$email_array["vbbo-35-envelope-x"] = 'Envelope X';
		$email_array["vbbo-35-envelope-x-fill"] = 'Envelope X Fill';
		/* bootstrap - bo52 */
		$email_array["vbbo-52-envelope-arrow-down"] = 'Envelope Arrow Down';
		$email_array["vbbo-52-envelope-arrow-down-fill"] = 'Envelope Arrow Down Fill';
		$email_array["vbbo-52-envelope-arrow-up"] = 'Envelope Arrow Up';
		$email_array["vbbo-52-envelope-arrow-up-fill"] = 'Envelope Arrow Up Fill';
		/* flaticon - fi89 */
		$email_array["vbfl-89-email"] = 'Email';
		/* lucide - lu83 */
		$email_array["vblu-83-letter-text"] = 'Letter Text';
		/* lucide - lu88 */
		$email_array["vblu-88-mail"] = 'Mail';
		$email_array["vblu-88-mail-dot"] = 'Mail Dot';
		$email_array["vblu-88-mail-minus"] = 'Mail Minus';
		$email_array["vblu-88-mail-open"] = 'Mail Open';
		$email_array["vblu-88-mail-pen"] = 'Mail Pen';
		$email_array["vblu-88-mail-plus"] = 'Mail Plus';
		$email_array["vblu-88-mail-warning"] = 'Mail Warning';
		$email_array["vblu-88-mail-x"] = 'Mail X';
		/* metrizeicon - me8 */
		$email_array["vbme-8-email-add"] = 'Email Add';
		$email_array["vbme-8-email-close"] = 'Email Close';
		$email_array["vbme-8-email-download"] = 'Email Download';
		$email_array["vbme-8-email-luminosity"] = 'Email Luminosity';
		$email_array["vbme-8-email-remove"] = 'Email Remove';
		$email_array["vbme-8-email-spam"] = 'Email Spam';
		$email_array["vbme-8-email-upload"] = 'Email Upload';
		/* phosphor - phf22 */
		$email_array["vbphf-22-envelope"] = 'Envelope';
		$email_array["vbphf-22-envelope-open"] = 'Envelope Open';
		$email_array["vbphf-22-envelope-simple"] = 'Envelope Simple';
		$email_array["vbphf-22-envelope-simple-open"] = 'Envelope Simple Open';
		/* phosphor - pht26 */
		$email_array["vbpht-26-envelope"] = 'Envelope';
		$email_array["vbpht-26-envelope-open"] = 'Envelope Open';
		$email_array["vbpht-26-envelope-simple"] = 'Envelope Simple';
		$email_array["vbpht-26-envelope-simple-open"] = 'Envelope Simple Open';
		/* phosphor - phf37 */
		$email_array["vbphf-37-letter-circle-h"] = 'Letter Circle H';
		$email_array["vbphf-37-letter-circle-p"] = 'Letter Circle P';
		$email_array["vbphf-37-letter-circle-v"] = 'Letter Circle V';
		/* phosphor - pht45 */
		$email_array["vbpht-45-letter-circle-h"] = 'Letter Circle H';
		$email_array["vbpht-45-letter-circle-p"] = 'Letter Circle P';
		$email_array["vbpht-45-letter-circle-v"] = 'Letter Circle V';
		/* remixicon - re25 */
		$email_array["vbre-25-inbox-archive-fill"] = 'Inbox Archive Fill';
		$email_array["vbre-25-inbox-archive-line"] = 'Inbox Archive Line';
		$email_array["vbre-25-inbox-fill"] = 'Inbox Fill';
		$email_array["vbre-25-inbox-line"] = 'Inbox Line';
		$email_array["vbre-25-inbox-unarchive-fill"] = 'Inbox Unarchive Fill';
		$email_array["vbre-25-inbox-unarchive-line"] = 'Inbox Unarchive Line';
		/* remixicon - re29 */
		$email_array["vbre-29-mail-check-fill"] = 'Mail Check Fill';
		$email_array["vbre-29-mail-check-line"] = 'Mail Check Line';
		$email_array["vbre-29-mail-close-fill"] = 'Mail Close Fill';
		$email_array["vbre-29-mail-close-line"] = 'Mail Close Line';
		$email_array["vbre-29-mail-download-fill"] = 'Mail Download Fill';
		$email_array["vbre-29-mail-download-line"] = 'Mail Download Line';
		$email_array["vbre-29-mail-fill"] = 'Mail Fill';
		$email_array["vbre-29-mail-forbid-fill"] = 'Mail Forbid Fill';
		$email_array["vbre-29-mail-forbid-line"] = 'Mail Forbid Line';
		$email_array["vbre-29-mail-line"] = 'Mail Line';
		$email_array["vbre-29-mail-open-fill"] = 'Mail Open Fill';
		$email_array["vbre-29-mail-open-line"] = 'Mail Open Line';
		$email_array["vbre-29-mail-send-fill"] = 'Mail Send Fill';
		$email_array["vbre-29-mail-send-line"] = 'Mail Send Line';
		$email_array["vbre-29-mail-settings-fill"] = 'Mail Settings Fill';
		$email_array["vbre-29-mail-settings-line"] = 'Mail Settings Line';
		$email_array["vbre-29-mail-star-fill"] = 'Mail Star Fill';
		$email_array["vbre-29-mail-star-line"] = 'Mail Star Line';
		$email_array["vbre-29-mail-unread-fill"] = 'Mail Unread Fill';
		$email_array["vbre-29-mail-unread-line"] = 'Mail Unread Line';
		$email_array["vbre-29-mail-volume-fill"] = 'Mail Volume Fill';
		$email_array["vbre-29-mail-volume-line"] = 'Mail Volume Line';
		/* remixicon - re60 */
		$email_array["vbre-60-inbox-2-fill"] = 'Inbox 2 Fill';
		$email_array["vbre-60-inbox-2-line"] = 'Inbox 2 Line';
		/* remixicon - re73 */
		$email_array["vbre-73-letter-spacing-2"] = 'Letter Spacing 2';
		$email_array["vbre-73-mail-ai-fill"] = 'Mail Ai Fill';
		$email_array["vbre-73-mail-ai-line"] = 'Mail Ai Line';
		/* tabler - vbtad-1 */
		$email_array["vbtad-1-letter-spacing"] = 'Letter Spacing';
		$email_array["vbtad-1-letter-t"] = 'Letter T';
		$email_array["vbtad-1-letter-t-small"] = 'Letter T Small';
		$email_array["vbtad-1-letter-u"] = 'Letter U';
		$email_array["vbtad-1-letter-u-small"] = 'Letter U Small';
		$email_array["vbtad-1-letter-v"] = 'Letter V';
		$email_array["vbtad-1-letter-v-small"] = 'Letter V Small';
		$email_array["vbtad-1-letter-w"] = 'Letter W';
		$email_array["vbtad-1-letter-w-small"] = 'Letter W Small';
		$email_array["vbtad-1-letter-x"] = 'Letter X';
		$email_array["vbtad-1-letter-x-small"] = 'Letter X Small';
		$email_array["vbtad-1-letter-y"] = 'Letter Y';
		$email_array["vbtad-1-letter-y-small"] = 'Letter Y Small';
		$email_array["vbtad-1-letter-z"] = 'Letter Z';
		$email_array["vbtad-1-letter-z-small"] = 'Letter Z Small';
		/* tabler - vbtad-6 */
		$email_array["vbtad-6-mail"] = 'Mail';
		$email_array["vbtad-6-mail-ai"] = 'Mail Ai';
		$email_array["vbtad-6-mail-bitcoin"] = 'Mail Bitcoin';
		$email_array["vbtad-6-mail-bolt"] = 'Mail Bolt';
		$email_array["vbtad-6-mail-cancel"] = 'Mail Cancel';
		$email_array["vbtad-6-mail-check"] = 'Mail Check';
		$email_array["vbtad-6-mail-code"] = 'Mail Code';
		$email_array["vbtad-6-mail-cog"] = 'Mail Cog';
		$email_array["vbtad-6-mail-dollar"] = 'Mail Dollar';
		$email_array["vbtad-6-mail-down"] = 'Mail Down';
		$email_array["vbtad-6-mail-exclamation"] = 'Mail Exclamation';
		$email_array["vbtad-6-mail-fast"] = 'Mail Fast';
		$email_array["vbtad-6-mail-forward"] = 'Mail Forward';
		$email_array["vbtad-6-mail-minus"] = 'Mail Minus';
		$email_array["vbtad-6-mail-off"] = 'Mail Off';
		$email_array["vbtad-6-mail-opened"] = 'Mail Opened';
		$email_array["vbtad-6-mail-pause"] = 'Mail Pause';
		$email_array["vbtad-6-mail-pin"] = 'Mail Pin';
		$email_array["vbtad-6-mail-plus"] = 'Mail Plus';
		$email_array["vbtad-6-mail-spark"] = 'Mail Spark';
		/* tabler - tif10 */
		$email_array["vbtaf-10-circle-letter-a"] = 'Circle Letter A';
		$email_array["vbtaf-10-circle-letter-b"] = 'Circle Letter B';
		$email_array["vbtaf-10-circle-letter-c"] = 'Circle Letter C';
		$email_array["vbtaf-10-circle-letter-d"] = 'Circle Letter D';
		$email_array["vbtaf-10-circle-letter-e"] = 'Circle Letter E';
		$email_array["vbtaf-10-circle-letter-f"] = 'Circle Letter F';
		$email_array["vbtaf-10-circle-letter-g"] = 'Circle Letter G';
		$email_array["vbtaf-10-circle-letter-h"] = 'Circle Letter H';
		$email_array["vbtaf-10-circle-letter-i"] = 'Circle Letter I';
		$email_array["vbtaf-10-circle-letter-j"] = 'Circle Letter J';
		$email_array["vbtaf-10-circle-letter-k"] = 'Circle Letter K';
		$email_array["vbtaf-10-circle-letter-l"] = 'Circle Letter L';
		$email_array["vbtaf-10-circle-letter-m"] = 'Circle Letter M';
		$email_array["vbtaf-10-circle-letter-n"] = 'Circle Letter N';
		$email_array["vbtaf-10-circle-letter-o"] = 'Circle Letter O';
		$email_array["vbtaf-10-circle-letter-p"] = 'Circle Letter P';
		$email_array["vbtaf-10-circle-letter-q"] = 'Circle Letter Q';
		$email_array["vbtaf-10-circle-letter-r"] = 'Circle Letter R';
		$email_array["vbtaf-10-circle-letter-s"] = 'Circle Letter S';
		$email_array["vbtaf-10-circle-letter-t"] = 'Circle Letter T';
		$email_array["vbtaf-10-circle-letter-u"] = 'Circle Letter U';
		$email_array["vbtaf-10-circle-letter-v"] = 'Circle Letter V';
		$email_array["vbtaf-10-circle-letter-w"] = 'Circle Letter W';
		$email_array["vbtaf-10-circle-letter-x"] = 'Circle Letter X';
		$email_array["vbtaf-10-circle-letter-y"] = 'Circle Letter Y';
		$email_array["vbtaf-10-circle-letter-z"] = 'Circle Letter Z';
		/* tabler - tie16 */
		$email_array["vbtae-16-square-letter-a"] = 'Square Letter A';
		$email_array["vbtae-16-square-letter-b"] = 'Square Letter B';
		$email_array["vbtae-16-square-letter-c"] = 'Square Letter C';
		$email_array["vbtae-16-square-letter-d"] = 'Square Letter D';
		$email_array["vbtae-16-square-letter-e"] = 'Square Letter E';
		$email_array["vbtae-16-square-letter-f"] = 'Square Letter F';
		$email_array["vbtae-16-square-letter-g"] = 'Square Letter G';
		$email_array["vbtae-16-square-letter-h"] = 'Square Letter H';
		$email_array["vbtae-16-square-letter-i"] = 'Square Letter I';
		$email_array["vbtae-16-square-letter-j"] = 'Square Letter J';
		$email_array["vbtae-16-square-letter-k"] = 'Square Letter K';
		$email_array["vbtae-16-square-letter-l"] = 'Square Letter L';
		$email_array["vbtae-16-square-letter-m"] = 'Square Letter M';
		$email_array["vbtae-16-square-letter-n"] = 'Square Letter N';
		$email_array["vbtae-16-square-letter-o"] = 'Square Letter O';
		$email_array["vbtae-16-square-letter-p"] = 'Square Letter P';
		$email_array["vbtae-16-square-letter-q"] = 'Square Letter Q';
		$email_array["vbtae-16-square-letter-r"] = 'Square Letter R';
		$email_array["vbtae-16-square-letter-s"] = 'Square Letter S';
		$email_array["vbtae-16-square-letter-t"] = 'Square Letter T';
		$email_array["vbtae-16-square-letter-u"] = 'Square Letter U';
		$email_array["vbtae-16-square-letter-v"] = 'Square Letter V';
		$email_array["vbtae-16-square-letter-w"] = 'Square Letter W';
		/* tabler - tie17 */
		$email_array["vbtae-17-square-letter-x"] = 'Square Letter X';
		$email_array["vbtae-17-square-letter-y"] = 'Square Letter Y';
		$email_array["vbtae-17-square-letter-z"] = 'Square Letter Z';
		$email_array["vbtae-17-square-rounded-letter-a"] = 'Square Rounded Letter A';
		$email_array["vbtae-17-square-rounded-letter-b"] = 'Square Rounded Letter B';
		$email_array["vbtae-17-square-rounded-letter-c"] = 'Square Rounded Letter C';
		$email_array["vbtae-17-square-rounded-letter-d"] = 'Square Rounded Letter D';
		$email_array["vbtae-17-square-rounded-letter-e"] = 'Square Rounded Letter E';
		$email_array["vbtae-17-square-rounded-letter-f"] = 'Square Rounded Letter F';
		$email_array["vbtae-17-square-rounded-letter-g"] = 'Square Rounded Letter G';
		/* tabler - tif17 */
		$email_array["vbtaf-17-hexagon-letter-a"] = 'Hexagon Letter A';
		$email_array["vbtaf-17-hexagon-letter-b"] = 'Hexagon Letter B';
		$email_array["vbtaf-17-hexagon-letter-c"] = 'Hexagon Letter C';
		$email_array["vbtaf-17-hexagon-letter-d"] = 'Hexagon Letter D';
		$email_array["vbtaf-17-hexagon-letter-e"] = 'Hexagon Letter E';
		$email_array["vbtaf-17-hexagon-letter-f"] = 'Hexagon Letter F';
		$email_array["vbtaf-17-hexagon-letter-g"] = 'Hexagon Letter G';
		$email_array["vbtaf-17-hexagon-letter-h"] = 'Hexagon Letter H';
		$email_array["vbtaf-17-hexagon-letter-i"] = 'Hexagon Letter I';
		$email_array["vbtaf-17-hexagon-letter-j"] = 'Hexagon Letter J';
		$email_array["vbtaf-17-hexagon-letter-k"] = 'Hexagon Letter K';
		$email_array["vbtaf-17-hexagon-letter-l"] = 'Hexagon Letter L';
		$email_array["vbtaf-17-hexagon-letter-m"] = 'Hexagon Letter M';
		$email_array["vbtaf-17-hexagon-letter-n"] = 'Hexagon Letter N';
		$email_array["vbtaf-17-hexagon-letter-o"] = 'Hexagon Letter O';
		$email_array["vbtaf-17-hexagon-letter-p"] = 'Hexagon Letter P';
		$email_array["vbtaf-17-hexagon-letter-q"] = 'Hexagon Letter Q';
		$email_array["vbtaf-17-hexagon-letter-r"] = 'Hexagon Letter R';
		$email_array["vbtaf-17-hexagon-letter-s"] = 'Hexagon Letter S';
		$email_array["vbtaf-17-hexagon-letter-t"] = 'Hexagon Letter T';
		$email_array["vbtaf-17-hexagon-letter-u"] = 'Hexagon Letter U';
		$email_array["vbtaf-17-hexagon-letter-v"] = 'Hexagon Letter V';
		$email_array["vbtaf-17-hexagon-letter-w"] = 'Hexagon Letter W';
		$email_array["vbtaf-17-hexagon-letter-x"] = 'Hexagon Letter X';
		/* tabler - tie18 */
		$email_array["vbtae-18-square-rounded-letter-h"] = 'Square Rounded Letter H';
		$email_array["vbtae-18-square-rounded-letter-i"] = 'Square Rounded Letter I';
		$email_array["vbtae-18-square-rounded-letter-j"] = 'Square Rounded Letter J';
		$email_array["vbtae-18-square-rounded-letter-k"] = 'Square Rounded Letter K';
		$email_array["vbtae-18-square-rounded-letter-l"] = 'Square Rounded Letter L';
		$email_array["vbtae-18-square-rounded-letter-m"] = 'Square Rounded Letter M';
		$email_array["vbtae-18-square-rounded-letter-n"] = 'Square Rounded Letter N';
		$email_array["vbtae-18-square-rounded-letter-o"] = 'Square Rounded Letter O';
		$email_array["vbtae-18-square-rounded-letter-p"] = 'Square Rounded Letter P';
		$email_array["vbtae-18-square-rounded-letter-q"] = 'Square Rounded Letter Q';
		$email_array["vbtae-18-square-rounded-letter-r"] = 'Square Rounded Letter R';
		$email_array["vbtae-18-square-rounded-letter-s"] = 'Square Rounded Letter S';
		$email_array["vbtae-18-square-rounded-letter-t"] = 'Square Rounded Letter T';
		$email_array["vbtae-18-square-rounded-letter-u"] = 'Square Rounded Letter U';
		$email_array["vbtae-18-square-rounded-letter-v"] = 'Square Rounded Letter V';
		$email_array["vbtae-18-square-rounded-letter-w"] = 'Square Rounded Letter W';
		$email_array["vbtae-18-square-rounded-letter-x"] = 'Square Rounded Letter X';
		$email_array["vbtae-18-square-rounded-letter-y"] = 'Square Rounded Letter Y';
		$email_array["vbtae-18-square-rounded-letter-z"] = 'Square Rounded Letter Z';
		/* tabler - tif18 */
		$email_array["vbtaf-18-hexagon-letter-y"] = 'Hexagon Letter Y';
		$email_array["vbtaf-18-hexagon-letter-z"] = 'Hexagon Letter Z';
		/* tabler - tib24 */
		$email_array["vbtab-24-circle-dashed-letter-a"] = 'Circle Dashed Letter A';
		$email_array["vbtab-24-circle-dashed-letter-b"] = 'Circle Dashed Letter B';
		$email_array["vbtab-24-circle-dashed-letter-c"] = 'Circle Dashed Letter C';
		$email_array["vbtab-24-circle-dashed-letter-d"] = 'Circle Dashed Letter D';
		$email_array["vbtab-24-circle-dashed-letter-e"] = 'Circle Dashed Letter E';
		$email_array["vbtab-24-circle-dashed-letter-f"] = 'Circle Dashed Letter F';
		$email_array["vbtab-24-circle-dashed-letter-g"] = 'Circle Dashed Letter G';
		$email_array["vbtab-24-circle-dashed-letter-h"] = 'Circle Dashed Letter H';
		$email_array["vbtab-24-circle-dashed-letter-i"] = 'Circle Dashed Letter I';
		$email_array["vbtab-24-circle-dashed-letter-j"] = 'Circle Dashed Letter J';
		/* tabler - tib25 */
		$email_array["vbtab-25-circle-dashed-letter-k"] = 'Circle Dashed Letter K';
		$email_array["vbtab-25-circle-dashed-letter-l"] = 'Circle Dashed Letter L';
		$email_array["vbtab-25-circle-dashed-letter-letter-v"] = 'Circle Dashed Letter Letter V';
		$email_array["vbtab-25-circle-dashed-letter-m"] = 'Circle Dashed Letter M';
		$email_array["vbtab-25-circle-dashed-letter-n"] = 'Circle Dashed Letter N';
		$email_array["vbtab-25-circle-dashed-letter-o"] = 'Circle Dashed Letter O';
		$email_array["vbtab-25-circle-dashed-letter-p"] = 'Circle Dashed Letter P';
		$email_array["vbtab-25-circle-dashed-letter-q"] = 'Circle Dashed Letter Q';
		$email_array["vbtab-25-circle-dashed-letter-r"] = 'Circle Dashed Letter R';
		$email_array["vbtab-25-circle-dashed-letter-s"] = 'Circle Dashed Letter S';
		$email_array["vbtab-25-circle-dashed-letter-t"] = 'Circle Dashed Letter T';
		$email_array["vbtab-25-circle-dashed-letter-u"] = 'Circle Dashed Letter U';
		$email_array["vbtab-25-circle-dashed-letter-v"] = 'Circle Dashed Letter V';
		$email_array["vbtab-25-circle-dashed-letter-w"] = 'Circle Dashed Letter W';
		$email_array["vbtab-25-circle-dashed-letter-x"] = 'Circle Dashed Letter X';
		$email_array["vbtab-25-circle-dashed-letter-y"] = 'Circle Dashed Letter Y';
		$email_array["vbtab-25-circle-dashed-letter-z"] = 'Circle Dashed Letter Z';
		$email_array["vbtab-25-circle-dotted-letter-a"] = 'Circle Dotted Letter A';
		$email_array["vbtab-25-circle-dotted-letter-b"] = 'Circle Dotted Letter B';
		$email_array["vbtab-25-circle-dotted-letter-c"] = 'Circle Dotted Letter C';
		$email_array["vbtab-25-circle-dotted-letter-d"] = 'Circle Dotted Letter D';
		$email_array["vbtab-25-circle-dotted-letter-e"] = 'Circle Dotted Letter E';
		$email_array["vbtab-25-circle-dotted-letter-f"] = 'Circle Dotted Letter F';
		$email_array["vbtab-25-circle-dotted-letter-g"] = 'Circle Dotted Letter G';
		$email_array["vbtab-25-circle-dotted-letter-h"] = 'Circle Dotted Letter H';
		$email_array["vbtab-25-circle-dotted-letter-i"] = 'Circle Dotted Letter I';
		$email_array["vbtab-25-circle-dotted-letter-j"] = 'Circle Dotted Letter J';
		$email_array["vbtab-25-circle-dotted-letter-k"] = 'Circle Dotted Letter K';
		$email_array["vbtab-25-circle-dotted-letter-l"] = 'Circle Dotted Letter L';
		$email_array["vbtab-25-circle-dotted-letter-m"] = 'Circle Dotted Letter M';
		$email_array["vbtab-25-circle-dotted-letter-n"] = 'Circle Dotted Letter N';
		$email_array["vbtab-25-circle-dotted-letter-o"] = 'Circle Dotted Letter O';
		$email_array["vbtab-25-circle-dotted-letter-p"] = 'Circle Dotted Letter P';
		$email_array["vbtab-25-circle-dotted-letter-q"] = 'Circle Dotted Letter Q';
		/* tabler - tif25 */
		$email_array["vbtaf-25-square-letter-a"] = 'Square Letter A';
		$email_array["vbtaf-25-square-letter-b"] = 'Square Letter B';
		$email_array["vbtaf-25-square-letter-c"] = 'Square Letter C';
		$email_array["vbtaf-25-square-letter-d"] = 'Square Letter D';
		$email_array["vbtaf-25-square-letter-e"] = 'Square Letter E';
		$email_array["vbtaf-25-square-letter-f"] = 'Square Letter F';
		$email_array["vbtaf-25-square-letter-g"] = 'Square Letter G';
		$email_array["vbtaf-25-square-letter-h"] = 'Square Letter H';
		$email_array["vbtaf-25-square-letter-i"] = 'Square Letter I';
		$email_array["vbtaf-25-square-letter-j"] = 'Square Letter J';
		/* tabler - tib26 */
		$email_array["vbtab-26-circle-dotted-letter-r"] = 'Circle Dotted Letter R';
		$email_array["vbtab-26-circle-dotted-letter-s"] = 'Circle Dotted Letter S';
		$email_array["vbtab-26-circle-dotted-letter-t"] = 'Circle Dotted Letter T';
		$email_array["vbtab-26-circle-dotted-letter-u"] = 'Circle Dotted Letter U';
		$email_array["vbtab-26-circle-dotted-letter-v"] = 'Circle Dotted Letter V';
		$email_array["vbtab-26-circle-dotted-letter-w"] = 'Circle Dotted Letter W';
		$email_array["vbtab-26-circle-dotted-letter-x"] = 'Circle Dotted Letter X';
		$email_array["vbtab-26-circle-dotted-letter-y"] = 'Circle Dotted Letter Y';
		$email_array["vbtab-26-circle-dotted-letter-z"] = 'Circle Dotted Letter Z';
		$email_array["vbtab-26-circle-letter-a"] = 'Circle Letter A';
		$email_array["vbtab-26-circle-letter-b"] = 'Circle Letter B';
		$email_array["vbtab-26-circle-letter-c"] = 'Circle Letter C';
		$email_array["vbtab-26-circle-letter-d"] = 'Circle Letter D';
		$email_array["vbtab-26-circle-letter-e"] = 'Circle Letter E';
		$email_array["vbtab-26-circle-letter-f"] = 'Circle Letter F';
		$email_array["vbtab-26-circle-letter-g"] = 'Circle Letter G';
		$email_array["vbtab-26-circle-letter-h"] = 'Circle Letter H';
		$email_array["vbtab-26-circle-letter-i"] = 'Circle Letter I';
		$email_array["vbtab-26-circle-letter-j"] = 'Circle Letter J';
		$email_array["vbtab-26-circle-letter-k"] = 'Circle Letter K';
		$email_array["vbtab-26-circle-letter-l"] = 'Circle Letter L';
		$email_array["vbtab-26-circle-letter-m"] = 'Circle Letter M';
		$email_array["vbtab-26-circle-letter-n"] = 'Circle Letter N';
		$email_array["vbtab-26-circle-letter-o"] = 'Circle Letter O';
		$email_array["vbtab-26-circle-letter-p"] = 'Circle Letter P';
		$email_array["vbtab-26-circle-letter-q"] = 'Circle Letter Q';
		$email_array["vbtab-26-circle-letter-r"] = 'Circle Letter R';
		$email_array["vbtab-26-circle-letter-s"] = 'Circle Letter S';
		$email_array["vbtab-26-circle-letter-t"] = 'Circle Letter T';
		$email_array["vbtab-26-circle-letter-u"] = 'Circle Letter U';
		$email_array["vbtab-26-circle-letter-v"] = 'Circle Letter V';
		$email_array["vbtab-26-circle-letter-w"] = 'Circle Letter W';
		$email_array["vbtab-26-circle-letter-x"] = 'Circle Letter X';
		$email_array["vbtab-26-circle-letter-y"] = 'Circle Letter Y';
		$email_array["vbtab-26-circle-letter-z"] = 'Circle Letter Z';
		/* tabler - tif26 */
		$email_array["vbtaf-26-square-letter-k"] = 'Square Letter K';
		$email_array["vbtaf-26-square-letter-l"] = 'Square Letter L';
		$email_array["vbtaf-26-square-letter-m"] = 'Square Letter M';
		$email_array["vbtaf-26-square-letter-n"] = 'Square Letter N';
		$email_array["vbtaf-26-square-letter-o"] = 'Square Letter O';
		$email_array["vbtaf-26-square-letter-p"] = 'Square Letter P';
		$email_array["vbtaf-26-square-letter-q"] = 'Square Letter Q';
		$email_array["vbtaf-26-square-letter-r"] = 'Square Letter R';
		$email_array["vbtaf-26-square-letter-s"] = 'Square Letter S';
		$email_array["vbtaf-26-square-letter-t"] = 'Square Letter T';
		$email_array["vbtaf-26-square-letter-u"] = 'Square Letter U';
		$email_array["vbtaf-26-square-letter-v"] = 'Square Letter V';
		$email_array["vbtaf-26-square-letter-w"] = 'Square Letter W';
		$email_array["vbtaf-26-square-letter-x"] = 'Square Letter X';
		$email_array["vbtaf-26-square-letter-y"] = 'Square Letter Y';
		$email_array["vbtaf-26-square-letter-z"] = 'Square Letter Z';
		$email_array["vbtaf-26-square-rounded-letter-a"] = 'Square Rounded Letter A';
		$email_array["vbtaf-26-square-rounded-letter-b"] = 'Square Rounded Letter B';
		$email_array["vbtaf-26-square-rounded-letter-c"] = 'Square Rounded Letter C';
		$email_array["vbtaf-26-square-rounded-letter-d"] = 'Square Rounded Letter D';
		$email_array["vbtaf-26-square-rounded-letter-e"] = 'Square Rounded Letter E';
		$email_array["vbtaf-26-square-rounded-letter-f"] = 'Square Rounded Letter F';
		$email_array["vbtaf-26-square-rounded-letter-g"] = 'Square Rounded Letter G';
		$email_array["vbtaf-26-square-rounded-letter-h"] = 'Square Rounded Letter H';
		$email_array["vbtaf-26-square-rounded-letter-i"] = 'Square Rounded Letter I';
		$email_array["vbtaf-26-square-rounded-letter-j"] = 'Square Rounded Letter J';
		$email_array["vbtaf-26-square-rounded-letter-k"] = 'Square Rounded Letter K';
		$email_array["vbtaf-26-square-rounded-letter-l"] = 'Square Rounded Letter L';
		$email_array["vbtaf-26-square-rounded-letter-m"] = 'Square Rounded Letter M';
		$email_array["vbtaf-26-square-rounded-letter-n"] = 'Square Rounded Letter N';
		$email_array["vbtaf-26-square-rounded-letter-o"] = 'Square Rounded Letter O';
		$email_array["vbtaf-26-square-rounded-letter-p"] = 'Square Rounded Letter P';
		$email_array["vbtaf-26-square-rounded-letter-q"] = 'Square Rounded Letter Q';
		$email_array["vbtaf-26-square-rounded-letter-r"] = 'Square Rounded Letter R';
		$email_array["vbtaf-26-square-rounded-letter-s"] = 'Square Rounded Letter S';
		$email_array["vbtaf-26-square-rounded-letter-t"] = 'Square Rounded Letter T';
		$email_array["vbtaf-26-square-rounded-letter-u"] = 'Square Rounded Letter U';
		$email_array["vbtaf-26-square-rounded-letter-v"] = 'Square Rounded Letter V';
		$email_array["vbtaf-26-square-rounded-letter-w"] = 'Square Rounded Letter W';
		$email_array["vbtaf-26-square-rounded-letter-x"] = 'Square Rounded Letter X';
		$email_array["vbtaf-26-square-rounded-letter-y"] = 'Square Rounded Letter Y';
		$email_array["vbtaf-26-square-rounded-letter-z"] = 'Square Rounded Letter Z';
		/* tabler - tic36 */
		$email_array["vbtac-36-hexagon-letter-a"] = 'Hexagon Letter A';
		$email_array["vbtac-36-hexagon-letter-b"] = 'Hexagon Letter B';
		$email_array["vbtac-36-hexagon-letter-c"] = 'Hexagon Letter C';
		$email_array["vbtac-36-hexagon-letter-d"] = 'Hexagon Letter D';
		$email_array["vbtac-36-hexagon-letter-e"] = 'Hexagon Letter E';
		$email_array["vbtac-36-hexagon-letter-f"] = 'Hexagon Letter F';
		$email_array["vbtac-36-hexagon-letter-g"] = 'Hexagon Letter G';
		$email_array["vbtac-36-hexagon-letter-h"] = 'Hexagon Letter H';
		$email_array["vbtac-36-hexagon-letter-i"] = 'Hexagon Letter I';
		$email_array["vbtac-36-hexagon-letter-j"] = 'Hexagon Letter J';
		$email_array["vbtac-36-hexagon-letter-k"] = 'Hexagon Letter K';
		$email_array["vbtac-36-hexagon-letter-l"] = 'Hexagon Letter L';
		$email_array["vbtac-36-hexagon-letter-m"] = 'Hexagon Letter M';
		$email_array["vbtac-36-hexagon-letter-n"] = 'Hexagon Letter N';
		$email_array["vbtac-36-hexagon-letter-o"] = 'Hexagon Letter O';
		$email_array["vbtac-36-hexagon-letter-p"] = 'Hexagon Letter P';
		$email_array["vbtac-36-hexagon-letter-q"] = 'Hexagon Letter Q';
		$email_array["vbtac-36-hexagon-letter-r"] = 'Hexagon Letter R';
		$email_array["vbtac-36-hexagon-letter-s"] = 'Hexagon Letter S';
		$email_array["vbtac-36-hexagon-letter-t"] = 'Hexagon Letter T';
		$email_array["vbtac-36-hexagon-letter-u"] = 'Hexagon Letter U';
		$email_array["vbtac-36-hexagon-letter-v"] = 'Hexagon Letter V';
		$email_array["vbtac-36-hexagon-letter-w"] = 'Hexagon Letter W';
		$email_array["vbtac-36-hexagon-letter-x"] = 'Hexagon Letter X';
		$email_array["vbtac-36-hexagon-letter-y"] = 'Hexagon Letter Y';
		$email_array["vbtac-36-hexagon-letter-z"] = 'Hexagon Letter Z';
		/* tabler - tic42 */
		$email_array["vbtac-42-inbox"] = 'Inbox';
		$email_array["vbtac-42-inbox-off"] = 'Inbox Off';
		/* tabler - vbtad-43 */
		$email_array["vbtad-43-record-mail"] = 'Record Mail';
		$email_array["vbtad-43-record-mail-off"] = 'Record Mail Off';
		/* tabler - tic48 */
		$email_array["vbtac-48-letter-a"] = 'Letter A';
		$email_array["vbtac-48-letter-a-small"] = 'Letter A Small';
		$email_array["vbtac-48-letter-b"] = 'Letter B';
		$email_array["vbtac-48-letter-b-small"] = 'Letter B Small';
		$email_array["vbtac-48-letter-c"] = 'Letter C';
		$email_array["vbtac-48-letter-c-small"] = 'Letter C Small';
		$email_array["vbtac-48-letter-case"] = 'Letter Case';
		$email_array["vbtac-48-letter-case-lower"] = 'Letter Case Lower';
		$email_array["vbtac-48-letter-case-toggle"] = 'Letter Case Toggle';
		$email_array["vbtac-48-letter-case-upper"] = 'Letter Case Upper';
		$email_array["vbtac-48-letter-d"] = 'Letter D';
		$email_array["vbtac-48-letter-d-small"] = 'Letter D Small';
		$email_array["vbtac-48-letter-e"] = 'Letter E';
		$email_array["vbtac-48-letter-e-small"] = 'Letter E Small';
		$email_array["vbtac-48-letter-f"] = 'Letter F';
		$email_array["vbtac-48-letter-f-small"] = 'Letter F Small';
		$email_array["vbtac-48-letter-g"] = 'Letter G';
		$email_array["vbtac-48-letter-g-small"] = 'Letter G Small';
		$email_array["vbtac-48-letter-h"] = 'Letter H';
		$email_array["vbtac-48-letter-h-small"] = 'Letter H Small';
		/* tabler - tic49 */
		$email_array["vbtac-49-letter-i"] = 'Letter I';
		$email_array["vbtac-49-letter-i-small"] = 'Letter I Small';
		$email_array["vbtac-49-letter-j"] = 'Letter J';
		$email_array["vbtac-49-letter-j-small"] = 'Letter J Small';
		$email_array["vbtac-49-letter-k"] = 'Letter K';
		$email_array["vbtac-49-letter-k-small"] = 'Letter K Small';
		$email_array["vbtac-49-letter-l"] = 'Letter L';
		$email_array["vbtac-49-letter-l-small"] = 'Letter L Small';
		$email_array["vbtac-49-letter-m"] = 'Letter M';
		$email_array["vbtac-49-letter-m-small"] = 'Letter M Small';
		$email_array["vbtac-49-letter-n"] = 'Letter N';
		$email_array["vbtac-49-letter-n-small"] = 'Letter N Small';
		$email_array["vbtac-49-letter-o"] = 'Letter O';
		$email_array["vbtac-49-letter-o-small"] = 'Letter O Small';
		$email_array["vbtac-49-letter-p"] = 'Letter P';
		$email_array["vbtac-49-letter-p-small"] = 'Letter P Small';
		$email_array["vbtac-49-letter-q"] = 'Letter Q';
		$email_array["vbtac-49-letter-q-small"] = 'Letter Q Small';
		$email_array["vbtac-49-letter-r"] = 'Letter R';
		$email_array["vbtac-49-letter-r-small"] = 'Letter R Small';
		$email_array["vbtac-49-letter-s"] = 'Letter S';
		$email_array["vbtac-49-letter-s-small"] = 'Letter S Small';
		/* vbicon - vbicon */
		$email_array["vbicon-email"] = 'Email';
		/* vbicon - vbextra8 */
		$email_array["vbextra8-email-5"] = 'Email 5';
	$email[__('Email','visual-builder')]=$email_array;
	
	/*************************************************************************************************************************************************************************
																				Cart
	**************************************************************************************************************************************************************************/
	$cart =[];
	$cart_array =[];		
	for ($i = 1; $i <=51; $i++) {
		$icon = ($i<= 4)? 'vbicon':'vbwc-1';		
		$cart_array["{$icon}-cart-{$i}"] = 'Cart '.$i;
 	}
		/* flaticon - fi9 */
		$cart_array["vbfl-9-shopping-cart"] = 'Shopping Cart';
		/* flaticon - fi44 */
		$cart_array["vbfl-44-shopping-bag"] = 'Shopping Bag';
		$cart_array["vbfl-44-shopping-bag-1"] = 'Shopping Bag 1';
		/* flaticon - fi47 */
		$cart_array["vbfl-47-shopping-bag"] = 'Shopping Bag';
		$cart_array["vbfl-47-shopping-cart"] = 'Shopping Cart';
		/* fontawesome - fa4 */
		$cart_array["vbfo-4-shopping-cart"] = 'Shopping Cart';
		/* fontawesome - fa29 */
		$cart_array["vbfo-29-shopping-bag"] = 'Shopping Bag';
		$cart_array["vbfo-29-shopping-basket"] = 'Shopping Basket';
		/* phosphor - phf6 */
		$cart_array["vbphf-6-basket"] = 'Basket';
		/* phosphor - pht7 */
		$cart_array["vbpht-7-basket"] = 'Basket';
		/* phosphor - phf54 */
		$cart_array["vbphf-54-shopping-bag"] = 'Shopping Bag';
		$cart_array["vbphf-54-shopping-bag-open"] = 'Shopping Bag Open';
		$cart_array["vbphf-54-shopping-cart"] = 'Shopping Cart';
		$cart_array["vbphf-54-shopping-cart-simple"] = 'Shopping Cart Simple';
		/* phosphor - phf63 */
		$cart_array["vbphf-63-trolley"] = 'Trolley';
		$cart_array["vbphf-63-trolley-suitcase"] = 'Trolley Suitcase';
		/* phosphor - pht67 */
		$cart_array["vbpht-67-shopping-bag"] = 'Shopping Bag';
		$cart_array["vbpht-67-shopping-bag-open"] = 'Shopping Bag Open';
		$cart_array["vbpht-67-shopping-cart"] = 'Shopping Cart';
		$cart_array["vbpht-67-shopping-cart-simple"] = 'Shopping Cart Simple';
		/* phosphor - pht78 */
		$cart_array["vbpht-78-trolley"] = 'Trolley';
		$cart_array["vbpht-78-trolley-suitcase"] = 'Trolley Suitcase';
		/* remixicon - re42 */
		$cart_array["vbre-42-shopping-bag-2-fill"] = 'Shopping Bag 2 Fill';
		$cart_array["vbre-42-shopping-bag-2-line"] = 'Shopping Bag 2 Line';
		$cart_array["vbre-42-shopping-bag-3-fill"] = 'Shopping Bag 3 Fill';
		$cart_array["vbre-42-shopping-bag-3-line"] = 'Shopping Bag 3 Line';
		$cart_array["vbre-42-shopping-bag-fill"] = 'Shopping Bag Fill';
		$cart_array["vbre-42-shopping-bag-line"] = 'Shopping Bag Line';
		$cart_array["vbre-42-shopping-basket-2-fill"] = 'Shopping Basket 2 Fill';
		$cart_array["vbre-42-shopping-basket-2-line"] = 'Shopping Basket 2 Line';
		$cart_array["vbre-42-shopping-basket-fill"] = 'Shopping Basket Fill';
		$cart_array["vbre-42-shopping-basket-line"] = 'Shopping Basket Line';
		$cart_array["vbre-42-shopping-cart-2-fill"] = 'Shopping Cart 2 Fill';
		$cart_array["vbre-42-shopping-cart-2-line"] = 'Shopping Cart 2 Line';
		$cart_array["vbre-42-shopping-cart-fill"] = 'Shopping Cart Fill';
		$cart_array["vbre-42-shopping-cart-line"] = 'Shopping Cart Line';
		/* tabler - tif4 */
		$cart_array["vbtaf-4-basket"] = 'Basket';
		/* tabler - tie10 */
		$cart_array["vbtae-10-shopping-bag-minus"] = 'Shopping Bag Minus';
		$cart_array["vbtae-10-shopping-bag-plus"] = 'Shopping Bag Plus';
		$cart_array["vbtae-10-shopping-bag-search"] = 'Shopping Bag Search';
		$cart_array["vbtae-10-shopping-bag-x"] = 'Shopping Bag X';
		$cart_array["vbtae-10-shopping-cart"] = 'Shopping Cart';
		$cart_array["vbtae-10-shopping-cart-bolt"] = 'Shopping Cart Bolt';
		$cart_array["vbtae-10-shopping-cart-cancel"] = 'Shopping Cart Cancel';
		$cart_array["vbtae-10-shopping-cart-code"] = 'Shopping Cart Code';
		$cart_array["vbtae-10-shopping-cart-cog"] = 'Shopping Cart Cog';
		$cart_array["vbtae-10-shopping-cart-copy"] = 'Shopping Cart Copy';
		$cart_array["vbtae-10-shopping-cart-discount"] = 'Shopping Cart Discount';
		$cart_array["vbtae-10-shopping-cart-dollar"] = 'Shopping Cart Dollar';
		$cart_array["vbtae-10-shopping-cart-down"] = 'Shopping Cart Down';
		$cart_array["vbtae-10-shopping-cart-exclamation"] = 'Shopping Cart Exclamation';
		$cart_array["vbtae-10-shopping-cart-minus"] = 'Shopping Cart Minus';
		$cart_array["vbtae-10-shopping-cart-off"] = 'Shopping Cart Off';
		$cart_array["vbtae-10-shopping-cart-pause"] = 'Shopping Cart Pause';
		$cart_array["vbtae-10-shopping-cart-pin"] = 'Shopping Cart Pin';
		$cart_array["vbtae-10-shopping-cart-question"] = 'Shopping Cart Question';
		$cart_array["vbtae-10-shopping-cart-search"] = 'Shopping Cart Search';
		$cart_array["vbtae-10-shopping-cart-share"] = 'Shopping Cart Share';
		$cart_array["vbtae-10-shopping-cart-star"] = 'Shopping Cart Star';
		$cart_array["vbtae-10-shopping-cart-up"] = 'Shopping Cart Up';
		$cart_array["vbtae-10-shopping-cart-x"] = 'Shopping Cart X';
		/* tabler - tia17 */
		$cart_array["vbtaa-17-basket-question"] = 'Basket Question';
		$cart_array["vbtaa-17-basket-search"] = 'Basket Search';
		$cart_array["vbtaa-17-basket-share"] = 'Basket Share';
		$cart_array["vbtaa-17-basket-star"] = 'Basket Star';
		$cart_array["vbtaa-17-basket-up"] = 'Basket Up';
		$cart_array["vbtaa-17-basket-x"] = 'Basket X';
		/* tabler - tic27 */
		$cart_array["vbtac-27-garden-cart"] = 'Garden Cart';
		$cart_array["vbtac-27-garden-cart-off"] = 'Garden Cart Off';
		/* tabler - tif28 */
		$cart_array["vbtaf-28-trolley"] = 'Trolley';
		/* tabler - tie31 */
		$cart_array["vbtae-31-trolley"] = 'Trolley';
	$cart[__('Cart','visual-builder')]=$cart_array;
		
	/*************************************************************************************************************************************************************************
																				Add to Cart
	**************************************************************************************************************************************************************************/
	$add_cart =[];
	$add_cart_array =[];		
	for ($i = 1; $i <=35; $i++) {
		$icon = ($i<= 4)? 'vbicon':'vbwc-2';		
		$add_cart_array["{$icon}-add-cart-{$i}"] = 'Add to Cart '.$i;
 	}
		/* lucide - lu125 */
		$add_cart_array["vblu-125-shopping-cart-plus"] = 'Shopping Cart Plus';
		/* tabler - tia16 */
		$add_cart_array["vbtaa-16-basket-plus"] = 'Basket Plus';
	$add_cart[__('Add to Cart','visual-builder')]=$add_cart_array;
	
	/*************************************************************************************************************************************************************************
																				Added to Cart
	**************************************************************************************************************************************************************************/
	$added_cart =[];
	$added_cart_array =[];		
	for ($i = 1; $i <=35; $i++) {
		$icon = ($i<= 4)? 'vbicon':'vbwc-3';		
		$added_cart_array["{$icon}-added-cart-{$i}"] = 'Added to Cart '.$i;
 	}
		/* bootstrap - bo7 */
		$added_cart_array["vbbo-7-cart-check"] = 'Cart Check';
		$added_cart_array["vbbo-7-cart-check-fill"] = 'Cart Check Fill';
		/* fontawesome - fa23 */
		$added_cart_array["vbfo-23-cart-arrow-down"] = 'Cart Arrow Down';
	$added_cart[__('Added to Cart','visual-builder')]=$added_cart_array;
	
	/*************************************************************************************************************************************************************************
																				Wish
	**************************************************************************************************************************************************************************/
	$wish =[];
	$wish_array =[];		
	for ($i = 1; $i <=27; $i++) {
		$icon = ($i<= 6)? 'vbicon':'vbwc-4';		
		$wish_array["{$icon}-wish-{$i}"] = 'Wishlist '.$i;
 	}
		/* bootstrap - bo3 */
		$wish_array["vbbo-3-bookmark-heart"] = 'Bookmark Heart';
		$wish_array["vbbo-3-bookmark-heart-fill"] = 'Bookmark Heart Fill';
		/* bootstrap - bo18 */
		$wish_array["vbbo-18-heart"] = 'Heart';
		$wish_array["vbbo-18-heart-half"] = 'Heart Half';
		/* bootstrap - bo38 */
		$wish_array["vbbo-38-arrow-through-heart"] = 'Arrow Through Heart';
		$wish_array["vbbo-38-arrow-through-heart-fill"] = 'Arrow Through Heart Fill';
		$wish_array["vbbo-38-bag-heart"] = 'Bag Heart';
		$wish_array["vbbo-38-bag-heart-fill"] = 'Bag Heart Fill';
		$wish_array["vbbo-38-balloon-heart"] = 'Balloon Heart';
		$wish_array["vbbo-38-balloon-heart-fill"] = 'Balloon Heart Fill';
		$wish_array["vbbo-38-box2-heart"] = 'Box2 Heart';
		$wish_array["vbbo-38-box2-heart-fill"] = 'Box2 Heart Fill';
		$wish_array["vbbo-38-calendar-heart"] = 'Calendar Heart';
		$wish_array["vbbo-38-calendar-heart-fill"] = 'Calendar Heart Fill';
		$wish_array["vbbo-38-calendar2-heart"] = 'Calendar2 Heart';
		$wish_array["vbbo-38-calendar2-heart-fill"] = 'Calendar2 Heart Fill';
		$wish_array["vbbo-38-chat-heart"] = 'Chat Heart';
		$wish_array["vbbo-38-chat-heart-fill"] = 'Chat Heart Fill';
		$wish_array["vbbo-38-chat-left-heart"] = 'Chat Left Heart';
		$wish_array["vbbo-38-chat-left-heart-fill"] = 'Chat Left Heart Fill';
		$wish_array["vbbo-38-chat-right-heart"] = 'Chat Right Heart';
		$wish_array["vbbo-38-chat-right-heart-fill"] = 'Chat Right Heart Fill';
		$wish_array["vbbo-38-chat-square-heart"] = 'Chat Square Heart';
		$wish_array["vbbo-38-chat-square-heart-fill"] = 'Chat Square Heart Fill';
		$wish_array["vbbo-38-clipboard-heart-fill"] = 'Clipboard Heart Fill';
		/* bootstrap - bo39 */
		$wish_array["vbbo-39-clipboard-heart"] = 'Clipboard Heart';
		$wish_array["vbbo-39-clipboard2-heart"] = 'Clipboard2 Heart';
		$wish_array["vbbo-39-clipboard2-heart-fill"] = 'Clipboard2 Heart Fill';
		$wish_array["vbbo-39-envelope-heart"] = 'Envelope Heart';
		$wish_array["vbbo-39-envelope-heart-fill"] = 'Envelope Heart Fill';
		$wish_array["vbbo-39-envelope-open-heart"] = 'Envelope Open Heart';
		$wish_array["vbbo-39-envelope-open-heart-fill"] = 'Envelope Open Heart Fill';
		$wish_array["vbbo-39-envelope-paper-heart"] = 'Envelope Paper Heart';
		$wish_array["vbbo-39-envelope-paper-heart-fill"] = 'Envelope Paper Heart Fill';
		/* bootstrap - bo41 */
		$wish_array["vbbo-41-heart-arrow"] = 'Heart Arrow';
		$wish_array["vbbo-41-heart-pulse"] = 'Heart Pulse';
		$wish_array["vbbo-41-heart-pulse-fill"] = 'Heart Pulse Fill';
		$wish_array["vbbo-41-house-heart"] = 'House Heart';
		$wish_array["vbbo-41-house-heart-fill"] = 'House Heart Fill';
		$wish_array["vbbo-41-person-heart"] = 'Person Heart';
		$wish_array["vbbo-41-postage-heart"] = 'Postage Heart';
		$wish_array["vbbo-41-postage-heart-fill"] = 'Postage Heart Fill';
		/* bootstrap - bo42 */
		$wish_array["vbbo-42-postcard-heart"] = 'Postcard Heart';
		$wish_array["vbbo-42-postcard-heart-fill"] = 'Postcard Heart Fill';
		$wish_array["vbbo-42-search-heart"] = 'Search Heart';
		$wish_array["vbbo-42-search-heart-fill"] = 'Search Heart Fill';
		/* flaticon - fi46 */
		$wish_array["vbfl-46-heart"] = 'Heart';
		$wish_array["vbfl-46-like"] = 'Like';
		/* lucide - lu18 */
		$wish_array["vblu-18-book-heart"] = 'Book Heart';
		/* lucide - lu25 */
		$wish_array["vblu-25-calendar-heart"] = 'Calendar Heart';
		/* lucide - lu55 */
		$wish_array["vblu-55-file-heart"] = 'File Heart';
		/* lucide - lu61 */
		$wish_array["vblu-61-folder-heart"] = 'Folder Heart';
		/* lucide - lu71 */
		$wish_array["vblu-71-hand-heart"] = 'Hand Heart';
		/* lucide - lu73 */
		$wish_array["vblu-73-heart-crack"] = 'Heart Crack';
		$wish_array["vblu-73-heart-handshake"] = 'Heart Handshake';
		/* lucide - lu74 */
		$wish_array["vblu-74-heart"] = 'Heart';
		$wish_array["vblu-74-heart-minus"] = 'Heart Minus';
		$wish_array["vblu-74-heart-off"] = 'Heart Off';
		$wish_array["vblu-74-heart-plus"] = 'Heart Plus';
		$wish_array["vblu-74-heart-pulse"] = 'Heart Pulse';
		$wish_array["vblu-74-heart-x"] = 'Heart X';
		/* lucide - lu76 */
		$wish_array["vblu-76-house-heart"] = 'House Heart';
		/* lucide - lu92 */
		$wish_array["vblu-92-message-square-heart"] = 'Message Square Heart';
		/* lucide - lu119 */
		$wish_array["vblu-119-scan-heart"] = 'Scan Heart';
		/* metrizeicon - me7 */
		$wish_array["vbme-7-heart"] = 'Heart';
		$wish_array["vbme-7-like-add"] = 'Like Add';
		$wish_array["vbme-7-like-ban"] = 'Like Ban';
		$wish_array["vbme-7-like-close"] = 'Like Close';
		$wish_array["vbme-7-like-download"] = 'Like Download';
		$wish_array["vbme-7-like-remove"] = 'Like Remove';
		$wish_array["vbme-7-like-upload"] = 'Like Upload';
		/* phosphor - phf11 */
		$wish_array["vbphf-11-calendar-heart"] = 'Calendar Heart';
		/* phosphor - pht13 */
		$wish_array["vbpht-13-calendar-heart"] = 'Calendar Heart';
		/* phosphor - phf33 */
		$wish_array["vbphf-33-hand-heart"] = 'Hand Heart';
		/* phosphor - phf34 */
		$wish_array["vbphf-34-heart"] = 'Heart';
		$wish_array["vbphf-34-heart-break"] = 'Heart Break';
		$wish_array["vbphf-34-heart-half"] = 'Heart Half';
		$wish_array["vbphf-34-heart-straight"] = 'Heart Straight';
		$wish_array["vbphf-34-heart-straight-break"] = 'Heart Straight Break';
		/* phosphor - pht40 */
		$wish_array["vbpht-40-hand-heart"] = 'Hand Heart';
		/* phosphor - pht41 */
		$wish_array["vbpht-41-heart"] = 'Heart';
		$wish_array["vbpht-41-heart-break"] = 'Heart Break';
		/* phosphor - pht42 */
		$wish_array["vbpht-42-heart-half"] = 'Heart Half';
		$wish_array["vbpht-42-heart-straight"] = 'Heart Straight';
		$wish_array["vbpht-42-heart-straight-break"] = 'Heart Straight Break';
		/* remixicon - re8 */
		$wish_array["vbre-8-chat-heart-fill"] = 'Chat Heart Fill';
		$wish_array["vbre-8-chat-heart-line"] = 'Chat Heart Line';
		/* remixicon - re23 */
		$wish_array["vbre-23-hand-heart-fill"] = 'Hand Heart Fill';
		$wish_array["vbre-23-hand-heart-line"] = 'Hand Heart Line';
		/* remixicon - re24 */
		$wish_array["vbre-24-heart-2-fill"] = 'Heart 2 Fill';
		$wish_array["vbre-24-heart-2-line"] = 'Heart 2 Line';
		$wish_array["vbre-24-heart-3-fill"] = 'Heart 3 Fill';
		$wish_array["vbre-24-heart-3-line"] = 'Heart 3 Line';
		$wish_array["vbre-24-heart-fill"] = 'Heart Fill';
		$wish_array["vbre-24-heart-line"] = 'Heart Line';
		$wish_array["vbre-24-heart-pulse-fill"] = 'Heart Pulse Fill';
		$wish_array["vbre-24-heart-pulse-line"] = 'Heart Pulse Line';
		$wish_array["vbre-24-home-heart-fill"] = 'Home Heart Fill';
		$wish_array["vbre-24-home-heart-line"] = 'Home Heart Line';
		/* tabler - tic1 */
		$wish_array["vbtac-1-device-heart-monitor"] = 'Device Heart Monitor';
		$wish_array["vbtac-1-device-imac-heart"] = 'Device Imac Heart';
		/* tabler - tic2 */
		$wish_array["vbtac-2-device-ipad-heart"] = 'Device Ipad Heart';
		$wish_array["vbtac-2-device-ipad-horizontal-heart"] = 'Device Ipad Horizontal Heart';
		/* tabler - tic3 */
		$wish_array["vbtac-3-device-mobile-heart"] = 'Device Mobile Heart';
		/* tabler - tic4 */
		$wish_array["vbtac-4-device-tablet-heart"] = 'Device Tablet Heart';
		/* tabler - tic5 */
		$wish_array["vbtac-5-device-watch-heart"] = 'Device Watch Heart';
		/* tabler - tic6 */
		$wish_array["vbtac-6-devices-heart"] = 'Devices Heart';
		/* tabler - tie6 */
		$wish_array["vbtae-6-settings-heart"] = 'Settings Heart';
		/* tabler - tib7 */
		$wish_array["vbtab-7-brand-wish"] = 'Brand Wish';
		/* tabler - tic10 */
		$wish_array["vbtac-10-droplet-heart"] = 'Droplet Heart';
		/* tabler - vbtad-13 */
		$wish_array["vbtad-13-message-2-heart"] = 'Message 2 Heart';
		/* tabler - tif13 */
		$wish_array["vbtaf-13-device-heart-monitor"] = 'Device Heart Monitor';
		/* tabler - tib14 */
		$wish_array["vbtab-14-calendar-heart"] = 'Calendar Heart';
		/* tabler - vbtad-14 */
		$wish_array["vbtad-14-message-circle-heart"] = 'Message Circle Heart';
		/* tabler - tib15 */
		$wish_array["vbtab-15-camera-heart"] = 'Camera Heart';
		/* tabler - tic15 */
		$wish_array["vbtac-15-eye-heart"] = 'Eye Heart';
		/* tabler - vbtad-15 */
		$wish_array["vbtad-15-message-heart"] = 'Message Heart';
		/* tabler - tic17 */
		$wish_array["vbtac-17-file-like"] = 'File Like';
		/* tabler - vbtad-17 */
		$wish_array["vbtad-17-moneybag-heart"] = 'Moneybag Heart';
		/* tabler - tib18 */
		$wish_array["vbtab-18-cash-banknote-heart"] = 'Cash Banknote Heart';
		/* tabler - tia19 */
		$wish_array["vbtaa-19-bell-heart"] = 'Bell Heart';
		/* tabler - vbtad-19 */
		$wish_array["vbtad-19-mood-heart"] = 'Mood Heart';
		/* tabler - tic22 */
		$wish_array["vbtac-22-flag-heart"] = 'Flag Heart';
		/* tabler - vbtad-22 */
		$wish_array["vbtad-22-music-heart"] = 'Music Heart';
		$wish_array["vbtad-22-navigation-heart"] = 'Navigation Heart';
		/* tabler - tie22 */
		$wish_array["vbtae-22-table-heart"] = 'Table Heart';
		/* tabler - tic25 */
		$wish_array["vbtac-25-folder-heart"] = 'Folder Heart';
		/* tabler - tib28 */
		$wish_array["vbtab-28-clipboard-heart"] = 'Clipboard Heart';
		/* tabler - tib30 */
		$wish_array["vbtab-30-clock-heart"] = 'Clock Heart';
		/* tabler - vbtad-30 */
		$wish_array["vbtad-30-pencil-heart"] = 'Pencil Heart';
		/* tabler - tic33 */
		$wish_array["vbtac-33-heart"] = 'Heart';
		$wish_array["vbtac-33-heart-bitcoin"] = 'Heart Bitcoin';
		$wish_array["vbtac-33-heart-bolt"] = 'Heart Bolt';
		$wish_array["vbtac-33-heart-broken"] = 'Heart Broken';
		$wish_array["vbtac-33-heart-cancel"] = 'Heart Cancel';
		/* tabler - vbtad-33 */
		$wish_array["vbtad-33-photo-heart"] = 'Photo Heart';
		/* tabler - tic34 */
		$wish_array["vbtac-34-heart-code"] = 'Heart Code';
		$wish_array["vbtac-34-heart-cog"] = 'Heart Cog';
		$wish_array["vbtac-34-heart-discount"] = 'Heart Discount';
		$wish_array["vbtac-34-heart-dollar"] = 'Heart Dollar';
		$wish_array["vbtac-34-heart-down"] = 'Heart Down';
		$wish_array["vbtac-34-heart-exclamation"] = 'Heart Exclamation';
		$wish_array["vbtac-34-heart-handshake"] = 'Heart Handshake';
		$wish_array["vbtac-34-heart-minus"] = 'Heart Minus';
		$wish_array["vbtac-34-heart-off"] = 'Heart Off';
		$wish_array["vbtac-34-heart-pause"] = 'Heart Pause';
		$wish_array["vbtac-34-heart-pin"] = 'Heart Pin';
		$wish_array["vbtac-34-heart-plus"] = 'Heart Plus';
		$wish_array["vbtac-34-heart-question"] = 'Heart Question';
		$wish_array["vbtac-34-heart-rate-monitor"] = 'Heart Rate Monitor';
		$wish_array["vbtac-34-heart-search"] = 'Heart Search';
		$wish_array["vbtac-34-heart-share"] = 'Heart Share';
		$wish_array["vbtac-34-heart-spark"] = 'Heart Spark';
		$wish_array["vbtac-34-heart-star"] = 'Heart Star';
		/* tabler - tic38 */
		$wish_array["vbtac-38-home-heart"] = 'Home Heart';
		/* tabler - vbtad-38 */
		$wish_array["vbtad-38-pointer-heart"] = 'Pointer Heart';
		/* tabler - tib43 */
		$wish_array["vbtab-43-database-heart"] = 'Database Heart';
		/* tabler - tib45 */
		$wish_array["vbtab-45-device-desktop-heart"] = 'Device Desktop Heart';
		/* typcn - ty8 */
		$wish_array["vbty-8-heart"] = 'Heart';
		$wish_array["vbty-8-heart-full-outline"] = 'Heart Full Outline';
		$wish_array["vbty-8-heart-half-outline"] = 'Heart Half Outline';
		$wish_array["vbty-8-heart-outline"] = 'Heart Outline';
	$wish[__('Wishlist','visual-builder')]=$wish_array;		
	
	/*************************************************************************************************************************************************************************
																				AddWish
	**************************************************************************************************************************************************************************/
	$added_wish =[];
	$added_wish_array =[];		
	for ($i = 1; $i <=25; $i++) {
		$icon = ($i<= 4)? 'vbicon':'vbwc-5';		
		$added_wish_array["{$icon}-added-wish-{$i}"] = 'Added to Wishlist '.$i;
 	}
		/* remixicon - re68 */
		$added_wish_array["vbre-68-heart-add-2-fill"] = 'Heart Add 2 Fill';
		$added_wish_array["vbre-68-heart-add-2-line"] = 'Heart Add 2 Line';
	$added_wish[__('Added to Wishlist','visual-builder')]=$added_wish_array;		
	/*************************************************************************************************************************************************************************
																				compare
	**************************************************************************************************************************************************************************/
	$compare =[];
	$compare_array =[];		
	for ($i = 1; $i <=124; $i++) {
		$icon = ($i<= 37)? 'vbicon':'vbwc-6';		
		$compare_array["{$icon}-compare-{$i}"] = 'Compare '.$i;
 	}
		/* flaticon - fi48 */
		$compare_array["vbfl-48-data-transfer"] = 'Data Transfer';
		/* lucide - lu66 */
		$compare_array["vblu-66-git-compare"] = 'Git Compare';
		$compare_array["vblu-66-git-compare-arrows"] = 'Git Compare Arrows';
		/* lucide - lu126 */
		$compare_array["vblu-126-shuffle"] = 'Shuffle';
		/* phosphor - phf59 */
		$compare_array["vbphf-59-swap"] = 'Swap';
		/* phosphor - pht73 */
		$compare_array["vbpht-73-swap"] = 'Swap';
		/* remixicon - re46 */
		$compare_array["vbre-46-swap-box-fill"] = 'Swap Box Fill';
		$compare_array["vbre-46-swap-box-line"] = 'Swap Box Line';
		$compare_array["vbre-46-swap-fill"] = 'Swap Fill';
		$compare_array["vbre-46-swap-line"] = 'Swap Line';
		/* remixicon - re58 */
		$compare_array["vbre-58-token-swap-fill"] = 'Token Swap Fill';
		$compare_array["vbre-58-token-swap-line"] = 'Token Swap Line';
		/* remixicon - re66 */
		$compare_array["vbre-66-swap-2-fill"] = 'Swap 2 Fill';
		$compare_array["vbre-66-swap-2-line"] = 'Swap 2 Line';
		$compare_array["vbre-66-swap-3-fill"] = 'Swap 3 Fill';
		$compare_array["vbre-66-swap-3-line"] = 'Swap 3 Line';
		/* tabler - tia11 */
		$compare_array["vbtaa-11-arrows-shuffle"] = 'Arrows Shuffle';
		$compare_array["vbtaa-11-arrows-shuffle-2"] = 'Arrows Shuffle 2';
		$compare_array["vbtaa-11-arrows-transfer-down"] = 'Arrows Transfer Down';
		$compare_array["vbtaa-11-arrows-transfer-up"] = 'Arrows Transfer Up';
		$compare_array["vbtaa-11-arrows-transfer-up-down"] = 'Arrows Transfer Up Down';
		/* tabler - tic29 */
		$compare_array["vbtac-29-git-compare"] = 'Git Compare';
		/* tabler - tie30 */
		$compare_array["vbtae-30-transfer"] = 'Transfer';
		$compare_array["vbtae-30-transfer-in"] = 'Transfer In';
		$compare_array["vbtae-30-transfer-out"] = 'Transfer Out';
		$compare_array["vbtae-30-transfer-vertical"] = 'Transfer Vertical';
		/* tabler - tie38 */
		$compare_array["vbtae-38-vs"] = 'Vs';
		/* typcn - ty2 */
		$compare_array["vbty-2-arrow-shuffle"] = 'Arrow Shuffle';
		/* vbicon - vbwc6 */
		$compare_array["vbwc6-compare-125"] = 'Compare 125';
		$compare_array["vbwc6-compare-126"] = 'Compare 126';
		$compare_array["vbwc6-compare-127"] = 'Compare 127';
	$compare[__('Compare','visual-builder')]=$compare_array;		
	/*************************************************************************************************************************************************************************
																				zoom
	**************************************************************************************************************************************************************************/
	$zoom =[];
	$zoom_array =[];		
	for ($i = 1; $i <=22; $i++) {
		$icon = ($i<= 3)? 'vbicon':'vbwc-7';		
		$zoom_array["{$icon}-zoom-{$i}"] = 'Zoom '.$i;
 	}
		/* bootstrap - bo31 */
		$zoom_array["vbbo-31-zoom-in"] = 'Zoom In';
		$zoom_array["vbbo-31-zoom-out"] = 'Zoom Out';
		/* flaticon - fi32 */
		$zoom_array["vbfl-32-zoom-in"] = 'Zoom In';
		$zoom_array["vbfl-32-zoom-out"] = 'Zoom Out';
		/* fontawesome - fa1 */
		$zoom_array["vbfo-1-search-minus"] = 'Search Minus';
		$zoom_array["vbfo-1-search-plus"] = 'Search Plus';
		/* lucide - lu157 */
		$zoom_array["vblu-157-zoom-in"] = 'Zoom In';
		$zoom_array["vblu-157-zoom-out"] = 'Zoom Out';
		/* remixicon - re54 */
		$zoom_array["vbre-54-zoom-in-fill"] = 'Zoom In Fill';
		$zoom_array["vbre-54-zoom-in-line"] = 'Zoom In Line';
		$zoom_array["vbre-54-zoom-out-fill"] = 'Zoom Out Fill';
		$zoom_array["vbre-54-zoom-out-line"] = 'Zoom Out Line';
		/* tabler - tib8 */
		$zoom_array["vbtab-8-brand-zoom"] = 'Brand Zoom';
		/* tabler - tif29 */
		$zoom_array["vbtaf-29-zoom"] = 'Zoom';
		$zoom_array["vbtaf-29-zoom-cancel"] = 'Zoom Cancel';
		$zoom_array["vbtaf-29-zoom-check"] = 'Zoom Check';
		$zoom_array["vbtaf-29-zoom-code"] = 'Zoom Code';
		$zoom_array["vbtaf-29-zoom-exclamation"] = 'Zoom Exclamation';
		$zoom_array["vbtaf-29-zoom-in"] = 'Zoom In';
		$zoom_array["vbtaf-29-zoom-in-area"] = 'Zoom In Area';
		$zoom_array["vbtaf-29-zoom-money"] = 'Zoom Money';
		$zoom_array["vbtaf-29-zoom-out"] = 'Zoom Out';
		$zoom_array["vbtaf-29-zoom-out-area"] = 'Zoom Out Area';
		$zoom_array["vbtaf-29-zoom-pan"] = 'Zoom Pan';
		$zoom_array["vbtaf-29-zoom-question"] = 'Zoom Question';
		$zoom_array["vbtaf-29-zoom-scan"] = 'Zoom Scan';
		/* tabler - tie45 */
		$zoom_array["vbtae-45-zoom"] = 'Zoom';
		$zoom_array["vbtae-45-zoom-cancel"] = 'Zoom Cancel';
		$zoom_array["vbtae-45-zoom-check"] = 'Zoom Check';
		$zoom_array["vbtae-45-zoom-code"] = 'Zoom Code';
		$zoom_array["vbtae-45-zoom-exclamation"] = 'Zoom Exclamation';
		$zoom_array["vbtae-45-zoom-in"] = 'Zoom In';
		/* tabler - tie46 */
		$zoom_array["vbtae-46-zoom-in-area"] = 'Zoom In Area';
		$zoom_array["vbtae-46-zoom-money"] = 'Zoom Money';
		$zoom_array["vbtae-46-zoom-out"] = 'Zoom Out';
		$zoom_array["vbtae-46-zoom-out-area"] = 'Zoom Out Area';
		$zoom_array["vbtae-46-zoom-pan"] = 'Zoom Pan';
		$zoom_array["vbtae-46-zoom-question"] = 'Zoom Question';
		$zoom_array["vbtae-46-zoom-replace"] = 'Zoom Replace';
		$zoom_array["vbtae-46-zoom-reset"] = 'Zoom Reset';
		$zoom_array["vbtae-46-zoom-scan"] = 'Zoom Scan';
		/* typcn - ty21 */
		$zoom_array["vbty-21-zoom"] = 'Zoom';
		$zoom_array["vbty-21-zoom-in"] = 'Zoom In';
		$zoom_array["vbty-21-zoom-in-outline"] = 'Zoom In Outline';
		$zoom_array["vbty-21-zoom-out"] = 'Zoom Out';
		$zoom_array["vbty-21-zoom-out-outline"] = 'Zoom Out Outline';
		$zoom_array["vbty-21-zoom-outline"] = 'Zoom Outline';
	$zoom[__('Zoom','visual-builder')]=$zoom_array;		
		
	/*************************************************************************************************************************************************************************
																				Delivery
	**************************************************************************************************************************************************************************/
	$delivery =[];
	$delivery_array =[];		
	for ($i = 1; $i <=22; $i++) {
		$icon = ($i<= 3)? 'vbicon':'vbbe-1';		
		$delivery_array["{$icon}-delivery-{$i}"] = 'Delivery '.$i;
 	}
		/* bootstrap - bo29 */
		$delivery_array["vbbo-29-truck"] = 'Truck';
		$delivery_array["vbbo-29-truck-flatbed"] = 'Truck Flatbed';
		/* bootstrap - bo45 */
		$delivery_array["vbbo-45-truck-front"] = 'Truck Front';
		$delivery_array["vbbo-45-truck-front-fill"] = 'Truck Front Fill';
		/* lucide - lu144 */
		$delivery_array["vblu-144-truck"] = 'Truck';
		$delivery_array["vblu-144-truck-electric"] = 'Truck Electric';
		/* phosphor - phf26 */
		$delivery_array["vbphf-26-fire-truck"] = 'Fire Truck';
		/* phosphor - pht31 */
		$delivery_array["vbpht-31-fire-truck"] = 'Fire Truck';
		/* remixicon - re49 */
		$delivery_array["vbre-49-truck-fill"] = 'Truck Fill';
		$delivery_array["vbre-49-truck-line"] = 'Truck Line';
		/* tabler - tie1 */
		$delivery_array["vbtae-1-rv-truck"] = 'Rv Truck';
		/* tabler - tie32 */
		$delivery_array["vbtae-32-truck"] = 'Truck';
		$delivery_array["vbtae-32-truck-delivery"] = 'Truck Delivery';
		$delivery_array["vbtae-32-truck-loading"] = 'Truck Loading';
		$delivery_array["vbtae-32-truck-off"] = 'Truck Off';
		$delivery_array["vbtae-32-truck-return"] = 'Truck Return';
	$delivery[__('Delivery','visual-builder')]=$delivery_array;		
		
	/*************************************************************************************************************************************************************************
																				return
	**************************************************************************************************************************************************************************/
	$return =[];
	$return_array =[];		
	for ($i = 1; $i <=21; $i++) {
		$icon = ($i<= 3)? 'vbicon':'vbbe-2';		
		$return_array["{$icon}-return-{$i}"] = 'Return '.$i;
 	}
		/* bootstrap - bo1 */
		$return_array["vbbo-1-arrow-return-left"] = 'Arrow Return Left';
		$return_array["vbbo-1-arrow-return-right"] = 'Arrow Return Right';
		/* fontawesome - fa8 */
		$return_array["vbfo-8-rotate-left"] = 'Rotate Left';
		$return_array["vbfo-8-undo"] = 'Undo';
		/* fontawesome - fa9 */
		$return_array["vbfo-9-exchange"] = 'Exchange';
		/* fontawesome - fa10 */
		$return_array["vbfo-10-mail-reply"] = 'Mail Reply';
		$return_array["vbfo-10-mail-reply-all"] = 'Mail Reply All';
		$return_array["vbfo-10-reply"] = 'Reply';
		$return_array["vbfo-10-reply-all"] = 'Reply All';
		/* fontawesome - fa15 */
		$return_array["vbfo-15-stack-exchange"] = 'Stack Exchange';
		/* lucide - lu115 */
		$return_array["vblu-115-reply"] = 'Reply';
		$return_array["vblu-115-reply-all"] = 'Reply All';
		/* lucide - lu145 */
		$return_array["vblu-145-undo"] = 'Undo';
		$return_array["vblu-145-undo-2"] = 'Undo 2';
		$return_array["vblu-145-undo-dot"] = 'Undo Dot';
		/* phosphor - phf36 */
		$return_array["vbphf-36-key-return"] = 'Key Return';
		/* phosphor - pht44 */
		$return_array["vbpht-44-key-return"] = 'Key Return';
		/* remixicon - re16 */
		$return_array["vbre-16-exchange-box-fill"] = 'Exchange Box Fill';
		$return_array["vbre-16-exchange-box-line"] = 'Exchange Box Line';
		$return_array["vbre-16-exchange-cny-fill"] = 'Exchange Cny Fill';
		$return_array["vbre-16-exchange-cny-line"] = 'Exchange Cny Line';
		$return_array["vbre-16-exchange-dollar-fill"] = 'Exchange Dollar Fill';
		$return_array["vbre-16-exchange-dollar-line"] = 'Exchange Dollar Line';
		$return_array["vbre-16-exchange-fill"] = 'Exchange Fill';
		$return_array["vbre-16-exchange-funds-fill"] = 'Exchange Funds Fill';
		$return_array["vbre-16-exchange-funds-line"] = 'Exchange Funds Line';
		$return_array["vbre-16-exchange-line"] = 'Exchange Line';
		/* remixicon - re38 */
		$return_array["vbre-38-refund-2-fill"] = 'Refund 2 Fill';
		$return_array["vbre-38-refund-2-line"] = 'Refund 2 Line';
		$return_array["vbre-38-refund-fill"] = 'Refund Fill';
		$return_array["vbre-38-refund-line"] = 'Refund Line';
		$return_array["vbre-38-reply-all-fill"] = 'Reply All Fill';
		$return_array["vbre-38-reply-all-line"] = 'Reply All Line';
		$return_array["vbre-38-reply-fill"] = 'Reply Fill';
		$return_array["vbre-38-reply-line"] = 'Reply Line';
		/* tabler - tic13 */
		$return_array["vbtac-13-exchange"] = 'Exchange';
		$return_array["vbtac-13-exchange-off"] = 'Exchange Off';
		/* tabler - tif14 */
		$return_array["vbtaf-14-exchange"] = 'Exchange';
	$return[__('Delivery','visual-builder')]=$return_array;		
 		
	/*************************************************************************************************************************************************************************
																				Secure
	**************************************************************************************************************************************************************************/
	$secure =[];
	$secure_array =[];		
	for ($i = 1; $i <=26; $i++) {
		$icon = ($i<= 3)? 'vbicon':'vbbe-3';		
		$secure_array["{$icon}-secure-{$i}"] = 'Secure '.$i;
 	}
		/* bootstrap - bo13 */
		$secure_array["vbbo-13-file-earmark-lock"] = 'File Earmark Lock';
		$secure_array["vbbo-13-file-earmark-lock-fill"] = 'File Earmark Lock Fill';
		/* bootstrap - bo14 */
		$secure_array["vbbo-14-file-lock"] = 'File Lock';
		$secure_array["vbbo-14-file-lock-fill"] = 'File Lock Fill';
		/* bootstrap - bo25 */
		$secure_array["vbbo-25-shield"] = 'Shield';
		$secure_array["vbbo-25-shield-fill"] = 'Shield Fill';
		$secure_array["vbbo-25-shield-fill-minus"] = 'Shield Fill Minus';
		$secure_array["vbbo-25-shield-fill-plus"] = 'Shield Fill Plus';
		$secure_array["vbbo-25-shield-fill-x"] = 'Shield Fill X';
		$secure_array["vbbo-25-shield-lock"] = 'Shield Lock';
		$secure_array["vbbo-25-shield-lock-fill"] = 'Shield Lock Fill';
		$secure_array["vbbo-25-shield-minus"] = 'Shield Minus';
		$secure_array["vbbo-25-shield-plus"] = 'Shield Plus';
		$secure_array["vbbo-25-shield-shaded"] = 'Shield Shaded';
		$secure_array["vbbo-25-shield-slash"] = 'Shield Slash';
		$secure_array["vbbo-25-shield-slash-fill"] = 'Shield Slash Fill';
		$secure_array["vbbo-25-shield-x"] = 'Shield X';
		/* bootstrap - bo48 */
		$secure_array["vbbo-48-building-fill-lock"] = 'Building Fill Lock';
		$secure_array["vbbo-48-building-lock"] = 'Building Lock';
		/* bootstrap - bo50 */
		$secure_array["vbbo-50-database-fill-lock"] = 'Database Fill Lock';
		$secure_array["vbbo-50-database-lock"] = 'Database Lock';
		/* flaticon - fi19 */
		$secure_array["vbfl-19-lock"] = 'Lock';
		$secure_array["vbfl-19-lock-1"] = 'Lock 1';
		$secure_array["vbfl-19-locked"] = 'Locked';
		$secure_array["vbfl-19-locked-1"] = 'Locked 1';
		$secure_array["vbfl-19-locked-2"] = 'Locked 2';
		$secure_array["vbfl-19-locked-3"] = 'Locked 3';
		$secure_array["vbfl-19-locked-4"] = 'Locked 4';
		$secure_array["vbfl-19-locked-5"] = 'Locked 5';
		$secure_array["vbfl-19-locked-6"] = 'Locked 6';
		/* flaticon - fi43 */
		$secure_array["vbfl-43-password"] = 'Password';
		$secure_array["vbfl-43-shield"] = 'Shield';
		/* flaticon - fi61 */
		$secure_array["vbfl-61-privacy-policy"] = 'Privacy Policy';
		/* fontawesome - fa11 */
		$secure_array["vbfo-11-shield"] = 'Shield';
		/* lucide - lu21 */
		$secure_array["vblu-21-brick-wall-shield"] = 'Brick Wall Shield';
		/* lucide - lu48 */
		$secure_array["vblu-48-door-closed-locked"] = 'Door Closed Locked';
		/* lucide - lu86 */
		$secure_array["vblu-86-lock"] = 'Lock';
		$secure_array["vblu-86-lock-keyhole"] = 'Lock Keyhole';
		$secure_array["vblu-86-lock-keyhole-open"] = 'Lock Keyhole Open';
		$secure_array["vblu-86-lock-open"] = 'Lock Open';
		/* lucide - lu123 */
		$secure_array["vblu-123-shield-alert"] = 'Shield Alert';
		$secure_array["vblu-123-shield-ban"] = 'Shield Ban';
		$secure_array["vblu-123-shield-check"] = 'Shield Check';
		$secure_array["vblu-123-shield-close"] = 'Shield Close';
		$secure_array["vblu-123-shield-cog"] = 'Shield Cog';
		$secure_array["vblu-123-shield-cog-corner"] = 'Shield Cog Corner';
		$secure_array["vblu-123-shield-ellipsis"] = 'Shield Ellipsis';
		$secure_array["vblu-123-shield-half"] = 'Shield Half';
		$secure_array["vblu-123-shield-x"] = 'Shield X';
		/* lucide - lu124 */
		$secure_array["vblu-124-shield"] = 'Shield';
		$secure_array["vblu-124-shield-house"] = 'Shield House';
		$secure_array["vblu-124-shield-keyhole"] = 'Shield Keyhole';
		$secure_array["vblu-124-shield-lock"] = 'Shield Lock';
		$secure_array["vblu-124-shield-minus"] = 'Shield Minus';
		$secure_array["vblu-124-shield-off"] = 'Shield Off';
		$secure_array["vblu-124-shield-plus"] = 'Shield Plus';
		$secure_array["vblu-124-shield-question"] = 'Shield Question';
		$secure_array["vblu-124-shield-question-mark"] = 'Shield Question Mark';
		$secure_array["vblu-124-shield-user"] = 'Shield User';
		/* lucide - lu155 */
		$secure_array["vblu-155-wifi-lock"] = 'Wifi Lock';
		/* phosphor - phf25 */
		$secure_array["vbphf-25-file-lock"] = 'File Lock';
		/* phosphor - phf28 */
		$secure_array["vbphf-28-folder-lock"] = 'Folder Lock';
		$secure_array["vbphf-28-folder-simple-lock"] = 'Folder Simple Lock';
		/* phosphor - pht29 */
		$secure_array["vbpht-29-file-lock"] = 'File Lock';
		/* phosphor - pht33 */
		$secure_array["vbpht-33-folder-lock"] = 'Folder Lock';
		$secure_array["vbpht-33-folder-simple-lock"] = 'Folder Simple Lock';
		/* phosphor - phf38 */
		$secure_array["vbphf-38-lock"] = 'Lock';
		$secure_array["vbphf-38-lock-key"] = 'Lock Key';
		$secure_array["vbphf-38-lock-key-open"] = 'Lock Key Open';
		$secure_array["vbphf-38-lock-laminated"] = 'Lock Laminated';
		$secure_array["vbphf-38-lock-laminated-open"] = 'Lock Laminated Open';
		$secure_array["vbphf-38-lock-open"] = 'Lock Open';
		$secure_array["vbphf-38-lock-simple"] = 'Lock Simple';
		$secure_array["vbphf-38-lock-simple-open"] = 'Lock Simple Open';
		/* phosphor - phf45 */
		$secure_array["vbphf-45-password"] = 'Password';
		/* phosphor - pht47 */
		$secure_array["vbpht-47-lock"] = 'Lock';
		$secure_array["vbpht-47-lock-key"] = 'Lock Key';
		$secure_array["vbpht-47-lock-key-open"] = 'Lock Key Open';
		$secure_array["vbpht-47-lock-laminated"] = 'Lock Laminated';
		$secure_array["vbpht-47-lock-laminated-open"] = 'Lock Laminated Open';
		$secure_array["vbpht-47-lock-open"] = 'Lock Open';
		$secure_array["vbpht-47-lock-simple"] = 'Lock Simple';
		$secure_array["vbpht-47-lock-simple-open"] = 'Lock Simple Open';
		/* phosphor - phf53 */
		$secure_array["vbphf-53-security-camera"] = 'Security Camera';
		$secure_array["vbphf-53-shield"] = 'Shield';
		$secure_array["vbphf-53-shield-check"] = 'Shield Check';
		$secure_array["vbphf-53-shield-checkered"] = 'Shield Checkered';
		$secure_array["vbphf-53-shield-chevron"] = 'Shield Chevron';
		$secure_array["vbphf-53-shield-plus"] = 'Shield Plus';
		$secure_array["vbphf-53-shield-slash"] = 'Shield Slash';
		$secure_array["vbphf-53-shield-star"] = 'Shield Star';
		$secure_array["vbphf-53-shield-warning"] = 'Shield Warning';
		/* phosphor - pht55 */
		$secure_array["vbpht-55-password"] = 'Password';
		/* phosphor - pht66 */
		$secure_array["vbpht-66-shield"] = 'Shield';
		$secure_array["vbpht-66-shield-check"] = 'Shield Check';
		$secure_array["vbpht-66-shield-checkered"] = 'Shield Checkered';
		$secure_array["vbpht-66-shield-chevron"] = 'Shield Chevron';
		$secure_array["vbpht-66-shield-plus"] = 'Shield Plus';
		$secure_array["vbpht-66-shield-slash"] = 'Shield Slash';
		$secure_array["vbpht-66-shield-star"] = 'Shield Star';
		$secure_array["vbpht-66-shield-warning"] = 'Shield Warning';
		/* remixicon - re13 */
		$secure_array["vbre-13-door-lock-box-fill"] = 'Door Lock Box Fill';
		$secure_array["vbre-13-door-lock-box-line"] = 'Door Lock Box Line';
		$secure_array["vbre-13-door-lock-fill"] = 'Door Lock Fill';
		$secure_array["vbre-13-door-lock-line"] = 'Door Lock Line';
		/* remixicon - re18 */
		$secure_array["vbre-18-file-shield-2-fill"] = 'File Shield 2 Fill';
		$secure_array["vbre-18-file-shield-2-line"] = 'File Shield 2 Line';
		$secure_array["vbre-18-file-shield-fill"] = 'File Shield Fill';
		$secure_array["vbre-18-file-shield-line"] = 'File Shield Line';
		/* remixicon - re20 */
		$secure_array["vbre-20-folder-lock-fill"] = 'Folder Lock Fill';
		$secure_array["vbre-20-folder-lock-line"] = 'Folder Lock Line';
		$secure_array["vbre-20-folder-shield-2-fill"] = 'Folder Shield 2 Fill';
		$secure_array["vbre-20-folder-shield-2-line"] = 'Folder Shield 2 Line';
		$secure_array["vbre-20-folder-shield-fill"] = 'Folder Shield Fill';
		$secure_array["vbre-20-folder-shield-line"] = 'Folder Shield Line';
		/* remixicon - re39 */
		$secure_array["vbre-39-rotate-lock-fill"] = 'Rotate Lock Fill';
		$secure_array["vbre-39-rotate-lock-line"] = 'Rotate Lock Line';
		/* remixicon - re65 */
		$secure_array["vbre-65-lock-star-fill"] = 'Lock Star Fill';
		$secure_array["vbre-65-lock-star-line"] = 'Lock Star Line';
		/* tabler - vbtad-4 */
		$secure_array["vbtad-4-lock-exclamation"] = 'Lock Exclamation';
		$secure_array["vbtad-4-lock-minus"] = 'Lock Minus';
		$secure_array["vbtad-4-lock-off"] = 'Lock Off';
		$secure_array["vbtad-4-lock-open"] = 'Lock Open';
		$secure_array["vbtad-4-lock-open-2"] = 'Lock Open 2';
		$secure_array["vbtad-4-lock-open-off"] = 'Lock Open Off';
		$secure_array["vbtad-4-lock-password"] = 'Lock Password';
		$secure_array["vbtad-4-lock-pause"] = 'Lock Pause';
		$secure_array["vbtad-4-lock-pin"] = 'Lock Pin';
		$secure_array["vbtad-4-lock-plus"] = 'Lock Plus';
		$secure_array["vbtad-4-lock-question"] = 'Lock Question';
		$secure_array["vbtad-4-lock-search"] = 'Lock Search';
		$secure_array["vbtad-4-lock-share"] = 'Lock Share';
		$secure_array["vbtad-4-lock-square"] = 'Lock Square';
		$secure_array["vbtad-4-lock-square-rounded"] = 'Lock Square Rounded';
		$secure_array["vbtad-4-lock-star"] = 'Lock Star';
		$secure_array["vbtad-4-lock-up"] = 'Lock Up';
		$secure_array["vbtad-4-lock-x"] = 'Lock X';
		/* tabler - tie8 */
		$secure_array["vbtae-8-shield"] = 'Shield';
		$secure_array["vbtae-8-shield-bolt"] = 'Shield Bolt';
		$secure_array["vbtae-8-shield-cancel"] = 'Shield Cancel';
		$secure_array["vbtae-8-shield-check"] = 'Shield Check';
		$secure_array["vbtae-8-shield-checkered"] = 'Shield Checkered';
		$secure_array["vbtae-8-shield-chevron"] = 'Shield Chevron';
		$secure_array["vbtae-8-shield-code"] = 'Shield Code';
		$secure_array["vbtae-8-shield-cog"] = 'Shield Cog';
		$secure_array["vbtae-8-shield-dollar"] = 'Shield Dollar';
		$secure_array["vbtae-8-shield-down"] = 'Shield Down';
		$secure_array["vbtae-8-shield-exclamation"] = 'Shield Exclamation';
		$secure_array["vbtae-8-shield-half"] = 'Shield Half';
		$secure_array["vbtae-8-shield-lock"] = 'Shield Lock';
		$secure_array["vbtae-8-shield-minus"] = 'Shield Minus';
		$secure_array["vbtae-8-shield-off"] = 'Shield Off';
		$secure_array["vbtae-8-shield-pause"] = 'Shield Pause';
		/* tabler - tie9 */
		$secure_array["vbtae-9-shield-pin"] = 'Shield Pin';
		$secure_array["vbtae-9-shield-plus"] = 'Shield Plus';
		$secure_array["vbtae-9-shield-question"] = 'Shield Question';
		$secure_array["vbtae-9-shield-search"] = 'Shield Search';
		$secure_array["vbtae-9-shield-share"] = 'Shield Share';
		$secure_array["vbtae-9-shield-star"] = 'Shield Star';
		$secure_array["vbtae-9-shield-up"] = 'Shield Up';
		$secure_array["vbtae-9-shield-x"] = 'Shield X';
		/* tabler - tic18 */
		$secure_array["vbtac-18-file-text-shield"] = 'File Text Shield';
		/* tabler - tif24 */
		$secure_array["vbtaf-24-shield"] = 'Shield';
		$secure_array["vbtaf-24-shield-check"] = 'Shield Check';
		$secure_array["vbtaf-24-shield-checkered"] = 'Shield Checkered';
		$secure_array["vbtaf-24-shield-half"] = 'Shield Half';
		$secure_array["vbtaf-24-shield-lock"] = 'Shield Lock';
		/* tabler - vbtad-29 */
		$secure_array["vbtad-29-password"] = 'Password';
		$secure_array["vbtad-29-password-fingerprint"] = 'Password Fingerprint';
		$secure_array["vbtad-29-password-mobile-phone"] = 'Password Mobile Phone';
		$secure_array["vbtad-29-password-user"] = 'Password User';
		/* tabler - tib32 */
		$secure_array["vbtab-32-cloud-lock"] = 'Cloud Lock';
		$secure_array["vbtab-32-cloud-lock-open"] = 'Cloud Lock Open';
		/* tabler - tic39 */
		$secure_array["vbtac-39-home-lock"] = 'Home Lock';
		$secure_array["vbtac-39-home-shield"] = 'Home Shield';
	$secure[__('Secure','visual-builder')]=$secure_array;		
	/*************************************************************************************************************************************************************************
																				Support
	**************************************************************************************************************************************************************************/
	$support =[];
	$support_array =[];		
	for ($i = 1; $i <=37; $i++) {
		$icon = ($i<= 4)? 'vbicon':'vbbe-4';		
		$support_array["{$icon}-support-{$i}"] = 'Support '.$i;
 	}
		/* bootstrap - bo24 */
		$support_array["vbbo-24-question"] = 'Question';
		$support_array["vbbo-24-question-circle"] = 'Question Circle';
		$support_array["vbbo-24-question-diamond"] = 'Question Diamond';
		$support_array["vbbo-24-question-diamond-fill"] = 'Question Diamond Fill';
		$support_array["vbbo-24-question-octagon"] = 'Question Octagon';
		$support_array["vbbo-24-question-octagon-fill"] = 'Question Octagon Fill';
		$support_array["vbbo-24-question-square"] = 'Question Square';
		$support_array["vbbo-24-question-square-fill"] = 'Question Square Fill';
		/* bootstrap - bo32 */
		$support_array["vbbo-32-headset-vr"] = 'Headset Vr';
		$support_array["vbbo-32-question-lg"] = 'Question Lg';
		/* flaticon - fi4 */
		$support_array["vbfl-4-customer-service"] = 'Customer Service';
		/* flaticon - fi17 */
		$support_array["vbfl-17-help"] = 'Help';
		/* flaticon - fi38 */
		$support_array["vbfl-38-headphones"] = 'Headphones';
		/* flaticon - fi69 */
		$support_array["vbfl-69-help-1"] = 'Help 1';
		$support_array["vbfl-69-support-11"] = 'Support 11';
		/* flaticon - fi70 */
		$support_array["vbfl-70-question-4"] = 'Question 4';
		/* flaticon - fi71 */
		$support_array["vbfl-71-help"] = 'Help';
		/* flaticon - fi72 */
		$support_array["vbfl-72-question-3"] = 'Question 3';
		/* flaticon - fi73 */
		$support_array["vbfl-73-support-10"] = 'Support 10';
		$support_array["vbfl-73-support-8"] = 'Support 8';
		$support_array["vbfl-73-support-9"] = 'Support 9';
		/* flaticon - fi74 */
		$support_array["vbfl-74-support-6"] = 'Support 6';
		$support_array["vbfl-74-support-7"] = 'Support 7';
		/* flaticon - fi75 */
		$support_array["vbfl-75-support-5"] = 'Support 5';
		/* flaticon - fi76 */
		$support_array["vbfl-76-support-3"] = 'Support 3';
		$support_array["vbfl-76-support-4"] = 'Support 4';
		/* flaticon - fi77 */
		$support_array["vbfl-77-support-2"] = 'Support 2';
		/* flaticon - fi78 */
		$support_array["vbfl-78-support"] = 'Support';
		$support_array["vbfl-78-support-1"] = 'Support 1';
		/* flaticon - fi82 */
		$support_array["vbfl-82-question"] = 'Question';
		$support_array["vbfl-82-question-1"] = 'Question 1';
		/* fontawesome - fa18 */
		$support_array["vbfo-18-support"] = 'Support';
		/* fontawesome - fa30 */
		$support_array["vbfo-30-question-circle-o"] = 'Question Circle O';
		/* lucide - lu34 */
		$support_array["vblu-34-circle-help"] = 'Circle Help';
		$support_array["vblu-34-circle-question-mark"] = 'Circle Question Mark';
		$support_array["vblu-34-help-circle"] = 'Help Circle';
		/* lucide - lu91 */
		$support_array["vblu-91-message-circle-question"] = 'Message Circle Question';
		$support_array["vblu-91-message-circle-question-mark"] = 'Message Circle Question Mark';
		/* phosphor - pht62 */
		$support_array["vbpht-62-question"] = 'Question';
		$support_array["vbpht-62-question-mark"] = 'Question Mark';
		/* remixicon - re12 */
		$support_array["vbre-12-customer-service-2-fill"] = 'Customer Service 2 Fill';
		$support_array["vbre-12-customer-service-2-line"] = 'Customer Service 2 Line';
		$support_array["vbre-12-customer-service-fill"] = 'Customer Service Fill';
		$support_array["vbre-12-customer-service-line"] = 'Customer Service Line';
		/* remixicon - re37 */
		$support_array["vbre-37-question-answer-fill"] = 'Question Answer Fill';
		$support_array["vbre-37-question-answer-line"] = 'Question Answer Line';
		$support_array["vbre-37-question-fill"] = 'Question Fill';
		$support_array["vbre-37-question-line"] = 'Question Line';
		$support_array["vbre-37-question-mark"] = 'Question Mark';
		/* remixicon - re76 */
		$support_array["vbre-76-service-bell-fill"] = 'Service Bell Fill';
		$support_array["vbre-76-service-bell-line"] = 'Service Bell Line';
		/* tabler - tia3 */
		$support_array["vbtaa-3-adjustments-question"] = 'Adjustments Question';
		/* tabler - tic7 */
		$support_array["vbtac-7-devices-question"] = 'Devices Question';
		/* tabler - tie7 */
		$support_array["vbtae-7-settings-question"] = 'Settings Question';
		/* tabler - tic11 */
		$support_array["vbtac-11-droplet-question"] = 'Droplet Question';
		/* tabler - tic20 */
		$support_array["vbtac-20-filter-2-question"] = 'Filter 2 Question';
		$support_array["vbtac-20-filter-question"] = 'Filter Question';
		/* tabler - tia22 */
		$support_array["vbtaa-22-bookmark-question"] = 'Bookmark Question';
		/* tabler - tic23 */
		$support_array["vbtac-23-flag-question"] = 'Flag Question';
		/* tabler - tie25 */
		$support_array["vbtae-25-text-regex-question"] = 'Text Regex Question';
		/* tabler - tic35 */
		$support_array["vbtac-35-help"] = 'Help';
		$support_array["vbtac-35-help-circle"] = 'Help Circle';
		$support_array["vbtac-35-help-hexagon"] = 'Help Hexagon';
		$support_array["vbtac-35-help-octagon"] = 'Help Octagon';
		$support_array["vbtac-35-help-off"] = 'Help Off';
		$support_array["vbtac-35-help-small"] = 'Help Small';
		$support_array["vbtac-35-help-square"] = 'Help Square';
		$support_array["vbtac-35-help-square-rounded"] = 'Help Square Rounded';
		$support_array["vbtac-35-help-triangle"] = 'Help Triangle';
		/* tabler - vbtad-39 */
		$support_array["vbtad-39-pointer-question"] = 'Pointer Question';
		/* tabler - tic40 */
		$support_array["vbtac-40-hotel-service"] = 'Hotel Service';
		/* tabler - vbtad-40 */
		$support_array["vbtad-40-progress-help"] = 'Progress Help';
		/* tabler - vbtad-41 */
		$support_array["vbtad-41-question-mark"] = 'Question Mark';
		/* vbicon - vbbenefit4 */
		$support_array["vbbenefit4-support-4"] = 'Support 4';
	$support[__('Support','visual-builder')]=$support_array;		
	/*************************************************************************************************************************************************************************
																				Guarantee
	**************************************************************************************************************************************************************************/
	$guarantee =[];
	$guarantee_array =[];		
	for ($i = 1; $i <=24; $i++) {
		$icon = ($i<=3)? 'vbicon':'vbbe-5';		
		$guarantee_array["{$icon}-guarantee-{$i}"] = 'Guarantee '.$i;
 	}
		/* bootstrap - bo2 */
		$guarantee_array["vbbo-2-award"] = 'Award';
		$guarantee_array["vbbo-2-award-fill"] = 'Award Fill';
		$guarantee_array["vbbo-2-badge-3d"] = 'Badge 3d';
		$guarantee_array["vbbo-2-badge-3d-fill"] = 'Badge 3d Fill';
		$guarantee_array["vbbo-2-badge-4k"] = 'Badge 4k';
		$guarantee_array["vbbo-2-badge-4k-fill"] = 'Badge 4k Fill';
		$guarantee_array["vbbo-2-badge-8k"] = 'Badge 8k';
		$guarantee_array["vbbo-2-badge-8k-fill"] = 'Badge 8k Fill';
		$guarantee_array["vbbo-2-badge-ad"] = 'Badge Ad';
		$guarantee_array["vbbo-2-badge-ad-fill"] = 'Badge Ad Fill';
		$guarantee_array["vbbo-2-badge-ar"] = 'Badge Ar';
		$guarantee_array["vbbo-2-badge-ar-fill"] = 'Badge Ar Fill';
		$guarantee_array["vbbo-2-badge-cc"] = 'Badge Cc';
		$guarantee_array["vbbo-2-badge-cc-fill"] = 'Badge Cc Fill';
		$guarantee_array["vbbo-2-badge-hd"] = 'Badge Hd';
		$guarantee_array["vbbo-2-badge-hd-fill"] = 'Badge Hd Fill';
		$guarantee_array["vbbo-2-badge-tm"] = 'Badge Tm';
		$guarantee_array["vbbo-2-badge-tm-fill"] = 'Badge Tm Fill';
		$guarantee_array["vbbo-2-badge-vo"] = 'Badge Vo';
		$guarantee_array["vbbo-2-badge-vo-fill"] = 'Badge Vo Fill';
		$guarantee_array["vbbo-2-badge-vr"] = 'Badge Vr';
		$guarantee_array["vbbo-2-badge-vr-fill"] = 'Badge Vr Fill';
		$guarantee_array["vbbo-2-badge-wc"] = 'Badge Wc';
		$guarantee_array["vbbo-2-badge-wc-fill"] = 'Badge Wc Fill';
		/* flaticon - fi3 */
		$guarantee_array["vbfl-3-badge"] = 'Badge';
		/* flaticon - fi7 */
		$guarantee_array["vbfl-7-medal"] = 'Medal';
		$guarantee_array["vbfl-7-medal-1"] = 'Medal 1';
		$guarantee_array["vbfl-7-medal-2"] = 'Medal 2';
		/* flaticon - fi54 */
		$guarantee_array["vbfl-54-ribbon-badge-award"] = 'Ribbon Badge Award';
		/* flaticon - fi90 */
		$guarantee_array["vbfl-90-certificate"] = 'Certificate';
		/* fontawesome - fa6 */
		$guarantee_array["vbfo-6-certificate"] = 'Certificate';
		/* lucide - lu10 */
		$guarantee_array["vblu-10-award"] = 'Award';
		$guarantee_array["vblu-10-badge-alert"] = 'Badge Alert';
		$guarantee_array["vblu-10-badge-cent"] = 'Badge Cent';
		$guarantee_array["vblu-10-badge-check"] = 'Badge Check';
		$guarantee_array["vblu-10-verified"] = 'Verified';
		/* lucide - lu11 */
		$guarantee_array["vblu-11-badge"] = 'Badge';
		$guarantee_array["vblu-11-badge-dollar-sign"] = 'Badge Dollar Sign';
		$guarantee_array["vblu-11-badge-euro"] = 'Badge Euro';
		$guarantee_array["vblu-11-badge-help"] = 'Badge Help';
		$guarantee_array["vblu-11-badge-indian-rupee"] = 'Badge Indian Rupee';
		$guarantee_array["vblu-11-badge-info"] = 'Badge Info';
		$guarantee_array["vblu-11-badge-japanese-yen"] = 'Badge Japanese Yen';
		$guarantee_array["vblu-11-badge-minus"] = 'Badge Minus';
		$guarantee_array["vblu-11-badge-percent"] = 'Badge Percent';
		$guarantee_array["vblu-11-badge-plus"] = 'Badge Plus';
		$guarantee_array["vblu-11-badge-pound-sterling"] = 'Badge Pound Sterling';
		$guarantee_array["vblu-11-badge-question-mark"] = 'Badge Question Mark';
		$guarantee_array["vblu-11-badge-russian-ruble"] = 'Badge Russian Ruble';
		$guarantee_array["vblu-11-badge-swiss-franc"] = 'Badge Swiss Franc';
		$guarantee_array["vblu-11-badge-turkish-lira"] = 'Badge Turkish Lira';
		$guarantee_array["vblu-11-badge-x"] = 'Badge X';
		/* lucide - lu29 */
		$guarantee_array["vblu-29-certificate"] = 'Certificate';
		/* lucide - lu54 */
		$guarantee_array["vblu-54-file-badge"] = 'File Badge';
		$guarantee_array["vblu-54-file-badge-2"] = 'File Badge 2';
		/* phosphor - phf13 */
		$guarantee_array["vbphf-13-certificate"] = 'Certificate';
		/* phosphor - pht15 */
		$guarantee_array["vbpht-15-certificate"] = 'Certificate';
		/* phosphor - phf35 */
		$guarantee_array["vbphf-35-identification-badge"] = 'Identification Badge';
		/* phosphor - phf40 */
		$guarantee_array["vbphf-40-medal"] = 'Medal';
		$guarantee_array["vbphf-40-medal-military"] = 'Medal Military';
		/* phosphor - pht43 */
		$guarantee_array["vbpht-43-identification-badge"] = 'Identification Badge';
		/* phosphor - pht49 */
		$guarantee_array["vbpht-49-medal"] = 'Medal';
		$guarantee_array["vbpht-49-medal-military"] = 'Medal Military';
		/* phosphor - pht65 */
		$guarantee_array["vbpht-65-seal"] = 'Seal';
		$guarantee_array["vbpht-65-seal-check"] = 'Seal Check';
		$guarantee_array["vbpht-65-seal-percent"] = 'Seal Percent';
		$guarantee_array["vbpht-65-seal-question"] = 'Seal Question';
		$guarantee_array["vbpht-65-seal-warning"] = 'Seal Warning';
		/* remixicon - re32 */
		$guarantee_array["vbre-32-notification-badge-fill"] = 'Notification Badge Fill';
		$guarantee_array["vbre-32-notification-badge-line"] = 'Notification Badge Line';
		/* remixicon - re62 */
		$guarantee_array["vbre-62-verified-badge-fill"] = 'Verified Badge Fill';
		$guarantee_array["vbre-62-verified-badge-line"] = 'Verified Badge Line';
		/* remixicon - re81 */
		$guarantee_array["vbre-81-certificate-2-fill"] = 'Certificate 2 Fill';
		$guarantee_array["vbre-81-certificate-2-line"] = 'Certificate 2 Line';
		$guarantee_array["vbre-81-certificate-fill"] = 'Certificate Fill';
		$guarantee_array["vbre-81-certificate-line"] = 'Certificate Line';
		/* tabler - tif2 */
		$guarantee_array["vbtaf-2-arrow-badge-down"] = 'Arrow Badge Down';
		$guarantee_array["vbtaf-2-arrow-badge-left"] = 'Arrow Badge Left';
		$guarantee_array["vbtaf-2-arrow-badge-right"] = 'Arrow Badge Right';
		$guarantee_array["vbtaf-2-arrow-badge-up"] = 'Arrow Badge Up';
		/* tabler - tif3 */
		$guarantee_array["vbtaf-3-award"] = 'Award';
		$guarantee_array["vbtaf-3-badge"] = 'Badge';
		$guarantee_array["vbtaf-3-badge-3d"] = 'Badge 3d';
		$guarantee_array["vbtaf-3-badge-4k"] = 'Badge 4k';
		$guarantee_array["vbtaf-3-badge-8k"] = 'Badge 8k';
		$guarantee_array["vbtaf-3-badge-ad"] = 'Badge Ad';
		$guarantee_array["vbtaf-3-badge-ar"] = 'Badge Ar';
		$guarantee_array["vbtaf-3-badge-cc"] = 'Badge Cc';
		$guarantee_array["vbtaf-3-badge-hd"] = 'Badge Hd';
		$guarantee_array["vbtaf-3-badge-sd"] = 'Badge Sd';
		$guarantee_array["vbtaf-3-badge-tm"] = 'Badge Tm';
		$guarantee_array["vbtaf-3-badge-vo"] = 'Badge Vo';
		$guarantee_array["vbtaf-3-badge-vr"] = 'Badge Vr';
		$guarantee_array["vbtaf-3-badge-wc"] = 'Badge Wc';
		/* tabler - tia8 */
		$guarantee_array["vbtaa-8-arrow-badge-down"] = 'Arrow Badge Down';
		$guarantee_array["vbtaa-8-arrow-badge-left"] = 'Arrow Badge Left';
		$guarantee_array["vbtaa-8-arrow-badge-right"] = 'Arrow Badge Right';
		$guarantee_array["vbtaa-8-arrow-badge-up"] = 'Arrow Badge Up';
		/* tabler - tia13 */
		$guarantee_array["vbtaa-13-award"] = 'Award';
		$guarantee_array["vbtaa-13-award-off"] = 'Award Off';
		/* tabler - tia14 */
		$guarantee_array["vbtaa-14-badge"] = 'Badge';
		$guarantee_array["vbtaa-14-badge-2k"] = 'Badge 2k';
		$guarantee_array["vbtaa-14-badge-3d"] = 'Badge 3d';
		$guarantee_array["vbtaa-14-badge-3k"] = 'Badge 3k';
		$guarantee_array["vbtaa-14-badge-4k"] = 'Badge 4k';
		$guarantee_array["vbtaa-14-badge-5k"] = 'Badge 5k';
		$guarantee_array["vbtaa-14-badge-8k"] = 'Badge 8k';
		$guarantee_array["vbtaa-14-badge-ad"] = 'Badge Ad';
		$guarantee_array["vbtaa-14-badge-ad-off"] = 'Badge Ad Off';
		$guarantee_array["vbtaa-14-badge-ar"] = 'Badge Ar';
		$guarantee_array["vbtaa-14-badge-cc"] = 'Badge Cc';
		$guarantee_array["vbtaa-14-badge-hd"] = 'Badge Hd';
		$guarantee_array["vbtaa-14-badge-off"] = 'Badge Off';
		$guarantee_array["vbtaa-14-badge-sd"] = 'Badge Sd';
		$guarantee_array["vbtaa-14-badge-tm"] = 'Badge Tm';
		$guarantee_array["vbtaa-14-badge-vo"] = 'Badge Vo';
		$guarantee_array["vbtaa-14-badge-vr"] = 'Badge Vr';
		$guarantee_array["vbtaa-14-badge-wc"] = 'Badge Wc';
		/* tabler - tib20 */
		$guarantee_array["vbtab-20-certificate"] = 'Certificate';
		$guarantee_array["vbtab-20-certificate-2"] = 'Certificate 2';
		$guarantee_array["vbtab-20-certificate-2-off"] = 'Certificate 2 Off';
		$guarantee_array["vbtab-20-certificate-off"] = 'Certificate Off';
		/* tabler - tic41 */
		$guarantee_array["vbtac-41-id-badge"] = 'Id Badge';
		$guarantee_array["vbtac-41-id-badge-2"] = 'Id Badge 2';
		$guarantee_array["vbtac-41-id-badge-off"] = 'Id Badge Off';
	$guarantee[__('guarantee','visual-builder')]=$guarantee_array;		
		
	/*************************************************************************************************************************************************************************
																				Product
	**************************************************************************************************************************************************************************/
	$product =[];
	$product_array =[];		
	for ($i = 1; $i <=4; $i++) {
 		$product_array["vbicon-product-{$i}"] = 'Product '.$i;
 	}
		/* bootstrap - bo4 */
		$product_array["vbbo-4-bounding-box"] = 'Bounding Box';
		$product_array["vbbo-4-bounding-box-circles"] = 'Bounding Box Circles';
		$product_array["vbbo-4-box-arrow-down"] = 'Box Arrow Down';
		$product_array["vbbo-4-box-arrow-down-left"] = 'Box Arrow Down Left';
		$product_array["vbbo-4-box-arrow-down-right"] = 'Box Arrow Down Right';
		$product_array["vbbo-4-box-arrow-in-down"] = 'Box Arrow In Down';
		$product_array["vbbo-4-box-arrow-in-down-left"] = 'Box Arrow In Down Left';
		$product_array["vbbo-4-box-arrow-in-down-right"] = 'Box Arrow In Down Right';
		$product_array["vbbo-4-box-arrow-in-left"] = 'Box Arrow In Left';
		$product_array["vbbo-4-box-arrow-in-right"] = 'Box Arrow In Right';
		$product_array["vbbo-4-box-arrow-in-up"] = 'Box Arrow In Up';
		$product_array["vbbo-4-box-arrow-in-up-left"] = 'Box Arrow In Up Left';
		$product_array["vbbo-4-box-arrow-in-up-right"] = 'Box Arrow In Up Right';
		$product_array["vbbo-4-box-arrow-left"] = 'Box Arrow Left';
		$product_array["vbbo-4-box-arrow-right"] = 'Box Arrow Right';
		$product_array["vbbo-4-box-arrow-up"] = 'Box Arrow Up';
		$product_array["vbbo-4-box-arrow-up-left"] = 'Box Arrow Up Left';
		$product_array["vbbo-4-box-arrow-up-right"] = 'Box Arrow Up Right';
		/* bootstrap - bo5 */
		$product_array["vbbo-5-box"] = 'Box';
		$product_array["vbbo-5-box-seam"] = 'Box Seam';
		/* bootstrap - bo43 */
		$product_array["vbbo-43-box-fill"] = 'Box Fill';
		$product_array["vbbo-43-box-seam-fill"] = 'Box Seam Fill';
		/* flaticon - fi51 */
		$product_array["vbfl-51-cellphone-with-speech-boxes"] = 'Cellphone With Speech Boxes';
		/* fontawesome - fa17 */
		$product_array["vbfo-17-cube"] = 'Cube';
		/* lucide - lu20 */
		$product_array["vblu-20-box"] = 'Box';
		$product_array["vblu-20-box-select"] = 'Box Select';
		$product_array["vblu-20-boxes"] = 'Boxes';
		/* lucide - lu100 */
		$product_array["vblu-100-package-2"] = 'Package 2';
		$product_array["vblu-100-package-check"] = 'Package Check';
		$product_array["vblu-100-package-minus"] = 'Package Minus';
		/* lucide - lu101 */
		$product_array["vblu-101-package"] = 'Package';
		$product_array["vblu-101-package-open"] = 'Package Open';
		$product_array["vblu-101-package-plus"] = 'Package Plus';
		$product_array["vblu-101-package-x"] = 'Package X';
		/* metrizeicon - me9 */
		$product_array["vbme-9-box-add"] = 'Box Add';
		$product_array["vbme-9-box-blank"] = 'Box Blank';
		$product_array["vbme-9-box-close"] = 'Box Close';
		$product_array["vbme-9-box-remove"] = 'Box Remove';
		/* metrizeicon - me10 */
		$product_array["vbme-10-cube"] = 'Cube';
		/* phosphor - phf9 */
		$product_array["vbphf-9-archive-box"] = 'Archive Box';
		$product_array["vbphf-9-bounding-box"] = 'Bounding Box';
		$product_array["vbphf-9-box-arrow-down"] = 'Box Arrow Down';
		$product_array["vbphf-9-box-arrow-up"] = 'Box Arrow Up';
		/* phosphor - pht10 */
		$product_array["vbpht-10-archive-box"] = 'Archive Box';
		$product_array["vbpht-10-bounding-box"] = 'Bounding Box';
		$product_array["vbpht-10-box-arrow-down"] = 'Box Arrow Down';
		/* phosphor - pht11 */
		$product_array["vbpht-11-box-arrow-up"] = 'Box Arrow Up';
		/* phosphor - phf19 */
		$product_array["vbphf-19-cube"] = 'Cube';
		$product_array["vbphf-19-cube-focus"] = 'Cube Focus';
		$product_array["vbphf-19-cube-transparent"] = 'Cube Transparent';
		/* phosphor - pht22 */
		$product_array["vbpht-22-cube"] = 'Cube';
		$product_array["vbpht-22-cube-focus"] = 'Cube Focus';
		$product_array["vbpht-22-cube-transparent"] = 'Cube Transparent';
		/* phosphor - phf44 */
		$product_array["vbphf-44-package"] = 'Package';
		/* phosphor - pht54 */
		$product_array["vbpht-54-package"] = 'Package';
		/* remixicon - re4 */
		$product_array["vbre-4-bar-chart-box-fill"] = 'Bar Chart Box Fill';
		$product_array["vbre-4-bar-chart-box-line"] = 'Bar Chart Box Line';
		$product_array["vbre-4-barcode-box-fill"] = 'Barcode Box Fill';
		$product_array["vbre-4-barcode-box-line"] = 'Barcode Box Line';
		/* remixicon - re15 */
		$product_array["vbre-15-edit-box-fill"] = 'Edit Box Fill';
		$product_array["vbre-15-edit-box-line"] = 'Edit Box Line';
		/* remixicon - re21 */
		$product_array["vbre-21-funds-box-fill"] = 'Funds Box Fill';
		$product_array["vbre-21-funds-box-line"] = 'Funds Box Line';
		/* remixicon - re26 */
		$product_array["vbre-26-keyboard-box-fill"] = 'Keyboard Box Fill';
		$product_array["vbre-26-keyboard-box-line"] = 'Keyboard Box Line';
		/* remixicon - re31 */
		$product_array["vbre-31-money-cny-box-fill"] = 'Money Cny Box Fill';
		$product_array["vbre-31-money-cny-box-line"] = 'Money Cny Box Line';
		$product_array["vbre-31-money-dollar-box-fill"] = 'Money Dollar Box Fill';
		$product_array["vbre-31-money-dollar-box-line"] = 'Money Dollar Box Line';
		$product_array["vbre-31-money-euro-box-fill"] = 'Money Euro Box Fill';
		$product_array["vbre-31-money-euro-box-line"] = 'Money Euro Box Line';
		$product_array["vbre-31-money-pound-box-fill"] = 'Money Pound Box Fill';
		$product_array["vbre-31-money-pound-box-line"] = 'Money Pound Box Line';
		/* remixicon - re47 */
		$product_array["vbre-47-t-box-fill"] = 'T Box Fill';
		$product_array["vbre-47-t-box-line"] = 'T Box Line';
		/* remixicon - re48 */
		$product_array["vbre-48-terminal-box-fill"] = 'Terminal Box Fill';
		$product_array["vbre-48-terminal-box-line"] = 'Terminal Box Line';
		/* remixicon - re55 */
		$product_array["vbre-55-box-1-fill"] = 'Box 1 Fill';
		$product_array["vbre-55-box-1-line"] = 'Box 1 Line';
		$product_array["vbre-55-box-2-fill"] = 'Box 2 Fill';
		$product_array["vbre-55-box-2-line"] = 'Box 2 Line';
		$product_array["vbre-55-box-3-fill"] = 'Box 3 Fill';
		$product_array["vbre-55-box-3-line"] = 'Box 3 Line';
		/* remixicon - re71 */
		$product_array["vbre-71-arrow-down-box-fill"] = 'Arrow Down Box Fill';
		$product_array["vbre-71-arrow-down-box-line"] = 'Arrow Down Box Line';
		$product_array["vbre-71-arrow-left-box-fill"] = 'Arrow Left Box Fill';
		$product_array["vbre-71-arrow-left-box-line"] = 'Arrow Left Box Line';
		$product_array["vbre-71-arrow-left-down-box-fill"] = 'Arrow Left Down Box Fill';
		$product_array["vbre-71-arrow-left-down-box-line"] = 'Arrow Left Down Box Line';
		$product_array["vbre-71-arrow-left-up-box-fill"] = 'Arrow Left Up Box Fill';
		$product_array["vbre-71-arrow-left-up-box-line"] = 'Arrow Left Up Box Line';
		$product_array["vbre-71-arrow-right-box-fill"] = 'Arrow Right Box Fill';
		$product_array["vbre-71-arrow-right-box-line"] = 'Arrow Right Box Line';
		$product_array["vbre-71-arrow-right-down-box-fill"] = 'Arrow Right Down Box Fill';
		$product_array["vbre-71-arrow-right-down-box-line"] = 'Arrow Right Down Box Line';
		$product_array["vbre-71-arrow-right-up-box-fill"] = 'Arrow Right Up Box Fill';
		$product_array["vbre-71-arrow-right-up-box-line"] = 'Arrow Right Up Box Line';
		$product_array["vbre-71-arrow-up-box-fill"] = 'Arrow Up Box Fill';
		$product_array["vbre-71-arrow-up-box-line"] = 'Arrow Up Box Line';
		$product_array["vbre-71-bar-chart-box-ai-fill"] = 'Bar Chart Box Ai Fill';
		$product_array["vbre-71-bar-chart-box-ai-line"] = 'Bar Chart Box Ai Line';
		/* tabler - tif1 */
		$product_array["vbtaf-1-align-box-bottom-center"] = 'Align Box Bottom Center';
		$product_array["vbtaf-1-align-box-bottom-left"] = 'Align Box Bottom Left';
		$product_array["vbtaf-1-align-box-bottom-right"] = 'Align Box Bottom Right';
		$product_array["vbtaf-1-align-box-center-middle"] = 'Align Box Center Middle';
		$product_array["vbtaf-1-align-box-left-bottom"] = 'Align Box Left Bottom';
		$product_array["vbtaf-1-align-box-left-middle"] = 'Align Box Left Middle';
		$product_array["vbtaf-1-align-box-left-top"] = 'Align Box Left Top';
		$product_array["vbtaf-1-align-box-right-bottom"] = 'Align Box Right Bottom';
		$product_array["vbtaf-1-align-box-right-middle"] = 'Align Box Right Middle';
		$product_array["vbtaf-1-align-box-right-top"] = 'Align Box Right Top';
		$product_array["vbtaf-1-align-box-top-center"] = 'Align Box Top Center';
		$product_array["vbtaf-1-align-box-top-left"] = 'Align Box Top Left';
		$product_array["vbtaf-1-align-box-top-right"] = 'Align Box Top Right';
		/* tabler - tia5 */
		$product_array["vbtaa-5-align-box-bottom-center"] = 'Align Box Bottom Center';
		$product_array["vbtaa-5-align-box-bottom-left"] = 'Align Box Bottom Left';
		$product_array["vbtaa-5-align-box-bottom-right"] = 'Align Box Bottom Right';
		$product_array["vbtaa-5-align-box-center-bottom"] = 'Align Box Center Bottom';
		$product_array["vbtaa-5-align-box-center-middle"] = 'Align Box Center Middle';
		$product_array["vbtaa-5-align-box-center-stretch"] = 'Align Box Center Stretch';
		$product_array["vbtaa-5-align-box-center-top"] = 'Align Box Center Top';
		$product_array["vbtaa-5-align-box-left-bottom"] = 'Align Box Left Bottom';
		$product_array["vbtaa-5-align-box-left-middle"] = 'Align Box Left Middle';
		$product_array["vbtaa-5-align-box-left-stretch"] = 'Align Box Left Stretch';
		$product_array["vbtaa-5-align-box-left-top"] = 'Align Box Left Top';
		$product_array["vbtaa-5-align-box-right-bottom"] = 'Align Box Right Bottom';
		$product_array["vbtaa-5-align-box-right-middle"] = 'Align Box Right Middle';
		$product_array["vbtaa-5-align-box-right-stretch"] = 'Align Box Right Stretch';
		$product_array["vbtaa-5-align-box-right-top"] = 'Align Box Right Top';
		$product_array["vbtaa-5-align-box-top-center"] = 'Align Box Top Center';
		$product_array["vbtaa-5-align-box-top-left"] = 'Align Box Top Left';
		$product_array["vbtaa-5-align-box-top-right"] = 'Align Box Top Right';
		/* tabler - tif5 */
		$product_array["vbtaf-5-box-align-bottom"] = 'Box Align Bottom';
		$product_array["vbtaf-5-box-align-bottom-left"] = 'Box Align Bottom Left';
		$product_array["vbtaf-5-box-align-bottom-right"] = 'Box Align Bottom Right';
		$product_array["vbtaf-5-box-align-left"] = 'Box Align Left';
		$product_array["vbtaf-5-box-align-right"] = 'Box Align Right';
		$product_array["vbtaf-5-box-align-top"] = 'Box Align Top';
		$product_array["vbtaf-5-box-align-top-left"] = 'Box Align Top Left';
		$product_array["vbtaf-5-box-align-top-right"] = 'Box Align Top Right';
		$product_array["vbtaf-5-box-multiple"] = 'Box Multiple';
		/* tabler - vbtad-16 */
		$product_array["vbtad-16-meter-cube"] = 'Meter Cube';
		/* tabler - tia24 */
		$product_array["vbtaa-24-box"] = 'Box';
		$product_array["vbtaa-24-box-align-bottom"] = 'Box Align Bottom';
		$product_array["vbtaa-24-box-align-bottom-left"] = 'Box Align Bottom Left';
		$product_array["vbtaa-24-box-align-bottom-right"] = 'Box Align Bottom Right';
		$product_array["vbtaa-24-box-align-left"] = 'Box Align Left';
		$product_array["vbtaa-24-box-align-right"] = 'Box Align Right';
		$product_array["vbtaa-24-box-align-top"] = 'Box Align Top';
		$product_array["vbtaa-24-box-align-top-left"] = 'Box Align Top Left';
		$product_array["vbtaa-24-box-align-top-right"] = 'Box Align Top Right';
		$product_array["vbtaa-24-box-margin"] = 'Box Margin';
		$product_array["vbtaa-24-box-model"] = 'Box Model';
		$product_array["vbtaa-24-box-model-2"] = 'Box Model 2';
		$product_array["vbtaa-24-box-model-2-off"] = 'Box Model 2 Off';
		$product_array["vbtaa-24-box-model-off"] = 'Box Model Off';
		$product_array["vbtaa-24-box-multiple"] = 'Box Multiple';
		$product_array["vbtaa-24-box-multiple-0"] = 'Box Multiple 0';
		$product_array["vbtaa-24-box-multiple-1"] = 'Box Multiple 1';
		$product_array["vbtaa-24-box-multiple-2"] = 'Box Multiple 2';
		$product_array["vbtaa-24-box-multiple-3"] = 'Box Multiple 3';
		$product_array["vbtaa-24-box-multiple-4"] = 'Box Multiple 4';
		$product_array["vbtaa-24-box-multiple-5"] = 'Box Multiple 5';
		$product_array["vbtaa-24-box-multiple-6"] = 'Box Multiple 6';
		$product_array["vbtaa-24-box-multiple-7"] = 'Box Multiple 7';
		$product_array["vbtaa-24-box-multiple-8"] = 'Box Multiple 8';
		$product_array["vbtaa-24-box-multiple-9"] = 'Box Multiple 9';
		$product_array["vbtaa-24-box-off"] = 'Box Off';
		$product_array["vbtaa-24-box-padding"] = 'Box Padding';
		/* tabler - vbtad-27 */
		$product_array["vbtad-27-box-seam"] = 'Box Seam';
		$product_array["vbtad-27-package"] = 'Package';
		$product_array["vbtad-27-package-export"] = 'Package Export';
		$product_array["vbtad-27-package-import"] = 'Package Import';
		$product_array["vbtad-27-package-off"] = 'Package Off';
		/* tabler - tib38 */
		$product_array["vbtab-38-3d-cube-sphere"] = '3d Cube Sphere';
		$product_array["vbtab-38-3d-cube-sphere-off"] = '3d Cube Sphere Off';
		$product_array["vbtab-38-cube"] = 'Cube';
		$product_array["vbtab-38-cube-3d-sphere"] = 'Cube 3d Sphere';
		$product_array["vbtab-38-cube-3d-sphere-off"] = 'Cube 3d Sphere Off';
		/* tabler - tib39 */
		$product_array["vbtab-39-cube-off"] = 'Cube Off';
		$product_array["vbtab-39-cube-plus"] = 'Cube Plus';
		$product_array["vbtab-39-cube-send"] = 'Cube Send';
		$product_array["vbtab-39-cube-spark"] = 'Cube Spark';
		$product_array["vbtab-39-cube-unfolded"] = 'Cube Unfolded';
	$product[__('Product','visual-builder')]=$product_array;		
		
	/*************************************************************************************************************************************************************************
																				Map
	**************************************************************************************************************************************************************************/
	$map =[];
	$map_array =[];		
	for ($i = 1; $i <=4; $i++) {
 		$map_array["vbicon-map-{$i}"] = __('Map','visual-builder').' '.$i;
 	}
		/* bootstrap - bo10 */
		$map_array["vbbo-10-compass"] = 'Compass';
		$map_array["vbbo-10-compass-fill"] = 'Compass Fill';
		/* bootstrap - bo56 */
		$map_array["vbbo-56-globe-americas-fill"] = 'Globe Americas Fill';
		$map_array["vbbo-56-globe-asia-australia-fill"] = 'Globe Asia Australia Fill';
		$map_array["vbbo-56-globe-central-south-asia-fill"] = 'Globe Central South Asia Fill';
		$map_array["vbbo-56-globe-europe-africa-fill"] = 'Globe Europe Africa Fill';
		/* flaticon - fi12 */
		$map_array["vbfl-12-compass"] = 'Compass';
		/* flaticon - fi22 */
		$map_array["vbfl-22-pin"] = 'Pin';
		/* flaticon - fi41 */
		$map_array["vbfl-41-compass"] = 'Compass';
		$map_array["vbfl-41-compass-1"] = 'Compass 1';
		$map_array["vbfl-41-compass-2"] = 'Compass 2';
		/* flaticon - fi84 */
		$map_array["vbfl-84-location"] = 'Location';
		/* flaticon - fi85 */
		$map_array["vbfl-85-compass"] = 'Compass';
		/* flaticon - fi87 */
		$map_array["vbfl-87-world"] = 'World';
		/* fontawesome - fa28 */
		$map_array["vbfo-28-map"] = 'Map';
		$map_array["vbfo-28-map-o"] = 'Map O';
		$map_array["vbfo-28-map-pin"] = 'Map Pin';
		$map_array["vbfo-28-map-signs"] = 'Map Signs';
		/* fontawesome - fa32 */
		$map_array["vbfo-32-address-book"] = 'Address Book';
		$map_array["vbfo-32-address-book-o"] = 'Address Book O';
		$map_array["vbfo-32-address-card"] = 'Address Card';
		$map_array["vbfo-32-address-card-o"] = 'Address Card O';
		/* lucide - lu41 */
		$map_array["vblu-41-compass"] = 'Compass';
		/* lucide - lu50 */
		$map_array["vblu-50-earth"] = 'Earth';
		$map_array["vblu-50-globe-2"] = 'Globe 2';
		/* lucide - lu67 */
		$map_array["vblu-67-globe-check"] = 'Globe Check';
		/* lucide - lu68 */
		$map_array["vblu-68-globe"] = 'Globe';
		$map_array["vblu-68-globe-code"] = 'Globe Code';
		$map_array["vblu-68-globe-off"] = 'Globe Off';
		$map_array["vblu-68-globe-x"] = 'Globe X';
		/* lucide - lu89 */
		$map_array["vblu-89-map-pin"] = 'Map Pin';
		$map_array["vblu-89-map-pin-check"] = 'Map Pin Check';
		$map_array["vblu-89-map-pin-house"] = 'Map Pin House';
		$map_array["vblu-89-map-pin-minus"] = 'Map Pin Minus';
		$map_array["vblu-89-map-pin-minus-inside"] = 'Map Pin Minus Inside';
		$map_array["vblu-89-map-pin-off"] = 'Map Pin Off';
		$map_array["vblu-89-map-pin-plus"] = 'Map Pin Plus';
		$map_array["vblu-89-map-pin-plus-inside"] = 'Map Pin Plus Inside';
		$map_array["vblu-89-map-pin-x"] = 'Map Pin X';
		$map_array["vblu-89-map-pin-x-inside"] = 'Map Pin X Inside';
		$map_array["vblu-89-map-pinned"] = 'Map Pinned';
		$map_array["vblu-89-map-plus"] = 'Map Plus';
		/* lucide - lu107 */
		$map_array["vblu-107-pin"] = 'Pin';
		$map_array["vblu-107-pin-off"] = 'Pin Off';
		/* metrizeicon - me2 */
		$map_array["vbme-2-world"] = 'World';
		/* metrizeicon - me6 */
		$map_array["vbme-6-pin"] = 'Pin';
		$map_array["vbme-6-pin-map"] = 'Pin Map';
		/* phosphor - phf1 */
		$map_array["vbphf-1-address-book"] = 'Address Book';
		$map_array["vbphf-1-address-book-tabs"] = 'Address Book Tabs';
		/* phosphor - pht1 */
		$map_array["vbpht-1-address-book"] = 'Address Book';
		$map_array["vbpht-1-address-book-tabs"] = 'Address Book Tabs';
		/* phosphor - phf17 */
		$map_array["vbphf-17-compass"] = 'Compass';
		$map_array["vbphf-17-compass-rose"] = 'Compass Rose';
		$map_array["vbphf-17-compass-tool"] = 'Compass Tool';
		/* phosphor - pht20 */
		$map_array["vbpht-20-compass"] = 'Compass';
		$map_array["vbpht-20-compass-rose"] = 'Compass Rose';
		$map_array["vbpht-20-compass-tool"] = 'Compass Tool';
		/* phosphor - phf30 */
		$map_array["vbphf-30-globe"] = 'Globe';
		$map_array["vbphf-30-globe-hemisphere-east"] = 'Globe Hemisphere East';
		$map_array["vbphf-30-globe-hemisphere-west"] = 'Globe Hemisphere West';
		$map_array["vbphf-30-globe-simple"] = 'Globe Simple';
		$map_array["vbphf-30-globe-simple-x"] = 'Globe Simple X';
		$map_array["vbphf-30-globe-stand"] = 'Globe Stand';
		$map_array["vbphf-30-globe-x"] = 'Globe X';
		/* phosphor - phf31 */
		$map_array["vbphf-31-gps"] = 'Gps';
		$map_array["vbphf-31-gps-fix"] = 'Gps Fix';
		$map_array["vbphf-31-gps-slash"] = 'Gps Slash';
		/* phosphor - pht36 */
		$map_array["vbpht-36-globe"] = 'Globe';
		$map_array["vbpht-36-globe-hemisphere-east"] = 'Globe Hemisphere East';
		/* phosphor - pht37 */
		$map_array["vbpht-37-globe-hemisphere-west"] = 'Globe Hemisphere West';
		$map_array["vbpht-37-globe-simple"] = 'Globe Simple';
		$map_array["vbpht-37-globe-simple-x"] = 'Globe Simple X';
		$map_array["vbpht-37-globe-stand"] = 'Globe Stand';
		$map_array["vbpht-37-globe-x"] = 'Globe X';
		/* phosphor - pht38 */
		$map_array["vbpht-38-gps"] = 'Gps';
		$map_array["vbpht-38-gps-fix"] = 'Gps Fix';
		$map_array["vbpht-38-gps-slash"] = 'Gps Slash';
		/* phosphor - phf39 */
		$map_array["vbphf-39-map-pin"] = 'Map Pin';
		$map_array["vbphf-39-map-pin-area"] = 'Map Pin Area';
		$map_array["vbphf-39-map-pin-line"] = 'Map Pin Line';
		$map_array["vbphf-39-map-pin-plus"] = 'Map Pin Plus';
		$map_array["vbphf-39-map-pin-simple"] = 'Map Pin Simple';
		$map_array["vbphf-39-map-pin-simple-area"] = 'Map Pin Simple Area';
		$map_array["vbphf-39-map-pin-simple-line"] = 'Map Pin Simple Line';
		$map_array["vbphf-39-map-trifold"] = 'Map Trifold';
		/* phosphor - pht48 */
		$map_array["vbpht-48-map-pin"] = 'Map Pin';
		$map_array["vbpht-48-map-pin-area"] = 'Map Pin Area';
		$map_array["vbpht-48-map-pin-line"] = 'Map Pin Line';
		$map_array["vbpht-48-map-pin-plus"] = 'Map Pin Plus';
		$map_array["vbpht-48-map-pin-simple"] = 'Map Pin Simple';
		$map_array["vbpht-48-map-pin-simple-area"] = 'Map Pin Simple Area';
		$map_array["vbpht-48-map-pin-simple-line"] = 'Map Pin Simple Line';
		$map_array["vbpht-48-map-trifold"] = 'Map Trifold';
		/* phosphor - phf50 */
		$map_array["vbphf-50-push-pin"] = 'Push Pin';
		$map_array["vbphf-50-push-pin-simple"] = 'Push Pin Simple';
		$map_array["vbphf-50-push-pin-simple-slash"] = 'Push Pin Simple Slash';
		$map_array["vbphf-50-push-pin-slash"] = 'Push Pin Slash';
		/* phosphor - pht61 */
		$map_array["vbpht-61-push-pin"] = 'Push Pin';
		$map_array["vbpht-61-push-pin-simple"] = 'Push Pin Simple';
		$map_array["vbpht-61-push-pin-simple-slash"] = 'Push Pin Simple Slash';
		/* remixicon - re10 */
		$map_array["vbre-10-compass-2-fill"] = 'Compass 2 Fill';
		$map_array["vbre-10-compass-2-line"] = 'Compass 2 Line';
		$map_array["vbre-10-compass-3-fill"] = 'Compass 3 Fill';
		$map_array["vbre-10-compass-3-line"] = 'Compass 3 Line';
		$map_array["vbre-10-compass-4-fill"] = 'Compass 4 Fill';
		$map_array["vbre-10-compass-4-line"] = 'Compass 4 Line';
		$map_array["vbre-10-compass-discover-fill"] = 'Compass Discover Fill';
		$map_array["vbre-10-compass-discover-line"] = 'Compass Discover Line';
		$map_array["vbre-10-compass-fill"] = 'Compass Fill';
		$map_array["vbre-10-compass-line"] = 'Compass Line';
		/* remixicon - re22 */
		$map_array["vbre-22-globe-fill"] = 'Globe Fill';
		$map_array["vbre-22-globe-line"] = 'Globe Line';
		$map_array["vbre-22-gps-fill"] = 'Gps Fill';
		$map_array["vbre-22-gps-line"] = 'Gps Line';
		/* tabler - tia2 */
		$map_array["vbtaa-2-address-book"] = 'Address Book';
		$map_array["vbtaa-2-address-book-off"] = 'Address Book Off';
		$map_array["vbtaa-2-adjustments-pin"] = 'Adjustments Pin';
		/* tabler - vbtad-3 */
		$map_array["vbtad-3-location-cog"] = 'Location Cog';
		$map_array["vbtad-3-location-discount"] = 'Location Discount';
		$map_array["vbtad-3-location-dollar"] = 'Location Dollar';
		$map_array["vbtad-3-location-down"] = 'Location Down';
		$map_array["vbtad-3-location-exclamation"] = 'Location Exclamation';
		$map_array["vbtad-3-location-minus"] = 'Location Minus';
		$map_array["vbtad-3-location-off"] = 'Location Off';
		$map_array["vbtad-3-location-pause"] = 'Location Pause';
		$map_array["vbtad-3-location-pin"] = 'Location Pin';
		$map_array["vbtad-3-location-plus"] = 'Location Plus';
		$map_array["vbtad-3-location-star"] = 'Location Star';
		$map_array["vbtad-3-location-up"] = 'Location Up';
		$map_array["vbtad-3-location-x"] = 'Location X';
		/* tabler - vbtad-7 */
		$map_array["vbtad-7-map"] = 'Map';
		$map_array["vbtad-7-map-2"] = 'Map 2';
		$map_array["vbtad-7-map-bolt"] = 'Map Bolt';
		$map_array["vbtad-7-map-cancel"] = 'Map Cancel';
		$map_array["vbtad-7-map-check"] = 'Map Check';
		$map_array["vbtad-7-map-code"] = 'Map Code';
		$map_array["vbtad-7-map-cog"] = 'Map Cog';
		$map_array["vbtad-7-map-discount"] = 'Map Discount';
		$map_array["vbtad-7-map-dollar"] = 'Map Dollar';
		$map_array["vbtad-7-map-down"] = 'Map Down';
		$map_array["vbtad-7-map-east"] = 'Map East';
		$map_array["vbtad-7-map-exclamation"] = 'Map Exclamation';
		$map_array["vbtad-7-map-minus"] = 'Map Minus';
		$map_array["vbtad-7-map-north"] = 'Map North';
		$map_array["vbtad-7-map-off"] = 'Map Off';
		$map_array["vbtad-7-map-pause"] = 'Map Pause';
		$map_array["vbtad-7-map-pin"] = 'Map Pin';
		$map_array["vbtad-7-map-pin-2"] = 'Map Pin 2';
		/* tabler - vbtad-8 */
		$map_array["vbtad-8-map-pin-bolt"] = 'Map Pin Bolt';
		$map_array["vbtad-8-map-pin-cancel"] = 'Map Pin Cancel';
		$map_array["vbtad-8-map-pin-check"] = 'Map Pin Check';
		$map_array["vbtad-8-map-pin-code"] = 'Map Pin Code';
		$map_array["vbtad-8-map-pin-cog"] = 'Map Pin Cog';
		$map_array["vbtad-8-map-pin-dollar"] = 'Map Pin Dollar';
		$map_array["vbtad-8-map-pin-down"] = 'Map Pin Down';
		$map_array["vbtad-8-map-pin-exclamation"] = 'Map Pin Exclamation';
		$map_array["vbtad-8-map-pin-minus"] = 'Map Pin Minus';
		$map_array["vbtad-8-map-pin-off"] = 'Map Pin Off';
		$map_array["vbtad-8-map-pin-pause"] = 'Map Pin Pause';
		$map_array["vbtad-8-map-pin-pin"] = 'Map Pin Pin';
		$map_array["vbtad-8-map-pin-plus"] = 'Map Pin Plus';
		/* tabler - vbtad-9 */
		$map_array["vbtad-9-map-pin-star"] = 'Map Pin Star';
		$map_array["vbtad-9-map-pin-up"] = 'Map Pin Up';
		$map_array["vbtad-9-map-pin-x"] = 'Map Pin X';
		$map_array["vbtad-9-map-pinned"] = 'Map Pinned';
		$map_array["vbtad-9-map-pins"] = 'Map Pins';
		$map_array["vbtad-9-map-plus"] = 'Map Plus';
		$map_array["vbtad-9-map-route"] = 'Map Route';
		$map_array["vbtad-9-map-south"] = 'Map South';
		$map_array["vbtad-9-map-star"] = 'Map Star';
		$map_array["vbtad-9-map-up"] = 'Map Up';
		$map_array["vbtad-9-map-west"] = 'Map West';
		$map_array["vbtad-9-map-x"] = 'Map X';
		/* tabler - tif12 */
		$map_array["vbtaf-12-compass"] = 'Compass';
		$map_array["vbtaf-12-current-location"] = 'Current Location';
		/* tabler - tif16 */
		$map_array["vbtaf-16-globe"] = 'Globe';
		$map_array["vbtaf-16-gps"] = 'Gps';
		/* tabler - tib35 */
		$map_array["vbtab-35-compass"] = 'Compass';
		$map_array["vbtab-35-compass-off"] = 'Compass Off';
		/* tabler - vbtad-35 */
		$map_array["vbtad-35-pin"] = 'Pin';
		$map_array["vbtad-35-pin-end"] = 'Pin End';
		$map_array["vbtad-35-pin-invoke"] = 'Pin Invoke';
		/* tabler - tie41 */
		$map_array["vbtae-41-world"] = 'World';
		/* tabler - tib42 */
		$map_array["vbtab-42-current-location"] = 'Current Location';
		$map_array["vbtab-42-current-location-off"] = 'Current Location Off';
		/* tabler - tie42 */
		$map_array["vbtae-42-world-bolt"] = 'World Bolt';
		$map_array["vbtae-42-world-cancel"] = 'World Cancel';
		$map_array["vbtae-42-world-check"] = 'World Check';
		$map_array["vbtae-42-world-code"] = 'World Code';
		$map_array["vbtae-42-world-cog"] = 'World Cog';
		$map_array["vbtae-42-world-dollar"] = 'World Dollar';
		$map_array["vbtae-42-world-down"] = 'World Down';
		$map_array["vbtae-42-world-download"] = 'World Download';
		$map_array["vbtae-42-world-exclamation"] = 'World Exclamation';
		$map_array["vbtae-42-world-latitude"] = 'World Latitude';
		$map_array["vbtae-42-world-longitude"] = 'World Longitude';
		/* tabler - tie43 */
		$map_array["vbtae-43-world-map"] = 'World Map';
		$map_array["vbtae-43-world-minus"] = 'World Minus';
		$map_array["vbtae-43-world-off"] = 'World Off';
		$map_array["vbtae-43-world-pause"] = 'World Pause';
		$map_array["vbtae-43-world-pin"] = 'World Pin';
		$map_array["vbtae-43-world-plus"] = 'World Plus';
		$map_array["vbtae-43-world-star"] = 'World Star';
		$map_array["vbtae-43-world-up"] = 'World Up';
		/* tabler - tie44 */
		$map_array["vbtae-44-world-upload"] = 'World Upload';
		$map_array["vbtae-44-world-www"] = 'World Www';
		$map_array["vbtae-44-world-x"] = 'World X';
		/* typcn - ty5 */
		$map_array["vbty-5-compass"] = 'Compass';
		/* typcn - ty10 */
		$map_array["vbty-10-location"] = 'Location';
		$map_array["vbty-10-location-arrow"] = 'Location Arrow';
		$map_array["vbty-10-location-arrow-outline"] = 'Location Arrow Outline';
		$map_array["vbty-10-location-outline"] = 'Location Outline';
		$map_array["vbty-10-map"] = 'Map';
		/* typcn - ty12 */
		$map_array["vbty-12-pin"] = 'Pin';
		$map_array["vbty-12-pin-outline"] = 'Pin Outline';
	$map[__('Product','visual-builder')]=$map_array;		
		
		
		
	$recommended['menu']=$menu + $category;
	$recommended['category_menu']=$category +$menu;
	$recommended['login']=$login + $account;		
	$recommended['account']=$account;	
	$recommended['search']= $search;
	$recommended['social']= $social;		
	$recommended['call']= $call + $email + $support;		
	$recommended['email']= $email + $call + $support;		
	$recommended['cart']= $cart;		
	$recommended['add_cart']= $add_cart + $cart;		
	$recommended['added_cart']= $added_cart + $added_cart;		
	$recommended['wish']= $wish;		
	$recommended['added_wish']= $added_wish +  $wish;		
	$recommended['compare']= $compare;		
	$recommended['zoom']= $zoom;		
	$recommended['delivery']= $delivery;		
	$recommended['secure']= $secure;		
	$recommended['return']= $return;		
	$recommended['support']= $support;		
	$recommended['guarantee']= $guarantee;		
	$recommended['product']= $product;		
	$recommended['benefit']= $delivery + $secure + $return + $support + $guarantee + $product;		
	$recommended['map']= $map;		
	
	 
	return $recommended;
} 
  
 
}


/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	recommended_social
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_recommended_social' ) ) {
add_filter( 'vb_icon_recommended','vb_recommended_social');
function vb_recommended_social($recommended=[] ){
		$id = 'vbicon-';
 		$social_array = array(
			$id.'facebook'   => __( 'Facebook', 'visual-builder' ),
			$id.'youtube'    => __( 'YouTube', 'visual-builder' ),
			$id.'whatsapp'   => __( 'WhatsApp', 'visual-builder' ),
			$id.'instagram'  => __( 'Instagram', 'visual-builder' ),
			$id.'tiktok'     => __( 'TikTok', 'visual-builder' ),
			$id.'snapchat'   => __( 'Snapchat', 'visual-builder' ),
			$id.'twitter'    => __( 'Twitter(X)', 'visual-builder' ),
			$id.'telegram'   => __( 'Telegram', 'visual-builder' ),
			$id.'vkontakte'  => __( 'VK(VKontakte)', 'visual-builder' ),
			$id.'linkedin'   => __( 'LinkedIn', 'visual-builder' ),
			$id.'discord'    => __( 'Discord', 'visual-builder' ),
			$id.'reddit'     => __( 'Reddit', 'visual-builder' ),
			$id.'pinterest'  => __( 'Pinterest', 'visual-builder' ),
			$id.'twitch'     => __( 'Twitch', 'visual-builder' ),
			$id.'soundcloud' => __( 'SoundCloud', 'visual-builder' ),
			$id.'spotify'    => __( 'Spotify', 'visual-builder' ),
			$id.'github'     => __( 'GitHub', 'visual-builder' ),
			$id.'steam'      => __( 'Steam', 'visual-builder' ),
			$id.'threads'    => __( 'Threads', 'visual-builder' ),
			$id.'dribbble'   => __( 'Dribbble', 'visual-builder' ),
			$id.'flickr'     => __( 'Flickr', 'visual-builder' ),
			$id.'behance'    => __( 'Behance', 'visual-builder' ),
			$id.'deviantart' => __( 'DeviantArt', 'visual-builder' ),
			$id.'vimeo'      => __( 'Vimeo', 'visual-builder' ),
			$id.'tumblr'     => __( 'Tumblr', 'visual-builder' ),
			$id.'jsfiddle'   => __( 'JSFiddle', 'visual-builder' ),
			$id.'rss'        => __( 'RSS', 'visual-builder' ),
			$id.'skype'      => __( 'Skype', 'visual-builder' ),
			$id.'digg'       => __( 'Digg', 'visual-builder' ),
			$id.'yahoo'      => __( 'Yahoo', 'visual-builder' ),
			$id.'email'      => __( 'Email', 'visual-builder' ),
			$id.'link'       => __( 'Link', 'visual-builder' ),
		);

		if ( in_array( get_locale(), array( 'fa_IR', 'fa' ) ) ) {
		$fa_socials = array(
			$id.'aparat'  => __( 'Aparat', 'visual-builder' ),
			$id.'bale'    => __( 'Bale', 'visual-builder' ),
			$id.'igap'    => __( 'iGap', 'visual-builder' ),
			$id.'soroush' => __( 'Soroush', 'visual-builder' ),
			$id.'eitaa'   => __( 'Eitaa', 'visual-builder' ),
			$id.'rubika'  => __( 'Rubika', 'visual-builder' ),
			$id.'shad'  => __( 'Shad', 'visual-builder' ),
		);

			$social_array = array_replace( $social_array, $fa_socials );
		}
		$social[__('Social','visual-builder')]=$social_array;		
		
		$recommended['social_icons']= $social;		
		return $recommended;
		
	}
}

/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	recommended_social
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_recommended_share' ) ) {
function vb_recommended_share($id='vbicon-') {

return array(
    $id.'facebook'             =>__('Facebook','visual-builder'),
    $id.'twitter'              =>__('Twitter','visual-builder'),
    $id.'linkedin'             =>__('LinkedIn','visual-builder'),
    $id.'pinterest'            =>__('Pinterest','visual-builder'),
    $id.'reddit'               =>__('Reddit','visual-builder'),
    $id.'vkontakte'            =>__('VKontakte','visual-builder'),
    $id.'tumblr'               =>__('Tumblr','visual-builder'),
    $id.'digg'                 =>__('Digg','visual-builder'),
    $id.'skype'                =>__('Skype','visual-builder'),
     $id.'telegram'              =>__('Telegram','visual-builder'),
    $id.'whatsapp'             =>__('WhatsApp','visual-builder'),
    $id.'email'                =>__('Email','visual-builder'),
     $id.'link'                 =>__('Link','visual-builder'),
     $id.'print'                 =>__('Print','visual-builder'),
);

  }
}