<?php
/** Trimite emailurile prin SMTP. Parola se pune in wp-config.php: define( 'MRO_SMTP_PAROLA', '...' ); nu in baza de date. */
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Email prin SMTP', 'grup' => 'tehnic', 'descriere' => 'Emailurile pleacă de pe adresa domeniului, ca să nu ajungă în spam. Fără server completat, WordPress trimite ca de obicei.',
	'setari' => array( 'server' => array( 'eticheta' => 'Server', 'tip' => 'text', 'implicit' => '' ), 'port' => array( 'eticheta' => 'Port', 'tip' => 'numar', 'implicit' => 587 ), 'utilizator' => array( 'eticheta' => 'Utilizator', 'tip' => 'text', 'implicit' => '', 'ajutor' => "Parola se scrie în wp-config.php: define( 'MRO_SMTP_PAROLA', '…' );" ) ),
	'porneste' => function () {
		add_action( 'phpmailer_init', function ( $m ) {
			$s = mro_set( 'smtp', 'server' ); if ( ! $s ) { return; }
			$m->isSMTP(); $m->Host = $s; $m->Port = (int) mro_set( 'smtp', 'port' ); $m->SMTPSecure = 465 === $m->Port ? 'ssl' : ( 587 === $m->Port ? 'tls' : '' ); // phpcs:ignore
			if ( defined( 'MRO_SMTP_PAROLA' ) && mro_set( 'smtp', 'utilizator' ) ) { $m->SMTPAuth = true; $m->Username = mro_set( 'smtp', 'utilizator' ); $m->Password = MRO_SMTP_PAROLA; $m->Sender = $m->From; } // phpcs:ignore
		} );
		add_filter( 'wp_mail_from', fn( $e ) => str_starts_with( $e, 'wordpress@' ) ? get_option( 'woocommerce_email_from_address', $e ) : $e ); add_filter( 'wp_mail_from_name', fn( $n ) => 'WordPress' === $n ? get_bloginfo( 'name' ) : $n );
	},
);
