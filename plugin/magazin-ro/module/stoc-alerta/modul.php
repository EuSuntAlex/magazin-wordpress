<?php
/** Porneste alerta de stoc nativa din WooCommerce, cu confirmarea adresei de email. */
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Anunță-mă când revine în stoc', 'grup' => 'produs', 'descriere' => 'La produsele și variantele epuizate, clientul lasă emailul și primește un mesaj automat când revin. Lista e în WooCommerce > Notificări.',
	'setari' => array( 'confirmare' => array( 'eticheta' => 'Cere confirmarea emailului', 'tip' => 'da_nu', 'implicit' => 1 ) ),
	// WooCommerce isi pregateste pagina din cont si curatenia zilnica abia cand afla ca functia e pornita.
	'activare' => fn() => do_action( 'woocommerce_feature_enabled_changed', 'customer_stock_notifications', true ),
	'porneste' => function () {
		// Cat timp functia e in lucru la ei, WooCommerce o tine oprita; fara linia asta formularul nu apare deloc.
		add_filter( 'pre_option_woocommerce_feature_customer_stock_notifications_enabled', fn() => 'yes' );
		add_filter( 'pre_option_woocommerce_customer_stock_notifications_allow_signups', fn() => 'yes' );
		add_filter( 'pre_option_woocommerce_customer_stock_notifications_require_double_opt_in', fn() => mro_set( 'stoc-alerta', 'confirmare' ) ? 'yes' : 'no' );
		// Adresele neconfirmate se sterg dupa 30 de zile. Ambele valori se pot schimba in WooCommerce > Setari.
		add_filter( 'default_option_woocommerce_customer_stock_notifications_unverified_deletions_days_threshold', fn() => 30 );
		add_filter( 'default_option_woocommerce_myaccount_stock_notifications_endpoint', fn() => 'alerte-stoc' );
		// Textele WooCommerce, spuse mai simplu. Cele din emailuri se pot rescrie in WooCommerce > Setari > Emailuri.
		add_filter( 'gettext_woocommerce', fn( $t, $o ) => array(
			'Want to be notified when this product is back in stock?' => 'Vrei să te anunțăm când revine în stoc?',
			'Thanks for signing up! Please complete the sign-up process by following the verification link sent to your e-mail.' => 'Mai e un pas: apasă butonul din emailul pe care ți l-am trimis acum. Fără confirmare nu te putem anunța.',
			'You have already joined this waitlist. Please complete the sign-up process by following the verification link sent to your e-mail.' => 'Ești deja pe listă, dar adresa nu e confirmată. Apasă butonul din emailul pe care ți l-am trimis.',
			'You have already joined this waitlist.' => 'Ești deja pe listă. Îți scriem când revine în stoc.',
			'You have successfully signed up! You will be notified when "%s" is back in stock.' => 'Gata. Îți scriem când revine în stoc „%s”.',
			'Successfully verified stock notifications for "%s".' => 'Gata. Îți scriem când revine în stoc „%s”.',
			'Successfully unsubscribed %1$s. You will not receive a notification when "%2$s" becomes available.' => 'Nu mai scriem la %1$s despre „%2$s”.',
			'Please wait a moment before signing up again.' => 'Așteaptă câteva secunde, apoi încearcă din nou.',
			'Great news: "{product_name}" is now available for purchase.' => '„{product_name}” se poate comanda din nou. Nu îl putem ține deoparte, deci e al celui care comandă primul.',
			'Join the "{product_name}" waitlist.' => 'Confirmă alerta pentru „{product_name}”',
			'Confirm sign-up' => 'Mai e un pas',
			'Please follow the link below to complete the sign-up process and join the "{product_name}" waitlist.' => 'Apasă butonul de mai jos și îți scriem când revine în stoc „{product_name}”.',
			'You have joined the "{product_name}" waitlist.' => 'Te anunțăm când revine „{product_name}”',
			'Sign-up successful' => 'Ești pe listă',
			'Thanks for joining the waitlist! You will hear from us again when "{product_name}" is back in stock.' => 'Îți scriem o singură dată, când „{product_name}” revine în stoc.',
			'This link will remain active for %s.' => 'Linkul este valabil %s.',
			"You have received this message because your e-mail address was used to sign up for stock notifications on our store. Wasn't you? Please get in touch with us if you keep receiving these messages." => 'Ai primit acest email pentru că adresa ta a fost lăsată pe pagina produsului. Dacă nu ai fost tu, ignoră-l: fără confirmare nu îți mai scriem.',
			'You have received this message because your e-mail address was used to sign up for stock notifications on our store.' => 'Ai primit acest email pentru că ai cerut să te anunțăm când revine produsul.',
			'To stop receiving these messages, %s to unsubscribe.' => 'Dacă te-ai răzgândit, %s ca să renunți.',
			'Create an account or log in with this email address to manage your notifications.' => 'Cu un cont pe această adresă îți vezi toate alertele.',
			'Manage notifications' => 'Vezi alertele',
			'Stock notifications' => 'Alerte de stoc', 'Active stock notifications' => 'Alerte active', 'Stock notifications awaiting confirmation' => 'Alerte neconfirmate', 'Date signed up' => 'Din data',
			'Back in stock notification cancelled.' => 'Am oprit alerta.', 'Back in stock notification for "%s" cancelled.' => 'Am oprit alerta pentru „%s”.',
			'Back in stock notification' => 'Alertă de stoc: produsul a revenit', 'Back in stock sign-up confirmation' => 'Alertă de stoc: înscriere reușită', 'Back in stock sign-up verification' => 'Alertă de stoc: confirmarea adresei',
		)[ $o ] ?? $t, 9, 2 );
	},
);
