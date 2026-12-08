<?php

/**
 * Frontend class: enqueues styles and outputs the Google Maps script
 * with PlaceAutocomplete, responsive map heights, always-visible map,
 * default lat/lng centre, and draggable marker with reverse-geocoding.
 */

class ACMFCF_Frontend {

	public function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'mfcf_insta_scritps' ) );
		add_action( 'wp_footer',          array( $this, 'MFCF_cf7_gpa_plugin_script' ), 21, 1 );
	}

	public function mfcf_insta_scritps() {
		wp_enqueue_style( 'mfcf-stylee', MFCF_PLUGIN_URL . '/assents/css/style.css', array(), '1.0.0', 'all' );
	}

	public function MFCF_cf7_gpa_plugin_script() {

		$mfcf_country_code = get_option( 'mfcf_country_code', '' );
		$mfcf_place_types  = get_option( 'mfcf_place_types',  '' );
		$api_key           = get_option( 'mfcf_cf7_geo_api_key' );

		// Map heights
		$map_height_desktop = absint( get_option( 'mfcf_map_height_desktop', 300 ) );
		$map_height_mobile  = absint( get_option( 'mfcf_map_height_mobile',  200 ) );
		if ( $map_height_desktop < 100 ) $map_height_desktop = 300;
		if ( $map_height_mobile  < 100 ) $map_height_mobile  = 200;

		// Default map centre
		$raw_lat = get_option( 'mfcf_default_lat', '20.5937' );
		$raw_lng = get_option( 'mfcf_default_lng', '78.9629' );
		$default_lat = is_numeric( $raw_lat ) ? floatval( $raw_lat ) : 20.5937;
		$default_lng = is_numeric( $raw_lng ) ? floatval( $raw_lng ) : 78.9629;

		$securee    = is_ssl() ? 'https' : 'http';
		$api_script = $securee . '://maps.googleapis.com/maps/api/js?key=' . rawurlencode( $api_key ) . '&v=beta&libraries=places,marker&loading=async';
		?>
<style>
/* Map is always visible — heights are admin-controlled */
.mfcf_map {
	display: block;
	height: <?php echo esc_attr( $map_height_desktop ); ?>px;
}
@media (max-width: 768px) {
	.mfcf_map {
		height: <?php echo esc_attr( $map_height_mobile ); ?>px;
	}
}
</style>
<script async defer src="<?php echo esc_url( $api_script ); ?>"></script>
<script>
(function () {

	var MFCF_DEFAULT_LAT = <?php echo wp_json_encode( $default_lat ); ?>;
	var MFCF_DEFAULT_LNG = <?php echo wp_json_encode( $default_lng ); ?>;

	/* ------------------------------------------------------------------ */
	/* Init — retry until Google Maps Places API is ready                  */
	/* ------------------------------------------------------------------ */
	function initializePlaceAutocomplete(retries) {
		retries = (retries === undefined) ? 20 : retries;
		if (
			!window.google ||
			!google.maps ||
			!google.maps.places ||
			!google.maps.places.PlaceAutocompleteElement
		) {
			if (retries > 0) {
				setTimeout(function () { initializePlaceAutocomplete(retries - 1); }, 500);
			} else {
				console.error('Google Maps Places API failed to load.');
			}
			return;
		}
		document.querySelectorAll('input.wpcf7-googlemapfield').forEach(function (hiddenInput) {
			applyPlaceAutocomplete(hiddenInput);
		});
	}

	/* One { map, marker } instance per CF7 field name */
	var mapInstances = {};

	/* ------------------------------------------------------------------ */
	/* Wire up a single map field                                           */
	/* ------------------------------------------------------------------ */
	function applyPlaceAutocomplete(hiddenInput) {
		var name    = hiddenInput.name;
		var wrapper = document.getElementById(name + '_autocomplete_wrapper');
		if (!wrapper || wrapper.dataset.initialized) return;
		wrapper.dataset.initialized = 'true';

		/* ---- Autocomplete widget ------------------------------------ */
		var elementOptions = {};
		<?php if ( $mfcf_country_code !== '' ) : ?>
		elementOptions.includedRegionCodes = <?php echo wp_json_encode( explode( ',', $mfcf_country_code ) ); ?>;
		<?php endif; ?>
		<?php if ( $mfcf_place_types !== '' ) : ?>
		elementOptions.includedPrimaryTypes = <?php echo wp_json_encode( explode( ',', $mfcf_place_types ) ); ?>;
		<?php endif; ?>

		var placeElement = new google.maps.places.PlaceAutocompleteElement(elementOptions);
		placeElement.style.width   = '100%';
		placeElement.style.display = 'block';
		wrapper.appendChild(placeElement);

		/* ---- Create the map immediately with default centre ---------- */
		var mapEl = document.getElementById(name + 'map');
		if (mapEl && !mapInstances[name]) {
			var defaultCenter = { lat: MFCF_DEFAULT_LAT, lng: MFCF_DEFAULT_LNG };

			var mapObj = new google.maps.Map(mapEl, {
				zoom: 5,                  /* wider view for default centre */
				center: defaultCenter,
				mapTypeControl: false,
				mapId: 'mfcf_map_' + name,
			});

			var markerObj = new google.maps.marker.AdvancedMarkerElement({
				map: mapObj,
				position: defaultCenter,
				gmpDraggable: true,
				title: 'Drag to fine-tune location',
			});

			var latField = document.getElementById(name + '_latitude');
			var lngField = document.getElementById(name + '_longitude');

			/* Drag end — update coords + reverse-geocode address */
			markerObj.addListener('dragend', function () {
				var pos    = markerObj.position;
				var newLat = (typeof pos.lat === 'function') ? pos.lat() : pos.lat;
				var newLng = (typeof pos.lng === 'function') ? pos.lng() : pos.lng;
				if (latField) latField.value = newLat;
				if (lngField) lngField.value = newLng;
				new google.maps.Geocoder().geocode(
					{ location: { lat: parseFloat(newLat), lng: parseFloat(newLng) } },
					function (results, status) {
						if (status === 'OK' && results[0]) {
							setHiddenValue(hiddenInput, results[0].formatted_address);
							console.log('Marker dragged — address updated to:', results[0].formatted_address);
						}
					}
				);
			});

			mapInstances[name] = { map: mapObj, marker: markerObj, latField: latField, lngField: lngField };
		}

		/* ---- Clear hidden input when user clears the autocomplete ---- */
		placeElement.addEventListener('gmp-placeclear', function () {
			hiddenInput.value = '';
		});

		/* ---- Handle address selection -------------------------------- */
		placeElement.addEventListener('gmp-select', async function (event) {
			var place = event.placePrediction.toPlace();
			await place.fetchFields({
				fields: ['addressComponents', 'formattedAddress', 'location', 'displayName']
			});

			var address1 = '', postcode = '', locality = '', state = '', country = '';

			if (place.addressComponents) {
				for (var c of place.addressComponents) {
					switch (c.types[0]) {
						case 'street_number':               address1 = c.longText + ' ' + address1; break;
						case 'route':                       address1 += c.shortText; break;
						case 'postal_code':                 postcode = c.longText + postcode; break;
						case 'postal_code_suffix':          postcode = postcode + '-' + c.longText; break;
						case 'locality':
							locality = c.longText;
							var el = document.getElementById(name + '_locality');
							if (el) el.value = c.longText;
							break;
						case 'administrative_area_level_1':
							state = c.shortText;
							var el = document.getElementById(name + '_state');
							if (el) el.value = c.shortText;
							break;
						case 'country':
							country = c.longText;
							var el = document.getElementById(name + '_country');
							if (el) el.value = c.longText;
							break;
					}
				}
			}

			var a2El = document.getElementById(name + '_address2');
			if (a2El) a2El.value = address1;
			var pcEl = document.getElementById(name + '_postcode');
			if (pcEl) pcEl.value = postcode;

			var parts = [];
			if (address1) parts.push(address1);
			if (locality)  parts.push(locality);
			if (state)     parts.push(state);
			if (postcode)  parts.push(postcode);
			if (country)   parts.push(country);

			var fullAddress = (place.formattedAddress && place.formattedAddress.trim() !== '')
				? place.formattedAddress
				: parts.join(', ');

			setHiddenValue(hiddenInput, fullAddress);

			/* Update lat/lng fields */
			var inst = mapInstances[name];
			if (inst && place.location) {
				inst.latField = inst.latField || document.getElementById(name + '_latitude');
				inst.lngField = inst.lngField || document.getElementById(name + '_longitude');
				if (inst.latField) inst.latField.value = place.location.lat();
				if (inst.lngField) inst.lngField.value = place.location.lng();
			}

			/* Pan map to selected address and move marker */
			if (inst && place.location) {
				inst.map.setZoom(17);
				inst.map.setCenter(place.location);
				inst.marker.position = place.location;
			}
		});
	}

	/* ------------------------------------------------------------------ */
	/* Helper                                                               */
	/* ------------------------------------------------------------------ */
	function setHiddenValue(input, value) {
		input.value = value;
		input.setAttribute('value', value);
		input.dispatchEvent(new Event('input',  { bubbles: true }));
		input.dispatchEvent(new Event('change', { bubbles: true }));
		console.log('CF7 field [' + input.name + '] =', value);
	}

	/* ------------------------------------------------------------------ */
	/* Boot                                                                 */
	/* ------------------------------------------------------------------ */
	setTimeout(function () { initializePlaceAutocomplete(); }, 1000);

	/* Re-init for Elementor popups */
	if (window.jQuery) {
		jQuery(window).on('elementor/popup/show', function () {
			setTimeout(function () { initializePlaceAutocomplete(); }, 1000);
		});
	}

})();
</script>
		<?php
	}
}
