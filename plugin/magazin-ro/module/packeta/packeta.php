<?php
/**
 * Packeta, prin pluginul lor oficial. Pluginul tine contul, harta, etichetele si intreaba singur de colete, de cateva ori pe zi; de aici vin pretul, numele si starea comenzii.
 * Fiecare curier din lista Packeta e o metoda de livrare a ei: „zpointro” sunt punctele si Z-BOX-urile din Romania, iar numerele sunt curierii la adresa.
 */
defined( 'ABSPATH' ) || exit;
if ( class_exists( 'MRO_Packeta', false ) ) { return; }

final class MRO_Packeta extends MRO_Curier {
	public string $cheie = 'packeta'; public string $nume = 'Packeta'; public string $plugin = 'packeta'; public int $bucata = 200;
	const PUNCTE = 'zpointro';
	/** Starile Packeta => etapa. Una care nu e aici nu schimba nimic. */
	const ETAPE = array(
		'received data' => 'inregistrat', 'arrived' => 'drum', 'prepared for departure' => 'drum', 'departed' => 'drum', 'handed to carrier' => 'drum', 'collected' => 'drum', 'customs' => 'drum', 'ready for pickup' => 'punct',
		'delivery attempt' => 'esuat', 'carrier first delivery attempt' => 'esuat', 'delivered' => 'livrat', 'rejected by recipient' => 'refuzat', 'storage time expired' => 'refuzat', 'posted back' => 'retur', 'returned' => 'returnat', 'cancelled' => 'anulat',
	);

	public function e(): bool { return class_exists( '\Packetery\Module\Plugin' ); }
	private function lor(): array { return (array) get_option( 'packetery', array() ); }
	public function cont(): bool { return ! empty( $this->lor()['api_password'] ); }
	public function cont_url(): string { return 'admin.php?page=packeta-options'; }

	/** Un tabel al pluginului, daca exista. */
	private function tabel( string $n ): string { global $wpdb; static $e = array(); $t = "{$wpdb->prefix}packetery_$n"; $e[ $t ] ??= $t === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $t ) ) ); return $e[ $t ] ? $t : ''; }
	/** Curierii din Romania aflati in lista lor: [id => rand]. */
	private function curierii(): array { global $wpdb; static $l = null; $t = $this->tabel( 'carrier' ); return $l ??= $t ? array_column( $wpdb->get_results( "SELECT * FROM $t WHERE country='ro' AND deleted=0 AND available=1 ORDER BY id", ARRAY_A ) ?: array(), null, 'id' ) : array(); } // phpcs:ignore
	/** „packeta_method_zpointro:7” sau, in magazinele mai vechi, „packetery_shipping_method:packetery_carrier_zpointro” => „zpointro”. */
	private function id( string $l ): string { return preg_match( '/^packeta_method_(\w+)|^packetery_shipping_method(?::packetery_carrier_(\w+))?/', $l, $m ) ? ( $m[2] ?? $m[1] ) ?: self::PUNCTE : ''; }
	public function fel( string $l ): string { $id = $this->id( $l ); return '' === $id ? '' : ( ctype_digit( $id ) && empty( $this->curierii()[ $id ]['is_pickup_points'] ) ? 'acasa' : 'punct' ); }
	/** Curierul la adresa: cel scris in setari sau, daca nu, livrarea Packeta, apoi primul din lista lor. */
	public function metoda( string $fel ): string {
		if ( 'punct' === $fel ) { return 'packeta_method_' . self::PUNCTE; } $l = array_filter( $this->curierii(), fn( $c ) => empty( $c['is_pickup_points'] ) ); $ales = trim( (string) $this->setare( 'curier' ) ); if ( isset( $l[ $ales ] ) ) { return "packeta_method_$ales"; }
		uasort( $l, fn( $a, $b ) => (int) ( false === stripos( $a['name'], 'packeta' ) ) <=> (int) ( false === stripos( $b['name'], 'packeta' ) ) ); $id = array_key_first( $l ); return null === $id ? '' : "packeta_method_$id";
	}
	public function instanta( string $fel, float $net ): array { return array( 'title' => $this->numele( $this->metoda( $fel ) ) ); }
	public function nota(): string { return is_cart() ? 'Alegi punctul sau Z-BOX-ul pe hartă, la comandă' : 'Alegi punctul sau Z-BOX-ul pe hartă'; }

	/** Un curier din lista lor apare la comanda doar daca e pornit si are macar un pret; pretul nostru il inlocuieste oricum. */
	public function potriveste(): void {
		foreach ( $this->in_zone() as list( , $m ) ) {
			$id = $this->id( (string) $m->id ); if ( 'packetery_shipping_method' === $m->id || $this->pret( (string) $m->id, (int) $m->instance_id ) <= 0 ) { continue; } $v = get_option( "packetery_carrier_$id", array() ); $v = is_array( $v ) ? $v : array();
			if ( ! empty( $v['active'] ) && ( ! empty( $v['weight_limits'] ) || ! empty( $v['product_value_limits'] ) ) ) { continue; }
			update_option( "packetery_carrier_$id", array( 'id' => $id, 'active' => true, 'pricing_type' => 'byWeight', 'weight_limits' => array( array( 'weight' => (float) ( $this->curierii()[ $id ]['max_weight'] ?? 0 ) ?: 30, 'price' => $this->pret( (string) $m->id, (int) $m->instance_id ) ) ) ) + $v + array( 'name' => $this->numele( (string) $m->id ) ) );
		}
		// Fara asta, coletele cu ramburs pleaca fara suma de incasat.
		$s = $this->lor(); if ( $s && empty( $s['cod_payment_methods'] ) ) { update_option( 'packetery', array( 'cod_payment_methods' => array( 'cod' ) ) + $s ); }
	}
	protected function cont_probleme(): array {
		$s = $this->lor(); return array( empty( $s['sender'] ) ? 'Lipsește expeditorul, iar fără el coletele nu se pot trimite.' : '', ! in_array( 'cod', (array) ( $s['cod_payment_methods'] ?? array() ), true ) ? 'Plata la livrare nu e trecută la „Payment methods that represent cash on delivery”, deci coletele cu ramburs pleacă fără suma de încasat.' : '', ! $this->curierii() && (float) $this->setare( 'pret_acasa' ) > 0 ? 'Lista curierilor nu e descărcată încă, deci livrarea la adresă nu apare. Se descarcă din Packeta > Carriers.' : '' );
	}

	public function awburi( array $ids ): array { return $this->randuri( $ids ? 'id IN (' . implode( ',', array_map( 'absint', $ids ) ) . ')' : '' ); }
	public function dupa_awb( array $awb ): array { global $wpdb; $n = array_map( fn( $a ) => ltrim( strtoupper( (string) $a ), 'Z' ), $awb ); return $this->randuri( $n ? $wpdb->prepare( 'packet_id IN (' . implode( ',', array_fill( 0, count( $n ), '%s' ) ) . ')', $n ) : '' ); } // phpcs:ignore
	private function randuri( string $unde ): array { global $wpdb; $t = $this->tabel( 'order' ); $r = array(); if ( $t && $unde ) { foreach ( $wpdb->get_results( "SELECT id, packet_id FROM $t WHERE $unde AND packet_id<>''" ) as $x ) { $r[ (int) $x->id ] = 'Z' . $x->packet_id; } } return $r; } // phpcs:ignore

	/** Starea o aduce pluginul lor si o scrie in tabelul lui, fara ora si doar pe cea de acum. */
	public function intreaba( array $l ): array {
		global $wpdb; $t = $this->tabel( 'order' ); $r = array(); if ( ! $t ) { return $r; }
		foreach ( $wpdb->get_results( "SELECT id, packet_id, packet_status FROM $t WHERE id IN (" . implode( ',', array_map( 'absint', array_keys( $l ) ) ) . ')' ) as $x ) { // phpcs:ignore
			$e = self::ETAPE[ (string) $x->packet_status ] ?? ''; if ( '' === $e || "Z$x->packet_id" !== $l[ (int) $x->id ] ) { continue; } $e = $this->dupa( (int) $x->id, $e ); $r[ (int) $x->id ] = array( 'cod' => (string) $x->packet_status, 'etapa' => $e, 'text' => $this->spus( $e ), 'cand' => 0 );
		}
		return $r;
	}
	private function spus( string $e ): string { return function_exists( 'mro_colet_etapa' ) ? mro_colet_etapa( $e ) : $e; }

	public function porneste(): void {
		parent::porneste();
		add_action( 'admin_init', fn() => $this->e() && ! wp_doing_ajax() && current_user_can( 'manage_woocommerce' ) ? $this->potriveste() : null );
		// Fara nicio stare de comanda aleasa, pluginul nu intreaba de niciun colet. Starile noastre trebuie sa fie si ele acolo, altfel se opreste cand comanda ajunge in „Expediată”.
		$stari = fn( $s ) => array( 'status_syncing_order_statuses' => array_values( array_unique( array_merge( (array) ( is_array( $s ) ? $s['status_syncing_order_statuses'] ?? array() : array() ), array( 'wc-processing', 'wc-on-hold', 'wc-expediata', 'wc-refuzata' ) ) ) ) ) + ( is_array( $s ) ? $s : array() );
		foreach ( array( 'option_packetery_sync', 'default_option_packetery_sync' ) as $h ) { add_filter( $h, $stari ); }
	}
}
