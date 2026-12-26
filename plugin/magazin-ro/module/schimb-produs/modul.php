<?php
/**
 * Clientul vrea alta marime sau alta culoare, nu banii inapoi. Alegerea sta in formularul de retur (alege.php), iar magazinul face singur comanda cu
 * produsele noi (comanda.php). Schimburile incepute se termina si dupa ce opresti functia: de ele are grija legaturi.php, pornit de retururi.
 */
defined( 'ABSPATH' ) || exit;
foreach ( array( 'alege', 'comanda', 'client', 'emailuri', 'legaturi' ) as $f ) { require_once __DIR__ . "/$f.php"; }
return array(
	'titlu' => 'Schimb de produs, din formularul de retur', 'grup' => 'comanda',
	'descriere' => 'La retur, clientul poate alege în loc de bani altă variantă a produsului: altă mărime sau altă culoare, la același preț și aflată în stoc. Când accepți, magazinul face o comandă nouă, fără plată, și pune produsele deoparte. Când le primești pe cele vechi, comanda nouă intră singură în lucru, iar stocul, raportul și facturile ies corect. Are nevoie de „Retururi” și de butonul de retragere.',
	'setari' => array( 'cand' => array( 'eticheta' => 'Produsele noi pleacă', 'tip' => 'alege', 'implicit' => 'dupa', 'optiuni' => array( 'dupa' => 'după ce primesc produsele vechi', 'acum' => 'imediat ce accept schimbul' ), 'ajutor' => 'Poți alege altfel la fiecare schimb, din comandă. Cât timp comanda veche nu e încasată, produsele noi așteaptă oricum.' ) ),
	'porneste' => function () {
		if ( ! mro_schimb_merge() ) { return; }
		// Pe pagina de retur. Fara functia asta, textul dispare cu totul.
		add_shortcode( 'schimb_produs', fn() => '<h2 class="wp-block-heading">Vrei alt produs în loc de bani?</h2><p>Dacă nu ți se potrivește mărimea sau culoarea, alege altă variantă chiar în formularul de retur, la același preț. ' . ( 'acum' === mro_set( 'schimb-produs', 'cand' ) ? 'Ți-o trimitem imediat ce acceptăm schimbul.' : 'Ți-o punem deoparte și o trimitem după ce primim produsul vechi.' ) . ' Drumul ei îl plătim noi.</p>' );
	},
);
