<?php
/**
 * DadsFam AI for email — the language engine behind "Ask the Brain".
 *
 * Understands questions the way people type them, on this server:
 *
 *  - It pulls out the things that matter first — email addresses, domains,
 *    order numbers, mail-server codes (535, 5.7.8), "the last 3 days",
 *    "yesterday", "since Monday", quoted text and people's names.
 *  - It forgives typing mistakes, but only towards words it knows and never
 *    by rewriting a real word into another one.
 *  - It reads ideas, not exact words: "bounced", "rejected" and "never
 *    arrived" are all a failure; "go out", "arrive" and "deliver" are all
 *    sending. Each question becomes a set of concepts that the assistant
 *    matches against what it knows how to answer.
 *
 * No outside service, no API key; nothing leaves the site.
 *
 * @package DadsFam_SMTP
 * @since   2.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Language helpers for the assistant.
 */
final class DFSMTP_Brain_Lang {

	/** Longest question read, so a huge paste can never slow anything down. */
	const MAX_LEN = 500;

	/**
	 * Ideas, and the words (already stemmed) that carry them.
	 *
	 * @return array<string,string[]>
	 */
	public static function concepts(): array {
		return array(
			'MAIL'      => array( 'email', 'mail', 'message', 'notif', 'notification', 'newslett', 'newsletter', 'e-mail', 'inbox' ),
			'SEND'      => array( 'send', 'sent', 'deliv', 'deliver', 'delivery', 'go', 'went', 'gone', 'arriv', 'arrive', 'receiv', 'receive', 'get', 'got', 'gotten', 'reach', 'land', 'out', 'through', 'goe' ),
			'FAIL'      => array( 'fail', 'failure', 'error', 'bounc', 'bounce', 'reject', 'refus', 'refuse', 'broken', 'broke', 'wrong', 'problem', 'issu', 'issue', 'troubl', 'trouble', 'stuck', 'down', 'dead', 'undeliv', 'undelivered', 'miss', 'missing', 'lost', 'block', 'bad' ),
			'WORK'      => array( 'work', 'ok', 'okay', 'fine', 'healthi', 'healthy', 'health', 'aliv', 'alive', 'status', 'run', 'running', 'function', 'good', 'well', 'right', 'everyth', 'everything', 'all' ),
			'WHY'       => array( 'why', 'reason', 'caus', 'cause', 'explain', 'mean', 'meaning' ),
			'COUNT'     => array( 'mani', 'many', 'count', 'number', 'total', 'stat', 'statist', 'statistic', 'amount', 'volum', 'volume', 'much', 'figur', 'figure' ),
			'LIST'      => array( 'show', 'list', 'see', 'display', 'which', 'what', 'view', 'look' ),
			'FIX'       => array( 'fix', 'repair', 'solv', 'solve', 'sort', 'resolv', 'resolve', 'heal', 'mend', 'doctor', 'diagnos', 'diagnose', 'troubleshoot', 'checkup', 'scan', 'examin', 'examine', 'check' ),
			'TEST'      => array( 'test', 'trial', 'tri', 'try' ),
			'RESEND'    => array( 'resend', 'retri', 'retry', 'again', 'redeliv', 're-send' ),
			'WHO'       => array( 'who', 'whom', 'recipi', 'recipient', 'person', 'peopl', 'people', 'custom', 'customer', 'address', 'client', 'user' ),
			'SPAM'      => array( 'spam', 'junk', 'promot', 'promotions', 'filter', 'deliverab', 'deliverability', 'reputat', 'reputation', 'blacklist', 'blocklist' ),
			'DNS'       => array( 'dns', 'spf', 'dkim', 'dmarc', 'mx', 'record', 'txt', 'domain' ),
			'PLUGIN'    => array( 'plugin', 'form', 'contact', 'woocommerc', 'woocommerce', 'shop', 'store', 'order', 'receipt', 'invoic', 'invoice', 'theme', 'wordpress' ),
			'REPLY'     => array( 'repli', 'reply', 'replyto', 'respond', 'answer' ),
			'FROM'      => array( 'from', 'sender' ),
			'SERVER'    => array( 'server', 'host', 'smtp', 'port', 'connect', 'connection', 'provid', 'provider', 'gmail', 'googl', 'google', 'outlook', 'offic', 'office', 'microsoft', 'sendgrid', 'mailgun', 'ses', 'amazon', 'brevo', 'sendinblu', 'postmark', 'senpai', 'mailsenpai', 'zoho', 'yahoo', 'cpanel', 'hosting', 'encrypt', 'tls', 'ssl' ),
			'SETTINGS'  => array( 'setting', 'setup', 'set', 'configur', 'configure', 'config', 'chang', 'change', 'updat', 'update', 'edit' ),
			'AUTOPILOT' => array( 'autopilot', 'automat', 'automatic', 'automatically', 'yourself', 'auto', 'self' ),
			'UNDO'      => array( 'undo', 'revert', 'revers', 'reverse', 'rollback', 'back' ),
			'DIARY'     => array( 'did', 'done', 'chang', 'changed', 'histori', 'history', 'diari', 'diary', 'journal', 'made' ),
			'LEARN'     => array( 'learn', 'learnt', 'know', 'notic', 'notice', 'spot', 'spotted', 'found', 'find', 'anyth', 'anything', 'worri', 'worry' ),
			'NEW'       => array( 'new', 'latest', 'version', 'changelog', 'releas', 'release' ),
			'PRIVACY'   => array( 'privaci', 'privacy', 'data', 'openai', 'chatgpt', 'claude', 'gpt', 'privat', 'private', 'secur', 'secure', 'safe', 'cloud', 'leav', 'leave' ),
			'HELP'      => array( 'help', 'can', 'abl', 'able', 'command', 'how' ),
			'BLOCK'     => array( 'block', 'stop', 'paus', 'pause', 'stage', 'staging', 'suppress', 'never', 'unsubscrib', 'unsubscribe', 'ban', 'halt', 'freez' ),
			'UNBLOCK'   => array( 'unblock', 'resum', 'resume', 'start', 'allow', 'enabl', 'enable', 'unpaus', 'restart', 'unsuppress' ),
			'OPEN'      => array( 'open', 'opened', 'read', 'click', 'clicked', 'track', 'tracking' ),
			'SLOW'      => array( 'slow', 'speed', 'fast', 'latenc', 'latency', 'delay', 'delayed', 'take', 'took', 'long' ),
			'QUIET'     => array( 'quiet', 'silent', 'silenc', 'nothing', 'stop', 'stopped', 'none', 'no' ),
			'PASSWORD'  => array( 'password', 'credenti', 'credential', 'login', 'sign', 'signin', 'usernam', 'username', 'app', 'apikey', 'key', 'authent', 'authenticate', 'auth' ),
			'ALERT'     => array( 'alert', 'notifi', 'notify', 'warn', 'warning' ),
			'LETTER'    => array( 'weekli', 'weekly', 'report', 'letter', 'summari', 'summary', 'digest', 'monday' ),
			'TYPO'      => array( 'typo', 'mistak', 'mistake', 'misspel', 'misspelt', 'spell', 'spelling' ),
			'PRO'       => array( 'pro', 'premium', 'paid', 'upgrad', 'upgrade', 'licenc', 'licence', 'licens', 'license', 'buy' ),
			'MOST'      => array( 'most', 'top', 'busiest', 'busi', 'busy', 'peak', 'biggest', 'popular', 'often' ),
			'WHEN'      => array( 'when', 'time', 'hour' ),
			'YOU'       => array( 'you', 'your', 'yourself' ),
			'HELLO'     => array( 'hi', 'hello', 'hey', 'howzit', 'morn', 'morning', 'thank', 'thanks', 'cheer', 'cheers', 'lekker', 'shot', 'great', 'awesom', 'awesome' ),
		);
	}

	/**
	 * Words worth keeping in the vocabulary that are not concept words, so
	 * the typo-fixer never "corrects" them into something else.
	 *
	 * @return string[]
	 */
	public static function common_words(): array {
		return array( 'the', 'a', 'an', 'and', 'or', 'but', 'is', 'are', 'was', 'were', 'be', 'been', 'being', 'am', 'do', 'does', 'did', 'done', 'have', 'has', 'had', 'i', 'me', 'my', 'mine', 'we', 'our', 'us', 'you', 'your', 'he', 'she', 'it', 'its', 'they', 'them', 'their', 'this', 'that', 'these', 'those', 'there', 'here', 'what', 'which', 'who', 'whom', 'whose', 'when', 'where', 'why', 'how', 'all', 'any', 'some', 'no', 'not', 'yes', 'if', 'then', 'than', 'so', 'to', 'of', 'in', 'on', 'at', 'by', 'for', 'with', 'about', 'from', 'into', 'over', 'after', 'before', 'since', 'until', 'last', 'past', 'next', 'today', 'yesterday', 'tomorrow', 'week', 'weeks', 'month', 'months', 'day', 'days', 'hour', 'hours', 'minute', 'minutes', 'year', 'morning', 'afternoon', 'evening', 'night', 'tonight', 'now', 'ago', 'just', 'still', 'already', 'ever', 'also', 'very', 'really', 'please', 'thanks', 'thank', 'can', 'could', 'would', 'should', 'will', 'shall', 'may', 'might', 'must', 'get', 'got', 'make', 'made', 'go', 'went', 'see', 'show', 'tell', 'give', 'let', 'want', 'need', 'know', 'think', 'look', 'one', 'two', 'three', 'many', 'much', 'more', 'most', 'less', 'least', 'only', 'every', 'each', 'other', 'another', 'same', 'such', 'own', 'again', 'off', 'up', 'down', 'out', 'right', 'left', 'new', 'old', 'first', 'second', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday', 'strong', 'string', 'long', 'short', 'fine', 'fire', 'wire', 'mine', 'line', 'time', 'name', 'same', 'came', 'come', 'some', 'home', 'more', 'mode', 'code', 'node', 'note', 'send', 'sent', 'sand', 'mind', 'kind', 'find', 'bind', 'wind', 'list', 'lost', 'last', 'post', 'past', 'test', 'best', 'rest', 'host', 'most', 'cost', 'form', 'from', 'farm', 'firm', 'term', 'team', 'them', 'then', 'than', 'that', 'what', 'when', 'were', 'where', 'there', 'their', 'these', 'those', 'order', 'orders', 'shop', 'store', 'site', 'website', 'page', 'pages', 'customer', 'customers', 'people', 'person', 'name', 'names', 'everyone', 'anyone', 'someone', 'nobody' );
	}

	/**
	 * Read a question: entities, tokens, concepts.
	 *
	 * @param string $question As typed.
	 * @return array{raw:string,norm:string,text:string,tokens:string[],stems:string[],concepts:array<string,int>,entities:array,corrected:array}
	 */
	public static function read( string $question ): array {
		$raw  = trim( wp_strip_all_tags( $question ) );
		$raw  = mb_substr( $raw, 0, self::MAX_LEN );
		$norm = self::normalise( $raw );

		$entities = self::entities( $raw, $norm );

		// Swap what was pulled out for placeholders, so "gmial.com" is never
		// typo-fixed into a word and phrase patterns can still see where an
		// address stood ("did xemailx get it").
		$rest = $norm;
		foreach ( $entities['emails'] as $thing ) {
			$rest = str_replace( strtolower( $thing ), ' xemailx ', $rest );
		}
		foreach ( $entities['domains'] as $thing ) {
			$rest = (string) preg_replace( '/@?' . preg_quote( strtolower( $thing ), '/' ) . '/', ' xdomainx ', $rest );
		}
		$rest   = str_replace( "'", '', $rest );
		$rest   = (string) preg_replace( '/[^a-z0-9\-\s]/u', ' ', $rest );
		$tokens = array_values( array_filter( preg_split( '/\s+/', $rest ), static fn( $t ) => '' !== $t && '-' !== $t ) );

		$vocab     = self::vocabulary();
		$corrected = array();
		$stems     = array();
		foreach ( $tokens as $i => $t ) {
			if ( in_array( $t, array( 'xemailx', 'xdomainx' ), true ) ) {
				$stems[] = $t;
				continue;
			}
			if ( ! isset( $vocab[ $t ] ) && ! isset( $vocab[ self::stem( $t ) ] ) && ! ctype_digit( $t ) && strlen( $t ) >= 4 && ! in_array( $t, $entities['names'], true ) ) {
				$fix = self::correct( $t, $vocab );
				if ( '' !== $fix ) {
					$corrected[ $t ] = $fix;
					$tokens[ $i ]    = $fix;
					$t               = $fix;
				}
			}
			$stems[] = self::stem( $t );
		}

		// Two-word ideas that mean more together.
		$joined = ' ' . implode( ' ', $tokens ) . ' ';
		$extra  = array();
		$pairs  = array(
			' go out '          => 'SEND',
			' went out '        => 'SEND',
			' gone out '        => 'SEND',
			' not working '     => 'FAIL',
			' never arrived '   => 'FAIL',
			' reply to '        => 'REPLY',
			' sign in '         => 'PASSWORD',
			' app password '    => 'PASSWORD',
			' how many '        => 'COUNT',
			' what can you '    => 'HELP',
			' what do you do '  => 'HELP',
			' put back '        => 'UNDO',
			' by yourself '     => 'AUTOPILOT',
			' did you '         => 'DIARY',
			' have you '        => 'DIARY',
			' stopped sending ' => 'QUIET',
			' no emails '       => 'QUIET',
			' from address '    => 'FROM',
			' from name '       => 'FROM',
		);
		foreach ( $pairs as $phrase => $concept ) {
			if ( '' !== $concept && false !== strpos( $joined, $phrase ) ) {
				$extra[] = $concept;
			}
		}

		$concepts = array();
		foreach ( self::concepts() as $concept => $words ) {
			foreach ( $stems as $i => $st ) {
				if ( in_array( $st, $words, true ) || in_array( $tokens[ $i ], $words, true ) ) {
					$concepts[ $concept ] = ( $concepts[ $concept ] ?? 0 ) + 1;
				}
			}
		}
		foreach ( $extra as $concept ) {
			$concepts[ $concept ] = ( $concepts[ $concept ] ?? 0 ) + 1;
		}

		return array(
			'raw'       => $raw,
			'norm'      => $norm,
			'text'      => trim( $joined ),
			'tokens'    => $tokens,
			'stems'     => $stems,
			'concepts'  => $concepts,
			'entities'  => $entities,
			'corrected' => $corrected,
		);
	}

	/**
	 * Lower case, straight quotes, contractions expanded.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function normalise( string $text ): string {
		$t = mb_strtolower( $text );
		$t = str_replace( array( '’', '‘', '“', '”', '`' ), array( "'", "'", '"', '"', "'" ), $t );
		$t = strtr(
			$t,
			array(
				"didn't"   => 'did not',
				"doesn't"  => 'does not',
				"don't"    => 'do not',
				"isn't"    => 'is not',
				"aren't"   => 'are not',
				"wasn't"   => 'was not',
				"weren't"  => 'were not',
				"won't"    => 'will not',
				"can't"    => 'can not',
				'cannot'   => 'can not',
				"couldn't" => 'could not',
				"haven't"  => 'have not',
				"hasn't"   => 'has not',
				"hadn't"   => 'had not',
				"what's"   => 'what is',
				"where's"  => 'where is',
				"who's"    => 'who is',
				"how's"    => 'how is',
				"that's"   => 'that is',
				"there's"  => 'there is',
				"it's"     => 'it is',
				"i'm"      => 'i am',
				"i've"     => 'i have',
				"you've"   => 'you have',
				"let's"    => 'let us',
			)
		);
		// The same, typed without the apostrophe (phones drop it).
		$t = (string) preg_replace(
			array( '/\bdidnt\b/', '/\bdoesnt\b/', '/\bdont\b/', '/\bisnt\b/', '/\barent\b/', '/\bwasnt\b/', '/\bwerent\b/', '/\bwont\b/', '/\bcant\b/', '/\bcouldnt\b/', '/\bhavent\b/', '/\bhasnt\b/', '/\bwhats\b/', '/\bwheres\b/', '/\bwhos\b/', '/\bhows\b/', '/\bthats\b/', '/\btheres\b/', '/\bim\b/', '/\bive\b/' ),
			array( 'did not', 'does not', 'do not', 'is not', 'are not', 'was not', 'were not', 'will not', 'can not', 'could not', 'have not', 'has not', 'what is', 'where is', 'who is', 'how is', 'that is', 'there is', 'i am', 'i have' ),
			$t
		);
		return trim( (string) preg_replace( '/\s+/', ' ', $t ) );
	}

	/**
	 * Pull out addresses, domains, order numbers, codes, numbers, time
	 * ranges, quoted text and probable names.
	 *
	 * @param string $raw  As typed.
	 * @param string $norm Normalised.
	 * @return array
	 */
	public static function entities( string $raw, string $norm ): array {
		$out = array(
			'emails'  => array(),
			'domains' => array(),
			'orders'  => array(),
			'codes'   => array(),
			'quoted'  => array(),
			'names'   => array(),
			'range'   => null,
			'number'  => 0,
		);

		if ( preg_match_all( '/[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}/i', $raw, $m ) ) {
			$out['emails'] = array_values( array_unique( array_map( 'strtolower', $m[0] ) ) );
		}
		$no_emails = (string) preg_replace( '/[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}/i', ' ', $norm );
		if ( preg_match_all( '/(?<![\w@.])@?((?:[a-z0-9](?:[a-z0-9\-]*[a-z0-9])?\.)+(?:com|net|org|za|uk|io|co|info|biz|me|de|nl|au|us|ca|edu|gov|africa|online|store|shop|email|mail|app))\b/', $no_emails, $m ) ) {
			$out['domains'] = array_values( array_unique( $m[1] ) );
		}
		if ( preg_match_all( '/(?:order|invoice|#)\s*(?:no\.?|number)?\s*#?\s*(\d{2,9})\b/', $norm, $m ) ) {
			$out['orders'] = array_values( array_unique( array_map( 'intval', $m[1] ) ) );
		}
		if ( preg_match_all( '/\b([245]\.\d{1,3}\.\d{1,3})\b/', $norm, $m ) ) {
			$out['codes'] = array_merge( $out['codes'], $m[1] );
		}
		if ( preg_match_all( '/(?<![\d.#])\b([245][0-5]\d)\b(?![\d.])/', $norm, $m ) && preg_match( '/error|code|mean|means|meaning|smtp|got|says|said|reply|bounce|fail|reject/', $norm ) ) {
			$out['codes'] = array_merge( $out['codes'], $m[1] );
		}
		$out['codes'] = array_values( array_unique( $out['codes'] ) );
		if ( preg_match_all( '/"([^"]{2,200})"/', $raw, $m ) ) {
			$out['quoted'] = $m[1];
		}
		if ( preg_match( '/\b(\d{1,3})\b/', $no_emails, $m ) ) {
			$out['number'] = (int) $m[1];
		}

		$out['range'] = self::time_range( $norm );

		// Names: capitalised words that are not known words or typing
		// mistakes of known words ("Did Sarah get her receipt?"), and words
		// after a cue ("for mike", "to john").
		$vocab   = self::vocabulary();
		$no_mail = (string) preg_replace( '/[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}/i', ' ', $raw );
		if ( preg_match_all( '/(?<![\w@.\'])([A-Z][a-z\'\-]{1,30})\b/u', $no_mail, $m ) ) {
			foreach ( $m[1] as $word ) {
				$word = self::name_word( $word, $vocab );
				if ( '' !== $word ) {
					$out['names'][] = $word;
				}
			}
		}
		if ( preg_match_all( '/\b(?:did|for|to|from|has|sent|email|emailed|mailed)\s+([a-z][a-z\'\-]{2,30})\b/', $no_emails, $m ) ) {
			foreach ( $m[1] as $word ) {
				if ( preg_match( '/(?:ing|ed|ly)$/', $word ) ) {
					continue; // "email doing", "emails failed": a verb, not a person.
				}
				$word = self::name_word( $word, $vocab );
				if ( '' !== $word ) {
					$out['names'][] = $word;
				}
			}
		}
		$out['names'] = array_values( array_unique( $out['names'] ) );

		return $out;
	}

	/**
	 * A word as a person's name, or '' when it is a known word, a brand or
	 * a typing mistake of a known word.
	 *
	 * @param string             $word  Word as typed.
	 * @param array<string,bool> $vocab Vocabulary.
	 * @return string
	 */
	private static function name_word( string $word, array $vocab ): string {
		$w = strtolower( (string) preg_replace( "/'s?$/", '', $word ) );
		$w = trim( $w, "-'" );
		if ( strlen( $w ) < 2 || isset( $vocab[ $w ] ) || isset( $vocab[ self::stem( $w ) ] ) ) {
			return '';
		}
		$brands = array( 'gmail', 'outlook', 'hotmail', 'google', 'microsoft', 'yahoo', 'zoho', 'sendgrid', 'mailgun', 'brevo', 'postmark', 'senpai', 'mailsenpai', 'amazon', 'woocommerce', 'wordpress', 'dadsfam', 'pro', 'smtp', 'spf', 'dkim', 'dmarc', 'dns', 'cpanel', 'autopilot', 'ai', 'ok', 'okay', 'pls', 'plz', 'thx', 'ty', 'imap', 'pop', 'ssl', 'tls', 'starttls', 'php', 'wp', 'api', 'mx', 'txt', 'html', 'url', 'ip', 'isp', 'host', 'godaddy', 'afrihost', 'xneelo', 'hetzner', 'siteground', 'bluehost', 'hostgator', 'cloudflare', 'mailchimp', 'mailpoet', 'jetpack', 'elementor', 'divi' );
		if ( in_array( $w, $brands, true ) ) {
			return '';
		}
		if ( strlen( $w ) >= 4 && ( '' !== self::correct( $w, $vocab ) || '' !== self::correct( self::stem( $w ), $vocab ) ) ) {
			return ''; // "Emial", "receit": a slip, not a person.
		}
		return $w;
	}

	/**
	 * A time range from words: today, yesterday, this/last week or month,
	 * the last N days/hours, since a weekday.
	 *
	 * @param string $norm Normalised question.
	 * @return array|null { key, label, days (approximate span) } or null.
	 */
	public static function time_range( string $norm ): ?array {
		if ( preg_match( '/\b(?:last|past)\s+(\d{1,3})\s+(hour|hours|day|days|week|weeks|month|months)\b/', $norm, $m ) || preg_match( '/\b(\d{1,3})\s+(hour|hours|day|days|week|weeks|month|months)\s+ago\b/', $norm, $m ) ) {
			$n    = max( 1, min( 365, (int) $m[1] ) );
			$unit = rtrim( $m[2], 's' );
			$mult = array(
				'hour'  => 1 / 24,
				'day'   => 1,
				'week'  => 7,
				'month' => 30,
			);
			$days = $n * $mult[ $unit ];
			return array(
				'key'   => 'last_' . $n . '_' . $unit,
				/* translators: 1: number, 2: unit. */
				'label' => sprintf( __( 'in the last %1$d %2$s', 'dadsfam-email-smtp' ), $n, self::unit_word( $unit, $n ) ),
				'days'  => $days,
			);
		}
		$fixed = array(
			'/\btoday\b|\bthis morning\b|\bthis afternoon\b|\btonight\b/' => array( 'today', __( 'today', 'dadsfam-email-smtp' ), 1 ),
			'/\byesterday\b|\blast night\b/'               => array( 'yesterday', __( 'yesterday', 'dadsfam-email-smtp' ), 1 ),
			'/\blast week\b|\bprevious week\b/'            => array( 'last_week', __( 'last week', 'dadsfam-email-smtp' ), 7 ),
			'/\bthis week\b|\bthe week\b|\bweek so far\b/' => array( 'this_week', __( 'this week', 'dadsfam-email-smtp' ), 7 ),
			'/\blast month\b|\bprevious month\b/'          => array( 'last_month', __( 'last month', 'dadsfam-email-smtp' ), 30 ),
			'/\bthis month\b|\bmonth so far\b/'            => array( 'this_month', __( 'this month', 'dadsfam-email-smtp' ), 30 ),
			'/\bthis year\b/'                              => array( 'this_year', __( 'this year', 'dadsfam-email-smtp' ), 365 ),
			'/\blast hour\b|\bpast hour\b|\bthis hour\b/'  => array( 'last_1_hour', __( 'in the last hour', 'dadsfam-email-smtp' ), 1 / 24 ),
		);
		foreach ( $fixed as $pattern => $r ) {
			if ( preg_match( $pattern, $norm ) ) {
				return array(
					'key'   => $r[0],
					'label' => $r[1],
					'days'  => $r[2],
				);
			}
		}
		if ( preg_match( '/\bsince\s+(monday|tuesday|wednesday|thursday|friday|saturday|sunday)\b/', $norm, $m ) ) {
			return array(
				'key'   => 'since_' . $m[1],
				/* translators: %s: weekday. */
				'label' => sprintf( __( 'since %s', 'dadsfam-email-smtp' ), ucfirst( $m[1] ) ),
				'days'  => 7,
			);
		}
		if ( preg_match( '/\bon\s+(monday|tuesday|wednesday|thursday|friday|saturday|sunday)\b/', $norm, $m ) ) {
			return array(
				'key'   => 'on_' . $m[1],
				/* translators: %s: weekday. */
				'label' => sprintf( __( 'on %s', 'dadsfam-email-smtp' ), ucfirst( $m[1] ) ),
				'days'  => 1,
			);
		}
		return null;
	}

	/**
	 * A time range as database times [start, end) in the database clock.
	 *
	 * @param array|null $range From time_range(); null = the last 7 days.
	 * @return array{0:string,1:string,2:string} start, end, label.
	 */
	public static function sql_range( ?array $range ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the database clock, so ranges match how the log is stamped.
		$now = (string) $wpdb->get_var( 'SELECT NOW()' );
		$utc = new DateTimeZone( 'UTC' );
		try {
			$n = new DateTimeImmutable( $now, $utc );
		} catch ( Exception $e ) {
			unset( $e );
			$n = new DateTimeImmutable( 'now', $utc );
		}
		$fmt   = 'Y-m-d H:i:s';
		$today = $n->setTime( 0, 0 );
		$key   = $range['key'] ?? 'last_7_day';
		$label = $range['label'] ?? __( 'in the last 7 days', 'dadsfam-email-smtp' );
		$end   = $n->modify( '+1 minute' );

		if ( preg_match( '/^last_(\d+)_(hour|day|week|month)$/', $key, $m ) ) {
			$mins  = array(
				'hour'  => 60,
				'day'   => 1440,
				'week'  => 10080,
				'month' => 43200,
			);
			$start = $n->modify( '-' . ( (int) $m[1] * $mins[ $m[2] ] ) . ' minutes' );
		} elseif ( 'today' === $key ) {
			$start = $today;
		} elseif ( 'yesterday' === $key ) {
			$start = $today->modify( '-1 day' );
			$end   = $today;
		} elseif ( 'this_week' === $key ) {
			$start = $today->modify( '-' . ( ( (int) $n->format( 'N' ) ) - 1 ) . ' days' );
		} elseif ( 'last_week' === $key ) {
			$monday = $today->modify( '-' . ( ( (int) $n->format( 'N' ) ) - 1 ) . ' days' );
			$start  = $monday->modify( '-7 days' );
			$end    = $monday;
		} elseif ( 'this_month' === $key ) {
			$start = $today->modify( 'first day of this month' );
		} elseif ( 'last_month' === $key ) {
			$first = $today->modify( 'first day of this month' );
			$start = $first->modify( '-1 month' );
			$end   = $first;
		} elseif ( 'this_year' === $key ) {
			$start = $today->setDate( (int) $n->format( 'Y' ), 1, 1 );
		} elseif ( preg_match( '/^(since|on)_(\w+)$/', $key, $m ) ) {
			$day   = $today->modify( 'last ' . $m[2] );
			$day   = ( strtolower( $n->format( 'l' ) ) === $m[2] ) ? $today : $day;
			$start = $day;
			if ( 'on' === $m[1] ) {
				$end = $day->modify( '+1 day' );
			}
		} else {
			$start = $n->modify( '-7 days' );
		}
		return array( $start->format( $fmt ), $end->format( $fmt ), $label );
	}

	/**
	 * A unit, singular or plural.
	 *
	 * @param string $unit hour|day|week|month.
	 * @param int    $n    Count.
	 * @return string
	 */
	private static function unit_word( string $unit, int $n ): string {
		$words = array(
			'hour'  => _n( 'hour', 'hours', $n, 'dadsfam-email-smtp' ),
			'day'   => _n( 'day', 'days', $n, 'dadsfam-email-smtp' ),
			'week'  => _n( 'week', 'weeks', $n, 'dadsfam-email-smtp' ),
			'month' => _n( 'month', 'months', $n, 'dadsfam-email-smtp' ),
		);
		return $words[ $unit ] ?? $unit;
	}

	/**
	 * Every word the engine knows (word => true).
	 *
	 * @return array<string,bool>
	 */
	public static function vocabulary(): array {
		static $vocab = null;
		if ( null === $vocab ) {
			$vocab = array();
			foreach ( self::concepts() as $words ) {
				foreach ( $words as $w ) {
					$vocab[ $w ] = true;
				}
			}
			foreach ( self::common_words() as $w ) {
				$vocab[ $w ] = true;
			}
			$more = 'doing going coming trying looking having being saying telling asking checking seeing knowing thinking happening emails messages failed failing failures errors bounced rejected refused delivered received arrived arriving sending working going getting receiving problems issues replies settings plugins forms records domains addresses recipients servers changes alerts reports typos mistakes opened clicks resend resent retry retried undo autopilot doctor checked checking learned noticed version privacy password passwords username gmail outlook hotmail office woocommerce receipt receipts invoice invoices contact paused blocked staging suppressed unsubscribe happened happen happening anything something nothing everything else instead blog admin owner client clients member members subscriber subscribers guest guests visitor visitors users account accounts reset link links confirmation confirmations booking bookings appointment appointments enquiry enquiries inquiry inquiries notifications newsletter newsletters campaign bulk marketing transactional welcome registration register signup subscribe comments review reviews updates upgrade backup backups security fixed fixing queue queued pending held hold deferred delayed limit limits quota rate hourly daily monthly average normal usual usually expected busiest quietest worst better worse faster slower took taking secure encrypted encryption certificate expired expiry expire receiver folder tab blacklisted blocklisted listed returned undeliverable seen tracked turn switch disable stopped always manual manually myself itself either neither both via using use used apply applied dismiss ignore later soon urgent quick quickly sure certain maybe probably means because caused codes support gravity ninja fluent wpforms elementor today week month year customer customers order orders shop store website sender inbox junk spam domain address recipient server message mail smtp port host connection connect login sign signin auth';
			foreach ( explode( ' ', $more ) as $w ) {
				$vocab[ $w ] = true;
			}
		}
		return $vocab;
	}

	/**
	 * The known word a typo most likely meant, or '' when unsure.
	 *
	 * Only one slip (two for long words), the same first letter, and only
	 * ever towards a word the engine knows: a real word it does not know is
	 * left alone rather than "corrected" into a different one.
	 *
	 * @param string             $token Token.
	 * @param array<string,bool> $vocab Vocabulary.
	 * @return string
	 */
	public static function correct( string $token, array $vocab ): string {
		$best      = '';
		$best_dist = 99;
		$ties      = 0;
		$allowed   = strlen( $token ) >= 8 ? 2 : 1;
		foreach ( array_keys( $vocab ) as $word ) {
			if ( $word[0] !== $token[0] || abs( strlen( $word ) - strlen( $token ) ) > $allowed || strlen( $word ) < 3 ) {
				continue;
			}
			$d = DFSMTP_Brain_DNS::distance( $token, $word );
			if ( $d < $best_dist ) {
				$best      = $word;
				$best_dist = $d;
				$ties      = 0;
			} elseif ( $d === $best_dist ) {
				++$ties;
			}
		}
		// Two equally close words: guessing would be a coin toss, so do not.
		return ( $best_dist <= $allowed && 0 === $ties ) ? $best : '';
	}

	/**
	 * A light stemmer: plurals and common endings, enough to match ideas.
	 *
	 * @param string $word Word.
	 * @return string
	 */
	public static function stem( string $word ): string {
		$w = strtolower( $word );
		if ( strlen( $w ) <= 3 ) {
			return $w;
		}
		$rules = array(
			'ies'  => 'i',
			'ing'  => '',
			'ings' => '',
			'ed'   => '',
			'es'   => '',
			'ers'  => 'er',
			'ly'   => '',
			's'    => '',
		);
		foreach ( $rules as $end => $repl ) {
			$len = strlen( $end );
			if ( strlen( $w ) > $len + 2 && substr( $w, -$len ) === $end ) {
				if ( 's' === $end && 'ss' === substr( $w, -2 ) ) {
					continue;
				}
				return substr( $w, 0, -$len ) . $repl;
			}
		}
		return $w;
	}
}
