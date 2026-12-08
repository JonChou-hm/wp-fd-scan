<?php
/**
 * The feed could not be read as a calendar.
 *
 * @package GruVer\Calendar
 */

namespace GruVer\Calendar\Ics;

/**
 * Thrown by the parser; the last good copy of the feed stays in place.
 */
final class ParseException extends \RuntimeException {
}
