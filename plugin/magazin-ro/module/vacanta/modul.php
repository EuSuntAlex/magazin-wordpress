<?php
/**
 * Vacanta magazinului: o perioada in care nu pleaca nimic. Ziua de livrare se muta singura, clientul afla de pe site si din email, iar ce se face
 * automat, dar cere un om in magazin (AWB, anularea transferurilor neplatite), asteapta. Optional, magazinul nu primeste comenzi.
 */
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_vacanta' ) ) {
	/** Zilele scrise in setari: [prima, ultima], ca „2027-03-08”. Raman valabile si dupa ce a trecut, pentru termenele care au picat in ea. */
	function mro_vacanta_zile(): array { $a = (string) mro_set( 'vacanta', 'de_la' ); $b = (string) mro_set( 'vacanta', 'pana' ); return $a && $b && $a <= $b ? array( $a, $b ) : array(); }
	/** Vacanta de acum sau cea care urmeaza; gol daca a trecut. */
	function mro_vacanta(): array { $v = mro_vacanta_zile(); return $v && $v[1] >= current_datetime()->format( 'Y-m-d' ) ? $v : array(); }
	function mro_in_vacanta( string $zi = '' ): bool { $v = mro_vacanta_zile(); $zi = $zi ?: current_datetime()->format( 'Y-m-d' ); return $v && $zi >= $v[0] && $zi <= $v[1]; }
	function mro_vacanta_opreste(): bool { return mro_set( 'vacanta', 'opreste' ) && mro_in_vacanta(); }
	/** Prima zi in care pleaca din nou colete, la ora 8. */
	function mro_vacanta_din(): DateTimeImmutable { return mro_adauga_zile_lucratoare( new DateTimeImmutable( mro_vacanta_zile()[1] . ' 08:00', wp_timezone() ), 1 ); }
	function mro_vacanta_zi( string $zi, string $cum = 'j F' ): string { return wp_date( $cum, ( new DateTimeImmutable( "$zi 12:00", wp_timezone() ) )->getTimestamp() ); }
	/** „Suntem în vacanță până pe 14 martie” sau „Între 8 și 14 martie suntem în vacanță”. */
	function mro_vacanta_cand(): string {
		list( $a, $b ) = mro_vacanta(); $z = 'mro_vacanta_zi';
		if ( $a === $b ) { return mro_in_vacanta() ? 'Azi nu lucrăm' : 'Pe ' . $z( $a ) . ' nu lucrăm'; }
		return mro_in_vacanta() ? 'Suntem în vacanță până pe ' . $z( $b ) : 'Între ' . $z( $a, substr( $a, 0, 7 ) === substr( $b, 0, 7 ) ? 'j' : 'j F' ) . ' și ' . $z( $b ) . ' suntem în vacanță';
	}
	/** Anuntul scris singur, dupa cat e de aproape vacanta si daca se mai primesc comenzi. */
	function mro_vacanta_text(): string {
		if ( ! mro_vacanta() ) { return ''; } $acum = mro_in_vacanta(); $din = wp_date( 'j F', mro_vacanta_din()->getTimestamp() );
		if ( mro_set( 'vacanta', 'opreste' ) ) { return mro_vacanta_cand() . ( $acum ? '. Primim din nou comenzi din ' . wp_date( 'j F', ( new DateTimeImmutable( mro_vacanta()[1] . ' 12:00', wp_timezone() ) )->modify( '+1 day' )->getTimestamp() ) : ' și nu primim comenzi' ) . '.'; }
		return mro_vacanta_cand() . ( $acum ? ". Poți comanda, iar coletele pleacă din $din." : ". Coletele pleacă din nou din $din." );
	}
	/** Ce se arata acum in bara de sus: anuntul tau sau cel scris singur, cu cateva zile inainte. */
	function mro_vacanta_anunt(): string {
		$v = mro_vacanta(); if ( ! $v || current_datetime()->modify( '+' . (int) mro_set( 'vacanta', 'anunta' ) . ' days' )->format( 'Y-m-d' ) < $v[0] ) { return ''; }
		return trim( (string) mro_set( 'vacanta', 'mesaj' ) ) ?: mro_vacanta_text();
	}
	/** Ziua in care ar pleca cosul de acum, daca pleaca abia dupa vacanta; altfel gol. */
	function mro_vacanta_cos(): string {
		$v = mro_vacanta(); if ( ! $v || ! WC()->cart || ! WC()->cart->needs_shipping() ) { return ''; }
		$d = function_exists( 'mro_livrare_plecare' ) && mro_activ( 'livrare-estimata' ) ? mro_livrare_plecare( mro_livrare_pregatire( WC()->cart->get_cart() ) )[0]->format( 'Y-m-d' ) : ( mro_in_vacanta() ? mro_vacanta_din()->format( 'Y-m-d' ) : '' );
		return $d > $v[1] ? $d : '';
	}
	/** Ce ii spunem celui care a comandat si trebuie sa astepte: comanda lui are scrisa ziua plecarii. */
	function mro_vacanta_comanda( WC_Order $o ): string {
		$d = (string) $o->get_meta( '_mro_pleaca_din' ); if ( ! mro_vacanta() || ! $d || $d < current_datetime()->format( 'Y-m-d' ) || ! $o->has_status( array( 'pending', 'on-hold', 'processing' ) ) ) { return ''; }
		return mro_vacanta_cand() . ', deci comanda ta ' . ( mro_e_ridicare( $o ) ? 'e gata din ' : 'pleacă din ' ) . mro_vacanta_zi( $d ) . '.';
	}
}
return array(
	'titlu' => 'Vacanță', 'grup' => 'comanda',
	'descriere' => 'Scrii prima și ultima zi în care nu lucrezi. Ziua de livrare se mută singură peste ele, iar clientul vede anunțul deasupra antetului, la comandă și în email. AWB-urile făcute singure și anularea transferurilor neplătite așteaptă până te întorci. Dacă vrei, magazinul nu primește comenzi cât lipsești.',
	'setari' => array(
		'de_la'   => array( 'eticheta' => 'Prima zi în care nu lucrezi', 'tip' => 'data', 'implicit' => '' ),
		'pana'    => array( 'eticheta' => 'Ultima zi în care nu lucrezi', 'tip' => 'data', 'implicit' => '' ),
		'mesaj'   => array( 'public' => 1, 'eticheta' => 'Mesaj (gol = se scrie singur)', 'tip' => 'text', 'implicit' => '', 'ajutor' => 'Scris singur, arată așa: „Suntem în vacanță până pe 14 martie. Poți comanda, iar coletele pleacă din 15 martie.”' ),
		'anunta'  => array( 'eticheta' => 'Anunță cu câte zile înainte', 'tip' => 'numar', 'implicit' => 7, 'pas' => '1' ),
		'opreste' => array( 'eticheta' => 'Oprește comenzile cât ține', 'tip' => 'da_nu', 'implicit' => 0, 'ajutor' => 'Produsele se văd, dar fără butonul de coș. Coșurile începute rămân. Din panou poți scrie comenzi în continuare.' ),
	),
	'porneste' => function () {
		add_filter( 'mro_lucram', fn( $da, $d ) => $da && ! mro_in_vacanta( $d->format( 'Y-m-d' ) ), 10, 2 );
		add_filter( 'mro_bara_ocupata', fn( $x ) => $x || '' !== mro_vacanta_anunt() );
		add_action( 'mro_zona_antet', function () { $t = mro_vacanta_anunt(); echo $t ? mro_bara( $t ) : ''; }, 5 ); // phpcs:ignore

		// O comanda care pleaca abia dupa vacanta tine minte ziua: emailul se citeste si peste o saptamana.
		add_action( 'woocommerce_checkout_create_order', function ( $o ) { $d = mro_vacanta_cos(); if ( $d ) { $o->update_meta_data( '_mro_pleaca_din', $d ); } }, 20 );
		// La comanda antetul e fara bara de sus: motivul sta sub ziua mutata.
		add_action( 'woocommerce_review_order_after_shipping', function () {
			$d = mro_vacanta_cos(); if ( ! $d ) { return; } $r = str_starts_with( mro_livrare_aleasa(), 'local_pickup' );
			echo '<tr class="mro-vacanta-rand"><td colspan="2">' . esc_html( mro_vacanta_cand() . ', deci comanda ' . ( $r ? 'e gata din ' : 'pleacă din ' ) . mro_vacanta_zi( $d ) . '.' ) . '</td></tr>';
		}, 20 );
		add_action( 'woocommerce_email_before_order_table', function ( $o, $admin, $simplu ) { $t = $admin ? '' : mro_vacanta_comanda( $o ); echo $t ? ( $simplu ? "$t\n\n" : '<p><strong>' . esc_html( $t ) . '</strong></p>' ) : ''; }, 8, 3 ); // phpcs:ignore
		add_action( 'woocommerce_thankyou', function ( $id ) { $o = wc_get_order( $id ); $t = $o ? mro_vacanta_comanda( $o ) : ''; echo $t ? '<p class="mro-vacanta">' . esc_html( $t ) . '</p>' : ''; }, 4 );
		add_action( 'mro_dupa_durata', function () { $t = mro_vacanta() ? mro_vacanta_text() : ''; echo $t ? '<p><strong>' . esc_html( $t ) . '</strong></p>' : ''; } ); // pe pagina Livrare

		// Comenzile oprite: produsul se vede, cosul ramane, comanda nu pleaca nici dintr-o pagina ramasa deschisa.
		add_filter( 'mro_comenzi_oprite', fn( $x ) => $x || mro_vacanta_opreste() );
		foreach ( array( 'woocommerce_is_purchasable', 'woocommerce_variation_is_purchasable' ) as $f ) { add_filter( $f, fn( $da ) => $da && ! mro_comenzi_oprite(), 50 ); }
		add_filter( 'woocommerce_cart_item_is_purchasable', fn( $da ) => $da || mro_comenzi_oprite() );
		add_filter( 'woocommerce_cart_product_cannot_be_purchased_message', fn( $m ) => mro_comenzi_oprite() ? mro_vacanta_text() : $m );
		add_action( 'wp', function () {
			if ( ! mro_comenzi_oprite() ) { return; }
			foreach ( array( 'variable', 'grouped' ) as $t ) { remove_action( "woocommerce_{$t}_add_to_cart", "woocommerce_{$t}_add_to_cart", 30 ); }
			remove_action( 'woocommerce_proceed_to_checkout', 'woocommerce_button_proceed_to_checkout', 20 );
		} );
		add_action( 'mro_zona_produs-cos', function ( $p ) { if ( $p && ! $p->is_type( 'external' ) && mro_comenzi_oprite() ) { echo '<p class="mro-vacanta">' . esc_html( mro_vacanta_text() ) . '</p>'; } }, 1 );
		add_action( 'woocommerce_check_cart_items', function () { if ( mro_comenzi_oprite() && ! wc_has_notice( mro_vacanta_text(), 'error' ) ) { wc_add_notice( mro_vacanta_text(), 'error' ); } } );
		add_action( 'template_redirect', function () { if ( mro_comenzi_oprite() && is_checkout() && ! is_wc_endpoint_url() && ! WC()->cart->is_empty() ) { wp_safe_redirect( wc_get_cart_url() ); exit; } } );
		// Cu comenzile oprite, nici feedul pentru Google si Meta nu mai spune ca produsele se pot cumpara: se reface la inceput, la sfarsit si cand schimbi zilele.
		add_action( 'update_option_mro_setari', function ( $v, $n ) {
			$v = $v['vacanta'] ?? array(); $n = $n['vacanta'] ?? array(); if ( $v === $n || empty( $v['opreste'] ) && empty( $n['opreste'] ) ) { return; } wp_unschedule_hook( 'mro_vacanta_prag' ); $z = mro_vacanta(); $l = array( 'now' );
			if ( $z && ! empty( $n['opreste'] ) ) { $l = array( 'now', "$z[0] 00:05", "$z[1] 00:05 +1 day" ); } foreach ( $l as $t ) { $t = ( new DateTimeImmutable( $t, wp_timezone() ) )->getTimestamp(); if ( $t > time() - MINUTE_IN_SECONDS ) { wp_schedule_single_event( $t, 'mro_vacanta_prag', array( $t ) ); } }
		}, 10, 2 );

		add_filter( 'mro_de_facut', function ( $l ) {
			$v = mro_vacanta(); if ( ! $v ) { return $l; } $acum = current_datetime()->setTime( 12, 0 ); $z = fn( $d ) => (int) round( ( ( new DateTimeImmutable( "$d 12:00", wp_timezone() ) )->getTimestamp() - $acum->getTimestamp() ) / DAY_IN_SECONDS ); $per = mro_vacanta_zi( $v[0] ) . ' – ' . mro_vacanta_zi( $v[1] );
			$l[] = mro_in_vacanta() ? array( $z( $v[1] ) + 1, 'zi până se termină vacanța', 'zile până se termină vacanța', 'admin.php?page=magazin-ro#modul-vacanta', $per . ( mro_vacanta_opreste() ? ', comenzile sunt oprite' : '' ) ) : array( $z( $v[0] ), 'zi până începe vacanța', 'zile până începe vacanța', 'admin.php?page=magazin-ro#modul-vacanta', $per ); return $l;
		} );
		add_filter( 'mro_verificare', function ( $r ) {
			$a = mro_set( 'vacanta', 'de_la' ); $b = mro_set( 'vacanta', 'pana' ); if ( ! $a && ! $b ) { return $r; }
			$e = array_filter( array( ! mro_vacanta_zile() ? 'Datele nu se potrivesc: scrie și prima, și ultima zi, în ordine.' : '', mro_vacanta_opreste() ? 'Magazinul e în vacanță până pe ' . mro_vacanta_zi( $b ) . ', iar comenzile sunt oprite.' : '' ) );
			if ( $e || mro_vacanta() ) { $r[] = mro_rand( 'Vacanța', $e, mro_vacanta() ? mro_vacanta_text() : '', 'lansare', 'admin.php?page=magazin-ro#modul-vacanta' ); } return $r;
		} );
	},
);
