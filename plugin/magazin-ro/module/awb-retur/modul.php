<?php
/**
 * AWB-ul pe care il primeste clientul cand accepti un retur, ca sa nu mai caute el un curier. Prin Sameday se face singur (sameday.php); la alt curier, il
 * scrii tu. Fara AWB, returul merge ca inainte: clientul trimite coletul cum vrea, pe costul lui.
 */
defined( 'ABSPATH' ) || exit;
foreach ( array( 'sameday', 'arata' ) as $f ) { require_once __DIR__ . "/$f.php"; }
return array(
	'titlu' => 'AWB de retur, prin easybox', 'grup' => 'comanda',
	'descriere' => 'Când accepți un retur sau un schimb, magazinul poate face AWB-ul prin Sameday: clientul primește un cod și lasă coletul în orice easybox, fără etichetă. Cere serviciul „Locker Retur” pe contul Sameday. Poți scrie și un AWB făcut de tine, la orice curier. Când coletul ajunge, îl vezi în „De făcut azi”.',
	'setari' => array(
		'bifat'    => array( 'eticheta' => 'Propune AWB-ul Sameday la fiecare retur', 'tip' => 'da_nu', 'implicit' => 0, 'ajutor' => 'Bifa e pusă din start când accepți un retur; o poți scoate.' ),
		'cost'     => array( 'eticheta' => 'Cât scazi din banii înapoi pentru drum, în lei', 'tip' => 'numar', 'implicit' => 0, 'pas' => 0.01, 'ajutor' => '0 = drumul îl plătești tu. Clientul vede suma în email și poate trimite coletul și altfel, pe costul lui. La un schimb nu se scade nimic. Dacă plătești tu drumul la fiecare retur, scrie asta și în pagina „Retur și rambursare”.' ),
		'serviciu' => array( 'eticheta' => 'Serviciul de retur din contul Sameday', 'tip' => 'text', 'implicit' => '', 'ajutor' => 'Gol = îl caută singur, după numele „Locker Retur”. Dacă nu îl găsește, scrie codul sau ID-ul lui, din lista de servicii a pluginului Sameday.' ),
	),
	'porneste' => function () {
		if ( ! function_exists( 'mro_retururi' ) || ! mro_activ( 'retururi' ) || ! mro_activ( 'retragere' ) ) { return; }
		add_action( 'mro_retur_la_acceptare', function ( $o, $r ) {
			if ( $o->has_status( 'returnata' ) || mro_retur_neplecata( $o ) ) { return; } $s = mro_awb_retur_serviciu(); $c = (float) mro_set( 'awb-retur', 'cost' ); $drum = $c > 0 && mro_retur_pe_bani( $r, $r['q'] ) ? 'Din banii înapoi se scad ' . mro_lei( $c ) . '.' : 'Drumul îl plătești tu.';
			if ( $s ) { echo '<p><label><input type="checkbox" name="mro_retur[awb_fa]" value="1"' . checked( (bool) mro_set( 'awb-retur', 'bifat' ), true, false ) . '> <strong>Fă AWB-ul prin Sameday</strong></label><br><span class="mro-r-nota">Clientul primește pe email un cod și lasă coletul în orice easybox. ' . esc_html( $drum ) . ' Coletul trebuie să aibă cel mult 20 kg și să încapă într-un sertar.</span></p>'; }
			$camp = fn( $k, $t ) => '<label class="mro-r-camp"><span>' . $t . '</span><input type="text" name="mro_retur[' . $k . ']" maxlength="60" autocomplete="off"></label>';
			echo '<details><summary>AWB de retur făcut de tine</summary>' . ( 0 === $s ? '<p class="mro-r-nota">Contul tău Sameday nu are serviciul de retur prin easybox. Cere-l de la Sameday, apoi actualizează lista de servicii din setările pluginului. Până atunci, poți scrie aici un AWB făcut de tine.</p>' : '' ) . $camp( 'awb_nr', 'Numărul AWB' ) . $camp( 'awb_curier', 'Curierul' ) . $camp( 'awb_pin', 'Codul pentru easybox, dacă ai unul' ) . '</details>'; // phpcs:ignore
		}, 20, 2 );
		add_filter( 'mro_retur_acceptat', function ( $r, $o, $x ) {
			if ( is_wp_error( $r ) ) { return $r; } $t = fn( $k ) => mb_substr( sanitize_text_field( is_scalar( $x[ $k ] ?? '' ) ? (string) ( $x[ $k ] ?? '' ) : '' ), 0, 60 );
			$a = empty( $x['awb_fa'] ) ? ( '' === $t( 'awb_nr' ) ? array() : array( 'prin' => 'mana', 'nr' => $t( 'awb_nr' ), 'curier' => $t( 'awb_curier' ), 'pin' => $t( 'awb_pin' ) ) ) : mro_awb_retur_fa( $o, $r ); if ( ! $a || is_wp_error( $a ) ) { return $a ?: $r; }
			$r['awb'] = $a; $c = mro_bani( mro_set( 'awb-retur', 'cost' ) ); if ( $c > 0 && mro_retur_pe_bani( $r, $r['acc'] ) ) { $r['scade'] = array( $c, 'drumul coletului de retur' ); } return $r;
		}, 10, 3 );
		mro_cron( 'mro_awb_retur', 'hourly' ); add_action( 'mro_awb_retur', fn() => mro_awb_retur_verifica() );
		add_filter( 'mro_liste_comenzi', fn( $l ) => $l + array( 'retur-sosit' => array( 'cu un colet de retur ajuns, de verificat', '_mro_awb_retur', 'sosit' ), 'retur-problema' => array( 'cu un colet de retur cu probleme', '_mro_awb_retur', 'problema' ) ) );
		add_filter( 'mro_de_facut', fn( $l ) => array_merge( $l, array(
			array( mro_numara_comenzi( '_mro_awb_retur', 'sosit' ), 'colet de retur ajuns la tine, de verificat', 'colete de retur ajunse la tine, de verificat', 'admin.php?page=wc-orders&mro_lista=retur-sosit' ),
			array( mro_numara_comenzi( '_mro_awb_retur', 'problema' ), 'colet de retur cu probleme', 'colete de retur cu probleme', 'admin.php?page=wc-orders&mro_lista=retur-problema' ),
		) ) );
	},
);
