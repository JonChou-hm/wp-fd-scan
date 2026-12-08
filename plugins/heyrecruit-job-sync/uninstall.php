<?php
defined('WP_UNINSTALL_PLUGIN') || exit;

// WordPress laedt beim Deinstallieren nur diese Datei, nicht das Plugin - die
// Namen stehen deshalb hier ausgeschrieben und nicht ueber die Konstanten der
// Klassen. Beide Seiten pinnt tests/JobSync/LifecycleTest.php.

// Der Cron-Eintrag steht in der cron-Option von WordPress, nicht in unseren.
// Ohne diese Zeile bliebe er stehen und feuerte gegen einen Hook, den niemand
// mehr registriert.
wp_clear_scheduled_hook('heyrecruit_sync_jobs');

// SyncLock bleibt nur stehen, wenn ein Lauf abgebrochen ist, ohne die Sperre
// freizugeben.
foreach (['SyncQueue', 'SyncStatus', 'SyncOrganization', 'SyncRewriteVersion', 'SyncLock'] as $heyrecruitJobSyncOption) {
    delete_option('heyrecruit' . $heyrecruitJobSyncOption);
}

// Die Beitraege im Post Type bleiben absichtlich stehen: ein Deinstallieren
// darf keine Inhalte loeschen, und wer die Erweiterung neu einrichtet, findet
// seine Stellen wieder - der Sync ordnet sie ueber die Job-Id wieder zu.
