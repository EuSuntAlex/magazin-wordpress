<?php
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Buton WhatsApp', 'grup' => 'marketing', 'descriere' => 'Buton fix pentru WhatsApp, care se dă la o parte când ar acoperi un buton sau un link. În coș e un rând sub total, iar la comandă lipsește. Pe pagina unui produs, mesajul începe cu numele și linkul lui. Apare doar dacă scrii numărul.',
	'setari' => array( 'numar' => array( 'eticheta' => 'Număr WhatsApp', 'tip' => 'text', 'implicit' => '', 'ajutor' => 'De exemplu 0722 123 456' ), 'text' => array( 'public' => 1, 'eticheta' => 'Mesajul de început', 'tip' => 'text', 'implicit' => 'Bună! Am o întrebare.' ) ),
	'porneste' => function () {
		$link = function ( string $clasa, string $continut, string $atribute = '' ): string {
			$n = preg_replace( '/\D/', '', (string) mro_set( 'whatsapp', 'numar' ) ); if ( strlen( $n ) < 9 ) { return ''; }
			$n = preg_replace( '/^0(?=[237]\d{8}$)/', '40', $n ); $m = is_product() ? mro_tradu( 'Bună! Mă interesează ' . get_the_title( get_queried_object_id() ) . ': ' ) . get_permalink( get_queried_object_id() ) : mro_tradu( (string) mro_set( 'whatsapp', 'text' ) );
			return '<a class="' . $clasa . '" href="' . esc_url( "https://wa.me/$n?text=" . rawurlencode( html_entity_decode( $m ) ) ) . '" target="_blank" rel="noopener"' . $atribute . '>' . mro_icon( 'whatsapp' ) . $continut . '</a>';
		};
		$cos = fn() => is_cart() && WC()->cart && ! WC()->cart->is_empty();
		add_action( 'wp_footer', fn() => is_checkout() || $cos() ? null : print $link( 'mro-wa', '', ' aria-label="Scrie-ne pe WhatsApp"' ) ); // phpcs:ignore
		// In cos, un buton plutitor ar sta peste „Continuă”; acolo e un rand sub total.
		add_action( 'woocommerce_after_cart_totals', function () use ( $link ) { $l = $link( 'mro-link', '<span>Întrebări? Scrie-ne pe WhatsApp</span>' ); if ( $l ) { echo '<p class="mro-wa-rand">' . $l . '</p>'; } } ); // phpcs:ignore
	},
);
