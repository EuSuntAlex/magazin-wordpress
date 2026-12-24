<?php
/**
 * Un Sameday simulat, pentru teste fara cont. Inlocuieste doar clasa care trimite cererea prin retea; pluginul oficial si SDK-ul lui ruleaza
 * intregi: jetonul, cererile, citirea raspunsurilor, scrierea AWB-ului. Merge doar in procesul testelor, nu si in cererile catre server.
 */
namespace Sameday\HttpClients;
class SamedayCurl {
	/** Functia care raspunde: ( metoda, adresa, corp ) => [cod HTTP, date]. */
	public static $raspunde = null; public static array $cereri = array(); private array $o = array();
	public function init() { $this->o = array(); }
	public function setopt( $k, $v ) { $this->o[ $k ] = $v; }
	public function setoptArray( array $o ) { $this->o = $o + $this->o; }
	public function exec() {
		$m = $this->o[ CURLOPT_CUSTOMREQUEST ] ?? 'GET'; $u = (string) $this->o[ CURLOPT_URL ]; $c = (string) ( $this->o[ CURLOPT_POSTFIELDS ] ?? '' ); self::$cereri[] = array( $m, $u, $c );
		list( $cod, $d ) = self::$raspunde ? ( self::$raspunde )( $m, $u, $c ) : array( 500, array() );
		return "HTTP/1.1 $cod X\r\nContent-Type: application/json\r\n\r\n" . json_encode( $d );
	}
	public function errno() { return 0; }
	public function error() { return ''; }
	public function close() {}
}
