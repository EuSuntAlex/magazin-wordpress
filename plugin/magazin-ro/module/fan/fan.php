<?php
/**
 * FAN Courier, direct prin API-ul lor v2.0 (manualul din septembrie 2025): pluginul lor oficial se descarca doar de pe site-ul FAN si nu e pe wordpress.org.
 * Aici stau contul, AWB-ul, eticheta, chemarea curierului si urmarirea coletului. Lista de FANbox-uri si alegerea din ea sunt in punct.php, caseta din comanda in caseta.php.
 */
defined( 'ABSPATH' ) || exit;
if ( class_exists( 'MRO_Fan', false ) ) { return; }

final class MRO_Fan extends MRO_Curier {
	public string $cheie = 'fan'; public string $nume = 'FAN Courier'; public int $bucata = 20; public bool $awb_singur = true; public bool $arata_punct = true; public array $mete = array( '_mro_fanbox' );
	const API = 'https://api.fancourier.ro'; const RAMBURS_MAX = 10000;
	/** Codurile lor de eveniment => etapa. Unul care nu e aici nu schimba nimic. */
	const ETAPE = array(
		'drum'     => array( 'C0', 'H0', 'H1', 'H2', 'H3', 'H4', 'H10', 'H11', 'H12', 'H13', 'H15', 'H17', 'S9', 'S35', 'S47' ),
		'livrare'  => array( 'C1', 'S1' ),
		'punct'    => array( 'S8', 'S46' ),
		'esuat'    => array( 'S3', 'S11', 'S12', 'S14', 'S21', 'S22', 'S24', 'S30', 'S49' ),
		'adresa'   => array( 'S4', 'S5', 'S10', 'S19', 'S20', 'S25', 'S27', 'S28', 'S42' ),
		'livrat'   => array( 'S2' ),
		'refuzat'  => array( 'S6', 'S7', 'S15' ),
		'retur'    => array( 'S16', 'S33', 'S43' ),
		'problema' => array( 'S37', 'S38' ),
	);

	public function fel( string $l ): string { return array( 'mro_fan' => 'acasa', 'mro_fanbox' => 'punct' )[ strtok( $l, ':' ) ] ?? ''; }
	public function metoda( string $fel ): string { return 'punct' === $fel ? 'mro_fanbox' : 'mro_fan'; }
	public function cont(): bool { return '' !== $this->client() && '' !== trim( (string) $this->setare( 'utilizator' ) ) && '' !== mro_dezvaluie( (string) $this->setare( 'parola' ) ); }
	public function cont_url(): string { return 'admin.php?page=magazin-ro#modul-fan'; }
	public function nota(): string { return is_cart() ? 'Alegi FANbox-ul din listă, la comandă' : 'Alegi FANbox-ul din listă'; }
	/** Fara lista de FANbox-uri, clientul nu ar avea din ce alege. */
	public function apare( string $fel ): bool { return 'punct' !== $fel || (bool) $this->puncte(); }
	private function client(): string { return preg_replace( '/\D/', '', (string) $this->setare( 'client' ) ); }
	public function awb( WC_Order $o ): string { return 'fan' === $o->get_meta( '_mro_curier' ) ? (string) $o->get_meta( '_mro_awb' ) : ''; }
	public function facut( WC_Order $o ): bool { $f = $o->get_meta( '_mro_fan' ); return is_array( $f ) && '' !== $this->awb( $o ) && $f['awb'] === $this->awb( $o ); }
	public function expediere( WC_Order $o ): void { mro_fan_caseta( $this, $o ); }
	public function ghid(): array {
		return array( 'Deschide comanda. La <b>Expediere</b> verifică greutatea, cutia și suma de la <b>De încasat</b>: pe asta o cere curierul la ușă. La o comandă plătită deja, e 0.', 'Apasă <b>Generează AWB</b>, apoi <b>Printează eticheta</b> și lipește-o pe colet. Dacă ai greșit ceva, apasă <b>Șterge AWB-ul</b> și fă altul.',
			'Ai mai multe comenzi? Bifează-le în listă și alege <b>FAN Courier: generează AWB-urile</b>, apoi <b>FAN Courier: printează etichetele</b>.', 'Un AWB nu aduce singur curierul. Dacă nu ai ridicare zilnică în contract, bifează comenzile și alege <b>FAN Courier: cheamă curierul</b>.' );
	}

	/* --- Legatura cu serverul lor --- */

	/** Jetonul tine 24 de ore si se cere o singura data pe zi. Se pastreaza criptat, ca si parola. */
	private function jeton( bool $altul = false ): string {
		$t = $altul ? '' : mro_dezvaluie( (string) get_transient( 'mro_fan_jeton' ) ); if ( '' !== $t ) { return $t; }
		$r = mro_http( $this->nume, self::API . '/login?' . http_build_query( array( 'username' => trim( (string) $this->setare( 'utilizator' ) ), 'password' => mro_dezvaluie( (string) $this->setare( 'parola' ) ) ), '', '&', PHP_QUERY_RFC3986 ), array( 'method' => 'POST', 'headers' => array( 'Accept' => 'application/json' ) ) );
		if ( is_wp_error( $r ) ) { throw new MRO_Curier_Eroare( 'FAN Courier nu răspunde.' ); } $t = (string) ( $r[2]['data']['token'] ?? '' ); if ( '' === $t ) { throw new MRO_Curier_Eroare( 'FAN Courier nu a primit utilizatorul și parola. Sunt cele cu care intri în selfAWB.', true ); }
		set_transient( 'mro_fan_jeton', mro_ascunde( $t ), 20 * HOUR_IN_SECONDS ); return $t;
	}
	/** O cerere: raspunsul citit sau PDF-ul. Un refuz clar vine ca MRO_Curier_Refuz; orice alta eroare inseamna ca nu stim daca s-a facut. */
	private function cere( string $m, string $cale, array $q = array(), ?array $corp = null, bool $iar = true ) {
		$u = self::API . $cale . ( $q ? '?' . preg_replace( '/%5B\d+%5D=/', '%5B%5D=', http_build_query( $q, '', '&', PHP_QUERY_RFC3986 ) ) : '' ); $a = array( 'method' => $m, 'headers' => array( 'Authorization' => 'Bearer ' . $this->jeton( ! $iar ), 'Accept' => 'application/json' ) );
		if ( null !== $corp ) { $a['headers']['Content-Type'] = 'application/json'; $a['body'] = wp_json_encode( $corp, JSON_UNESCAPED_UNICODE ); }
		$r = mro_http( $this->nume, $u, $a ); if ( is_wp_error( $r ) ) { throw new MRO_Curier_Eroare( 'FAN Courier nu răspunde.' ); } list( $cod, $t, $j ) = $r;
		if ( 401 === $cod ) { if ( $iar ) { return $this->cere( $m, $cale, $q, $corp, false ); } throw new MRO_Curier_Eroare( 'FAN Courier nu a primit utilizatorul și parola. Sunt cele cu care intri în selfAWB.', true ); }
		if ( str_starts_with( $t, '%PDF' ) ) { return $t; } if ( $cod >= 400 || ! is_array( $j ) ) { throw new MRO_Curier_Refuz( $this->de_ce( $j ) ?: "FAN Courier a refuzat cererea (eroarea $cod)." ); } return $j;
	}
	/** Motivul din raspunsul lor, oricum ar fi asezat: „errors” poate fi un text, o lista sau o lista pe campuri. */
	private function de_ce( $j ): string {
		$l = array(); $aduna = function ( $x ) use ( &$aduna, &$l ) { if ( is_array( $x ) ) { array_map( $aduna, $x ); } elseif ( is_scalar( $x ) && '' !== trim( (string) $x ) ) { $l[] = rtrim( mro_text_scurt( (string) $x ), '. ' ); } };
		$aduna( $j['errors'] ?? null ); if ( ! $l ) { $aduna( $j['message'] ?? null ); } return $l ? 'FAN Courier a refuzat: ' . implode( '. ', array_slice( array_unique( $l ), 0, 4 ) ) . '.' : '';
	}
	/** Ce spune contul cand il scrii in setari. */
	public function proba(): string { $this->jeton( true ); $n = count( $this->cere( 'GET', '/reports/services' )['data'] ?? array() ); return "FAN Courier: contul merge ($n servicii). Comenzile cu FAN au de acum butonul „Generează AWB”."; }

	/* --- Adresa --- */

	private function simplu( string $s ): string { return trim( preg_replace( '/[^a-z0-9]+/', ' ', strtolower( remove_accents( $s ) ) ) ); }
	private function judet( string $cod ): string { return 'B' === $cod ? 'Bucuresti' : remove_accents( html_entity_decode( WC()->countries->get_states( 'RO' )[ $cod ] ?? $cod, ENT_QUOTES, 'UTF-8' ) ); }
	/** Localitatile unui judet, scrise ca la ei. Se cer o data pe saptamana. */
	public function localitati( string $judet ): array {
		$k = 'mro_fan_loc_' . md5( $judet ); $l = get_transient( $k ); if ( is_array( $l ) ) { return $l; } $l = array_values( array_unique( array_filter( array_map( fn( $x ) => (string) ( $x['name'] ?? '' ), (array) ( $this->cere( 'GET', '/reports/localities', array( 'county' => $judet ) )['data'] ?? array() ) ) ) ) );
		if ( $l ) { set_transient( $k, $l, WEEK_IN_SECONDS ); } return $l;
	}
	/** Localitatea din adresa => cum se cheama la ei: [ numele sau '', cele mai apropiate ]. „Bârlești (Bistra)” se potriveste si cu „Barlesti”, cand e una singura. */
	private function localitatea( string $judet, string $oras ): array {
		if ( 'Bucuresti' === $judet ) { return array( 'Bucuresti', array() ); } $l = $this->localitati( $judet ); if ( ! $l ) { return array( remove_accents( $oras ), array() ); }
		$fara = fn( $s ) => $this->simplu( preg_replace( '/\(.*\)|\b(?:municipiul|mun|orasul|oras|comuna|com|satul|sat)\b\.?/iu', ' ', remove_accents( $s ) ) );
		foreach ( array( array( $this, 'simplu' ), $fara ) as $f ) { $g = array_values( array_filter( $l, fn( $x ) => $f( $x ) === $f( $oras ) ) ); if ( 1 === count( $g ) ) { return array( $g[0], array() ); } if ( $g ) { return array( '', $g ); } }
		$d = array(); foreach ( $l as $x ) { $d[ $x ] = levenshtein( substr( $fara( $x ), 0, 60 ), substr( $fara( $oras ), 0, 60 ) ); } asort( $d ); return array( '', array_slice( array_keys( $d ), 0, 5 ) );
	}

	/* --- AWB --- */

	/** Comenzile care pleaca in coletul ei: ea si cele puse impreuna cu ea. */
	private function impreuna( WC_Order $o ): array { return array_merge( array( $o ), function_exists( 'mro_colet_are' ) ? array_filter( array_map( 'wc_get_order', mro_colet_are( $o ) ) ) : array() ); }
	/** Ce scrie in formularul de AWB cat timp nu l-ai schimbat tu. */
	public function propune( WC_Order $o ): array {
		$kg = 0.0; $cutii = array(); $nume = array(); $fara = false;
		foreach ( $this->impreuna( $o ) as $c ) { foreach ( $c->get_items() as $i ) {
			$p = $i->get_product(); $q = (int) $i->get_quantity() - absint( $c->get_qty_refunded_for_item( $i->get_id() ) ); if ( $q < 1 || $p && ! $p->needs_shipping() ) { continue; } $nume[] = $i->get_name() . ( $q > 1 ? " x $q" : '' ); if ( ! $p ) { $fara = true; continue; }
			$kg += $q * (float) wc_get_weight( (float) $p->get_weight(), 'kg' ); $l = array_map( fn( $v ) => (float) wc_get_dimension( (float) $v, 'cm' ), array( $p->get_length(), $p->get_width(), $p->get_height() ) ); rsort( $l ); if ( $l[2] > 0 ) { $cutii = array_merge( $cutii, array_fill( 0, min( $q, 100 ), $l ) ); } else { $fara = true; }
		} }
		// Cutia obisnuita, daca incap in ea. Altfel, una facuta din produse puse unul peste altul.
		$cutie = mro_colet_laturi( (string) $this->setare( 'cutie' ) ) ?: array( 30, 20, 15 ); $max = mro_colet_laturi( (string) $this->setare( 'colet' ) );
		if ( $cutii && ! mro_colet_aseaza( $cutii, $cutie ) ) { $cutie = $this->la_punct( $o ) && $max ? $max : array( max( array_column( $cutii, 0 ) ), max( array_column( $cutii, 1 ) ), array_sum( array_column( $cutii, 2 ) ) ); }
		$ramburs = 'ramburs' === mro_fel_plata( $o ) ? max( 0, round( (float) $o->get_total() - (float) $o->get_total_refunded(), 2 ) ) : 0;
		return array( 'colete' => 1, 'kg' => (int) max( 1, ceil( $kg ) ), 'lung' => (int) ceil( $cutie[0] ), 'lat' => (int) ceil( $cutie[1] ), 'inalt' => (int) ceil( min( 200, $cutie[2] ) ), 'ramburs' => $ramburs, 'asigurat' => 0, 'continut' => mb_substr( implode( ', ', $nume ), 0, 200 ), 'nota' => mb_substr( $o->get_customer_note(), 0, 250 ), 'deschide' => ! $this->la_punct( $o ) && $this->setare( 'deschidere' ) ? 1 : 0, 'localitate' => '', 'ghicit' => $fara && ! $cutii ? 1 : 0 );
	}
	public function la_punct( WC_Order $o ): bool { foreach ( $o->get_shipping_methods() as $x ) { if ( 'punct' === $this->fel( (string) $x->get_method_id() ) ) { return true; } } return false; }

	/** Face AWB-ul cu ce ai scris in formular sau, fara el, cu ce ar fi propus. Da motivul pentru care nu s-a putut, sau ''. */
	public function fa_awb( WC_Order $o, array $x = array() ): string {
		if ( mro_local() && ! ( defined( 'MRO_FAN_LOCAL' ) && MRO_FAN_LOCAL ) ) { return 'Magazinul rulează pe calculatorul tău, deci nu face AWB-uri adevărate.'; } if ( ! $this->cont() ) { return 'Lipsesc datele contului FAN Courier din setări.'; }
		$z = "mro_fan_{$o->get_id()}"; if ( ! mro_zavor( $z, 120 ) ) { return 'AWB-ul se face chiar acum. Reîncarcă pagina.'; }
		try { mro_proaspat( $o->get_id() ); $o = wc_get_order( $o->get_id() ); return $o->get_meta( '_mro_awb' ) ? '' : $this->cere_awb( $o, $x + $this->propune( $o ) ); } catch ( MRO_Curier_Eroare $e ) { return $e->getMessage(); } finally { mro_descuie( $z ); }
	}
	private function cere_awb( WC_Order $o, array $x ): string {
		$punct = $this->la_punct( $o ); $fb = $punct ? (array) $o->get_meta( '_mro_fanbox' ) : array(); $a = $o->get_shipping_address_1() ? 'shipping' : 'billing'; $ia = fn( $k ) => trim( (string) $o->{"get_{$a}_$k"}() );
		$tel = preg_replace( '/^(?:\+?40|0040)(?=\d{9}$)/', '0', preg_replace( '/[^\d+]/', '', $o->get_shipping_phone() ?: $o->get_billing_phone() ) ); $om = trim( $ia( 'first_name' ) . ' ' . $ia( 'last_name' ) ) ?: trim( $o->get_formatted_billing_full_name() ); $firma = $ia( 'company' );
		if ( '' === $tel || '' === $om ) { return 'Comanda nu are ' . ( '' === $tel ? 'telefon.' : 'numele celui care primește.' ); } if ( $x['ramburs'] > self::RAMBURS_MAX ) { return 'FAN Courier încasează la livrare cel mult ' . mro_lei( self::RAMBURS_MAX ) . '.'; }
		if ( $punct ) {
			if ( empty( $fb['id'] ) ) { return 'Clientul nu a ales un FANbox. Alege-i unul din caseta „Expediere”.'; } if ( ! preg_match( '/^07\d{8}$/', $tel ) ) { return 'La FANbox e nevoie de un număr de mobil: pe el primește clientul codul sertarului.'; }
			$adresa = array( 'county' => $fb['judet'], 'locality' => $fb['localitate'], 'street' => $fb['adresa'], 'streetNo' => '', 'zipCode' => $fb['cod'] ?? '', 'pickupLocationId' => $fb['id'] ); $x['colete'] = 1;
		} else {
			$jud = $this->judet( $ia( 'state' ) ); $strada = trim( $ia( 'address_1' ) . ' ' . $ia( 'address_2' ) ); if ( 'Bucuresti' === $jud ) { $strada = trim( "$strada, " . remove_accents( $ia( 'city' ) ), ', ' ); } if ( '' === $strada ) { return 'Comanda nu are adresă de livrare.'; }
			list( $loc, $cumva ) = '' !== $x['localitate'] ? array( $x['localitate'], array() ) : $this->localitatea( $jud, $ia( 'city' ) );
			if ( '' === $loc ) { $o->update_meta_data( '_mro_fan_localitati', $cumva ); $o->save(); return "FAN Courier nu are localitatea „{$ia( 'city' )}” în județul $jud. Alege-o din caseta „Expediere”" . ( $cumva ? '; cele mai apropiate: ' . implode( ', ', $cumva ) : '' ) . '.'; }
			$adresa = array( 'county' => $jud, 'locality' => $loc, 'street' => mb_substr( remove_accents( $strada ), 0, 255 ), 'streetNo' => '', 'zipCode' => preg_match( '/^\d{6}$/', $ia( 'postcode' ) ) ? $ia( 'postcode' ) : '' );
		}
		$semn = "Comanda {$o->get_order_number()}"; $optiuni = array_values( array_filter( array( $punct ? 'V' : '', ! $punct && ! empty( $x['deschide'] ) ? 'A' : '', $this->setare( 'epod' ) ? 'X' : '' ) ) );
		$corp = array( 'clientId' => (int) $this->client(), 'shipments' => array( array(
			'info'      => array( 'service' => ( $punct ? 'FANbox' : 'Standard' ), 'bank' => '', 'bankAccount' => '', 'packages' => array( 'parcel' => max( 1, (int) $x['colete'] ), 'envelope' => 0 ), 'weight' => max( 1, (int) ceil( (float) $x['kg'] ) ), 'cod' => round( (float) $x['ramburs'], 2 ), 'declaredValue' => round( (float) $x['asigurat'], 2 ), 'payment' => 'sender', 'refund' => null, 'returnPayment' => null, 'observation' => mb_substr( (string) $x['nota'], 0, 255 ), 'content' => mb_substr( "$semn: {$x['continut']}", 0, 255 ), 'dimensions' => array( 'length' => max( 1, (int) $x['lung'] ), 'height' => max( 1, (int) $x['inalt'] ), 'width' => max( 1, (int) $x['lat'] ) ), 'costCenter' => '', 'options' => $optiuni ),
			'recipient' => array( 'name' => mb_substr( $firma ?: $om, 0, 50 ), 'contactPerson' => mb_substr( $om, 0, 50 ), 'phone' => mb_substr( $tel, 0, 16 ), 'email' => mb_substr( $o->get_billing_email(), 0, 100 ), 'address' => $adresa ),
		) ) );
		if ( $x['ramburs'] > 0 ) { $corp['shipments'][0]['info']['service'] = $punct ? 'FANbox Cont Colector' : 'Cont Colector'; }
		// O incercare ramasa fara raspuns poate sa fi facut AWB-ul: intai il cautam in borderoul zilei, dupa numarul comenzii.
		$r = $o->get_meta( '_mro_fan_nesigur' ) ? $this->regaseste( $semn, (string) $o->get_meta( '_mro_fan_nesigur' ) ) : array();
		if ( ! $r ) {
			try { $j = $this->cere( 'POST', '/intern-awb', array(), $corp ); $r = (array) ( $j['response'][0] ?? array() ); if ( empty( $r['awbNumber'] ) ) { return $this->de_ce( $r ) ?: ( $this->de_ce( $j ) ?: 'FAN Courier nu a dat un număr de AWB.' ); } }
			catch ( MRO_Curier_Refuz $e ) { throw $e; }
			catch ( MRO_Curier_Eroare $e ) {
				if ( $e->cont ) { throw $e; } $azi = current_datetime()->format( 'Y-m-d' );
				try { $r = $this->regaseste( $semn, $azi ); } catch ( MRO_Curier_Eroare $y ) { $o->update_meta_data( '_mro_fan_nesigur', $azi ); $o->save(); return 'FAN Courier nu a răspuns, deci nu știm dacă AWB-ul s-a făcut. Mai încearcă peste câteva minute: întâi îl căutăm la ei, ca să nu iasă două.'; }
				if ( ! $r ) { return 'FAN Courier nu a răspuns, iar AWB-ul nu s-a făcut. Mai încearcă o dată.'; }
			}
		}
		$n = (string) $r['awbNumber']; foreach ( array( '_mro_fan_nesigur', '_mro_fan_localitati', '_mro_colet_problema' ) as $k ) { $o->delete_meta_data( $k ); }
		$o->update_meta_data( '_mro_awb', $n ); $o->update_meta_data( '_mro_curier', 'fan' ); $o->update_meta_data( '_mro_fan', array( 'awb' => $n, 'cost' => round( (float) ( $r['tariff'] ?? 0 ) + (float) ( $r['vat'] ?? 0 ), 2 ), 'ramburs' => (float) $x['ramburs'], 'colete' => max( 1, (int) $x['colete'] ), 'kg' => (int) $x['kg'], 'cutie' => array( (int) $x['lung'], (int) $x['lat'], (int) $x['inalt'] ) ) ); $o->save();
		if ( function_exists( 'mro_jurnal' ) ) { mro_jurnal( 'comanda', $o->get_id(), 'AWB FAN făcut', '', $n ); } return '';
	}
	/** AWB-ul unei comenzi, din borderoul unei zile. Continutul incepe mereu cu „Comanda 123:”. */
	private function regaseste( string $semn, string $zi ): array {
		foreach ( array_unique( array( $zi, current_datetime()->format( 'Y-m-d' ) ) ) as $d ) { for ( $p = 1; $p <= 20; $p++ ) {
			$j = $this->cere( 'GET', '/reports/awb', array( 'clientId' => $this->client(), 'date' => $d, 'perPage' => 100, 'page' => $p ) ); $l = (array) ( $j['data'] ?? array() );
			foreach ( $l as $r ) { if ( str_starts_with( trim( (string) ( $r['info']['content'] ?? '' ) ), "$semn:" ) && ! empty( $r['info']['awbNumber'] ) ) { return array( 'awbNumber' => (string) $r['info']['awbNumber'], 'tariff' => (float) ( $r['info']['cost'] ?? 0 ) ); } } if ( count( $l ) < 100 ) { break; }
		} }
		return array();
	}
	public function sterge_awb( WC_Order $o ): string {
		$n = $this->awb( $o ); if ( '' === $n || ! $o->get_meta( '_mro_fan' ) ) { return ''; } try { $this->cere( 'DELETE', '/awb', array( 'clientId' => $this->client(), 'awb' => $n ) ); } catch ( MRO_Curier_Eroare $e ) { return $e->getMessage(); }
		foreach ( array( '_mro_awb', '_mro_curier', '_mro_fan', '_mro_colet' ) as $k ) { $o->delete_meta_data( $k ); } $o->save(); if ( function_exists( 'mro_jurnal' ) ) { mro_jurnal( 'comanda', $o->get_id(), 'AWB FAN șters', $n ); } return '';
	}
	/** Etichetele, intr-un singur PDF. */
	public function eticheta( array $awb ): string { $r = $this->cere( 'GET', '/awb/label', array( 'clientId' => $this->client(), 'awbs' => array_values( $awb ), 'pdf' => 1, 'language' => 'ro' ) + ( $this->setare( 'epod' ) ? array( 'format' => 'A6' ) : array() ) ); if ( ! is_string( $r ) ) { throw new MRO_Curier_Refuz( $this->de_ce( $r ) ?: 'FAN Courier nu a trimis etichetele.' ); } return $r; }

	/** Orele in care poate veni curierul, din setari: [de la, pana la]. Ei cer cel putin doua ore. */
	private function orele(): array { preg_match_all( '/\d+/', (string) $this->setare( 'ridicare' ), $m ); $a = min( 21, max( 7, (int) ( $m[0][0] ?? 14 ) ) ); return array( $a, min( 23, max( $a + 2, (int) ( $m[0][1] ?? 18 ) ) ) ); }
	/** Cheama curierul dupa coletele comenzilor alese: [mesaj, reusit]. Un AWB singur nu aduce pe nimeni la usa. */
	public function cheama( array $comenzi ): array {
		$l = array_filter( $comenzi, fn( $o ) => '' !== $this->awb( $o ) ); if ( ! $l ) { return array( 'Niciuna dintre comenzile alese nu are AWB FAN. Fă-le întâi AWB-urile.', false ); } if ( mro_local() && ! ( defined( 'MRO_FAN_LOCAL' ) && MRO_FAN_LOCAL ) ) { return array( 'Magazinul rulează pe calculatorul tău, deci nu cheamă curierul.', false ); }
		list( $de, $pana ) = $this->orele(); $n = 0; $kg = 0; $mare = array( 1, 1, 1 ); foreach ( $l as $o ) { $f = (array) $o->get_meta( '_mro_fan' ); $n += max( 1, (int) ( $f['colete'] ?? 1 ) ); $kg += max( 1, (int) ( $f['kg'] ?? 1 ) ); $c = (array) ( $f['cutie'] ?? array() ); if ( 3 === count( $c ) && array_product( $c ) > array_product( $mare ) ) { $mare = $c; } }
		$zi = current_datetime(); if ( ! mro_zi_lucratoare( $zi ) || (int) $zi->format( 'G' ) >= $pana - 2 ) { $zi = mro_adauga_zile_lucratoare( $zi, 1 ); } elseif ( (int) $zi->format( 'G' ) >= $de ) { $de = (int) $zi->format( 'G' ) + 1; $pana = max( $pana, $de + 2 ); }
		$h = fn( int $x ) => sprintf( '%02d:00', $x );
		try { $this->cere( 'POST', '/order', array(), array( 'info' => array( 'awbNumber' => null, 'packages' => array( 'parcel' => $n, 'envelope' => 0 ), 'weight' => $kg, 'dimensions' => array( 'width' => $mare[1], 'length' => $mare[0], 'height' => $mare[2] ), 'orderType' => 'Standard', 'pickupDate' => $zi->format( 'Y-m-d' ), 'pickupHours' => array( 'first' => $h( $de ), 'second' => $h( $pana ) ), 'observations' => '' ), 'clientId' => (int) $this->client() ) ); }
		catch ( MRO_Curier_Eroare $e ) { return array( $e->getMessage(), false ); } return array( 'Am chemat curierul FAN ' . wp_date( 'l, j F', $zi->getTimestamp() ) . ", între {$h( $de )} și {$h( $pana )}, la " . mro_cate( $n, 'colet', 'colete' ) . '.', true );
	}

	/* --- Unde e coletul --- */

	public function intreaba( array $l ): array {
		$v = $this->vesti( $l ); $r = array(); $inapoi = array(); foreach ( $l as $id => $awb ) { if ( isset( $v[ $awb ] ) ) { $r[ $id ] = $v[ $awb ]; if ( 'retur' === $v[ $awb ]['etapa'] && $v[ $awb ]['retur'] ) { $inapoi[ $id ] = $v[ $awb ]['retur']; } } }
		// Coletul refuzat se intoarce cu alt AWB: cand acela e livrat, produsele sunt din nou la magazin.
		if ( $inapoi ) { $w = $this->vesti( $inapoi ); foreach ( $inapoi as $id => $awb ) { if ( 'livrat' === ( $w[ $awb ]['etapa'] ?? '' ) ) { $r[ $id ] = array( 'etapa' => 'returnat', 'text' => 'Coletul s-a întors la expeditor' ) + $w[ $awb ]; } } }
		return array_filter( $r, fn( $x ) => '' !== $x['etapa'] );
	}
	/** [AWB => ultima veste]. Un numar scris gresit poate face sa fie refuzata toata lista: atunci se intreaba unul cate unul, iar el ramane fara veste. */
	private function vesti( array $awb ): array {
		try { return $this->cere_vesti( $awb ); } catch ( MRO_Curier_Refuz $e ) {
			if ( count( $awb ) < 2 ) { return array(); } $r = array(); $rele = 0; foreach ( $awb as $a ) { try { $r += $this->cere_vesti( array( $a ) ); $rele = -100; } catch ( MRO_Curier_Refuz $x ) { if ( ++$rele > 2 ) { throw $e; } } } return $r;
		}
	}
	private function cere_vesti( array $awb ): array {
		$et = array(); foreach ( self::ETAPE as $e => $k ) { $et += array_fill_keys( $k, $e ); } $r = array(); $j = $this->cere( 'GET', '/reports/awb/tracking', array( 'clientId' => $this->client(), 'awb' => array_values( array_unique( $awb ) ), 'language' => 'ro' ) );
		foreach ( (array) ( $j['data'] ?? array() ) as $x ) {
			$l = array(); foreach ( (array) ( $x['events'] ?? array() ) as $e ) { $k = strtoupper( trim( (string) ( $e['id'] ?? '' ) ) ); $l[] = array( 'cod' => $k, 'etapa' => $et[ $k ] ?? '', 'text' => mro_text_scurt( sanitize_text_field( (string) ( $e['name'] ?? '' ) ) ), 'cand' => $this->ora( (string) ( $e['date'] ?? '' ) ) ); }
			$r[ (string) ( $x['awbNumber'] ?? '' ) ] = mro_colet_din_istoric( $l ) + array( 'retur' => (string) ( $x['returnAwbNumber'] ?? '' ) );
		}
		return $r;
	}
	private function ora( string $d ): int { try { return '' === $d ? 0 : ( new DateTimeImmutable( $d, new DateTimeZone( 'Europe/Bucharest' ) ) )->getTimestamp(); } catch ( Throwable $e ) { return 0; } }

	/* --- FANbox-urile --- */

	/** Lista de FANbox-uri, adusa o data pe zi. Se pastreaza cea veche cand serverul lor nu raspunde. */
	public function adu_puncte(): int {
		$l = array(); foreach ( (array) ( $this->cere( 'GET', '/reports/pickup-points', array( 'type' => 'fanbox' ) )['data'] ?? array() ) as $x ) {
			$a = (array) ( $x['address'] ?? array() ); $t = fn( $v ) => mb_substr( sanitize_text_field( (string) $v ), 0, 160 ); if ( empty( $x['id'] ) || empty( $x['name'] ) || empty( $a['county'] ) ) { continue; }
			$l[ $t( $x['id'] ) ] = array( $t( preg_replace( '/^FANbox\s+/i', '', (string) $x['name'] ) ), $t( $a['county'] ), $t( $a['locality'] ?? '' ), trim( $t( $a['street'] ?? '' ) . ' ' . $t( $a['streetNo'] ?? '' ) ), $t( ( $a['reference'] ?? '' ) ?: ( $x['description'] ?? '' ) ), $t( $a['zipCode'] ?? '' ) );
		}
		if ( $l ) { update_option( 'mro_fan_puncte', array( 'cand' => time(), 'l' => $l ), false ); } return count( $l );
	}
	/** [id => [nume, judet, localitate, adresa, reper, cod postal]] */
	public function puncte(): array { return (array) ( ( (array) get_option( 'mro_fan_puncte', array() ) )['l'] ?? array() ); }
	public function puncte_judet( string $cod ): array { $j = $this->simplu( $this->judet( $cod ) ); return array_filter( $this->puncte(), fn( $x ) => $this->simplu( $x[1] ) === $j || 'B' === $cod && str_starts_with( $this->simplu( $x[1] ), 'bucure' ) ); }
	/** Un FANbox, cum se scrie in comanda; gol daca nu mai e in lista. */
	public function punct_dupa_id( string $id ): array { $x = $this->puncte()[ $id ] ?? null; return $x ? array( 'id' => $id, 'nume' => "FANbox $x[0]", 'judet' => $x[1], 'localitate' => $x[2], 'adresa' => $x[3], 'cod' => $x[5] ) : array(); }
	public function punct( WC_Order $o ): string { $p = $o->get_meta( '_mro_fanbox' ); return is_array( $p ) && ! empty( $p['nume'] ) ? implode( ', ', array_filter( array( $p['nume'], $p['adresa'] ?? '', $p['localitate'] ?? '' ) ) ) : ''; }
	/** Cele din judetul dat; cel ales deja ramane in lista si daca e in alt judet. */
	public function optiuni_punct( WC_Order $o, string $judet ): ?array {
		$r = array(); foreach ( $this->puncte_judet( $judet ) as $id => $x ) { $r[ $id ] = "$x[2]: $x[0]" . ( $x[3] ? ", $x[3]" : '' ); } asort( $r ); $p = (array) $o->get_meta( '_mro_fanbox' ); return empty( $p['id'] ) || isset( $r[ $p['id'] ] ) ? $r : array( $p['id'] => "{$p['localitate']}: " . preg_replace( '/^FANbox /', '', $p['nume'] ) ) + $r;
	}
	public function pune_punct( WC_Order $o, string $id ): bool { $p = $this->punct_dupa_id( $id ); if ( $p ) { $o->update_meta_data( '_mro_fanbox', $p ); } return $p || $id === ( ( (array) $o->get_meta( '_mro_fanbox' ) )['id'] ?? '' ); }

	protected function cont_probleme(): array {
		$l = array_filter( $this->in_zone(), fn( $x ) => 'punct' === $this->fel( (string) $x[1]->id ) && $this->pret( (string) $x[1]->id, (int) $x[1]->instance_id ) > 0 ); $v = (int) ( ( (array) get_option( 'mro_fan_puncte', array() ) )['cand'] ?? 0 );
		return array( $l && ! $v ? 'Lista de FANbox-uri nu a venit încă, deci livrarea la FANbox nu apare la comandă.' : '', $l && $v && $v < time() - 7 * DAY_IN_SECONDS ? 'Lista de FANbox-uri e veche, din ' . wp_date( 'j F', $v ) . '.' : '' );
	}
}
