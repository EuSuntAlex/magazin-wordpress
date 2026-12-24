<?php
/** OUG 34/2014, art. 8 alin. 3: cel tarziu la inceputul comenzii, site-ul arata ce plati primeste si unde livreaza. Totul vine din setarile WooCommerce. */
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_plati' ) ) {
	/** Metodele de plata pornite, cu taxa de ramburs langa ea. */
	function mro_plati(): array {
		$l = array(); $t = mro_activ( 'taxa-ramburs' ) ? (float) mro_set( 'taxa-ramburs', 'suma' ) : 0;
		foreach ( WC()->payment_gateways()->payment_gateways() as $g ) { if ( 'yes' === $g->enabled ) { $l[ $g->id ] = wp_strip_all_tags( $g->get_title() ) . ( 'cod' === $g->id && $t > 0 ? ' (+' . mro_lei( $t ) . ')' : '' ); } }
		return $l;
	}
	function mro_lei( float $x ): string { return html_entity_decode( wp_strip_all_tags( wc_price( $x, array( 'decimals' => floor( $x ) === $x ? 0 : 2 ) ) ), ENT_QUOTES, 'UTF-8' ); }
	/** Tarile si metodele de livrare, cu preturile finale: [tari, metode, gratuit de la]. Se tin minte pana schimbi ceva la livrare. */
	function mro_livrari(): array {
		$k = 'mro_livrari_' . md5( WC_Cache_Helper::get_transient_version( 'shipping' ) . wp_json_encode( array( get_option( 'mro_setari' )['sameday'] ?? '', mro_activ( 'sameday' ), get_option( 'woocommerce_specific_allowed_countries' ) ) ) ); $r = get_transient( $k ); if ( is_array( $r ) ) { return $r; }
		$met = array(); $gratis = 0.0; $cote = WC_Tax::get_base_tax_rates();
		foreach ( WC_Shipping_Zones::get_zones() as $z ) {
			foreach ( $z['shipping_methods'] as $m ) {
				if ( 'yes' !== $m->enabled ) { continue; }
				if ( 'free_shipping' === $m->id ) { $gratis = in_array( $m->requires, array( 'min_amount', 'either' ), true ) ? (float) $m->min_amount : ( $m->requires ? 0.0 : 0.0 ); if ( ! $m->requires ) { $met[ $m->title ] = $m->title; } continue; }
				if ( 'samedaycourier' === $m->id && function_exists( 'mro_sameday_servicii' ) ) { foreach ( mro_sameday_servicii() as $s ) { $p = (float) mro_set( 'sameday', "pret_{$s[0]}" ); if ( $p > 0 ) { $n = mro_set( 'sameday', "nume_{$s[0]}" ); $met[ $n ] = "$n " . mro_lei( $p ); } } continue; }
				$c = $m->get_option( 'cost' ); $c = is_numeric( $c ) ? (float) $c : null; if ( $c && 'taxable' === $m->tax_status && wc_tax_enabled() ) { $c += array_sum( WC_Tax::calc_shipping_tax( $c, $cote ) ); }
				$met[ $m->title ] = $m->title . ( null === $c || ( ! $c && 'local_pickup' !== $m->id ) ? '' : ( $c ? ' ' . mro_lei( round( $c, 2 ) ) : ', gratuit' ) );
			}
		}
		$r = array( array_values( WC()->countries->get_shipping_countries() ), array_values( $met ), $gratis ); set_transient( $k, $r, DAY_IN_SECONDS ); return $r;
	}
	function mro_plata_livrare( string $unde = '' ): string {
		$p = mro_plati(); list( $t, $m, $g ) = mro_livrari(); if ( ! $p && ! $m ) { return ''; }
		$tari = count( $t ) > 6 ? mro_cate( count( $t ), 'țară', 'țări' ) : implode( ', ', $t );
		return '<div class="mro-pl' . ( $unde ? " mro-pl--$unde" : '' ) . '">' . ( $p ? '<p><strong>Cum plătești:</strong> ' . esc_html( implode( ' · ', $p ) ) . '</p>' : '' )
			. ( $m ? '<p><strong>Unde livrăm:</strong> ' . esc_html( ( 1 === count( $t ) ? "doar în $tari" : $tari ) . ' · ' . implode( ' · ', $m ) . ( $g ? ' · gratuit de la ' . mro_lei( $g ) : '' ) ) . '</p>' : '' ) . '</div>';
	}
}
return array(
	'titlu' => 'Cum plătești și unde livrăm', 'grup' => 'legal',
	'descriere' => 'Metodele de plată, țările și prețurile de livrare, arătate înainte de comandă, cum cere legea: în subsol, pe produs, în coș și la începutul comenzii. Se actualizează singure din setările de plată și livrare. Oriunde altundeva: [plata_livrare].',
	'porneste' => function () {
		$pune = fn( $u ) => fn() => print mro_plata_livrare( $u ); // phpcs:ignore
		add_action( 'mro_zona_subsol', $pune( 'subsol' ), 1 );
		add_action( 'mro_zona_produs-cos', fn( $p ) => $p && ! $p->is_type( 'external' ) ? print mro_plata_livrare( 'produs' ) : null, 35 ); // phpcs:ignore
		add_action( 'woocommerce_proceed_to_checkout', $pune( 'cos' ), 30 );
		add_action( 'woocommerce_before_checkout_form', $pune( 'comanda' ), 1 );
		add_shortcode( 'plata_livrare', fn() => mro_plata_livrare() );
	},
);
