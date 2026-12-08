<?php
// admin/reservierungen-liste.php
// Direkten Zugriff verhindern
if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template-lokale Variablen

// Script wird bereits im admin_enqueue_scripts Hook geladen (mobile-refuel-tischreservierungen.php)
// Hier nur sicherstellen, dass es enqueued ist
if (!wp_script_is('mrtr-reservierungen-liste-script', 'enqueued')) {
    wp_enqueue_script('mrtr-reservierungen-liste-script');
}

if (!function_exists('mrtr_translate_status')) {
/**
 * Übersetzt einen Status-String für die Anzeige
 */
function mrtr_translate_status($status) {
    $status_map = [
        'AUSSTEHEND' => esc_html__('Pending', 'mobile-refuel-table-reservation'),
        'BESTÄTIGT' => esc_html__('Confirmed', 'mobile-refuel-table-reservation'),
        'ABGELEHNT' => esc_html__('Declined', 'mobile-refuel-table-reservation'),
        'STORNIERT' => esc_html__('Cancelled', 'mobile-refuel-table-reservation'),
    ];
    
    return $status_map[$status] ?? esc_html($status);
}
}

// Zeitraum-Grenzen für Filter-Erkennung und Datenbankabfrage
$mrtr_now_ts     = current_time('timestamp');
$mrtr_heute_sql  = current_time('Y-m-d');
$mrtr_woche_ende = wp_date('Y-m-d', strtotime('sunday this week', $mrtr_now_ts));

// Optional angeforderte Reservierung für Auto-Open-Modal (Deep-Link / Dashboard)
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET parameter for modal deep-link only
$mrtr_open_modal_id  = isset($_GET['open_modal']) ? intval($_GET['open_modal']) : 0;
$mrtr_open_modal_res = ($mrtr_open_modal_id > 0 && method_exists($this, 'reservierung_holen'))
    ? $this->reservierung_holen($mrtr_open_modal_id)
    : null;

// Filter-Parameter (ohne expliziten Filter bei open_modal automatisch anhand Status/Datum wählen)
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET parameter for filtering only
$mrtr_raw_filter = isset($_GET['filter']) ? sanitize_text_field(wp_unslash($_GET['filter'])) : '';
if ($mrtr_raw_filter !== '') {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
    $filter = $mrtr_raw_filter;
} elseif ($mrtr_open_modal_res) {
    if (in_array($mrtr_open_modal_res->status, ['STORNIERT', 'ABGELEHNT'], true)) {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
        $filter = 'storniert';
    } elseif ($mrtr_open_modal_res->datum === $mrtr_heute_sql) {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
        $filter = 'heute';
    } elseif ($mrtr_open_modal_res->datum > $mrtr_heute_sql && $mrtr_open_modal_res->datum <= $mrtr_woche_ende) {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
        $filter = 'woche';
    } elseif ($mrtr_open_modal_res->datum > $mrtr_woche_ende) {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
        $filter = 'naechste_woche';
    } else {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
        $filter = 'vergangene';
    }
} else {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
    $filter = 'heute';
}

// Aktuelle Parameter
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound,WordPress.Security.NonceVerification.Recommended -- GET parameter for pagination only
$current_page = isset($_GET['seite_nr']) ? max(1, intval($_GET['seite_nr'])) : 1;
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound,WordPress.Security.NonceVerification.Recommended -- GET parameter for per page setting
$per_page = isset($_GET['per_page']) ? max(10, min(100, intval($_GET['per_page']))) : 20;
// Validiere gegen erlaubte Werte
$mrtr_allowed_per_page = [10, 20, 40, 50, 100];
if (!in_array($per_page, $mrtr_allowed_per_page, true)) {
    $per_page = 20;
}
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
$offset = ($current_page - 1) * $per_page;

// Sortierung
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
$valid_orders = ['id', 'name', 'datum', 'uhrzeit', 'personen', 'status', 'erstellungsdatum']; // 'erstellungsdatum' hinzugefügt
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET parameter for sorting only, validated against whitelist
$order = isset($_GET['order']) && in_array(sanitize_text_field(wp_unslash($_GET['order'])), $valid_orders, true) ? sanitize_text_field(wp_unslash($_GET['order'])) : 'datum';
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound,WordPress.Security.NonceVerification.Recommended -- GET parameter for sorting direction only, validated
$direction = isset($_GET['direction']) && strtoupper(sanitize_text_field(wp_unslash($_GET['direction']))) === 'DESC' ? 'DESC' : 'ASC';


// Filter-Bedingungen für die Datenbankabfrage
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Local variable for filter condition
$mrtr_cond_heute          = "datum = '{$mrtr_heute_sql}' AND status NOT IN ('STORNIERT', 'ABGELEHNT')";
$mrtr_cond_woche          = "datum > '{$mrtr_heute_sql}' AND datum <= '{$mrtr_woche_ende}' AND status NOT IN ('STORNIERT', 'ABGELEHNT')";
$mrtr_cond_naechste_woche = "datum > '{$mrtr_woche_ende}' AND status NOT IN ('STORNIERT', 'ABGELEHNT')";

$filter_condition = '';
switch ($filter) {
    case 'heute':
        $filter_condition = $mrtr_cond_heute;
        break;
    case 'woche':
        $filter_condition = $mrtr_cond_woche;
        break;
    case 'naechste_woche':
        $filter_condition = $mrtr_cond_naechste_woche;
        break;
    case 'vergangene':
        $filter_condition = "(datum < CURDATE()) OR (datum = CURDATE() AND uhrzeit < CURTIME())";
        break;
    case 'ausstehend':
        $filter_condition = "status = 'AUSSTEHEND'";
        break;
    case 'storniert':
        $filter_condition = "status IN ('STORNIERT', 'ABGELEHNT')";
        break;
    default:
        $filter = 'alle';
        $filter_condition = '1=1'; // Alle anzeigen
}

// Daten abrufen mit Filter
// $this ist hier die Instanz von MRTR_DB_Reservierungen
$reservierungen = $this->alle_reservierungen_holen($per_page, $offset, $order, $direction, $filter_condition);
$total_items = $this->reservierungen_zaehlen($filter_condition);
$total_pages = ceil($total_items / $per_page);

// Nachrichten
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
$messages = [
    'geloescht' => esc_html__('Reservation successfully deleted.', 'mobile-refuel-table-reservation'),
    'aktualisiert' => esc_html__('Reservation successfully updated.', 'mobile-refuel-table-reservation'),
    'bestaetigt' => esc_html__('Reservation has been confirmed.', 'mobile-refuel-table-reservation'),
    'abgelehnt' => esc_html__('Reservation has been declined.', 'mobile-refuel-table-reservation'),
    'ausstehend' => esc_html__('Only pending reservations are displayed.', 'mobile-refuel-table-reservation')
];

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET parameter for display message only
if (isset($_GET['nachricht'])) {
    // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Local variable
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET parameter for display message only, sanitized
    $nachricht_key = sanitize_text_field(wp_unslash($_GET['nachricht']));
    if (isset($messages[$nachricht_key])) {
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($messages[$nachricht_key]) . '</p></div>';
    }
    // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
}

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
$base_url = admin_url('admin.php?page=db-reservierungen');

// Export URL & Nonce
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
$export_nonce = wp_create_nonce('export_reservierungen_csv_nonce');
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
$export_url = add_query_arg([
    'action'    => 'export_csv',
    'filter'    => $filter,
    'order'     => $order,
    'direction' => $direction,
    'nonce'     => $export_nonce,
], $base_url);
?>

<div class="wrap mrtr-admin-wrap">
    <h1 class="wp-heading-inline"><?php esc_html_e('Reservations Overview', 'mobile-refuel-table-reservation'); ?></h1>
    <hr class="wp-header-end">
    
    <!-- Action Buttons Container -->
    <div class="view-toggle-container">
        <a href="<?php echo esc_url(admin_url('admin.php?page=db-reservierungen-neu')); ?>" class="page-title-action"><?php esc_html_e('Add New', 'mobile-refuel-table-reservation'); ?></a>
        <button type="button" id="toggle-view-btn" class="button button-secondary">
            <span class="dashicons dashicons-grid-view"></span>
            <span id="toggle-view-text"><?php esc_html_e('Table View', 'mobile-refuel-table-reservation'); ?></span>
        </button>
    </div>
	
	<!-- Main Content Card Container -->
	<div class="mrtr-reservierungen-content-container">
		<!-- Status-Legende -->
		<div class="status-legend-container">
		<div class="status-legend">
			<span class="status-legend-title"><?php esc_html_e('Status Legend:', 'mobile-refuel-table-reservation'); ?></span>
			<div class="status-legend-items">
				<div class="status-legend-item">
					<span class="status-legend-color status-bestätigt"></span>
					<span class="status-legend-text"><?php esc_html_e('Confirmed', 'mobile-refuel-table-reservation'); ?></span>
				</div>
				<div class="status-legend-item">
					<span class="status-legend-color status-ausstehend"></span>
					<span class="status-legend-text"><?php esc_html_e('Pending', 'mobile-refuel-table-reservation'); ?></span>
				</div>
				<div class="status-legend-item">
					<span class="status-legend-color status-abgelehnt"></span>
					<span class="status-legend-text"><?php esc_html_e('Cancelled/Rejected', 'mobile-refuel-table-reservation'); ?></span>
				</div>
			</div>
			<div class="status-legend-hint">
				<span class="dashicons dashicons-info"></span>
				<span><?php esc_html_e('Click on a reservation to view details', 'mobile-refuel-table-reservation'); ?></span>
			</div>
		</div>
	</div>

	<div class="mobile-view-toggle-row">
		<a href="<?php echo esc_url(admin_url('admin.php?page=db-reservierungen-neu')); ?>" class="mobile-add-new-btn">
			<span class="dashicons dashicons-plus-alt" style="vertical-align: middle; margin-right: 3px;"></span>
			<?php esc_html_e('Add New', 'mobile-refuel-table-reservation'); ?>
		</a>
	</div>

	<div class="filter-toggle-container">
		<button type="button" class="filter-toggle-button">
			<span class="dashicons dashicons-filter"></span>
			<span class="filter-toggle-text"><?php esc_html_e('Show filters', 'mobile-refuel-table-reservation'); ?></span>
		</button>
	</div>

    <div class="reservierungen-filter-container">
    <div class="filter-options">
	<ul class="filter-links">
    <li>
        <a href="<?php echo esc_url(add_query_arg(['filter' => 'heute', 'per_page' => $per_page], remove_query_arg('seite_nr', $base_url))); ?>" 
           class="filter-button <?php echo esc_attr( $filter === 'heute' ? 'current-filter' : '' ); ?>">
            <?php esc_html_e('Today', 'mobile-refuel-table-reservation'); ?>
            <span class="count">(<?php echo esc_html($this->reservierungen_zaehlen($mrtr_cond_heute)); ?>)</span>
        </a>
    </li>
    <li>
        <a href="<?php echo esc_url(add_query_arg(['filter' => 'woche', 'per_page' => $per_page], remove_query_arg('seite_nr', $base_url))); ?>" 
           class="filter-button filter-button--stacked <?php echo esc_attr( $filter === 'woche' ? 'current-filter' : '' ); ?>">
            <span class="mrtr-filter-top">
                <span class="mrtr-filter-main"><?php esc_html_e('Tomorrow', 'mobile-refuel-table-reservation'); ?></span>
                <span class="count">(<?php echo esc_html($this->reservierungen_zaehlen($mrtr_cond_woche)); ?>)</span>
            </span>
            <span class="mrtr-filter-sub"><?php esc_html_e('and the rest of the week', 'mobile-refuel-table-reservation'); ?></span>
        </a>
    </li>
    <li>
        <a href="<?php echo esc_url(add_query_arg(['filter' => 'naechste_woche', 'per_page' => $per_page], remove_query_arg('seite_nr', $base_url))); ?>" 
           class="filter-button filter-button--stacked <?php echo esc_attr( $filter === 'naechste_woche' ? 'current-filter' : '' ); ?>">
            <span class="mrtr-filter-top">
                <span class="mrtr-filter-main"><?php esc_html_e('Next week', 'mobile-refuel-table-reservation'); ?></span>
                <span class="count">(<?php echo esc_html($this->reservierungen_zaehlen($mrtr_cond_naechste_woche)); ?>)</span>
            </span>
            <span class="mrtr-filter-sub"><?php esc_html_e('and beyond', 'mobile-refuel-table-reservation'); ?></span>
        </a>
    </li>
	    <li>
        <a href="<?php echo esc_url(add_query_arg(['filter' => 'ausstehend', 'per_page' => $per_page], remove_query_arg('seite_nr', $base_url))); ?>" 
           class="filter-button <?php echo esc_attr( $filter === 'ausstehend' ? 'current-filter' : '' ); ?>">
            <?php esc_html_e('Pending', 'mobile-refuel-table-reservation'); ?>
            <span class="count">(<?php echo esc_html($this->reservierungen_zaehlen("status = 'AUSSTEHEND'")); ?>)</span>
        </a>
    </li>
    <li>
        <a href="<?php echo esc_url(add_query_arg(['filter' => 'vergangene', 'per_page' => $per_page], remove_query_arg('seite_nr', $base_url))); ?>" 
           class="filter-button <?php echo esc_attr( $filter === 'vergangene' ? 'current-filter' : '' ); ?>">
            <?php esc_html_e('Past', 'mobile-refuel-table-reservation'); ?>
            <span class="count">(<?php echo esc_html($this->reservierungen_zaehlen("(datum < CURDATE()) OR (datum = CURDATE() AND uhrzeit < CURTIME())")); ?>)</span>
        </a>
    </li>
    <li>
        <a href="<?php echo esc_url(add_query_arg(['filter' => 'storniert', 'per_page' => $per_page], remove_query_arg('seite_nr', $base_url))); ?>" 
           class="filter-button <?php echo esc_attr( $filter === 'storniert' ? 'current-filter' : '' ); ?>">
            <?php esc_html_e('Cancelled/Rejected', 'mobile-refuel-table-reservation'); ?>
            <span class="count">(<?php echo esc_html($this->reservierungen_zaehlen("status IN ('STORNIERT', 'ABGELEHNT')")); ?>)</span>
        </a>
    </li>
    <li>
        <a href="<?php echo esc_url(add_query_arg(['filter' => 'alle', 'per_page' => $per_page], remove_query_arg('seite_nr', $base_url))); ?>" 
           class="filter-button <?php echo esc_attr( $filter === 'alle' ? 'current-filter' : '' ); ?>">
            <?php esc_html_e('All', 'mobile-refuel-table-reservation'); ?>
            <span class="count">(<?php echo esc_html($this->reservierungen_zaehlen('1=1')); ?>)</span>
        </a>
    </li>
</ul>
        </div>
        <div class="filter-export-col">
            <a href="<?php echo esc_url($export_url); ?>" class="page-title-action" title="<?php esc_attr_e('Export reservations (CSV)', 'mobile-refuel-table-reservation'); ?>">
                <span class="dashicons dashicons-download" style="vertical-align:middle; margin-right:4px;"></span>
                <?php esc_html_e('Export', 'mobile-refuel-table-reservation'); ?>
            </a>
        </div>
    </div>
    
    <?php if (empty($reservierungen)) : ?>
        <div class="notice notice-info"><p><?php esc_html_e('No reservations found.', 'mobile-refuel-table-reservation'); ?></p></div>
    <?php else : ?>
    
    <div class="desktop-reservierungen-tabelle">
        <table class="wp-list-table widefat fixed striped">
            <thead> 
                <tr>
                    <th style="width: 15%;">
                        <a href="<?php echo esc_url(add_query_arg(['order' => 'name', 'direction' => ($order === 'name' && $direction === 'ASC') ? 'DESC' : 'ASC', 'filter' => $filter, 'per_page' => $per_page], $base_url)); ?>">
                            <?php esc_html_e('Name', 'mobile-refuel-table-reservation'); ?> <?php echo esc_html(($order === 'name') ? ($direction === 'ASC' ? '▲' : '▼') : ''); ?>
                        </a>
                    </th>
                    <th style="width: 12%;">
                        <a href="<?php echo esc_url(add_query_arg(['order' => 'datum', 'direction' => ($order === 'datum' && $direction === 'ASC') ? 'DESC' : 'ASC', 'filter' => $filter, 'per_page' => $per_page], $base_url)); ?>">
                            <?php esc_html_e('Date', 'mobile-refuel-table-reservation'); ?> <?php echo esc_html(($order === 'datum') ? ($direction === 'ASC' ? '▲' : '▼') : ''); ?>
                        </a>
                    </th>
                    <th style="width: 8%;"><?php esc_html_e('Time', 'mobile-refuel-table-reservation'); ?></th>
                    <th style="width: 8%;"><?php esc_html_e('Guests', 'mobile-refuel-table-reservation'); ?></th>
                    <th style="width: 22%;"><?php esc_html_e('Contact', 'mobile-refuel-table-reservation'); ?></th>
					<th style="width: 24%;"><?php esc_html_e('Message', 'mobile-refuel-table-reservation'); ?></th>
					<th style="width: 11%;"><?php esc_html_e('Actions', 'mobile-refuel-table-reservation'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
                foreach ($reservierungen as $reservierung) : 
                    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
                    $status_class = [
                        'BESTÄTIGT' => 'status-bestätigt',
                        'ABGELEHNT' => 'status-abgelehnt',
                        'STORNIERT' => 'status-abgelehnt',
                        'default' => 'status-ausstehend'
                    ][$reservierung->status] ?? 'status-ausstehend';
                ?>
                    <tr class="reservierung-row <?php echo esc_attr($status_class); ?>" data-reservierung-id="<?php echo esc_attr($reservierung->id); ?>" style="cursor: pointer;">
                        <td><?php echo esc_html($reservierung->name); ?></td>
                        <td><?php echo esc_html(mrtr_format_date($reservierung->datum)); ?></td>
                        <td><?php echo esc_html(mrtr_format_time($reservierung->uhrzeit)); ?></td>
                        <td><?php echo isset($reservierung->personen) ? intval($reservierung->personen) : '-'; ?></td>
                        <td>
                            <strong><?php esc_html_e('Email:', 'mobile-refuel-table-reservation'); ?></strong> <?php echo esc_html($reservierung->email); ?><br>
                            <strong><?php esc_html_e('Phone:', 'mobile-refuel-table-reservation'); ?></strong> <?php echo esc_html($reservierung->telefon); ?>
                        </td>
						<td><?php echo !empty($reservierung->nachricht) ? esc_html(wp_trim_words($reservierung->nachricht, 20)) : '-'; ?></td>
                        <td class="mrtr-quick-confirm-cell">
                            <?php if ($reservierung->status === 'AUSSTEHEND') : ?>
                            <button type="button" class="mrtr-quick-confirm" data-reservierung-id="<?php echo esc_attr($reservierung->id); ?>" title="<?php esc_attr_e('Confirm reservation', 'mobile-refuel-table-reservation'); ?>">
                                <span class="dashicons dashicons-yes"></span><?php esc_html_e('Confirm', 'mobile-refuel-table-reservation'); ?>
                            </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
	<div class="mobile-reservierungen-karten">
        <?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
        foreach ($reservierungen as $reservierung) : 
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
            $status_class = [
                'BESTÄTIGT' => 'status-bestätigt',
                'ABGELEHNT' => 'status-abgelehnt',
                'STORNIERT' => 'status-abgelehnt',
                'default' => 'status-ausstehend'
            ][$reservierung->status] ?? 'status-ausstehend';
        ?>
            <div class="reservierung-karte <?php echo esc_attr($status_class); ?>" data-reservierung-id="<?php echo esc_attr($reservierung->id); ?>" style="cursor: pointer;">
                <div class="reservierung-karte-header">
                    <div class="reservierung-name"><?php echo esc_html($reservierung->name); ?></div>
                    <?php if ($reservierung->status === 'AUSSTEHEND') : ?>
                    <button type="button" class="mrtr-quick-confirm" data-reservierung-id="<?php echo esc_attr($reservierung->id); ?>" title="<?php esc_attr_e('Confirm reservation', 'mobile-refuel-table-reservation'); ?>">
                        <span class="dashicons dashicons-yes"></span><?php esc_html_e('Confirm', 'mobile-refuel-table-reservation'); ?>
                    </button>
                    <?php endif; ?>
                </div>
                
                <div class="reservierung-karte-body">
                    <div class="reservierung-info-gruppe">
                        <div class="reservierung-info-zeile">
                            <span class="info-label"><?php esc_html_e('Date:', 'mobile-refuel-table-reservation'); ?></span>
                            <span class="info-value"><?php echo esc_html(mrtr_format_date($reservierung->datum)); ?></span>
                        </div>
                        <div class="reservierung-info-zeile">
                            <span class="info-label"><?php esc_html_e('Time:', 'mobile-refuel-table-reservation'); ?></span>
                            <span class="info-value"><?php echo esc_html(mrtr_format_time($reservierung->uhrzeit)); ?></span>
                        </div>
                        <div class="reservierung-info-zeile">
                            <span class="info-label"><?php esc_html_e('Guests:', 'mobile-refuel-table-reservation'); ?></span>
                            <span class="info-value"><?php echo isset($reservierung->personen) ? intval($reservierung->personen) : '-'; ?></span>
                        </div>
                    </div>
                    <div class="reservierung-info-gruppe">
					<div class="reservierung-info-zeile">
						<span class="info-label"><?php esc_html_e('Message:', 'mobile-refuel-table-reservation'); ?></span>
						<span class="info-value"><?php echo !empty($reservierung->nachricht) ? esc_html(wp_trim_words($reservierung->nachricht, 15)) : '-'; ?></span>
					</div>
					</div>
                </div>
            </div>
			
        <?php endforeach; ?>
    </div>
      
    <?php if ($total_pages > 1 || $total_items > 0) : ?>
        <div class="tablenav top">
            <div class="alignleft actions bulkactions">
                <label for="per-page-select" class="screen-reader-text"><?php esc_html_e('Number of entries per page', 'mobile-refuel-table-reservation'); ?></label>
                <select name="per_page" id="per-page-select" class="per-page-select">
                    <?php
                    $mrtr_per_page_options = [10, 20, 40, 50, 100];
                    foreach ($mrtr_per_page_options as $mrtr_option) :
                        $mrtr_per_page_url = add_query_arg(['per_page' => $mrtr_option, 'seite_nr' => 1, 'filter' => $filter, 'order' => $order, 'direction' => $direction], $base_url);
                    ?>
                        <option value="<?php echo esc_url($mrtr_per_page_url); ?>" <?php selected($per_page, $mrtr_option); ?>><?php echo esc_html($mrtr_option); ?></option>
                    <?php endforeach; ?>
                </select>
                <span class="per-page-label"><?php esc_html_e('Entries per page', 'mobile-refuel-table-reservation'); ?></span>
            </div>
            <div class="tablenav-pages">
                <span class="displaying-num"><?php echo esc_html($total_items); ?> <?php esc_html_e('Entries', 'mobile-refuel-table-reservation'); ?></span>
                <?php if ($total_pages > 1) : ?>
                    <span class="pagination-links">
                        <?php if ($current_page > 1) : ?>
                            <a class="first-page button" href="<?php echo esc_url(add_query_arg(['seite_nr' => 1, 'filter' => $filter, 'order' => $order, 'direction' => $direction, 'per_page' => $per_page], $base_url)); ?>">«</a>
                            <a class="prev-page button" href="<?php echo esc_url(add_query_arg(['seite_nr' => $current_page - 1, 'filter' => $filter, 'order' => $order, 'direction' => $direction, 'per_page' => $per_page], $base_url)); ?>">‹</a>
                        <?php endif; ?>
                        
                        <span class="paging-input">
                            <span class="current-page"><?php echo esc_html($current_page); ?></span> <?php esc_html_e('of', 'mobile-refuel-table-reservation'); ?> 
                            <span class="total-pages"><?php echo esc_html($total_pages); ?></span>
                        </span>
                        
                        <?php if ($current_page < $total_pages) : ?>
                            <a class="next-page button" href="<?php echo esc_url(add_query_arg(['seite_nr' => $current_page + 1, 'filter' => $filter, 'order' => $order, 'direction' => $direction, 'per_page' => $per_page], $base_url)); ?>">›</a>
                            <a class="last-page button" href="<?php echo esc_url(add_query_arg(['seite_nr' => $total_pages, 'filter' => $filter, 'order' => $order, 'direction' => $direction, 'per_page' => $per_page], $base_url)); ?>">»</a>
                        <?php endif; ?>
                    </span>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>
    
	</div>
	<!-- End Main Content Card Container -->

<!-- Modal für Reservierungsdetails -->
<div id="reservierung-details-modal" class="modal" style="display:none;">
    <div class="modal-content reservierung-modal-content">
        <span class="close">&times;</span>
        <h2><?php esc_html_e('Reservation Details', 'mobile-refuel-table-reservation'); ?></h2>
        <div id="reservierung-details-content"></div>
    </div>
</div>

<div id="nachrichten-modal" class="modal" style="display:none;">
    <div class="modal-content">
        <span class="close">&times;</span>
        <h2><?php esc_html_e('Message to', 'mobile-refuel-table-reservation'); ?> <span id="empfaenger-name"></span></h2>
        <form id="nachrichten-form">
            <input type="hidden" id="empfaenger-email" name="email">
            <?php wp_nonce_field('sende_nachricht_action', 'nachricht_nonce'); ?>
            <div class="form-field">
                <label for="nachricht-betreff"><?php esc_html_e('Subject:', 'mobile-refuel-table-reservation'); ?></label>
                <input type="text" id="nachricht-betreff" name="betreff" required>
            </div>
            <div class="form-field">
                <label for="nachricht-text"><?php esc_html_e('Message:', 'mobile-refuel-table-reservation'); ?></label>
                <textarea id="nachricht-text" name="nachricht" rows="10" required></textarea>
            </div>
            <button type="submit" class="button button-primary"><?php esc_html_e('Send Message', 'mobile-refuel-table-reservation'); ?></button>
        </form>
    </div>
</div>

<?php
// Reservierungsdaten für JavaScript vorbereiten
$mrtr_build_js_res = function ($reservierung) use ($current_page, $order, $direction, $filter, $per_page, $base_url) {
    $status_class = [
        'BESTÄTIGT' => 'status-bestätigt',
        'ABGELEHNT' => 'status-abgelehnt',
        'STORNIERT' => 'status-abgelehnt',
        'default'   => 'status-ausstehend',
    ][$reservierung->status] ?? 'status-ausstehend';

    return [
        'id'              => $reservierung->id,
        'name'            => $reservierung->name,
        'email'           => $reservierung->email,
        'telefon'         => $reservierung->telefon,
        'datum'           => mrtr_format_date($reservierung->datum),
        'uhrzeit'         => mrtr_format_time($reservierung->uhrzeit),
        'personen'        => isset($reservierung->personen) ? intval($reservierung->personen) : '-',
        'nachricht'       => !empty($reservierung->nachricht) ? $reservierung->nachricht : '-',
        'status'          => $reservierung->status,
        'status_class'    => $status_class,
        'status_text'     => mrtr_translate_status($reservierung->status),
        'edit_url'        => add_query_arg(['aktion' => 'bearbeiten', 'id' => $reservierung->id, 'seite_nr' => $current_page, 'order' => $order, 'direction' => $direction, 'filter' => $filter, 'per_page' => $per_page, 'nonce' => wp_create_nonce('bearbeiten_' . $reservierung->id)], $base_url),
        'bestaetigen_url' => add_query_arg(['aktion' => 'status_aendern', 'id' => $reservierung->id, 'status' => 'BESTÄTIGT', 'seite_nr' => $current_page, 'order' => $order, 'direction' => $direction, 'filter' => $filter, 'per_page' => $per_page, 'nonce' => wp_create_nonce('status_change_' . $reservierung->id)], $base_url),
        'ablehnen_url'    => add_query_arg(['aktion' => 'status_aendern', 'id' => $reservierung->id, 'status' => 'ABGELEHNT', 'seite_nr' => $current_page, 'order' => $order, 'direction' => $direction, 'filter' => $filter, 'per_page' => $per_page, 'nonce' => wp_create_nonce('status_change_' . $reservierung->id)], $base_url),
        'loeschen_url'    => add_query_arg(['aktion' => 'loeschen', 'id' => $reservierung->id, 'seite_nr' => $current_page, 'order' => $order, 'direction' => $direction, 'filter' => $filter, 'per_page' => $per_page, 'nonce' => wp_create_nonce('delete_' . $reservierung->id)], $base_url),
    ];
};

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
$reservierungen_array = [];
$mrtr_has_open_modal_in_list = false;
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
foreach ($reservierungen as $reservierung) {
    if ($mrtr_open_modal_id > 0 && intval($reservierung->id) === $mrtr_open_modal_id) {
        $mrtr_has_open_modal_in_list = true;
    }
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
    $reservierungen_array[] = $mrtr_build_js_res($reservierung);
}
if ($mrtr_open_modal_res && !$mrtr_has_open_modal_in_list) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
    $reservierungen_array[] = $mrtr_build_js_res($mrtr_open_modal_res);
}

// Übersetzungen für JavaScript
$translations = [ // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
    'grundinformationen' => __('Basic Information', 'mobile-refuel-table-reservation'),
    'id' => __('ID:', 'mobile-refuel-table-reservation'),
    'name' => __('Name:', 'mobile-refuel-table-reservation'),
    'datum' => __('Date:', 'mobile-refuel-table-reservation'),
    'uhrzeit' => __('Time:', 'mobile-refuel-table-reservation'),
    'personen' => __('Guests:', 'mobile-refuel-table-reservation'),
    'nachricht' => __('Message', 'mobile-refuel-table-reservation'),
    'keine' => __('None', 'mobile-refuel-table-reservation'),
    'kontaktinformationen' => __('Contact Information', 'mobile-refuel-table-reservation'),
    'email' => __('Email:', 'mobile-refuel-table-reservation'),
    'telefon' => __('Phone:', 'mobile-refuel-table-reservation'),
    'status' => __('Status', 'mobile-refuel-table-reservation'),
    'aktionen' => __('Actions', 'mobile-refuel-table-reservation'),
    'bearbeiten' => __('Edit', 'mobile-refuel-table-reservation'),
    'nachrichtSenden' => __('Send Message', 'mobile-refuel-table-reservation'),
    'bestaetigen' => __('Confirm', 'mobile-refuel-table-reservation'),
    'ablehnen' => __('Decline', 'mobile-refuel-table-reservation'),
    'loeschen' => __('Delete', 'mobile-refuel-table-reservation'),
    'reservierungWirklichBestaetigen' => __('Really confirm reservation?', 'mobile-refuel-table-reservation'),
    'reservierungWirklichAblehnen' => __('Really decline reservation?', 'mobile-refuel-table-reservation'),
    'reservierungWirklichLoeschen' => __('Really delete reservation?', 'mobile-refuel-table-reservation'),
    'cardView' => __('Card View', 'mobile-refuel-table-reservation'),
    'tableView' => __('Table View', 'mobile-refuel-table-reservation'),
    'filterShow' => __('Show filters', 'mobile-refuel-table-reservation'),
    'filterHide' => __('Hide filters', 'mobile-refuel-table-reservation'),
];

// Lokalisierte Daten für JavaScript
wp_localize_script('mrtr-reservierungen-liste-script', 'mrtr_reservierungenListeData', [
    'reservierungen' => $reservierungen_array,
    'translations' => $translations,
]);
?>
</div>