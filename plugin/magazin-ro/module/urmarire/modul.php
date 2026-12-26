<?php
/**
 * Pagina „Unde e comanda mea”: numarul comenzii si emailul, fara cont. Din emailuri se ajunge direct, printr-un link semnat. Arata starea,
 * coletul si produsele, dar nu adresa si telefonul: linkul dintr-un email poate fi trimis mai departe.
 */
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_urmarire_url' ) ) {
	function mro_urmarire_url( WC_Order $o ): string { $p = mro_pagina_url( 'unde-e-comanda-mea' ); return $p ? add_query_arg( 'urmareste', $o->get_id() . '-' . mro_semneaza( 'urmarire|' . $o->get_id() ), $p ) : ''; }

	/** Comanda ceruta: din linkul semnat sau din formular. Intoarce si mesajul de afisat. */
	function mro_urmarire_ceruta(): array {
		static $r = null; if ( null !== $r ) { return $r; } $r = array( null, '' );
		if ( preg_match( '/^(\d+)-([a-f0-9]{24})$/', mro_cere( 'urmareste' ), $m ) ) {
			$o = hash_equals( mro_semneaza( "urmarire|$m[1]" ), $m[2] ) ? wc_get_order( (int) $m[1] ) : null; return $r = $o instanceof WC_Order ? array( $o, '' ) : array( null, 'Linkul nu mai e bun. Scrie numărul comenzii și emailul.' );
		}
		if ( ! isset( $_POST['mro_comanda'] ) ) { return $r; } // phpcs:ignore
		if ( mro_prea_des( 'urmarire', 15, 10 * MINUTE_IN_SECONDS ) ) { return $r = array( null, 'Prea multe încercări. Așteaptă 10 minute.' ); }
		$n = preg_replace( '/\D/', '', mro_cere( 'mro_comanda' ) ); $e = strtolower( sanitize_email( mro_cere( 'mro_email' ) ) );
		$o = $n && $e ? wc_get_order( apply_filters( 'woocommerce_shortcode_order_tracking_order_id', (int) $n ) ) : null; // filtrul e pentru pluginurile care dau alte numere comenzilor
		return $r = $o instanceof WC_Order && strtolower( $o->get_billing_email() ) === $e ? array( $o, '' ) : array( null, 'Nu găsim o comandă cu acest număr și acest email. Le găsești în emailul de confirmare: numărul e în subiect.' );
	}

	/** Pasii comenzii: [titlu, facut | acum | urmeaza, detaliu]. Gol cand comanda nu mai merge spre client. */
	function mro_pasi_comanda( WC_Order $o ): array {
		$s = $o->get_status(); $z = fn( $d ) => $d ? wp_date( 'j F', $d instanceof WC_DateTime ? $d->getTimestamp() : (int) $d ) : ''; $plata = in_array( $s, array( 'pending', 'on-hold' ), true );
		if ( ! $plata && ! in_array( $s, array( 'processing', 'expediata', 'completed' ), true ) ) { return array(); }
		$ridica = mro_e_ridicare( $o ); $curier = ! $ridica && $o->get_shipping_methods(); $gata = $ridica && $o->get_meta( '_mro_de_ridicat' ); $n = $plata ? 1 : ( 'processing' === $s && ! $gata ? 2 : ( 'completed' === $s ? 9 : 3 ) );
		$pana = function_exists( 'mro_plata_pana' ) && mro_activ( 'transfer-termen' ) ? mro_plata_pana( $o ) : ''; $est = (string) $o->get_meta( '_mro_livrare_estimata' );
		$colet = function_exists( 'mro_colet_text' ) ? mro_colet_text( $o ) : '';
		$l = array( array( 'Am primit comanda', $z( $o->get_date_created() ) ) );
		$l[] = apply_filters( 'mro_pas_plata', $plata ? array( 'Așteptăm plata', $pana ? "până $pana" : '' ) : ( 'cod' === $o->get_payment_method() || ! (float) $o->get_total() ? null : array( 'Am primit plata', $z( $o->get_date_paid() ) ) ), $o );
		$l[] = array( 'Pregătim comanda', '' );
		if ( $curier ) { $l[] = array( 'E la curier', 3 === $n ? $colet : $z( $o->get_meta( '_mro_plecata' ) ) ); }
		if ( $ridica ) { $l[] = array( 'Te așteaptă la noi', $n < 3 && $est && ! $plata ? "de $est" : '' ); }
		$l[] = array( $curier ? 'A ajuns la tine' : ( $ridica ? 'Ai ridicat-o' : 'Finalizată' ), $n > 3 ? $z( $o->get_date_completed() ) : ( $curier && $est && ! $plata ? "estimat $est" : '' ) );
		$r = array(); foreach ( $l as $i => $x ) { if ( $x ) { $r[] = array( $x[0], $i < $n || $n > 3 ? 'facut' : ( $i === $n ? 'acum' : 'urmeaza' ), $x[1] ); } }
		return $r;
	}

	function mro_pasi_html( WC_Order $o ): string {
		$h = ''; foreach ( mro_pasi_comanda( $o ) as $x ) { $h .= '<li class="' . esc_attr( $x[1] ) . '"' . ( 'acum' === $x[1] ? ' aria-current="step"' : '' ) . '><strong>' . esc_html( $x[0] ) . '</strong>' . ( 'facut' === $x[1] ? '<span class="mro-ascuns"> (făcut)</span>' : '' ) . ( $x[2] ? '<span>' . esc_html( $x[2] ) . '</span>' : '' ) . '</li>'; }
		return $h ? "<ol class=\"mro-pasi\">$h</ol>" : '';
	}

	function mro_urmarire_html( WC_Order $o ): string {
		$s = $o->get_status(); $h = mro_pasi_html( $o );
		$fara = array( 'cancelled' => 'Comanda a fost anulată.', 'refunded' => 'Ți-am dat banii înapoi pentru comanda asta.', 'failed' => 'Plata nu a reușit, deci comanda nu a pornit.', 'refuzata' => 'Coletul nu a fost ridicat și se întoarce la noi. Dacă îl mai vrei, scrie-ne.', 'returnata' => 'Coletul s-a întors la noi. Dacă îl mai vrei, scrie-ne.' )[ $s ] ?? '';
		if ( ! $h ) { $h = '<p class="mro-urmarire__mesaj">' . esc_html( apply_filters( 'mro_urmarire_mesaj', $fara ?: wc_get_order_status_name( $s ), $o ) ) . '</p>'; }
		if ( $o->needs_payment() && function_exists( 'mro_plata_url' ) && mro_activ( 'plata-card' ) ) {
			$h .= '<p>' . ( 'failed' === $s ? 'Am păstrat-o: o poți plăti cu alt card sau în alt fel.' : 'Dacă ai plătit deja, nu plăti din nou: confirmarea băncii poate întârzia.' ) . '</p><p><a class="mro-buton" href="' . esc_url( mro_plata_url( $o ) ) . '">Plătește comanda</a></p>';
		}
		if ( function_exists( 'mro_awb_html' ) && mro_activ( 'awb' ) ) {
			$a = in_array( $s, array( 'expediata', 'completed', 'processing' ), true ) ? mro_awb_html( $o ) : ( 'refuzata' === $s ? mro_awb_link( $o ) : '' ); // la refuz, mesajul de sus spune deja ca se intoarce
			$h .= $a ? '<p>' . ( 'refuzata' === $s ? 'AWB ' : '' ) . "$a</p>" : '';
		}
		return (string) apply_filters( 'mro_urmarire_jos', $h, $o ); // de exemplu, unde a ajuns returul
	}
}
return array(
	'titlu' => 'Unde e comanda mea', 'grup' => 'comanda',
	'descriere' => 'Pagină în care clientul își vede comanda cu numărul și emailul, fără cont: ce s-a făcut, unde e coletul și până când poate plăti. Emailurile de comandă duc direct la ea. Nu arată adresa și telefonul.',
	'activare' => fn() => mro_pagina( 'unde-e-comanda-mea', 'Unde e comanda mea', '<!-- wp:shortcode -->[urmarire_comanda]<!-- /wp:shortcode -->' ),
	'porneste' => function () {
		add_shortcode( 'urmarire_comanda', function () {
			list( $o, $m ) = mro_urmarire_ceruta(); $h = '<div class="mro-urmarire">';
			if ( $o ) {
				$h .= '<h2>Comanda ' . esc_html( $o->get_order_number() ) . '</h2>' . mro_urmarire_html( $o ) . '<table class="mro-tabel"><tbody>';
				foreach ( $o->get_items() as $i ) { $h .= '<tr><td>' . esc_html( $i->get_name() ) . '</td><td>' . (int) $i->get_quantity() . ' buc.</td></tr>'; }
				if ( $o->get_shipping_method() ) { $h .= '<tr><th scope="row">Livrare</th><td>' . esc_html( $o->get_shipping_method() ) . '</td></tr>'; }
				$h .= '<tr><th scope="row">Plată</th><td>' . esc_html( mro_e_schimb( $o ) ? 'Schimb, nu ai nimic de plătit' : ( $o->get_payment_method_title() ?: 'nu e nevoie' ) ) . '</td></tr><tr><th scope="row">Total</th><td>' . wp_kses_post( $o->get_formatted_order_total() ) . '</td></tr></tbody></table>';
				if ( $o->has_status( 'on-hold' ) && 'bacs' === $o->get_payment_method() && function_exists( 'mro_date_plata' ) && mro_activ( 'transfer-termen' ) ) { $h .= '<h3>Datele pentru plată</h3>' . mro_date_plata( $o ); }
				return $h . '<p><a href="' . esc_url( mro_pagina_url( 'unde-e-comanda-mea' ) ) . '">Caută altă comandă</a></p></div>';
			}
			return $h . '<p>Scrie numărul comenzii și emailul cu care ai comandat. Nu ai nevoie de cont.</p>' . ( $m ? '<p class="mro-mesaj" data-tip="rau" role="alert">' . esc_html( $m ) . '</p>' : '' )
				. '<form method="post" action="' . esc_url( mro_pagina_url( 'unde-e-comanda-mea' ) ) . '"><p><label for="mro-u-nr">Numărul comenzii</label><input class="mro-camp" type="text" inputmode="numeric" id="mro-u-nr" name="mro_comanda" required value="' . esc_attr( mro_cere( 'mro_comanda' ) ) . '"></p><p><label for="mro-u-em">Emailul</label><input class="mro-camp" type="email" id="mro-u-em" name="mro_email" autocomplete="email" required value="' . esc_attr( mro_cere( 'mro_email' ) ) . '"></p><p><button class="mro-buton">Vezi comanda</button></p></form></div>';
		} );
		add_shortcode( 'urmarire_link', fn() => 'Când vrei să vezi unde a ajuns, scrii numărul comenzii și emailul pe pagina <a href="' . esc_url( mro_pagina_url( 'unde-e-comanda-mea' ) ) . '">Unde e comanda mea</a>. Nu ai nevoie de cont.' );
		// Raspunsul e al unui singur client: nu se tine in cache si nu se indexeaza.
		add_action( 'template_redirect', function () {
			$p = (int) ( get_option( 'mro_pagini', array() )['unde-e-comanda-mea'] ?? 0 ); if ( ! $p || ! is_page( $p ) || ! mro_cere( 'urmareste' ) && ! isset( $_POST['mro_comanda'] ) ) { return; } // phpcs:ignore
			nocache_headers(); header( 'Referrer-Policy: same-origin' ); if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); } add_filter( 'wp_robots', 'wp_robots_no_robots' );
		} );
		add_action( 'woocommerce_email_after_order_table', function ( $o, $admin, $text ) {
			$u = $admin || ! $o->has_status( array( 'on-hold', 'processing', 'expediata' ) ) ? '' : mro_urmarire_url( $o ); if ( ! $u ) { return; }
			echo $text ? "\nUnde e comanda mea: " . esc_url( $u ) . "\n" : '<p>Vezi oricând ce se întâmplă cu ea: <a href="' . esc_url( $u ) . '">unde e comanda mea</a>.</p>'; // phpcs:ignore
		}, 15, 3 );
		// Aceiasi pasi si in cont, pe pagina comenzii.
		add_action( 'woocommerce_view_order', function ( $id ) { $o = wc_get_order( $id ); echo $o ? mro_pasi_html( $o ) : ''; }, 3 ); // phpcs:ignore
	},
);
