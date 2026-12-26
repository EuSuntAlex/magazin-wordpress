<?php
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_raport' ) ) {
	function mro_raport(): string {
		$f = function ( int $a, int $b ): array { $t = 0; $n = 0; $p = array(); foreach ( wc_get_orders( array( 'limit' => -1, 'type' => 'shop_order', 'status' => wc_get_is_paid_statuses(), 'date_created' => $a . '...' . $b ) ) as $o ) { if ( mro_e_schimb( $o ) ) { continue; } /* produse date la schimb: banii sunt in comanda veche */ $n++; $t += (float) $o->get_total() - mro_dat_inapoi( $o ); foreach ( $o->get_items() as $i ) { $p[ $i->get_name() ] = ( $p[ $i->get_name() ] ?? 0 ) + $i->get_quantity(); } } arsort( $p ); return array( $n, $t, $p ); };
		$acum = time(); $s = $f( $acum - WEEK_IN_SECONDS, $acum ); $v = $f( $acum - 2 * WEEK_IN_SECONDS, $acum - WEEK_IN_SECONDS - 1 );
		$h = '<p>În ultimele 7 zile: <strong>' . (int) $s[0] . ' comenzi</strong>, ' . wc_price( $s[1] ) . '.<br>Cu o săptămână înainte: ' . (int) $v[0] . ' comenzi, ' . wc_price( $v[1] ) . '.</p>';
		if ( $s[2] ) { $h .= '<h3>Cele mai vândute</h3><ul>'; foreach ( array_slice( $s[2], 0, 5, true ) as $n => $q ) { $h .= '<li>' . esc_html( $n ) . ': ' . (int) $q . '</li>'; } $h .= '</ul>'; }
		global $wpdb; $st = $wpdb->get_col( $wpdb->prepare( "SELECT p.post_title FROM {$wpdb->prefix}wc_product_meta_lookup l JOIN {$wpdb->posts} p ON p.ID=l.product_id AND p.post_status='publish' WHERE l.stock_quantity IS NOT NULL AND l.stock_quantity <= %d ORDER BY l.stock_quantity LIMIT 15", (int) get_option( 'woocommerce_notify_low_stock_amount', 2 ) ) );
		return $h . ( $st ? '<h3>Stoc pe terminate</h3><p>' . esc_html( implode( ', ', $st ) ) . '</p>' : '' );
	}
}
return array(
	'titlu' => 'Raport săptămânal pe email', 'grup' => 'tehnic', 'descriere' => 'Lunea dimineața: comenzi, vânzări față de săptămâna trecută, produsele cele mai vândute și stocul pe terminate.',
	'setari' => array( 'email' => array( 'eticheta' => 'Se trimite la', 'tip' => 'email', 'implicit' => '', 'ajutor' => 'Gol = emailul administratorului' ) ),
	'activare' => function () { if ( ! wp_next_scheduled( 'mro_raport' ) ) { wp_schedule_event( ( new DateTimeImmutable( 'next monday 08:00', wp_timezone() ) )->getTimestamp(), 'weekly', 'mro_raport' ); } },
	'porneste' => fn() => add_action( 'mro_raport', fn() => mro_email( mro_set( 'raport-email', 'email' ) ?: get_option( 'admin_email' ), 'Săptămâna în magazin', 'Săptămâna în magazin', mro_raport() ) ),
);
