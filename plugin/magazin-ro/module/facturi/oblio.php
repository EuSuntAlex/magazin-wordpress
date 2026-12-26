<?php
/**
 * Oblio, dupa oblio.eu/api (citit pe 24 decembrie 2026). Storneaza si total, si partial, cu trimitere la factura initiala, are cheie contra dublurilor
 * si spune daca factura a ajuns in e-Factura.
 */
defined( 'ABSPATH' ) || exit;
if ( class_exists( 'MRO_Oblio', false ) ) { return; }

final class MRO_Oblio {
	const NUME = 'Oblio'; const PAUZA = 100; // cel mult 30 de documente in 100 de secunde
	const PLATA = array( 'transfer' => 'Ordin de plata', 'card' => 'Card', 'ramburs' => 'Ramburs' );

	/** Jetonul de acces tine o ora. Se pastreaza criptat, ca si cheia. */
	private static function jeton( bool $altul = false ) {
		$t = $altul ? '' : mro_dezvaluie( (string) get_transient( 'mro_oblio_jeton' ) ); if ( $t ) { return $t; }
		$r = mro_facturi_http( self::NUME, 'https://www.oblio.eu/api/authorize/token', array( 'method' => 'POST', 'body' => array( 'client_id' => mro_set( 'facturi', 'email' ), 'client_secret' => mro_facturi_cheie() ) ) ); if ( is_wp_error( $r ) ) { return $r; }
		if ( empty( $r[2]['access_token'] ) ) { return new WP_Error( 'definitiv', 'Oblio nu a primit datele contului. Verifică emailul și cheia: cheia se schimbă când îți schimbi parola din Oblio.' ); }
		set_transient( 'mro_oblio_jeton', mro_ascunde( (string) $r[2]['access_token'] ), max( 60, (int) ( $r[2]['expires_in'] ?? 3600 ) - 300 ) ); return (string) $r[2]['access_token'];
	}
	private static function cere( string $m, string $cale, array $d, bool $iar = true ) {
		$j = self::jeton(); if ( is_wp_error( $j ) ) { return $j; } $d = array( 'cif' => mro_facturi_cif() ) + $d; $u = "https://www.oblio.eu/api$cale"; $a = array( 'method' => $m, 'headers' => array( 'Authorization' => "Bearer $j" ) );
		if ( 'GET' === $m ) { $u .= '?' . http_build_query( $d, '', '&', PHP_QUERY_RFC3986 ); } elseif ( '/docs/einvoice' === $cale ) { $a['body'] = $d; } else { $a['headers']['Content-Type'] = 'application/json'; $a['body'] = mro_facturi_json( $d ); }
		$r = mro_facturi_http( self::NUME, $u, $a ); if ( is_wp_error( $r ) ) { return $r; } list( $cod, , $x ) = $r;
		if ( 401 === $cod && $iar ) { $j = self::jeton( true ); return is_wp_error( $j ) ? $j : self::cere( $m, $cale, $d, false ); }
		if ( $cod >= 400 ) { return new WP_Error( 'definitiv', 'Oblio a refuzat: ' . ( mro_facturi_text( (string) ( $x['statusMessage'] ?? '' ) ) ?: "eroarea $cod" ) ); }
		return is_array( $x['data'] ?? null ) ? $x['data'] : new WP_Error( 'nesigur', 'Oblio a trimis un răspuns care nu se poate citi.' );
	}

	public static function proba() {
		$s = self::cere( 'GET', '/nomenclature/series', array() ); if ( is_wp_error( $s ) ) { return $s; } $s = array_column( array_filter( $s, fn( $x ) => 'Factura' === ( $x['type'] ?? '' ) ), 'next', 'name' ); if ( ! wc_tax_enabled() ) { return array( $s, array() ); }
		$c = self::cere( 'GET', '/nomenclature/vat_rates', array() ); return is_wp_error( $c ) ? $c : array( $s, array_column( $c, 'percent', 'name' ) );
	}
	/** Contul se verifica inainte: daca nu merge, stim sigur ca nu s-a facut nicio factura. */
	public static function inainte( array $d ) { $j = self::jeton(); return is_wp_error( $j ) ? $j : array(); }

	public static function emite( array $d, string $cheie ) {
		$c = $d['client']; $x = array( 'seriesName' => $d['serie'], 'issueDate' => $d['data'], 'language' => 'RO', 'precision' => 2, 'currency' => 'RON', 'mentions' => $d['mentiune'], 'orderNumber' => (string) $d['comanda'], 'idempotencyKey' => $cheie, 'sendEmail' => 0, 'useStock' => 0 );
		if ( $d['initial'] ) { $x['referenceDocument'] = array( 'type' => 'Factura', 'seriesName' => $d['initial'][0], 'number' => (int) $d['initial'][1], 'refund' => $d['intreg'] && mro_set( 'facturi', 'incasare' ) && empty( $d['schimb'] ) ? 1 : 0 ); }
		if ( ! $d['intreg'] ) {
			$x['client'] = array_filter( array( 'cif' => $c['cui'], 'name' => $c['nume'], 'rc' => $c['reg'], 'address' => $c['adresa'], 'state' => $c['judet'], 'city' => $c['oras'], 'country' => $c['tara'], 'email' => $c['email'], 'phone' => $c['telefon'] ), 'strlen' ) + array( 'vatPayer' => $c['tva'] ? 1 : 0, 'save' => 0 );
			$x['products'] = array_map( fn( $r ) => array( 'name' => $r['nume'], 'code' => $r['cod'], 'price' => $r['pret'] / 100, 'measuringUnit' => 'buc', 'currency' => 'RON', 'quantity' => $r['cant'], 'productType' => $r['serviciu'] ? 'Serviciu' : 'Marfa', 'save' => 0 ) + ( null === $r['cota'] ? array() : array( 'vatPercentage' => $r['cota'], 'vatIncluded' => 1 ) + ( $r['cota'] > 0 ? array() : array( 'vatName' => mro_set( 'facturi', 'tva_zero' ) ) ) ), $d['randuri'] );
		}
		if ( $d['incasat'] ) { $x['collect'] = array( 'type' => self::PLATA[ $d['incasat'] ], 'documentNumber' => "Comanda {$d['comanda']}", 'value' => $d['total'] / 100, 'issueDate' => $d['data'] ); }
		$r = self::cere( 'POST', '/docs/invoice', $x ); if ( is_wp_error( $r ) ) { return $r; }
		return empty( $r['number'] ) ? new WP_Error( 'nesigur', 'Oblio nu a spus ce număr are factura.' ) : array( 'serie' => (string) ( $r['seriesName'] ?? $d['serie'] ), 'numar' => (string) $r['number'], 'link' => (string) ( $r['link'] ?? '' ) );
	}

	/** Factura pierduta se cauta dupa mentiune, unde e numarul comenzii, si dupa total. null = nu s-a facut; se retrimite cu aceeasi cheie, deci nu poate iesi dublata. */
	public static function regaseste( array $d, callable $folosit ) {
		$l = self::cere( 'GET', '/docs/invoice/list', array( 'seriesName' => $d['serie'], 'issuedAfter' => $d['data'], 'orderBy' => 'id', 'orderDir' => 'DESC', 'limitPerPage' => 100 ) ); if ( is_wp_error( $l ) ) { return $l; }
		foreach ( $l as $x ) { $f = self::ca_document( $x ); if ( empty( $x['canceled'] ) && $f['total'] === $d['total'] && $d['mentiune'] === trim( (string) ( $x['mentions'] ?? '' ) ) && ! $folosit( "{$f['serie']} {$f['numar']}" ) ) { return $f; } }
		return null;
	}
	private static function ca_document( array $x ): array { return array( 'serie' => (string) $x['seriesName'], 'numar' => (string) $x['number'], 'total' => mro_factura_bani( $x['total'] ?? 0 ), 'link' => (string) ( $x['link'] ?? '' ) ); }
	public static function citeste( string $serie, string $numar ) { $l = self::cere( 'GET', '/docs/invoice/list', array( 'seriesName' => $serie, 'number' => $numar ) ); return is_wp_error( $l ) ? $l : ( isset( $l[0] ) && empty( $l[0]['canceled'] ) ? self::ca_document( $l[0] ) : null ); }
	public static function pdf( array $d ): string { $r = str_starts_with( $d['link'], 'https://www.oblio.eu/' ) ? mro_facturi_http( self::NUME, $d['link'], array( 'method' => 'GET', 'redirection' => 3 ) ) : null; return is_array( $r ) && 200 === $r[0] ? $r[1] : ''; }

	/** Unde au ajuns facturile din $de_la incoace: ['FCT 0101' => [cod, text]]. Codurile lor: -1 netrimisa, 0 in lucru, 1 ajunsa, 2 respinsa. */
	public static function spv( string $de_la, array $caut ) {
		$r = array(); for ( $p = 0; $p < 50 && array_diff_key( array_flip( $caut ), $r ); $p++ ) {
			$l = self::cere( 'GET', '/docs/invoice/list', array( 'issuedAfter' => $de_la, 'withEinvoiceStatus' => 1, 'orderBy' => 'id', 'orderDir' => 'DESC', 'limitPerPage' => 100, 'offset' => 100 * $p ) ); if ( is_wp_error( $l ) ) { return $l; }
			foreach ( $l as $x ) { $s = $x['einvoiceStatus'] ?? array(); $r[ "{$x['seriesName']} {$x['number']}" ] = array( (int) ( $s['code'] ?? -1 ), mro_facturi_text( (string) ( $s['text'] ?? '' ) ), ! empty( $x['canceled'] ) ); } if ( count( $l ) < 100 ) { break; }
		} return $r;
	}
	public static function trimite_spv( array $d ) { return self::cere( 'POST', '/docs/einvoice', array( 'seriesName' => $d['serie'], 'number' => $d['numar'] ) ); }
}
