<?php
/**
 * About screen: every feature of each plugin in the family.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Admin\Screens;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The feature lists the About screen shows, one method per plugin. Each
 * returns groups keyed by title; a group says where its features are in
 * wp-admin and lists them as `array( name, one-line description )`.
 * Kept in step with FEATURES.md at the project root.
 */
final class AboutFeatures {

	/**
	 * A group.
	 *
	 * @param string                              $where Where in wp-admin.
	 * @param array<int,array{0:string,1:string}> $items Name and description pairs.
	 * @return array{where:string,items:array<int,array{0:string,1:string}>}
	 */
	private static function group( string $where, array $items ): array {
		return array(
			'where' => $where,
			'items' => $items,
		);
	}

	/**
	 * All-in-One Utilities (Free).
	 *
	 * @return array<string,array{where:string,items:array<int,array{0:string,1:string}>}>
	 */
	public static function free(): array {
		return array(
			__( 'Plugin screens', 'all-in-one-utilities' ) => self::group(
				__( 'All-In-One Utilities menu', 'all-in-one-utilities' ),
				array(
					array( __( 'Dashboard', 'all-in-one-utilities' ), __( 'Feature status at a glance, as widgets.', 'all-in-one-utilities' ) ),
					array( __( 'Settings', 'all-in-one-utilities' ), __( 'Tabbed settings with documentation beside every option, quick search and a save bar.', 'all-in-one-utilities' ) ),
					array( __( 'Reset settings', 'all-in-one-utilities' ), __( 'Reset one or several tabs at once, with undo.', 'all-in-one-utilities' ) ),
					array( __( 'Import / Export', 'all-in-one-utilities' ), __( 'Every setting to a JSON file and back; values are re-checked on import.', 'all-in-one-utilities' ) ),
					array( __( 'Database Cleanup', 'all-in-one-utilities' ), __( 'Revisions, drafts, trash, spam, orphaned data and expired transients, plus table optimization.', 'all-in-one-utilities' ) ),
					array( __( 'Email Log', 'all-in-one-utilities' ), __( 'Every email the site sends, with filters, search, a reader and CSV export.', 'all-in-one-utilities' ) ),
					array( __( 'System Report', 'all-in-one-utilities' ), __( 'Environment report without secrets, as .txt or .pdf, or emailed to support.', 'all-in-one-utilities' ) ),
					array( __( 'Request Setup', 'all-in-one-utilities' ), __( 'Ask WordTenance to install and configure the plugins for you; you approve an estimate first.', 'all-in-one-utilities' ) ),
					array( __( 'License', 'all-in-one-utilities' ), __( 'One page for every add-on\'s license.', 'all-in-one-utilities' ) ),
				)
			),
			__( 'Users', 'all-in-one-utilities' )          => self::group(
				__( 'Settings → Users', 'all-in-one-utilities' ),
				array(
					array( __( 'Username Updater', 'all-in-one-utilities' ), __( 'Change a username from the Users screen, optionally emailing the user.', 'all-in-one-utilities' ) ),
					array( __( 'Multiple user roles', 'all-in-one-utilities' ), __( 'Give one user several roles.', 'all-in-one-utilities' ) ),
					array( __( 'Custom user avatar', 'all-in-one-utilities' ), __( 'Users upload their own avatar instead of Gravatar.', 'all-in-one-utilities' ) ),
					array( __( 'Switch to user', 'all-in-one-utilities' ), __( 'Log in as any user without their password, and switch back.', 'all-in-one-utilities' ) ),
					array( __( 'Users screen columns', 'all-in-one-utilities' ), __( 'Registered, user ID, account age and last login.', 'all-in-one-utilities' ) ),
				)
			),
			__( 'Login Page', 'all-in-one-utilities' )     => self::group(
				__( 'Settings → Login Page', 'all-in-one-utilities' ),
				array(
					array( __( 'Login logo', 'all-in-one-utilities' ), __( 'Your logo, link and title on the login page.', 'all-in-one-utilities' ) ),
					array( __( 'Background', 'all-in-one-utilities' ), __( 'A background color or image.', 'all-in-one-utilities' ) ),
					array( __( 'Elements & behavior', 'all-in-one-utilities' ), __( 'Page title, a message, which links show, "Remember Me" and redirects.', 'all-in-one-utilities' ) ),
					array( __( 'Texts', 'all-in-one-utilities' ), __( 'Every label and message on the login, registration and password screens.', 'all-in-one-utilities' ) ),
					array( __( 'Preview', 'all-in-one-utilities' ), __( 'See the login page while staying logged in.', 'all-in-one-utilities' ) ),
				)
			),
			__( 'Security', 'all-in-one-utilities' )       => self::group(
				__( 'Settings → Security', 'all-in-one-utilities' ),
				array(
					array( __( 'Hardening', 'all-in-one-utilities' ), __( 'Turn off XML-RPC, file editing, user enumeration, application passwords and more.', 'all-in-one-utilities' ) ),
					array( __( 'Limit login attempts', 'all-in-one-utilities' ), __( 'Lock out an IP address after too many wrong passwords.', 'all-in-one-utilities' ) ),
					array( __( 'Disable author pages', 'all-in-one-utilities' ), __( 'Redirect author archives, which reveal usernames.', 'all-in-one-utilities' ) ),
					array( __( 'Visitor IP address', 'all-in-one-utilities' ), __( 'Where to read the visitor\'s IP behind a proxy or CDN.', 'all-in-one-utilities' ) ),
				)
			),
			__( 'Media', 'all-in-one-utilities' )          => self::group(
				__( 'Settings → Media', 'all-in-one-utilities' ),
				array(
					array( __( 'Default featured image', 'all-in-one-utilities' ), __( 'A fallback image for content without one.', 'all-in-one-utilities' ) ),
					array( __( 'Require featured image', 'all-in-one-utilities' ), __( 'Block publishing without one, optionally with a minimum size.', 'all-in-one-utilities' ) ),
					array( __( 'SVG uploads', 'all-in-one-utilities' ), __( 'For chosen roles; every file is cleaned of anything that could run code.', 'all-in-one-utilities' ) ),
				)
			),
			__( 'Admin', 'all-in-one-utilities' )          => self::group(
				__( 'Settings → Admin', 'all-in-one-utilities' ),
				array(
					array( __( 'Show IDs', 'all-in-one-utilities' ), __( 'An ID column on every admin list.', 'all-in-one-utilities' ) ),
					array( __( 'Dashboard widgets', 'all-in-one-utilities' ), __( 'Hide any Dashboard widget, including the Welcome panel.', 'all-in-one-utilities' ) ),
					array( __( 'Admin experience', 'all-in-one-utilities' ), __( 'Tidy the toolbar and admin screens.', 'all-in-one-utilities' ) ),
					array( __( 'Admin footer', 'all-in-one-utilities' ), __( 'Your own text instead of "Thank you for creating with WordPress".', 'all-in-one-utilities' ) ),
					array( __( 'Hide WordPress version', 'all-in-one-utilities' ), __( 'Stop showing which version the site runs.', 'all-in-one-utilities' ) ),
					array( __( 'Front-end toolbar', 'all-in-one-utilities' ), __( 'Hide it for chosen roles.', 'all-in-one-utilities' ) ),
				)
			),
			__( 'Performance', 'all-in-one-utilities' )    => self::group(
				__( 'Settings → Performance', 'all-in-one-utilities' ),
				array(
					array( __( 'Front-end performance', 'all-in-one-utilities' ), __( 'Emojis, embeds, Heartbeat, Dashicons, block CSS and DNS prefetch.', 'all-in-one-utilities' ) ),
					array( __( 'Head cleanup', 'all-in-one-utilities' ), __( 'Remove unused meta tags and links from the page head.', 'all-in-one-utilities' ) ),
					array( __( 'Disable comments', 'all-in-one-utilities' ), __( 'Everywhere, or keep them on chosen content types.', 'all-in-one-utilities' ) ),
					array( __( 'Disable feeds', 'all-in-one-utilities' ), __( 'Turn RSS, Atom and RDF feeds off.', 'all-in-one-utilities' ) ),
					array( __( 'Disable random content', 'all-in-one-utilities' ), __( 'Turn off WordPress 7.2\'s /random/ redirects, or keep them for chosen archives.', 'all-in-one-utilities' ) ),
					array( __( 'Classic editor', 'all-in-one-utilities' ), __( 'Bring back the classic editor.', 'all-in-one-utilities' ) ),
					array( __( 'Update control', 'all-in-one-utilities' ), __( 'Stop core, plugin and theme update checks and nags.', 'all-in-one-utilities' ) ),
					array( __( 'Accessibility fixes', 'all-in-one-utilities' ), __( 'Four independent accessibility improvements.', 'all-in-one-utilities' ) ),
				)
			),
			__( 'Content', 'all-in-one-utilities' )        => self::group(
				__( 'Settings → Content, Duplicate Posts and Tools', 'all-in-one-utilities' ),
				array(
					array( __( 'Duplicate posts and pages', 'all-in-one-utilities' ), __( 'Copy with taxonomies, custom fields and featured image as a draft.', 'all-in-one-utilities' ) ),
					array( __( 'Duplicate menu', 'all-in-one-utilities' ), __( 'Copy a navigation menu with its structure.', 'all-in-one-utilities' ) ),
					array( __( 'Duplicate posts finder', 'all-in-one-utilities' ), __( 'Find same-title posts, with rules, scheduled scans and email reports.', 'all-in-one-utilities' ) ),
				)
			),
			__( 'Code & email', 'all-in-one-utilities' )   => self::group(
				__( 'Settings → Custom Code and Emails', 'all-in-one-utilities' ),
				array(
					array( __( 'Custom code', 'all-in-one-utilities' ), __( 'Your own CSS and JavaScript on the site, and CSS in wp-admin.', 'all-in-one-utilities' ) ),
					array( __( 'Sender identity', 'all-in-one-utilities' ), __( 'The From name and address for every email the site sends.', 'all-in-one-utilities' ) ),
					array( __( 'Test email', 'all-in-one-utilities' ), __( 'Send one and see the result right away.', 'all-in-one-utilities' ) ),
					array( __( 'WordPress emails', 'all-in-one-utilities' ), __( 'Turn each account email on or off and edit its subject and body.', 'all-in-one-utilities' ) ),
				)
			),
			__( 'WooCommerce', 'all-in-one-utilities' )    => self::group(
				__( 'Settings → WooCommerce', 'all-in-one-utilities' ),
				array(
					array( __( 'Country states', 'all-in-one-utilities' ), __( 'The state lists WooCommerce is missing for many countries.', 'all-in-one-utilities' ) ),
				)
			),
		);
	}

	/**
	 * All-in-One Utilities Pro.
	 *
	 * @return array<string,array{where:string,items:array<int,array{0:string,1:string}>}>
	 */
	public static function pro(): array {
		return array(
			__( 'Branding', 'all-in-one-utilities' )    => self::group(
				__( 'Settings → Branding', 'all-in-one-utilities' ),
				array(
					array( __( 'Brand colors', 'all-in-one-utilities' ), __( 'Main, accent, text, heading, link and button colors on the front end.', 'all-in-one-utilities' ) ),
					array( __( 'Typography', 'all-in-one-utilities' ), __( 'Font, size, weight and spacing for body text, H1–H6, links and buttons, with Google Fonts and a live preview.', 'all-in-one-utilities' ) ),
				)
			),
			__( 'Users', 'all-in-one-utilities' )       => self::group(
				__( 'Settings → Users, and the Users menu', 'all-in-one-utilities' ),
				array(
					array( __( 'Username requests', 'all-in-one-utilities' ), __( 'Users ask for a new username; approve or reject on one screen.', 'all-in-one-utilities' ) ),
					array( __( 'Switch from the toolbar', 'all-in-one-utilities' ), __( 'Search for any user and switch to them.', 'all-in-one-utilities' ) ),
					array( __( 'Redesigned Users screen', 'all-in-one-utilities' ), __( 'Role and status cards and a Logins column.', 'all-in-one-utilities' ) ),
					array( __( 'User filters and export', 'all-in-one-utilities' ), __( 'Filter by registration, login activity and status; export to CSV.', 'all-in-one-utilities' ) ),
					array( __( 'Disable accounts', 'all-in-one-utilities' ), __( 'Block sign-in without deleting, optionally for a set time.', 'all-in-one-utilities' ) ),
					array( __( 'User notes', 'all-in-one-utilities' ), __( 'Private administrator notes on each user.', 'all-in-one-utilities' ) ),
					array( __( 'Column manager', 'all-in-one-utilities' ), __( 'Choose and reorder the Users table columns.', 'all-in-one-utilities' ) ),
					array( __( 'Activity log', 'all-in-one-utilities' ), __( 'Who changed content, media, users, plugins, themes, settings and orders.', 'all-in-one-utilities' ) ),
					array( __( 'Profile fields', 'all-in-one-utilities' ), __( 'Your own fields, also on WooCommerce account forms.', 'all-in-one-utilities' ) ),
					array( __( 'Bulk role manager', 'all-in-one-utilities' ), __( 'Add or remove a role for many users at once.', 'all-in-one-utilities' ) ),
					array( __( 'Role editor', 'all-in-one-utilities' ), __( 'Create, copy, rename and delete roles and their capabilities.', 'all-in-one-utilities' ) ),
					array( __( 'Import users', 'all-in-one-utilities' ), __( 'From CSV, with a row-by-row preview.', 'all-in-one-utilities' ) ),
					array( __( 'Login history', 'all-in-one-utilities' ), __( 'Recent logins and failed attempts on each profile.', 'all-in-one-utilities' ) ),
				)
			),
			__( 'Login & security', 'all-in-one-utilities' ) => self::group(
				__( 'Settings → Login Page and Security', 'all-in-one-utilities' ),
				array(
					array( __( 'Login page designs', 'all-in-one-utilities' ), __( 'Premade templates, a color palette and a side image.', 'all-in-one-utilities' ) ),
					array( __( 'Custom login URL', 'all-in-one-utilities' ), __( 'Move wp-login.php to an address you choose.', 'all-in-one-utilities' ) ),
					array( __( 'Two-factor authentication', 'all-in-one-utilities' ), __( 'Authenticator app, email code or backup codes.', 'all-in-one-utilities' ) ),
					array( __( 'IP allowlist and blocklist', 'all-in-one-utilities' ), __( 'For the login page, wp-admin or the whole site.', 'all-in-one-utilities' ) ),
					array( __( 'Password expiration', 'all-in-one-utilities' ), __( 'Chosen roles change their password every N days.', 'all-in-one-utilities' ) ),
					array( __( 'Sessions', 'all-in-one-utilities' ), __( 'See and end live sessions, limit them per user, and set login length.', 'all-in-one-utilities' ) ),
					array( __( 'Login redirects', 'all-in-one-utilities' ), __( 'A destination per role after login and logout.', 'all-in-one-utilities' ) ),
					array( __( 'Login notifications', 'all-in-one-utilities' ), __( 'Email users about new logins, and admins about watched roles.', 'all-in-one-utilities' ) ),
					array( __( 'Login activity log', 'all-in-one-utilities' ), __( 'Logins, failures, logouts and lockouts, with CSV export.', 'all-in-one-utilities' ) ),
					array( __( 'Temporary access', 'all-in-one-utilities' ), __( 'Passwordless login links that expire.', 'all-in-one-utilities' ) ),
				)
			),
			__( 'Media', 'all-in-one-utilities' )       => self::group(
				__( 'Settings → Media, and the Media menu', 'all-in-one-utilities' ),
				array(
					array( __( 'Fallback image per type', 'all-in-one-utilities' ), __( 'A different default featured image for each content type.', 'all-in-one-utilities' ) ),
					array( __( 'Replace or rename files', 'all-in-one-utilities' ), __( 'Swap or rename a file without breaking links.', 'all-in-one-utilities' ) ),
					array( __( 'Media folders', 'all-in-one-utilities' ), __( 'Organize the Media Library into folders.', 'all-in-one-utilities' ) ),
					array( __( 'Bulk featured images', 'all-in-one-utilities' ), __( 'Set one image on many items, or use each one\'s first image.', 'all-in-one-utilities' ) ),
					array( __( 'Filename cleanup', 'all-in-one-utilities' ), __( 'Tidy file names on upload, with title and alt text from the name.', 'all-in-one-utilities' ) ),
					array( __( 'Unused media', 'all-in-one-utilities' ), __( 'Find files used nowhere (review only).', 'all-in-one-utilities' ) ),
					array( __( 'Alt text editor', 'all-in-one-utilities' ), __( 'Every image\'s alt text on one screen, with suggestions.', 'all-in-one-utilities' ) ),
				)
			),
			__( 'Admin', 'all-in-one-utilities' )       => self::group(
				__( 'Settings → Admin', 'all-in-one-utilities' ),
				array(
					array( __( 'White label', 'all-in-one-utilities' ), __( 'Remove WordPress branding from wp-admin.', 'all-in-one-utilities' ) ),
					array( __( 'Admin color scheme', 'all-in-one-utilities' ), __( 'A scheme built from your brand colors.', 'all-in-one-utilities' ) ),
					array( __( 'Admin menu editor', 'all-in-one-utilities' ), __( 'Reorder the menu and hide items per role.', 'all-in-one-utilities' ) ),
					array( __( 'Role-based dashboard', 'all-in-one-utilities' ), __( 'Widgets and columns per role, plus your own widgets.', 'all-in-one-utilities' ) ),
					array( __( 'Admin notices', 'all-in-one-utilities' ), __( 'Your own messages on admin screens, dismissible per user.', 'all-in-one-utilities' ) ),
				)
			),
			__( 'Performance', 'all-in-one-utilities' ) => self::group(
				__( 'Settings → Performance, and Tools → Performance', 'all-in-one-utilities' ),
				array(
					array( __( 'Cleanup schedule', 'all-in-one-utilities' ), __( 'Run Database Cleanup daily, weekly or monthly.', 'all-in-one-utilities' ) ),
					array( __( 'Script loading', 'all-in-one-utilities' ), __( 'Defer or delay chosen scripts.', 'all-in-one-utilities' ) ),
					array( __( 'Page assets', 'all-in-one-utilities' ), __( 'Stop styles and scripts loading on pages that don\'t use them.', 'all-in-one-utilities' ) ),
					array( __( 'Diagnostics', 'all-in-one-utilities' ), __( 'A checklist and a homepage speed check.', 'all-in-one-utilities' ) ),
					array( __( 'Autoloaded options', 'all-in-one-utilities' ), __( 'See the biggest ones and stop them autoloading.', 'all-in-one-utilities' ) ),
					array( __( 'Transients and cron', 'all-in-one-utilities' ), __( 'Clear expired transients; run or delete cron events.', 'all-in-one-utilities' ) ),
					array( __( 'Database backup', 'all-in-one-utilities' ), __( 'Export and restore the site\'s tables as .sql.', 'all-in-one-utilities' ) ),
				)
			),
			__( 'Content', 'all-in-one-utilities' )     => self::group(
				__( 'Settings → Content and Post Types, and Tools', 'all-in-one-utilities' ),
				array(
					array( __( 'Post expiration', 'all-in-one-utilities' ), __( 'Unpublish, make private or trash at a set time.', 'all-in-one-utilities' ) ),
					array( __( 'Revision control', 'all-in-one-utilities' ), __( 'Limits per type, and a tool to trim existing revisions.', 'all-in-one-utilities' ) ),
					array( __( 'Custom sorting', 'all-in-one-utilities' ), __( 'Drag-and-drop ordering on list screens.', 'all-in-one-utilities' ) ),
					array( __( 'Search & replace', 'all-in-one-utilities' ), __( 'Preview every change, safe for serialized data, with undo.', 'all-in-one-utilities' ) ),
					array( __( 'Duplicate finder extras', 'all-in-one-utilities' ), __( 'Match by content or fields, delete permanently, add 301 redirects.', 'all-in-one-utilities' ) ),
					array( __( 'Custom post types and taxonomies', 'all-in-one-utilities' ), __( 'From just two names, or every option; with "Get the code".', 'all-in-one-utilities' ) ),
					array( __( 'Code snippets', 'all-in-one-utilities' ), __( 'Named CSS, JS, HTML or PHP snippets with placement and conditions.', 'all-in-one-utilities' ) ),
				)
			),
			__( 'Email', 'all-in-one-utilities' )       => self::group(
				__( 'Settings → Emails, and the Email Queue screen', 'all-in-one-utilities' ),
				array(
					array( __( 'SMTP', 'all-in-one-utilities' ), __( 'Send through a mail server or service; the password is stored encrypted.', 'all-in-one-utilities' ) ),
					array( __( 'Email branding', 'all-in-one-utilities' ), __( 'Header and footer templates for emails.', 'all-in-one-utilities' ) ),
					array( __( 'More email variables', 'all-in-one-utilities' ), __( 'Site, date and user placeholders in every email.', 'all-in-one-utilities' ) ),
					array( __( 'Failed email retry', 'all-in-one-utilities' ), __( 'From the Email Log, or automatically.', 'all-in-one-utilities' ) ),
					array( __( 'Email queue', 'all-in-one-utilities' ), __( 'Send email in the background at a set rate.', 'all-in-one-utilities' ) ),
					array( __( 'Notification rules', 'all-in-one-utilities' ), __( '"When X happens, email Y" rules.', 'all-in-one-utilities' ) ),
					array( __( 'Admin alerts', 'all-in-one-utilities' ), __( 'Plugin and theme changes, new administrators, lockouts and updates.', 'all-in-one-utilities' ) ),
				)
			),
			__( 'Developer', 'all-in-one-utilities' )   => self::group(
				__( 'Tools → Developer and Import/Export', 'all-in-one-utilities' ),
				array(
					array( __( 'Error log viewer', 'all-in-one-utilities' ), __( 'Grouped and filterable.', 'all-in-one-utilities' ) ),
					array( __( 'Hooks inspector', 'all-in-one-utilities' ), __( 'Every callback on a hook, with its file and line.', 'all-in-one-utilities' ) ),
					array( __( 'REST API inspector', 'all-in-one-utilities' ), __( 'Every route, with public ones flagged.', 'all-in-one-utilities' ) ),
					array( __( 'Database viewer', 'all-in-one-utilities' ), __( 'Browse tables, read-only.', 'all-in-one-utilities' ) ),
					array( __( 'Settings presets', 'all-in-one-utilities' ), __( 'Apply, save, download and undo presets.', 'all-in-one-utilities' ) ),
				)
			),
		);
	}

	/**
	 * Woo Add-on.
	 *
	 * @return array<string,array{where:string,items:array<int,array{0:string,1:string}>}>
	 */
	public static function woo(): array {
		return array(
			__( 'Cart', 'all-in-one-utilities' ) => self::group(
				__( 'WooCommerce → Cart', 'all-in-one-utilities' ),
				array(
					array( __( 'Order amount limits', 'all-in-one-utilities' ), __( 'Minimum and maximum cart total, with your messages.', 'all-in-one-utilities' ) ),
					array( __( 'Product quantity rules', 'all-in-one-utilities' ), __( 'Minimum, maximum, step and per-customer limits.', 'all-in-one-utilities' ) ),
					array( __( 'Cart notices', 'all-in-one-utilities' ), __( 'Conditional messages, e.g. "Spend $10 more for free shipping".', 'all-in-one-utilities' ) ),
					array( __( 'Automatic coupons', 'all-in-one-utilities' ), __( 'Apply a coupon by itself when a condition holds.', 'all-in-one-utilities' ) ),
					array( __( 'Global discount', 'all-in-one-utilities' ), __( 'A sale on everything or chosen categories, optionally between dates.', 'all-in-one-utilities' ) ),
					array( __( 'One category per cart', 'all-in-one-utilities' ), __( 'Or one tag, brand or shipping class.', 'all-in-one-utilities' ) ),
					array( __( 'Add several products by link', 'all-in-one-utilities' ), __( 'One link fills the cart.', 'all-in-one-utilities' ) ),
					array( __( 'Automatic cart update', 'all-in-one-utilities' ), __( 'No "Update cart" click needed.', 'all-in-one-utilities' ) ),
					array( __( 'Country discounts', 'all-in-one-utilities' ), __( 'Purchasing-power-parity pricing per country.', 'all-in-one-utilities' ) ),
				)
			),
			__( 'Shop & product page', 'all-in-one-utilities' ) => self::group(
				__( 'WooCommerce → Shop Display and Product Page', 'all-in-one-utilities' ),
				array(
					array( __( 'Add to cart text', 'all-in-one-utilities' ), __( 'Per product type, out of stock and per product.', 'all-in-one-utilities' ) ),
					array( __( 'Hide prices', 'all-in-one-utilities' ), __( 'For logged-out visitors or chosen roles.', 'all-in-one-utilities' ) ),
					array( __( 'Vacation mode', 'all-in-one-utilities' ), __( 'A message and paused orders, optionally between dates.', 'all-in-one-utilities' ) ),
					array( __( 'Stock and sorting', 'all-in-one-utilities' ), __( '"Only 3 left" on lists, and in-stock products first.', 'all-in-one-utilities' ) ),
					array( __( 'Price display', 'all-in-one-utilities' ), __( 'With and without tax, prefix and suffix, variable price format.', 'all-in-one-utilities' ) ),
					array( __( 'Shop layout', 'all-in-one-utilities' ), __( 'Equal-height grid, no sorting dropdown, second category description.', 'all-in-one-utilities' ) ),
					array( __( 'Quantity controls', 'all-in-one-utilities' ), __( 'Plus and minus buttons, or a dropdown.', 'all-in-one-utilities' ) ),
					array( __( 'Product tabs', 'all-in-one-utilities' ), __( 'Rename, reorder, hide or add tabs; as tabs, accordion or stacked.', 'all-in-one-utilities' ) ),
					array( __( 'Product page extras', 'all-in-one-utilities' ), __( 'Hide SKU and terms, vertical gallery, sale countdown, block editor.', 'all-in-one-utilities' ) ),
					array( __( 'Variation fields', 'all-in-one-utilities' ), __( 'Your own fields on each variation.', 'all-in-one-utilities' ) ),
					array( __( 'Disable reviews', 'all-in-one-utilities' ), __( 'Turn product reviews off sitewide.', 'all-in-one-utilities' ) ),
					array( __( 'Related products', 'all-in-one-utilities' ), __( 'Control or remove the section.', 'all-in-one-utilities' ) ),
				)
			),
			__( 'Checkout & account', 'all-in-one-utilities' ) => self::group(
				__( 'WooCommerce → Checkout and My Account', 'all-in-one-utilities' ),
				array(
					array( __( 'Checkout fields', 'all-in-one-utilities' ), __( 'Twelve field types, required or conditional, classic and block checkout.', 'all-in-one-utilities' ) ),
					array( __( 'Shorter checkout', 'all-in-one-utilities' ), __( 'Hide fields for virtual products; change quantities on checkout.', 'all-in-one-utilities' ) ),
					array( __( 'Email blacklist', 'all-in-one-utilities' ), __( 'Block addresses, domains or patterns from ordering.', 'all-in-one-utilities' ) ),
					array( __( 'Checkout content and scripts', 'all-in-one-utilities' ), __( 'Above or below the checkout and on the thank-you page.', 'all-in-one-utilities' ) ),
					array( __( 'Custom thank-you page', 'all-in-one-utilities' ), __( 'Redirect after ordering, with the order details.', 'all-in-one-utilities' ) ),
					array( __( 'Registration fields', 'all-in-one-utilities' ), __( 'Extra fields on the registration form.', 'all-in-one-utilities' ) ),
					array( __( 'My Account menu', 'all-in-one-utilities' ), __( 'Rename, reorder, hide or add account tabs.', 'all-in-one-utilities' ) ),
					array( __( 'Login and registration forms', 'all-in-one-utilities' ), __( 'Shortcodes with redirect pages.', 'all-in-one-utilities' ) ),
					array( __( 'reCAPTCHA', 'all-in-one-utilities' ), __( 'On login, registration, lost password and checkout.', 'all-in-one-utilities' ) ),
					array( __( 'State editor', 'all-in-one-utilities' ), __( 'Hide, rename or add states per country.', 'all-in-one-utilities' ) ),
				)
			),
			__( 'Orders & payments', 'all-in-one-utilities' ) => self::group(
				__( 'WooCommerce → Orders and Payments', 'all-in-one-utilities' ),
				array(
					array( __( 'Custom order statuses', 'all-in-one-utilities' ), __( 'With color, "counts as paid" and a customer email.', 'all-in-one-utilities' ) ),
					array( __( 'Autocomplete orders', 'all-in-one-utilities' ), __( 'Skip Processing for virtual, paid or chosen orders.', 'all-in-one-utilities' ) ),
					array( __( 'Split orders', 'all-in-one-utilities' ), __( 'One order per category, shipping class, stock status or product.', 'all-in-one-utilities' ) ),
					array( __( 'Manual order tools', 'all-in-one-utilities' ), __( 'New-customer form, invoice with payment link, reminders.', 'all-in-one-utilities' ) ),
					array( __( 'Orders screen extras', 'all-in-one-utilities' ), __( 'Billing email column, own menu item, thank-you preview.', 'all-in-one-utilities' ) ),
					array( __( 'Add-to-cart stats', 'all-in-one-utilities' ), __( 'Adds and conversion per product.', 'all-in-one-utilities' ) ),
					array( __( 'Copy orders to another store', 'all-in-one-utilities' ), __( 'Through its REST API, matching products by SKU.', 'all-in-one-utilities' ) ),
					array( __( 'Sales by state report', 'all-in-one-utilities' ), __( 'Orders, tax, shipping and refunds per state, with CSV.', 'all-in-one-utilities' ) ),
					array( __( 'Conditional payment methods', 'all-in-one-utilities' ), __( 'By category, shipping, country, role, total, product type or class.', 'all-in-one-utilities' ) ),
					array( __( 'Conditional bank accounts', 'all-in-one-utilities' ), __( 'Bank transfer accounts by country or currency.', 'all-in-one-utilities' ) ),
				)
			),
			__( 'Shipping & emails', 'all-in-one-utilities' ) => self::group(
				__( 'WooCommerce → Shipping and Emails', 'all-in-one-utilities' ),
				array(
					array( __( 'Shipping by weight or amount', 'all-in-one-utilities' ), __( 'Two zone shipping methods priced by bands.', 'all-in-one-utilities' ) ),
					array( __( 'Shipping rules', 'all-in-one-utilities' ), __( 'Only free shipping when it applies, weight ranges, class exclusions.', 'all-in-one-utilities' ) ),
					array( __( 'Split into packages', 'all-in-one-utilities' ), __( 'By shipping class or category.', 'all-in-one-utilities' ) ),
					array( __( 'Email recipients', 'all-in-one-utilities' ), __( 'Extra To, Cc and Bcc per WooCommerce email.', 'all-in-one-utilities' ) ),
					array( __( 'Email attachments', 'all-in-one-utilities' ), __( 'Files from the Media Library per email.', 'all-in-one-utilities' ) ),
					array( __( 'Email content and CSS', 'all-in-one-utilities' ), __( 'Your own text and styles per email.', 'all-in-one-utilities' ) ),
				)
			),
			__( 'Customers & growth', 'all-in-one-utilities' ) => self::group(
				__( 'WooCommerce screens, Users and Products', 'all-in-one-utilities' ),
				array(
					array( __( 'Rewards', 'all-in-one-utilities' ), __( 'A daily streak and points for purchases, spent at checkout.', 'all-in-one-utilities' ) ),
					array( __( 'Abandoned cart recovery', 'all-in-one-utilities' ), __( 'Track abandoned carts and send reminders.', 'all-in-one-utilities' ) ),
					array( __( 'Stock alerts', 'all-in-one-utilities' ), __( 'Back-in-stock sign-ups and a daily low-stock digest.', 'all-in-one-utilities' ) ),
					array( __( 'Customer columns', 'all-in-one-utilities' ), __( 'Orders, spending and subscriptions on the Users screen.', 'all-in-one-utilities' ) ),
					array( __( 'Export orders', 'all-in-one-utilities' ), __( 'To CSV.', 'all-in-one-utilities' ) ),
					array( __( 'Bulk price editor', 'all-in-one-utilities' ), __( 'Change many prices at once.', 'all-in-one-utilities' ) ),
					array( __( 'Subscription insights', 'all-in-one-utilities' ), __( 'With WooCommerce Subscriptions.', 'all-in-one-utilities' ) ),
					array( __( 'Store maintenance', 'all-in-one-utilities' ), __( 'Term recount, cart fragments control, System Report details.', 'all-in-one-utilities' ) ),
				)
			),
		);
	}

	/**
	 * Tools Add-on.
	 *
	 * @return array<string,array{where:string,items:array<int,array{0:string,1:string}>}>
	 */
	public static function tools(): array {
		return array(
			__( 'Packages & updates', 'all-in-one-utilities' ) => self::group(
				__( 'Tools screen', 'all-in-one-utilities' ),
				array(
					array( __( 'Downloads', 'all-in-one-utilities' ), __( 'Any installed plugin or theme as a ZIP.', 'all-in-one-utilities' ) ),
					array( __( 'Rollback', 'all-in-one-utilities' ), __( 'Restore a backup, or install an older WordPress.org release.', 'all-in-one-utilities' ) ),
					array( __( 'Safe updates', 'all-in-one-utilities' ), __( 'A ZIP backup before every plugin and theme update.', 'all-in-one-utilities' ) ),
					array( __( 'WordPress core version', 'all-in-one-utilities' ), __( 'Install a specific version through the Updates screen.', 'all-in-one-utilities' ) ),
				)
			),
		);
	}

	/**
	 * Chat.
	 *
	 * @return array<string,array{where:string,items:array<int,array{0:string,1:string}>}>
	 */
	public static function chat(): array {
		return array(
			__( 'Chat', 'all-in-one-utilities' ) => self::group(
				__( 'Chat screen, and the button on every admin screen', 'all-in-one-utilities' ),
				array(
					array( __( 'Find any setting', 'all-in-one-utilities' ), __( 'Ask in plain words; it opens the exact setting, highlighted.', 'all-in-one-utilities' ) ),
					array( __( 'Status questions', 'all-in-one-utilities' ), __( '"Is email logging on?" across every plugin in the family.', 'all-in-one-utilities' ) ),
					array( __( 'Step-by-step answers', 'all-in-one-utilities' ), __( 'What a setting does and how to change it.', 'all-in-one-utilities' ) ),
					array( __( 'Chat button', 'all-in-one-utilities' ), __( 'A corner panel that keeps the conversation between screens.', 'all-in-one-utilities' ) ),
					array( __( 'Private by design', 'all-in-one-utilities' ), __( 'Runs on your server; passwords, keys and licenses are never shown.', 'all-in-one-utilities' ) ),
				)
			),
		);
	}
}
