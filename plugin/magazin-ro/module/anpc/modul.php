<?php
/** Linkul ANPC si pictograma SAL oficiala (Ordinul ANPC 270/2026: spatiu de 250 x 50 px, cu link). Platforma europeana SOL s-a inchis in iulie 2025, deci nu mai apare. */
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'ANPC și SAL', 'grup' => 'legal',
	'descriere' => 'Linkul către ANPC și pictograma oficială pentru soluționarea alternativă a litigiilor (SAL), în subsol. Pictograma vine cu șablonul.',
	'setari' => array(
		'pictograma' => array( 'eticheta' => 'Altă pictogramă SAL (adresa imaginii)', 'tip' => 'url', 'implicit' => '', 'ajutor' => 'Gol = cea oficială, luată de pe anpc.ro pe 24 decembrie 2026. Completează doar dacă ANPC o schimbă.' ),
		'sal'        => array( 'eticheta' => 'Link SAL', 'tip' => 'url', 'implicit' => 'https://reclamatiisal.anpc.ro/' ),
		'anpc'       => array( 'eticheta' => 'Link ANPC', 'tip' => 'url', 'implicit' => 'https://anpc.ro/' ),
	),
	'porneste' => function () {
		add_action( 'mro_zona_subsol', function () {
			echo '<a class="mro-sal" href="' . esc_url( mro_set( 'anpc', 'sal' ) ) . '" target="_blank" rel="nofollow noopener" aria-label="Soluționarea alternativă a litigiilor, ANPC (se deschide în pagină nouă)">'
				. '<img src="' . esc_url( mro_set( 'anpc', 'pictograma' ) ?: MRO_URL . 'module/anpc/sal-pictograma.png' ) . '" width="250" height="50" alt="" loading="lazy"></a>'
				. '<a class="mro-link" href="' . esc_url( mro_set( 'anpc', 'anpc' ) ) . '" target="_blank" rel="nofollow noopener">ANPC</a>';
		}, 10 );
	},
);
