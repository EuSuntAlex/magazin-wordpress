<?php
/**
 * Ridicarea personala: adresa si programul langa metoda, emailul „Comanda te așteaptă” dintr-un clic si plata pe loc, daca o pornesti. Metoda in sine e cea
 * din WooCommerce, pusa din fisierul clientului sau din WooCommerce > Setari > Livrare, la zona. Cat asteapta clientul, comanda ramane „În procesare” si poarta un semn.
 */
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_ridicare_unde' ) ) {
	/** De unde si cand se ridica: [ „Unde” => …, „Program” => … ]. */
	function mro_ridicare_unde(): array { return array_filter( array( 'Unde' => trim( (string) mro_set( 'ridicare', 'adresa' ) ), 'Program' => trim( (string) mro_set( 'ridicare', 'program' ) ) ) ); }
	/** Exista undeva o metoda de ridicare pornita? */
	function mro_ridicare_exista(): bool { global $wpdb; return (bool) $wpdb->get_var( "SELECT 1 FROM {$wpdb->prefix}woocommerce_shipping_zone_methods WHERE method_id='local_pickup' AND is_enabled=1 LIMIT 1" ); }
	/** Rambursul la ridicare: '' daca nu se poate plati pe loc, altfel numele lui. */
	function mro_ridicare_plata(): string { return mro_set( 'ridicare', 'plata' ) ? 'Plată la ridicare' : ''; }
	/** Pana cand se pastreaza o comanda anuntata; null daca nu a fost anuntata. */
	function mro_ridicare_pana( WC_Order $o ): ?DateTimeImmutable { $t = (int) $o->get_meta( '_mro_de_ridicat' ); return $t ? ( new DateTimeImmutable( "@$t" ) )->setTimezone( wp_timezone() )->modify( '+' . max( 1, (int) mro_set( 'ridicare', 'pastrare' ) ) . ' days' ) : null; }
	/** Ce scrie in emailuri, in cont si pe pagina de urmarire, cat timp comanda nu a fost luata. */
	function mro_ridicare_html( WC_Order $o, bool $text = false ): string {
		if ( ! mro_e_ridicare( $o ) || ! $o->has_status( array( 'pending', 'on-hold', 'processing' ) ) ) { return ''; } $pana = mro_ridicare_pana( $o ); $l = array(); foreach ( mro_ridicare_unde() as $k => $v ) { $l[] = array( "$k:", $v ); }
		if ( $pana ) { $l[] = array( 'O păstrăm până', wp_date( 'l, j F', $pana->getTimestamp() ) ); $rest = $o->get_date_paid() || mro_e_schimb( $o ) ? 0 : (float) $o->get_total() - (float) $o->get_total_refunded(); if ( $rest > 0 ) { $l[] = array( 'Ai de plătit', html_entity_decode( wp_strip_all_tags( wc_price( $rest, array( 'currency' => $o->get_currency() ) ) ), ENT_QUOTES, 'UTF-8' ) . ' la ridicare' ); } }
		$cap = $pana ? 'La ridicare spune numărul comenzii: ' . $o->get_order_number() . '.' : 'Ridici comanda de la noi. Îți scriem pe email când e gata.';
		return $text ? $cap . "\n" . implode( "\n", array_map( fn( $x ) => "$x[0] $x[1]", $l ) ) . "\n\n" : '<p class="mro-ridicare">' . esc_html( $cap ) . implode( '', array_map( fn( $x ) => '<br><strong>' . esc_html( $x[0] ) . '</strong> ' . esc_html( $x[1] ), $l ) ) . '</p>';
	}
	/** Linkul care il anunta pe client. */
	function mro_ridicare_url( WC_Order $o ): string { return wp_nonce_url( admin_url( 'admin-post.php?action=mro_ridicare&comanda=' . $o->get_id() ), 'mro_ridicare_' . $o->get_id() ); }
	/** Comanda e gata: pune semnul si trimite emailul. Intoarce ce s-a intamplat, pe intelesul celui din magazin. */
	function mro_ridicare_anunta( WC_Order $o ): string {
		if ( ! mro_e_ridicare( $o ) || ! $o->has_status( 'processing' ) ) { return "Comanda {$o->get_order_number()} nu se poate anunța: trebuie să fie cu ridicare personală și „În procesare”."; }
		$o->update_meta_data( '_mro_de_ridicat', time() ); $o->save(); $e = WC()->mailer()->get_emails()['MRO_Email_Ridicare'] ?? null; $pana = wp_date( 'l, j F', mro_ridicare_pana( $o )->getTimestamp() ); $trimis = $e && $e->is_enabled() && $o->get_billing_email(); if ( $trimis ) { $e->trigger( $o->get_id(), $o ); }
		$t = $trimis ? "Clientul a primit emailul „Comanda te așteaptă”. O păstrezi până $pana." : 'Comanda e trecută ca gata, dar emailul nu a plecat' . ( $o->get_billing_email() ? ', pentru că e oprit în WooCommerce > Setări > Emailuri' : ', pentru că nu are o adresă de email' ) . '. Anunță clientul la ' . ( $o->get_billing_phone() ?: 'telefon' ) . ". O păstrezi până $pana.";
		$o->add_order_note( $t, 0, true ); return $t;
	}
}
return array(
	'titlu' => 'Ridicare personală', 'grup' => 'comanda',
	'descriere' => 'La comandă, clientul vede de unde și când poate lua produsele. Când comanda e gata, îl anunți dintr-un clic: primește un email cu adresa, programul și ziua până la care o păstrezi. Cele nepreluate la timp apar în „De făcut azi”. Metoda „Ridicare locală” se adaugă în WooCommerce > Setări > Livrare, la zonă. Pe pagini: [ridicare_personala].',
	'setari' => array(
		'adresa'   => array( 'eticheta' => 'Adresa de unde se ridică', 'tip' => 'text', 'implicit' => '' ),
		'program'  => array( 'public' => 1, 'eticheta' => 'Programul', 'tip' => 'text', 'implicit' => '', 'ajutor' => 'De exemplu: luni–vineri, 10–18' ),
		'pastrare' => array( 'eticheta' => 'Câte zile păstrezi comanda', 'tip' => 'numar', 'implicit' => 7, 'pas' => '1' ),
		'plata'    => array( 'eticheta' => 'Se poate plăti la ridicare', 'tip' => 'da_nu', 'implicit' => 0, 'ajutor' => 'Cere bon fiscal, deci casă de marcat. Folosește setarea de ramburs, dar fără taxa lui. Oprit, cine ridică personal plătește înainte, cu cardul sau prin transfer.' ),
	),
	'porneste' => function () {
		$aleasa = fn() => str_starts_with( mro_livrare_aleasa(), 'local_pickup' );
		add_action( 'woocommerce_after_shipping_rate', function ( $m ) { $u = 'local_pickup' === $m->get_method_id() ? mro_ridicare_unde() : array(); echo $u ? '<small class="mro-ridicare">' . implode( '<br>', array_map( 'esc_html', $u ) ) . '</small>' : ''; } );

		// Rambursul e plata la curier. La ridicare ramane doar daca se poate plati pe loc, cu alt nume. Lucram pe o copie: randul „Cum plătești” din aceeasi pagina il arata pe cel obisnuit.
		add_filter( 'woocommerce_available_payment_gateways', function ( $g ) use ( $aleasa ) {
			if ( ! isset( $g['cod'] ) || is_admin() && ! wp_doing_ajax() ) { return $g; } $o = is_checkout_pay_page() ? wc_get_order( absint( get_query_var( 'order-pay' ) ) ) : null; if ( ! ( $o ? mro_e_ridicare( $o ) : $aleasa() ) ) { return $g; }
			if ( ! mro_ridicare_plata() ) { unset( $g['cod'] ); return $g; } $g['cod'] = clone $g['cod']; $g['cod']->title = mro_ridicare_plata(); $g['cod']->description = 'Plătești când vii după comandă, numerar sau cu cardul.'; return $g;
		}, 20 );
		$scris = null; $instr = function ( $o ) use ( &$scris ) { $c = WC()->payment_gateways()->payment_gateways()['cod'] ?? null; if ( $c && $o instanceof WC_Order ) { $scris ??= $c->instructions; $c->instructions = mro_e_ridicare( $o ) ? 'Plătești când vii după comandă.' : $scris; } };
		add_action( 'woocommerce_thankyou_cod', fn( $id ) => $instr( wc_get_order( $id ) ), 5 ); add_action( 'woocommerce_email_before_order_table', $instr, 5 );

		// Unde si cand, peste tot unde clientul isi vede comanda.
		add_action( 'woocommerce_email_before_order_table', function ( $o, $admin, $text ) { echo $admin ? '' : mro_ridicare_html( $o, (bool) $text ); }, 12, 3 ); // phpcs:ignore
		add_action( 'woocommerce_order_details_before_order_table', function ( $o ) { echo mro_ridicare_html( $o ); } ); // phpcs:ignore
		add_filter( 'mro_urmarire_jos', fn( $h, $o ) => $h . mro_ridicare_html( $o ), 5, 2 );
		add_shortcode( 'ridicare_personala', function () {
			$u = mro_ridicare_unde(); if ( ! $u || ! mro_ridicare_exista() ) { return ''; } $z = mro_cate( max( 1, (int) mro_set( 'ridicare', 'pastrare' ) ), 'zi', 'zile' );
			return '<h2 class="wp-block-heading">Ridicare personală</h2><p>Poți lua comanda de la noi' . ( isset( $u['Unde'] ) ? ': ' . esc_html( $u['Unde'] ) : '' ) . '.' . ( isset( $u['Program'] ) ? ' Program: ' . esc_html( $u['Program'] ) . '.' : '' ) . ' Îți scriem pe email când e gata și o păstrăm ' . esc_html( $z ) . '.' . ( mro_ridicare_plata() && isset( WC()->payment_gateways()->payment_gateways()['cod'] ) && 'yes' === WC()->payment_gateways()->payment_gateways()['cod']->enabled ? ' Poți plăti și atunci.' : '' ) . '</p>';
		} );
		add_filter( 'woocommerce_email_classes', function ( $e ) { require_once __DIR__ . '/email.php'; if ( class_exists( 'MRO_Email_Ridicare' ) ) { $e['MRO_Email_Ridicare'] = new MRO_Email_Ridicare(); } return $e; } );

		// In comanda: butonul care il anunta pe client.
		add_action( 'woocommerce_admin_order_data_after_shipping_address', function ( $o ) {
			if ( ! mro_e_ridicare( $o ) || ! $o->has_status( array( 'pending', 'on-hold', 'processing' ) ) ) { return; } $p = mro_ridicare_pana( $o );
			echo '<div style="clear:both;padding-top:12px"><h3 style="margin-top:0">Ridicare personală</h3>';
			if ( ! $o->has_status( 'processing' ) ) { echo '<p>După ce intră banii și comanda trece în „În procesare”, aici apare butonul care îl anunță pe client că e gata.</p>'; }
			else { echo ( $p ? '<p>Anunțat ' . esc_html( wp_date( 'l, j F, H:i', (int) $o->get_meta( '_mro_de_ridicat' ) ) . '. ' . ( $p < current_datetime() ? 'Termenul a trecut ' : 'O păstrezi până ' ) . wp_date( 'l, j F', $p->getTimestamp() ) ) . '. După ce o ia, treci comanda în „Finalizată”.</p>' : '<p>Când produsele sunt pregătite, clientul primește un email cu adresa, programul și ziua până la care le păstrezi.</p>' ) . '<p><a class="button' . ( $p ? '' : ' button-primary' ) . '" href="' . esc_url( mro_ridicare_url( $o ) ) . '">' . ( $p ? 'Mai anunță clientul o dată' : 'E gata, anunță clientul' ) . '</a></p>'; }
			echo '</div>';
		}, 9 );
		add_action( 'admin_post_mro_ridicare', function () {
			$id = absint( mro_cere( 'comanda' ) ); check_admin_referer( "mro_ridicare_$id" ); $o = wc_get_order( $id ); if ( ! $o instanceof WC_Order || ! current_user_can( 'edit_shop_orders' ) ) { wp_die( 'Nu ai acces.' ); }
			set_transient( 'mro_ridicare_' . get_current_user_id(), mro_ridicare_anunta( $o ), 5 * MINUTE_IN_SECONDS ); wp_safe_redirect( wp_get_referer() ?: $o->get_edit_order_url() ); exit;
		} );
		add_action( 'admin_notices', function () { $k = 'mro_ridicare_' . get_current_user_id(); $t = get_transient( $k ); if ( $t ) { delete_transient( $k ); echo '<div class="notice notice-info is-dismissible"><p>' . esc_html( $t ) . '</p></div>'; } } );
		// Aceeasi actiune din lista de comenzi, din previzualizare si pentru mai multe comenzi odata.
		$act = fn( WC_Order $o ) => mro_e_ridicare( $o ) && $o->has_status( 'processing' ) && ! $o->get_meta( '_mro_de_ridicat' ) ? array( 'ridicare' => array( 'url' => mro_ridicare_url( $o ), 'name' => 'E gata, anunță clientul', 'title' => 'Trimite emailul „Comanda te așteaptă”', 'action' => 'ridicare' ) ) : array();
		add_filter( 'woocommerce_admin_order_actions', fn( $a, $o ) => $act( $o ) + $a, 20, 2 );
		add_filter( 'woocommerce_admin_order_preview_actions', function ( $a, $o ) use ( $act ) { $x = $act( $o ); return $x ? array( 'ridicare' => array( 'group' => 'Ridicare: ', 'actions' => $x ) ) + $a : $a; }, 20, 2 );
		foreach ( array( 'woocommerce_page_wc-orders', 'edit-shop_order' ) as $e ) {
			add_filter( "bulk_actions-$e", fn( $a ) => mro_ridicare_exista() ? $a + array( 'mro_ridicare' => 'Gata de ridicat, anunță clienții' ) : $a );
			add_filter( "handle_bulk_actions-$e", function ( $u, $a, $ids ) {
				if ( 'mro_ridicare' !== $a || ! current_user_can( 'edit_shop_orders' ) ) { return $u; } $da = 0; $nu = array(); foreach ( $ids as $id ) { $o = wc_get_order( $id ); if ( $o instanceof WC_Order && mro_e_ridicare( $o ) && $o->has_status( 'processing' ) ) { mro_ridicare_anunta( $o ); $da++; } elseif ( $o ) { $nu[] = $o->get_order_number(); } }
				set_transient( 'mro_ridicare_' . get_current_user_id(), ( $da ? 'Am trecut ca gata de ridicat ' . mro_cate( $da, 'comandă', 'comenzi' ) . '.' : '' ) . ( $nu ? ' Am sărit peste ' . implode( ', ', $nu ) . ': nu sunt cu ridicare personală sau nu sunt „În procesare”.' : '' ), 5 * MINUTE_IN_SECONDS ); return $u;
			}, 10, 3 );
		}
		add_action( 'admin_head', fn() => in_array( get_current_screen()->id ?? '', array( 'woocommerce_page_wc-orders', 'edit-shop_order' ), true ) ? print '<style>.widefat .wc-action-button-ridicare::after{font-family:dashicons!important;font-weight:400;font-size:16px;content:"\f466"!important}</style>' : null );
		// Butonul „Generează AWB” al pluginului Sameday, din lista de comenzi, nu are ce cauta la o comanda pe care clientul vine s-o ia.
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', function ( $c, $o ) { if ( 'sameday_awb_actions' === $c && $o instanceof WC_Order && mro_e_ridicare( $o ) ) { echo '<style>[data-sameday-add-awb-order-id="' . (int) $o->get_id() . '"]{display:none!important}</style>'; } }, 5, 2 );
		// Semnul tine cat asteapta clientul: orice schimbare a starii il sterge. Titlul platii ramane cel potrivit si la comenzile scrise din panou.
		add_action( 'woocommerce_order_status_changed', function ( $id, $din, $in, $o ) { if ( $o->get_meta( '_mro_de_ridicat' ) ) { $o->delete_meta_data( '_mro_de_ridicat' ); $o->save(); } }, 20, 4 );
		add_action( 'woocommerce_process_shop_order_meta', function ( $id ) { $o = wc_get_order( $id ); if ( $o && 'cod' === $o->get_payment_method() && mro_e_ridicare( $o ) && mro_ridicare_plata() && mro_ridicare_plata() !== $o->get_payment_method_title() ) { $o->set_payment_method_title( mro_ridicare_plata() ); $o->save(); } }, 45 );

		add_filter( 'mro_liste_comenzi', fn( $l ) => $l + array( 'ridicare' => array( 'gata, așteaptă clientul', '_mro_de_ridicat' ) ) );
		add_filter( 'mro_de_facut', function ( $l ) {
			$n = mro_numara_comenzi( '_mro_de_ridicat' ); if ( ! $n ) { return $l; } $t = count( array_filter( wc_get_orders( array( 'type' => 'shop_order', 'limit' => 200, 'meta_query' => array( mro_semn_comanda( '_mro_de_ridicat' ) ) ) ), fn( $o ) => mro_ridicare_pana( $o ) < current_datetime() ) ); // phpcs:ignore
			$l[] = array( $n, 'comandă gata de ridicat', 'comenzi gata de ridicat', 'admin.php?page=wc-orders&mro_lista=ridicare', $t ? $t . ( 1 === $t ? ' a trecut de termen' : ' au trecut de termen' ) : '' ); return $l;
		} );
		add_filter( 'mro_verificare', function ( $r ) {
			if ( ! mro_ridicare_exista() ) { return $r; } $p = array_filter( WC()->payment_gateways()->payment_gateways(), fn( $g ) => 'yes' === $g->enabled && ( 'cod' !== $g->id || mro_ridicare_plata() ) );
			$r[] = mro_rand( 'Ridicare personală', array( count( mro_ridicare_unde() ) < 2 ? 'Scrie adresa și programul: clientul nu știe de unde și când să ia comanda.' : '', ! $p ? 'Nu are cu ce plăti: rambursul e doar pentru curier. Pornește transferul, cardul sau plata la ridicare.' : '' ), implode( ', ', mro_ridicare_unde() ), 'lansare', 'admin.php?page=magazin-ro#modul-ridicare' ); return $r;
		} );
	},
);
