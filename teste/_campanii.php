<?php
/**
 * Brevo si MailPoet simulate, cat sa se vada ce pleaca din magazin si ce se intampla cand ei refuza sau nu raspund. Raspunsurile au forma din documentatia
 * lor publica (developers.brevo.com si doc/api_methods din depozitul MailPoet, citite pe 26 decembrie 2026); conturi adevarate nu avem.
 */
namespace {
	defined( 'ABSPATH' ) || exit;

	final class Brevo_Fals {
		public array $contacte = array(); public array $liste = array(); public array $dosare = array(); public array $campuri = array( 'FIRSTNAME', 'LASTNAME', 'SMS' ); public array $cereri = array(); public string $cheie = 'cheie-brevo'; public string $org = 'org-1';
		/** Cum se poarta: '' bine, 'cade' (nu raspunde), 500, 429, 403. */
		public $stare = ''; private int $id = 10;
		public function __invoke( string $u, array $a ) {
			$m = $a['method'] ?? 'GET'; $cale = (string) wp_parse_url( $u, PHP_URL_PATH ); $cale = substr( $cale, 3 ); parse_str( (string) wp_parse_url( $u, PHP_URL_QUERY ), $q ); $d = json_decode( (string) ( $a['body'] ?? '' ), true ) ?: array(); $this->cereri[] = array( $m, $cale, $d, $q );
			if ( 'cade' === $this->stare ) { return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ); } if ( is_int( $this->stare ) ) { return $this->da( $this->stare, array( 'code' => 'permission_denied', 'message' => 'Your account is under validation' ) ); }
			if ( ( $a['headers']['api-key'] ?? '' ) !== $this->cheie ) { return $this->da( 401, array( 'code' => 'unauthorized', 'message' => 'Key not found' ) ); }
			if ( '/account' === $cale ) { return $this->da( 200, array( 'organization_id' => $this->org, 'companyName' => 'Humă SRL', 'email' => 'cont@firma.test', 'plan' => array() ) ); }
			if ( '/contacts/lists' === $cale ) { if ( 'POST' === $m ) { $this->liste[ ++$this->id ] = $d['name']; return $d['folderId'] && isset( $this->dosare[ $d['folderId'] ] ) ? $this->da( 201, array( 'id' => $this->id ) ) : $this->da( 400, array( 'code' => 'invalid_parameter', 'message' => 'Folder ID does not exist' ) ); } $l = array(); foreach ( $this->liste as $id => $n ) { $l[] = array( 'id' => $id, 'name' => $n, 'folderId' => 1 ); } return $this->da( 200, array( 'lists' => array_slice( $l, (int) $q['offset'], (int) $q['limit'] ), 'count' => count( $l ) ) ); }
			if ( '/contacts/folders' === $cale ) { if ( 'POST' === $m ) { $this->dosare[ ++$this->id ] = $d['name']; return $this->da( 201, array( 'id' => $this->id ) ); } $l = array(); foreach ( $this->dosare as $id => $n ) { $l[] = array( 'id' => $id, 'name' => $n ); } return $this->da( 200, array( 'folders' => $l, 'count' => count( $l ) ) ); }
			if ( str_starts_with( $cale, '/contacts/attributes' ) ) { if ( 'POST' === $m ) { $this->campuri[] = basename( $cale ); return $this->da( 201, array() ); } return $this->da( 200, array( 'attributes' => array_map( fn( $n ) => array( 'name' => $n, 'category' => 'normal', 'type' => 'text' ), $this->campuri ) ) ); }
			if ( '/contacts' === $cale && 'GET' === $m ) { $l = array_values( array_filter( $this->contacte, fn( $c ) => empty( $q['modifiedSince'] ) || strtotime( $c['modifiedAt'] ) >= strtotime( $q['modifiedSince'] ) ) ); return $this->da( 200, array( 'contacts' => array_slice( $l, (int) $q['offset'], (int) $q['limit'] ), 'count' => count( $l ) ) ); }
			if ( '/contacts' === $cale ) {
				$e = (string) ( $d['email'] ?? '' ); if ( str_starts_with( $e, 'gresit' ) ) { return $this->da( 400, array( 'code' => 'invalid_parameter', 'message' => 'Invalid email address' ) ); }
				foreach ( $d['listIds'] ?? array() as $l ) { if ( ! isset( $this->liste[ $l ] ) ) { return $this->da( 400, array( 'code' => 'invalid_parameter', 'message' => 'List ID does not exist' ) ); } } foreach ( array_keys( $d['attributes'] ?? array() ) as $n ) { if ( ! in_array( $n, $this->campuri, true ) ) { return $this->da( 400, array( 'code' => 'invalid_parameter', 'message' => "Attribute $n not found" ) ); } }
				if ( isset( $this->contacte[ $e ] ) && empty( $d['updateEnabled'] ) ) { return $this->da( 400, array( 'code' => 'duplicate_parameter', 'message' => 'Contact already exist' ) ); }
				$t = $d['attributes']['SMS'] ?? ''; if ( '' !== $t && ! preg_match( '/^\+[1-9]\d{8,14}$/', $t ) ) { return $this->da( 400, array( 'code' => 'invalid_parameter', 'message' => 'Invalid phone number' ) ); } foreach ( $this->contacte as $k => $c ) { if ( $t && $k !== $e && $t === ( $c['attributes']['SMS'] ?? '' ) ) { return $this->da( 400, array( 'code' => 'duplicate_parameter', 'message' => 'Unable to create contact, SMS is already associated with another Contact' ) ); } }
				$nou = ! isset( $this->contacte[ $e ] ); $c = $this->contacte[ $e ] ?? array( 'id' => ++$this->id, 'email' => $e, 'attributes' => array(), 'listIds' => array(), 'listUnsubscribed' => array() ); $c['attributes'] = array_merge( $c['attributes'], $d['attributes'] ?? array() ); $c['listIds'] = array_values( array_unique( array_merge( $c['listIds'], $d['listIds'] ?? array() ) ) ); $c['listUnsubscribed'] = array_values( array_diff( $c['listUnsubscribed'], $d['listIds'] ?? array() ) );
				foreach ( array( 'emailBlacklisted', 'smsBlacklisted' ) as $k ) { $c[ $k ] = $d[ $k ] ?? $c[ $k ] ?? false; } $c['modifiedAt'] = gmdate( 'c' ); $this->contacte[ $e ] = $c; return $nou ? $this->da( 201, array( 'id' => $c['id'] ) ) : $this->da( 204, null );
			}
			$e = rawurldecode( basename( $cale ) ); if ( ! isset( $this->contacte[ $e ] ) ) { return $this->da( 404, array( 'code' => 'document_not_found', 'message' => 'Contact does not exist' ) ); }
			if ( 'GET' === $m ) { return $this->da( 200, $this->contacte[ $e ] ); } if ( 'DELETE' === $m ) { unset( $this->contacte[ $e ] ); return $this->da( 204, null ); }
			foreach ( array( 'emailBlacklisted', 'smsBlacklisted' ) as $k ) { if ( isset( $d[ $k ] ) ) { $this->contacte[ $e ][ $k ] = $d[ $k ]; } } $this->contacte[ $e ]['listIds'] = array_values( array_diff( $this->contacte[ $e ]['listIds'], $d['unlinkListIds'] ?? array() ) ); $this->contacte[ $e ]['modifiedAt'] = gmdate( 'c' ); return $this->da( 204, null );
		}
		private function da( int $cod, ?array $x ): array { return array( 'response' => array( 'code' => $cod, 'message' => '' ), 'headers' => array(), 'cookies' => array(), 'filename' => '', 'body' => null === $x ? '' : (string) wp_json_encode( $x ) ); }
	}
}

namespace MailPoet\API\MP\v1 {
	if ( ! class_exists( APIException::class, false ) ) { class APIException extends \Exception {} }
}

namespace MailPoet\API {
	if ( ! class_exists( API::class, false ) ) {
		class API {
			public static ?API $unul = null; public bool $confirmare = false; public array $liste = array(); public array $oameni = array(); public array $confirmari = array(); private int $id = 0;
			public static function MP( string $v ): API { return self::$unul ??= new API(); }
			private function gresit( string $t, int $cod ) { throw new MP\v1\APIException( $t, $cod ); }
			public function getLists(): array { return array_values( $this->liste ); }
			public function addList( array $l ): array { $id = ++$this->id; return $this->liste[ $id ] = array( 'id' => (string) $id, 'name' => $l['name'], 'type' => 'default', 'description' => $l['description'] ?? '', 'deleted_at' => null ); }
			public function getSubscriber( $e ): array { return $this->oameni[ $e ] ?? $this->gresit( 'This subscriber does not exist.', 4 ); }
			public function addSubscriber( array $s, array $liste = array(), array $o = array() ): array { if ( isset( $this->oameni[ $s['email'] ] ) ) { $this->gresit( 'This subscriber already exists.', 12 ); } $this->oameni[ $s['email'] ] = array( 'id' => (string) ++$this->id, 'email' => $s['email'], 'first_name' => $s['first_name'] ?? '', 'status' => 'unconfirmed', 'subscriptions' => array(), 'updated_at' => time() ); return $this->subscribeToLists( $s['email'], $liste, $o ); }
			public function subscribeToList( $e, $l, array $o = array() ): array { return $this->subscribeToLists( $e, array( $l ), $o ); }
			public function subscribeToLists( $e, array $liste, array $o = array() ): array {
				$x = $this->getSubscriber( $e ); foreach ( $liste as $l ) { if ( empty( $this->liste[ $l ] ) ) { $this->gresit( "List with ID $l does not exist.", 5 ); } $x['subscriptions'][ $l ] = array( 'segment_id' => (string) $l, 'status' => 'subscribed' ); }
				if ( 'subscribed' !== $x['status'] ) { $x['status'] = $this->confirmare ? 'unconfirmed' : 'subscribed'; if ( $this->confirmare && ( $o['send_confirmation_email'] ?? true ) ) { $this->confirmari[] = $e; } } $x['updated_at'] = time(); return $this->oameni[ $e ] = $x;
			}
			public function unsubscribe( $e ): array { $x = $this->getSubscriber( $e ); if ( 'unsubscribed' === $x['status'] ) { $this->gresit( 'This subscriber is already unsubscribed.', 24 ); } foreach ( $x['subscriptions'] as &$s ) { $s['status'] = 'unsubscribed'; } unset( $s ); $x['status'] = 'unsubscribed'; $x['updated_at'] = time(); return $this->oameni[ $e ] = $x; }
			public function getSubscribers( array $f = array(), int $cate = 50, int $de_la = 0 ): array { return array_slice( array_values( array_filter( $this->oameni, fn( $x ) => empty( $f['minUpdatedAt'] ) || $x['updated_at'] >= $f['minUpdatedAt'] ) ), $de_la, $cate ); }
		}
	}
}
