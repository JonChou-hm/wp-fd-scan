<?php
/** OAuth connection persistence. @package IaraNativeAISocialMediaAutoPoster */
namespace IaraNativeAISocialMediaAutoPoster\Auth;
use IaraNativeAISocialMediaAutoPoster\Support\Crypto;
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class ConnectionStore {
	const OPTION = 'inaismap_connections';
	public static function get( $network ) {
		$all  = (array) get_option( self::OPTION, array() );
		$data = isset( $all[ $network ] ) && is_array( $all[ $network ] ) ? $all[ $network ] : array();
		foreach ( array( 'access_token', 'refresh_token' ) as $key ) {
			if ( ! empty( $data[ $key ] ) ) { $data[ $key ] = Crypto::decrypt( (string) $data[ $key ] ); }
		}
		if ( ! empty( $data['resource_tokens'] ) && is_array( $data['resource_tokens'] ) ) {
			foreach ( $data['resource_tokens'] as $id => $value ) { $data['resource_tokens'][ $id ] = Crypto::decrypt( (string) $value ); }
		}
		return $data;
	}
	public static function save( $network, $data ) {
		$all      = (array) get_option( self::OPTION, array() );
		$existing = isset( $all[ $network ] ) && is_array( $all[ $network ] ) ? $all[ $network ] : array();
		$merged   = array_merge( $existing, $data );
		foreach ( array( 'access_token', 'refresh_token' ) as $key ) {
			if ( array_key_exists( $key, $data ) ) {
				$plain = trim( (string) $data[ $key ] );
				$encrypted = '' === $plain ? '' : Crypto::encrypt( $plain );
				if ( '' !== $plain && '' === $encrypted ) { throw new \RuntimeException( __( 'Unable to encrypt the social authorization token. Existing credentials were not changed.', 'iara-native-ai-social-media-auto-poster' ) ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exceptions are escaped when displayed.
				$merged[ $key ] = $encrypted;
			}
		}
		if ( array_key_exists( 'resource_tokens', $data ) ) {
			$merged['resource_tokens'] = array();
			foreach ( (array) $data['resource_tokens'] as $id => $plain ) {
				$plain = trim( (string) $plain );
				if ( '' !== $plain ) {
					$encrypted = Crypto::encrypt( $plain );
					if ( '' === $encrypted ) { throw new \RuntimeException( __( 'Unable to encrypt the social destination token. Existing credentials were not changed.', 'iara-native-ai-social-media-auto-poster' ) ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exceptions are escaped when displayed.
					$merged['resource_tokens'][ sanitize_text_field( (string) $id ) ] = $encrypted;
				}
			}
		}
		$all[ sanitize_key( $network ) ] = $merged;
		return update_option( self::OPTION, $all, false );
	}
	public static function clear( $network ) { $all = (array) get_option( self::OPTION, array() ); unset( $all[ $network ] ); update_option( self::OPTION, $all, false ); }
	public static function connected( $network ) {
		$data = self::get( $network );
		if ( 'x' === $network ) {
			return ! empty( $data['access_token'] ) && ! empty( $data['validated_at'] ) && ! empty( $data['resources'] );
		}
		if ( 'threads' === $network ) {
			return ! empty( $data['access_token'] ) && ! empty( $data['validated_at'] ) && ! empty( $data['resources'] );
		}
		return ! empty( $data['access_token'] ) || ! empty( $data['resource_tokens'] );
	}
	public static function resource_token( $network, $resource_id ) {
		$data = self::get( $network );
		return isset( $data['resource_tokens'][ $resource_id ] ) ? (string) $data['resource_tokens'][ $resource_id ] : '';
	}
}
