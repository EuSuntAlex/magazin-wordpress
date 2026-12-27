<?php
/**
 * AWB-ul comenzilor de pe eMAG. Se cere de la eMAG, cu contractul lor sau cu contul de curier legat in contul de vanzator, fiindca altfel comanda nu are urmarire la
 * client. eMAG trece comanda ca finalizata in clipa in care face AWB-ul; aici ea ramane „În procesare” pana o ia curierul, ca la ceilalti curieri. Numele starilor
 * unui colet nu sunt in documentatia lor (dau ca exemplu doar „DLV, Delivered”), deci se recunosc dupa cuvinte; una neinteleasa nu schimba nimic si se vede in Verificare.
 */
defined( 'ABSPATH' ) || exit;
if ( class_exists( 'MRO_Emag_Curier', false ) ) { return; }

/** Etapa unui colet, dupa ce scrie eMAG despre el. Ordinea conteaza: „nelivrat” contine „livrat”, iar „refuzat” poate sta langa „livrare”. */
function mro_emag_etapa( string $cod, string $text ): string {
	$t = ' ' . strtolower( remove_accents( $text ) ) . ' ';
	foreach ( array(
		'anulat' => '/\banula|\bcancel/', 'returnat' => '/returnat (la|catre) (expeditor|vanzator)|livrat (la|catre) (expeditor|vanzator)|returned to (sender|seller)|delivered to (sender|seller)/', 'retur' => '/\bretur|\breturn/', 'refuzat' => '/\brefuz|\brefus|nerevendicat|not claimed|unclaimed/',
		'adresa' => '/adresa (gresita|incompleta|incorecta)|(wrong|bad|incorrect|incomplete) address/', 'esuat' => '/\bnelivrat|esuat|nereusit|\bfail|not delivered|undelivered|not found|not home|absent/', 'punct' => '/easybox|locker|fanbox|punct de ridicare|pick-?up point|ready for pick|asteapta ridicarea/',
		'livrare' => '/(in curs|in proces) de livrare|\bin livrare|out for delivery|la livrare|with courier|in delivery/', 'livrat' => '/\blivrat|\bdelivered/', 'drum' => '/ridicat|preluat|picked|collected|tranzit|transit|depozit|warehouse|\bhub\b|sortat|sorted|expediat|shipped|in drum|on (the|its) way/', 'inregistrat' => '/inregistrat|registered|generat|created|\bnou|\bnew\b/',
	) as $e => $r ) { if ( preg_match( $r, $t ) ) { return 'punct' === $e && preg_match( '/(ridicat|colectat) (de|din)|picked up by|collected by/', $t ) ? 'livrat' : $e; } }
	return 'DLV' === strtoupper( $cod ) ? 'livrat' : '';
}

final class MRO_Emag_Curier extends MRO_Curier {
	use MRO_Curier_Texte;
	public string $cheie = 'emag'; public string $nume = 'eMAG'; public bool $awb_singur = true;
	/** Ultimul AWB nu s-a facut fiindca eMAG nu raspunde sau nu ne primeste: la celelalte comenzi alese ar fi la fel. */
	public bool $cazut = false;
	/** Livrarea a ales-o clientul pe eMAG: in cosul magazinului nu apare. */
	public function e(): bool { return false; }
	public function fel( string $l ): string { return array( 'mro_emag' => 'acasa', 'mro_emag_punct' => 'punct' )[ strtok( $l, ':' ) ] ?? ''; }
	public function metoda( string $fel ): string { return ''; }
	public function cont(): bool { return mro_emag_pornit(); }
	public function cont_url(): string { return 'admin.php?page=mro-emag'; }
	public function verifica( array $r ): array { return $this->verifica_texte( $r ); }
	/** Ce ai scris tu in setari trece inaintea cuvintelor de mai sus. */
	public function etapa( string $t, string $cod = '' ): string { return $this->ale_tale()[ $this->simplu( $t ) ] ?? mro_emag_etapa( $cod, $t ); }
	public function awb( WC_Order $o ): string { return 'emag' === $o->get_meta( '_mro_curier' ) ? (string) $o->get_meta( '_mro_awb' ) : ''; }
	public function facut( WC_Order $o ): bool { $f = $o->get_meta( '_mro_emag_awb' ); return is_array( $f ) && '' !== $this->awb( $o ) && $f['awb'] === $this->awb( $o ); }
	public function la_punct( WC_Order $o ): bool { foreach ( $o->get_shipping_methods() as $x ) { if ( 'punct' === $this->fel( (string) $x->get_method_id() ) ) { return true; } } return false; }
	public function expediere( WC_Order $o ): void { mro_emag_expediere( $this, $o ); }

	/** Ce scrie in formular cat timp nu l-ai schimbat tu. */
	public function propune( WC_Order $o ): array {
		$kg = 0.0; foreach ( $o->get_items() as $i ) { $p = $i->get_product(); $q = (int) $i->get_quantity() + (int) $o->get_qty_refunded_for_item( $i->get_id() ); if ( $p && $q > 0 ) { $kg += $q * (float) wc_get_weight( (float) $p->get_weight(), 'kg' ); } }
		return array( 'colete' => 1, 'kg' => (int) max( 1, ceil( $kg ) ), 'asigurat' => 0, 'cont' => (string) mro_set( 'emag', 'cont_curier' ), 'nota' => mb_substr( $o->get_customer_note(), 0, 255 ), 'mare' => 0, 'deschide' => mro_set( 'emag', 'deschidere' ) ? 1 : 0, 'duc' => 0 );
	}

	/** Cere AWB-ul de la eMAG, cu ce ai scris in formular sau cu ce ar fi propus. Da motivul pentru care nu s-a putut, sau ''. */
	public function fa_awb( WC_Order $o, array $x = array() ): string {
		if ( ! mro_emag_pornit() ) { return 'Legătura cu ' . MRO_Emag::nume() . ' nu merge acum, deci AWB-ul nu se poate face.'; } $z = "mro_emag_awb_{$o->get_id()}"; if ( ! mro_zavor( $z, 120 ) ) { return 'AWB-ul se face chiar acum. Reîncarcă pagina.'; }
		$this->cazut = false; $t = ''; try {
			$e = MRO_Emag::incearca( "AWB la comanda {$o->get_id()}", function () use ( &$t, $o, $x ) { mro_proaspat( $o->get_id() ); $o = mro_emag_a_noastra( $o->get_id() ); $t = ! $o ? 'Comanda nu e în contul de vânzător conectat acum.' : ( $o->get_meta( '_mro_awb' ) ? '' : $this->cere_awb( $o, $x + $this->propune( $o ) ) ); } );
			return '' === $e ? $t : "S-a oprit la o eroare din magazin: $e. Mai încearcă o dată: dacă AWB-ul s-a făcut totuși, îți spunem.";
		} catch ( MRO_Curier_Eroare $e ) { $this->cazut = ! $e instanceof MRO_Curier_Refuz; return $e->getMessage(); } finally { mro_descuie( $z ); }
	}
	private function cere_awb( WC_Order $o, array $x ): string {
		$n = MRO_Emag::nume(); $nr = (int) $o->get_meta( '_mro_emag_id' ); $c = mro_emag_comanda_lor( $nr ); if ( ! $c ) { return "Comanda $nr nu mai e în contul de pe $n."; } if ( 1 === (int) $c['status'] ) { MRO_Emag::confirma( $nr ); $c = mro_emag_comanda_lor( $nr ) ?: $c; }
		mro_emag_aplica( $o, mro_emag_forma( $c ) ); $o = wc_get_order( $o->get_id() ); if ( in_array( (int) $c['status'], array( 0, 5 ), true ) ) { return "Comanda e anulată pe $n, deci nu i se mai face AWB."; } // clientul o putea anula intre timp
		if ( $o->get_meta( '_mro_emag_awb_nesigur' ) ) { // o cerere ramasa fara raspuns: finalizata acolo inseamna ca AWB-ul s-a facut
			if ( 4 === (int) $c['status'] ) { return "AWB-ul există deja pe $n: cererea dinainte a ajuns, dar răspunsul ei nu. Ia numărul din contul de vânzător și scrie-l mai jos, la „Trimiți cu alt curier?”, cu curierul eMAG."; } $o->delete_meta_data( '_mro_emag_awb_nesigur' );
		}
		$f = mro_emag_forma( $c ); if ( 'ramburs' !== $f['plata'] && ! $f['platit'] ) { return "Plata nu e confirmată încă de $n. Cât timp nu o confirmă, nu trimite produsele."; }
		$cere = $c['enforced_vendor_courier_accounts'] ?? null; if ( array() === $cere ) { return "La comanda asta $n nu lasă AWB-ul să se facă prin ei. Fă-l la curierul tău și scrie numărul mai jos."; }
		$cl = (array) ( $c['customer'] ?? array() ); $ia = fn( string $k, int $m = 255 ) => mro_text_scurt( (string) ( $cl[ $k ] ?? '' ), $m ); $tel = fn( string $t ) => ( str_starts_with( trim( $t ), '+' ) ? '+' : '' ) . preg_replace( '/\D/', '', $t );
		$adr = MRO_Emag::cont()['adrese'] ?? array(); $id = (string) mro_set( 'emag', 'adresa_ridicare' ); if ( ! isset( $adr[ $id ] ) ) { $prime = array_filter( $adr, fn( $a ) => $a['prima'] ); $id = (string) ( array_key_first( $prime ?: $adr ) ?? '' ); }
		if ( '' === $id ) { return 'Contul de vânzător nu are o adresă de ridicare. Adaug-o acolo, apoi intră în Magazin > ' . $n . ' și apasă „Citește comenzile și trimite acum”.'; } $a = $adr[ $id ]; $firma = mro_firma( 'denumire' ); $eu = $tel( mro_firma( 'telefon' ) );
		if ( ! preg_match( '/^\+?\d{8,11}$/', $eu ) ) { return 'Lipsește telefonul firmei, pe care îl cere curierul. Scrie-l în Magazin > Funcții > Datele firmei.'; }
		$om = $ia( 'shipping_contact' ) ?: ( $ia( 'name' ) ?: $o->get_formatted_billing_full_name() ); $punct = $f['punct']; $ramburs = 'ramburs' === $f['plata'] ? ( (float) ( $c['cashed_cod'] ?? 0 ) > 0 ? (float) $c['cashed_cod'] : (float) $o->get_total() - (float) $o->get_total_refunded() ) : 0.0;
		$d = array(
			'order_id' => $nr, 'is_oversize' => empty( $x['mare'] ) ? 0 : 1, 'envelope_number' => 0, 'parcel_number' => max( 1, (int) $x['colete'] ), 'weight' => max( 1, (float) $x['kg'] ), 'insured_value' => max( 0, (float) $x['asigurat'] ), 'cod' => round( max( 0, $ramburs ), 2 ), 'observation' => mro_text_scurt( (string) $x['nota'], 255 ),
			'sender' => array( 'address_id' => $id, 'name' => $firma, 'contact' => $firma, 'phone1' => $eu, 'phone2' => '', 'legal_entity' => 1, 'locality_id' => (int) $a['loc'], 'street' => $a['strada'], 'zipcode' => $a['cod'] ),
			'receiver' => array( 'name' => mb_strlen( $om ) < 3 ? str_pad( $om, 3, '.' ) : $om, 'contact' => $om, 'phone1' => $tel( $ia( 'shipping_phone' ) ?: $ia( 'phone_1' ) ), 'phone2' => $tel( $ia( 'phone_2' ) ), 'legal_entity' => $f['firma'] ? 1 : 0, 'locality_id' => (int) ( $cl['shipping_locality_id'] ?? 0 ), 'street' => $ia( 'shipping_street' ), 'zipcode' => $ia( 'shipping_postal_code' ) ),
		);
		if ( $punct ) { $d['locker_id'] = $punct[0]; } else { $cont = (int) $x['cont']; if ( is_array( $cere ) && ! in_array( $cont, array_map( 'intval', $cere ), true ) ) { $cont = (int) reset( $cere ); } if ( $cont ) { $d['courier_account_id'] = $cont; } } // la un dulap, curierul il alege eMAG
		if ( ! empty( $x['deschide'] ) ) { $d['unboxing'] = 1; } if ( ! empty( $x['duc'] ) ) { $d['dropoff_locker'] = 1; }
		if ( ! $d['receiver']['locality_id'] ) { return "Pe $n comanda nu are localitatea clientului. Fă AWB-ul din contul de vânzător și scrie numărul mai jos."; }
		// Semnul se pune inainte de cerere: daca serverul se opreste la mijloc, data viitoare intrebam intai la ei, ca sa nu iasa doua AWB-uri.
		$o->update_meta_data( '_mro_emag_awb_nesigur', time() ); $o->save(); $nu_s_a_facut = function () use ( $o ) { $o->delete_meta_data( '_mro_emag_awb_nesigur' ); $o->save(); };
		try { $r = MRO_Emag::trimite( 'awb/save', $d ); } catch ( MRO_Curier_Refuz $e ) { $nu_s_a_facut(); throw $e; } catch ( MRO_Curier_Eroare $e ) {
			if ( $e->cont ) { $nu_s_a_facut(); throw $e; } $this->cazut = true; // poate s-a facut: comanda finalizata acolo ne spune
			try { $c = mro_emag_comanda_lor( $nr ); } catch ( MRO_Curier_Eroare $y ) { return "$n nu a răspuns, deci nu știm dacă AWB-ul s-a făcut. Mai încearcă peste câteva minute: întâi verificăm la ei, ca să nu iasă două."; }
			if ( 4 === (int) ( $c['status'] ?? 0 ) ) { return "$n nu a răspuns la timp, deci nu știm numărul AWB-ului, dar pare făcut. Ia-l din contul de vânzător și scrie-l mai jos, la „Trimiți cu alt curier?”, cu curierul eMAG."; } $nu_s_a_facut(); return "$n nu a răspuns, iar AWB-ul nu s-a făcut. Mai încearcă o dată.";
		}
		$r = isset( $r['awb'] ) || isset( $r['reservation_id'] ) ? $r : (array) ( $r[0] ?? array() ); $l = $this->numerele( $r ); if ( ! $l && ! empty( $r['reservation_id'] ) ) { $r = $this->citeste( array( 'reservation_id' => (int) $r['reservation_id'] ), $nr ) + $r; $l = $this->numerele( $r ); }
		if ( ! $l ) { return "$n a primit cererea, dar nu a dat încă numărul AWB-ului. Ia-l din contul de vânzător și scrie-l mai jos, la „Trimiți cu alt curier?”, cu curierul eMAG."; }
		$awb = (string) reset( $l ); $curier = mro_text_scurt( (string) ( is_array( $r['courier'] ?? null ) ? $r['courier']['courier_name'] ?? '' : $r['courier_name'] ?? '' ), 60 ) ?: ( (string) ( MRO_Emag::cont()['curieri'][ (int) ( $d['courier_account_id'] ?? 0 ) ][1] ?? '' ) );
		foreach ( array( '_mro_emag_awb_nesigur', '_mro_colet_problema' ) as $k ) { $o->delete_meta_data( $k ); } $o->update_meta_data( '_mro_awb', $awb ); $o->update_meta_data( '_mro_curier', 'emag' ); $o->update_meta_data( '_mro_emag_awb', array( 'awb' => $awb, 'ids' => array_keys( $l ), 'curier' => $curier, 'ramburs' => $d['cod'], 'colete' => $d['parcel_number'] ) ); $o->save();
		if ( function_exists( 'mro_jurnal' ) ) { mro_jurnal( 'comanda', $o->get_id(), 'AWB eMAG făcut', '', $awb ); } return '';
	}
	/** [emag_id => numarul], cate unul de fiecare colet. */
	private function numerele( array $r ): array { $l = array(); foreach ( (array) ( $r['awb'] ?? array() ) as $x ) { if ( is_array( $x ) && ! empty( $x['awb_number'] ) && ! empty( $x['emag_id'] ) ) { $l[ (int) $x['emag_id'] ] = mro_text_scurt( (string) $x['awb_number'], 60 ); } } return $l; }
	/**
	 * AWB-ul cerut, al comenzii $nr de pe eMAG, cu numerele interne $ids. Cand eMAG nu tine cont de ce am cerut, raspunde cu toate AWB-urile contului: atunci conteaza
	 * numai cel care se potriveste, ca o comanda sa nu ia starea coletului altcuiva.
	 */
	private function citeste( array $f, int $nr, array $ids = array() ): array {
		$l = MRO_Emag::citeste( 'awb/read', $f ); $l = isset( $l['status'] ) || isset( $l['awb'] ) ? array( $l ) : array_values( array_filter( $l, 'is_array' ) );
		foreach ( $l as $x ) { if ( array_intersect( $ids, array_keys( $this->numerele( $x ) ) ) ) { return $x; } } if ( ! $ids ) { foreach ( $l as $x ) { if ( $nr === (int) ( $x['order_id'] ?? 0 ) ) { return $x; } } }
		return 1 === count( $l ) && ( isset( $l[0]['order_id'] ) ? $nr === (int) $l[0]['order_id'] : ! $ids || ! $this->numerele( $l[0] ) ) ? $l[0] : array(); // unul singur, fara nimic care sa il contrazica
	}

	/** AWB-ul l-ai anulat in contul de vanzator: magazinul il uita si poti face altul. */
	public function uita( WC_Order $o ): void { $n = $this->awb( $o ); foreach ( array( '_mro_awb', '_mro_curier', '_mro_emag_awb', '_mro_emag_awb_nesigur', '_mro_colet', '_mro_colet_problema' ) as $k ) { $o->delete_meta_data( $k ); } $o->save(); $o->add_order_note( "AWB eMAG scos din comandă: $n" ); if ( function_exists( 'mro_jurnal' ) ) { mro_jurnal( 'comanda', $o->get_id(), 'AWB eMAG scos', $n ); } }

	/** Cate o cerere de fiecare colet. Un AWB luat din contul lor si scris de mana nu are numarul intern cerut de eMAG, deci despre el nu aflam nimic; la fel despre unul pe care nu il mai au. */
	public function intreaba( array $l ): array {
		$r = array(); $nr = mro_meta_comenzi( '_mro_emag_id', array_keys( $l ) ); foreach ( mro_meta_comenzi( '_mro_emag_awb', array_keys( $l ) ) as $id => $f ) {
			if ( ! is_array( $f ) || $l[ $id ] !== ( $f['awb'] ?? '' ) || empty( $f['ids'] ) ) { continue; } try { $x = $this->citeste( array( 'emag_id' => (int) reset( $f['ids'] ) ), (int) ( $nr[ $id ] ?? 0 ), $f['ids'] ); } catch ( MRO_Curier_Refuz $e ) { continue; } $s = (array) ( $x['status'] ?? array() ); $s = isset( $s[0] ) && is_array( $s[0] ) ? (array) end( $s ) : $s; $cod = mro_text_scurt( (string) ( $s['code'] ?? '' ), 40 ); $nume = mro_text_scurt( (string) ( $s['name'] ?? '' ), 120 ); $text = mro_text_scurt( (string) ( $s['description'] ?? '' ), 200 ); if ( '' === "$cod$nume$text" ) { continue; }
			$t = $nume && $text && $nume !== $text ? "$nume: $text" : ( $text ?: ( $nume ?: $cod ) );
			$e = $this->etapa( $t, $cod ); if ( '' === $e ) { $this->necunoscut( $t ); } $r[ $id ] = array( 'cod' => $cod ?: $nume, 'etapa' => '' === $e || '-' === $e ? '' : $this->dupa( (int) $id, $e ), 'text' => $t, 'cand' => 0 );
		} return $r;
	}
}

/** Formularul din „Expediere” sau, dupa ce exista AWB-ul, eticheta. Campurile pleaca odata cu salvarea comenzii. */
function mro_emag_expediere( MRO_Emag_Curier $c, WC_Order $o ): void {
	$n = $c->awb( $o ); $f = (array) ( $o->get_meta( '_mro_emag_awb' ) ?: array() );
	if ( '' !== $n ) {
		echo '<p class="mro-exp">AWB eMAG <strong>' . esc_html( $n ) . '</strong>' . ( ! empty( $f['curier'] ) ? ', cu ' . esc_html( $f['curier'] ) : '' ) . '.' . ( $c->facut( $o ) ? '<br><a class="button" target="_blank" rel="noopener" href="' . esc_url( mro_emag_eticheta_url( array( $o->get_id() ) ) ) . '">Printează eticheta</a>' : ' Eticheta o iei din contul de vânzător.' ) . ' <button type="submit" class="button-link mro-exp__sterge" name="mro_emag_awb_ce" value="uita">L-am anulat pe eMAG</button></p>'; return;
	}
	if ( ! $o->has_status( array( 'processing', 'on-hold', 'expediata' ) ) ) { return; } $x = $c->propune( $o ); $punct = $c->la_punct( $o ); $camp = fn( string $k, string $t, string $u = '', string $w = '70px' ) => '<label>' . esc_html( $t ) . ' <span><input type="text" inputmode="decimal" name="mro_emag_awb[' . $k . ']" value="' . esc_attr( str_replace( '.', ',', (string) $x[ $k ] ) ) . '" style="width:' . $w . '" autocomplete="off">' . ( $u ? " $u" : '' ) . '</span></label>';
	echo '<div class="mro-exp mro-exp--forma"><p>' . esc_html( mro_e_ramburs( $o ) ? 'Curierul încasează ' . mro_lei( (float) $o->get_total() - (float) $o->get_total_refunded() ) . ' la livrare, pentru eMAG.' : 'E plătită, deci curierul nu încasează nimic.' ) . '</p>' . $camp( 'colete', 'Colete' ) . $camp( 'kg', 'Greutate', 'kg' ) . $camp( 'asigurat', 'Asigurat la', 'lei', '90px' ); // phpcs:ignore
	$conturi = $punct ? array() : (array) ( MRO_Emag::cont()['curieri'] ?? array() ); if ( $conturi ) { echo '<label class="lat">Contul de curier<span><select name="mro_emag_awb[cont]"><option value="">Cel ales de eMAG</option>'; foreach ( $conturi as $id => $t ) { echo '<option value="' . (int) $id . '"' . selected( (string) $x['cont'], (string) $id, false ) . '>' . esc_html( $t[0] . ( $t[1] && ! str_contains( $t[0], $t[1] ) ? " ({$t[1]})" : '' ) ) . '</option>'; } echo '</select></span></label>'; }
	echo '<label class="lat">Observații pentru curier<span><input type="text" name="mro_emag_awb[nota]" value="' . esc_attr( $x['nota'] ) . '" maxlength="255"></span></label>'; foreach ( array( 'mare' => 'Colet mare, peste dimensiunile obișnuite', 'duc' => 'Îl duc eu la un easybox, fără să vină curierul' ) + ( $punct ? array() : array( 'deschide' => 'Clientul poate deschide coletul înainte să plătească' ) ) as $k => $t ) { echo '<label class="lat bifa"><input type="checkbox" name="mro_emag_awb[' . esc_attr( $k ) . ']" value="1"' . checked( (bool) $x[ $k ], true, false ) . '> ' . esc_html( $t ) . '</label>'; }
	echo '<p><button type="submit" class="button button-primary" name="mro_emag_awb_ce" value="fa">Generează AWB</button></p></div>';
}
/** Fara wp_nonce_url: aceea da adresa pregatita pentru HTML, iar aici se foloseste si la redirectionare. */
function mro_emag_eticheta_url( array $ids ): string { return add_query_arg( array( 'action' => 'mro_emag_eticheta', 'ids' => implode( ',', array_map( 'absint', $ids ) ), '_wpnonce' => wp_create_nonce( 'mro_emag_eticheta' ) ), admin_url( 'admin-post.php' ) ); }
/** Etichetele comenzilor alese. Una singura se deschide ca PDF; mai multe vin intr-o arhiva, fiindca eMAG le da pe rand. */
function mro_emag_etichete(): void {
	check_admin_referer( 'mro_emag_eticheta' ); if ( ! current_user_can( 'edit_shop_orders' ) ) { wp_die( 'Nu ai acces.', '', array( 'response' => 403 ) ); } $l = array(); $h = in_array( mro_set( 'emag', 'hartie' ), array( 'A4', 'A5', 'A6' ), true ) ? mro_set( 'emag', 'hartie' ) : 'A4';
	foreach ( array_slice( explode( ',', mro_cere( 'ids' ) ), 0, 100 ) as $id ) { $o = wc_get_order( absint( $id ) ); $f = $o instanceof WC_Order ? $o->get_meta( '_mro_emag_awb' ) : null; foreach ( is_array( $f ) && $f['awb'] === $o->get_meta( '_mro_awb' ) ? $f['ids'] : array() as $e ) { $l[ (int) $e ] = $f['awb']; } } if ( ! $l ) { wp_die( 'Niciuna dintre comenzile alese nu are AWB făcut prin eMAG de aici.' ); }
	wc_set_time_limit( 300 ); try { $p = array(); foreach ( $l as $e => $n ) { $p[ $e ] = MRO_Emag::eticheta( $e, $h ); } } catch ( MRO_Curier_Eroare $e ) { wp_die( esc_html( "Eticheta la AWB $n nu s-a putut lua. {$e->getMessage()}" . ( count( $l ) > 1 ? ' Printează-le pe celelalte fără comanda asta.' : '' ) ) ); } $p = array_unique( $p ); nocache_headers();
	if ( 1 === count( $p ) ) { $d = reset( $p ); header( 'Content-Type: application/pdf' ); header( 'Content-Disposition: inline; filename="eticheta-emag.pdf"' ); header( 'Content-Length: ' . strlen( $d ) ); echo $d; exit; } // phpcs:ignore
	$f = wp_tempnam( 'etichete' ); $z = new ZipArchive(); if ( true !== $z->open( $f, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) { wp_die( 'Arhiva cu etichete nu s-a putut face. Printează-le pe rând, din comenzi.' ); } $i = 0; foreach ( $p as $e => $d ) { $z->addFromString( sprintf( '%02d-%s.pdf', ++$i, sanitize_file_name( $l[ $e ] ) ), $d ); } $z->close();
	header( 'Content-Type: application/zip' ); header( 'Content-Disposition: attachment; filename="etichete-emag.zip"' ); header( 'Content-Length: ' . filesize( $f ) ); readfile( $f ); wp_delete_file( $f ); exit; // phpcs:ignore
}
/** Linkul AWB-ului duce la curierul adevarat, pe care eMAG il alege la fiecare comanda. */
function mro_emag_colet_link(): void {
	if ( ! current_user_can( 'edit_shop_orders' ) ) { wp_die( 'Nu ai acces.', '', array( 'response' => 403 ) ); } $n = mro_cere( 'awb' ); $o = '' === $n ? null : ( wc_get_orders( array( 'limit' => 1, 'type' => 'shop_order', 'meta_query' => array( array( 'key' => '_mro_awb', 'value' => $n ), array( 'key' => '_mro_curier', 'value' => 'emag' ) ) ) )[0] ?? null ); $c = $o ? strtolower( (string) ( ( (array) ( $o->get_meta( '_mro_emag_awb' ) ?: array() ) )['curier'] ?? '' ) ) : ''; $u = 'https://marketplace.emag.ro/'; // phpcs:ignore
	if ( $c && function_exists( 'mro_curieri' ) ) { foreach ( array_diff_key( mro_curieri(), array( 'emag' => 1 ) ) as $k => $x ) { if ( str_contains( $c, $k ) || str_contains( $c, strtolower( $x[0] ) ) ) { $u = sprintf( $x[1], rawurlencode( $n ) ); break; } } } wp_redirect( $u ); exit; // phpcs:ignore
}

function mro_emag_porneste_awb(): void {
	$c = new MRO_Emag_Curier(); $c->porneste(); add_filter( 'mro_curieri', fn( $l ) => $l + array( 'emag' => array( 'eMAG', admin_url( 'admin-post.php?action=mro_emag_colet&awb=%s' ) ) ) ); if ( ! is_admin() ) { return; }
	add_action( 'admin_post_mro_emag_eticheta', 'mro_emag_etichete' ); add_action( 'admin_post_mro_emag_colet', 'mro_emag_colet_link' );
	add_action( 'woocommerce_process_shop_order_meta', function ( $id ) use ( $c ) {
		$ce = mro_cere( 'mro_emag_awb_ce' ); $o = wc_get_order( $id ); if ( ! $o instanceof WC_Order || ! mro_e_emag( $o ) ) { return; }
		if ( $o->get_meta( '_mro_emag_awb_nesigur' ) && $o->get_meta( '_mro_awb' ) ) { $o->delete_meta_data( '_mro_emag_awb_nesigur' ); $o->save(); } if ( 'uita' === $ce ) { $c->uita( $o ); return; } if ( 'fa' !== $ce ) { return; }
		$x = array_map( fn( $v ) => sanitize_text_field( (string) $v ), array_filter( (array) wp_unslash( $_POST['mro_emag_awb'] ?? array() ), 'is_scalar' ) ); foreach ( array( 'colete', 'kg', 'asigurat' ) as $k ) { if ( isset( $x[ $k ] ) ) { $x[ $k ] = max( 0, (float) mro_numar( $x[ $k ], ',' ) ); } } // phpcs:ignore
		$err = $c->fa_awb( $o, $x + array( 'mare' => 0, 'deschide' => 0, 'duc' => 0 ) ); if ( '' !== $err ) { WC_Admin_Meta_Boxes::add_error( $err ); return; } $o = wc_get_order( $id ); $o->add_order_note( 'AWB eMAG făcut: ' . $c->awb( $o ) );
	}, 71 );
	foreach ( array( 'woocommerce_page_wc-orders', 'edit-shop_order' ) as $e ) {
		add_filter( "bulk_actions-$e", fn( $a ) => $c->cont() ? $a + array( 'mro_emag_fa' => 'eMAG: generează AWB-urile', 'mro_emag_eticheta' => 'eMAG: printează etichetele' ) : $a );
		add_filter( "handle_bulk_actions-$e", function ( $u, $ce, $ids ) use ( $c ) {
			if ( 'mro_emag_eticheta' === $ce ) { return mro_emag_eticheta_url( (array) $ids ); } if ( 'mro_emag_fa' !== $ce ) { return $u; } $n = $sarite = 0; $rele = array();
			foreach ( array_filter( array_map( 'wc_get_order', array_map( 'absint', (array) $ids ) ), fn( $o ) => $o instanceof WC_Order ) as $o ) { if ( ! mro_e_emag( $o ) || ! $o->has_status( 'processing' ) || $o->get_meta( '_mro_awb' ) ) { ++$sarite; continue; } $err = $c->fa_awb( $o ); if ( '' === $err ) { ++$n; $o = wc_get_order( $o->get_id() ); $o->add_order_note( 'AWB eMAG făcut: ' . $c->awb( $o ) ); } else { $rele[] = '#' . $o->get_order_number() . ": $err"; if ( $c->cazut ) { $rele[] = 'Ne-am oprit aici: la celelalte ar fi fost la fel. Alege-le din nou după ce merge legătura.'; } if ( $c->cazut || count( $rele ) > 9 ) { break; } } }
			mro_panou_spune( 'AWB-uri făcute: ' . $n . '.' . ( $sarite ? ' Sărite: ' . mro_cate( $sarite, 'comandă', 'comenzi' ) . ' care nu sunt de pe eMAG, au deja AWB sau nu sunt „În procesare”.' : '' ) . ( $rele ? "\n" . implode( "\n", $rele ) : '' ), ! $rele ); return $u;
		}, 10, 3 );
	}
	add_action( 'admin_notices', function () { if ( in_array( get_current_screen()->id ?? '', array( 'woocommerce_page_wc-orders', 'edit-shop_order' ), true ) ) { mro_panou_mesaj(); } } );
}
