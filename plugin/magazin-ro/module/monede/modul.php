<?php
/**
 * Preturi si in alta moneda. Se schimba doar ce scrie in pagina, la cursul BNR: cosul se socoteste in lei, iar comanda, plata si factura raman in lei. Asa
 * cere si regula BNR pentru cumparatorii din Romania, iar unui client strain care plateste cu cardul ii face banca lui schimbul.
 */
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/afisare.php'; require_once __DIR__ . '/filtru.php';
return array(
	'titlu' => 'Prețuri și în alte monede', 'grup' => 'vanzare', 'implicit' => false,
	'descriere' => 'Clientul alege moneda, iar prețurile apar în ea, la cursul BNR al zilei. În coș și la comandă vede și suma exactă în lei, cea pe care o plătește. Comenzile, facturile și rapoartele rămân în lei.',
	'setari' => array_combine( array_map( 'strtolower', array_keys( mro_monede_toate() ) ), array_map( fn( $c, $x ) => array( 'eticheta' => $x[0] . ( $c === $x[1] ? '' : " ($x[1])" ), 'tip' => 'da_nu', 'implicit' => 'EUR' === $c ? 1 : 0 ), array_keys( mro_monede_toate() ), mro_monede_toate() ) ) + array(
		'limba' => array( 'eticheta' => 'În celelalte limbi, prețurile apar întâi în moneda lor', 'tip' => 'da_nu', 'implicit' => 1, 'ajutor' => 'Ține de funcția „Mai multe limbi”. În maghiară apar forinții și în poloneză zloții, dacă sunt porniți; altfel, euro. Clientul poate alege altceva.' ),
		'antet' => array( 'eticheta' => 'Alegerea monedei și în antet', 'tip' => 'da_nu', 'implicit' => 1, 'ajutor' => 'În subsol e mereu.' ),
	),
	'porneste' => function () { mro_curs_porneste(); if ( 'RON' === get_option( 'woocommerce_currency' ) ) { mro_monede_porneste(); mro_monede_porneste_filtrul(); } },
	'activare' => fn() => mro_curs_la_nevoie(),
);
