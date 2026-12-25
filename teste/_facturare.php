<?php
/**
 * SmartBill si Oblio, simulate dupa documentatia lor (api.smartbill.ro si oblio.eu/api, citite pe 24 decembrie 2026). Calculeaza singure totalul
 * si TVA-ul din randurile primite, deci testele vad factura asa cum ar vedea-o contabilul, nu cum crede magazinul ca a trimis-o.
 */
defined( 'ABSPATH' ) || exit;
abstract class Facturare_Falsa {
	public array $cereri = array(); public array $facturi = array(); public array $serii = array( 'FCT' => 101 ); public string $cif = 'RO18547290'; public float $abatere = 0;
	/** Cand pica emiterea: „inainte” (nu s-a emis nimic), „dupa” (s-a emis, dar raspunsul s-a pierdut), un cod HTTP sau textul unei erori. */
	public string $pica = ''; public bool $fara_minus = false;
	public function ultima(): array { return end( $this->facturi ) ?: array(); }
	public function cate( string $ce ): int { return count( array_filter( $this->cereri, fn( $c ) => str_contains( $c, $ce ) ) ); }
	protected function r( int $cod, $corp ): array { return array( 'headers' => array(), 'body' => is_string( $corp ) ? $corp : (string) wp_json_encode( $corp ), 'response' => array( 'code' => $cod, 'message' => '' ), 'cookies' => array(), 'filename' => null ); }
	protected function pierdut(): WP_Error { return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ); }
	protected function emite( callable $f, callable $nu ) {
		$p = $this->pica; if ( 'inainte' === $p ) { return $this->pierdut(); } if ( is_numeric( $p ) ) { return $this->r( (int) $p, '<html><body>eroare</body></html>' ); }
		if ( $p && 'dupa' !== $p ) { return $nu( $p ); } $r = $f(); return 'dupa' === $p ? $this->pierdut() : $r;
	}
	/** Totalul si suma pe fiecare cota, cum le aduna un program de facturare: pret × cantitate pe rand, rotunjit la ban. */
	protected function pune( string $serie, array $randuri, array $f ): array {
		$t = 0; $cote = array(); foreach ( $randuri as $x ) { $v = round( $x['pret'] * $x['cant'], 2 ); $t += $v; $k = (string) $x['cota']; $cote[ $k ] = round( ( $cote[ $k ] ?? 0 ) + $v, 2 ); }
		$n = str_pad( (string) $this->serii[ $serie ]++, static::CIFRE, '0', STR_PAD_LEFT ); $f += array( 'serie' => $serie, 'numar' => $n, 'total' => round( $t + $this->abatere, 2 ), 'cote' => $cote, 'randuri' => $randuri, 'initial' => '', 'stornata' => false );
		return $this->facturi[ "$serie $n" ] = $f;
	}
	protected function intoarse( array $f ): array { return array_map( fn( $x ) => array( 'cant' => -$x['cant'] ) + $x, $f['randuri'] ); }
}

final class SmartBill_Fals extends Facturare_Falsa {
	const CIFRE = 1; public array $cote = array( 'Normala' => 21, 'Redusa' => 11, 'Taxare inversa' => 0, 'SDD' => 0 ); public bool $platitor = true;
	private const CAMPURI = array( 'companyVatCode', 'seriesName', 'issueDate', 'dueDate', 'deliveryDate', 'isDraft', 'client', 'products', 'currency', 'precision', 'useStock', 'payment', 'sendEmail', 'language', 'observations', 'mentions' );
	private const CLIENT = array( 'name', 'vatCode', 'isTaxPayer', 'regCom', 'address', 'city', 'county', 'country', 'email', 'phone', 'saveToDb' );
	private const PRODUS = array( 'name', 'code', 'productDescription', 'isService', 'quantity', 'measuringUnitName', 'price', 'currency', 'isTaxIncluded', 'taxName', 'taxPercentage', 'saveToDb' );
	public function __invoke( string $u, array $a ) {
		$m = $a['method']; $cale = strtok( substr( $u, strlen( 'https://ws.smartbill.ro/SBORO/api' ) ), '?' ); parse_str( (string) wp_parse_url( $u, PHP_URL_QUERY ), $q ); $d = json_decode( (string) ( $a['body'] ?? '' ), true ) ?: array(); $this->cereri[] = "$m $cale";
		$nu = fn( string $e, int $c = 400 ) => $this->r( $c, array( 'errorText' => $e, 'message' => '', 'number' => '', 'series' => '', 'documentId' => -1 ) );
		if ( 'Basic ' . base64_encode( 'cont@firma.test:cheie-proba' ) !== ( $a['headers']['Authorization'] ?? '' ) ) { return $nu( 'Autentificare esuata. Va rugam verificati datele si incercati din nou.', 401 ); }
		if ( $this->cif !== ( $d['companyVatCode'] ?? $q['cif'] ?? '' ) ) { return $nu( 'Firma la care incercati sa va conectati nu mai este disponibila in Cloud.', 401 ); }
		if ( 'POST' === $m && ! str_starts_with( $a['headers']['Content-Type'] ?? '', 'application/json' ) ) { return $this->r( 415, '' ); }
		$f = $this->facturi[ ( $q['seriesname'] ?? $d['seriesName'] ?? '' ) . ' ' . ( $q['number'] ?? $d['number'] ?? '' ) ] ?? null;
		return match ( "$m $cale" ) {
			'GET /series' => $this->r( 200, array( 'errorText' => '', 'list' => array_map( fn( $n, $x ) => array( 'name' => $n, 'nextNumber' => $x, 'type' => 'f' ), array_keys( $this->serii ), $this->serii ) ) ),
			'GET /tax' => $this->r( 200, array( 'errorText' => '', 'taxes' => array_map( fn( $n, $p ) => array( 'name' => $n, 'percentage' => $p ), array_keys( $this->cote ), $this->cote ) ) ),
			'GET /invoice/paymentstatus' => $f ? $this->r( 200, array( 'errorText' => '', 'invoiceTotalAmount' => $this->fara_minus ? abs( $f['total'] ) : $f['total'], 'paidAmount' => 0, 'unpaidAmount' => $f['total'], 'paid' => false ) ) : $nu( 'Factura nu a fost gasita' ),
			'GET /invoice/pdf' => 'application/pdf' === ( $a['headers']['Accept'] ?? '' ) ? $this->r( 406, array( 'code' => 'invalid_accept_header' ) ) : ( $f ? $this->r( 200, "%PDF-1.4 {$f['serie']} {$f['numar']}" ) : $this->r( 502, '<html>502 Bad Gateway</html>' ) ),
			'POST /invoice/v2' => $this->emite( fn() => $this->factura( $d, $nu ), $nu ), 'POST /invoice/reverse' => $this->emite( fn() => $this->storno( $d, $f, $nu ), $nu ), default => $this->r( 405, '' ),
		};
	}
	private function bine( array $f ): array { return $this->r( 200, array( 'errorText' => '', 'message' => '', 'number' => $f['numar'], 'series' => $f['serie'], 'url' => '', 'documentUrl' => 'https://cloud.smartbill.ro/documente/editare/factura/1/', 'documentId' => 1, 'documentViewUrl' => 'https://cloud.smartbill.ro/documente/extern/pf/factura/' . md5( $f['serie'] . $f['numar'] ) ) ); }
	private function factura( array $d, callable $nu ) {
		$straine = array_merge( array_diff( array_keys( $d ), self::CAMPURI ), array_diff( array_keys( $d['client'] ?? array() ), self::CLIENT ), ...array_map( fn( $x ) => array_diff( array_keys( $x ), self::PRODUS ), $d['products'] ?? array() ) );
		if ( $straine ) { return $this->r( 400, array( 'status' => 400, 'type' => 'invalid_request_error', 'errors' => array( array( 'code' => 'json_mapping_error', 'message' => 'Unrecognized property: ' . reset( $straine ) . '.', 'param' => reset( $straine ) ) ) ) ); }
		if ( ! isset( $this->serii[ $d['seriesName'] ?? '' ] ) ) { return $nu( 'Seria nu a fost gasita! Folositi o serie creata in contul de cloud.' ); }
		if ( empty( $d['client']['country'] ) ) { return $nu( 'tara trebuie specificata' ); } if ( empty( $d['client']['name'] ) ) { return $nu( 'Client invalid!' ); }
		if ( empty( $d['products'] ) ) { return $nu( 'invoiceProducts trebuie specificat si trebuie sa contina cel putin un element' ); } $r = array();
		foreach ( $d['products'] as $x ) {
			$cota = $x['taxPercentage'] ?? null; if ( empty( $x['name'] ) ) { return $nu( 'name trebuie specificat pentru fiecare produs' ); } if ( 'buc' !== ( $x['measuringUnitName'] ?? '' ) ) { return $nu( 'measuringUnitName trebuie specificat pentru fiecare produs' ); }
			if ( $x['price'] < 0 ) { return $nu( 'Pret negativ' ); }
			if ( $this->platitor ) {
				if ( null === $cota ) { return $nu( "Trebuie sa setezi o cota tva pentru produsul {$x['name']}" ); }
				if ( ! in_array( (float) $cota, array_map( 'floatval', $this->cote ), true ) || isset( $x['taxName'] ) && (float) ( $this->cote[ $x['taxName'] ] ?? -1 ) !== (float) $cota ) { return $nu( "Cota tva a produsului {$x['name']} nu a fost gasita pe server!<br/>Verifica in <b>Configurare</b>" ); }
			}
			$r[] = array( 'nume' => $x['name'], 'cod' => $x['code'] ?? '', 'cant' => $x['quantity'], 'pret' => $this->platitor && empty( $x['isTaxIncluded'] ) ? $x['price'] * ( 1 + $cota / 100 ) : $x['price'], 'cota' => $cota ?? 'fara', 'cota_nume' => $x['taxName'] ?? ( 0 == $cota && null !== $cota ? 'Taxare inversa' : '' ), 'serviciu' => ! empty( $x['isService'] ) ); // phpcs:ignore
		}
		return $this->bine( $this->pune( $d['seriesName'], $r, array( 'client' => $d['client'], 'mentiuni' => $d['mentions'] ?? '', 'data' => $d['issueDate'] ?? wp_date( 'Y-m-d' ), 'cerere' => $d ) ) );
	}
	private function storno( array $d, ?array $f, callable $nu ) {
		if ( ! $f ) { return $nu( "Factura cu seria si numarul {$d['seriesName']}{$d['number']} nu a fost gasita!" ); } if ( $f['stornata'] ) { return $nu( 'Factura este deja stornata.' ); } if ( $f['total'] < 0 ) { return $nu( "Factura {$f['serie']}{$f['numar']} este de tip storno. Nu se poate storna." ); }
		$k = "{$f['serie']} {$f['numar']}"; $this->facturi[ $k ]['stornata'] = true; return $this->bine( $this->pune( $f['serie'], $this->intoarse( $f ), array( 'client' => $f['client'], 'mentiuni' => '', 'data' => wp_date( 'Y-m-d' ), 'initial' => $k, 'cerere' => $d ) ) );
	}
}

final class Oblio_Fals extends Facturare_Falsa {
	const CIFRE = 4; public int $jetoane = 0; public array $chei = array(); public array $spv = array( 'text' => 'Neconfigurat', 'sent' => false, 'code' => -1 );
	private const CAMPURI = array( 'cif', 'client', 'issueDate', 'dueDate', 'deliveryDate', 'collectDate', 'seriesName', 'language', 'precision', 'currency', 'products', 'mentions', 'internalNote', 'sendEmail', 'orderNumber', 'idempotencyKey', 'referenceDocument', 'collect', 'useStock', 'workStation' );
	private const PRODUS = array( 'name', 'code', 'description', 'price', 'measuringUnit', 'currency', 'vatName', 'vatPercentage', 'vatIncluded', 'quantity', 'management', 'productType', 'save' );
	public function __invoke( string $u, array $a ) {
		$m = $a['method']; $cale = strtok( substr( $u, strlen( 'https://www.oblio.eu' ) ), '?' ); parse_str( (string) wp_parse_url( $u, PHP_URL_QUERY ), $q ); $this->cereri[] = "$m $cale"; $corp = $a['body'] ?? '';
		$nu = fn( string $e, int $c = 400 ) => $this->r( $c, array( 'status' => $c, 'statusMessage' => $e ) ); $da = fn( $d ) => $this->r( 200, array( 'status' => 200, 'statusMessage' => 'Success', 'data' => $d ) );
		if ( 'GET /utils/show_file/' === "$m $cale" ) { return $this->r( 200, '%PDF-1.4 oblio' ); }
		if ( 'POST /api/authorize/token' === "$m $cale" ) { if ( array( 'client_id' => 'cont@firma.test', 'client_secret' => 'cheie-proba' ) !== $corp ) { return $nu( 'The client credentials are invalid', 401 ); } return $this->r( 200, array( 'access_token' => 'jeton' . ++$this->jetoane, 'expires_in' => '3600', 'token_type' => 'Bearer' ) ); }
		if ( "Bearer jeton{$this->jetoane}" !== ( $a['headers']['Authorization'] ?? '' ) ) { return $nu( 'The access token provided is invalid', 401 ); }
		$d = is_array( $corp ) ? $corp : ( json_decode( (string) $corp, true ) ?: array() ); if ( $this->cif !== ( $d['cif'] ?? $q['cif'] ?? '' ) ) { return $nu( 'Firma nu exista in contul tau' ); }
		$cauta = fn( $s, $n ) => current( array_filter( $this->facturi, fn( $f ) => $f['serie'] === $s && (int) $f['numar'] === (int) $n ) ) ?: null;
		switch ( "$m $cale" ) {
			case 'GET /api/nomenclature/series': return $da( array_map( fn( $n, $x ) => array( 'type' => 'Factura', 'name' => $n, 'start' => '0001', 'next' => str_pad( (string) $x, 4, '0', STR_PAD_LEFT ), 'default' => true ), array_keys( $this->serii ), $this->serii ) );
			case 'GET /api/nomenclature/vat_rates': return $da( array( array( 'name' => 'Normala', 'percent' => 21, 'default' => true ), array( 'name' => 'Redusa', 'percent' => 11, 'default' => false ), array( 'name' => 'SFDD', 'percent' => 0, 'default' => false ) ) );
			case 'POST /api/docs/invoice': return $this->emite( fn() => $this->factura( $d, $nu, $da, $cauta ), $nu );
			case 'GET /api/docs/invoice/list':
				$l = array_reverse( array_filter( $this->facturi, fn( $f ) => ( empty( $q['seriesName'] ) || $f['serie'] === $q['seriesName'] ) && ( empty( $q['number'] ) || (int) $f['numar'] === (int) $q['number'] ) && ( empty( $q['issuedAfter'] ) || $f['data'] >= $q['issuedAfter'] ) ) );
				return $da( array_map( fn( $f ) => array( 'seriesName' => $f['serie'], 'number' => $f['numar'], 'issueDate' => $f['data'], 'total' => number_format( $f['total'], 4, '.', '' ), 'mentions' => $f['mentiuni'], 'canceled' => '0', 'link' => $f['link'] ) + ( empty( $q['withEinvoiceStatus'] ) ? array() : array( 'einvoiceStatus' => $f['spv'] ?? $this->spv ) ), array_slice( array_values( $l ), (int) ( $q['offset'] ?? 0 ), 100 ) ) );
			case 'POST /api/docs/einvoice': $f = $cauta( $d['seriesName'] ?? '', $d['number'] ?? 0 ); if ( ! $f ) { return $nu( 'Factura nu exista' ); } $this->facturi[ "{$f['serie']} {$f['numar']}" ]['spv'] = array( 'text' => 'e-Factura trimisa cu succes in SPV.', 'sent' => true, 'code' => 0 ); return $da( array( 'text' => 'e-Factura trimisa cu succes in SPV.', 'sent' => true, 'code' => 0 ) );
		}
		return $nu( 'Metoda necunoscuta' );
	}
	private function factura( array $d, callable $nu, callable $da, callable $cauta ) {
		$straine = array_merge( array_diff( array_keys( $d ), self::CAMPURI ), ...array_map( fn( $x ) => array_diff( array_keys( $x ), self::PRODUS ), $d['products'] ?? array() ) ); if ( $straine ) { return $nu( 'Camp necunoscut: ' . reset( $straine ) ); }
		$k = $d['idempotencyKey'] ?? ''; if ( ! $k || isset( $this->chei[ $k ] ) ) { return $nu( 'Documentul a fost deja emis cu aceasta cheie' ); } $s = $d['seriesName'] ?? ''; if ( ! isset( $this->serii[ $s ] ) ) { return $nu( "Seria $s nu exista" ); }
		$ref = $d['referenceDocument'] ?? null; $f = null; if ( $ref ) { $f = $cauta( $ref['seriesName'] ?? '', $ref['number'] ?? 0 ); if ( ! $f || 'Factura' !== $ref['type'] ) { return $nu( 'Documentul de referinta nu exista' ); } }
		if ( $f && empty( $d['products'] ) ) { $r = $this->intoarse( $f ); } else {
			$r = array(); foreach ( $d['products'] ?? array() as $x ) { if ( ! isset( $x['name'], $x['price'] ) || $x['price'] <= 0 ) { return $nu( 'Produs invalid' ); } $c = $x['vatPercentage'] ?? 'fara'; if ( is_numeric( $c ) && ! in_array( (float) $c, array( 21.0, 11.0, 0.0 ), true ) ) { return $nu( "Cota $c nu exista" ); } $r[] = array( 'nume' => $x['name'], 'cod' => $x['code'] ?? '', 'cant' => $x['quantity'] ?? 1, 'pret' => 'fara' === $c || ( $x['vatIncluded'] ?? 1 ) ? $x['price'] : $x['price'] * ( 1 + $c / 100 ), 'cota' => $c, 'cota_nume' => $x['vatName'] ?? '', 'serviciu' => 'Serviciu' === ( $x['productType'] ?? '' ) ); }
			if ( ! $r ) { return $nu( 'Documentul nu are produse' ); } if ( ! $f && empty( $d['client']['name'] ) ) { return $nu( 'Clientul nu are nume' ); }
		}
		$this->chei[ $k ] = 1; $x = $this->pune( $s, $r, array( 'client' => $d['client'] ?? $f['client'] ?? array(), 'mentiuni' => $d['mentions'] ?? '', 'data' => $d['issueDate'] ?? wp_date( 'Y-m-d' ), 'initial' => $f ? "{$f['serie']} {$f['numar']}" : '', 'comanda' => $d['orderNumber'] ?? '', 'cerere' => $d ) );
		$this->facturi[ "{$x['serie']} {$x['numar']}" ]['link'] = $x['link'] = 'https://www.oblio.eu/utils/show_file/?ic=1&id=' . (int) $x['numar'] . '&it=' . md5( $x['numar'] );
		return $da( array( 'seriesName' => $x['serie'], 'number' => $x['numar'], 'link' => $x['link'] ) );
	}
}
