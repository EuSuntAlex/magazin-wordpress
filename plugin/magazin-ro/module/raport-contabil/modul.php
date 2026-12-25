<?php
/** Raportul lunar pentru contabil: fiecare comanda si fiecare retur, cu CUI, TVA pe cote si metoda de plata. Calculul e in calcul.php, pagina in pagina.php. */
defined( 'ABSPATH' ) || exit;
foreach ( array( 'calcul', 'pagina' ) as $f ) { require_once __DIR__ . "/$f.php"; }
return array(
	'titlu' => 'Raport contabil', 'grup' => 'tehnic',
	'descriere' => 'Magazin > Raport contabil: comenzile și retururile unei luni, cu CUI, TVA pe fiecare cotă și metoda de plată. Le descarci în Excel și le trimiți la contabil.',
	'setari' => array( 'dupa' => array( 'eticheta' => 'O comandă intră în luna în care', 'tip' => 'alege', 'implicit' => '', 'optiuni' => array( '' => 'are data facturii; fără facturi făcute de magazin, în cea în care e încasată', 'incasare' => 'e încasată (rambursul, la livrare)', 'factura' => 'are data facturii' ), 'ajutor' => 'Întreabă contabilul. Data facturii se știe doar dacă funcția „Facturi” e pornită.' ) ),
	'porneste' => function () {
		add_action( 'admin_menu', fn() => add_submenu_page( 'magazin-ro', 'Raport contabil', 'Raport contabil', 'manage_woocommerce', 'mro-raport-contabil', 'mro_contabil_pagina' ), 15 );
		if ( function_exists( 'mro_panou_actiune' ) ) { mro_panou_actiune( 'mro_raport_excel', function () { list( $luna, $dupa ) = mro_contabil_ales(); mro_panou_excel( "raport-contabil-$luna.xlsx", mro_contabil_foi( ...mro_contabil_luna( $luna, $dupa ) ) ); return ''; } ); }
	},
);
