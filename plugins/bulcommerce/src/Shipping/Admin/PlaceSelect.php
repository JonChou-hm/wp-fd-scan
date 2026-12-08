<?php
/**
 * Office and locality fields for the admin screens: a searchable list that asks the
 * server as the merchant types, instead of printing thousands of options.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Admin;

use BulCommerce\Shipping\CourierProfile;

final class PlaceSelect {

	public static function office( CourierProfile $profile, string $name, string $code, bool $lockers ): string {
		$places = $profile->nomenclature();
		if ( ! $places->count_offices() ) {
			return '<input type="text" name="' . esc_attr( $name ) . '" value="' . esc_attr( $code ) . '" placeholder="' . esc_attr__( 'office code', 'bulcommerce' ) . '">';
		}
		$office = '' !== $code ? $places->office( $code ) : null;
		$label  = $office ? self::office_label( $office ) : $code;
		return self::select(
			$name,
			$code,
			$label,
			add_query_arg( 'lockers', $lockers ? '1' : '0', rest_url( 'bulcom/v1/' . $profile->id() . '/office-search' ) ),
			'office',
			__( 'Search by town or office…', 'bulcommerce' ),
			__( 'No office matches', 'bulcommerce' )
		);
	}

	public static function locality( CourierProfile $profile, string $name, int $city_id ): string {
		$places = $profile->nomenclature();
		if ( ! $places->count_cities() ) {
			return '<input type="text" name="' . esc_attr( $name ) . '" value="' . esc_attr( $city_id ? (string) $city_id : '' ) . '" placeholder="' . esc_attr__( 'locality ID', 'bulcommerce' ) . '">';
		}
		$city = $city_id ? $places->city( $city_id ) : null;
		return self::select(
			$name,
			$city_id ? (string) $city_id : '',
			$city ? self::locality_label( $city ) : '',
			rest_url( 'bulcom/v1/' . $profile->id() . '/localities' ),
			'locality',
			__( 'Search for a town or village…', 'bulcommerce' ),
			__( 'No locality matches', 'bulcommerce' )
		);
	}

	/** @param array{name:string,city:string,code:string,is_locker?:bool} $office */
	public static function office_label( array $office ): string {
		return $office['city'] . ' - ' . $office['name'] . ' (' . $office['code'] . ')' . ( ! empty( $office['is_locker'] ) ? ' · ' . __( 'Parcel locker', 'bulcommerce' ) : '' );
	}

	/** @param array{name:string,post_code?:string,region?:string} $city */
	public static function locality_label( array $city ): string {
		return $city['name'] . ( '' !== (string) ( $city['post_code'] ?? '' ) ? ' (' . $city['post_code'] . ')' : '' ) . ( '' !== (string) ( $city['region'] ?? '' ) ? ', ' . $city['region'] : '' );
	}

	private static function select( string $name, string $value, string $label, string $url, string $kind, string $placeholder, string $empty ): string {
		return sprintf(
			'<select name="%1$s" data-bulcom-combobox data-bulcom-remote="%2$s" data-bulcom-kind="%3$s" data-bulcom-nonce="%4$s" data-bulcom-locker="%5$s" data-placeholder="%6$s" data-empty="%7$s" data-bulcom-hint="%8$s"><option value=""></option>%9$s</select>',
			esc_attr( $name ),
			esc_url( $url ),
			esc_attr( $kind ),
			esc_attr( wp_create_nonce( 'wp_rest' ) ),
			esc_attr__( 'Parcel locker', 'bulcommerce' ),
			esc_attr( $placeholder ),
			esc_attr( $empty ),
			esc_attr__( 'Type at least 2 letters', 'bulcommerce' ),
			'' !== $value ? '<option value="' . esc_attr( $value ) . '" selected>' . esc_html( $label ) . '</option>' : ''
		);
	}
}
