<?php
/** Ajutoarele testelor: numaratoarea, un client care cumpara prin HTTP, emailurile salvate pe calculator. */
$GLOBALS['ok'] = 0; $GLOBALS['rau'] = array();
function t( string $n, $c, $x = '' ) { if ( $c ) { $GLOBALS['ok']++; echo "  ok   $n\n"; } else { $GLOBALS['rau'][] = $n; echo "  RAU  $n" . ( '' !== $x ? ' -> ' . substr( is_string( $x ) ? $x : wp_json_encode( $x, JSON_UNESCAPED_UNICODE ), 0, 400 ) : '' ) . "\n"; } }
class Client {
	private $ch; public array $antete = array(); public int $cod = 0; public string $url = ''; public string $limba = ''; // cu „en”, toate cererile lui merg pe paginile in engleza
	public function __construct() { $this->ch = curl_init(); curl_setopt_array( $this->ch, array( CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => '', CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 60 ) ); }
	public function cere( string $u, ?array $d = null ): string { wp_cache_flush(); $u = str_starts_with( $u, 'http' ) ? $u : home_url( $u ); curl_setopt( $this->ch, CURLOPT_HTTPHEADER, $this->antete ); curl_setopt_array( $this->ch, array( CURLOPT_URL => $this->limba ? mro_limbi_adresa( $u, $this->limba ) : $u ) + ( null === $d ? array( CURLOPT_HTTPGET => true ) : array( CURLOPT_POST => true, CURLOPT_POSTFIELDS => array_filter( $d, fn( $x ) => $x instanceof CURLFile ) ? $d : http_build_query( $d ) ) ) ); $r = (string) curl_exec( $this->ch ); wp_cache_flush(); $this->cod = curl_getinfo( $this->ch, CURLINFO_RESPONSE_CODE ); $this->url = curl_getinfo( $this->ch, CURLINFO_EFFECTIVE_URL ); return $r; }
	public function jeton(): string { return preg_match( '/"jeton":"([a-f0-9]+)"/', $this->cere( '/magazin/' ), $m ) ? $m[1] : ''; }
	public function ajax( string $n, array $d = array() ) { return json_decode( $this->cere( "/?wc-ajax=mro_$n", $d + array( 'jeton' => $this->jeton() ) ), true ); }
	public function pune( int $id, int $q = 1, array $x = array() ) { return $this->cere( get_permalink( wc_get_product( $id )->get_parent_id() ?: $id ), array( 'add-to-cart' => wc_get_product( $id )->get_parent_id() ?: $id, 'quantity' => $q ) + ( wc_get_product( $id )->is_type( 'variation' ) ? array( 'variation_id' => $id ) + wc_get_product( $id )->get_variation_attributes() : array() ) + $x ); }
	public function intra( string $u, string $p ): bool { $this->cere( '/wp-login.php' ); $this->cere( '/wp-login.php', array( 'log' => $u, 'pwd' => $p, 'wp-submit' => 'x', 'testcookie' => 1, 'redirect_to' => home_url( '/contul-meu/' ) ) ); return ! str_contains( $this->url, 'wp-login' ); }
	public function cookie( ?array $l = null ): array { foreach ( $l ?? array() as $x ) { curl_setopt( $this->ch, CURLOPT_COOKIELIST, $x ); } return curl_getinfo( $this->ch, CURLINFO_COOKIELIST ); }
	/** Ce ar trimite formularul de comanda, cu $x completat de client. */
	public function formular( array $x = array() ): array {
		$h = $this->cere( '/comanda/' ); preg_match( '/name="woocommerce-process-checkout-nonce" value="([^"]+)"/', $h, $m );
		return $x + array( 'woocommerce-process-checkout-nonce' => $m[1] ?? '', 'billing_tip' => 'pf', 'billing_first_name' => 'Ana', 'billing_last_name' => 'Test', 'billing_country' => 'RO', 'billing_address_1' => 'Str. Test 1', 'billing_city' => 'Cluj-Napoca', 'billing_state' => 'CJ', 'billing_postcode' => '400001', 'billing_phone' => '0700000001', 'billing_email' => 'ana@client.test', 'payment_method' => 'cod', 'terms' => 1, 'terms-field' => 1 );
	}
	public function comanda( array $x = array() ) { $r = $this->cere( '/?wc-ajax=checkout', $this->formular( $x ) ); return json_decode( $r, true ) ?: array( 'result' => 'gol', 'messages' => substr( $r, 0, 300 ) ); }
	/** Mai multe formulare trimise chiar in aceeasi clipa: [[clientul, adresa, datele]]. Da raspunsurile, in aceeasi ordine. */
	public static function deodata( array $l ): array {
		$m = curl_multi_init(); foreach ( $l as list( $c, $u, $d ) ) { curl_setopt_array( $c->ch, array( CURLOPT_URL => home_url( $u ), CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query( $d ) ) ); curl_multi_add_handle( $m, $c->ch ); }
		do { curl_multi_exec( $m, $n ); curl_multi_select( $m, 0.05 ); } while ( $n ); $r = array(); foreach ( $l as list( $c ) ) { $r[] = (string) curl_multi_getcontent( $c->ch ); curl_multi_remove_handle( $m, $c->ch ); } wp_cache_flush(); return $r;
	}
}
/** Ce ar trimite browserul dintr-un formular: campurile lui, cu bifele si alegerile de acolo. In $x pui ce completeaza omul; null scoate un camp sau o bifa. */
function campuri_formular( string $h, string $xpath, array $x = array() ): array {
	$d = new DOMDocument(); @$d->loadHTML( '<?xml encoding="utf-8"?>' . preg_replace( '#<script\b.*?</script>#is', '', $h ) ); $q = new DOMXPath( $d ); $f = $q->query( $xpath )->item( 0 ); $v = array(); if ( ! $f ) { return array(); }
	foreach ( $q->query( './/input[@name]|.//select[@name]|.//textarea[@name]', $f ) as $e ) {
		$n = $e->getAttribute( 'name' ); $t = $e->getAttribute( 'type' ); if ( $e->hasAttribute( 'disabled' ) || in_array( $t, array( 'submit', 'button', 'file' ), true ) || ( in_array( $t, array( 'checkbox', 'radio' ), true ) && ! $e->hasAttribute( 'checked' ) ) ) { continue; }
		if ( 'select' === $e->nodeName && $e->hasAttribute( 'multiple' ) ) { $l = array(); foreach ( $q->query( './/option[@selected]', $e ) as $o ) { $l[] = $o->getAttribute( 'value' ); } if ( $l ) { $v[ preg_replace( '/\[\]$/', '', $n ) ] = $l; } continue; } // ca in browser: nimic ales, nimic trimis
		if ( 'select' === $e->nodeName ) { $o = $q->query( './/option[@selected]', $e )->item( 0 ) ?: $q->query( './/option', $e )->item( 0 ); $v[ $n ] = $o ? ( $o->hasAttribute( 'value' ) ? $o->getAttribute( 'value' ) : trim( $o->textContent ) ) : ''; } else { $v[ $n ] = 'textarea' === $e->nodeName ? $e->textContent : ( $e->hasAttribute( 'value' ) ? $e->getAttribute( 'value' ) : ( in_array( $t, array( 'checkbox', 'radio' ), true ) ? 'on' : '' ) ); }
	}
	return array_filter( $x + $v, fn( $y ) => null !== $y );
}
/** Limitele de incercari pe adresa IP: testele fac intr-un minut cat zece clienti. */
function fara_limite(): void { global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->prefix}wc_rate_limits" ); $wpdb->query( "DELETE FROM $wpdb->options WHERE option_name LIKE '%transient%mro\\_l\\_%'" ); wp_cache_flush(); }
/**
 * $f se petrece „in alt proces”: baza de date se schimba, dar procesul acesta ramane cu ce tinea minte despre produse, comenzi si cupoane, ca atunci cand apesi un buton
 * intr-o fereastra cat lucreaza o sarcina programata. Optiunile se recitesc, fiindca in ele isi tin starea serverele simulate.
 */
function in_alt_proces( callable $f ) { $mem = clone $GLOBALS['wp_object_cache']; try { return $f(); } finally { $GLOBALS['wp_object_cache'] = $mem; wp_cache_flush_group( 'options' ); } }
function emailuri( string $cauta = '' ): array { $l = array(); foreach ( glob( MAGAZIN_EMAILURI . '/*.html' ) ?: array() as $f ) { $c = (string) file_get_contents( $f ); if ( '' === $cauta || str_contains( $c, $cauta ) ) { $l[] = $c; } } return $l; }
function setari( string $m, array $v ) { $s = get_option( 'mro_setari' ); $s[ $m ] = $v + ( $s[ $m ] ?? array() ); update_option( 'mro_setari', $s ); }
/** Porneste un modul oprit la inceputul probei. Isi pune carligele si aici, nu doar in paginile cerute de la server: altfel emailurile trimise din proba ar pleca fara el. */
$GLOBALS['pornite'] = array_fill_keys( array_filter( array_keys( mro_module() ), 'mro_activ' ), 1 );
function aprinde( string $m, array $v = array() ): void { mro_comuta( $m, true ); setari( $m, $v ); mro_activari(); if ( empty( $GLOBALS['pornite'][ $m ] ) && is_callable( mro_module()[ $m ]['porneste'] ) ) { ( mro_module()[ $m ]['porneste'] )(); } $GLOBALS['pornite'][ $m ] = 1; }
$gata = fn( $r ) => 'success' === ( $r['result'] ?? '' ); $nr = fn( $r ) => (int) ( $r['order_id'] ?? 0 );
$sku = fn( $s ) => (int) wc_get_product_id_by_sku( $s ); global $wpdb;
