<?php
/** Linkul ANPC si pictograma SAL (250 x 50). Platforma europeana SOL s-a inchis in iulie 2025, deci nu mai apare. */
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'ANPC și SAL', 'grup' => 'legal',
	'descriere' => 'Linkurile către ANPC și soluționarea alternativă a litigiilor, în subsol. Pictograma oficială se încarcă în Media și se alege aici.',
	'setari' => array(
		'pictograma' => array( 'eticheta' => 'Pictograma SAL oficială (adresa imaginii)', 'tip' => 'url', 'implicit' => '', 'ajutor' => 'Descarc-o de pe anpc.ro. Fără ea apare o variantă scrisă, de aceeași mărime.' ),
		'sal'        => array( 'eticheta' => 'Link SAL', 'tip' => 'url', 'implicit' => 'https://reclamatiisal.anpc.ro/' ),
		'anpc'       => array( 'eticheta' => 'Link ANPC', 'tip' => 'url', 'implicit' => 'https://anpc.ro/' ),
	),
	'porneste' => function () {
		add_action( 'mro_zona_subsol', function () {
			$i = mro_set( 'anpc', 'pictograma' );
			echo '<a class="mro-sal" href="' . esc_url( mro_set( 'anpc', 'sal' ) ) . '" target="_blank" rel="nofollow noopener" aria-label="Soluționarea alternativă a litigiilor, ANPC (se deschide în pagină nouă)">'
				. ( $i ? '<img src="' . esc_url( $i ) . '" width="250" height="50" alt="" loading="lazy">' : '<span>Soluționarea alternativă<br>a litigiilor (SAL)</span>' ) . '</a>'
				. '<a class="mro-link" href="' . esc_url( mro_set( 'anpc', 'anpc' ) ) . '" target="_blank" rel="nofollow noopener">ANPC</a>';
		}, 10 );
	},
);
