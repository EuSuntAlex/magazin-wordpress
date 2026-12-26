<?php
/** Magazin de electrice: timbru verde, eticheta energetica si preluarea aparatului vechi. */
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/date.php';
return array(
	'titlu' => 'Electrice și electronice', 'grup' => 'produs', 'implicit' => false,
	'descriere' => 'Pentru magazine de aparate electrice: timbrul verde scris separat pe produs, în comandă și pe factură, clasa energetică lângă preț, cu eticheta și fișa produsului la un clic, și aparatul vechi preluat gratuit. Se completează pe produs, în fila „Electrice”, sau din fișierul Excel.',
	'setari' => array(
		'categorii'      => array( 'eticheta' => 'Categoriile cu aparate electrice', 'tip' => 'text', 'implicit' => '', 'ajutor' => 'Numele lor, despărțite prin virgulă. Gol = tot magazinul vinde aparate electrice.' ),
		'preluare'       => array( 'eticheta' => 'Clientul poate cere preluarea aparatului vechi', 'tip' => 'da_nu', 'implicit' => 1, 'ajutor' => 'La un aparat nou, cel vechi se preia gratuit, unu la unu (OUG 5/2015). Cererea apare în comandă și pe lista de pregătire.' ),
		'preluare_text'  => array( 'public' => 1, 'eticheta' => 'Ce scrie pe produs despre aparatul vechi', 'tip' => 'zona', 'implicit' => 'Preluăm gratuit aparatul tău vechi, de același fel, când cumperi unul nou. Bifează la comandă și te sunăm să stabilim cum ajunge la noi. Aparatele electrice nu se aruncă la gunoiul menajer.' ),
		'preluare_bifa'  => array( 'public' => 1, 'eticheta' => 'Bifa de la comandă', 'tip' => 'text', 'implicit' => 'Vreau să predau gratuit un aparat vechi, de același fel' ),
	),
	'porneste' => function () {
		mro_fisa( 'electrice', array( 'fila' => 'Electrice', 'titlu' => 'Informațiile de la electrice', 'nota' => 'Timbrul verde e deja în preț: aici scrii doar cât din preț este.', 'campuri' => mro_electrice_campuri(), 'lipsa' => 'mro_electrice_lipsa' ) );
		add_action( 'mro_zona_produs-pret', function ( $p ) {
			if ( ! $p ) { return; } $h = mro_electrice_html( $p ); $var = $p->is_type( 'variable' ); if ( $h || $var ) { echo '<div class="mro-electrice" data-mro-electrice>' . $h . '</div>'; } // phpcs:ignore
		}, 4 );
		add_filter( 'woocommerce_available_variation', fn( $d, $p, $v ) => $d + array( 'mro_electrice' => mro_electrice_html( $v ) ), 20, 3 );
		add_action( 'mro_card_pret', fn( $p ) => print mro_energie_html( $p, false ) ); // phpcs:ignore
		add_filter( 'woocommerce_get_item_data', function ( $l, $x ) { $t = $x['data'] instanceof WC_Product ? (float) mro_timbru( $x['data'] ) : 0; if ( $t > 0 ) { $l[] = array( 'key' => 'Timbru verde inclus', 'value' => mro_lei( $t ), 'display' => wc_price( $t ) . ( $x['quantity'] > 1 ? ' pe bucată' : '' ) ); } return $l; }, 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', function ( $i, $k, $x ) { $t = $x['data'] instanceof WC_Product ? mro_timbru( $x['data'] ) : null; if ( null !== $t ) { $i->add_meta_data( '_mro_timbru', $t, true ); } }, 10, 3 );
		add_filter( 'woocommerce_hidden_order_itemmeta', fn( $l ) => array_merge( $l, array( '_mro_timbru' ) ) );
		$rand = function ( $id, $i, $o = null, $simplu = false ) { $t = mro_timbru_rand( $i ); if ( $t > 0 ) { $x = 'Timbru verde inclus: ' . wc_price( $t ) . ( $i->get_quantity() > 1 ? ' pe bucată' : '' ); echo true === $simplu ? "\n" . html_entity_decode( wp_strip_all_tags( $x ), ENT_QUOTES, 'UTF-8' ) : "<div class=\"mro-timbru\"><small>$x</small></div>"; } }; // phpcs:ignore
		add_action( 'woocommerce_order_item_meta_end', $rand, 10, 4 ); add_action( 'woocommerce_after_order_itemmeta', $rand, 10, 2 );
		add_filter( 'mro_factura_articol', function ( $a, $i ) { $t = mro_timbru_rand( $i ); if ( $t > 0 ) { $s = ' (include timbru verde ' . number_format( $t, 2, ',', '' ) . ' lei/buc.)'; $a['nume'] = mb_substr( $a['nume'], 0, 200 - mb_strlen( $s ) ) . $s; } return $a; }, 10, 2 );
		add_filter( 'mro_feed_campuri', function ( $g, $b, $p ) { $nr = preg_replace( '/\D/', '', mro_camp( $p, '_mro_eprel' ) ); return $nr && mro_energie( $p ) ? $g + array( 'certification' => array( array( 'certification_authority' => 'EC', 'certification_name' => 'EPREL', 'certification_code' => $nr ) ) ) : $g; }, 10, 3 );

		if ( ! mro_set( 'electrice', 'preluare' ) ) { return; }
		add_action( 'mro_zona_produs-jos', fn( $p ) => $p && mro_fisa_tine( 'electrice', $p ) && ( $t = trim( (string) mro_set( 'electrice', 'preluare_text' ) ) ) ? print '<section class="mro-fisa mro-fisa--vechi"><h2>Aparatul vechi</h2><p>' . nl2br( esc_html( $t ) ) . '</p></section>' : null, 8 ); // phpcs:ignore
		add_action( 'woocommerce_after_order_notes', function () { if ( mro_electrice_in( WC()->cart->get_cart() ) ) { echo '<p class="form-row form-row-wide"><label class="checkbox"><input type="checkbox" name="mro_aparat_vechi" value="1"> ' . esc_html( mro_set( 'electrice', 'preluare_bifa' ) ) . '</label></p>'; } } );
		add_action( 'woocommerce_checkout_create_order', function ( $o ) { if ( mro_bifa( 'mro_aparat_vechi' ) && mro_electrice_in( WC()->cart->get_cart() ) ) { $o->update_meta_data( '_mro_aparat_vechi', 1 ); } } );
		add_action( 'mro_comenzi_unite', function ( $o, $x ) { if ( $x->get_meta( '_mro_aparat_vechi' ) ) { $o->update_meta_data( '_mro_aparat_vechi', 1 ); $o->save(); } }, 10, 2 );
		add_filter( 'woocommerce_email_order_meta_fields', fn( $l, $a, $o ) => $o->get_meta( '_mro_aparat_vechi' ) ? $l + array( 'mro_aparat_vechi' => array( 'label' => 'Aparat vechi de predat', 'value' => $a ? 'da, sună clientul' : 'da, te sunăm să stabilim cum ajunge la noi' ) ) : $l, 10, 3 );
		add_action( 'woocommerce_admin_order_data_after_shipping_address', fn( $o ) => $o->get_meta( '_mro_aparat_vechi' ) ? print '<p><strong>Predă un aparat vechi, de același fel.</strong> Sună clientul și stabilește cum ajunge la tine. Preluarea e gratuită.</p>' : null );
		add_filter( 'mro_pregatire_note', fn( $l, $o ) => $o->get_meta( '_mro_aparat_vechi' ) ? array_merge( $l, array( 'Clientul predă un aparat vechi.' ) ) : $l, 10, 2 );
	},
);
