<?php
/** GLS: curierul la adresa, lockerele si magazinele partenere, prin pluginul lor oficial, cu preturile si starile magazinului. Legatura e in gls.php, partea comuna in nucleu/curier.php. */
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/gls.php';
if ( ! function_exists( 'mro_gls_integrari' ) ) { function mro_gls_integrari( $l, $j ) { return mro_curier_integrare( $l, $j, 'gls', 'gls-shipping-for-woocommerce' ); } }
if ( ! has_filter( 'mro_integrari', 'mro_gls_integrari' ) ) { add_filter( 'mro_integrari', 'mro_gls_integrari', 10, 2 ); }
return array(
	'titlu' => 'GLS', 'grup' => 'comanda', 'implicit' => false,
	'descriere' => 'Livrare la adresă sau la un locker GLS ales pe hartă, prin pluginul oficial GLS. Aici pui prețurile finale; transportul gratuit și prețurile pe zone merg ca la Sameday. Eticheta se face din caseta GLS a comenzii, iar starea comenzii se schimbă singură după colet. Fără pluginul GLS nu face nimic.',
	'setari' => mro_curier_setari( 'GLS la adresă', 'Locker GLS', 'un locker GLS', '48 x 40 x 38', 20, 'Limitele exacte sunt în contractul tău cu GLS; am pus unele prudente.' ),
	'porneste' => fn() => ( new MRO_Gls() )->porneste(),
);
