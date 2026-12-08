<?php
/**
 * DadsFam AI for email — "Ask the Brain".
 *
 * Type a question the way you would ask a person ("did Sarah get her
 * receipt?", "why are emails failing?", "what does 535 mean?", "stop
 * emailing bob@example.com") and get a straight answer from your own email
 * log, with the buttons to act on it.
 *
 * How it understands:
 *
 *  - DFSMTP_Brain_Lang reads the question: addresses, order numbers, codes,
 *    dates and names come out first; typing mistakes are forgiven; words
 *    become ideas.
 *  - Every kind of question has a score built from phrases it is usually
 *    asked with, the ideas in it and the things it names. The best score
 *    wins; when nothing scores well enough it says so, offers its best
 *    guesses, and learns from the one you pick.
 *  - It remembers the last thing you asked about for half an hour, so
 *    "and yesterday?", "why?" and "send it again" mean what you mean.
 *
 * A question never changes anything by itself: answers carry buttons, and
 * only a click acts.
 *
 * @package DadsFam_SMTP
 * @since   2.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Understands questions and hands them to the right answer.
 */
final class DFSMTP_Brain_Ask {

	/** Per-user memory of the conversation (user meta). */
	const META_CONTEXT = 'dfsmtp_ask_context';

	/** Phrasings a user has taught (user meta). */
	const META_TAUGHT = 'dfsmtp_ask_taught';

	/** How long a conversation is remembered. */
	const CONTEXT_TTL = 1800;

	/** Phrasings kept per user. */
	const TAUGHT_MAX = 40;

	/** Lowest score that counts as understood. */
	const THRESHOLD = 2.5;

	/**
	 * Answer a question.
	 *
	 * @param string $question As typed.
	 * @param int    $user_id  Who asks (0 = the current user).
	 * @return array Answer: intent, text, tone, cards, actions, suggest, understood.
	 */
	public static function answer( string $question, int $user_id = 0 ): array {
		$user_id  = $user_id > 0 ? $user_id : get_current_user_id();
		$question = trim( $question );
		if ( '' === $question ) {
			$answer = DFSMTP_Brain_Answers::run( 'help', DFSMTP_Brain_Lang::read( '' ), array() );
			unset( $answer['ranked'], $answer['remember'] );
			return $answer;
		}

		$q   = DFSMTP_Brain_Lang::read( $question );
		$ctx = self::context( $user_id );
		$q   = self::lean_on( $q, $ctx );

		$ranked = self::rank( $q, $user_id );
		$intent = (string) key( $ranked );
		$score  = (float) current( $ranked );

		if ( '' !== $q['follow'] && $score < 6 ) {
			$intent = $q['follow'];
		} elseif ( $score < self::THRESHOLD ) {
			$intent = 'unknown';
		}

		$answer = DFSMTP_Brain_Answers::run( $intent, $q, $ctx, $ranked );

		$answer['understood'] = self::understood( $q );
		$answer['asked']      = $q['raw'];
		self::remember( $user_id, $intent, $q, $answer );
		unset( $answer['ranked'], $answer['remember'] );
		return $answer;
	}

	/**
	 * Every kind of question: phrases (regex on the corrected question,
	 * where xemailx stands for an address), ideas, the things it names, and
	 * what counts against it. "ask" is how it is offered as a suggestion.
	 *
	 * @return array<string,array>
	 */
	public static function intents(): array {
		$m = '(?:e-?mails?|mails?|messages?|notifications?)';
		return array(
			'status'        => array(
				'ask'  => __( 'Is my email working?', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\b(?:is|are|r)\s+(?:my |our |the |all |all my |all the )?(?:' . $m . '|smtp|everything|it|things|sending|delivery|email delivery)\s+(?:still |actually |really )?(?:working|ok|okay|fine|alright|all right|healthy|up|running|good|going out|being sent|sending|getting through|arriving|delivered|delivering|going|reaching)\b/' => 6,
					'/\bhow(?: is| are|s)\s+(?:my |our |the )?(?:' . $m . '|smtp|sending|delivery|things|everything|it going)\b/' => 6,
					'/\b(?:any|got)\s+(?:problems?|issues?|trouble|worries)\b/' => 3,
					'/\b(?:email |e-mail |smtp |overall )?(?:health|status)\b/' => 3,
					'/\b(?:everything|all)\s+(?:ok|okay|fine|good|working|alright|well)\b/' => 5,
					'/\bdoes\s+(?:my |the )?(?:' . $m . '|smtp|sending)\s+work\b/' => 6,
					'/^(?:status|health|working|ok)\??$/' => 4,
				),
				'c'    => array(
					'WORK' => 1.5,
					'MAIL' => 0.5,
					'SEND' => 0.5,
				),
				'x'    => array(
					'E:target' => -5,
					'C:COUNT'  => -1.5,
					'C:DNS'    => -3,
					'C:SPAM'   => -3,
					'C:SLOW'   => -2,
					'C:PRO'    => -2,
				),
				'need' => array( 'C:WORK', 'P' ),
			),
			'failures'      => array(
				'ask'  => __( 'Why did emails fail?', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\bwhy\b.*\b(?:fail|failed|failing|fails|bounc\w*|reject\w*|refus\w*|not (?:arriv\w*|deliver\w*|go|going|sent|send\w*|work\w*|receiv\w*|getting)|never)\b/' => 5,
					'/\bwhat\b.*\b(?:failed|went wrong|bounced|is wrong|broke|broken)\b/' => 5,
					'/\b(?:failed|failing|bounced|rejected|undelivered|returned|stuck)\s+' . $m . '\b/' => 5,
					'/\b' . $m . '\s+(?:failed|failing|fail|bounced|bouncing|rejected|not (?:arriving|going|sent|delivered|working|getting))\b/' => 5,
					'/\b(?:show|list|see)\b.*\b(?:fail\w*|errors?|bounc\w*)\b/' => 4,
					'/\b(?:customers?|clients?|people|users?|members?)\b.*\b(?:not|never|didnt|dont|cant)\b.*\b(?:get|getting|receiv\w*|gotten)\b/' => 5,
					'/\berrors?\b/' => 1.5,
				),
				'c'    => array(
					'FAIL' => 2,
					'WHY'  => 1,
					'MAIL' => 0.5,
				),
				'x'    => array(
					'E:target'   => -5,
					'E:codes'    => -4,
					'C:COUNT'    => -1,
					'C:RESEND'   => -4,
					'C:SPAM'     => -2,
					'C:TYPO'     => -3,
					'C:PASSWORD' => -1,
				),
				'need' => array( 'C:FAIL', 'P' ),
			),
			'find'          => array(
				'ask'  => __( 'Did an email reach someone?', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\b(?:did|has|have|was|were|is)\b.*\b(?:xemailx|xdomainx)\b/' => 3,
					'/\b(?:find|search|look ?up|look for|track down|trace|where is|where are)\b/' => 3,
					'/\b(?:did|has|have)\s+\w+\s+(?:get|got|receive|received|gotten|been sent)\b/' => 3,
					'/\b(?:to|for|from)\s+(?:xemailx|xdomainx)\b/' => 2,
					'/\b(?:order|invoice)\s+(?:number |no )?\d+|#\s*\d+/' => 2,
				),
				'c'    => array(
					'SEND' => 1,
					'MAIL' => 0.5,
					'FAIL' => 0.5,
				),
				'e'    => array( 'target' => 4 ),
				'x'    => array(
					'C:COUNT' => -3,
					'C:TEST'  => -4,
					'C:BLOCK' => -2,
					'C:TYPO'  => -3,
					'C:OPEN'  => -2,
				),
				'need' => array( 'E:target' ),
			),
			'count'         => array(
				'ask'  => __( 'How many emails did my site send this week?', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\bhow many\b/'                    => 6,
					'/\bhow much\s+(?:e-?mail|mail)\b/' => 6,
					'/\b(?:number|count|total|amount|volume)\s+of\b/' => 5,
					'/\b(?:stats|statistics|numbers|figures|totals)\b/' => 4,
					'/\b(?:success|failure|delivery|bounce)\s+rate\b/' => 5,
				),
				'c'    => array(
					'COUNT' => 2,
					'SEND'  => 0.5,
					'MAIL'  => 0.5,
				),
				'need' => array( 'C:COUNT', 'P' ),
			),
			'streams'       => array(
				'ask'  => __( 'What does my site send?', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\bwhat\s+(?:does|do|did)\s+(?:my |our |the |this )?(?:site|website|shop|store|wordpress|it|blog)\s+(?:send|email|mail)\b/' => 7,
					'/\b(?:which|what)\s+(?:plugins?|forms?|parts?|things?)\s+(?:send|sends|are sending|email|emails)\b/' => 7,
					'/\bwhat\s+(?:kinds?|types?|sorts?)\s+of\s+' . $m . '\b/' => 7,
					'/\bwho\s+(?:sends|is sending|sent)\b/' => 5,
					'/\bwhere\s+(?:do|does)\s+(?:my |our |the |all )?' . $m . '\s+come\s+from\b/' => 6,
				),
				'c'    => array(
					'PLUGIN' => 0.5,
					'SEND'   => 0.5,
				),
				'x'    => array( 'E:target' => -4 ),
				'need' => array( 'P' ),
			),
			'rhythm'        => array(
				'ask'  => __( 'When does my site send the most email?', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\b(?:busiest|peak|quietest|busy times?|rush hour)\b/' => 6,
					'/\bwhat time\b|\bwhen\s+(?:do|does|is)\b.*\b(?:send|busy|most)\b/' => 5,
					'/\bmost\s+' . $m . '\b/'             => 3,
					'/\b(?:per|a|each)\s+(?:day|hour)\b/' => 2,
				),
				'c'    => array(
					'MOST' => 2,
					'WHEN' => 1,
				),
				'x'    => array( 'E:target' => -3 ),
				'need' => array( 'C:MOST', 'P' ),
			),
			'explain_code'  => array(
				'ask'  => __( 'What does 535 mean?', 'dadsfam-email-smtp' ),
				'p'    => array( '/\b(?:mean|means|meaning|explain|stand for)\b/' => 1 ),
				'e'    => array( 'codes' => 7 ),
				'need' => array( 'E:codes' ),
			),
			'explain_error' => array(
				'ask'  => __( 'What does this error mean?', 'dadsfam-email-smtp' ),
				'p'    => array(),
				'e'    => array( 'errortext' => 8 ),
				'need' => array( 'E:errortext' ),
			),
			'doctor'        => array(
				'ask'  => __( 'Check everything', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\b(?:run|start|do)\s+(?:the |a |another |your )?(?:doctor|check ?up|checkup|scan|diagnos\w*|health ?check|full check|test of everything|examination)\b/' => 7,
					'/\bcheck\s+(?:everything|it all|all of it|my (?:setup|settings|email|mail|smtp|config\w*|site)|the (?:setup|settings|server|connection|config\w*))\b/' => 6,
					'/\b(?:diagnose|troubleshoot)\b/' => 6,
					'/\bdoctor\b/'                    => 5,
				),
				'c'    => array( 'FIX' => 0.5 ),
				'need' => array( 'P' ),
			),
			'fix'           => array(
				'ask'  => __( 'What needs fixing?', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\b(?:fix|repair|sort out|sort it|solve|resolve|heal|mend)\b/' => 5,
					'/\bmake (?:it|my e-?mails?|email|everything|this) work\b/' => 5,
					'/\bwhat\s+(?:needs|should i|do i need to|must i)\s+(?:fixing|fix|do|change)\b/' => 6,
					'/\bfixes\b/' => 4,
				),
				'c'    => array( 'FIX' => 0.5 ),
				'x'    => array(
					'C:DIARY' => -3,
					'C:UNDO'  => -4,
					'E:codes' => -4,
				),
				'need' => array( 'P' ),
			),
			'dns'           => array(
				'ask'  => __( 'Are my SPF, DKIM and DMARC right?', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\b(?:spf|dkim|dmarc|dns|mx|txt records?|dns records?|domain records?)\b/' => 7,
				),
				'c'    => array( 'DNS' => 0.5 ),
				'x'    => array( 'C:SPAM' => -1 ),
				'need' => array( 'P' ),
			),
			'spam'          => array(
				'ask'  => __( 'Why do my emails go to spam?', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\b(?:spam|junk|promotions)\b/' => 7,
					'/\b(?:deliverability|reputation|blacklist\w*|blocklist\w*|black list\w*|block list\w*)\b/' => 6,
					'/\b(?:not|never)\s+(?:in|reach\w*|land\w*|get\w* to)\s+(?:the |their |my )?inbox\w*\b/' => 6,
				),
				'need' => array( 'P' ),
			),
			'test'          => array(
				'ask'  => __( 'Send a test email', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\b(?:send|fire off|shoot)\s+(?:me |us |out )?(?:a |another |one )?test\b/' => 8,
					'/\btest\s+(?:e-?mail|email|message|send|it|mail)\b/' => 7,
					'/\b(?:test|try)\s+(?:sending|it out)\b/' => 6,
					'/^test(?: me| it)?$/' => 5,
				),
				'c'    => array( 'TEST' => 2 ),
				'x'    => array( 'C:COUNT' => -3 ),
				'need' => array( 'C:TEST', 'P' ),
			),
			'resend'        => array(
				'ask'  => __( 'Send the failed emails again', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\b(?:resend|re-send|re send|redeliver|retry|re-try)\b/' => 7,
					'/\bsend\s+(?:it|them|that|those|this|these|the \w+(?: \w+)?|xemailx \w+)\s+(?:again|once more)\b/' => 7,
					'/\btry\s+(?:it |them |that |those |sending |to send )?again\b/' => 6,
				),
				'c'    => array( 'RESEND' => 2 ),
				'need' => array( 'C:RESEND', 'P' ),
			),
			'diary'         => array(
				'ask'  => __( 'What have you changed?', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\bwhat\s+(?:did|have|has)\s+(?:you|the brain|the ai|dadsfam ai|autopilot)\s+(?:do|done|change|changed|fix|fixed|touch|touched|been doing|been up to)\b/' => 8,
					'/\b(?:history|diary|journal|activity)\b/' => 5,
					'/\bwhat changed\b|\bany changes\b|\bchanges (?:you |have you )?made\b/' => 6,
					'/\b(?:did|have) you (?:change|changed|fix|fixed|touch|touched|do|done) (?:anything|something)\b/' => 8,
				),
				'need' => array( 'P' ),
			),
			'undo'          => array(
				'ask'  => __( 'Undo the last change', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\b(?:undo|revert|roll ?back|reverse|put (?:it|that|everything|them|things) back|change (?:it|that) back|go back to (?:how|the way) it was)\b/' => 8,
				),
				'need' => array( 'P' ),
			),
			'autopilot'     => array(
				'ask'  => __( 'Turn Autopilot on', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\bautopilot\b|\bauto-pilot\b/' => 7,
					'/\b(?:fix|do|handle|sort|repair)\s+(?:it|things|them|everything|stuff|problems|issues|this)\s+(?:by )?(?:yourself|automatically|on your own|for me automatically)\b/' => 8,
					'/\bcan you\s+(?:fix|handle|sort)\b.*\b(?:yourself|automatically|on your own)\b/' => 7,
				),
				'x'    => array( 'C:QUIET' => -1 ),
				'need' => array( 'P' ),
			),
			'ask_mode'      => array(
				'ask'  => __( 'Ask me before you change anything', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\bask me (?:first|before)\b/' => 8,
					'/\b(?:do not|dont|never|stop)\s+(?:change|changing|touch|touching|fix|fixing)\s+(?:anything|things|stuff|settings|my settings)\b/' => 8,
				),
				'need' => array( 'P' ),
			),
			'brain_off'     => array(
				'ask'  => __( 'Pause DadsFam AI', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\b(?:pause|stop|switch off|turn off|disable|sleep)\s+(?:the |dadsfam |this )?(?:brain|ai|assistant|dadsfam ai|yourself)\b/' => 9,
				),
				'need' => array( 'P' ),
			),
			'pause_mail'    => array(
				'ask'  => __( 'Stop all email going out', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\b(?:pause|stop|block|halt|hold|freeze|switch off|turn off|disable|kill)\s+(?:all |every |sending |outgoing |the |site |website )*(?:e-?mails?|mail|sending|delivery)\b/' => 7,
					'/\b(?:turn on|switch on|enable|put on)\s+staging(?: mode)?\b/' => 8,
					'/\bstaging mode\b/' => 2,
				),
				'x'    => array(
					'E:emails'    => -8,
					'C:AUTOPILOT' => -2,
				),
				'need' => array( 'P' ),
			),
			'resume_mail'   => array(
				'ask'  => __( 'Start sending email again', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\b(?:resume|unpause|un-pause|unblock|restart|re-enable|turn back on|switch back on)\b.*\b(?:e-?mails?|mail|sending|delivery)\b/' => 8,
					'/\b(?:start|turn on|switch on|enable)\s+(?:sending|e-?mails?|mail|delivery)(?: again)?\b/' => 7,
					'/\b(?:turn off|switch off|disable|leave)\s+staging(?: mode)?\b/' => 8,
					'/\bstaging mode off\b/' => 8,
				),
				'x'    => array( 'E:emails' => -8 ),
				'need' => array( 'P' ),
			),
			'suppress'      => array(
				'ask'  => __( 'Stop emailing an address', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\b(?:stop|never|do not|dont|no more|quit)\s+(?:e-?mail|email|mail|send|sending|contact|contacting|emailing|e-mailing|mailing|writing to)\b.*\bxemailx\b/' => 9,
					'/\b(?:unsubscribe|suppress|block|blacklist|ban|blocklist)\s+xemailx\b/' => 9,
					'/\badd\s+xemailx\s+to\s+(?:the )?(?:suppression|block|blocked|do not send)\b/' => 9,
				),
				'need' => array( 'E:emails' ),
			),
			'unsuppress'    => array(
				'ask'  => __( 'Email an address again', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\b(?:unblock|unsuppress|un-suppress|allow|remove)\s+xemailx\b/' => 9,
					'/\b(?:start|resume)\s+(?:e-?mailing|emailing|sending to|mailing|sending email to)\s+xemailx\b/' => 9,
					'/\bxemailx\b.*\b(?:off|from|out of) (?:the )?suppression\b/' => 9,
				),
				'need' => array( 'E:emails' ),
			),
			'typos'         => array(
				'ask'  => __( 'Are there typing mistakes in addresses?', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\b(?:typos?|misspel\w*|mistyped|spelling|typing mistakes?|wrong(?:ly)? typed|spelt wrong|spelled wrong)\b/' => 8,
				),
				'c'    => array( 'TYPO' => 2 ),
				'need' => array( 'C:TYPO', 'P' ),
			),
			'bounces'       => array(
				'ask'  => __( 'Which addresses do not exist?', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\b(?:addresses?|recipients?|e-?mails?|people|customers)\s+(?:that |who )?(?:do not|dont|does not|doesnt|no longer) exist\b/' => 8,
					'/\b(?:dead|bad|invalid|fake|non-?existent|nonexistent|unknown|wrong)\s+(?:e-?mail )?(?:addresses?|recipients?|users?|mailboxes)\b/' => 8,
					'/\bhard bounces?\b/'     => 7,
					'/\bwho\b.*\bbounc\w*\b/' => 6,
					'/\bbounc\w*\b/'          => 2,
				),
				'need' => array( 'P' ),
			),
			'quiet'         => array(
				'ask'  => __( 'Has my site stopped sending?', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\bstopped\s+(?:sending|working|going out|emailing|arriving|coming)\b/' => 8,
					'/\b(?:no|zero|not any|nothing)\s+(?:e-?mails?|mail|orders?|enquir\w*|messages?|notifications?|receipts?)\s+(?:today|yet|since|lately|recently|for|this|at all|coming|going|sent|came|arrived|have)\b/' => 8,
					'/\bnothing\s+(?:is |has |has been |was )?(?:sent|going out|coming through|arriving|gone out)\b/' => 8,
					'/\b(?:have not|havent|has not|hasnt)\s+(?:had|got|gotten|received|sent)\s+(?:any )?(?:e-?mails?|mail|orders?|enquir\w*)\b/' => 7,
					'/\b(?:quiet|silent|silence)\b/' => 3,
				),
				'need' => array( 'P' ),
			),
			'slow'          => array(
				'ask'  => __( 'Is my mail server slow?', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\b(?:slow|sluggish|speed|how fast|latency|lag\w*)\b/' => 7,
					'/\btak(?:e|es|ing)\s+(?:long|ages|forever|so long|a while)\b/' => 7,
					'/\b(?:delays?|delayed)\b/' => 4,
				),
				'need' => array( 'P' ),
			),
			'settings'      => array(
				'ask'  => __( 'How is my email set up?', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\b(?:my|the|current|our)\s+(?:smtp |email |mail )?(?:settings|setup|set-up|configuration|config|details)\b/' => 5,
					'/\b(?:which|what)\s+(?:smtp |mail |email )?(?:server|host|provider|port|encryption|mailer|service)\b/' => 7,
					'/\bhow\s+(?:am i|is (?:my|the|this) (?:site|email|mail|website))\s+(?:set ?up|connected|configured|sending)\b/' => 7,
				),
				'x'    => array(
					'C:FAIL' => -2,
					'C:DNS'  => -3,
				),
				'need' => array( 'P' ),
			),
			'from'          => array(
				'ask'  => __( 'Which address do my emails come from?', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\bfrom\s+(?:address|name|email|e-mail)\b/' => 8,
					'/\b(?:what|which)\s+(?:address|name|email)\s+(?:do|does|are|is)\s+(?:my |the |our )?(?:e-?mails?|mails?|they|it)\s+(?:come|coming|go out|sent|send|sending)\s+from\b/' => 8,
					'/\bsender\s+(?:address|name|email)\b/' => 8,
					'/\bwho\s+(?:do|does)\s+(?:my |the )?(?:e-?mails?|they)\s+come\s+from\b/' => 7,
				),
				'need' => array( 'P' ),
			),
			'reply_to'      => array(
				'ask'  => __( 'Where do replies go?', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\breply-?to\b/' => 8,
					'/\bwhere\s+do\s+(?:the )?(?:replies|answers|responses)\s+go\b/' => 9,
					'/\bwho\s+gets\s+(?:the )?(?:replies|answers)\b/' => 9,
					'/\breplies\s+(?:go|going|went|end up|are going)\b/' => 8,
					'/\b(?:reply|replies|replying)\b.*\b(?:wrong|office|both|twice|copy|copied)\b/' => 6,
				),
				'c'    => array( 'REPLY' => 2 ),
				'need' => array( 'C:REPLY', 'P' ),
			),
			'password'      => array(
				'ask'  => __( 'My mail server will not accept the password', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\b(?:app password|application password|app-specific password)\b/' => 8,
					'/\b(?:password|credentials|login details|sign-?in details|api key|username)\b.*\b(?:wrong|not (?:working|accepted)|rejected|failed|fail|invalid|incorrect|denied|change|changed|update|new|expired)\b/' => 8,
					'/\b(?:wrong|invalid|incorrect|new|change|changed|update|expired)\s+(?:the |my )?(?:password|credentials|username|api key)\b/' => 8,
					'/\b(?:could not|cant|can not|unable to)\s+(?:authenticate|sign in|log ?in)\b/' => 8,
					'/\b(?:2fa|two-factor|2-step|two step|two-step)\b/' => 7,
				),
				'c'    => array( 'PASSWORD' => 1.5 ),
				'need' => array( 'C:PASSWORD', 'P' ),
			),
			'letter'        => array(
				'ask'  => __( 'Send me a weekly report', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\b(?:weekly|monday|every week|each week|once a week)\s+(?:report|letter|summary|email|e-mail|digest|update|roundup)\b/' => 9,
					'/\b(?:report|summary|digest|letter)\s+(?:every|each|once a)\s+(?:week|monday)\b/' => 9,
					'/\bweekly letter\b/' => 9,
				),
				'c'    => array( 'LETTER' => 1.5 ),
				'need' => array( 'P', 'C:LETTER' ),
			),
			'learned'       => array(
				'ask'  => __( 'What have you learned about my site?', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\bwhat\s+(?:have you|did you|do you)\s+(?:learn|learned|learnt|know|notice|noticed|found|spotted|discover\w*)\b/' => 9,
					'/\bhow well do you know\b/'   => 8,
					'/\btell me about (?:my|our|the) (?:site|email|e-mail|emails)\b/' => 7,
					'/\bwhat(?: is| s)? normal\b/' => 6,
				),
				'need' => array( 'P' ),
			),
			'whats_new'     => array(
				'ask'  => __( 'What is new in this version?', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\bwhat(?: is| s)?\s+new\b/' => 8,
					'/\b(?:changelog|release notes|latest version|which version|what version|current version)\b/' => 8,
				),
				'need' => array( 'P' ),
			),
			'opens'         => array(
				'ask'  => __( 'Did they open it?', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\b(?:did|has|have)\s+(?:they|he|she|it|anyone|xemailx|\w+)\s+(?:open|opened|read|see|seen|click|clicked)\b/' => 8,
					'/\b(?:open|click)\s+(?:rate|rates|tracking)\b/' => 8,
					'/\b(?:opened|opens|clicks|clicked)\b/' => 4,
				),
				'c'    => array( 'OPEN' => 0.5 ),
				'x'    => array( 'C:SETTINGS' => -3 ),
				'need' => array( 'P' ),
			),
			'stream'        => array(
				'ask'  => __( 'Are my order emails going out?', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\b(?:order|orders|receipt|receipts|invoice|invoices|woocommerce|shop|store|checkout|purchase|purchases)\b/' => 3,
					'/\b(?:contact forms?|forms?|enquir\w*|inquir\w*|submissions?|leads?)\b/' => 3,
					'/\b(?:password resets?|reset (?:password )?(?:e-?mails?|links?)|lost password|forgot(?:ten)? password)\b/' => 4,
					'/\b(?:new users?|registrations?|sign-?ups?|welcome e-?mails?|new accounts?)\b/' => 4,
					'/\bcomment(?:s| notifications?| e-?mails?)\b/' => 3,
				),
				'c'    => array(
					'SEND' => 1,
					'WORK' => 1,
					'FAIL' => 0.5,
				),
				'x'    => array(
					'E:target' => -3,
					'C:COUNT'  => -3,
					'C:TEST'   => -2,
					'C:REPLY'  => -3,
				),
				'need' => array( 'P' ),
			),
			'privacy'       => array(
				'ask'  => __( 'Do you send my data anywhere?', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\b(?:openai|chatgpt|chat gpt|gpt|claude|gemini|copilot|llm|large language)\b/' => 9,
					'/\b(?:privacy|private|gdpr|popia)\b/' => 7,
					'/\b(?:send|sends|sending|share|shares|sharing|upload|uploads)\s+(?:my |our |any |the )?(?:data|e-?mails?|information|info|log)\s*(?:anywhere|to|with|outside|away|elsewhere)?\b/' => 7,
					'/\bwhere does (?:my |the |our )?data go\b|\bdoes (?:anything|data|my data) leave\b|\bin the cloud\b/' => 8,
					'/\bhow (?:do you|does (?:this|the brain|the ai|dadsfam ai|it)) work\b/' => 7,
				),
				'need' => array( 'P' ),
			),
			'connection'    => array(
				'ask'  => __( 'Can you reach my mail server?', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\b(?:connect|connection|reach|reachable|talk to|ping)\b.*\b(?:server|smtp|host|provider)\b/' => 7,
					'/\b(?:server|smtp|host|provider)\b.*\b(?:down|up|reachable|online|offline|responding|answering|alive)\b/' => 7,
				),
				'x'    => array( 'C:SLOW' => -3 ),
				'need' => array( 'P' ),
			),
			'pro'           => array(
				'ask'  => __( 'What does PRO add?', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\b(?:dadsfam smtp )?pro\b|\b(?:premium|paid version|upgrade|licen[cs]e)\b/' => 5,
				),
				'need' => array( 'P' ),
			),
			'help'          => array(
				'ask'  => __( 'What can you do?', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/\bwhat\s+(?:can|could)\s+(?:you|i)\s+(?:do|ask|help|say)\b/' => 9,
					'/\bwhat do you do\b|\bwho are you\b|\bwhat are you\b|\bhow (?:do i|can i|to) use (?:you|this|it)\b/' => 9,
					'/^(?:help|help me|options|menu|commands|examples)$/' => 9,
				),
				'need' => array( 'P' ),
			),
			'hello'         => array(
				'ask'  => __( 'Hello', 'dadsfam-email-smtp' ),
				'p'    => array(
					'/^(?:hi|hey|hello|howzit|yo|hiya|heya|good (?:morning|afternoon|evening|day)|morning|afternoon|evening|sawubona|molo|dumela|hallo|goeie more|greetings)(?: there| dadsfam(?: ai)?| brain| ai| bud| buddy| friend)?$/' => 10,
					'/^(?:thanks|thank you|thank you very much|thanks a lot|many thanks|thx|ty|cheers|shot|lekker|awesome|great|nice|perfect|cool|ok|okay|ok thanks|okay thanks|great thanks|brilliant|dankie|baie dankie|ngiyabonga|sharp|sweet|got it|noted|legend|you are a legend|well done|good job|nice one)(?: \w+)?$/' => 10,
				),
				'need' => array( 'P' ),
			),
		);
	}

	/**
	 * Score every kind of question, best first.
	 *
	 * @param array $q       Read question.
	 * @param int   $user_id User.
	 * @return array<string,float>
	 */
	public static function rank( array $q, int $user_id = 0 ): array {
		$text   = (string) $q['text'];
		$ent    = (array) $q['entities'];
		$target = ! empty( $ent['emails'] ) || ! empty( $ent['domains'] ) || ! empty( $ent['orders'] ) || ! empty( $ent['names'] ) || ! empty( $ent['quoted'] );
		$feat   = array(
			'E:target'    => $target,
			'E:emails'    => ! empty( $ent['emails'] ),
			'E:codes'     => ! empty( $ent['codes'] ),
			'E:orders'    => ! empty( $ent['orders'] ),
			'E:errortext' => self::looks_like_error( (string) $q['raw'] ),
		);
		foreach ( array_keys( DFSMTP_Brain_Lang::concepts() ) as $concept ) {
			$feat[ 'C:' . $concept ] = isset( $q['concepts'][ $concept ] );
		}

		$taught = self::taught_intent( $q, $user_id );
		$scores = array();
		foreach ( self::intents() as $id => $def ) {
			$score  = 0.0;
			$phrase = false;
			foreach ( (array) ( $def['p'] ?? array() ) as $re => $w ) {
				if ( preg_match( $re, $text ) ) {
					$score += $w;
					$phrase = true;
				}
			}
			foreach ( (array) ( $def['c'] ?? array() ) as $concept => $w ) {
				if ( ! empty( $feat[ 'C:' . $concept ] ) ) {
					$score += $w;
				}
			}
			foreach ( (array) ( $def['e'] ?? array() ) as $key => $w ) {
				if ( ! empty( $feat[ 'E:' . $key ] ) ) {
					$score += $w;
				}
			}
			$met = false;
			foreach ( (array) ( $def['need'] ?? array() ) as $need ) {
				if ( ( 'P' === $need && $phrase ) || ! empty( $feat[ $need ] ) ) {
					$met = true;
					break;
				}
			}
			if ( ! $met && $id !== $taught ) {
				$scores[ $id ] = 0.0;
				continue;
			}
			foreach ( (array) ( $def['x'] ?? array() ) as $key => $w ) {
				if ( ! empty( $feat[ $key ] ) ) {
					$score += $w;
				}
			}
			if ( $id === $taught ) {
				$score += 7;
			}
			$scores[ $id ] = round( $score, 2 );
		}

		// A pasted error explains itself, whatever words it happens to contain.
		if ( $feat['E:errortext'] ) {
			$scores['explain_error'] = max( $scores['explain_error'] ?? 0, 9.5 );
		}

		arsort( $scores );
		return $scores;
	}

	/**
	 * Whether text looks like an error copied from a mail server or a log.
	 *
	 * @param string $raw Text.
	 * @return bool
	 */
	public static function looks_like_error( string $raw ): bool {
		$low = strtolower( $raw );
		// Words only a mail server or mailer says.
		if ( preg_match( '/smtp (?:error|code)|could not (?:authenticate|connect|instantiate)|connect\(\)|rcpt to|mail from|data not accepted|authentication (?:failed|unsuccessful|credentials invalid|required)|username and password not accepted|connection (?:refused|timed out|reset)|ssl operation failed|certificate verify|invalid address|mailbox (?:unavailable|full|not found)|user unknown|no such user|relay (?:access )?denied|getaddrinfo|recipient address rejected|sender address rejected|message rejected|too many (?:connections|recipients|messages)|quota exceeded|over quota|greylist\w*|\[(?:bl|bs|ts)\d+\]/', $low ) ) {
			return true;
		}
		// Codes alone: a pasted server line ("550 5.1.1 The account does not
		// exist"), not "what does 535 mean?".
		return (bool) preg_match( '/\b[245]\d\d[ \-][245]\.\d\.\d{1,3}\b|\b[245]\.\d\.\d{1,3}\b/', $low )
			&& str_word_count( $low ) >= 6
			&& ! preg_match( '/\b(?:mean|means|meaning|explain|stand for)\b/', $low );
	}

	// ── Conversation memory ──────────────────────────────────────────────────

	/**
	 * What this user asked about last, if recent.
	 *
	 * @param int $user_id User.
	 * @return array
	 */
	public static function context( int $user_id ): array {
		if ( $user_id <= 0 ) {
			return array();
		}
		$ctx = get_user_meta( $user_id, self::META_CONTEXT, true );
		if ( ! is_array( $ctx ) || empty( $ctx['at'] ) || ( time() - (int) $ctx['at'] ) > self::CONTEXT_TTL ) {
			return array();
		}
		return $ctx;
	}

	/**
	 * Remember this exchange for follow-ups.
	 *
	 * @param int    $user_id User.
	 * @param string $intent  Intent answered.
	 * @param array  $q       Question.
	 * @param array  $answer  Answer.
	 */
	private static function remember( int $user_id, string $intent, array $q, array $answer ): void {
		if ( $user_id <= 0 ) {
			return;
		}
		$keep = (array) ( $answer['remember'] ?? array() );
		$ctx  = array(
			'at'       => time(),
			'intent'   => $intent,
			'question' => mb_substr( (string) $q['raw'], 0, 200 ),
			'entities' => array_intersect_key( (array) $q['entities'], array_flip( array( 'emails', 'domains', 'orders', 'names', 'quoted', 'range' ) ) ),
			'ids'      => array_slice( array_map( 'intval', (array) ( $keep['ids'] ?? array() ) ), 0, 50 ),
			'failed'   => array_slice( array_map( 'intval', (array) ( $keep['failed'] ?? array() ) ), 0, 50 ),
			'entry'    => (int) ( $keep['entry'] ?? 0 ),
			'stream'   => (string) ( $keep['stream'] ?? '' ),
			'guesses'  => 'unknown' === $intent ? array_keys( array_slice( (array) ( $answer['ranked'] ?? array() ), 0, 4, true ) ) : array(),
		);
		update_user_meta( $user_id, self::META_CONTEXT, $ctx );
	}

	/**
	 * Forget the conversation (the screen's "Start over").
	 *
	 * @param int $user_id User.
	 */
	public static function forget_context( int $user_id ): void {
		delete_user_meta( $user_id, self::META_CONTEXT );
	}

	/**
	 * Lean on the last exchange when the question does: "and yesterday?",
	 * "what about bob@example.com?", "why?", "send it again".
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array Question with follow (intent to reuse, or '') and ref (log ids it points at).
	 */
	private static function lean_on( array $q, array $ctx ): array {
		$q['follow']     = '';
		$q['ref']        = array();
		$q['ref_failed'] = array();
		if ( empty( $ctx ) ) {
			return $q;
		}
		$text   = ' ' . $q['text'] . ' ';
		$ent    = (array) $q['entities'];
		$own    = ! empty( $ent['emails'] ) || ! empty( $ent['domains'] ) || ! empty( $ent['orders'] ) || ! empty( $ent['names'] ) || ! empty( $ent['quoted'] ) || ! empty( $ent['codes'] );
		$tokens = count( $q['tokens'] );
		$points = (bool) preg_match( '/\b(?:it|them|that|those|this|these|they|that one|this one|the same|him|her)\b/', $text );

		if ( $points && ! $own ) {
			$q['ref']        = (array) ( $ctx['ids'] ?? array() );
			$q['ref_failed'] = (array) ( $ctx['failed'] ?? array() );
		}

		// "why?" / "why did it fail?" after something that failed.
		if ( ! $own && $tokens <= 6 && preg_match( '/^\s*(?:but |and |so )?why\b/', $text ) && ! empty( $ctx['failed'] ) ) {
			$q['follow']     = 'why_failed';
			$q['ref_failed'] = (array) $ctx['failed'];
			return $q;
		}

		// Short questions that only add a time, an address or "what about".
		$intent = (string) ( $ctx['intent'] ?? '' );
		$reuse  = in_array( $intent, array( 'find', 'count', 'failures', 'stream', 'rhythm', 'streams', 'bounces', 'typos', 'opens' ), true );
		if ( $reuse && $tokens <= 6 ) {
			$only_time  = null !== $ent['range'] && ! preg_match( '/\b(?:how|why|what|which|send|resend|test|fix|undo|stop|pause)\b/', $text );
			$what_about = (bool) preg_match( '/^\s*(?:and|what about|how about|and what about|also|same for|now)\b/', $text );
			if ( $only_time || ( $what_about && ( $own || null !== $ent['range'] ) ) ) {
				$q['follow'] = $intent;
				// Keep what was asked about unless this question names something new.
				if ( ! $own ) {
					foreach ( array( 'emails', 'domains', 'orders', 'names', 'quoted' ) as $key ) {
						$q['entities'][ $key ] = (array) ( $ctx['entities'][ $key ] ?? array() );
					}
				}
				if ( null === $ent['range'] && ! empty( $ctx['entities']['range'] ) ) {
					$q['entities']['range'] = $ctx['entities']['range'];
				}
			}
		}
		return $q;
	}

	// ── Learning phrasings ───────────────────────────────────────────────────

	/**
	 * Words that carry no meaning for matching phrasings.
	 *
	 * @return string[]
	 */
	private static function stopwords(): array {
		return array( 'the', 'a', 'an', 'is', 'are', 'was', 'were', 'be', 'to', 'of', 'in', 'on', 'at', 'for', 'my', 'our', 'me', 'i', 'you', 'your', 'it', 'its', 'this', 'that', 'do', 'does', 'did', 'can', 'could', 'would', 'please', 'and', 'or', 'with', 'about', 'any', 'some', 'so', 'just', 'there', 'here', 'have', 'has', 'what', 'which' );
	}

	/**
	 * The meaningful stems of a question.
	 *
	 * @param array $q Question.
	 * @return string[]
	 */
	private static function key_stems( array $q ): array {
		$stop = self::stopwords();
		$out  = array();
		foreach ( (array) $q['stems'] as $st ) {
			if ( '' !== $st && ! in_array( $st, $stop, true ) && ! ctype_digit( $st ) ) {
				$out[] = $st;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * An intent you taught for a question like this one, or ''.
	 *
	 * @param array $q       Question.
	 * @param int   $user_id User.
	 * @return string
	 */
	private static function taught_intent( array $q, int $user_id ): string {
		if ( $user_id <= 0 ) {
			return '';
		}
		$mine = self::key_stems( $q );
		if ( count( $mine ) < 1 ) {
			return '';
		}
		$best  = '';
		$score = 0.0;
		foreach ( self::taught( $user_id ) as $t ) {
			$theirs = (array) ( $t['stems'] ?? array() );
			$union  = count( array_unique( array_merge( $mine, $theirs ) ) );
			if ( 0 === $union ) {
				continue;
			}
			$j = count( array_intersect( $mine, $theirs ) ) / $union;
			if ( $j > $score ) {
				$score = $j;
				$best  = (string) $t['intent'];
			}
		}
		return $score >= 0.7 ? $best : '';
	}

	/**
	 * Teach: this question meant that intent.
	 *
	 * @param string $question Question as typed.
	 * @param string $intent   Intent it meant.
	 * @param int    $user_id  User.
	 * @return bool
	 */
	public static function teach( string $question, string $intent, int $user_id = 0 ): bool {
		$user_id = $user_id > 0 ? $user_id : get_current_user_id();
		if ( $user_id <= 0 || ! isset( self::intents()[ $intent ] ) || in_array( $intent, array( 'hello', 'unknown' ), true ) ) {
			return false;
		}
		$q     = DFSMTP_Brain_Lang::read( $question );
		$stems = self::key_stems( $q );
		if ( empty( $stems ) ) {
			return false;
		}
		$list   = array_values(
			array_filter(
				self::taught( $user_id ),
				static fn( $t ) => (array) ( $t['stems'] ?? array() ) !== $stems
			)
		);
		$list[] = array(
			'key'      => substr( md5( implode( ' ', $stems ) ), 0, 10 ),
			'question' => mb_substr( (string) $q['raw'], 0, 160 ),
			'stems'    => $stems,
			'intent'   => $intent,
			'at'       => time(),
		);
		update_user_meta( $user_id, self::META_TAUGHT, array_slice( $list, -self::TAUGHT_MAX ) );
		return true;
	}

	/**
	 * Phrasings this user has taught.
	 *
	 * @param int $user_id User.
	 * @return array[]
	 */
	public static function taught( int $user_id ): array {
		$list = get_user_meta( $user_id, self::META_TAUGHT, true );
		return is_array( $list ) ? array_values( $list ) : array();
	}

	/**
	 * Forget one taught phrasing.
	 *
	 * @param string $key     Phrasing key.
	 * @param int    $user_id User.
	 * @return bool
	 */
	public static function unteach( string $key, int $user_id = 0 ): bool {
		$user_id = $user_id > 0 ? $user_id : get_current_user_id();
		$list    = self::taught( $user_id );
		$keep    = array_values( array_filter( $list, static fn( $t ) => ( $t['key'] ?? '' ) !== $key ) );
		if ( count( $keep ) === count( $list ) ) {
			return false;
		}
		update_user_meta( $user_id, self::META_TAUGHT, $keep );
		return true;
	}

	/**
	 * What was read from the question, for the "I read this as" line.
	 *
	 * @param array $q Question.
	 * @return array
	 */
	private static function understood( array $q ): array {
		$out = array();
		foreach ( (array) $q['corrected'] as $from => $to ) {
			$out['corrected'][] = array( $from, $to );
		}
		if ( ! empty( $q['entities']['range']['label'] ) ) {
			$out['range'] = (string) $q['entities']['range']['label'];
		}
		return $out;
	}

	/**
	 * Questions to start with, chosen from what is going on.
	 *
	 * @return array[] Each: q (question), intent.
	 */
	public static function starters(): array {
		$status = DFSMTP_Brain::status();
		$pulse  = DFSMTP_Brain_Pulse::snapshot();
		$out    = array();
		$add    = static function ( string $intent, string $q = '' ) use ( &$out ) {
			$def   = self::intents()[ $intent ] ?? null;
			$out[] = array(
				'q'      => '' !== $q ? $q : (string) ( $def['ask'] ?? '' ),
				'intent' => $intent,
			);
		};
		if ( 'good' !== $status['state'] ) {
			$add( 'failures' );
			$add( 'fix' );
		} else {
			$add( 'status' );
		}
		$wc = false;
		foreach ( (array) ( $pulse['streams'] ?? array() ) as $st ) {
			if ( 0 === strpos( (string) $st['key'], 'wc:' ) ) {
				$wc = true;
			}
		}
		if ( $wc ) {
			$add( 'stream' );
		} else {
			$add( 'streams' );
		}
		$add( 'spam' );
		$add( 'count' );
		$last = (array) ( $pulse['last'] ?? array() );
		$to   = ! empty( $last['to'] ) ? DFSMTP_Mailer::split_addresses( (string) $last['to'] ) : array();
		if ( ! empty( $to[0][0] ) && is_email( $to[0][0] ) ) {
			/* translators: %s: email address. */
			$add( 'find', sprintf( __( 'Did %s get the last email?', 'dadsfam-email-smtp' ), strtolower( (string) $to[0][0] ) ) );
		}
		$add( 'explain_code' );
		$add( 'learned' );
		return array_slice( $out, 0, 7 );
	}
}
