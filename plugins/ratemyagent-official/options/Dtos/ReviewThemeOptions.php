<?php

namespace Rma\Options\Dtos;

use Rma\Helpers\ThemeConstants;

class ReviewThemeOptions {
	public string $bg;
	public string $pagination;
	public string $star;
	public string $text_primary;
	public string $text_secondary;

	public function __construct( ?array $vars = null ) {
		$this->star           = $vars['star'] ?? ThemeConstants::DEFAULT_STAR_COLOR;
		$this->text_primary   = $vars['text_primary'] ?? ThemeConstants::DEFAULT_TEXT_PRIMARY;
		$this->text_secondary = $vars['text_secondary'] ?? ThemeConstants::DEFAULT_TEXT_SECONDARY;
		$this->bg             = $vars['bg'] ?? ThemeConstants::DEFAULT_BACKGROUND;
		$this->pagination     = $vars['pagination'] ?? ThemeConstants::DEFAULT_PAGINATION;
	}

	public function __toString() {
		return json_encode( $this );
	}
}
