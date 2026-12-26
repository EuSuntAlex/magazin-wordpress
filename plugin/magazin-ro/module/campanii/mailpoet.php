<?php
/**
 * MailPoet, prin interfata lui publica pentru alte pluginuri, MP v1 (github.com/mailpoet/mailpoet, doc/api_methods, citit pe 26 decembrie 2026). Sta in
 * magazin, deci nu are nevoie de cheie. Nu trimite SMS-uri. Datele cerute sau sterse prin WordPress le trateaza el, pentru tabelele lui.
 */
defined( 'ABSPATH' ) || exit;
if ( class_exists( 'MRO_MailPoet', false ) ) { return; }

final class MRO_MailPoet {
	const NUME = 'MailPoet'; const NU_EXISTA = 4; const DEJA_DEZABONAT = 24;

	/** Ruleaza $f cu interfata lui. O exceptie de-a lui devine „definitiv”: tine de contactul acela, nu de legatura. */
	private static function cu( callable $f ) {
		if ( ! class_exists( \MailPoet\API\API::class ) ) { return new WP_Error( 'cheie', 'Pluginul MailPoet nu e instalat sau e oprit.' ); }
		try { return $f( \MailPoet\API\API::MP( 'v1' ) ); } catch ( \Throwable $e ) { return new WP_Error( 'definitiv', 'MailPoet a refuzat: ' . ( mro_text_scurt( $e->getMessage() ) ?: 'eroarea ' . $e->getCode() ) ); }
	}
	private static function gaseste( $a, string $email ): ?array { try { return $a->getSubscriber( $email ); } catch ( \Throwable $e ) { if ( self::NU_EXISTA === (int) $e->getCode() ) { return null; } throw $e; } }

	public static function leaga( string $nume ) {
		return self::cu( function ( $a ) use ( $nume ) {
			$id = 0; foreach ( $a->getLists() as $x ) { if ( empty( $x['deleted_at'] ) && mb_strtolower( trim( (string) $x['name'] ) ) === mb_strtolower( $nume ) ) { $id = (int) $x['id']; break; } }
			$id = $id ?: (int) $a->addList( array( 'name' => $nume, 'description' => 'Abonații din magazin' ) )['id'];
			return array( 'serviciu' => 'mailpoet', 'semn' => "mailpoet|$id", 'lista' => $id, 'cont' => '', 'prenume' => '', 'limba' => false );
		} );
	}

	/** Abonatii nostri au confirmat deja pe email. Daca MailPoet mai cere o data, nu ii punem pe toti sa confirme iar fara sa stie omul: ne oprim si spunem. */
	public static function pune( object $r, array $v, array $c ) {
		return self::cu( function ( $a ) use ( $r, $v, $c ) {
			$s = self::gaseste( $a, $r->email ); if ( ! $v['email'] ) { return self::dezaboneaza( $a, $r->email, $s ); }
			$cere = (bool) mro_set( 'campanii', 'confirmare' ); $o = array( 'send_confirmation_email' => $cere, 'schedule_welcome_email' => true, 'skip_subscriber_notification' => true );
			$s = $s ? $a->subscribeToList( $r->email, $c['lista'], $o ) : $a->addSubscriber( array_filter( array( 'email' => $r->email, 'first_name' => $v['prenume'] ), 'strlen' ), array( $c['lista'] ), $o );
			return 'unconfirmed' === ( $s['status'] ?? '' ) && ! $cere ? new WP_Error( 'cheie', 'MailPoet mai cere o confirmare, deși abonații noștri au confirmat deja. Oprește-o în MailPoet > Setări, la „Confirmarea abonării”. Dacă trimiți prin serviciul MailPoet, nu se poate opri: bifează în Magazin > Funcții „Lasă MailPoet să mai ceară o confirmare”.' ) : true;
		} );
	}
	private static function dezaboneaza( $a, string $email, ?array $s ) { if ( $s && 'unsubscribed' !== $s['status'] ) { try { $a->unsubscribe( $email ); } catch ( \Throwable $e ) { if ( self::DEJA_DEZABONAT !== (int) $e->getCode() ) { throw $e; } } } return true; }

	/** Dezabonat de tot sau doar de la lista noastra. */
	private static function plecat( array $x, array $c ): bool { return 'unsubscribed' === ( $x['status'] ?? '' ) || (bool) array_filter( (array) ( $x['subscriptions'] ?? array() ), fn( $s ) => (int) ( $s['segment_id'] ?? 0 ) === $c['lista'] && 'unsubscribed' === ( $s['status'] ?? '' ) ); }
	public static function plecati( array $c, int $de_la ) {
		return self::cu( function ( $a ) use ( $c, $de_la ) {
			$l = array(); for ( $o = 0; $o < 500000; $o += 500 ) { $x = $a->getSubscribers( $de_la ? array( 'minUpdatedAt' => $de_la ) : array(), 500, $o ); foreach ( $x as $y ) { if ( self::plecat( $y, $c ) ) { $l[ strtolower( (string) $y['email'] ) ] = array( 'email' => true, 'sms' => false ); } } if ( count( $x ) < 500 ) { break; } } return $l;
		} );
	}
	public static function unul( string $email, array $c ) { return self::cu( function ( $a ) use ( $email, $c ) { $s = self::gaseste( $a, $email ); return array( 'email' => ! $s || self::plecat( $s, $c ), 'sms' => false ); } ); }
	public static function sterge( string $email ) { return self::cu( fn( $a ) => self::dezaboneaza( $a, $email, self::gaseste( $a, $email ) ) ); }
}
