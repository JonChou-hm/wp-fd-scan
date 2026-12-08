<?php
// Entfernt alle Optionen des Plugins beim Löschen über das WordPress-Backend.
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}
array_map('delete_option', ['sraf_token', 'sraf_konto', 'sraf_frist', 'sraf_protokoll']);
array_map('delete_transient', ['sraf_konto_name', 'sraf_testfehler']);
