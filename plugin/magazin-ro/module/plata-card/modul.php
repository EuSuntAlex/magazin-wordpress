<?php
/**
 * Plata cu cardul, la fel pentru Stripe, PayU, Netopia sau alt procesator. Pluginul lor ia banii; aici e ce se intampla cand plata merge, pica sau
 * intarzie, ca omul sa nu piarda comanda si sa nu plateasca de doua ori. Ce stim despre fiecare procesator e in procesatoare.php.
 */
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/procesatoare.php';
if ( ! function_exists( 'mro_plata_online' ) ) {
	/** Comanda se plateste prin internet, nu la livrare sau prin transfer. */
	function mro_plata_online( WC_Order $o ): bool { return ! in_array( $o->get_payment_method(), array( '', 'cod', 'bacs', 'cheque', 'emag' ), true ); }
	/** Linkul de plata din emailuri. Semnatura arata ca a primit emailul, deci nu mai scrie adresa si nu se mai autentifica. */
	function mro_plata_url( WC_Order $o ): string { return add_query_arg( 'mro_p', mro_plata_semn( $o ), $o->get_checkout_payment_url() ); }
	function mro_plata_semn( WC_Order $o ): string { return mro_semneaza( 'plata|' . $o->get_id() . '|' . $o->get_order_key() ); }
	/** Clientul si magazinul afla o singura data, cu emailurile WooCommerce: daca le-ai oprit acolo, nu pleaca. In comanda, _mro_plata_esuata e „refuzata” pana atunci, apoi ora. */
	function mro_plata_esuata( $id ): void {
		$o = wc_get_order( $id ); if ( ! $o instanceof WC_Order || ! $o->has_status( 'failed' ) || is_numeric( $o->get_meta( '_mro_plata_esuata' ) ) ) { return; }
		$o->update_meta_data( '_mro_plata_esuata', time() ); $o->save();
		foreach ( WC()->mailer()->get_emails() as $e ) { if ( in_array( $e->id, array( 'customer_failed_order', 'failed_order' ), true ) ) { $e->trigger( $o->get_id(), $o ); } }
	}
}
return array(
	'titlu' => 'Plata cu cardul', 'grup' => 'comanda',
	'descriere' => 'O plată refuzată nu pierde comanda: clientul o reia pe loc sau din email, cu alt card ori în alt fel, fără să o refacă. Cât timp banca nu a răspuns, vede că așteptăm confirmarea. Contul și cheile se scriu în WooCommerce > Setări > Plăți.',
	'setari' => array(
		'procesator' => array( 'eticheta' => 'Procesatorul de plăți', 'tip' => 'alege', 'implicit' => '', 'optiuni' => array( '' => 'Niciunul' ) + array_map( fn( $p ) => $p['nume'], mro_procesatoare() ), 'ajutor' => 'Instalează întâi pluginul lui. La alegere, metoda lui pornește cu setările potrivite, iar cea de dinainte se oprește.' ),
		'titlu'      => array( 'public' => 1, 'eticheta' => 'Numele metodei, cum îl vede clientul', 'tip' => 'text', 'implicit' => 'Card online' ),
		'minute'     => array( 'eticheta' => 'Emailul despre plata refuzată pleacă după (minute)', 'tip' => 'numar', 'implicit' => 10, 'pas' => '1', 'ajutor' => 'Dacă plătește între timp, nu mai pleacă.' ),
	),
	'porneste' => function () {
		// Inaintea pluginului PayU: dupa ce porneste si el, orice scriere in setarile lui trece prin formularul lui, care ar porni la loc reclama la rate.
		add_action( 'admin_init', fn() => ! wp_doing_ajax() && mro_set( 'plata-card', 'procesator' ) !== get_option( 'mro_procesator', '' ) ? mro_procesator_pregateste() : null, 1 );
		add_filter( 'woocommerce_gateway_title', fn( $t, $id ) => $id === ( mro_procesator()['metoda'] ?? '' ) ? (string) mro_set( 'plata-card', 'titlu' ) : $t, 20, 2 );
		// O copie pe calculatorul tau nu ia bani adevarati: cat timp e pe modul real, metoda nu se vede. Nici fara chei, unde pluginul ar arata-o si asa.
		add_filter( 'woocommerce_available_payment_gateways', function ( $l ) { $p = $l ? mro_procesator() : array(); return $p && ( mro_local() && ! $p['test']() || ! empty( $p['ascunde'] ) && $p['lipsa']( $p['test']() ) ) ? array_filter( $l, fn( $g ) => ! str_starts_with( $g->id, $p['ale_lui'] ) ) : $l; }, 30 );
		add_action( 'init', function () { $p = mro_procesator(); if ( ! empty( $p['porneste'] ) ) { $p['porneste'](); } }, 1 );
		foreach ( mro_procesatoare() as $x ) { if ( ! empty( $x['texte'] ) ) { add_filter( "gettext_{$x['plugin']}", function ( $t, $o ) use ( $x ) { static $l = null; $l ??= $x['texte'](); return $l[ $o ] ?? $t; }, 20, 2 ); } }

		// Refuzul. WooCommerce scrie imediat clientului, chiar daca el e inca pe pagina si incearca alt card.
		$acum = fn( $da, $o ) => $da && $o instanceof WC_Order && mro_plata_online( $o ) && array_filter( array( 'woocommerce_order_status_failed', 'woocommerce_order_status_pending_to_failed', 'woocommerce_order_status_on-hold_to_failed' ), fn( $a ) => doing_action( "{$a}_notification" ) ) ? false : $da;
		foreach ( array( 'customer_failed_order', 'failed_order' ) as $e ) { add_filter( "woocommerce_email_enabled_$e", $acum, 20, 2 ); }
		add_action( 'mro_plata_esuata', 'mro_plata_esuata' );
		add_action( 'woocommerce_order_status_changed', function ( $id, $din, $in, $o ) {
			if ( 'failed' === $din ) { as_unschedule_action( 'mro_plata_esuata', array( (int) $id ), 'magazin-ro' ); }
			// Un refuz venit dupa ce comanda s-a anulat nu mai e o veste pentru nimeni.
			if ( 'failed' !== $in || 'cancelled' === $din || ! mro_plata_online( $o ) || is_numeric( $o->get_meta( '_mro_plata_esuata' ) ) ) { return; }
			$o->update_meta_data( '_mro_plata_esuata', 'refuzata' ); $o->save_meta_data();
			as_schedule_single_action( time() + max( 1, (int) mro_set( 'plata-card', 'minute' ) ) * MINUTE_IN_SECONDS, 'mro_plata_esuata', array( (int) $id ), 'magazin-ro' );
		}, 20, 4 );

		// Inca o incercare: comanda trece din „Eșuată” in „Plată în așteptare”. Altfel un nou refuz nu ar schimba nimic, deci produsul, soldul cardului cadou si
		// punctele ar ramane blocate, iar cine revine de la banca inaintea confirmarii ar citi ca plata nu a reusit si ar plati de doua ori.
		$din_nou = function ( $o ) { if ( $o instanceof WC_Order && $o->has_status( 'failed' ) ) { $o->set_status( 'pending', 'Clientul încearcă din nou plata.' ); $o->save(); } };
		add_action( 'woocommerce_checkout_order_processed', fn( $id, $d, $o ) => $din_nou( $o ), 1, 3 );
		add_action( 'woocommerce_before_pay_action', function ( $o ) use ( $din_nou ) {
			if ( wc_notice_count( 'error' ) || ! empty( $_POST['terms-field'] ) && empty( $_POST['terms'] ) ) { return; } // phpcs:ignore
			wc_release_stock_for_order( $o ); try { wc_reserve_stock_for_order( $o ); } catch ( Exception $e ) { wc_add_notice( $e->getMessage(), 'error' ); return; } $din_nou( $o );
		}, 99 );
		// Daca pleaca si a doua oara, comanda se intoarce in „Eșuată”, de unde se poate plati din email. WooCommerce ar anula-o fara sa spuna nimanui.
		add_filter( 'woocommerce_cancel_unpaid_order', function ( $da, $o ) { if ( ! $da || '' === (string) $o->get_meta( '_mro_plata_esuata' ) ) { return $da; } $o->update_status( 'failed', 'Clientul nu a terminat plata.' ); return false; }, 20, 2 );

		// Raspunsurile bancii pot veni tarziu sau de doua ori, iar pluginurile PayU si Netopia nu stiu de „Expediată”, „Refuzată” si „Returnată”: ar trimite
		// inapoi o comanda plecata ori ar anula-o, cu storno cu tot. Dupa ce a pornit, de la ei se primeste doar rambursarea. Cine a trecut pe alta metoda nu
		// mai pierde comanda din cauza platii lasate balta; banii veniti totusi se iau in seama. Nici o incercare veche, inchisa abia acum, nu o strica pe cea in curs.
		$intarziate = array();
		add_action( 'woocommerce_before_order_object_save', function ( $o ) use ( &$intarziate ) {
			$in = $o->get_changes()['status'] ?? ''; $p = $in && 'refunded' !== $in ? mro_procesator_raspunde() : array(); if ( ! $p ) { return; }
			$v = $o->get_base_data(); $din = $v['status']; $platita = in_array( $in, wc_get_is_paid_statuses(), true ); $pornita = in_array( $din, array_merge( wc_get_is_paid_statuses(), array( 'refuzata', 'returnata', 'refunded' ) ), true ) || 'cancelled' === $din && $v['date_paid'];
			$t = $platita || empty( $p['tranzactie'] ) ? '' : $p['tranzactie'](); $veche = '' !== $t && $v['transaction_id'] && $t !== $v['transaction_id'];
			if ( ! $pornita && ! $veche && ( $platita || str_starts_with( $o->get_payment_method(), $p['ale_lui'] ) ) ) { if ( 'cancelled' === $in && 'pending' === $din && ! empty( $p['reia'] ) ) { $o->set_status( 'failed' ); } return; }
			$o->set_status( $din ); $o->set_date_completed( $v['date_completed'] ); ( function () { $this->status_transition = false; } )->call( $o ); $intarziate[ $o->get_id() ] = true;
			$o->add_order_note( sprintf( 'Răspuns întârziat de la %s: „%s”. Starea comenzii rămâne „%s”.', $p['nume'], wc_get_order_status_name( $in ), wc_get_order_status_name( $din ) ) );
		} );
		add_filter( 'woocommerce_can_reduce_order_stock', function ( $da, $o ) use ( &$intarziate ) { return $da && empty( $intarziate[ $o->get_id() ] ); }, 10, 2 );
		// Netopia scrie clientului o nota la fiecare raspuns, chiar daca plata abia a picat sau confirmarea vine a doua oara, iar WooCommerce i-o trimite pe email.
		// Ce are de aflat stie din emailurile magazinului; notele raman in comanda, pentru tine.
		add_filter( 'woocommerce_email_enabled_customer_note', fn( $da ) => $da && ! mro_procesator_raspunde(), 20 );
		add_action( 'woocommerce_order_note_added', fn( $id ) => mro_procesator_raspunde() ? delete_comment_meta( $id, 'is_customer_note' ) : null );

		// Emailul catre client. Un subiect scris de tine in WooCommerce > Setari > Emailuri ramane cum l-ai scris.
		foreach ( array( 'subject' => 'Plata pentru comanda %s nu a reușit', 'heading' => 'Plata nu a reușit' ) as $k => $x ) {
			add_filter( "woocommerce_email_{$k}_customer_failed_order", fn( $t, $o, $e = null ) => $o instanceof WC_Order && $e instanceof WC_Email && in_array( (string) $e->get_option( $k ), array( '', $e->{"get_default_$k"}() ), true ) ? sprintf( $x, $o->get_order_number() ) : $t, 10, 3 );
		}
		add_filter( 'gettext_woocommerce', function ( $t, $o ) {
			static $aici = false;
			// Textul dinaintea tabelului e comun tuturor emailurilor; aici urmeaza butonul de plata.
			if ( 'Your order details are as follows:' === $o && $aici ) { $aici = false; return 'De aici o plătești direct, fără să scrii din nou datele:'; }
			if ( "Unfortunately, we couldn't complete your order due to an issue with your payment method." === $o ) { return 'Plata nu a trecut, deci comanda ta nu a pornit încă. Am păstrat-o cum ai făcut-o.'; }
			if ( "If you'd like to continue with your purchase, please return to %s and try a different method of payment." === $o ) { $aici = true; return 'O poți plăti cu alt card sau în alt fel. Până atunci nu putem ține produsele deoparte.'; }
			return $t;
		}, 10, 2 );
		add_action( 'woocommerce_email_before_order_table', function ( $o, $admin, $text, $e = null ) {
			if ( ! $e || 'customer_failed_order' !== $e->id || ! $o->needs_payment() ) { return; }
			echo $text ? "\nPlătește comanda: " . esc_url_raw( mro_plata_url( $o ) ) . "\n\n" : mro_buton_email( mro_plata_url( $o ), 'Plătește comanda' ); // phpcs:ignore
		}, 8, 4 );

		// Linkul semnat deschide pagina de plata direct, iar cine a platit cu el isi vede comanda. Restul regulilor WooCommerce raman.
		$semnat = function ( int $id ): bool { static $r = array(); if ( ! $id || ! isset( $_GET['mro_p'] ) ) { return false; } if ( ! isset( $r[ $id ] ) ) { $o = wc_get_order( $id ); $r[ $id ] = $o instanceof WC_Order && hash_equals( mro_plata_semn( $o ), mro_cere( 'mro_p' ) ); } return $r[ $id ]; }; // phpcs:ignore
		$al_lui = fn( int $id ): bool => $semnat( $id ) || ( $id && WC()->session && in_array( $id, (array) WC()->session->get( 'mro_plata' ), true ) );
		add_filter( 'user_has_cap', function ( $c, $cer, $a ) use ( $al_lui ) { if ( 'pay_for_order' === ( $a[0] ?? '' ) && ! empty( $a[2] ) && $al_lui( (int) $a[2] ) ) { $c['pay_for_order'] = true; } return $c; }, 20, 3 );
		add_filter( 'woocommerce_order_email_verification_required', fn( $d, $o ) => $d && ! ( $o instanceof WC_Order && $al_lui( $o->get_id() ) ), 10, 2 );
		add_filter( 'woocommerce_order_received_verify_known_shoppers', fn( $d ) => $d && ! $al_lui( absint( get_query_var( 'order-received' ) ) ) );
		add_action( 'wp', function () use ( $semnat ) {
			$id = is_wc_endpoint_url( 'order-pay' ) ? absint( get_query_var( 'order-pay' ) ) : 0; if ( ! $semnat( $id ) ) { return; }
			nocache_headers(); header( 'Referrer-Policy: same-origin' ); $o = wc_get_order( $id );
			// Emailul ramane in casuta si dupa plata: acelasi link arata atunci comanda, nu o eroare.
			if ( ! $o->needs_payment() ) { wp_safe_redirect( ( function_exists( 'mro_urmarire_url' ) && mro_activ( 'urmarire' ) ? mro_urmarire_url( $o ) : '' ) ?: $o->get_checkout_order_received_url() ); exit; }
			if ( ! WC()->session->has_session() ) { WC()->session->set_customer_session_cookie( true ); } WC()->session->set( 'mro_plata', array_slice( array_unique( array_merge( (array) WC()->session->get( 'mro_plata' ), array( $id ) ) ), -10 ) );
		}, 5 );

		// Pagina de dupa plata, cand banii nu au venit: nu multumim pentru o comanda neplatita si nu trimitem omul sa o refaca.
		$asteapta = fn( $o ) => $o instanceof WC_Order && $o->has_status( 'pending' ) && $o->needs_payment() && mro_plata_online( $o );
		add_filter( 'woocommerce_thankyou_order_received_title', fn( $t, $o = null ) => $asteapta( $o ) ? 'Așteptăm confirmarea plății' : ( $o instanceof WC_Order && $o->has_status( 'failed' ) ? 'Plata nu a reușit' : $t ), 20, 2 );
		add_filter( 'woocommerce_thankyou_order_failed_text', fn() => 'Comanda ta nu a pornit încă, dar am păstrat-o: nu trebuie să o refaci. O poți plăti acum, cu alt card sau în alt fel.', 20 );
		add_filter( 'woocommerce_thankyou_order_received_text', fn( $t, $o = null ) => $asteapta( $o ) ? 'Banca nu ne-a răspuns încă. De obicei durează câteva secunde, iar pagina se schimbă singură. Poți și să o închizi: îți scriem pe email când e confirmată plata.<span class="mro-plata-tarziu" data-mro-plata="' . (int) $o->get_id() . '" data-cheie="' . esc_attr( $o->get_order_key() ) . '">Durează mai mult ca de obicei. Dacă ai plătit, nu plăti din nou, confirmarea ajunge și mai târziu. Dacă ai renunțat la plată, <a href="' . esc_url( $o->get_checkout_payment_url() ) . '">o poți relua</a>.</span>' : $t, 20, 2 );
		mro_ajax( 'plata_stare', function () { $o = wc_get_order( absint( mro_cere( 'comanda' ) ) ); return $o instanceof WC_Order && hash_equals( $o->get_order_key(), mro_cere( 'cheie' ) ) ? array( 'gata' => ! $o->has_status( 'pending' ) ) : new WP_Error( 'comanda', 'Nu găsim comanda.' ); }, false );

		// Banii inapoi: unele procesatoare nu primesc cererea din comanda, iar „Rambursează” ar parea ca a facut-o.
		add_action( 'woocommerce_order_item_add_action_buttons', function ( $o ) {
			$g = 'card' === mro_fel_plata( $o ) && $o->get_date_paid() && (float) $o->get_remaining_refund_amount() > 0 ? wc_get_payment_gateway_by_order( $o ) : null; if ( ! $g || $g->supports( 'refunds' ) ) { return; }
			$p = mro_procesator(); $p = $p && str_starts_with( $g->id, $p['ale_lui'] ) ? $p : array( 'nume' => $g->get_method_title(), 'rambursare' => '' );
			echo '<span class="mro-inapoi" style="display:block;clear:both;padding:10px 0 0;text-align:left;max-width:70ch;color:#8a2424"><strong>Banii se dau înapoi doar din contul ' . esc_html( $p['nume'] ) . '.</strong> „Rambursează” de aici nu îi trimite clientului. ' . esc_html( $p['rambursare'] ?: 'Dă-i întâi de acolo, apoi scrie rambursarea aici, ca să apară în comandă, în stoc și în emailul către client.' ) . '</span>';
		} );

		add_shortcode( 'plata_card', fn() => ( $p = mro_procesator() ) ? 'Datele cardului ajung direct la ' . esc_html( $p['nume'] ) . ', care procesează plata; noi nu le vedem și nu le păstrăm.' : '' );
		add_shortcode( 'cookies_plata', fn() => ( $c = mro_procesator()['cookies'] ?? '' ) ? '<p>La plată: ' . esc_html( $c ) . '</p>' : '' );
		add_filter( 'mro_verificare', function ( $r ) {
			$p = mro_procesator(); if ( ! $p ) { return $r; } $g = WC()->payment_gateways()->payment_gateways()[ $p['metoda'] ] ?? null; $e = array(); $test = $g && $p['test'](); $lipsa = $g ? $p['lipsa']( $test ) : array(); $rele = false;
			if ( ! $g ) { $e[] = "Ai ales {$p['nume']}, dar pluginul lui ({$p['plugin']}) nu e pornit, deci clienții nu pot plăti cu cardul."; } elseif ( 'yes' !== $g->enabled ) { $e[] = "Metoda {$p['nume']} e oprită în setările de plată."; }
			if ( $lipsa ) { $e[] = 'Lipsește ' . implode( ', ', $lipsa ) . ( $test ? ', pentru modul de test.' : '.' ); }
			if ( ! $e && ! empty( $p['primeste'] ) && ( $test || ! mro_local() ) && ! $p['primeste']( $g ) ) { $rele = true; $e[] = "{$p['nume']} nu primește cheile sau nu răspunde acum, deci clienții nu pot plăti cu cardul. Compară cheile cu cele din contul {$p['nume']}."; }
			$r[] = mro_rand( 'Plata cu cardul', $g ? array_merge( $e, $p['probleme']() ) : $e, "Prin {$p['nume']}." . ( mro_local() && ! $test ? ' Pe calculatorul tău, metoda nu se vede cât timp e pe modul real, ca să nu ia bani adevărați.' : '' ), 'lansare', $g ? ( ( $lipsa || $rele ) && ! empty( $p['chei_in'] ) ? $p['chei_in'] : "admin.php?page=wc-settings&tab=checkout&section={$p['metoda']}" ) : 'plugin-install.php?s=' . rawurlencode( $p['plugin'] ) . '&tab=search&type=term' );
			return $r;
		} );
	},
);
