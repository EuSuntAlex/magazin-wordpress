<?php
/**
 * Un procesator de card simulat. Lucreaza in cele doua feluri intalnite la noi: „pe_loc” (raspunsul vine in timpul comenzii, ca la Stripe) si „banca”
 * (clientul pleaca pe pagina lor, iar ei confirma plata printr-o cerere separata, ca la PayU si Netopia). Il incarca un mu-plugin scris de plata.php.
 * Ce face se alege din optiunea proba_card: fel => pe_loc|banca, raspuns => bun|refuzat, rambursari => 1|0, pica => 1|0, proba => yes|no, lipsa => cheile lipsa,
 * direct => 1: la confirmare schimba singur starea, ca pluginul Netopia 1.4.4, fara sa stie de starile puse de noi.
 */
defined( 'ABSPATH' ) || exit;

class Card_Fals extends WC_Payment_Gateway {
	public static function set( string $k ) { return ( (array) get_option( 'proba_card', array() ) + array( 'fel' => 'pe_loc', 'raspuns' => 'bun', 'rambursari' => 1, 'pica' => 0, 'proba' => 'yes', 'lipsa' => array(), 'direct' => 0 ) )[ $k ]; }
	public function __construct() {
		$this->id = 'card_fals'; $this->method_title = 'Card, simulat'; $this->title = 'Credit Card'; $this->description = 'Pay with your card.'; $this->has_fields = false; $this->enabled = get_option( 'proba_card' ) ? 'yes' : 'no';
		$this->order_button_text = 'Proceed to bank'; $this->settings = array( 'testmode' => self::set( 'proba' ) ); $this->supports = self::set( 'rambursari' ) ? array( 'products', 'refunds' ) : array( 'products' );
	}
	public function process_payment( $id ) {
		$o = wc_get_order( $id );
		if ( 'banca' === self::set( 'fel' ) ) { return array( 'result' => 'success', 'redirect' => add_query_arg( 'banca', $id, home_url( '/' ) ) ); }
		if ( 'bun' !== self::set( 'raspuns' ) ) { $o->update_status( 'failed', 'Cardul a fost refuzat. ' ); throw new Exception( 'Banca a refuzat plata. Încearcă alt card.' ); }
		$o->payment_complete( "tx_$id" ); WC()->cart && WC()->cart->empty_cart(); return array( 'result' => 'success', 'redirect' => $this->get_return_url( $o ) );
	}
	public function process_refund( $id, $suma = null, $motiv = '' ) {
		if ( self::set( 'pica' ) ) { return new WP_Error( 'card', 'Banca nu a primit rambursarea.' ); }
		update_option( 'proba_card_dati', array_merge( (array) get_option( 'proba_card_dati', array() ), array( array( (int) $id, (float) $suma ) ) ) ); return true;
	}
	/** Confirmarea trimisa de banca, fara client: /?wc-api=card_fals&comanda=…&stare=platit|refuzat|anulat */
	public static function raspuns(): void {
		$o = wc_get_order( absint( $_GET['comanda'] ?? 0 ) ); $s = $_GET['stare'] ?? ''; // phpcs:ignore
		if ( $o && self::set( 'direct' ) ) {
			if ( 'platit' === $s && ! $o->has_status( 'completed' ) ) { if ( ! $o->has_status( 'processing' ) ) { $o->update_status( 'processing', 'Confirmată de bancă. ' ); } wc_reduce_stock_levels( $o->get_id() ); }
			if ( 'platit' !== $s && ! $o->has_status( array( 'processing', 'completed' ) ) ) { $o->update_status( 'refuzat' === $s ? 'failed' : 'cancelled' ); } echo 'ok'; exit;
		}
		if ( ! $o || 'card_fals' !== $o->get_payment_method() ) { status_header( 404 ); exit; } // phpcs:ignore
		if ( 'platit' === $s ) { $o->payment_complete( 'tx_' . $o->get_id() ); } elseif ( ! $o->is_paid() ) { $o->update_status( 'failed', 'Cardul a fost refuzat. ' ); } echo 'ok'; exit; // phpcs:ignore
	}
}
add_filter( 'woocommerce_payment_gateways', fn( $l ) => array_merge( $l, array( 'Card_Fals' ) ) );
add_filter( 'mro_procesatoare', fn( $l ) => $l + array( 'fals' => array(
	'nume' => 'Banca Falsă', 'plugin' => 'card-fals', 'metoda' => 'card_fals', 'ale_lui' => 'card_fals', 'api' => 'card_fals', 'rambursare' => '', 'test' => fn() => 'yes' === Card_Fals::set( 'proba' ), 'lipsa' => fn( $test ) => Card_Fals::set( 'lipsa' ), 'probleme' => fn() => array(),
	'setari' => array( 'card_fals' => array( 'enabled' => 'yes', 'expres' => 'no' ) ), 'optiuni' => array( 'proba_card_optiuni' => array( 'cat_asteapta' => 'pending' ) ), 'pe_test' => array( 'card_fals' => array( 'testmode' => 'yes' ) ),
) ) );
add_action( 'woocommerce_api_card_fals', array( 'Card_Fals', 'raspuns' ) );
