<?php
/** Cargus: curierul la adresa si punctele Ship & Go, prin pluginul lor oficial, cu preturile si starile magazinului. Legatura e in cargus.php, partea comuna in nucleu/curier.php. */
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/cargus.php';
if ( ! function_exists( 'mro_cargus_integrari' ) ) { function mro_cargus_integrari( $l, $j ) { return mro_curier_integrare( $l, $j, 'cargus', 'cargus' ); } }
if ( ! has_filter( 'mro_integrari', 'mro_cargus_integrari' ) ) { add_filter( 'mro_integrari', 'mro_cargus_integrari', 10, 2 ); }
return array(
	'titlu' => 'Cargus', 'grup' => 'comanda', 'implicit' => false,
	'descriere' => 'Livrare la adresă sau la un punct Ship & Go ales pe hartă, prin pluginul oficial Cargus. Aici pui prețurile finale; transportul gratuit și prețurile pe zone merg ca la Sameday. AWB-ul se face din comandă, iar starea comenzii se schimbă singură după colet. Fără pluginul Cargus nu face nimic.',
	'setari' => mro_curier_setari( 'Cargus la adresă', 'Punct Ship & Go', 'un punct Ship & Go', '58 x 38 x 35', 14, 'Cargus primește la locker cel mult 15 kg și 60 × 37 × 40 cm; aici am lăsat loc de ambalaj.' ) + array(
		'texte' => array( 'eticheta' => 'Texte de la Cargus', 'tip' => 'zona', 'implicit' => '', 'ajutor' => 'Când Cargus trimite o stare pe care nu o cunoaștem, o găsești în Magazin > Verificare. Scrie aici ce înseamnă, câte una pe rând: Expediție redirecționată | pe drum. Se poate: pe drum, în livrare, la punct, negăsit, adresă greșită, livrat, refuzat, se întoarce, întors, problemă, nimic.' ),
	),
	'porneste' => fn() => ( new MRO_Cargus() )->porneste(),
);
