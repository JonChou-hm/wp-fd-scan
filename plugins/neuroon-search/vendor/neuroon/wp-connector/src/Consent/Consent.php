<?php

namespace Neuroon\Connector\Consent;

defined( 'ABSPATH' ) || exit;

final class Consent {
	private $merchant;
	private $banner;

	public function __construct( MerchantSwitch $merchant, Banner $banner ) {
		$this->merchant = $merchant;
		$this->banner   = $banner;
	}

	public function merchant(): MerchantSwitch {
		return $this->merchant;
	}

	public function has_banner(): bool {
		return $this->banner->has_banner();
	}

	public function banner_allows( string $category ): bool {
		return $this->banner->allows( $category );
	}

	public function snapshot(): array {
		if ( ! $this->banner->has_banner() ) {
			return array(
				'statistics' => true,
				'marketing'  => true,
				'source'     => 'none',
			);
		}
		return array(
			'statistics' => $this->banner->allows( 'statistics' ),
			'marketing'  => $this->banner->allows( 'marketing' ),
			'source'     => 'wp-consent-api',
		);
	}

	public static function unavailable(): array {
		return array(
			'statistics' => null,
			'marketing'  => null,
			'source'     => 'unavailable',
		);
	}
}
