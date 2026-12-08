<?php
namespace AcademyChatgpt\Platforms\Chatgpt\Messages;

use AcademyChatgpt\Platforms\Chatgpt\Messages\Abstracts\Message;
if ( ! defined( 'ABSPATH' ) ) {
	exit();
}
class UserMessage extends Message {
	protected string $role = 'user';
	// Keep the user's line breaks and tags: they carry the structure they asked for.
	protected array $types = [
		'prompt' => 'prompt',
	];
	protected string $content = '
		{prompt}
	';
}
