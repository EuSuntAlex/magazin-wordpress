<?php
/**
 * Ghidul din panou: cum pregatesti o comanda, faci un AWB, dai banii inapoi, adaugi un produs. Pasii se schimba dupa functiile pornite si dupa ce are voie omul
 * care citeste. Un nume de buton sau de camp se scrie intre <b> si </b>, exact ca pe ecran: testele il cauta acolo.
 */
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Ghid în panou', 'grup' => 'tehnic', 'descriere' => 'Pagina Magazin > Ghid: cum pregătești o comandă, faci un AWB, dai banii înapoi sau adaugi un produs. Pașii se potrivesc cu funcțiile pornite și cu drepturile celui care citește. Angajații îl au direct în meniu.',
	'porneste' => function () {
		if ( ! is_admin() ) { return; } require_once __DIR__ . '/teme.php';
		// Meniul Magazin se deschide doar cu drept la setari, deci angajatul primeste ghidul ca meniu al lui.
		add_action( 'admin_menu', function () { if ( current_user_can( 'manage_woocommerce' ) ) { add_submenu_page( 'magazin-ro', 'Ghid', 'Ghid', 'manage_woocommerce', 'mro-ghid', 'mro_ghid_pagina', 1 ); } else { add_menu_page( 'Ghid', 'Ghid', 'edit_shop_orders', 'mro-ghid', 'mro_ghid_pagina', 'dashicons-book-alt', 56.5 ); } }, 12 );
		add_action( 'mro_azi_jos', fn() => print '<p><a href="' . esc_url( admin_url( 'admin.php?page=mro-ghid' ) ) . '">Ghid: cum pregătești o comandă, faci un AWB sau dai banii înapoi</a></p>' );
	},
);
