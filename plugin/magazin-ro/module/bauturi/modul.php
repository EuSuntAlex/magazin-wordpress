<?php
/** Magazin de bauturi: garantia SGR in cos, in comanda, la retur si pe factura, taria alcoolica si vanzarea doar peste 18 ani. */
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/date.php';
return array(
	'titlu' => 'Băuturi (garanție SGR și 18+)', 'grup' => 'produs', 'implicit' => false,
	'descriere' => 'Pentru magazine care vând băuturi: garanția SGR separat de preț, în coș, în comandă și pe factură, dată înapoi la retur; tăria alcoolică; bifa „peste 18 ani” la comandă pentru alcool și energizante; preț pe litru. Se completează pe produs, în fila „Băutură”, sau din fișierul Excel. Ingredientele le scrii din „Alimente”.',
	'setari' => array(
		'categorii'   => array( 'eticheta' => 'Categoriile cu băuturi', 'tip' => 'text', 'implicit' => '', 'ajutor' => 'Numele lor, despărțite prin virgulă. Gol = tot magazinul vinde băuturi.' ),
		'garantie'    => array( 'eticheta' => 'Garanția SGR pe ambalaj (lei)', 'tip' => 'numar', 'implicit' => 0.5, 'pas' => '0.01', 'ajutor' => 'Stabilită prin lege, aceeași la toate ambalajele.' ),
		'nota'        => array( 'public' => 1, 'eticheta' => 'Ce scrie pe produs despre garanție', 'tip' => 'zona', 'implicit' => 'Garanția se plătește pe lângă preț. O primești înapoi când duci ambalajul gol la orice punct de returnare, fără bon.' ),
		'tva_nume'    => array( 'eticheta' => 'Garanția pe factură: numele cotei', 'tip' => 'text', 'implicit' => '', 'ajutor' => 'Garanția nu are TVA. Scrie numele cotei de 0% din contul tău SmartBill sau Oblio, cum îți spune contabilul. Gol = cea de la „Facturi”.' ),
		'bifa'        => array( 'public' => 1, 'eticheta' => 'Bifa de vârstă de la comandă', 'tip' => 'text', 'implicit' => 'Am împlinit 18 ani' ),
		'avertisment' => array( 'public' => 1, 'eticheta' => 'Avertismentul de la alcool', 'tip' => 'text', 'implicit' => 'Consumul excesiv de alcool dăunează grav sănătății.' ),
		'poarta'      => array( 'eticheta' => 'Întreabă de vârstă la intrarea în magazin', 'tip' => 'da_nu', 'implicit' => 0, 'ajutor' => 'Pentru magazine care vând doar alcool. Vizitatorul răspunde o singură dată.' ),
		'fara_easybox' => array( 'eticheta' => 'Fără easybox și puncte de ridicare la produsele pentru peste 18 ani', 'tip' => 'da_nu', 'implicit' => 0, 'ajutor' => 'De acolo poate ridica oricine are codul. La curier, îi poți cere să predea coletul doar unui adult.' ),
	),
	'porneste' => function () {
		mro_pret_unitate_porneste();
		mro_fisa( 'bauturi', array( 'fila' => 'Băutură', 'titlu' => 'Informațiile de la băuturi', 'nota' => 'Cantitatea se scrie în fila General, sub preț.', 'campuri' => mro_bauturi_campuri(), 'lipsa' => 'mro_bauturi_lipsa' ) );
		add_action( 'mro_zona_produs-jos', fn( $p ) => print mro_bautura_html( $p ), 7 ); // phpcs:ignore
		add_filter( 'woocommerce_get_price_html', fn( $h, $p ) => mro_vitrina() && str_contains( (string) $h, 'amount' ) ? $h . mro_sgr_html( $p ) : $h, 26, 2 );
		add_filter( 'woocommerce_show_variation_price', fn( $da, $p, $v ) => $da || mro_sgr( $v ) > 0, 10, 3 );

		add_action( 'woocommerce_cart_calculate_fees', function ( $c ) {
			$n = 0; foreach ( $c->get_cart() as $x ) { if ( $x['data'] instanceof WC_Product ) { $n += mro_sgr( $x['data'] ) * (int) $x['quantity']; } }
			if ( $n && mro_sgr_pret() ) { $c->fees_api()->add_fee( array( 'id' => 'mro-sgr', 'name' => mro_sgr_nume( $n ), 'amount' => $n * mro_sgr_pret(), 'taxable' => false, 'mro_sgr' => $n ) ); }
		}, 5 );
		add_action( 'woocommerce_checkout_create_order_fee_item', function ( $i, $k, $f ) { if ( ! empty( $f->mro_sgr ) ) { $i->add_meta_data( '_mro_sgr', (int) $f->mro_sgr, true ); $i->add_meta_data( '_mro_sgr_pret', mro_sgr_pret(), true ); } }, 10, 3 );
		add_action( 'woocommerce_checkout_create_order_line_item', function ( $i, $k, $x ) { if ( $x['data'] instanceof WC_Product ) { $i->add_meta_data( '_mro_sgr', mro_sgr( $x['data'] ), true ); } }, 10, 3 );
		add_filter( 'woocommerce_hidden_order_itemmeta', fn( $l ) => array_merge( $l, array( '_mro_sgr', '_mro_sgr_pret' ) ) );

		add_filter( 'mro_factura_articol', function ( $a, $i, $initial ) {
			$f = $initial ?? $i; if ( ! $f instanceof WC_Order_Item_Fee || '' === $f->get_meta( '_mro_sgr' ) ) { return $a; } $pret = (int) round( 100 * (float) $f->get_meta( '_mro_sgr_pret' ) );
			return array( 'nume' => 'Garanție SGR', 'cod' => 'SGR', 'q' => $pret ? round( $a['suma'] / $pret, 2 ) : 1.0, 'cota' => null === $a['cota'] ? null : 0.0, 'fix' => true, 'tva_nume' => (string) mro_set( 'bauturi', 'tva_nume' ) ) + $a;
		}, 10, 3 );
		add_filter( 'mro_factura_cota_zero', fn( $n ) => $n ?: (string) mro_set( 'bauturi', 'tva_nume' ) );
		add_action( 'woocommerce_order_before_calculate_totals', fn( $t, $o ) => $o instanceof WC_Order ? mro_sgr_comanda( $o ) : null, 10, 2 );

		$are = fn() => WC()->cart && mro_18_in( WC()->cart->get_cart() );
		add_action( 'mro_card', fn( $p ) => $p && mro_18( $p ) ? print '<span class="mro-18">18+</span>' : null ); add_action( 'mro_zona_produs-pret', fn( $p ) => $p && mro_18( $p ) ? print '<p class="mro-doar18"><span class="mro-18">18+</span> Doar pentru persoane de peste 18 ani</p>' : null, 6 );
		add_action( 'woocommerce_checkout_before_terms_and_conditions', fn() => $are() ? print '<p class="form-row validate-required mro-varsta"><label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox"><input type="checkbox" class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox" name="mro_18" value="1" aria-required="true"' . checked( mro_bifa( 'mro_18' ), true, false ) . '> <span>' . esc_html( mro_set( 'bauturi', 'bifa' ) ) . '</span>&nbsp;<abbr class="required" title="obligatoriu">*</abbr></label></p>' : null, 5 ); // phpcs:ignore
		add_action( 'woocommerce_after_checkout_validation', function ( $d, $e ) use ( $are ) { if ( $are() && ! mro_bifa( 'mro_18' ) ) { $e->add( 'mro_18', 'În coș ai produse pe care le vindem doar celor peste 18 ani. Bifează că ai împlinit 18 ani.' ); } }, 10, 2 );
		// Apple Pay, Google Pay si asistentii AI nu trec prin formular, deci nu au unde bifa. Cat timp comanda prin API e inchisa, ajung oricum la formular.
		if ( ! mro_activ( 'comenzi-false' ) || mro_set( 'comenzi-false', 'api' ) ) { add_action( 'woocommerce_store_api_cart_errors', fn( $e ) => $are() ? $e->add( 'mro_18', 'În coș ai produse pe care le vindem doar celor peste 18 ani. Termină comanda din pagina de comandă, unde bifezi că ai împlinit 18 ani.' ) : null ); }
		add_action( 'woocommerce_checkout_create_order', function ( $o ) use ( $are ) { if ( $are() ) { $o->update_meta_data( '_mro_18', gmdate( 'Y-m-d H:i:s' ) ); } } );
		add_action( 'mro_comenzi_unite', function ( $o, $x ) { if ( $x->get_meta( '_mro_18' ) && ! $o->get_meta( '_mro_18' ) ) { $o->update_meta_data( '_mro_18', $x->get_meta( '_mro_18' ) ); $o->save(); } }, 10, 2 );
		add_action( 'woocommerce_admin_order_data_after_shipping_address', fn( $o ) => mro_18_in( $o->get_items() ) ? print '<p><strong>Are produse pentru peste 18 ani.</strong> ' . ( $o->get_meta( '_mro_18' ) ? 'Clientul a bifat că are 18 ani împliniți.' : 'Clientul nu a bifat vârsta: comanda nu e făcută de pe site.' ) . '</p>' : null );
		add_filter( 'mro_pregatire_note', fn( $l, $o ) => mro_18_in( $o->get_items() ) ? array_merge( $l, array( '18+: coletul se predă doar unui adult.' ) ) : $l, 10, 2 );
		if ( mro_set( 'bauturi', 'fara_easybox' ) ) { add_filter( 'woocommerce_package_rates', fn( $r, $x ) => mro_18_in( $x['contents'] ?? array() ) ? array_filter( $r, fn( $y ) => ! mro_e_locker( $y ) ) : $r, 45, 2 ); }
		// Intrebarea de la intrare sta peste magazin, nu in locul lui: paginile raman la fel pentru Google. Textele legale si contul se pot citi oricum.
		if ( mro_set( 'bauturi', 'poarta' ) ) { add_action( 'wp_footer', function () { if ( ! is_page() || is_front_page() || is_shop() ) { echo '<template id="mro-poarta">' . mro_tradu_html( '<h2>Ai împlinit 18 ani?</h2><p>Magazinul vinde băuturi alcoolice, doar celor peste 18 ani.</p><p class="mro-rand"><button type="button" class="mro-buton" data-da>Da, am peste 18 ani</button> <button type="button" class="mro-buton mro-buton--contur" data-nu>Nu</button></p><p class="mro-mesaj" data-gata role="status" hidden>Ne pare rău, magazinul e doar pentru cei peste 18 ani.</p>' ) . '</template>'; } } ); } // phpcs:ignore
	},
);
