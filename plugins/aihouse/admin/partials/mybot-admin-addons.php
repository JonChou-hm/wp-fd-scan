<?php
/**
 * The Add-ons section of the Settings screen.
 *
 * Three jobs, and the third one is why the section exists even when nothing is installed:
 *
 *   1. take the key that switches on the add-ons a site has bought, and say plainly what has been
 *      checked and what has NOT;
 *   2. show what is installed, what each add-on provides, and which of its features are enabled;
 *   3. show registrations that were REJECTED, with the reason.
 *
 * Job 3 is the important one. `MYBOT_Addons::register()` refuses an add-on that declares no id, one
 * whose `requires_core` is newer than the installed core, and one that claims a feature name another
 * add-on already owns. Every one of those refusals is silent from the outside — the add-on is active
 * in WordPress, its menu entries do not appear, and nothing on any screen says why. This project has
 * recorded that shape six times (`6.31`), so the reason is printed here rather than left in a
 * variable nobody reads.
 *
 * Job 1 is new in 1.11.0 and it is written to be HONEST RATHER THAN OPTIMISTIC. When it shipped, the
 * licence layer did not exist: `docs/13` put it at milestone M4, so there was nothing a key could be
 * verified against, and the card said so in words rather than reporting a success nobody established.
 *
 * 1.22.4 is where that changed, and the change is the opposite of a shortcut: the core still verifies
 * nothing. It asks the add-on — through `mybot_addon_key_verdict` — and prints the answer, naming the
 * add-on that gave it. When no add-on answers, the old sentence is still the true one and is still
 * printed. So the card cannot claim a verdict that nobody produced, whether or not an add-on is
 * installed.
 *
 * ⚠️ One defect this card had, found by the project owner on a live site: it refused every real key.
 * `ADDON_KEY_MAX` was 128 characters and the shape rule allowed no dots, while a signed key is about
 * 428 characters with two dots in it — so a correct key was reported as "longer than the longest key
 * this plugin issues". Fixed in 1.22.4; the lesson is recorded in `docs/08` (`6.58`).
 *
 * Included from `admin/partials/mybot-admin-settings.php`, inside the settings `<form>`: the key
 * field is saved by the same Save button as every other setting, and the field helper defined there
 * (`mybot_field_secret()`) draws it, so a stored secret is masked the same way everywhere.
 *
 * Until 1.11.0 this was a top-level screen of its own, "AI House → Add-ons". It moved into Settings
 * because it is a setting, and because two menu entries describing the same plugins meant the answer
 * to "how do I switch this on?" lived on a different screen from every other answer.
 *
 * @package AI House
 */

defined( 'ABSPATH' ) || exit;

$mybot_addons      = mybot()->addons;
$mybot_known       = $mybot_addons->all();
$mybot_rejected    = $mybot_addons->problems();
$mybot_settings    = mybot()->settings;
$mybot_key_status  = (string) $mybot_settings->get( 'addon_key_status', '' );
$mybot_key_problem = (string) $mybot_settings->get( 'addon_key_problem', '' );
$mybot_key_checked = (int) $mybot_settings->get( 'addon_key_checked_at', 0 );

/*
 * The verdict, asked again on every render instead of replayed from the database.
 *
 * The stored status records what was true when the button was pressed. A key can expire, and an
 * add-on can be deactivated between one page load and the next — a card that replayed "Licensed" for
 * a key that lapsed last week would be reporting something nobody checked. Asking again is cheap:
 * the answer comes from the add-on, which caches its own result for five minutes.
 *
 * 1.22.4 is the first release where this can be anything other than the shape verdict, because it is
 * the first where an add-on is asked at all (`MYBOT_Settings::addon_key_verdict()`).
 */
$mybot_key_live  = $mybot_settings->addon_key_verdict( (string) $mybot_settings->secret( 'addon_key' ) );
$mybot_key_state = (string) $mybot_key_live['status'];

/*
 * The verdict, in words.
 *
 * The stored value is a CODE, not a sentence: a message written into the database is a message
 * frozen in whatever language the administrator was using on the day they pressed the button. The
 * code is turned into a sentence here, at the moment it is read — and the one sentence that does come
 * from the add-on is asked for again here, so it is in today's language too.
 */
$mybot_key_message = '';
$mybot_key_tone    = 'info';

if ( 'empty' === $mybot_key_state ) {
	$mybot_key_message = $mybot_key_checked < 1
		? __( 'Not checked yet.', 'aihouse' )
		: __( 'Nothing was entered, so there was nothing to check.', 'aihouse' );
} elseif ( 'shape-bad' === $mybot_key_state ) {
	$mybot_key_tone = 'error';

	$mybot_key_reasons = array(
		'too-short'      => __( 'it is shorter than the shortest key this plugin accepts.', 'aihouse' ),
		'too-long'       => __( 'it is longer than the longest key this plugin accepts.', 'aihouse' ),
		'bad-characters' => __( 'it contains something other than letters, digits, dots, dashes or underscores.', 'aihouse' ),
	);

	$mybot_key_reason = isset( $mybot_key_reasons[ $mybot_key_problem ] )
		? $mybot_key_reasons[ $mybot_key_problem ]
		: __( 'the reason was not recorded.', 'aihouse' );

	$mybot_key_message = sprintf(
		/* translators: %s: why the key was rejected, as a short clause */
		__( 'The key does not look like a key: %s', 'aihouse' ),
		$mybot_key_reason
	);
} elseif ( 'verified' === $mybot_key_state || 'refused' === $mybot_key_state ) {
	$mybot_key_tone = ( 'verified' === $mybot_key_state ) ? 'ok' : 'error';

	$mybot_key_said = (string) $mybot_key_live['message'];

	if ( '' === $mybot_key_said ) {
		$mybot_key_said = ( 'verified' === $mybot_key_state )
			? __( 'The add-on accepted this key.', 'aihouse' )
			: __( 'The add-on refused this key without saying why.', 'aihouse' );
	}

	if ( 'verified' === $mybot_key_state && '' !== (string) $mybot_key_live['verifier_name'] ) {
		$mybot_key_message = sprintf(
			/* translators: 1: the name of the add-on that verified the key, 2: its verdict */
			__( 'Checked by %1$s. %2$s', 'aihouse' ),
			(string) $mybot_key_live['verifier_name'],
			$mybot_key_said
		);
	} else {
		$mybot_key_message = $mybot_key_said;
	}
} else {
	$mybot_key_tone    = 'ok';
	$mybot_key_message = __( 'The shape is right — and nothing has been verified, because no installed add-on on this site checks a key of this kind.', 'aihouse' );
}
?>
<div class="card" id="mybot-addon-key-card">
	<h2><?php esc_html_e( 'Add-on key', 'aihouse' ); ?></h2>

	<p>
		<?php esc_html_e( 'An add-on is a separate plugin, so it is switched on and off in the WordPress plugins list — AI House only decides which of its features may run, and a key is how that is recorded.', 'aihouse' ); ?>
	</p>

	<table class="form-table" role="presentation">
		<?php
		mybot_field_secret(
			'addon_key',
			__( 'Key', 'aihouse' ),
			__( 'Paste the key you were sent when you bought the add-on. It is stored encrypted, the same way provider API keys are, and it is shown back to you only as its last characters.', 'aihouse' ),
			$mybot_settings
		);
		?>
	</table>

	<p class="mybot-actions">
		<?php
		/*
		 * A submit button, not a script handler.
		 *
		 * The shape rule lives in `MYBOT_Settings::addon_key_problem()` and nowhere else, so the check
		 * has to happen on the server: a second copy of the rule in JavaScript is two rules that drift,
		 * and the copy in the browser would be the one a buyer sees. `check-settings-tabs.mjs` R8
		 * checks that this button is read by that class, and R9 that the rule was not re-implemented
		 * in `admin/js/mybot-admin.js`.
		 */
		?>
		<button type="submit" class="button" name="<?php echo esc_attr( MYBOT_OPTION_KEY ); ?>[check_addon_key]" value="1"><?php esc_html_e( 'Check this key', 'aihouse' ); ?></button>
	</p>

	<p class="mybot-alert mybot-alert--<?php echo esc_attr( $mybot_key_tone ); ?>" id="mybot-addon-key-verdict">
		<strong><?php esc_html_e( 'Key check:', 'aihouse' ); ?></strong>
		<?php echo esc_html( $mybot_key_message ); ?>
		<?php if ( $mybot_key_checked > 0 ) : ?>
			<br />
			<span class="mybot-muted">
				<?php
				printf(
					/* translators: %s: time difference, for example "2 hours" */
					esc_html__( '%s ago', 'aihouse' ),
					esc_html( human_time_diff( $mybot_key_checked, time() ) )
				);
				?>
			</span>
		<?php endif; ?>
	</p>

	<?php if ( 'verified' === $mybot_key_state || 'refused' === $mybot_key_state ) : ?>
		<p class="mybot-alert mybot-alert--info">
			<strong><?php esc_html_e( 'How this key was checked:', 'aihouse' ); ?></strong><br />
			<?php esc_html_e( 'The add-on that issued the key reads the signature, the domain and the expiry written inside the key, and checks them here on this site — no request leaves it, and nothing is sent to the author. AI House itself still cannot verify a key or switch an add-on feature off: only the add-on decides that.', 'aihouse' ); ?>
			<?php if ( 'refused' === $mybot_key_state ) : ?>
				<br />
				<?php esc_html_e( 'A refused key does not break an add-on: the documents already imported keep working. What stops is what the add-on would do next.', 'aihouse' ); ?>
			<?php endif; ?>
		</p>
	<?php else : ?>
		<p class="mybot-alert mybot-alert--info">
			<strong><?php esc_html_e( 'What a key can and cannot do here:', 'aihouse' ); ?></strong><br />
			<?php esc_html_e( 'This build can store a key and tell you whether its shape is right. It cannot verify one by itself: verification is done by the add-on, and only when an add-on that checks this kind of key is installed and active. Nothing on this site is waiting for a key, and no feature of AI House stops working without one.', 'aihouse' ); ?>
		</p>
	<?php endif; ?>

	<p class="description">
		<?php
		printf(
			/* translators: %s: link to the WordPress plugins screen */
			esc_html__( 'Switching the add-on plugin itself on or off happens in WordPress: %s.', 'aihouse' ),
			'<a href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Plugins', 'aihouse' ) . '</a>'
		);
		?>
	</p>
</div>

<p class="description">
	<?php esc_html_e( 'Add-ons are separate plugins that add features to AI House. This screen lists what is installed and which features are switched on.', 'aihouse' ); ?>
</p>

<?php if ( empty( $mybot_known ) ) : ?>
	<div class="card">
		<h2><?php esc_html_e( 'No add-ons installed', 'aihouse' ); ?></h2>
		<p>
			<?php esc_html_e( 'AI House on its own is complete: nothing is locked, nothing expires, and no feature of the core waits for an add-on. Add-ons exist for work that only some sites need — connecting to a shop, sending messages through a specific channel, or answering questions about orders.', 'aihouse' ); ?>
		</p>
		<p class="description">
			<?php
			printf(
				/* translators: %s: the hook name, in code formatting */
				esc_html__( 'If you are a developer: an add-on registers itself on the %s action and declares the features it provides. The full list of extension points is in the plugin documentation, and the version it was written against is MYBOT_ADDON_API.', 'aihouse' ),
				'<code>mybot_register_addons</code>'
			);
			?>
		</p>
	</div>
<?php else : ?>
	<?php foreach ( $mybot_known as $mybot_addon ) : ?>
		<div class="card">
			<h2>
				<?php echo esc_html( $mybot_addon['name'] ); ?>
				<?php if ( '' !== $mybot_addon['version'] ) : ?>
					<span class="mybot-muted"><?php echo esc_html( $mybot_addon['version'] ); ?></span>
				<?php endif; ?>
			</h2>

			<table class="widefat striped" role="presentation">
				<tbody>
					<tr>
						<th scope="row"><?php esc_html_e( 'Identifier', 'aihouse' ); ?></th>
						<td><code><?php echo esc_html( $mybot_addon['id'] ); ?></code></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Needs AI House', 'aihouse' ); ?></th>
						<td>
							<?php
							echo esc_html(
								'' === $mybot_addon['requires_core']
									? __( 'Nothing declared', 'aihouse' )
									: $mybot_addon['requires_core']
							);
							?>
						</td>
					</tr>
				</tbody>
			</table>

			<h3><?php esc_html_e( 'Features', 'aihouse' ); ?></h3>

			<?php if ( empty( $mybot_addon['features'] ) ) : ?>
				<p class="description"><?php esc_html_e( 'This add-on declared no named feature. It is registered and its code is loaded, but nothing in AI House can ask for it by name — which is usually a bug in the add-on rather than a decision.', 'aihouse' ); ?></p>
			<?php else : ?>
				<ul>
					<?php foreach ( $mybot_addon['features'] as $mybot_feature ) : ?>
						<?php $mybot_on = $mybot_addons->has( $mybot_feature ); ?>
						<li>
							<code><?php echo esc_html( $mybot_feature ); ?></code>
							&nbsp;
							<?php if ( $mybot_on ) : ?>
								<strong style="color:#007017;"><?php esc_html_e( 'enabled', 'aihouse' ); ?></strong>
							<?php else : ?>
								<strong style="color:#8a2424;"><?php esc_html_e( 'switched off', 'aihouse' ); ?></strong>
								<span class="description">
									<?php esc_html_e( '— something on this site returned false from the mybot_feature_enabled filter.', 'aihouse' ); ?>
								</span>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
	<?php endforeach; ?>
<?php endif; ?>

<?php if ( ! empty( $mybot_rejected ) ) : ?>
	<div class="card">
		<h2><?php esc_html_e( 'Add-ons that could not register', 'aihouse' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'These plugins are active in WordPress, but AI House refused their registration. Until it is fixed, their features do not exist as far as AI House is concerned — which is why the reason is printed here instead of only in the code.', 'aihouse' ); ?>
		</p>

		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Add-on', 'aihouse' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Why it was refused', 'aihouse' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $mybot_rejected as $mybot_problem ) : ?>
					<tr>
						<td><code><?php echo esc_html( '' === $mybot_problem['id'] ? __( '(no id)', 'aihouse' ) : $mybot_problem['id'] ); ?></code></td>
						<td><?php echo esc_html( $mybot_problem['message'] ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
<?php endif; ?>

<div class="card">
	<h2><?php esc_html_e( 'Extension points', 'aihouse' ); ?></h2>
	<p class="description">
		<?php
		printf(
			/* translators: 1: the API constant name, 2: its version */
			esc_html__( 'This AI House exposes add-on API version %1$s (%2$s). An add-on declares the AI House version it needs, and AI House refuses it when the installed core is older — so an add-on can never half-work against a core it was not written for.', 'aihouse' ),
			'<code>' . esc_html( (string) MYBOT_ADDON_API ) . '</code>',
			'<code>MYBOT_ADDON_API</code>'
		);
		?>
	</p>
</div>
