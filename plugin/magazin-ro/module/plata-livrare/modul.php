<?php
/**
 * OUG 34/2014, art. 8 alin. 3: cel tarziu la inceputul comenzii, site-ul arata ce plati primeste si unde livreaza. Pe pagina produsului se vad si costul
 * livrarii, pragul de transport gratuit si zilele de retur, iar pe pagina Livrare preturile fiecarei zone. Totul vine din setarile WooCommerce.
 */
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_plati' ) ) {
	/** Metodele de plata pornite, cu taxa de ramburs langa ea. Un produs virtual nu se poate plati la livrare. */
	function mro_plati( bool $virtual = false ): array {
		$l = array(); $t = mro_activ( 'taxa-ramburs' ) ? (float) mro_set( 'taxa-ramburs', 'suma' ) : 0;
		foreach ( WC()->payment_gateways()->payment_gateways() as $g ) { if ( 'yes' === $g->enabled && ! ( $virtual && 'cod' === $g->id ) ) { $l[ $g->id ] = wp_strip_all_tags( $g->get_title() ) . ( 'cod' === $g->id && $t > 0 ? ' (+' . mro_lei( $t ) . ')' : '' ); } }
		return (array) apply_filters( 'mro_plati', $l );
	}
	/** Metodele unei zone, cu pretul final: [ [nume, lei sau null daca pretul e o formula, felul: local_pickup, flat_rate, easybox, acasa, cargus:punct…], … ] si pragul de transport gratuit. */
	function mro_zona_livrari( array $metode ): array {
		$l = array(); $gratis = 0.0; $cote = WC_Tax::get_base_tax_rates();
		foreach ( $metode as $m ) {
			if ( 'yes' !== $m->enabled ) { continue; }
			if ( 'free_shipping' === $m->id ) { if ( in_array( $m->requires, array( 'min_amount', 'either' ), true ) ) { $gratis = (float) $m->min_amount; } elseif ( ! $m->requires ) { $l[] = array( $m->title, 0.0, $m->id ); } continue; }
			if ( 'samedaycourier' === $m->id && function_exists( 'mro_sameday_pret' ) && mro_activ( 'sameday' ) ) { foreach ( mro_sameday_servicii() as $s ) { $p = mro_sameday_pret( $s[0], (int) $m->instance_id ); if ( $p > 0 ) { $l[] = array( mro_set( 'sameday', "nume_{$s[0]}" ), $p, $s[0] ); } } continue; }
			$k = mro_curier_ales( (string) $m->id ); if ( $k && $k->e() ) { $fel = $k->fel( $m->id ); $p = $k->apare( $fel ) ? $k->pret( $m->id, (int) $m->instance_id ) : 0; if ( $p > 0 ) { $l[] = array( $k->numele( $m->id ), $p, "$k->cheie:$fel" ); } continue; }
			$c = $m->get_option( 'cost' ); $c = '' === $c && 'local_pickup' === $m->id ? 0.0 : ( is_numeric( $c ) ? (float) $c : null ); if ( $c && 'taxable' === $m->tax_status && wc_tax_enabled() ) { $c = round( $c + array_sum( WC_Tax::calc_shipping_tax( $c, $cote ) ), 2 ); }
			$l[] = array( $m->title, $c, $m->id );
		}
		return array( $l, $gratis );
	}
	/** Numele zonei, asa cum il intelege clientul: „Restul țării”, „Delta Dunării (Tulcea)”. Judetele se scriu doar daca numele nu le cuprinde. */
	function mro_zona_nume( array $z, bool $alte ): string {
		$t = WC()->countries; $l = array(); $cod = array(); $tara = false; $c = fn( $x ) => strtolower( remove_accents( html_entity_decode( $x, ENT_QUOTES, 'UTF-8' ) ) );
		foreach ( $z['zone_locations'] as $x ) {
			if ( 'state' === $x->type ) { list( $a, $b ) = explode( ':', $x->code ) + array( 1 => '' ); $l[] = $t->get_states( $a )[ $b ] ?? $b; } elseif ( 'postcode' === $x->type ) { $cod[] = str_replace( '...', '–', $x->code ); }
			elseif ( 'country' === $x->type ) { $l[] = $t->countries[ $x->code ] ?? $x->code; $tara = $tara || $x->code === $t->get_base_country(); }
		}
		if ( $tara && ! $cod ) { return $alte ? 'Restul țării' : $z['zone_name']; }
		$l = array_filter( array_map( fn( $x ) => html_entity_decode( $x, ENT_QUOTES, 'UTF-8' ), $l ), fn( $x ) => ! str_contains( $c( $z['zone_name'] ), $c( $x ) ) ); $l = count( $l ) > 14 ? array( mro_cate( count( $l ), 'județ', 'județe' ) ) : $l;
		if ( $cod ) { $l[] = count( $cod ) > 4 ? 'doar unele coduri poștale' : 'codurile poștale ' . implode( ', ', $cod ); }
		return $z['zone_name'] . ( $l ? ' (' . implode( ', ', $l ) . ')' : '' );
	}
	/** Livrarile, pe zone: [ [nume, metode, prag, e zona tarii intregi], … ]. Se tin minte pana schimbi ceva la livrare. */
	function mro_livrari(): array { return mro_in_limba( 'ro', 'mro_livrari_ia' ); } // se tin minte in romana; pagina le traduce la iesire
	function mro_livrari_ia(): array {
		$k = 'mro_livrari_' . md5( MRO_VERSIUNE . WC_Cache_Helper::get_transient_version( 'shipping' ) . wp_json_encode( array( get_option( 'mro_setari' )['sameday'] ?? '', mro_activ( 'sameday' ), array_map( fn( $c ) => array( get_option( 'mro_setari' )[ $c->cheie ] ?? '', $c->e(), $c->apare( 'punct' ) ), mro_curieri_legati() ) ) ) ); $r = get_transient( $k ); if ( is_array( $r ) ) { return $r; }
		$z = array_values( WC_Shipping_Zones::get_zones() ); $r = array(); $zero = WC_Shipping_Zones::get_zone( 0 );
		foreach ( $z as $x ) { list( $m, $g ) = mro_zona_livrari( $x['shipping_methods'] ); if ( $m ) { $r[] = array( mro_zona_nume( $x, count( $z ) > 1 ), $m, $g, 'România' === $x['zone_name'] || array_filter( $x['zone_locations'], fn( $y ) => 'country' === $y->type && $y->code === WC()->countries->get_base_country() ) && ! array_filter( $x['zone_locations'], fn( $y ) => 'postcode' === $y->type ) ); } }
		list( $m, $g ) = $zero ? mro_zona_livrari( $zero->get_shipping_methods() ) : array( array(), 0 ); if ( $m ) { $r[] = array( 'În alte locuri', $m, $g, ! $z ); }
		set_transient( $k, $r, DAY_IN_SECONDS ); return $r;
	}
	function mro_tari_livrare(): string { $t = array_values( WC()->countries->get_shipping_countries() ); return ( 1 === count( $t ) ? 'doar în ' : '' ) . ( count( $t ) > 6 ? mro_cate( count( $t ), 'țară', 'țări' ) : implode( ', ', $t ) ); }
	/** La mai mult de patru feluri de livrare, randul scurt le strange in doua: acasa si la un punct de ridicare. Raspuns: [ numele livrarii => numele grupei ]. Lista intreaga e pe pagina Livrare. */
	function mro_livrari_grupe( array $z ): array {
		$n = array(); foreach ( $z as $x ) { foreach ( $x[1] as $m ) { $n[ $m[0] ] = preg_match( '/(?:^|:)(acasa|easybox|punct)$/', (string) $m[2], $y ) ? ( 'acasa' === $y[1] ? 'Curier la adresă' : 'Locker sau punct de ridicare' ) : ''; } }
		$n = count( $n ) > 4 ? array_filter( $n ) : array(); $c = array_count_values( $n ); return array_filter( $n, fn( $g ) => $c[ $g ] > 1 );
	}
	/** Toate zonele intr-un rand: ce se poate alege in toata tara, cu „de la” unde pretul difera, apoi pragul si ce e mereu gratuit. Curierul unei singure zone apare pe pagina Livrare. */
	function mro_livrari_rand(): array {
		$z = mro_livrari(); $tara = array_filter( $z, fn( $x ) => $x[3] ); $p = array(); $l = array(); $gratis = array(); $gr = mro_livrari_grupe( $z ); foreach ( $z as $x ) { foreach ( $x[1] as $m ) { $p[ $gr[ $m[0] ] ?? $m[0] ][] = $m[1]; } }
		if ( $tara ) { $p = array_intersect_key( $p, array_flip( array_map( fn( $n ) => $gr[ $n ] ?? $n, array_merge( ...array_map( fn( $x ) => array_column( $x[1], 0 ), array_values( $tara ) ) ) ) ) ); }
		foreach ( $p as $n => $v ) { $v = array_filter( $v, fn( $x ) => null !== $x ); $de = $v ? min( $v ) : 0; if ( $v && ! $de ) { $gratis[] = $n . ( max( $v ) > 0 ? ', gratuit în unele zone' : ', gratuit' ); } else { $l[] = $n . ( ! $v ? '' : ( $de === max( $v ) ? ' ' : ' de la ' ) . mro_lei( $de ) ); } }
		$g = array_filter( array_column( $z, 2 ) ); if ( $g ) { $l[] = count( $g ) < count( $z ) ? 'gratuit de la ' . mro_lei( min( $g ) ) . ' în unele zone' : ( min( $g ) === max( $g ) ? 'gratuit de la ' . mro_lei( min( $g ) ) : 'gratuit de la ' . mro_lei( min( $g ) ) . '–' . mro_lei( max( $g ) ) . ', după zonă' ); }
		return array_merge( $l, $gratis );
	}
	/** Linkul catre pagina Livrare, cand preturile difera de la o zona la alta sau randul e strans. */
	function mro_livrari_link(): string { $z = mro_livrari(); $t = count( $z ) > 1 ? 'Prețurile pe zone' : ( mro_livrari_grupe( $z ) ? 'Toate prețurile' : '' ); $u = $t ? mro_pagina_url( 'livrare' ) : ''; return $u ? ' <a href="' . esc_url( $u ) . "\">$t</a>" : ''; }
	function mro_plata_livrare( string $unde = '' ): string {
		$p = mro_plati(); $m = mro_livrari_rand(); if ( ! $p && ! $m ) { return ''; }
		return '<div class="mro-pl' . ( $unde ? " mro-pl--$unde" : '' ) . '">' . ( $p ? '<p><strong>Cum plătești:</strong> ' . esc_html( implode( ' · ', $p ) ) . '</p>' : '' )
			. ( $m ? '<p><strong>Unde livrăm:</strong> ' . esc_html( mro_tari_livrare() . ' · ' . implode( ' · ', $m ) ) . mro_livrari_link() . '</p>' : '' ) . '</div>';
	}
	/** Pe pagina produsului: cat costa livrarea, in cate zile se poate returna si cum se plateste. */
	function mro_plata_livrare_produs( WC_Product $p ): string {
		$z = mro_livrari(); $g = array_column( $z, 2 ); $pret = $p->is_type( 'variable' ) ? (float) $p->get_variation_price( 'min', true ) : (float) wc_get_price_to_display( $p ); $l = array();
		// Peste cel mai mare prag, livrarea e gratuita oriunde, chiar daca se cumpara doar produsul asta.
		if ( $z && ! $p->is_virtual() ) { $l['camion'] = $g && min( $g ) > 0 && $pret >= max( $g ) ? '<strong>Livrare gratuită</strong> la acest produs, pentru că trece de ' . esc_html( mro_lei( max( $g ) ) ) : '<strong>Livrare:</strong> ' . esc_html( implode( ' · ', mro_livrari_rand() ) ) . mro_livrari_link(); }
		if ( ! $p->is_virtual() && function_exists( 'mro_retur_produs' ) && mro_activ( 'retragere' ) ) { $l['retur'] = mro_retur_produs( $p ); }
		if ( $x = mro_plati( $p->is_virtual() ) ) { $l['card'] = '<strong>Plată:</strong> ' . esc_html( implode( ' · ', $x ) ); }
		$h = ''; foreach ( array_filter( $l ) as $i => $t ) { $h .= '<li>' . mro_icon( $i ) . "<span>$t</span></li>"; } return $h ? "<ul class=\"mro-pl mro-pl--produs\">$h</ul>" : '';
	}
	/** Pe pagina Livrare: preturile fiecarei zone. E o lista, nu un tabel, ca sa se citeasca la fel pe telefon si in emailul cu textele legale. */
	function mro_preturi_livrare(): string {
		$z = mro_livrari(); if ( ! $z ) { return ''; } $pret = fn( $x ) => null === $x ? '' : ( $x > 0 ? mro_lei( $x ) : 'gratuit' ); $h = '';
		if ( 1 === count( $z ) ) {
			foreach ( $z[0][1] as $m ) { $h .= '<li>' . esc_html( $m[0] ) . ( null === $m[1] ? '' : ': <strong>' . esc_html( $pret( $m[1] ) ) . '</strong>' ) . '</li>'; } if ( $z[0][2] ) { $h .= '<li>Curier gratuit la comenzile de la <strong>' . esc_html( mro_lei( $z[0][2] ) ) . '</strong></li>'; }
		} else {
			foreach ( $z as $x ) { $r = array(); $gr = array(); foreach ( $x[1] as $m ) { if ( 0.0 === $m[1] ) { $gr[] = "$m[0], gratuit"; } else { $r[] = trim( "$m[0] " . $pret( $m[1] ) ); } } if ( $x[2] ) { $r[] = 'gratuit de la ' . mro_lei( $x[2] ); } $r = array_merge( $r, $gr ); $h .= '<li><strong>' . esc_html( $x[0] ) . ':</strong> ' . esc_html( implode( ' · ', $r ) ) . '</li>'; }
		}
		$t = isset( mro_plati()['cod'] ) && mro_activ( 'taxa-ramburs' ) ? (float) mro_set( 'taxa-ramburs', 'suma' ) : 0;
		return '<p>Livrăm ' . esc_html( mro_tari_livrare() ) . '. Prețurile de mai jos sunt pentru toată comanda' . ( wc_tax_enabled() ? ', cu TVA' : '' ) . '.</p><ul class="mro-preturi">' . $h . '</ul>' . ( $t > 0 ? '<p>Dacă plătești la livrare, se adaugă ' . esc_html( mro_lei( $t ) ) . '.</p>' : '' );
	}
}
return array(
	'titlu' => 'Cum plătești și unde livrăm', 'grup' => 'legal',
	'descriere' => 'Metodele de plată, țările și prețurile de livrare, arătate înainte de comandă, cum cere legea: în subsol, în coș și la începutul comenzii. Pe produs apar costul livrării, de la cât e gratuită, zilele de retur și plățile. Prețurile vin din setările de livrare, cu zonele lor. Pe pagini: [preturi_livrare] și [plata_livrare].',
	'porneste' => function () {
		$pune = fn( $u ) => fn() => print mro_plata_livrare( $u ); // phpcs:ignore
		add_action( 'mro_zona_subsol', $pune( 'subsol' ), 1 );
		add_action( 'mro_zona_produs-cos', fn( $p ) => $p && ! $p->is_type( 'external' ) ? print mro_plata_livrare_produs( $p ) : null, 35 ); // phpcs:ignore
		add_action( 'woocommerce_proceed_to_checkout', $pune( 'cos' ), 30 );
		add_action( 'woocommerce_before_checkout_form', $pune( 'comanda' ), 1 );
		add_shortcode( 'plata_livrare', fn() => mro_plata_livrare() );
		add_shortcode( 'preturi_livrare', 'mro_preturi_livrare' );
		// Bara de sus promite transport gratuit de la o suma: sa fie adevarat in toate zonele.
		add_filter( 'mro_verificare', function ( $r ) {
			$t = mro_activ( 'anunt' ) ? (string) mro_set( 'anunt', 'text' ) : ''; if ( ! preg_match( '/(?:transport|livrare)[^.]*gratuit/iu', $t ) || ! preg_match( '/(\d[\d.]*(?:,\d+)?)\s*(?:de\s+)?lei/u', $t, $m ) ) { return $r; } $n = (float) str_replace( array( '.', ',' ), array( '', '.' ), $m[1] );
			$rau = array_map( fn( $z ) => $z[0] . ( $z[2] ? ' (de la ' . mro_lei( $z[2] ) . ')' : ' (nu are prag)' ), array_filter( mro_livrari(), fn( $z ) => array_filter( $z[1], fn( $x ) => $x[1] > 0 ) && ( ! $z[2] || $z[2] > $n ) ) );
			if ( $rau ) { $r[] = mro_rand( 'Bara de anunț', array( "Scrie „{$t}”, dar nu e așa peste tot: " . implode( ', ', $rau ) . '. Schimbă textul sau pragul.' ), '', 'lansare', 'admin.php?page=magazin-ro#modul-anunt' ); } return $r;
		} );
	},
);
