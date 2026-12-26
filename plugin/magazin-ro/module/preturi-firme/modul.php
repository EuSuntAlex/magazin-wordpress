<?php
/** Preturi pentru firme: fiecare tip de client are reducerile lui, scrise in setari, si, daca e nevoie, preturi pe produs. Le vede doar dupa ce intra in cont. */
defined( 'ABSPATH' ) || exit;
foreach ( array( 'tipuri', 'cont', 'pagina' ) as $f ) { require_once __DIR__ . "/$f.php"; }
// Cererea de cont ramane in contul clientului si cu functia oprita, deci intra oricum in copia datelor lui si se sterge odata cu ele.
if ( ! has_filter( 'woocommerce_privacy_export_customer_personal_data', 'mro_cont_firma_exporta' ) ) { add_filter( 'woocommerce_privacy_export_customer_personal_data', 'mro_cont_firma_exporta', 10, 2 ); add_filter( 'woocommerce_privacy_erase_personal_data_customer', 'mro_cont_firma_sterge', 10, 2 ); }
return array(
	'titlu' => 'Prețuri pentru firme', 'grup' => 'vanzare', 'implicit' => false,
	'descriere' => 'Revânzătorii, firmele sau colaboratorii văd prețurile lor, cu și fără TVA, după ce intră în cont. Reducerile le scrii aici, pe tip de client; un produs poate avea și un preț al lui. Firmele cer singure un cont din pagina „Prețuri pentru firme”, iar tu le răspunzi în Magazin > Clienți firme.',
	'setari' => array(
		'reguli'     => array( 'eticheta' => 'Tipuri de client și reduceri, câte una pe rând', 'tip' => 'zona', 'implicit' => '', 'ajutor' => 'tip | categorie | reducere în procente. Exemplu: Revânzători | toate | 15, apoi pe rândul următor Revânzători | vaze | 20. Regula unei categorii o înlocuiește pe cea generală; cu 0, tipul nu are reducere acolo. Doar numele, fără reducere, înseamnă un tip care are numai prețurile scrise pe produse.' ),
		'fara_tva'   => array( 'eticheta' => 'Arată-le și prețul fără TVA', 'tip' => 'da_nu', 'implicit' => 1 ),
		'cupoane'    => array( 'eticheta' => 'Cupoanele se aplică și peste prețurile lor', 'tip' => 'da_nu', 'implicit' => 0, 'ajutor' => 'Fără bifă, un cupon în procente scade doar produsele la care clientul plătește prețul din magazin. Cardurile cadou merg oricum.' ),
		'cerere'     => array( 'eticheta' => 'Firmele pot cere un cont din site', 'tip' => 'da_nu', 'implicit' => 1 ),
		'prezentare' => array( 'public' => 1, 'eticheta' => 'Textul din pagina „Prețuri pentru firme”', 'tip' => 'zona', 'implicit' => 'Cumperi pentru firmă sau revinzi produsele noastre? Cu un cont de firmă vezi prețurile tale pe fiecare produs, cu și fără TVA.' ),
	),
	'activare' => fn() => mro_set( 'preturi-firme', 'cerere' ) ? mro_pagina( 'preturi-firme', 'Prețuri pentru firme', '<!-- wp:shortcode -->[cont_firma]<!-- /wp:shortcode -->' ) : 0,
	'porneste' => function () {
		// Pretul: dupa promotii (20) si dupa pretul de la care se anunta reducerea (30), inainte de pretul convenit al unei linii de cos (99). Nu apare ca reducere: e pretul lui.
		$pret = function ( $v, $p ) { $t = mro_tip_acum(); $x = $t ? ( $p->is_type( 'variable' ) ? (float) $p->get_variation_price( 'min' ) ?: null : mro_pret_tip( $p, $t ) ) : null; return null !== $x && ( '' === (string) $v || $x < (float) $v - 0.004 ) ? (string) $x : $v; }; $intreg = function ( $v, $p ) { $x = mro_tip_se_aplica( $p ); return null === $x ? $v : (string) $x; };
		foreach ( array( 'woocommerce_product_get_price', 'woocommerce_product_variation_get_price', 'woocommerce_variation_prices_price' ) as $h ) { add_filter( $h, $pret, 40, 2 ); }
		foreach ( array( 'woocommerce_product_get_regular_price', 'woocommerce_product_variation_get_regular_price', 'woocommerce_variation_prices_regular_price', 'woocommerce_variation_prices_sale_price' ) as $h ) { add_filter( $h, $intreg, 40, 2 ); }
		foreach ( array( 'woocommerce_product_get_sale_price', 'woocommerce_product_variation_get_sale_price' ) as $h ) { add_filter( $h, fn( $v, $p ) => null === mro_tip_se_aplica( $p ) ? $v : '', 40, 2 ); }
		add_filter( 'woocommerce_get_variation_prices_hash', function ( $h ) { $t = mro_tip_acum(); if ( $t ) { $h[] = "mro-tip-$t-" . md5( (string) mro_set( 'preturi-firme', 'reguli' ) ); } return $h; } );
		add_filter( 'woocommerce_get_price_html', fn( $h, $p ) => mro_tip_acum() && mro_set( 'preturi-firme', 'fara_tva' ) && str_contains( (string) $h, 'amount' ) ? $h . mro_tip_fara_tva( $p ) : $h, 24, 2 );
		add_action( 'mro_zona_produs-pret', fn( $p ) => $p ? print mro_tip_nota( $p ) : null, 3 ); // phpcs:ignore
		add_filter( 'woocommerce_available_variation', function ( $d, $p, $v ) { $n = mro_tip_acum() ? mro_tip_nota( $v ) : ''; if ( $n && $d['price_html'] ) { $d['price_html'] .= $n; } return $d; }, 21, 3 );
		foreach ( array( 'woocommerce_cart_totals_after_order_total', 'woocommerce_review_order_after_order_total' ) as $h ) { add_action( $h, function () { if ( mro_tip_acum() && mro_set( 'preturi-firme', 'fara_tva' ) && WC()->cart->get_total_tax() > 0 ) { echo '<tr class="mro-total-net"><th>Total fără TVA</th><td data-title="Total fără TVA">' . wc_price( (float) WC()->cart->get_total( 'edit' ) - (float) WC()->cart->get_total_tax() ) . '</td></tr>'; } } ); } // phpcs:ignore

		// Cupoanele: cele „fara produse reduse” nu ating pretul de firma, iar fara bifa din setari, nici cele in procente sau pe produs.
		$alui = fn( $p ) => $p instanceof WC_Product && null !== mro_tip_se_aplica( $p );
		add_filter( 'woocommerce_coupon_is_valid_for_product', fn( $v, $p, $c ) => $v && ! ( ( ! mro_set( 'preturi-firme', 'cupoane' ) || $c->get_exclude_sale_items() ) && $alui( $p ) ), 21, 3 );
		add_filter( 'woocommerce_coupon_is_valid_for_sale_items', fn( $v, $c, $d ) => $v && ! array_filter( $d->get_items_to_validate(), fn( $i ) => $alui( $i->product ) ), 21, 3 );
		add_filter( 'woocommerce_coupon_error', fn( $m, $cod ) => WC_Coupon::E_WC_COUPON_NOT_APPLICABLE === (int) $cod && mro_tip_acum() ? 'Cuponul nu se adună cu prețurile tale. Ai deja un preț mai mic decât cel din magazin.' : $m, 10, 2 );

		// Contul clientului.
		add_shortcode( 'cont_firma', 'mro_cont_firma_html' ); mro_ajax( 'cont_firma', 'mro_cont_firma_primeste' );
		add_action( 'woocommerce_account_dashboard', function () {
			$t = mro_tip_client( get_current_user_id() ); $u = mro_pagina_url( 'preturi-firme' ); if ( $t ) { echo '<p class="mro-cont-tip">Vezi prețurile pentru <strong>' . esc_html( mro_tip_nume( $t ) ) . '</strong> pe fiecare produs, cu și fără TVA.</p>'; } elseif ( $u && mro_set( 'preturi-firme', 'cerere' ) && 'publish' === get_post_status( (int) get_option( 'mro_pagini', array() )['preturi-firme'] ) ) { echo '<p class="mro-cont-tip">Cumperi pentru firmă sau revinzi? <a href="' . esc_url( $u ) . '">Cere prețuri pentru firme</a>.</p>'; }
		}, 5 );
		add_action( 'template_redirect', function () {
			if ( is_user_logged_in() && 'firma' === mro_cere( 'mro_dupa' ) && is_account_page() && mro_pagina_url( 'preturi-firme' ) ) { wp_safe_redirect( mro_pagina_url( 'preturi-firme' ) ); exit; }
			$p = (int) ( get_option( 'mro_pagini', array() )['preturi-firme'] ?? 0 ); if ( $p && is_page( $p ) && is_user_logged_in() ) { nocache_headers(); }
		} );
		add_filter( 'mro_texte_magazin', fn( $l ) => $l + array_fill_keys( array_column( mro_tipuri(), 'nume' ), 'Prețuri pentru firme: tipul de client' ) );

		// Comanda tine minte tipul; cea scrisa din panou primeste preturile clientului ei.
		add_action( 'woocommerce_checkout_create_order', function ( $o ) { $t = mro_tip_acum(); if ( $t ) { $o->update_meta_data( '_mro_tip_client', mro_tip_nume( $t ) ); } } );
		add_action( 'woocommerce_admin_order_data_after_order_details', function ( $o ) { $t = (string) $o->get_meta( '_mro_tip_client' ) ?: mro_tip_nume( mro_tip_client( $o->get_customer_id() ) ); if ( $t ) { echo '<p class="form-field form-field-wide" style="clear:both"><strong>Tip de client: ' . esc_html( $t ) . '</strong></p>'; } } );
		foreach ( array( 'woocommerce_add_order_item', 'woocommerce_add_order_fee' ) as $a ) { add_action( "wp_ajax_$a", function () { $o = current_user_can( 'edit_shop_orders' ) ? wc_get_order( absint( mro_cere( 'order_id' ) ) ) : null; if ( $o ) { $GLOBALS['mro_tip_pentru'] = absint( mro_cere( 'mro_client' ) ) ?: $o->get_customer_id(); } }, 1 ); }
		add_action( 'admin_print_footer_scripts', function () { if ( in_array( get_current_screen()->id ?? '', array( 'woocommerce_page_wc-orders', 'shop_order' ), true ) ) { echo '<script>window.jQuery&&jQuery.ajaxPrefilter(function(o){const c=document.getElementById("customer_user");if(c&&c.value&&typeof o.data==="string"&&o.data.indexOf("action=woocommerce_add_order_item")>-1)o.data+="&mro_client="+encodeURIComponent(c.value)})</script>'; } } );
		add_filter( 'woocommerce_order_actions', function ( $l, $o = null ) { $t = $o instanceof WC_Order && ! $o->get_date_paid() && ! mro_expediata( $o ) && $o->has_status( array( 'pending', 'on-hold', 'processing' ) ) ? mro_tip_client( $o->get_customer_id() ) : ''; return $t ? $l + array( 'mro_tip_pune' => 'Pune prețurile pentru ' . mro_tip_nume( $t ) ) : $l; }, 10, 2 );
		add_action( 'woocommerce_order_action_mro_tip_pune', function ( $o ) { $n = mro_tip_in_comanda( $o ); $t = mro_tip_nume( mro_tip_client( $o->get_customer_id() ) ); $o->update_meta_data( '_mro_tip_client', $t ); $o->save(); $o->add_order_note( $n ? "Prețurile pentru $t, puse la " . mro_cate( $n, 'produs', 'produse' ) . '. Total: ' . mro_lei( (float) $o->get_total() ) . '.' : "Produsele aveau deja prețurile pentru $t sau unele mai mici.", 0, true ); } );

		// In panou: tipul in contul clientului, pretul fiecarui tip pe produs, cererile in „De facut azi”.
		if ( is_admin() ) { mro_firme_porneste_pagina(); }
		foreach ( array( 'show_user_profile', 'edit_user_profile' ) as $h ) { add_action( $h, function ( $u ) { if ( current_user_can( 'manage_woocommerce' ) ) { echo '<h2>Prețuri pentru firme</h2><table class="form-table" role="presentation"><tr><th><label for="mro-tip-client">Tip de client</label></th><td>' . mro_tip_alege( 'mro_tip_client', (string) get_user_meta( $u->ID, '_mro_tip_client', true ), 'prețul din magazin', 'mro-tip-client' ) . '</td></tr></table>'; } } ); } // phpcs:ignore
		foreach ( array( 'personal_options_update', 'edit_user_profile_update' ) as $h ) { add_action( $h, function ( $id ) { $t = isset( $_POST['mro_tip_client'] ) && current_user_can( 'manage_woocommerce' ) && current_user_can( 'edit_user', $id ) ? sanitize_title( mro_cere( 'mro_tip_client' ) ) : null; if ( null !== $t && ( '' === $t || isset( mro_tipuri()[ $t ] ) ) ) { mro_tip_pune( (int) $id, $t ); } } ); } // phpcs:ignore
		$camp = fn( array $t ) => array( 'label' => 'Preț pentru ' . $t['nume'] . ' (lei)', 'data_type' => 'price', 'desc_tip' => true, 'description' => 'Cu TVA. Gol = după regulile din Magazin > Clienți firme.' );
		add_action( 'woocommerce_product_options_pricing', function () use ( $camp ) { global $product_object; foreach ( mro_tipuri() as $s => $t ) { woocommerce_wp_text_input( array( 'id' => mro_tip_meta( $s ), 'value' => wc_format_localized_price( (string) $product_object->get_meta( mro_tip_meta( $s ) ) ) ) + $camp( $t ) ); } } );
		add_action( 'woocommerce_variation_options_pricing', function ( $i, $d, $v ) use ( $camp ) { $n = 0; foreach ( mro_tipuri() as $s => $t ) { $m = mro_tip_meta( $s ); woocommerce_wp_text_input( array( 'id' => "v{$m}_$i", 'name' => "v{$m}[$i]", 'value' => wc_format_localized_price( (string) get_post_meta( $v->ID, $m, true ) ), 'wrapper_class' => 'form-row ' . ( $n++ % 2 ? 'form-row-last' : 'form-row-first' ) ) + $camp( $t ) ); } }, 12, 3 );
		$pune = function ( $p, $x, string $s ) { $x = is_string( $x ) ? mro_numar( wp_unslash( $x ) ) : null; $x > 0 ? $p->update_meta_data( mro_tip_meta( $s ), wc_format_decimal( $x ) ) : $p->delete_meta_data( mro_tip_meta( $s ) ); };
		add_action( 'woocommerce_admin_process_product_object', function ( $p ) use ( $pune ) { foreach ( array_keys( mro_tipuri() ) as $s ) { if ( isset( $_POST[ mro_tip_meta( $s ) ] ) ) { $pune( $p, $_POST[ mro_tip_meta( $s ) ], $s ); } } } ); // phpcs:ignore
		add_action( 'woocommerce_admin_process_variation_object', function ( $v, $i ) use ( $pune ) { foreach ( array_keys( mro_tipuri() ) as $s ) { $x = $_POST[ 'v' . mro_tip_meta( $s ) ][ $i ] ?? null; if ( null !== $x ) { $pune( $v, $x, $s ); } } }, 10, 2 ); // phpcs:ignore
		add_filter( 'mro_csv', function ( $l ) { foreach ( mro_tipuri() as $s => $t ) { $l[ mro_tip_meta( $s ) ] = array( 'Preț pentru ' . $t['nume'] ); } return $l; } );
		add_filter( 'mro_de_facut', function ( $l ) { $l[] = array( count( mro_firme_cereri() ), 'firmă așteaptă răspuns la cererea de cont', 'firme așteaptă răspuns la cererea de cont', 'admin.php?page=mro-firme' ); return $l; } );
		add_filter( 'mro_verificare', function ( $l ) {
			global $wpdb; $g = array_merge( ...array_values( array_column( mro_tipuri(), 'gresite' ) ), ...array( array() ) ); $are = $wpdb->get_col( "SELECT DISTINCT meta_value FROM $wpdb->usermeta WHERE meta_key = '_mro_tip_client'" ); $fara = array_diff( $are, array_keys( mro_tipuri() ) );
			$l[] = mro_rand( 'Prețuri pentru firme', array( mro_tipuri() ? '' : 'Nu ai scris niciun tip de client: Magazin > Funcții > Prețuri pentru firme.', $g ? 'Reguli pe care nu le înțeleg: „' . implode( '”, „', $g ) . '”.' : '', $fara ? 'Sunt clienți cu un tip care nu mai e în reguli: „' . implode( '”, „', $fara ) . '”. Văd prețurile din magazin.' : '' ), 'Fiecare tip de client are reducerile lui.', 'lansare', 'admin.php?page=mro-firme' ); return $l;
		} );
	},
);
