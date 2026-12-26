<?php
/**
 * Garantia legala si eticheta GARAN, obligatorii din 27 septembrie 2026: OUG 18/2026 si Regulamentul (UE) 2025/1960.
 * Fisierele .svg sunt cele oficiale, de pe commission.europa.eu, nemodificate pe disc. In eticheta se completeaza doar
 * cele trei campuri permise: anii, marca si modelul. Fontul cerut (Inter) vine cu WooCommerce.
 */
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_garan' ) ) {
	/** Garantia producatorului peste doi ani: [ani, marca, model] sau null. */
	function mro_garan( WC_Product $p ): ?array {
		$p = $p->is_type( 'variation' ) ? wc_get_product( $p->get_parent_id() ) : $p; $a = $p ? (int) $p->get_meta( '_mro_garan_ani' ) : 0;
		if ( $a <= 2 ) { return null; }
		$b = taxonomy_exists( 'product_brand' ) ? wp_get_post_terms( $p->get_id(), 'product_brand', array( 'fields' => 'names' ) ) : array();
		$marca = trim( (string) $p->get_meta( '_mro_garan_marca' ) ) ?: ( is_wp_error( $b ) ? '' : ( $b[0] ?? '' ) );
		return '' === $marca ? null : array( $a, $marca, trim( (string) $p->get_meta( '_mro_garan_model' ) ) ?: $p->get_sku() );
	}
	/** Eticheta oficiala, cu campurile completate. Clasele si ID-urile primesc un prefix, ca doua etichete din aceeasi pagina sa nu se amestece. */
	function mro_garan_svg( array $g, bool $mic = false ): string {
		$s = (string) file_get_contents( __DIR__ . ( $mic ? '/garan-mic.svg' : '/garan.svg' ) ); $u = wp_unique_id( 'garan-' ); // phpcs:ignore
		// Un text mai lung decat locul lui se strange pe latime, nu iese din eticheta.
		$text = fn( $t, $max, $lat ) => mb_strlen( $t ) > $max ? array( ' textLength="' . $lat . '" lengthAdjust="spacingAndGlyphs"', esc_html( $t ) ) : array( '', esc_html( $t ) );
		list( $a, $m ) = $text( $g[1], 30, 145 ); list( $b, $n ) = $text( $g[2], 20, 100 );
		$s = strtr( preg_replace( '/^.*?<svg /s', '<svg role="img" aria-label="' . esc_attr( "Eticheta europeană GARAN: garanția producătorului, {$g[0]} ani, marca {$g[1]}, model {$g[2]}" ) . '" ', $s ), array(
			'<tspan x="0" y="0">Brand/</tspan><tspan class="cls-19" x="28.34" y="0">T</tspan><tspan class="cls-22" x="33.61" y="0">rademark</tspan>' => "<tspan x=\"0\" y=\"0\"$a>$m</tspan>",
			'transform="translate(196.75 74.52)"><tspan x="0" y="0">Model identifier</tspan>' => "transform=\"translate(262.97 74.52)\" text-anchor=\"end\"><tspan x=\"0\" y=\"0\"$b>$n</tspan>",
			'>XX<' => '>' . (int) $g[0] . '<',
		) );
		return str_replace( array( 'cls-', 'clippath' ), array( "$u-c", "$u-p" ), $s );
	}
	/** Varianta mica se vede in pagina; la primul clic apare eticheta intreaga, cum cere anexa II din regulament. Merge si fara JavaScript. */
	function mro_garan_html( WC_Product $p ): string {
		$g = mro_garan( $p ); if ( ! $g ) { return ''; }
		static $font = false; $f = $font ? '' : '<style>@font-face{font-family:Inter;src:url("' . esc_url( plugins_url( 'assets/fonts/Inter-VariableFont_slnt,wght.woff2', WC_PLUGIN_FILE ) ) . '") format("woff2");font-weight:300 900;font-display:swap}</style>'; $font = true;
		return $f . '<details class="mro-garan"><summary>' . mro_garan_svg( $g, true ) . '</summary>' . mro_garan_svg( $g ) . '</details>';
	}
	/** Notificarea se publica nemodificata, deci fiecare limba are fisierul ei oficial. Ucraineana si rusa, care nu sunt limbi ale Uniunii, o primesc in engleza. */
	function mro_garantie_limba(): string { return is_file( __DIR__ . '/notificare-' . mro_limba() . '.svg' ) ? mro_limba() : 'en'; }
	function mro_garantie_notificare( bool $lenes = true ): string {
		$l = mro_garantie_limba();
		return '<img class="mro-notificare" src="' . esc_url( MRO_URL . "module/garantie/notificare-$l.svg" ) . '" width="595" height="842"' . ( $lenes ? ' loading="lazy"' : '' ) . ' alt="Garanția legală: notificarea oficială a Uniunii Europene. ' . esc_attr( wp_strip_all_tags( implode( ' ', mro_garantie_text() ) ) ) . '">';
	}
	/** Textul notificarii oficiale, cuvant cu cuvant, pentru email si pentru cititoarele de ecran. */
	function mro_garantie_text(): array {
		return array(
			'Protecția oferită de garanția legală minimă de doi ani pentru bunurile vândute în Uniunea Europeană.',
			'Consumatorii își pot exercita drepturile în baza garanției legale de conformitate, de exemplu în cazul în care bunurile nu corespund descrierii sau nu funcționează astfel cum a fost prevăzut.',
			'Vânzătorii sunt răspunzători pentru orice neconformitate care exista în momentul livrării bunurilor și care este constatată în timpul perioadei de garanție legală. Vânzătorii care se află într-o astfel de situație au obligația să ofere repararea gratuită sau înlocuirea gratuită a bunului în cauză; în unele cazuri, o reducere de preț sau rambursarea integrală.',
			'Ce puteți face dacă bunurile primite sunt neconforme: contactați-l cât mai curând posibil pe vânzător pentru a-i semnala problema; furnizați o dovadă care să ateste achiziționarea bunului, de exemplu o chitanță, o factură sau un extras de cont.',
			'În unele țări, perioada de garanție legală este mai lungă. Pentru bunurile de ocazie, se poate aplica o perioadă mai scurtă, însă aceasta nu poate fi mai mică de un an.',
		);
	}
}
return array(
	'titlu' => 'Garanția legală și eticheta GARAN', 'grup' => 'legal',
	'descriere' => 'Obligatorie din 27 septembrie 2026. Notificarea europeană despre garanția legală, în limba paginii, pe pagina ei și pe fiecare produs. La produsele cu garanție a producătorului mai lungă de 2 ani apare eticheta oficială GARAN.',
	'activare' => fn() => mro_pagina( 'garantia-legala', 'Garanția legală', '<!-- wp:shortcode -->[garantie_legala]<!-- /wp:shortcode -->' ),
	'porneste' => function () {
		add_shortcode( 'garantie_legala', fn() => '<p>Ceva nu e în regulă cu produsul? Scrie-ne la ' . do_shortcode( '[firma camp="email"]' ) . ', cu numărul comenzii.</p>' . mro_garantie_notificare( false ) . '<p><a href="https://europa.eu/youreurope/citizens/consumers/shopping/guarantees/index_' . esc_attr( mro_garantie_limba() ) . '.htm" rel="noopener">Garanții și returnări, pe portalul „Europa ta”</a></p>' );
		add_action( 'mro_zona_produs-cos', function ( $p ) {
			if ( ! $p || $p->is_virtual() || $p->is_type( 'external' ) ) { return; }
			echo mro_garan_html( $p ) . '<details class="mro-garantie"><summary>Garanție legală de conformitate: cel puțin 2 ani</summary>' . mro_garantie_notificare() . '</details>'; // phpcs:ignore
		}, 40 );
		// Pe temele fara lista „Legal” in subsol.
		add_action( 'mro_zona_subsol', fn() => current_theme_supports( 'magazin-ro-zone' ) ? null : print '<a class="mro-link" href="' . esc_url( mro_pagina_url( 'garantia-legala' ) ) . '">Garanția legală</a>', 12 );
		add_action( 'woocommerce_product_options_general_product_data', function () {
			global $product_object; $g = $product_object ? (int) $product_object->get_meta( '_mro_garan_ani' ) : 0; echo '<div class="options_group">';
			woocommerce_wp_text_input( array( 'id' => '_mro_garan_ani', 'label' => 'Garanția producătorului (ani)', 'type' => 'number', 'custom_attributes' => array( 'min' => 0, 'step' => 1 ), 'desc_tip' => true, 'description' => 'Doar dacă producătorul oferă gratuit, pentru tot produsul, o garanție de durabilitate mai lungă de 2 ani. Atunci apare eticheta europeană GARAN.' ) );
			woocommerce_wp_text_input( array( 'id' => '_mro_garan_marca', 'label' => 'Marca de pe etichetă', 'desc_tip' => true, 'description' => 'Marca producătorului. Gol = brandul ales la produs. Fără marcă, eticheta nu apare.' ) );
			woocommerce_wp_text_input( array( 'id' => '_mro_garan_model', 'label' => 'Modelul de pe etichetă', 'desc_tip' => true, 'description' => 'Codul de model dat de producător. Gol = codul SKU.' ) );
			if ( $g > 2 && ! mro_garan( $product_object ) ) { echo '<p class="form-field" style="color:#b32d2e">Eticheta GARAN nu apare încă: completează marca.</p>'; } elseif ( $g > 0 && $g <= 2 ) { echo '<p class="form-field">Eticheta GARAN e doar pentru garanții mai lungi de 2 ani.</p>'; }
			echo '</div>';
		} );
		add_action( 'woocommerce_admin_process_product_object', function ( $p ) { foreach ( array( '_mro_garan_ani', '_mro_garan_marca', '_mro_garan_model' ) as $k ) { if ( isset( $_POST[ $k ] ) ) { $p->update_meta_data( $k, '_mro_garan_ani' === $k ? ( absint( $_POST[ $k ] ) ?: '' ) : mro_cere( $k ) ); } } } ); // phpcs:ignore
		add_filter( 'mro_csv', fn( $l ) => $l + array( '_mro_garan_ani' => array( 'Garanția producătorului (ani)' ), '_mro_garan_marca' => array( 'Marca garanției' ), '_mro_garan_model' => array( 'Modelul garanției' ) ) );
	},
);
