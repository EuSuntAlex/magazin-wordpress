<?php
/** Magazin de alimente: ingrediente, alergeni, valori nutritionale si pret pe kilogram, pe pagina produsului, inainte de cumparare. */
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/date.php';
return array(
	'titlu' => 'Alimente', 'grup' => 'produs', 'implicit' => false,
	'descriere' => 'Pentru magazine de alimente: ingrediente cu alergenii îngroșați, valori nutriționale, păstrare, origine și preț pe kilogram, cum cere Regulamentul (UE) 1169/2011 la vânzarea online. Se completează pe produs, în fila „Aliment”, sau din fișierul Excel. La „Verificare” vezi ce produse nu au tot.',
	'setari' => array(
		'categorii' => array( 'eticheta' => 'Categoriile cu alimente', 'tip' => 'text', 'implicit' => '', 'ajutor' => 'Numele lor, despărțite prin virgulă. Gol = tot magazinul vinde alimente.' ),
		'operator'  => array( 'eticheta' => 'Firma responsabilă obișnuită', 'tip' => 'text', 'implicit' => '', 'ajutor' => 'Numele și adresa ei, dacă e aceeași la toate alimentele. Gol = producătorul de la „Producător și siguranță”.' ),
		'nota'      => array( 'public' => 1, 'eticheta' => 'Nota de sub ingrediente', 'tip' => 'zona', 'implicit' => 'Rețeta se poate schimba. Dacă ai alergii, citește și eticheta produsului primit.' ),
	),
	'porneste' => function () {
		mro_pret_unitate_porneste();
		mro_fisa( 'alimente', array( 'fila' => 'Aliment', 'titlu' => 'Informațiile de la alimente', 'nota' => 'Clientul vede informațiile astea înainte să cumpere. Cantitatea se scrie în fila General, sub preț.', 'campuri' => mro_alimente_campuri(), 'lipsa' => 'mro_aliment_lipsa', 'html' => 'mro_aliment_html' ) );
		add_action( 'mro_zona_produs-jos', fn( $p ) => print mro_aliment_html( $p ), 6 ); // phpcs:ignore
	},
);
