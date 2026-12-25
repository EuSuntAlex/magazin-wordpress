<?php
/**
 * SmartBill Cloud, dupa api.smartbill.ro (citit pe 24 decembrie 2026). Stornoul lor lucreaza doar pe factura intreaga, o singura data; pentru o parte
 * din ea se face o factura cu cantitati negative. Nu are cheie contra dublurilor si nici cautare: dupa un raspuns pierdut, factura se cauta dupa numar.
 */
defined( 'ABSPATH' ) || exit;
if ( class_exists( 'MRO_SmartBill', false ) ) { return; }

final class MRO_SmartBill {
	const NUME = 'SmartBill'; const PAUZA = 600; // peste 30 de cereri in 10 secunde, contul e blocat 10 minute
	const PLATA = array( 'transfer' => 'Ordin plata', 'card' => 'Card online', 'ramburs' => 'Ramburs' );

	private static function cere( string $m, string $cale, array $d, bool $fisier = false ) {
		$u = "https://ws.smartbill.ro/SBORO/api$cale"; $a = array( 'method' => $m, 'headers' => array( 'Authorization' => 'Basic ' . base64_encode( mro_set( 'facturi', 'email' ) . ':' . mro_facturi_cheie() ), 'Accept' => $fisier ? 'application/octet-stream' : 'application/json' ) ); // phpcs:ignore
		if ( 'GET' === $m ) { $u .= '?' . http_build_query( $d, '', '&', PHP_QUERY_RFC3986 ); } else { $a['headers']['Content-Type'] = 'application/json'; $a['body'] = mro_facturi_json( $d ); }
		$r = mro_facturi_http( self::NUME, $u, $a ); if ( is_wp_error( $r ) ) { return $r; } list( $cod, $corp, $j ) = $r; if ( $fisier ) { return $corp; }
		$e = mro_facturi_text( (string) ( $j['errorText'] ?? '' ) ?: implode( ' ', array_map( fn( $x ) => ( $x['message'] ?? '' ) . ( empty( $x['param'] ) ? '' : " ({$x['param']})" ), (array) ( $j['errors'] ?? array() ) ) ) );
		if ( in_array( $cod, array( 401, 403 ), true ) ) { return new WP_Error( 'definitiv', 'SmartBill nu a primit datele contului. Verifică emailul, cheia și CUI-ul firmei.' . ( $e ? " Răspunsul lor: „{$e}”" : '' ) ); }
		if ( $cod >= 400 || $e ) { return new WP_Error( 'definitiv', 'SmartBill a refuzat: ' . ( $e ?: "eroarea $cod" ) ); }
		return is_array( $j ) ? $j : new WP_Error( 'nesigur', 'SmartBill a trimis un răspuns care nu se poate citi.' );
	}
	/** Seriile de facturi: [nume => numarul urmator]. */
	private static function serii() { $r = self::cere( 'GET', '/series', array( 'cif' => mro_facturi_cif(), 'type' => 'f' ) ); return is_wp_error( $r ) ? $r : array_column( (array) ( $r['list'] ?? array() ), 'nextNumber', 'name' ); }

	/** Pentru proba legaturii: [serii, cote de TVA]. */
	public static function proba() {
		$s = self::serii(); if ( is_wp_error( $s ) || ! wc_tax_enabled() ) { return is_wp_error( $s ) ? $s : array( $s, array() ); }
		$c = self::cere( 'GET', '/tax', array( 'cif' => mro_facturi_cif() ) ); return is_wp_error( $c ) ? $c : array( $s, array_column( (array) ( $c['taxes'] ?? array() ), 'percentage', 'name' ) );
	}
	/** Ce tin minte inainte de trimitere: numarul pe care l-ar primi documentul. */
	public static function inainte( array $d ) { $s = self::serii(); return is_wp_error( $s ) ? $s : array( 'nr' => (int) ( $s[ $d['serie'] ] ?? 0 ) ); }

	public static function emite( array $d, string $cheie ) {
		if ( $d['intreg'] ) { $r = self::cere( 'POST', '/invoice/reverse', array( 'companyVatCode' => mro_facturi_cif(), 'seriesName' => $d['initial'][0], 'number' => $d['initial'][1] ) ); }
		else {
			$c = $d['client']; $x = array( 'companyVatCode' => mro_facturi_cif(), 'seriesName' => $d['serie'], 'issueDate' => $d['data'], 'currency' => 'RON', 'precision' => 2, 'mentions' => $d['mentiune'],
				'client' => array_filter( array( 'name' => $c['nume'], 'vatCode' => $c['cui'], 'regCom' => $c['reg'], 'address' => $c['adresa'], 'city' => $c['oras'], 'county' => $c['judet'], 'country' => $c['tara'], 'email' => $c['email'], 'phone' => $c['telefon'] ), 'strlen' ) + array( 'isTaxPayer' => $c['tva'], 'saveToDb' => false ),
				'products' => array_map( fn( $r ) => array( 'name' => $r['nume'], 'code' => $r['cod'], 'quantity' => $r['cant'], 'measuringUnitName' => 'buc', 'price' => $r['pret'] / 100, 'currency' => 'RON', 'isService' => $r['serviciu'], 'saveToDb' => false ) + ( null === $r['cota'] ? array() : array( 'isTaxIncluded' => true, 'taxPercentage' => $r['cota'] ) + ( $r['cota'] > 0 ? array() : array( 'taxName' => mro_set( 'facturi', 'tva_zero' ) ) ) ), $d['randuri'] ) );
			if ( $d['incasat'] ) { $x['payment'] = array( 'value' => $d['total'] / 100, 'type' => self::PLATA[ $d['incasat'] ], 'isCash' => false ); }
			$r = self::cere( 'POST', '/invoice/v2', $x );
		}
		if ( is_wp_error( $r ) ) { return $r; }
		return empty( $r['number'] ) ? new WP_Error( 'nesigur', 'SmartBill nu a spus ce număr are factura.' ) : array( 'serie' => (string) ( $r['series'] ?? $d['serie'] ), 'numar' => (string) $r['number'], 'link' => (string) ( $r['documentViewUrl'] ?? '' ) );
	}

	/**
	 * Raspunsul la o trimitere s-a pierdut. Daca numarul urmator nu s-a miscat, factura nu s-a facut (null). Altfel, o caut printre numerele aparute
	 * intre timp, dupa total. Cand nu e limpede, intreb omul: mai bine o factura intarziata decat doua.
	 */
	public static function regaseste( array $d, callable $folosit ) {
		$s = self::serii(); if ( is_wp_error( $s ) ) { return $s; } $de = (int) $d['nr']; $pana = (int) ( $s[ $d['serie'] ] ?? 0 ); if ( $de && $pana <= $de ) { return null; }
		$g = array(); $neclar = ! $de || $pana - $de > 40;
		for ( $n = $de; ! $neclar && $n < $pana; $n++ ) { if ( $folosit( "{$d['serie']} $n" ) ) { continue; } $x = self::citeste( $d['serie'], (string) $n ); if ( is_wp_error( $x ) ) { return $x; } if ( ! $x || ( $x['total'] && $x['total'] === -$d['total'] ) ) { $neclar = true; } elseif ( $x['total'] === $d['total'] ) { $g[] = $x; } }
		if ( 1 === count( $g ) && ! $neclar ) { return $g[0]; } if ( ! $g && ! $neclar ) { return null; }
		return new WP_Error( 'definitiv', 'SmartBill nu a răspuns la timp și nu se vede sigur dacă a făcut factura. Caută în SmartBill factura de ' . mro_factura_lei( $d['total'] ) . ' din ' . mro_factura_data( $d['data'] ) . '. Dacă există, scrie-i numărul în caseta „Factura”. Dacă nu, alege „Emite factura acum”.' );
	}
	/** Un document din cont: numarul, totalul in bani si linkul (SmartBill nu da linkul decat la emitere). null = nu exista. */
	public static function citeste( string $serie, string $numar ) {
		$r = self::cere( 'GET', '/invoice/paymentstatus', array( 'cif' => mro_facturi_cif(), 'seriesname' => $serie, 'number' => $numar ) );
		if ( is_wp_error( $r ) ) { return str_contains( $r->get_error_message(), 'nu a fost gasita' ) ? null : $r; }
		return isset( $r['invoiceTotalAmount'] ) ? array( 'serie' => $serie, 'numar' => $numar, 'total' => mro_factura_bani( $r['invoiceTotalAmount'] ), 'link' => '' ) : null;
	}
	public static function pdf( array $d ): string { $r = self::cere( 'GET', '/invoice/pdf', array( 'cif' => mro_facturi_cif(), 'seriesname' => $d['serie'], 'number' => $d['numar'] ), true ); return is_string( $r ) ? $r : ''; }
}
