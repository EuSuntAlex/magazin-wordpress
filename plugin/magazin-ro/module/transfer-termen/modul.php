<?php
/**
 * Transferul bancar are termen: un memento, apoi anulare, ca produsele sa nu stea blocate de o comanda uitata. WooCommerce anuleaza singur
 * doar „Plată în așteptare”, nu si „În așteptare”, unde stau transferurile. Se numara zilele lucratoare. Termenul promis se scrie in comanda,
 * deci o setare schimbata mai tarziu nu il schimba, iar comenzile de dinainte de pornirea functiei nu se ating.
 */
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_transferuri' ) ) {
	/** Pana cand se poate plati: „joi, 7 ianuarie”, sau '' daca nu are termen. */
	function mro_plata_pana( WC_Order $o ): string {
		$t = (string) $o->get_meta( '_mro_plata_pana' ); return preg_match( '/^\d{4}-\d\d-\d\d$/', $t ) ? wp_date( 'l, j F', ( new DateTimeImmutable( "$t 12:00", wp_timezone() ) )->getTimestamp() ) : '';
	}
	/** Datele pentru transfer, asa cum se scriu in aplicatia bancii. */
	function mro_date_plata( WC_Order $o ): string {
		$r = array( 'Suma' => wp_strip_all_tags( wc_price( $o->get_total(), array( 'currency' => $o->get_currency() ) ) ) );
		foreach ( (array) get_option( 'woocommerce_bacs_accounts', array() ) as $c ) {
			if ( empty( $c['iban'] ) ) { continue; }
			$r += array( 'Către' => $c['account_name'] ?? '', 'IBAN' => $c['iban'], 'Banca' => $c['bank_name'] ?? '' ); break;
		}
		$r['Detalii plată'] = 'Comanda ' . $o->get_order_number(); $h = '';
		foreach ( array_filter( $r ) as $k => $v ) { $h .= '<li>' . esc_html( $k ) . ': <strong>' . esc_html( html_entity_decode( $v, ENT_QUOTES, 'UTF-8' ) ) . '</strong></li>'; }
		return "<ul class=\"mro-date-plata\">$h</ul>";
	}
	function mro_memento_plata( WC_Order $o ): bool { return mro_in_limba( mro_limba_comenzii( $o ), fn() => mro_memento_scrie( $o ) ); }
	function mro_memento_scrie( WC_Order $o ): bool {
		$p = mro_plata_pana( $o ); $n = esc_html( $o->get_order_number() ); $link = function_exists( 'mro_urmarire_url' ) && mro_activ( 'urmarire' ) ? mro_urmarire_url( $o ) : ( $o->get_customer_id() ? $o->get_view_order_url() : '' );
		return mro_email( $o->get_billing_email(), "Comanda $n așteaptă plata", $p ? "Mai poți plăti până $p" : 'Comanda ta așteaptă plata',
			'<p>' . ( $o->get_billing_first_name() ? 'Bună ' . esc_html( $o->get_billing_first_name() ) . ',' : 'Bună,' ) . "</p><p>Nu am primit încă plata pentru comanda $n. " . ( $p ? 'Ținem produsele deoparte până ' . esc_html( $p ) . ', apoi anulăm comanda.' : 'O pregătim imediat ce ajung banii.' ) . '</p>'
			. mro_date_plata( $o ) . '<p>Dacă ai plătit deja, nu mai ai nimic de făcut: un transfer ajunge de obicei în ziua lucrătoare următoare.</p>' . ( $link ? mro_buton_email( $link, 'Vezi comanda' ) : '' ) );
	}
	/**
	 * Ziua in care se anuleaza: urmatoarea zi lucratoare de dupa termen, seara. Un transfer trimis in ultima zi ajunge abia atunci, iar magazinul
	 * are toata ziua sa il vada in cont si sa treaca comanda in „In procesare”. Cat magazinul e in vacanta nu are cine sa se uite, deci se asteapta.
	 */
	function mro_transfer_anulare( string $termen ): string { return mro_adauga_zile_lucratoare( new DateTimeImmutable( $termen, wp_timezone() ), 1, true )->format( 'Y-m-d' ); }
	function mro_transferuri_neplatite(): array { return wc_get_orders( array( 'type' => 'shop_order', 'status' => 'on-hold', 'payment_method' => 'bacs', 'limit' => -1 ) ); }
	/** Ce e de facut acum cu o comanda neplatita: „memento”, „anulare” sau nimic. */
	function mro_transfer_pas( WC_Order $o, DateTimeImmutable $acum ): string {
		$azi = $acum->format( 'Y-m-d' ); $ora = (int) $acum->format( 'G' ); $t = (string) $o->get_meta( '_mro_plata_pana' ); $m = (string) $o->get_meta( '_mro_memento_la' );
		if ( $m && '' === (string) $o->get_meta( '_mro_memento' ) && $azi >= $m ) { return $ora < 9 || $ora > 19 ? '' : 'memento'; }
		$u = $t ? mro_transfer_anulare( $t ) : ''; if ( ! $u || $azi < $u || $azi === $u && $ora < 18 ) { return ''; }
		return function_exists( 'mro_awb_al' ) && mro_awb_al( $o )[0] ? '' : 'anulare'; // cu coletul facut deja, hotaraste magazinul
	}
	/** In fiecare ora: mementourile, ziua, si anularile, seara. Pana ii vine randul, o comanda poate ai trecut-o tu ca platita, deci se citeste din nou. */
	function mro_transferuri(): void {
		$acum = current_datetime(); $azi = $acum->format( 'Y-m-d' );
		foreach ( mro_transferuri_neplatite() as $o ) {
			$o = '' === mro_transfer_pas( $o, $acum ) ? null : mro_mai_e( $o, 'on-hold' ); $pas = $o ? mro_transfer_pas( $o, $acum ) : '';
			if ( 'memento' === $pas ) {
				// Daca mementoul a intarziat (magazinul nu a rulat cateva zile), clientul mai primeste o zi lucratoare: nu anulam pe cineva nepus in garda.
				$t = (string) $o->get_meta( '_mro_plata_pana' ); if ( $t && $azi >= $t ) { $o->update_meta_data( '_mro_plata_pana', mro_adauga_zile_lucratoare( $acum, 1 )->format( 'Y-m-d' ) ); }
				$o->update_meta_data( '_mro_memento', $azi ); $o->save(); mro_memento_plata( $o ); $o->add_order_note( 'Am trimis clientului un memento de plată.' );
			} elseif ( 'anulare' === $pas ) { $o->update_meta_data( '_mro_neplatita', 1 ); $o->set_status( 'cancelled', 'Plata prin transfer nu a ajuns până ' . mro_plata_pana( $o ) . '.' ); $o->save(); }
		}
	}
}
return array(
	'titlu' => 'Termen la transferul bancar', 'grup' => 'comanda',
	'descriere' => 'Clientul vede până când poate plăti prin transfer, primește un memento, iar comanda neplătită se anulează și produsele revin în stoc. Zilele sunt lucrătoare. Termenul unei comenzi se schimbă din pagina ei.',
	'setari' => array(
		'termen'  => array( 'eticheta' => 'Termen de plată (zile lucrătoare; 0 = nu se anulează)', 'tip' => 'numar', 'implicit' => 5, 'pas' => '1', 'ajutor' => 'Comanda se anulează în seara următoarei zile lucrătoare, ca să ajungă și banii trimiși în ultima zi.' ),
		'memento' => array( 'eticheta' => 'Memento după (zile lucrătoare; 0 = fără)', 'tip' => 'numar', 'implicit' => 2, 'pas' => '1' ),
	),
	'porneste' => function () {
		mro_cron( 'mro_transferuri', 'hourly' ); add_action( 'mro_transferuri', 'mro_transferuri' );
		add_action( 'woocommerce_order_status_on-hold', function ( $id, $o ) {
			if ( 'bacs' !== $o->get_payment_method() ) { return; }
			foreach ( array( '_mro_plata_pana' => 'termen', '_mro_memento_la' => 'memento' ) as $k => $s ) { $z = (int) mro_set( 'transfer-termen', $s ); $z > 0 ? $o->update_meta_data( $k, mro_adauga_zile_lucratoare( current_datetime(), $z )->format( 'Y-m-d' ) ) : $o->delete_meta_data( $k ); }
			$o->delete_meta_data( '_mro_memento' ); $o->save();
		}, 5, 2 );
		add_filter( 'woocommerce_gateway_description', function ( $d, $id ) { $z = (int) mro_set( 'transfer-termen', 'termen' ); return 'bacs' === $id && $z > 0 ? trim( "$d Poți plăti în " . mro_cate( $z, 'zi lucrătoare', 'zile lucrătoare' ) . '.' ) : $d; }, 10, 2 );
		add_shortcode( 'termen_transfer', function () { $z = (int) mro_set( 'transfer-termen', 'termen' ); return $z > 0 && 'yes' === ( get_option( 'woocommerce_bacs_settings', array() )['enabled'] ?? '' ) ? 'Dacă alegi transferul bancar, banii trebuie să ajungă în ' . mro_cate( $z, 'zi lucrătoare', 'zile lucrătoare' ) . '. Dacă nu ajung, anulăm comanda și te anunțăm pe email.' : ''; } );
		$text = fn( $o ) => $o && $o->has_status( 'on-hold' ) && 'bacs' === $o->get_payment_method() && mro_plata_pana( $o ) ? '<strong>Poți plăti până ' . esc_html( mro_plata_pana( $o ) ) . '.</strong> Dacă banii nu ajung, anulăm comanda, ca produsele să poată fi cumpărate de altcineva.' : '';
		add_action( 'woocommerce_thankyou_bacs', function ( $id ) use ( $text ) { $t = $text( wc_get_order( $id ) ); echo $t ? "<p class=\"mro-termen\">$t</p>" : ''; }, 5 ); // phpcs:ignore
		add_action( 'woocommerce_email_before_order_table', function ( $o, $admin, $simplu ) use ( $text ) {
			$t = $admin ? '' : $text( $o );
			if ( ! $admin && $o->has_status( 'cancelled' ) && $o->get_meta( '_mro_neplatita' ) ) { $t = 'Nu am primit plata până ' . esc_html( mro_plata_pana( $o ) ) . '. Dacă ai trimis-o între timp, răspunde la acest email și refacem comanda.'; }
			echo $t ? ( $simplu ? wp_strip_all_tags( $t ) . "\n\n" : "<p>$t</p>" ) : ''; // phpcs:ignore
		}, 9, 3 );
		// In cont, WooCommerce nu arata datele contului bancar; cine a pierdut emailul le gaseste aici.
		add_action( 'woocommerce_view_order', function ( $id ) use ( $text ) { $o = wc_get_order( $id ); if ( $o && $o->has_status( 'on-hold' ) && 'bacs' === $o->get_payment_method() ) { echo '<div class="mro-termen">' . ( $text( $o ) ? '<p>' . $text( $o ) . '</p>' : '' ) . mro_date_plata( $o ) . '</div>'; } }, 4 ); // phpcs:ignore
		add_filter( 'mro_de_facut', function ( $l ) {
			$azi = current_datetime()->format( 'Y-m-d' ); $n = count( array_filter( mro_transferuri_neplatite(), fn( $o ) => ( $t = (string) $o->get_meta( '_mro_plata_pana' ) ) && $azi >= mro_transfer_anulare( $t ) ) );
			$l[] = array( $n, 'transfer care se anulează în seara asta', 'transferuri care se anulează în seara asta', 'admin.php?page=wc-orders&status=wc-on-hold', 'Dacă banii au ajuns, treci comanda în „În procesare”.' ); return $l;
		} );
		// Termenul se poate muta din pagina comenzii, de exemplu pentru o institutie care plateste in 30 de zile.
		add_action( 'woocommerce_admin_order_data_after_order_details', function ( $o ) {
			if ( $o->has_status( 'on-hold' ) && 'bacs' === $o->get_payment_method() ) { woocommerce_wp_text_input( array( 'id' => '_mro_plata_pana', 'label' => 'Așteptăm plata până la (gol = fără termen)', 'type' => 'date', 'value' => (string) $o->get_meta( '_mro_plata_pana' ), 'wrapper_class' => 'form-field-wide' ) ); }
		} );
		add_action( 'woocommerce_process_shop_order_meta', function ( $id ) {
			$o = isset( $_POST['_mro_plata_pana'] ) ? wc_get_order( $id ) : null; $t = mro_cere( '_mro_plata_pana' ); // phpcs:ignore
			if ( $o && $t !== (string) $o->get_meta( '_mro_plata_pana' ) && ( '' === $t || preg_match( '/^\d{4}-\d\d-\d\d$/', $t ) ) ) { $t ? $o->update_meta_data( '_mro_plata_pana', $t ) : $o->delete_meta_data( '_mro_plata_pana' ); $o->save(); }
		}, 30 );
	},
);
