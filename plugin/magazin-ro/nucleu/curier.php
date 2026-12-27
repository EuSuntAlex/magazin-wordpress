<?php
/**
 * Curierii legati la magazin pe langa Sameday. Fiecare are functia lui (module/cargus, gls, packeta, fan) si o clasa care spune ce metode de livrare are, unde isi tine
 * AWB-ul si ce zice despre un colet. Aici e partea comuna: pretul final pe zone, numele, transportul gratuit, ce nu incape la punct, AWB-ul catre client, verificarea.
 * Starea comenzii dupa colet o schimba functia „stari-comanda”.
 */
defined( 'ABSPATH' ) || exit;

/** Laturile dintr-un text ca „45 x 42 x 37”, de la mare la mic. */
function mro_colet_laturi( string $t ): array {
	preg_match_all( '/\d+(?:[.,]\d+)?/', $t, $m ); $l = array_map( fn( $x ) => (float) str_replace( ',', '.', $x ), array_slice( $m[0], 0, 3 ) ); rsort( $l );
	return 3 === count( $l ) && $l[2] > 0 ? $l : array();
}

/**
 * Pune cutiile pe rand, fiecare in locul liber in care intra cel mai strans, intoarsa pe orice parte; ce ramane se taie in trei locuri mai mici.
 * Da „true” doar cand a gasit o asezare. La un colet aproape plin poate rata una: atunci clientul primeste curier la adresa, nu un sertar prea mic.
 */
function mro_colet_aseaza( array $cutii, array $sertar ): bool {
	$intoarceri = array( array( 0, 1, 2 ), array( 0, 2, 1 ), array( 1, 0, 2 ), array( 1, 2, 0 ), array( 2, 0, 1 ), array( 2, 1, 0 ) );
	foreach ( array( fn( $c ) => $c[0] * $c[1] * $c[2], fn( $c ) => $c[0], fn( $c ) => $c[0] * $c[1] ) as $ordine ) {
		usort( $cutii, fn( $a, $b ) => $ordine( $b ) <=> $ordine( $a ) ); $liber = array( $sertar );
		foreach ( $cutii as $c ) {
			$ales = null;
			foreach ( $liber as $i => $s ) {
				foreach ( $intoarceri as $o ) {
					$r = array( $s[0] - $c[ $o[0] ], $s[1] - $c[ $o[1] ], $s[2] - $c[ $o[2] ] );
					if ( min( $r ) > -0.001 && ( ! $ales || array( min( $r ), array_sum( $r ) ) < $ales[0] ) ) { $ales = array( array( min( $r ), array_sum( $r ) ), $i, array( $c[ $o[0] ], $c[ $o[1] ], $c[ $o[2] ] ), $r ); }
				}
			}
			if ( ! $ales ) { continue 2; }
			list( , $i, $pus, $r ) = $ales; $s = $liber[ $i ]; unset( $liber[ $i ] ); arsort( $r );
			foreach ( $r as $axa => $rest ) { if ( $rest > 0.5 ) { $liber[] = array( $axa => $rest ) + $s; } $s[ $axa ] = $pus[ $axa ]; }
		}
		return true;
	}
	return false;
}

/** De ce nu poate merge cosul intr-un sertar de $cutie cm si $max kg; '' daca poate. Produsele fara dimensiuni tin de limita de randuri. */
function mro_colet_nu_incape( array $randuri, string $cutie, float $max, int $randuri_max = 5 ): string {
	$sertar = mro_colet_laturi( $cutie ); $kg = 0; $volum = 0; $fara = 0; $cutii = array();
	foreach ( $randuri as $x ) {
		$p = $x['data']; $q = (int) $x['quantity']; if ( ! $p->needs_shipping() ) { continue; }
		$kg += $q * (float) wc_get_weight( (float) $p->get_weight(), 'kg' ); $l = array_map( fn( $v ) => (float) wc_get_dimension( (float) $v, 'cm' ), array( $p->get_length(), $p->get_width(), $p->get_height() ) ); rsort( $l );
		if ( $sertar && ( $l[0] > $sertar[0] || $l[1] > $sertar[1] || $l[2] > $sertar[2] ) ) { return sprintf( '„%s” e prea mare pentru sertar.', $p->get_title() ); }
		if ( $l[2] <= 0 ) { ++$fara; continue; }
		$volum += $q * array_product( $l ); $cutii = array_merge( $cutii, array_fill( 0, min( $q, 200 ), $l ) );
	}
	if ( $max > 0 && $kg > $max ) { return sprintf( 'coletul trece de %s kg.', wc_format_localized_decimal( $max ) ); }
	if ( $sertar && ( $volum > array_product( $sertar ) || ( count( $cutii ) > 150 ? $volum > array_product( $sertar ) / 2 : ! mro_colet_aseaza( $cutii, $sertar ) ) ) ) { return 'produsele nu încap împreună într-un sertar.'; }
	return $fara > $randuri_max ? sprintf( 'coșul are mai mult de %d produse diferite.', $randuri_max ) : '';
}

/**
 * Ultima veste dintr-un istoric. Dupa un refuz, coletul trece din nou prin depozite, iar „in tranzit” nu inseamna atunci ca merge spre client.
 * $livrat_inapoi: un colet care se intoarce si apoi e „livrat” a ajuns la magazin, nu la client. Evenimentele fara etapa cunoscuta se sar.
 */
function mro_colet_din_istoric( array $l, bool $livrat_inapoi = true ): array {
	usort( $l, fn( $a, $b ) => $a['cand'] <=> $b['cand'] ); $r = array( 'cod' => 0, 'etapa' => '', 'text' => '', 'cand' => 0 ); $era = '';
	foreach ( $l as $x ) { if ( '' === $x['etapa'] ) { continue; } $x['etapa'] = mro_colet_dupa( $era, $x['etapa'], $livrat_inapoi ); $era = $x['etapa']; $r = $x; }
	return $r;
}
/** Etapa, tinand cont de cea dinainte. */
function mro_colet_dupa( string $era, string $e, bool $livrat_inapoi = true ): string {
	if ( 'retur' === $era ) { return in_array( $e, array( 'drum', 'livrare', 'punct', 'esuat', 'adresa', 'refuzat' ), true ) ? 'retur' : ( 'livrat' === $e && $livrat_inapoi ? 'returnat' : $e ); }
	return 'refuzat' === $era && 'drum' === $e ? 'refuzat' : $e;
}

/** Comanda trimisa in mai multe colete, cu ultima veste a fiecaruia: e livrata doar cand au ajuns toate. Daca unul a ajuns si altul s-a intors sau s-a pierdut, hotarasti tu. */
function mro_colete_impreuna( array $l ): array {
	$b = array_values( array_filter( $l, fn( $x ) => '' !== ( $x['etapa'] ?? '' ) ) ); if ( ! $b ) { return array(); } usort( $b, fn( $x, $y ) => $x['cand'] <=> $y['cand'] ); $r = end( $b ); $e = array_unique( array_column( $b, 'etapa' ) ); if ( ! in_array( 'livrat', $e, true ) ) { return $r; }
	if ( array_intersect( $e, array( 'refuzat', 'retur', 'returnat', 'problema' ) ) ) { $r['etapa'] = 'problema'; $r['text'] = 'O parte din colete au ajuns la client, celelalte nu.'; }
	elseif ( 'livrat' === $r['etapa'] && ( count( $e ) > 1 || count( $b ) < count( $l ) ) ) { $r['etapa'] = 'drum'; }
	return $r;
}

/** Setarile pe care le au toti curierii legati prin functia lor. $punct e livrarea la punct, asa cum intra in propozitie. */
function mro_curier_setari( string $acasa, string $nume_punct, string $punct, string $colet, float $kg, string $limite ): array {
	return array(
		'pret_acasa' => array( 'eticheta' => 'Livrare la adresă (lei, cu TVA; 0 = oprită)', 'tip' => 'numar', 'implicit' => 0, 'pas' => '0.01', 'ajutor' => 'O zonă poate avea prețul ei: WooCommerce > Setări > Livrare, la zona respectivă.' ),
		'pret_punct' => array( 'eticheta' => "Livrare la $punct (lei, cu TVA; 0 = oprită)", 'tip' => 'numar', 'implicit' => 0, 'pas' => '0.01' ),
		'nume_acasa' => array( 'public' => 1, 'eticheta' => 'Numele livrării la adresă', 'tip' => 'text', 'implicit' => $acasa ),
		'nume_punct' => array( 'public' => 1, 'eticheta' => "Numele livrării la $punct", 'tip' => 'text', 'implicit' => $nume_punct ),
		'colet'      => array( 'eticheta' => 'Cel mai mare colet la punct (cm; 0 = fără verificare)', 'tip' => 'text', 'implicit' => $colet, 'ajutor' => "$limite Se compară cu dimensiunile produselor din coș." ),
		'greutate'   => array( 'eticheta' => 'Greutate maximă la punct (kg; 0 = fără limită)', 'tip' => 'numar', 'implicit' => $kg, 'pas' => '0.1' ),
	);
}
/** Pluginul curierului se instaleaza cand il cere fisierul clientului: la livrare, intr-o zona sau la functii. */
function mro_curier_integrare( $l, $j, string $cheie, string $plugin ): array {
	$v = $j['livrare'] ?? array(); $cere = ! empty( $v[ $cheie ] ) || ! empty( $j['module'][ $cheie ] ); foreach ( (array) ( $v['zone'] ?? array() ) as $z ) { $cere = $cere || ! empty( $z[ $cheie ] ); } return $cere ? array_merge( (array) $l, array( $plugin ) ) : (array) $l;
}
/** O valoare scrisa de un plugin langa comanda: [comanda => valoarea]. */
function mro_meta_comenzi( string $cheie, array $ids ): array {
	global $wpdb; if ( ! $ids ) { return array(); } $u = '\Automattic\WooCommerce\Utilities\OrderUtil'; $t = $u::get_table_for_order_meta(); $k = $u::custom_orders_table_usage_is_enabled() ? 'order_id' : 'post_id'; $r = array();
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT $k AS id, meta_value AS v FROM $t WHERE meta_key=%s AND $k IN (" . implode( ',', array_map( 'absint', $ids ) ) . ')', $cheie ) ) as $x ) { $r[ (int) $x->id ] = maybe_unserialize( $x->v ); } return $r; // phpcs:ignore
}

/** Legatura cu un curier nu merge. $cont: contul nu e primit, deci nu are rost sa mai intrebam acum de celelalte colete. */
class MRO_Curier_Eroare extends Exception {
	public bool $cont;
	public function __construct( string $m, bool $cont = false ) { parent::__construct( $m ); $this->cont = $cont; }
}
/** Curierul a raspuns, dar nu vrea: stim sigur ca nu s-a facut nimic la el. */
class MRO_Curier_Refuz extends MRO_Curier_Eroare {}

/** Curierii porniti: [cheie => MRO_Curier]. */
function mro_curieri_legati(): array { return (array) apply_filters( 'mro_curieri_legati', array() ); }
/** Curierul unei livrari, dupa id-ul ei: „cargus”, „mro_fanbox:7”. null cand nu e a niciunuia. */
function mro_curier_ales( string $livrare ): ?MRO_Curier { if ( '' === $livrare ) { return null; } foreach ( mro_curieri_legati() as $c ) { if ( '' !== $c->fel( $livrare ) ) { return $c; } } return null; }
/** Curierul cu care pleaca o comanda. */
function mro_curier_al( WC_Order $o ): ?MRO_Curier { foreach ( $o->get_shipping_methods() as $x ) { $c = mro_curier_ales( (string) $x->get_method_id() ); if ( $c ) { return $c; } } return null; }
/** Livrarea intr-un loc de unde clientul isi ia singur coletul: easybox, locker, magazin partener. */
function mro_e_locker( WC_Shipping_Rate $x ): bool {
	if ( 'samedaycourier' === $x->get_method_id() ) { return 'LN' === ( $x->get_meta_data()['service_code'] ?? '' ); } $c = mro_curier_ales( (string) $x->get_id() ); return $c && 'punct' === $c->fel( (string) $x->get_id() );
}
/** Cand transportul e gratuit, clientul alege intre curieri, nu intre ei si „Transport gratuit”. Sta dupa preturile tuturor, ca fiecare sa apuce sa vada pragul trecut. */
function mro_curieri_gratuit( array $r ): array { return array_filter( $r, fn( $x ) => null !== mro_curier_ales( (string) $x->get_id() ) ) ? array_filter( $r, fn( $x ) => 'free_shipping' !== $x->get_method_id() ) : $r; }

/** Ce scrie un curier in comanda despre locul ales de client (adresa de acasa, punctul de ridicare) dispare odata cu datele lui, cand cere stergerea lor. */
function mro_curier_sterge_datele( array $chei ): void {
	add_filter( 'woocommerce_privacy_remove_order_personal_data_meta', fn( $l ) => $l + array_fill_keys( $chei, 'text' ) ); add_filter( 'woocommerce_privacy_remove_order_personal_data_meta_value', fn( $v, $k ) => in_array( $k, $chei, true ) ? '' : $v, 10, 2 );
}

abstract class MRO_Curier {
	/** Numele functiei si al folderului, numele curierului si pluginul oficial de pe wordpress.org (gol daca nu are nevoie de unul). */
	public string $cheie = ''; public string $nume = ''; public string $plugin = '';
	/** Cate colete se intreaba intr-o singura cerere. */
	public int $bucata = 1;
	/** AWB-ul se poate face si fara tine, la cateva minute dupa comanda. */
	public bool $awb_singur = false;
	/** Pluginul lui nu ii arata clientului punctul ales, deci il aratam noi. */
	public bool $arata_punct = false;
	/** Etapele unui colet, cu numele pe care le scrii in setari cand un curier trimite un text necunoscut. „nimic” = nu spune unde e coletul. */
	const ETAPE = array( 'drum' => 'pe drum', 'livrare' => 'în livrare', 'punct' => 'la punct', 'esuat' => 'negăsit', 'adresa' => 'adresă greșită', 'livrat' => 'livrat', 'refuzat' => 'refuzat', 'retur' => 'se întoarce', 'returnat' => 'întors', 'problema' => 'problemă', '-' => 'nimic' );
	/** Ce scrie in comanda despre punctul ales. Se copiaza in comanda facuta la un schimb si se sterg cand treci comanda pe alta livrare. */
	public array $mete = array();

	/** Felul unei livrari, dupa id-ul metodei sau al pretului din cos: „acasa”, „punct” sau '' cand nu e a lui. */
	abstract public function fel( string $livrare ): string;
	/** Metoda WooCommerce pentru un fel de livrare; '' cand nu exista inca. */
	abstract public function metoda( string $fel ): string;
	/** Contul e completat, deci se pot face AWB-uri si se poate intreba de colete. */
	abstract public function cont(): bool;
	/** Pagina din panou in care se completeaza contul. */
	abstract public function cont_url(): string;
	/** Ce spune curierul acum: [comanda => AWB] => [comanda => [cod, etapa, text, cand]]. Arunca MRO_Curier_Eroare cand nu merge legatura. */
	abstract public function intreaba( array $l ): array;

	/** Pluginul lui e pornit. */
	public function e(): bool { return true; }
	/** AWB-urile facute cu pluginul lui: [comanda => AWB]. */
	public function awburi( array $ids ): array { return array(); }
	/** Comenzile care au unul dintre AWB-urile astea, scris fara spatii: [comanda => AWB]. Pentru borderoul de ramburs. */
	public function dupa_awb( array $awb ): array { return array(); }
	/** Completeaza in setarile pluginului ce ii lipseste ca sa dea un pret la comanda. Contul nu se atinge. */
	public function potriveste(): void {}
	/** Setarile unei metode puse intr-o zona, pe langa pretul nostru. */
	public function instanta( string $fel, float $net ): array { return array(); }
	/** Ce scrie sub livrarea la punct, in cos si la comanda. */
	public function nota(): string { return is_cart() ? 'Alegi punctul pe hartă, la comandă' : 'Alegi punctul pe hartă'; }
	/** Felul asta de livrare are ce arata clientului acum. */
	public function apare( string $fel ): bool { return true; }
	/** Livrari ale pluginului care ar aparea de doua ori langa cele din zone. */
	public function in_plus( string $livrare ): bool { return false; }
	/** Ce arata caseta „Expediere” din comanda: butoanele de AWB sau, cand pluginul lui are caseta lui, unde o gasesti. */
	public function expediere( WC_Order $o ): void { $n = $this->awb( $o ); echo '<p class="mro-exp">' . ( '' !== $n ? 'AWB ' . esc_html( $this->nume ) . ' <strong>' . esc_html( $n ) . '</strong>. Eticheta o iei din caseta ' . esc_html( $this->nume ) . ' a paginii.' : 'AWB-ul se face din caseta ' . esc_html( $this->nume ) . ' a paginii.' ) . '</p>'; }
	/** Pasii pentru AWB din Magazin > Ghid. Numele de butoane stau in <b>: testele verifica daca exista pe ecran. */
	public function ghid(): array { return array( "Deschide comanda. Eticheta se face din caseta {$this->nume} a paginii, unde scrii și greutatea.", 'Tipărește eticheta și lipește-o pe colet.' ); }
	/** AWB-ul e facut de aici, deci nu mai are ce cauta langa el campul in care il scrii de mana. */
	public function facut( WC_Order $o ): bool { return false; }
	/** Face AWB-ul. Da motivul pentru care nu s-a putut, sau '' cand a mers. */
	public function fa_awb( WC_Order $o ): string { return "AWB-ul {$this->nume} se face din comandă."; }
	/** Punctul ales de client, cu adresa lui; '' daca nu a ales niciunul. */
	public function punct( WC_Order $o ): string { return ''; }
	/** Punctele dintr-un judet, ca sa alegi tu unul la o comanda din panou: [id => text]. null cand se poate alege doar pe harta pluginului lui, din magazin. */
	public function optiuni_punct( WC_Order $o, string $judet ): ?array { return null; }
	/** Scrie in comanda punctul ales din lista, fara sa o salveze. */
	public function pune_punct( WC_Order $o, string $id ): bool { return false; }
	/** Clientul sau omul din magazin a trecut comanda pe alta livrare. */
	public function uita_punct( WC_Order $o ): void { foreach ( $this->mete as $k ) { $o->delete_meta_data( $k ); } }

	public function setare( string $camp ) { return mro_set( $this->cheie, $camp ); }
	public function numele( string $livrare ): string { return (string) $this->setare( 'nume_' . $this->fel( $livrare ) ); }
	/** Pretul final, cu TVA. $inst e metoda dintr-o zona, care poate avea pretul ei; fara el, cel general. 0 = oprita. */
	public function pret( string $livrare, int $inst = 0 ): float {
		$m = strtok( $livrare, ':' ); $v = $inst ? (string) ( ( (array) get_option( "woocommerce_{$m}_{$inst}_settings", array() ) )['mro_pret'] ?? '' ) : '';
		return (float) ( '' === $v ? $this->setare( 'pret_' . $this->fel( $livrare ) ) : $v );
	}
	/** De ce nu merg produsele la punct; '' daca merg. */
	public function nu_incape( array $randuri ): string { return mro_colet_nu_incape( $randuri, (string) $this->setare( 'colet' ), (float) $this->setare( 'greutate' ) ); }
	public function awb( WC_Order $o ): string { return (string) ( $this->awburi( array( $o->get_id() ) )[ $o->get_id() ] ?? '' ); }
	/** Eticheta de la ultima intrebare, pentru curierii care spun doar unde e coletul acum, nu si pe unde a trecut. */
	protected function dupa( int $id, string $etapa ): string { $v = wc_get_order( $id )?->get_meta( '_mro_colet' ); return mro_colet_dupa( is_array( $v ) ? (string) ( $v['etapa'] ?? '' ) : '', $etapa ); }

	/** Preturile din cos: cel final din setari, numele nostru, gratuit peste prag; ce nu incape la punct sau e oprit nu apare. */
	public function preturi( array $r, array $colet ): array {
		$gratis = (bool) array_filter( $r, fn( $x ) => 'free_shipping' === $x->get_method_id() ); $cote = WC_Tax::get_shipping_tax_rates(); $nu = null;
		foreach ( $r as $id => $x ) {
			$l = (string) $x->get_id(); if ( $this->in_plus( $l ) ) { unset( $r[ $id ] ); continue; } $fel = $this->fel( $l ); if ( '' === $fel ) { continue; }
			$p = $this->pret( $l, (int) $x->get_instance_id() ); if ( $p <= 0 || 'punct' === $fel && '' !== ( $nu ??= $this->nu_incape( $colet['contents'] ?? array() ) ) ) { unset( $r[ $id ] ); continue; }
			$x->set_label( $this->numele( $l ) ); if ( $gratis ) { $x->set_cost( 0 ); $x->set_taxes( array() ); } else { list( $n, $tva ) = mro_imparte_tva( $p, $cote ); $x->set_cost( $n ); $x->set_taxes( $tva ); }
		}
		return $r;
	}
	/** Metodele lui din toate zonele: [ [zona, metoda], … ]. */
	public function in_zone(): array {
		$l = array(); foreach ( array_merge( array_column( WC_Shipping_Zones::get_zones(), 'zone_id' ), array( 0 ) ) as $id ) { $z = new WC_Shipping_Zone( $id ); foreach ( $z->get_shipping_methods( true ) as $m ) { if ( '' !== $this->fel( (string) $m->id ) ) { $l[] = array( $z, $m ); } } } return $l;
	}
	/** De ce lipseste livrarea la punct la cosul de acum; gol daca nu lipseste sau daca nu se livreaza asa in zona clientului. */
	public function fara_punct( WC_Cart $c ): string { $p = $this->e() ? $c->get_shipping_packages()[0] ?? null : null; return $p && $this->are_punct( $p ) ? $this->nu_incape( $c->get_cart() ) : ''; }
	/** Livrarea la punct se poate alege in zona clientului, daca incape. */
	private function are_punct( array $colet ): bool { if ( ! $this->apare( 'punct' ) ) { return false; } foreach ( WC_Shipping_Zones::get_zone_matching_package( $colet )->get_shipping_methods( true ) as $m ) { if ( 'punct' === $this->fel( (string) $m->id ) && $this->pret( (string) $m->id, (int) $m->instance_id ) > 0 ) { return true; } } return false; }

	/** Campul de pret din zona: WooCommerce > Setari > Livrare > zona > metoda. */
	public function camp_pret( array $f ): array {
		$m = substr( (string) current_filter(), strlen( 'woocommerce_shipping_instance_form_fields_' ) ); $g = $this->pret( $m );
		return array( 'mro_pret' => array( 'title' => 'Prețul final', 'type' => 'price', 'default' => '', 'placeholder' => $g > 0 ? wc_format_localized_price( $g ) : '0', 'description' => 'Prețul văzut de client în zona asta, cu TVA. Gol înseamnă prețul general, ' . ( $g > 0 ? 'acum ' . mro_lei( $g ) : 'acum oprit' ) . ' (Magazin > Funcții > ' . mro_module()[ $this->cheie ]['titlu'] . '). 0 înseamnă că aici nu se livrează așa.' . ( $f ? ' Prețurile de mai jos, ale pluginului, nu se mai folosesc.' : '' ) ) ) + $f;
	}
	/** Salvarea pretului la un curier al carui plugin nu are setari pe zone: formularul lui ar scrie peste cont cu campuri goale. */
	public function salveaza_zona(): void {
		$m = empty( $_POST['save'] ) || empty( $_REQUEST['instance_id'] ) ? null : WC_Shipping_Zones::get_shipping_method( absint( $_REQUEST['instance_id'] ) ); if ( ! $m || '' === $this->fel( (string) $m->id ) || in_array( 'instance-settings', $m->supports, true ) ) { return; } // phpcs:ignore
		$v = array(); foreach ( $m->get_instance_form_fields() as $k => $f ) { $v[ $k ] = $m->get_field_value( $k, $f ); } // phpcs:ignore
		update_option( $m->get_instance_option_key(), $v ); unset( $_POST['save'] ); WC_Cache_Helper::get_transient_version( 'shipping', true );
	}

	/** Randurile lui din Magazin > Verificare. */
	public function verifica( array $r ): array {
		$u = 'admin.php?page=wc-settings&tab=shipping'; if ( ! $this->e() ) { $r[] = mro_rand( $this->nume, array( "Pluginul oficial {$this->nume} nu e instalat sau e oprit, deci livrarea lui nu apare la comandă." ), '', 'lansare', "plugin-install.php?s={$this->plugin}&tab=search" ); return $r; }
		$l = $this->in_zone(); $e = array(); $b = array(); foreach ( $l as list( $z, $m ) ) { $p = $this->pret( (string) $m->id, (int) $m->instance_id ); if ( $p > 0 ) { $b[] = $this->numele( (string) $m->id ) . ' ' . mro_lei( $p ) . ( count( WC_Shipping_Zones::get_zones() ) > 1 ? " ({$z->get_zone_name()})" : '' ); } }
		if ( ! $l ) { $e[] = 'E pornit, dar nu e pus în nicio zonă de livrare. Adaugă-l în WooCommerce > Setări > Livrare.'; } elseif ( ! $b ) { $e[] = 'Nu are niciun preț, deci nu apare la comandă. Scrie prețurile în Magazin > Funcții.'; }
		$r[] = mro_rand( $this->nume, $e, implode( ', ', array_unique( $b ) ) . '.', 'lansare', $l ? "admin.php?page=magazin-ro#modul-{$this->cheie}" : $u );
		$r[] = mro_rand( "Contul {$this->nume}", $this->cont() ? $this->cont_probleme() : array( 'Lipsesc datele contului: fără ele nu se fac AWB-uri și nu știm unde e coletul.' ), 'Completat.', 'lansare', $this->cont_url() ); return $r;
	}
	/** Ce mai lipseste din cont, desi e completat. */
	protected function cont_probleme(): array { return array(); }

	/** Leaga curierul la magazin. */
	public function porneste(): void {
		add_filter( 'mro_curieri_legati', fn( $l ) => $l + array( $this->cheie => $this ) );
		add_filter( 'mro_verificare', array( $this, 'verifica' ), 8 ); if ( $this->mete ) { mro_curier_sterge_datele( $this->mete ); }
		add_action( 'update_option_mro_setari', fn( $v, $n ) => ( $v[ $this->cheie ] ?? '' ) !== ( $n[ $this->cheie ] ?? '' ) ? WC_Cache_Helper::get_transient_version( 'shipping', true ) : null, 10, 2 );
		// AWB-ul facut cu el ajunge la client si dupa ce pluginul lui e oprit.
		add_filter( 'mro_awb', function ( $a, $o ) { $n = $a ? '' : $this->awb( $o ); return '' === $n ? $a : array( $n, $this->cheie ); }, 11, 2 );
		add_filter( 'mro_awb_cauta', fn( $l, $awb ) => $l + $this->dupa_awb( $awb ), 10, 2 );
		add_action( 'mro_expediere', function ( $o ) { if ( $this === mro_curier_al( $o ) && $this->cont() ) { $this->expediere( $o ); } } );
		if ( $this->arata_punct ) {
			$punct = fn( $o ) => $o instanceof WC_Order && $this === mro_curier_al( $o ) ? $this->punct( $o ) : '';
			add_filter( 'woocommerce_get_order_item_totals', function ( $r, $o ) use ( $punct ) { $t = $punct( $o ); if ( '' === $t ) { return $r; } $n = array(); foreach ( $r as $k => $x ) { $n[ $k ] = $x; if ( 'shipping' === $k ) { $n['mro_punct'] = array( 'label' => 'Ridici coletul de la:', 'value' => '<span class="notranslate">' . esc_html( $t ) . '</span>' ); } } return $n; }, 10, 2 );
			add_action( 'woocommerce_admin_order_data_after_shipping_address', function ( $o ) use ( $punct ) { $t = $punct( $o ); echo $t ? '<p class="form-field form-field-wide"><strong>Punctul ales</strong><br>' . esc_html( $t ) . '</p>' : ''; }, 5 );
		}
		if ( ! $this->e() ) { return; }
		add_filter( 'woocommerce_package_rates', array( $this, 'preturi' ), 39, 2 ); add_filter( 'woocommerce_package_rates', 'mro_curieri_gratuit', 41 ); // aceeasi functie la toti: se pune o singura data
		add_filter( 'woocommerce_shipping_methods', function ( $l ) {
			foreach ( array_keys( $l ) as $m ) { $h = "woocommerce_shipping_instance_form_fields_$m"; if ( '' !== $this->fel( (string) $m ) && ! has_filter( $h, array( $this, 'camp_pret' ) ) ) { add_filter( $h, array( $this, 'camp_pret' ) ); } } return $l;
		}, 99 );
		add_filter( 'woocommerce_shipping_method_supports', fn( $are, $ce, $m ) => $are || 'instance-settings' === $ce && '' !== $this->fel( (string) $m->id ), 10, 3 );
		add_action( 'woocommerce_settings_save_shipping', array( $this, 'salveaza_zona' ), 1 );
		add_action( 'woocommerce_after_shipping_rate', fn( $x ) => 'punct' === $this->fel( (string) $x->get_id() ) ? print '<span class="mro-punct-nota">' . esc_html( $this->nota() ) . '</span>' : null );
		add_filter( 'woocommerce_gateway_description', fn( $d, $id ) => 'cod' === $id && 'punct' === $this->fel( mro_livrare_aleasa() ) ? 'Plătești când ridici coletul.' : $d, 10, 2 );
		foreach ( array( 'cart_totals', 'review_order' ) as $unde ) {
			add_action( "woocommerce_{$unde}_after_shipping", function () { $m = $this->fara_punct( WC()->cart ); echo $m ? '<tr class="mro-punct-nu"><td colspan="2">' . esc_html( $this->setare( 'nume_punct' ) . " nu e disponibil: $m" ) . '</td></tr>' : ''; }, 6 );
		}
	}
}

/**
 * Pentru cei care spun unde e coletul doar in cuvinte, fara o lista publica de stari. Un text neinteles nu schimba nimic: apare in Magazin > Verificare, iar ce inseamna scrii
 * tu in setari, la „texte”. Clasa are etapa( $text ), care se uita intai in ale_tale() si abia apoi la cuvintele ei.
 */
trait MRO_Curier_Texte {
	private function simplu( string $t ): string { return trim( preg_replace( '/[^a-z0-9]+/', ' ', strtolower( remove_accents( $t ) ) ) ); }
	/** Randurile „textul lor | etapa” din setari. */
	private function ale_tale(): array {
		static $r = array(); $s = (string) $this->setare( 'texte' ); if ( isset( $r[ $s ] ) ) { return $r[ $s ]; } $l = array();
		foreach ( preg_split( '/\R/', $s ) as $x ) { $p = array_map( 'trim', explode( '|', $x ) ); $e = isset( $p[1] ) ? array_search( $this->simplu( $p[1] ), array_map( array( $this, 'simplu' ), self::ETAPE ), true ) : false; if ( $e && '' !== $p[0] ) { $l[ $this->simplu( $p[0] ) ] = $e; } } return $r[ $s ] = $l;
	}
	private function necunoscut( string $t ): void { $n = "mro_{$this->cheie}_necunoscute"; $l = (array) get_option( $n, array() ); $k = $this->simplu( $t ); if ( '' === $k || isset( $l[ $k ] ) || isset( $this->ale_tale()[ $k ] ) ) { return; } $l[ $k ] = array( $t, time() ); update_option( $n, array_slice( $l, -20, null, true ), false ); }
	/** Textele primite de la ei pe care nu le stim si la care nu ai raspuns inca. */
	public function de_lamurit(): array { return array_values( array_filter( array_map( fn( $x ) => (string) $x[0], (array) get_option( "mro_{$this->cheie}_necunoscute", array() ) ), fn( $t ) => '' === $this->etapa( $t ) ) ); }
	/** Randurile din setari in care etapa nu e scrisa ca in lista. */
	private function randuri_gresite(): array { $r = array(); foreach ( preg_split( '/\R/', (string) $this->setare( 'texte' ) ) as $x ) { if ( '' !== trim( $x ) && ! isset( $this->ale_tale()[ $this->simplu( explode( '|', $x )[0] ) ] ) ) { $r[] = trim( $x ); } } return $r; }
	private function verifica_texte( array $r ): array {
		$n = $this->de_lamurit(); $g = $this->randuri_gresite(); if ( ! $n && ! $g ) { return $r; }
		$r[] = mro_rand( "Stările de la {$this->nume}", array( $g ? "Rânduri scrise greșit la „Texte de la {$this->nume}”: " . implode( '; ', $g ) . '.' : '', $n ? "{$this->nume} a trimis " . mro_cate( count( $n ), 'text pe care nu îl cunoaștem', 'texte pe care nu le cunoaștem' ) . ', deci nu schimbă starea comenzii: „' . implode( '”, „', array_slice( $n, 0, 5 ) ) . '”. Scrie în setări ce înseamnă.' : '' ), '', 'lansare', "admin.php?page=magazin-ro#modul-{$this->cheie}" ); return $r;
	}
}
