<?php
/** Newsletter cu confirmare pe email si cupon de bun venit. Abonatii stau in magazin: se exporta CSV pentru orice serviciu de trimitere sau ii duce singura functia „Campanii pe email și SMS”. */
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_newsletter_aboneaza' ) ) {
	/** Il trece in lista ca neconfirmat si ii trimite emailul de confirmare. Cine e deja abonat nu mai primeste nimic. */
	function mro_newsletter_aboneaza( string $e, string $sursa ): void {
		global $wpdb; $t = $wpdb->prefix . 'mro_abonati'; $r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE email=%s", $e ) ); // phpcs:ignore
		if ( $r && 'confirmat' === $r->stare && apply_filters( 'mro_abonat_inca', true, $r->email ) ) { return; }
		$tk = $r ? $r->token : mro_nou_token();
		if ( $r ) { $wpdb->update( $t, array( 'stare' => 'neconfirmat', 'limba' => mro_limba() ), array( 'id' => $r->id ) ); } else { $wpdb->insert( $t, array( 'email' => $e, 'token' => $tk, 'sursa' => $sursa, 'limba' => mro_limba(), 'creat' => current_time( 'mysql', true ) ) ); }
		mro_email( $e, 'Confirmă abonarea', 'Confirmă abonarea', '<p>Apasă butonul ca să primești noutăți de la ' . esc_html( get_bloginfo( 'name' ) ) . '. Dacă nu ai cerut tu asta, ignoră emailul.</p>' . mro_buton_email( add_query_arg( 'mro_abonare', $tk, home_url( '/' ) ), 'Confirm abonarea' ) );
	}
}
return array(
	'titlu' => 'Newsletter cu cupon de bun venit', 'grup' => 'vanzare', 'descriere' => 'Formular [newsletter], bifă la comandă și fereastră opțională. Abonarea se confirmă pe email, apoi vine cuponul. Lista se exportă în CSV.',
	'setari' => array( 'reducere' => array( 'eticheta' => 'Cupon de bun venit (%, 0 = fără)', 'tip' => 'numar', 'implicit' => 10 ), 'minim' => array( 'eticheta' => 'Valoare minimă pentru cupon (lei)', 'tip' => 'numar', 'implicit' => 100 ), 'fereastra' => array( 'eticheta' => 'Fereastră după (secunde, 0 = oprită)', 'tip' => 'numar', 'implicit' => 0 ), 'titlu' => array( 'public' => 1, 'eticheta' => 'Titlul ferestrei', 'tip' => 'text', 'implicit' => 'Primul email vine cu o reducere' ) ),
	'lista' => array( 'titlu' => 'Abonați', 'tabel' => 'abonati', 'coloane' => array( 'email' => 'Email', 'stare' => 'Stare', 'sursa' => 'De unde', 'cupon' => 'Cupon', 'limba' => 'Limba', 'creat' => 'Data' ) ),
	'activare' => function () { mro_tabel( 'abonati', "id bigint unsigned NOT NULL AUTO_INCREMENT,\nemail varchar(190) NOT NULL,\nstare varchar(20) NOT NULL DEFAULT 'neconfirmat',\ntoken char(32) NOT NULL,\nsursa varchar(40) NOT NULL DEFAULT '',\ncupon varchar(60) NOT NULL DEFAULT '',\nlimba varchar(5) NOT NULL DEFAULT 'ro',\ncreat datetime NOT NULL,\nPRIMARY KEY  (id),\nUNIQUE KEY email (email),\nKEY token (token)" ); },
	'porneste' => function () {
		$form = fn( $s ) => '<form class="mro-newsletter" data-mro-trimite="newsletter"><input type="hidden" name="sursa" value="' . esc_attr( $s ) . '"><div class="mro-rand"><label class="mro-ascuns" for="mro-nl-' . esc_attr( $s ) . '">Email</label><input class="mro-camp" id="mro-nl-' . esc_attr( $s ) . '" type="email" name="email" required autocomplete="email" placeholder="Emailul tău"><button type="submit" class="mro-buton">Mă abonez</button></div><input class="mro-capcana" name="site_web" tabindex="-1" autocomplete="off" aria-hidden="true"><p class="mro-newsletter__nota">Te poți dezabona oricând. <a href="' . esc_url( get_privacy_policy_url() ) . '">Confidențialitate</a></p><p class="mro-mesaj" role="status" hidden></p></form>';
		add_shortcode( 'newsletter', fn() => $form( 'pagina' ) );
		mro_ajax( 'newsletter', function () {
			$e = sanitize_email( mro_cere( 'email' ) ); if ( ! is_email( $e ) ) { return new WP_Error( 'email', 'Adresa de email nu este corectă.' ); }
			if ( mro_prea_des( 'newsletter', 6, HOUR_IN_SECONDS ) ) { return new WP_Error( 'des', 'Prea multe încercări. Revino peste o oră.' ); }
			if ( ! mro_cere( 'site_web' ) ) { mro_newsletter_aboneaza( $e, sanitize_key( mro_cere( 'sursa' ) ) ); }
			return array( 'mesaj' => 'Ți-am trimis un email. Confirmă abonarea din el.' );
		} );
		// Cand clientul schimba livrarea sau plata, WooCommerce rescrie caseta: bifa pusa trebuie sa ramana.
		add_action( 'woocommerce_review_order_before_submit', fn() => print '<p class="form-row mro-nl-bifa"><label class="checkbox"><input type="checkbox" name="mro_nl" value="1"' . checked( mro_bifa( 'mro_nl' ), true, false ) . '> Vreau noutăți și oferte pe email (opțional)</label></p>' );
		add_action( 'woocommerce_checkout_order_processed', fn( $id, $d, $o ) => ! empty( $_POST['mro_nl'] ) ? mro_newsletter_aboneaza( $o->get_billing_email(), 'comanda' ) : null, 10, 3 ); // phpcs:ignore
		add_action( 'template_redirect', function () {
			global $wpdb; $t = $wpdb->prefix . 'mro_abonati'; $tk = mro_cere( 'mro_abonare' ) ?: mro_cere( 'mro_dezabonare' ); if ( ! preg_match( '/^[a-f0-9]{32}$/', $tk ) ) { return; }
			$r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE token=%s", $tk ) ); if ( ! $r ) { return; }
			$inapoi = array( 'response' => 200, 'link_url' => home_url( '/' ), 'link_text' => 'Înapoi la magazin' );
			if ( mro_cere( 'mro_dezabonare' ) ) { $wpdb->update( $t, array( 'stare' => 'dezabonat' ), array( 'id' => $r->id ) ); do_action( 'mro_abonat', $r->email ); wp_die( 'Te-am dezabonat.', 'Dezabonare', $inapoi ); } // phpcs:ignore
			$proc = (float) mro_set( 'newsletter', 'reducere' );
			$acum = 'confirmat' !== $r->stare && $wpdb->update( $t, array( 'stare' => 'confirmat' ), array( 'id' => $r->id, 'stare' => $r->stare ) ); if ( $acum ) { do_action( 'mro_abonat', $r->email ); }
			if ( $acum && $proc > 0 && ! $r->cupon ) {
				$cod = 'BUNVENIT-' . strtoupper( substr( mro_nou_token(), 0, 8 ) );
				$k = new WC_Coupon(); $k->set_code( $cod ); $k->set_discount_type( 'percent' ); $k->set_amount( $proc ); $k->set_usage_limit( 1 ); $k->set_individual_use( true ); $k->set_minimum_amount( (string) mro_set( 'newsletter', 'minim' ) ); $k->set_email_restrictions( array( $r->email ) ); $k->set_date_expires( time() + 60 * DAY_IN_SECONDS ); $k->save();
				$wpdb->update( $t, array( 'cupon' => $cod ), array( 'id' => $r->id ) ); $r->cupon = $cod;
				mro_email( $r->email, 'Cuponul tău de ' . wc_format_localized_decimal( $proc ) . '%', 'Bine ai venit', '<p>Codul tău este <strong style="font-size:20px">' . esc_html( $cod ) . '</strong>. Scade ' . esc_html( wc_format_localized_decimal( $proc ) ) . '% din comenzile de cel puțin ' . esc_html( mro_lei( (float) mro_set( 'newsletter', 'minim' ), get_woocommerce_currency() ) ) . ', timp de 60 de zile.</p>' . mro_buton_email( wc_get_page_permalink( 'shop' ), 'Vezi produsele' ) . '<p style="font-size:12px"><a href="' . esc_url( add_query_arg( 'mro_dezabonare', $tk, home_url( '/' ) ) ) . '">Dezabonare</a></p>' );
			}
			wp_die( 'Abonarea e confirmată.' . ( $r->cupon ? ' Cuponul tău: <strong>' . esc_html( $r->cupon ) . '</strong>' : '' ), 'Abonare', $inapoi ); // phpcs:ignore
		} );
		if ( (int) mro_set( 'newsletter', 'fereastra' ) > 0 ) { add_action( 'wp_footer', fn() => is_checkout() || is_cart() || is_account_page() ? null : print '<template id="mro-nl-fereastra" data-dupa="' . (int) mro_set( 'newsletter', 'fereastra' ) . '"><h2>' . esc_html( mro_set( 'newsletter', 'titlu' ) ) . '</h2>' . $form( 'fereastra' ) . '</template>' ); }
	},
);
