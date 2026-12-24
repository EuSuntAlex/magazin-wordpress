<?php
/** Emailul „Comanda ta a plecat”, trimis la intrarea in „Expediată”. Se opreste sau se rescrie din WooCommerce > Setari > Emailuri. */
defined( 'ABSPATH' ) || exit;
if ( ! class_exists( 'MRO_Email_Expediata' ) && class_exists( 'WC_Email_Customer_Completed_Order' ) ) {
	class MRO_Email_Expediata extends WC_Email_Customer_Completed_Order {
		public function __construct() {
			$this->id = 'customer_mro_expediata'; $this->customer_email = true; $this->title = 'Comandă expediată'; $this->email_group = 'order-updates';
			$this->description = 'Îi spune clientului că a plecat coletul, cu AWB-ul și linkul de urmărire. Pleacă atunci când comanda trece în „Expediată”.';
			$this->template_html = 'emails/customer-completed-order.php'; $this->template_plain = 'emails/plain/customer-completed-order.php'; $this->placeholders = array( '{order_date}' => '', '{order_number}' => '' );
			add_action( 'woocommerce_order_status_expediata_notification', array( $this, 'trigger' ), 10, 2 );
			WC_Email::__construct(); // sarim peste constructorul emailului „Finalizata”, care s-ar trimite si el
		}
		public function get_default_subject() { return 'Comanda {order_number} a plecat'; }
		public function get_default_heading() { return 'Comanda ta a plecat'; }
	}
}
