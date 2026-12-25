<?php
/** Emailul „Comanda ta te așteaptă”, trimis din comanda cu ridicare personala. Se opreste sau se rescrie din WooCommerce > Setari > Emailuri. */
defined( 'ABSPATH' ) || exit;
if ( ! class_exists( 'MRO_Email_Ridicare' ) && class_exists( 'WC_Email_Customer_Completed_Order' ) ) {
	class MRO_Email_Ridicare extends WC_Email_Customer_Completed_Order {
		public function __construct() {
			$this->id = 'customer_mro_ridicare'; $this->customer_email = true; $this->title = 'Comandă gata de ridicat'; $this->email_group = 'order-updates';
			$this->description = 'Îi spune clientului că poate veni după comandă, cu adresa, programul și ziua până la care o păstrezi. Pleacă din butonul „E gata, anunță clientul”.';
			$this->template_html = 'emails/customer-completed-order.php'; $this->template_plain = 'emails/plain/customer-completed-order.php'; $this->placeholders = array( '{order_date}' => '', '{order_number}' => '' );
			WC_Email::__construct(); // sarim peste constructorul emailului „Finalizata”, care s-ar trimite si el
		}
		public function get_default_subject() { return 'Comanda {order_number} te așteaptă'; }
		public function get_default_heading() { return 'Comanda ta te așteaptă'; }
	}
}
