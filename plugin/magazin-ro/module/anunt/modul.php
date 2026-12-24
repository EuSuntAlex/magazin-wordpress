<?php
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Bară de anunț', 'grup' => 'marketing', 'descriere' => 'Un rând deasupra antetului, pentru transport gratuit, promoții sau program de sărbători. Se poate programa.',
	'setari' => array( 'text' => array( 'eticheta' => 'Text', 'tip' => 'text', 'implicit' => '' ), 'link' => array( 'eticheta' => 'Link (opțional)', 'tip' => 'url', 'implicit' => '' ), 'de_la' => array( 'eticheta' => 'De la', 'tip' => 'data', 'implicit' => '' ), 'pana' => array( 'eticheta' => 'Până la', 'tip' => 'data', 'implicit' => '' ) ),
	'porneste' => fn() => add_action( 'mro_zona_antet', function () {
		$t = mro_set( 'anunt', 'text' ); $a = current_time( 'Y-m-d' ); $d = mro_set( 'anunt', 'de_la' ); $p = mro_set( 'anunt', 'pana' );
		if ( ! $t || ( $d && $a < $d ) || ( $p && $a > $p ) ) { return; }
		$l = mro_set( 'anunt', 'link' ); $k = substr( md5( $t ), 0, 8 );
		echo '<div class="mro-anunt" data-cheie="' . esc_attr( $k ) . '"><p>' . ( $l ? '<a href="' . esc_url( $l ) . '">' . esc_html( $t ) . '</a>' : esc_html( $t ) ) . '</p><button type="button" aria-label="Ascunde anunțul">' . mro_icon( 'x' ) . '</button></div><script>try{if(localStorage.getItem("mro_anunt")===\'"' . esc_js( $k ) . '"\')document.currentScript.previousElementSibling.hidden=true}catch(e){}</script>'; // phpcs:ignore
	} ),
);
