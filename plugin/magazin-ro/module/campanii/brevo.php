<?php
/**
 * Brevo, dupa developers.brevo.com (citit pe 26 decembrie 2026). O singura lista pentru email si SMS: cine nu a dat acordul pentru unul din ele e trecut
 * acolo ca „blocat” pe el, deci nu primeste mesajul nici daca lista e aleasa din greseala. Telefonul ajunge la ei doar cu acordul pentru SMS.
 */
defined( 'ABSPATH' ) || exit;
if ( class_exists( 'MRO_Brevo', false ) ) { return; }

final class MRO_Brevo {
	const NUME = 'Brevo'; const PAUZA = 0.12; // cel mult 10 cereri pe secunda la contacte
	/** Campul cu prenumele are alt nume in conturile facute in alta limba. */
	const PRENUME = array( 'FIRSTNAME', 'PRENUME', 'PRENOM', 'FNAME', 'VORNAME', 'NOMBRE', 'NOME' );

	/** [cod, JSON] sau WP_Error. 401, 402 si 403 tin de cont, nu de un contact. */
	private static function cere( string $m, string $cale, ?array $d = null ) {
		$a = array( 'method' => $m, 'headers' => array( 'api-key' => mro_camp_cheie(), 'Accept' => 'application/json' ) ); if ( null !== $d ) { $a['headers']['Content-Type'] = 'application/json'; $a['body'] = (string) wp_json_encode( $d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); }
		$r = mro_http( self::NUME, "https://api.brevo.com/v3$cale", $a, self::PAUZA ); if ( is_wp_error( $r ) ) { return $r; } $x = is_array( $r[2] ) ? $r[2] : array(); $t = rtrim( mro_text_scurt( (string) ( $x['message'] ?? '' ) ), '.' );
		if ( in_array( $r[0], array( 401, 402, 403 ), true ) ) { return new WP_Error( 'cheie', 401 === $r[0] ? 'Brevo nu a primit cheia' . ( $t ? " („{$t}”)" : '' ) . '. Verific-o în contul Brevo, la „SMTP & API”, fila „API Keys”, și scrie-o din nou.' : "Contul Brevo nu ne lasă să trimitem abonații: $t." ); }
		return array( $r[0], $x );
	}
	private static function refuz( array $x ): WP_Error { return new WP_Error( 'definitiv', 'Brevo a refuzat: ' . ( mro_text_scurt( (string) ( $x[1]['message'] ?? '' ) ) ?: "eroarea {$x[0]}" ) ); }
	/** Datele raspunsului bun sau WP_Error. */
	private static function ia( string $m, string $cale, ?array $d = null ) { $x = self::cere( $m, $cale, $d ); return is_wp_error( $x ) ? $x : ( $x[0] < 300 ? $x[1] : self::refuz( $x ) ); }
	private static function contact( string $email ): string { return '/contacts/' . rawurlencode( $email ) . '?identifierType=email_id'; }

	/** Contul, lista dupa nume (o face daca lipseste) si campul in care intra prenumele. */
	public static function leaga( string $nume ) {
		$a = self::ia( 'GET', '/account' ); if ( is_wp_error( $a ) ) { return $a; } $id = 0;
		for ( $o = 0; $o < 2000 && ! $id; $o += 50 ) {
			$l = self::ia( 'GET', "/contacts/lists?limit=50&offset=$o" ); if ( is_wp_error( $l ) ) { return $l; } $l = $l['lists'] ?? array();
			foreach ( $l as $x ) { if ( mb_strtolower( trim( (string) ( $x['name'] ?? '' ) ) ) === mb_strtolower( $nume ) ) { $id = (int) $x['id']; break; } } if ( count( $l ) < 50 ) { break; }
		}
		if ( ! $id ) {
			$f = self::ia( 'GET', '/contacts/folders?limit=50&offset=0' ); if ( is_wp_error( $f ) ) { return $f; } $d = (int) ( $f['folders'][0]['id'] ?? 0 );
			if ( ! $d ) { $f = self::ia( 'POST', '/contacts/folders', array( 'name' => 'Magazin' ) ); if ( is_wp_error( $f ) ) { return $f; } $d = (int) ( $f['id'] ?? 0 ); }
			$l = self::ia( 'POST', '/contacts/lists', array( 'name' => $nume, 'folderId' => $d ) ); if ( is_wp_error( $l ) ) { return $l; } $id = (int) ( $l['id'] ?? 0 );
			if ( ! $id ) { return new WP_Error( 'nesigur', 'Brevo nu a spus ce număr are lista nouă.' ); }
		}
		$c = self::ia( 'GET', '/contacts/attributes' ); if ( is_wp_error( $c ) ) { return $c; } $are = array_column( $c['attributes'] ?? array(), 'name' ); $p = (string) ( array_values( array_intersect( self::PRENUME, $are ) )[0] ?? '' ); $limbi = mro_activ( 'limbi' );
		foreach ( array_filter( array( $p ? '' : 'PRENUME', $limbi && ! in_array( 'LIMBA', $are, true ) ? 'LIMBA' : '' ) ) as $n ) { $x = self::ia( 'POST', "/contacts/attributes/normal/$n", array( 'type' => 'text' ) ); if ( is_wp_error( $x ) ) { return $x; } }
		return array( 'serviciu' => 'brevo', 'semn' => 'brevo|' . ( $a['organization_id'] ?? $a['email'] ?? '' ) . "|$id", 'lista' => $id, 'cont' => (string) ( $a['companyName'] ?? '' ), 'prenume' => $p ?: 'PRENUME', 'limba' => $limbi );
	}

	/** true, un text (a mers, dar cu o observatie) sau WP_Error. */
	public static function pune( object $r, array $v, array $c ) {
		if ( ! $v['email'] && ! $v['sms'] ) {
			$x = self::cere( 'PUT', self::contact( $r->email ), array( 'emailBlacklisted' => true, 'smsBlacklisted' => true, 'unlinkListIds' => array( $c['lista'] ) ) );
			return is_wp_error( $x ) ? $x : ( $x[0] < 300 || 404 === $x[0] ? true : self::refuz( $x ) );
		}
		$a = array_filter( array( $c['prenume'] => $v['prenume'], 'LIMBA' => empty( $c['limba'] ) ? '' : $v['limba'], 'SMS' => $v['sms'] ? $v['telefon'] : '' ), 'strlen' );
		$d = array( 'email' => $r->email, 'updateEnabled' => true, 'listIds' => array( $c['lista'] ), 'emailBlacklisted' => ! $v['email'], 'smsBlacklisted' => ! $v['sms'] ); $trimite = fn( array $a ) => self::cere( 'POST', '/contacts', $d + ( $a ? array( 'attributes' => $a ) : array() ) );
		$x = $trimite( $a ); if ( is_wp_error( $x ) ) { return $x; } if ( $x[0] < 300 ) { return true; }
		// Un telefon sta la un singur contact din Brevo. Doi soti cu doua adrese de email si acelasi telefon: al doilea ramane doar cu emailul.
		if ( $v['sms'] && 'duplicate_parameter' === ( $x[1]['code'] ?? '' ) ) {
			unset( $a['SMS'] ); $n = 'Telefonul e deja la alt contact din Brevo, deci SMS-urile merg acolo.'; if ( ! $v['email'] ) { return $n; }
			$x = $trimite( $a ); if ( is_wp_error( $x ) ) { return $x; } if ( $x[0] < 300 ) { return $n; }
		}
		return self::refuz( $x );
	}

	private static function plecat( array $x, array $c ): array { return array( 'email' => ! empty( $x['emailBlacklisted'] ) || in_array( $c['lista'], array_map( 'intval', (array) ( $x['listUnsubscribed'] ?? array() ) ), true ), 'sms' => ! empty( $x['smsBlacklisted'] ) ); }
	/** Cine a plecat, dintre cei schimbati de la $de_la incoace (0 = toti): ['ana@…' => ['email' => true, 'sms' => false]]. */
	public static function plecati( array $c, int $de_la ) {
		$l = array(); $q = $de_la ? '&modifiedSince=' . rawurlencode( gmdate( 'Y-m-d\TH:i:s.000\Z', $de_la ) ) : '';
		for ( $o = 0; $o < 500000; $o += 500 ) {
			$x = self::ia( 'GET', "/contacts?limit=500&offset=$o&sort=asc$q" ); if ( is_wp_error( $x ) ) { return $x; } $x = $x['contacts'] ?? array();
			foreach ( $x as $y ) { $p = self::plecat( $y, $c ); if ( array_filter( $p ) && ! empty( $y['email'] ) ) { $l[ strtolower( (string) $y['email'] ) ] = $p; } } if ( count( $x ) < 500 ) { break; }
		} return $l;
	}
	/** Un singur contact. Daca nu mai e acolo, a plecat de peste tot. */
	public static function unul( string $email, array $c ) { $x = self::cere( 'GET', self::contact( $email ) ); return is_wp_error( $x ) ? $x : ( 404 === $x[0] ? array( 'email' => true, 'sms' => true ) : ( $x[0] < 300 ? self::plecat( $x[1], $c ) : self::refuz( $x ) ) ); }
	public static function sterge( string $email ) { $x = self::cere( 'DELETE', self::contact( $email ) ); return is_wp_error( $x ) ? $x : ( $x[0] < 300 || 404 === $x[0] ? true : self::refuz( $x ) ); }
}
