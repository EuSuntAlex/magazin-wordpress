<?php
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Buton WhatsApp', 'grup' => 'marketing', 'descriere' => 'Buton fix pentru WhatsApp. Pe pagina unui produs, mesajul începe cu numele și linkul lui. Apare doar dacă scrii numărul.',
	'setari' => array( 'numar' => array( 'eticheta' => 'Număr WhatsApp', 'tip' => 'text', 'implicit' => '', 'ajutor' => 'De exemplu 0722 123 456' ), 'text' => array( 'eticheta' => 'Mesajul de început', 'tip' => 'text', 'implicit' => 'Bună! Am o întrebare.' ) ),
	'porneste' => fn() => add_action( 'wp_footer', function () {
		$n = preg_replace( '/\D/', '', (string) mro_set( 'whatsapp', 'numar' ) ); if ( strlen( $n ) < 9 || is_checkout() ) { return; }
		$n = preg_replace( '/^0(?=[237]\d{8}$)/', '40', $n ); $m = is_product() ? 'Bună! Mă interesează ' . get_the_title( get_queried_object_id() ) . ': ' . get_permalink( get_queried_object_id() ) : mro_set( 'whatsapp', 'text' );
		echo '<a class="mro-wa" href="' . esc_url( "https://wa.me/$n?text=" . rawurlencode( html_entity_decode( $m ) ) ) . '" target="_blank" rel="noopener" aria-label="Scrie-ne pe WhatsApp">' . mro_icon( 'whatsapp' ) . '</a>'; // phpcs:ignore
	} ),
);
