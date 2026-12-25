<?php
/** Borderoul de ramburs de la curier: comenzile din el primesc ziua si suma, iar cele livrate care nu apar in niciunul raman intr-o lista. Potrivirea e in potrivire.php, scrierea in lucru.php, pagina in pagina.php. */
defined( 'ABSPATH' ) || exit;
foreach ( array( 'potrivire', 'lucru' ) as $f ) { require_once __DIR__ . "/$f.php"; }
return array(
	'titlu' => 'Banii de la curier', 'grup' => 'tehnic',
	'descriere' => 'Încarci borderoul de ramburs de la curier, în Magazin > Banii de la curier. Magazinul scrie la fiecare comandă când au venit banii, îți arată sumele care nu se potrivesc și ce comenzi livrate nu au fost plătite.',
	'setari' => array(
		'zile' => array( 'eticheta' => 'După câte zile de la livrare aștepți banii', 'tip' => 'numar', 'implicit' => 7, 'pas' => '1', 'ajutor' => 'O comandă livrată de mai mult timp, care nu e în niciun borderou, apare în listă și în „De făcut azi”.' ),
		'de_la' => array( 'eticheta' => 'Urmărește comenzile livrate începând cu', 'tip' => 'data', 'implicit' => '', 'ajutor' => 'Gol: cu 30 de zile înainte de a porni funcția.' ),
	),
	'activare' => fn() => add_option( 'mro_borderou_de_la', wp_date( 'Y-m-d', time() - 30 * DAY_IN_SECONDS ), '', false ),
	'porneste' => function () {
		add_action( 'mro_borderou_curat', 'mro_borderou_curat' );
		add_filter( 'mro_de_facut', function ( $l ) {
			if ( ! mro_borderouri() || ! current_user_can( 'manage_woocommerce' ) && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) { return $l; } // cine nu foloseste borderourile nu e batut la cap
			$l[] = array( count( mro_borderou_lipsa() ), 'comandă livrată, fără bani de la curier', 'comenzi livrate, fără bani de la curier', 'admin.php?page=mro-borderou' ); $l[] = array( mro_numara_comenzi( '_mro_ramburs_dif' ), 'comandă la care curierul a virat altceva decât trebuia', 'comenzi la care curierul a virat altceva decât trebuia', 'admin.php?page=mro-borderou#mro-b-dif' ); return $l;
		} );
		if ( is_admin() ) { require_once __DIR__ . '/pagina.php'; mro_borderou_porneste_pagina(); }
	},
);
