<?php
/**
 * Coloane proprii la importul si exportul de produse din WooCommerce (Produse > Importă / Exportă).
 * Un modul le adauga cu filtrul mro_csv: cheia campului => array( numele coloanei, 'zona' daca are mai multe randuri ).
 */
defined( 'ABSPATH' ) || exit;

function mro_csv_campuri(): array { return apply_filters( 'mro_csv', array() ); }

add_filter( 'woocommerce_csv_product_import_mapping_options', fn( $l ) => $l + array( 'mro' => array( 'name' => 'Magazin RO', 'options' => array_map( fn( $c ) => $c[0], mro_csv_campuri() ) ) ) );
// Coloanele cu numele de mai jos se potrivesc singure, si scrise fara diacritice.
add_filter( 'woocommerce_csv_product_import_mapping_default_columns', function ( $l ) { foreach ( mro_csv_campuri() as $k => $c ) { foreach ( array( $c[0], remove_accents( $c[0] ), mb_strtolower( $c[0] ), $k ) as $n ) { $l[ $n ] = $k; } } return $l; } );
add_filter( 'woocommerce_product_importer_formatting_callbacks', function ( $f, $imp ) {
	$c = mro_csv_campuri(); foreach ( array_values( $imp->get_mapped_keys() ) as $i => $k ) { if ( 'zona' === ( $c[ $k ][1] ?? '' ) ) { $f[ $i ] = 'sanitize_textarea_field'; } } return $f;
}, 10, 2 );
add_filter( 'woocommerce_product_import_pre_insert_product_object', function ( $p, $d ) { foreach ( array_intersect_key( $d, mro_csv_campuri() ) as $k => $v ) { $p->update_meta_data( $k, trim( (string) $v ) ); } return $p; }, 10, 2 );
foreach ( array( 'woocommerce_product_export_column_names', 'woocommerce_product_export_product_default_columns' ) as $h ) { add_filter( $h, fn( $l ) => $l + array_map( fn( $c ) => $c[0], mro_csv_campuri() ) ); }
add_action( 'init', function () { foreach ( array_keys( mro_csv_campuri() ) as $k ) { add_filter( "woocommerce_product_export_product_column_$k", fn( $v, $p ) => (string) $p->get_meta( $k ), 10, 2 ); } }, 20 );
