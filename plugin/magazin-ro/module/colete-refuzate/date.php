<?php
/**
 * Coletele refuzate, pe numar de telefon: un rand pentru fiecare colet cu ramburs pe care clientul nu l-a luat. Randurile se sterg singure dupa termenul
 * din setari, si cu functia oprita: asa scrie in politica de confidentialitate.
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_refuz_tel' ) ) { return; }

/** Ultimele noua cifre: 0722…, +40722… si 0040 722… sunt acelasi telefon. Un numar mai scurt nu se tine minte. */
function mro_refuz_tel( string $t ): string { $t = substr( (string) preg_replace( '/\D/', '', $t ), -9 ); return 9 === strlen( $t ) ? $t : ''; }
/** „0722 123 456”. Unul din alta tara ramane cum l-a scris clientul, ca sa i se vada prefixul. */
function mro_refuz_scris( string $tel, string $scris = '' ): string { return preg_match( '/^([237]\d\d)(\d{3})(\d{3})$/', $tel, $m ) && ! preg_match( '/^(?:\+|00)(?!40)/', $scris ) ? "0$m[1] $m[2] $m[3]" : ( $scris ?: $tel ); }

function mro_refuz_luni(): int { return max( 1, (int) mro_set( 'colete-refuzate', 'luni', 12 ) ); }
/** Refuzurile unui numar, cele mai noi intai. Cele iesite din termen nu se mai vad, chiar daca nu s-au sters inca. */
function mro_refuz_randuri( string $tel ): array {
	global $wpdb; return '' === $tel ? array() : $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mro_refuzuri WHERE telefon=%s AND cand>%s ORDER BY cand DESC, id DESC", $tel, gmdate( 'Y-m-d H:i:s', (int) strtotime( '-' . mro_refuz_luni() . ' months' ) ) ) );
}
/** Cate refuzuri opresc rambursul; 0 = nu se opreste singur, doar numerele oprite de tine. */
function mro_refuz_prag(): int { return max( 0, (int) mro_set( 'colete-refuzate', 'cate', 2 ) ); }
/** Refuzurile se scriu doar daca folosesc la ceva: opresc rambursul sau cer confirmarea comenzii urmatoare. */
function mro_refuz_tine(): bool { return mro_refuz_prag() > 0 || 'refuz' === mro_set( 'colete-refuzate', 'confirmare' ); }
function mro_refuz_expira( object $r ): int { return (int) strtotime( '+' . mro_refuz_luni() . ' months', (int) strtotime( "$r->cand UTC" ) ); }
/** Pana cand e oprit rambursul pentru un numar, sau 0. Se ridica singur cand unul dintre refuzuri iese din termen. */
function mro_refuz_pana( string $tel, ?array $l = null ): int {
	$pana = 0; $r = array(); foreach ( $l ?? mro_refuz_randuri( $tel ) as $x ) { if ( ! (int) $x->socotit ) { continue; } if ( 'mana' === $x->fel ) { $pana = max( $pana, mro_refuz_expira( $x ) ); } else { $r[] = mro_refuz_expira( $x ); } }
	rsort( $r ); $n = mro_refuz_prag(); return max( $pana, $n ? ( $r[ $n - 1 ] ?? 0 ) : 0 );
}
/** Cate se numara acum, fara cele scoase de tine. */
function mro_refuz_cate( string $tel ): int { return count( array_filter( mro_refuz_randuri( $tel ), fn( $x ) => (int) $x->socotit && 'refuz' === $x->fel ) ); }
/** Mai e vreun numar cu un refuz? Fara ele, pagina de comanda nu are ce verifica. */
function mro_refuz_sunt(): bool { global $wpdb; static $r = null; return $r ??= (bool) $wpdb->get_var( "SELECT 1 FROM {$wpdb->prefix}mro_refuzuri WHERE socotit=1 LIMIT 1" ); }

function mro_refuz_scrie( WC_Order $o ): void {
	global $wpdb; $t = $wpdb->prefix . 'mro_refuzuri'; $tel = mro_refuz_tel( $o->get_billing_phone() ); if ( '' === $tel || $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE comanda=%d", $o->get_id() ) ) ) { return; } // phpcs:ignore
	$wpdb->insert( $t, array( 'telefon' => $tel, 'scris' => mb_substr( $o->get_billing_phone(), 0, 40 ), 'email' => strtolower( $o->get_billing_email() ), 'comanda' => $o->get_id(), 'fel' => 'refuz', 'socotit' => 1, 'cand' => gmdate( 'Y-m-d H:i:s' ) ) );
	$n = mro_refuz_cate( $tel ); $p = mro_refuz_pana( $tel ); if ( $p ) { $o->add_order_note( 'Clientul a refuzat ' . mro_cate( $n, 'colet', 'colete' ) . '. Pentru telefonul lui, plata la livrare e oprită până pe ' . wp_date( 'j F Y', $p ) . '.' ); }
}
/** Coletul a ajuns totusi la client sau comanda s-a sters: refuzul ei nu mai exista. */
function mro_refuz_sterge( int $comanda ): void { global $wpdb; if ( $comanda ) { $wpdb->delete( "{$wpdb->prefix}mro_refuzuri", array( 'comanda' => $comanda ) ); } }

/**
 * Starea noua a unei comenzi cu ramburs. „Returnată” direct, fara „Refuzată”, e tot un colet neluat; dupa „Finalizată” e un retur obisnuit. Cine s-a retras
 * din contract inainte sa ajunga coletul si-a folosit un drept, deci nu se pune la socoteala.
 */
function mro_refuz_stare( int $id, string $din, string $in, WC_Order $o ): void {
	if ( 'cod' !== $o->get_payment_method() || mro_e_ridicare( $o ) ) { return; }
	if ( in_array( $in, array( 'processing', 'on-hold', 'expediata', 'completed' ), true ) ) { mro_refuz_sterge( $id ); return; }
	if ( ! mro_refuz_tine() || 'yes' === $o->get_meta( '_order_withdrawal_requested' ) || $o->get_meta( '_mro_retururi' ) ) { return; }
	if ( 'refuzata' === $in || ( 'returnata' === $in && in_array( $din, array( 'processing', 'on-hold', 'expediata' ), true ) ) ) { mro_refuz_scrie( $o ); }
}

function mro_refuzuri_sterge_vechi(): void { global $wpdb; $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}mro_refuzuri WHERE cand<=%s", gmdate( 'Y-m-d H:i:s', (int) strtotime( '-' . mro_refuz_luni() . ' months' ) ) ) ); }
