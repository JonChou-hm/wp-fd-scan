<?php

defined('ABSPATH') || exit;

/**
 * Interrompe l'esecuzione corrente senza terminare il processo (sostituisce exit() della 2.x).
 * Il codice e' quello HTTP quando l'interruzione dipende da una risposta di Cassa in Cloud (429 compreso).
 */
class CassaSync_Stop extends RuntimeException
{
}
