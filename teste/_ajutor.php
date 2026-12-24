<?php
/** Ajutoarele testelor: numaratoarea, un client care cumpara prin HTTP, emailurile salvate pe calculator. */
$GLOBALS['ok'] = 0; $GLOBALS['rau'] = array();
function t( string $n, $c, $x = '' ) { if ( $c ) { $GLOBALS['ok']++; echo "  ok   $n\n"; } else { $GLOBALS['rau'][] = $n; echo "  RAU  $n" . ( '' !== $x ? ' -> ' . substr( is_string( $x ) ? $x : wp_json_encode( $x, JSON_UNESCAPED_UNICODE ), 0, 400 ) : '' ) . "\n"; } }
class Client {
	private $ch; public array $antete = array(); public int $cod = 0; public string $url = '';
	public function __construct() { $this->ch = curl_init(); curl_setopt_array( $this->ch, array( CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => '', CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 60 ) ); }
	public function cere( string $u, ?array $d = null ): string { wp_cache_flush(); curl_setopt( $this->ch, CURLOPT_HTTPHEADER, $this->antete ); curl_setopt_array( $this->ch, array( CURLOPT_URL => str_starts_with( $u, 'http' ) ? $u : home_url( $u ) ) + ( null === $d ? array( CURLOPT_HTTPGET => true ) : array( CURLOPT_POST => true, CURLOPT_POSTFIELDS => array_filter( $d, fn( $x ) => $x instanceof CURLFile ) ? $d : http_build_query( $d ) ) ) ); $r = (string) curl_exec( $this->ch ); wp_cache_flush(); $this->cod = curl_getinfo( $this->ch, CURLINFO_RESPONSE_CODE ); $this->url = curl_getinfo( $this->ch, CURLINFO_EFFECTIVE_URL ); return $r; }
	public function jeton(): string { return preg_match( '/"jeton":"([a-f0-9]+)"/', $this->cere( '/magazin/' ), $m ) ? $m[1] : ''; }
	public function ajax( string $n, array $d = array() ) { return json_decode( $this->cere( "/?wc-ajax=mro_$n", $d + array( 'jeton' => $this->jeton() ) ), true ); }
	public function pune( int $id, int $q = 1, array $x = array() ) { return $this->cere( get_permalink( wc_get_product( $id )->get_parent_id() ?: $id ), array( 'add-to-cart' => wc_get_product( $id )->get_parent_id() ?: $id, 'quantity' => $q ) + ( wc_get_product( $id )->is_type( 'variation' ) ? array( 'variation_id' => $id ) + wc_get_product( $id )->get_variation_attributes() : array() ) + $x ); }
	public function intra( string $u, string $p ): bool { $this->cere( '/wp-login.php' ); $this->cere( '/wp-login.php', array( 'log' => $u, 'pwd' => $p, 'wp-submit' => 'x', 'testcookie' => 1, 'redirect_to' => home_url( '/contul-meu/' ) ) ); return ! str_contains( $this->url, 'wp-login' ); }
	public function cookie( ?array $l = null ): array { foreach ( $l ?? array() as $x ) { curl_setopt( $this->ch, CURLOPT_COOKIELIST, $x ); } return curl_getinfo( $this->ch, CURLINFO_COOKIELIST ); }
	public function comanda( array $x = array() ) {
		$h = $this->cere( '/comanda/' ); preg_match( '/name="woocommerce-process-checkout-nonce" value="([^"]+)"/', $h, $m );
		$r = $this->cere( '/?wc-ajax=checkout', $x + array( 'woocommerce-process-checkout-nonce' => $m[1] ?? '', 'billing_tip' => 'pf', 'billing_first_name' => 'Ana', 'billing_last_name' => 'Test', 'billing_country' => 'RO', 'billing_address_1' => 'Str. Test 1', 'billing_city' => 'Cluj-Napoca', 'billing_state' => 'CJ', 'billing_postcode' => '400001', 'billing_phone' => '0700000001', 'billing_email' => 'ana@client.test', 'payment_method' => 'cod', 'terms' => 1, 'terms-field' => 1 ) );
		return json_decode( $r, true ) ?: array( 'result' => 'gol', 'messages' => substr( $r, 0, 300 ) );
	}
}
function emailuri( string $cauta = '' ): array { $l = array(); foreach ( glob( MAGAZIN_EMAILURI . '/*.html' ) ?: array() as $f ) { $c = (string) file_get_contents( $f ); if ( '' === $cauta || str_contains( $c, $cauta ) ) { $l[] = $c; } } return $l; }
function setari( string $m, array $v ) { $s = get_option( 'mro_setari' ); $s[ $m ] = $v + ( $s[ $m ] ?? array() ); update_option( 'mro_setari', $s ); }
$gata = fn( $r ) => 'success' === ( $r['result'] ?? '' ); $nr = fn( $r ) => (int) ( $r['order_id'] ?? 0 );
$sku = fn( $s ) => (int) wc_get_product_id_by_sku( $s ); global $wpdb;
