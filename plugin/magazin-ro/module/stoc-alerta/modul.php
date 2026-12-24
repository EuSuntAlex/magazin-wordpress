<?php
/** Porneste alerta de stoc nativa din WooCommerce, cu confirmarea adresei de email. */
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Anunță-mă când revine în stoc', 'grup' => 'produs', 'descriere' => 'Pe produsele epuizate, clientul lasă emailul și primește un mesaj automat când revin. Lista e în WooCommerce > Notificări.',
	'setari' => array( 'confirmare' => array( 'eticheta' => 'Cere confirmarea emailului', 'tip' => 'da_nu', 'implicit' => 1 ) ),
	'porneste' => function () {
		add_filter( 'pre_option_woocommerce_customer_stock_notifications_allow_signups', fn() => 'yes' );
		add_filter( 'pre_option_woocommerce_customer_stock_notifications_require_double_opt_in', fn() => mro_set( 'stoc-alerta', 'confirmare' ) ? 'yes' : 'no' );
	},
);
