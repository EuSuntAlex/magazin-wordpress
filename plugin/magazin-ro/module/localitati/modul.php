<?php
/**
 * Localitatea din lista curierului, dupa judet. Campul ramane un camp: se poate scrie si de mana, si fara JavaScript, iar serverul potriveste ce s-a scris
 * („mun. cluj napoca” => „Cluj-Napoca”) si completeaza codul postal. Lista e cea care vine cu pluginul Sameday, deci merge si fara cont; fara plugin, campul ramane simplu.
 */
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_localitati' ) ) {
	/** Fisierul cu localitati; '' daca nu exista. */
	function mro_loc_fisier(): string { static $f = null; $f ??= apply_filters( 'mro_localitati_sursa', WP_PLUGIN_DIR . '/samedaycourier-shipping/classes/files/cities.json' ); return is_string( $f ) && $f && is_readable( $f ) ? $f : ''; }
	/** Se schimba odata cu lista: browserul si magazinul tin minte ce au citit pana atunci. */
	function mro_loc_versiune(): string { $f = mro_loc_fisier(); return $f ? substr( md5( MRO_VERSIUNE . filesize( $f ) . filemtime( $f ) . filemtime( __FILE__ ) . filemtime( __DIR__ . '/orase.php' ) ), 0, 8 ) : ''; }
	/** Orasele unui judet, cu diacritice. */
	function mro_orase( string $judet ): array { static $o = null; $o ??= require __DIR__ . '/orase.php'; return $o[ $judet ] ?? array(); }
	/** „Cluj-Napoca” => „cluj napoca”, „Barlesti (Bistra)” => „barlesti|bistra”. */
	function mro_loc_cheie( string $s ): string { preg_match( '/^(.*?)\s*(?:\((.*)\))?\s*$/s', strtolower( remove_accents( $s ) ), $m ); return implode( '|', array_filter( array_map( fn( $x ) => trim( preg_replace( '/[^a-z0-9]+/', ' ', $x ) ), array( $m[1], $m[2] ?? '' ) ), 'strlen' ) ); }
	/**
	 * Localitatile unui judet, orasele intai, cu 1 la capat: [ [nume, cod postal, 1], … ]. Curierul scrie „Costesti (Costesti)” cand mai e un sat cu numele orasului. In orasele mari codul difera de la strada la strada (a treia cifra e 0, 1 sau 2),
	 * iar lista il are pe cel al unei singure strazi, deci acolo ramane gol.
	 */
	function mro_localitati( string $judet ): array {
		static $tin = array(); $v = mro_loc_versiune(); if ( ! $v || ! isset( WC()->countries->get_states( 'RO' )[ $judet ] ) ) { return array(); } if ( isset( $tin[ $judet ] ) ) { return $tin[ $judet ]; }
		$l = get_transient( "mro_loc_{$v}_$judet" ); if ( is_array( $l ) ) { return $tin[ $judet ] = $l; }
		$orase = array(); foreach ( mro_orase( $judet ) as $o ) { $orase[ mro_loc_cheie( $o ) ] = array( $o, '' ); } $sate = array(); $gasite = array();
		foreach ( json_decode( (string) file_get_contents( mro_loc_fisier() ), true ) ?: array() as $x ) { // phpcs:ignore
			if ( 'RO' !== ( $x['country_code'] ?? '' ) || $judet !== ( $x['county_code'] ?? '' ) || empty( $x['city_name'] ) ) { continue; } $k = mro_loc_cheie( $x['city_name'] ); $o = explode( '|', $k ); if ( 2 === count( $o ) && $o[0] === $o[1] && isset( $orase[ $o[0] ] ) ) { $k = $o[0]; } $c = preg_match( '/^\d{6}$/', (string) ( $x['postal_code'] ?? '' ) ) ? (string) $x['postal_code'] : '';
			if ( isset( $orase[ $k ] ) ) { $gasite[ $k ] = array( $orase[ $k ][0], 'B' === $judet || preg_match( '/^(?!070)\d\d[0-2]/', $c ) ? '' : $c, 1 ); } else { $sate[ $k ] ??= array( trim( $x['city_name'] ), $c ); }
		}
		uasort( $sate, fn( $a, $b ) => strcasecmp( $a[0], $b[0] ) ); $l = array_merge( array_values( array_intersect_key( array_replace( $orase, $gasite ), $gasite ) ), array_values( $sate ) );
		if ( $l ) { set_transient( "mro_loc_{$v}_$judet", $l, 30 * DAY_IN_SECONDS ); } return $tin[ $judet ] = $l;
	}
	/** „sat Bârlești, com. Bistra” => [ „barlesti”, „bistra” ]. Comuna poate sta si prima, iar judetul scris la coada nu conteaza. */
	function mro_loc_desparte( string $s ): array {
		$s = strtolower( remove_accents( preg_replace( '/(?<=\p{L})î/iu', 'â', $s ) ) ); $p = array(); // „Tîrgu Mureș”, cum se scria inainte
		foreach ( preg_split( '/[(),;\/]+|\s(?=(?:com(?:una)?|sat(?:ul)?|jud(?:etul)?)\b[. ])/', $s ) as $x ) { $x = mro_loc_cheie( $x ); if ( '' !== $x && ! preg_match( '/^jud(etul)?\b/', $x ) ) { $p[] = $x; } }
		return isset( $p[1] ) && preg_match( '/^sat(ul)? /', $p[1] ) ? array( $p[1], $p[0] ) : array( $p[0] ?? '', $p[1] ?? '' );
	}
	/** Felurile in care se poate citi un nume: intreg, fara „mun.”, „com.”, „sat”, cu prescurtarile desfacute. */
	function mro_loc_variante( string $x ): array {
		$b = preg_replace( '/^(?:municipiul|mun|orasul|oras|or|comuna|com|satul|sat|localitatea|loc) (?=.)/', '', $x );
		return array_unique( array( $x, $b, preg_replace( array( '/\bt(?:g|irgu)\b/', '/\br(?:m|imnicu)\b/', '/\bsf\b/', '/\bdr\b(?= t)/', '/\btr\b/' ), array( 'targu', 'ramnicu', 'sfantu', 'drobeta', 'turnu' ), $b ) ) );
	}
	/**
	 * Ce localitate a vrut clientul: [ 'nume', 'cod' ] daca e clar. Altfel, de ce nu: [ 'sector' ] (Bucuresti fara sector), [ 'judet' => … ] (orasul e in alt judet),
	 * [ 'multe' => … ] (mai multe sate cu numele asta) sau [ 'cumva' => … ] (nu e in lista; apropiate). Gol = nu avem lista.
	 */
	function mro_loc_cauta( string $judet, string $oras, string $adresa = '', string $cod = '' ): array {
		$oras = trim( preg_replace( '/\s+/u', ' ', $oras ) ); $l = '' === $oras ? array() : mro_localitati( $judet ); if ( ! $l ) { return array(); }
		if ( 'B' === $judet && $s = mro_sector( $oras, $cod, $adresa ) ) { return array( 'nume' => "Sectorul $s", 'cod' => '' ); }
		list( $nume, $com ) = mro_loc_desparte( $oras ); $v = mro_loc_variante( $nume ); $r = array_map( fn( $x ) => array( $x[0], $x[1], ...explode( '|', mro_loc_cheie( $x[0] ) . '|' ) ), $l ); $lipit = fn( $x ) => str_replace( ' ', '', $x ); $g = array();
		foreach ( array( fn( $x ) => $x, $lipit ) as $f ) { foreach ( $v as $n ) { if ( ! $g && '' !== $n ) { $g = array_values( array_filter( $r, fn( $x ) => $f( $x[2] ) === $f( $n ) ) ); } } }
		if ( count( $g ) > 1 && ! $com && 1 === count( $h = array_values( array_filter( $g, fn( $x ) => '' === $x[3] ) ) ) ) { $g = $h; } // orasul, nu satul cu acelasi nume
		if ( $g && $com && $h = array_values( array_filter( $g, fn( $x ) => in_array( $x[3], mro_loc_variante( $com ), true ) ) ) ) { $g = $h; }
		if ( 1 === count( $g ) ) {
			// Diacriticele scrise de client raman la satele pe care lista le are fara ele.
			$al = preg_match( '/^\s*(?:com(?:una)?|sat(?:ul)?)\b[.\s]+(.+)$/iu', $oras, $m ) ? $m[1] : $oras; $dia = fn( $x ) => remove_accents( $x ) !== $x; $al = $al === mb_strtolower( $al ) || $al === mb_strtoupper( $al ) ? mb_convert_case( $al, MB_CASE_TITLE ) : $al;
			return array( 'nume' => $dia( $al ) && ! $dia( $g[0][0] ) && mro_loc_cheie( $al ) === mro_loc_cheie( $g[0][0] ) ? $al : $g[0][0], 'cod' => $g[0][1] );
		}
		if ( $g ) { return array( 'multe' => array_column( $g, 0 ) ); }
		if ( 'B' !== $judet && in_array( 'bucuresti', $v, true ) ) { return array( 'judet' => 'B' ); }
		foreach ( array_keys( WC()->countries->get_states( 'RO' ) ) as $j ) { if ( 'B' !== $j && $j !== $judet && array_intersect( array_map( 'mro_loc_cheie', mro_orase( $j ) ), $v ) ) { return array( 'judet' => $j ); } }
		if ( 'B' === $judet ) { return array( 'sector' => true ); }
		$n = end( $v ); $a = array(); foreach ( $r as $x ) { $d = levenshtein( substr( $x[2], 0, 100 ), substr( $n, 0, 100 ) ); if ( $d <= max( 1, intdiv( strlen( $n ), 4 ) ) || ( strlen( $n ) > 3 && str_contains( " $x[2] ", " $n " ) ) ) { $a[ $x[0] ] = $d; } } asort( $a ); return array( 'cumva' => array_slice( array_keys( $a ), 0, 3 ) );
	}
	/** Intrebarea pentru client, din raspunsul lui mro_loc_cauta(); '' daca nu e nimic de intrebat. */
	function mro_loc_intrebare( array $r, string $judet, string $oras ): string {
		$j = html_entity_decode( WC()->countries->get_states( 'RO' )[ $judet ] ?? $judet, ENT_QUOTES, 'UTF-8' ); $oras = trim( $oras ); if ( ! $r || isset( $r['nume'] ) ) { return ''; }
		if ( isset( $r['sector'] ) ) { return 'La București, scrie la localitate sectorul, de exemplu „Sectorul 3”.'; }
		if ( isset( $r['judet'] ) ) { return 'B' === $r['judet'] ? 'Bucureștiul se alege la județ, iar la localitate se scrie sectorul.' : "$oras e în județul " . html_entity_decode( WC()->countries->get_states( 'RO' )[ $r['judet'] ], ENT_QUOTES, 'UTF-8' ) . ", nu în $j. Schimbă județul sau localitatea."; }
		if ( isset( $r['multe'] ) ) { return "În județul $j sunt mai multe localități „{$oras}”. Alege-o pe a ta: " . implode( ', ', array_slice( $r['multe'], 0, 8 ) ) . '.'; }
		return "Nu găsim localitatea „{$oras}” în județul $j." . ( $r['cumva'] ? ' Poate e ' . implode( ' sau ', $r['cumva'] ) . '?' : '' );
	}
	/** Raspunsul pentru o adresa trimisa de client, cu campurile „billing_…” sau „shipping_…”. */
	function mro_loc_adresa( array $d, string $t ): array { return 'RO' === ( $d[ "{$t}_country" ] ?? 'RO' ) ? mro_loc_cauta( (string) ( $d[ "{$t}_state" ] ?? '' ), (string) ( $d[ "{$t}_city" ] ?? '' ), (string) ( $d[ "{$t}_address_1" ] ?? '' ), (string) ( $d[ "{$t}_postcode" ] ?? '' ) ) : array(); }
}
return array(
	'titlu' => 'Localitatea din listă', 'grup' => 'comanda',
	'descriere' => 'La comandă și în adresele din cont, clientul alege localitatea din lista curierului, după județ, iar codul poștal se completează singur. În orașele unde codul diferă de la stradă la stradă rămâne gol. Dacă scrie o localitate care nu e în listă, îl întreabă o dată, apoi primește comanda și ți-o semnalează. Lista vine cu pluginul Sameday, chiar și fără cont; fără plugin, câmpul rămâne cel obișnuit.',
	'porneste' => function () {
		mro_ajax( 'localitati', function () {
			$l = mro_localitati( mro_cere( 'judet' ) ); if ( $l ) { header_remove( 'Expires' ); header_remove( 'Pragma' ); header( 'Cache-Control: private, max-age=' . WEEK_IN_SECONDS ); } return $l;
		}, false );
		add_filter( 'mro_date_js', fn( $d ) => ( is_checkout() || is_account_page() ) && mro_loc_versiune() ? $d + array( 'localitati' => mro_loc_versiune() ) : $d );

		// Ce s-a scris se potriveste cu lista, si fara JavaScript. Codul scris de client ramane al lui.
		add_filter( 'woocommerce_checkout_posted_data', function ( $d ) {
			foreach ( array( 'billing', 'shipping' ) as $t ) { $r = mro_loc_adresa( $d, $t ); if ( isset( $r['nume'] ) ) { $d[ "{$t}_city" ] = $r['nume']; if ( '' === trim( (string) ( $d[ "{$t}_postcode" ] ?? '' ) ) ) { $d[ "{$t}_postcode" ] = $r['cod']; } } } return $d;
		} );
		foreach ( array( 'billing', 'shipping' ) as $t ) {
			$r = fn() => mro_loc_adresa( array_map( fn( $x ) => is_scalar( $x ) ? sanitize_text_field( wp_unslash( $x ) ) : '', $_POST ), $t ); // phpcs:ignore
			add_filter( "woocommerce_process_myaccount_field_{$t}_city", fn( $v ) => $r()['nume'] ?? $v ); add_filter( "woocommerce_process_myaccount_field_{$t}_postcode", fn( $v ) => '' === trim( (string) $v ) ? $r()['cod'] ?? $v : $v );
		}

		// O localitate nestiuta se intreaba o singura data: lista poate gresi, iar comanda nu se pierde din cauza ei.
		add_action( 'woocommerce_after_checkout_validation', function ( $d, $e ) {
			if ( ! WC()->cart || ! WC()->cart->needs_shipping() || str_starts_with( mro_livrare_aleasa(), 'local_pickup' ) ) { return; }
			$t = empty( $d['ship_to_different_address'] ) ? 'billing' : 'shipping'; $i = mro_loc_intrebare( mro_loc_adresa( $d, $t ), (string) $d[ "{$t}_state" ], (string) $d[ "{$t}_city" ] ); if ( ! $i ) { return; }
			$stiute = (array) WC()->session->get( 'mro_loc', array() ); $k = md5( $d[ "{$t}_state" ] . '|' . mro_loc_cheie( $d[ "{$t}_city" ] ) ); if ( in_array( $k, $stiute, true ) ) { return; } WC()->session->set( 'mro_loc', array_slice( array( ...$stiute, $k ), -20 ) );
			$e->add( "{$t}_city", esc_html( $i ) . ' Dacă e bine cum ai scris, trimite comanda încă o dată.', array( 'id' => "{$t}_city" ) );
		}, 10, 2 );
		add_action( 'woocommerce_checkout_order_created', function ( $o ) {
			if ( ! $o->get_shipping_methods() || mro_e_ridicare( $o ) ) { return; } $t = $o->get_shipping_city() ? 'shipping' : 'billing'; $a = $o->get_address( $t );
			$i = mro_loc_intrebare( 'RO' === ( $a['country'] ?: 'RO' ) ? mro_loc_cauta( $a['state'], $a['city'], $a['address_1'], $a['postcode'] ) : array(), $a['state'], $a['city'] ); if ( $i ) { $o->add_order_note( "Verifică localitatea înainte de AWB: {$a['city']}. Nu se potrivește cu lista curierului, dar clientul a confirmat-o." ); }
		} );

		// Aceeasi lista cand scrii tu adresa, in panou.
		add_action( 'admin_print_footer_scripts', function () {
			if ( ! in_array( get_current_screen()->id ?? '', array( 'woocommerce_page_wc-orders', 'shop_order' ), true ) || ! mro_loc_versiune() ) { return; }
			wp_print_inline_script_tag( '(function(){const u=' . wp_json_encode( WC_AJAX::get_endpoint( 'mro_localitati' ) . '&v=' . mro_loc_versiune() . '&judet=' ) . ';["billing","shipping"].forEach(t=>{const e=k=>document.getElementById(`_${t}_${k}`);if(!e("city"))return;const d=document.createElement("datalist");d.id=`mro-loc-${t}`;document.body.append(d);let l=[],de="";
document.addEventListener("focusin",async x=>{if(x.target!==e("city"))return;const j=(e("country")||{}).value==="RO"?(e("state")||{}).value||"":"";x.target.setAttribute("list",d.id);if(j===de)return;de=j;d.textContent="";l=[];if(!j)return;try{l=(await(await fetch(u+encodeURIComponent(j))).json()).data||[];d.append(...l.map(x=>new Option(x[1],x[0])))}catch(e){de=""}});
document.addEventListener("change",x=>{if(x.target!==e("city"))return;const g=l.find(y=>y[0]===x.target.value);if(g&&g[1]&&!e("postcode").value)e("postcode").value=g[1]})})})();' );
		} );
		add_filter( 'mro_verificare', function ( $r ) {
			if ( 'yes' === ( get_option( 'woocommerce_samedaycourier_settings', array() )['use_nomenclator'] ?? '' ) ) { $r[] = mro_rand( 'Localitatea din listă', array( 'În WooCommerce > Setări > Livrare > SamedayCourier, „Use Nomenclator” e pornit: pune toate localitățile în pagina comenzii și o încarcă greu. Oprește-l, lista de aici face același lucru.' ), '', 'lansare', 'admin.php?page=wc-settings&tab=shipping&section=samedaycourier' ); } return $r;
		} );
	},
);
