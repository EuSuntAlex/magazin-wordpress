<?php
/** Feedurile: ce produse intra, campurile pentru Google (le citesc si Meta, si TikTok), cele pentru Compari, scrierea si descarcarea fisierelor. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_feed_scrie' ) ) { return; }

function mro_feed_cale( string $nume = 'produse' ): string { return wp_upload_dir( null, false )['basedir'] . "/magazin-ro/feed-$nume.xml"; }
/** Fisierele pornite: numele => functia care da campurile unui produs. */
function mro_feeduri(): array { return array( 'produse' => 'mro_feed_google' ) + ( mro_set( 'feed-produse', 'compari' ) ? array( 'compari' => 'mro_feed_compari' ) : array() ); }
/** Ce schimba toate produsele deodata: setarile, livrarea, promotiile zilei, vacanta. Cand e altul decat la ultima scriere, fisierele se refac la descarcare. */
function mro_feed_semn(): string {
	$s = (array) get_option( 'mro_setari', array() );
	return md5( wp_json_encode( array( MRO_VERSIUNE, get_option( 'mro_module' ), $s['feed-produse'] ?? '', $s['livrare-estimata'] ?? '', function_exists( 'mro_livrari' ) ? mro_livrari() : '', function_exists( 'mro_promotii' ) && mro_activ( 'promotii' ) ? mro_promotii() : '', mro_comenzi_oprite(), get_woocommerce_currency(), wc_tax_enabled(), home_url() ) ) );
}

function mro_feed_text( $h ): string { return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( strip_shortcodes( (string) $h ) ), ENT_QUOTES, 'UTF-8' ) ) ); }
function mro_feed_numar( $v ): string { return number_format( (float) $v, 2, '.', '' ); }
function mro_feed_brand( $p ): string { $t = taxonomy_exists( 'product_brand' ) ? wc_get_product_terms( $p->get_id(), 'product_brand', array( 'fields' => 'names' ) ) : array(); return mro_feed_text( $t[0] ?? mro_set( 'feed-produse', 'brand' ) ); }
function mro_feed_descriere( WC_Product $b, WC_Product $p ): string { return mb_substr( mro_feed_text( $p->get_description() ?: $b->get_description() ?: $b->get_short_description() ?: $p->get_name() ), 0, 5000 ); }
/** „Pentru masă > Farfurii” */
function mro_feed_categorie( WC_Product $b ): string {
	$l = wc_get_product_terms( $b->get_id(), 'product_cat', array( 'orderby' => 'parent' ) ); if ( ! $l ) { return ''; } $u = end( $l );
	return mro_feed_text( implode( ' > ', array_merge( array_map( fn( $i ) => get_term( $i )->name, array_reverse( get_ancestors( $u->term_id, 'product_cat' ) ) ), array( $u->name ) ) ) );
}

/** Cat costa livrarea in tara magazinului, daca se cumpara doar produsul asta: [numele livrarii => lei, cu TVA]. Goala cand nu se stie sau nu se livreaza. */
function mro_feed_livrari( WC_Product $p, float $pret ): array {
	$z = function_exists( 'mro_livrari' ) && $p->needs_shipping() ? array_values( array_filter( mro_livrari(), fn( $x ) => $x[3] ) )[0] ?? null : null; if ( ! $z ) { return array(); }
	if ( $z[2] > 0 && $pret >= $z[2] ) { return array( 'Livrare gratuită' => 0.0 ); } $l = array(); $cos = array( array( 'data' => $p, 'quantity' => 1 ) );
	$mare = function ( string $fel ) use ( $cos ): bool { if ( 'easybox' === $fel ) { return function_exists( 'mro_sameday_nu_incape' ) && '' !== mro_sameday_nu_incape( $cos ); } $c = str_ends_with( $fel, ':punct' ) ? mro_curieri_legati()[ strtok( $fel, ':' ) ] ?? null : null; return $c && '' !== $c->nu_incape( $cos ); };
	foreach ( $z[1] as list( $nume, $lei, $fel ) ) { if ( null !== $lei && 'local_pickup' !== $fel && ! $mare( $fel ) ) { $l[ mro_feed_text( $nume ) ] = $lei; } } return $l;
}
/** Cat tine pretul redus: „inceput/sfarsit”, cum il cere Google. '' cand nu are sfarsit. */
function mro_feed_perioada( WC_Product $p ): string {
	$a = (int) $p->get_date_on_sale_from( 'edit' )?->getTimestamp(); $b = (int) $p->get_date_on_sale_to( 'edit' )?->getTimestamp(); $x = function_exists( 'mro_promotie' ) && mro_activ( 'promotii' ) ? mro_promotie( $p ) : array( 0 );
	// Promotia pe categorie da pretul doar cand e mai buna decat reducerea produsului.
	if ( $x[0] && ( ! $p->is_on_sale( 'edit' ) || (float) $p->get_regular_price( 'edit' ) * ( 1 - $x[0] / 100 ) < (float) $p->get_sale_price( 'edit' ) ) ) { $zi = fn( string $z, string $ora ) => preg_match( '/^\d{4}-\d\d-\d\d$/', $z ) ? ( new DateTimeImmutable( "$z $ora", wp_timezone() ) )->getTimestamp() : 0; $a = $zi( $x[1], '00:00' ); $b = $zi( $x[2], '23:59' ); }
	$f = fn( int $t ) => wp_date( 'Y-m-d\TH:iO', $t ); return $b ? $f( $a ?: current_datetime()->setTime( 0, 0 )->getTimestamp() ) . '/' . $f( $b ) : '';
}

/** Campurile Google, fara „g:”. Un camp cu mai multe valori e o lista; cel cu subcampuri, o lista de liste. */
function mro_feed_google( WC_Product $b, WC_Product $p ): array {
	$lei = fn( $v ) => mro_feed_numar( $v ) . ' ' . get_woocommerce_currency(); $acum = (float) wc_get_price_including_tax( $p );
	$g = array( 'id' => $p->get_id(), 'title' => mb_substr( mro_feed_text( $p->get_name() ), 0, 150 ), 'description' => mro_feed_descriere( $b, $p ), 'link' => $p->get_permalink(), 'image_link' => wp_get_attachment_image_url( $p->get_image_id() ?: $b->get_image_id(), 'full' ), 'availability' => ! $p->is_in_stock() || mro_comenzi_oprite() ? 'out_of_stock' : ( $p->is_on_backorder() ? 'backorder' : 'in_stock' ), 'price' => $lei( wc_get_price_including_tax( $p, array( 'price' => $p->get_regular_price() ) ) ), 'condition' => 'new', 'brand' => mro_feed_brand( $b ), 'gtin' => $p->get_global_unique_id(), 'mpn' => $p->get_sku(), 'google_product_category' => mro_set( 'feed-produse', 'categorie' ) );
	if ( $p->is_on_sale() && (float) $p->get_price() < (float) $p->get_regular_price() ) { $g['sale_price'] = $lei( $acum ); $g['sale_price_effective_date'] = mro_feed_perioada( $p ); }
	if ( ! $g['gtin'] && ! ( $g['mpn'] && $g['brand'] ) ) { $g['identifier_exists'] = 'no'; }
	if ( $p->is_type( 'variation' ) ) { $g['item_group_id'] = $b->get_id(); foreach ( $p->get_variation_attributes( false ) as $k => $v ) { foreach ( array( 'color' => '/culoare|color/', 'size' => '/marime|mărime|dimensiune|size/', 'material' => '/material/' ) as $c => $r ) { if ( preg_match( $r, $k ) ) { $g[ $c ] = $p->get_attribute( $k ); } } } }
	if ( $p->has_weight() ) { $g['shipping_weight'] = $p->get_weight() . ' ' . get_option( 'woocommerce_weight_unit' ); }
	if ( mro_set( 'feed-produse', 'transport' ) ) { $g['shipping'] = array(); foreach ( mro_feed_livrari( $p, $acum ) as $n => $s ) { $g['shipping'][] = array( 'country' => WC()->countries->get_base_country(), 'service' => mb_substr( $n, 0, 100 ), 'price' => $lei( $s ) ); } }
	$g = apply_filters( 'mro_feed_campuri', $g, $b, $p ); // ce stiu alte functii: pretul pe unitate, eticheta energetica
	return $g + array( 'additional_image_link' => array_map( fn( $i ) => wp_get_attachment_image_url( $i, 'full' ), array_slice( $b->get_gallery_image_ids(), 0, 10 ) ), 'product_type' => mro_feed_categorie( $b ) );
}

/** Campurile Compari. Fara produsele terminate: acolo se plateste fiecare clic. */
function mro_feed_compari( WC_Product $b, WC_Product $p ): array {
	if ( ! $p->is_in_stock() || $p->is_on_backorder() || mro_comenzi_oprite() ) { return array(); } $acum = (float) wc_get_price_including_tax( $p ); $l = mro_feed_livrari( $p, $acum ); asort( $l ); $at = array();
	foreach ( $p->is_type( 'variation' ) ? $p->get_variation_attributes( false ) : array() as $k => $v ) { $at[] = array( 'Attribute_name' => wc_attribute_label( $k, $b ), 'Attribute_value' => $p->get_attribute( $k ) ); }
	return array( 'Identifier' => $p->get_id(), 'Manufacturer' => mro_feed_brand( $b ), 'Name' => mro_feed_text( $p->get_name() ), 'Category' => mro_feed_categorie( $b ), 'ProductUrl' => $p->get_permalink(), 'Price' => mro_feed_numar( $acum ), 'NetPrice' => wc_tax_enabled() ? mro_feed_numar( wc_get_price_excluding_tax( $p ) ) : '', 'ImageUrl' => wp_get_attachment_image_url( $p->get_image_id() ?: $b->get_image_id(), 'full' ), 'Description' => mro_feed_descriere( $b, $p ), 'ProductNumber' => $p->get_sku(), 'EanCode' => $p->get_global_unique_id(),
		'DeliveryTime' => $l && function_exists( 'mro_livrare_zile' ) && mro_activ( 'livrare-estimata' ) ? mro_livrare_pregatire( array( array( 'data' => $p ) ) ) + mro_livrare_zile( (string) array_key_first( $l ) )[1] : '', 'DeliveryCost' => $l ? mro_feed_numar( reset( $l ) ) : '', 'Attributes' => $at ? array( array( 'Attribute' => $at ) ) : array() );
}

/** Produsele, cate 100: [produsul, varianta lui sau tot el]. Cele fara poza sau pret sunt respinse oriunde. */
function mro_feed_produse(): Generator {
	for ( $pag = 1; ; $pag++ ) {
		$l = wc_get_products( array( 'status' => 'publish', 'limit' => 100, 'page' => $pag, 'orderby' => 'ID', 'order' => 'ASC', 'type' => array( 'simple', 'variable' ) ) );
		foreach ( $l as $b ) {
			if ( 'yes' === $b->get_meta( '_mro_fara_feed' ) || 'hidden' === $b->get_catalog_visibility() || 'yes' === $b->get_meta( '_mro_card' ) ) { continue; }
			foreach ( $b->is_type( 'variable' ) ? array_filter( array_map( 'wc_get_product', $b->get_visible_children() ) ) : array( $b ) as $p ) { if ( ( $p->get_image_id() ?: $b->get_image_id() ) && (float) $p->get_regular_price() ) { yield array( $b, $p ); } }
		}
		if ( count( $l ) < 100 ) { return; } if ( wp_cache_supports( 'flush_runtime' ) ) { wp_cache_flush_runtime(); }
	}
}
/** Un camp: text, lista de texte sau lista de subcampuri. */
function mro_feed_camp( XMLWriter $x, string $k, $v, string $ns ): void {
	if ( ! is_array( $v ) ) { if ( '' !== (string) $v ) { $x->writeElement( $ns . $k, (string) preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', (string) $v ) ); } return; }
	foreach ( $v as $y ) { if ( ! is_array( $y ) ) { mro_feed_camp( $x, $k, $y, $ns ); continue; } $x->startElement( $ns . $k ); foreach ( $y as $a => $z ) { mro_feed_camp( $x, $a, $z, $ns ); } $x->endElement(); }
}

/** Scrie fisierele pornite si intoarce cate produse sunt in cel de baza. Doua scrieri deodata nu se incurca: a doua renunta. */
function mro_feed_scrie(): int { if ( ! mro_zavor( 'mro_feed_zavor', 10 * MINUTE_IN_SECONDS ) ) { return (int) ( get_option( 'mro_feed', array() )['nr'] ?? 0 ); } try { return mro_ca_vitrina( 'mro_feed_scrie_acum' ); } finally { mro_descuie( 'mro_feed_zavor' ); } }
function mro_feed_scrie_acum(): int {
	wp_mkdir_p( dirname( mro_feed_cale() ) ); wc_set_time_limit( 600 ); $semn = mro_feed_semn(); $f = array(); $n = 0; $k = 0;
	foreach ( mro_feeduri() as $nume => $campuri ) {
		$x = new XMLWriter(); $x->openUri( mro_feed_cale( $nume ) . '.tmp' ); $x->startDocument( '1.0', 'UTF-8' ); $f[ $nume ] = array( $x, $campuri ); if ( 'compari' === $nume ) { $x->startElement( 'products' ); continue; }
		$x->startElement( 'rss' ); $x->writeAttribute( 'version', '2.0' ); $x->writeAttribute( 'xmlns:g', 'http://base.google.com/ns/1.0' ); $x->startElement( 'channel' ); $x->writeElement( 'title', mro_feed_text( get_bloginfo( 'name' ) ) ); $x->writeElement( 'link', home_url( '/' ) ); $x->writeElement( 'description', mro_feed_text( get_bloginfo( 'description' ) ) );
	}
	foreach ( mro_feed_produse() as list( $b, $p ) ) {
		foreach ( $f as $nume => list( $x, $campuri ) ) { $l = $campuri( $b, $p ); if ( ! $l ) { continue; } $g = 'compari' !== $nume; $n += $g ? 1 : 0; $x->startElement( $g ? 'item' : 'product' ); foreach ( $l as $c => $v ) { mro_feed_camp( $x, $c, $v, $g ? 'g:' : '' ); } $x->endElement(); if ( 0 === ++$k % 100 ) { $x->flush(); } }
	}
	foreach ( $f as $nume => list( $x ) ) { $x->endDocument(); $x->flush(); rename( mro_feed_cale( $nume ) . '.tmp', mro_feed_cale( $nume ) ); } if ( ! isset( $f['compari'] ) && is_file( mro_feed_cale( 'compari' ) ) ) { unlink( mro_feed_cale( 'compari' ) ); } // phpcs:ignore
	update_option( 'mro_feed', array( 'nr' => $n, 'cand' => current_time( 'mysql' ), 'semn' => $semn ), false ); return $n;
}
/** Raspunde la adresa unui feed. */
function mro_feed_trimite( string $nume ): void {
	$f = mro_feed_cale( $nume ); if ( ! is_file( $f ) || mro_feed_semn() !== ( get_option( 'mro_feed', array() )['semn'] ?? '' ) ) { mro_feed_scrie(); clearstatcache(); }
	if ( ! is_file( $f ) ) { status_header( 503 ); header( 'Retry-After: 120' ); exit; } header( 'Content-Type: application/xml; charset=utf-8' ); header( 'X-Robots-Tag: noindex' ); readfile( $f ); exit; // phpcs:ignore
}
