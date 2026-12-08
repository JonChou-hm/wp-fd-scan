<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Berichttype "zeplanix_listing" (voertuigen). 2.2.4: eigen, uniek voorvoegsel (regel van WordPress.org).
 * Het webadres (standaard /vehicles/naam/) stel je in bij Instellingen › Permalinks.
 */
function zeplanix_register_post_type() {
	if ( ! post_type_exists( ZEPLANIX_PT ) ) {
		$GLOBALS['zeplanix_own_pt'] = true; // altijd waar sinds 2.2.4 (eigen berichttype)
		register_post_type(
			ZEPLANIX_PT,
			array(
				'labels'       => array(
					'name'          => 'Wagens',
					'singular_name' => 'Wagen',
					'add_new'       => 'Nieuwe wagen',
					'add_new_item'  => 'Nieuwe wagen toevoegen',
					'edit_item'     => 'Wagen bewerken',
					'new_item'      => 'Nieuwe wagen',
					'view_item'     => 'Wagen bekijken',
					'search_items'  => 'Wagens zoeken',
					'not_found'     => 'Geen wagens gevonden',
					'all_items'     => 'Alle wagens',
					'menu_name'     => 'Zeplanix One', // 2.2.10: productnaam voluit in het menu
				),
				'public'       => true,
				'has_archive'  => false,
				'rewrite'      => array( 'slug' => zeplanix_listing_slug(), 'with_front' => false ),
				'menu_icon'    => 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjQwIDQwIDQzMiA0MzIiPjxnIHRyYW5zZm9ybT0idHJhbnNsYXRlKDI1NiAyNTYpIHNjYWxlKC44MSkgdHJhbnNsYXRlKC03MDQgLTQ2OSkiPjxwYXRoIGZpbGw9IiNhN2FhYWQiIGZpbGwtcnVsZT0iZXZlbm9kZCIgZD0iTTYzNywzMzcgTDg5NywzMzcgTDg5NywzMzggTDkwNiwzMzggTDkwNiwzMzkgTDkxNCwzNDAgTDkxNCwzNDEgTDkyMCwzNDIgTDkyMCwzNDMgTDkyMiwzNDMgTDkyMiwzNDQgTDkyNCwzNDQgTDkyNCwzNDUgTDkzMCwzNDcgTDkzMCwzNDggTDkzMywzNDkgTDkzMywzNTAgTDk0NSwzNjEgTDk0NSwzNjMgTDk0NywzNjQgTDk0NywzNjYgTDk0OCwzNjYgTDk0OCwzNjggTDk0OSwzNjggTDk0OSwzNzAgTDk1MCwzNzAgTDk1MCwzNzMgTDk1MSwzNzMgTDk1MSwzNzUgTDk1MiwzNzUgTDk1MywzODUgTDk1NCwzODUgTDk1NCwzOTcgTDk1MywzOTcgTDk1Myw0MDIgTDk1Miw0MDIgTDk1MCw0MTEgTDk0OSw0MTEgTDk0OSw0MTMgTDk0OCw0MTMgTDk0OCw0MTUgTDk0Nyw0MTUgTDk0Nyw0MTcgTDk0Niw0MTcgTDk0Niw0MTkgTDk0NSw0MTkgTDk0Myw0MjUgTDk0MSw0MjYgTDkzOSw0MzIgTDkzOCw0MzIgTDkzNyw0MzUgTDkzNSw0MzYgTDkzNSw0MzggTDkzNCw0MzggTDkzNCw0NDAgTDkzMyw0NDAgTDkzMSw0NDYgTDkyOSw0NDcgTDkyOCw0NTEgTDkyNiw0NTIgTDkyNiw0NTQgTDkyNSw0NTQgTDkyMyw0NjAgTDkyMSw0NjEgTDkxOSw0NjcgTDkxNyw0NjggTDkxNSw0NzQgTDkxMyw0NzUgTDkxMyw0NzcgTDkxMiw0NzcgTDkxMiw0NzkgTDkxMCw0ODAgTDkwOCw0ODYgTDkwNiw0ODcgTDkwNCw0OTMgTDkwMiw0OTQgTDkwMiw0OTYgTDkwMSw0OTYgTDkwMSw0OTggTDg5OSw0OTkgTDg5Nyw1MDUgTDg5NSw1MDYgTDg5Myw1MTIgTDg5MSw1MTMgTDg4OSw1MTkgTDg4Nyw1MjAgTDg4NSw1MjYgTDg4Myw1MjcgTDg4MSw1MzMgTDg3OSw1MzQgTDg3OSw1MzYgTDg3OCw1MzYgTDg3Niw1NDIgTDg3NCw1NDMgTDg3Myw1NDcgTDg3MSw1NDggTDg3MSw1NTAgTDg2OSw1NTEgTDg2OCw1NTUgTDg2Niw1NTYgTDg2Niw1NTggTDg2Miw1NjEgTDg2Miw1NjMgTDg2MSw1NjMgTDg0OCw1NzcgTDg0Niw1NzcgTDg0Niw1NzggTDg0NSw1NzggTDg0NCw1ODAgTDg0Miw1ODAgTDg0MCw1ODMgTDgzOCw1ODMgTDgzNyw1ODUgTDgzMyw1ODYgTDgzMiw1ODggTDgzMCw1ODggTDgzMCw1ODkgTDgyOCw1ODkgTDgyOCw1OTAgTDgyNiw1OTAgTDgyNiw1OTEgTDgyNCw1OTEgTDgyNCw1OTIgTDgyMSw1OTIgTDgyMSw1OTMgTDgxOSw1OTMgTDgxOSw1OTQgTDgxMiw1OTUgTDgxMiw1OTYgTDgwOSw1OTYgTDgwOSw1OTcgTDc5OSw1OTggTDc5OSw1OTkgTDc2OSw1OTkgTDYyNSw1OTkgTDYyNSw2MDAgTDYyMyw2MDAgTDYyMyw1OTkgTDUxMCw1OTkgTDUxMCw2MDAgTDUwOCw2MDAgTDUwOCw1OTkgTDQ5OCw1OTkgTDQ5OCw1OTggTDQ5MCw1OTcgTDQ5MCw1OTYgTDQ4Nyw1OTYgTDQ4Nyw1OTUgTDQ4NSw1OTUgTDQ4NSw1OTQgTDQ4Miw1OTQgTDQ4Miw1OTMgTDQ3Niw1OTEgTDQ3NSw1ODkgTDQ3Myw1ODkgTDQ3Miw1ODcgTDQ3MCw1ODcgTDQ3MCw1ODYgTDQ2NCw1ODEgTDQ2NCw1NzkgTDQ2MSw1NzcgTDQ2MSw1NzUgTDQ1OSw1NzQgTDQ1OCw1NjkgTDQ1Nyw1NjkgTDQ1Nyw1NjYgTDQ1Niw1NjYgTDQ1Niw1NjMgTDQ1NSw1NjMgTDQ1NSw1NTUgTDQ1NCw1NTUgTDQ1NCw1NTMgTDQ1NSw1NTMgTDQ1NSw1NDQgTDQ1Niw1NDQgTDQ1Niw1NDAgTDQ1Nyw1NDAgTDQ1Nyw1MzcgTDQ1OCw1MzcgTDQ1OCw1MzUgTDQ1OSw1MzUgTDQ1OSw1MzIgTDQ2MCw1MzIgTDQ2Miw1MjYgTDQ2NCw1MjUgTDQ2NSw1MjEgTDQ2Nyw1MjAgTDQ2OCw1MTYgTDQ3MCw1MTUgTDQ3MCw1MTMgTDQ3MSw1MTMgTDQ3Miw1MTAgTDQ3NCw1MDkgTDQ3NSw1MDUgTDQ3Nyw1MDQgTDQ3Nyw1MDIgTDQ3OCw1MDIgTDQ3OSw0OTkgTDQ4MSw0OTggTDQ4Miw0OTQgTDQ4Myw0OTQgTDQ4NCw0OTEgTDQ4Niw0OTAgTDQ4Niw0ODggTDQ4Nyw0ODggTDQ4Nyw0ODYgTDQ4OSw0ODUgTDQ5MCw0ODEgTDQ5MSw0ODEgTDQ5Miw0NzggTDQ5NCw0NzcgTDQ5NSw0NzMgTDQ5Niw0NzMgTDQ5Nyw0NzAgTDQ5OSw0NjkgTDQ5OSw0NjcgTDUwMCw0NjcgTDUwMCw0NjUgTDUwMiw0NjQgTDUwMyw0NjAgTDUwNCw0NjAgTDUwNSw0NTcgTDUwNyw0NTYgTDUwOCw0NTIgTDUxMCw0NTEgTDUxMCw0NDkgTDUxMSw0NDkgTDUxMiw0NDYgTDUxNCw0NDUgTDUxNCw0NDMgTDUxNSw0NDMgTDUxNSw0NDEgTDUxNyw0NDAgTDUxNyw0MzggTDUxOSw0MzcgTDUyMCw0MzMgTDUyMiw0MzIgTDUyMiw0MzAgTDUyMyw0MzAgTDUyNCw0MjcgTDUyNiw0MjYgTDUyNyw0MjIgTDUyOCw0MjIgTDUyOSw0MTkgTDUzMSw0MTggTDUzMiw0MTQgTDUzNCw0MTMgTDUzNCw0MTEgTDUzNSw0MTEgTDUzNiw0MDggTDUzOCw0MDcgTDUzOSw0MDMgTDU0MCw0MDMgTDU0MSw0MDAgTDU0MywzOTkgTDU0NCwzOTUgTDU0NSwzOTUgTDU0NiwzOTIgTDU0OCwzOTEgTDU0OSwzODcgTDU1MCwzODcgTDU1MCwzODYgTDU1MiwzODUgTDU1MiwzODMgTDU1NSwzODEgTDU1NSwzNzkgTDU2MywzNzIgTDU2MywzNzAgTDU2NCwzNzAgTDU2NywzNjYgTDU2OSwzNjYgTDU3MywzNjEgTDU3NSwzNjEgTDU3NywzNTggTDU3OSwzNTggTDU4MSwzNTUgTDU4MywzNTUgTDU4NCwzNTMgTDU4OCwzNTIgTDU4OSwzNTAgTDU5MSwzNTAgTDU5MSwzNDkgTDU5MywzNDkgTDU5MywzNDggTDU5NSwzNDggTDU5NSwzNDcgTDU5OCwzNDcgTDU5OCwzNDYgTDYwMCwzNDYgTDYwMCwzNDUgTDYwMywzNDUgTDYwMywzNDQgTDYwNSwzNDQgTDYwNSwzNDMgTDYwOCwzNDMgTDYwOCwzNDIgTDYxMiwzNDIgTDYxMiwzNDEgTDYxNiwzNDEgTDYxNiwzNDAgTDYyMCwzNDAgTDYyMCwzMzkgTDYyNywzMzkgTDYyNywzMzggTDYzNywzMzggWiBNNjcwLDM4MSBMNjY5LDM4MSBMNjY5LDM4MiBMNjYzLDM4MiBMNjYzLDM4MyBMNjU1LDM4NCBMNjU1LDM4NSBMNjUzLDM4NSBMNjUzLDM4NiBMNjUwLDM4NiBMNjUwLDM4NyBMNjQ0LDM4OSBMNjQzLDM5MSBMNjQxLDM5MSBMNjQwLDM5MyBMNjM4LDM5MyBMNjM2LDM5NiBMNjM0LDM5NiBMNjM0LDM5NyBMNjI0LDQwNiBMNjI0LDQwOCBMNjIxLDQxMCBMNjIxLDQxMiBMNjE4LDQxNCBMNjE4LDQxNiBMNjE2LDQxNyBMNjE1LDQyMSBMNjEzLDQyMiBMNjEzLDQyNCBMNjExLDQyNSBMNjEwLDQyOSBMNjA4LDQzMCBMNjA3LDQzNCBMNjA1LDQzNSBMNjA0LDQzOSBMNjAyLDQ0MCBMNjAyLDQ0MiBMNjAwLDQ0MyBMNTk5LDQ0NyBMNTk3LDQ0OCBMNTk3LDQ1MCBMNTk1LDQ1MSBMNTk0LDQ1NSBMNTkyLDQ1NiBMNTkxLDQ2MCBMNTkwLDQ2MCBMNTg5LDQ2MyBMNTg3LDQ2NCBMNTg1LDQ3MCBMNTgzLDQ3MSBMNTgzLDQ3MyBMNTgxLDQ3NCBMNTgxLDQ3NiBMNTgwLDQ3NiBMNTgwLDQ3OCBMNTc4LDQ3OSBMNTc3LDQ4MyBMNTc1LDQ4NCBMNTc0LDQ4OCBMNTcyLDQ4OSBMNTcyLDQ5MSBMNTcwLDQ5MiBMNTY5LDQ5NiBMNTY3LDQ5NyBMNTY1LDUwMyBMNTYzLDUwNCBMNTYzLDUwNiBMNTYyLDUwNiBMNTYyLDUwOCBMNTYwLDUwOSBMNTU5LDUxMyBMNTU3LDUxNCBMNTU2LDUxOCBMNTU0LDUxOSBMNTU0LDUyMSBMNTUzLDUyMSBMNTUzLDUyMyBMNTUyLDUyMyBMNTUyLDUyNSBMNTUxLDUyNSBMNTUxLDUyOCBMNTUwLDUyOCBMNTUwLDUzOSBMNTUxLDUzOSBMNTUxLDU0MiBMNTU0LDU0NCBMNTU0LDU0NiBMNTU2LDU0NiBMNTU3LDU0OCBMNTU5LDU0OCBMNTU5LDU0OSBMNTYxLDU0OSBMNTYxLDU1MCBMNTY0LDU1MCBMNTY0LDU1MSBMNzQwLDU1MSBMNzUxLDU1MCBMNzUxLDU0OSBMNzU2LDU0OSBMNzU2LDU0OCBMNzYyLDU0NyBMNzYyLDU0NiBMNzY0LDU0NiBMNzY0LDU0NSBMNzY2LDU0NSBMNzY2LDU0NCBMNzY4LDU0NCBMNzY4LDU0MyBMNzc0LDU0MSBMNzc1LDUzOSBMNzc3LDUzOSBMNzc5LDUzNiBMNzgxLDUzNiBMNzgxLDUzNSBMNzkwLDUyNyBMNzkwLDUyNSBMNzkzLDUyMyBMNzkzLDUyMSBMNzk1LDUyMCBMNzk1LDUxOCBMNzk2LDUxOCBMNzk3LDUxNSBMNzk5LDUxNCBMODAxLDUwOCBMODAzLDUwNyBMODAzLDUwNSBMODA0LDUwNSBMODA0LDUwMyBMODA2LDUwMiBMODA3LDQ5OCBMODA5LDQ5NyBMODEwLDQ5MyBMODEyLDQ5MiBMODEzLDQ4OCBMODE1LDQ4NyBMODE2LDQ4MyBMODE4LDQ4MiBMODE5LDQ3OCBMODIxLDQ3NyBMODIyLDQ3MyBMODI0LDQ3MiBMODI1LDQ2OCBMODI3LDQ2NyBMODI4LDQ2MyBMODMwLDQ2MiBMODMxLDQ1OCBMODMzLDQ1NyBMODM0LDQ1MyBMODM2LDQ1MiBMODM4LDQ0NiBMODQwLDQ0NSBMODQxLDQ0MSBMODQzLDQ0MCBMODQ0LDQzNiBMODQ2LDQzNSBMODQ2LDQzMyBMODQ3LDQzMyBMODQ3LDQzMSBMODQ5LDQzMCBMODUwLDQyNiBMODUyLDQyNSBMODUzLDQyMSBMODU1LDQyMCBMODU1LDQxOCBMODU2LDQxOCBMODU2LDQxNiBMODU3LDQxNiBMODU3LDQxNCBMODU4LDQxNCBMODU4LDQxMSBMODU5LDQxMSBMODU5LDQwNyBMODYwLDQwNyBMODU5LDM5NSBMODU4LDM5NSBMODU3LDM5MSBMODU2LDM5MSBMODUzLDM4NyBMODUxLDM4NyBMODUxLDM4NiBMODQ4LDM4NSBMODQ4LDM4NCBMODQyLDM4MyBMODQyLDM4MiBMODE3LDM4MiBMODE3LDM4MSBaIi8+PC9nPjwvc3ZnPg==',
				'menu_position' => 5,
				'supports'     => array( 'title', 'editor', 'thumbnail', 'revisions' ),
				'show_in_rest' => false,
			)
		);
	}

	/* Aanvragen (proefrit, bod, inruil, bericht aan verkoper): alleen zichtbaar in het beheer. */
	register_post_type(
		'zeplanix_aanvraag',
		array(
			'labels'          => array(
				'name'          => 'Aanvragen',
				'singular_name' => 'Aanvraag',
				'menu_name'     => 'Aanvragen',
				'all_items'     => 'Aanvragen',
				'edit_item'     => 'Aanvraag bekijken',
				'not_found'     => 'Nog geen aanvragen',
			),
			'public'          => false,
			'show_ui'         => true,
			'show_in_menu'    => 'edit.php?post_type=' . ZEPLANIX_PT,
			'supports'        => array( 'title' ),
			/* 2.2.3: eigen rechten. Aanvragen bevatten klantgegevens: standaard alleen voor beheerders (zeplanix_grant_request_caps). */
			'capability_type' => array( 'zeplanix_aanvraag', 'zeplanix_aanvragen' ),
			'capabilities'    => array( 'create_posts' => 'do_not_allow' ),
			'map_meta_cap'    => true,
		)
	);
}

/** 2.2.4 – Basis van het webadres van een voertuig (Instellingen › Permalinks). */
function zeplanix_listing_slug() {
	$slug = sanitize_title( (string) get_option( 'zeplanix_listing_slug', '' ) );
	$slug = '' === $slug ? 'vehicles' : $slug;
	return (string) apply_filters( 'zeplanix_listing_slug', $slug );
}

/* Veld op Instellingen › Permalinks, naast de standaardinstellingen van WordPress. */
add_action( 'load-options-permalink.php', function () {
	if ( isset( $_POST['zeplanix_listing_slug'] ) && current_user_can( 'manage_options' ) ) {
		check_admin_referer( 'update-permalink' );
		$slug = sanitize_title( wp_unslash( $_POST['zeplanix_listing_slug'] ) );
		if ( $slug !== zeplanix_listing_slug() ) {
			update_option( 'zeplanix_listing_slug', $slug );
			update_option( 'zeplanix_flush_rewrite', 1 );
		}
	}
	add_settings_field(
		'zeplanix_listing_slug',
		esc_html( zeplanix_admin_txt( 'Basis voor voertuigen' ) ),
		function () {
			echo '<code>' . esc_html( home_url( '/' ) ) . '</code><input name="zeplanix_listing_slug" id="zeplanix_listing_slug" type="text" class="regular-text code" value="' . esc_attr( zeplanix_listing_slug() ) . '" placeholder="vehicles"><code>/' . esc_html( zeplanix_admin_txt( 'naam-van-het-voertuig' ) ) . '/</code>';
			echo '<p class="description">' . esc_html( zeplanix_admin_txt( 'Zeplanix One: het eerste deel van het webadres van elk voertuig.' ) ) . '</p>';
		},
		'permalink',
		'optional',
		array( 'label_for' => 'zeplanix_listing_slug' )
	);
} );

/* Nieuwe basis: regels één keer opnieuw opbouwen nadat het berichttype geregistreerd is. */
add_action( 'init', function () {
	if ( get_option( 'zeplanix_flush_rewrite' ) ) {
		delete_option( 'zeplanix_flush_rewrite' );
		flush_rewrite_rules();
	}
}, 99 );

/** 2.2.3 – Rechten op aanvragen (primitieve capabilities van het berichttype zeplanix_aanvraag). */
function zeplanix_request_caps() {
	return array( 'edit_zeplanix_aanvragen', 'edit_others_zeplanix_aanvragen', 'edit_published_zeplanix_aanvragen', 'edit_private_zeplanix_aanvragen', 'read_private_zeplanix_aanvragen', 'publish_zeplanix_aanvragen', 'delete_zeplanix_aanvragen', 'delete_others_zeplanix_aanvragen', 'delete_published_zeplanix_aanvragen', 'delete_private_zeplanix_aanvragen' );
}

/** Mag de huidige gebruiker aanvragen (klantgegevens) zien? */
function zeplanix_can_view_requests() {
	return current_user_can( 'edit_others_zeplanix_aanvragen' );
}

/** Rechten op aanvragen geven aan beheerders (bij activeren en één keer na de update). Andere rollen: filter zeplanix_request_roles. */
function zeplanix_grant_request_caps() {
	foreach ( (array) apply_filters( 'zeplanix_request_roles', array( 'administrator' ) ) as $role_name ) {
		$role = get_role( $role_name );
		if ( ! $role ) {
			continue;
		}
		foreach ( zeplanix_request_caps() as $cap ) {
			if ( ! $role->has_cap( $cap ) ) {
				$role->add_cap( $cap );
			}
		}
	}
	update_option( 'zeplanix_request_caps', 1, false );
}
add_action( 'admin_init', function () {
	if ( 1 !== (int) get_option( 'zeplanix_request_caps' ) ) {
		zeplanix_grant_request_caps();
	}
}, 1 );
add_action( 'init', 'zeplanix_register_post_type', 20 );

/** Eigen autopagina (sinds 2.2.4 altijd: het berichttype is van Zeplanix One). */
function zeplanix_use_template() {
	return '1' === zeplanix_opt( 'sjabloon' ) || ! empty( $GLOBALS['zeplanix_own_pt'] );
}
