<?php
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Bară de anunț', 'grup' => 'marketing', 'descriere' => 'Un rând deasupra antetului, pentru transport gratuit sau promoții. Se poate programa. Cât ține anunțul de vacanță, îi lasă locul.',
	'setari' => array( 'text' => array( 'public' => 1, 'eticheta' => 'Text', 'tip' => 'text', 'implicit' => '' ), 'link' => array( 'eticheta' => 'Link (opțional)', 'tip' => 'url', 'implicit' => '' ), 'de_la' => array( 'eticheta' => 'De la', 'tip' => 'data', 'implicit' => '' ), 'pana' => array( 'eticheta' => 'Până la', 'tip' => 'data', 'implicit' => '' ) ),
	'porneste' => fn() => add_action( 'mro_zona_antet', function () {
		$t = mro_set( 'anunt', 'text' ); $a = current_time( 'Y-m-d' ); $d = mro_set( 'anunt', 'de_la' ); $p = mro_set( 'anunt', 'pana' );
		if ( ! $t || ( $d && $a < $d ) || ( $p && $a > $p ) || apply_filters( 'mro_bara_ocupata', false ) ) { return; }
		echo mro_bara( $t, mro_set( 'anunt', 'link' ) ); // phpcs:ignore
	} ),
);
