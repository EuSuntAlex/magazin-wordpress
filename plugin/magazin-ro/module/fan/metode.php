<?php
/** Cele doua livrari FAN Courier, asa cum le stie WooCommerce. Se pun in zone; pretul si numele final le scrie nucleu/curier.php. */
defined( 'ABSPATH' ) || exit;
if ( class_exists( 'MRO_Livrare_Fan', false ) || ! class_exists( 'WC_Shipping_Method' ) ) { return; }

class MRO_Livrare_Fan extends WC_Shipping_Method {
	public function __construct( $inst = 0 ) {
		parent::__construct( $inst ); $this->id = 'mro_fan'; $this->instance_id = absint( $inst ); $this->supports = array( 'shipping-zones', 'instance-settings', 'instance-settings-modal' ); $this->tax_status = 'taxable'; $this->enabled = 'yes';
		$this->method_title = 'FAN Courier la adresă'; $this->method_description = 'Curierul FAN duce coletul la adresa clientului. Contul și prețul general sunt în Magazin > Funcții > FAN Courier.'; $this->title = (string) mro_set( 'fan', 'nume_acasa' );
	}
	public function calculate_shipping( $package = array() ) { $this->add_rate( array( 'label' => $this->title, 'cost' => 0, 'package' => $package ) ); }
}
class MRO_Livrare_Fanbox extends MRO_Livrare_Fan {
	public function __construct( $inst = 0 ) {
		parent::__construct( $inst ); $this->id = 'mro_fanbox'; $this->method_title = 'FANbox'; $this->method_description = 'Clientul alege un FANbox din listă și își ia singur coletul. Contul și prețul general sunt în Magazin > Funcții > FAN Courier.'; $this->title = (string) mro_set( 'fan', 'nume_punct' );
	}
	/** Fara lista de FANbox-uri nu are ce alege, deci nu apare. */
	public function is_available( $package ) { return ( mro_curieri_legati()['fan'] ?? null )?->apare( 'punct' ) && parent::is_available( $package ); }
}
