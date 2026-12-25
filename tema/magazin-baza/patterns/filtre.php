<?php
/**
 * Title: Filtre produse
 * Slug: magazin-baza/filtre
 * Inserter: no
 */
// Cate un filtru pentru fiecare atribut din magazin; apar singure cand adaugi atribute noi.
$h = fn( $t ) => '<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">' . esc_html( $t ) . '</h3><!-- /wp:heading -->';
$l = '<!-- wp:woocommerce/product-filter-checkbox-list --><div class="wp-block-woocommerce-product-filter-checkbox-list wc-block-product-filter-checkbox-list"></div><!-- /wp:woocommerce/product-filter-checkbox-list -->';
?>
<!-- wp:woocommerce/product-filters {"overlayMode":"mobile"} -->
<div class="wp-block-woocommerce-product-filters wc-block-product-filters"><!-- wp:woocommerce/product-filter-active --><div class="wp-block-woocommerce-product-filter-active"><!-- wp:woocommerce/product-filter-removable-chips --><div class="wp-block-woocommerce-product-filter-removable-chips wc-block-product-filter-removable-chips"></div><!-- /wp:woocommerce/product-filter-removable-chips --></div><!-- /wp:woocommerce/product-filter-active -->
<!-- wp:woocommerce/product-filter-taxonomy {"taxonomy":"product_cat","sortOrder":"menu_order-asc","showCounts":true} --><div class="wp-block-woocommerce-product-filter-taxonomy"><?php echo $h( 'Categorie' ) . $l; // phpcs:ignore ?></div><!-- /wp:woocommerce/product-filter-taxonomy -->
<!-- wp:woocommerce/product-filter-price --><div class="wp-block-woocommerce-product-filter-price"><?php echo $h( 'Preț' ); // phpcs:ignore ?><!-- wp:woocommerce/product-filter-price-slider --><div class="wp-block-woocommerce-product-filter-price-slider wc-block-product-filter-price-slider"></div><!-- /wp:woocommerce/product-filter-price-slider --></div><!-- /wp:woocommerce/product-filter-price -->
<?php foreach ( function_exists( 'wc_get_attribute_taxonomies' ) ? wc_get_attribute_taxonomies() : array() as $a ) : ?>
<!-- wp:woocommerce/product-filter-attribute {"attributeId":<?php echo (int) $a->attribute_id; ?>,"sortOrder":"menu_order-asc","showCounts":true} --><div class="wp-block-woocommerce-product-filter-attribute"><?php echo $h( $a->attribute_label ) . $l; // phpcs:ignore ?></div><!-- /wp:woocommerce/product-filter-attribute -->
<?php endforeach; ?>
<!-- wp:woocommerce/product-filter-status {"showCounts":true} --><div class="wp-block-woocommerce-product-filter-status"><?php echo $h( 'Disponibilitate' ) . $l; // phpcs:ignore ?></div><!-- /wp:woocommerce/product-filter-status --></div>
<!-- /wp:woocommerce/product-filters -->
