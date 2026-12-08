<?php

namespace Neuroon\Connector\Admin;

use Neuroon\Connector\Tracker\Decision;

defined( 'ABSPATH' ) || exit;

final class HistoryTexts {
	private const DELIVERY_DECISIONS = array(
		Decision::NOT_CONNECTED,
		Decision::SWITCH_OFF,
		Decision::SHOP_CHANGED,
		Decision::CAPABILITY_DENIED,
		Decision::NOT_DECLARED,
	);

	private static function messages(): array {
		return array(
			Decision::MIN_VERSION     => __( 'This connector is older than the minimum Neuroon requires. Update the Neuroon plugins.', 'neuroon-connector' ),
			Decision::CHANNEL_STOPPED => __( 'Neuroon refused the requests: the import waits and continues by itself.', 'neuroon-connector' ),
			Decision::BACKLOG         => __( 'Neuroon is busy with earlier facts: the import slows down and continues by itself.', 'neuroon-connector' ),
			'not_resumable'           => __( 'Only a paused or stopped import can continue.', 'neuroon-connector' ),
			'already_running'         => __( 'The import is already running.', 'neuroon-connector' ),
		);
	}

	public static function reason( string $reason ): string {
		if ( in_array( $reason, self::DELIVERY_DECISIONS, true ) ) {
			return DeliveryTexts::decision( $reason, '' );
		}
		$messages = self::messages();
		return $messages[ $reason ] ?? __( 'No reason was recorded.', 'neuroon-connector' );
	}
}
