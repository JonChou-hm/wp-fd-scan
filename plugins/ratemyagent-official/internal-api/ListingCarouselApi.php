<?php

namespace Rma\InternalApi;

defined( 'ABSPATH' ) || exit;

use Rma\DataAccess\AgencyRosterApi;
use Rma\Helpers\ProfileTypes;
use Rma\Options\RmaOptions;

class ListingCarouselApi
{
	public function __construct()
	{
		add_action('rest_api_init', [self::class, 'listing_carousel_endpoint'], 10, 1);
	}

	public static function listing_carousel_endpoint(): void
	{
		register_rest_route('rma-wordpress-tools/v1', '/listing-carousel', [
			'methods'             => 'GET',
			'permission_callback' => function () {
				return current_user_can('edit_posts');
			},
			'callback'            => function ($request) {
				return self::get_data();
			},
		]);
	}

	private static function get_data(): array
	{
		$options     = RmaOptions::get_options();
		$region      = $options->region;
		$isAgency    = $options->profile->isAgency();
		$code = $options->profile->code;

		try {
			$roster = $isAgency ? AgencyRosterApi::get_roster($code) : [];
		} catch (\Exception $exception) {
			$roster = [];
		}

		return [
			'agentRoster'           => $roster,
			'profileCode'           => $code,
			'profileType'           => $options->profile->type,
			'profileTypes'          => $isAgency ? ProfileTypes::get_profile_types() : [],
			'templateTypes'         => self::get_template_types(),
			'listingStatusOptions'  => self::get_listing_status_options(),
		];
	}

	private static function get_template_types(): array
	{
		return [
			['label' => __('Full', 'ratemyagent-official'), 'value' => 'full'],
		];
	}

	private static function get_listing_status_options(): array
	{
		return [
			['label' => __('Both Active and Sold', 'ratemyagent-official'), 'value' => 'both'],
			['label' => __('Active Only', 'ratemyagent-official'), 'value' => 'active'],
			['label' => __('Sold Only', 'ratemyagent-official'), 'value' => 'sold'],
		];
	}
}
