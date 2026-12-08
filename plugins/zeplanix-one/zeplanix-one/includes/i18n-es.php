<?php
/**
 * Spaans (es). Zelfde sleutels als de Franse en Duitse tabellen in i18n-extra.php.
 * Ontbreekt een vertaling, dan valt de plugin terug op Engels.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Vaste teksten (sleutels uit zeplanix_t). */
function zeplanix_es_t() {
	return array(
		'home' => 'Inicio', 'aanbod' => 'Vehículos', 'te-koop' => 'En venta', 'gereserveerd' => 'Reservado', 'verkocht' => 'Vendido',
		'op_aanvraag' => 'Precio a consultar', 'incl' => 'Garantía y factura de concesionario incluidas', 'aftrekbaar' => 'IVA deducible', 'excl' => 'IVA no incluido',
		'verkocht_sub' => '¿Busca un vehículo similar? Le ayudamos a encontrarlo.', 'wa_cta' => '¿Le interesa? Escríbanos por WhatsApp', 'wa_zoek' => 'Buscar un vehículo similar',
		'bellen' => 'Llamar', 'proefrit' => 'Solicitar una prueba', 'garantie_def' => 'Garantía de 12 a 24 meses', 'factuur' => 'Factura oficial de concesionario',
		'carpass' => 'Car-Pass', 'carpass_zie' => 'ver el informe', 'carpass_def' => 'Car-Pass con cada vehículo', 'specs' => 'Características', 'opties' => 'Opciones y equipamiento',
		'n_opties' => '%d opciones', 'toon_alle' => 'Ver las %d opciones', 'toon_minder' => 'Ver menos', 'zoek_optie' => 'Buscar una opción…', 'highlights' => 'Puntos fuertes',
		'beschrijving' => 'Descripción', 'lees_meer' => 'Leer más', 'lees_minder' => 'Leer menos', 'belofte' => 'Nuestro compromiso', 'bekijk_ook' => 'También le puede interesar', 'bekijk' => 'Ver',
		'fotos' => 'Todas las fotos', 'video' => 'Vídeo', 'delen' => 'Compartir', 'gekopieerd' => 'Enlace copiado', 'sluiten' => 'Cerrar', 'vorige' => 'Foto anterior', 'volgende' => 'Foto siguiente',
		'zoom' => 'Doble clic para ampliar', 'pk' => 'CV',
		'pr_titel' => 'Solicitar una prueba', 'pr_sub' => 'Elija un día y una hora. Confirmamos su cita lo antes posible.', 'pr_naam' => 'Nombre', 'pr_tel' => 'Teléfono', 'pr_mail' => 'Correo electrónico',
		'pr_dag' => 'Día', 'pr_uur' => 'Hora', 'pr_bericht' => 'Comentario (opcional)', 'pr_inruil' => 'Tengo un vehículo para entregar a cuenta', 'pr_verstuur' => 'Solicitar cita', 'pr_of' => 'o mejor por WhatsApp',
		'pr_ok' => '¡Gracias! Hemos recibido su solicitud. Confirmamos su cita lo antes posible.', 'pr_fout' => 'Algo ha fallado. Inténtelo de nuevo o escríbanos por WhatsApp.', 'pr_kies' => 'Elija primero un día', 'pr_kies_uur' => 'Elija ahora una hora', 'pr_afspraak' => 'Solo con cita previa',
		'ons_aanbod' => 'Nuestros vehículos', 'aanbod_sub' => 'Vehículos premium cuidadosamente seleccionados, con garantía, factura de concesionario y Car-Pass.', 'n_wagens' => '%d vehículos',
		'zoeken' => 'Buscar por marca, modelo u opción', 'alle_merken' => 'Todas las marcas', 'brandstof_all' => 'Todos los combustibles', 'trans_all' => 'Todas las transmisiones', 'carr_all' => 'Todas las carrocerías',
		'max_prijs' => 'Precio máx.', 'min_jaar' => 'Desde el año', 'max_km' => 'Km máx.', 'sorteer' => 'Ordenar', 's_nieuw' => 'Más recientes', 's_prijs_l' => 'Precio: de menor a mayor', 's_prijs_h' => 'Precio: de mayor a menor',
		's_km' => 'Menos kilómetros', 's_jaar' => 'Año más reciente', 'wissen' => 'Borrar filtros', 'filters' => 'Filtros', 'toon' => 'Ver %d vehículos', 'nieuw_binnen' => 'Recién llegado',
		'geen' => 'Ningún vehículo coincide con estos filtros.', 'geen_sub' => 'Díganos qué busca y lo buscamos en nuestra red.', 'zoekopdracht' => 'Enviar su búsqueda',
		'verkochte' => 'Vendidos recientemente', 'volledig' => 'Ver todos nuestros vehículos',
	);
}

/** Labels van de velden. */
function zeplanix_es_labels() {
	return array(
		'status' => 'Estado', 'prijs' => 'Precio', 'oude_prijs' => 'Precio anterior', 'btw' => 'IVA', 'garantie' => 'Garantía', 'uitgelicht' => 'Destacado', 'stock' => 'N.º de stock',
		'merk' => 'Marca', 'model' => 'Modelo', 'uitvoering' => 'Versión', 'bouwjaar' => 'Año', 'inschrijving' => 'Primera matriculación', 'km' => 'Kilometraje',
		'brandstof' => 'Combustible', 'transmissie' => 'Transmisión', 'carrosserie' => 'Carrocería', 'aandrijving' => 'Tracción', 'conditie' => 'Estado del vehículo',
		'vermogen' => 'Potencia (kW)', 'motorinhoud' => 'Cilindrada (cc)', 'batterij' => 'Batería (kWh)', 'bereik' => 'Autonomía (km)', 'co2' => 'CO2 (g/km)', 'euronorm' => 'Norma Euro',
		'kleur' => 'Color', 'interieur' => 'Interior', 'deuren' => 'Puertas', 'zitplaatsen' => 'Plazas', 'eigenaars' => 'Propietarios anteriores', 'carpass' => 'Car-Pass', 'video' => 'Vídeo',
		'soort' => 'Tipo de vehículo', 'lengte' => 'Eslora (m)', 'breedte_m' => 'Manga (m)', 'uren' => 'Horas de motor', 'motoren' => 'Motores', 'gasten' => 'Invitados', 'hutten' => 'Camarotes', 'ligplaats' => 'Amarre', 'slaapplaatsen' => 'Plazas para dormir', 'laadvolume' => 'Volumen de carga (m³)', 'laadvermogen' => 'Carga útil (kg)',
	);
}

/** Waarden en opties (kleine letters NL => Spaans). */
function zeplanix_es_tr() {
	return array(
		'benzine' => 'Gasolina', 'diesel' => 'Diésel', 'elektrisch' => 'Eléctrico', 'hybride' => 'Híbrido', 'plug-in hybride' => 'Híbrido enchufable', 'plug-in' => 'Enchufable', 'mild hybride' => 'Microhíbrido',
		'hybride (benzine/elektrisch)' => 'Híbrido (gasolina/eléctrico)', 'hybride (diesel/elektrisch)' => 'Híbrido (diésel/eléctrico)',
		'automaat' => 'Automático', 'handgeschakeld' => 'Manual', 'gebruikt' => 'Ocasión', 'nieuw' => 'Nuevo', 'demo' => 'Demostración',
		'vierwielaandrijving' => 'Tracción total', 'achterwielaandrijving' => 'Tracción trasera', 'voorwielaandrijving' => 'Tracción delantera', '4x4' => '4x4',
		'break' => 'Familiar', 'cabrio' => 'Descapotable', 'coupé' => 'Coupé', 'sportwagen' => 'Deportivo', 'bestelwagen' => 'Furgoneta', 'sport sedan' => 'Berlina deportiva',
		'zwart' => 'Negro', 'wit' => 'Blanco', 'grijs' => 'Gris', 'zilver' => 'Plata', 'blauw' => 'Azul', 'rood' => 'Rojo', 'groen' => 'Verde', 'bruin' => 'Marrón', 'beige' => 'Beige', 'geel' => 'Amarillo', 'oranje' => 'Naranja',
		'matte zilver of grijs' => 'Plata o gris mate',
		'360° camera' => 'Cámara 360°', 'achteruitrijcamera' => 'Cámara de marcha atrás', 'adaptieve lichten' => 'Faros adaptativos', 'airconditioning' => 'Aire acondicionado', 'alarm' => 'Alarma',
		'centrale vergrendeling' => 'Cierre centralizado', 'climate control' => 'Climatizador', 'dodehoekdetectie' => 'Detector de ángulo muerto', 'elektrische buitenspiegels' => 'Retrovisores eléctricos',
		'elektrische koffer' => 'Portón eléctrico', 'elektrische ramen' => 'Elevalunas eléctricos', 'elektrische stoelverstelling' => 'Asientos eléctricos', 'lane departure warning' => 'Aviso de cambio de carril',
		'lederen bekleding' => 'Tapicería de cuero', 'lichtmetalen velgen' => 'Llantas de aleación', 'lichtsensor' => 'Sensor de luz', 'metaalkleur' => 'Pintura metalizada', 'navigatiesysteem' => 'Navegador',
		'open dak' => 'Techo solar', 'panoramadak' => 'Techo panorámico', 'parkeerassistent' => 'Asistente de aparcamiento', 'parkeersensoren' => 'Sensores de aparcamiento', 'sportpakket' => 'Paquete deportivo', 'sportstoelen' => 'Asientos deportivos',
		'spraakbediening' => 'Control por voz', 'start-stop-systeem' => 'Sistema start-stop', 'startonderbreker' => 'Inmovilizador', 'stoelmassage' => 'Asientos con masaje', 'stoelventilatie' => 'Asientos ventilados',
		'stuurwielverwarming' => 'Volante calefactado', 'stoelverwarming' => 'Asientos calefactados', 'trekhaak' => 'Enganche de remolque', 'verkeersbordherkenning' => 'Reconocimiento de señales',
		'vermoeidheidsdetectie' => 'Detector de fatiga', 'verwarmde buitenspiegels' => 'Retrovisores calefactados', 'regensensor' => 'Sensor de lluvia', 'boordcomputer' => 'Ordenador de a bordo',
		'luchtvering' => 'Suspensión neumática', 'sfeerverlichting' => 'Iluminación ambiental', 'draadloos laden' => 'Carga inalámbrica', 'getinte ramen' => 'Lunas tintadas', 'head-up display' => 'Head-up display',
		'led verlichting' => 'Faros LED', 'traction-control' => 'Control de tracción', 'turbo-engine' => 'Motor turbo', 'airbags' => 'Airbags', 'isofix' => 'Isofix', 'keyless entry' => 'Acceso sin llave',
	);
}

/** Cookiebanner. */
function zeplanix_es_consent() {
	return array(
		'title'  => 'Su privacidad en ' . zeplanix_name(),
		'text'   => 'Usamos cookies necesarias para que esta web funcione. Con su permiso también usamos Google Analytics para ver cómo usan los visitantes la web y así mejorarla. Usted decide.',
		'all'    => 'Aceptar todo',
		'none'   => 'Solo necesarias',
		'pref'   => 'Ajustes',
		'save'   => 'Guardar mi elección',
		'nec'    => 'Necesarias',
		'nec_d'  => 'Imprescindibles para que la web funcione (seguridad, su elección de cookies). Siempre activas.',
		'stat'   => 'Estadísticas',
		'stat_d' => 'Google Analytics: información anónima sobre visitas y páginas populares.',
		'mkt'    => 'Marketing',
		'mkt_d'  => 'Publicidad y medición de campañas publicitarias (Google).',
		'policy' => 'Política de privacidad y cookies',
		'reopen' => 'Ajustes de cookies',
	);
}

/** Afleverpakket (standaardtekst). */
function zeplanix_es_pakket() {
	return array( 'Paquete tranquilidad', array( 'Inspección técnica en la entrega', 'Car-Pass', 'Inspección de 40 puntos', 'Limpieza y preparación completas', 'Factura oficial de concesionario', 'Garantía de 12 a 24 meses' ) );
}

/** Dagen en maanden. */
function zeplanix_es_dates() {
	return array( array( 1 => 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb', 'dom' ), array( 1 => 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic' ) );
}

/** Belofte (standaardtekst). */
function zeplanix_es_belofte() {
	return array(
		'tekst'  => 'A diferencia de muchos vendedores, no ofrecemos cualquier vehículo. Cada vehículo de nuestra oferta se selecciona con cuidado, se revisa a fondo y se prepara con altos estándares de calidad.',
		'punten' => "Revisado por completo con una inspección de 40 puntos.\nTodos los vehículos tienen al menos 5,5 mm de dibujo en los neumáticos.\nListo tras una prueba profesional de nuestro equipo técnico.\nMantenimiento reciente e inspección técnica en vigor.\nFotos de los posibles defectos del vehículo, si los hay.\nRevisado por completo y en perfecto estado.",
	);
}

/** Menu van het thema (veelgebruikte woorden). */
function zeplanix_es_menu() {
	return array(
		'aanbod' => 'Vehículos', 'ons aanbod' => 'Nuestros vehículos', 'occasions' => 'Vehículos de ocasión', 'onze services' => 'Nuestros servicios', 'services' => 'Servicios', 'service' => 'Servicio',
		'over ons' => 'Quiénes somos', 'contact' => 'Contacto', 'blog' => 'Blog', 'home' => 'Inicio', 'retrofit' => 'Retrofit', 'carwash' => 'Lavado', 'diagnose' => 'Diagnóstico',
		'onderdelen' => 'Recambios', 'consignatie' => 'Venta en consignación', 'verkopen' => 'Venda su vehículo',
	);
}
