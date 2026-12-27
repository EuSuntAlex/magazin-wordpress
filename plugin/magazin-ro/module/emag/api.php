<?php
/**
 * Legatura cu eMAG Marketplace si Fashion Days, dupa documentatia lor publica (API 4.4.9, 19 septembrie 2025) si dupa cum o folosesc conectorii publici. Citirile isi
 * trimit filtrele in JSON: scrise in campul „data”, eMAG nu le vede si da prima pagina. Scrierile merg invers, cu lista in campul „data”. Ce tine de cont (cotele de
 * TVA, zilele de pregatire, curierii, adresele) se citeste la conectare si o data pe zi si sta in optiunea mro_emag_cont.
 */
defined( 'ABSPATH' ) || exit;
if ( class_exists( 'MRO_Emag', false ) ) { return; }

final class MRO_Emag {
	/** Doar magazinele lor in lei: si preturile de aici sunt in lei. */
	const LOCURI = array( 'emag' => array( 'eMAG', 'https://marketplace-api.emag.ro' ), 'fd' => array( 'Fashion Days', 'https://marketplace-ro-api.fashiondays.com' ) );
	/** Cate produse incap intr-o scriere. */
	const BUCATA = 50;
	/** Cate scrieri de oferte si produse au ajuns la eMAG de cand ruleaza scriptul. */
	public static int $ajunse = 0;

	private static function loc(): array { return self::LOCURI[ (string) mro_set( 'emag', 'platforma' ) ] ?? self::LOCURI['emag']; }
	public static function nume(): string { return self::loc()[0]; }
	/** Contul din setari. Alt utilizator sau alta platforma inseamna alte oferte si alte comenzi. */
	public static function cine(): string { $u = trim( (string) mro_set( 'emag', 'utilizator' ) ); return '' === $u ? '' : self::nume() . '|' . strtolower( $u ); }
	private static function parola(): string { return mro_dezvaluie( (string) mro_set( 'emag', 'parola' ) ); }
	public static function are_cont(): bool { return '' !== self::cine() && '' !== self::parola(); }
	/** Pe calculatorul tau nu pleaca si nu vine nimic: o copie a magazinului ar lua comenzile adevarate si ar schimba stocurile. */
	public static function merge(): bool { return self::are_cont() && ( ! mro_local() || ( defined( 'MRO_EMAG_LOCAL' ) && MRO_EMAG_LOCAL ) ); }
	/** Ce stim despre contul conectat: tva => [id => procent], timpi, curieri, adrese. Gol pana la prima legatura reusita. */
	public static function cont(): array { $c = get_option( 'mro_emag_cont' ); return is_array( $c ) && self::are_cont() && self::cine() === ( $c['cine'] ?? '' ) ? $c : array(); }

	/** 123.1405 trebuie sa plece asa, nu 123.14050000000001, cum il scriu unele gazduiri. */
	private static function json( $d ): string { $p = ini_set( 'serialize_precision', '-1' ); $j = (string) wp_json_encode( $d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); if ( false !== $p ) { ini_set( 'serialize_precision', $p ); } return $j; } // phpcs:ignore
	/** Ce s-a trimis si ce au raspuns, in WooCommerce > Stare > Jurnale, sursa „emag”: eMAG cere sa fie pastrat 30 de zile. Fara date despre clienti. */
	public static function noteaza( string $t, bool $bine = true ): void { wc_get_logger()->log( $bine ? 'info' : 'warning', $t, array( 'source' => 'emag' ) ); }

	/**
	 * O cerere. Arunca MRO_Curier_Refuz cand eMAG spune clar nu si MRO_Curier_Eroare cand nu stim ce s-a intamplat sau cand contul nu e primit. Cu $intreg, un raspuns
	 * cu erori se intoarce asa cum e: la mai multe produse deodata, doar unele sunt refuzate.
	 */
	private static function cere( string $m, string $cale, array $a = array(), bool $intreg = false ): array {
		if ( ! self::merge() ) { throw new MRO_Curier_Eroare( self::are_cont() ? 'Magazinul rulează pe calculatorul tău, deci nu vorbește cu ' . self::nume() . '.' : 'Lipsesc utilizatorul și parola contului ' . self::nume() . '.', true ); }
		$a['headers'] = array( 'Authorization' => 'Basic ' . base64_encode( trim( (string) mro_set( 'emag', 'utilizator' ) ) . ':' . self::parola() ) ) + ( $a['headers'] ?? array() ); // phpcs:ignore
		$r = mro_http( self::nume(), self::loc()[1] . $cale, array( 'method' => $m, 'timeout' => 45 ) + $a, 0.35 ); if ( is_wp_error( $r ) ) { throw new MRO_Curier_Eroare( $r->get_error_message() ); } // cel mult 3 cereri pe secunda
		list( $cod, $t, $j ) = $r; $de_ce = self::de_ce( $j ); if ( in_array( $cod, array( 401, 403 ), true ) || str_contains( strtolower( $de_ce ), 'not allowed to use this api' ) ) { throw new MRO_Curier_Eroare( self::nume() . ' nu ne lasă să intrăm. Verifică utilizatorul și parola, dreptul lui la API și adresa IP a serverului: trebuie trecută în contul de vânzător, la Contul meu > Detalii tehnice. IP-ul îl știe firma de găzduire.', true ); } self::am_intrat();
		if ( str_starts_with( $t, '%PDF' ) ) { return array( 'pdf' => $t ); } if ( ! is_array( $j ) ) { throw new MRO_Curier_Eroare( self::nume() . " a dat un răspuns pe care nu îl înțelegem (codul $cod)." ); }
		if ( ( $cod >= 400 || ! empty( $j['isError'] ) ) && ! ( $intreg && isset( $j['isError'] ) ) ) { throw new MRO_Curier_Refuz( self::nume() . ' a refuzat: ' . ( $de_ce ?: "eroarea $cod" ) . '.' ); } return $j;
	}
	/** Mesajele lor, oricum ar fi asezate, puse unul dupa altul. */
	public static function texte( $x ): string {
		$l = array(); $aduna = function ( $x ) use ( &$aduna, &$l ) { if ( is_array( $x ) ) { array_map( $aduna, isset( $x['message'] ) ? array( $x['message'] ) : $x ); } elseif ( is_string( $x ) && '' !== trim( $x ) ) { $l[] = rtrim( mro_text_scurt( $x, 300 ), '. ' ); } };
		$aduna( $x ); return implode( '. ', array_slice( array_unique( $l ), 0, 4 ) );
	}
	private static function de_ce( $j ): string { return is_array( $j ) ? self::texte( array( $j['messages'] ?? null, $j['errors'] ?? null, $j['message'] ?? null ) ) : ''; }

	/** O citire, cu filtrele ei. */
	public static function citeste( string $ce, array $f = array() ): array {
		try { $j = self::cere( 'POST', "/api-3/$ce", array( 'headers' => array( 'Content-Type' => 'application/json' ), 'body' => self::json( (object) $f ) ) ); }
		catch ( MRO_Curier_Refuz $e ) { $j = self::cere( 'POST', "/api-3/$ce", array( 'body' => array( 'data' => self::json( (object) $f ) ) ) ); } // unele conturi primesc doar formularul
		return is_array( $j['results'] ?? null ) ? $j['results'] : array();
	}
	/** Paginile unei liste, pe rand: [pagina => randurile ei]. Se opreste si cand eMAG nu tine cont de pagina ceruta si o da iar pe aceeasi. */
	public static function pagini( string $ce, array $f = array(), int $de_la = 1, int $cate = 500 ): Generator {
		$era = null; for ( $p = $de_la; $p < $de_la + $cate; $p++ ) { $l = array_values( array_filter( self::citeste( $ce, array( 'currentPage' => $p, 'itemsPerPage' => 100 ) + $f ), 'is_array' ) ); $ids = array_column( $l, 'id' ); if ( ! $l || $ids === $era ) { return; } $era = $ids; yield $p => $l; if ( count( $l ) < 100 ) { return; } }
	}
	/** Produsele din catalogul eMAG dupa codul de bare, cel mult 100 deodata: [cod => produsul lor]. */
	public static function dupa_ean( array $ean ): array {
		$r = array(); foreach ( array_chunk( array_values( array_unique( $ean ) ), 100 ) as $b ) { $j = self::cere( 'GET', '/api-3/documentation/find_by_eans?' . implode( '&', array_map( fn( $e ) => 'eans[]=' . rawurlencode( $e ), $b ) ) ); foreach ( (array) ( $j['results'] ?? array() ) as $e => $x ) { if ( ! empty( $x['products'][0] ) ) { $r[ (string) $e ] = $x['products'][0]; } } } return $r;
	}

	/** O scriere despre un singur lucru (o comanda, un AWB, o factura). */
	public static function trimite( string $ce, array $d ): array {
		try { $j = self::cere( 'POST', "/api-3/$ce", array( 'body' => array( 'data' => self::json( $d ) ) ) ); } catch ( MRO_Curier_Eroare $e ) { self::noteaza( "$ce: {$e->getMessage()}", false ); throw $e; } self::noteaza( "$ce: primit" ); return is_array( $j['results'] ?? null ) ? $j['results'] : array();
	}
	/** Scrie mai multe produse sau oferte. Da pentru fiecare id '' daca a fost primit sau motivul pentru care nu. */
	public static function scrie( string $ce, array $l ): array { $r = array(); foreach ( array_chunk( $l, self::BUCATA ) as $b ) { $r += self::bucata( $ce, $b ); } return $r; }
	/** Refuzul poate veni pe fiecare produs, ca lista sau pe id, ori in afara, cu numerele celor refuzate in text: atunci ceilalti pleaca din nou, fara ei. */
	private static function bucata( string $ce, array $b ): array {
		$j = self::cere( 'POST', "/api-3/$ce", array( 'body' => array( 'data' => self::json( $b ) ) ), true ); self::$ajunse++; $ids = array_map( 'intval', array_column( $b, 'id' ) ); $r = array();
		foreach ( (array) ( $j['results'] ?? array() ) as $k => $x ) { $id = is_array( $x ) ? (int) ( $x['id'] ?? $k ) : 0; if ( in_array( $id, $ids, true ) && isset( $x['isError'] ) ) { $r[ $id ] = $x['isError'] ? ( self::de_ce( $x ) ?: 'Refuzat, fără motiv.' ) : ''; } }
		$afara = ! empty( $j['isError'] ); foreach ( $afara ? (array) ( $j['messages'] ?? array() ) : array() as $m ) { if ( is_string( $m ) && preg_match( '/^(.*?)[\s\-–]*\bproduct id:?\s*(\d+)/isu', $m, $x ) && in_array( (int) $x[2], $ids, true ) ) { $r[ (int) $x[2] ] = trim( ( $r[ (int) $x[2] ] ?? '' ) . ' ' . mro_text_scurt( $x[1] ) ); } }
		$rest = $afara ? array_values( array_filter( $b, fn( $x ) => ! isset( $r[ (int) $x['id'] ] ) ) ) : array(); self::noteaza( "$ce: " . implode( ', ', array_diff( $ids, array_map( 'intval', array_column( $rest, 'id' ) ) ) ) . ( array_filter( $r ) ? ' | refuzate: ' . self::json( array_filter( $r ) ) : ' | primite' ), ! array_filter( $r ) );
		if ( ! $rest ) { return $r + array_fill_keys( $ids, '' ); } if ( $r ) { return $r + self::bucata( $ce, $rest ); } if ( 1 === count( $b ) ) { return array( $ids[0] => self::de_ce( $j ) ?: 'Refuzat, fără motiv.' ); }
		foreach ( $b as $x ) { $r += self::bucata( $ce, array( $x ) ); } return $r; // nu spune care: pe rand, ca unul gresit sa nu ii tina pe toti
	}
	/** Confirma ca am luat comanda. De aici incolo clientul nu o mai poate schimba de la eMAG. */
	public static function confirma( int $id ): void { try { self::cere( 'POST', "/api-3/order/acknowledge/$id", array( 'body' => array( 'data' => '{}' ) ) ); } catch ( MRO_Curier_Refuz $e ) { self::cere( 'GET', "/api-3/order/acknowledge/$id" ); } self::noteaza( "order/acknowledge: $id" ); }
	/** Eticheta unui AWB, ca PDF. */
	public static function eticheta( int $id, string $hartie ): string { $j = self::cere( 'GET', '/awb/read_pdf?emag_id=' . $id . '&awb_format=' . rawurlencode( $hartie ) ); if ( empty( $j['pdf'] ) ) { throw new MRO_Curier_Refuz( self::nume() . ' nu a dat eticheta.' ); } return $j['pdf']; }

	/** Citeste contul si il tine minte. Da un text pentru omul care tocmai l-a scris in setari. */
	public static function leaga(): string {
		$tva = array(); foreach ( self::citeste( 'vat/read' ) as $x ) { $v = $x['vat_rate'] ?? $x['value'] ?? null; if ( null !== $v ) { $tva[ (int) ( $x['vat_id'] ?? $x['id'] ?? 0 ) ] = (float) $v; } } if ( ! $tva ) { throw new MRO_Curier_Eroare( self::nume() . ' nu a dat cotele de TVA ale contului.' ); } if ( max( $tva ) <= 1 ) { $tva = array_map( fn( $v ) => round( 100 * $v, 2 ), $tva ); } // 0.21 sau 21
		$timpi = array_values( array_unique( array_map( fn( $x ) => (int) ( is_array( $x ) ? $x['value'] ?? $x['id'] ?? 0 : $x ), self::citeste( 'handling_time/read' ) ) ) ); sort( $timpi ); $curieri = $adrese = array(); $iar = fn( string $ce ) => ( function () use ( $ce ) { try { return array_filter( self::citeste( $ce ), 'is_array' ); } catch ( MRO_Curier_Eroare $e ) { if ( $e instanceof MRO_Curier_Refuz || $e->cont ) { return array(); } throw $e; } } )(); // fara curieri si adrese, ori fara drept la ele, se poate vinde: AWB-ul se face din contul lor
		foreach ( $iar( 'courier_accounts/read' ) as $x ) { if ( ! empty( $x['status'] ) && in_array( (int) ( $x['courier_account_type'] ?? 0 ), array( 2, 3 ), true ) ) { $curieri[ (int) $x['account_id'] ] = array( (string) ( $x['account_display_name'] ?? $x['account_id'] ), (string) ( $x['courier_name'] ?? '' ) ); } }
		foreach ( $iar( 'addresses/read' ) as $x ) { if ( 2 === (int) ( $x['address_type_id'] ?? 0 ) ) { $adrese[ (string) $x['address_id'] ] = array( 'oras' => (string) ( $x['city'] ?? '' ), 'judet' => (string) ( $x['suburb'] ?? '' ), 'strada' => (string) ( $x['address'] ?? '' ), 'loc' => (int) ( $x['locality_id'] ?? 0 ), 'cod' => (string) ( $x['zipcode'] ?? '' ), 'prima' => ! empty( $x['is_default'] ) ); } }
		$era = get_option( 'mro_emag_cont' ); if ( is_array( $era ) && ( $era['cine'] ?? '' ) !== self::cine() ) { mro_emag_uita(); } update_option( 'mro_emag_cont', array( 'cine' => self::cine(), 'tva' => $tva, 'timpi' => $timpi, 'curieri' => $curieri, 'adrese' => $adrese, 'cand' => time() ), false );
		return 'Legătura cu ' . self::nume() . ' merge' . ( $curieri ? ', cu ' . mro_cate( count( $curieri ), 'cont de curier', 'conturi de curier' ) : '' ) . '.';
	}

	/** Un produs sau o comanda la care ceva se strica in magazin nu le opreste pe celelalte: da mesajul erorii, sau '' cand a mers. Ce spune eMAG trece mai departe. */
	public static function incearca( string $ce, callable $f ): string {
		try { $f(); return ''; } catch ( MRO_Curier_Eroare $e ) { throw $e; } catch ( Throwable $e ) { self::noteaza( "$ce: {$e->getMessage()}, in {$e->getFile()}:{$e->getLine()}", false ); return rtrim( mro_text_scurt( $e->getMessage() ), '. ' ) ?: get_class( $e ); }
	}

	/**
	 * Cum merge legatura: problema (gol = bine), cont (nu ne lasa sa intram), de_la, cand (ultima data cand a raspuns) si ce. „cont”, „oferte”, „comenzi” si „retururi” isi
	 * tin fiecare problema pana le merge din nou: altfel, un stoc plecat cu bine ar ascunde ca nu se mai pot citi comenzile. „raspuns” doar isi numara incercarile.
	 */
	public static function stare(): array {
		$s = self::tine(); $r = array_intersect_key( $s['rele'], array( 'cont' => 1, 'oferte' => 1, 'comenzi' => 1, 'retururi' => 1 ) ); if ( count( $r ) > 1 ) { unset( $r['retururi'] ); } uasort( $r, fn( $a, $b ) => $b['cont'] <=> $a['cont'] ); $x = $r ? reset( $r ) : array( 'text' => '', 'cont' => false );
		return array( 'problema' => ( 1 === count( $r ) && ! $x['cont'] ? array( 'comenzi' => 'Comenzile de pe ' . self::nume() . ' nu se pot citi. ', 'retururi' => 'Retururile cerute pe ' . self::nume() . ' nu se pot citi. ' )[ key( $r ) ] ?? '' : '' ) . $x['text'], 'cont' => $x['cont'], 'de_la' => $r ? min( array_column( $r, 'de_la' ) ) : 0, 'cand' => $s['cand'], 'ce' => array_keys( $r ) );
	}
	private static function tine( ?array $s = null ): array { if ( $s ) { update_option( 'mro_emag_stare', $s, false ); return $s; } $s = get_option( 'mro_emag_stare' ); $s = is_array( $s ) ? $s : array(); return array( 'cand' => (int) ( $s['cand'] ?? 0 ), 'rele' => (array) ( $s['rele'] ?? array() ) ); }
	/** Ne-au raspuns: orice problema de la intrarea in cont a trecut, oricine ar fi patit-o. */
	private static function am_intrat(): void { $s = self::tine(); $r = array_filter( $s['rele'], fn( $x, $k ) => 'cont' !== $k && ! $x['cont'], ARRAY_FILTER_USE_BOTH ); if ( $r !== $s['rele'] || $s['cand'] < time() - 30 ) { self::tine( array( 'cand' => time(), 'rele' => $r ) ); } }
	/** Drumul acesta merge iar. */
	public static function bine( string $ce ): void { $s = self::tine(); if ( isset( $s['rele'][ $ce ] ) ) { unset( $s['rele'][ $ce ] ); self::tine( $s ); } }
	/** Peste cate secunde merita incercat iar: 10 minute, apoi din ce in ce mai rar, cel mult doua ore. */
	public static function rau( Throwable $e, string $ce ): int {
		$s = self::tine(); $x = $s['rele'][ $ce ] ?? array( 'de_la' => time(), 'esecuri' => 0 ); $n = $x['esecuri'] + 1; $s['rele'][ $ce ] = array( 'text' => $e->getMessage(), 'cont' => $e instanceof MRO_Curier_Eroare && $e->cont, 'esecuri' => $n ) + $x; self::tine( $s );
		self::noteaza( $e->getMessage(), false ); return min( 2 * HOUR_IN_SECONDS, 10 * MINUTE_IN_SECONDS * 2 ** min( 4, $n - 1 ) );
	}
}
