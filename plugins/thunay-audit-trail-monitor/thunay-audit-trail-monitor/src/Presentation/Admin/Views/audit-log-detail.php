<?php
/**
 * Audit log detail screen.
 *
 * @var \ThunayAuditTrailMonitor\Domain\Entities\AuditLog $log
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template variables are scoped to the including controller method.

$metadata = $log->metadata();
$context  = isset( $metadata['context'] ) ? (string) $metadata['context'] : '';
$actorId  = $log->actor()->id();

if ( $log->actor()->isUser() && $actorId !== null ) {
	$actorUser  = get_userdata( $actorId );
	$actorLabel = $actorUser instanceof \WP_User ? $actorUser->user_login : ( '#' . $actorId );
} else {
	$actorLabel = $log->actor()->type()->value;
}

$listUrl = admin_url( 'admin.php?page=thunay-audit-trail-monitor' );
?>
<div class="wrap thunay-audit-trail-monitor">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Audit Log Entry', 'thunay-audit-trail-monitor' ); ?></h1>
	<a href="<?php echo esc_url( $listUrl ); ?>" class="page-title-action"><?php esc_html_e( 'Back to list', 'thunay-audit-trail-monitor' ); ?></a>

	<table class="widefat striped thunay-audit-trail-monitor__detail">
		<tbody>
			<tr>
				<th scope="row"><?php esc_html_e( 'ID', 'thunay-audit-trail-monitor' ); ?></th>
				<td><?php echo esc_html( (string) $log->id() ); ?></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Event UUID', 'thunay-audit-trail-monitor' ); ?></th>
				<td><code><?php echo esc_html( $log->eventUuid() ); ?></code></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Date', 'thunay-audit-trail-monitor' ); ?></th>
				<td><?php echo esc_html( get_date_from_gmt( $log->createdAt()->format( 'Y-m-d H:i:s' ) ) ); ?></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Event', 'thunay-audit-trail-monitor' ); ?></th>
				<td><code><?php echo esc_html( $log->eventType()->value() ); ?></code></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Actor', 'thunay-audit-trail-monitor' ); ?></th>
				<td>
					<?php echo esc_html( $actorLabel ); ?>
					<span class="description">(<?php echo esc_html( $log->actor()->type()->value ); ?>)</span>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Resource', 'thunay-audit-trail-monitor' ); ?></th>
				<td>
					<code><?php echo esc_html( $log->resourceType()->value() ); ?></code>
					<?php if ( $log->resourceId() !== null ) : ?>
						#<?php echo esc_html( (string) $log->resourceId() ); ?>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Description', 'thunay-audit-trail-monitor' ); ?></th>
				<td><?php echo esc_html( $log->description() ); ?></td>
			</tr>
			<?php if ( $context !== '' ) : ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Context', 'thunay-audit-trail-monitor' ); ?></th>
					<td><code><?php echo esc_html( $context ); ?></code></td>
				</tr>
			<?php endif; ?>
			<tr>
				<th scope="row"><?php esc_html_e( 'IP address', 'thunay-audit-trail-monitor' ); ?></th>
				<td><?php echo esc_html( $log->ipAddress() ?? '—' ); ?></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'User agent', 'thunay-audit-trail-monitor' ); ?></th>
				<td><?php echo esc_html( $log->userAgent() ?? '—' ); ?></td>
			</tr>
		</tbody>
	</table>

	<?php
	$before = isset( $metadata['before'] ) && is_array( $metadata['before'] ) ? $metadata['before'] : null;
	$after  = isset( $metadata['after'] ) && is_array( $metadata['after'] ) ? $metadata['after'] : null;

	$formatChangeValue = static function ( string $field, mixed $value ): string {
		if ( $value === null ) {
			return '—';
		}

		if ( is_bool( $value ) ) {
			return $value ? __( 'Granted', 'thunay-audit-trail-monitor' ) : __( 'Not granted', 'thunay-audit-trail-monitor' );
		}

		if ( is_array( $value ) ) {
			return (string) wp_json_encode( $value );
		}

		if ( $field === 'author' ) {
			$userId = (int) $value;
			$user   = get_userdata( $userId );

			if ( $user instanceof \WP_User ) {
				$name = $user->display_name !== '' ? $user->display_name : $user->user_login;

				/* translators: 1: author display name, 2: author user ID. */
				return sprintf( __( '%1$s (ID: %2$d)', 'thunay-audit-trail-monitor' ), $name, $userId );
			}

			/* translators: %d: author user ID. */
			return sprintf( __( 'ID: %d', 'thunay-audit-trail-monitor' ), $userId );
		}

		return (string) $value;
	};
	?>

	<?php if ( $before !== null || $after !== null ) : ?>
		<h2><?php esc_html_e( 'Changes', 'thunay-audit-trail-monitor' ); ?></h2>
		<table class="widefat striped thunay-audit-trail-monitor__changes">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Field', 'thunay-audit-trail-monitor' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Before', 'thunay-audit-trail-monitor' ); ?></th>
					<th scope="col"><?php esc_html_e( 'After', 'thunay-audit-trail-monitor' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				$fields = array_unique( array_merge( array_keys( $before ?? array() ), array_keys( $after ?? array() ) ) );
				foreach ( $fields as $field ) :
					$oldValue = $before[ $field ] ?? null;
					$newValue = $after[ $field ] ?? null;
					?>
					<tr>
						<td><code><?php echo esc_html( (string) $field ); ?></code></td>
						<td><?php echo esc_html( $formatChangeValue( $field, $oldValue ) ); ?></td>
						<td><?php echo esc_html( $formatChangeValue( $field, $newValue ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<h2><?php esc_html_e( 'Metadata', 'thunay-audit-trail-monitor' ); ?></h2>
	<pre class="thunay-audit-trail-monitor__json"><?php echo esc_html( (string) wp_json_encode( $metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ); ?></pre>
</div>
