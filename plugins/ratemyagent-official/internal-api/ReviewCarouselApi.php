<?php

namespace Rma\InternalApi;

defined( 'ABSPATH' ) || exit;

use Rma\DataAccess\AgencyRosterApi;
use Rma\Helpers\ProfileTypes;
use Rma\Options\RmaOptions;

class ReviewCarouselApi
{
	public function __construct()
	{
		add_action('rest_api_init', [self::class, 'review_carousel_endpoint'], 10, 1);
	}

	public static function review_carousel_endpoint(): void
	{
		register_rest_route('rma-wordpress-tools/v1', '/review-carousel', [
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
		$profileType = $options->profile->type;
		$isAgency    = $options->profile->isAgency();

		$code = $options->profile->code;

		try {
			$roster = $isAgency ? AgencyRosterApi::get_roster($code) : [];
		} catch (\Exception $exception) {
			$roster = [];
		}

		return [
			'agentRoster'   => $roster,
			'profileCode'   => $code,
			'profileType'   => $profileType,
			'profileTypes'  => $isAgency ? ProfileTypes::get_profile_types() : [],
			'reviewTypes' => self::get_review_types($region),
			'templateTypes' => self::get_template_types(),
		];
	}

	private static function get_template_types(): array
	{
		return [
			['label' => __('Full', 'ratemyagent-official'), 'value' => 'full'],
			['label' => __('No avatar card', 'ratemyagent-official'), 'value' => 'no-avatar'],
			['label' => __('No property image card', 'ratemyagent-official'), 'value' => 'no-property'],
			['label' => __('Review only card', 'ratemyagent-official'), 'value' => 'review-only'],
			['label' => __('Single review', 'ratemyagent-official'), 'value' => 'full-review'],
		];
	}

	private static function get_review_types($region): array
	{
		$types = [
			['label' => __('Sales', 'ratemyagent-official'), 'value' => false],
			['label' => __('Leasing', 'ratemyagent-official'), 'value' => true],
		];

		return $region === 'US' ? [] : $types;
	}
}
