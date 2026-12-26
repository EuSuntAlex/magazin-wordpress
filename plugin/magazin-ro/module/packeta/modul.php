<?php
/** Packeta: punctele de ridicare, Z-BOX-urile si livrarea la adresa, prin pluginul lor oficial, cu preturile si starile magazinului. Legatura e in packeta.php, partea comuna in nucleu/curier.php. */
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/packeta.php';
if ( ! function_exists( 'mro_packeta_integrari' ) ) { function mro_packeta_integrari( $l, $j ) { return mro_curier_integrare( $l, $j, 'packeta', 'packeta' ); } }
if ( ! has_filter( 'mro_integrari', 'mro_packeta_integrari' ) ) { add_filter( 'mro_integrari', 'mro_packeta_integrari', 10, 2 ); }
return array(
	'titlu' => 'Packeta', 'grup' => 'comanda', 'implicit' => false,
	'descriere' => 'Livrare la un punct Packeta sau la un Z-BOX ales pe hartă, ori la adresă, prin pluginul oficial Packeta. Aici pui prețurile finale; transportul gratuit și prețurile pe zone merg ca la Sameday. Coletul se trimite din caseta Packeta a comenzii, iar starea comenzii se schimbă singură după el. Fără pluginul Packeta nu face nimic.',
	'setari' => mro_curier_setari( 'Packeta la adresă', 'Punct Packeta sau Z-BOX', 'un punct Packeta', '55 x 40 x 34', 14, 'Limitele exacte sunt în contractul tău cu Packeta; am pus unele prudente.' ) + array(
		'curier' => array( 'eticheta' => 'Curierul la adresă (numărul din lista Packeta)', 'tip' => 'text', 'implicit' => '', 'ajutor' => 'Gol înseamnă livrarea lor. Lista e în Packeta > Carriers.' ),
	),
	'porneste' => fn() => ( new MRO_Packeta() )->porneste(),
);
