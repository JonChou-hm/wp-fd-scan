<?php
/**
 * RFC 4180 compliant CSV reader (Free).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UMEF_CsvReader {

	const FIELD_START     = 0;
	const UNQUOTED_FIELD  = 1;
	const QUOTED_FIELD    = 2;
	const FOUND_QUOTE     = 3;
	const FOUND_CR_Q      = 4;
	const FOUND_CR        = 5;

	/** @var resource */
	private $file;

	/** @var string */
	private $sep;

	/** @var bool */
	private $eof;

	/** @var string|false */
	private $nc;

	/**
	 * @param resource $file_handle
	 * @param string   $sep
	 * @param string   $skip
	 */
	public function __construct( $file_handle, $sep = ',', $skip = '' ) {
		$this->file = $file_handle;
		$this->sep  = $sep;
		$this->nc   = fgetc( $this->file );
		for ( $i = 0; $i < strlen( $skip ); $i++ ) {
			if ( $this->nc !== $skip[ $i ] ) {
				break;
			}
			$this->nc = fgetc( $this->file );
		}
		$this->eof = ( $this->nc === false );
	}

	/**
	 * @return string|false
	 */
	private function next_char() {
		$c         = $this->nc;
		$this->nc  = fgetc( $this->file );
		$this->eof = ( $this->nc === false );
		return $c;
	}

	/**
	 * @return array<int, string>|null
	 */
	public function get_row() {
		if ( $this->eof ) {
			return null;
		}

		$row   = [];
		$field = '';
		$state = self::FIELD_START;

		while ( true ) {
			$char = $this->next_char();

			if ( $state === self::QUOTED_FIELD ) {
				if ( $char === false ) {
					$row[] = $field;
					return $row;
				}
			} elseif ( $char === false || $char === "\n" ) {
				$row[] = $field;
				return $row;
			} elseif ( $char === "\r" ) {
				$state = ( $state === self::FOUND_QUOTE ) ? self::FOUND_CR_Q : self::FOUND_CR;
				continue;
			} elseif (
				$char === $this->sep
				&& in_array( $state, [ self::FIELD_START, self::FOUND_QUOTE, self::UNQUOTED_FIELD ], true )
			) {
				$row[] = $field;
				$field = '';
				$state = self::FIELD_START;
				continue;
			}

			switch ( $state ) {
				case self::FIELD_START:
					if ( $char === '"' ) {
						$state = self::QUOTED_FIELD;
					} else {
						$state = self::UNQUOTED_FIELD;
						$field .= $char;
					}
					break;

				case self::QUOTED_FIELD:
					if ( $char === '"' ) {
						$state = self::FOUND_QUOTE;
					} else {
						$field .= $char;
					}
					break;

				case self::UNQUOTED_FIELD:
					$field .= $char;
					break;

				case self::FOUND_QUOTE:
					$field .= $char;
					$state  = self::QUOTED_FIELD;
					break;

				case self::FOUND_CR:
					$field .= "\r" . $char;
					$state  = self::UNQUOTED_FIELD;
					break;

				case self::FOUND_CR_Q:
					$field .= "\r" . $char;
					$state  = self::QUOTED_FIELD;
					break;
			}
		}
	}
}
