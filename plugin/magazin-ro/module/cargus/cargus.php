<?php
/**
 * Cargus, prin pluginul lor oficial. Pluginul tine contul, harta cu punctele Ship & Go si datele de pe AWB; de aici vin pretul, numele si starea coletului.
 * Vestile se cer cu contul pus in plugin. Cargus nu are o lista publica de coduri, deci etapa se ia dupa textul lor: ce nu recunoastem nu schimba nimic si se vede in setari,
 * ca sa-i poti spune tu ce inseamna.
 */
defined( 'ABSPATH' ) || exit;
if ( class_exists( 'MRO_Cargus', false ) ) { return; }

final class MRO_Cargus extends MRO_Curier {
	public string $cheie = 'cargus'; public string $nume = 'Cargus'; public string $plugin = 'cargus';
	public array $mete = array( '_selected_cargus_location', '_selected_cargus_location_name' ); private static ?string $jeton = null;

	public function e(): bool { return class_exists( 'Cargus_Admin' ); }
	private function lor(): array { return (array) get_option( 'woocommerce_cargus_settings', array() ); }
	public function cont(): bool { $s = $this->lor(); return ! empty( $s['apikey'] ) && ! empty( $s['username'] ) && ! empty( $s['password'] ); }
	public function cont_url(): string { return 'admin.php?page=wc-settings&tab=shipping&section=cargus'; }
	public function fel( string $l ): string { return array( 'cargus' => 'acasa', 'cargus_ship_and_go' => 'punct' )[ strtok( $l, ':' ) ] ?? ''; }
	public function metoda( string $fel ): string { return 'punct' === $fel ? 'cargus_ship_and_go' : 'cargus'; }

	/** Fara un pret fix scris la ei, pluginul intreaba serverul Cargus la fiecare comanda si, cand nu primeste raspuns, livrarea dispare. Pretul nostru il inlocuieste oricum. */
	public function potriveste(): void {
		foreach ( array( 'cargus' => 'acasa', 'cargus_ship_and_go' => 'punct' ) as $m => $fel ) {
			$s = (array) get_option( "woocommerce_{$m}_settings", array() ); if ( '' !== (string) ( $s['fixed'] ?? '' ) ) { continue; }
			$p = $this->pret( $m ); $s['fixed'] = (string) ( $p > 0 ? $p : 20 ); $s += array( 'enabled' => 'yes', 'title' => $this->numele( $m ) ); update_option( "woocommerce_{$m}_settings", $s );
		}
	}
	protected function cont_probleme(): array { return array( empty( $this->lor()['pickup'] ) ? 'Nu e ales punctul de ridicare, iar fără el AWB-urile nu se fac.' : '' ); }

	/**
	 * Pluginul isi scrie AWB-ul doar in tabelul vechi al comenzilor. Cand WooCommerce le tine in tabelele noi, la urmatoarea salvare a comenzii sterge din cel vechi ce nu stie, deci
	 * AWB-ul s-ar pierde. De aceea il trecem si in comanda, iar in tabelul vechi il punem la loc, ca de acolo il citeste pluginul cand printeaza eticheta.
	 */
	const METE_AWB = array( '_cargus_awb', '_cargus_return_code' ); private static array $sterse = array();
	private static function nou(): string { $u = '\Automattic\WooCommerce\Utilities\OrderUtil'; return $u::custom_orders_table_usage_is_enabled() ? $u::get_table_for_order_meta() : ''; }
	public function tine_minte( $m, $id, $k, $v ): void {
		if ( ! in_array( $k, self::METE_AWB, true ) ) { return; } $id = (int) $id; $v = trim( (string) $v ); if ( isset( self::$sterse[ $id ] ) ) { delete_post_meta( $id, $k ); return; } $t = self::nou(); if ( ! $t || '' === $v ) { return; }
		global $wpdb; if ( $v === (string) ( mro_meta_comenzi( $k, array( $id ) )[ $id ] ?? '' ) ) { return; } $wpdb->delete( $t, array( 'order_id' => $id, 'meta_key' => $k ) ); $wpdb->insert( $t, array( 'order_id' => $id, 'meta_key' => $k, 'meta_value' => $v ) ); $this->uita_copia( $id ); // phpcs:ignore
	}
	public function pune_la_loc( $o ): void { $id = $o->get_id(); foreach ( self::METE_AWB as $k ) { $v = (string) ( mro_meta_comenzi( $k, array( $id ) )[ $id ] ?? '' ); if ( '' !== $v && '' === (string) get_post_meta( $id, $k, true ) ) { add_post_meta( $id, $k, $v ); } } }
	private function sterge_din_comanda( int $id ): void { global $wpdb; self::$sterse[ $id ] = 1; $t = self::nou(); foreach ( self::METE_AWB as $k ) { if ( $t ) { $wpdb->delete( $t, array( 'order_id' => $id, 'meta_key' => $k ) ); } delete_post_meta( $id, $k ); } $this->uita_copia( $id ); } // phpcs:ignore
	/** Comanda tinuta in memorie nu stie de ce am scris direct in tabel. */
	private function uita_copia( int $id ): void { if ( ! self::nou() ) { return; } $s = WC_Data_Store::load( 'order' ); if ( is_callable( array( $s, 'clear_cached_data' ) ) ) { $s->clear_cached_data( array( $id ) ); } wc_get_container()->get( \Automattic\WooCommerce\Caches\OrderCache::class )->remove( $id ); }

	public function awburi( array $ids ): array {
		global $wpdb; if ( ! $ids ) { return array(); } $r = array_filter( array_map( fn( $v ) => is_scalar( $v ) ? trim( (string) $v ) : '', mro_meta_comenzi( '_cargus_awb', $ids ) ), 'strlen' ); $rest = self::nou() ? array_diff( array_map( 'intval', $ids ), array_keys( $r ) ) : array(); if ( ! $rest ) { return $r; }
		// AWB-uri facute inainte sa pornesti functia asta: sunt doar in tabelul vechi.
		foreach ( $wpdb->get_results( "SELECT post_id, meta_value FROM $wpdb->postmeta WHERE meta_key='_cargus_awb' AND post_id IN (" . implode( ',', array_map( 'absint', $rest ) ) . ') ORDER BY meta_id' ) as $x ) { if ( '' !== trim( (string) $x->meta_value ) ) { $r[ (int) $x->post_id ] = trim( (string) $x->meta_value ); } } return $r; // phpcs:ignore
	}
	public function dupa_awb( array $awb ): array {
		global $wpdb; $r = array(); if ( ! $awb ) { return $r; } $in = $wpdb->prepare( implode( ',', array_fill( 0, count( $awb ), '%s' ) ), array_map( 'strval', $awb ) ); $t = self::nou(); // phpcs:ignore
		foreach ( array_filter( array( $t ? "SELECT order_id AS id, meta_value FROM $t" : '', "SELECT post_id AS id, meta_value FROM $wpdb->postmeta" ) ) as $q ) { foreach ( $wpdb->get_results( "$q WHERE meta_key='_cargus_awb' AND meta_value IN ($in)" ) as $x ) { $r += array( (int) $x->id => (string) $x->meta_value ); } } return $r; // phpcs:ignore
	}

	/** O cerere la serverul lor, cu contul din plugin. Jetonul tine cat o trecere prin colete. */
	private function cere( string $m, string $cale, ?array $d = null, bool $iar = true ) {
		$s = $this->lor(); $a = array( 'method' => $m, 'headers' => array( 'Ocp-Apim-Subscription-Key' => (string) ( $s['apikey'] ?? '' ), 'Content-Type' => 'application/json', 'Accept' => 'application/json' ) ); $u = rtrim( (string) ( $s['webservice'] ?? '' ) ?: 'https://urgentcargus.azure-api.net/api', '/' ) . '/';
		if ( 'LoginUser' !== $cale ) {
			if ( null === self::$jeton ) { $j = $this->cere( 'POST', 'LoginUser', array( 'UserName' => (string) $s['username'], 'Password' => (string) $s['password'] ) ); if ( ! is_string( $j[2] ) || '' === $j[2] ) { throw new MRO_Curier_Eroare( 'Contul Cargus nu e primit. Verifică cheia, utilizatorul și parola.', true ); } self::$jeton = $j[2]; }
			$a['headers']['Authorization'] = 'Bearer ' . self::$jeton;
		}
		if ( null !== $d ) { $a['body'] = wp_json_encode( $d ); } $r = mro_http( $this->nume, $u . $cale, $a ); if ( is_wp_error( $r ) ) { throw new MRO_Curier_Eroare( 'Cargus nu răspunde.' ); }
		if ( 401 === $r[0] || 403 === $r[0] ) { if ( $iar && 'LoginUser' !== $cale ) { self::$jeton = null; return $this->cere( $m, $cale, $d, false ); } throw new MRO_Curier_Eroare( 'Contul Cargus nu e primit. Verifică cheia, utilizatorul și parola.', true ); }
		return $r;
	}

	public function intreaba( array $l ): array {
		$r = array(); self::$jeton = null;
		foreach ( $l as $id => $awb ) {
			list( $cod, , $j ) = $this->cere( 'GET', 'AwbTrace?barCode=' . rawurlencode( $awb ) ); if ( 404 === $cod || 400 === $cod || 204 === $cod ) { continue; } if ( $cod >= 400 || ! is_array( $j ) ) { throw new MRO_Curier_Eroare( 'Cargus a trimis un răspuns pe care nu îl înțeleg.' ); }
			$e = $this->citeste( isset( $j['Event'] ) || isset( $j['Code'] ) ? array( $j ) : $j ); if ( $e ) { $r[ $id ] = $e; }
		}
		return $r;
	}
	/** Raspunsul despre un AWB, cu un rand pentru fiecare colet din el. E livrat doar cand au ajuns toate. */
	private function citeste( array $colete ): array {
		$fiecare = array();
		foreach ( $colete as $c ) {
			if ( ! is_array( $c ) ) { continue; } $l = array();
			foreach ( (array) ( $c['Event'] ?? array() ) as $x ) {
				$t = mro_text_scurt( sanitize_text_field( (string) ( $x['Description'] ?? '' ) ) ); if ( '' === $t ) { continue; } $e = $this->etapa( $t ); if ( '' === $e ) { $this->necunoscut( $t ); }
				$l[] = array( 'cod' => (string) ( $x['EventId'] ?? '' ) ?: $t, 'etapa' => $e, 'text' => $t, 'cand' => $this->ora( (string) ( $x['Date'] ?? '' ) ) );
			}
			$fiecare[] = mro_colet_din_istoric( $l );
		}
		$r = mro_colete_impreuna( $fiecare ); return $r ? $r + array( 'strain' => 1 ) : array(); // textele lor vin si in engleza: clientul vede etapa, spusa de noi
	}
	private function ora( string $d ): int { try { return '' === $d ? 0 : ( new DateTimeImmutable( $d, new DateTimeZone( 'Europe/Bucharest' ) ) )->getTimestamp(); } catch ( Throwable $e ) { return 0; } }

	/**
	 * Etapa dupa textul lor, in romana sau in engleza. Ordinea conteaza: „retur livrat” nu inseamna livrat la client, iar „nu s-a putut livra” nu e o livrare.
	 * Ce ai scris tu in setari trece inaintea listei de aici.
	 */
	public function etapa( string $t ): string {
		$t = $this->simplu( $t ); foreach ( $this->ale_tale() as $x => $e ) { if ( $x === $t ) { return $e; } }
		foreach ( array(
			'anulat'      => '/\banulat|\bcancel/',
			'problema'    => '/\bpierdut|\bdeteriorat|\bavariat|\bdistrus|\bdamaged|\blost\b/',
			'returnat'    => '/\bretur\w* (?:a fost )?(?:livrat|predat|confirmat)|\breturn\w* (?:was )?delivered|\breturned to sender/',
			'refuzat'     => '/\brefuz|\brefus|\bneridicat|\bnot collected|\bexpirat/',
			'retur'       => '/\bretur|\breturn/',
			'adresa'      => '/\badresa (?:gresita|incompleta|incorecta|eronata|inexistenta)|\b(?:bad|wrong|incomplete|incorrect) address|\bdestinatar (?:necunoscut|mutat)/',
			'esuat'       => '/\b(?:destinatar|client)\w* (?:nu (?:e|este|a fost|raspunde)|absent|lipsa|negasit)|\bnot home|\bnu raspunde|\btelefon (?:inchis|gresit)|\bavizat|\breprogramat|\bamanat|\bnelivrat|\bnu (?:\w+ ){0,3}livra|\bnot (?:\w+ ){0,2}delivered|\bundelivered|\brescheduled|\besuat|\bfailed|\battempt/',
			'inregistrat' => '/\b(?:awb|expeditie|comanda) (?:nou|inregistrat|generat|emis)|\binregistrat|^new$|^nou$|\bregistered/',
			'punct'       => '/\b(?:incarcat|depus|disponibil|asteapta|sosit) (?:in|la|pentru) (?:locker|punct|ridicare|ship)|\bready for (?:pickup|collection)|\bdelivered (?:to|in) (?:locker|pudo)/',
			'livrare'     => '/\bin livrare|\bin curs de livrare|\bla curier\b|\bcu curierul|\bwith courier|\bout for delivery/',
			'livrat'      => '/\blivrat|\blivrare (?:reusita|efectuata|confirmata)|\bpredat\w* (?:catre )?(?:destinatar|client)|\bridicat\w* (?:din locker|de (?:destinatar|client))|\bdelivered/',
			'drum'        => '/\bridicat|\bpreluat|\bpredat|\bpicked up|\bpickup shipment|\bdrop off|\btranzit|\btransit|\bdepozit|\bwarehouse|\bhub\b|\bsortat|\bsortare|\bsorting|\bscan|\bplecat|\bsosit|\bdeparted|\barrived/',
		) as $e => $r ) { if ( preg_match( $r, $t ) ) { return $e; } }
		return '';
	}
	private function simplu( string $t ): string { return trim( preg_replace( '/[^a-z0-9]+/', ' ', strtolower( remove_accents( $t ) ) ) ); }
	/** Randurile „textul de la Cargus | etapa” din setari. */
	private function ale_tale(): array {
		static $r = array(); $s = (string) $this->setare( 'texte' ); if ( isset( $r[ $s ] ) ) { return $r[ $s ]; } $l = array();
		foreach ( preg_split( '/\R/', $s ) as $x ) { $p = array_map( 'trim', explode( '|', $x ) ); $e = isset( $p[1] ) ? array_search( $this->simplu( $p[1] ), array_map( array( $this, 'simplu' ), self::ETAPE ), true ) : false; if ( $e && '' !== $p[0] ) { $l[ $this->simplu( $p[0] ) ] = $e; } } return $r[ $s ] = $l;
	}
	/** Etapele, cu numele pe care le scrii in setari. „nimic” = text care nu spune unde e coletul. */
	const ETAPE = array( 'drum' => 'pe drum', 'livrare' => 'în livrare', 'punct' => 'la punct', 'esuat' => 'negăsit', 'adresa' => 'adresă greșită', 'livrat' => 'livrat', 'refuzat' => 'refuzat', 'retur' => 'se întoarce', 'returnat' => 'întors', 'problema' => 'problemă', '-' => 'nimic' );
	private function necunoscut( string $t ): void { $l = (array) get_option( 'mro_cargus_necunoscute', array() ); $k = $this->simplu( $t ); if ( isset( $l[ $k ] ) || isset( $this->ale_tale()[ $k ] ) ) { return; } $l[ $k ] = array( $t, time() ); update_option( 'mro_cargus_necunoscute', array_slice( $l, -20, null, true ), false ); }
	/** Textele primite de la ei pe care nu le stim si la care nu ai raspuns inca. */
	public function de_lamurit(): array { return array_values( array_filter( array_map( fn( $x ) => (string) $x[0], (array) get_option( 'mro_cargus_necunoscute', array() ) ), fn( $t ) => '' === $this->etapa( $t ) ) ); }
	/** Randurile din setari in care etapa nu e scrisa ca in lista. */
	private function randuri_gresite(): array { $r = array(); foreach ( preg_split( '/\R/', (string) $this->setare( 'texte' ) ) as $x ) { if ( '' !== trim( $x ) && ! isset( $this->ale_tale()[ $this->simplu( explode( '|', $x )[0] ) ] ) ) { $r[] = trim( $x ); } } return $r; }

	public function verifica( array $r ): array {
		$r = parent::verifica( $r ); $n = $this->de_lamurit(); $g = $this->randuri_gresite(); if ( ! $n && ! $g ) { return $r; }
		$r[] = mro_rand( 'Stările de la Cargus', array( $g ? 'Rânduri scrise greșit la „Texte de la Cargus”: ' . implode( '; ', $g ) . '.' : '', $n ? 'Cargus a trimis ' . mro_cate( count( $n ), 'text pe care nu îl cunoaștem', 'texte pe care nu le cunoaștem' ) . ', deci nu schimbă starea comenzii: „' . implode( '”, „', array_slice( $n, 0, 5 ) ) . '”. Scrie în setări ce înseamnă.' : '' ), '', 'lansare', 'admin.php?page=magazin-ro#modul-cargus' ); return $r;
	}

	/** Butonul de AWB al pluginului e legat de pagina veche de comanda, deci in cea de acum nu apare. Le punem pe ale noastre, care cheama aceeasi functie. */
	public function expediere( WC_Order $o ): void {
		if ( ! $this->e() ) { return; } $n = $this->awb( $o ); $id = $o->get_id(); echo '<p class="mro-exp">';
		if ( '' === $n ) { echo '<button type="submit" class="button" name="mro_cargus" value="fa">Generează AWB Cargus</button>'; }
		else { echo 'AWB Cargus <strong>' . esc_html( $n ) . '</strong><br><a class="button" target="_blank" rel="noopener" href="' . esc_url( add_query_arg( array( 'post' => $id, 'action' => 'edit', 'cargus_print_awb' => 1, 'order_ids' => $id, 'cargus_print_awb_nonce' => wp_create_nonce( 'cargus_print_awb' ) ), admin_url( 'post.php' ) ) ) . '">Printează eticheta</a> <button type="submit" class="button-link mro-exp__sterge" name="mro_cargus" value="sterge">Șterge AWB-ul</button>'; }
		echo '</p>';
	}
	public function ghid(): array { return array( 'Deschide comanda și apasă <b>Generează AWB Cargus</b>, la <b>Expediere</b>.', 'Apasă <b>Printează eticheta</b> și lipește-o pe colet. Dacă ai greșit ceva, apasă <b>Șterge AWB-ul</b> înainte să vină curierul.' ); }
	/** AWB-ul, facut de plugin. Da motivul pentru care nu s-a putut, sau ''. */
	public function fa_awb( WC_Order $o ): string {
		if ( ! $this->e() || ! is_callable( array( 'Cargus_Admin', 'cargus_create_awb' ) ) ) { return 'Lipsește pluginul Cargus sau versiunea lui nu e cunoscută.'; } if ( '' !== $this->awb( $o ) ) { return ''; }
		unset( self::$sterse[ $o->get_id() ] ); try { $r = Cargus_Admin::cargus_create_awb( $o->get_id() ); } catch ( Throwable $e ) { return mro_text_scurt( $e->getMessage() ); } wp_cache_delete( $o->get_id(), 'post_meta' ); if ( '' !== $this->awb( wc_get_order( $o->get_id() ) ) ) { return ''; }
		return is_array( $r ) && ! empty( $r['message'] ) ? mro_text_scurt( wp_strip_all_tags( is_string( $r['message'] ) ? $r['message'] : (string) wp_json_encode( $r['message'], JSON_UNESCAPED_UNICODE ) ) ) : 'Cargus nu a dat un număr de AWB. Verifică adresa și setările contului.';
	}
	/** Sterge AWB-ul la Cargus, apoi din comanda. */
	public function sterge_awb( WC_Order $o ): string {
		$n = $this->awb( $o ); if ( '' === $n ) { return ''; }
		try { list( $cod, , $j ) = $this->cere( 'DELETE', 'Awbs?barCode=' . rawurlencode( $n ) ); } catch ( MRO_Curier_Eroare $e ) { return $e->getMessage(); }
		if ( $cod >= 400 && 404 !== $cod ) { return 'Cargus nu a șters AWB-ul: ' . ( mro_text_scurt( is_string( $j ) ? $j : (string) ( $j['message'] ?? $j['Message'] ?? '' ) ) ?: "eroarea $cod" ) . '. Dacă l-a preluat deja curierul, nu se mai poate șterge.'; }
		$this->sterge_din_comanda( $o->get_id() ); return '';
	}

	public function porneste(): void {
		parent::porneste(); foreach ( array( 'added_post_meta', 'updated_post_meta' ) as $h ) { add_action( $h, array( $this, 'tine_minte' ), 10, 4 ); } add_action( 'woocommerce_hpos_post_record_backfilled', array( $this, 'pune_la_loc' ) );
		// Pluginul poate trece comanda in „Finalizată” cand face AWB-ul, deci clientul ar afla ca a ajuns inainte sa plece. Cat timp starea o da coletul, alegerea asta nu se aplica.
		add_filter( 'option_woocommerce_cargus_settings', fn( $s ) => is_array( $s ) && 'wc-completed' === ( $s['order_status_create_awb'] ?? '' ) && mro_activ( 'stari-comanda' ) ? array( 'order_status_create_awb' => '' ) + $s : $s );
		add_action( 'admin_init', fn() => $this->e() && ! wp_doing_ajax() && current_user_can( 'manage_woocommerce' ) ? $this->potriveste() : null );
		add_action( 'woocommerce_process_shop_order_meta', function ( $id ) {
			$ce = mro_cere( 'mro_cargus' ); $o = $ce ? wc_get_order( $id ) : null; if ( ! $o ) { return; } $era = $this->awb( $o ); $err = 'fa' === $ce ? $this->fa_awb( $o ) : $this->sterge_awb( $o );
			if ( '' !== $err ) { WC_Admin_Meta_Boxes::add_error( $err ); return; } $o = wc_get_order( $id ); $n = $this->awb( $o ); if ( $n !== $era ) { $o->add_order_note( '' !== $n ? "AWB Cargus făcut: $n" : "AWB Cargus șters: $era" ); if ( function_exists( 'mro_jurnal' ) ) { mro_jurnal( 'comanda', $id, '' !== $n ? 'AWB Cargus făcut' : 'AWB Cargus șters', $era, $n ); } }
		}, 70 );
	}
}
