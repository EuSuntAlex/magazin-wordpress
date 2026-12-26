<?php
/**
 * Comenzi: wp magazin aplica client.json | wp magazin livrare client.json | wp magazin module | wp magazin porneste <modul> | wp magazin opreste <modul> | wp magazin demo <folder> | wp magazin demo_sterge | wp magazin meniu_din_categorii | wp magazin acasa | wp magazin verifica [--email=adresa] | wp magazin integrari client.json
 */
defined( 'ABSPATH' ) || exit;

class MRO_CLI {
	private string $baza = '';

	/** Comenzile ruleaza ca administrator: altfel WordPress nu leaga stilul de tema si curata continutul paginilor. */
	private function ca_admin(): void {
		$u = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID', 'orderby' => 'ID' ) );
		if ( ! $u ) { WP_CLI::error( 'Nu exista niciun administrator.' ); }
		wp_set_current_user( (int) $u[0] ); kses_remove_filters();
	}

	/** Listeaza modulele. */
	public function module( $a, $b ) {
		$r = array();
		foreach ( mro_module() as $s => $d ) { $r[] = array( 'modul' => $s, 'pornit' => mro_activ( $s ) ? 'da' : 'nu', 'grup' => $d['grup'], 'titlu' => $d['titlu'] ); }
		WP_CLI\Utils\format_items( $b['format'] ?? 'table', $r, array( 'modul', 'pornit', 'grup', 'titlu' ) );
	}
	/** Porneste module: wp magazin porneste puncte card-cadou */
	public function porneste( $a ) { $this->comuta( $a, true ); }
	/** Opreste module: wp magazin opreste puncte card-cadou */
	public function opreste( $a ) { $this->comuta( $a, false ); }
	private function comuta( $a, $v ) { foreach ( $a as $s ) { mro_comuta( $s, $v ) ? WP_CLI::log( "$s: " . ( $v ? 'pornit' : 'oprit' ) ) : WP_CLI::warning( "Nu exista modulul $s" ); } mro_activari(); }

	/**
	 * Aplica fisierul unui client: date firma, aspect, module, livrare, plati, TVA, pagini. Se poate rula din nou dupa ce schimbi ceva in fisier.
	 *
	 * ## OPTIONS
	 * <fisier>
	 */
	public function aplica( $a ) {
		$this->ca_admin();
		$j = json_decode( (string) file_get_contents( $a[0] ), true );
		if ( ! is_array( $j ) ) { WP_CLI::error( 'Fisierul nu este JSON corect: ' . json_last_error_msg() ); }
		$this->baza = dirname( realpath( $a[0] ) );
		$this->general( $j ); $this->module_si_setari( $j ); $this->magazin( $j ); $this->pagini( $j ); $this->aspect( $j['aspect'] ?? array() );
		if ( ! get_posts( array( 'post_type' => 'wp_navigation', 'numberposts' => 1 ) ) ) { $this->meniu( array() ); }
		$this->prima_pagina();
		mro_activari(); wc_delete_product_transients(); WP_CLI::success( 'Am aplicat ' . basename( $a[0] ) );
	}
	/**
	 * Aplica din fisierul clientului doar livrarea si platile: zonele, preturile, pragurile, ridicarea. Restul magazinului ramane cum e.
	 *
	 * ## OPTIONS
	 * <fisier>
	 */
	public function livrare( $a ) {
		$this->ca_admin(); $j = json_decode( (string) file_get_contents( $a[0] ), true ); if ( ! is_array( $j ) ) { WP_CLI::error( 'Fisierul nu este JSON corect: ' . json_last_error_msg() ); }
		$this->livrarea( $j ); $this->platile( $j ); mro_activari(); WP_CLI::success( 'Am aplicat livrarea din ' . basename( $a[0] ) );
	}
	/** Pluginurile cerute de fisierul clientului, unul pe rand: integrarile, cel al procesatorului de card si cele de care au nevoie functiile pornite (filtrul mro_integrari). Le instaleaza bin/instaleaza.sh. */
	public function integrari( $a ) {
		$j = json_decode( (string) file_get_contents( $a[0] ), true ) ?: array(); $p = function_exists( 'mro_procesatoare' ) ? array_intersect_key( mro_procesatoare(), array_flip( array_slice( $this->procesatoare( $j['plati'] ?? array() ), 0, 1 ) ) ) : array();
		foreach ( array_unique( array_merge( $j['integrari'] ?? array(), array_values( array_column( $p, 'plugin' ) ), (array) apply_filters( 'mro_integrari', array(), $j ) ) ) as $x ) { WP_CLI::line( $x ); }
	}
	/** Procesatoarele de card scrise la „plati”, in ordinea din fisier. */
	private function procesatoare( array $plati ): array { return function_exists( 'mro_procesatoare' ) ? array_values( array_intersect( $plati, array_keys( mro_procesatoare() ) ) ) : array(); }
	/** Alege procesatorul din fisier. Contul si cheile lui se scriu in panou. */
	private function card( array $plati ): void {
		$c = $this->procesatoare( $plati ); $l = function_exists( 'mro_procesatoare' ) ? mro_procesatoare() : array();
		foreach ( array_diff( $plati, array( 'ramburs', 'transfer' ), array_keys( $l ) ) as $x ) { WP_CLI::warning( "Plata necunoscuta in fisier: $x. Se pot scrie: " . implode( ', ', array_merge( array( 'ramburs', 'transfer' ), array_keys( $l ) ) ) . '.' . ( str_contains( $x, 'tbi' ) ? ' Pentru tbi bank porneste functia „rate”, cu "tbi": 1.' : '' ) ); }
		if ( count( $c ) > 1 ) { WP_CLI::warning( "Un magazin are un singur procesator de card: am pastrat {$l[ $c[0] ]['nume']}." ); }
		$acum = (string) ( get_option( 'mro_setari', array() )['plata-card']['procesator'] ?? '' );
		// O plata cu cardul care merge nu se opreste doar pentru ca fisierul nu o pomeneste.
		if ( ! $c ) { if ( isset( $l[ $acum ] ) ) { WP_CLI::warning( "Fisierul nu are plata cu cardul, dar in panou e ales {$l[ $acum ]['nume']} si asa ramane. Daca nu il mai vrei, alege acolo „Niciunul”, la Plata cu cardul." ); } return; }
		$s = get_option( 'mro_setari', array() ); $s['plata-card']['procesator'] = $c[0]; update_option( 'mro_setari', $s ); mro_comuta( 'plata-card', true ); $p = $l[ $c[0] ];
		if ( ! mro_procesator_pregateste() ) { WP_CLI::warning( "Plata prin {$p['nume']} cere pluginul {$p['plugin']}. Instaleaza-l, apoi aplica fisierul din nou." ); return; }
		if ( $p['lipsa']( $p['test']() ) ) { WP_CLI::log( "  Card prin {$p['nume']}: scrie cheile in panou, la WooCommerce > Setari > Plati" . ( $p['test']() ? '. Acum e pe modul de test' : '' ) . '.' ); }
	}
	/** Pune continutul primei pagini din modelul temei, doar daca pagina e goala: nu calca peste ce ai editat. */
	private function prima_pagina(): void {
		$id = (int) get_option( 'page_on_front' ); $p = $id && '' === trim( get_post( $id )->post_content ) ? WP_Block_Patterns_Registry::get_instance()->get_registered( 'magazin-baza/acasa' ) : null;
		if ( $p ) { wp_update_post( array( 'ID' => $id, 'post_content' => wp_slash( $p['content'] ) ) ); }
	}
	/** Rescrie prima pagina din modelul temei (pierzi ce ai editat in ea). Foloseste-o dupa ce schimbi modelul sau adaugi categorii. */
	public function acasa() { $this->ca_admin(); wp_update_post( array( 'ID' => (int) get_option( 'page_on_front' ), 'post_content' => '' ) ); clean_post_cache( (int) get_option( 'page_on_front' ) ); $this->prima_pagina(); WP_CLI::success( 'Prima pagina e rescrisa' ); }
	private function pune( array $o ) { foreach ( $o as $k => $v ) { update_option( $k, $v ); } }

	private function general( $j ) {
		$m = $j['magazin'] ?? array();
		$this->pune( array( 'blogname' => $m['nume'] ?? 'Magazin', 'blogdescription' => $m['slogan'] ?? '', 'timezone_string' => 'Europe/Bucharest', 'date_format' => 'j F Y', 'time_format' => 'H:i', 'start_of_week' => 1, 'permalink_structure' => '/%postname%/', 'default_comment_status' => 'closed', 'default_ping_status' => 'closed', 'default_pingback_flag' => '', 'users_can_register' => 0, 'blog_public' => empty( $m['indexare'] ) ? 0 : 1, 'uploads_use_yearmonth_folders' => 1 ) );
		$this->adresa( sanitize_email( ( $m['email'] ?? '' ) ?: ( $j['firma']['email'] ?? '' ) ), $m['nume'] ?? '' );
		// Din fabrica, WooCommerce nu il anunta pe client ca i-ai anulat comanda. Daca il opresti din panou, ramane oprit.
		if ( false === get_option( 'woocommerce_customer_cancelled_order_settings' ) ) { update_option( 'woocommerce_customer_cancelled_order_settings', array( 'enabled' => 'yes' ) ); }
		foreach ( get_posts( array( 'post_type' => 'page', 'numberposts' => -1, 'post_status' => 'any' ) ) as $p ) { if ( in_array( $p->post_title, array( 'Pagină exemplu', 'Sample Page' ), true ) ) { wp_delete_post( $p->ID, true ); } }
		foreach ( array( 'hello-world', 'salut-lume', 'sample-page', 'pagina-exemplu', 'refund_returns', 'privacy-policy', 'politica-de-confidentialitate' ) as $s ) { foreach ( array( 'post', 'page' ) as $t ) { $p = get_page_by_path( $s, OBJECT, $t ); if ( $p ) { $p->ID !== (int) ( get_option( 'mro_pagini', array() )['confidentialitate'] ?? 0 ) && wp_delete_post( $p->ID, true ); } } }
	}
	/**
	 * Adresa magazinului, peste tot unde ajunge un mesaj pentru el: site, contul de administrator, comenzi, retrageri, stoc.
	 * Adresele de proba (.test) se inlocuiesc in toate setarile. Adresa veche, daca era una reala, doar in locurile de mai jos: un destinatar
	 * adaugat de client din panou sau contul lui de la un procesator de plati raman cum sunt.
	 */
	private function adresa( string $noua, string $nume ): void {
		global $wpdb;
		if ( ! $noua ) { WP_CLI::warning( 'Lipseste adresa magazinului: completeaza magazin.email in fisier. Fara ea, comenzile si cererile de retragere nu ajung la nimeni.' ); return; }
		$vechi = array( (string) get_option( 'admin_email' ), (string) get_option( 'woocommerce_email_from_address' ) ); $de_schimbat = fn( $e ) => $e !== $noua && ( in_array( $e, $vechi, true ) || (bool) mro_adrese_proba( $e ) );
		$lista = fn( $l ) => implode( ', ', array_unique( array_map( fn( $e ) => $de_schimbat( $e ) ? $noua : $e, array_filter( array_map( 'trim', explode( ',', (string) $l ) ) ) ) ) ) ?: $noua;
		foreach ( array( 'send_site_admin_email_change_email', 'send_email_change_email' ) as $h ) { add_filter( $h, fn( $d, $v ) => $d && ! mro_adrese_proba( (string) ( is_array( $v ) ? $v['user_email'] : $v ) ), 10, 2 ); } // nu scrie la o adresa inventata ca a fost schimbata
		foreach ( $wpdb->get_col( mro_sql_optiuni_proba() ) as $o ) { $v = get_option( $o ); if ( ! is_object( $v ) ) { update_option( $o, map_deep( $v, fn( $x ) => is_string( $x ) ? str_ireplace( mro_adrese_proba( $x ), $noua, $x ) : $x ) ); } } // phpcs:ignore
		$this->pune( array( 'admin_email' => $lista( get_option( 'admin_email' ) ), 'woocommerce_email_from_address' => $noua, 'woocommerce_email_from_name' => $nume, 'woocommerce_stock_email_recipient' => $lista( get_option( 'woocommerce_stock_email_recipient' ) ) ) );
		foreach ( WC()->mailer()->get_emails() as $e ) {
			if ( $e->is_customer_email() || ! isset( $e->get_form_fields()['recipient'] ) ) { continue; }
			$s = (array) get_option( $e->get_option_key(), array() ); $s['recipient'] = $lista( $s['recipient'] ?? '' ); if ( in_array( $e->id, array( 'new_order', 'cancelled_order', 'failed_order' ), true ) ) { $s['enabled'] = 'yes'; } update_option( $e->get_option_key(), $s );
		}
		foreach ( get_users( array( 'role' => 'administrator' ) ) as $u ) {
			if ( ! $de_schimbat( $u->user_email ) ) { continue; }
			$r = email_exists( $noua ) ? new WP_Error( 'e', 'adresa e deja a altui cont' ) : wp_update_user( array( 'ID' => $u->ID, 'user_email' => $noua ) ); if ( is_wp_error( $r ) ) { WP_CLI::warning( "Contul {$u->user_login} a ramas cu {$u->user_email}: " . $r->get_error_message() ); }
		}
	}
	/**
	 * Verificarea de dinainte de lansare. Pe calculatorul tau se opreste doar la ce nu are voie sa plece spre client; pe gazduire, la orice ramane de facut.
	 *
	 * [--email=<adresa>]
	 * : Trimite acolo si un email de proba.
	 */
	public function verifica( $a = array(), $b = array() ) {
		if ( ! empty( $b['email'] ) ) { $r = mro_email_proba( (string) $b['email'] ); is_wp_error( $r ) ? WP_CLI::warning( 'Emailul de proba nu a plecat: ' . $r->get_error_message() ) : WP_CLI::log( "Am trimis un email de proba la {$b['email']}. Apasa butonul din el, ca sa stim ca ajunge." ); }
		$l = mro_verificare(); $rau = mro_local() ? array( 'opreste' ) : array( 'opreste', 'lansare' );
		foreach ( array( 'opreste' => 'De reparat acum', 'lansare' => mro_local() ? 'De facut pe gazduire, inainte sa deschizi magazinul' : 'De facut inainte sa deschizi magazinul', 'bine' => 'In regula' ) as $s => $t ) {
			$x = array_filter( $l, fn( $v ) => $s === $v['stare'] ); if ( ! $x ) { continue; } WP_CLI::log( "\n$t:" );
			foreach ( $x as $v ) { WP_CLI::log( ( 'bine' === $s ? '  ok  ' : '  -   ' ) . $v['titlu'] . ': ' . $v['text'] ); foreach ( $v['randuri'] ?? array() as $r ) { WP_CLI::log( "        $r" ); } }
		}
		WP_CLI::log( '' ); $n = count( array_filter( $l, fn( $v ) => in_array( $v['stare'], $rau, true ) ) );
		$n ? WP_CLI::error( mro_cate( $n, 'lucru de reparat.', 'lucruri de reparat.' ) ) : WP_CLI::success( mro_local() ? 'Nimic nu opreste exportul.' : 'Magazinul e gata de lansare.' );
	}
	private function module_si_setari( $j ) {
		$o = array(); foreach ( mro_module() as $s => $d ) { $o[ $s ] = (int) ( $j['module'][ $s ] ?? $d['implicit'] ); }
		foreach ( array_diff( array_keys( $j['module'] ?? array() ), array_keys( $o ) ) as $x ) { WP_CLI::warning( "Modul necunoscut in fisier: $x" ); }
		update_option( 'mro_module', $o );
		$s = get_option( 'mro_setari', array() ); $noi = $j['setari'] ?? array(); $noi['date-firma'] = ( $j['firma'] ?? array() ) + ( $noi['date-firma'] ?? array() );
		foreach ( $noi as $m => $l ) { foreach ( $l as $k => $v ) {
			$c = mro_module()[ $m ]['setari'][ $k ] ?? null; if ( ! $c ) { WP_CLI::warning( "Setare necunoscuta: $m.$k" ); continue; }
			// Fisierul clientului se trimite si se copiaza: o parola nu are ce cauta in el.
			if ( 'parola' === ( $c['tip'] ?? '' ) ) { WP_CLI::warning( "$m.$k e o parola si nu se ia din fisier. Sterge-o de acolo si scrie-o in panou, la Magazin > Functii." ); continue; }
			$s[ $m ][ $k ] = $v;
		} }
		update_option( 'mro_setari', $s ); mro_activari();
	}
	private function magazin( $j ) {
		$f = $j['firma'] ?? array(); $t = $j['tva'] ?? array();
		$this->pune( array(
			'woocommerce_store_address' => $f['sediu'] ?? '', 'woocommerce_default_country' => 'RO:' . ( $j['magazin']['judet'] ?? 'B' ), 'woocommerce_currency' => 'RON', 'woocommerce_currency_pos' => 'right_space', 'woocommerce_price_thousand_sep' => '.', 'woocommerce_price_decimal_sep' => ',', 'woocommerce_price_num_decimals' => 2,
			'woocommerce_weight_unit' => 'kg', 'woocommerce_dimension_unit' => 'cm', 'woocommerce_allowed_countries' => 'specific', 'woocommerce_ship_to_countries' => '', 'woocommerce_default_customer_address' => 'base',
			'woocommerce_enable_guest_checkout' => 'yes', 'woocommerce_enable_signup_and_login_from_checkout' => 'yes', 'woocommerce_enable_myaccount_registration' => 'yes', 'woocommerce_registration_generate_password' => 'no', 'woocommerce_registration_generate_username' => 'yes', 'woocommerce_enable_checkout_login_reminder' => 'yes',
			'woocommerce_enable_coupons' => 'yes', 'woocommerce_manage_stock' => 'yes', 'woocommerce_hold_stock_minutes' => 120, 'woocommerce_notify_low_stock_amount' => 3, 'woocommerce_enable_reviews' => 'yes', 'woocommerce_enable_review_rating' => 'yes', 'woocommerce_review_rating_required' => 'yes',
			'woocommerce_cart_redirect_after_add' => 'no', 'woocommerce_enable_ajax_add_to_cart' => 'yes', 'woocommerce_checkout_phone_field' => 'required', 'woocommerce_checkout_company_field' => 'optional', 'woocommerce_checkout_address_2_field' => 'hidden',
			// Comenzile stau in tabelele noi, sincronizate cu cele vechi: SmartBill si alte pluginuri romanesti inca citesc din cele vechi.
			'woocommerce_custom_orders_table_enabled' => 'yes', 'woocommerce_custom_orders_table_data_sync_enabled' => 'yes',
			'woocommerce_allow_tracking' => 'no', 'woocommerce_show_marketplace_suggestions' => 'no', 'woocommerce_coming_soon' => 'no', 'woocommerce_task_list_hidden' => 'yes', 'woocommerce_onboarding_profile' => array( 'skipped' => true ),
			'woocommerce_permalinks' => array( 'product_base' => '/produs/', 'category_base' => 'categorie', 'tag_base' => 'eticheta', 'attribute_base' => '', 'use_verbose_page_rules' => false ),
			'woocommerce_myaccount_orders_endpoint' => 'comenzi', 'woocommerce_myaccount_view_order_endpoint' => 'comanda', 'woocommerce_myaccount_edit_account_endpoint' => 'date-cont', 'woocommerce_myaccount_edit_address_endpoint' => 'adrese', 'woocommerce_myaccount_lost_password_endpoint' => 'parola-uitata', 'woocommerce_logout_endpoint' => 'iesire', 'woocommerce_myaccount_order_withdrawal_endpoint' => 'retragere', 'woocommerce_checkout_pay_endpoint' => 'plata', 'woocommerce_checkout_order_received_endpoint' => 'comanda-primita',
			'woocommerce_email_base_color' => $j['aspect']['culori']['primar'] ?? '#1f3fae', 'woocommerce_email_footer_text' => '{site_title}', 'woocommerce_calc_taxes' => empty( $t['platitor'] ) ? 'no' : 'yes', 'woocommerce_prices_include_tax' => 'yes', 'woocommerce_tax_display_shop' => 'incl', 'woocommerce_tax_display_cart' => 'incl', 'woocommerce_tax_total_display' => 'itemized',
		) );
		if ( ! empty( $t['platitor'] ) ) {
			global $wpdb; $clase = array( '' => (float) ( $t['cota'] ?? 21 ) ); if ( ! empty( $t['cota_redusa'] ) ) { if ( ! in_array( 'Cotă redusă', WC_Tax::get_tax_classes(), true ) ) { WC_Tax::create_tax_class( 'Cotă redusă', 'cota-redusa' ); } $clase['cota-redusa'] = (float) $t['cota_redusa']; }
			foreach ( $clase as $c => $v ) { foreach ( WC_Tax::get_rates_for_tax_class( $c ) as $r ) { if ( 'RO' === $r->tax_rate_country ) { WC_Tax::_delete_tax_rate( $r->tax_rate_id ); } } WC_Tax::_insert_tax_rate( array( 'tax_rate_country' => 'RO', 'tax_rate_state' => '', 'tax_rate' => $v, 'tax_rate_name' => 'TVA', 'tax_rate_priority' => 1, 'tax_rate_compound' => 0, 'tax_rate_shipping' => 1, 'tax_rate_order' => 0, 'tax_rate_class' => $c ) ); }
		}
		$this->livrarea( $j ); $this->platile( $j );
	}

	/** Judetele scrise in fisier cu codul sau cu numele lor, ca zone WooCommerce: „CJ”, „Cluj” => „RO:CJ”. */
	private function judete( array $l, string $zona ): array {
		$c = fn( $x ) => preg_replace( '/[^a-z]+/', '', strtolower( remove_accents( html_entity_decode( (string) $x, ENT_QUOTES, 'UTF-8' ) ) ) ); $t = array();
		foreach ( WC()->countries->get_states( 'RO' ) as $k => $n ) { $t[ $c( $n ) ] = $t[ strtolower( $k ) ] = "RO:$k"; } $r = array();
		foreach ( $l as $x ) { if ( isset( $t[ $c( $x ) ] ) ) { $r[] = $t[ $c( $x ) ]; } else { WP_CLI::warning( "Judet necunoscut la zona „{$zona}”: $x. Scrie codul („CJ”) sau numele („Cluj”)." ); } } return array_values( array_unique( $r ) );
	}
	/**
	 * Livrarea din fisierul clientului: zonele de la „zone”, apoi „România”, cu ce scrie direct sub „livrare”. WooCommerce o foloseste pe prima care se potriveste,
	 * deci cele cu judete si coduri postale stau inaintea tarii. Cele facute de noi se refac la fiecare aplicare; cele facute de mana, din panou, raman.
	 */
	private function livrarea( array $j ): void {
		$l = $j['livrare'] ?? array(); $t = $j['tva'] ?? array(); $tari = array_values( array_filter( (array) ( $l['tari'] ?? array( 'RO' ) ) ) );
		// In fisier scriem pretul final; WooCommerce il vrea fara TVA.
		$net = fn( $x ) => (string) round( (float) $x / ( empty( $t['platitor'] ) ? 1 : 1 + (float) ( $t['cota'] ?? 21 ) / 100 ), 4 );
		$ale = array_map( 'intval', (array) get_option( 'mro_zone', array() ) ); foreach ( WC_Shipping_Zones::get_zones() as $z ) { if ( 'România' === $z['zone_name'] || in_array( (int) $z['zone_id'], $ale, true ) ) { WC_Shipping_Zones::delete_zone( $z['zone_id'] ); } }
		$zone = array(); $nume = array( 'România' );
		foreach ( (array) ( $l['zone'] ?? array() ) as $z ) {
			$n = trim( (string) ( $z['nume'] ?? '' ) ); if ( '' === $n || in_array( $n, $nume, true ) ) { WP_CLI::warning( 'Fiecare zona de livrare are nevoie de un nume al ei: ' . ( $n ?: 'lipseste „nume”' ) . '. Am sarit-o.' ); continue; } $nume[] = $n;
			$jud = $this->judete( (array) ( $z['judete'] ?? array() ), $n ); $alte = array_values( array_diff( array_map( 'strtoupper', (array) ( $z['tari'] ?? array() ) ), array( 'RO' ) ) ); $cod = array_map( 'strval', (array) ( $z['coduri'] ?? array() ) );
			foreach ( array_diff( $alte, array_keys( WC()->countries->get_countries() ) ) as $x ) { WP_CLI::warning( "Tara necunoscuta la zona „{$n}”: $x. Se scrie codul din doua litere." ); } $alte = array_values( array_intersect( $alte, array_keys( WC()->countries->get_countries() ) ) );
			// O zona fara niciun loc s-ar potrivi oricui, deci ar schimba pretul pentru toata lumea.
			if ( ! $jud && ! $alte && ( ! $cod || ! empty( $z['judete'] ) || ! empty( $z['tari'] ) ) ) { WP_CLI::warning( "Zona „{$n}” nu are niciun judet, nicio tara si niciun cod postal bun. Am sarit-o." ); continue; }
			$locuri = array_merge( array_map( fn( $x ) => array( $x, 'state' ), $jud ), array_map( fn( $x ) => array( $x, 'country' ), $alte ), ! $jud && ! $alte ? array( array( 'RO', 'country' ) ) : array(), array_map( fn( $x ) => array( str_replace( array( '–', '-' ), '...', $x ), 'postcode' ), $cod ) );
			// O zona din tara ia de sus ce nu scrii la ea: pragul, ridicarea si, daca nu scrii niciun curier, livrarile. Una din alta tara are doar ce scrii.
			$liv = array( 'sameday', 'curier', ...self::CURIERI ); $iau = $alte && ! $jud ? array() : array_merge( array( 'gratuit_de_la', 'ridicare' ), array_filter( $liv, fn( $k ) => isset( $z[ $k ] ) ) ? array() : $liv );
			$zone[] = array( $n, $locuri, $z + array_intersect_key( $l, array_flip( $iau ) ) ); $tari = array_merge( $tari, $alte );
		}
		$zone[] = array( 'România', array( array( 'RO', 'country' ) ), $l );
		if ( ! empty( $l['sameday'] ) && function_exists( 'mro_sameday_e' ) && mro_sameday_e() ) {
			$s = get_option( 'mro_setari', array() ); $s['sameday'] = array( 'pret_acasa' => $l['sameday']['acasa'] ?? 0, 'pret_easybox' => $l['sameday']['easybox'] ?? 0 ) + ( $s['sameday'] ?? array() ); update_option( 'mro_setari', $s );
		}
		if ( array_filter( $zone, fn( $z ) => ! empty( $z[2]['sameday'] ) ) ) {
			if ( function_exists( 'mro_sameday_e' ) && mro_sameday_e() ) {
				// Contul si parola se pun in WooCommerce > Livrare > SamedayCourier, nu in fisierul clientului; aici nu se ating.
				mro_comuta( 'sameday', true ); update_option( 'woocommerce_samedaycourier_settings', get_option( 'woocommerce_samedaycourier_settings', array() ) + array( 'enabled' => 'yes', 'title' => 'Sameday', 'lockers_map' => 'yes', 'locker_max_items' => 5, 'estimated_cost' => 'no', 'host_country' => 'RO', 'is_testing' => 0, 'user' => '', 'password' => '' ) );
			} else { WP_CLI::warning( 'livrare.sameday cere pluginul: adauga samedaycourier-shipping la integrari.' ); foreach ( $zone as $i => $z ) { if ( ! empty( $z[2]['sameday'] ) && ! isset( $z[2]['curier'] ) ) { $zone[ $i ][2]['curier'] = array( 'pret' => $z[2]['sameday']['acasa'] ?? 0 ); } unset( $zone[ $i ][2]['sameday'] ); } }
		}
		$legati = $this->curieri( $zone, $l );
		// Ridicarea: un nume sau { nume, adresa, program, pastrare, plata }.
		$rid = $l['ridicare'] ?? ''; if ( is_array( $rid ) ) { $s = get_option( 'mro_setari', array() ); $s['ridicare'] = array_intersect_key( $rid, array_flip( array( 'adresa', 'program', 'pastrare', 'plata' ) ) ) + ( $s['ridicare'] ?? array() ); update_option( 'mro_setari', $s ); }
		$general = ( is_array( $rid ) ? (string) ( $rid['nume'] ?? '' ) : ( is_string( $rid ) ? $rid : '' ) ) ?: 'Ridicare personală'; $numele = fn( $r ) => is_array( $r ) && ! empty( $r['nume'] ) ? $r['nume'] : ( is_string( $r ) && '' !== $r ? $r : $general );
		$mici = array(); $mari = array(); foreach ( WC_Shipping_Zones::get_zones() as $z ) { if ( array_filter( $z['zone_locations'], fn( $x ) => in_array( $x->type, array( 'state', 'postcode' ), true ) ) ) { $mici[] = $z['zone_id']; } else { $mari[] = $z['zone_id']; } }
		$ids = array(); $toate = count( $zone );
		foreach ( $zone as $i => list( $n, $locuri, $x ) ) {
			$z = new WC_Shipping_Zone(); $z->set_zone_name( $n ); $z->set_zone_order( $i + ( $i === $toate - 1 ? count( $mici ) : 0 ) ); foreach ( $locuri as $o ) { $z->add_location( $o[0], $o[1] ); } $z->save(); $ids[] = $z->get_id(); $met = array(); $sd = $x['sameday'] ?? null;
			if ( $sd ) { $met[] = array( 'samedaycourier', $i === $toate - 1 ? array() : array_combine( array( 'pret_acasa', 'pret_easybox' ), array_map( fn( $c ) => (string) ( $sd[ $c ] ?? ( empty( $l['sameday'] ) ? 0 : '' ) ), array( 'acasa', 'easybox' ) ) ) ); } // gol = pretul general
			foreach ( $legati as $k => $c ) { foreach ( empty( $x[ $k ] ) ? array() : array( 'acasa', 'punct' ) as $fel ) {
				// Zona care ia preturile de sus le ia si cand le schimbi din panou: campul ei ramane gol. Una cu preturile ei nu are livrarea pe care n-o scrii, daca nici sus nu e.
				$sus = (float) ( $l[ $k ][ $fel ] ?? 0 ); $ale_ei = $i === $toate - 1 || $x[ $k ] === ( $l[ $k ] ?? null ) ? '' : (string) ( $x[ $k ][ $fel ] ?? '' ); if ( ( '' === $ale_ei ? $sus : (float) $ale_ei ) <= 0 ) { continue; }
				$m = $c->metoda( $fel ); if ( '' === $m ) { WP_CLI::warning( "Zona „{$n}”: livrarea la adresa prin {$c->nume} se poate adauga abia dupa ce pluginul lui descarca lista de curieri. Aplica apoi fisierul din nou." ); continue; } $met[] = array( $m, array( 'mro_pret' => $ale_ei ) + $c->instanta( $fel, (float) $net( '' === $ale_ei ? $sus : $ale_ei ) ) );
			} }
			if ( ! empty( $x['curier'] ) ) { $met[] = array( 'flat_rate', array( 'title' => $x['curier']['nume'] ?? 'Curier la adresă', 'cost' => $net( $x['curier']['pret'] ?? 0 ), 'tax_status' => 'taxable' ) ); }
			if ( ! empty( $x['gratuit_de_la'] ) ) { $met[] = array( 'free_shipping', array( 'title' => 'Transport gratuit', 'requires' => 'min_amount', 'min_amount' => (string) $x['gratuit_de_la'], 'ignore_discounts' => 'no' ) ); }
			if ( ! empty( $x['ridicare'] ) ) { $met[] = array( 'local_pickup', array( 'title' => $numele( $x['ridicare'] ), 'cost' => '', 'tax_status' => 'none' ) ); }
			foreach ( $met as $m ) { $id = $z->add_shipping_method( $m[0] ); if ( $m[1] ) { update_option( "woocommerce_{$m[0]}_{$id}_settings", $m[1] ); } }
			if ( ! array_diff( array_column( $met, 0 ), array( 'free_shipping' ) ) ) { WP_CLI::warning( "Zona „{$n}” nu are nicio livrare cu pret: de acolo nu se poate comanda sub pragul de transport gratuit." ); }
		}
		foreach ( $mici as $i => $id ) { $z = new WC_Shipping_Zone( $id ); $z->set_zone_order( $toate - 1 + $i ); $z->save(); } foreach ( $mari as $i => $id ) { $z = new WC_Shipping_Zone( $id ); $z->set_zone_order( $toate + count( $mici ) + $i ); $z->save(); }
		update_option( 'mro_zone', $ids, false ); $tari = array_values( array_unique( $tari ) ); $this->pune( array( 'woocommerce_specific_allowed_countries' => $tari ) );
		WC_Cache_Helper::get_transient_version( 'shipping', true ); if ( function_exists( 'mro_sameday_potriveste' ) ) { mro_sameday_potriveste(); } foreach ( $legati as $c ) { $c->potriveste(); }
		// O tara din care se poate comanda, dar in care nu livreaza nicio zona, il lasa pe client la jumatatea comenzii.
		foreach ( $tari as $x ) { if ( ! WC_Shipping_Zones::get_zone_matching_package( array( 'destination' => array( 'country' => $x, 'state' => '', 'postcode' => '' ) ) )->get_shipping_methods( true ) ) { WP_CLI::warning( "Tara $x e la livrare.tari, dar nicio zona nu livreaza acolo. Fa-i o zona, cu „tari”: [\"$x\"]." ); } }
		if ( array_diff( $tari, array( 'RO' ) ) && ! empty( $t['platitor'] ) ) { WP_CLI::warning( 'Vinzi si in afara tarii, iar cotele de TVA sunt puse doar pentru România. Cota pentru ' . implode( ', ', array_diff( $tari, array( 'RO' ) ) ) . ' o hotaraste contabilul; se scrie in WooCommerce > Setari > Taxe.' ); }
	}
	/** Curierii legati prin functia lor (module/cargus, gls, packeta, fan), cum se scriu la „livrare”: { "acasa": pret, "punct": pret }. */
	const CURIERI = array( 'cargus', 'gls', 'packeta', 'fan' );
	/** Porneste curierii ceruti de fisier si le scrie preturile generale: [cheie => MRO_Curier]. Contul se scrie in panou. Fara pluginul lui, ramane un curier obisnuit, cu acelasi pret. */
	private function curieri( array &$zone, array $l ): array {
		$r = array();
		foreach ( self::CURIERI as $k ) {
			if ( ! array_filter( $zone, fn( $z ) => ! empty( $z[2][ $k ] ) ) ) { continue; } $cl = 'MRO_' . ucfirst( $k ); $c = class_exists( $cl ) ? new $cl() : null;
			if ( ! $c || ! $c->e() ) {
				WP_CLI::warning( $c ? "livrare.$k cere pluginul lui: adauga $c->plugin la integrari." : "livrare.$k: functia lipseste din magazin." );
				foreach ( $zone as $i => $z ) { if ( ! empty( $z[2][ $k ]['acasa'] ) && empty( $z[2]['curier'] ) && empty( $z[2]['sameday'] ) ) { $zone[ $i ][2]['curier'] = array( 'pret' => $z[2][ $k ]['acasa'] ); } unset( $zone[ $i ][2][ $k ] ); } continue;
			}
			mro_comuta( $k, true ); $s = get_option( 'mro_setari', array() ); $s[ $k ] = array( 'pret_acasa' => (float) ( $l[ $k ]['acasa'] ?? 0 ), 'pret_punct' => (float) ( $l[ $k ]['punct'] ?? 0 ) ) + ( $s[ $k ] ?? array() ); update_option( 'mro_setari', $s );
			// Pornit chiar acum, inca nu si-a pus livrarile in WooCommerce, iar mai jos se pun in zone.
			if ( ! isset( mro_curieri_legati()[ $k ] ) ) { ( mro_module()[ $k ]['porneste'] )(); } $r[ $k ] = mro_curieri_legati()[ $k ];
		}
		return $r;
	}
	private function platile( array $j ): void {
		$p = $j['plati'] ?? array(); $f = $j['firma'] ?? array();
		update_option( 'woocommerce_cod_settings', array( 'enabled' => in_array( 'ramburs', $p, true ) ? 'yes' : 'no', 'title' => 'Ramburs, plată la livrare', 'description' => 'Plătești curierului, numerar sau cu cardul.', 'instructions' => 'Plătești la livrare.', 'enable_for_virtual' => 'no', 'enable_for_methods' => array() ) );
		update_option( 'woocommerce_bacs_settings', array( 'enabled' => in_array( 'transfer', $p, true ) ? 'yes' : 'no', 'title' => 'Transfer bancar', 'description' => 'Îți trimitem datele contului pe email. Pregătim comanda după ce ajung banii.', 'instructions' => 'Scrie numărul comenzii la detaliile plății.' ) );
		$this->card( $p );
		if ( ! empty( $f['iban'] ) ) { update_option( 'woocommerce_bacs_accounts', array( array( 'account_name' => $f['denumire'] ?? '', 'account_number' => '', 'sort_code' => '', 'bank_name' => $f['banca'] ?? '', 'iban' => $f['iban'], 'bic' => '' ) ) ); }
		if ( ! empty( $j['livrare']['ridicare'] ) && ! array_diff( $p, array( 'ramburs' ) ) && ! mro_set( 'ridicare', 'plata' ) ) { WP_CLI::warning( 'La ridicare nu se poate plati nimic: rambursul e doar pentru curier. Pune „transfer” sau un procesator de card la plati ori porneste plata pe loc, cu „plata”: 1 la livrare.ridicare (cere bon fiscal).' ); }
	}
	private function pagini( $j ) {
		$sc = fn( $s ) => "<!-- wp:shortcode -->[$s]<!-- /wp:shortcode -->";
		foreach ( array( 'shop' => array( 'magazin', 'Magazin', '' ), 'cart' => array( 'cos', 'Coșul tău', $sc( 'woocommerce_cart' ) ), 'checkout' => array( 'comanda', 'Finalizează comanda', $sc( 'woocommerce_checkout' ) ), 'myaccount' => array( 'contul-meu', 'Contul meu', $sc( 'woocommerce_my_account' ) ) ) as $k => $x ) {
			$id = (int) get_option( "woocommerce_{$k}_page_id" ); $d = array( 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => $x[0], 'post_title' => $x[1], 'post_content' => $x[2], 'comment_status' => 'closed' );
			if ( $id && get_post( $id ) ) { if ( ! get_post_meta( $id, '_mro_pus', true ) ) { wp_update_post( array( 'ID' => $id ) + $d ); } } else { $id = wp_insert_post( $d ); } update_post_meta( $id, '_mro_pus', 1 ); update_option( "woocommerce_{$k}_page_id", $id );
		}
		foreach ( glob( MRO_DIR . 'pagini/*.html' ) ?: array() as $f ) {
			$s = preg_replace( '/^\d+-/', '', basename( $f, '.html' ) ); $h = (string) file_get_contents( $f ); $t = preg_match( '/<!--\s*titlu:\s*(.+?)\s*-->\s*/', $h, $m ) ? $m[1] : ucfirst( $s ); $c = preg_replace( '/<!--\s*titlu:.+?-->\s*/', '', $h, 1 );
			// O pagina pe care nu a atins-o nimeni primeste textul nou din sablon; una editata ramane cum e.
			$p = get_post( mro_pagina( $s, $t, $c ) ); $urma = get_post_meta( $p->ID, '_mro_text', true ); $neatinsa = $urma ? md5( $p->post_content ) === $urma : $p->post_modified_gmt === $p->post_date_gmt;
			if ( $neatinsa && trim( $p->post_content ) !== trim( $c ) ) { wp_update_post( array( 'ID' => $p->ID, 'post_content' => wp_slash( $c ) ) ); WP_CLI::log( "  Text nou in pagina „{$p->post_title}”" ); } if ( $neatinsa ) { update_post_meta( $p->ID, '_mro_text', md5( get_post( $p->ID )->post_content ) ); }
		}
		$p = get_option( 'mro_pagini', array() );
		if ( isset( $p['termeni-si-conditii'] ) ) { update_option( 'woocommerce_terms_page_id', $p['termeni-si-conditii'] ); } if ( isset( $p['confidentialitate'] ) ) { update_option( 'wp_page_for_privacy_policy', $p['confidentialitate'] ); }
		$this->pune( array( 'woocommerce_checkout_privacy_policy_text' => 'Folosim datele tale ca să livrăm comanda. Detalii în [privacy_policy].', 'woocommerce_registration_privacy_policy_text' => 'Folosim datele tale pentru contul din magazin. Detalii în [privacy_policy].', 'woocommerce_checkout_terms_and_conditions_checkbox_text' => 'Am citit și accept [terms]' ) );
		$ac = mro_pagina( 'acasa', 'Acasă', '' ); $bl = mro_pagina( 'jurnal', 'Jurnal', '' ); $this->pune( array( 'show_on_front' => 'page', 'page_on_front' => $ac, 'page_for_posts' => $bl ) );
	}
	private function aspect( $a ) {
		$tema = 'magazin-baza'; if ( get_template() !== $tema && wp_get_theme( $tema )->exists() ) { switch_theme( $tema ); } // tema clientului are aceeasi baza, deci ramane pornita
		if ( ! wp_is_block_theme() ) { return; }
		$g = array( 'version' => WP_Theme_JSON::LATEST_SCHEMA, 'isGlobalStylesUserThemeJSON' => true ); $f = get_theme_file_path( 'styles/' . sanitize_file_name( $a['stil'] ?? '' ) . '.json' );
		if ( ! empty( $a['stil'] ) && is_file( $f ) ) { $v = json_decode( (string) file_get_contents( $f ), true ); $g += array_intersect_key( $v, array( 'settings' => 1, 'styles' => 1 ) ); } elseif ( ! empty( $a['stil'] ) && 'cobalt' !== $a['stil'] ) { WP_CLI::warning( "Nu exista stilul {$a['stil']}" ); }
		if ( ! empty( $a['culori'] ) ) {
			$paleta = fn( $d ) => is_file( "$d/theme.json" ) ? array_column( json_decode( (string) file_get_contents( "$d/theme.json" ), true )['settings']['color']['palette'] ?? array(), null, 'slug' ) : array();
			$baza = array_values( array_merge( $paleta( get_template_directory() ), $paleta( get_stylesheet_directory() ) ) ); $pal = $g['settings']['color']['palette']['theme'] ?? $g['settings']['color']['palette'] ?? $baza;
			foreach ( $pal as &$c ) { $c['color'] = $a['culori'][ $c['slug'] ] ?? $c['color']; } unset( $c ); $g['settings']['color']['palette'] = array( 'theme' => $pal );
		} elseif ( isset( $g['settings']['color']['palette'][0] ) ) { $g['settings']['color']['palette'] = array( 'theme' => $g['settings']['color']['palette'] ); }
		if ( isset( $g['settings']['typography']['fontFamilies'][0] ) ) { $g['settings']['typography']['fontFamilies'] = array( 'theme' => $g['settings']['typography']['fontFamilies'] ); }
		foreach ( array( 'raza' => 'raza', 'raza_buton' => 'raza-buton', 'poza' => 'poza' ) as $k => $s ) { if ( isset( $a[ $k ] ) ) { $g['settings']['custom'][ 'raza-buton' === $s ? 'razaButon' : $s ] = $a[ $k ]; } }
		WP_Theme_JSON_Resolver::clean_cached_data(); $id = WP_Theme_JSON_Resolver::get_user_global_styles_post_id(); if ( ! $id ) { WP_CLI::error( 'Nu am putut salva stilul.' ); } wp_update_post( array( 'ID' => $id, 'post_content' => wp_slash( wp_json_encode( $g, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) ) ); WP_Theme_JSON_Resolver::clean_cached_data(); wp_clean_theme_json_cache();
		foreach ( array( 'logo' => 'site_logo', 'iconita' => 'site_icon' ) as $k => $o ) { if ( ! empty( $a[ $k ] ) ) { $x = str_starts_with( $a[ $k ], '/' ) ? $a[ $k ] : $this->baza . '/' . $a[ $k ]; if ( is_file( $x ) ) { $m = mro_importa_poza( $x, get_bloginfo( 'name' ) ); update_option( $o, $m ); if ( 'logo' === $k ) { set_theme_mod( 'custom_logo', $m ); } } else { WP_CLI::warning( "Nu gasesc fisierul $x" ); } } }
	}

	/** Pune produsele demo din <folder>/produse.json. Le sterge cu: wp magazin demo_sterge */
	public function demo( $a ) {
		$this->ca_admin();
		$d = rtrim( $a[0], '/' ); $j = json_decode( (string) file_get_contents( "$d/produse.json" ), true ); if ( ! $j ) { WP_CLI::error( 'produse.json lipseste sau nu e corect' ); }
		if ( wc_get_products( array( 'limit' => 1, 'return' => 'ids' ) ) && empty( get_option( 'mro_demo' ) ) ) { WP_CLI::error( 'Magazinul are deja produse; nu amestec demo cu date reale.' ); }
		$ids = get_option( 'mro_demo', array() ); if ( $ids ) { WP_CLI::log( 'Demo exista deja.' ); $this->demo_traduceri( $d ); return; }
		foreach ( $j['atribute'] as $n => $x ) {
			if ( ! taxonomy_exists( "pa_$n" ) ) { wc_create_attribute( array( 'name' => $x['nume'], 'slug' => $n, 'has_archives' => true ) ); register_taxonomy( "pa_$n", 'product' ); }
			foreach ( $x['valori'] as $s => $v ) { $t = wp_insert_term( $v[0], "pa_$n", array( 'slug' => $s ) ); if ( ! is_wp_error( $t ) && ! empty( $v[1] ) ) { update_term_meta( $t['term_id'], '_mro_culoare', $v[1] ); } }
		}
		$cat = array(); $img = array(); $poza = function ( $f, $alt ) use ( $d, &$img ) { return $img[ $f ] = $img[ $f ] ?? mro_importa_poza( "$d/foto/$f", $alt ); };
		foreach ( $j['categorii'] as $s => $c ) { $t = wp_insert_term( $c['nume'], 'product_cat', array( 'slug' => $s, 'description' => $c['descriere'] ) ); $cat[ $s ] = is_wp_error( $t ) ? (int) $t->get_error_data() : $t['term_id']; update_term_meta( $cat[ $s ], 'thumbnail_id', $poza( $c['poza'], $c['nume'] ) ); update_term_meta( $cat[ $s ], 'order', count( $cat ) ); }
		$harta = array();
		foreach ( $j['produse'] as $x ) {
			$var = $x['variante'] ?? array(); $p = $var ? new WC_Product_Variable() : new WC_Product_Simple();
			$p->set_name( $x['nume'] ); $p->set_slug( $x['slug'] ); $p->set_short_description( $x['scurt'] ); $p->set_description( $x['lung'] ); $p->set_category_ids( array( $cat[ $x['categorie'] ] ) ); $p->set_sku( $x['sku'] ); $p->set_weight( $x['greutate'] ?? '' ); $p->set_featured( ! empty( $x['recomandat'] ) );
			if ( ! empty( $x['dim'] ) ) { list( $l, $w, $h ) = $x['dim']; $p->set_length( $l ); $p->set_width( $w ); $p->set_height( $h ); }
			$foto = $x['foto']; $p->set_image_id( $poza( $foto[0], $x['nume'] ) ); $p->set_gallery_image_ids( array_map( fn( $f ) => $poza( $f, $x['nume'] ), array_slice( $foto, 1 ) ) );
			$at = array(); foreach ( $x['atribute'] ?? array() as $n => $v ) { $q = new WC_Product_Attribute(); $q->set_id( wc_attribute_taxonomy_id_by_name( "pa_$n" ) ); $q->set_name( "pa_$n" ); $q->set_options( array_map( fn( $s ) => get_term_by( 'slug', $s, "pa_$n" )->term_id, (array) $v ) ); $q->set_visible( true ); $q->set_variation( $var && 'culoare' === $n ); $at[] = $q; } $p->set_attributes( $at );
			foreach ( $x['meta'] ?? array() as $k => $v ) { $p->update_meta_data( $k, $v ); }
			if ( ! $var ) { $p->set_regular_price( $x['pret'] ); if ( isset( $x['redus'] ) ) { $p->set_sale_price( $x['redus'] ); $p->set_date_on_sale_to( isset( $x['redus_zile'] ) ? time() + $x['redus_zile'] * DAY_IN_SECONDS : null ); } if ( ! empty( $x['virtual'] ) ) { $p->set_virtual( true ); } else { $p->set_manage_stock( true ); $p->set_stock_quantity( $x['stoc'] ?? 20 ); } }
			$id = $p->save(); $ids[] = $id; $harta[ $x['slug'] ] = $id;
			foreach ( $var as $s => $v ) { $w = new WC_Product_Variation(); $w->set_parent_id( $id ); $w->set_attributes( array( 'pa_culoare' => $s ) ); $w->set_regular_price( $v['pret'] ?? $x['pret'] ); if ( isset( $v['redus'] ) ) { $w->set_sale_price( $v['redus'] ); } $w->set_manage_stock( true ); $w->set_stock_quantity( $v['stoc'] ?? 12 ); $w->set_image_id( $poza( $v['foto'], $x['nume'] ) ); $w->set_sku( $x['sku'] . '-' . strtoupper( substr( $s, 0, 3 ) ) ); $ids[] = $w->save(); $harta[ $x['slug'] . '/' . $s ] = $w->get_id(); }
			if ( $var ) { $p = wc_get_product( $id ); $p->set_default_attributes( array( 'pa_culoare' => array_key_first( $var ) ) ); $p->save(); WC_Product_Variable::sync( $id ); }
			WP_CLI::log( '  ' . $x['nume'] );
		}
		foreach ( $j['produse'] as $x ) { $p = wc_get_product( $harta[ $x['slug'] ] ); if ( ! empty( $x['impreuna'] ) ) { $p->update_meta_data( '_mro_impreuna', array_map( fn( $s ) => $harta[ $s ], $x['impreuna'] ) ); $p->update_meta_data( '_mro_impreuna_proc', 10 ); } if ( ! empty( $x['cross'] ) ) { $p->set_cross_sell_ids( array_map( fn( $s ) => $harta[ $s ], $x['cross'] ) ); } $p->save(); }
		foreach ( $j['jurnal'] ?? array() as $x ) { $ids[] = $n = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => $x['titlu'], 'post_excerpt' => $x['scurt'], 'post_content' => $x['text'] ) ); set_post_thumbnail( $n, $poza( $x['poza'], $x['titlu'] ) ); }
		$this->meniu( $cat ); wp_update_post( array( 'ID' => (int) get_option( 'page_on_front' ), 'post_content' => '' ) ); $this->prima_pagina(); update_option( 'mro_demo', array_merge( $ids, array_values( $img ) ) ); if ( function_exists( 'mro_feed_scrie' ) ) { mro_feed_scrie(); } $this->demo_traduceri( $d ); WP_CLI::success( count( $j['produse'] ) . ' produse demo' );
	}
	/** Produsele demo si in celelalte limbi: traduceri-<limba>.json, langa produse.json. */
	private function demo_traduceri( string $d ) {
		if ( ! mro_activ( 'limbi' ) || ! function_exists( 'mro_limbi_scrie' ) ) { return; } mro_activari(); $puse = array();
		foreach ( glob( "$d/traduceri-*.json" ) ?: array() as $f ) { $l = substr( basename( $f, '.json' ), strlen( 'traduceri-' ) ); $t = json_decode( (string) file_get_contents( $f ), true ); if ( is_array( $t ) && mro_limbi_locale( $l ) ) { list( $n ) = mro_limbi_scrie( $l, $t ); $puse[ $l ] = array_keys( $t ); WP_CLI::log( "  $n texte demo, traduse ($l)" ); } }
		update_option( 'mro_demo_traduceri', $puse, false );
	}
	private function meniu( $cat ) {
		$l = ''; $e = fn( $t, $u, $k = 'custom', $ty = 'custom', $id = 0 ) => '<!-- wp:navigation-link ' . wp_json_encode( array( 'label' => $t, 'type' => $ty, 'id' => $id ?: null, 'url' => $u, 'kind' => $k ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . ' /-->';
		foreach ( $cat as $id ) { $t = get_term( $id, 'product_cat' ); if ( $t && $t->count ) { $l .= $e( $t->name, get_term_link( $t ), 'taxonomy', 'product_cat', $id ); } }
		$l = $l ?: $e( 'Magazin', wc_get_page_permalink( 'shop' ) ); $l .= $e( 'Jurnal', get_permalink( get_option( 'page_for_posts' ) ) ); $v = get_posts( array( 'post_type' => 'wp_navigation', 'numberposts' => 1 ) );
		wp_insert_post( array( 'ID' => $v[0]->ID ?? 0, 'post_type' => 'wp_navigation', 'post_status' => 'publish', 'post_title' => 'Meniu principal', 'post_content' => wp_slash( $l ) ) );
	}
	/** Reface meniul din categoriile magazinului. */
	public function meniu_din_categorii() { $this->meniu( get_terms( array( 'taxonomy' => 'product_cat', 'parent' => 0, 'hide_empty' => true, 'fields' => 'ids', 'exclude' => array( (int) get_option( 'default_product_cat' ) ) ) ) ); WP_CLI::success( 'Meniul e gata' ); }
	/** Sterge doar produsele, articolele si pozele puse de demo. */
	public function demo_sterge() { foreach ( get_option( 'mro_demo', array() ) as $id ) { $p = wc_get_product( $id ); $p ? $p->delete( true ) : wp_delete_post( $id, true ); }
		if ( function_exists( 'mro_limbi_scrie' ) && mro_activ( 'limbi' ) ) { foreach ( (array) get_option( 'mro_demo_traduceri', array() ) as $l => $k ) { mro_limbi_scrie( (string) $l, array_fill_keys( (array) $k, '' ) ); } } delete_option( 'mro_demo_traduceri' ); delete_option( 'mro_demo' ); WP_CLI::success( 'Am sters demo-ul' );
	}
}

function mro_importa_poza( string $f, string $alt ): int {
	require_once ABSPATH . 'wp-admin/includes/image.php'; require_once ABSPATH . 'wp-admin/includes/file.php'; require_once ABSPATH . 'wp-admin/includes/media.php';
	if ( ! is_file( $f ) ) { WP_CLI::warning( "Lipseste poza $f" ); return 0; }
	$tmp = wp_tempnam( basename( $f ) ); copy( $f, $tmp ); $id = media_handle_sideload( array( 'name' => basename( $f ), 'tmp_name' => $tmp ), 0, $alt );
	if ( is_wp_error( $id ) ) { WP_CLI::warning( basename( $f ) . ': ' . $id->get_error_message() ); return 0; } update_post_meta( $id, '_wp_attachment_image_alt', $alt ); return $id;
}
WP_CLI::add_command( 'magazin', 'MRO_CLI' );
