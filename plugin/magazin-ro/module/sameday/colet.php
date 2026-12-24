<?php
/** Incape cosul intr-un sertar de easybox? Cauta o asezare a cutiilor, nu compara doar volumul. */
defined( 'ABSPATH' ) || exit;

/** Laturile dintr-un text ca „45 x 42 x 37”, de la mare la mic. */
function mro_sameday_laturi( string $t ): array {
	preg_match_all( '/\d+(?:[.,]\d+)?/', $t, $m ); $l = array_map( fn( $x ) => (float) str_replace( ',', '.', $x ), array_slice( $m[0], 0, 3 ) ); rsort( $l );
	return 3 === count( $l ) && $l[2] > 0 ? $l : array();
}

/**
 * Pune cutiile pe rand, fiecare in locul liber in care intra cel mai strans, intoarsa pe orice parte; ce ramane se taie in trei locuri mai mici.
 * Da „true” doar cand a gasit o asezare. La un colet aproape plin poate rata una: atunci clientul primeste curier la adresa, nu un sertar prea mic.
 */
function mro_sameday_aseaza( array $cutii, array $sertar ): bool {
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

/** De ce nu poate merge cosul la easybox; '' daca poate. Produsele fara dimensiuni tin de limita de randuri din pluginul Sameday. */
function mro_sameday_nu_incape( array $randuri ): string {
	$sertar = mro_sameday_laturi( (string) mro_set( 'sameday', 'colet' ) ); $max = (float) mro_set( 'sameday', 'greutate' ); $kg = 0; $volum = 0; $fara = 0; $cutii = array();
	foreach ( $randuri as $x ) {
		$p = $x['data']; $q = (int) $x['quantity']; if ( ! $p->needs_shipping() ) { continue; }
		$kg += $q * (float) wc_get_weight( (float) $p->get_weight(), 'kg' ); $l = array_map( fn( $v ) => (float) wc_get_dimension( (float) $v, 'cm' ), array( $p->get_length(), $p->get_width(), $p->get_height() ) ); rsort( $l );
		if ( $sertar && ( $l[0] > $sertar[0] || $l[1] > $sertar[1] || $l[2] > $sertar[2] ) ) { return sprintf( '„%s” e prea mare pentru sertar.', $p->get_title() ); }
		if ( $l[2] <= 0 ) { ++$fara; continue; }
		$volum += $q * array_product( $l ); $cutii = array_merge( $cutii, array_fill( 0, min( $q, 200 ), $l ) );
	}
	if ( $max > 0 && $kg > $max ) { return sprintf( 'coletul trece de %s kg.', wc_format_localized_decimal( $max ) ); }
	if ( $sertar && ( $volum > array_product( $sertar ) || ( count( $cutii ) > 150 ? $volum > array_product( $sertar ) / 2 : ! mro_sameday_aseaza( $cutii, $sertar ) ) ) ) { return 'produsele nu încap împreună într-un sertar.'; }
	$randuri_max = (int) ( get_option( 'woocommerce_samedaycourier_settings', array() )['locker_max_items'] ?? 5 );
	return $fara > $randuri_max ? sprintf( 'coșul are mai mult de %d produse diferite.', $randuri_max ) : '';
}
