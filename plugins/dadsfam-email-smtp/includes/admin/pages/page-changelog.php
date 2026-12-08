<?php
/**
 * Changelog screen.
 *
 * @package DadsFam_SMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dfsmtp_changelog = array(
	array(
		'version' => '2.3.1',
		'date'    => '2026-10-24',
		'type'    => 'patch',
		'title'   => __( 'SMTP Senpai, and connection tests that check certificates', 'dadsfam-email-smtp' ),
		'changes' => array(
			__( 'Security: the Test connection buttons now check the mail server\'s certificate, the way a real send always has. Before, they skipped that check, and the one on the Settings screen sent your username and password even after the server refused to switch to an encrypted connection. Now a test stops before signing in whenever the connection should be encrypted and is not, and passes only when a real send would work. Sending email was never affected. Thanks to MailSenpai for reporting it.', 'dadsfam-email-smtp' ),
			__( 'New: SMTP Senpai is in the provider list. Pick it and the host, port 587 and TLS fill themselves in, with a note on which login to use: the SMTP username and password, not the API key.', 'dadsfam-email-smtp' ),
			__( 'New: DadsFam AI knows SMTP Senpai. It explains a turned-down sign-in or From address in plain words, warns when the API key has been typed where the SMTP login belongs, and warns when the SMTP Senpai plugin is active alongside this one.', 'dadsfam-email-smtp' ),
			__( 'Improved: the connection tests show the certificate the server presented (who it is for, who issued it and when it expires), and explain a failure in plain words. A certificate made out to another name is now recognised as that on PHP 8, in the tests and in the Doctor.', 'dadsfam-email-smtp' ),
			__( 'Fixed: importing a configuration file left out the provider when it was Custom SMTP, cPanel or Hostinger. Every provider in the list now comes across.', 'dadsfam-email-smtp' ),
			__( 'Fixed: the provider list given to AI assistants had no encryption for any provider. It now says TLS or SSL for each.', 'dadsfam-email-smtp' ),
		),
	),
	array(
		'version' => '2.3.0',
		'date'    => '2026-10-15',
		'type'    => 'minor',
		'title'   => __( 'DadsFam AI learns, remembers and looks after itself', 'dadsfam-email-smtp' ),
		'changes' => array(
			__( 'New: DadsFam AI takes its first full look the moment you open it, so the health score is measured, not assumed.', 'dadsfam-email-smtp' ),
			__( 'New: it works out what the emails already in your log were. Emails logged before 2.2 showed as "Other emails"; now they are recognised by WordPress\'s and WooCommerce\'s own wording, by the emails your site sends now, and by the words in your installed plugins\' own code. Only what it is sure of is labelled, and one Undo in the diary puts every label back.', 'dadsfam-email-smtp' ),
			__( 'New: it remembers what went wrong and what fixed it, and says so the next time the same failure happens ("changing the password fixed it then").', 'dadsfam-email-smtp' ),
			__( 'New: once email works again, the emails that failed meanwhile are offered with one tap, and go out once each. On Autopilot it can do this by itself when you switch it on. Never password resets, never to addresses that do not exist, never anything older than a day.', 'dadsfam-email-smtp' ),
			__( 'New: flood guard. A sudden flood from one form or plugin can be held: kept in the log, not sent, while everything else goes out. Look, then send them all or delete them; they wait for you, whatever the log clean-up does. Order emails, password resets and emails with attachments are never held. Off until you switch it on.', 'dadsfam-email-smtp' ),
			__( 'New: bounces after sending (optional). It reads the bounce messages in your mailbox, read-only, marks those emails Bounced with the reason, and offers to stop emailing addresses that do not exist.', 'dadsfam-email-smtp' ),
			__( 'New: it watches your DNS and says what changed when your SPF, DKIM, DMARC or MX records change; DMARC p=none is now advice, with the record to move to.', 'dadsfam-email-smtp' ),
			__( 'New: every email records its Message-ID, so a bounce can be matched to the email it is about.', 'dadsfam-email-smtp' ),
			__( 'Improved: plugins and themes are called by their own names, and the weekly letter shows bounces and what DadsFam AI did by itself.', 'dadsfam-email-smtp' ),
			__( 'Improved: each problem is told once. A flood being held is not told again as a jump in all email, failures from a mail-server problem that is over are told as the emails to send again, and the answer at the top points to "Needs you" instead of repeating it.', 'dadsfam-email-smtp' ),
			__( 'Improved: kinds of email read naturally in warnings ("a flood of contact form emails"), and plugin names keep their capital letters.', 'dadsfam-email-smtp' ),
			__( 'Fixed: a big flood could hide itself: this hour was measured against a rhythm that included this hour. It is now measured against the hours before it.', 'dadsfam-email-smtp' ),
			__( 'Fixed: the email log showed the database\'s clock, often UTC, instead of your site\'s time. The log list and View now use your site\'s time zone.', 'dadsfam-email-smtp' ),
			__( 'Fixed: deactivating or deleting the plugin left its one-off checks in WordPress\'s list of scheduled tasks. They are now removed too.', 'dadsfam-email-smtp' ),
			__( 'Fixed: sending an email again (a failed one, or one held back) now sends it as it was meant, with its own Cc, Bcc and plain text or HTML, and writes the result on its own log entry, so a send that fails again never leaves a second copy, and a held email that cannot go yet stays held.', 'dadsfam-email-smtp' ),
			__( 'Fixed: when a mail server refused one address on an email to several people, every address on it was treated as not existing. Only the address the server named is offered now, and a bounce for a Bcc copy or a forward never marks the email or its recipient.', 'dadsfam-email-smtp' ),
			__( 'Improved: WooCommerce\'s plain-text emails are recognised by kind, like its HTML ones.', 'dadsfam-email-smtp' ),
			__( 'Fixed: an email held back by staging mode and sent later went out with "[BLOCKED]" in front of its subject. It now goes out with its real subject, and its log entry says Released.', 'dadsfam-email-smtp' ),
			__( 'Fixed: the reason an email was blocked or suppressed was stored where its Message-ID belongs, so the log did not show it. Older entries are corrected when you update.', 'dadsfam-email-smtp' ),
			__( 'Fixed: the Doctor\'s weekly failures check rounded 543 of 544 up to 100%; emails from must-use plugins showed as "Other emails"; and the health score briefly counted up from a negative number.', 'dadsfam-email-smtp' ),
			__( 'Fixed: two Plugin Check reports (the direct-access guard\'s place, and escaping table names in queries).', 'dadsfam-email-smtp' ),
		),
	),
	array(
		'version' => '2.2.0',
		'date'    => '2026-10-15',
		'type'    => 'minor',
		'title'   => __( 'DadsFam AI: your email, watched and fixed', 'dadsfam-email-smtp' ),
		'changes' => array(
			__( 'New: DadsFam AI, the first screen of DadsFam SMTP. It answers "is my email working?" in one sentence, with a health score out of 100, and when something is wrong it says what, why, and what to do.', 'dadsfam-email-smtp' ),
			__( 'New: every failed email is read the way the mail server meant it, in plain English, with the steps to fix it and whether sending again can work. It knows how Gmail, Microsoft 365, SendGrid, Amazon SES, Mailgun, Brevo, Postmark, Zoho, Yahoo and cPanel hosting word their refusals.', 'dadsfam-email-smtp' ),
			__( 'New: the Doctor checks everything every day: a real sign-in to your mail server (nothing is sent), its certificate, SPF against the way your site really sends, DKIM, DMARC, MX, staging mode, other mail plugins, scheduled tasks and the log table, with the exact DNS record to add when one is missing.', 'dadsfam-email-smtp' ),
			__( 'New: it learns what your site sends, how often and when, and warns you when a kind of email goes quiet for longer than usual, floods, fails more than is normal for your site, or your mail server slows down.', 'dadsfam-email-smtp' ),
			__( 'New: fixes, proven before anything changes. "Ask me first" prepares them for you; Autopilot applies the safe ones by itself, keeps watching, and puts a change back if it makes things worse. Every change is in the diary with an Undo, and it learns from what you undo or turn down.', 'dadsfam-email-smtp' ),
			__( 'New: Ask. Type a question the way you would ask a person ("did sarah@example.com get her receipt?", "why did emails fail this week?", "what does 535 mean?") and get the answer from your own log, with buttons to act on it.', 'dadsfam-email-smtp' ),
			__( 'New: the dashboard widget answers "is my email working?" and takes questions; one notice appears on the Dashboard and Plugins screens only while email is actually failing; and an optional weekly letter arrives on Monday mornings.', 'dadsfam-email-smtp' ),
			__( 'New: twelve more AI abilities, so an assistant connected through an MCP plugin can find out why email is failing and fix it.', 'dadsfam-email-smtp' ),
			__( 'Fixed: when a mail server turned the sign-in down, the log only said "Could not authenticate.", because the mail program dropped the server\'s own words. The log now keeps them.', 'dadsfam-email-smtp' ),
			__( 'Fixed: an AI assistant changing one setting reset every PRO setting (retries, tracking, the backup server). Only what is asked for changes now.', 'dadsfam-email-smtp' ),
			__( 'Fixed: a failed test email now shows what the mail server said and what it means, and every DadsFam SMTP screen no longer scrolls sideways.', 'dadsfam-email-smtp' ),
			__( 'Fixed: success rates were rounded to whole numbers, so 543 of 544 delivered showed as 100%. They now read 99.8%, and never 100% while something failed.', 'dadsfam-email-smtp' ),
			__( 'Fixed: the Settings page said passwords are stored with AES-256-CBC. They have been stored with AES-256-GCM since 2.0.4; only the label was out of date.', 'dadsfam-email-smtp' ),
			__( 'Changed: the email log says why a failed email failed in plain words, with the mail server\'s own words a hover away, and the Connection column shows the provider\'s name instead of its internal key.', 'dadsfam-email-smtp' ),
			__( 'All of it runs on your own server. No outside AI service, no API key, nothing about your email sent anywhere.', 'dadsfam-email-smtp' ),
		),
	),
	array(
		'version' => '2.1.7',
		'date'    => '2026-10-15',
		'type'    => 'patch',
		'title'   => __( 'Replies go to the right person', 'dadsfam-email-smtp' ),
		'changes' => array(
			__( 'Fixed: the Reply-To setting was added to every email, even one that already said who to reply to. Mail programs then replied to both addresses, so when someone answered a contact-form enquiry, the site owner was copied in on a private conversation. The setting is now a default: it is only used when an email has no Reply-To of its own. Contact forms, enquiry forms and WooCommerce emails keep theirs.', 'dadsfam-email-smtp' ),
			__( 'Fixed: the email log showed the Reply-To setting rather than the Reply-To the email actually went out with. It now records the real one.', 'dadsfam-email-smtp' ),
			__( 'Fixed: resending an email from the log, and PRO\'s automatic retry, keep the email\'s original Reply-To.', 'dadsfam-email-smtp' ),
			__( 'Fixed: after one email failed, the next email sent at the same moment went out over the same broken connection and failed too. That included the "delivery failure" alert, PRO\'s backup server (the email went back to the main server instead) and every PRO retry after the first. Each email now starts a fresh connection after a failure.', 'dadsfam-email-smtp' ),
			__( 'Fixed: emails held back on purpose (by staging mode, the suppression list or PRO\'s hourly limit) were logged as "failed", so PRO\'s automatic retry could send them anyway. An email held back on a staging site could go out once blocking was switched off, and a deferred email could go out twice. They now have their own status (Blocked, Suppressed or Deferred), are never retried and no longer count as failures. Existing log entries are corrected once when you update.', 'dadsfam-email-smtp' ),
			__( 'Fixed: opening the Settings screen put the provider\'s default port and encryption into the form, so saving any other setting (the From name, say) could quietly change how the site connects to its mail server. The form now shows what is saved, and only fills in a provider\'s defaults when you choose a provider.', 'dadsfam-email-smtp' ),
			__( 'Changed: the Reply-To field is now called "Default Reply-To email" and says it is only used when an email has none of its own.', 'dadsfam-email-smtp' ),
		),
	),
	array(
		'version' => '2.1.6',
		'date'    => '2026-10-07',
		'type'    => 'patch',
		'title'   => __( 'The email log shows the email, every time', 'dadsfam-email-smtp' ),
		'changes' => array(
			__( 'Fixed: opening an email in the log could show an empty white box instead of the email, so you had to reload the page, sometimes many times, before it showed. The email is now drawn fresh each time you open one, and it shows every time.', 'dadsfam-email-smtp' ),
			__( 'Fixed: the dark background behind an open email covered only part of the screen.', 'dadsfam-email-smtp' ),
			__( 'Fixed: with PRO\'s open tracking on, looking at an email in the log counted as the person opening it, so every look pushed the open figures up. Looking no longer counts.', 'dadsfam-email-smtp' ),
			__( 'Improved: the window opens the moment you click View and says it is loading. If the email cannot be loaded, because the page has been open too long, your login has timed out or the connection dropped, it says so in plain words with a button to try again or reload the page. Before, nothing happened at all.', 'dadsfam-email-smtp' ),
			__( 'Improved: links in the email open in a new tab, plain-text emails keep their line breaks, and the Escape key closes the window.', 'dadsfam-email-smtp' ),
			__( 'Improved: this screen shows the newest release at the top, PRO releases included.', 'dadsfam-email-smtp' ),
		),
	),
	array(
		'version' => '2.1.5',
		'date'    => '2026-09-26',
		'type'    => 'patch',
		'title'   => __( 'One failed email stays one failed email', 'dadsfam-email-smtp' ),
		'changes' => array(
			__( 'Fixed: with PRO\'s automatic retry switched on, one failed email could turn into dozens. Each retry was logged as a brand-new email, that copy failed too and was retried in its turn, and every failure sent you another "delivery failure" alert. A retry now updates the email\'s original log entry, so it is tried the number of times you set and then it stops.', 'dadsfam-email-smtp' ),
			__( 'Fixed: an email with no recipient address, such as an invoice for an order with no email on it, was queued for retry even though no retry could ever deliver it. It is now logged once, you get one alert that says there was nobody to send it to, and it is never retried.', 'dadsfam-email-smtp' ),
			__( 'Fixed: resending a failed email from the log now updates that entry, so an email you have already resent by hand can never be sent a second time by the retry job.', 'dadsfam-email-smtp' ),
			__( 'Changed: the Retries column in the email log shows a dash for an email that will not be retried.', 'dadsfam-email-smtp' ),
		),
	),
	array(
		'version' => '2.1.4',
		'date'    => '2026-09-19',
		'type'    => 'patch',
		'title'   => __( 'WordPress.org housekeeping', 'dadsfam-email-smtp' ),
		'changes' => array(
			__( 'Tidied: numbers read from the settings forms and the log screen are now cleaned exactly the way WordPress.org asks. Nothing changes in how the plugin works.', 'dadsfam-email-smtp' ),
			__( 'Added: a translation template, so the plugin can be translated.', 'dadsfam-email-smtp' ),
		),
	),
	array(
		'version' => '2.1.3',
		'date'    => '2026-09-19',
		'type'    => 'patch',
		'title'   => __( 'Emails other plugins stop now stay stopped', 'dadsfam-email-smtp' ),
		'changes' => array(
			__( 'Fixed: if another plugin had already stopped an email, for example a test-mode switch on a site that is not live yet, DadsFam SMTP could still send it whenever its own blocking mode was off. It now always respects that decision. Normal sending is unchanged.', 'dadsfam-email-smtp' ),
			__( 'Tidied: removed an old translation-loading call. WordPress has loaded plugin translations by itself since version 4.6.', 'dadsfam-email-smtp' ),
		),
	),
	array(
		'version' => '2.1.1',
		'date'    => '2026-09-04',
		'type'    => 'patch',
		'title'   => __( 'Plugin page screenshots', 'dadsfam-email-smtp' ),
		'changes' => array(
			__( 'Added screenshots to the WordPress.org plugin page, so the settings, deliverability score and email log can be seen before installing. Nothing in the plugin itself changed.', 'dadsfam-email-smtp' ),
		),
	),
	array(
		'version' => '2.1.0',
		'date'    => '2026-09-04',
		'type'    => 'minor',
		'title'   => __( 'More AI abilities, for when mail goes wrong', 'dadsfam-email-smtp' ),
		'changes' => array(
			__( 'Added: an assistant can now open a single log entry in full — who it went to, which provider carried it, and the exact error the server gave back.', 'dadsfam-email-smtp' ),
			__( 'Privacy: the stored message body and raw headers are never returned to an assistant. The body is kept only so PRO can retry a failed send.', 'dadsfam-email-smtp' ),
			__( 'Added: list the failed emails still waiting to be retried, with the error that stopped each one. Retrying itself remains a PRO feature.', 'dadsfam-email-smtp' ),
			__( 'Added: export this site\'s mail configuration and apply it to another site. No password is ever included, so each site still needs its own credential set before it can send.', 'dadsfam-email-smtp' ),
			__( 'Added: a single support report gathering versions, configuration, the SPF, DKIM and DMARC checks and recent sending statistics.', 'dadsfam-email-smtp' ),
			__( 'No changes to how the plugin sends, logs or tests email.', 'dadsfam-email-smtp' ),
		),
	),
	array(
		'version' => '2.0.10',
		'date'    => '2026-08-15',
		'type'    => 'patch',
		'title'   => __( 'Packaging fix', 'dadsfam-email-smtp' ),
		'changes' => array(
			__( 'Packaging: trimmed the plugin tags to the five WordPress.org allows. The extra "ai" and "mcp" tags were being ignored on import, so they have been removed. No functional change.', 'dadsfam-email-smtp' ),
		),
	),
	array(
		'version' => '2.0.9',
		'date'    => '2026-08-15',
		'type'    => 'minor',
		'title'   => __( 'AI assistant support (WordPress Abilities API)', 'dadsfam-email-smtp' ),
		'changes' => array(
			__( 'Added: if you connect an AI assistant to your site through an MCP plugin such as WPVibe, it can now read your SMTP stats, logs and settings, check deliverability (SPF, DKIM, DMARC), send a test email and change your configuration for you, through the WordPress Abilities API (WordPress 6.9 and newer).', 'dadsfam-email-smtp' ),
			__( 'Security: every AI action requires administrator access, and your SMTP password is never exposed to the assistant. Read actions report only whether a password is set.', 'dadsfam-email-smtp' ),
			__( 'On WordPress versions without the Abilities API, nothing changes and the plugin works exactly as before.', 'dadsfam-email-smtp' ),
			__( 'No changes to how the plugin sends, logs or tests email.', 'dadsfam-email-smtp' ),
		),
	),
	array(
		'version' => '2.0.7',
		'date'    => '2026-08-11',
		'type'    => 'patch',
		'title'   => __( 'A word about PRO', 'dadsfam-email-smtp' ),
		'changes' => array(
			__( 'Added: a plain-English note in the readme explaining what stays free, why the optional PRO add-on exists and what it does. No features were moved behind a paywall.', 'dadsfam-email-smtp' ),
			__( 'No changes to how the plugin sends, logs or tests email.', 'dadsfam-email-smtp' ),
		),
	),
	array(
		'version' => '2.0.6',
		'date'    => '2026-08-06',
		'type'    => 'patch',
		'title'   => __( 'Uninstall cleanup made precise and multisite-aware', 'dadsfam-email-smtp' ),
		'changes' => array(
			__( 'Changed: uninstall now removes only this plugin\'s own data, addressed by exact name (its three options, its scheduled event and its log table), instead of sweeping the options table for anything sharing the "dfsmtp_" prefix. Data belonging to a separate add-on that happens to use the same prefix is left alone.', 'dadsfam-email-smtp' ),
			__( 'Changed: uninstall now runs on every site of a multisite network rather than only the current one. The per-site "keep data on uninstall" preference is still honoured for each site.', 'dadsfam-email-smtp' ),
		),
	),
	array(
		'version' => '2.0.5',
		'date'    => '2026-08-04',
		'type'    => 'patch',
		'title'   => __( 'Import hardening and directory compliance', 'dadsfam-email-smtp' ),
		'changes' => array(
			__( 'Security: an imported configuration file is cleaned key by key against a list of the settings this plugin owns, with each value checked for what it is allowed to contain', 'dadsfam-email-smtp' ),
			__( 'Added: an External services section to the readme setting out what is sent to your SMTP provider, when and where', 'dadsfam-email-smtp' ),
			__( 'Fixed: the plugin header pointed at a page that did not exist', 'dadsfam-email-smtp' ),
			__( 'Changed: the text domain now matches the plugin slug so the community translation tools can pick it up', 'dadsfam-email-smtp' ),
		),
	),
	array(
		'version' => '2.0.4',
		'date'    => '2026-08-01',
		'type'    => 'patch',
		'title'   => __( 'Stored password hardening', 'dadsfam-email-smtp' ),
		'changes' => array(
			__( 'Security: SMTP passwords are stored with authenticated AES-256-GCM, so a tampered value is detected instead of silently decrypting to something else. Passwords saved by earlier versions are read transparently and keep working.', 'dadsfam-email-smtp' ),
			__( 'Security: removed the fallback that could store a password as plain text or base64 if encryption failed. The save is now refused with a clear message instead.', 'dadsfam-email-smtp' ),
			__( 'Changed: uninstall clears everything under this plugin\'s own prefix generically rather than listing add-on option names.', 'dadsfam-email-smtp' ),
		),
	),
	array(
		'version' => '2.0.3',
		'date'    => '2026-07-30',
		'type'    => 'patch',
		'title'   => __( 'Accurate WooCommerce log labelling', 'dadsfam-email-smtp' ),
		'changes' => array(
			__( 'Fixed: WooCommerce email types were detected by searching the subject line, so any email whose subject contained a word like "Completed" or "Invoice" was logged as a WooCommerce order email. The type now comes from WooCommerce\'s own email object.', 'dadsfam-email-smtp' ),
			__( 'Fixed: failed sends now record the WooCommerce email type, so a failed order email can be told apart from other failures.', 'dadsfam-email-smtp' ),
		),
	),
	array(
		'version' => '2.0.2',
		'date'    => '2026-07-28',
		'type'    => 'patch',
		'title'   => __( 'Version alignment', 'dadsfam-email-smtp' ),
		'changes' => array(
			__( 'Version number aligned with the separate PRO add-on. No functional change to this plugin.', 'dadsfam-email-smtp' ),
		),
	),
	array(
		'version' => '2.0.1',
		'date'    => '2026-07-23',
		'type'    => 'patch',
		'title'   => __( 'PHP 8.4 readiness', 'dadsfam-email-smtp' ),
		'changes' => array(
			__( 'Fixed: the connection tester used an implicitly nullable parameter, deprecated in PHP 8.4.', 'dadsfam-email-smtp' ),
			__( 'Fixed: CSV export passes the fputcsv() escape argument explicitly, producing RFC 4180 output that spreadsheets read correctly.', 'dadsfam-email-smtp' ),
			__( 'Verified against PHP 8.0 through 8.4 and WordPress 7.0.', 'dadsfam-email-smtp' ),
		),
	),
	array(
		'version' => '2.0.0',
		'date'    => '2026-07-23',
		'type'    => 'major',
		'title'   => __( 'Core / add-on split and three delivery fixes', 'dadsfam-email-smtp' ),
		'changes' => array(
			__( 'Fixed: a failed delivery could trigger an unbounded chain of failure-alert emails, exhausting PHP memory and hammering the mail server. The alert path is now guarded against re-entry.', 'dadsfam-email-smtp' ),
			__( 'Fixed: the SMTP connection test now terminates every command with CRLF as RFC 5321 requires. Strict servers such as Microsoft 365 no longer hang or reject the handshake.', 'dadsfam-email-smtp' ),
			__( 'Fixed: the suppression list now matches whole addresses and domains instead of loose substrings, so a short entry can no longer block unrelated recipients.', 'dadsfam-email-smtp' ),
			__( 'Fixed: uninstall now removes every option the plugin creates, including the log table version marker.', 'dadsfam-email-smtp' ),
			__( 'Fixed: the log table is created with all columns present rather than relying on a later migration.', 'dadsfam-email-smtp' ),
			__( 'Changed: email logging is now unlimited for everyone, with retention controlled by a "keep logs for N days" setting instead of a fixed entry cap.', 'dadsfam-email-smtp' ),
			__( 'Changed: CSV export and the full email body viewer are available on every site.', 'dadsfam-email-smtp' ),
			__( 'Changed: the plugin no longer overrides the WordPress core "weekly" cron schedule.', 'dadsfam-email-smtp' ),
			__( 'New: a documented hook API so add-ons can extend the send pipeline and admin screens cleanly.', 'dadsfam-email-smtp' ),
			__( 'New: admin styles are served from a proper enqueued stylesheet rather than an inline style block.', 'dadsfam-email-smtp' ),
			__( 'Upgrading from 1.6.x keeps every setting and log entry — the folder name and option keys are unchanged.', 'dadsfam-email-smtp' ),
		),
	),
	array(
		'version' => '1.6.3',
		'date'    => '2026-07-05',
		'type'    => 'patch',
		'title'   => __( 'Routing and logging refinements', 'dadsfam-email-smtp' ),
		'changes' => array(
			__( 'Routing rules with an empty match value are skipped instead of capturing every email.', 'dadsfam-email-smtp' ),
			__( 'WooCommerce email detection moved to a hook-based flag consumed by a single outgoing email.', 'dadsfam-email-smtp' ),
			__( 'The log list view no longer selects the body column, preventing memory exhaustion on large logs.', 'dadsfam-email-smtp' ),
		),
	),
	array(
		'version' => '1.5.0',
		'date'    => '2026-05-18',
		'type'    => 'minor',
		'title'   => __( 'Email health score', 'dadsfam-email-smtp' ),
		'changes' => array(
			__( 'New deliverability score combining DNS authentication, configuration and real send history.', 'dadsfam-email-smtp' ),
			__( 'Dashboard widget showing sent, failed and success rate at a glance.', 'dadsfam-email-smtp' ),
		),
	),
	array(
		'version' => '1.4.0',
		'date'    => '2026-04-02',
		'type'    => 'minor',
		'title'   => __( 'Backup, migrate and setup wizard', 'dadsfam-email-smtp' ),
		'changes' => array(
			__( 'Export and import your configuration as JSON. Passwords are never included.', 'dadsfam-email-smtp' ),
			__( 'Guided first-run setup for new installations.', 'dadsfam-email-smtp' ),
		),
	),
	array(
		'version' => '1.2.0',
		'date'    => '2026-02-14',
		'type'    => 'minor',
		'title'   => __( 'Delivery controls', 'dadsfam-email-smtp' ),
		'changes' => array(
			__( 'Blocking mode stops all outgoing email on staging copies while still logging every attempt.', 'dadsfam-email-smtp' ),
			__( 'Suppression list for addresses and domains that must never be contacted.', 'dadsfam-email-smtp' ),
			__( 'Deliverability checker for SPF, DKIM, DMARC and MX records.', 'dadsfam-email-smtp' ),
		),
	),
	array(
		'version' => '1.0.0',
		'date'    => '2025-11-20',
		'type'    => 'major',
		'title'   => __( 'First release', 'dadsfam-email-smtp' ),
		'changes' => array(
			__( 'SMTP delivery with 13 pre-configured providers and AES-256-CBC encrypted credentials.', 'dadsfam-email-smtp' ),
			__( 'Full email logging with one-click resend.', 'dadsfam-email-smtp' ),
			__( 'Live send test with real SMTP diagnostic output.', 'dadsfam-email-smtp' ),
		),
	),
);

/**
 * Add-ons may prepend their own release notes.
 *
 * @param array $dfsmtp_changelog
 */
$dfsmtp_changelog = apply_filters( 'dfsmtp_changelog_entries', $dfsmtp_changelog );

// Newest first, whichever plugin a release belongs to, so the update just
// installed is at the top. PHP 8 sorts stably: same-day entries keep their order.
$dfsmtp_changelog = array_values( (array) $dfsmtp_changelog );
usort(
	$dfsmtp_changelog,
	static function ( $dfsmtp_a, $dfsmtp_b ) {
		return strcmp( (string) ( $dfsmtp_b['date'] ?? '' ), (string) ( $dfsmtp_a['date'] ?? '' ) );
	}
);

DFSMTP_Admin::page_header( __( 'DadsFam SMTP', 'dadsfam-email-smtp' ), __( 'Changelog', 'dadsfam-email-smtp' ) );
?>

<div class="dfsmtp-card">
	<div class="dfsmtp-card-title"><?php esc_html_e( 'Release History', 'dadsfam-email-smtp' ); ?></div>
	<p class="dfsmtp-muted-note">
		<?php
		printf(
			/* translators: %s: current plugin version */
			esc_html__( 'You are running version %s.', 'dadsfam-email-smtp' ),
			'<strong>' . esc_html( DFSMTP_VERSION ) . '</strong>'
		);
		?>
	</p>
</div>

<?php foreach ( $dfsmtp_changelog as $dfsmtp_entry ) : ?>
	<div class="dfsmtp-card dfsmtp-release">
		<div class="dfsmtp-release-head">
			<span class="dfsmtp-pill dfsmtp-pill--<?php echo esc_attr( $dfsmtp_entry['type'] ); ?>">v<?php echo esc_html( $dfsmtp_entry['version'] ); ?></span>
			<strong><?php echo esc_html( $dfsmtp_entry['title'] ); ?></strong>
			<span class="dfsmtp-release-date"><?php echo esc_html( $dfsmtp_entry['date'] ); ?></span>
		</div>
		<ul class="dfsmtp-release-list">
			<?php foreach ( $dfsmtp_entry['changes'] as $dfsmtp_change ) : ?>
				<li><?php echo esc_html( $dfsmtp_change ); ?></li>
			<?php endforeach; ?>
		</ul>
	</div>
<?php endforeach; ?>

<?php DFSMTP_Admin::page_footer(); ?>
